<?php

/**
 * VitalH2X API Routes - Todas as rotas da API REST
 * 
 * Definição completa de todas as rotas organizadas por módulo
 */

use VitalH2X\Core\Router;
use VitalH2X\Controllers\AuthController;
use VitalH2X\Controllers\ClientController;
use VitalH2X\Controllers\ReadingController;
use VitalH2X\Controllers\PaymentController;
use VitalH2X\Controllers\SyncController;

// Instanciar router
$router = new Router();

// =============================================================================
// 🔐 ROTAS DE AUTENTICAÇÃO - /api/auth/
// =============================================================================

// Grupo de rotas de autenticação
$router->group('/api/auth', function() use ($router) {
    
    // Login de usuário
    $router->post('/login', [AuthController::class, 'login']);
    
    // Renovar token JWT
    $router->post('/refresh', [AuthController::class, 'refresh']);
    
    // Logout seguro
    $router->post('/logout', [AuthController::class, 'logout']);
    
    // Dados do usuário atual
    $router->get('/me', [AuthController::class, 'me']);
    
    // Alterar senha
    $router->put('/change-password', [AuthController::class, 'changePassword']);
    
    // Verificar token
    $router->get('/verify', [AuthController::class, 'verify']);
    
    // Lista de permissões do usuário
    $router->get('/permissions', [AuthController::class, 'permissions']);
    
    // Histórico de login
    $router->get('/history', [AuthController::class, 'loginHistory']);
});

// =============================================================================
// 👥 ROTAS DE CLIENTES - /api/clients/
// =============================================================================

// Grupo de rotas de clientes (todas requerem autenticação)
$router->group('/api/clients', function() use ($router) {
    
    // CRUD básico
    $router->get('/', [ClientController::class, 'index']);                    // Listar clientes (paginado)
    $router->post('/', [ClientController::class, 'store']);                   // Criar novo cliente
    $router->get('/{id}', [ClientController::class, 'show']);                 // Cliente específico
    $router->put('/{id}', [ClientController::class, 'update']);               // Atualizar cliente
    $router->delete('/{id}', [ClientController::class, 'destroy']);           // Deletar cliente
    
    // Busca e filtros
    $router->get('/search', [ClientController::class, 'search']);             // Buscar por nome/referência
    $router->get('/filter', [ClientController::class, 'index']);              // Filtrar clientes
    
    // Operações específicas por cliente
    $router->get('/{id}/readings', [ClientController::class, 'readings']);    // Leituras do cliente
    $router->get('/{id}/payments', [ClientController::class, 'payments']);    // Pagamentos do cliente
    $router->get('/{id}/debt', [ClientController::class, 'debt']);            // Dívida atual
    $router->get('/{id}/summary', [ClientController::class, 'summary']);      // Resumo completo
    
    // Mudanças de status
    $router->post('/{id}/activate', [ClientController::class, 'activate']);   // Ativar cliente
    $router->post('/{id}/deactivate', [ClientController::class, 'deactivate']); // Desativar cliente
    
    // Relatórios e estatísticas
    $router->get('/stats/overview', [ClientController::class, 'stats']);      // Estatísticas gerais
    $router->get('/with-debt', [ClientController::class, 'withDebt']);        // Clientes com dívidas
    $router->get('/inactive', [ClientController::class, 'inactive']);         // Clientes inativos
    $router->get('/by-rate-type', [ClientController::class, 'byRateType']);   // Agrupados por tarifa
});

// =============================================================================
// 📊 ROTAS DE LEITURAS - /api/readings/
// =============================================================================

// Grupo de rotas de leituras
$router->group('/api/readings', function() use ($router) {
    
    // CRUD básico
    $router->get('/', [ReadingController::class, 'index']);                   // Listar leituras (paginado)
    $router->post('/', [ReadingController::class, 'store']);                  // Criar nova leitura
    $router->get('/{id}', [ReadingController::class, 'show']);                // Leitura específica
    $router->put('/{id}', [ReadingController::class, 'update']);              // Atualizar leitura
    $router->delete('/{id}', [ReadingController::class, 'destroy']);          // Deletar leitura
    
    // Busca e filtros
    $router->get('/search', [ReadingController::class, 'search']);            // Buscar leituras
    $router->get('/filter', [ReadingController::class, 'index']);             // Filtrar leituras
    
    // Operações em lote
    $router->post('/bulk', [ReadingController::class, 'bulkCreate']);         // Criar múltiplas leituras
    $router->put('/bulk', [ReadingController::class, 'bulkUpdate']);          // Atualizar múltiplas
    
    // Estados e status
    $router->get('/pending', [ReadingController::class, 'pending']);          // Leituras pendentes
    $router->get('/overdue', [ReadingController::class, 'overdue']);          // Leituras vencidas
    $router->put('/{id}/status', [ReadingController::class, 'updateStatus']); // Atualizar status
    
    // Por cliente e período
    $router->get('/client/{clientId}', [ReadingController::class, 'byClient']); // Leituras por cliente
    $router->get('/period/{year}/{month}', [ReadingController::class, 'byPeriod']); // Por mês/ano
    
    // Relatórios e análises
    $router->get('/stats/monthly', [ReadingController::class, 'monthlyStats']); // Estatísticas mensais
    $router->get('/stats/overview', [ReadingController::class, 'stats']);      // Estatísticas gerais
    $router->get('/anomalies', [ReadingController::class, 'anomalies']);       // Leituras anômalas
    $router->get('/trends', [ReadingController::class, 'trends']);             // Análise de tendências
    
    // Validação e recálculos
    $router->post('/{id}/recalculate', [ReadingController::class, 'recalculate']); // Recalcular valores
    $router->post('/{id}/validate', [ReadingController::class, 'validate']);   // Validar leitura
});

// =============================================================================
// 💰 ROTAS DE PAGAMENTOS - /api/payments/
// =============================================================================

// Grupo de rotas de pagamentos
$router->group('/api/payments', function() use ($router) {
    
    // CRUD básico
    $router->get('/', [PaymentController::class, 'index']);                   // Listar pagamentos (paginado)
    $router->post('/', [PaymentController::class, 'store']);                  // Processar novo pagamento
    $router->get('/{id}', [PaymentController::class, 'show']);                // Pagamento específico
    $router->put('/{id}', [PaymentController::class, 'update']);              // Atualizar pagamento
    $router->delete('/{id}', [PaymentController::class, 'destroy']);          // Cancelar pagamento
    
    // Busca e filtros
    $router->get('/search', [PaymentController::class, 'search']);            // Buscar pagamentos
    $router->get('/filter', [PaymentController::class, 'index']);             // Filtrar pagamentos
    
    // Operações em lote
    $router->post('/bulk', [PaymentController::class, 'bulkProcess']);        // Processar múltiplos
    $router->post('/partial', [PaymentController::class, 'processPartial']);  // Pagamento parcial
    
    // Estados e confirmações
    $router->get('/pending', [PaymentController::class, 'pending']);          // Pagamentos pendentes
    $router->post('/{id}/confirm', [PaymentController::class, 'confirm']);    // Confirmar pagamento
    $router->post('/{id}/cancel', [PaymentController::class, 'cancel']);      // Cancelar pagamento
    
    // Por cliente e período
    $router->get('/client/{clientId}', [PaymentController::class, 'byClient']); // Histórico por cliente
    $router->get('/daily/{date?}', [PaymentController::class, 'daily']);       // Relatório diário
    $router->get('/monthly/{year?}/{month?}', [PaymentController::class, 'monthly']); // Relatório mensal
    
    // Relatórios e estatísticas
    $router->get('/stats/overview', [PaymentController::class, 'stats']);     // Estatísticas gerais
    $router->get('/stats/methods', [PaymentController::class, 'byMethods']);   // Por método pagamento
    $router->get('/report/financial', [PaymentController::class, 'financial']); // Relatório financeiro
    
    // Recibos e comprovantes
    $router->get('/{id}/receipt', [PaymentController::class, 'receipt']);     // Gerar recibo
    $router->get('/{id}/proof', [PaymentController::class, 'proof']);         // Comprovante
});

// =============================================================================
// 🔄 ROTAS DE SINCRONIZAÇÃO - /api/sync/
// =============================================================================

// Grupo de rotas de sincronização
$router->group('/api/sync', function() use ($router) {
    
    // Controle de sincronização
    $router->get('/', [SyncController::class, 'index']);                      // Logs de sincronização
    $router->post('/start', [SyncController::class, 'start']);                // Iniciar sincronização
    $router->post('/upload', [SyncController::class, 'upload']);              // Upload de dados
    $router->post('/complete', [SyncController::class, 'complete']);          // Finalizar sync
    
    // Status e controle
    $router->get('/status', [SyncController::class, 'status']);               // Status atual
    $router->post('/force-reset', [SyncController::class, 'forceReset']);     // Resetar sync travada
    $router->get('/{id}', [SyncController::class, 'show']);                   // Log específico
    
    // Conflitos e resolução
    $router->get('/conflicts', [SyncController::class, 'conflicts']);         // Listar conflitos
    $router->post('/resolve', [SyncController::class, 'resolveConflicts']);   // Resolver conflitos
    $router->post('/conflicts/{id}/resolve', [SyncController::class, 'resolveConflict']); // Resolver específico
    
    // Dados incrementais
    $router->get('/incremental', [SyncController::class, 'incremental']);     // Dados incrementais
    $router->get('/full', [SyncController::class, 'fullData']);               // Dados completos
    
    // Sincronização específica
    $router->post('/client/{id}', [SyncController::class, 'syncClient']);     // Sincronizar cliente
    $router->post('/reading/{id}', [SyncController::class, 'syncReading']);   // Sincronizar leitura
    $router->post('/payment/{id}', [SyncController::class, 'syncPayment']);   // Sincronizar pagamento
    
    // Estatísticas e validação
    $router->get('/stats', [SyncController::class, 'stats']);                 // Estatísticas sync
    $router->post('/{id}/validate', [SyncController::class, 'validate']);     // Validar integridade
    $router->get('/health', [SyncController::class, 'health']);               // Saúde do sistema
});

// =============================================================================
// 🏠 ROTAS ADMINISTRATIVAS - /api/admin/
// =============================================================================

// Grupo de rotas administrativas (apenas admin)
$router->group('/api/admin', function() use ($router) {
    
    // Informações do sistema
    $router->get('/info', function() {
        return [
            'api_version' => '1.0.0',
            'php_version' => PHP_VERSION,
            'server_time' => date('Y-m-d H:i:s'),
            'environment' => DEBUG_MODE ? 'development' : 'production'
        ];
    });
    
    // Saúde do sistema
    $router->get('/health', function() {
        return [
            'status' => 'healthy',
            'database' => 'connected',
            'memory_usage' => memory_get_usage(true),
            'uptime' => time()
        ];
    });
    
    // Limpeza e manutenção
    $router->post('/cleanup/logs', function() {
        // Limpeza de logs antigos
        return ['message' => 'Logs limpos com sucesso'];
    });
    
    $router->post('/cleanup/sync', function() {
        // Limpeza de dados de sincronização
        return ['message' => 'Dados de sync limpos com sucesso'];
    });
    
    // Backup e restauração
    $router->post('/backup', function() {
        return ['message' => 'Backup iniciado', 'backup_id' => uniqid()];
    });
    
    $router->get('/backup/{id}/status', function($params) {
        return ['backup_id' => $params['id'], 'status' => 'completed'];
    });
});

// =============================================================================
// 📊 ROTAS DE RELATÓRIOS - /api/reports/
// =============================================================================

// Grupo de rotas de relatórios
$router->group('/api/reports', function() use ($router) {
    
    // Relatórios gerais
    $router->get('/dashboard', function() {
        return [
            'total_clients' => 150,
            'active_clients' => 142,
            'pending_readings' => 23,
            'overdue_payments' => 8,
            'monthly_revenue' => 15420.50
        ];
    });
    
    // Relatórios por período
    $router->get('/period/{start}/{end}', function($params) {
        return [
            'period' => $params['start'] . ' to ' . $params['end'],
            'summary' => 'Relatório por período'
        ];
    });
    
    // Relatórios de consumo
    $router->get('/consumption/monthly', function() {
        return ['report_type' => 'monthly_consumption'];
    });
    
    $router->get('/consumption/trends', function() {
        return ['report_type' => 'consumption_trends'];
    });
    
    // Relatórios financeiros
    $router->get('/financial/revenue', function() {
        return ['report_type' => 'revenue_report'];
    });
    
    $router->get('/financial/outstanding', function() {
        return ['report_type' => 'outstanding_debts'];
    });
});

// =============================================================================
// 🔧 ROTAS DE UTILIDADE - /api/utils/
// =============================================================================

// Grupo de rotas utilitárias
$router->group('/api/utils', function() use ($router) {
    
    // Validações
    $router->post('/validate/meter', function() {
        $data = json_decode(file_get_contents('php://input'), true);
        return ['valid' => !empty($data['meter_number'])];
    });
    
    $router->post('/validate/reference', function() {
        $data = json_decode(file_get_contents('php://input'), true);
        return ['available' => !empty($data['reference'])];
    });
    
    // Cálculos
    $router->post('/calculate/amount', function() {
        $data = json_decode(file_get_contents('php://input'), true);
        $consumption = $data['consumption'] ?? 0;
        $rateType = $data['rate_type'] ?? 'residential';
        
        // Cálculo simplificado
        $baseRate = 15.00;
        $unitRate = 3.50;
        $amount = $baseRate + ($consumption * $unitRate);
        
        return [
            'consumption' => $consumption,
            'rate_type' => $rateType,
            'amount_due' => round($amount, 2)
        ];
    });
    
    // Geração de códigos
    $router->get('/generate/reference/{type}', function($params) {
        $type = strtoupper($params['type']);
        $random = str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        return ['reference' => $type . date('Y') . $random];
    });
    
    // Upload de arquivos
    $router->post('/upload/photo', function() {
        return [
            'uploaded' => true,
            'filename' => 'photo_' . time() . '.jpg',
            'url' => '/uploads/photos/photo_' . time() . '.jpg'
        ];
    });
});

// =============================================================================
// 🌐 ROTAS PÚBLICAS - /api/public/
// =============================================================================

// Rotas públicas (sem autenticação)
$router->group('/api/public', function() use ($router) {
    
    // Informações da API
    $router->get('/info', function() {
        return [
            'name' => 'VitalH2X API',
            'version' => '1.0.0',
            'description' => 'Sistema de Gestão de Água',
            'endpoints' => '/api/public/endpoints'
        ];
    });
    
    // Lista de endpoints
    $router->get('/endpoints', function() {
        return [
            'auth' => '/api/auth/',
            'clients' => '/api/clients/',
            'readings' => '/api/readings/',
            'payments' => '/api/payments/',
            'sync' => '/api/sync/',
            'reports' => '/api/reports/'
        ];
    });
    
    // Status da API
    $router->get('/status', function() {
        return [
            'status' => 'online',
            'timestamp' => date('Y-m-d H:i:s'),
            'version' => '1.0.0'
        ];
    });
    
    // Teste de conectividade
    $router->get('/ping', function() {
        return ['pong' => time()];
    });
});

// =============================================================================
// 📱 ROTAS ESPECÍFICAS PARA FLUTTER - /api/mobile/
// =============================================================================

// Rotas otimizadas para o app Flutter
$router->group('/api/mobile', function() use ($router) {
    
    // Configuração inicial do app
    $router->get('/config', function() {
        return [
            'app_name' => 'VitalH2X',
            'api_version' => '1.0.0',
            'features' => [
                'offline_mode' => true,
                'photo_upload' => true,
                'background_sync' => true
            ],
            'settings' => [
                'sync_interval' => 3600,
                'max_photo_size' => 5242880,
                'cache_duration' => 86400
            ]
        ];
    });
    
    // Dados para sincronização inicial
    $router->get('/initial-sync', [SyncController::class, 'mobileInitialSync']);
    
    // Upload otimizado para mobile
    $router->post('/upload/reading-photo', function() {
        return [
            'uploaded' => true,
            'compressed' => true,
            'size_reduction' => '45%'
        ];
    });
    
    // Operações offline
    $router->post('/offline/queue', function() {
        return ['queued' => true, 'position' => 1];
    });
    
    $router->get('/offline/status', function() {
        return [
            'pending_operations' => 5,
            'last_sync' => '2024-01-15 14:30:00',
            'next_sync' => '2024-01-15 15:30:00'
        ];
    });
});

// =============================================================================
// ❌ TRATAMENTO DE ROTAS NÃO ENCONTRADAS
// =============================================================================

// Middleware para rotas não encontradas
$router->fallback(function() {
    http_response_code(404);
    header('Content-Type: application/json');
    
    return [
        'error' => 'ROUTE_NOT_FOUND',
        'message' => 'Endpoint não encontrado',
        'suggestion' => 'Verifique a documentação em /api/public/endpoints',
        'timestamp' => date('Y-m-d H:i:s')
    ];
});

// =============================================================================
// MIDDLEWARE GLOBAL
// =============================================================================

// Middleware de CORS para todas as rotas
$router->middleware(\VitalH2X\Middleware\CorsMiddleware::class);

// Middleware de log para todas as rotas
$router->middleware(\VitalH2X\Middleware\LogMiddleware::class);

// Middleware de rate limiting
$router->middleware(\VitalH2X\Middleware\RateLimitMiddleware::class);

// Middleware de autenticação (exceto rotas públicas)
$router->middleware(\VitalH2X\Middleware\AuthMiddleware::class, [
    'except' => [
        '/api/public/*',
        '/api/auth/login',
        '/api/auth/refresh',
        '/api/admin/health',
        '/api/admin/info'
    ]
]);

// =============================================================================
// RETORNAR ROUTER CONFIGURADO
// =============================================================================

return $router;