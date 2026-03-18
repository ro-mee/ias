<?php

namespace App;

use App\Helpers\Request;
use App\Helpers\Response;

class Router
{
    private $request;
    private $response;
    private $routes = [];
    private $middlewares = [];
    
    public function __construct(Request $request, Response $response)
    {
        $this->request = $request;
        $this->response = $response;
    }
    
    /**
     * Add GET route
     */
    public function get($path, $handler, $middlewares = [])
    {
        $this->addRoute('GET', $path, $handler, $middlewares);
    }
    
    /**
     * Add POST route
     */
    public function post($path, $handler, $middlewares = [])
    {
        $this->addRoute('POST', $path, $handler, $middlewares);
    }
    
    /**
     * Add PUT route
     */
    public function put($path, $handler, $middlewares = [])
    {
        $this->addRoute('PUT', $path, $handler, $middlewares);
    }
    
    /**
     * Add DELETE route
     */
    public function delete($path, $handler, $middlewares = [])
    {
        $this->addRoute('DELETE', $path, $handler, $middlewares);
    }
    
    /**
     * Add PATCH route
     */
    public function patch($path, $handler, $middlewares = [])
    {
        $this->addRoute('PATCH', $path, $handler, $middlewares);
    }
    
    /**
     * Add OPTIONS route
     */
    public function options($path, $handler, $middlewares = [])
    {
        $this->addRoute('OPTIONS', $path, $handler, $middlewares);
    }
    
    /**
     * Add route for any method
     */
    public function any($path, $handler, $middlewares = [])
    {
        $methods = ['GET', 'POST', 'PUT', 'DELETE', 'PATCH', 'OPTIONS'];
        foreach ($methods as $method) {
            $this->addRoute($method, $path, $handler, $middlewares);
        }
    }
    
    /**
     * Add route to the routing table
     */
    private function addRoute($method, $path, $handler, $middlewares = [])
    {
        // Convert path to regex pattern
        $pattern = $this->convertPathToRegex($path);
        
        $this->routes[] = [
            'method' => $method,
            'path' => $path,
            'pattern' => $pattern,
            'handler' => $handler,
            'middlewares' => $middlewares
        ];
    }
    
    /**
     * Convert path to regex pattern
     */
    private function convertPathToRegex($path)
    {
        // Replace {param} with named capture groups
        $pattern = preg_replace('/\{([^}]+)\}/', '(?P<$1>[^/]+)', $path);
        
        // Replace optional parameters {param?}
        $pattern = preg_replace('/\{([^}]+)\?\}/', '(?P<$1>[^/]*)', $pattern);
        
        // Add start and end anchors
        $pattern = '#^' . $pattern . '$#';
        
        return $pattern;
    }
    
    /**
     * Dispatch request to appropriate handler
     */
    public function dispatch()
    {
        $method = $this->request->getMethod();
        $uri = $this->request->getUri();
        
        // Handle CORS preflight request
        if ($method === 'OPTIONS') {
            $this->response->cors();
        }
        
        // Find matching route
        $route = $this->findRoute($method, $uri);
        
        if (!$route) {
            $this->response->notFound('Route not found');
            return;
        }
        
        // Extract parameters from URI
        $params = $this->extractParams($route['pattern'], $uri);
        
        // Execute middlewares
        $this->executeMiddlewares($route['middlewares'], function() use ($route, $params) {
            // Execute route handler
            $this->executeHandler($route['handler'], $params);
        });
    }
    
    /**
     * Find matching route
     */
    private function findRoute($method, $uri)
    {
        foreach ($this->routes as $route) {
            if ($route['method'] === $method && preg_match($route['pattern'], $uri)) {
                return $route;
            }
        }
        
        return null;
    }
    
    /**
     * Extract parameters from URI
     */
    private function extractParams($pattern, $uri)
    {
        $params = [];
        
        if (preg_match($pattern, $uri, $matches)) {
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }
        }
        
        return $params;
    }
    
    /**
     * Execute middlewares
     */
    private function executeMiddlewares($middlewares, $next)
    {
        if (empty($middlewares)) {
            $next();
            return;
        }
        
        $middleware = array_shift($middlewares);
        
        if (is_string($middleware)) {
            // Load middleware class
            $middlewareClass = "App\\Middleware\\{$middleware}";
            if (class_exists($middlewareClass)) {
                $instance = new $middlewareClass();
                $instance->handle($this->request, $this->response, function() use ($middlewares, $next) {
                    $this->executeMiddlewares($middlewares, $next);
                });
                return;
            }
        }
        
        // If middleware not found, continue to next
        $this->executeMiddlewares($middlewares, $next);
    }
    
    /**
     * Execute route handler
     */
    private function executeHandler($handler, $params)
    {
        if (is_callable($handler)) {
            // Closure or function
            call_user_func($handler, $this->request, $this->response, $params);
        } elseif (is_string($handler)) {
            // Controller method format: "Controller@method"
            if (strpos($handler, '@') !== false) {
                list($controllerName, $methodName) = explode('@', $handler);
                
                $controllerClass = "App\\Controllers\\{$controllerName}";
                
                if (class_exists($controllerClass)) {
                    $controller = new $controllerClass();
                    
                    if (method_exists($controller, $methodName)) {
                        $controller->$methodName($this->request, $this->response, $params);
                    } else {
                        $this->response->serverError("Method {$methodName} not found in controller {$controllerClass}");
                    }
                } else {
                    $this->response->serverError("Controller {$controllerClass} not found");
                }
            } else {
                // Just controller name, use default method (index)
                $controllerClass = "App\\Controllers\\{$handler}";
                
                if (class_exists($controllerClass)) {
                    $controller = new $controllerClass();
                    $controller->index($this->request, $this->response, $params);
                } else {
                    $this->response->serverError("Controller {$controllerClass} not found");
                }
            }
        } else {
            $this->response->serverError('Invalid route handler');
        }
    }
    
    /**
     * Add global middleware
     */
    public function addMiddleware($middleware)
    {
        $this->middlewares[] = $middleware;
    }
    
    /**
     * Get all registered routes
     */
    public function getRoutes()
    {
        return $this->routes;
    }
    
    /**
     * Group routes with common prefix and middleware
     */
    public function group($prefix, $callback, $middlewares = [])
    {
        $originalRoutes = $this->routes;
        
        // Store current middlewares
        $originalMiddlewares = $this->middlewares;
        
        // Add group middlewares
        $this->middlewares = array_merge($this->middlewares, $middlewares);
        
        // Execute callback to register routes
        $callback($this);
        
        // Add prefix to newly added routes
        foreach ($this->routes as $key => $route) {
            if (!isset($originalRoutes[$key])) {
                $this->routes[$key]['path'] = $prefix . $route['path'];
                $this->routes[$key]['pattern'] = $this->convertPathToRegex($this->routes[$key]['path']);
                $this->routes[$key]['middlewares'] = array_merge($middlewares, $route['middlewares']);
            }
        }
        
        // Restore original middlewares
        $this->middlewares = $originalMiddlewares;
    }
    
    /**
     * Resource routes (CRUD operations)
     */
    public function resource($name, $controller, $middlewares = [])
    {
        $this->get("/{$name}", "{$controller}@index", $middlewares);
        $this->get("/{$name}/create", "{$controller}@create", $middlewares);
        $this->post("/{$name}", "{$controller}@store", $middlewares);
        $this->get("/{$name}/{id}", "{$controller}@show", $middlewares);
        $this->get("/{$name}/{id}/edit", "{$controller}@edit", $middlewares);
        $this->put("/{$name}/{id}", "{$controller}@update", $middlewares);
        $this->delete("/{$name}/{id}", "{$controller}@destroy", $middlewares);
    }
    
    /**
     * API resource routes (without create/edit views)
     */
    public function apiResource($name, $controller, $middlewares = [])
    {
        $this->get("/{$name}", "{$controller}@index", $middlewares);
        $this->post("/{$name}", "{$controller}@store", $middlewares);
        $this->get("/{$name}/{id}", "{$controller}@show", $middlewares);
        $this->put("/{$name}/{id}", "{$controller}@update", $middlewares);
        $this->delete("/{$name}/{id}", "{$controller}@destroy", $middlewares);
    }
}
