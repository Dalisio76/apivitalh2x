<?php

namespace VitalH2X\Controllers;

use Exception;
use VitalH2X\Models\Client;
use VitalH2X\Core\Response;

/**
 * VitalH2X ClientController - Controlador para clientes
 * 
 * Gerencia operações CRUD para clientes de água
 */
class ClientController extends BaseController
{
    private Client $clientModel;
    
    public function __construct()
    {
        parent::__construct();
        $this->clientModel = new Client();
    }
    
    /**
     * GET /api/clients - Listar clientes
     */
    public function index(): void
    {
        try {
            $this->requirePermission('clients.read');
            
            $pagination = $this->getPaginationParams();
            $filters = $this->getFilters();
            $sort = $this->getSort();
            
            $result = $this->clientModel->list(
                $pagination['page'],
                $pagination['per_page'],
                $filters,
                $sort['field'],
                $sort['order']
            );
            
            $this->logOperation('CLIENT_LIST_VIEW', [
                'filters' => $filters,
                'pagination' => $pagination
            ]);
            
            $this->paginatedResponse($result, 'Clientes obtidos com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'CLIENT_INDEX_ERROR');
        }
    }
    
    /**
     * GET /api/clients/{id} - Obter cliente específico
     */
    public function show(array $params): void
    {
        try {
            $this->requirePermission('clients.read');
            
            $id = $params['id'] ?? '';
            $this->validateUuid($id, 'ID do cliente');
            
            $client = $this->clientModel->findById($id);
            $this->ensureResourceExists($client, 'Cliente');
            
            // Verificar se usuário pode acessar este cliente
            $this->checkResourceOwnership($client, 'created_by');
            
            // Incluir informações adicionais se solicitado
            $includeStats = $this->getParam('include_stats', false);
            $includeLastReading = $this->getParam('include_last_reading', false);
            
            if ($includeStats) {
                $client['stats'] = $this->clientModel->getClientStats($id);
            }
            
            if ($includeLastReading) {
                $client['last_reading'] = $this->clientModel->getLastReading($id);
            }
            
            $this->logOperation('CLIENT_VIEW', ['client_id' => $id]);
            
            Response::success($client, 'Cliente obtido com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'CLIENT_SHOW_ERROR', ['client_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * POST /api/clients - Criar novo cliente
     */
    public function store(): void
    {
        try {
            $this->requirePermission('clients.create');
            
            $data = $this->getRequestData();
            $data = $this->sanitizeInput($data);
            
            // Validar dados obrigatórios
            $this->requireFields($data, [
                'name', 'address', 'meter_number'
            ]);
            
            // Validação específica de cliente
            $this->validateRequest($data, [
                'name' => 'required|string|min:2|max:100',
                'address' => 'required|string|max:255',
                'meter_number' => 'required|string|unique:clients,meter_number',
                'phone' => 'nullable|string|max:20',
                'email' => 'nullable|email|max:100',
                'document_number' => 'nullable|string|max:20',
                'reference' => 'nullable|string|max:50',
                'neighborhood' => 'nullable|string|max:100',
                'city' => 'required|string|max:100',
                'state' => 'required|string|size:2',
                'zip_code' => 'nullable|string|max:10',
                'connection_date' => 'nullable|date',
                'rate_type' => 'required|in:residential,commercial,industrial',
                'active' => 'boolean',
                'notes' => 'nullable|string|max:500'
            ]);
            
            // Adicionar dados do sistema
            $data['created_by'] = $this->getCurrentUserId();
            $data['status'] = CLIENT_STATUS_ACTIVE;
            
            // Gerar referência se não fornecida
            if (empty($data['reference'])) {
                $data['reference'] = $this->clientModel->generateReference();
            }
            
            $clientId = $this->clientModel->create($data);
            $client = $this->clientModel->findById($clientId);
            
            $this->logOperation('CLIENT_CREATED', [
                'client_id' => $clientId,
                'reference' => $data['reference'],
                'meter_number' => $data['meter_number']
            ]);
            
            $this->createdResponse($client, 'Cliente criado com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'CLIENT_CREATE_ERROR');
        }
    }
    
    /**
     * PUT /api/clients/{id} - Atualizar cliente
     */
    public function update(array $params): void
    {
        try {
            $this->requirePermission('clients.update');
            
            $id = $params['id'] ?? '';
            $this->validateUuid($id, 'ID do cliente');
            
            $client = $this->clientModel->findById($id);
            $this->ensureResourceExists($client, 'Cliente');
            
            // Verificar propriedade
            $this->checkResourceOwnership($client, 'created_by');
            
            $data = $this->getRequestData();
            $data = $this->sanitizeInput($data);
            
            // Validação para atualização
            $rules = [
                'name' => 'string|min:2|max:100',
                'address' => 'string|max:255',
                'meter_number' => 'string|unique:clients,meter_number,' . $id,
                'phone' => 'nullable|string|max:20',
                'email' => 'nullable|email|max:100',
                'document_number' => 'nullable|string|max:20',
                'reference' => 'nullable|string|max:50',
                'neighborhood' => 'nullable|string|max:100',
                'city' => 'string|max:100',
                'state' => 'string|size:2',
                'zip_code' => 'nullable|string|max:10',
                'connection_date' => 'nullable|date',
                'rate_type' => 'in:residential,commercial,industrial',
                'active' => 'boolean',
                'notes' => 'nullable|string|max:500'
            ];
            
            $this->validateRequest($data, $rules);
            
            // Atualizar campos de sistema
            $data['updated_by'] = $this->getCurrentUserId();
            $data['updated_at'] = date('Y-m-d H:i:s');
            
            $this->clientModel->update($id, $data);
            $updatedClient = $this->clientModel->findById($id);
            
            $this->logOperation('CLIENT_UPDATED', [
                'client_id' => $id,
                'updated_fields' => array_keys($data)
            ]);
            
            $this->updatedResponse($updatedClient, 'Cliente atualizado com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'CLIENT_UPDATE_ERROR', ['client_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * DELETE /api/clients/{id} - Remover cliente
     */
    public function destroy(array $params): void
    {
        try {
            $this->requirePermission('clients.delete');
            
            $id = $params['id'] ?? '';
            $this->validateUuid($id, 'ID do cliente');
            
            $client = $this->clientModel->findById($id);
            $this->ensureResourceExists($client, 'Cliente');
            
            // Verificar propriedade
            $this->checkResourceOwnership($client, 'created_by');
            
            // Verificar se cliente pode ser removido
            if ($this->clientModel->hasReadings($id)) {
                Response::validationError([
                    'client' => ['Cliente possui leituras registradas e não pode ser removido']
                ]);
                return;
            }
            
            if ($this->clientModel->hasPayments($id)) {
                Response::validationError([
                    'client' => ['Cliente possui pagamentos registrados e não pode ser removido']
                ]);
                return;
            }
            
            // Soft delete ou hard delete baseado na configuração
            if (SOFT_DELETE_ENABLED) {
                $this->clientModel->softDelete($id, $this->getCurrentUserId());
            } else {
                $this->clientModel->delete($id);
            }
            
            $this->logOperation('CLIENT_DELETED', [
                'client_id' => $id,
                'reference' => $client['reference'],
                'soft_delete' => SOFT_DELETE_ENABLED
            ]);
            
            $this->deletedResponse('Cliente removido com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'CLIENT_DELETE_ERROR', ['client_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * GET /api/clients/search - Buscar clientes
     */
    public function search(): void
    {
        try {
            $this->requirePermission('clients.read');
            
            $this->handleSearch(function($query, $page, $perPage) {
                return $this->clientModel->search($query, $page, $perPage);
            });
            
        } catch (Exception $e) {
            $this->handleException($e, 'CLIENT_SEARCH_ERROR');
        }
    }
    
    /**
     * GET /api/clients/{id}/readings - Obter leituras do cliente
     */
    public function readings(array $params): void
    {
        try {
            $this->requirePermission('readings.read');
            
            $clientId = $params['id'] ?? '';
            $this->validateUuid($clientId, 'ID do cliente');
            
            $client = $this->clientModel->findById($clientId);
            $this->ensureResourceExists($client, 'Cliente');
            
            $this->checkResourceOwnership($client, 'created_by');
            
            $pagination = $this->getPaginationParams();
            $result = $this->clientModel->getReadings(
                $clientId,
                $pagination['page'],
                $pagination['per_page']
            );
            
            $this->logOperation('CLIENT_READINGS_VIEW', ['client_id' => $clientId]);
            
            $this->paginatedResponse($result, 'Leituras do cliente obtidas com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'CLIENT_READINGS_ERROR', ['client_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * GET /api/clients/{id}/payments - Obter pagamentos do cliente
     */
    public function payments(array $params): void
    {
        try {
            $this->requirePermission('payments.read');
            
            $clientId = $params['id'] ?? '';
            $this->validateUuid($clientId, 'ID do cliente');
            
            $client = $this->clientModel->findById($clientId);
            $this->ensureResourceExists($client, 'Cliente');
            
            $this->checkResourceOwnership($client, 'created_by');
            
            $pagination = $this->getPaginationParams();
            $result = $this->clientModel->getPayments(
                $clientId,
                $pagination['page'],
                $pagination['per_page']
            );
            
            $this->logOperation('CLIENT_PAYMENTS_VIEW', ['client_id' => $clientId]);
            
            $this->paginatedResponse($result, 'Pagamentos do cliente obtidos com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'CLIENT_PAYMENTS_ERROR', ['client_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * GET /api/clients/{id}/debt - Obter dívida atual do cliente
     */
    public function debt(array $params): void
    {
        try {
            $this->requirePermission('payments.read');
            
            $clientId = $params['id'] ?? '';
            $this->validateUuid($clientId, 'ID do cliente');
            
            $client = $this->clientModel->findById($clientId);
            $this->ensureResourceExists($client, 'Cliente');
            
            $this->checkResourceOwnership($client, 'created_by');
            
            $debt = $this->clientModel->calculateDebt($clientId);
            
            $this->logOperation('CLIENT_DEBT_CHECK', ['client_id' => $clientId]);
            
            Response::success($debt, 'Dívida do cliente calculada com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'CLIENT_DEBT_ERROR', ['client_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * POST /api/clients/{id}/activate - Ativar cliente
     */
    public function activate(array $params): void
    {
        try {
            $this->requirePermission('clients.update');
            
            $clientId = $params['id'] ?? '';
            $this->validateUuid($clientId, 'ID do cliente');
            
            $client = $this->clientModel->findById($clientId);
            $this->ensureResourceExists($client, 'Cliente');
            
            $this->checkResourceOwnership($client, 'created_by');
            
            if ($client['active']) {
                Response::validationError(['client' => ['Cliente já está ativo']]);
                return;
            }
            
            $this->clientModel->updateStatus($clientId, CLIENT_STATUS_ACTIVE, $this->getCurrentUserId());
            
            $this->logOperation('CLIENT_ACTIVATED', ['client_id' => $clientId]);
            
            Response::success([], 'Cliente ativado com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'CLIENT_ACTIVATE_ERROR', ['client_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * POST /api/clients/{id}/deactivate - Desativar cliente
     */
    public function deactivate(array $params): void
    {
        try {
            $this->requirePermission('clients.update');
            
            $clientId = $params['id'] ?? '';
            $this->validateUuid($clientId, 'ID do cliente');
            
            $client = $this->clientModel->findById($clientId);
            $this->ensureResourceExists($client, 'Cliente');
            
            $this->checkResourceOwnership($client, 'created_by');
            
            if (!$client['active']) {
                Response::validationError(['client' => ['Cliente já está inativo']]);
                return;
            }
            
            $this->clientModel->updateStatus($clientId, CLIENT_STATUS_INACTIVE, $this->getCurrentUserId());
            
            $this->logOperation('CLIENT_DEACTIVATED', ['client_id' => $clientId]);
            
            Response::success([], 'Cliente desativado com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'CLIENT_DEACTIVATE_ERROR', ['client_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * Filtros permitidos para listagem
     */
    protected function getAllowedFilters(): array
    {
        return [
            'name', 'meter_number', 'reference', 'neighborhood',
            'city', 'state', 'rate_type', 'active', 'created_by'
        ];
    }
    
    /**
     * Campos de ordenação permitidos
     */
    protected function getAllowedSortFields(): array
    {
        return [
            'name', 'reference', 'meter_number', 'city',
            'rate_type', 'connection_date', 'created_at', 'updated_at'
        ];
    }
}