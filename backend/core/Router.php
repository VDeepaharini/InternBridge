<?php

class Router
{
    private array $routes = [];

    public function get(string $path, callable $callback): void
    {
        $this->routes['GET'][$path] = $callback;
    }

    public function post(string $path, callable $callback): void
    {
        $this->routes['POST'][$path] = $callback;
    }

    public function put(string $path, callable $callback): void
    {
        $this->routes['PUT'][$path] = $callback;
    }

    public function delete(string $path, callable $callback): void
    {
        $this->routes['DELETE'][$path] = $callback;
    }

    public function dispatch(string $method, string $path): void
    {
        $callback = $this->routes[$method][$path] ?? null;

        if ($callback === null) {
            http_response_code(404);

            echo json_encode([
                'success' => false,
                'message' => 'API endpoint not found'
            ]);

            return;
        }

        if (!in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true)) {
            if (!class_exists('CsrfProtection') || !CsrfProtection::validateRequest()) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => 'CSRF token missing or invalid']);
                return;
            }
        }

        call_user_func($callback);
    }
}
