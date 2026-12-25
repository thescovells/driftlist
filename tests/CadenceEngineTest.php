<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Engine/CadenceEngine.php';

use Cadence\Engine\CadenceEngine;

function assertAlmostEquals(float $expected, float $actual, float $tolerance = 0.05, string $message = ''): void {
    if (abs($expected - $actual) > $tolerance) {
        echo "❌ FAIL: $message - Expected $expected, got $actual\n";
        exit(1);
    }
    echo "✅ PASS: $message (got $actual, expected ~$expected)\n";
}

function assertTrue(bool $condition, string $message = ''): void {
    if (!$condition) {
        echo "❌ FAIL: $message\n";
        exit(1);
    }
    echo "✅ PASS: $message\n";
}

echo "=== Running Cadence Engine Mathematical Tests ===\n\n";

$now = new DateTimeImmutable('2026-01-01 12:00:00', new DateTimeZone('UTC'));

// Test 1: Daily Task (1d) Overdue 4d (Elapsed = 5d)
$dailyTask = [
    'cadence_days' => 1.0,
    'estimated_minutes' => 15,
    'importance_weight' => 1.0,
    'created_at' => $now->modify('-5 days')->format('Y-m-d H:i:s'),
];
$resultDaily = CadenceEngine::calculatePriorityScore($dailyTask, $now);
assertAlmostEquals(5.00, $resultDaily['urgency_ratio'], 0.05, 'Daily Task (1d) Overdue 4d Urgency Ratio');
assertTrue($resultDaily['status'] === 'critical', 'Daily Task is Critical');

// Test 2: Weekly Task (7d) Overdue 7d (Elapsed = 14d)
$weeklyTask = [
    'cadence_days' => 7.0,
    'estimated_minutes' => 15,
    'importance_weight' => 1.0,
    'created_at' => $now->modify('-14 days')->format('Y-m-d H:i:s'),
];
$resultWeekly = CadenceEngine::calculatePriorityScore($weeklyTask, $now);
assertAlmostEquals(2.63, $resultWeekly['urgency_ratio'], 0.05, 'Weekly Task (7d) Overdue 7d Urgency Ratio');

// Test 3: Quarterly Task (90d) Overdue 21d (Elapsed = 111d)
$quarterlyTask = [
    'cadence_days' => 90.0,
    'estimated_minutes' => 15,
    'importance_weight' => 1.0,
    'created_at' => $now->modify('-111 days')->format('Y-m-d H:i:s'),
];
$resultQuarterly = CadenceEngine::calculatePriorityScore($quarterlyTask, $now);
assertAlmostEquals(1.72, $resultQuarterly['urgency_ratio'], 0.05, 'Quarterly Task (90d) Overdue 21d Urgency Ratio');

// Test 4: Annual Task (365d) Overdue 35d (Elapsed = 400d)
$annualTask = [
    'cadence_days' => 365.0,
    'estimated_minutes' => 15,
    'importance_weight' => 1.0,
    'created_at' => $now->modify('-400 days')->format('Y-m-d H:i:s'),
];
$resultAnnual = CadenceEngine::calculatePriorityScore($annualTask, $now);
assertAlmostEquals(1.42, $resultAnnual['urgency_ratio'], 0.05, 'Annual Task (365d) Overdue 35d Urgency Ratio');

// Test 5: Fresh Annual Task (365d) due in 304 days vs Approaching Task (21d) due in 3 days
$annualFreshTask = [
    'cadence_days' => 365.0,
    'estimated_minutes' => 15,
    'importance_weight' => 2.0, // High importance
    'created_at' => $now->modify('-61 days')->format('Y-m-d H:i:s'),
];
$resultAnnualFresh = CadenceEngine::calculatePriorityScore($annualFreshTask, $now);

$approachingTask = [
    'cadence_days' => 21.0,
    'estimated_minutes' => 40,
    'importance_weight' => 1.2,
    'created_at' => $now->modify('-18 days')->format('Y-m-d H:i:s'),
];
$resultApproaching = CadenceEngine::calculatePriorityScore($approachingTask, $now);

assertTrue(
    $resultApproaching['priority_score'] > $resultAnnualFresh['priority_score'],
    "Task due in 3 days (Score: {$resultApproaching['priority_score']}) ranks higher than task due in 304 days (Score: {$resultAnnualFresh['priority_score']})"
);
assertTrue($resultAnnualFresh['status'] === 'fresh', 'Annual task due in 304 days is Fresh');
assertTrue($resultApproaching['status'] === 'approaching', '21d task due in 3 days is Approaching');

// Test 6: Asymptotic Saturation Curve (Plateaus at 10.0 for extreme backlog)
$extremelyOverdue = [
    'cadence_days' => 1.0,
    'estimated_minutes' => 15,
    'importance_weight' => 2.0,
    'created_at' => $now->modify('-100 days')->format('Y-m-d H:i:s'),
];
$resultSaturated = CadenceEngine::calculatePriorityScore($extremelyOverdue, $now);
assertTrue($resultSaturated['priority_score'] <= 10.0, 'Saturation cap <= 10.0');
assertTrue($resultSaturated['priority_score'] >= 9.9, 'Saturation approaches 10.0 under extreme overdue');

// Test 7: Snooze Offset
$snoozedTask = [
    'cadence_days' => 7.0,
    'estimated_minutes' => 15,
    'importance_weight' => 1.0,
    'created_at' => $now->modify('-14 days')->format('Y-m-d H:i:s'),
    'snoozed_until' => $now->modify('+7 days')->format('Y-m-d H:i:s'),
];
$resultSnoozed = CadenceEngine::calculatePriorityScore($snoozedTask, $now);
assertTrue($resultSnoozed['is_snoozed'], 'Task is recognized as snoozed');
assertTrue($resultSnoozed['urgency_ratio'] < $resultWeekly['urgency_ratio'], 'Snoozed task urgency is suppressed');

// Test 8: Grace Period Thresholds (30%)
$gracePeriodCheck1 = CadenceEngine::evaluateCompletionGracePeriod(10.0, 2.0); // 2 days is 20% (< 30%)
assertTrue($gracePeriodCheck1['is_minor_touch_up'], '2d on 10d cadence is minor touch-up');
assertTrue(!$gracePeriodCheck1['advances_anchor'], 'Minor touch-up does not advance anchor');

$gracePeriodCheck2 = CadenceEngine::evaluateCompletionGracePeriod(10.0, 4.0); // 4 days is 40% (>= 30%)
assertTrue(!$gracePeriodCheck2['is_minor_touch_up'], '4d on 10d cadence is full reset');
assertTrue($gracePeriodCheck2['advances_anchor'], 'Full reset advances anchor');

// Test 9: Adaptive Recurrence Tuning
$tuned = CadenceEngine::tuneAdaptiveCadence(10.0, 20.0, 0.15); // 10 + 0.15 * 10 = 11.5
assertAlmostEquals(11.5, $tuned, 0.1, 'Adaptive Recurrence Tuning');

echo "\n✨ All Cadence Engine tests passed successfully!\n";
