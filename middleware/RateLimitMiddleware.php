<?php

namespace VitalH2X\Middleware;

use VitalH2X\Core\Response;
use VitalH2X\Utils\Helpers;
use VitalH2X\Utils\Logger;

/**
 * VitalH2X RateLimitMiddleware - Limitação de requisições
 * 
 * Middleware para controlar rate limiting por IP e prevenir abuso
 */
class RateLimitMiddleware
{
    private Logger $logger;
    private string $cacheFile;
    
    public function __construct()
    {
        $this->logger = Logger::getInstance();
        $this->cacheFile = __DIR__ . '/../storage/rate_limit_global.json';
        
        // Criar diretório se necessário
        $dir = dirname($this->cacheFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        
        // Criar arquivo se não existir
        if (!file_exists($this->cacheFile)) {
            file_put_contents($this->cacheFile, '{}');
        }
    }
    
    /**
     * Processar rate limiting
     */
    public function handle(int $maxRequests = RATE_LIMIT_MAX_REQUESTS, int $windowSeconds = RATE_LIMIT_WINDOW): void
    {
        $ip = $this->getClientIP();
        
        // Verificar rate limit
        if (!$this->checkRateLimit($ip, $maxRequests, $windowSeconds)) {
            $this->logger->security('RATE_LIMIT_EXCEEDED', [
                'ip' => $ip,
                'max_requests' => $maxRequests,
                'window_seconds' => $windowSeconds,
                'uri' => $_SERVER['REQUEST_URI'] ?? '',
                'method' => $_SERVER['REQUEST_METHOD'] ?? '',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
                'severity' => 'high'
            ]);
            
            // Headers informativos sobre rate limit
            $this->setRateLimitHeaders(0, $maxRequests, $windowSeconds);
            
            Response::rateLimited('Limite de requisições excedido. Tente novamente mais tarde.');
            return;
        }
        
        // Incrementar contador
        $remaining = $this->incrementCounter($ip, $maxRequests, $windowSeconds);
        
        // Definir headers informativos
        $this->setRateLimitHeaders($remaining, $maxRequests, $windowSeconds);
    }
    
    /**
     * Verificar se IP está dentro do limite
     */
    private function checkRateLimit(string $ip, int $maxRequests, int $windowSeconds): bool
    {
        $data = $this->loadCacheData();
        $currentTime = time();
        
        if (!isset($data[$ip])) {
            return true;
        }
        
        $ipData = $data[$ip];
        
        // Reset contador se janela expirou
        if ($currentTime - $ipData['window_start'] >= $windowSeconds) {
            return true;
        }
        
        return $ipData['count'] < $maxRequests;
    }
    
    /**
     * Incrementar contador de requisições
     */
    private function incrementCounter(string $ip, int $maxRequests, int $windowSeconds): int
    {
        $data = $this->loadCacheData();
        $currentTime = time();
        
        if (!isset($data[$ip]) || ($currentTime - $data[$ip]['window_start'] >= $windowSeconds)) {
            $data[$ip] = [
                'count' => 1,
                'window_start' => $currentTime,
                'first_request' => $currentTime
            ];
        } else {
            $data[$ip]['count']++;
        }
        
        $this->saveCacheData($data);
        
        return max(0, $maxRequests - $data[$ip]['count']);
    }
    
    /**
     * Definir headers informativos sobre rate limit
     */
    private function setRateLimitHeaders(int $remaining, int $maxRequests, int $windowSeconds): void
    {
        header('X-Rate-Limit-Limit: ' . $maxRequests);
        header('X-Rate-Limit-Remaining: ' . $remaining);
        header('X-Rate-Limit-Window: ' . $windowSeconds);
        
        if ($remaining <= 0) {
            $resetTime = time() + $windowSeconds;
            header('X-Rate-Limit-Reset: ' . $resetTime);
        }
    }
    
    /**
     * Rate limiting específico para endpoints de login
     */
    public function handleAuthEndpoints(int $maxAttempts = 5, int $windowSeconds = 900): void
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        
        // Aplicar apenas em endpoints de auth
        $authEndpoints = ['/api/auth/login', '/api/auth/refresh'];
        $isAuthEndpoint = false;
        
        foreach ($authEndpoints as $endpoint) {
            if (str_contains($uri, $endpoint)) {
                $isAuthEndpoint = true;
                break;
            }
        }
        
        if ($isAuthEndpoint && $method === 'POST') {
            $this->handle($maxAttempts, $windowSeconds);
        }
    }
    
    /**
     * Rate limiting progressivo (aumenta restrição com base no histórico)
     */
    public function handleProgressiveLimit(): void
    {
        $ip = $this->getClientIP();
        $data = $this->loadCacheData();
        
        // Verificar histórico de violações
        $violations = $this->getViolationHistory($ip);
        
        // Ajustar limites baseado no histórico
        $baseLimit = RATE_LIMIT_MAX_REQUESTS;
        $baseWindow = RATE_LIMIT_WINDOW;
        
        if ($violations > 5) {
            // IP com muitas violações - limite muito restrito
            $this->handle(50, $baseWindow);
        } elseif ($violations > 2) {
            // IP com algumas violações - limite reduzido
            $this->handle($baseLimit / 2, $baseWindow);
        } else {
            // IP normal
            $this->handle($baseLimit, $baseWindow);
        }
    }
    
    /**
     * Obter histórico de violações do IP
     */
    private function getViolationHistory(string $ip): int
    {
        $historyFile = __DIR__ . '/../storage/violation_history.json';
        
        if (!file_exists($historyFile)) {
            return 0;
        }
        
        $history = json_decode(file_get_contents($historyFile), true) ?: [];
        
        if (!isset($history[$ip])) {
            return 0;
        }
        
        // Contar violações nas últimas 24 horas
        $oneDayAgo = time() - 86400;
        $recentViolations = array_filter($history[$ip], function($timestamp) use ($oneDayAgo) {
            return $timestamp > $oneDayAgo;
        });
        
        return count($recentViolations);
    }
    
    /**
     * Registrar violação de rate limit
     */
    private function recordViolation(string $ip): void
    {
        $historyFile = __DIR__ . '/../storage/violation_history.json';
        
        $history = [];
        if (file_exists($historyFile)) {
            $history = json_decode(file_get_contents($historyFile), true) ?: [];
        }
        
        if (!isset($history[$ip])) {
            $history[$ip] = [];
        }
        
        $history[$ip][] = time();
        
        // Manter apenas últimas 24 horas
        $oneDayAgo = time() - 86400;
        $history[$ip] = array_filter($history[$ip], function($timestamp) use ($oneDayAgo) {
            return $timestamp > $oneDayAgo;
        });
        
        file_put_contents($historyFile, json_encode($history));
    }
    
    /**
     * Whitelist de IPs confiáveis
     */
    public function checkWhitelist(): bool
    {
        $ip = $this->getClientIP();
        
        // IPs whitelistados (administrativos, monitoramento, etc.)
        $whitelist = [
            '127.0.0.1',
            '::1'
            // Adicionar IPs administrativos conforme necessário
        ];
        
        return in_array($ip, $whitelist);
    }
    
    /**
     * Blacklist de IPs maliciosos
     */
    public function checkBlacklist(): bool
    {
        $ip = $this->getClientIP();
        
        $blacklistFile = __DIR__ . '/../storage/ip_blacklist.json';
        
        if (!file_exists($blacklistFile)) {
            return false;
        }
        
        $blacklist = json_decode(file_get_contents($blacklistFile), true) ?: [];
        
        return in_array($ip, $blacklist);
    }
    
    /**
     * Auto-banir IPs com muitas violações
     */
    public function checkAutoBan(): void
    {
        $ip = $this->getClientIP();
        $violations = $this->getViolationHistory($ip);
        
        // Auto-ban se mais de 10 violações em 24h
        if ($violations > 10) {
            $this->addToBlacklist($ip);
            
            $this->logger->security('IP_AUTO_BANNED', [
                'ip' => $ip,
                'violations' => $violations,
                'severity' => 'critical'
            ]);
            
            Response::error('BLOCKED', 'IP bloqueado por atividade suspeita', null, 403);
            return;
        }
    }
    
    /**
     * Adicionar IP à blacklist
     */
    private function addToBlacklist(string $ip): void
    {
        $blacklistFile = __DIR__ . '/../storage/ip_blacklist.json';
        
        $blacklist = [];
        if (file_exists($blacklistFile)) {
            $blacklist = json_decode(file_get_contents($blacklistFile), true) ?: [];
        }
        
        if (!in_array($ip, $blacklist)) {
            $blacklist[] = $ip;
            file_put_contents($blacklistFile, json_encode($blacklist));
        }
    }
    
    /**
     * Limpar dados antigos do cache
     */
    public function cleanupCache(): void
    {
        $data = $this->loadCacheData();
        $currentTime = time();
        $cleaned = [];
        
        foreach ($data as $ip => $ipData) {
            // Manter apenas dados das últimas 2 horas
            if ($currentTime - $ipData['window_start'] < 7200) {
                $cleaned[$ip] = $ipData;
            }
        }
        
        $this->saveCacheData($cleaned);
    }
    
    /**
     * Obter estatísticas de rate limiting
     */
    public function getStats(): array
    {
        $data = $this->loadCacheData();
        $currentTime = time();
        $active = 0;
        $blocked = 0;
        
        foreach ($data as $ip => $ipData) {
            if ($currentTime - $ipData['window_start'] < RATE_LIMIT_WINDOW) {
                $active++;
                if ($ipData['count'] >= RATE_LIMIT_MAX_REQUESTS) {
                    $blocked++;
                }
            }
        }
        
        return [
            'active_ips' => $active,
            'blocked_ips' => $blocked,
            'total_tracked' => count($data)
        ];
    }
    
    /**
     * Carregar dados do cache
     */
    private function loadCacheData(): array
    {
        return json_decode(file_get_contents($this->cacheFile), true) ?: [];
    }
    
    /**
     * Salvar dados no cache
     */
    private function saveCacheData(array $data): void
    {
        file_put_contents($this->cacheFile, json_encode($data));
    }
    
    /**
     * Obter IP do cliente
     */
    private function getClientIP(): string
    {
        return Helpers::getRealIpAddress();
    }
}