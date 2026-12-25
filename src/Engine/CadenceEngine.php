<?php
declare(strict_types=1);

namespace Cadence\Engine;

use DateTimeInterface;
use DateTimeImmutable;

/**
 * Cadence-Based Dynamic Prioritization Engine
 * Grounded in Operations Research, OS Aging, and Cognitive Psychology.
 */
class CadenceEngine
{
    public const DEFAULT_GAMMA = 0.75;
    public const DEFAULT_EFFORT_BASELINE = 15.0;
    public const S_MAX = 10.0;
    public const S_K = 0.5;
    public const S_0 = 3.0;
    public const GRACE_PERIOD_THRESHOLD = 0.30;
    public const ADAPTIVE_ALPHA = 0.15;

    /**
     * Calculates the dynamic priority score and decay metadata for a task
     *
     * @param array $task Task data containing:
     *   - cadence_days (float)
     *   - estimated_minutes (int)
     *   - importance_weight (float)
     *   - last_completed_at (string|null)
     *   - created_at (string)
     *   - snoozed_until (string|null)
     * @param DateTimeInterface|null $now Reference timestamp (defaults to current UTC)
     * @return array Calculated metrics
     */
    public static function calculatePriorityScore(array $task, ?DateTimeInterface $now = null): array
    {
        $now = $now ?? new DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $nowTimestamp = $now->getTimestamp();

        // 1. Determine anchor timestamp (last completion or creation)
        $anchorStr = !empty($task['last_completed_at']) ? $task['last_completed_at'] : ($task['created_at'] ?? 'now');
        $anchorDate = new DateTimeImmutable($anchorStr, new \DateTimeZone('UTC'));
        $anchorTimestamp = $anchorDate->getTimestamp();

        $elapsedSeconds = max(0, $nowTimestamp - $anchorTimestamp);
        $daysElapsed = $elapsedSeconds / 86400.0;

        // 2. Apply Snooze Offset if active
        $isSnoozed = false;
        $effectiveDaysElapsed = $daysElapsed;
        if (!empty($task['snoozed_until'])) {
            $snoozeDate = new DateTimeImmutable($task['snoozed_until'], new \DateTimeZone('UTC'));
            $snoozeTimestamp = $snoozeDate->getTimestamp();
            if ($snoozeTimestamp > $nowTimestamp) {
                $isSnoozed = true;
                $snoozeRemainingDays = ($snoozeTimestamp - $nowTimestamp) / 86400.0;
                $effectiveDaysElapsed = max(0.0, $daysElapsed - $snoozeRemainingDays);
            }
        }

        $cadenceDays = max(0.1, (float)($task['cadence_days'] ?? 1.0));
        $estimatedMinutes = max(1, (int)($task['estimated_minutes'] ?? 15));
        $importanceWeight = max(0.5, min(2.0, (float)($task['importance_weight'] ?? 1.0)));

        // 3. Power-law frequency normalization:
        // When not overdue (effectiveDaysElapsed <= cadenceDays), urgency scales linearly with decay progress: U = delta_t / T
        // When overdue (effectiveDaysElapsed > cadenceDays), overdue time accelerates via power-law: U = 1.0 + (delta_t - T) / (T ^ gamma)
        $gamma = self::DEFAULT_GAMMA;
        if ($effectiveDaysElapsed <= $cadenceDays) {
            $urgencyRatio = $effectiveDaysElapsed / $cadenceDays;
        } else {
            $overdueDays = $effectiveDaysElapsed - $cadenceDays;
            $urgencyRatio = 1.0 + ($overdueDays / pow($cadenceDays, $gamma));
        }

        // 4. Effort dampening factor: sqrt(E / 15)
        $effortFactor = sqrt($estimatedMinutes / self::DEFAULT_EFFORT_BASELINE);

        // 5. Base priority score: S = (U * W) / effortFactor
        $baseScore = ($urgencyRatio * $importanceWeight) / max(0.1, $effortFactor);

        // 6. Asymptotic Logistic Saturation Curve with S(0) = 0
        // Prevents list paralysis by capping runaway overdue tasks at S_max = 10.0 while keeping fresh tasks near 0.0
        if ($baseScore <= 2.0) {
            $priorityScore = $baseScore;
        } else {
            $priorityScore = 2.0 + (self::S_MAX - 2.0) * (1.0 - exp(-($baseScore - 2.0) / (self::S_MAX - 2.0)));
        }

        // 7. Status classification based on Urgency Ratio
        $status = 'fresh';
        if ($urgencyRatio >= 2.0) {
            $status = 'critical';
        } elseif ($urgencyRatio >= 1.0) {
            $status = 'due';
        } elseif ($urgencyRatio >= 0.75) {
            $status = 'approaching';
        }

        // 8. Decay Meter Percentage and Overdue metrics
        $decayPercent = min(100.0, ($daysElapsed / $cadenceDays) * 100.0);
        $rawDecayRatio = ($daysElapsed / $cadenceDays);
        $daysUntilDue = $cadenceDays - $daysElapsed;
        $isOverdue = $daysElapsed >= $cadenceDays;

        return [
            'urgency_ratio' => round($urgencyRatio, 4),
            'priority_score' => round($priorityScore, 2),
            'raw_base_score' => round($baseScore, 4),
            'days_elapsed' => round($daysElapsed, 2),
            'effective_days_elapsed' => round($effectiveDaysElapsed, 2),
            'status' => $status,
            'decay_percent' => round($decayPercent, 1),
            'raw_decay_ratio' => round($rawDecayRatio, 3),
            'is_overdue' => $isOverdue,
            'days_until_due' => round($daysUntilDue, 1),
            'is_snoozed' => $isSnoozed,
        ];
    }

    /**
     * Determines whether an early completion qualifies as a Minor Touch-Up vs Full Reset
     *
     * @param float $cadenceDays Target interval in days
     * @param float $daysElapsed Days elapsed since last anchor
     * @return array [bool $isMinorTouchUp, bool $advancesAnchor]
     */
    public static function evaluateCompletionGracePeriod(float $cadenceDays, float $daysElapsed): array
    {
        $threshold = self::GRACE_PERIOD_THRESHOLD * $cadenceDays;
        $isEarly = $daysElapsed < $cadenceDays;
        $isMinorTouchUp = $isEarly && ($daysElapsed < $threshold);

        return [
            'is_minor_touch_up' => $isMinorTouchUp,
            'advances_anchor' => !$isMinorTouchUp, // Advances anchor unless it's a minor touch-up (< 30% of interval)
            'threshold_days' => round($threshold, 2),
        ];
    }

    /**
     * Calculates adaptive recurrence interval auto-tuning (FSRS-inspired)
     *
     * @param float $currentCadence Current interval in days
     * @param float $actualInterval Actual elapsed days at completion
     * @param float $alpha Learning rate (default 0.15)
     * @return float New suggested cadence in days
     */
    public static function tuneAdaptiveCadence(float $currentCadence, float $actualInterval, float $alpha = self::ADAPTIVE_ALPHA): float
    {
        $newCadence = $currentCadence + $alpha * ($actualInterval - $currentCadence);
        return max(0.5, round($newCadence, 1));
    }

    /**
     * Generates a Focus Queue for a given Daily Effort Capacity Budget
     *
     * @param array $scoredTasks List of tasks with priority_score and estimated_minutes
     * @param int $capacityMinutes Budget in minutes (e.g. 15, 45, 90)
     * @return array Selected focus tasks fitting within or closest to the budget
     */
    public static function generateFocusQueue(array $scoredTasks, int $capacityMinutes): array
    {
        // Sort descending by priority score
        usort($scoredTasks, fn($a, $b) => ($b['priority_score'] <=> $a['priority_score']));

        $focusQueue = [];
        $accumulatedMinutes = 0;

        foreach ($scoredTasks as $task) {
            $effort = (int)($task['estimated_minutes'] ?? 15);
            if ($accumulatedMinutes + $effort <= $capacityMinutes || empty($focusQueue)) {
                $focusQueue[] = $task;
                $accumulatedMinutes += $effort;
            }
            if ($accumulatedMinutes >= $capacityMinutes) {
                break;
            }
        }

        return [
            'tasks' => $focusQueue,
            'total_minutes' => $accumulatedMinutes,
            'capacity_budget' => $capacityMinutes,
        ];
    }
}
