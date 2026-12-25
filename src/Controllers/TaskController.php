<?php
declare(strict_types=1);

namespace Cadence\Controllers;

use Cadence\Engine\CadenceEngine;
use Cadence\Http\Router;
use Cadence\Services\TaskService;
use Exception;

class TaskController
{
    private TaskService $taskService;

    public function __construct()
    {
        $this->taskService = new TaskService();
    }

    public function index(array $request): void
    {
        $tenantId = $request['auth']['active_tenant']['id'];
        $query = $request['query'] ?? [];

        $tasks = $this->taskService->getTasks($tenantId, [
            'category_id' => $query['category_id'] ?? null,
            'assigned_user_id' => $query['assigned_user_id'] ?? null,
            'max_minutes' => !empty($query['max_minutes']) ? (int)$query['max_minutes'] : null,
            'search' => $query['search'] ?? null,
            'status' => $query['status'] ?? null,
            'archived' => !empty($query['archived']),
        ]);

        $response = ['data' => $tasks];

        // If daily energy budget requested (e.g. 15, 45, 90 mins), calculate focus queue
        if (!empty($query['energy_budget'])) {
            $budget = (int)$query['energy_budget'];
            $focus = CadenceEngine::generateFocusQueue($tasks, $budget);
            $response['focus_queue'] = $focus;
        }

        Router::json($response);
    }

    public function show(array $request): void
    {
        $tenantId = $request['auth']['active_tenant']['id'];
        $taskId = $request['params']['id'];

        $task = $this->taskService->getTask($tenantId, $taskId);
        if (!$task) {
            Router::json(['error' => 'Task not found'], 404);
            return;
        }

        Router::json(['data' => $task]);
    }

    public function store(array $request): void
    {
        $tenantId = $request['auth']['active_tenant']['id'];
        $userId = $request['auth']['user']['id'];
        $body = $request['body'] ?? [];

        try {
            $task = $this->taskService->createTask($tenantId, $body, $userId);
            Router::json(['success' => true, 'data' => $task], 201);
        } catch (Exception $e) {
            Router::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    public function update(array $request): void
    {
        $tenantId = $request['auth']['active_tenant']['id'];
        $taskId = $request['params']['id'];
        $body = $request['body'] ?? [];

        try {
            $task = $this->taskService->updateTask($tenantId, $taskId, $body);
            Router::json(['success' => true, 'data' => $task]);
        } catch (Exception $e) {
            Router::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    public function destroy(array $request): void
    {
        $tenantId = $request['auth']['active_tenant']['id'];
        $taskId = $request['params']['id'];
        $hardDelete = !empty($request['query']['hard']);

        try {
            $this->taskService->deleteTask($tenantId, $taskId, $hardDelete);
            Router::json(['success' => true, 'message' => 'Task deleted']);
        } catch (Exception $e) {
            Router::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    public function complete(array $request): void
    {
        $tenantId = $request['auth']['active_tenant']['id'];
        $userId = $request['auth']['user']['id'];
        $taskId = $request['params']['id'];
        $body = $request['body'] ?? [];

        try {
            $result = $this->taskService->markDone($tenantId, $taskId, $userId, $body);
            Router::json(['success' => true, 'data' => $result]);
        } catch (Exception $e) {
            Router::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    public function undo(array $request): void
    {
        $tenantId = $request['auth']['active_tenant']['id'];
        $body = $request['body'] ?? [];
        $completionId = $body['completion_id'] ?? '';

        try {
            $result = $this->taskService->undoCompletion($tenantId, $completionId);
            Router::json(['success' => true, 'data' => $result]);
        } catch (Exception $e) {
            Router::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    public function snooze(array $request): void
    {
        $tenantId = $request['auth']['active_tenant']['id'];
        $taskId = $request['params']['id'];
        $body = $request['body'] ?? [];
        $days = (float)($body['days'] ?? 3.0);
        $snoozeUntil = $body['snoozed_until'] ?? null;

        try {
            $task = $this->taskService->snoozeTask($tenantId, $taskId, $days, $snoozeUntil);
            Router::json(['success' => true, 'data' => $task, 'message' => "Task snoozed for {$days} days"]);
        } catch (Exception $e) {
            Router::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    public function reset(array $request): void
    {
        $tenantId = $request['auth']['active_tenant']['id'];
        $taskId = $request['params']['id'];

        try {
            $task = $this->taskService->softReset($tenantId, $taskId);
            Router::json(['success' => true, 'data' => $task, 'message' => 'Timer restarted (Soft Reset)']);
        } catch (Exception $e) {
            Router::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    public function categories(array $request): void
    {
        $tenantId = $request['auth']['active_tenant']['id'];

        if ($request['method'] === 'POST') {
            $body = $request['body'] ?? [];
            $name = $body['name'] ?? '';
            $color = $body['color'] ?? 'emerald';
            $icon = $body['icon'] ?? 'tag';

            try {
                $category = $this->taskService->createCategory($tenantId, $name, $color, $icon);
                Router::json(['success' => true, 'data' => $category], 201);
            } catch (Exception $e) {
                Router::json(['success' => false, 'error' => $e->getMessage()], 400);
            }
            return;
        }

        $categories = $this->taskService->getCategories($tenantId);
        Router::json(['data' => $categories]);
    }
}
