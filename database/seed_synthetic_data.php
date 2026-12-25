<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Database/Database.php';
require_once dirname(__DIR__) . '/src/Engine/CadenceEngine.php';
require_once dirname(__DIR__) . '/src/Services/TaskService.php';

use Cadence\Database\Database;

$config = require dirname(__DIR__) . '/config/config.php';
Database::init($config);
$pdo = Database::getPdo();

$userEmail = getenv('SEED_USER_EMAIL') ?: 'alex@example.com';
$stmt = $pdo->prepare("SELECT id, display_name FROM cadence_users WHERE email = ?");
$stmt->execute([$userEmail]);
$user = $stmt->fetch();

if (!$user) {
    echo "User $userEmail not found!\n";
    exit(1);
}

$userId = $user['id'];
$userName = $user['display_name'];

// Get user's household
$stmt = $pdo->prepare("
    SELECT t.id, t.name 
    FROM cadence_tenant_users tu 
    JOIN cadence_tenants t ON t.id = tu.tenant_id 
    WHERE tu.user_id = ? 
    LIMIT 1
");
$stmt->execute([$userId]);
$tenant = $stmt->fetch();

if (!$tenant) {
    echo "Household for $userEmail not found!\n";
    exit(1);
}

$tenantId = $tenant['id'];
$tenantName = $tenant['name'];

echo "Seeding synthetic family data for {$userName} in household '{$tenantName}' (Tenant ID: {$tenantId})...\n";

$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

// 1. Add extra family members to the household for collaboration & analytics
$familyMembers = [
    [
        'email' => 'jordan@example.com',
        'name' => 'Jordan',
        'color' => '#ec4899',
        'role' => 'admin',
    ],
    [
        'email' => 'sam@example.com',
        'name' => 'Sam',
        'color' => '#8b5cf6',
        'role' => 'member',
    ],
    [
        'email' => 'riley@example.com',
        'name' => 'Riley',
        'color' => '#f59e0b',
        'role' => 'member',
    ],
];

$memberIds = [$userId];
$memberNames = [$userId => $userName];

foreach ($familyMembers as $fm) {
    // Check if user exists
    $stmt = $pdo->prepare("SELECT id FROM cadence_users WHERE email = ?");
    $stmt->execute([$fm['email']]);
    $existing = $stmt->fetch();

    if ($existing) {
        $fmId = $existing['id'];
    } else {
        $fmId = Database::uuid();
        $stmt = $pdo->prepare("
            INSERT INTO cadence_users (id, email, password_hash, display_name, avatar_color, created_at)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $fmId,
            $fm['email'],
            password_hash('family123', PASSWORD_DEFAULT),
            $fm['name'],
            $fm['color'],
            $now->modify('-30 days')->format('Y-m-d H:i:s'),
        ]);
    }

    $memberIds[] = $fmId;
    $memberNames[$fmId] = $fm['name'];

    // Ensure member of tenant
    $stmt = $pdo->prepare("SELECT role FROM cadence_tenant_users WHERE tenant_id = ? AND user_id = ?");
    $stmt->execute([$tenantId, $fmId]);
    if (!$stmt->fetch()) {
        $stmt = $pdo->prepare("
            INSERT INTO cadence_tenant_users (tenant_id, user_id, role, created_at)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$tenantId, $fmId, $fm['role'], $now->modify('-30 days')->format('Y-m-d H:i:s')]);
    }
}

// 2. Fetch or create Categories
$categories = [
    'Kitchen' => ['color' => 'amber', 'icon' => 'utensils'],
    'Living Area' => ['color' => 'blue', 'icon' => 'home'],
    'Bathroom' => ['color' => 'cyan', 'icon' => 'bath'],
    'Bedrooms' => ['color' => 'pink', 'icon' => 'bed'],
    'Outdoor & Garden' => ['color' => 'emerald', 'icon' => 'trees'],
    'Safety & Maintenance' => ['color' => 'rose', 'icon' => 'shield'],
    'Vehicles' => ['color' => 'purple', 'icon' => 'car'],
    'Pets' => ['color' => 'indigo', 'icon' => 'paw'],
    'Admin & Tech' => ['color' => 'slate', 'icon' => 'laptop'],
];

$catMap = [];
foreach ($categories as $catName => $meta) {
    $stmt = $pdo->prepare("SELECT id FROM cadence_categories WHERE tenant_id = ? AND name = ?");
    $stmt->execute([$tenantId, $catName]);
    $catRow = $stmt->fetch();
    if ($catRow) {
        $catMap[$catName] = $catRow['id'];
    } else {
        $catId = Database::uuid();
        $stmt = $pdo->prepare("
            INSERT INTO cadence_categories (id, tenant_id, name, color, icon, sort_order, created_at)
            VALUES (?, ?, ?, ?, ?, 0, ?)
        ");
        $stmt->execute([$catId, $tenantId, $catName, $meta['color'], $meta['icon'], $now->format('Y-m-d H:i:s')]);
        $catMap[$catName] = $catId;
    }
}

// 3. Clear existing tasks & completions for a clean, rich synthetic dataset
$pdo->beginTransaction();
$stmt = $pdo->prepare("DELETE FROM cadence_task_completions WHERE tenant_id = ?");
$stmt->execute([$tenantId]);
$stmt = $pdo->prepare("DELETE FROM cadence_tasks WHERE tenant_id = ?");
$stmt->execute([$tenantId]);

// 4. Diverse synthetic task definitions spanning all urgency levels & cadences
$tasksToSeed = [
    // CRITICAL / OVERDUE CHORES
    [
        'title' => 'Deep clean oven interior & degrease racks',
        'category' => 'Kitchen',
        'cadence_days' => 30.0,
        'estimated_minutes' => 45,
        'importance' => 1.8,
        'assignee' => $userId,
        'days_ago' => 48.0,
    ],
    [
        'title' => 'Replace HVAC heat pump / furnace air filters',
        'category' => 'Safety & Maintenance',
        'cadence_days' => 90.0,
        'estimated_minutes' => 15,
        'importance' => 1.9,
        'assignee' => $userId,
        'days_ago' => 118.0,
    ],
    [
        'title' => 'Descale espresso coffee machine with solution',
        'category' => 'Kitchen',
        'cadence_days' => 30.0,
        'estimated_minutes' => 20,
        'importance' => 1.5,
        'assignee' => $memberIds[1], // Jordan
        'days_ago' => 42.0,
    ],
    [
        'title' => 'Scrub master shower grout & remove limescale',
        'category' => 'Bathroom',
        'cadence_days' => 14.0,
        'estimated_minutes' => 30,
        'importance' => 1.4,
        'assignee' => null, // Shared
        'days_ago' => 20.0,
    ],

    // DUE TODAY / IMMINENT
    [
        'title' => 'Vacuum main rugs & mop hardwood floors',
        'category' => 'Living Area',
        'cadence_days' => 7.0,
        'estimated_minutes' => 25,
        'importance' => 1.2,
        'assignee' => $memberIds[2], // Sam
        'days_ago' => 7.2,
    ],
    [
        'title' => 'Take out recycling & organic compost bins to curb',
        'category' => 'Outdoor & Garden',
        'cadence_days' => 7.0,
        'estimated_minutes' => 10,
        'importance' => 1.6,
        'assignee' => $memberIds[3], // Riley
        'days_ago' => 6.9,
    ],
    [
        'title' => 'Wipe down kitchen quartz countertops & induction cooktop',
        'category' => 'Kitchen',
        'cadence_days' => 1.0,
        'estimated_minutes' => 10,
        'importance' => 1.0,
        'assignee' => $userId,
        'days_ago' => 1.1,
    ],
    [
        'title' => 'Empty robotic vacuum dustbin & clean roller brush',
        'category' => 'Living Area',
        'cadence_days' => 3.5,
        'estimated_minutes' => 10,
        'importance' => 1.1,
        'assignee' => $memberIds[2], // Sam
        'days_ago' => 3.6,
    ],

    // APPROACHING
    [
        'title' => 'Wash and rotate all bedsheets & pillowcases',
        'category' => 'Bedrooms',
        'cadence_days' => 14.0,
        'estimated_minutes' => 30,
        'importance' => 1.3,
        'assignee' => $memberIds[1], // Jordan
        'days_ago' => 12.0,
    ],
    [
        'title' => 'Mow front lawn & edge flower borders',
        'category' => 'Outdoor & Garden',
        'cadence_days' => 14.0,
        'estimated_minutes' => 45,
        'importance' => 1.0,
        'assignee' => $userId,
        'days_ago' => 11.5,
    ],
    [
        'title' => 'Deep wash family dog (Finn) & clip nails',
        'category' => 'Pets',
        'cadence_days' => 21.0,
        'estimated_minutes' => 40,
        'importance' => 1.2,
        'assignee' => $memberIds[3], // Riley
        'days_ago' => 17.0,
    ],
    [
        'title' => 'Check family car tire pressure & top up washer fluid',
        'category' => 'Vehicles',
        'cadence_days' => 30.0,
        'estimated_minutes' => 15,
        'importance' => 1.4,
        'assignee' => $userId,
        'days_ago' => 24.0,
    ],

    // FRESH / RECENTLY COMPLETED
    [
        'title' => 'Water all indoor potted plants & fiddle leaf fig',
        'category' => 'Living Area',
        'cadence_days' => 7.0,
        'estimated_minutes' => 15,
        'importance' => 0.9,
        'assignee' => $memberIds[1], // Jordan
        'days_ago' => 1.5,
    ],
    [
        'title' => 'Clean dishwasher bottom filter & wipe rubber gasket',
        'category' => 'Kitchen',
        'cadence_days' => 30.0,
        'estimated_minutes' => 15,
        'importance' => 1.2,
        'assignee' => $userId,
        'days_ago' => 5.0,
    ],
    [
        'title' => 'Clean roof gutters & clear downspout strainers',
        'category' => 'Outdoor & Garden',
        'cadence_days' => 180.0,
        'estimated_minutes' => 60,
        'importance' => 1.5,
        'assignee' => $userId,
        'days_ago' => 45.0,
    ],
    [
        'title' => 'Test smoke alarm sirens & replace 9V backup batteries',
        'category' => 'Safety & Maintenance',
        'cadence_days' => 365.0,
        'estimated_minutes' => 15,
        'importance' => 2.0,
        'assignee' => $userId,
        'days_ago' => 60.0,
    ],
    [
        'title' => 'Backup family photos & sync NAS hard drives',
        'category' => 'Admin & Tech',
        'cadence_days' => 30.0,
        'estimated_minutes' => 20,
        'importance' => 1.7,
        'assignee' => $userId,
        'days_ago' => 8.0,
    ],
    [
        'title' => 'Power wash outdoor deck & patio furniture',
        'category' => 'Outdoor & Garden',
        'cadence_days' => 180.0,
        'estimated_minutes' => 90,
        'importance' => 1.0,
        'assignee' => $userId,
        'days_ago' => 30.0,
    ],
];

$createdTaskIds = [];

foreach ($tasksToSeed as $t) {
    $taskId = Database::uuid();
    $catId = $catMap[$t['category']] ?? null;
    $secondsAgo = (int)($t['days_ago'] * 86400);
    $completedAt = $now->modify("-{$secondsAgo} seconds")->format('Y-m-d H:i:s');
    $assignedUser = $t['assignee'];
    $lastCompletedBy = $assignedUser ?: $userId;

    $stmt = $pdo->prepare("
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
        $assignedUser,
        $catId,
        $t['title'],
        $t['cadence_days'],
        $t['estimated_minutes'],
        $t['importance'],
        $completedAt,
        $lastCompletedBy,
        $completedAt,
        $now->format('Y-m-d H:i:s')
    ]);

    $createdTaskIds[$t['title']] = $taskId;
}

// 5. Generate a rich 30-day completion log history to populate streaks, leaderboard, and activity stream
$historyLogs = [
    // Today
    ['title' => 'Water all indoor potted plants & fiddle leaf fig', 'hours_ago' => 2, 'user' => $memberIds[1], 'notes' => 'Gave them plant food too'],
    ['title' => 'Wipe down kitchen quartz countertops & induction cooktop', 'hours_ago' => 6, 'user' => $userId, 'notes' => 'Sparkling clean'],
    
    // Yesterday (1 day ago)
    ['title' => 'Take out recycling & organic compost bins to curb', 'hours_ago' => 28, 'user' => $memberIds[3], 'notes' => 'Bins put on curb'],
    ['title' => 'Empty robotic vacuum dustbin & clean roller brush', 'hours_ago' => 32, 'user' => $memberIds[2], 'notes' => 'All clear'],
    
    // 2 days ago
    ['title' => 'Wipe down kitchen quartz countertops & induction cooktop', 'hours_ago' => 50, 'user' => $userId, 'notes' => null],
    
    // 3 days ago
    ['title' => 'Clean dishwasher bottom filter & wipe rubber gasket', 'hours_ago' => 74, 'user' => $userId, 'notes' => 'Rinsed in hot soapy water'],
    
    // 4 days ago
    ['title' => 'Vacuum main rugs & mop hardwood floors', 'hours_ago' => 98, 'user' => $memberIds[2], 'notes' => 'Did the hallway too'],
    
    // 5 days ago (Active 5-day continuous streak!)
    ['title' => 'Wash and rotate all bedsheets & pillowcases', 'hours_ago' => 122, 'user' => $memberIds[1], 'notes' => 'Fresh lavender sheets'],
    
    // Older entries across the month
    ['title' => 'Backup family photos & sync NAS hard drives', 'hours_ago' => 192, 'user' => $userId, 'notes' => 'Synced 120GB photos'],
    ['title' => 'Check family car tire pressure & top up washer fluid', 'hours_ago' => 250, 'user' => $userId, 'notes' => '36 PSI on all 4 tires'],
    ['title' => 'Deep wash family dog (Finn) & clip nails', 'hours_ago' => 312, 'user' => $memberIds[3], 'notes' => 'Finn was very good'],
    ['title' => 'Empty robotic vacuum dustbin & clean roller brush', 'hours_ago' => 360, 'user' => $memberIds[2], 'notes' => null],
    ['title' => 'Vacuum main rugs & mop hardwood floors', 'hours_ago' => 432, 'user' => $memberIds[1], 'notes' => null],
    ['title' => 'Water all indoor potted plants & fiddle leaf fig', 'hours_ago' => 504, 'user' => $memberIds[1], 'notes' => null],
    ['title' => 'Take out recycling & organic compost bins to curb', 'hours_ago' => 528, 'user' => $memberIds[3], 'notes' => null],
    ['title' => 'Power wash outdoor deck & patio furniture', 'hours_ago' => 624, 'user' => $userId, 'notes' => 'Deck looks brand new'],
];

foreach ($historyLogs as $log) {
    if (!isset($createdTaskIds[$log['title']])) continue;
    $taskId = $createdTaskIds[$log['title']];
    $compId = Database::uuid();
    $completedTime = $now->modify("-{$log['hours_ago']} hours")->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare("
        INSERT INTO cadence_task_completions (
            id, tenant_id, task_id, user_id, completed_at, entry_type, notes, created_at
        ) VALUES (?, ?, ?, ?, ?, 'COMPLETED', ?, ?)
    ");
    $stmt->execute([
        $compId,
        $tenantId,
        $taskId,
        $log['user'],
        $completedTime,
        $log['notes'],
        $completedTime
    ]);
}

$pdo->commit();

echo "\n✨ Successfully generated synthetic data for '{$tenantName}':\n";
echo " - 18 realistic household chores across daily, weekly, monthly, quarterly, and annual horizons\n";
echo " - 4 household members (Alex, Jordan, Sam, Riley)\n";
echo " - 16 completed chore records powering a 5-day active streak and family leaderboard\n";
echo " - Categories: Kitchen, Living Area, Bathroom, Bedrooms, Outdoor & Garden, Safety, Vehicles, Pets, Admin\n";
