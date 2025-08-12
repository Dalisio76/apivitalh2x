<?php

namespace VitalH2X\Services;

use Exception;
use VitalH2X\Models\Payment;
use VitalH2X\Models\Reading;
use VitalH2X\Models\Client;
use VitalH2X\Utils\Logger;
use VitalH2X\Utils\Helpers;

/**
 * VitalH2X PaymentService - Lógica de negócio para pagamentos
 * 
 * Centraliza processamento de pagamentos, validações financeiras e relatórios
 */
class PaymentService
{
    private Payment $paymentModel;
    private Reading $readingModel;
    private Client $clientModel;
    private Logger $logger;
    
    // Configurações de multa e desconto
    private array $feeSettings = [
        'late_fee_rate' => 0.02,        // 2% ao mês
        'late_fee_min' => 1.00,         // Mínimo R$ 1,00
        'late_fee_max' => 50.00,        // Máximo R$ 50,00
        'discount_punctual' => 0.05,    // 5% desconto pontualidade
        'discount_max_days' => 5        // Até 5 dias antes do vencimento
    ];
    
    public function __construct()
    {
        $this->paymentModel = new Payment();
        $this->readingModel = new Reading();
        $this->clientModel = new Client();
        $this->logger = Logger::getInstance();
    }
    
    /**
     * Processar pagamento com todas as validações
     */
    public function processPayment(array $data, string $processedBy): array
    {
        try {
            // Validar regras de negócio
            $this->validatePaymentBusinessRules($data);
            
            // Obter cliente
            $client = $this->clientModel->findById($data['client_id']);
            if (!$client) {
                throw new Exception('Cliente não encontrado', 404);
            }
            
            // Obter leitura se informada
            $reading = null;
            if (!empty($data['reading_id'])) {
                $reading = $this->readingModel->findById($data['reading_id']);
                if (!$reading) {
                    throw new Exception('Leitura não encontrada', 404);
                }
                
                if ($reading['client_id'] !== $data['client_id']) {
                    throw new Exception('Leitura não pertence ao cliente informado', 422);
                }
            }
            
            // Calcular valores automáticos
            $calculatedData = $this->calculatePaymentAmounts($data, $reading, $client);
            
            // Validar valores
            $this->validatePaymentAmounts($calculatedData);
            
            // Verificar duplicação
            $this->checkDuplicatePayment($data['client_id'], $data['payment_date'], $calculatedData['amount_paid']);
            
            // Merge dados calculados
            $data = array_merge($data, $calculatedData);
            $data['processed_by'] = $processedBy;
            $data['status'] = PAYMENT_STATUS_CONFIRMED;
            
            // Gerar referência se não fornecida
            if (empty($data['reference_number'])) {
                $data['reference_number'] = $this->generatePaymentReference($client);
            }
            
            // Criar pagamento
            $paymentId = $this->paymentModel->create($data);
            
            // Atualizar status da leitura
            if ($reading) {
                $this->updateReadingStatusAfterPayment($reading['id'], $calculatedData['amount_paid']);
            }
            
            // Processar efeitos do pagamento
            $this->processPaymentEffects($paymentId, $data);
            
            $payment = $this->paymentModel->findById($paymentId);
            
            $this->logger->audit('PAYMENT_PROCESSED_BY_SERVICE', [
                'payment_id' => $paymentId,
                'client_id' => $data['client_id'],
                'reading_id' => $data['reading_id'] ?? null,
                'amount_paid' => $calculatedData['amount_paid'],
                'payment_method' => $data['payment_method'],
                'processed_by' => $processedBy
            ]);
            
            return $payment;
            
        } catch (Exception $e) {
            $this->logger->error('PAYMENT_PROCESS_SERVICE_ERROR', [
                'error' => $e->getMessage(),
                'data' => $data,
                'processed_by' => $processedBy
            ]);
            throw $e;
        }
    }
    
    /**
     * Calcular valores do pagamento
     */
    public function calculatePaymentAmounts(array $data, ?array $reading, array $client): array
    {
        $baseAmount = 0;
        $discountAmount = 0;
        $lateFee = 0;
        $totalAmount = 0;
        
        // Valor base da leitura ou informado
        if ($reading) {
            $baseAmount = (float)$reading['amount_due'];
            
            // Calcular multa por atraso
            $daysLate = $this->calculateDaysLate($reading['due_date']);
            if ($daysLate > 0) {
                $lateFee = $this->calculateLateFee($baseAmount, $daysLate);
            }
            
            // Calcular desconto por pontualidade
            $daysBefore = $this->calculateDaysBefore($reading['due_date']);
            if ($daysBefore >= $this->feeSettings['discount_max_days']) {
                $discountAmount = $this->calculatePunctualityDiscount($baseAmount);
            }
            
        } else {
            // Pagamento avulso - usar valor informado
            $baseAmount = (float)($data['total_amount'] ?? $data['amount_paid']);
        }
        
        // Calcular total
        $totalAmount = $baseAmount + $lateFee - $discountAmount;
        $amountPaid = (float)$data['amount_paid'];
        
        // Calcular troco ou diferença
        $changeAmount = max(0, $amountPaid - $totalAmount);
        $shortfall = max(0, $totalAmount - $amountPaid);
        
        return [
            'total_amount' => round($totalAmount, 2),
            'discount_amount' => round($discountAmount, 2),
            'late_fee' => round($lateFee, 2),
            'change_amount' => round($changeAmount, 2),
            'shortfall_amount' => round($shortfall, 2)
        ];
    }
    
    /**
     * Processar pagamento parcial
     */
    public function processPartialPayment(string $clientId, float $amountPaid, string $paymentMethod, string $processedBy): array
    {
        try {
            // Obter leituras pendentes ordenadas por vencimento
            $pendingReadings = $this->readingModel->getPendingByClient($clientId);
            
            if (empty($pendingReadings)) {
                throw new Exception('Cliente não possui débitos pendentes', 422);
            }
            
            $remainingAmount = $amountPaid;
            $payments = [];
            
            foreach ($pendingReadings as $reading) {
                if ($remainingAmount <= 0) {
                    break;
                }
                
                $readingAmount = (float)$reading['amount_due'];
                $paymentAmount = min($remainingAmount, $readingAmount);
                
                // Criar pagamento para esta leitura
                $paymentData = [
                    'client_id' => $clientId,
                    'reading_id' => $reading['id'],
                    'amount_paid' => $paymentAmount,
                    'payment_method' => $paymentMethod,
                    'payment_date' => date('Y-m-d'),
                    'notes' => 'Pagamento parcial automático'
                ];
                
                $payment = $this->processPayment($paymentData, $processedBy);
                $payments[] = $payment;
                
                $remainingAmount -= $paymentAmount;
            }
            
            $this->logger->audit('PARTIAL_PAYMENT_PROCESSED', [
                'client_id' => $clientId,
                'total_amount' => $amountPaid,
                'payments_created' => count($payments),
                'remaining_amount' => $remainingAmount
            ]);
            
            return [
                'payments' => $payments,
                'total_applied' => $amountPaid - $remainingAmount,
                'remaining_amount' => $remainingAmount,
                'readings_paid' => count($payments)
            ];
            
        } catch (Exception $e) {
            $this->logger->error('PARTIAL_PAYMENT_ERROR', [
                'client_id' => $clientId,
                'amount_paid' => $amountPaid,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Cancelar pagamento
     */
    public function cancelPayment(string $paymentId, string $cancelledBy, string $reason): array
    {
        try {
            $payment = $this->paymentModel->findById($paymentId);
            if (!$payment) {
                throw new Exception('Pagamento não encontrado', 404);
            }
            
            if ($payment['status'] === PAYMENT_STATUS_CANCELLED) {
                throw new Exception('Pagamento já está cancelado', 422);
            }
            
            // Validar se pode ser cancelado
            $this->validatePaymentCancellation($payment);
            
            // Cancelar pagamento
            $this->paymentModel->cancel($paymentId, $cancelledBy, $reason);
            
            // Reverter efeitos do pagamento
            $this->reversePaymentEffects($payment);
            
            $cancelledPayment = $this->paymentModel->findById($paymentId);
            
            $this->logger->audit('PAYMENT_CANCELLED_BY_SERVICE', [
                'payment_id' => $paymentId,
                'client_id' => $payment['client_id'],
                'amount' => $payment['amount_paid'],
                'reason' => $reason,
                'cancelled_by' => $cancelledBy
            ]);
            
            return $cancelledPayment;
            
        } catch (Exception $e) {
            $this->logger->error('PAYMENT_CANCELLATION_ERROR', [
                'payment_id' => $paymentId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Gerar relatório financeiro
     */
    public function generateFinancialReport(string $startDate, string $endDate, array $filters = []): array
    {
        try {
            $report = [
                'period' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate
                ],
                'summary' => [],
                'by_method' => [],
                'by_client_type' => [],
                'daily_breakdown' => [],
                'trends' => []
            ];
            
            // Resumo geral
            $report['summary'] = $this->calculatePeriodSummary($startDate, $endDate, $filters);
            
            // Por método de pagamento
            $report['by_method'] = $this->getPaymentsByMethod($startDate, $endDate, $filters);
            
            // Por tipo de cliente
            $report['by_client_type'] = $this->getPaymentsByClientType($startDate, $endDate, $filters);
            
            // Breakdown diário
            $report['daily_breakdown'] = $this->getDailyBreakdown($startDate, $endDate, $filters);
            
            // Análise de tendências
            $report['trends'] = $this->calculatePaymentTrends($startDate, $endDate, $filters);
            
            return $report;
            
        } catch (Exception $e) {
            $this->logger->error('FINANCIAL_REPORT_ERROR', [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Obter dados para recibo
     */
    public function generateReceiptData(string $paymentId): array
    {
        try {
            $payment = $this->paymentModel->findById($paymentId);
            if (!$payment) {
                throw new Exception('Pagamento não encontrado', 404);
            }
            
            $client = $this->clientModel->findById($payment['client_id']);
            $reading = null;
            
            if ($payment['reading_id']) {
                $reading = $this->readingModel->findById($payment['reading_id']);
            }
            
            $receiptData = [
                'payment' => $payment,
                'client' => $client,
                'reading' => $reading,
                'receipt_number' => $this->generateReceiptNumber($payment),
                'generated_at' => date('Y-m-d H:i:s'),
                'items' => $this->buildReceiptItems($payment, $reading),
                'totals' => $this->calculateReceiptTotals($payment)
            ];
            
            return $receiptData;
            
        } catch (Exception $e) {
            $this->logger->error('RECEIPT_GENERATION_ERROR', [
                'payment_id' => $paymentId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Validar regras de negócio do pagamento
     */
    private function validatePaymentBusinessRules(array $data): void
    {
        // Validar valor mínimo
        if ($data['amount_paid'] <= 0) {
            throw new Exception('Valor do pagamento deve ser maior que zero', 422);
        }
        
        // Validar valor máximo (proteção)
        if ($data['amount_paid'] > 50000) {
            throw new Exception('Valor do pagamento muito alto. Verificar', 422);
        }
        
        // Validar data do pagamento
        $paymentDate = new \DateTime($data['payment_date']);
        $today = new \DateTime();
        $yesterday = (clone $today)->sub(new \DateInterval('P1D'));
        
        if ($paymentDate > $today) {
            throw new Exception('Data do pagamento não pode ser futura', 422);
        }
        
        // Não permitir pagamentos muito antigos (mais de 30 dias)
        $diffDays = $today->diff($paymentDate)->days;
        if ($diffDays > 30) {
            throw new Exception('Data do pagamento muito antiga. Máximo 30 dias', 422);
        }
        
        // Validar método de pagamento
        $validMethods = ['cash', 'card', 'pix', 'bank_transfer', 'check'];
        if (!in_array($data['payment_method'], $validMethods)) {
            throw new Exception('Método de pagamento inválido', 422);
        }
    }
    
    /**
     * Validar valores do pagamento
     */
    private function validatePaymentAmounts(array $calculatedData): void
    {
        // Verificar se há valor em falta significativo (mais de R$ 0,10)
        if ($calculatedData['shortfall_amount'] > 0.10) {
            throw new Exception(
                'Valor insuficiente. Faltam R$ ' . number_format($calculatedData['shortfall_amount'], 2, ',', '.'),
                422
            );
        }
        
        // Alertar sobre troco alto (possível erro)
        if ($calculatedData['change_amount'] > 100) {
            throw new Exception('Troco muito alto. Verificar valores informados', 422);
        }
    }
    
    /**
     * Verificar pagamento duplicado
     */
    private function checkDuplicatePayment(string $clientId, string $paymentDate, float $amount): void
    {
        $recentPayments = $this->paymentModel->getRecentByClient($clientId, 7); // 7 dias
        
        foreach ($recentPayments as $payment) {
            if (
                abs((float)$payment['amount_paid'] - $amount) < 0.01 &&
                abs(strtotime($payment['payment_date']) - strtotime($paymentDate)) < 86400 // 1 dia
            ) {
                throw new Exception('Possível pagamento duplicado detectado', 409);
            }
        }
    }
    
    /**
     * Calcular dias de atraso
     */
    private function calculateDaysLate(string $dueDate): int
    {
        $due = new \DateTime($dueDate);
        $today = new \DateTime();
        
        if ($due >= $today) {
            return 0;
        }
        
        return $today->diff($due)->days;
    }
    
    /**
     * Calcular dias antes do vencimento
     */
    private function calculateDaysBefore(string $dueDate): int
    {
        $due = new \DateTime($dueDate);
        $today = new \DateTime();
        
        if ($today >= $due) {
            return 0;
        }
        
        return $today->diff($due)->days;
    }
    
    /**
     * Calcular multa por atraso
     */
    private function calculateLateFee(float $baseAmount, int $daysLate): float
    {
        if ($daysLate <= 0) {
            return 0;
        }
        
        $monthsLate = ceil($daysLate / 30);
        $fee = $baseAmount * $this->feeSettings['late_fee_rate'] * $monthsLate;
        
        // Aplicar limites mínimo e máximo
        $fee = max($this->feeSettings['late_fee_min'], $fee);
        $fee = min($this->feeSettings['late_fee_max'], $fee);
        
        return $fee;
    }
    
    /**
     * Calcular desconto por pontualidade
     */
    private function calculatePunctualityDiscount(float $baseAmount): float
    {
        return $baseAmount * $this->feeSettings['discount_punctual'];
    }
    
    /**
     * Gerar referência do pagamento
     */
    private function generatePaymentReference(array $client): string
    {
        $date = date('Ymd');
        $clientRef = substr($client['reference'], -4);
        $random = str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
        
        return "PAG{$date}{$clientRef}{$random}";
    }
    
    /**
     * Atualizar status da leitura após pagamento
     */
    private function updateReadingStatusAfterPayment(string $readingId, float $amountPaid): void
    {
        $reading = $this->readingModel->findById($readingId);
        $amountDue = (float)$reading['amount_due'];
        
        if ($amountPaid >= $amountDue) {
            $this->readingModel->updateStatus($readingId, READING_STATUS_PAID, null);
        } else {
            $this->readingModel->updateStatus($readingId, READING_STATUS_PARTIAL, null);
        }
    }
    
    /**
     * Processar efeitos do pagamento
     */
    private function processPaymentEffects(string $paymentId, array $paymentData): void
    {
        // Atualizar histórico de pagamentos do cliente
        $this->updateClientPaymentHistory($paymentData['client_id'], $paymentData['amount_paid']);
        
        // Verificar se cliente sai da inadimplência
        $this->checkClientDefaultStatus($paymentData['client_id']);
        
        // Log para auditoria financeira
        $this->logger->audit('PAYMENT_EFFECTS_PROCESSED', [
            'payment_id' => $paymentId,
            'client_id' => $paymentData['client_id'],
            'amount' => $paymentData['amount_paid']
        ]);
    }
    
    /**
     * Reverter efeitos do pagamento cancelado
     */
    private function reversePaymentEffects(array $payment): void
    {
        // Reverter status da leitura
        if ($payment['reading_id']) {
            $this->readingModel->updateStatus($payment['reading_id'], READING_STATUS_PENDING, null);
        }
        
        // Atualizar histórico do cliente
        $this->updateClientPaymentHistory($payment['client_id'], -$payment['amount_paid']);
        
        // Verificar se cliente volta à inadimplência
        $this->checkClientDefaultStatus($payment['client_id']);
    }
    
    /**
     * Validar se pagamento pode ser cancelado
     */
    private function validatePaymentCancellation(array $payment): void
    {
        // Não permitir cancelamento de pagamentos muito antigos
        $paymentDate = new \DateTime($payment['payment_date']);
        $today = new \DateTime();
        $daysSince = $today->diff($paymentDate)->days;
        
        if ($daysSince > 30) {
            throw new Exception('Não é possível cancelar pagamentos com mais de 30 dias', 422);
        }
        
        // Verificar se não há pagamentos posteriores que dependem deste
        $laterPayments = $this->paymentModel->getLaterPaymentsByClient(
            $payment['client_id'],
            $payment['payment_date']
        );
        
        if (!empty($laterPayments)) {
            throw new Exception('Existem pagamentos posteriores. Cancele-os primeiro', 422);
        }
    }
    
    /**
     * Calcular resumo do período
     */
    private function calculatePeriodSummary(string $startDate, string $endDate, array $filters): array
    {
        return $this->paymentModel->getPeriodSummary($startDate, $endDate, $filters);
    }
    
    /**
     * Obter pagamentos por método
     */
    private function getPaymentsByMethod(string $startDate, string $endDate, array $filters): array
    {
        return $this->paymentModel->getPaymentsByMethod($startDate, $endDate, $filters);
    }
    
    /**
     * Obter pagamentos por tipo de cliente
     */
    private function getPaymentsByClientType(string $startDate, string $endDate, array $filters): array
    {
        return $this->paymentModel->getPaymentsByClientType($startDate, $endDate, $filters);
    }
    
    /**
     * Obter breakdown diário
     */
    private function getDailyBreakdown(string $startDate, string $endDate, array $filters): array
    {
        return $this->paymentModel->getDailyBreakdown($startDate, $endDate, $filters);
    }
    
    /**
     * Calcular tendências de pagamento
     */
    private function calculatePaymentTrends(string $startDate, string $endDate, array $filters): array
    {
        $dailyData = $this->getDailyBreakdown($startDate, $endDate, $filters);
        
        if (count($dailyData) < 7) {
            return ['trend' => 'insuficiente', 'confidence' => 0];
        }
        
        // Análise de tendência simples
        $amounts = array_column($dailyData, 'total_amount');
        $trend = $this->calculateLinearTrend($amounts);
        
        return [
            'trend' => $trend > 0 ? 'crescente' : ($trend < 0 ? 'decrescente' : 'estável'),
            'confidence' => min(100, abs($trend) * 10),
            'daily_average' => array_sum($amounts) / count($amounts)
        ];
    }
    
    /**
     * Calcular tendência linear
     */
    private function calculateLinearTrend(array $values): float
    {
        $n = count($values);
        if ($n < 2) return 0;
        
        $x = range(1, $n);
        $sumX = array_sum($x);
        $sumY = array_sum($values);
        $sumXY = 0;
        $sumX2 = 0;
        
        for ($i = 0; $i < $n; $i++) {
            $sumXY += $x[$i] * $values[$i];
            $sumX2 += $x[$i] * $x[$i];
        }
        
        return ($n * $sumXY - $sumX * $sumY) / ($n * $sumX2 - $sumX * $sumX);
    }
    
    /**
     * Atualizar histórico de pagamentos do cliente
     */
    private function updateClientPaymentHistory(string $clientId, float $amount): void
    {
        // Implementação simplificada - em produção seria mais complexa
        $this->logger->debug('CLIENT_PAYMENT_HISTORY_UPDATED', [
            'client_id' => $clientId,
            'amount_change' => $amount
        ]);
    }
    
    /**
     * Verificar status de inadimplência do cliente
     */
    private function checkClientDefaultStatus(string $clientId): void
    {
        $debt = $this->calculateClientCurrentDebt($clientId);
        $overdueDays = $this->calculateClientOverdueDays($clientId);
        
        $this->logger->debug('CLIENT_DEFAULT_STATUS_CHECKED', [
            'client_id' => $clientId,
            'current_debt' => $debt,
            'overdue_days' => $overdueDays
        ]);
    }
    
    /**
     * Calcular débito atual do cliente
     */
    private function calculateClientCurrentDebt(string $clientId): float
    {
        $totalDue = $this->readingModel->getTotalDue($clientId);
        $totalPaid = $this->paymentModel->getTotalPaid($clientId);
        
        return max(0, $totalDue - $totalPaid);
    }
    
    /**
     * Calcular dias de atraso do cliente
     */
    private function calculateClientOverdueDays(string $clientId): int
    {
        $oldestUnpaid = $this->readingModel->getOldestUnpaid($clientId);
        
        if (!$oldestUnpaid) {
            return 0;
        }
        
        return $this->calculateDaysLate($oldestUnpaid['due_date']);
    }
    
    /**
     * Gerar número do recibo
     */
    private function generateReceiptNumber(array $payment): string
    {
        $date = date('Ymd', strtotime($payment['payment_date']));
        $id = str_pad($payment['id'], 8, '0', STR_PAD_LEFT);
        
        return "REC{$date}{$id}";
    }
    
    /**
     * Construir itens do recibo
     */
    private function buildReceiptItems(array $payment, ?array $reading): array
    {
        $items = [];
        
        if ($reading) {
            $items[] = [
                'description' => 'Consumo de água - ' . date('m/Y', strtotime($reading['reading_date'])),
                'consumption' => $reading['consumption'] . ' m³',
                'amount' => $reading['amount_due']
            ];
            
            if ($payment['late_fee'] > 0) {
                $items[] = [
                    'description' => 'Multa por atraso',
                    'consumption' => '',
                    'amount' => $payment['late_fee']
                ];
            }
            
            if ($payment['discount_amount'] > 0) {
                $items[] = [
                    'description' => 'Desconto pontualidade',
                    'consumption' => '',
                    'amount' => -$payment['discount_amount']
                ];
            }
        } else {
            $items[] = [
                'description' => 'Pagamento avulso',
                'consumption' => '',
                'amount' => $payment['amount_paid']
            ];
        }
        
        return $items;
    }
    
    /**
     * Calcular totais do recibo
     */
    private function calculateReceiptTotals(array $payment): array
    {
        return [
            'subtotal' => $payment['total_amount'] ?? $payment['amount_paid'],
            'discount' => $payment['discount_amount'] ?? 0,
            'late_fee' => $payment['late_fee'] ?? 0,
            'total' => $payment['amount_paid'],
            'change' => $payment['change_amount'] ?? 0
        ];
    }
}