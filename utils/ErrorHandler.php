<?php

namespace VitalH2X\Utils;

use Exception;
use Throwable;
use VitalH2X\Core\Response;
use VitalH2X\Utils\Logger;

/**
 * VitalH2X ErrorHandler - Tratamento global de erros
 * 
 * Classe para capturar e tratar todos os erros e exceções
 * da aplicação de forma centralizada
 */
class ErrorHandler
{
    private Logger $logger;
    private bool $isRegistered = false;
    
    public function __construct()
    {
        $this->logger = Logger::getInstance();
    }
    
    /**
     * Registrar handlers globais
     */
    public function register(): void
    {
        if ($this->isRegistered) {
            return;
        }
        
        // Handler para exceções não capturadas
        set_exception_handler([$this, 'handleException']);
        
        // Handler para erros PHP
        set_error_handler([$this, 'handleError']);
        
        // Handler para shutdown fatal errors
        register_shutdown_function([$this, 'handleShutdown']);
        
        $this->isRegistered = true;
    }
    
    /**
     * Tratar exceções não capturadas
     */
    public function handleException(Throwable $exception): void
    {
        try {
            // Log do erro
            $this->logger->error('Exceção não capturada', [
                'exception' => get_class($exception),
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => DEBUG_MODE ? $exception->getTraceAsString() : null
            ]);
            
            // Log de segurança se for erro de autenticação
            if ($this->isAuthenticationException($exception)) {
                $this->logger->security('authentication_error', [
                    'message' => $exception->getMessage(),
                    'severity' => 'high'
                ]);
            }
            
            // Resposta baseada no tipo de exceção
            $this->sendErrorResponse($exception);
            
        } catch (Throwable $e) {
            // Fallback se o próprio handler falhar
            $this->fallbackResponse($e);
        }
    }
    
    /**
     * Tratar erros PHP (warnings, notices, etc)
     */
    public function handleError(int $level, string $message, string $file = '', int $line = 0): bool
    {
        // Ignorar erros suprimidos com @
        if (!(error_reporting() & $level)) {
            return false;
        }
        
        // Converter erro PHP em exceção
        throw new \ErrorException($message, 0, $level, $file, $line);
    }
    
    /**
     * Tratar erros fatais no shutdown
     */
    public function handleShutdown(): void
    {
        $error = error_get_last();
        
        if ($error !== null && in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE])) {
            $this->logger->error('Erro fatal', [
                'type' => $this->getErrorTypeName($error['type']),
                'message' => $error['message'],
                'file' => $error['file'],
                'line' => $error['line']
            ]);
            
            // Enviar resposta de erro se ainda não foi enviada
            if (!headers_sent()) {
                Response::serverError('Erro interno do servidor');
            }
        }
    }
    
    /**
     * Enviar resposta de erro baseada no tipo de exceção
     */
    private function sendErrorResponse(Throwable $exception): void
    {
        // Se headers já foram enviados, não fazer nada
        if (headers_sent()) {
            return;
        }
        
        $message = $exception->getMessage();
        $code = $exception->getCode();
        
        // Determinar tipo de resposta baseado na exceção
        switch (true) {
            case $this->isValidationException($exception):
                Response::validationError([], $message);
                break;
                
            case $this->isAuthenticationException($exception):
                Response::unauthorized($message);
                break;
                
            case $this->isAuthorizationException($exception):
                Response::forbidden($message);
                break;
                
            case $this->isNotFoundException($exception):
                Response::notFound($message);
                break;
                
            case $this->isRateLimitException($exception):
                Response::rateLimited($message);
                break;
                
            case $code >= 400 && $code < 500:
                Response::error('CLIENT_ERROR', $message, null, $code);
                break;
                
            default:
                Response::serverError(
                    'Erro interno do servidor',
                    DEBUG_MODE ? $message : null
                );
                break;
        }
    }
    
    /**
     * Verificar tipo de exceção
     */
    private function isValidationException(Throwable $exception): bool
    {
        return str_contains(strtolower($exception->getMessage()), 'validação') ||
               str_contains(strtolower($exception->getMessage()), 'validation');
    }
    
    private function isAuthenticationException(Throwable $exception): bool
    {
        $code = $exception->getCode();
        $message = strtolower($exception->getMessage());
        
        return $code === 401 ||
               str_contains($message, 'unauthorized') ||
               str_contains($message, 'token') ||
               str_contains($message, 'authentication');
    }
    
    private function isAuthorizationException(Throwable $exception): bool
    {
        $code = $exception->getCode();
        $message = strtolower($exception->getMessage());
        
        return $code === 403 ||
               str_contains($message, 'forbidden') ||
               str_contains($message, 'permission') ||
               str_contains($message, 'authorization');
    }
    
    private function isNotFoundException(Throwable $exception): bool
    {
        $code = $exception->getCode();
        $message = strtolower($exception->getMessage());
        
        return $code === 404 ||
               str_contains($message, 'not found') ||
               str_contains($message, 'não encontrado');
    }
    
    private function isRateLimitException(Throwable $exception): bool
    {
        $code = $exception->getCode();
        $message = strtolower($exception->getMessage());
        
        return $code === 429 ||
               str_contains($message, 'rate limit') ||
               str_contains($message, 'too many requests');
    }
    
    /**
     * Resposta de fallback quando o próprio handler falha
     */
    private function fallbackResponse(Throwable $exception): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json', true, 500);
            echo json_encode([
                'success' => false,
                'message' => 'Erro crítico do sistema',
                'error' => [
                    'code' => 'CRITICAL_ERROR',
                    'details' => DEBUG_MODE ? $exception->getMessage() : 'Erro interno'
                ]
            ]);
        }
        
        // Log em arquivo de emergência
        error_log("CRITICAL ERROR: " . $exception->getMessage() . " in " . $exception->getFile() . ":" . $exception->getLine());
    }
    
    /**
     * Obter nome do tipo de erro PHP
     */
    private function getErrorTypeName(int $type): string
    {
        $errorTypes = [
            E_ERROR => 'E_ERROR',
            E_WARNING => 'E_WARNING',
            E_PARSE => 'E_PARSE',
            E_NOTICE => 'E_NOTICE',
            E_CORE_ERROR => 'E_CORE_ERROR',
            E_CORE_WARNING => 'E_CORE_WARNING',
            E_COMPILE_ERROR => 'E_COMPILE_ERROR',
            E_COMPILE_WARNING => 'E_COMPILE_WARNING',
            E_USER_ERROR => 'E_USER_ERROR',
            E_USER_WARNING => 'E_USER_WARNING',
            E_USER_NOTICE => 'E_USER_NOTICE',
            E_STRICT => 'E_STRICT',
            E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
            E_DEPRECATED => 'E_DEPRECATED',
            E_USER_DEPRECATED => 'E_USER_DEPRECATED'
        ];
        
        return $errorTypes[$type] ?? 'UNKNOWN_ERROR';
    }
    
    /**
     * Tratar erro de base de dados especificamente
     */
    public function handleDatabaseError(Throwable $exception): void
    {
        $this->logger->error('Erro de base de dados', [
            'exception' => get_class($exception),
            'message' => $exception->getMessage(),
            'sql_state' => method_exists($exception, 'errorInfo') ? $exception->errorInfo[0] ?? null : null
        ]);
        
        // Log de segurança se parecer ser tentativa de SQL injection
        $message = strtolower($exception->getMessage());
        $suspiciousPatterns = ['union', 'select', 'drop', 'delete', 'update', 'insert', '--', ';'];
        
        foreach ($suspiciousPatterns as $pattern) {
            if (str_contains($message, $pattern)) {
                $this->logger->security('possible_sql_injection', [
                    'message' => $exception->getMessage(),
                    'severity' => 'critical'
                ]);
                break;
            }
        }
        
        if (!headers_sent()) {
            Response::serverError('Erro na base de dados');
        }
    }
    
    /**
     * Capturar e tratar erro específico
     */
    public function capture(Throwable $exception, array $context = []): void
    {
        $this->logger->error('Erro capturado manualmente', [
            'exception' => get_class($exception),
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'context' => $context
        ]);
    }
    
    /**
     * Instância singleton
     */
    private static ?ErrorHandler $instance = null;
    
    public static function getInstance(): ErrorHandler
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        
        return self::$instance;
    }
    
    /**
     * Método estático para facilitar uso
     */
    public static function init(): void
    {
        self::getInstance()->register();
    }
}