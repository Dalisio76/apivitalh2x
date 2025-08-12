<?php

/**
 * VitalH2X API - Ponto de entrada principal
 * 
 * Bootstrap da aplicação com inicialização completa do sistema
 */

// =============================================================================
// CONFIGURAÇÕES INICIAIS
// =============================================================================

// Definir timezone
date_default_timezone_set('America/Sao_Paulo');

// Configurar encoding
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');

// Configurações de erro para desenvolvimento
if (!defined('DEBUG_MODE')) {
    define('DEBUG_MODE', true); // Em produção: false
}

if (DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
}

// Headers de segurança básicos
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');

if (!DEBUG_MODE) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

// =============================================================================
// AUTOLOADER E DEPENDÊNCIAS
// =============================================================================

// Verificar se o Composer foi instalado
if (!file_exists(__DIR__ . '/vendor/autoload.php')) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'error' => 'DEPENDENCIES_MISSING',
        'message' => 'Execute: composer install',
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    exit;
}

// Carregar dependências do Composer
require_once __DIR__ . '/vendor/autoload.php';

// Autoloader personalizado para classes do VitalH2X
spl_autoload_register(function ($class) {
    $prefix = 'VitalH2X\\';
    $baseDir = __DIR__ . '/';
    
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    
    $relativeClass = substr($class, $len);
    $relativeClass = str_replace('\\', '/', $relativeClass);
    
    // Mapear namespaces para diretórios
    $directories = [
        'Core' => 'core',
        'Models' => 'models',
        'Controllers' => 'controllers',
        'Services' => 'services',
        'Middleware' => 'middleware',
        'Utils' => 'utils'
    ];
    
    foreach ($directories as $namespace => $directory) {
        if (strpos($relativeClass, $namespace . '/') === 0) {
            $file = $baseDir . $directory . '/' . substr($relativeClass, strlen($namespace) + 1) . '.php';
            break;
        }
    }
    
    if (!isset($file)) {
        $file = $baseDir . strtolower($relativeClass) . '.php';
    }
    
    if (file_exists($file)) {
        require $file;
    }
});

// =============================================================================
// CARREGAMENTO DE CONFIGURAÇÕES
// =============================================================================

try {
    // Carregar configurações essenciais
    $configs = [
        'constants' => __DIR__ . '/config/constants.php',
        'database' => __DIR__ . '/config/database.php',
        'auth' => __DIR__ . '/config/auth.php',
        'cors' => __DIR__ . '/config/cors.php'
    ];
    
    foreach ($configs as $name => $path) {
        if (!file_exists($path)) {
            throw new Exception("Arquivo de configuração ausente: {$name}");
        }
        require_once $path;
    }
    
} catch (Exception $e) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'error' => 'CONFIG_ERROR',
        'message' => $e->getMessage(),
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    exit;
}

// =============================================================================
// INICIALIZAÇÃO DO SISTEMA
// =============================================================================

use VitalH2X\Utils\Logger;
use VitalH2X\Utils\ErrorHandler;
use VitalH2X\Core\Database;
use VitalH2X\Core\Response;

try {
    // Inicializar sistema de logs
    $logger = Logger::getInstance();
    $logger->info('API_STARTUP', [
        'timestamp' => date('Y-m-d H:i:s'),
        'php_version' => PHP_VERSION,
        'memory_limit' => ini_get('memory_limit'),
        'debug_mode' => DEBUG_MODE
    ]);
    
    // Configurar handler global de erros
    ErrorHandler::register();
    
    // Testar conexão com banco de dados
    $database = Database::getInstance();
    if (!$database->testConnection()) {
        throw new Exception('Falha na conexão com banco de dados');
    }
    
    $logger->info('DATABASE_CONNECTED', [
        'host' => DB_HOST,
        'database' => DB_NAME
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'error' => 'SYSTEM_INITIALIZATION_FAILED',
        'message' => DEBUG_MODE ? $e->getMessage() : 'Erro interno do servidor',
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    exit;
}

// =============================================================================
// MIDDLEWARE GLOBAL
// =============================================================================

use VitalH2X\Middleware\CorsMiddleware;
use VitalH2X\Middleware\LogMiddleware;
use VitalH2X\Middleware\RateLimitMiddleware;

// Inicializar middlewares
$corsMiddleware = new CorsMiddleware();
$logMiddleware = new LogMiddleware();
$rateLimitMiddleware = new RateLimitMiddleware();

// Executar middlewares na ordem correta
try {
    // 1. CORS - deve vir primeiro para preflight requests
    $corsMiddleware->handle();
    
    // Se for preflight (OPTIONS), parar aqui
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        exit;
    }
    
    // 2. Rate Limiting - verificar antes de processar
    if (!$rateLimitMiddleware->checkWhitelist()) {
        if ($rateLimitMiddleware->checkBlacklist()) {
            Response::error('BLOCKED', 'IP bloqueado por atividade suspeita', null, 403);
            exit;
        }
        
        $rateLimitMiddleware->checkAutoBan();
        $rateLimitMiddleware->handleProgressiveLimit();
    }
    
    // 3. Log - registrar todas as requisições
    $logMiddleware->handle();
    
} catch (Exception $e) {
    $logger->error('MIDDLEWARE_ERROR', [
        'error' => $e->getMessage(),
        'middleware' => 'global',
        'request_uri' => $_SERVER['REQUEST_URI'] ?? ''
    ]);
    
    Response::serverError('Erro no processamento da requisição');
    exit;
}

// =============================================================================
// ROTEAMENTO E EXECUÇÃO
// =============================================================================

use VitalH2X\Core\Router;

try {
    // Obter método HTTP e URI
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    
    // Remover query string da URI
    $uri = parse_url($uri, PHP_URL_PATH);
    
    // Normalizar URI (remover barras duplas, etc.)
    $uri = '/' . trim($uri, '/');
    if ($uri !== '/' && substr($uri, -1) === '/') {
        $uri = rtrim($uri, '/');
    }
    
    // Log da requisição processada
    $logger->apiRequest([
        'method' => $method,
        'uri' => $uri,
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
        'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    
    // Carregar e executar rotas
    $router = require_once __DIR__ . '/routes/api.php';
    
    if (!($router instanceof Router)) {
        throw new Exception('Router não foi inicializado corretamente');
    }
    
    // Executar rota correspondente
    $result = $router->dispatch($method, $uri);
    
    // Se chegou até aqui sem resposta, é 404
    if ($result === null) {
        Response::notFound('Endpoint não encontrado');
    }
    
} catch (Exception $e) {
    $logger->error('ROUTING_ERROR', [
        'error' => $e->getMessage(),
        'method' => $method ?? 'UNKNOWN',
        'uri' => $uri ?? 'UNKNOWN',
        'trace' => DEBUG_MODE ? $e->getTraceAsString() : null
    ]);
    
    // Determinar tipo de erro baseado no código
    $code = $e->getCode();
    $message = DEBUG_MODE ? $e->getMessage() : 'Erro interno do servidor';
    
    switch ($code) {
        case 400:
            Response::error('BAD_REQUEST', $message, null, 400);
            break;
        case 401:
            Response::unauthorized($message);
            break;
        case 403:
            Response::forbidden($message);
            break;
        case 404:
            Response::notFound($message);
            break;
        case 422:
            Response::validationError(['error' => [$message]]);
            break;
        case 429:
            Response::rateLimited($message);
            break;
        default:
            Response::serverError($message);
            break;
    }
}

// =============================================================================
// LIMPEZA E FINALIZAÇÃO
// =============================================================================

// Executar limpeza se necessário
register_shutdown_function(function() use ($logger) {
    // Log de finalização
    $executionTime = (microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000;
    $memoryUsage = memory_get_peak_usage(true);
    
    $logger->debug('REQUEST_COMPLETED', [
        'execution_time_ms' => round($executionTime, 2),
        'memory_usage_mb' => round($memoryUsage / 1024 / 1024, 2),
        'status_code' => http_response_code(),
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    
    // Limpeza automática de cache (executar ocasionalmente)
    if (rand(1, 1000) === 1) { // 0.1% das requisições
        try {
            $rateLimitMiddleware = new RateLimitMiddleware();
            $rateLimitMiddleware->cleanupCache();
        } catch (Exception $e) {
            $logger->warning('CLEANUP_ERROR', ['error' => $e->getMessage()]);
        }
    }
});

// =============================================================================
// INFORMAÇÕES DE DEBUG (apenas em desenvolvimento)
// =============================================================================

if (DEBUG_MODE && isset($_GET['debug'])) {
    $debugInfo = [
        'system' => [
            'php_version' => PHP_VERSION,
            'api_version' => '1.0.0',
            'timezone' => date_default_timezone_get(),
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time')
        ],
        'request' => [
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN',
            'uri' => $_SERVER['REQUEST_URI'] ?? 'UNKNOWN',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'UNKNOWN',
            'content_type' => $_SERVER['CONTENT_TYPE'] ?? 'UNKNOWN',
            'content_length' => $_SERVER['CONTENT_LENGTH'] ?? 0
        ],
        'database' => [
            'host' => DB_HOST,
            'name' => DB_NAME,
            'connected' => Database::getInstance()->testConnection()
        ],
        'loaded_classes' => get_declared_classes(),
        'included_files' => get_included_files()
    ];
    
    Response::success($debugInfo, 'Informações de debug');
    exit;
}

// =============================================================================
// FALLBACK PARA REQUISIÇÕES SEM ROTA
// =============================================================================

// Se chegou até aqui, provavelmente é uma requisição para raiz
if ($uri === '/' || $uri === '') {
    Response::success([
        'name' => 'VitalH2X API',
        'version' => '1.0.0',
        'description' => 'Sistema de Gestão de Água - API REST',
        'status' => 'online',
        'timestamp' => date('Y-m-d H:i:s'),
        'endpoints' => [
            'info' => '/api/public/info',
            'status' => '/api/public/status',
            'auth' => '/api/auth/',
            'clients' => '/api/clients/',
            'readings' => '/api/readings/',
            'payments' => '/api/payments/',
            'sync' => '/api/sync/'
        ],
        'documentation' => '/api/public/endpoints'
    ], 'VitalH2X API Online');
}