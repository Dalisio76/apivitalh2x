<?php

namespace VitalH2X\Controllers;

use Exception;
use VitalH2X\Models\Reading;
use VitalH2X\Models\Client;
use VitalH2X\Core\Response;

/**
 * VitalH2X ReadingController - Controlador para leituras
 * 
 * Gerencia operações CRUD para leituras de hidrômetros
 */
class ReadingController extends BaseController
{
    private Reading $readingModel;
    private Client $clientModel;
    
    public function __construct()
    {
        parent::__construct();
        $this->readingModel = new Reading();
        $this->clientModel = new Client();
    }
    
    /**
     * GET /api/readings - Listar leituras
     */
    public function index(): void
    {
        try {
            $this->requirePermission('readings.read');
            
            $pagination = $this->getPaginationParams();
            $filters = $this->getFilters();
            $sort = $this->getSort();
            
            // Filtrar por usuário se não for admin
            $currentUser = $this->getCurrentUser();
            if ($currentUser['role'] !== USER_ROLE_ADMIN) {
                $filters['reader_id'] = $this->getCurrentUserId();
            }
            
            $result = $this->readingModel->list(
                $pagination['page'],
                $pagination['per_page'],
                $filters,
                $sort['field'],
                $sort['order']
            );
            
            $this->logOperation('READING_LIST_VIEW', [
                'filters' => $filters,
                'pagination' => $pagination
            ]);
            
            $this->paginatedResponse($result, 'Leituras obtidas com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'READING_INDEX_ERROR');
        }
    }
    
    /**
     * GET /api/readings/{id} - Obter leitura específica
     */
    public function show(array $params): void
    {
        try {
            $this->requirePermission('readings.read');
            
            $id = $params['id'] ?? '';
            $this->validateUuid($id, 'ID da leitura');
            
            $reading = $this->readingModel->findById($id);
            $this->ensureResourceExists($reading, 'Leitura');
            
            // Verificar se usuário pode acessar esta leitura
            $this->checkResourceOwnership($reading, 'reader_id');
            
            // Incluir informações do cliente se solicitado
            $includeClient = $this->getParam('include_client', false);
            if ($includeClient && isset($reading['client_id'])) {
                $reading['client'] = $this->clientModel->findById($reading['client_id']);
            }
            
            $this->logOperation('READING_VIEW', ['reading_id' => $id]);
            
            Response::success($reading, 'Leitura obtida com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'READING_SHOW_ERROR', ['reading_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * POST /api/readings - Criar nova leitura
     */
    public function store(): void
    {
        try {
            $this->requirePermission('readings.create');
            
            $data = $this->getRequestData();
            $data = $this->sanitizeInput($data);
            
            // Validar dados obrigatórios
            $this->requireFields($data, [
                'client_id', 'current_reading', 'reading_date'
            ]);
            
            // Validação específica de leitura
            $this->validateRequest($data, [
                'client_id' => 'required|uuid|exists:clients,id',
                'current_reading' => 'required|numeric|min:0',
                'reading_date' => 'required|date|before_or_equal:today',
                'previous_reading' => 'nullable|numeric|min:0',
                'consumption' => 'nullable|numeric|min:0',
                'amount_due' => 'nullable|numeric|min:0',
                'due_date' => 'nullable|date|after:reading_date',
                'status' => 'nullable|in:pending,calculated,billed',
                'notes' => 'nullable|string|max:500',
                'photo_url' => 'nullable|url|max:255',
                'latitude' => 'nullable|numeric|between:-90,90',
                'longitude' => 'nullable|numeric|between:-180,180'
            ]);
            
            // Verificar se cliente existe e está ativo
            $client = $this->clientModel->findById($data['client_id']);
            if (!$client) {
                Response::validationError(['client_id' => ['Cliente não encontrado']]);
                return;
            }
            
            if (!$client['active']) {
                Response::validationError(['client_id' => ['Cliente inativo não pode ter leituras registradas']]);
                return;
            }
            
            // Verificar se já existe leitura para o mês/ano
            $readingDate = new \DateTime($data['reading_date']);
            $month = $readingDate->format('m');
            $year = $readingDate->format('Y');
            
            if ($this->readingModel->existsForPeriod($data['client_id'], $month, $year)) {
                Response::validationError([
                    'reading_date' => ['Já existe uma leitura para este cliente no mês/ano informado']
                ]);
                return;
            }
            
            // Obter leitura anterior automaticamente se não informada
            if (!isset($data['previous_reading'])) {
                $lastReading = $this->readingModel->getLastReadingByClient($data['client_id']);
                $data['previous_reading'] = $lastReading ? $lastReading['current_reading'] : 0;
            }
            
            // Validar que leitura atual é maior que anterior
            if ($data['current_reading'] < $data['previous_reading']) {
                Response::validationError([
                    'current_reading' => ['Leitura atual deve ser maior que a leitura anterior (' . $data['previous_reading'] . ')']
                ]);
                return;
            }
            
            // Calcular consumo automaticamente
            $data['consumption'] = $data['current_reading'] - $data['previous_reading'];
            
            // Calcular valor a cobrar baseado na tarifa
            if (!isset($data['amount_due'])) {
                $data['amount_due'] = $this->readingModel->calculateAmount(
                    $data['consumption'],
                    $client['rate_type']
                );
            }
            
            // Definir data de vencimento se não informada (30 dias após leitura)
            if (!isset($data['due_date'])) {
                $dueDate = clone $readingDate;
                $dueDate->add(new \DateInterval('P30D'));
                $data['due_date'] = $dueDate->format('Y-m-d');
            }
            
            // Adicionar dados do sistema
            $data['reader_id'] = $this->getCurrentUserId();
            $data['status'] = $data['status'] ?? READING_STATUS_CALCULATED;
            $data['reference_month'] = $month;
            $data['reference_year'] = $year;
            
            $readingId = $this->readingModel->create($data);
            $reading = $this->readingModel->findById($readingId);
            
            $this->logOperation('READING_CREATED', [
                'reading_id' => $readingId,
                'client_id' => $data['client_id'],
                'consumption' => $data['consumption'],
                'amount_due' => $data['amount_due']
            ]);
            
            $this->createdResponse($reading, 'Leitura registrada com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'READING_CREATE_ERROR');
        }
    }
    
    /**
     * PUT /api/readings/{id} - Atualizar leitura
     */
    public function update(array $params): void
    {
        try {
            $this->requirePermission('readings.update');
            
            $id = $params['id'] ?? '';
            $this->validateUuid($id, 'ID da leitura');
            
            $reading = $this->readingModel->findById($id);
            $this->ensureResourceExists($reading, 'Leitura');
            
            // Verificar propriedade
            $this->checkResourceOwnership($reading, 'reader_id');
            
            // Verificar se leitura pode ser editada (não pode estar faturada)
            if ($reading['status'] === READING_STATUS_BILLED) {
                Response::validationError([
                    'reading' => ['Leitura já faturada não pode ser editada']
                ]);
                return;
            }
            
            $data = $this->getRequestData();
            $data = $this->sanitizeInput($data);
            
            // Validação para atualização
            $rules = [
                'current_reading' => 'numeric|min:0',
                'reading_date' => 'date|before_or_equal:today',
                'previous_reading' => 'nullable|numeric|min:0',
                'consumption' => 'nullable|numeric|min:0',
                'amount_due' => 'nullable|numeric|min:0',
                'due_date' => 'nullable|date|after:reading_date',
                'status' => 'in:pending,calculated,billed',
                'notes' => 'nullable|string|max:500',
                'photo_url' => 'nullable|url|max:255',
                'latitude' => 'nullable|numeric|between:-90,90',
                'longitude' => 'nullable|numeric|between:-180,180'
            ];
            
            $this->validateRequest($data, $rules);
            
            // Recalcular consumo se leituras foram alteradas
            if (isset($data['current_reading']) || isset($data['previous_reading'])) {
                $currentReading = $data['current_reading'] ?? $reading['current_reading'];
                $previousReading = $data['previous_reading'] ?? $reading['previous_reading'];
                
                if ($currentReading < $previousReading) {
                    Response::validationError([
                        'current_reading' => ['Leitura atual deve ser maior que a leitura anterior']
                    ]);
                    return;
                }
                
                $data['consumption'] = $currentReading - $previousReading;
                
                // Recalcular valor se consumo mudou
                $client = $this->clientModel->findById($reading['client_id']);
                $data['amount_due'] = $this->readingModel->calculateAmount(
                    $data['consumption'],
                    $client['rate_type']
                );
            }
            
            // Atualizar campos de sistema
            $data['updated_by'] = $this->getCurrentUserId();
            $data['updated_at'] = date('Y-m-d H:i:s');
            
            $this->readingModel->update($id, $data);
            $updatedReading = $this->readingModel->findById($id);
            
            $this->logOperation('READING_UPDATED', [
                'reading_id' => $id,
                'updated_fields' => array_keys($data)
            ]);
            
            $this->updatedResponse($updatedReading, 'Leitura atualizada com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'READING_UPDATE_ERROR', ['reading_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * DELETE /api/readings/{id} - Remover leitura
     */
    public function destroy(array $params): void
    {
        try {
            $this->requirePermission('readings.delete');
            
            $id = $params['id'] ?? '';
            $this->validateUuid($id, 'ID da leitura');
            
            $reading = $this->readingModel->findById($id);
            $this->ensureResourceExists($reading, 'Leitura');
            
            // Verificar propriedade
            $this->checkResourceOwnership($reading, 'reader_id');
            
            // Verificar se leitura pode ser removida
            if ($reading['status'] === READING_STATUS_BILLED) {
                Response::validationError([
                    'reading' => ['Leitura já faturada não pode ser removida']
                ]);
                return;
            }
            
            // Verificar se tem pagamentos associados
            if ($this->readingModel->hasPayments($id)) {
                Response::validationError([
                    'reading' => ['Leitura com pagamentos associados não pode ser removida']
                ]);
                return;
            }
            
            $this->readingModel->delete($id);
            
            $this->logOperation('READING_DELETED', [
                'reading_id' => $id,
                'client_id' => $reading['client_id']
            ]);
            
            $this->deletedResponse('Leitura removida com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'READING_DELETE_ERROR', ['reading_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * GET /api/readings/search - Buscar leituras
     */
    public function search(): void
    {
        try {
            $this->requirePermission('readings.read');
            
            $this->handleSearch(function($query, $page, $perPage) {
                return $this->readingModel->search($query, $page, $perPage);
            });
            
        } catch (Exception $e) {
            $this->handleException($e, 'READING_SEARCH_ERROR');
        }
    }
    
    /**
     * GET /api/readings/pending - Listar leituras pendentes
     */
    public function pending(): void
    {
        try {
            $this->requirePermission('readings.read');
            
            $pagination = $this->getPaginationParams();
            
            $result = $this->readingModel->getPending(
                $pagination['page'],
                $pagination['per_page']
            );
            
            $this->logOperation('PENDING_READINGS_VIEW');
            
            $this->paginatedResponse($result, 'Leituras pendentes obtidas com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'PENDING_READINGS_ERROR');
        }
    }
    
    /**
     * GET /api/readings/overdue - Listar leituras vencidas
     */
    public function overdue(): void
    {
        try {
            $this->requirePermission('payments.read');
            
            $pagination = $this->getPaginationParams();
            $daysOverdue = max(0, (int)$this->getParam('days', 0));
            
            $result = $this->readingModel->getOverdue(
                $pagination['page'],
                $pagination['per_page'],
                $daysOverdue
            );
            
            $this->logOperation('OVERDUE_READINGS_VIEW', ['days_overdue' => $daysOverdue]);
            
            $this->paginatedResponse($result, 'Leituras vencidas obtidas com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'OVERDUE_READINGS_ERROR');
        }
    }
    
    /**
     * POST /api/readings/bulk - Criar múltiplas leituras
     */
    public function bulkCreate(): void
    {
        try {
            $this->requirePermission('readings.create');
            $this->requireRole(USER_ROLE_ADMIN); // Apenas admin pode fazer bulk
            
            $data = $this->getRequestData();
            
            if (!isset($data['readings']) || !is_array($data['readings'])) {
                Response::validationError(['readings' => ['Lista de leituras é obrigatória']]);
                return;
            }
            
            if (count($data['readings']) > 100) {
                Response::validationError(['readings' => ['Máximo de 100 leituras por operação']]);
                return;
            }
            
            $results = [];
            $errors = [];
            
            foreach ($data['readings'] as $index => $readingData) {
                try {
                    // Validar cada leitura individualmente
                    $this->validateRequest($readingData, [
                        'client_id' => 'required|uuid',
                        'current_reading' => 'required|numeric|min:0',
                        'reading_date' => 'required|date'
                    ]);
                    
                    $readingData['reader_id'] = $this->getCurrentUserId();
                    $readingId = $this->readingModel->create($readingData);
                    
                    $results[] = [
                        'index' => $index,
                        'reading_id' => $readingId,
                        'status' => 'success'
                    ];
                    
                } catch (Exception $e) {
                    $errors[] = [
                        'index' => $index,
                        'error' => $e->getMessage(),
                        'data' => $readingData
                    ];
                }
            }
            
            $this->logOperation('BULK_READINGS_CREATED', [
                'total_submitted' => count($data['readings']),
                'successful' => count($results),
                'errors' => count($errors)
            ]);
            
            Response::success([
                'successful' => $results,
                'errors' => $errors,
                'summary' => [
                    'total' => count($data['readings']),
                    'successful' => count($results),
                    'failed' => count($errors)
                ]
            ], 'Processamento em lote concluído');
            
        } catch (Exception $e) {
            $this->handleException($e, 'BULK_READINGS_ERROR');
        }
    }
    
    /**
     * PUT /api/readings/{id}/status - Atualizar status da leitura
     */
    public function updateStatus(array $params): void
    {
        try {
            $this->requirePermission('readings.update');
            
            $id = $params['id'] ?? '';
            $this->validateUuid($id, 'ID da leitura');
            
            $reading = $this->readingModel->findById($id);
            $this->ensureResourceExists($reading, 'Leitura');
            
            $this->checkResourceOwnership($reading, 'reader_id');
            
            $data = $this->getRequestData();
            
            $this->validateRequest($data, [
                'status' => 'required|in:pending,calculated,billed'
            ]);
            
            $this->readingModel->updateStatus($id, $data['status'], $this->getCurrentUserId());
            
            $this->logOperation('READING_STATUS_UPDATED', [
                'reading_id' => $id,
                'new_status' => $data['status'],
                'old_status' => $reading['status']
            ]);
            
            Response::success([], 'Status da leitura atualizado com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'READING_STATUS_UPDATE_ERROR', ['reading_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * GET /api/readings/stats - Estatísticas de leituras
     */
    public function stats(): void
    {
        try {
            $this->requirePermission('readings.read');
            
            $period = $this->getParam('period', 'current_month');
            $stats = $this->readingModel->getStats($period);
            
            $this->logOperation('READING_STATS_VIEW', ['period' => $period]);
            
            Response::success($stats, 'Estatísticas obtidas com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'READING_STATS_ERROR');
        }
    }
    
    /**
     * Filtros permitidos para listagem
     */
    protected function getAllowedFilters(): array
    {
        return [
            'client_id', 'reader_id', 'status', 'reference_month',
            'reference_year', 'reading_date', 'due_date'
        ];
    }
    
    /**
     * Campos de ordenação permitidos
     */
    protected function getAllowedSortFields(): array
    {
        return [
            'reading_date', 'current_reading', 'consumption',
            'amount_due', 'due_date', 'status', 'created_at', 'updated_at'
        ];
    }
}