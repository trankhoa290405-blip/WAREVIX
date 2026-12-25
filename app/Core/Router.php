<?php
declare(strict_types=1);

namespace App\Core;

class Router
{
    /** @var array<string, array<int, array{method: string, uri: string, regex: string, handler: mixed, middleware: array}>> */
    protected array $routes = [];

    public function get(string $uri, mixed $handler, array $middleware = []): void
    {
        $this->add('GET', $uri, $handler, $middleware);
    }

    public function post(string $uri, mixed $handler, array $middleware = []): void
    {
        $this->add('POST', $uri, $handler, $middleware);
    }

    public function add(string $method, string $uri, mixed $handler, array $middleware = []): void
    {
        $method = strtoupper($method);
        $regex = '#^' . preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', rtrim($uri, '/') ?: '/') . '$#';
        $this->routes[$method][] = [
            'method' => $method,
            'uri' => $uri,
            'regex' => $regex,
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(string $method, string $path): mixed
    {
        $method = strtoupper($method);
        if ($method === 'HEAD') $method = 'GET';
        $path = $path === '' ? '/' : $path;
        $matchedRoute = null;
        $params = [];
        foreach ($this->routes[$method] ?? [] as $route) {
            if (preg_match($route['regex'], $path, $m)) {
                $matchedRoute = $route;
                foreach ($m as $k => $v) {
                    if (!is_int($k)) $params[$k] = rawurldecode($v);
                }
                break;
            }
        }
        if (!$matchedRoute) return null;

        foreach ($matchedRoute['middleware'] as $mw) {
            $args = [];
            if (is_array($mw)) { $args = $mw[1] ?? []; $mw = $mw[0]; }
            $result = (new $mw(...$args))->handle($path);
            if ($result === false) return true;
        }

        $handler = $matchedRoute['handler'];
        if (is_callable($handler)) {
            $handler(...array_values($params));
            return true;
        }
        if (is_string($handler) && str_contains($handler, '@')) {
            [$class, $action] = explode('@', $handler, 2);
            $fqcn = 'App\\Controllers\\' . $class;
            (new $fqcn())->$action(...array_values($params));
            return true;
        }
        return null;
    }

    public function routes(): array
    {
        return $this->routes;
    }
}
