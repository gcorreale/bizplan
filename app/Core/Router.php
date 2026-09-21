<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var list<array{method:string,pattern:string,handler:array,middleware:list<callable|string>}> */
    private array $routes = [];
    /** @var list<callable|string> */
    private array $groupMiddleware = [];
    private string $prefix = '';

    public function get(string $path, array $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, array $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    public function delete(string $path, array $handler): void
    {
        $this->add('POST', $path, $handler);
        $this->add('DELETE', $path, $handler);
    }

    /**
     * @param list<callable|string> $middleware
     * @param callable(self):void $callback
     */
    public function group(string $prefix, array $middleware, callable $callback): void
    {
        $previousPrefix = $this->prefix;
        $previousMiddleware = $this->groupMiddleware;
        $this->prefix = rtrim($previousPrefix . '/' . trim($prefix, '/'), '/');
        if ($this->prefix === '') {
            $this->prefix = '';
        }
        $this->groupMiddleware = array_merge($previousMiddleware, $middleware);
        $callback($this);
        $this->prefix = $previousPrefix;
        $this->groupMiddleware = $previousMiddleware;
    }

    public function dispatch(Request $request): void
    {
        $method = $request->method();
        $path = $request->path();

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            $params = $this->match($route['pattern'], $path);
            if ($params === null) {
                continue;
            }
            $request->setParams($params);
            foreach ($route['middleware'] as $middleware) {
                if (is_string($middleware) && class_exists($middleware)) {
                    $middleware::handle($request);
                } elseif (is_callable($middleware)) {
                    $middleware($request);
                }
            }
            [$class, $action] = $route['handler'];
            $controller = new $class();
            $controller->{$action}($request);
            return;
        }

        Response::abort(404);
    }

    private function add(string $method, string $path, array $handler): void
    {
        $full = $this->prefix . '/' . trim($path, '/');
        $full = '/' . trim($full, '/');
        if ($full !== '/') {
            $full = rtrim($full, '/');
        }
        $this->routes[] = [
            'method' => $method,
            'pattern' => $full === '' ? '/' : $full,
            'handler' => $handler,
            'middleware' => $this->groupMiddleware,
        ];
    }

    /** @return array<string, string>|null */
    private function match(string $pattern, string $path): ?array
    {
        $regex = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $pattern);
        $regex = '#^' . $regex . '$#';
        if (!preg_match($regex, $path, $matches)) {
            return null;
        }
        $params = [];
        foreach ($matches as $key => $value) {
            if (is_string($key)) {
                $params[$key] = $value;
            }
        }
        return $params;
    }
}
