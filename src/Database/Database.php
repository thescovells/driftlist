<?php
declare(strict_types=1);

namespace Cadence\Database;

use PDO;
use PDOException;
use RuntimeException;

class Database
{
    private static ?PDO $instance = null;
    private static array $config = [];
    private static string $tablePrefix = 'cadence_';

    public static function init(array $config): void
    {
        self::$config = $config;
        self::$tablePrefix = $config['db']['prefix'] ?? 'cadence_';
    }

    public static function table(string $name): string
    {
        return self::$tablePrefix . $name;
    }

    public static function getPdo(): PDO
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        if (empty(self::$config)) {
            self::$config = require dirname(__DIR__, 2) . '/config/config.php';
            self::$tablePrefix = self::$config['db']['prefix'] ?? 'cadence_';
        }

        $dbConfig = self::$config['db'] ?? [];
        $driver = $dbConfig['driver'] ?? 'sqlite';

        try {
            if ($driver === 'mysql') {
                $mysql = $dbConfig['mysql'] ?? [];
                $dsn = sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                    $mysql['host'] ?? 'localhost',
                    $mysql['port'] ?? 3306,
                    $mysql['database'] ?? 'scovell',
                    $mysql['charset'] ?? 'utf8mb4'
                );
                $pdo = new PDO($dsn, $mysql['username'] ?? '', $mysql['password'] ?? '', [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
            } else {
                // SQLite (Local Development)
                $sqlitePath = $dbConfig['sqlite']['database'] ?? dirname(__DIR__, 2) . '/database/cadence.sqlite';
                $dir = dirname($sqlitePath);
                if (!is_dir($dir)) {
                    mkdir($dir, 0777, true);
                }

                $dsn = 'sqlite:' . $sqlitePath;
                $pdo = new PDO($dsn, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                $pdo->exec('PRAGMA foreign_keys = ON;');
                $pdo->exec('PRAGMA journal_mode = WAL;');
            }

            self::$instance = $pdo;
            self::ensureSchema($pdo, $driver);

            return self::$instance;
        } catch (PDOException $e) {
            throw new RuntimeException("Database connection error ({$driver}): " . $e->getMessage(), (int)$e->getCode(), $e);
        }
    }

    public static function setPdo(?PDO $pdo): void
    {
        self::$instance = $pdo;
    }

    /**
     * Ensures database tables exist
     */
    private static function ensureSchema(PDO $pdo, string $driver): void
    {
        $schemaFile = dirname(__DIR__, 2) . '/database/schema.sql';
        if (!file_exists($schemaFile)) {
            return;
        }

        $sql = file_get_contents($schemaFile);
        if (!$sql) {
            return;
        }

        // Remove SQL comments
        $cleanSql = preg_replace('/--.*$/m', '', $sql);
        
        // Split statements and execute
        $statements = array_filter(
            array_map('trim', explode(';', $cleanSql)),
            fn($s) => !empty($s)
        );

        foreach ($statements as $statement) {
            try {
                $pdo->exec($statement);
            } catch (PDOException $e) {
                // Ignore index exists errors for mysql/sqlite variations
                if (!str_contains($e->getMessage(), 'already exists')) {
                    error_log("Schema execution warning: " . $e->getMessage());
                }
            }
        }
    }

    /**
     * Generates a cryptographically secure UUID v4 string
     */
    public static function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40); // Set version to 0100
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80); // Set bits 6-7 to 10
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
