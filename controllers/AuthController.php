<?php

namespace VitalH2X\Controllers;

use Exception;
use VitalH2X\Services\AuthService;
use VitalH2X\Core\Response;
use VitalH2X\Core\Validator;
use VitalH2X\Utils\Logger;

/**
 * VitalH2X AuthController - Endpoints de autenticação
 * 
 * Controlador para gerenciar autenticação da API REST
 * Endpoints: login, refresh, logout, me
 */
class AuthController
{
    private AuthService $authService;
    private Logger $logger;
    
    public function __construct()
    {
        $this->authService = new AuthService();
        $this->logger = Logger::getInstance();
    }
    
    /**
     * POST /api/auth/login - Login do usuário
     */
    public function login(): void
    {
        try {
            $data = $this->getRequestData();
            
            // Validar dados de entrada
            $validator = Validator::make($data, [
                'email' => 'required|email',
                'password' => 'required|min:1'
            ], [
                'email.required' => 'Email é obrigatório',
                'email.email' => 'Email deve ser válido',
                'password.required' => 'Senha é obrigatória'
            ]);
            
            if (!$validator->validate()) {
                Response::validationError($validator->getErrors());
                return;
            }
            
            // Fazer login
            $result = $this->authService->login($data['email'], $data['password']);
            
            Response::success($result, 'Login realizado com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'LOGIN_ENDPOINT_ERROR');
        }
    }
    
    /**
     * POST /api/auth/refresh - Renovar token JWT
     */
    public function refresh(): void
    {
        try {
            $data = $this->getRequestData();
            
            // Validar refresh token
            $validator = Validator::make($data, [
                'refresh_token' => 'required|string'
            ], [
                'refresh_token.required' => 'Refresh token é obrigatório'
            ]);
            
            if (!$validator->validate()) {
                Response::validationError($validator->getErrors());
                return;
            }
            
            // Renovar tokens
            $result = $this->authService->refreshToken($data['refresh_token']);
            
            Response::success($result, 'Token renovado com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'REFRESH_ENDPOINT_ERROR');
        }
    }
    
    /**
     * POST /api/auth/logout - Logout seguro
     */
    public function logout(): void
    {
        try {
            $token = $this->extractToken();
            
            if (!$token) {
                Response::unauthorized('Token de acesso requerido');
                return;
            }
            
            // Fazer logout
            $success = $this->authService->logout($token);
            
            if ($success) {
                Response::success([], 'Logout realizado com sucesso');
            } else {
                Response::serverError('Falha ao realizar logout');
            }
            
        } catch (Exception $e) {
            $this->handleException($e, 'LOGOUT_ENDPOINT_ERROR');
        }
    }
    
    /**
     * GET /api/auth/me - Dados do usuário atual
     */
    public function me(): void
    {
        try {
            $token = $this->extractToken();
            
            if (!$token) {
                Response::unauthorized('Token de acesso requerido');
                return;
            }
            
            // Obter usuário atual
            $user = $this->authService->getCurrentUser($token);
            
            if (!$user) {
                Response::unauthorized('Token inválido ou usuário inativo');
                return;
            }
            
            // Verificar se token está próximo do vencimento
            $tokenInfo = [
                'near_expiry' => $this->authService->isTokenNearExpiry($token)
            ];
            
            Response::success([
                'user' => $user,
                'token_info' => $tokenInfo
            ], 'Dados do usuário obtidos com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'ME_ENDPOINT_ERROR');
        }
    }
    
    /**
     * POST /api/auth/change-password - Alterar senha
     */
    public function changePassword(): void
    {
        try {
            $token = $this->extractToken();
            
            if (!$token) {
                Response::unauthorized('Token de acesso requerido');
                return;
            }
            
            $user = $this->authService->getCurrentUser($token);
            
            if (!$user) {
                Response::unauthorized('Token inválido');
                return;
            }
            
            $data = $this->getRequestData();
            
            // Validar dados
            $validator = Validator::make($data, [
                'current_password' => 'required',
                'new_password' => 'required|min:' . MIN_PASSWORD_LENGTH,
                'confirm_password' => 'required'
            ], [
                'current_password.required' => 'Senha atual é obrigatória',
                'new_password.required' => 'Nova senha é obrigatória',
                'new_password.min' => 'Nova senha deve ter pelo menos ' . MIN_PASSWORD_LENGTH . ' caracteres',
                'confirm_password.required' => 'Confirmação de senha é obrigatória'
            ]);
            
            if (!$validator->validate()) {
                Response::validationError($validator->getErrors());
                return;
            }
            
            // Verificar se senhas coincidem
            if ($data['new_password'] !== $data['confirm_password']) {
                Response::validationError(['confirm_password' => ['Confirmação de senha não confere']]);
                return;
            }
            
            // Alterar senha
            $success = $this->authService->changePassword(
                $user['id'],
                $data['current_password'],
                $data['new_password']
            );
            
            if ($success) {
                Response::success([], 'Senha alterada com sucesso');
            } else {
                Response::serverError('Falha ao alterar senha');
            }
            
        } catch (Exception $e) {
            $this->handleException($e, 'CHANGE_PASSWORD_ENDPOINT_ERROR');
        }
    }
    
    /**
     * GET /api/auth/token-info - Informações do token (debug)
     */
    public function tokenInfo(): void
    {
        try {
            if (!DEBUG_MODE) {
                Response::notFound();
                return;
            }
            
            $token = $this->extractToken();
            
            if (!$token) {
                Response::unauthorized('Token de acesso requerido');
                return;
            }
            
            $tokenInfo = $this->authService->getTokenInfo($token);
            
            Response::success($tokenInfo, 'Informações do token');
            
        } catch (Exception $e) {
            $this->handleException($e, 'TOKEN_INFO_ENDPOINT_ERROR');
        }
    }
    
    /**
     * POST /api/auth/check-password-strength - Verificar força da senha
     */
    public function checkPasswordStrength(): void
    {
        try {
            $data = $this->getRequestData();
            
            if (!isset($data['password'])) {
                Response::validationError(['password' => ['Senha é obrigatória']]);
                return;
            }
            
            $strength = $this->authService->checkPasswordStrength($data['password']);
            
            Response::success($strength, 'Força da senha avaliada');
            
        } catch (Exception $e) {
            $this->handleException($e, 'PASSWORD_STRENGTH_ENDPOINT_ERROR');
        }
    }
    
    /**
     * Extrair token do header Authorization
     */
    private function extractToken(): ?string
    {
        $jwt = new \VitalH2X\Utils\JWT();
        return $jwt->extractTokenFromHeader();
    }
    
    /**
     * Obter dados da requisição
     */
    private function getRequestData(): array
    {
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            Response::validationError(['json' => ['Formato JSON inválido']]);
            exit;
        }
        
        return $data ?: [];
    }
    
    /**
     * Tratar exceções
     */
    private function handleException(Exception $e, string $context): void
    {
        $this->logger->error($context, [
            'message' => $e->getMessage(),
            'code' => $e->getCode(),
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]);
        
        $code = $e->getCode();
        $message = $e->getMessage();
        
        switch ($code) {
            case 401:
                Response::unauthorized($message);
                break;
            case 429:
                Response::rateLimited($message);
                break;
            case 400:
                Response::error('BAD_REQUEST', $message, null, 400);
                break;
            default:
                Response::serverError('Erro interno do servidor', DEBUG_MODE ? $message : null);
                break;
        }
    }
}