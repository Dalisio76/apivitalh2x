<?php

namespace VitalH2X\Utils;

use Exception;
use Firebase\JWT\JWT as FirebaseJWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;

/**
 * VitalH2X JWT - Manipulação de tokens JWT
 * 
 * Wrapper para a biblioteca Firebase JWT com configurações
 * específicas do VitalH2X baseadas no config/auth.php
 */
class JWT
{
    private array $config;
    
    public function __construct()
    {
        $this->config = require __DIR__ . '/../config/auth.php';
    }
    
    /**
     * Gerar token de acesso
     */
    public function generateAccessToken(array $payload): string
    {
        $now = time();
        
        $tokenPayload = array_merge($payload, [
            'iss' => $this->config['jwt']['issuer'],       // Issuer
            'aud' => $this->config['jwt']['audience'],     // Audience
            'iat' => $now,                                 // Issued at
            'exp' => $now + $this->config['jwt']['access_token_ttl'], // Expiration
            'type' => 'access_token'
        ]);
        
        return FirebaseJWT::encode(
            $tokenPayload,
            $this->config['jwt']['secret'],
            $this->config['jwt']['algorithm']
        );
    }
    
    /**
     * Gerar token de refresh
     */
    public function generateRefreshToken(array $payload): string
    {
        $now = time();
        
        $tokenPayload = array_merge($payload, [
            'iss' => $this->config['jwt']['issuer'],
            'aud' => $this->config['jwt']['audience'],
            'iat' => $now,
            'exp' => $now + $this->config['jwt']['refresh_token_ttl'],
            'type' => 'refresh_token',
            'jti' => $this->generateJti() // JWT ID único
        ]);
        
        return FirebaseJWT::encode(
            $tokenPayload,
            $this->config['jwt']['secret'],
            $this->config['jwt']['algorithm']
        );
    }
    
    /**
     * Validar e decodificar token
     */
    public function validateToken(string $token): array
    {
        try {
            $decoded = FirebaseJWT::decode(
                $token,
                new Key($this->config['jwt']['secret'], $this->config['jwt']['algorithm'])
            );
            
            return (array) $decoded;
            
        } catch (ExpiredException $e) {
            throw new Exception('Token expirado', 401);
            
        } catch (SignatureInvalidException $e) {
            throw new Exception('Assinatura do token inválida', 401);
            
        } catch (Exception $e) {
            throw new Exception('Token inválido: ' . $e->getMessage(), 401);
        }
    }
    
    /**
     * Extrair token do header Authorization
     */
    public function extractTokenFromHeader(): ?string
    {
        $headers = $this->getAllHeaders();
        
        // Procurar por Authorization header
        if (isset($headers['Authorization'])) {
            return $this->extractBearerToken($headers['Authorization']);
        }
        
        // Procurar por X-Auth-Token header (alternativo)
        if (isset($headers['X-Auth-Token'])) {
            return $headers['X-Auth-Token'];
        }
        
        return null;
    }
    
    /**
     * Extrair Bearer token
     */
    private function extractBearerToken(string $header): ?string
    {
        if (preg_match('/Bearer\s+(.*)$/i', $header, $matches)) {
            return $matches[1];
        }
        
        return null;
    }
    
    /**
     * Obter todos os headers da requisição
     */
    private function getAllHeaders(): array
    {
        if (function_exists('apache_request_headers')) {
            return apache_request_headers();
        }
        
        // Fallback para ambientes não-Apache
        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (substr($name, 0, 5) === 'HTTP_') {
                $headerName = str_replace(
                    ' ', 
                    '-', 
                    ucwords(str_replace('_', ' ', strtolower(substr($name, 5))))
                );
                $headers[$headerName] = $value;
            }
        }
        
        return $headers;
    }
    
    /**
     * Verificar se token está próximo do vencimento
     */
    public function isTokenNearExpiry(array $payload): bool
    {
        $currentTime = time();
        $expirationTime = $payload['exp'];
        $threshold = $this->config['jwt']['access_token_ttl'] - TOKEN_REFRESH_THRESHOLD;
        
        return ($expirationTime - $currentTime) <= $threshold;
    }
    
    /**
     * Obter informações do usuário do token
     */
    public function getUserFromToken(string $token): array
    {
        $payload = $this->validateToken($token);
        
        return [
            'id' => $payload['user_id'] ?? null,
            'email' => $payload['email'] ?? null,
            'role' => $payload['role'] ?? null,
            'name' => $payload['name'] ?? null
        ];
    }
    
    /**
     * Verificar se usuário tem permissão
     */
    public function hasPermission(array $userPayload, string $permission): bool
    {
        $userRole = $userPayload['role'] ?? null;
        
        if (!$userRole || !isset($this->config['roles'][$userRole])) {
            return false;
        }
        
        $rolePermissions = $this->config['roles'][$userRole]['permissions'];
        
        // Verificar permissão exata
        if (in_array($permission, $rolePermissions)) {
            return true;
        }
        
        // Verificar permissão com wildcard (ex: users.*)
        foreach ($rolePermissions as $rolePermission) {
            if (str_ends_with($rolePermission, '.*')) {
                $prefix = substr($rolePermission, 0, -2);
                if (str_starts_with($permission, $prefix . '.')) {
                    return true;
                }
            }
        }
        
        return false;
    }
    
    /**
     * Gerar JWT ID único
     */
    private function generateJti(): string
    {
        return bin2hex(random_bytes(16));
    }
    
    /**
     * Blacklist de token (para logout seguro)
     */
    public function blacklistToken(string $jti): void
    {
        // Em produção, armazenar em cache (Redis) ou base de dados
        $blacklistFile = __DIR__ . '/../storage/jwt_blacklist.txt';
        
        // Criar diretório se não existir
        $dir = dirname($blacklistFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        
        // Adicionar JTI à blacklist com timestamp de expiração
        $expiry = time() + $this->config['refresh']['blacklist_ttl'];
        $entry = $jti . ':' . $expiry . PHP_EOL;
        
        file_put_contents($blacklistFile, $entry, FILE_APPEND | LOCK_EX);
    }
    
    /**
     * Verificar se token está na blacklist
     */
    public function isTokenBlacklisted(string $jti): bool
    {
        $blacklistFile = __DIR__ . '/../storage/jwt_blacklist.txt';
        
        if (!file_exists($blacklistFile)) {
            return false;
        }
        
        $blacklist = file($blacklistFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $currentTime = time();
        $updatedBlacklist = [];
        $isBlacklisted = false;
        
        foreach ($blacklist as $entry) {
            [$blacklistedJti, $expiry] = explode(':', $entry);
            
            // Remover entradas expiradas
            if ($expiry > $currentTime) {
                $updatedBlacklist[] = $entry;
                
                if ($blacklistedJti === $jti) {
                    $isBlacklisted = true;
                }
            }
        }
        
        // Atualizar arquivo removendo entradas expiradas
        file_put_contents($blacklistFile, implode(PHP_EOL, $updatedBlacklist) . PHP_EOL);
        
        return $isBlacklisted;
    }
    
    /**
     * Criar payload padrão do usuário
     */
    public function createUserPayload(array $user): array
    {
        return [
            'user_id' => $user['id'],
            'email' => $user['email'],
            'name' => $user['name'],
            'role' => $user['role']
        ];
    }
    
    /**
     * Refresh token - gerar novos tokens
     */
    public function refreshTokens(string $refreshToken): array
    {
        $payload = $this->validateToken($refreshToken);
        
        // Verificar se é refresh token
        if (($payload['type'] ?? '') !== 'refresh_token') {
            throw new Exception('Token de refresh inválido', 401);
        }
        
        // Verificar se está na blacklist
        if (isset($payload['jti']) && $this->isTokenBlacklisted($payload['jti'])) {
            throw new Exception('Token de refresh revogado', 401);
        }
        
        // Blacklist do token atual se rotation estiver habilitado
        if ($this->config['refresh']['rotation'] && isset($payload['jti'])) {
            $this->blacklistToken($payload['jti']);
        }
        
        // Criar payload do usuário
        $userPayload = [
            'user_id' => $payload['user_id'],
            'email' => $payload['email'],
            'name' => $payload['name'],
            'role' => $payload['role']
        ];
        
        // Gerar novos tokens
        return [
            'access_token' => $this->generateAccessToken($userPayload),
            'refresh_token' => $this->generateRefreshToken($userPayload),
            'expires_in' => $this->config['jwt']['access_token_ttl']
        ];
    }
    
    /**
     * Obter informações do token (debug)
     */
    public function getTokenInfo(string $token): array
    {
        try {
            $payload = $this->validateToken($token);
            
            return [
                'valid' => true,
                'payload' => $payload,
                'expires_at' => date('Y-m-d H:i:s', $payload['exp']),
                'issued_at' => date('Y-m-d H:i:s', $payload['iat']),
                'near_expiry' => $this->isTokenNearExpiry($payload)
            ];
            
        } catch (Exception $e) {
            return [
                'valid' => false,
                'error' => $e->getMessage()
            ];
        }
    }
}