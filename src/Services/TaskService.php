<?php
declare(strict_types=1);

namespace Cadence\Services;

use Cadence\Database\Database;
use Cadence\Engine\CadenceEngine;
use PDO;
use RuntimeException;
use DateTimeImmutable;
use DateTimeZone;

class TaskService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getPdo();
    }

    /**
     * Retrieves all tasks for a tenant with calculated Cadence priority scores and sorting
     */
    public function getTasks(string $tenantId, array $filters = []): array
    {
        $sql = "
            SELECT t.*, 
                   c.name as category_name, c.color as category_color, c.icon as category_icon,
                   u.display_name as assigned_user_name, u.avatar_color as assigned_user_color,
                   cb.display_name as completed_by_name
            FROM cadence_tasks t
            LEFT JOIN cadence_categories c ON c.id = t.category_id
            LEFT JOIN cadence_users u ON u.id = t.assigned_user_id
            LEFT JOIN cadence_users cb ON cb.id = t.last_completed_by_user_id
            WHERE t.tenant_id = ? AND t.is_archived = ?
        ";

        $isArchived = !empty($filters['archived']) ? 1 : 0;
        $params = [$tenantId, $isArchived];

        if (!empty($filters['category_id'])) {
            $sql .= " AND t.category_id = ?";
            $params[] = $filters['category_id'];
        }

        if (!empty($filters['assigned_user_id'])) {
            if ($filters['assigned_user_id'] === 'unassigned') {
                $sql .= " AND t.assigned_user_id IS NULL";
            } else {
                $sql .= " AND t.assigned_user_id = ?";
                $params[] = $filters['assigned_user_id'];
            }
        }

        if (!empty($filters['search'])) {
            $sql .= " AND t.title LIKE ?";
            $params[] = '%' . trim($filters['search']) . '%';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rawTasks = $stmt->fetchAll();

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $tasks = [];

        foreach ($rawTasks as $row) {
            $metrics = CadenceEngine::calculatePriorityScore($row, $now);
            
            $task = array_merge($row, [
                'cadence_days' => (float)$row['cadence_days'],
                'estimated_minutes' => (int)$row['estimated_minutes'],
                'importance_weight' => (float)$row['importance_weight'],
                'is_archived' => (bool)$row['is_archived'],
                'urgency_ratio' => $metrics['urgency_ratio'],
                'priority_score' => $metrics['priority_score'],
                'days_elapsed' => $metrics['days_elapsed'],
                'effective_days_elapsed' => $metrics['effective_days_elapsed'],
                'status' => $metrics['status'],
                'decay_percent' => $metrics['decay_percent'],
                'raw_decay_ratio' => $metrics['raw_decay_ratio'],
                'is_overdue' => $metrics['is_overdue'],
                'days_until_due' => $metrics['days_until_due'],
                'is_snoozed' => $metrics['is_snoozed'],
            ]);

            // Filter by max_minutes if set (Quick Wins)
            if (!empty($filters['max_minutes']) && $task['estimated_minutes'] > (int)$filters['max_minutes']) {
                continue;
            }

            // Filter by status if set
            if (!empty($filters['status']) && $task['status'] !== $filters['status']) {
                continue;
            }

            $tasks[] = $task;
        }

        // Dynamic Priority Queue: Sort descending by priority_score
        usort($tasks, function ($a, $b) {
            return ($b['priority_score'] <=> $a['priority_score']);
        });

        return $tasks;
    }

    /**
     * Gets a single task by ID within a tenant
     */
    public function getTask(string $tenantId, string $taskId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT t.*, 
                   c.name as category_name, c.color as category_color, c.icon as category_icon,
                   u.display_name as assigned_user_name, u.avatar_color as assigned_user_color
            FROM cadence_tasks t
            LEFT JOIN cadence_categories c ON c.id = t.category_id
            LEFT JOIN cadence_users u ON u.id = t.assigned_user_id
            WHERE t.tenant_id = ? AND t.id = ?
        ");
        $stmt->execute([$tenantId, $taskId]);
        $row = $stmt->fetch();

        if (!$row) {
            return null;
        }

        $metrics = CadenceEngine::calculatePriorityScore($row);
        return array_merge($row, $metrics);
    }

    /**
     * Creates a new task
     */
    public function createTask(string $tenantId, array $data, ?string $userId = null): array
    {
        $title = trim($data['title'] ?? '');
        if (empty($title)) {
            throw new RuntimeException("Task title is required.");
        }

        $taskId = Database::uuid();
        $categoryId = !empty($data['category_id']) ? $data['category_id'] : null;
        $assignedUserId = !empty($data['assigned_user_id']) ? $data['assigned_user_id'] : null;
        $cadenceDays = max(0.1, (float)($data['cadence_days'] ?? 7.0));
        $estimatedMinutes = max(1, (int)($data['estimated_minutes'] ?? 15));
        $importanceWeight = max(0.5, min(2.0, (float)($data['importance_weight'] ?? 1.0)));
        $now = Database::now();

        // Optional initial completed_at date if user sets an initial backdated baseline
        $lastCompletedAt = !empty($data['last_completed_at']) ? $data['last_completed_at'] : null;

        $stmt = $this->pdo->prepare("
            INSERT INTO cadence_tasks (
                id, tenant_id, assigned_user_id, category_id, title, 
                cadence_days, estimated_minutes, importance_weight, 
                last_completed_at, last_completed_by_user_id, snoozed_until, 
                is_archived, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, 0, ?, ?)
        ");
        $stmt->execute([
            $taskId,
            $tenantId,
            $assignedUserId,
            $categoryId,
            $title,
            $cadenceDays,
            $estimatedMinutes,
            $importanceWeight,
            $lastCompletedAt,
            $lastCompletedAt ? $userId : null,
            $now,
            $now
        ]);

        return $this->getTask($tenantId, $taskId);
    }

    /**
     * Updates an existing task
     */
    public function updateTask(string $tenantId, string $taskId, array $data): array
    {
        $task = $this->getTask($tenantId, $taskId);
        if (!$task) {
            throw new RuntimeException("Task not found.");
        }

        $title = isset($data['title']) ? trim($data['title']) : $task['title'];
        $categoryId = array_key_exists('category_id', $data) ? ($data['category_id'] ?: null) : $task['category_id'];
        $assignedUserId = array_key_exists('assigned_user_id', $data) ? ($data['assigned_user_id'] ?: null) : $task['assigned_user_id'];
        $cadenceDays = isset($data['cadence_days']) ? max(0.1, (float)$data['cadence_days']) : (float)$task['cadence_days'];
        $estimatedMinutes = isset($data['estimated_minutes']) ? max(1, (int)$data['estimated_minutes']) : (int)$task['estimated_minutes'];
        $importanceWeight = isset($data['importance_weight']) ? max(0.5, min(2.0, (float)$data['importance_weight'])) : (float)$task['importance_weight'];
        $isArchived = isset($data['is_archived']) ? ($data['is_archived'] ? 1 : 0) : $task['is_archived'];
        $now = Database::now();

        $stmt = $this->pdo->prepare("
            UPDATE cadence_tasks SET
                title = ?,
                category_id = ?,
                assigned_user_id = ?,
                cadence_days = ?,
                estimated_minutes = ?,
                importance_weight = ?,
                is_archived = ?,
                updated_at = ?
            WHERE tenant_id = ? AND id = ?
        ");
        $stmt->execute([
            $title,
            $categoryId,
            $assignedUserId,
            $cadenceDays,
            $estimatedMinutes,
            $importanceWeight,
            $isArchived,
            $now,
            $tenantId,
            $taskId
        ]);

        return $this->getTask($tenantId, $taskId);
    }

    /**
     * Marks a task as done (Floating Recurrence Reset)
     */
    public function markDone(string $tenantId, string $taskId, string $userId, array $options = []): array
    {
        $task = $this->getTask($tenantId, $taskId);
        if (!$task) {
            throw new RuntimeException("Task not found.");
        }

        $now = Database::now();
        $completedAt = !empty($options['completed_at']) ? $options['completed_at'] : $now;
        $entryType = !empty($options['entry_type']) ? $options['entry_type'] : 'COMPLETED';
        $notes = !empty($options['notes']) ? substr(trim($options['notes']), 0, 280) : null;
        $completionId = Database::uuid();

        // Calculate grace period
        $graceCheck = CadenceEngine::evaluateCompletionGracePeriod(
            (float)$task['cadence_days'],
            (float)$task['days_elapsed']
        );

        $this->pdo->beginTransaction();
        try {
            // 1. Record completion log
            $stmt = $this->pdo->prepare("
                INSERT INTO cadence_task_completions (
                    id, tenant_id, task_id, user_id, completed_at, entry_type, notes, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $completionId,
                $tenantId,
                $taskId,
                $userId,
                $completedAt,
                $entryType,
                $notes,
                $now
            ]);

            // 2. Advance anchor if not a minor touch-up (or if explicitly requested)
            if ($graceCheck['advances_anchor'] || $entryType === 'BACKDATED') {
                $stmt = $this->pdo->prepare("
                    UPDATE cadence_tasks SET
                        last_completed_at = ?,
                        last_completed_by_user_id = ?,
                        snoozed_until = NULL,
                        updated_at = ?
                    WHERE tenant_id = ? AND id = ?
                ");
                $stmt->execute([$completedAt, $userId, $now, $tenantId, $taskId]);
            }

            $this->pdo->commit();

            return [
                'completion_id' => $completionId,
                'task' => $this->getTask($tenantId, $taskId),
                'is_minor_touch_up' => $graceCheck['is_minor_touch_up'],
                'message' => $graceCheck['is_minor_touch_up'] 
                    ? 'Logged minor touch-up! Next target interval remains preserved.' 
                    : 'Task completed! Floating recurrence reset.',
            ];
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Undoes a task completion (e.g. from the 6-second undo toast)
     */
    public function undoCompletion(string $tenantId, string $completionId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM cadence_task_completions 
            WHERE tenant_id = ? AND id = ?
        ");
        $stmt->execute([$tenantId, $completionId]);
        $completion = $stmt->fetch();

        if (!$completion) {
            throw new RuntimeException("Completion record not found or already undone.");
        }

        $taskId = $completion['task_id'];

        $this->pdo->beginTransaction();
        try {
            // Delete this completion log
            $stmt = $this->pdo->prepare("DELETE FROM cadence_task_completions WHERE id = ?");
            $stmt->execute([$completionId]);

            // Find prior completion if any
            $stmt = $this->pdo->prepare("
                SELECT completed_at, user_id 
                FROM cadence_task_completions 
                WHERE tenant_id = ? AND task_id = ? 
                ORDER BY completed_at DESC 
                LIMIT 1
            ");
            $stmt->execute([$tenantId, $taskId]);
            $prior = $stmt->fetch();

            $lastCompletedAt = $prior ? $prior['completed_at'] : null;
            $lastCompletedBy = $prior ? $prior['user_id'] : null;
            $now = Database::now();

            $stmt = $this->pdo->prepare("
                UPDATE cadence_tasks SET
                    last_completed_at = ?,
                    last_completed_by_user_id = ?,
                    updated_at = ?
                WHERE tenant_id = ? AND id = ?
            ");
            $stmt->execute([$lastCompletedAt, $lastCompletedBy, $now, $tenantId, $taskId]);

            $this->pdo->commit();

            return [
                'task' => $this->getTask($tenantId, $taskId),
                'message' => 'Task completion undone.',
            ];
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Snoozes a task by setting snoozed_until timestamp
     */
    public function snoozeTask(string $tenantId, string $taskId, float $days, ?string $snoozeUntil = null): array
    {
        if (empty($snoozeUntil)) {
            $seconds = (int)($days * 86400);
            $snoozeUntil = gmdate('Y-m-d H:i:s', time() + $seconds);
        }

        $now = Database::now();
        $stmt = $this->pdo->prepare("
            UPDATE cadence_tasks SET
                snoozed_until = ?,
                updated_at = ?
            WHERE tenant_id = ? AND id = ?
        ");
        $stmt->execute([$snoozeUntil, $now, $tenantId, $taskId]);

        return $this->getTask($tenantId, $taskId);
    }

    /**
     * Soft Reset: restarts decay timer without logging a completion
     */
    public function softReset(string $tenantId, string $taskId): array
    {
        $now = Database::now();
        $stmt = $this->pdo->prepare("
            UPDATE cadence_tasks SET
                last_completed_at = ?,
                snoozed_until = NULL,
                updated_at = ?
            WHERE tenant_id = ? AND id = ?
        ");
        $stmt->execute([$now, $now, $tenantId, $taskId]);

        return $this->getTask($tenantId, $taskId);
    }

    /**
     * Deletes or archives a task
     */
    public function deleteTask(string $tenantId, string $taskId, bool $hardDelete = false): bool
    {
        if ($hardDelete) {
            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare("DELETE FROM cadence_task_completions WHERE tenant_id = ? AND task_id = ?");
            $stmt->execute([$tenantId, $taskId]);

            $stmt = $this->pdo->prepare("DELETE FROM cadence_tasks WHERE tenant_id = ? AND id = ?");
            $stmt->execute([$tenantId, $taskId]);
            $this->pdo->commit();
            return true;
        }

        $now = Database::now();
        $stmt = $this->pdo->prepare("
            UPDATE cadence_tasks SET is_archived = 1, updated_at = ? WHERE tenant_id = ? AND id = ?
        ");
        $stmt->execute([$now, $tenantId, $taskId]);
        return true;
    }

    /**
     * Gets or creates categories for a tenant
     */
    public function getCategories(string $tenantId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM cadence_categories WHERE tenant_id = ? ORDER BY sort_order ASC, name ASC
        ");
        $stmt->execute([$tenantId]);
        return $stmt->fetchAll();
    }

    public function createCategory(string $tenantId, string $name, string $color = 'emerald', string $icon = 'tag'): array
    {
        $catId = Database::uuid();
        $now = Database::now();
        $stmt = $this->pdo->prepare("
            INSERT INTO cadence_categories (id, tenant_id, name, color, icon, created_at)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$catId, $tenantId, trim($name), $color, $icon, $now]);

        return [
            'id' => $catId,
            'name' => trim($name),
            'color' => $color,
            'icon' => $icon,
        ];
    }

    /**
     * Seeds initial default categories and 10 realistic household chores across daily, weekly, quarterly, and annual cadences
     */
    public function seedDefaultCategoriesAndChores(string $tenantId, string $userId): void
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        // Default categories
        $categories = [
            ['name' => 'Kitchen', 'color' => 'amber', 'icon' => 'utensils'],
            ['name' => 'Living Area', 'color' => 'blue', 'icon' => 'home'],
            ['name' => 'Bathroom', 'color' => 'cyan', 'icon' => 'bath'],
            ['name' => 'Outdoor & Garden', 'color' => 'emerald', 'icon' => 'trees'],
            ['name' => 'Safety & Maintenance', 'color' => 'rose', 'icon' => 'shield'],
            ['name' => 'Vehicles', 'color' => 'purple', 'icon' => 'car'],
        ];

        $catMap = [];
        foreach ($categories as $idx => $c) {
            $catId = Database::uuid();
            $stmt = $this->pdo->prepare("
                INSERT INTO cadence_categories (id, tenant_id, name, color, icon, sort_order, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$catId, $tenantId, $c['name'], $c['color'], $c['icon'], $idx, $now->format('Y-m-d H:i:s')]);
            $catMap[$c['name']] = $catId;
        }

        // 10 Starter Chores across diverse time horizons (daily, semi-weekly, weekly, fortnightly, monthly, quarterly, annual)
        $starterChores = [
            [
                'title' => 'Wipe down kitchen counters & stovetop',
                'category' => 'Kitchen',
                'cadence_days' => 1.0,
                'estimated_minutes' => 10,
                'importance' => 1.0,
                'days_ago' => 1.5,
            ],
            [
                'title' => 'Empty and disinfect main trash cans',
                'category' => 'Kitchen',
                'cadence_days' => 3.5,
                'estimated_minutes' => 10,
                'importance' => 1.0,
                'days_ago' => 3.0,
            ],
            [
                'title' => 'Vacuum and mop main floors',
                'category' => 'Living Area',
                'cadence_days' => 7.0,
                'estimated_minutes' => 25,
                'importance' => 1.2,
                'days_ago' => 6.8,
            ],
            [
                'title' => 'Deep clean & scrub bathroom showers & toilets',
                'category' => 'Bathroom',
                'cadence_days' => 14.0,
                'estimated_minutes' => 35,
                'importance' => 1.2,
                'days_ago' => 16.0,
            ],
            [
                'title' => 'Clean rangehood grease filters & oven interior',
                'category' => 'Kitchen',
                'cadence_days' => 30.0,
                'estimated_minutes' => 20,
                'importance' => 1.5,
                'days_ago' => 42.0,
            ],
            [
                'title' => 'Mow lawn & edge garden borders',
                'category' => 'Outdoor & Garden',
                'cadence_days' => 14.0,
                'estimated_minutes' => 45,
                'importance' => 0.8,
                'days_ago' => 10.0,
            ],
            [
                'title' => 'Replace HVAC heat pump / furnace air filters',
                'category' => 'Safety & Maintenance',
                'cadence_days' => 90.0,
                'estimated_minutes' => 15,
                'importance' => 1.6,
                'days_ago' => 110.0,
            ],
            [
                'title' => 'Check car tire pressures & top up washer fluid',
                'category' => 'Vehicles',
                'cadence_days' => 30.0,
                'estimated_minutes' => 15,
                'importance' => 1.4,
                'days_ago' => 20.0,
            ],
            [
                'title' => 'Clean roof gutters and downspout strainers',
                'category' => 'Outdoor & Garden',
                'cadence_days' => 180.0,
                'estimated_minutes' => 60,
                'importance' => 1.5,
                'days_ago' => 140.0,
            ],
            [
                'title' => 'Test smoke alarm sirens & replace backup batteries',
                'category' => 'Safety & Maintenance',
                'cadence_days' => 365.0,
                'estimated_minutes' => 15,
                'importance' => 2.0,
                'days_ago' => 120.0,
            ],
        ];

        foreach ($starterChores as $chore) {
            $taskId = Database::uuid();
            $catId = $catMap[$chore['category']] ?? null;
            $secondsAgo = (int)($chore['days_ago'] * 86400);
            $completedAt = $now->modify("-{$secondsAgo} seconds")->format('Y-m-d H:i:s');
            
            $stmt = $this->pdo->prepare("
                INSERT INTO cadence_tasks (
                    id, tenant_id, assigned_user_id, category_id, title,
                    cadence_days, estimated_minutes, importance_weight,
                    last_completed_at, last_completed_by_user_id, snoozed_until,
                    is_archived, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, 0, ?, ?)
            ");
            $stmt->execute([
                $taskId,
                $tenantId,
                null, // Household shared pool
                $catId,
                $chore['title'],
                $chore['cadence_days'],
                $chore['estimated_minutes'],
                $chore['importance'],
                $completedAt,
                $userId,
                $completedAt,
                $now->format('Y-m-d H:i:s')
            ]);
        }
    }
}
