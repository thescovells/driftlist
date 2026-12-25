<?php
declare(strict_types=1);

namespace Cadence\Http;

class Router
{
    private array $routes = [];

    public function add(string $method, string $pattern, callable|array $handler, array $middlewares = []): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $pattern,
            'handler' => $handler,
            'middlewares' => $middlewares,
        ];
    }

    public function get(string $pattern, callable|array $handler, array $middlewares = []): void
    {
        $this->add('GET', $pattern, $handler, $middlewares);
    }

    public function post(string $pattern, callable|array $handler, array $middlewares = []): void
    {
        $this->add('POST', $pattern, $handler, $middlewares);
    }

    public function put(string $pattern, callable|array $handler, array $middlewares = []): void
    {
        $this->add('PUT', $pattern, $handler, $middlewares);
    }

    public function delete(string $pattern, callable|array $handler, array $middlewares = []): void
    {
        $this->add('DELETE', $pattern, $handler, $middlewares);
    }

    public function dispatch(string $method, string $uri, array $context = []): void
    {
        $parsedUrl = parse_url($uri);
        $path = $parsedUrl['path'] ?? '/';
        $method = strtoupper($method);

        // Strip known base paths (e.g. /driftlist, /driftlist/public, etc.)
        if (!empty($context['base_path'])) {
            $base = rtrim($context['base_path'], '/');
            if (!empty($base) && str_starts_with($path, $base)) {
                $path = substr($path, strlen($base));
            }
        }
        if (str_starts_with($path, '/driftlist')) {
            $path = substr($path, strlen('/driftlist'));
        }
        if (str_starts_with($path, '/public')) {
            $path = substr($path, strlen('/public'));
        }
        if (empty($path) || $path[0] !== '/') {
            $path = '/' . $path;
        }

        // Handle CORS pre-flight
        if ($method === 'OPTIONS') {
            http_response_code(200);
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-CSRF-Token');
            exit;
        }

        // Parse JSON input for non-GET requests
        $input = [];
        $rawInput = file_get_contents('php://input');
        if (!empty($rawInput)) {
            $decoded = json_decode($rawInput, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $input = $decoded;
            }
        }
        $queryParams = $_GET;

        $request = [
            'method' => $method,
            'path' => $path,
            'query' => $queryParams,
            'body' => $input,
            'raw_body' => $rawInput,
            'headers' => self::getRequestHeaders(),
            'context' => $context,
        ];

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }

            $paramNames = [];
            $patternAsRegex = preg_replace_callback('/\{([a-zA-Z0-9_]+)\}/', function ($matches) use (&$paramNames) {
                $paramNames[] = $matches[1];
                return '([^/]+)';
            }, $route['pattern']);

            $patternAsRegex = "@^" . $patternAsRegex . "$@";

            if (preg_match($patternAsRegex, $path, $matches)) {
                array_shift($matches);
                $params = [];
                foreach ($paramNames as $index => $name) {
                    $params[$name] = $matches[$index] ?? null;
                }

                $request['params'] = $params;

                // Run middlewares
                foreach ($route['middlewares'] as $middleware) {
                    $result = $middleware($request);
                    if ($result === false) {
                        return;
                    }
                    if (is_array($result)) {
                        $request = array_merge($request, $result);
                    }
                }

                // Execute handler
                if (is_array($route['handler'])) {
                    [$class, $action] = $route['handler'];
                    $instance = new $class();
                    $instance->$action($request);
                } else {
                    call_user_func($route['handler'], $request);
                }
                return;
            }
        }

        // Not Found
        self::json(['error' => 'Endpoint not found', 'path' => $path], 404);
    }

    public static function getRequestHeaders(): array
    {
        if (function_exists('getallheaders')) {
            $headers = \getallheaders();
            if (is_array($headers)) {
                return $headers;
            }
        }
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headerName = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $headers[$headerName] = $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH', 'CONTENT_MD5'], true)) {
                $headerName = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', $key))));
                $headers[$headerName] = $value;
            }
        }
        return $headers;
    }

    public static function json(mixed $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
