<?php
declare(strict_types=1);
namespace App\Core\Data;

use App\Core\Data\DQL\Query;

/**
 * @method id()
 */
abstract class Model
{
    protected static string $table = '';
    public static string $primaryKey = 'id';
    private Database $db;
    /** @var bool Loaded state of object */
    private bool $loaded = false;
    /** @var array Fields from db table */
    protected array $fields;
    /** @var array Names of relational tables in the model fields */
    private array $relatedFields = [];
    /** @var array Fields to be updated */
    private array $updatedFields = [];

    public function __construct(private bool $new = true)
    {
        $schemaPath = __DIR__ . '/../../../db/schema/';
        $schemaDirPath = realpath($schemaPath);

        if (!$schemaDirPath) {
            if (mkdir($schemaPath)) {
                $schemaDirPath = realpath($schemaPath);
            }
            else {
                throw new \Exception("Schema directory does not exist");
            }
        }

        $this->db = Database::getInstance();

        // retrieve table fields from files
        if ($data = @file_get_contents($schemaDirPath . '/' . static::$table . '.schema')) {
            $schema = unserialize($data);
            $this->fields = $schema->fields;
            $this->relatedFields = $schema->relatedFields;
        }
        // otherwise get table fields from database and save them to schema files
        else {
            $fields = $this->db->getTableFields(static::$table);
            // attaching relatedFields objects
            foreach ($fields as $field) {
                if (str_ends_with($field, '_' . self::$primaryKey)) {
                    $this->relatedFields[] = substr($field, 0, strpos($field, '_' . self::$primaryKey, 0));
                }
            }

            $this->fields = array_fill_keys(
                array_merge($fields, $this->relatedFields),
                null
            );

            file_put_contents(
                $schemaDirPath . '/' . static::$table . '.schema',
                serialize($this),
            );
        }
    }

    public function __serialize(): array
    {
        return [
            'fields' => $this->fields,
            'relatedFields' => $this->relatedFields,
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->fields = $data['fields'];
        $this->relatedFields = $data['relatedFields'];
    }

    /**
     * Setter/getter of model props/table fields <br>
     * if $arguments not provided, method behaves like getter
     * @param $name - Name of property to be set
     * @param $arguments - first arg as value for the property to be set
     * @return $this|mixed|void
     * @throws \ReflectionException
     */
    public function __call($name, $arguments)
    {
        if (!static::$table) {
            throw new \Exception('Model table must be defined');
        }

        if (!array_key_exists($name, $this->fields)) {
            // this is relatedFields model class
            if (($className = ModelFactory::findModel($name)) && $className !== static::class) {

                $params = json_decode($arguments[0], true);
                if (is_array($params)) {
                    $objects = [];
                    foreach ($params as $item) {
                        $obj = new $className(false);
                        foreach ($item as $k => $v) {
                            $obj->$k($v);
                        }

                        $objects[] = $obj;
                    }

                    $this->fields[$name] = $objects;
                }

                return $this;
            }
            else {
                throw new \Exception("Method $name does not exist");
            }
        }

        // property setter
        if (count($arguments) == 1 && in_array($name, array_keys($this->fields))) {

            if ($name === static::$primaryKey && __CLASS__ !== self::class) {
                throw new \Exception('Model primary key cannot be set');
            }

            $this->fields[$name] = $arguments[0];

            if (!$this->new && $this->loaded) {
                $this->updatedFields[$name] = $arguments[0];
            }

            return $this;
        }

        // property getter
        if (!count($arguments) && in_array($name, array_keys($this->fields))) {
            return $this->fields[$name];
        }
    }

    /**
     * Gets database table name
     * @return string
     */
    public function getTable(): string
    {
        return static::$table;
    }

    /**
     * Create or update object
     * @return int|bool int for creating
     */
    public function save(): int|bool
    {
        if ($this->new) {
            return $this->insert($this->fields);
        }
        else {
            return $this->update($this->id(), $this->updatedFields);
        }
    }

    /**
     * Loads object from database by id with relational objects
     * @param int $id
     * @return Model|null
     * @throws \Exception
     */
    public static function load(int $id): ?Model
    {
        $instance = new static(false);
        $query = Query::select($instance->getTable())->from()->equals(static::$primaryKey, $id);
        $data = Database::getInstance()->query($query->sql(), $query->params());

        if ($data && !isset($data['id'])) {
            $data = $data[0];
        }

        return self::transform($data);
    }

     /**
      * Transform raw data into object with its relational objects
      * @param array|null $data
      * @return Model|null
      */
    public static function transform(?array $data): ?Model
    {
        $instance = new static(false);

        if ($data) {
            foreach ($data as $key => $value) {
                // for relational objects $value must be an array of values
                if (is_array($value)) {
                    // try to attach
                    $reflection = new \ReflectionClass(static::class);
                    $reflection->getProperty('fields')->setAccessible(true);

                    // set relatedFields name for the relational table by slicing _id part from foreign key
                    $relatedKey = array_filter(
                        array_keys($reflection->getProperty('fields')->getValue($instance)),
                        fn($item) => str_contains($key, $item) && !str_ends_with($item, '_' . static::$primaryKey)
                    );

                    // todo: there might be several relational objects
                    if (count($relatedKey) === 1) {
                        $relatedKey = reset($relatedKey);

                        if ($relatedClass = ModelFactory::findModel($key)) {
                            $reflection = new \ReflectionClass($relatedClass);
                        }

                        $reflection->setStaticPropertyValue('table', $key);
                        $relation = $reflection->newInstance();

                        foreach ($value as $k => $v) {
                            $relation->{$k}($v);
                        }
                        // attach relational object
                        $instance->{$relatedKey}($relation);
                    }

                    continue;
                }

                $instance->{$key}($value);
            }

            $instance->loaded = true;

            return $instance;
        }

        return null;
    }

    protected function insert(array $data = []): int
    {
        if (count($filtered = $this->filterFields($data))) {
            $query = Query::insert(static::$table);
            foreach ($filtered as $field => $value) {
                $query->setField($field, $value);
            }

            if ($this->db->query($query->sql(), $query->params())) {
                return $this->db->lastInsertId();
            }
        }

        return 0;
    }

    protected function update(int $id, array $data = []): bool
    {
        if (count($filtered = $this->filterFields($data))) {
            $query = Query::update(static::$table);

            foreach ($filtered as $field => $value) {
                $query->setField($field, $value);
            }

            $query->equals(self::$primaryKey, $id);

            return !!$this->db->query($query->sql(), $query->params());
        }

        return false;
    }

    public function delete(): int
    {
        $query = Query::delete(static::$table)
            ->equals(self::$primaryKey, $this->fields[self::$primaryKey]);
        ;

        return $this->db->query($query->sql(), $query->params());
    }

    private function filterFields(array $data): array
    {
        $filtered = [];
        $cleanedData = array_diff_key($data, array_flip($this->relatedFields));

        foreach ($cleanedData as $field => $value) {
            if (in_array($field, array_keys($this->fields)) && $field !== self::$primaryKey) {
                $filtered[$field] = $value;
            }
        }

        return $filtered;
    }
}
