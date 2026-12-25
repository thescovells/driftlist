<?php
declare(strict_types=1);

namespace Cadence\Controllers;

use Cadence\Http\Router;
use Cadence\Services\TenantService;
use Exception;

class TenantController
{
    private TenantService $tenantService;

    public function __construct()
    {
        $this->tenantService = new TenantService();
    }

    public function index(array $request): void
    {
        $userId = $request['auth']['user']['id'];
        $tenants = $this->tenantService->getUserTenants($userId);
        Router::json(['data' => $tenants]);
    }

    public function store(array $request): void
    {
        $userId = $request['auth']['user']['id'];
        $body = $request['body'] ?? [];
        $name = $body['name'] ?? '';

        try {
            $tenant = $this->tenantService->createTenant($userId, $name);
            Router::json(['success' => true, 'data' => $tenant], 201);
        } catch (Exception $e) {
            Router::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    public function switchTenant(array $request): void
    {
        $userId = $request['auth']['user']['id'];
        $sessionId = $request['auth']['session_id'];
        $body = $request['body'] ?? [];
        $targetTenantId = $body['tenant_id'] ?? '';

        try {
            $tenant = $this->tenantService->switchActiveTenant($sessionId, $userId, $targetTenantId);
            Router::json(['success' => true, 'data' => $tenant]);
        } catch (Exception $e) {
            Router::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    public function members(array $request): void
    {
        $tenantId = $request['auth']['active_tenant']['id'];
        $members = $this->tenantService->getMembers($tenantId);
        Router::json(['data' => $members]);
    }

    public function createInvite(array $request): void
    {
        $userId = $request['auth']['user']['id'];
        $tenantId = $request['auth']['active_tenant']['id'];
        $body = $request['body'] ?? [];
        $email = $body['email'] ?? null;

        try {
            $invite = $this->tenantService->createInvite($tenantId, $userId, $email);
            Router::json(['success' => true, 'data' => $invite]);
        } catch (Exception $e) {
            Router::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    public function join(array $request): void
    {
        $userId = $request['auth']['user']['id'];
        $body = $request['body'] ?? [];
        $inviteCode = $body['invite_code'] ?? '';

        try {
            $result = $this->tenantService->joinByInvite($userId, $inviteCode);
            Router::json(['success' => true, 'data' => $result]);
        } catch (Exception $e) {
            Router::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }
}
