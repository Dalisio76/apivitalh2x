<?php

namespace VitalH2X\Services;

use Exception;
use VitalH2X\Models\Client;
use VitalH2X\Models\Reading;
use VitalH2X\Models\Payment;
use VitalH2X\Utils\Logger;
use VitalH2X\Utils\Helpers;

/**
 * VitalH2X ClientService - Lógica de negócio para clientes
 * 
 * Centraliza regras de negócio complexas relacionadas a clientes
 */
class ClientService
{
    private Client $clientModel;
    private Reading $readingModel;
    private Payment $paymentModel;
    private Logger $logger;
    
    public function __construct()
    {
        $this->clientModel = new Client();
        $this->readingModel = new Reading();
        $this->paymentModel = new Payment();
        $this->logger = Logger::getInstance();
    }
    
    /**
     * Criar cliente com validações de negócio
     */
    public function createClient(array $data, string $createdBy): array
    {
        try {
            // Validar regras de negócio específicas
            $this->validateClientBusinessRules($data);
            
            // Gerar referência única se não fornecida
            if (empty($data['reference'])) {
                $data['reference'] = $this->generateUniqueReference($data);
            }
            
            // Validar referência única
            if ($this->clientModel->existsByReference($data['reference'])) {
                throw new Exception('Referência já existe no sistema', 409);
            }
            
            // Validar hidrômetro único
            if ($this->clientModel->existsByMeter($data['meter_number'])) {
                throw new Exception('Número do hidrômetro já cadastrado', 409);
            }
            
            // Calcular coordenadas se endereço fornecido (opcional)
            if (!empty($data['address']) && empty($data['latitude'])) {
                $coordinates = $this->geocodeAddress($data['address']);
                if ($coordinates) {
                    $data['latitude'] = $coordinates['lat'];
                    $data['longitude'] = $coordinates['lng'];
                }
            }
            
            // Definir dados padrão
            $data['created_by'] = $createdBy;
            $data['status'] = CLIENT_STATUS_ACTIVE;
            $data['connection_date'] = $data['connection_date'] ?? date('Y-m-d');
            
            // Criar cliente
            $clientId = $this->clientModel->create($data);
            $client = $this->clientModel->findById($clientId);
            
            // Log da operação
            $this->logger->audit('CLIENT_CREATED_BY_SERVICE', [
                'client_id' => $clientId,
                'reference' => $data['reference'],
                'created_by' => $createdBy,
                'meter_number' => $data['meter_number']
            ]);
            
            return $client;
            
        } catch (Exception $e) {
            $this->logger->error('CLIENT_CREATE_SERVICE_ERROR', [
                'error' => $e->getMessage(),
                'data' => $data,
                'created_by' => $createdBy
            ]);
            throw $e;
        }
    }
    
    /**
     * Atualizar cliente com validações de negócio
     */
    public function updateClient(string $clientId, array $data, string $updatedBy): array
    {
        try {
            $client = $this->clientModel->findById($clientId);
            if (!$client) {
                throw new Exception('Cliente não encontrado', 404);
            }
            
            // Verificar se pode ser editado
            $this->validateClientEditable($client);
            
            // Validar mudanças específicas
            if (isset($data['meter_number']) && $data['meter_number'] !== $client['meter_number']) {
                if ($this->clientModel->existsByMeter($data['meter_number'], $clientId)) {
                    throw new Exception('Número do hidrômetro já cadastrado para outro cliente', 409);
                }
            }
            
            if (isset($data['reference']) && $data['reference'] !== $client['reference']) {
                if ($this->clientModel->existsByReference($data['reference'], $clientId)) {
                    throw new Exception('Referência já existe para outro cliente', 409);
                }
            }
            
            // Atualizar coordenadas se endereço mudou
            if (isset($data['address']) && $data['address'] !== $client['address']) {
                $coordinates = $this->geocodeAddress($data['address']);
                if ($coordinates) {
                    $data['latitude'] = $coordinates['lat'];
                    $data['longitude'] = $coordinates['lng'];
                }
            }
            
            // Dados de sistema
            $data['updated_by'] = $updatedBy;
            $data['updated_at'] = date('Y-m-d H:i:s');
            
            // Atualizar
            $this->clientModel->update($clientId, $data);
            $updatedClient = $this->clientModel->findById($clientId);
            
            $this->logger->audit('CLIENT_UPDATED_BY_SERVICE', [
                'client_id' => $clientId,
                'updated_fields' => array_keys($data),
                'updated_by' => $updatedBy
            ]);
            
            return $updatedClient;
            
        } catch (Exception $e) {
            $this->logger->error('CLIENT_UPDATE_SERVICE_ERROR', [
                'client_id' => $clientId,
                'error' => $e->getMessage(),
                'updated_by' => $updatedBy
            ]);
            throw $e;
        }
    }
    
    /**
     * Obter resumo completo do cliente
     */
    public function getClientSummary(string $clientId): array
    {
        try {
            $client = $this->clientModel->findById($clientId);
            if (!$client) {
                throw new Exception('Cliente não encontrado', 404);
            }
            
            // Estatísticas básicas
            $summary = [
                'client' => $client,
                'statistics' => $this->calculateClientStatistics($clientId),
                'debt_analysis' => $this->analyzeClientDebt($clientId),
                'consumption_trend' => $this->getConsumptionTrend($clientId),
                'payment_history' => $this->getPaymentSummary($clientId),
                'alerts' => $this->getClientAlerts($clientId)
            ];
            
            return $summary;
            
        } catch (Exception $e) {
            $this->logger->error('CLIENT_SUMMARY_ERROR', [
                'client_id' => $clientId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Calcular estatísticas do cliente
     */
    public function calculateClientStatistics(string $clientId): array
    {
        $stats = [
            'readings_count' => $this->readingModel->countByClient($clientId),
            'payments_count' => $this->paymentModel->countByClient($clientId),
            'total_consumption' => $this->readingModel->getTotalConsumption($clientId),
            'total_paid' => $this->paymentModel->getTotalPaid($clientId),
            'current_debt' => $this->calculateCurrentDebt($clientId),
            'average_consumption' => $this->calculateAverageConsumption($clientId),
            'last_reading_date' => $this->readingModel->getLastReadingDate($clientId),
            'last_payment_date' => $this->paymentModel->getLastPaymentDate($clientId)
        ];
        
        return $stats;
    }
    
    /**
     * Analisar situação de débito do cliente
     */
    public function analyzeClientDebt(string $clientId): array
    {
        $debt = $this->calculateCurrentDebt($clientId);
        $overdueDays = $this->calculateOverdueDays($clientId);
        
        $analysis = [
            'current_debt' => $debt,
            'overdue_days' => $overdueDays,
            'status' => $this->getDebtStatus($debt, $overdueDays),
            'risk_level' => $this->calculateRiskLevel($debt, $overdueDays),
            'recommended_actions' => $this->getRecommendedActions($debt, $overdueDays)
        ];
        
        return $analysis;
    }
    
    /**
     * Obter tendência de consumo dos últimos meses
     */
    public function getConsumptionTrend(string $clientId, int $months = 6): array
    {
        $readings = $this->readingModel->getRecentByClient($clientId, $months);
        
        $trend = [];
        $totalConsumption = 0;
        $validReadings = 0;
        
        foreach ($readings as $reading) {
            $month = date('Y-m', strtotime($reading['reading_date']));
            $consumption = (float)$reading['consumption'];
            
            $trend[] = [
                'month' => $month,
                'consumption' => $consumption,
                'amount_due' => $reading['amount_due']
            ];
            
            $totalConsumption += $consumption;
            $validReadings++;
        }
        
        $averageConsumption = $validReadings > 0 ? $totalConsumption / $validReadings : 0;
        
        // Calcular tendência (crescente, estável, decrescente)
        $trendDirection = $this->calculateTrendDirection($trend);
        
        return [
            'monthly_data' => array_reverse($trend),
            'average_consumption' => round($averageConsumption, 2),
            'trend_direction' => $trendDirection,
            'total_months' => $validReadings
        ];
    }
    
    /**
     * Obter resumo de pagamentos
     */
    public function getPaymentSummary(string $clientId): array
    {
        return [
            'total_paid' => $this->paymentModel->getTotalPaid($clientId),
            'payments_count' => $this->paymentModel->countByClient($clientId),
            'payment_methods' => $this->paymentModel->getPaymentMethodsSummary($clientId),
            'average_payment' => $this->paymentModel->getAveragePayment($clientId),
            'last_payment' => $this->paymentModel->getLastPayment($clientId),
            'punctuality_score' => $this->calculatePunctualityScore($clientId)
        ];
    }
    
    /**
     * Obter alertas do cliente
     */
    public function getClientAlerts(string $clientId): array
    {
        $alerts = [];
        
        // Alerta de débito alto
        $debt = $this->calculateCurrentDebt($clientId);
        if ($debt > 100.00) {
            $alerts[] = [
                'type' => 'debt',
                'level' => $debt > 500 ? 'critical' : ($debt > 200 ? 'warning' : 'info'),
                'message' => "Débito atual de R$ " . number_format($debt, 2, ',', '.'),
                'action_needed' => true
            ];
        }
        
        // Alerta de consumo anômalo
        $avgConsumption = $this->calculateAverageConsumption($clientId);
        $lastReading = $this->readingModel->getLastReadingByClient($clientId);
        
        if ($lastReading && $lastReading['consumption'] > ($avgConsumption * 2)) {
            $alerts[] = [
                'type' => 'consumption',
                'level' => 'warning',
                'message' => "Consumo na última leitura muito acima da média",
                'action_needed' => false
            ];
        }
        
        // Alerta de falta de leitura
        $daysSinceLastReading = $this->getDaysSinceLastReading($clientId);
        if ($daysSinceLastReading > 45) {
            $alerts[] = [
                'type' => 'reading',
                'level' => 'warning',
                'message' => "Sem leitura há {$daysSinceLastReading} dias",
                'action_needed' => true
            ];
        }
        
        return $alerts;
    }
    
    /**
     * Processar cliente inativo/reativar
     */
    public function toggleClientStatus(string $clientId, string $newStatus, string $updatedBy, string $reason = null): array
    {
        try {
            $client = $this->clientModel->findById($clientId);
            if (!$client) {
                throw new Exception('Cliente não encontrado', 404);
            }
            
            // Validar mudança de status
            $this->validateStatusChange($client, $newStatus);
            
            // Atualizar status
            $data = [
                'status' => $newStatus,
                'updated_by' => $updatedBy,
                'updated_at' => date('Y-m-d H:i:s')
            ];
            
            $this->clientModel->update($clientId, $data);
            $updatedClient = $this->clientModel->findById($clientId);
            
            // Log da operação
            $this->logger->audit('CLIENT_STATUS_CHANGED', [
                'client_id' => $clientId,
                'old_status' => $client['status'],
                'new_status' => $newStatus,
                'reason' => $reason,
                'updated_by' => $updatedBy
            ]);
            
            return $updatedClient;
            
        } catch (Exception $e) {
            $this->logger->error('CLIENT_STATUS_CHANGE_ERROR', [
                'client_id' => $clientId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Validar regras de negócio do cliente
     */
    private function validateClientBusinessRules(array $data): void
    {
        // Validar nome mínimo
        if (strlen(trim($data['name'])) < 2) {
            throw new Exception('Nome deve ter pelo menos 2 caracteres', 422);
        }
        
        // Validar endereço
        if (strlen(trim($data['address'])) < 5) {
            throw new Exception('Endereço deve ser mais descritivo', 422);
        }
        
        // Validar número do hidrômetro
        if (!preg_match('/^[A-Z0-9]{3,15}$/', $data['meter_number'])) {
            throw new Exception('Número do hidrômetro deve ter 3-15 caracteres alfanuméricos', 422);
        }
        
        // Validar tipo de tarifa
        if (!in_array($data['rate_type'], ['residential', 'commercial', 'industrial'])) {
            throw new Exception('Tipo de tarifa inválido', 422);
        }
        
        // Validar email se fornecido
        if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Email inválido', 422);
        }
        
        // Validar telefone se fornecido
        if (!empty($data['phone']) && !preg_match('/^\(\d{2}\)\s\d{4,5}-\d{4}$/', $data['phone'])) {
            throw new Exception('Formato de telefone inválido. Use: (99) 99999-9999', 422);
        }
    }
    
    /**
     * Gerar referência única para cliente
     */
    private function generateUniqueReference(array $data): string
    {
        $prefix = strtoupper(substr($data['rate_type'], 0, 3)); // RES, COM, IND
        $cityCode = strtoupper(substr(preg_replace('/[^A-Z]/', '', strtoupper($data['city'])), 0, 3));
        $random = str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        return $prefix . $cityCode . $random;
    }
    
    /**
     * Geocodificar endereço (implementação básica)
     */
    private function geocodeAddress(string $address): ?array
    {
        // Implementação simplificada - em produção usar API Google Maps ou similar
        // Por enquanto retorna null para não fazer geocoding
        return null;
    }
    
    /**
     * Verificar se cliente pode ser editado
     */
    private function validateClientEditable(array $client): void
    {
        if ($client['status'] === CLIENT_STATUS_DELETED) {
            throw new Exception('Cliente excluído não pode ser editado', 409);
        }
    }
    
    /**
     * Calcular débito atual do cliente
     */
    private function calculateCurrentDebt(string $clientId): float
    {
        $totalDue = $this->readingModel->getTotalDue($clientId);
        $totalPaid = $this->paymentModel->getTotalPaid($clientId);
        
        return max(0, $totalDue - $totalPaid);
    }
    
    /**
     * Calcular consumo médio do cliente
     */
    private function calculateAverageConsumption(string $clientId): float
    {
        return $this->readingModel->getAverageConsumption($clientId);
    }
    
    /**
     * Calcular dias de atraso
     */
    private function calculateOverdueDays(string $clientId): int
    {
        $oldestUnpaid = $this->readingModel->getOldestUnpaid($clientId);
        
        if (!$oldestUnpaid) {
            return 0;
        }
        
        $dueDate = new \DateTime($oldestUnpaid['due_date']);
        $today = new \DateTime();
        
        if ($dueDate > $today) {
            return 0;
        }
        
        return $today->diff($dueDate)->days;
    }
    
    /**
     * Obter status do débito
     */
    private function getDebtStatus(float $debt, int $overdueDays): string
    {
        if ($debt == 0) {
            return 'em_dia';
        }
        
        if ($overdueDays == 0) {
            return 'pendente';
        }
        
        if ($overdueDays <= 30) {
            return 'vencido';
        }
        
        return 'inadimplente';
    }
    
    /**
     * Calcular nível de risco
     */
    private function calculateRiskLevel(float $debt, int $overdueDays): string
    {
        if ($debt == 0) {
            return 'baixo';
        }
        
        if ($debt > 500 || $overdueDays > 90) {
            return 'alto';
        }
        
        if ($debt > 200 || $overdueDays > 30) {
            return 'medio';
        }
        
        return 'baixo';
    }
    
    /**
     * Obter ações recomendadas
     */
    private function getRecommendedActions(float $debt, int $overdueDays): array
    {
        $actions = [];
        
        if ($debt > 0) {
            $actions[] = 'Entrar em contato para negociação';
        }
        
        if ($overdueDays > 30) {
            $actions[] = 'Considerar suspensão do fornecimento';
        }
        
        if ($overdueDays > 90) {
            $actions[] = 'Avaliar cobrança judicial';
        }
        
        return $actions;
    }
    
    /**
     * Calcular direção da tendência
     */
    private function calculateTrendDirection(array $trend): string
    {
        if (count($trend) < 2) {
            return 'insuficiente';
        }
        
        $first = reset($trend)['consumption'];
        $last = end($trend)['consumption'];
        
        $difference = $last - $first;
        $percentChange = $first > 0 ? ($difference / $first) * 100 : 0;
        
        if (abs($percentChange) < 10) {
            return 'estavel';
        }
        
        return $percentChange > 0 ? 'crescente' : 'decrescente';
    }
    
    /**
     * Calcular pontuação de pontualidade
     */
    private function calculatePunctualityScore(string $clientId): float
    {
        $totalReadings = $this->readingModel->countByClient($clientId);
        $latePayments = $this->paymentModel->countLatePayments($clientId);
        
        if ($totalReadings == 0) {
            return 100.0;
        }
        
        $punctualPayments = $totalReadings - $latePayments;
        return min(100.0, max(0.0, ($punctualPayments / $totalReadings) * 100));
    }
    
    /**
     * Obter dias desde última leitura
     */
    private function getDaysSinceLastReading(string $clientId): int
    {
        $lastReading = $this->readingModel->getLastReadingByClient($clientId);
        
        if (!$lastReading) {
            return 0;
        }
        
        $lastDate = new \DateTime($lastReading['reading_date']);
        $today = new \DateTime();
        
        return $today->diff($lastDate)->days;
    }
    
    /**
     * Validar mudança de status
     */
    private function validateStatusChange(array $client, string $newStatus): void
    {
        $validTransitions = [
            CLIENT_STATUS_ACTIVE => [CLIENT_STATUS_INACTIVE, CLIENT_STATUS_SUSPENDED],
            CLIENT_STATUS_INACTIVE => [CLIENT_STATUS_ACTIVE],
            CLIENT_STATUS_SUSPENDED => [CLIENT_STATUS_ACTIVE, CLIENT_STATUS_INACTIVE]
        ];
        
        $currentStatus = $client['status'];
        
        if (!isset($validTransitions[$currentStatus]) || !in_array($newStatus, $validTransitions[$currentStatus])) {
            throw new Exception("Transição de status inválida: {$currentStatus} -> {$newStatus}", 422);
        }
    }
}