<?php
declare(strict_types=1);

namespace Cadence\Controllers;

use Cadence\Http\Router;
use Cadence\Services\AuthService;
use Exception;

class AuthController
{
    private AuthService $authService;

    public function __construct()
    {
        $this->authService = new AuthService();
    }

    private function getCookiePath(): string
    {
        $config = require dirname(__DIR__, 2) . '/config/config.php';
        return $config['app']['base_path'] ?? '/driftlist/';
    }

    private function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    }

    public function register(array $request): void
    {
        $body = $request['body'] ?? [];
        $email = $body['email'] ?? '';
        $password = $body['password'] ?? '';
        $displayName = $body['display_name'] ?? '';
        $householdName = $body['household_name'] ?? null;

        try {
            $result = $this->authService->register($email, $password, $displayName, $householdName);
            
            // Set session cookie restricted to app subdirectory
            setcookie('driftlist_session', $result['session_token'], [
                'expires' => time() + (86400 * 30),
                'path' => $this->getCookiePath(),
                'secure' => $this->isHttps(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            Router::json([
                'success' => true,
                'data' => $result,
            ], 201);
        } catch (Exception $e) {
            Router::json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    public function login(array $request): void
    {
        $body = $request['body'] ?? [];
        $email = $body['email'] ?? '';
        $password = $body['password'] ?? '';

        try {
            $result = $this->authService->login($email, $password);

            setcookie('driftlist_session', $result['session_token'], [
                'expires' => time() + (86400 * 30),
                'path' => $this->getCookiePath(),
                'secure' => $this->isHttps(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            Router::json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (Exception $e) {
            Router::json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 401);
        }
    }

    public function me(array $request): void
    {
        $auth = $request['auth'] ?? null;
        if (!$auth) {
            Router::json(['authenticated' => false], 200);
            return;
        }

        Router::json([
            'authenticated' => true,
            'user' => $auth['user'],
            'active_tenant' => $auth['active_tenant'],
        ]);
    }

    public function logout(array $request): void
    {
        $sessionId = $_COOKIE['driftlist_session'] ?? '';
        if ($sessionId) {
            $this->authService->logout($sessionId);
        }

        setcookie('driftlist_session', '', [
            'expires' => time() - 3600,
            'path' => $this->getCookiePath(),
            'secure' => $this->isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        Router::json(['success' => true, 'message' => 'Logged out successfully.']);
    }
}
