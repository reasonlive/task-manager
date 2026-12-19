<?php

namespace App\Repositories;

use App\Core\Data\DQL\Query;
use App\Core\Data\Repository;
use App\Models\Tag;

class TagRepository extends Repository
{
    public function __construct()
    {
        parent::__construct(Tag::class);
    }

    public function findByName(string $name): ?Tag
    {
        $query = Query::select()->from('tags')->equals('name', $name);
        return $this->query($query, true);
    }

    public function getNames(): array
    {
        $query = Query::select()
            ->setField('name')
            ->from($this->table);

        return array_map(fn($item) => key(array_flip($item)), $this->db->query($query->sql()));
    }
}