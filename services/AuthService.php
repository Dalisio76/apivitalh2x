<?php

namespace VitalH2X\Services;

use Exception;
use VitalH2X\Models\User;
use VitalH2X\Utils\JWT;
use VitalH2X\Utils\Logger;
use VitalH2X\Utils\Helpers;

/**
 * VitalH2X AuthService - Lógica de autenticação
 * 
 * Serviço para gerenciar autenticação, login, logout e JWT tokens
 */
class AuthService
{
    private User $userModel;
    private JWT $jwt;
    private Logger $logger;
    private array $config;
    
    public function __construct()
    {
        $this->userModel = new User();
        $this->jwt = new JWT();
        $this->logger = Logger::getInstance();
        $this->config = require __DIR__ . '/../config/auth.php';
    }
    
    /**
     * Fazer login do usuário
     */
    public function login(string $email, string $password): array
    {
        // Log da tentativa de login
        $this->logger->audit('LOGIN_ATTEMPT', [
            'email' => $email,
            'ip_address' => Helpers::getRealIpAddress()
        ]);
        
        // Verificar rate limiting
        if (!$this->checkRateLimit($email)) {
            $this->logger->security('LOGIN_RATE_LIMIT_EXCEEDED', [
                'email' => $email,
                'severity' => 'high'
            ]);
            throw new Exception("Muitas tentativas de login. Tente novamente em " . 
                               ($this->config['security']['lockout_duration'] / 60) . " minutos.", 429);
        }
        
        try {
            // Verificar credenciais
            $user = $this->userModel->verifyCredentials($email, $password);
            
            if (!$user) {
                $this->recordFailedLogin($email);
                throw new Exception("Credenciais inválidas", 401);
            }
            
            // Limpar tentativas falhadas
            $this->clearFailedLogins($email);
            
            // Gerar tokens
            $userPayload = $this->jwt->createUserPayload($user);
            $accessToken = $this->jwt->generateAccessToken($userPayload);
            $refreshToken = $this->jwt->generateRefreshToken($userPayload);
            
            // Log de login bem-sucedido
            $this->logger->audit('LOGIN_SUCCESS', [
                'user_id' => $user['id'],
                'email' => $email,
                'role' => $user['role']
            ]);
            
            return [
                'user' => $user,
                'access_token' => $accessToken,
                'refresh_token' => $refreshToken,
                'token_type' => 'Bearer',
                'expires_in' => $this->config['jwt']['access_token_ttl']
            ];
            
        } catch (Exception $e) {
            if ($e->getCode() !== 401) {
                $this->logger->error('LOGIN_ERROR', [
                    'email' => $email,
                    'error' => $e->getMessage()
                ]);
            }
            throw $e;
        }
    }
    
    /**
     * Refresh tokens
     */
    public function refreshToken(string $refreshToken): array
    {
        try {
            $newTokens = $this->jwt->refreshTokens($refreshToken);
            
            // Log do refresh
            $payload = $this->jwt->validateToken($refreshToken);
            $this->logger->audit('TOKEN_REFRESH', [
                'user_id' => $payload['user_id'] ?? null
            ]);
            
            return $newTokens;
            
        } catch (Exception $e) {
            $this->logger->security('TOKEN_REFRESH_FAILED', [
                'error' => $e->getMessage(),
                'severity' => 'medium'
            ]);
            throw new Exception("Token de refresh inválido", 401);
        }
    }
    
    /**
     * Logout do usuário
     */
    public function logout(string $token): bool
    {
        try {
            $payload = $this->jwt->validateToken($token);
            
            // Adicionar token à blacklist se tiver JTI
            if (isset($payload['jti'])) {
                $this->jwt->blacklistToken($payload['jti']);
            }
            
            // Log do logout
            $this->logger->audit('LOGOUT', [
                'user_id' => $payload['user_id'] ?? null
            ]);
            
            return true;
            
        } catch (Exception $e) {
            $this->logger->error('LOGOUT_ERROR', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
    
    /**
     * Obter usuário atual do token
     */
    public function getCurrentUser(string $token): ?array
    {
        try {
            $payload = $this->jwt->validateToken($token);
            $userId = $payload['user_id'] ?? null;
            
            if (!$userId) {
                return null;
            }
            
            $user = $this->userModel->findById($userId);
            
            if (!$user || !$user['is_active']) {
                return null;
            }
            
            // Remover dados sensíveis
            unset($user['password_hash']);
            
            return $user;
            
        } catch (Exception $e) {
            return null;
        }
    }
    
    /**
     * Verificar permissão do usuário
     */
    public function checkPermission(string $token, string $permission): bool
    {
        try {
            $payload = $this->jwt->validateToken($token);
            return $this->jwt->hasPermission($payload, $permission);
            
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Alterar senha
     */
    public function changePassword(string $userId, string $currentPassword, string $newPassword): bool
    {
        try {
            // Validar nova senha
            if (strlen($newPassword) < MIN_PASSWORD_LENGTH) {
                throw new Exception("Nova senha deve ter pelo menos " . MIN_PASSWORD_LENGTH . " caracteres");
            }
            
            $result = $this->userModel->changePassword($userId, $newPassword, $currentPassword);
            
            if ($result) {
                $this->logger->audit('PASSWORD_CHANGED', [
                    'user_id' => $userId
                ]);
            }
            
            return $result;
            
        } catch (Exception $e) {
            $this->logger->error('PASSWORD_CHANGE_ERROR', [
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Reset password (admin function)
     */
    public function resetPassword(string $userId): string
    {
        try {
            $tempPassword = $this->userModel->resetPassword($userId);
            
            $this->logger->audit('PASSWORD_RESET', [
                'user_id' => $userId
            ]);
            
            return $tempPassword;
            
        } catch (Exception $e) {
            $this->logger->error('PASSWORD_RESET_ERROR', [
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Verificar rate limiting
     */
    private function checkRateLimit(string $email): bool
    {
        $cacheFile = __DIR__ . '/../storage/rate_limit.json';
        $maxAttempts = $this->config['security']['max_login_attempts'];
        $lockoutDuration = $this->config['security']['lockout_duration'];
        
        // Criar arquivo se não existir
        if (!file_exists($cacheFile)) {
            $dir = dirname($cacheFile);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            file_put_contents($cacheFile, '{}');
        }
        
        $data = json_decode(file_get_contents($cacheFile), true) ?: [];
        $key = md5($email . Helpers::getRealIpAddress());
        
        if (!isset($data[$key])) {
            return true;
        }
        
        $attempts = $data[$key];
        
        // Verificar se ainda está no período de lockout
        if ($attempts['count'] >= $maxAttempts) {
            $timeSinceLastAttempt = time() - $attempts['last_attempt'];
            if ($timeSinceLastAttempt < $lockoutDuration) {
                return false;
            } else {
                // Limpar tentativas após período de lockout
                unset($data[$key]);
                file_put_contents($cacheFile, json_encode($data));
                return true;
            }
        }
        
        return true;
    }
    
    /**
     * Registrar tentativa falhada de login
     */
    private function recordFailedLogin(string $email): void
    {
        $cacheFile = __DIR__ . '/../storage/rate_limit.json';
        $data = json_decode(file_get_contents($cacheFile), true) ?: [];
        $key = md5($email . Helpers::getRealIpAddress());
        
        if (!isset($data[$key])) {
            $data[$key] = ['count' => 0, 'last_attempt' => 0];
        }
        
        $data[$key]['count']++;
        $data[$key]['last_attempt'] = time();
        
        file_put_contents($cacheFile, json_encode($data));
        
        // Log da tentativa falhada
        $this->logger->security('LOGIN_FAILED', [
            'email' => $email,
            'attempt_count' => $data[$key]['count'],
            'severity' => $data[$key]['count'] >= 3 ? 'high' : 'medium'
        ]);
    }
    
    /**
     * Limpar tentativas falhadas
     */
    private function clearFailedLogins(string $email): void
    {
        $cacheFile = __DIR__ . '/../storage/rate_limit.json';
        $data = json_decode(file_get_contents($cacheFile), true) ?: [];
        $key = md5($email . Helpers::getRealIpAddress());
        
        if (isset($data[$key])) {
            unset($data[$key]);
            file_put_contents($cacheFile, json_encode($data));
        }
    }
    
    /**
     * Validar token de acesso
     */
    public function validateAccessToken(string $token): array
    {
        return $this->jwt->validateToken($token);
    }
    
    /**
     * Verificar se token está próximo do vencimento
     */
    public function isTokenNearExpiry(string $token): bool
    {
        try {
            $payload = $this->jwt->validateToken($token);
            return $this->jwt->isTokenNearExpiry($payload);
        } catch (Exception $e) {
            return true; // Se erro, considerar expirado
        }
    }
    
    /**
     * Obter informações do token (debug)
     */
    public function getTokenInfo(string $token): array
    {
        return $this->jwt->getTokenInfo($token);
    }
    
    /**
     * Listar sessões ativas (baseado em logs)
     */
    public function getActiveSessions(string $userId): array
    {
        // Esta funcionalidade requereria armazenamento de sessões
        // Por agora, retornamos informações básicas
        $user = $this->userModel->findById($userId);
        
        if (!$user) {
            return [];
        }
        
        return [
            'user_id' => $userId,
            'last_login' => $user['last_login'],
            'is_active' => $user['is_active']
        ];
    }
    
    /**
     * Revogar todas as sessões do usuário
     */
    public function revokeAllUserSessions(string $userId): bool
    {
        // Em uma implementação completa, isso invalidaria todos os tokens do usuário
        // Por agora, apenas logamos a ação
        $this->logger->audit('REVOKE_ALL_SESSIONS', [
            'user_id' => $userId
        ]);
        
        return true;
    }
    
    /**
     * Verificar força da senha
     */
    public function checkPasswordStrength(string $password): array
    {
        $strength = 0;
        $feedback = [];
        
        // Comprimento
        if (strlen($password) >= 8) {
            $strength += 25;
        } else {
            $feedback[] = 'Senha deve ter pelo menos 8 caracteres';
        }
        
        // Maiúsculas
        if (preg_match('/[A-Z]/', $password)) {
            $strength += 25;
        } else {
            $feedback[] = 'Adicione pelo menos uma letra maiúscula';
        }
        
        // Números
        if (preg_match('/[0-9]/', $password)) {
            $strength += 25;
        } else {
            $feedback[] = 'Adicione pelo menos um número';
        }
        
        // Caracteres especiais
        if (preg_match('/[^a-zA-Z0-9]/', $password)) {
            $strength += 25;
        } else {
            $feedback[] = 'Adicione pelo menos um caractere especial';
        }
        
        $levels = ['Muito fraca', 'Fraca', 'Média', 'Forte', 'Muito forte'];
        $level = floor($strength / 20);
        
        return [
            'strength' => $strength,
            'level' => $levels[$level] ?? 'Muito fraca',
            'feedback' => $feedback
        ];
    }
}