<?php
declare(strict_types=1);

/**
 * Driftlist Task Engine - Front Controller & API Dispatcher
 * Subdirectory & Multi-Tenant Aware for scovell.xyz/driftlist
 */

// 1. Setup autoloader
spl_autoload_register(function (string $class) {
    $prefix = 'Cadence\\';
    $baseDir = dirname(__DIR__) . '/src/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});

use Cadence\Database\Database;
use Cadence\Http\Router;
use Cadence\Services\AuthService;
use Cadence\Controllers\AuthController;
use Cadence\Controllers\TenantController;
use Cadence\Controllers\TaskController;
use Cadence\Controllers\AnalyticsController;

// 2. Load config & DB
$config = require dirname(__DIR__) . '/config/config.php';
Database::init($config);

$basePath = $config['app']['base_path'] ?? '/driftlist/';
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

// 3. Configure PHP Session scope & CSRF double-submit cookie
if (session_status() === PHP_SESSION_NONE) {
    session_name('driftlist_session');
    session_set_cookie_params([
        'lifetime' => $config['app']['session_lifetime'] ?? 2592000,
        'path' => $basePath,
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

$csrfToken = $_COOKIE['driftlist_csrf'] ?? '';
if (empty($csrfToken) || !preg_match('/^[a-f0-9]{64}$/', $csrfToken)) {
    $csrfToken = bin2hex(random_bytes(32));
    setcookie('driftlist_csrf', $csrfToken, [
        'expires' => time() + (86400 * 30),
        'path' => $basePath,
        'secure' => $isHttps,
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
}

// 4. Resolve Session / Auth
$hasSessionCookie = !empty($_COOKIE['driftlist_session']);
$sessionId = $_COOKIE['driftlist_session'] ?? '';
$hasBearerAuth = false;
if (empty($sessionId)) {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (empty($authHeader) && function_exists('getallheaders')) {
        $headers = getallheaders() ?: [];
        $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }
    if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
        $sessionId = trim($matches[1]);
        $hasBearerAuth = true;
    }
}

$authService = new AuthService();
$authContext = !empty($sessionId) ? $authService->validateSession($sessionId) : null;

// Middlewares
$authMiddleware = function (array &$request) use ($authContext) {
    if (!$authContext) {
        Router::json(['error' => 'Unauthorized. Please sign in.'], 401);
        return false;
    }
    $request['auth'] = $authContext;
    return ['auth' => $authContext];
};

$tenantMiddleware = function (array &$request) use ($authContext) {
    if (!$authContext || empty($authContext['active_tenant'])) {
        Router::json(['error' => 'Active household tenant required.'], 403);
        return false;
    }
    $request['auth'] = $authContext;
    return ['auth' => $authContext];
};

// 5. Initialize Router
$router = new Router();

// --- Auth Routes ---
$router->post('/api/auth/register', [AuthController::class, 'register']);
$router->post('/api/auth/login', [AuthController::class, 'login']);
$router->post('/api/auth/logout', [AuthController::class, 'logout']);
$router->get('/api/auth/me', function ($req) use ($authContext) {
    if (!$authContext) {
        Router::json(['authenticated' => false]);
    } else {
        Router::json([
            'authenticated' => true,
            'user' => $authContext['user'],
            'active_tenant' => $authContext['active_tenant'],
        ]);
    }
});

// --- Household / Tenant Routes ---
$router->get('/api/tenants', [TenantController::class, 'index'], [$authMiddleware]);
$router->post('/api/tenants', [TenantController::class, 'store'], [$authMiddleware]);
$router->post('/api/tenants/switch', [TenantController::class, 'switchTenant'], [$authMiddleware]);
$router->get('/api/tenants/members', [TenantController::class, 'members'], [$tenantMiddleware]);
$router->post('/api/tenants/invite', [TenantController::class, 'createInvite'], [$tenantMiddleware]);
$router->post('/api/tenants/join', [TenantController::class, 'join'], [$authMiddleware]);

// --- Task & Category Routes ---
$router->get('/api/tasks', [TaskController::class, 'index'], [$tenantMiddleware]);
$router->post('/api/tasks', [TaskController::class, 'store'], [$tenantMiddleware]);
$router->get('/api/tasks/{id}', [TaskController::class, 'show'], [$tenantMiddleware]);
$router->put('/api/tasks/{id}', [TaskController::class, 'update'], [$tenantMiddleware]);
$router->delete('/api/tasks/{id}', [TaskController::class, 'destroy'], [$tenantMiddleware]);

$router->post('/api/tasks/{id}/complete', [TaskController::class, 'complete'], [$tenantMiddleware]);
$router->post('/api/tasks/undo', [TaskController::class, 'undo'], [$tenantMiddleware]);
$router->post('/api/tasks/{id}/snooze', [TaskController::class, 'snooze'], [$tenantMiddleware]);
$router->post('/api/tasks/{id}/reset', [TaskController::class, 'reset'], [$tenantMiddleware]);

$router->get('/api/categories', [TaskController::class, 'categories'], [$tenantMiddleware]);
$router->post('/api/categories', [TaskController::class, 'categories'], [$tenantMiddleware]);

// --- Analytics Routes ---
$router->get('/api/analytics', [AnalyticsController::class, 'index'], [$tenantMiddleware]);

// 6. Handle Request
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($requestUri, PHP_URL_PATH) ?: '/';

// If API route, enforce CSRF on state-changing browser requests and dispatch router
if (str_contains($path, '/api/')) {
    if (in_array(strtoupper($requestMethod), ['POST', 'PUT', 'DELETE'], true) && !($hasBearerAuth && !$hasSessionCookie)) {
        $csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $csrfCookie = $_COOKIE['driftlist_csrf'] ?? '';
        if ($csrfCookie === '' || $csrfHeader === '' || !hash_equals($csrfCookie, $csrfHeader)) {
            Router::json(['success' => false, 'error' => 'Invalid or missing CSRF token.'], 403);
        }
    }
    $router->dispatch($requestMethod, $requestUri, ['base_path' => $basePath]);
    exit;
}

// Otherwise, render Application SPA Shell
?>
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Driftlist • Dynamic Task & Chore Engine</title>
  
  <!-- Tailwind CSS via CDN -->
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      darkMode: 'media',
      theme: {
        extend: {
          colors: {
            brand: {
              50: '#ecfdf5',
              500: '#10b981',
              600: '#059669',
              700: '#047857',
            }
          }
        }
      }
    }
  </script>
  <link rel="stylesheet" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>assets/css/style.css">
  <script>
    window.DRIFTLIST_BASE_PATH = "<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>";
    window.DRIFTLIST_CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
  </script>
</head>
<body class="min-h-full bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 font-sans antialiased selection:bg-emerald-500 selection:text-white flex flex-col">

  <?php $app_slug = 'driftlist'; require_once dirname(__DIR__, 2) . '/components/brand-bar.php'; ?>

  <!-- Main Container -->
  <div class="flex-1 w-full flex flex-col max-w-4xl mx-auto px-4 py-6 sm:px-6">
    
    <!-- Top Header -->
    <header class="flex items-center justify-between gap-4 pb-6 border-b border-slate-200/80 dark:border-slate-800">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-2xl bg-emerald-500 text-white flex items-center justify-center font-black text-xl shadow-lg shadow-emerald-500/20">
          ⚡
        </div>
        <div>
          <h1 class="font-extrabold text-xl sm:text-2xl tracking-tight text-slate-900 dark:text-white flex items-center gap-2">
            DRIFTLIST
            <span class="text-[10px] uppercase font-bold tracking-widest px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">v1.0</span>
          </h1>
          <p class="text-xs text-slate-500 dark:text-slate-400">Zero-Debt Dynamic Family Task Prioritizer</p>
        </div>
      </div>

      <!-- User & Household Bar -->
      <div id="user-header-section" class="flex items-center gap-3">
        <!-- Injected via app.js -->
      </div>
    </header>

    <!-- Filters & Controls -->
    <div id="filters-container" class="my-5 hidden">
      <!-- Injected via app.js -->
    </div>

    <!-- Main Dynamic Feed / Focus Queue -->
    <main id="task-list-container" class="flex-1">
      <div class="py-20 text-center text-slate-400 text-sm">
        <div class="inline-block animate-spin rounded-full h-8 w-8 border-4 border-emerald-500 border-t-transparent mb-3"></div>
        <p>Loading Driftlist Engine...</p>
      </div>
    </main>

    <!-- Footer -->
    <footer class="mt-12 py-6 border-t border-slate-200/60 dark:border-slate-800/80 text-center text-xs text-slate-400 space-y-2">
      <p>Driftlist Task Engine &bull; Built with joyful friction by <a href="/" class="text-slate-200 font-semibold hover:text-[#ff4500]">TheScovells</a> &middot; Code: GPL 3.0 &middot; Content: CC BY-SA 4.0</p>
      <div class="flex flex-wrap justify-center gap-4 text-[11px] font-semibold uppercase tracking-wider">
        <a href="/driftlist/about.php" class="text-emerald-400 hover:underline">About</a>
        <a href="/driftlist/manual.php" class="text-emerald-400 hover:underline">Manual</a>
        <a href="/driftlist/api.php" class="text-emerald-400 hover:underline">API</a>
        <a href="/tools-database/" class="hover:text-white">All Tools</a>
        <a href="/help.php?app=driftlist" class="hover:text-white">Get Help</a>
        <a href="/privacy.php" class="hover:text-white">Privacy</a>
        <a href="https://github.com/thescovells/driftlist" target="_blank" rel="noopener noreferrer" class="hover:text-white">GitHub</a>
      </div>
    </footer>
  </div>

  <!-- Global Modal Dialog Container -->
  <div id="app-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div id="modal-content" class="bg-white dark:bg-slate-900 rounded-3xl max-w-lg w-full shadow-2xl border border-slate-200 dark:border-slate-800 overflow-hidden transform transition-all">
      <!-- Injected via app.js -->
    </div>
  </div>

  <!-- 6-Second Undo Toast Container -->
  <div id="undo-toast" class="hidden fixed bottom-6 left-1/2 transform -translate-x-1/2 z-50 transition-all duration-300">
    <!-- Injected via app.js -->
  </div>

  <!-- Global Loading Indicator -->
  <div id="global-loader" class="hidden fixed top-4 left-1/2 transform -translate-x-1/2 z-50 bg-slate-900 text-white text-xs px-3 py-1.5 rounded-full shadow-lg flex items-center gap-2">
    <div class="animate-spin h-3 w-3 border-2 border-white border-t-transparent rounded-full"></div>
    <span>Syncing...</span>
  </div>

  <!-- App Scripts -->
  <script src="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>assets/js/cadence-engine.js"></script>
  <script src="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>assets/js/app.js"></script>
</body>
</html>
