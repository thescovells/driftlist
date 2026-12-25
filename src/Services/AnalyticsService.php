<?php
declare(strict_types=1);

namespace Cadence\Services;

use Cadence\Database\Database;
use PDO;
use DateTimeImmutable;
use DateTimeZone;

class AnalyticsService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getPdo();
    }

    /**
     * Gathers high-level household statistics, streaks, leaderboards, and recent activity
     */
    public function getHouseholdStats(string $tenantId): array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $sevenDaysAgo = $now->modify('-7 days')->format('Y-m-d H:i:s');
        $thirtyDaysAgo = $now->modify('-30 days')->format('Y-m-d H:i:s');

        // 1. Total active chores and category counts
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) as total_tasks,
                   COALESCE(SUM(estimated_minutes), 0) as total_effort_minutes
            FROM cadence_tasks
            WHERE tenant_id = ? AND is_archived = 0
        ");
        $stmt->execute([$tenantId]);
        $taskSummary = $stmt->fetch();

        // 2. Completions in last 7 and 30 days
        $stmt = $this->pdo->prepare("
            SELECT 
                COUNT(*) as completions_all_time,
                COALESCE(SUM(CASE WHEN completed_at >= ? THEN 1 ELSE 0 END), 0) as completions_last_7_days,
                COALESCE(SUM(CASE WHEN completed_at >= ? THEN 1 ELSE 0 END), 0) as completions_last_30_days
            FROM cadence_task_completions
            WHERE tenant_id = ?
        ");
        $stmt->execute([$sevenDaysAgo, $thirtyDaysAgo, $tenantId]);
        $compSummary = $stmt->fetch();

        // 3. Family Member Contribution / Leaderboard
        $stmt = $this->pdo->prepare("
            SELECT u.id, u.display_name, u.avatar_color,
                   COUNT(tc.id) as completion_count,
                   COALESCE(SUM(t.estimated_minutes), 0) as total_effort_minutes
            FROM cadence_tenant_users tu
            JOIN cadence_users u ON u.id = tu.user_id
            LEFT JOIN cadence_task_completions tc ON tc.user_id = u.id AND tc.tenant_id = ? AND tc.completed_at >= ?
            LEFT JOIN cadence_tasks t ON t.id = tc.task_id
            WHERE tu.tenant_id = ?
            GROUP BY u.id, u.display_name, u.avatar_color
            ORDER BY completion_count DESC, total_effort_minutes DESC
        ");
        $stmt->execute([$tenantId, $thirtyDaysAgo, $tenantId]);
        $leaderboard = $stmt->fetchAll();

        // 4. Activity Stream (Last 20 completions)
        $stmt = $this->pdo->prepare("
            SELECT tc.id as completion_id, tc.completed_at, tc.entry_type, tc.notes,
                   t.id as task_id, t.title as task_title, t.estimated_minutes, t.cadence_days,
                   c.name as category_name, c.color as category_color,
                   u.display_name as user_name, u.avatar_color as user_avatar
            FROM cadence_task_completions tc
            JOIN cadence_tasks t ON t.id = tc.task_id
            LEFT JOIN cadence_categories c ON c.id = t.category_id
            LEFT JOIN cadence_users u ON u.id = tc.user_id
            WHERE tc.tenant_id = ?
            ORDER BY tc.completed_at DESC
            LIMIT 20
        ");
        $stmt->execute([$tenantId]);
        $activityStream = $stmt->fetchAll();

        // 5. Calculate Household Streak (Consecutive days with at least 1 completed chore)
        $stmt = $this->pdo->prepare("
            SELECT DISTINCT SUBSTR(completed_at, 1, 10) as comp_date
            FROM cadence_task_completions
            WHERE tenant_id = ?
            ORDER BY comp_date DESC
            LIMIT 60
        ");
        $stmt->execute([$tenantId]);
        $completedDates = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $streak = 0;
        $checkDate = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        
        $todayStr = $checkDate->format('Y-m-d');
        $yesterdayStr = $checkDate->modify('-1 day')->format('Y-m-d');

        if (!in_array($todayStr, $completedDates, true) && !in_array($yesterdayStr, $completedDates, true)) {
            $streak = 0;
        } else {
            $curr = in_array($todayStr, $completedDates, true) ? $checkDate : $checkDate->modify('-1 day');
            while (in_array($curr->format('Y-m-d'), $completedDates, true)) {
                $streak++;
                $curr = $curr->modify('-1 day');
            }
        }

        return [
            'total_active_tasks' => (int)($taskSummary['total_tasks'] ?? 0),
            'total_effort_minutes' => (int)($taskSummary['total_effort_minutes'] ?? 0),
            'completions_7_days' => (int)($compSummary['completions_last_7_days'] ?? 0),
            'completions_30_days' => (int)($compSummary['completions_last_30_days'] ?? 0),
            'current_streak_days' => $streak,
            'leaderboard' => $leaderboard,
            'activity_stream' => $activityStream,
        ];
    }
}
