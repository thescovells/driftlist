<?php
declare(strict_types=1);

namespace Cadence\Services;

use Cadence\Database\Database;
use PDO;
use RuntimeException;

class TenantService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getPdo();
    }

    /**
     * Lists all households a user belongs to
     */
    public function getUserTenants(string $userId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT t.id, t.name, tu.role, t.created_at,
                   (SELECT COUNT(*) FROM cadence_tenant_users WHERE tenant_id = t.id) as member_count,
                   (SELECT COUNT(*) FROM cadence_tasks WHERE tenant_id = t.id AND is_archived = 0) as active_task_count
            FROM cadence_tenant_users tu
            JOIN cadence_tenants t ON t.id = tu.tenant_id
            WHERE tu.user_id = ?
            ORDER BY tu.created_at ASC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /**
     * Creates a new Household tenant
     */
    public function createTenant(string $userId, string $name): array
    {
        $name = trim($name);
        if (empty($name)) {
            throw new RuntimeException("Household name is required.");
        }

        $tenantId = Database::uuid();
        $now = Database::now();

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO cadence_tenants (id, name, settings, created_at)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$tenantId, $name, json_encode(['created_by' => $userId]), $now]);

            $stmt = $this->pdo->prepare("
                INSERT INTO cadence_tenant_users (tenant_id, user_id, role, created_at)
                VALUES (?, ?, 'owner', ?)
            ");
            $stmt->execute([$tenantId, $userId, $now]);

            $taskService = new TaskService($this->pdo);
            $taskService->seedDefaultCategoriesAndChores($tenantId, $userId);

            $this->pdo->commit();

            return [
                'id' => $tenantId,
                'name' => $name,
                'role' => 'owner',
            ];
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Switches the active household tenant for the current session
     */
    public function switchActiveTenant(string $sessionId, string $userId, string $targetTenantId): array
    {
        // Verify user is a member of the target tenant
        $stmt = $this->pdo->prepare("
            SELECT t.id, t.name, tu.role
            FROM cadence_tenant_users tu
            JOIN cadence_tenants t ON t.id = tu.tenant_id
            WHERE tu.tenant_id = ? AND tu.user_id = ?
        ");
        $stmt->execute([$targetTenantId, $userId]);
        $tenant = $stmt->fetch();

        if (!$tenant) {
            throw new RuntimeException("You do not have access to this household.");
        }

        $stmt = $this->pdo->prepare("
            UPDATE cadence_user_sessions 
            SET active_tenant_id = ? 
            WHERE id = ? AND user_id = ?
        ");
        $stmt->execute([$targetTenantId, $sessionId, $userId]);

        return $tenant;
    }

    /**
     * Generates a shareable invite code/link for a household
     */
    public function createInvite(string $tenantId, string $userId, ?string $email = null): array
    {
        // Check permission: user must be member/owner/admin
        $stmt = $this->pdo->prepare("SELECT role FROM cadence_tenant_users WHERE tenant_id = ? AND user_id = ?");
        $stmt->execute([$tenantId, $userId]);
        $role = $stmt->fetchColumn();

        if (!$role) {
            throw new RuntimeException("You are not authorized to invite members to this household.");
        }

        $inviteId = Database::uuid();
        $inviteCode = strtoupper(bin2hex(random_bytes(4))); // 8-char code e.g. "A9F23B7C"
        $expiresAt = gmdate('Y-m-d H:i:s', time() + (86400 * 7)); // 7 days
        $now = Database::now();

        $stmt = $this->pdo->prepare("
            INSERT INTO cadence_tenant_invites (id, tenant_id, invite_code, email, created_by, expires_at, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$inviteId, $tenantId, $inviteCode, $email ? strtolower(trim($email)) : null, $userId, $expiresAt, $now]);

        return [
            'id' => $inviteId,
            'invite_code' => $inviteCode,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Joins a household using an invite code
     */
    public function joinByInvite(string $userId, string $inviteCode): array
    {
        $inviteCode = strtoupper(trim($inviteCode));
        $now = Database::now();

        $stmt = $this->pdo->prepare("
            SELECT i.id, i.tenant_id, i.expires_at, t.name as tenant_name
            FROM cadence_tenant_invites i
            JOIN cadence_tenants t ON t.id = i.tenant_id
            WHERE i.invite_code = ? AND (i.expires_at IS NULL OR i.expires_at > ?)
        ");
        $stmt->execute([$inviteCode, $now]);
        $invite = $stmt->fetch();

        if (!$invite) {
            throw new RuntimeException("Invalid or expired invite code.");
        }

        $tenantId = $invite['tenant_id'];

        // Check if already a member
        $stmt = $this->pdo->prepare("SELECT role FROM cadence_tenant_users WHERE tenant_id = ? AND user_id = ?");
        $stmt->execute([$tenantId, $userId]);
        $existingRole = $stmt->fetchColumn();

        if ($existingRole) {
            return [
                'tenant_id' => $tenantId,
                'tenant_name' => $invite['tenant_name'],
                'message' => 'You are already a member of this household.',
            ];
        }

        // Add user to tenant
        $stmt = $this->pdo->prepare("
            INSERT INTO cadence_tenant_users (tenant_id, user_id, role, created_at)
            VALUES (?, ?, 'member', ?)
        ");
        $stmt->execute([$tenantId, $userId, $now]);

        return [
            'tenant_id' => $tenantId,
            'tenant_name' => $invite['tenant_name'],
            'message' => "Successfully joined {$invite['tenant_name']}!",
        ];
    }

    /**
     * Lists all members of a household
     */
    public function getMembers(string $tenantId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT u.id, u.display_name, u.email, u.avatar_color, tu.role, tu.created_at as joined_at
            FROM cadence_tenant_users tu
            JOIN cadence_users u ON u.id = tu.user_id
            WHERE tu.tenant_id = ?
            ORDER BY 
                CASE tu.role 
                    WHEN 'owner' THEN 1 
                    WHEN 'admin' THEN 2 
                    ELSE 3 
                END, 
                u.display_name ASC
        ");
        $stmt->execute([$tenantId]);
        return $stmt->fetchAll();
    }
}
