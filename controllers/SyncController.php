<?php

namespace VitalH2X\Controllers;

use Exception;
use VitalH2X\Models\SyncLog;
use VitalH2X\Models\Client;
use VitalH2X\Models\Reading;
use VitalH2X\Models\Payment;
use VitalH2X\Core\Response;

/**
 * VitalH2X SyncController - Controlador para sincronização
 * 
 * Gerencia sincronização de dados entre Flutter app e MySQL
 */
class SyncController extends BaseController
{
    private SyncLog $syncLogModel;
    private Client $clientModel;
    private Reading $readingModel;
    private Payment $paymentModel;
    
    public function __construct()
    {
        parent::__construct();
        $this->syncLogModel = new SyncLog();
        $this->clientModel = new Client();
        $this->readingModel = new Reading();
        $this->paymentModel = new Payment();
    }
    
    /**
     * GET /api/sync - Obter estado da sincronização
     */
    public function index(): void
    {
        try {
            $this->requirePermission('sync.read');
            
            $pagination = $this->getPaginationParams();
            $filters = $this->getFilters();
            $sort = $this->getSort();
            
            // Filtrar por usuário se não for admin
            $currentUser = $this->getCurrentUser();
            if ($currentUser['role'] !== USER_ROLE_ADMIN) {
                $filters['user_id'] = $this->getCurrentUserId();
            }
            
            $result = $this->syncLogModel->list(
                $pagination['page'],
                $pagination['per_page'],
                $filters,
                $sort['field'],
                $sort['order']
            );
            
            $this->logOperation('SYNC_LOG_VIEW', [
                'filters' => $filters,
                'pagination' => $pagination
            ]);
            
            $this->paginatedResponse($result, 'Logs de sincronização obtidos com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'SYNC_INDEX_ERROR');
        }
    }
    
    /**
     * GET /api/sync/{id} - Obter log de sincronização específico
     */
    public function show(array $params): void
    {
        try {
            $this->requirePermission('sync.read');
            
            $id = $params['id'] ?? '';
            $this->validateUuid($id, 'ID do log de sincronização');
            
            $syncLog = $this->syncLogModel->findById($id);
            $this->ensureResourceExists($syncLog, 'Log de sincronização');
            
            // Verificar se usuário pode acessar este log
            $this->checkResourceOwnership($syncLog, 'user_id');
            
            $this->logOperation('SYNC_LOG_DETAIL_VIEW', ['sync_log_id' => $id]);
            
            Response::success($syncLog, 'Log de sincronização obtido com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'SYNC_SHOW_ERROR', ['sync_log_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * POST /api/sync/start - Iniciar processo de sincronização
     */
    public function start(): void
    {
        try {
            $this->requirePermission('sync.execute');
            
            $data = $this->getRequestData();
            $data = $this->sanitizeInput($data);
            
            // Validar dados da sincronização
            $this->validateRequest($data, [
                'device_id' => 'required|string|max:100',
                'app_version' => 'nullable|string|max:20',
                'sync_type' => 'required|in:full,incremental',
                'last_sync_date' => 'nullable|datetime'
            ]);
            
            // Verificar se já existe sincronização em andamento
            $ongoingSync = $this->syncLogModel->getOngoingSync($this->getCurrentUserId());
            
            if ($ongoingSync) {
                // Finalizar sincronização anterior se muito antiga (mais de 1 hora)
                $startTime = new \DateTime($ongoingSync['start_time']);
                $now = new \DateTime();
                $diff = $now->getTimestamp() - $startTime->getTimestamp();
                
                if ($diff > 3600) { // 1 hora
                    $this->syncLogModel->markAsTimeout($ongoingSync['id']);
                } else {
                    Response::validationError([
                        'sync' => ['Já existe uma sincronização em andamento']
                    ]);
                    return;
                }
            }
            
            // Criar novo log de sincronização
            $syncData = [
                'user_id' => $this->getCurrentUserId(),
                'device_id' => $data['device_id'],
                'app_version' => $data['app_version'] ?? null,
                'sync_type' => $data['sync_type'],
                'last_sync_date' => $data['last_sync_date'] ?? null,
                'status' => SYNC_STATUS_STARTED,
                'start_time' => date('Y-m-d H:i:s')
            ];
            
            $syncId = $this->syncLogModel->create($syncData);
            
            // Preparar dados para sincronização
            $syncResponse = $this->prepareSyncData($data['sync_type'], $data['last_sync_date'] ?? null);
            $syncResponse['sync_id'] = $syncId;
            $syncResponse['server_time'] = date('Y-m-d H:i:s');
            
            $this->logOperation('SYNC_STARTED', [
                'sync_id' => $syncId,
                'sync_type' => $data['sync_type'],
                'device_id' => $data['device_id']
            ]);
            
            Response::success($syncResponse, 'Sincronização iniciada com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'SYNC_START_ERROR');
        }
    }
    
    /**
     * POST /api/sync/upload - Upload de dados do dispositivo para servidor
     */
    public function upload(): void
    {
        try {
            $this->requirePermission('sync.execute');
            
            $data = $this->getRequestData();
            $data = $this->sanitizeInput($data);
            
            // Validar estrutura de upload
            $this->validateRequest($data, [
                'sync_id' => 'required|uuid',
                'data' => 'required|array'
            ]);
            
            $syncId = $data['sync_id'];
            $uploadData = $data['data'];
            
            // Verificar se sync existe e pertence ao usuário
            $syncLog = $this->syncLogModel->findById($syncId);
            if (!$syncLog) {
                Response::notFound('Sincronização não encontrada');
                return;
            }
            
            if ($syncLog['user_id'] !== $this->getCurrentUserId()) {
                Response::forbidden('Acesso negado a esta sincronização');
                return;
            }
            
            if ($syncLog['status'] !== SYNC_STATUS_STARTED) {
                Response::validationError(['sync' => ['Sincronização não está em estado válido para upload']]);
                return;
            }
            
            $results = [
                'clients' => [],
                'readings' => [],
                'payments' => [],
                'errors' => []
            ];
            
            // Processar clientes
            if (isset($uploadData['clients']) && is_array($uploadData['clients'])) {
                $results['clients'] = $this->processClientUploads($uploadData['clients']);
            }
            
            // Processar leituras
            if (isset($uploadData['readings']) && is_array($uploadData['readings'])) {
                $results['readings'] = $this->processReadingUploads($uploadData['readings']);
            }
            
            // Processar pagamentos
            if (isset($uploadData['payments']) && is_array($uploadData['payments'])) {
                $results['payments'] = $this->processPaymentUploads($uploadData['payments']);
            }
            
            // Atualizar log de sincronização
            $totalRecords = count($uploadData['clients'] ?? []) + count($uploadData['readings'] ?? []) + count($uploadData['payments'] ?? []);
            $totalErrors = count($results['errors']);
            $totalSuccess = $totalRecords - $totalErrors;
            
            $this->syncLogModel->updateUploadProgress($syncId, $totalRecords, $totalSuccess, $totalErrors);
            
            $this->logOperation('SYNC_UPLOAD_COMPLETED', [
                'sync_id' => $syncId,
                'total_records' => $totalRecords,
                'successful' => $totalSuccess,
                'errors' => $totalErrors
            ]);
            
            Response::success($results, 'Upload de dados processado com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'SYNC_UPLOAD_ERROR');
        }
    }
    
    /**
     * POST /api/sync/complete - Finalizar sincronização
     */
    public function complete(): void
    {
        try {
            $this->requirePermission('sync.execute');
            
            $data = $this->getRequestData();
            
            $this->validateRequest($data, [
                'sync_id' => 'required|uuid',
                'status' => 'required|in:completed,failed'
            ]);
            
            $syncId = $data['sync_id'];
            
            // Verificar se sync existe e pertence ao usuário
            $syncLog = $this->syncLogModel->findById($syncId);
            if (!$syncLog) {
                Response::notFound('Sincronização não encontrada');
                return;
            }
            
            if ($syncLog['user_id'] !== $this->getCurrentUserId()) {
                Response::forbidden('Acesso negado a esta sincronização');
                return;
            }
            
            // Finalizar sincronização
            $finalStatus = $data['status'] === 'completed' ? SYNC_STATUS_COMPLETED : SYNC_STATUS_FAILED;
            $endTime = date('Y-m-d H:i:s');
            
            $this->syncLogModel->complete($syncId, $finalStatus, $endTime);
            
            $this->logOperation('SYNC_COMPLETED', [
                'sync_id' => $syncId,
                'final_status' => $finalStatus
            ]);
            
            Response::success([], 'Sincronização finalizada com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'SYNC_COMPLETE_ERROR');
        }
    }
    
    /**
     * GET /api/sync/status - Obter status da sincronização atual
     */
    public function status(): void
    {
        try {
            $this->requirePermission('sync.read');
            
            $ongoingSync = $this->syncLogModel->getOngoingSync($this->getCurrentUserId());
            
            if (!$ongoingSync) {
                Response::success([
                    'has_ongoing_sync' => false,
                    'last_sync' => $this->syncLogModel->getLastSync($this->getCurrentUserId())
                ], 'Nenhuma sincronização em andamento');
                return;
            }
            
            Response::success([
                'has_ongoing_sync' => true,
                'sync_data' => $ongoingSync
            ], 'Status de sincronização obtido');
            
        } catch (Exception $e) {
            $this->handleException($e, 'SYNC_STATUS_ERROR');
        }
    }
    
    /**
     * GET /api/sync/stats - Estatísticas de sincronização
     */
    public function stats(): void
    {
        try {
            $this->requirePermission('sync.read');
            
            $period = $this->getParam('period', 'current_month');
            $stats = $this->syncLogModel->getStats($period);
            
            $this->logOperation('SYNC_STATS_VIEW', ['period' => $period]);
            
            Response::success($stats, 'Estatísticas de sincronização obtidas');
            
        } catch (Exception $e) {
            $this->handleException($e, 'SYNC_STATS_ERROR');
        }
    }
    
    /**
     * POST /api/sync/force-reset - Resetar sincronização travada
     */
    public function forceReset(): void
    {
        try {
            $this->requirePermission('sync.execute');
            
            $ongoingSync = $this->syncLogModel->getOngoingSync($this->getCurrentUserId());
            
            if (!$ongoingSync) {
                Response::validationError(['sync' => ['Nenhuma sincronização em andamento para resetar']]);
                return;
            }
            
            $this->syncLogModel->markAsTimeout($ongoingSync['id']);
            
            $this->logOperation('SYNC_FORCE_RESET', [
                'sync_id' => $ongoingSync['id'],
                'reason' => 'force_reset_by_user'
            ]);
            
            Response::success([], 'Sincronização resetada com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'SYNC_RESET_ERROR');
        }
    }
    
    /**
     * Preparar dados para sincronização
     */
    private function prepareSyncData(string $syncType, ?string $lastSyncDate): array
    {
        $data = [
            'sync_type' => $syncType,
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        if ($syncType === 'full') {
            // Sincronização completa - enviar todos os dados necessários
            $data['clients'] = $this->clientModel->getAllForSync($this->getCurrentUserId());
            $data['rates'] = $this->getRateConfiguration();
            $data['settings'] = $this->getAppSettings();
            
        } else if ($syncType === 'incremental' && $lastSyncDate) {
            // Sincronização incremental - apenas dados modificados
            $data['clients'] = $this->clientModel->getModifiedSince($lastSyncDate, $this->getCurrentUserId());
            $data['readings'] = $this->readingModel->getModifiedSince($lastSyncDate, $this->getCurrentUserId());
            $data['payments'] = $this->paymentModel->getModifiedSince($lastSyncDate, $this->getCurrentUserId());
        }
        
        return $data;
    }
    
    /**
     * Processar upload de clientes
     */
    private function processClientUploads(array $clients): array
    {
        $results = [];
        
        foreach ($clients as $clientData) {
            try {
                // Validar dados básicos
                if (empty($clientData['name']) || empty($clientData['meter_number'])) {
                    throw new Exception('Dados obrigatórios ausentes');
                }
                
                $clientData['created_by'] = $this->getCurrentUserId();
                
                // Verificar se é novo ou atualização
                if (isset($clientData['id']) && !empty($clientData['id'])) {
                    // Atualização
                    $this->clientModel->update($clientData['id'], $clientData);
                    $results[] = ['id' => $clientData['id'], 'action' => 'updated', 'status' => 'success'];
                } else {
                    // Novo cliente
                    $clientId = $this->clientModel->create($clientData);
                    $results[] = ['id' => $clientId, 'action' => 'created', 'status' => 'success'];
                }
                
            } catch (Exception $e) {
                $results[] = [
                    'data' => $clientData,
                    'action' => 'error',
                    'status' => 'error',
                    'message' => $e->getMessage()
                ];
            }
        }
        
        return $results;
    }
    
    /**
     * Processar upload de leituras
     */
    private function processReadingUploads(array $readings): array
    {
        $results = [];
        
        foreach ($readings as $readingData) {
            try {
                // Validar dados básicos
                if (empty($readingData['client_id']) || empty($readingData['current_reading'])) {
                    throw new Exception('Dados obrigatórios ausentes');
                }
                
                $readingData['reader_id'] = $this->getCurrentUserId();
                
                // Verificar se é novo ou atualização
                if (isset($readingData['id']) && !empty($readingData['id'])) {
                    // Atualização
                    $this->readingModel->update($readingData['id'], $readingData);
                    $results[] = ['id' => $readingData['id'], 'action' => 'updated', 'status' => 'success'];
                } else {
                    // Nova leitura
                    $readingId = $this->readingModel->create($readingData);
                    $results[] = ['id' => $readingId, 'action' => 'created', 'status' => 'success'];
                }
                
            } catch (Exception $e) {
                $results[] = [
                    'data' => $readingData,
                    'action' => 'error',
                    'status' => 'error',
                    'message' => $e->getMessage()
                ];
            }
        }
        
        return $results;
    }
    
    /**
     * Processar upload de pagamentos
     */
    private function processPaymentUploads(array $payments): array
    {
        $results = [];
        
        foreach ($payments as $paymentData) {
            try {
                // Validar dados básicos
                if (empty($paymentData['client_id']) || empty($paymentData['amount_paid'])) {
                    throw new Exception('Dados obrigatórios ausentes');
                }
                
                $paymentData['processed_by'] = $this->getCurrentUserId();
                
                // Verificar se é novo ou atualização
                if (isset($paymentData['id']) && !empty($paymentData['id'])) {
                    // Atualização
                    $this->paymentModel->update($paymentData['id'], $paymentData);
                    $results[] = ['id' => $paymentData['id'], 'action' => 'updated', 'status' => 'success'];
                } else {
                    // Novo pagamento
                    $paymentId = $this->paymentModel->create($paymentData);
                    $results[] = ['id' => $paymentId, 'action' => 'created', 'status' => 'success'];
                }
                
            } catch (Exception $e) {
                $results[] = [
                    'data' => $paymentData,
                    'action' => 'error',
                    'status' => 'error',
                    'message' => $e->getMessage()
                ];
            }
        }
        
        return $results;
    }
    
    /**
     * Obter configuração de tarifas
     */
    private function getRateConfiguration(): array
    {
        return [
            'residential' => [
                'base_rate' => 15.00,
                'cubic_meter_rate' => 3.50,
                'minimum_consumption' => 10
            ],
            'commercial' => [
                'base_rate' => 25.00,
                'cubic_meter_rate' => 4.50,
                'minimum_consumption' => 15
            ],
            'industrial' => [
                'base_rate' => 45.00,
                'cubic_meter_rate' => 6.00,
                'minimum_consumption' => 20
            ]
        ];
    }
    
    /**
     * Obter configurações do app
     */
    private function getAppSettings(): array
    {
        return [
            'app_version' => '1.0.0',
            'api_version' => '1.0',
            'sync_interval_minutes' => 30,
            'offline_mode_enabled' => true,
            'max_photo_size_mb' => 5,
            'required_fields' => [
                'client' => ['name', 'address', 'meter_number'],
                'reading' => ['client_id', 'current_reading', 'reading_date'],
                'payment' => ['client_id', 'amount_paid', 'payment_method']
            ]
        ];
    }
    
    /**
     * Filtros permitidos para listagem
     */
    protected function getAllowedFilters(): array
    {
        return [
            'user_id', 'device_id', 'sync_type', 'status',
            'start_time', 'end_time', 'app_version'
        ];
    }
    
    /**
     * Campos de ordenação permitidos
     */
    protected function getAllowedSortFields(): array
    {
        return [
            'start_time', 'end_time', 'sync_type', 'status',
            'total_records', 'successful_records', 'created_at'
        ];
    }
}

/**
 * Store method não usado neste controlador
 * A criação de logs é feita automaticamente pelos outros métodos
 */
public function store(): void
{
    Response::error('METHOD_NOT_ALLOWED', 'Use /api/sync/start para iniciar sincronização', null, 405);
}

/**
 * Update method não usado neste controlador  
 * Atualizações são feitas pelos métodos específicos
 */
public function update(array $params): void
{
    Response::error('METHOD_NOT_ALLOWED', 'Use métodos específicos de sincronização', null, 405);
}

/**
 * Destroy method não usado neste controlador
 * Logs de sincronização não devem ser removidos
 */
public function destroy(array $params): void
{
    Response::error('METHOD_NOT_ALLOWED', 'Logs de sincronização não podem ser removidos', null, 405);
}