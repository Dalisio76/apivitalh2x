<?php

namespace VitalH2X\Models;

use VitalH2X\Models\BaseModel;
use VitalH2X\Utils\Helpers;
use Exception;

/**
 * VitalH2X Client Model - Modelo de clientes/consumidores
 * 
 * Baseado na tabela clients do db.md
 * Gerencia consumidores de água com contadores individuais
 */
class Client extends BaseModel
{
    protected string $table = 'clients';
    protected array $fillable = [
        'name',
        'contact',
        'reference',
        'counter_number',
        'last_reading',
        'total_debt',
        'is_active'
    ];
    
    /**
     * Criar novo cliente
     */
    public function createClient(array $clientData): array
    {
        // Gerar referência automática se não fornecida
        if (empty($clientData['reference'])) {
            $clientData['reference'] = $this->generateNextReference();
        }
        
        // Gerar número do contador automático se não fornecido
        if (empty($clientData['counter_number'])) {
            $clientData['counter_number'] = $this->generateNextCounter();
        }
        
        // Verificar unicidade
        if (!$this->isUnique('reference', $clientData['reference'])) {
            throw new Exception("Referência já está em uso");
        }
        
        if (!$this->isUnique('counter_number', $clientData['counter_number'])) {
            throw new Exception("Número do contador já está em uso");
        }
        
        // Inicializar valores padrão
        $clientData['total_debt'] = $clientData['total_debt'] ?? 0.00;
        $clientData['is_active'] = $clientData['is_active'] ?? true;
        
        return $this->create($clientData);
    }
    
    /**
     * Gerar próxima referência (CLI001, CLI002, etc.)
     */
    private function generateNextReference(): string
    {
        return $this->getNextSequence('reference', 'CLI');
    }
    
    /**
     * Gerar próximo número de contador (CNT001, CNT002, etc.)
     */
    private function generateNextCounter(): string
    {
        return $this->getNextSequence('counter_number', 'CNT');
    }
    
    /**
     * Encontrar cliente por referência
     */
    public function findByReference(string $reference): ?array
    {
        return $this->findFirst(['reference' => $reference]);
    }
    
    /**
     * Encontrar cliente por número do contador
     */
    public function findByCounter(string $counterNumber): ?array
    {
        return $this->findFirst(['counter_number' => $counterNumber]);
    }
    
    /**
     * Buscar clientes
     */
    public function searchClients(string $query, int $page = 1, int $perPage = DEFAULT_PAGE_SIZE): array
    {
        return $this->search($query, ['name', 'reference', 'counter_number', 'contact'], $page, $perPage);
    }
    
    /**
     * Obter clientes com dívidas
     */
    public function getClientsWithDebt(int $page = 1, int $perPage = DEFAULT_PAGE_SIZE): array
    {
        $offset = ($page - 1) * $perPage;
        
        $sql = "SELECT * FROM {$this->table} 
                WHERE total_debt > 0 AND is_active = 1 
                ORDER BY total_debt DESC 
                LIMIT ? OFFSET ?";
        
        $stmt = $this->query($sql, [$perPage, $offset]);
        $data = $stmt->fetchAll();
        
        // Contar total
        $countSql = "SELECT COUNT(*) as total FROM {$this->table} WHERE total_debt > 0 AND is_active = 1";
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
     * Atualizar dívida total do cliente
     */
    public function updateTotalDebt(string $clientId): float
    {
        $sql = "SELECT COALESCE(SUM(bill_amount), 0) as total_debt 
                FROM readings 
                WHERE client_id = ? AND payment_status IN ('pending', 'overdue', 'partial')";
        
        $stmt = $this->query($sql, [$clientId]);
        $result = $stmt->fetch();
        $totalDebt = (float) $result['total_debt'];
        
        // Atualizar na tabela
        $updateSql = "UPDATE {$this->table} SET total_debt = ?, updated_at = NOW() WHERE id = ?";
        $this->query($updateSql, [$totalDebt, $clientId]);
        
        return $totalDebt;
    }
    
    /**
     * Atualizar última leitura
     */
    public function updateLastReading(string $clientId, float $reading): void
    {
        $sql = "UPDATE {$this->table} SET last_reading = ?, updated_at = NOW() WHERE id = ?";
        $this->query($sql, [$reading, $clientId]);
    }
    
    /**
     * Ativar/desativar cliente
     */
    public function toggleStatus(string $clientId): bool
    {
        $client = $this->findById($clientId);
        
        if (!$client) {
            throw new Exception("Cliente não encontrado");
        }
        
        $newStatus = !$client['is_active'];
        
        $sql = "UPDATE {$this->table} SET is_active = ?, updated_at = NOW() WHERE id = ?";
        $stmt = $this->query($sql, [$newStatus, $clientId]);
        
        return $stmt->rowCount() > 0;
    }
    
    /**
     * Obter estatísticas de clientes
     */
    public function getClientStats(): array
    {
        $stats = $this->getStats();
        
        // Clientes ativos/inativos
        $sql = "SELECT 
                    SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active,
                    SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive
                FROM {$this->table}";
        $stmt = $this->query($sql);
        $statusStats = $stmt->fetch();
        
        $stats['active'] = (int) $statusStats['active'];
        $stats['inactive'] = (int) $statusStats['inactive'];
        
        // Clientes com dívidas
        $sql = "SELECT COUNT(*) as count FROM {$this->table} WHERE total_debt > 0 AND is_active = 1";
        $stmt = $this->query($sql);
        $debtStats = $stmt->fetch();
        
        $stats['with_debt'] = (int) $debtStats['count'];
        
        // Valor total das dívidas
        $sql = "SELECT SUM(total_debt) as total FROM {$this->table} WHERE is_active = 1";
        $stmt = $this->query($sql);
        $totalDebtStats = $stmt->fetch();
        
        $stats['total_debt_amount'] = (float) ($totalDebtStats['total'] ?? 0);
        
        // Top 5 maiores devedores
        $sql = "SELECT name, reference, total_debt 
                FROM {$this->table} 
                WHERE total_debt > 0 AND is_active = 1 
                ORDER BY total_debt DESC 
                LIMIT 5";
        $stmt = $this->query($sql);
        $stats['top_debtors'] = $stmt->fetchAll();
        
        return $stats;
    }
    
    /**
     * Obter histórico de leituras do cliente
     */
    public function getReadingHistory(string $clientId, int $months = 12): array
    {
        $sql = "SELECT r.*, 
                       CONCAT(r.month, '/', r.year) as period,
                       p.amount as payment_amount,
                       p.payment_date
                FROM readings r
                LEFT JOIN payments p ON r.id = p.reading_id
                WHERE r.client_id = ?
                ORDER BY r.year DESC, r.month DESC
                LIMIT ?";
        
        $stmt = $this->query($sql, [$clientId, $months]);
        return $stmt->fetchAll();
    }
    
    /**
     * Obter consumo médio do cliente
     */
    public function getAverageConsumption(string $clientId, int $months = 6): float
    {
        $sql = "SELECT AVG(consumption) as avg_consumption 
                FROM readings 
                WHERE client_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL ? MONTH)";
        
        $stmt = $this->query($sql, [$clientId, $months]);
        $result = $stmt->fetch();
        
        return (float) ($result['avg_consumption'] ?? 0);
    }
    
    /**
     * Validar dados do cliente
     */
    public function validateClientData(array $data, bool $isUpdate = false, string $excludeId = null): array
    {
        $rules = [
            'name' => 'required|string|max:255',
            'contact' => 'required|string|max:100',
            'reference' => 'required|reference|max:50',
            'counter_number' => 'required|counter|max:50'
        ];
        
        $messages = [
            'name.required' => 'Nome é obrigatório',
            'contact.required' => 'Contacto é obrigatório',
            'reference.required' => 'Referência é obrigatória',
            'reference.reference' => 'Referência deve ter formato CLI001, CLI002, etc.',
            'counter_number.required' => 'Número do contador é obrigatório',
            'counter_number.counter' => 'Contador deve ter formato CNT001, CNT002, etc.'
        ];
        
        $validator = \VitalH2X\Core\Validator::make($data, $rules, $messages);
        
        if (!$validator->validate()) {
            return $validator->getErrors();
        }
        
        // Validações adicionais de unicidade
        $errors = [];
        
        if (isset($data['reference']) && !$this->isUnique('reference', $data['reference'], $excludeId)) {
            $errors['reference'] = ['Referência já está em uso'];
        }
        
        if (isset($data['counter_number']) && !$this->isUnique('counter_number', $data['counter_number'], $excludeId)) {
            $errors['counter_number'] = ['Número do contador já está em uso'];
        }
        
        return $errors;
    }
    
    /**
     * Importar clientes em lote
     */
    public function importClients(array $clients): array
    {
        $results = [];
        $successCount = 0;
        $errorCount = 0;
        
        foreach ($clients as $index => $clientData) {
            try {
                $errors = $this->validateClientData($clientData);
                
                if (!empty($errors)) {
                    $results[] = [
                        'index' => $index,
                        'status' => 'error',
                        'errors' => $errors,
                        'data' => $clientData
                    ];
                    $errorCount++;
                    continue;
                }
                
                $client = $this->createClient($clientData);
                
                $results[] = [
                    'index' => $index,
                    'status' => 'success',
                    'data' => $client
                ];
                $successCount++;
                
            } catch (Exception $e) {
                $results[] = [
                    'index' => $index,
                    'status' => 'error',
                    'message' => $e->getMessage(),
                    'data' => $clientData
                ];
                $errorCount++;
            }
        }
        
        return [
            'results' => $results,
            'summary' => [
                'total' => count($clients),
                'success' => $successCount,
                'errors' => $errorCount
            ]
        ];
    }
    
    /**
     * Exportar clientes para CSV
     */
    public function exportToCSV(): array
    {
        $sql = "SELECT reference, name, contact, counter_number, last_reading, total_debt, 
                       CASE WHEN is_active = 1 THEN 'Ativo' ELSE 'Inativo' END as status,
                       created_at
                FROM {$this->table} 
                ORDER BY reference";
        
        $stmt = $this->query($sql);
        return $stmt->fetchAll();
    }
    
    /**
     * Obter resumo financeiro do cliente
     */
    public function getClientFinancialSummary(string $clientId): array
    {
        $client = $this->findById($clientId);
        
        if (!$client) {
            throw new Exception("Cliente não encontrado");
        }
        
        // Estatísticas de leituras
        $sql = "SELECT 
                    COUNT(*) as total_readings,
                    SUM(consumption) as total_consumption,
                    AVG(consumption) as avg_consumption,
                    SUM(bill_amount) as total_billed,
                    SUM(CASE WHEN payment_status = 'paid' THEN bill_amount ELSE 0 END) as total_paid
                FROM readings 
                WHERE client_id = ?";
        
        $stmt = $this->query($sql, [$clientId]);
        $readingStats = $stmt->fetch();
        
        // Última leitura
        $sql = "SELECT * FROM readings WHERE client_id = ? ORDER BY year DESC, month DESC LIMIT 1";
        $stmt = $this->query($sql, [$clientId]);
        $lastReading = $stmt->fetch();
        
        return [
            'client' => $client,
            'statistics' => $readingStats,
            'last_reading' => $lastReading,
            'average_consumption' => $this->getAverageConsumption($clientId)
        ];
    }
}