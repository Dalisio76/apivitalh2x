<?php

namespace VitalH2X\Controllers;

use Exception;
use VitalH2X\Core\Response;
use VitalH2X\Core\Validator;
use VitalH2X\Utils\Logger;
use VitalH2X\Utils\JWT;
use VitalH2X\Middleware\AuthMiddleware;

/**
 * VitalH2X BaseController - Controlador base com métodos comuns
 * 
 * Classe base para todos os controladores com funcionalidades
 * compartilhadas como validação, paginação e tratamento de erros
 */
abstract class BaseController
{
    protected Logger $logger;
    protected JWT $jwt;
    
    public function __construct()
    {
        $this->logger = Logger::getInstance();
        $this->jwt = new JWT();
    }
    
    /**
     * Obter dados da requisição JSON
     */
    protected function getRequestData(): array
    {
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            Response::validationError(['json' => ['Formato JSON inválido: ' . json_last_error_msg()]]);
            exit;
        }
        
        return $data ?: [];
    }
    
    /**
     * Obter parâmetros da query string
     */
    protected function getQueryParams(): array
    {
        return $_GET;
    }
    
    /**
     * Obter parâmetro específico da URL
     */
    protected function getParam(string $key, $default = null)
    {
        return $_GET[$key] ?? $default;
    }
    
    /**
     * Obter parâmetros de paginação
     */
    protected function getPaginationParams(): array
    {
        $page = max(1, (int) $this->getParam('page', 1));
        $perPage = max(
            MIN_PAGE_SIZE, 
            min(MAX_PAGE_SIZE, (int) $this->getParam('per_page', DEFAULT_PAGE_SIZE))
        );
        
        return ['page' => $page, 'per_page' => $perPage];
    }
    
    /**
     * Validar dados da requisição
     */
    protected function validateRequest(array $data, array $rules, array $messages = []): array
    {
        $validator = Validator::make($data, $rules, $messages);
        
        if (!$validator->validate()) {
            Response::validationError($validator->getErrors());
            exit;
        }
        
        return $validator->getErrors();
    }
    
    /**
     * Obter usuário atual autenticado
     */
    protected function getCurrentUser(): ?array
    {
        return AuthMiddleware::getCurrentUser();
    }
    
    /**
     * Obter ID do usuário atual
     */
    protected function getCurrentUserId(): ?string
    {
        $user = $this->getCurrentUser();
        return $user['id'] ?? null;
    }
    
    /**
     * Verificar se usuário tem permissão específica
     */
    protected function requirePermission(string $permission): void
    {
        if (!AuthMiddleware::hasPermission($permission)) {
            $this->logger->security('PERMISSION_DENIED', [
                'user_id' => $this->getCurrentUserId(),
                'permission' => $permission,
                'endpoint' => $_SERVER['REQUEST_URI'] ?? '',
                'severity' => 'high'
            ]);
            
            Response::forbidden('Permissão insuficiente para esta operação');
            exit;
        }
    }
    
    /**
     * Verificar se usuário tem role específico
     */
    protected function requireRole(string $role): void
    {
        if (!AuthMiddleware::hasRole($role)) {
            $this->logger->security('ROLE_ACCESS_DENIED', [
                'user_id' => $this->getCurrentUserId(),
                'required_role' => $role,
                'user_role' => $this->getCurrentUser()['role'] ?? null,
                'severity' => 'high'
            ]);
            
            Response::forbidden('Acesso negado para seu nível de usuário');
            exit;
        }
    }
    
    /**
     * Tratar exceções de forma padronizada
     */
    protected function handleException(Exception $e, string $context, array $additionalData = []): void
    {
        $this->logger->error($context, array_merge([
            'message' => $e->getMessage(),
            'code' => $e->getCode(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'user_id' => $this->getCurrentUserId()
        ], $additionalData));
        
        $code = $e->getCode();
        $message = $e->getMessage();
        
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
            case 409:
                Response::error('CONFLICT', $message, null, 409);
                break;
            case 422:
                Response::validationError(['general' => [$message]]);
                break;
            default:
                Response::serverError('Erro interno do servidor', DEBUG_MODE ? $message : null);
                break;
        }
    }
    
    /**
     * Resposta de sucesso com paginação
     */
    protected function paginatedResponse(array $result, string $message = 'Dados obtidos com sucesso'): void
    {
        if (!isset($result['data']) || !isset($result['pagination'])) {
            Response::serverError('Formato de dados paginados inválido');
            return;
        }
        
        Response::paginated(
            $result['data'],
            $result['pagination']['total'],
            $result['pagination']['page'],
            $result['pagination']['per_page'],
            $message
        );
    }
    
    /**
     * Log de operação realizada
     */
    protected function logOperation(string $operation, array $data = []): void
    {
        $this->logger->audit($operation, array_merge([
            'user_id' => $this->getCurrentUserId(),
            'endpoint' => $_SERVER['REQUEST_URI'] ?? '',
            'method' => $_SERVER['REQUEST_METHOD'] ?? '',
            'timestamp' => date('Y-m-d H:i:s')
        ], $data));
    }
    
    /**
     * Validar UUID
     */
    protected function validateUuid(string $uuid, string $fieldName = 'ID'): void
    {
        if (!\VitalH2X\Utils\Helpers::isValidUuid($uuid)) {
            Response::validationError([$fieldName => ["{$fieldName} deve ser um UUID válido"]]);
            exit;
        }
    }
    
    /**
     * Verificar se recurso existe
     */
    protected function ensureResourceExists($resource, string $resourceType = 'Recurso'): void
    {
        if (!$resource) {
            Response::notFound("{$resourceType} não encontrado");
            exit;
        }
    }
    
    /**
     * Sanitizar dados de entrada
     */
    protected function sanitizeInput(array $data): array
    {
        $validator = new Validator($data);
        return $validator->sanitize($data);
    }
    
    /**
     * Verificar propriedade do recurso (se usuário pode acessar)
     */
    protected function checkResourceOwnership(array $resource, string $ownerField = 'user_id'): void
    {
        $currentUserId = $this->getCurrentUserId();
        $currentUser = $this->getCurrentUser();
        
        // Admin pode acessar qualquer recurso
        if ($currentUser['role'] === USER_ROLE_ADMIN) {
            return;
        }
        
        // Verificar se usuário é dono do recurso
        if (isset($resource[$ownerField]) && $resource[$ownerField] !== $currentUserId) {
            Response::forbidden('Acesso negado a este recurso');
            exit;
        }
    }
    
    /**
     * Obter filtros da query string
     */
    protected function getFilters(): array
    {
        $filters = [];
        $allowedFilters = $this->getAllowedFilters();
        
        foreach ($allowedFilters as $filter) {
            $value = $this->getParam($filter);
            if ($value !== null && $value !== '') {
                $filters[$filter] = $value;
            }
        }
        
        return $filters;
    }
    
    /**
     * Definir filtros permitidos (deve ser sobrescrito nos controladores filhos)
     */
    protected function getAllowedFilters(): array
    {
        return [];
    }
    
    /**
     * Obter ordenação da query string
     */
    protected function getSort(): array
    {
        $sortParam = $this->getParam('sort', 'created_at');
        $orderParam = strtolower($this->getParam('order', 'desc'));
        
        // Validar ordem
        if (!in_array($orderParam, ['asc', 'desc'])) {
            $orderParam = 'desc';
        }
        
        // Validar campo de ordenação (deve ser validado no controlador específico)
        $allowedSortFields = $this->getAllowedSortFields();
        if (!in_array($sortParam, $allowedSortFields)) {
            $sortParam = 'created_at';
        }
        
        return ['field' => $sortParam, 'order' => $orderParam];
    }
    
    /**
     * Definir campos de ordenação permitidos (deve ser sobrescrito)
     */
    protected function getAllowedSortFields(): array
    {
        return ['created_at', 'updated_at'];
    }
    
    /**
     * Resposta de recurso criado
     */
    protected function createdResponse(array $data, string $message = 'Recurso criado com sucesso'): void
    {
        Response::created($data, $message);
    }
    
    /**
     * Resposta de recurso atualizado
     */
    protected function updatedResponse(array $data, string $message = 'Recurso atualizado com sucesso'): void
    {
        Response::success($data, $message);
    }
    
    /**
     * Resposta de recurso removido
     */
    protected function deletedResponse(string $message = 'Recurso removido com sucesso'): void
    {
        Response::success([], $message);
    }
    
    /**
     * Processar busca/pesquisa
     */
    protected function handleSearch(callable $searchCallback): void
    {
        $query = trim($this->getParam('q', ''));
        
        if (empty($query)) {
            Response::validationError(['q' => ['Termo de busca é obrigatório']]);
            exit;
        }
        
        if (strlen($query) < 2) {
            Response::validationError(['q' => ['Termo de busca deve ter pelo menos 2 caracteres']]);
            exit;
        }
        
        try {
            $pagination = $this->getPaginationParams();
            $result = $searchCallback($query, $pagination['page'], $pagination['per_page']);
            
            $this->paginatedResponse($result, 'Resultados da busca obtidos com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'SEARCH_ERROR', ['query' => $query]);
        }
    }
    
    /**
     * Validar dados obrigatórios
     */
    protected function requireFields(array $data, array $requiredFields): void
    {
        $missing = [];
        
        foreach ($requiredFields as $field) {
            if (!isset($data[$field]) || $data[$field] === '' || $data[$field] === null) {
                $missing[$field] = ["Campo {$field} é obrigatório"];
            }
        }
        
        if (!empty($missing)) {
            Response::validationError($missing);
            exit;
        }
    }
    
    /**
     * Métodos HTTP padrão para implementar nos controladores filhos
     */
    
    /**
     * GET / - Listar recursos
     */
    abstract public function index(): void;
    
    /**
     * GET /{id} - Obter recurso específico
     */
    abstract public function show(array $params): void;
    
    /**
     * POST / - Criar novo recurso
     */
    abstract public function store(): void;
    
    /**
     * PUT /{id} - Atualizar recurso
     */
    abstract public function update(array $params): void;
    
    /**
     * DELETE /{id} - Remover recurso
     */
    abstract public function destroy(array $params): void;
}