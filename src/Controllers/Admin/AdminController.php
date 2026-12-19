<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\Http\BaseController;
use App\Models\Task;
use App\Repositories\TagRepository;
use App\Repositories\TaskRepository;

class AdminController extends BaseController
{
    public bool $admin = true;
    private TaskRepository $taskRepository;

    public function __construct()
    {
        parent::__construct();
        $this->taskRepository = new TaskRepository();
    }

    public function dashboard(): void
    {
        $tasks = $this->taskRepository->findAll();
        $stats = $this->getTaskStats($tasks);

        $this->render('admin/dashboard.html.twig', [
            'tasks' => $tasks,
            'stats' => $stats
        ]);
    }

    private function getTaskStats(array $tasks): array
    {
        $stats = [
            'total' => count($tasks),
            'todo' => 0,
            'in_progress' => 0,
            'ready' => 0,
            'for_review' => 0,
            'done' => 0
        ];

        foreach ($tasks as $task) {
            if (isset($stats[$task->status()])) {
                $stats[$task->status()]++;
            }
        }

        return $stats;
    }
}