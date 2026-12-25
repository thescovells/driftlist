<?php
declare(strict_types=1);

/**
 * Driftlist Application Configuration
 * Automatically loads shared scovell.xyz DB credentials from ../../api/db-config.php when present.
 * Supports optional .env overrides for standalone / local SQLite development.
 */

// 1. Load shared scovell.xyz DB config when hosted on scovell.xyz
$sharedDbConfig = dirname(__DIR__, 2) . '/api/db-config.php';
$hasSharedDb = is_file($sharedDbConfig);
if ($hasSharedDb) {
    require_once $sharedDbConfig;
}

// 2. Simple .env parser if file exists (gitignored; overrides defaults)
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line) || str_starts_with($line, '#')) {
            continue;
        }
        if (str_contains($line, '=')) {
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value, " \t\n\r\0\x0B\"'");
            if (!array_key_exists($key, $_ENV)) {
                $_ENV[$key] = $value;
                putenv("$key=$value");
            }
        }
    }
}

// Auto-detect base path if not explicitly provided (e.g. /driftlist/ or /)
$scriptDir = dirname($_SERVER['SCRIPT_NAME'] ?? '');
$scriptDir = str_replace('\\', '/', $scriptDir);
$autoBasePath = preg_replace('#/public$#', '', $scriptDir);
$autoBasePath = rtrim($autoBasePath, '/') . '/';
if ($autoBasePath === '//') $autoBasePath = '/';

$defaultDriver = $hasSharedDb ? 'mysql' : 'sqlite';

return [
    'app' => [
        'name' => getenv('APP_NAME') ?: 'Driftlist',
        'prefix' => getenv('APP_PREFIX') ?: 'driftlist',
        'env' => getenv('APP_ENV') ?: ($hasSharedDb ? 'production' : 'development'),
        'url' => getenv('APP_URL') ?: 'https://scovell.xyz/driftlist',
        'base_path' => getenv('APP_BASE_PATH') ?: $autoBasePath,
        'secret' => getenv('APP_SECRET') ?: hash('sha256', (defined('DB_PASS') ? DB_PASS : __DIR__) . '|driftlist_scovell_v1'),
        'session_name' => 'driftlist_session',
        'cookie_name' => 'driftlist_session',
        'session_lifetime' => 86400 * 30, // 30 days
    ],
    'db' => [
        'driver' => getenv('DB_DRIVER') ?: $defaultDriver,
        'prefix' => getenv('DB_PREFIX') ?: 'cadence_',

        'mysql' => [
            'host' => getenv('DB_HOST') ?: (defined('DB_HOST') ? DB_HOST : 'localhost'),
            'port' => (int)(getenv('DB_PORT') ?: 3306),
            'database' => getenv('DB_DATABASE') ?: (defined('DB_NAME') ? DB_NAME : 'scovell'),
            'username' => getenv('DB_USERNAME') ?: (defined('DB_USER') ? DB_USER : ''),
            'password' => getenv('DB_PASSWORD') ?: (defined('DB_PASS') ? DB_PASS : ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ],

        'sqlite' => [
            'database' => getenv('DB_SQLITE_PATH') ?: dirname(__DIR__) . '/database/driftlist.sqlite',
        ],
    ],
    'cadence' => [
        'gamma' => 0.75,         // Power-law frequency exponent
        'effort_baseline' => 15, // Minutes baseline for effort dampening
        's_max' => 10.0,         // Sigmoid max score
        's_k' => 0.5,            // Sigmoid steepness
        's_0' => 3.0,            // Sigmoid midpoint
        'grace_period' => 0.3,   // 30% early completion threshold
        'adaptive_alpha' => 0.15,// Learning rate for adaptive cadence tuning
    ],
];
