<?php

namespace VitalH2X\Middleware;

use VitalH2X\Core\Response;
use VitalH2X\Utils\Helpers;

/**
 * VitalH2X CorsMiddleware - Headers CORS automáticos
 * 
 * Middleware para configurar CORS para comunicação com Flutter
 */
class CorsMiddleware
{
    private array $config;
    
    public function __construct()
    {
        $this->config = require __DIR__ . '/../config/cors.php';
    }
    
    /**
     * Processar middleware CORS
     */
    public function handle(): void
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        
        // Verificar se origem é permitida
        if ($this->isOriginAllowed($origin)) {
            header('Access-Control-Allow-Origin: ' . $origin);
        } else {
            // Se debug está ativo, permitir origens locais para desenvolvimento
            if ($this->config['environment']['development']['debug_cors'] ?? false) {
                if ($this->isLocalDevelopmentOrigin($origin)) {
                    header('Access-Control-Allow-Origin: ' . $origin);
                }
            }
        }
        
        // Headers CORS básicos
        header('Access-Control-Allow-Methods: ' . implode(', ', $this->config['allowed_methods']));
        header('Access-Control-Allow-Headers: ' . implode(', ', $this->config['allowed_headers']));
        header('Access-Control-Expose-Headers: ' . implode(', ', $this->config['exposed_headers']));
        
        // Suporte a credenciais se configurado
        if ($this->config['supports_credentials']) {
            header('Access-Control-Allow-Credentials: true');
        }
        
        // Cache de preflight
        header('Access-Control-Max-Age: ' . $this->config['max_age']);
        
        // Headers de segurança adicionais
        foreach ($this->config['security_headers'] as $name => $value) {
            header($name . ': ' . $value);
        }
        
        // Tratar requisições OPTIONS (preflight)
        if ($method === 'OPTIONS') {
            $this->handlePreflight();
        }
    }
    
    /**
     * Verificar se origem é permitida
     */
    private function isOriginAllowed(string $origin): bool
    {
        if (empty($origin)) {
            return false;
        }
        
        // Permitir todas as origens se configurado (não recomendado para produção)
        if ($this->config['environment']['development']['allow_all_origins'] ?? false) {
            return !Helpers::isProduction();
        }
        
        // Verificar lista de origens permitidas
        return in_array($origin, $this->config['allowed_origins']);
    }
    
    /**
     * Verificar se é origem de desenvolvimento local
     */
    private function isLocalDevelopmentOrigin(string $origin): bool
    {
        $localPatterns = [
            'http://localhost',
            'https://localhost',
            'http://127.0.0.1',
            'https://127.0.0.1',
            'capacitor://localhost',
            'ionic://localhost'
        ];
        
        foreach ($localPatterns as $pattern) {
            if (str_starts_with($origin, $pattern)) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Tratar requisição preflight OPTIONS
     */
    private function handlePreflight(): void
    {
        // Verificar se é realmente uma requisição preflight
        $requestMethod = $_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD'] ?? '';
        $requestHeaders = $_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'] ?? '';
        
        if (!empty($requestMethod)) {
            // Validar método solicitado
            if (!in_array($requestMethod, $this->config['allowed_methods'])) {
                http_response_code(405); // Method Not Allowed
                exit;
            }
            
            // Validar headers solicitados
            if (!empty($requestHeaders)) {
                $requestedHeaders = array_map('trim', explode(',', $requestHeaders));
                
                foreach ($requestedHeaders as $header) {
                    if (!in_array($header, $this->config['allowed_headers'])) {
                        http_response_code(400); // Bad Request
                        exit;
                    }
                }
            }
        }
        
        // Resposta vazia para preflight
        Response::cors();
    }
    
    /**
     * Configurar CORS dinamicamente baseado na origem
     */
    public function configureDynamicCors(): void
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        
        // Configurações específicas por origem
        $originConfigs = [
            'https://app.vitalh2x.com' => [
                'allow_credentials' => true,
                'max_age' => 86400
            ],
            'capacitor://localhost' => [
                'allow_credentials' => true,
                'max_age' => 3600
            ]
        ];
        
        if (isset($originConfigs[$origin])) {
            $config = $originConfigs[$origin];
            
            if ($config['allow_credentials'] ?? false) {
                header('Access-Control-Allow-Credentials: true');
            }
            
            header('Access-Control-Max-Age: ' . ($config['max_age'] ?? $this->config['max_age']));
        }
        
        $this->handle();
    }
    
    /**
     * Verificar se requisição é cross-origin
     */
    public function isCrossOrigin(): bool
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        
        if (empty($origin)) {
            return false;
        }
        
        $originHost = parse_url($origin, PHP_URL_HOST);
        return $originHost !== $host;
    }
    
    /**
     * Log de requisições CORS para debug
     */
    public function logCorsRequest(): void
    {
        if (!($this->config['environment']['development']['debug_cors'] ?? false)) {
            return;
        }
        
        $logger = \VitalH2X\Utils\Logger::getInstance();
        
        $logger->debug('CORS_REQUEST', [
            'origin' => $_SERVER['HTTP_ORIGIN'] ?? null,
            'method' => $_SERVER['REQUEST_METHOD'] ?? null,
            'request_method' => $_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD'] ?? null,
            'request_headers' => $_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'] ?? null,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'is_cross_origin' => $this->isCrossOrigin()
        ]);
    }
    
    /**
     * Middleware específico para Flutter Web
     */
    public function handleFlutterWeb(): void
    {
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        // Detectar Flutter Web
        if (str_contains(strtolower($userAgent), 'flutter')) {
            // Headers específicos para Flutter Web
            header('Access-Control-Allow-Private-Network: true');
            header('Access-Control-Allow-Origin-Pattern: http://localhost:*');
        }
        
        $this->handle();
    }
    
    /**
     * Verificar violações de política CORS
     */
    public function checkCorsViolations(): void
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        
        if (!empty($origin) && !$this->isOriginAllowed($origin) && !$this->isLocalDevelopmentOrigin($origin)) {
            $logger = \VitalH2X\Utils\Logger::getInstance();
            
            $logger->security('CORS_VIOLATION', [
                'origin' => $origin,
                'method' => $_SERVER['REQUEST_METHOD'] ?? null,
                'uri' => $_SERVER['REQUEST_URI'] ?? null,
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
                'ip' => Helpers::getRealIpAddress(),
                'severity' => 'medium'
            ]);
        }
    }
    
    /**
     * Aplicar política CORS restrita
     */
    public function applyRestrictivePolicy(): void
    {
        if (Helpers::isProduction()) {
            // Em produção, aplicar política mais restrita
            $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
            
            if ($this->isOriginAllowed($origin)) {
                header('Access-Control-Allow-Origin: ' . $origin);
                
                // Verificar HTTPS em produção
                if ($this->config['security']['require_https'] && !str_starts_with($origin, 'https://')) {
                    http_response_code(400);
                    exit('HTTPS requerido em produção');
                }
            } else {
                // Não definir header CORS se origem não for permitida
                http_response_code(403);
                exit('Origem não permitida');
            }
        }
        
        $this->handle();
    }
    
    /**
     * Configurar headers para desenvolvimento
     */
    public function developmentMode(): void
    {
        if (!Helpers::isProduction()) {
            // Headers mais permissivos para desenvolvimento
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Methods: *');
            header('Access-Control-Allow-Headers: *');
            
            // Log para debug
            $this->logCorsRequest();
        } else {
            $this->handle();
        }
    }
}