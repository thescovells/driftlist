<?php
declare(strict_types=1);

namespace Cadence\Services;

use Cadence\Database\Database;
use PDO;
use RuntimeException;

class AuthService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getPdo();
    }

    /**
     * Registers a new user, creates their initial Household tenant, and seeds starter chores
     */
    public function register(string $email, string $password, string $displayName, ?string $householdName = null): array
    {
        $email = strtolower(trim($email));
        $displayName = trim($displayName);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException("Invalid email address format.");
        }
        if (strlen($password) < 6) {
            throw new RuntimeException("Password must be at least 6 characters long.");
        }
        if (empty($displayName)) {
            $displayName = explode('@', $email)[0];
        }

        // Check if email already exists
        $stmt = $this->pdo->prepare("SELECT id FROM cadence_users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            throw new RuntimeException("An account with this email already exists.");
        }

        $userId = Database::uuid();
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $avatarColors = ['#10b981', '#3b82f6', '#8b5cf6', '#ec4899', '#f59e0b', '#06b6d4'];
        $avatarColor = $avatarColors[array_rand($avatarColors)];
        $now = Database::now();

        $this->pdo->beginTransaction();
        try {
            // 1. Create User
            $stmt = $this->pdo->prepare("
                INSERT INTO cadence_users (id, email, password_hash, display_name, avatar_color, created_at)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$userId, $email, $passwordHash, $displayName, $avatarColor, $now]);

            // 2. Create Initial Household Tenant
            $tenantId = Database::uuid();
            $tName = !empty($householdName) ? trim($householdName) : "{$displayName}'s Household";
            $stmt = $this->pdo->prepare("
                INSERT INTO cadence_tenants (id, name, settings, created_at)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$tenantId, $tName, json_encode(['created_by' => $userId]), $now]);

            // 3. Associate user as tenant owner
            $stmt = $this->pdo->prepare("
                INSERT INTO cadence_tenant_users (tenant_id, user_id, role, created_at)
                VALUES (?, ?, 'owner', ?)
            ");
            $stmt->execute([$tenantId, $userId, $now]);

            // 4. Seed default categories and starter chores
            $taskService = new TaskService($this->pdo);
            $taskService->seedDefaultCategoriesAndChores($tenantId, $userId);

            // 5. Create active session
            $session = $this->createSession($userId, $tenantId);

            $this->pdo->commit();

            return [
                'user' => [
                    'id' => $userId,
                    'email' => $email,
                    'display_name' => $displayName,
                    'avatar_color' => $avatarColor,
                ],
                'active_tenant' => [
                    'id' => $tenantId,
                    'name' => $tName,
                    'role' => 'owner',
                ],
                'session_token' => $session['id'],
            ];
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Authenticates a user and starts a session
     */
    public function login(string $email, string $password): array
    {
        $email = strtolower(trim($email));
        $stmt = $this->pdo->prepare("
            SELECT id, email, password_hash, display_name, avatar_color 
            FROM cadence_users 
            WHERE email = ?
        ");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            throw new RuntimeException("Invalid email or password.");
        }

        // Get user's default/first tenant
        $stmt = $this->pdo->prepare("
            SELECT t.id, t.name, tu.role 
            FROM cadence_tenant_users tu
            JOIN cadence_tenants t ON t.id = tu.tenant_id
            WHERE tu.user_id = ?
            ORDER BY tu.created_at ASC
            LIMIT 1
        ");
        $stmt->execute([$user['id']]);
        $tenant = $stmt->fetch();

        $tenantId = $tenant ? $tenant['id'] : null;

        $session = $this->createSession($user['id'], $tenantId);

        return [
            'user' => [
                'id' => $user['id'],
                'email' => $user['email'],
                'display_name' => $user['display_name'],
                'avatar_color' => $user['avatar_color'],
            ],
            'active_tenant' => $tenant ?: null,
            'session_token' => $session['id'],
        ];
    }

    /**
     * Creates a new session record
     */
    public function createSession(string $userId, ?string $tenantId): array
    {
        $sessionId = bin2hex(random_bytes(32));
        $expiresAt = gmdate('Y-m-d H:i:s', time() + (86400 * 30));
        $now = Database::now();

        $stmt = $this->pdo->prepare("
            INSERT INTO cadence_user_sessions (id, user_id, active_tenant_id, ip_address, user_agent, expires_at, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $sessionId,
            $userId,
            $tenantId,
            $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
            substr($_SERVER['HTTP_USER_AGENT'] ?? 'App', 0, 250),
            $expiresAt,
            $now
        ]);

        return [
            'id' => $sessionId,
            'user_id' => $userId,
            'active_tenant_id' => $tenantId,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Validates a session token and returns the current user and active tenant
     */
    public function validateSession(string $sessionId): ?array
    {
        if (empty($sessionId)) {
            return null;
        }

        $now = Database::now();
        $stmt = $this->pdo->prepare("
            SELECT s.id as session_id, s.user_id, s.active_tenant_id, s.expires_at,
                   u.email, u.display_name, u.avatar_color,
                   t.name as tenant_name, tu.role as tenant_role
            FROM cadence_user_sessions s
            JOIN cadence_users u ON u.id = s.user_id
            LEFT JOIN cadence_tenants t ON t.id = s.active_tenant_id
            LEFT JOIN cadence_tenant_users tu ON tu.tenant_id = s.active_tenant_id AND tu.user_id = u.id
            WHERE s.id = ? AND s.expires_at > ?
        ");
        $stmt->execute([$sessionId, $now]);
        $row = $stmt->fetch();

        if (!$row) {
            return null;
        }

        return [
            'session_id' => $row['session_id'],
            'user' => [
                'id' => $row['user_id'],
                'email' => $row['email'],
                'display_name' => $row['display_name'],
                'avatar_color' => $row['avatar_color'],
            ],
            'active_tenant' => $row['active_tenant_id'] ? [
                'id' => $row['active_tenant_id'],
                'name' => $row['tenant_name'],
                'role' => $row['tenant_role'] ?? 'member',
            ] : null,
        ];
    }

    /**
     * Destroys a session
     */
    public function logout(string $sessionId): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM cadence_user_sessions WHERE id = ?");
        $stmt->execute([$sessionId]);
    }
}
