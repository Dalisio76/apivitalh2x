<?php

namespace VitalH2X\Middleware;

use Exception;
use VitalH2X\Core\Response;
use VitalH2X\Utils\JWT;
use VitalH2X\Utils\Logger;
use VitalH2X\Services\AuthService;

/**
 * VitalH2X AuthMiddleware - Verificação JWT
 * 
 * Middleware para verificar autenticação e autorização
 */
class AuthMiddleware
{
    private JWT $jwt;
    private Logger $logger;
    private AuthService $authService;
    private array $config;
    
    public function __construct()
    {
        $this->jwt = new JWT();
        $this->logger = Logger::getInstance();
        $this->authService = new AuthService();
        $this->config = require __DIR__ . '/../config/auth.php';
    }
    
    /**
     * Processar middleware de autenticação
     */
    public function handle(): void
    {
        try {
            // Verificar se rota é pública
            if ($this->isPublicRoute()) {
                return;
            }
            
            // Extrair token
            $token = $this->jwt->extractTokenFromHeader();
            
            if (!$token) {
                $this->logger->security('MISSING_AUTH_TOKEN', [
                    'uri' => $_SERVER['REQUEST_URI'] ?? '',
                    'method' => $_SERVER['REQUEST_METHOD'] ?? ''
                ]);
                
                Response::unauthorized('Token de acesso requerido');
                return;
            }
            
            // Validar token
            $payload = $this->jwt->validateToken($token);
            
            // Verificar se usuário está ativo
            $user = $this->authService->getCurrentUser($token);
            
            if (!$user) {
                $this->logger->security('INVALID_USER_TOKEN', [
                    'user_id' => $payload['user_id'] ?? null,
                    'severity' => 'medium'
                ]);
                
                Response::unauthorized('Token inválido ou usuário inativo');
                return;
            }
            
            // Verificar permissões se necessário
            $requiredPermission = $this->getRequiredPermission();
            
            if ($requiredPermission && !$this->jwt->hasPermission($payload, $requiredPermission)) {
                $this->logger->security('PERMISSION_DENIED', [
                    'user_id' => $user['id'],
                    'permission' => $requiredPermission,
                    'user_role' => $user['role'],
                    'severity' => 'high'
                ]);
                
                Response::forbidden('Acesso negado. Permissão insuficiente');
                return;
            }
            
            // Adicionar informações do usuário ao contexto global
            $_SESSION['current_user'] = $user;
            $_SESSION['token_payload'] = $payload;
            
        } catch (Exception $e) {
            $this->logger->error('AUTH_MIDDLEWARE_ERROR', [
                'message' => $e->getMessage(),
                'code' => $e->getCode()
            ]);
            
            if ($e->getCode() === 401) {
                Response::unauthorized($e->getMessage());
            } else {
                Response::serverError('Erro de autenticação');
            }
        }
    }
    
    /**
     * Verificar se a rota atual é pública
     */
    private function isPublicRoute(): bool
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        
        // Remover query string
        $uri = parse_url($uri, PHP_URL_PATH);
        
        $routePattern = $method . ':' . $uri;
        
        foreach ($this->config['public_routes'] as $publicRoute) {
            // Verificar match exato
            if ($routePattern === $publicRoute) {
                return true;
            }
            
            // Verificar wildcard
            if (str_ends_with($publicRoute, '*')) {
                $prefix = substr($publicRoute, 0, -1);
                if (str_starts_with($routePattern, $prefix)) {
                    return true;
                }
            }
        }
        
        return false;
    }
    
    /**
     * Obter permissão necessária para a rota atual
     */
    private function getRequiredPermission(): ?string
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        
        // Remover query string
        $uri = parse_url($uri, PHP_URL_PATH);
        
        // Mapear rotas para permissões
        $routePermissions = [
            // Clientes
            'GET:/api/clients' => 'clients.read',
            'POST:/api/clients' => 'clients.create',
            'PUT:/api/clients' => 'clients.update',
            'DELETE:/api/clients' => 'clients.delete',
            
            // Leituras
            'GET:/api/readings' => 'readings.read',
            'POST:/api/readings' => 'readings.create',
            'PUT:/api/readings' => 'readings.update',
            'DELETE:/api/readings' => 'readings.delete',
            
            // Pagamentos
            'GET:/api/payments' => 'payments.read',
            'POST:/api/payments' => 'payments.create',
            'PUT:/api/payments' => 'payments.update',
            'DELETE:/api/payments' => 'payments.delete',
            
            // Usuários (apenas admin)
            'GET:/api/users' => 'users.read',
            'POST:/api/users' => 'users.create',
            'PUT:/api/users' => 'users.update',
            'DELETE:/api/users' => 'users.delete',
            
            // Sincronização
            'POST:/api/sync' => 'sync.execute',
            'GET:/api/sync' => 'sync.read',
            
            // Relatórios
            'GET:/api/reports' => 'reports.read'
        ];
        
        $routePattern = $method . ':' . $uri;
        
        // Verificar match exato
        if (isset($routePermissions[$routePattern])) {
            return $routePermissions[$routePattern];
        }
        
        // Verificar padrões dinâmicos (com IDs)
        foreach ($routePermissions as $pattern => $permission) {
            if ($this->matchRoutePattern($routePattern, $pattern)) {
                return $permission;
            }
        }
        
        return null; // Sem permissão específica necessária
    }
    
    /**
     * Verificar se padrão de rota coincide
     */
    private function matchRoutePattern(string $actualRoute, string $pattern): bool
    {
        // Converter padrão em regex
        $regex = preg_replace('/\{[^}]+\}/', '[^/]+', $pattern);
        $regex = '/^' . str_replace('/', '\/', $regex) . '$/';
        
        return preg_match($regex, $actualRoute) === 1;
    }
    
    /**
     * Obter usuário atual (helper para controllers)
     */
    public static function getCurrentUser(): ?array
    {
        return $_SESSION['current_user'] ?? null;
    }
    
    /**
     * Obter payload do token (helper para controllers)
     */
    public static function getTokenPayload(): ?array
    {
        return $_SESSION['token_payload'] ?? null;
    }
    
    /**
     * Verificar se usuário tem permissão específica
     */
    public static function hasPermission(string $permission): bool
    {
        $payload = self::getTokenPayload();
        
        if (!$payload) {
            return false;
        }
        
        $jwt = new JWT();
        return $jwt->hasPermission($payload, $permission);
    }
    
    /**
     * Verificar se usuário tem role específico
     */
    public static function hasRole(string $role): bool
    {
        $user = self::getCurrentUser();
        return $user && $user['role'] === $role;
    }
    
    /**
     * Middleware específico para admin
     */
    public function requireAdmin(): void
    {
        $this->handle();
        
        if (!self::hasRole(USER_ROLE_ADMIN)) {
            $this->logger->security('ADMIN_ACCESS_DENIED', [
                'user_id' => self::getCurrentUser()['id'] ?? null,
                'severity' => 'critical'
            ]);
            
            Response::forbidden('Acesso restrito a administradores');
        }
    }
    
    /**
     * Middleware específico para cashier ou admin
     */
    public function requireCashierOrAdmin(): void
    {
        $this->handle();
        
        $user = self::getCurrentUser();
        $allowedRoles = [USER_ROLE_ADMIN, USER_ROLE_CASHIER];
        
        if (!$user || !in_array($user['role'], $allowedRoles)) {
            $this->logger->security('CASHIER_ACCESS_DENIED', [
                'user_id' => $user['id'] ?? null,
                'user_role' => $user['role'] ?? null,
                'severity' => 'high'
            ]);
            
            Response::forbidden('Acesso restrito a caixa ou administrador');
        }
    }
    
    /**
     * Verificar rate limiting por usuário
     */
    public function checkUserRateLimit(int $maxRequests = 1000, int $windowSeconds = 3600): void
    {
        $user = self::getCurrentUser();
        
        if (!$user) {
            return;
        }
        
        $cacheFile = __DIR__ . '/../storage/user_rate_limit.json';
        
        if (!file_exists($cacheFile)) {
            $dir = dirname($cacheFile);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            file_put_contents($cacheFile, '{}');
        }
        
        $data = json_decode(file_get_contents($cacheFile), true) ?: [];
        $userId = $user['id'];
        $currentTime = time();
        
        if (!isset($data[$userId])) {
            $data[$userId] = ['count' => 0, 'window_start' => $currentTime];
        }
        
        $userLimit = $data[$userId];
        
        // Reset contador se janela expirou
        if ($currentTime - $userLimit['window_start'] >= $windowSeconds) {
            $userLimit = ['count' => 0, 'window_start' => $currentTime];
        }
        
        $userLimit['count']++;
        $data[$userId] = $userLimit;
        
        if ($userLimit['count'] > $maxRequests) {
            $this->logger->security('USER_RATE_LIMIT_EXCEEDED', [
                'user_id' => $userId,
                'request_count' => $userLimit['count'],
                'severity' => 'high'
            ]);
            
            Response::rateLimited('Limite de requisições por usuário excedido');
            return;
        }
        
        file_put_contents($cacheFile, json_encode($data));
    }
}