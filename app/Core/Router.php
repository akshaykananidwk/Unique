<?php
declare(strict_types=1);

namespace App\Core;

class Router
{
    private array $routes = [];
    private string $controllerNamespace;

    public function __construct(string $controllerNamespace = 'App\\Controllers\\')
    {
        $this->controllerNamespace = $controllerNamespace;
    }

    public function get(string $pattern, string|callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, string|callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function add(string $method, string $pattern, string|callable $handler): void
    {
        // The literal parts of the pattern are escaped, so a dot in a path such as
        // /robots.txt means a dot and not "any character"; only the {placeholders}
        // become capture groups.
        $regex = '';
        $parts = preg_split('#(\{[a-zA-Z_]+\})#', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$pattern];
        foreach ($parts as $part) {
            if (preg_match('#^\{([a-zA-Z_]+)\}$#', (string)$part, $m)) {
                $regex .= '(?P<' . $m[1] . '>[^/]+)';
            } else {
                $regex .= preg_quote((string)$part, '#');
            }
        }
        $this->routes[] = [
            'method' => $method,
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
        ];
    }

    public function dispatch(string $path): void
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $path = '/' . trim($path, '/');
        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            if (preg_match($route['regex'], $path, $m)) {
                $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                $this->invoke($route['handler'], $params);
                return;
            }
        }
        abort(404, 'Page not found.');
    }

    private function invoke(string|callable $handler, array $params): void
    {
        if (is_callable($handler)) {
            $handler(...array_values($params));
            return;
        }
        [$controller, $action] = explode('@', $handler);
        $class = $this->controllerNamespace . $controller;
        if (!class_exists($class) || !method_exists($class, $action)) {
            abort(404, 'Page not found.');
        }
        (new $class())->$action(...array_values($params));
    }
}
