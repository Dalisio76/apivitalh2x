<?php

namespace VitalH2X\Controllers;

use Exception;
use VitalH2X\Models\Payment;
use VitalH2X\Models\Reading;
use VitalH2X\Models\Client;
use VitalH2X\Core\Response;

/**
 * VitalH2X PaymentController - Controlador para pagamentos
 * 
 * Gerencia operações CRUD para pagamentos de contas de água
 */
class PaymentController extends BaseController
{
    private Payment $paymentModel;
    private Reading $readingModel;
    private Client $clientModel;
    
    public function __construct()
    {
        parent::__construct();
        $this->paymentModel = new Payment();
        $this->readingModel = new Reading();
        $this->clientModel = new Client();
    }
    
    /**
     * GET /api/payments - Listar pagamentos
     */
    public function index(): void
    {
        try {
            $this->requirePermission('payments.read');
            
            $pagination = $this->getPaginationParams();
            $filters = $this->getFilters();
            $sort = $this->getSort();
            
            // Filtrar por usuário se não for admin/cashier
            $currentUser = $this->getCurrentUser();
            if (!in_array($currentUser['role'], [USER_ROLE_ADMIN, USER_ROLE_CASHIER])) {
                $filters['processed_by'] = $this->getCurrentUserId();
            }
            
            $result = $this->paymentModel->list(
                $pagination['page'],
                $pagination['per_page'],
                $filters,
                $sort['field'],
                $sort['order']
            );
            
            $this->logOperation('PAYMENT_LIST_VIEW', [
                'filters' => $filters,
                'pagination' => $pagination
            ]);
            
            $this->paginatedResponse($result, 'Pagamentos obtidos com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'PAYMENT_INDEX_ERROR');
        }
    }
    
    /**
     * GET /api/payments/{id} - Obter pagamento específico
     */
    public function show(array $params): void
    {
        try {
            $this->requirePermission('payments.read');
            
            $id = $params['id'] ?? '';
            $this->validateUuid($id, 'ID do pagamento');
            
            $payment = $this->paymentModel->findById($id);
            $this->ensureResourceExists($payment, 'Pagamento');
            
            // Verificar se usuário pode acessar este pagamento
            $this->checkResourceOwnership($payment, 'processed_by');
            
            // Incluir informações adicionais se solicitado
            $includeClient = $this->getParam('include_client', false);
            $includeReading = $this->getParam('include_reading', false);
            
            if ($includeClient && isset($payment['client_id'])) {
                $payment['client'] = $this->clientModel->findById($payment['client_id']);
            }
            
            if ($includeReading && isset($payment['reading_id'])) {
                $payment['reading'] = $this->readingModel->findById($payment['reading_id']);
            }
            
            $this->logOperation('PAYMENT_VIEW', ['payment_id' => $id]);
            
            Response::success($payment, 'Pagamento obtido com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'PAYMENT_SHOW_ERROR', ['payment_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * POST /api/payments - Registrar novo pagamento
     */
    public function store(): void
    {
        try {
            $this->requirePermission('payments.create');
            $this->requireCashierOrAdmin();
            
            $data = $this->getRequestData();
            $data = $this->sanitizeInput($data);
            
            // Validar dados obrigatórios
            $this->requireFields($data, [
                'client_id', 'amount_paid', 'payment_method', 'payment_date'
            ]);
            
            // Validação específica de pagamento
            $this->validateRequest($data, [
                'client_id' => 'required|uuid|exists:clients,id',
                'reading_id' => 'nullable|uuid|exists:readings,id',
                'amount_paid' => 'required|numeric|min:0.01',
                'payment_method' => 'required|in:cash,card,pix,bank_transfer,check',
                'payment_date' => 'required|date|before_or_equal:today',
                'reference_number' => 'nullable|string|max:100',
                'notes' => 'nullable|string|max:500',
                'discount_amount' => 'nullable|numeric|min:0',
                'late_fee' => 'nullable|numeric|min:0',
                'total_amount' => 'nullable|numeric|min:0'
            ]);
            
            // Verificar se cliente existe e está ativo
            $client = $this->clientModel->findById($data['client_id']);
            if (!$client) {
                Response::validationError(['client_id' => ['Cliente não encontrado']]);
                return;
            }
            
            // Verificar leitura se informada
            if (!empty($data['reading_id'])) {
                $reading = $this->readingModel->findById($data['reading_id']);
                if (!$reading) {
                    Response::validationError(['reading_id' => ['Leitura não encontrada']]);
                    return;
                }
                
                if ($reading['client_id'] !== $data['client_id']) {
                    Response::validationError(['reading_id' => ['Leitura não pertence ao cliente informado']]);
                    return;
                }
                
                // Usar valor da leitura como referência se total_amount não informado
                if (!isset($data['total_amount'])) {
                    $data['total_amount'] = $reading['amount_due'];
                }
            }
            
            // Calcular total se não informado
            if (!isset($data['total_amount'])) {
                $data['total_amount'] = $data['amount_paid'] + ($data['discount_amount'] ?? 0);
            }
            
            // Validar valores
            $totalExpected = $data['total_amount'] - ($data['discount_amount'] ?? 0) + ($data['late_fee'] ?? 0);
            if (abs($data['amount_paid'] - $totalExpected) > 0.01) { // Tolerância para arredondamento
                Response::validationError([
                    'amount_paid' => ['Valor pago não confere com o total calculado']
                ]);
                return;
            }
            
            // Verificar se é pagamento duplicado
            if ($this->paymentModel->isDuplicate($data['client_id'], $data['payment_date'], $data['amount_paid'])) {
                Response::validationError([
                    'payment' => ['Possível pagamento duplicado detectado']
                ]);
                return;
            }
            
            // Adicionar dados do sistema
            $data['processed_by'] = $this->getCurrentUserId();
            $data['status'] = PAYMENT_STATUS_CONFIRMED;
            
            // Gerar número de referência se não informado
            if (empty($data['reference_number'])) {
                $data['reference_number'] = $this->paymentModel->generateReference();
            }
            
            $paymentId = $this->paymentModel->create($data);
            
            // Atualizar status da leitura se aplicável
            if (!empty($data['reading_id'])) {
                $this->readingModel->updateStatus($data['reading_id'], READING_STATUS_PAID, $this->getCurrentUserId());
            }
            
            $payment = $this->paymentModel->findById($paymentId);
            
            $this->logOperation('PAYMENT_REGISTERED', [
                'payment_id' => $paymentId,
                'client_id' => $data['client_id'],
                'reading_id' => $data['reading_id'] ?? null,
                'amount_paid' => $data['amount_paid'],
                'payment_method' => $data['payment_method']
            ]);
            
            $this->createdResponse($payment, 'Pagamento registrado com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'PAYMENT_CREATE_ERROR');
        }
    }
    
    /**
     * PUT /api/payments/{id} - Atualizar pagamento
     */
    public function update(array $params): void
    {
        try {
            $this->requirePermission('payments.update');
            $this->requireCashierOrAdmin();
            
            $id = $params['id'] ?? '';
            $this->validateUuid($id, 'ID do pagamento');
            
            $payment = $this->paymentModel->findById($id);
            $this->ensureResourceExists($payment, 'Pagamento');
            
            // Verificar propriedade
            $this->checkResourceOwnership($payment, 'processed_by');
            
            // Verificar se pagamento pode ser editado
            if ($payment['status'] === PAYMENT_STATUS_CANCELLED) {
                Response::validationError([
                    'payment' => ['Pagamento cancelado não pode ser editado']
                ]);
                return;
            }
            
            $data = $this->getRequestData();
            $data = $this->sanitizeInput($data);
            
            // Validação para atualização
            $rules = [
                'amount_paid' => 'numeric|min:0.01',
                'payment_method' => 'in:cash,card,pix,bank_transfer,check',
                'payment_date' => 'date|before_or_equal:today',
                'reference_number' => 'nullable|string|max:100',
                'notes' => 'nullable|string|max:500',
                'discount_amount' => 'nullable|numeric|min:0',
                'late_fee' => 'nullable|numeric|min:0',
                'total_amount' => 'nullable|numeric|min:0',
                'status' => 'in:pending,confirmed,cancelled'
            ];
            
            $this->validateRequest($data, $rules);
            
            // Atualizar campos de sistema
            $data['updated_by'] = $this->getCurrentUserId();
            $data['updated_at'] = date('Y-m-d H:i:s');
            
            $this->paymentModel->update($id, $data);
            $updatedPayment = $this->paymentModel->findById($id);
            
            $this->logOperation('PAYMENT_UPDATED', [
                'payment_id' => $id,
                'updated_fields' => array_keys($data)
            ]);
            
            $this->updatedResponse($updatedPayment, 'Pagamento atualizado com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'PAYMENT_UPDATE_ERROR', ['payment_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * DELETE /api/payments/{id} - Cancelar pagamento
     */
    public function destroy(array $params): void
    {
        try {
            $this->requirePermission('payments.delete');
            $this->requireAdmin(); // Apenas admin pode cancelar pagamentos
            
            $id = $params['id'] ?? '';
            $this->validateUuid($id, 'ID do pagamento');
            
            $payment = $this->paymentModel->findById($id);
            $this->ensureResourceExists($payment, 'Pagamento');
            
            // Verificar se pagamento pode ser cancelado
            if ($payment['status'] === PAYMENT_STATUS_CANCELLED) {
                Response::validationError([
                    'payment' => ['Pagamento já está cancelado']
                ]);
                return;
            }
            
            // Cancelar pagamento (soft delete)
            $this->paymentModel->cancel($id, $this->getCurrentUserId());
            
            // Reverter status da leitura se aplicável
            if (!empty($payment['reading_id'])) {
                $this->readingModel->updateStatus($payment['reading_id'], READING_STATUS_PENDING, $this->getCurrentUserId());
            }
            
            $this->logOperation('PAYMENT_CANCELLED', [
                'payment_id' => $id,
                'client_id' => $payment['client_id'],
                'amount_paid' => $payment['amount_paid']
            ]);
            
            $this->deletedResponse('Pagamento cancelado com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'PAYMENT_CANCEL_ERROR', ['payment_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * GET /api/payments/search - Buscar pagamentos
     */
    public function search(): void
    {
        try {
            $this->requirePermission('payments.read');
            
            $this->handleSearch(function($query, $page, $perPage) {
                return $this->paymentModel->search($query, $page, $perPage);
            });
            
        } catch (Exception $e) {
            $this->handleException($e, 'PAYMENT_SEARCH_ERROR');
        }
    }
    
    /**
     * GET /api/payments/pending - Listar pagamentos pendentes
     */
    public function pending(): void
    {
        try {
            $this->requirePermission('payments.read');
            
            $pagination = $this->getPaginationParams();
            
            $result = $this->paymentModel->getPending(
                $pagination['page'],
                $pagination['per_page']
            );
            
            $this->logOperation('PENDING_PAYMENTS_VIEW');
            
            $this->paginatedResponse($result, 'Pagamentos pendentes obtidos com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'PENDING_PAYMENTS_ERROR');
        }
    }
    
    /**
     * GET /api/payments/daily - Relatório de pagamentos diários
     */
    public function daily(): void
    {
        try {
            $this->requirePermission('payments.read');
            
            $date = $this->getParam('date', date('Y-m-d'));
            
            if (!$this->validateDate($date)) {
                Response::validationError(['date' => ['Data inválida']]);
                return;
            }
            
            $result = $this->paymentModel->getDailyReport($date);
            
            $this->logOperation('DAILY_PAYMENTS_REPORT', ['date' => $date]);
            
            Response::success($result, 'Relatório diário obtido com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'DAILY_PAYMENTS_ERROR');
        }
    }
    
    /**
     * GET /api/payments/monthly - Relatório de pagamentos mensais
     */
    public function monthly(): void
    {
        try {
            $this->requirePermission('payments.read');
            
            $month = max(1, min(12, (int)$this->getParam('month', date('m'))));
            $year = max(2020, min(date('Y'), (int)$this->getParam('year', date('Y'))));
            
            $result = $this->paymentModel->getMonthlyReport($month, $year);
            
            $this->logOperation('MONTHLY_PAYMENTS_REPORT', [
                'month' => $month,
                'year' => $year
            ]);
            
            Response::success($result, 'Relatório mensal obtido com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'MONTHLY_PAYMENTS_ERROR');
        }
    }
    
    /**
     * POST /api/payments/{id}/confirm - Confirmar pagamento
     */
    public function confirm(array $params): void
    {
        try {
            $this->requirePermission('payments.update');
            $this->requireCashierOrAdmin();
            
            $id = $params['id'] ?? '';
            $this->validateUuid($id, 'ID do pagamento');
            
            $payment = $this->paymentModel->findById($id);
            $this->ensureResourceExists($payment, 'Pagamento');
            
            if ($payment['status'] === PAYMENT_STATUS_CONFIRMED) {
                Response::validationError(['payment' => ['Pagamento já confirmado']]);
                return;
            }
            
            if ($payment['status'] === PAYMENT_STATUS_CANCELLED) {
                Response::validationError(['payment' => ['Pagamento cancelado não pode ser confirmado']]);
                return;
            }
            
            $this->paymentModel->confirm($id, $this->getCurrentUserId());
            
            $this->logOperation('PAYMENT_CONFIRMED', ['payment_id' => $id]);
            
            Response::success([], 'Pagamento confirmado com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'PAYMENT_CONFIRM_ERROR', ['payment_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * POST /api/payments/bulk - Processar múltiplos pagamentos
     */
    public function bulkProcess(): void
    {
        try {
            $this->requirePermission('payments.create');
            $this->requireCashierOrAdmin();
            
            $data = $this->getRequestData();
            
            if (!isset($data['payments']) || !is_array($data['payments'])) {
                Response::validationError(['payments' => ['Lista de pagamentos é obrigatória']]);
                return;
            }
            
            if (count($data['payments']) > 50) {
                Response::validationError(['payments' => ['Máximo de 50 pagamentos por operação']]);
                return;
            }
            
            $results = [];
            $errors = [];
            
            foreach ($data['payments'] as $index => $paymentData) {
                try {
                    // Validar cada pagamento individualmente
                    $this->validateRequest($paymentData, [
                        'client_id' => 'required|uuid',
                        'amount_paid' => 'required|numeric|min:0.01',
                        'payment_method' => 'required|in:cash,card,pix,bank_transfer,check',
                        'payment_date' => 'required|date'
                    ]);
                    
                    $paymentData['processed_by'] = $this->getCurrentUserId();
                    $paymentId = $this->paymentModel->create($paymentData);
                    
                    $results[] = [
                        'index' => $index,
                        'payment_id' => $paymentId,
                        'status' => 'success'
                    ];
                    
                } catch (Exception $e) {
                    $errors[] = [
                        'index' => $index,
                        'error' => $e->getMessage(),
                        'data' => $paymentData
                    ];
                }
            }
            
            $this->logOperation('BULK_PAYMENTS_PROCESSED', [
                'total_submitted' => count($data['payments']),
                'successful' => count($results),
                'errors' => count($errors)
            ]);
            
            Response::success([
                'successful' => $results,
                'errors' => $errors,
                'summary' => [
                    'total' => count($data['payments']),
                    'successful' => count($results),
                    'failed' => count($errors)
                ]
            ], 'Processamento em lote concluído');
            
        } catch (Exception $e) {
            $this->handleException($e, 'BULK_PAYMENTS_ERROR');
        }
    }
    
    /**
     * GET /api/payments/stats - Estatísticas de pagamentos
     */
    public function stats(): void
    {
        try {
            $this->requirePermission('payments.read');
            
            $period = $this->getParam('period', 'current_month');
            $stats = $this->paymentModel->getStats($period);
            
            $this->logOperation('PAYMENT_STATS_VIEW', ['period' => $period]);
            
            Response::success($stats, 'Estatísticas obtidas com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'PAYMENT_STATS_ERROR');
        }
    }
    
    /**
     * GET /api/payments/receipt/{id} - Gerar recibo de pagamento
     */
    public function receipt(array $params): void
    {
        try {
            $this->requirePermission('payments.read');
            
            $id = $params['id'] ?? '';
            $this->validateUuid($id, 'ID do pagamento');
            
            $payment = $this->paymentModel->findById($id);
            $this->ensureResourceExists($payment, 'Pagamento');
            
            $this->checkResourceOwnership($payment, 'processed_by');
            
            // Obter dados completos para o recibo
            $receiptData = $this->paymentModel->getReceiptData($id);
            
            $this->logOperation('PAYMENT_RECEIPT_GENERATED', ['payment_id' => $id]);
            
            Response::success($receiptData, 'Dados do recibo obtidos com sucesso');
            
        } catch (Exception $e) {
            $this->handleException($e, 'PAYMENT_RECEIPT_ERROR', ['payment_id' => $params['id'] ?? null]);
        }
    }
    
    /**
     * Validar formato de data
     */
    private function validateDate(string $date): bool
    {
        $d = \DateTime::createFromFormat('Y-m-d', $date);
        return $d && $d->format('Y-m-d') === $date;
    }
    
    /**
     * Filtros permitidos para listagem
     */
    protected function getAllowedFilters(): array
    {
        return [
            'client_id', 'reading_id', 'processed_by', 'status',
            'payment_method', 'payment_date', 'reference_number'
        ];
    }
    
    /**
     * Campos de ordenação permitidos
     */
    protected function getAllowedSortFields(): array
    {
        return [
            'payment_date', 'amount_paid', 'payment_method',
            'status', 'reference_number', 'created_at', 'updated_at'
        ];
    }
}