<?php

/**
 * VitalH2X API - Script de teste de endpoints
 * 
 * Script para testar todos os endpoints e validar fluxos completos
 */

// =============================================================================
// CONFIGURAÇÃO DO TESTE
// =============================================================================

// URL base da API
$baseUrl = 'http://localhost/apivitalh2x';

// Configurações de teste
$config = [
    'timeout' => 10,
    'verbose' => true,
    'stop_on_error' => false,
    'save_results' => true
];

// Variáveis globais de teste
$testResults = [];
$authToken = null;
$testData = [
    'client_id' => null,
    'reading_id' => null,
    'payment_id' => null,
    'sync_id' => null
];

// =============================================================================
// FUNÇÕES AUXILIARES
// =============================================================================

/**
 * Fazer requisição HTTP
 */
function makeRequest($method, $endpoint, $data = null, $headers = []) {
    global $baseUrl, $authToken, $config;
    
    $url = $baseUrl . $endpoint;
    $ch = curl_init();
    
    // Configurações básicas
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $config['timeout'],
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => array_merge([
            'Content-Type: application/json',
            'Accept: application/json'
        ], $headers)
    ]);
    
    // Adicionar token de autorização se disponível
    if ($authToken && !in_array($endpoint, ['/api/auth/login', '/api/public/status'])) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, array_merge(
            curl_getinfo($ch, CURLINFO_HEADER_OUT) ?: [],
            ['Authorization: Bearer ' . $authToken]
        ));
    }
    
    // Adicionar dados se fornecidos
    if ($data && in_array($method, ['POST', 'PUT', 'PATCH'])) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    }
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error) {
        return ['error' => $error, 'http_code' => 0];
    }
    
    return [
        'http_code' => $httpCode,
        'response' => json_decode($response, true) ?: $response,
        'raw_response' => $response
    ];
}

/**
 * Executar teste individual
 */
function runTest($name, $method, $endpoint, $data = null, $expectedCode = 200, $description = '') {
    global $testResults, $config;
    
    if ($config['verbose']) {
        echo "\n🔍 Testando: $name\n";
        echo "   $method $endpoint\n";
        if ($description) echo "   $description\n";
    }
    
    $startTime = microtime(true);
    $result = makeRequest($method, $endpoint, $data);
    $duration = (microtime(true) - $startTime) * 1000;
    
    $success = $result['http_code'] === $expectedCode;
    $status = $success ? '✅ PASS' : '❌ FAIL';
    
    if ($config['verbose']) {
        echo "   Status: {$result['http_code']} | {$status} | " . round($duration, 2) . "ms\n";
        
        if (!$success) {
            echo "   Esperado: $expectedCode | Recebido: {$result['http_code']}\n";
            if (isset($result['response']['message'])) {
                echo "   Erro: {$result['response']['message']}\n";
            }
        }
        
        if ($config['stop_on_error'] && !$success) {
            echo "\n❌ Teste falhou. Parando execução.\n";
            exit(1);
        }
    }
    
    $testResults[] = [
        'name' => $name,
        'method' => $method,
        'endpoint' => $endpoint,
        'expected_code' => $expectedCode,
        'actual_code' => $result['http_code'],
        'success' => $success,
        'duration_ms' => round($duration, 2),
        'response' => $result['response'],
        'description' => $description
    ];
    
    return $result;
}

/**
 * Gerar dados de teste aleatórios
 */
function generateTestData() {
    $random = rand(1000, 9999);
    
    return [
        'client' => [
            'name' => "Cliente Teste {$random}",
            'address' => "Rua Teste {$random}, 123",
            'meter_number' => "H2X{$random}",
            'phone' => '(11) 99999-' . substr($random, 0, 4),
            'email' => "cliente{$random}@teste.com",
            'city' => 'São Paulo',
            'state' => 'SP',
            'rate_type' => 'residential',
            'active' => true
        ],
        'reading' => [
            'current_reading' => rand(100, 500),
            'reading_date' => date('Y-m-d'),
            'notes' => 'Leitura de teste'
        ],
        'payment' => [
            'amount_paid' => rand(50, 200) + (rand(0, 99) / 100),
            'payment_method' => 'cash',
            'payment_date' => date('Y-m-d')
        ],
        'user' => [
            'username' => 'admin',
            'password' => '123456'
        ]
    ];
}

// =============================================================================
// TESTES DE ENDPOINTS
// =============================================================================

function runApiTests() {
    global $authToken, $testData;
    
    echo "🚀 Iniciando testes da VitalH2X API...\n";
    echo "==========================================\n";
    
    $testDataGenerated = generateTestData();
    
    // 1. TESTES DE ENDPOINTS PÚBLICOS
    echo "\n📱 TESTANDO ENDPOINTS PÚBLICOS\n";
    runTest('Status da API', 'GET', '/api/public/status');
    runTest('Informações da API', 'GET', '/api/public/info');
    runTest('Lista de endpoints', 'GET', '/api/public/endpoints');
    runTest('Ping', 'GET', '/api/public/ping');
    runTest('Página inicial', 'GET', '/');
    
    // 2. TESTES DE AUTENTICAÇÃO
    echo "\n🔐 TESTANDO AUTENTICAÇÃO\n";
    
    // Login com credenciais inválidas
    runTest('Login inválido', 'POST', '/api/auth/login', [
        'username' => 'invalid',
        'password' => 'invalid'
    ], 401, 'Deve retornar erro de credenciais');
    
    // Login válido (assumindo usuário admin padrão)
    $loginResult = runTest('Login válido', 'POST', '/api/auth/login', $testDataGenerated['user']);
    
    if ($loginResult['http_code'] === 200 && isset($loginResult['response']['data']['token'])) {
        $authToken = $loginResult['response']['data']['token'];
        echo "   🔑 Token obtido com sucesso!\n";
    } else {
        echo "   ⚠️  Não foi possível obter token. Alguns testes podem falhar.\n";
    }
    
    // Testes de autenticação com token
    if ($authToken) {
        runTest('Dados do usuário', 'GET', '/api/auth/me');
        runTest('Permissões', 'GET', '/api/auth/permissions');
        runTest('Verificar token', 'GET', '/api/auth/verify');
    }
    
    // 3. TESTES DE CLIENTES
    echo "\n👥 TESTANDO CLIENTES\n";
    
    if ($authToken) {
        // Listar clientes
        runTest('Listar clientes', 'GET', '/api/clients');
        
        // Criar cliente
        $clientResult = runTest('Criar cliente', 'POST', '/api/clients', $testDataGenerated['client'], 201);
        
        if ($clientResult['http_code'] === 201 && isset($clientResult['response']['data']['id'])) {
            $testData['client_id'] = $clientResult['response']['data']['id'];
            echo "   📝 Cliente criado: {$testData['client_id']}\n";
            
            // Testes com cliente criado
            runTest('Obter cliente', 'GET', "/api/clients/{$testData['client_id']}");
            runTest('Atualizar cliente', 'PUT', "/api/clients/{$testData['client_id']}", [
                'name' => 'Cliente Atualizado'
            ]);
            runTest('Obter leituras do cliente', 'GET', "/api/clients/{$testData['client_id']}/readings");
            runTest('Obter pagamentos do cliente', 'GET', "/api/clients/{$testData['client_id']}/payments");
            runTest('Obter débito do cliente', 'GET', "/api/clients/{$testData['client_id']}/debt");
        }
        
        // Testes de busca
        runTest('Buscar clientes', 'GET', '/api/clients/search?q=teste');
        runTest('Estatísticas', 'GET', '/api/clients/stats/overview');
    }
    
    // 4. TESTES DE LEITURAS
    echo "\n📊 TESTANDO LEITURAS\n";
    
    if ($authToken) {
        // Listar leituras
        runTest('Listar leituras', 'GET', '/api/readings');
        
        // Criar leitura (se temos cliente)
        if ($testData['client_id']) {
            $readingData = array_merge($testDataGenerated['reading'], [
                'client_id' => $testData['client_id']
            ]);
            
            $readingResult = runTest('Criar leitura', 'POST', '/api/readings', $readingData, 201);
            
            if ($readingResult['http_code'] === 201 && isset($readingResult['response']['data']['id'])) {
                $testData['reading_id'] = $readingResult['response']['data']['id'];
                echo "   📊 Leitura criada: {$testData['reading_id']}\n";
                
                // Testes com leitura criada
                runTest('Obter leitura', 'GET', "/api/readings/{$testData['reading_id']}");
                runTest('Atualizar leitura', 'PUT', "/api/readings/{$testData['reading_id']}", [
                    'notes' => 'Leitura atualizada'
                ]);
            }
        }
        
        // Testes gerais
        runTest('Leituras pendentes', 'GET', '/api/readings/pending');
        runTest('Estatísticas', 'GET', '/api/readings/stats/overview');
        runTest('Buscar leituras', 'GET', '/api/readings/search?q=teste');
    }
    
    // 5. TESTES DE PAGAMENTOS
    echo "\n💰 TESTANDO PAGAMENTOS\n";
    
    if ($authToken) {
        // Listar pagamentos
        runTest('Listar pagamentos', 'GET', '/api/payments');
        
        // Criar pagamento (se temos cliente)
        if ($testData['client_id']) {
            $paymentData = array_merge($testDataGenerated['payment'], [
                'client_id' => $testData['client_id']
            ]);
            
            if ($testData['reading_id']) {
                $paymentData['reading_id'] = $testData['reading_id'];
            }
            
            $paymentResult = runTest('Criar pagamento', 'POST', '/api/payments', $paymentData, 201);
            
            if ($paymentResult['http_code'] === 201 && isset($paymentResult['response']['data']['id'])) {
                $testData['payment_id'] = $paymentResult['response']['data']['id'];
                echo "   💳 Pagamento criado: {$testData['payment_id']}\n";
                
                // Testes com pagamento criado
                runTest('Obter pagamento', 'GET', "/api/payments/{$testData['payment_id']}");
                runTest('Recibo', 'GET', "/api/payments/{$testData['payment_id']}/receipt");
            }
        }
        
        // Testes gerais
        runTest('Pagamentos pendentes', 'GET', '/api/payments/pending');
        runTest('Relatório diário', 'GET', '/api/payments/daily');
        runTest('Estatísticas', 'GET', '/api/payments/stats/overview');
    }
    
    // 6. TESTES DE SINCRONIZAÇÃO
    echo "\n🔄 TESTANDO SINCRONIZAÇÃO\n";
    
    if ($authToken) {
        // Status de sync
        runTest('Status da sincronização', 'GET', '/api/sync/status');
        
        // Iniciar sync
        $syncResult = runTest('Iniciar sincronização', 'POST', '/api/sync/start', [
            'device_id' => 'TEST_DEVICE_' . time(),
            'sync_type' => 'full',
            'app_version' => '1.0.0'
        ]);
        
        if ($syncResult['http_code'] === 200 && isset($syncResult['response']['data']['sync_id'])) {
            $testData['sync_id'] = $syncResult['response']['data']['sync_id'];
            echo "   🔄 Sincronização iniciada: {$testData['sync_id']}\n";
            
            // Finalizar sync
            runTest('Finalizar sincronização', 'POST', '/api/sync/complete', [
                'sync_id' => $testData['sync_id'],
                'status' => 'success'
            ]);
        }
        
        // Testes gerais
        runTest('Logs de sincronização', 'GET', '/api/sync');
        runTest('Estatísticas', 'GET', '/api/sync/stats');
    }
    
    // 7. TESTES DE UTILITÁRIOS
    echo "\n🔧 TESTANDO UTILITÁRIOS\n";
    
    runTest('Calcular valor', 'POST', '/api/utils/calculate/amount', [
        'consumption' => 15,
        'rate_type' => 'residential'
    ]);
    
    runTest('Gerar referência', 'GET', '/api/utils/generate/reference/RES');
    
    runTest('Validar hidrômetro', 'POST', '/api/utils/validate/meter', [
        'meter_number' => 'H2X1234'
    ]);
    
    // 8. TESTES ADMINISTRATIVOS
    echo "\n🏠 TESTANDO ENDPOINTS ADMIN\n";
    
    runTest('Informações do sistema', 'GET', '/api/admin/info');
    runTest('Saúde do sistema', 'GET', '/api/admin/health');
    
    // 9. TESTES DE RELATÓRIOS
    echo "\n📊 TESTANDO RELATÓRIOS\n";
    
    if ($authToken) {
        runTest('Dashboard', 'GET', '/api/reports/dashboard');
        runTest('Consumo mensal', 'GET', '/api/reports/consumption/monthly');
        runTest('Receita', 'GET', '/api/reports/financial/revenue');
    }
    
    // 10. TESTES DE ENDPOINTS MOBILE
    echo "\n📱 TESTANDO ENDPOINTS MOBILE\n";
    
    runTest('Configuração mobile', 'GET', '/api/mobile/config');
    runTest('Status offline', 'GET', '/api/mobile/offline/status');
    
    // 11. TESTE DE ENDPOINT INEXISTENTE
    echo "\n❌ TESTANDO ENDPOINT INEXISTENTE\n";
    runTest('Endpoint inexistente', 'GET', '/api/inexistente', null, 404);
}

// =============================================================================
// VALIDAÇÃO DE FLUXOS COMPLETOS
// =============================================================================

function validateCompleteFlows() {
    global $testData, $authToken;
    
    echo "\n🔄 VALIDANDO FLUXOS COMPLETOS\n";
    echo "==============================\n";
    
    if (!$authToken) {
        echo "❌ Não há token de autenticação. Pulando validação de fluxos.\n";
        return;
    }
    
    // Fluxo 1: Criar cliente -> Leitura -> Pagamento
    echo "\n📋 Fluxo: Cliente -> Leitura -> Pagamento\n";
    
    if ($testData['client_id'] && $testData['reading_id'] && $testData['payment_id']) {
        echo "✅ Fluxo completo executado com sucesso\n";
        echo "   Cliente: {$testData['client_id']}\n";
        echo "   Leitura: {$testData['reading_id']}\n";
        echo "   Pagamento: {$testData['payment_id']}\n";
    } else {
        echo "❌ Fluxo incompleto\n";
        echo "   Cliente: " . ($testData['client_id'] ? '✅' : '❌') . "\n";
        echo "   Leitura: " . ($testData['reading_id'] ? '✅' : '❌') . "\n";
        echo "   Pagamento: " . ($testData['payment_id'] ? '✅' : '❌') . "\n";
    }
    
    // Fluxo 2: Sincronização
    echo "\n🔄 Fluxo: Sincronização\n";
    
    if ($testData['sync_id']) {
        echo "✅ Sincronização executada com sucesso\n";
        echo "   Sync ID: {$testData['sync_id']}\n";
    } else {
        echo "❌ Sincronização não funcionou\n";
    }
}

// =============================================================================
// VERIFICAÇÃO DE PERFORMANCE
// =============================================================================

function checkPerformance() {
    global $testResults;
    
    echo "\n⚡ VERIFICAÇÃO DE PERFORMANCE\n";
    echo "=============================\n";
    
    $totalTests = count($testResults);
    $successfulTests = count(array_filter($testResults, fn($t) => $t['success']));
    $failedTests = $totalTests - $successfulTests;
    
    $totalDuration = array_sum(array_column($testResults, 'duration_ms'));
    $avgDuration = $totalTests > 0 ? $totalDuration / $totalTests : 0;
    $maxDuration = $totalTests > 0 ? max(array_column($testResults, 'duration_ms')) : 0;
    $minDuration = $totalTests > 0 ? min(array_column($testResults, 'duration_ms')) : 0;
    
    // Encontrar testes mais lentos
    $slowTests = array_filter($testResults, fn($t) => $t['duration_ms'] > 1000);
    usort($slowTests, fn($a, $b) => $b['duration_ms'] <=> $a['duration_ms']);
    
    echo "📊 Estatísticas Gerais:\n";
    echo "   Total de testes: {$totalTests}\n";
    echo "   Sucessos: {$successfulTests} ✅\n";
    echo "   Falhas: {$failedTests} ❌\n";
    echo "   Taxa de sucesso: " . round(($successfulTests / $totalTests) * 100, 1) . "%\n";
    echo "\n";
    
    echo "⏱️  Performance:\n";
    echo "   Tempo total: " . round($totalDuration, 2) . "ms\n";
    echo "   Tempo médio: " . round($avgDuration, 2) . "ms\n";
    echo "   Tempo máximo: " . round($maxDuration, 2) . "ms\n";
    echo "   Tempo mínimo: " . round($minDuration, 2) . "ms\n";
    echo "\n";
    
    if (!empty($slowTests)) {
        echo "🐌 Testes mais lentos (>1s):\n";
        foreach (array_slice($slowTests, 0, 5) as $test) {
            echo "   {$test['name']}: " . round($test['duration_ms'], 2) . "ms\n";
        }
        echo "\n";
    }
    
    // Análise de códigos de status
    $statusCodes = [];
    foreach ($testResults as $test) {
        $code = $test['actual_code'];
        $statusCodes[$code] = ($statusCodes[$code] ?? 0) + 1;
    }
    
    echo "📈 Códigos de Status:\n";
    foreach ($statusCodes as $code => $count) {
        echo "   HTTP {$code}: {$count} testes\n";
    }
}

// =============================================================================
// RELATÓRIO FINAL
// =============================================================================

function generateReport() {
    global $testResults, $config;
    
    if (!$config['save_results']) {
        return;
    }
    
    $report = [
        'timestamp' => date('Y-m-d H:i:s'),
        'summary' => [
            'total_tests' => count($testResults),
            'successful' => count(array_filter($testResults, fn($t) => $t['success'])),
            'failed' => count(array_filter($testResults, fn($t) => !$t['success'])),
            'total_duration_ms' => array_sum(array_column($testResults, 'duration_ms'))
        ],
        'tests' => $testResults
    ];
    
    $filename = 'test_results_' . date('Y-m-d_H-i-s') . '.json';
    file_put_contents($filename, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    
    echo "\n💾 Relatório salvo em: {$filename}\n";
}

// =============================================================================
// EXECUÇÃO PRINCIPAL
// =============================================================================

try {
    // Executar testes
    runApiTests();
    
    // Validar fluxos
    validateCompleteFlows();
    
    // Verificar performance
    checkPerformance();
    
    // Gerar relatório
    generateReport();
    
    echo "\n🎉 TESTES CONCLUÍDOS!\n";
    echo "=====================\n";
    
} catch (Exception $e) {
    echo "\n❌ ERRO DURANTE OS TESTES:\n";
    echo $e->getMessage() . "\n";
    exit(1);
}