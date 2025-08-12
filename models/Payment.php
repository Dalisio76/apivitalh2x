<?php

namespace VitalH2X\Models;

use VitalH2X\Models\BaseModel;
use VitalH2X\Models\Reading;
use VitalH2X\Models\Client;
use Exception;

/**
 * VitalH2X Payment Model - Modelo de pagamentos
 * 
 * Baseado na tabela payments do db.md
 * Gerencia pagamentos dos clientes com diferentes métodos
 */
class Payment extends BaseModel
{
    protected string $table = 'payments';
    protected array $fillable = [
        'client_id',
        'reading_id',
        'amount',
        'payment_method',
        'payment_date',
        'reference',
        'notes',
        'is_synced'
    ];
    
    /**
     * Processar novo pagamento
     */
    public function processPayment(array $paymentData): array
    {
        $readingModel = new Reading();
        $clientModel = new Client();
        
        // Se payment_date não fornecida, usar agora
        if (!isset($paymentData['payment_date'])) {
            $paymentData['payment_date'] = date('Y-m-d H:i:s');
        }
        
        // Validar cliente
        if (!$clientModel->exists($paymentData['client_id'])) {
            throw new Exception("Cliente não encontrado");
        }
        
        // Se reading_id fornecido, validar
        if (isset($paymentData['reading_id']) && $paymentData['reading_id']) {
            $reading = $readingModel->findById($paymentData['reading_id']);
            if (!$reading) {
                throw new Exception("Leitura não encontrada");
            }
            
            // Verificar se a leitura pertence ao cliente
            if ($reading['client_id'] !== $paymentData['client_id']) {
                throw new Exception("Leitura não pertence ao cliente especificado");
            }
        }
        
        $payment = $this->create($paymentData);
        
        // Atualizar status da leitura se pagamento for para leitura específica
        if (isset($paymentData['reading_id']) && $paymentData['reading_id']) {
            $this->updateReadingPaymentStatus($paymentData['reading_id']);
        }
        
        // Atualizar dívida total do cliente
        $clientModel->updateTotalDebt($paymentData['client_id']);
        
        return $payment;
    }
    
    /**
     * Atualizar status de pagamento da leitura
     */
    private function updateReadingPaymentStatus(string $readingId): void
    {
        $readingModel = new Reading();
        $reading = $readingModel->findById($readingId);
        
        if (!$reading) {
            return;
        }
        
        // Calcular total pago para esta leitura
        $totalPaid = $this->getTotalPaidForReading($readingId);
        $billAmount = (float) $reading['bill_amount'];
        
        // Determinar novo status
        $newStatus = PAYMENT_STATUS_PENDING;
        if ($totalPaid >= $billAmount) {
            $newStatus = PAYMENT_STATUS_PAID;
        } elseif ($totalPaid > 0) {
            $newStatus = PAYMENT_STATUS_PARTIAL;
        }
        
        // Atualizar status na leitura
        $updateData = ['payment_status' => $newStatus];
        if ($newStatus === PAYMENT_STATUS_PAID) {
            $updateData['payment_date'] = date('Y-m-d H:i:s');
        }
        
        $readingModel->update($readingId, $updateData);
    }
    
    /**
     * Obter total pago para uma leitura
     */
    public function getTotalPaidForReading(string $readingId): float
    {
        $sql = "SELECT COALESCE(SUM(amount), 0) as total FROM {$this->table} WHERE reading_id = ?";
        $stmt = $this->query($sql, [$readingId]);
        $result = $stmt->fetch();
        
        return (float) $result['total'];
    }
    
    /**
     * Obter pagamentos por cliente
     */
    public function getPaymentsByClient(string $clientId, int $page = 1, int $perPage = DEFAULT_PAGE_SIZE): array
    {
        $offset = ($page - 1) * $perPage;
        
        $sql = "SELECT p.*, c.name as client_name, c.reference as client_reference,
                       r.month, r.year, r.bill_amount
                FROM {$this->table} p
                LEFT JOIN clients c ON p.client_id = c.id
                LEFT JOIN readings r ON p.reading_id = r.id
                WHERE p.client_id = ?
                ORDER BY p.payment_date DESC
                LIMIT ? OFFSET ?";
        
        $stmt = $this->query($sql, [$clientId, $perPage, $offset]);
        $data = $stmt->fetchAll();
        
        // Contar total
        $countSql = "SELECT COUNT(*) as total FROM {$this->table} WHERE client_id = ?";
        $countStmt = $this->query($countSql, [$clientId]);
        $total = $countStmt->fetch()['total'];
        
        return [
            'data' => $data,
            'pagination' => [
                'total' => (int) $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => ceil($total / $perPage),
                'has_next' => $page < ceil($total / $perPage),
                'has_prev' => $page > 1
            ]
        ];
    }
    
    /**
     * Obter pagamentos por período
     */
    public function getPaymentsByPeriod(string $startDate, string $endDate, int $page = 1, int $perPage = DEFAULT_PAGE_SIZE): array
    {
        $offset = ($page - 1) * $perPage;
        
        $sql = "SELECT p.*, c.name as client_name, c.reference as client_reference
                FROM {$this->table} p
                LEFT JOIN clients c ON p.client_id = c.id
                WHERE DATE(p.payment_date) BETWEEN ? AND ?
                ORDER BY p.payment_date DESC
                LIMIT ? OFFSET ?";
        
        $stmt = $this->query($sql, [$startDate, $endDate, $perPage, $offset]);
        $data = $stmt->fetchAll();
        
        // Contar total
        $countSql = "SELECT COUNT(*) as total FROM {$this->table} WHERE DATE(payment_date) BETWEEN ? AND ?";
        $countStmt = $this->query($countSql, [$startDate, $endDate]);
        $total = $countStmt->fetch()['total'];
        
        return [
            'data' => $data,
            'pagination' => [
                'total' => (int) $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => ceil($total / $perPage),
                'has_next' => $page < ceil($total / $perPage),
                'has_prev' => $page > 1
            ]
        ];
    }
    
    /**
     * Obter estatísticas de pagamentos
     */
    public function getPaymentStats(): array
    {
        $stats = $this->getStats();
        
        // Total de pagamentos hoje
        $sql = "SELECT COALESCE(SUM(amount), 0) as total FROM {$this->table} WHERE DATE(payment_date) = CURDATE()";
        $stmt = $this->query($sql);
        $todayStats = $stmt->fetch();
        $stats['today_total'] = (float) $todayStats['total'];
        
        // Total do mês atual
        $sql = "SELECT COALESCE(SUM(amount), 0) as total FROM {$this->table} 
                WHERE MONTH(payment_date) = MONTH(NOW()) AND YEAR(payment_date) = YEAR(NOW())";
        $stmt = $this->query($sql);
        $monthStats = $stmt->fetch();
        $stats['month_total'] = (float) $monthStats['total'];
        
        // Estatísticas por método de pagamento
        $sql = "SELECT payment_method, COUNT(*) as count, SUM(amount) as total
                FROM {$this->table}
                WHERE payment_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                GROUP BY payment_method";
        $stmt = $this->query($sql);
        $methodStats = $stmt->fetchAll();
        
        $stats['by_method'] = [];
        foreach ($methodStats as $method) {
            $stats['by_method'][$method['payment_method']] = [
                'count' => (int) $method['count'],
                'total' => (float) $method['total']
            ];
        }
        
        return $stats;
    }
    
    /**
     * Validar dados do pagamento
     */
    public function validatePaymentData(array $data): array
    {
        $rules = [
            'client_id' => 'required|uuid',
            'amount' => 'required|numeric|positive',
            'payment_method' => 'required|payment_method',
            'payment_date' => 'required'
        ];
        
        $messages = [
            'client_id.required' => 'Cliente é obrigatório',
            'client_id.uuid' => 'ID do cliente deve ser um UUID válido',
            'amount.required' => 'Valor é obrigatório',
            'amount.numeric' => 'Valor deve ser um número',
            'amount.positive' => 'Valor deve ser positivo',
            'payment_method.required' => 'Método de pagamento é obrigatório',
            'payment_method.payment_method' => 'Método de pagamento inválido',
            'payment_date.required' => 'Data do pagamento é obrigatória'
        ];
        
        $validator = \VitalH2X\Core\Validator::make($data, $rules, $messages);
        
        if (!$validator->validate()) {
            return $validator->getErrors();
        }
        
        return [];
    }
    
    /**
     * Obter relatório financeiro
     */
    public function getFinancialReport(string $startDate, string $endDate): array
    {
        $sql = "SELECT 
                    DATE(payment_date) as date,
                    payment_method,
                    COUNT(*) as transactions,
                    SUM(amount) as total_amount
                FROM {$this->table}
                WHERE DATE(payment_date) BETWEEN ? AND ?
                GROUP BY DATE(payment_date), payment_method
                ORDER BY payment_date DESC, payment_method";
        
        $stmt = $this->query($sql, [$startDate, $endDate]);
        $dailyData = $stmt->fetchAll();
        
        // Totais por método
        $sql = "SELECT 
                    payment_method,
                    COUNT(*) as transactions,
                    SUM(amount) as total_amount
                FROM {$this->table}
                WHERE DATE(payment_date) BETWEEN ? AND ?
                GROUP BY payment_method";
        
        $stmt = $this->query($sql, [$startDate, $endDate]);
        $methodTotals = $stmt->fetchAll();
        
        // Total geral
        $sql = "SELECT 
                    COUNT(*) as total_transactions,
                    SUM(amount) as total_amount
                FROM {$this->table}
                WHERE DATE(payment_date) BETWEEN ? AND ?";
        
        $stmt = $this->query($sql, [$startDate, $endDate]);
        $grandTotal = $stmt->fetch();
        
        return [
            'period' => ['start' => $startDate, 'end' => $endDate],
            'daily_data' => $dailyData,
            'by_method' => $methodTotals,
            'summary' => $grandTotal
        ];
    }
    
    /**
     * Obter pagamentos não sincronizados
     */
    public function getUnsyncedPayments(): array
    {
        $sql = "SELECT p.*, c.reference as client_reference
                FROM {$this->table} p
                LEFT JOIN clients c ON p.client_id = c.id
                WHERE p.is_synced = 0
                ORDER BY p.created_at";
        
        $stmt = $this->query($sql);
        return $stmt->fetchAll();
    }
    
    /**
     * Marcar pagamentos como sincronizados
     */
    public function markAsSynced(array $paymentIds): int
    {
        if (empty($paymentIds)) {
            return 0;
        }
        
        $placeholders = str_repeat('?,', count($paymentIds) - 1) . '?';
        $sql = "UPDATE {$this->table} SET is_synced = 1, updated_at = NOW() 
                WHERE id IN ({$placeholders})";
        
        $stmt = $this->query($sql, $paymentIds);
        return $stmt->rowCount();
    }
    
    /**
     * Cancelar pagamento
     */
    public function cancelPayment(string $paymentId, string $reason = null): bool
    {
        $payment = $this->findById($paymentId);
        
        if (!$payment) {
            throw new Exception("Pagamento não encontrado");
        }
        
        // Deletar pagamento
        $deleted = $this->delete($paymentId);
        
        if ($deleted && $payment['reading_id']) {
            // Recalcular status da leitura
            $this->updateReadingPaymentStatus($payment['reading_id']);
            
            // Atualizar dívida do cliente
            $clientModel = new Client();
            $clientModel->updateTotalDebt($payment['client_id']);
        }
        
        return $deleted;
    }
    
    /**
     * Exportar pagamentos para CSV
     */
    public function exportToCSV(string $startDate, string $endDate): array
    {
        $sql = "SELECT 
                    p.payment_date,
                    c.reference as client_reference,
                    c.name as client_name,
                    p.amount,
                    p.payment_method,
                    p.reference,
                    CASE 
                        WHEN r.month IS NOT NULL THEN CONCAT(r.month, '/', r.year)
                        ELSE 'Pagamento Avulso'
                    END as period,
                    p.notes
                FROM {$this->table} p
                LEFT JOIN clients c ON p.client_id = c.id
                LEFT JOIN readings r ON p.reading_id = r.id
                WHERE DATE(p.payment_date) BETWEEN ? AND ?
                ORDER BY p.payment_date DESC";
        
        $stmt = $this->query($sql, [$startDate, $endDate]);
        return $stmt->fetchAll();
    }
    
    /**
     * Buscar pagamentos
     */
    public function searchPayments(string $query, int $page = 1, int $perPage = DEFAULT_PAGE_SIZE): array
    {
        $offset = ($page - 1) * $perPage;
        
        $sql = "SELECT p.*, c.name as client_name, c.reference as client_reference
                FROM {$this->table} p
                LEFT JOIN clients c ON p.client_id = c.id
                WHERE (c.name LIKE ? OR c.reference LIKE ? OR p.reference LIKE ?)
                ORDER BY p.payment_date DESC
                LIMIT ? OFFSET ?";
        
        $searchTerm = "%{$query}%";
        $params = [$searchTerm, $searchTerm, $searchTerm, $perPage, $offset];
        
        $stmt = $this->query($sql, $params);
        $data = $stmt->fetchAll();
        
        // Contar total
        $countSql = "SELECT COUNT(*) as total FROM {$this->table} p
                     LEFT JOIN clients c ON p.client_id = c.id
                     WHERE (c.name LIKE ? OR c.reference LIKE ? OR p.reference LIKE ?)";
        $countParams = [$searchTerm, $searchTerm, $searchTerm];
        $countStmt = $this->query($countSql, $countParams);
        $total = $countStmt->fetch()['total'];
        
        return [
            'data' => $data,
            'pagination' => [
                'total' => (int) $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => ceil($total / $perPage),
                'has_next' => $page < ceil($total / $perPage),
                'has_prev' => $page > 1
            ]
        ];
    }
}