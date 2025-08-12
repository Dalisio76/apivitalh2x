<?php

namespace VitalH2X\Core;

use Exception;
use VitalH2X\Core\Response;

/**
 * VitalH2X Router - Sistema de roteamento dinâmico
 * 
 * Gerencia rotas da API REST com suporte a middleware,
 * parâmetros dinâmicos e diferentes métodos HTTP
 */
class Router
{
    private array $routes = [];
    private array $middleware = [];
    private array $groups = [];
    private string $currentGroup = '';
    
    /**
     * Registrar rota GET
     */
    public function get(string $path, $handler): self
    {
        return $this->addRoute('GET', $path, $handler);
    }
    
    /**
     * Registrar rota POST
     */
    public function post(string $path, $handler): self
    {
        return $this->addRoute('POST', $path, $handler);
    }
    
    /**
     * Registrar rota PUT
     */
    public function put(string $path, $handler): self
    {
        return $this->addRoute('PUT', $path, $handler);
    }
    
    /**
     * Registrar rota DELETE
     */
    public function delete(string $path, $handler): self
    {
        return $this->addRoute('DELETE', $path, $handler);
    }
    
    /**
     * Registrar rota PATCH
     */
    public function patch(string $path, $handler): self
    {
        return $this->addRoute('PATCH', $path, $handler);
    }
    
    /**
     * Registrar rota OPTIONS (CORS)
     */
    public function options(string $path, $handler): self
    {
        return $this->addRoute('OPTIONS', $path, $handler);
    }
    
    /**
     * Adicionar rota ao sistema
     */
    private function addRoute(string $method, string $path, $handler): self
    {
        // Adicionar grupo se estiver definido
        $fullPath = $this->currentGroup . $path;
        
        $route = [
            'method' => $method,
            'path' => $fullPath,
            'handler' => $handler,
            'pattern' => $this->convertToPattern($fullPath),
            'middleware' => []
        ];
        
        $this->routes[] = $route;
        
        return $this;
    }
    
    /**
     * Converter caminho em pattern regex
     */
    private function convertToPattern(string $path): string
    {
        // Escapar barras
        $pattern = preg_replace('/\//', '\\/', $path);
        
        // Substituir parâmetros dinâmicos {param} por regex
        $pattern = preg_replace('/\{([^}]+)\}/', '([^/]+)', $pattern);
        
        // Adicionar âncoras
        return '/^' . $pattern . '$/';
    }
    
    /**
     * Extrair parâmetros da URL
     */
    private function extractParams(string $pattern, string $path, string $routePath): array
    {
        $params = [];
        
        // Encontrar matches do pattern
        if (preg_match($pattern, $path, $matches)) {
            // Remover match completo
            array_shift($matches);
            
            // Encontrar nomes dos parâmetros na rota original
            preg_match_all('/\{([^}]+)\}/', $routePath, $paramNames);
            
            if (isset($paramNames[1])) {
                foreach ($paramNames[1] as $index => $paramName) {
                    if (isset($matches[$index])) {
                        $params[$paramName] = $matches[$index];
                    }
                }
            }
        }
        
        return $params;
    }
    
    /**
     * Definir middleware para a última rota adicionada
     */
    public function middleware(string|array $middleware): self
    {
        if (!empty($this->routes)) {
            $lastRoute = &$this->routes[count($this->routes) - 1];
            $lastRoute['middleware'] = is_array($middleware) ? $middleware : [$middleware];
        }
        
        return $this;
    }
    
    /**
     * Agrupar rotas com prefixo comum
     */
    public function group(string $prefix, callable $callback): void
    {
        $previousGroup = $this->currentGroup;
        $this->currentGroup = $previousGroup . $prefix;
        
        // Executar callback para definir rotas do grupo
        $callback($this);
        
        // Restaurar grupo anterior
        $this->currentGroup = $previousGroup;
    }
    
    /**
     * Processar requisição e encontrar rota correspondente
     */
    public function dispatch(): void
    {
        $method = $_SERVER['REQUEST_METHOD'];
        $path = $this->getCurrentPath();
        
        // Procurar rota correspondente
        $matchedRoute = null;
        $params = [];
        
        foreach ($this->routes as $route) {
            if ($route['method'] === $method && preg_match($route['pattern'], $path)) {
                $matchedRoute = $route;
                $params = $this->extractParams($route['pattern'], $path, $route['path']);
                break;
            }
        }
        
        if ($matchedRoute === null) {
            $this->handleNotFound($method, $path);
            return;
        }
        
        try {
            // Executar middlewares
            $this->executeMiddleware($matchedRoute['middleware']);
            
            // Executar handler da rota
            $this->executeHandler($matchedRoute['handler'], $params);
            
        } catch (Exception $e) {
            $this->handleError($e);
        }
    }
    
    /**
     * Obter caminho atual da requisição
     */
    private function getCurrentPath(): string
    {
        $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        
        // Remover prefixos se necessário
        $scriptName = dirname($_SERVER['SCRIPT_NAME']);
        if ($scriptName !== '/') {
            $path = substr($path, strlen($scriptName));
        }
        
        return $path ?: '/';
    }
    
    /**
     * Executar middleware da rota
     */
    private function executeMiddleware(array $middleware): void
    {
        foreach ($middleware as $middlewareName) {
            $middlewareClass = $this->resolveMiddleware($middlewareName);
            
            if ($middlewareClass) {
                $instance = new $middlewareClass();
                if (method_exists($instance, 'handle')) {
                    $instance->handle();
                }
            }
        }
    }
    
    /**
     * Resolver classe de middleware
     */
    private function resolveMiddleware(string $name): ?string
    {
        $middlewareMap = [
            'auth' => 'VitalH2X\\Middleware\\AuthMiddleware',
            'cors' => 'VitalH2X\\Middleware\\CorsMiddleware',
            'rate_limit' => 'VitalH2X\\Middleware\\RateLimitMiddleware',
            'log' => 'VitalH2X\\Middleware\\LogMiddleware'
        ];
        
        return $middlewareMap[$name] ?? null;
    }
    
    /**
     * Executar handler da rota
     */
    private function executeHandler($handler, array $params): void
    {
        if (is_callable($handler)) {
            // Função anônima
            call_user_func($handler, $params);
            
        } elseif (is_string($handler) && strpos($handler, '@') !== false) {
            // Controller@method
            [$controllerName, $methodName] = explode('@', $handler);
            
            $controllerClass = 'VitalH2X\\Controllers\\' . $controllerName;
            
            if (!class_exists($controllerClass)) {
                throw new Exception("Controller {$controllerClass} não encontrado");
            }
            
            $controller = new $controllerClass();
            
            if (!method_exists($controller, $methodName)) {
                throw new Exception("Método {$methodName} não encontrado no controller {$controllerName}");
            }
            
            $controller->$methodName($params);
            
        } else {
            throw new Exception("Handler de rota inválido");
        }
    }
    
    /**
     * Lidar com rota não encontrada (404)
     */
    private function handleNotFound(string $method, string $path): void
    {
        Response::json([
            'success' => false,
            'message' => 'Endpoint não encontrado',
            'error' => [
                'code' => 'NOT_FOUND',
                'details' => "Rota {$method} {$path} não existe"
            ]
        ], 404);
    }
    
    /**
     * Lidar com erros (500)
     */
    private function handleError(Exception $e): void
    {
        Response::json([
            'success' => false,
            'message' => 'Erro interno do servidor',
            'error' => [
                'code' => 'SERVER_ERROR',
                'details' => DEBUG_MODE ? $e->getMessage() : 'Erro interno'
            ]
        ], 500);
    }
    
    /**
     * Listar todas as rotas registradas
     */
    public function getRoutes(): array
    {
        return array_map(function($route) {
            return [
                'method' => $route['method'],
                'path' => $route['path'],
                'middleware' => $route['middleware']
            ];
        }, $this->routes);
    }
    
    /**
     * Gerar URL para uma rota nomeada
     */
    public function url(string $name, array $params = []): string
    {
        // Implementar se necessário para links
        return '';
    }
}