<?php

namespace VitalH2X\Models;

use VitalH2X\Models\BaseModel;
use VitalH2X\Utils\Helpers;
use Exception;

/**
 * VitalH2X Reading Model - Modelo de leituras dos contadores
 * 
 * Baseado na tabela readings do db.md
 * Gerencia leituras mensais com cálculos de consumo e valores
 */
class Reading extends BaseModel
{
    protected string $table = 'readings';
    protected array $fillable = [
        'client_id',
        'month',
        'year',
        'previous_reading',
        'current_reading',
        'consumption',
        'bill_amount',
        'reading_date',
        'payment_date',
        'payment_status',
        'notes',
        'is_synced'
    ];
    
    /**
     * Criar nova leitura
     */
    public function createReading(array $readingData): array
    {
        // Verificar se já existe leitura para este cliente no período
        $existingReading = $this->findFirst([
            'client_id' => $readingData['client_id'],
            'month' => $readingData['month'],
            'year' => $readingData['year']
        ]);
        
        if ($existingReading) {
            throw new Exception("Já existe leitura para este cliente no período especificado");
        }
        
        // Calcular consumo
        if (!isset($readingData['consumption'])) {
            $readingData['consumption'] = Helpers::calculateConsumption(
                $readingData['previous_reading'],
                $readingData['current_reading']
            );
        }
        
        // Calcular valor da conta
        if (!isset($readingData['bill_amount'])) {
            $readingData['bill_amount'] = Helpers::calculateBillAmount($readingData['consumption']);
        }
        
        // Definir status padrão
        $readingData['payment_status'] = $readingData['payment_status'] ?? PAYMENT_STATUS_PENDING;
        
        // Definir data de leitura padrão
        if (!isset($readingData['reading_date'])) {
            $readingData['reading_date'] = date('Y-m-d H:i:s');
        }
        
        $reading = $this->create($readingData);
        
        // Atualizar última leitura do cliente
        $clientModel = new Client();
        $clientModel->updateLastReading($readingData['client_id'], $readingData['current_reading']);
        $clientModel->updateTotalDebt($readingData['client_id']);
        
        return $reading;
    }
    
    /**
     * Atualizar leitura
     */
    public function updateReading(string $readingId, array $data): ?array
    {
        $reading = $this->findById($readingId);
        
        if (!$reading) {
            throw new Exception("Leitura não encontrada");
        }
        
        // Recalcular consumo se as leituras mudaram
        if (isset($data['previous_reading']) || isset($data['current_reading'])) {
            $previousReading = $data['previous_reading'] ?? $reading['previous_reading'];
            $currentReading = $data['current_reading'] ?? $reading['current_reading'];
            
            $data['consumption'] = Helpers::calculateConsumption($previousReading, $currentReading);
            $data['bill_amount'] = Helpers::calculateBillAmount($data['consumption']);
        }
        
        $updatedReading = $this->update($readingId, $data);
        
        // Atualizar dívida total do cliente
        $clientModel = new Client();
        $clientModel->updateTotalDebt($reading['client_id']);
        
        if (isset($data['current_reading'])) {
            $clientModel->updateLastReading($reading['client_id'], $data['current_reading']);
        }
        
        return $updatedReading;
    }
    
    /**
     * Obter leituras por cliente
     */
    public function getReadingsByClient(string $clientId, int $page = 1, int $perPage = DEFAULT_PAGE_SIZE): array
    {
        $offset = ($page - 1) * $perPage;
        
        $sql = "SELECT r.*, c.name as client_name, c.reference as client_reference
                FROM {$this->table} r
                LEFT JOIN clients c ON r.client_id = c.id
                WHERE r.client_id = ?
                ORDER BY r.year DESC, r.month DESC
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
     * Obter leituras por período
     */
    public function getReadingsByPeriod(int $month, int $year, int $page = 1, int $perPage = DEFAULT_PAGE_SIZE): array
    {
        $offset = ($page - 1) * $perPage;
        
        $sql = "SELECT r.*, c.name as client_name, c.reference as client_reference
                FROM {$this->table} r
                LEFT JOIN clients c ON r.client_id = c.id
                WHERE r.month = ? AND r.year = ?
                ORDER BY c.reference
                LIMIT ? OFFSET ?";
        
        $stmt = $this->query($sql, [$month, $year, $perPage, $offset]);
        $data = $stmt->fetchAll();
        
        // Contar total
        $countSql = "SELECT COUNT(*) as total FROM {$this->table} WHERE month = ? AND year = ?";
        $countStmt = $this->query($countSql, [$month, $year]);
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
     * Obter leituras pendentes de pagamento
     */
    public function getPendingPayments(int $page = 1, int $perPage = DEFAULT_PAGE_SIZE): array
    {
        $offset = ($page - 1) * $perPage;
        
        $sql = "SELECT r.*, c.name as client_name, c.reference as client_reference
                FROM {$this->table} r
                LEFT JOIN clients c ON r.client_id = c.id
                WHERE r.payment_status IN ('pending', 'overdue', 'partial') 
                AND c.is_active = 1
                ORDER BY r.year DESC, r.month DESC, r.bill_amount DESC
                LIMIT ? OFFSET ?";
        
        $stmt = $this->query($sql, [$perPage, $offset]);
        $data = $stmt->fetchAll();
        
        // Contar total
        $countSql = "SELECT COUNT(*) as total FROM {$this->table} r
                     LEFT JOIN clients c ON r.client_id = c.id
                     WHERE r.payment_status IN ('pending', 'overdue', 'partial') AND c.is_active = 1";
        $countStmt = $this->query($countSql);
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
     * Atualizar status de pagamento
     */
    public function updatePaymentStatus(string $readingId, string $status, string $paymentDate = null): bool
    {
        $data = ['payment_status' => $status];
        
        if ($status === PAYMENT_STATUS_PAID && $paymentDate) {
            $data['payment_date'] = $paymentDate;
        }
        
        $result = $this->update($readingId, $data);
        
        if ($result) {
            // Atualizar dívida total do cliente
            $reading = $this->findById($readingId);
            $clientModel = new Client();
            $clientModel->updateTotalDebt($reading['client_id']);
        }
        
        return $result !== null;
    }
    
    /**
     * Obter estatísticas mensais
     */
    public function getMonthlyStats(int $months = 12): array
    {
        $sql = "SELECT 
                    YEAR(reading_date) as year,
                    MONTH(reading_date) as month,
                    COUNT(*) as total_readings,
                    SUM(consumption) as total_consumption,
                    AVG(consumption) as avg_consumption,
                    SUM(bill_amount) as total_billed,
                    SUM(CASE WHEN payment_status = 'paid' THEN bill_amount ELSE 0 END) as total_paid,
                    COUNT(CASE WHEN payment_status = 'paid' THEN 1 END) as readings_paid,
                    COUNT(CASE WHEN payment_status IN ('pending', 'overdue') THEN 1 END) as readings_pending
                FROM {$this->table}
                WHERE reading_date >= DATE_SUB(NOW(), INTERVAL ? MONTH)
                GROUP BY YEAR(reading_date), MONTH(reading_date)
                ORDER BY year DESC, month DESC";
        
        $stmt = $this->query($sql, [$months]);
        return $stmt->fetchAll();
    }
    
    /**
     * Validar dados da leitura
     */
    public function validateReadingData(array $data, bool $isUpdate = false): array
    {
        $rules = [
            'client_id' => 'required|uuid',
            'month' => 'required|valid_month',
            'year' => 'required|valid_year',
            'previous_reading' => 'required|numeric|min:0|decimal:3',
            'current_reading' => 'required|numeric|min:0|decimal:3',
            'reading_date' => 'required'
        ];
        
        $messages = [
            'client_id.required' => 'Cliente é obrigatório',
            'client_id.uuid' => 'ID do cliente deve ser um UUID válido',
            'month.required' => 'Mês é obrigatório',
            'month.valid_month' => 'Mês deve estar entre 1 e 12',
            'year.required' => 'Ano é obrigatório',
            'year.valid_year' => 'Ano deve estar entre 2020 e 2050',
            'previous_reading.required' => 'Leitura anterior é obrigatória',
            'previous_reading.numeric' => 'Leitura anterior deve ser um número',
            'current_reading.required' => 'Leitura atual é obrigatória',
            'current_reading.numeric' => 'Leitura atual deve ser um número',
            'reading_date.required' => 'Data da leitura é obrigatória'
        ];
        
        $validator = \VitalH2X\Core\Validator::make($data, $rules, $messages);
        
        if (!$validator->validate()) {
            return $validator->getErrors();
        }
        
        // Validação adicional: leitura atual >= anterior
        $errors = [];
        if (isset($data['current_reading']) && isset($data['previous_reading'])) {
            if ($data['current_reading'] < $data['previous_reading']) {
                $errors['current_reading'] = ['A leitura atual deve ser maior ou igual à anterior'];
            }
        }
        
        return $errors;
    }
    
    /**
     * Obter leituras não sincronizadas
     */
    public function getUnsyncedReadings(): array
    {
        $sql = "SELECT r.*, c.reference as client_reference
                FROM {$this->table} r
                LEFT JOIN clients c ON r.client_id = c.id
                WHERE r.is_synced = 0
                ORDER BY r.created_at";
        
        $stmt = $this->query($sql);
        return $stmt->fetchAll();
    }
    
    /**
     * Marcar leituras como sincronizadas
     */
    public function markAsSynced(array $readingIds): int
    {
        if (empty($readingIds)) {
            return 0;
        }
        
        $placeholders = str_repeat('?,', count($readingIds) - 1) . '?';
        $sql = "UPDATE {$this->table} SET is_synced = 1, updated_at = NOW() 
                WHERE id IN ({$placeholders})";
        
        $stmt = $this->query($sql, $readingIds);
        return $stmt->rowCount();
    }
    
    /**
     * Importar leituras em lote
     */
    public function importReadings(array $readings): array
    {
        $results = [];
        $successCount = 0;
        $errorCount = 0;
        
        foreach ($readings as $index => $readingData) {
            try {
                $errors = $this->validateReadingData($readingData);
                
                if (!empty($errors)) {
                    $results[] = [
                        'index' => $index,
                        'status' => 'error',
                        'errors' => $errors,
                        'data' => $readingData
                    ];
                    $errorCount++;
                    continue;
                }
                
                $reading = $this->createReading($readingData);
                
                $results[] = [
                    'index' => $index,
                    'status' => 'success',
                    'data' => $reading
                ];
                $successCount++;
                
            } catch (Exception $e) {
                $results[] = [
                    'index' => $index,
                    'status' => 'error',
                    'message' => $e->getMessage(),
                    'data' => $readingData
                ];
                $errorCount++;
            }
        }
        
        return [
            'results' => $results,
            'summary' => [
                'total' => count($readings),
                'success' => $successCount,
                'errors' => $errorCount
            ]
        ];
    }
    
    /**
     * Relatório de consumo por período
     */
    public function getConsumptionReport(int $month, int $year): array
    {
        $sql = "SELECT 
                    c.reference,
                    c.name,
                    r.previous_reading,
                    r.current_reading,
                    r.consumption,
                    r.bill_amount,
                    r.payment_status,
                    r.reading_date
                FROM {$this->table} r
                LEFT JOIN clients c ON r.client_id = c.id
                WHERE r.month = ? AND r.year = ?
                ORDER BY c.reference";
        
        $stmt = $this->query($sql, [$month, $year]);
        $data = $stmt->fetchAll();
        
        // Estatísticas do período
        $totalConsumption = array_sum(array_column($data, 'consumption'));
        $totalBilled = array_sum(array_column($data, 'bill_amount'));
        $paidReadings = array_filter($data, fn($r) => $r['payment_status'] === 'paid');
        $totalPaid = array_sum(array_column($paidReadings, 'bill_amount'));
        
        return [
            'period' => Helpers::formatPeriod($month, $year),
            'data' => $data,
            'summary' => [
                'total_readings' => count($data),
                'total_consumption' => $totalConsumption,
                'total_billed' => $totalBilled,
                'total_paid' => $totalPaid,
                'pending_amount' => $totalBilled - $totalPaid,
                'payment_rate' => count($data) > 0 ? (count($paidReadings) / count($data)) * 100 : 0
            ]
        ];
    }
}