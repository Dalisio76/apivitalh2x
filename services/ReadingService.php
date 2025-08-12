<?php

namespace VitalH2X\Services;

use Exception;
use VitalH2X\Models\Reading;
use VitalH2X\Models\Client;
use VitalH2X\Models\Payment;
use VitalH2X\Utils\Logger;
use VitalH2X\Utils\Helpers;

/**
 * VitalH2X ReadingService - Lógica de negócio para leituras
 * 
 * Centraliza cálculos de consumo, tarifação e validações complexas
 */
class ReadingService
{
    private Reading $readingModel;
    private Client $clientModel;
    private Payment $paymentModel;
    private Logger $logger;
    
    // Configurações de tarifas
    private array $tariffs = [
        'residential' => [
            'base_rate' => 15.00,
            'tier1' => ['min' => 0, 'max' => 10, 'rate' => 2.50],
            'tier2' => ['min' => 11, 'max' => 20, 'rate' => 3.50],
            'tier3' => ['min' => 21, 'max' => 50, 'rate' => 4.50],
            'tier4' => ['min' => 51, 'max' => null, 'rate' => 5.50]
        ],
        'commercial' => [
            'base_rate' => 25.00,
            'tier1' => ['min' => 0, 'max' => 15, 'rate' => 3.00],
            'tier2' => ['min' => 16, 'max' => 30, 'rate' => 4.00],
            'tier3' => ['min' => 31, 'max' => null, 'rate' => 5.00]
        ],
        'industrial' => [
            'base_rate' => 45.00,
            'tier1' => ['min' => 0, 'max' => 20, 'rate' => 4.00],
            'tier2' => ['min' => 21, 'max' => null, 'rate' => 6.00]
        ]
    ];
    
    public function __construct()
    {
        $this->readingModel = new Reading();
        $this->clientModel = new Client();
        $this->paymentModel = new Payment();
        $this->logger = Logger::getInstance();
    }
    
    /**
     * Criar leitura com cálculos automáticos
     */
    public function createReading(array $data, string $readerId): array
    {
        try {
            // Validar regras de negócio
            $this->validateReadingBusinessRules($data);
            
            // Obter cliente
            $client = $this->clientModel->findById($data['client_id']);
            if (!$client) {
                throw new Exception('Cliente não encontrado', 404);
            }
            
            if (!$client['active']) {
                throw new Exception('Cliente inativo não pode ter leituras registradas', 422);
            }
            
            // Obter leitura anterior
            $previousReading = $this->readingModel->getLastReadingByClient($data['client_id']);
            
            // Calcular dados automaticamente
            $calculatedData = $this->calculateReadingData($data, $previousReading, $client);
            
            // Validar consumo
            $this->validateConsumption($calculatedData, $previousReading, $client);
            
            // Merge dados calculados
            $data = array_merge($data, $calculatedData);
            $data['reader_id'] = $readerId;
            $data['status'] = READING_STATUS_CALCULATED;
            
            // Criar leitura
            $readingId = $this->readingModel->create($data);
            $reading = $this->readingModel->findById($readingId);
            
            // Log detalhado
            $this->logger->audit('READING_CREATED_BY_SERVICE', [
                'reading_id' => $readingId,
                'client_id' => $data['client_id'],
                'consumption' => $calculatedData['consumption'],
                'amount_due' => $calculatedData['amount_due'],
                'reader_id' => $readerId
            ]);
            
            return $reading;
            
        } catch (Exception $e) {
            $this->logger->error('READING_CREATE_SERVICE_ERROR', [
                'error' => $e->getMessage(),
                'data' => $data,
                'reader_id' => $readerId
            ]);
            throw $e;
        }
    }
    
    /**
     * Calcular dados da leitura
     */
    public function calculateReadingData(array $data, ?array $previousReading, array $client): array
    {
        $currentReading = (float)$data['current_reading'];
        $previousReadingValue = $previousReading ? (float)$previousReading['current_reading'] : 0;
        
        // Calcular consumo
        $consumption = max(0, $currentReading - $previousReadingValue);
        
        // Calcular valor devido baseado na tarifa
        $amountDue = $this->calculateAmount($consumption, $client['rate_type']);
        
        // Determinar mês/ano de referência
        $readingDate = new \DateTime($data['reading_date']);
        $referenceMonth = (int)$readingDate->format('m');
        $referenceYear = (int)$readingDate->format('Y');
        
        // Data de vencimento (30 dias após leitura)
        $dueDate = clone $readingDate;
        $dueDate->add(new \DateInterval('P30D'));
        
        return [
            'previous_reading' => $previousReadingValue,
            'consumption' => $consumption,
            'amount_due' => $amountDue,
            'reference_month' => $referenceMonth,
            'reference_year' => $referenceYear,
            'due_date' => $dueDate->format('Y-m-d'),
            'tariff_type' => $client['rate_type']
        ];
    }
    
    /**
     * Calcular valor baseado no consumo e tipo de tarifa
     */
    public function calculateAmount(float $consumption, string $rateType): float
    {
        if (!isset($this->tariffs[$rateType])) {
            throw new Exception("Tipo de tarifa inválido: {$rateType}", 422);
        }
        
        $tariff = $this->tariffs[$rateType];
        $total = $tariff['base_rate']; // Taxa básica
        
        $remainingConsumption = $consumption;
        
        // Calcular por faixas (tiers)
        foreach ($tariff as $key => $tier) {
            if (!is_array($tier) || !isset($tier['rate'])) {
                continue;
            }
            
            if ($remainingConsumption <= 0) {
                break;
            }
            
            $tierMin = $tier['min'];
            $tierMax = $tier['max'];
            $tierRate = $tier['rate'];
            
            // Determinar quanto consumir nesta faixa
            if ($tierMax === null) {
                // Última faixa (sem limite superior)
                $tierConsumption = $remainingConsumption;
            } else {
                $tierConsumption = min($remainingConsumption, $tierMax - $tierMin + 1);
            }
            
            $total += $tierConsumption * $tierRate;
            $remainingConsumption -= $tierConsumption;
        }
        
        return round($total, 2);
    }
    
    /**
     * Validar leitura e recalcular se necessário
     */
    public function validateAndRecalculateReading(string $readingId, string $updatedBy): array
    {
        try {
            $reading = $this->readingModel->findById($readingId);
            if (!$reading) {
                throw new Exception('Leitura não encontrada', 404);
            }
            
            $client = $this->clientModel->findById($reading['client_id']);
            $previousReading = $this->readingModel->getPreviousReading($reading['client_id'], $reading['reading_date']);
            
            // Recalcular dados
            $recalculatedData = $this->calculateReadingData([
                'current_reading' => $reading['current_reading'],
                'reading_date' => $reading['reading_date']
            ], $previousReading, $client);
            
            // Verificar se houve mudança
            $hasChanges = 
                $reading['consumption'] != $recalculatedData['consumption'] ||
                $reading['amount_due'] != $recalculatedData['amount_due'];
            
            if ($hasChanges) {
                $updateData = array_merge($recalculatedData, [
                    'updated_by' => $updatedBy,
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
                
                $this->readingModel->update($readingId, $updateData);
                
                $this->logger->audit('READING_RECALCULATED', [
                    'reading_id' => $readingId,
                    'old_consumption' => $reading['consumption'],
                    'new_consumption' => $recalculatedData['consumption'],
                    'old_amount' => $reading['amount_due'],
                    'new_amount' => $recalculatedData['amount_due']
                ]);
            }
            
            return $this->readingModel->findById($readingId);
            
        } catch (Exception $e) {
            $this->logger->error('READING_RECALCULATE_ERROR', [
                'reading_id' => $readingId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Obter relatório de consumo por período
     */
    public function getConsumptionReport(string $clientId, int $months = 12): array
    {
        try {
            $readings = $this->readingModel->getReadingsByPeriod($clientId, $months);
            
            $report = [
                'client_id' => $clientId,
                'period_months' => $months,
                'readings' => [],
                'summary' => [
                    'total_consumption' => 0,
                    'total_amount' => 0,
                    'average_consumption' => 0,
                    'average_amount' => 0,
                    'highest_consumption' => 0,
                    'lowest_consumption' => null,
                    'consumption_trend' => null
                ]
            ];
            
            $consumptions = [];
            
            foreach ($readings as $reading) {
                $consumption = (float)$reading['consumption'];
                $amount = (float)$reading['amount_due'];
                
                $report['readings'][] = [
                    'date' => $reading['reading_date'],
                    'month_year' => date('Y-m', strtotime($reading['reading_date'])),
                    'consumption' => $consumption,
                    'amount_due' => $amount,
                    'status' => $reading['status']
                ];
                
                $report['summary']['total_consumption'] += $consumption;
                $report['summary']['total_amount'] += $amount;
                
                $report['summary']['highest_consumption'] = max($report['summary']['highest_consumption'], $consumption);
                
                if ($report['summary']['lowest_consumption'] === null || $consumption < $report['summary']['lowest_consumption']) {
                    $report['summary']['lowest_consumption'] = $consumption;
                }
                
                $consumptions[] = $consumption;
            }
            
            $readingsCount = count($readings);
            
            if ($readingsCount > 0) {
                $report['summary']['average_consumption'] = round($report['summary']['total_consumption'] / $readingsCount, 2);
                $report['summary']['average_amount'] = round($report['summary']['total_amount'] / $readingsCount, 2);
                $report['summary']['consumption_trend'] = $this->calculateConsumptionTrend($consumptions);
            }
            
            return $report;
            
        } catch (Exception $e) {
            $this->logger->error('CONSUMPTION_REPORT_ERROR', [
                'client_id' => $clientId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Detectar leituras anômalas
     */
    public function detectAnomalousReadings(string $clientId = null): array
    {
        try {
            $anomalies = [];
            
            // Parâmetros para detecção de anomalias
            $thresholds = [
                'consumption_spike' => 3.0, // Consumo 3x maior que a média
                'consumption_drop' => 0.1,  // Consumo 90% menor que a média
                'zero_consumption' => 0,    // Consumo zero
                'negative_consumption' => 0 // Consumo negativo
            ];
            
            if ($clientId) {
                $readings = $this->readingModel->getRecentByClient($clientId, 12);
                $anomalies = $this->analyzeReadingsForAnomalies($readings, $thresholds);
            } else {
                // Analisar todos os clientes ativos
                $clients = $this->clientModel->getActiveClients();
                
                foreach ($clients as $client) {
                    $readings = $this->readingModel->getRecentByClient($client['id'], 6);
                    $clientAnomalies = $this->analyzeReadingsForAnomalies($readings, $thresholds);
                    
                    if (!empty($clientAnomalies)) {
                        $anomalies = array_merge($anomalies, $clientAnomalies);
                    }
                }
            }
            
            return $anomalies;
            
        } catch (Exception $e) {
            $this->logger->error('ANOMALY_DETECTION_ERROR', [
                'client_id' => $clientId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Processar leituras em lote
     */
    public function processBulkReadings(array $readings, string $readerId): array
    {
        $results = [];
        $errors = [];
        
        foreach ($readings as $index => $readingData) {
            try {
                $reading = $this->createReading($readingData, $readerId);
                $results[] = [
                    'index' => $index,
                    'reading_id' => $reading['id'],
                    'client_id' => $reading['client_id'],
                    'consumption' => $reading['consumption'],
                    'amount_due' => $reading['amount_due'],
                    'status' => 'success'
                ];
                
            } catch (Exception $e) {
                $errors[] = [
                    'index' => $index,
                    'data' => $readingData,
                    'error' => $e->getMessage(),
                    'status' => 'error'
                ];
            }
        }
        
        $this->logger->audit('BULK_READINGS_PROCESSED', [
            'total_readings' => count($readings),
            'successful' => count($results),
            'errors' => count($errors),
            'processed_by' => $readerId
        ]);
        
        return [
            'successful' => $results,
            'errors' => $errors,
            'summary' => [
                'total' => count($readings),
                'successful' => count($results),
                'failed' => count($errors),
                'success_rate' => count($readings) > 0 ? (count($results) / count($readings)) * 100 : 0
            ]
        ];
    }
    
    /**
     * Obter estatísticas detalhadas por período
     */
    public function getPeriodStatistics(int $month, int $year): array
    {
        try {
            $stats = $this->readingModel->getMonthlyStatistics($month, $year);
            
            // Enriquecer com cálculos adicionais
            $stats['billing_efficiency'] = $this->calculateBillingEfficiency($month, $year);
            $stats['collection_rate'] = $this->calculateCollectionRate($month, $year);
            $stats['consumption_by_rate_type'] = $this->getConsumptionByRateType($month, $year);
            $stats['anomalies_detected'] = count($this->getMonthlyAnomalies($month, $year));
            
            return $stats;
            
        } catch (Exception $e) {
            $this->logger->error('PERIOD_STATISTICS_ERROR', [
                'month' => $month,
                'year' => $year,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Validar regras de negócio da leitura
     */
    private function validateReadingBusinessRules(array $data): void
    {
        // Validar data da leitura
        $readingDate = new \DateTime($data['reading_date']);
        $today = new \DateTime();
        
        if ($readingDate > $today) {
            throw new Exception('Data da leitura não pode ser futura', 422);
        }
        
        // Validar se não é muito antiga (mais de 60 dias)
        $diffDays = $today->diff($readingDate)->days;
        if ($diffDays > 60) {
            throw new Exception('Leitura muito antiga. Máximo 60 dias', 422);
        }
        
        // Validar valor da leitura
        if ($data['current_reading'] < 0) {
            throw new Exception('Leitura não pode ser negativa', 422);
        }
        
        if ($data['current_reading'] > 999999) {
            throw new Exception('Valor de leitura muito alto', 422);
        }
        
        // Verificar se já existe leitura para o período
        $month = (int)$readingDate->format('m');
        $year = (int)$readingDate->format('Y');
        
        if ($this->readingModel->existsForPeriod($data['client_id'], $month, $year)) {
            throw new Exception('Já existe leitura para este cliente no mês/ano informado', 409);
        }
    }
    
    /**
     * Validar consumo calculado
     */
    private function validateConsumption(array $calculatedData, ?array $previousReading, array $client): void
    {
        $consumption = $calculatedData['consumption'];
        
        // Validar consumo negativo (leitura menor que anterior)
        if ($consumption < 0) {
            throw new Exception('Leitura atual não pode ser menor que a anterior', 422);
        }
        
        // Validar consumo excessivo baseado no histórico
        if ($previousReading) {
            $avgConsumption = $this->readingModel->getAverageConsumption($client['id']);
            
            if ($avgConsumption > 0 && $consumption > ($avgConsumption * 5)) {
                throw new Exception('Consumo muito acima da média. Verificar leitura', 422);
            }
        }
        
        // Validar consumo zero em múltiplas leituras consecutivas
        if ($consumption == 0) {
            $zeroReadings = $this->readingModel->countConsecutiveZeroReadings($client['id']);
            if ($zeroReadings >= 2) {
                throw new Exception('Múltiplas leituras consecutivas com consumo zero. Verificar hidrômetro', 422);
            }
        }
    }
    
    /**
     * Calcular tendência de consumo
     */
    private function calculateConsumptionTrend(array $consumptions): string
    {
        if (count($consumptions) < 3) {
            return 'insuficiente';
        }
        
        // Usar regressão linear simples para detectar tendência
        $n = count($consumptions);
        $x = range(1, $n);
        $y = $consumptions;
        
        $sumX = array_sum($x);
        $sumY = array_sum($y);
        $sumXY = 0;
        $sumX2 = 0;
        
        for ($i = 0; $i < $n; $i++) {
            $sumXY += $x[$i] * $y[$i];
            $sumX2 += $x[$i] * $x[$i];
        }
        
        $slope = ($n * $sumXY - $sumX * $sumY) / ($n * $sumX2 - $sumX * $sumX);
        
        if (abs($slope) < 0.5) {
            return 'estavel';
        }
        
        return $slope > 0 ? 'crescente' : 'decrescente';
    }
    
    /**
     * Analisar leituras para detectar anomalias
     */
    private function analyzeReadingsForAnomalies(array $readings, array $thresholds): array
    {
        $anomalies = [];
        
        if (count($readings) < 3) {
            return $anomalies;
        }
        
        // Calcular média e desvio padrão
        $consumptions = array_map(fn($r) => (float)$r['consumption'], $readings);
        $mean = array_sum($consumptions) / count($consumptions);
        $stdDev = sqrt(array_sum(array_map(fn($x) => pow($x - $mean, 2), $consumptions)) / count($consumptions));
        
        foreach ($readings as $reading) {
            $consumption = (float)$reading['consumption'];
            $anomalyTypes = [];
            
            // Consumo zero
            if ($consumption == 0) {
                $anomalyTypes[] = 'zero_consumption';
            }
            
            // Consumo muito alto (spike)
            if ($mean > 0 && $consumption > ($mean + $thresholds['consumption_spike'] * $stdDev)) {
                $anomalyTypes[] = 'consumption_spike';
            }
            
            // Consumo muito baixo (drop)
            if ($mean > 0 && $consumption < ($mean - $thresholds['consumption_spike'] * $stdDev)) {
                $anomalyTypes[] = 'consumption_drop';
            }
            
            if (!empty($anomalyTypes)) {
                $anomalies[] = [
                    'reading_id' => $reading['id'],
                    'client_id' => $reading['client_id'],
                    'reading_date' => $reading['reading_date'],
                    'consumption' => $consumption,
                    'average_consumption' => round($mean, 2),
                    'anomaly_types' => $anomalyTypes,
                    'severity' => $this->calculateAnomalySeverity($anomalyTypes, $consumption, $mean)
                ];
            }
        }
        
        return $anomalies;
    }
    
    /**
     * Calcular eficiência de faturamento
     */
    private function calculateBillingEfficiency(int $month, int $year): float
    {
        $totalReadings = $this->readingModel->countByPeriod($month, $year);
        $billedReadings = $this->readingModel->countBilledByPeriod($month, $year);
        
        return $totalReadings > 0 ? ($billedReadings / $totalReadings) * 100 : 0;
    }
    
    /**
     * Calcular taxa de cobrança
     */
    private function calculateCollectionRate(int $month, int $year): float
    {
        $totalBilled = $this->readingModel->getTotalBilledAmount($month, $year);
        $totalCollected = $this->paymentModel->getTotalCollectedAmount($month, $year);
        
        return $totalBilled > 0 ? ($totalCollected / $totalBilled) * 100 : 0;
    }
    
    /**
     * Obter consumo por tipo de tarifa
     */
    private function getConsumptionByRateType(int $month, int $year): array
    {
        return $this->readingModel->getConsumptionByRateType($month, $year);
    }
    
    /**
     * Obter anomalias mensais
     */
    private function getMonthlyAnomalies(int $month, int $year): array
    {
        $readings = $this->readingModel->getReadingsByMonth($month, $year);
        $groupedByClient = [];
        
        // Agrupar por cliente
        foreach ($readings as $reading) {
            $clientId = $reading['client_id'];
            if (!isset($groupedByClient[$clientId])) {
                $groupedByClient[$clientId] = [];
            }
            $groupedByClient[$clientId][] = $reading;
        }
        
        $allAnomalies = [];
        $thresholds = [
            'consumption_spike' => 3.0,
            'consumption_drop' => 0.1,
            'zero_consumption' => 0,
            'negative_consumption' => 0
        ];
        
        // Analisar por cliente
        foreach ($groupedByClient as $clientReadings) {
            $clientAnomalies = $this->analyzeReadingsForAnomalies($clientReadings, $thresholds);
            $allAnomalies = array_merge($allAnomalies, $clientAnomalies);
        }
        
        return $allAnomalies;
    }
    
    /**
     * Calcular severidade da anomalia
     */
    private function calculateAnomalySeverity(array $anomalyTypes, float $consumption, float $mean): string
    {
        if (in_array('zero_consumption', $anomalyTypes) && $mean > 10) {
            return 'high';
        }
        
        if (in_array('consumption_spike', $anomalyTypes) && $consumption > ($mean * 5)) {
            return 'high';
        }
        
        if (in_array('consumption_drop', $anomalyTypes) && $consumption < ($mean * 0.1)) {
            return 'medium';
        }
        
        return 'low';
    }
}