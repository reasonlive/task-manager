<?php

namespace App\Repositories;

use App\Core\Data\Database;
use App\Core\Data\Repository;
use App\Models\Task;

class TaskRepository extends Repository
{
    public function __construct()
    {
        parent::__construct(Task::class);
    }

    /**
     * todo: check and do refactoring
     * @param int $id
     * @param int $tagId
     * @return bool
     */
    public function addTag(int $id, int $tagId): bool
    {
        $db = Database::getInstance();
        return $db->query("INSERT INTO task_tags (task_id, tag_id) VALUES (?, ?)", [$id, $tagId]);
    }

    public function removeTag(int $id, int $tagId): bool
    {
        $db = Database::getInstance();
        return $db->query("DELETE FROM task_tags WHERE task_id = ? AND tag_id = ?", [$id, $tagId]);
    }
}