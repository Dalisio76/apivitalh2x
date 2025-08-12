<?php

namespace VitalH2X\Middleware;

use VitalH2X\Utils\Logger;
use VitalH2X\Utils\Helpers;

/**
 * VitalH2X LogMiddleware - Log automático de requisições
 * 
 * Middleware para log automático de todas as requisições da API
 */
class LogMiddleware
{
    private Logger $logger;
    private float $startTime;
    
    public function __construct()
    {
        $this->logger = Logger::getInstance();
        $this->startTime = microtime(true);
    }
    
    /**
     * Log de início da requisição
     */
    public function handleRequest(): void
    {
        $requestData = $this->collectRequestData();
        
        // Log da requisição recebida
        $this->logger->apiRequest([
            'type' => 'request_start',
            'method' => $requestData['method'],
            'uri' => $requestData['uri'],
            'ip_address' => $requestData['ip'],
            'user_agent' => $requestData['user_agent'],
            'content_length' => $requestData['content_length'],
            'user_id' => $this->getCurrentUserId()
        ]);
        
        // Log detalhado se debug ativo
        if (DEBUG_MODE) {
            $this->logger->debug('REQUEST_DETAILS', [
                'headers' => $this->getFilteredHeaders(),
                'query_params' => $_GET,
                'request_time' => $this->startTime
            ]);
        }
    }
    
    /**
     * Log de fim da requisição
     */
    public function handleResponse(int $statusCode = 200): void
    {
        $executionTime = (microtime(true) - $this->startTime) * 1000; // em ms
        $requestData = $this->collectRequestData();
        
        // Log da resposta enviada
        $this->logger->apiRequest([
            'type' => 'request_end',
            'method' => $requestData['method'],
            'uri' => $requestData['uri'],
            'ip_address' => $requestData['ip'],
            'status_code' => $statusCode,
            'response_time' => round($executionTime, 2),
            'memory_usage' => $this->getMemoryUsage(),
            'user_id' => $this->getCurrentUserId()
        ]);
        
        // Log de performance se requisição for lenta
        if ($executionTime > 1000) { // > 1 segundo
            $this->logger->warning('SLOW_REQUEST', [
                'uri' => $requestData['uri'],
                'method' => $requestData['method'],
                'execution_time_ms' => round($executionTime, 2),
                'memory_usage' => $this->getMemoryUsage()
            ]);
        }
        
        // Log de erro se status >= 400
        if ($statusCode >= 400) {
            $severity = $statusCode >= 500 ? 'error' : 'warning';
            
            $this->logger->$severity('HTTP_ERROR_RESPONSE', [
                'status_code' => $statusCode,
                'uri' => $requestData['uri'],
                'method' => $requestData['method'],
                'ip' => $requestData['ip'],
                'user_agent' => $requestData['user_agent'],
                'user_id' => $this->getCurrentUserId()
            ]);
        }
    }
    
    /**
     * Log de requisições suspeitas
     */
    public function detectSuspiciousActivity(): void
    {
        $requestData = $this->collectRequestData();
        $suspicious = false;
        $reasons = [];
        
        // Verificar padrões suspeitos na URI
        $suspiciousPatterns = [
            '/\.\./i' => 'Directory traversal attempt',
            '/union.*select/i' => 'SQL injection attempt',
            '/<script/i' => 'XSS attempt',
            '/eval\(/i' => 'Code injection attempt',
            '/base64_decode/i' => 'Base64 code injection',
            '/wget|curl/i' => 'Remote file inclusion'
        ];
        
        $fullUri = $requestData['uri'] . '?' . $requestData['query_string'];
        
        foreach ($suspiciousPatterns as $pattern => $reason) {
            if (preg_match($pattern, $fullUri)) {
                $suspicious = true;
                $reasons[] = $reason;
            }
        }
        
        // Verificar user agent suspeito
        $userAgent = $requestData['user_agent'];
        $suspiciousUserAgents = [
            'bot', 'crawler', 'spider', 'scraper', 'scanner',
            'nikto', 'sqlmap', 'nmap', 'masscan'
        ];
        
        foreach ($suspiciousUserAgents as $suspiciousUA) {
            if (str_contains(strtolower($userAgent), $suspiciousUA)) {
                $suspicious = true;
                $reasons[] = 'Suspicious user agent: ' . $suspiciousUA;
            }
        }
        
        // Verificar tentativas de acesso a arquivos sensíveis
        $sensitiveFiles = [
            '.env', 'wp-config.php', 'config.php', 'database.yml',
            'composer.json', 'package.json', '.git', '.htaccess'
        ];
        
        foreach ($sensitiveFiles as $file) {
            if (str_contains($requestData['uri'], $file)) {
                $suspicious = true;
                $reasons[] = 'Attempt to access sensitive file: ' . $file;
            }
        }
        
        if ($suspicious) {
            $this->logger->security('SUSPICIOUS_REQUEST', [
                'reasons' => $reasons,
                'uri' => $requestData['uri'],
                'method' => $requestData['method'],
                'ip' => $requestData['ip'],
                'user_agent' => $requestData['user_agent'],
                'severity' => 'high'
            ]);
        }
    }
    
    /**
     * Log de acesso a endpoints específicos
     */
    public function logSensitiveEndpoints(): void
    {
        $requestData = $this->collectRequestData();
        $uri = $requestData['uri'];
        
        // Endpoints que devem ser sempre logados
        $sensitiveEndpoints = [
            '/api/auth/login' => 'authentication_attempt',
            '/api/auth/logout' => 'logout_attempt',
            '/api/users' => 'user_management',
            '/api/payments' => 'payment_operation',
            '/api/sync' => 'data_synchronization'
        ];
        
        foreach ($sensitiveEndpoints as $endpoint => $logType) {
            if (str_contains($uri, $endpoint)) {
                $this->logger->audit($logType, [
                    'endpoint' => $endpoint,
                    'method' => $requestData['method'],
                    'ip' => $requestData['ip'],
                    'user_id' => $this->getCurrentUserId(),
                    'timestamp' => date('Y-m-d H:i:s')
                ]);
                break;
            }
        }
    }
    
    /**
     * Log de dados de requisição POST/PUT
     */
    public function logRequestBody(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        
        if (in_array($method, ['POST', 'PUT', 'PATCH'])) {
            $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
            
            if (str_contains($contentType, 'application/json')) {
                $input = file_get_contents('php://input');
                $data = json_decode($input, true);
                
                // Filtrar dados sensíveis
                $filteredData = $this->filterSensitiveData($data);
                
                if (!empty($filteredData)) {
                    $this->logger->debug('REQUEST_BODY', [
                        'method' => $method,
                        'uri' => $_SERVER['REQUEST_URI'] ?? '',
                        'content_type' => $contentType,
                        'data' => $filteredData
                    ]);
                }
            }
        }
    }
    
    /**
     * Coletar dados da requisição
     */
    private function collectRequestData(): array
    {
        return [
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN',
            'uri' => parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH),
            'query_string' => $_SERVER['QUERY_STRING'] ?? '',
            'ip' => Helpers::getRealIpAddress(),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',
            'content_length' => $_SERVER['CONTENT_LENGTH'] ?? 0,
            'referer' => $_SERVER['HTTP_REFERER'] ?? null,
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }
    
    /**
     * Obter headers filtrados (sem dados sensíveis)
     */
    private function getFilteredHeaders(): array
    {
        $headers = [];
        
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headerName = str_replace('_', '-', substr($key, 5));
                
                // Filtrar headers sensíveis
                if (!in_array(strtolower($headerName), ['authorization', 'cookie', 'x-auth-token'])) {
                    $headers[$headerName] = $value;
                }
            }
        }
        
        return $headers;
    }
    
    /**
     * Filtrar dados sensíveis
     */
    private function filterSensitiveData(?array $data): ?array
    {
        if (!is_array($data)) {
            return null;
        }
        
        $sensitiveFields = [
            'password', 'password_hash', 'token', 'secret',
            'api_key', 'private_key', 'current_password',
            'new_password', 'confirm_password', 'refresh_token'
        ];
        
        $filtered = $data;
        
        foreach ($sensitiveFields as $field) {
            if (isset($filtered[$field])) {
                $filtered[$field] = '[FILTERED]';
            }
        }
        
        return $filtered;
    }
    
    /**
     * Obter ID do usuário atual
     */
    private function getCurrentUserId(): ?string
    {
        return $_SESSION['current_user']['id'] ?? null;
    }
    
    /**
     * Obter uso de memória
     */
    private function getMemoryUsage(): string
    {
        $bytes = memory_get_usage(true);
        return Helpers::formatFileSize($bytes);
    }
    
    /**
     * Log estatísticas da requisição
     */
    public function logRequestStats(): void
    {
        $stats = [
            'memory_usage' => $this->getMemoryUsage(),
            'memory_peak' => Helpers::formatFileSize(memory_get_peak_usage(true)),
            'execution_time_ms' => round((microtime(true) - $this->startTime) * 1000, 2),
            'included_files' => count(get_included_files()),
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        $this->logger->debug('REQUEST_STATS', $stats);
    }
    
    /**
     * Middleware completo - processar tudo
     */
    public function handle(): void
    {
        // Log inicial
        $this->handleRequest();
        
        // Detectar atividade suspeita
        $this->detectSuspiciousActivity();
        
        // Log endpoints sensíveis
        $this->logSensitiveEndpoints();
        
        // Log body de requisições se debug ativo
        if (DEBUG_MODE) {
            $this->logRequestBody();
        }
        
        // Registrar callback para log de resposta
        register_shutdown_function([$this, 'handleShutdown']);
    }
    
    /**
     * Handler para shutdown
     */
    public function handleShutdown(): void
    {
        $statusCode = http_response_code();
        $this->handleResponse($statusCode);
        
        if (DEBUG_MODE) {
            $this->logRequestStats();
        }
    }
}