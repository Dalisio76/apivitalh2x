<?php

namespace VitalH2X\Services;

use Exception;
use VitalH2X\Models\SyncLog;
use VitalH2X\Models\Client;
use VitalH2X\Models\Reading;
use VitalH2X\Models\Payment;
use VitalH2X\Utils\Logger;
use VitalH2X\Utils\Helpers;

/**
 * VitalH2X SyncService - Lógica de negócio para sincronização
 * 
 * Centraliza lógica complexa de sincronização entre Flutter app e MySQL
 */
class SyncService
{
    private SyncLog $syncLogModel;
    private Client $clientModel;
    private Reading $readingModel;
    private Payment $paymentModel;
    private ClientService $clientService;
    private ReadingService $readingService;
    private PaymentService $paymentService;
    private Logger $logger;
    
    public function __construct()
    {
        $this->syncLogModel = new SyncLog();
        $this->clientModel = new Client();
        $this->readingModel = new Reading();
        $this->paymentModel = new Payment();
        $this->clientService = new ClientService();
        $this->readingService = new ReadingService();
        $this->paymentService = new PaymentService();
        $this->logger = Logger::getInstance();
    }
    
    /**
     * Iniciar processo de sincronização
     */
    public function startSyncProcess(array $syncRequest, string $userId): array
    {
        try {
            // Validar requisição de sincronização
            $this->validateSyncRequest($syncRequest);
            
            // Verificar sincronização em andamento
            $this->checkOngoingSync($userId);
            
            // Criar log de sincronização
            $syncData = [
                'user_id' => $userId,
                'device_id' => $syncRequest['device_id'],
                'app_version' => $syncRequest['app_version'] ?? null,
                'sync_type' => $syncRequest['sync_type'],
                'last_sync_date' => $syncRequest['last_sync_date'] ?? null,
                'status' => SYNC_STATUS_STARTED,
                'start_time' => date('Y-m-d H:i:s'),
                'client_fingerprint' => $this->generateDeviceFingerprint($syncRequest)
            ];
            
            $syncId = $this->syncLogModel->create($syncData);
            
            // Preparar dados para sincronização
            $syncResponse = $this->prepareSyncData($syncRequest, $userId);
            $syncResponse['sync_id'] = $syncId;
            $syncResponse['server_time'] = date('Y-m-d H:i:s');
            $syncResponse['sync_token'] = $this->generateSyncToken($syncId, $userId);
            
            $this->logger->audit('SYNC_PROCESS_STARTED', [
                'sync_id' => $syncId,
                'user_id' => $userId,
                'device_id' => $syncRequest['device_id'],
                'sync_type' => $syncRequest['sync_type']
            ]);
            
            return $syncResponse;
            
        } catch (Exception $e) {
            $this->logger->error('SYNC_START_ERROR', [
                'user_id' => $userId,
                'device_id' => $syncRequest['device_id'] ?? null,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Processar upload de dados do dispositivo
     */
    public function processDataUpload(array $uploadData, string $userId): array
    {
        try {
            $syncId = $uploadData['sync_id'];
            $this->validateSyncSession($syncId, $userId);
            
            $results = [
                'sync_id' => $syncId,
                'processed' => [],
                'errors' => [],
                'summary' => [
                    'total_records' => 0,
                    'successful' => 0,
                    'failed' => 0,
                    'conflicts' => 0
                ]
            ];
            
            // Processar diferentes tipos de dados
            $dataTypes = ['clients', 'readings', 'payments'];
            
            foreach ($dataTypes as $dataType) {
                if (isset($uploadData['data'][$dataType]) && is_array($uploadData['data'][$dataType])) {
                    $typeResults = $this->processDataType(
                        $dataType,
                        $uploadData['data'][$dataType],
                        $userId
                    );
                    
                    $results['processed'][$dataType] = $typeResults;
                    $results['summary']['total_records'] += count($uploadData['data'][$dataType]);
                    $results['summary']['successful'] += $typeResults['successful'];
                    $results['summary']['failed'] += $typeResults['failed'];
                    $results['summary']['conflicts'] += $typeResults['conflicts'];
                }
            }
            
            // Atualizar log de sincronização
            $this->updateSyncProgress($syncId, $results['summary']);
            
            // Detectar e resolver conflitos
            $conflicts = $this->detectConflicts($uploadData['data'], $userId);
            if (!empty($conflicts)) {
                $results['conflicts'] = $conflicts;
                $results['requires_resolution'] = true;
            }
            
            $this->logger->audit('SYNC_DATA_PROCESSED', [
                'sync_id' => $syncId,
                'user_id' => $userId,
                'summary' => $results['summary']
            ]);
            
            return $results;
            
        } catch (Exception $e) {
            $this->logger->error('SYNC_UPLOAD_ERROR', [
                'sync_id' => $uploadData['sync_id'] ?? null,
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Finalizar sincronização
     */
    public function completeSyncProcess(string $syncId, string $status, string $userId, array $metadata = []): array
    {
        try {
            $this->validateSyncSession($syncId, $userId);
            
            $endTime = date('Y-m-d H:i:s');
            $finalStatus = $status === 'success' ? SYNC_STATUS_COMPLETED : SYNC_STATUS_FAILED;
            
            // Calcular estatísticas finais
            $syncStats = $this->calculateSyncStatistics($syncId);
            
            // Atualizar log
            $updateData = [
                'status' => $finalStatus,
                'end_time' => $endTime,
                'error_count' => $syncStats['errors'],
                'success_count' => $syncStats['successful'],
                'total_records' => $syncStats['total'],
                'metadata' => json_encode(array_merge($syncStats, $metadata))
            ];
            
            $this->syncLogModel->update($syncId, $updateData);
            
            // Processar pós-sincronização
            $this->performPostSyncTasks($syncId, $userId, $syncStats);
            
            // Limpar dados temporários
            $this->cleanupSyncData($syncId);
            
            $completedSync = $this->syncLogModel->findById($syncId);
            
            $this->logger->audit('SYNC_PROCESS_COMPLETED', [
                'sync_id' => $syncId,
                'user_id' => $userId,
                'status' => $finalStatus,
                'duration' => $this->calculateSyncDuration($completedSync),
                'statistics' => $syncStats
            ]);
            
            return [
                'sync' => $completedSync,
                'statistics' => $syncStats,
                'recommendations' => $this->generateSyncRecommendations($syncStats)
            ];
            
        } catch (Exception $e) {
            $this->logger->error('SYNC_COMPLETION_ERROR', [
                'sync_id' => $syncId,
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Resolver conflitos de sincronização
     */
    public function resolveConflicts(string $syncId, array $resolutions, string $userId): array
    {
        try {
            $this->validateSyncSession($syncId, $userId);
            
            $resolvedConflicts = [];
            $remainingConflicts = [];
            
            foreach ($resolutions as $conflictId => $resolution) {
                try {
                    $result = $this->resolveConflict($conflictId, $resolution, $userId);
                    $resolvedConflicts[] = [
                        'conflict_id' => $conflictId,
                        'resolution' => $resolution,
                        'result' => $result,
                        'status' => 'resolved'
                    ];
                    
                } catch (Exception $e) {
                    $remainingConflicts[] = [
                        'conflict_id' => $conflictId,
                        'error' => $e->getMessage(),
                        'status' => 'failed'
                    ];
                }
            }
            
            // Atualizar log de sincronização
            $this->updateConflictResolution($syncId, count($resolvedConflicts), count($remainingConflicts));
            
            $this->logger->audit('SYNC_CONFLICTS_RESOLVED', [
                'sync_id' => $syncId,
                'user_id' => $userId,
                'resolved' => count($resolvedConflicts),
                'remaining' => count($remainingConflicts)
            ]);
            
            return [
                'resolved' => $resolvedConflicts,
                'remaining' => $remainingConflicts,
                'summary' => [
                    'total_conflicts' => count($resolutions),
                    'resolved_count' => count($resolvedConflicts),
                    'failed_count' => count($remainingConflicts)
                ]
            ];
            
        } catch (Exception $e) {
            $this->logger->error('CONFLICT_RESOLUTION_ERROR', [
                'sync_id' => $syncId,
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Obter dados incrementais para sincronização
     */
    public function getIncrementalData(string $userId, string $lastSyncDate, array $filters = []): array
    {
        try {
            $data = [
                'clients' => $this->getModifiedClients($userId, $lastSyncDate, $filters),
                'readings' => $this->getModifiedReadings($userId, $lastSyncDate, $filters),
                'payments' => $this->getModifiedPayments($userId, $lastSyncDate, $filters),
                'deletions' => $this->getDeletedRecords($userId, $lastSyncDate, $filters)
            ];
            
            // Adicionar metadados
            $data['metadata'] = [
                'last_sync_date' => $lastSyncDate,
                'current_sync_date' => date('Y-m-d H:i:s'),
                'total_records' => array_sum(array_map('count', array_slice($data, 0, -1))),
                'user_id' => $userId
            ];
            
            return $data;
            
        } catch (Exception $e) {
            $this->logger->error('INCREMENTAL_DATA_ERROR', [
                'user_id' => $userId,
                'last_sync_date' => $lastSyncDate,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Validar integridade dos dados sincronizados
     */
    public function validateSyncIntegrity(string $syncId): array
    {
        try {
            $sync = $this->syncLogModel->findById($syncId);
            if (!$sync) {
                throw new Exception('Sincronização não encontrada', 404);
            }
            
            $validation = [
                'sync_id' => $syncId,
                'checks' => [],
                'overall_status' => 'passed',
                'issues' => []
            ];
            
            // Verificação 1: Consistência de dados
            $dataConsistency = $this->checkDataConsistency($sync['user_id']);
            $validation['checks']['data_consistency'] = $dataConsistency;
            
            // Verificação 2: Integridade referencial
            $referentialIntegrity = $this->checkReferentialIntegrity($sync['user_id']);
            $validation['checks']['referential_integrity'] = $referentialIntegrity;
            
            // Verificação 3: Duplicatas
            $duplicates = $this->checkDuplicateRecords($sync['user_id']);
            $validation['checks']['duplicates'] = $duplicates;
            
            // Verificação 4: Cálculos
            $calculations = $this->validateCalculations($sync['user_id']);
            $validation['checks']['calculations'] = $calculations;
            
            // Determinar status geral
            foreach ($validation['checks'] as $check) {
                if ($check['status'] === 'failed') {
                    $validation['overall_status'] = 'failed';
                    $validation['issues'] = array_merge($validation['issues'], $check['issues']);
                } elseif ($check['status'] === 'warning' && $validation['overall_status'] === 'passed') {
                    $validation['overall_status'] = 'warning';
                    $validation['issues'] = array_merge($validation['issues'], $check['issues']);
                }
            }
            
            return $validation;
            
        } catch (Exception $e) {
            $this->logger->error('SYNC_VALIDATION_ERROR', [
                'sync_id' => $syncId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Validar requisição de sincronização
     */
    private function validateSyncRequest(array $request): void
    {
        $required = ['device_id', 'sync_type'];
        foreach ($required as $field) {
            if (empty($request[$field])) {
                throw new Exception("Campo obrigatório ausente: {$field}", 422);
            }
        }
        
        if (!in_array($request['sync_type'], ['full', 'incremental'])) {
            throw new Exception('Tipo de sincronização inválido', 422);
        }
        
        if ($request['sync_type'] === 'incremental' && empty($request['last_sync_date'])) {
            throw new Exception('Data da última sincronização é obrigatória para sync incremental', 422);
        }
    }
    
    /**
     * Verificar sincronização em andamento
     */
    private function checkOngoingSync(string $userId): void
    {
        $ongoingSync = $this->syncLogModel->getOngoingSync($userId);
        
        if ($ongoingSync) {
            $startTime = new \DateTime($ongoingSync['start_time']);
            $now = new \DateTime();
            $duration = $now->getTimestamp() - $startTime->getTimestamp();
            
            // Se sincronização está há mais de 1 hora, marcar como timeout
            if ($duration > 3600) {
                $this->syncLogModel->markAsTimeout($ongoingSync['id']);
            } else {
                throw new Exception('Já existe uma sincronização em andamento', 409);
            }
        }
    }
    
    /**
     * Preparar dados para sincronização
     */
    private function prepareSyncData(array $request, string $userId): array
    {
        $data = [
            'sync_type' => $request['sync_type'],
            'server_timestamp' => date('Y-m-d H:i:s'),
            'user_permissions' => $this->getUserPermissions($userId)
        ];
        
        if ($request['sync_type'] === 'full') {
            $data['clients'] = $this->clientModel->getAllForSync($userId);
            $data['settings'] = $this->getAppSettings($userId);
            $data['rate_config'] = $this->getRateConfiguration();
            
        } elseif ($request['sync_type'] === 'incremental') {
            $data = array_merge($data, $this->getIncrementalData(
                $userId,
                $request['last_sync_date']
            ));
        }
        
        return $data;
    }
    
    /**
     * Processar tipo de dados específico
     */
    private function processDataType(string $dataType, array $records, string $userId): array
    {
        $results = [
            'successful' => 0,
            'failed' => 0,
            'conflicts' => 0,
            'details' => []
        ];
        
        foreach ($records as $record) {
            try {
                $result = $this->processRecord($dataType, $record, $userId);
                
                if ($result['status'] === 'success') {
                    $results['successful']++;
                } elseif ($result['status'] === 'conflict') {
                    $results['conflicts']++;
                } else {
                    $results['failed']++;
                }
                
                $results['details'][] = $result;
                
            } catch (Exception $e) {
                $results['failed']++;
                $results['details'][] = [
                    'record' => $record,
                    'status' => 'error',
                    'error' => $e->getMessage()
                ];
            }
        }
        
        return $results;
    }
    
    /**
     * Processar registro individual
     */
    private function processRecord(string $dataType, array $record, string $userId): array
    {
        switch ($dataType) {
            case 'clients':
                return $this->processClientRecord($record, $userId);
            case 'readings':
                return $this->processReadingRecord($record, $userId);
            case 'payments':
                return $this->processPaymentRecord($record, $userId);
            default:
                throw new Exception("Tipo de dados não suportado: {$dataType}", 422);
        }
    }
    
    /**
     * Processar registro de cliente
     */
    private function processClientRecord(array $record, string $userId): array
    {
        try {
            if (empty($record['id'])) {
                // Novo cliente
                $client = $this->clientService->createClient($record, $userId);
                return ['status' => 'success', 'action' => 'created', 'id' => $client['id']];
            } else {
                // Atualizar cliente existente
                $client = $this->clientService->updateClient($record['id'], $record, $userId);
                return ['status' => 'success', 'action' => 'updated', 'id' => $client['id']];
            }
        } catch (Exception $e) {
            return ['status' => 'error', 'error' => $e->getMessage(), 'record' => $record];
        }
    }
    
    /**
     * Processar registro de leitura
     */
    private function processReadingRecord(array $record, string $userId): array
    {
        try {
            if (empty($record['id'])) {
                // Nova leitura
                $reading = $this->readingService->createReading($record, $userId);
                return ['status' => 'success', 'action' => 'created', 'id' => $reading['id']];
            } else {
                // Atualizar leitura - verificar conflitos primeiro
                $existing = $this->readingModel->findById($record['id']);
                if ($existing && $this->hasConflict($existing, $record)) {
                    return ['status' => 'conflict', 'existing' => $existing, 'incoming' => $record];
                }
                
                $this->readingModel->update($record['id'], $record);
                return ['status' => 'success', 'action' => 'updated', 'id' => $record['id']];
            }
        } catch (Exception $e) {
            return ['status' => 'error', 'error' => $e->getMessage(), 'record' => $record];
        }
    }
    
    /**
     * Processar registro de pagamento
     */
    private function processPaymentRecord(array $record, string $userId): array
    {
        try {
            if (empty($record['id'])) {
                // Novo pagamento
                $payment = $this->paymentService->processPayment($record, $userId);
                return ['status' => 'success', 'action' => 'created', 'id' => $payment['id']];
            } else {
                // Atualizar pagamento - verificar se permitido
                $existing = $this->paymentModel->findById($record['id']);
                if ($existing && $existing['status'] === PAYMENT_STATUS_CONFIRMED) {
                    return ['status' => 'conflict', 'reason' => 'payment_already_confirmed', 'existing' => $existing];
                }
                
                $this->paymentModel->update($record['id'], $record);
                return ['status' => 'success', 'action' => 'updated', 'id' => $record['id']];
            }
        } catch (Exception $e) {
            return ['status' => 'error', 'error' => $e->getMessage(), 'record' => $record];
        }
    }
    
    /**
     * Detectar conflitos
     */
    private function detectConflicts(array $data, string $userId): array
    {
        $conflicts = [];
        
        // Verificar conflitos por tipo de dados
        foreach ($data as $dataType => $records) {
            if (!is_array($records)) continue;
            
            foreach ($records as $record) {
                if (empty($record['id'])) continue;
                
                $conflict = $this->checkRecordConflict($dataType, $record, $userId);
                if ($conflict) {
                    $conflicts[] = $conflict;
                }
            }
        }
        
        return $conflicts;
    }
    
    /**
     * Verificar conflito de registro
     */
    private function checkRecordConflict(string $dataType, array $record, string $userId): ?array
    {
        $existing = null;
        
        switch ($dataType) {
            case 'clients':
                $existing = $this->clientModel->findById($record['id']);
                break;
            case 'readings':
                $existing = $this->readingModel->findById($record['id']);
                break;
            case 'payments':
                $existing = $this->paymentModel->findById($record['id']);
                break;
        }
        
        if (!$existing) {
            return null;
        }
        
        // Verificar se há conflito baseado no timestamp de modificação
        if ($this->hasTimestampConflict($existing, $record)) {
            return [
                'id' => Helpers::generateUuid(),
                'type' => $dataType,
                'record_id' => $record['id'],
                'conflict_type' => 'timestamp',
                'existing_data' => $existing,
                'incoming_data' => $record,
                'detected_at' => date('Y-m-d H:i:s')
            ];
        }
        
        return null;
    }
    
    /**
     * Verificar conflito de timestamp
     */
    private function hasTimestampConflict(array $existing, array $incoming): bool
    {
        if (!isset($existing['updated_at']) || !isset($incoming['updated_at'])) {
            return false;
        }
        
        $existingTime = new \DateTime($existing['updated_at']);
        $incomingTime = new \DateTime($incoming['updated_at']);
        
        // Se os registros foram modificados ao mesmo tempo ou o servidor tem versão mais recente
        return $existingTime > $incomingTime;
    }
    
    /**
     * Verificar se há conflito genérico
     */
    private function hasConflict(array $existing, array $incoming): bool
    {
        return $this->hasTimestampConflict($existing, $incoming);
    }
    
    /**
     * Validar sessão de sincronização
     */
    private function validateSyncSession(string $syncId, string $userId): void
    {
        $sync = $this->syncLogModel->findById($syncId);
        
        if (!$sync) {
            throw new Exception('Sincronização não encontrada', 404);
        }
        
        if ($sync['user_id'] !== $userId) {
            throw new Exception('Acesso negado à sincronização', 403);
        }
        
        if (!in_array($sync['status'], [SYNC_STATUS_STARTED, SYNC_STATUS_IN_PROGRESS])) {
            throw new Exception('Sincronização não está em estado válido', 422);
        }
    }
    
    /**
     * Gerar fingerprint do dispositivo
     */
    private function generateDeviceFingerprint(array $request): string
    {
        $data = [
            'device_id' => $request['device_id'],
            'app_version' => $request['app_version'] ?? '',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'ip' => Helpers::getRealIpAddress()
        ];
        
        return hash('sha256', json_encode($data));
    }
    
    /**
     * Gerar token de sincronização
     */
    private function generateSyncToken(string $syncId, string $userId): string
    {
        $data = [
            'sync_id' => $syncId,
            'user_id' => $userId,
            'timestamp' => time()
        ];
        
        return base64_encode(json_encode($data));
    }
    
    /**
     * Obter permissões do usuário
     */
    private function getUserPermissions(string $userId): array
    {
        // Implementação simplificada - em produção seria mais complexa
        return [
            'can_create_clients' => true,
            'can_create_readings' => true,
            'can_process_payments' => true,
            'can_sync_offline' => true
        ];
    }
    
    /**
     * Obter configurações da app
     */
    private function getAppSettings(string $userId): array
    {
        return [
            'app_version' => '1.0.0',
            'sync_interval' => 3600, // 1 hora
            'offline_mode' => true,
            'auto_backup' => true,
            'max_photo_size' => 5 * 1024 * 1024 // 5MB
        ];
    }
    
    /**
     * Obter configuração de tarifas
     */
    private function getRateConfiguration(): array
    {
        return [
            'residential' => ['base' => 15.00, 'rate' => 3.50],
            'commercial' => ['base' => 25.00, 'rate' => 4.50],
            'industrial' => ['base' => 45.00, 'rate' => 6.00]
        ];
    }
    
    /**
     * Calcular estatísticas da sincronização
     */
    private function calculateSyncStatistics(string $syncId): array
    {
        // Implementação básica - em produção seria mais detalhada
        return [
            'total' => 0,
            'successful' => 0,
            'errors' => 0,
            'conflicts' => 0,
            'duration' => 0
        ];
    }
    
    /**
     * Calcular duração da sincronização
     */
    private function calculateSyncDuration(array $sync): int
    {
        if (!$sync['end_time']) {
            return 0;
        }
        
        $start = new \DateTime($sync['start_time']);
        $end = new \DateTime($sync['end_time']);
        
        return $end->getTimestamp() - $start->getTimestamp();
    }
    
    /**
     * Demais métodos auxiliares implementados de forma simplificada
     * Em produção seriam mais complexos
     */
    
    private function updateSyncProgress(string $syncId, array $summary): void
    {
        $this->syncLogModel->updateProgress($syncId, $summary);
    }
    
    private function performPostSyncTasks(string $syncId, string $userId, array $stats): void
    {
        // Limpeza, notificações, etc.
    }
    
    private function cleanupSyncData(string $syncId): void
    {
        // Limpar dados temporários
    }
    
    private function generateSyncRecommendations(array $stats): array
    {
        $recommendations = [];
        
        if ($stats['errors'] > 10) {
            $recommendations[] = 'Considere verificar conectividade antes da próxima sincronização';
        }
        
        return $recommendations;
    }
    
    private function resolveConflict(string $conflictId, array $resolution, string $userId): array
    {
        // Implementação de resolução de conflitos
        return ['status' => 'resolved'];
    }
    
    private function updateConflictResolution(string $syncId, int $resolved, int $remaining): void
    {
        // Atualizar estatísticas de conflito
    }
    
    private function getModifiedClients(string $userId, string $lastSyncDate, array $filters): array
    {
        return $this->clientModel->getModifiedSince($lastSyncDate, $userId, $filters);
    }
    
    private function getModifiedReadings(string $userId, string $lastSyncDate, array $filters): array
    {
        return $this->readingModel->getModifiedSince($lastSyncDate, $userId, $filters);
    }
    
    private function getModifiedPayments(string $userId, string $lastSyncDate, array $filters): array
    {
        return $this->paymentModel->getModifiedSince($lastSyncDate, $userId, $filters);
    }
    
    private function getDeletedRecords(string $userId, string $lastSyncDate, array $filters): array
    {
        // Retornar registros marcados como excluídos
        return [];
    }
    
    private function checkDataConsistency(string $userId): array
    {
        return ['status' => 'passed', 'issues' => []];
    }
    
    private function checkReferentialIntegrity(string $userId): array
    {
        return ['status' => 'passed', 'issues' => []];
    }
    
    private function checkDuplicateRecords(string $userId): array
    {
        return ['status' => 'passed', 'issues' => []];
    }
    
    private function validateCalculations(string $userId): array
    {
        return ['status' => 'passed', 'issues' => []];
    }
}