<?php

namespace VitalH2X\Models;

use VitalH2X\Models\BaseModel;

/**
 * VitalH2X SyncLog Model - Modelo de log de sincronização
 * 
 * Baseado na tabela sync_log do db.md
 * Controla sincronização entre app Flutter e MySQL
 */
class SyncLog extends BaseModel
{
    protected string $table = 'sync_log';
    protected string $primaryKey = 'id';
    protected bool $useUuid = false; // Usa auto-increment
    protected array $fillable = [
        'table_name',
        'record_id',
        'action',
        'sync_status',
        'synced_at',
        'error_message'
    ];
    protected array $timestamps = ['created_at']; // Apenas created_at
    
    /**
     * Registrar tentativa de sincronização
     */
    public function logSyncAttempt(string $tableName, string $recordId, string $action): array
    {
        $data = [
            'table_name' => $tableName,
            'record_id' => $recordId,
            'action' => $action,
            'sync_status' => SYNC_STATUS_PENDING
        ];
        
        return $this->create($data);
    }
    
    /**
     * Marcar sincronização como bem-sucedida
     */
    public function markSyncSuccess(int $syncLogId): bool
    {
        $data = [
            'sync_status' => SYNC_STATUS_SUCCESS,
            'synced_at' => date('Y-m-d H:i:s'),
            'error_message' => null
        ];
        
        $result = $this->update($syncLogId, $data);
        return $result !== null;
    }
    
    /**
     * Marcar sincronização como falha
     */
    public function markSyncFailure(int $syncLogId, string $errorMessage): bool
    {
        $data = [
            'sync_status' => SYNC_STATUS_FAILED,
            'error_message' => $errorMessage
        ];
        
        $result = $this->update($syncLogId, $data);
        return $result !== null;
    }
    
    /**
     * Obter logs pendentes
     */
    public function getPendingSync(int $limit = 100): array
    {
        $sql = "SELECT * FROM {$this->table} 
                WHERE sync_status = ? 
                ORDER BY created_at ASC 
                LIMIT ?";
        
        $stmt = $this->query($sql, [SYNC_STATUS_PENDING, $limit]);
        return $stmt->fetchAll();
    }
    
    /**
     * Obter logs com falha
     */
    public function getFailedSync(int $page = 1, int $perPage = DEFAULT_PAGE_SIZE): array
    {
        return $this->findAll($page, $perPage, ['sync_status' => SYNC_STATUS_FAILED]);
    }
    
    /**
     * Obter estatísticas de sincronização
     */
    public function getSyncStats(): array
    {
        // Estatísticas gerais
        $sql = "SELECT 
                    sync_status,
                    COUNT(*) as count
                FROM {$this->table}
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                GROUP BY sync_status";
        
        $stmt = $this->query($sql);
        $statusStats = $stmt->fetchAll();
        
        $stats = [
            'last_24h' => []
        ];
        
        foreach ($statusStats as $stat) {
            $stats['last_24h'][$stat['sync_status']] = (int) $stat['count'];
        }
        
        // Estatísticas por tabela
        $sql = "SELECT 
                    table_name,
                    action,
                    COUNT(*) as count
                FROM {$this->table}
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                GROUP BY table_name, action";
        
        $stmt = $this->query($sql);
        $tableStats = $stmt->fetchAll();
        
        $stats['by_table'] = [];
        foreach ($tableStats as $stat) {
            if (!isset($stats['by_table'][$stat['table_name']])) {
                $stats['by_table'][$stat['table_name']] = [];
            }
            $stats['by_table'][$stat['table_name']][$stat['action']] = (int) $stat['count'];
        }
        
        // Taxa de sucesso
        $sql = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN sync_status = ? THEN 1 ELSE 0 END) as success
                FROM {$this->table}
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
        
        $stmt = $this->query($sql, [SYNC_STATUS_SUCCESS]);
        $successStats = $stmt->fetch();
        
        $total = (int) $successStats['total'];
        $success = (int) $successStats['success'];
        $stats['success_rate'] = $total > 0 ? ($success / $total) * 100 : 0;
        
        return $stats;
    }
    
    /**
     * Limpar logs antigos
     */
    public function cleanOldLogs(int $daysToKeep = 30): int
    {
        $sql = "DELETE FROM {$this->table} 
                WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
                AND sync_status = ?";
        
        $stmt = $this->query($sql, [$daysToKeep, SYNC_STATUS_SUCCESS]);
        return $stmt->rowCount();
    }
    
    /**
     * Retentar sincronizações falhadas
     */
    public function retryFailedSync(array $syncLogIds): int
    {
        if (empty($syncLogIds)) {
            return 0;
        }
        
        $placeholders = str_repeat('?,', count($syncLogIds) - 1) . '?';
        $sql = "UPDATE {$this->table} 
                SET sync_status = ?, error_message = NULL 
                WHERE id IN ({$placeholders}) AND sync_status = ?";
        
        $params = array_merge([SYNC_STATUS_PENDING], $syncLogIds, [SYNC_STATUS_FAILED]);
        $stmt = $this->query($sql, $params);
        
        return $stmt->rowCount();
    }
    
    /**
     * Obter histórico de sincronização para um registro
     */
    public function getRecordSyncHistory(string $tableName, string $recordId): array
    {
        $sql = "SELECT * FROM {$this->table} 
                WHERE table_name = ? AND record_id = ? 
                ORDER BY created_at DESC";
        
        $stmt = $this->query($sql, [$tableName, $recordId]);
        return $stmt->fetchAll();
    }
    
    /**
     * Obter últimas sincronizações por tabela
     */
    public function getLastSyncByTable(): array
    {
        $sql = "SELECT 
                    table_name,
                    MAX(synced_at) as last_sync,
                    COUNT(*) as total_records,
                    SUM(CASE WHEN sync_status = ? THEN 1 ELSE 0 END) as success_count,
                    SUM(CASE WHEN sync_status = ? THEN 1 ELSE 0 END) as failed_count
                FROM {$this->table}
                GROUP BY table_name";
        
        $stmt = $this->query($sql, [SYNC_STATUS_SUCCESS, SYNC_STATUS_FAILED]);
        return $stmt->fetchAll();
    }
    
    /**
     * Processar fila de sincronização
     */
    public function processSyncQueue(int $batchSize = 50): array
    {
        $pendingLogs = $this->getPendingSync($batchSize);
        $processed = [];
        
        foreach ($pendingLogs as $log) {
            try {
                // Aqui seria implementada a lógica específica de sincronização
                // Por agora, apenas marcamos como processado
                $this->markSyncSuccess($log['id']);
                
                $processed[] = [
                    'id' => $log['id'],
                    'status' => 'success',
                    'table' => $log['table_name'],
                    'record_id' => $log['record_id'],
                    'action' => $log['action']
                ];
                
            } catch (\Exception $e) {
                $this->markSyncFailure($log['id'], $e->getMessage());
                
                $processed[] = [
                    'id' => $log['id'],
                    'status' => 'failed',
                    'table' => $log['table_name'],
                    'record_id' => $log['record_id'],
                    'action' => $log['action'],
                    'error' => $e->getMessage()
                ];
            }
        }
        
        return $processed;
    }
    
    /**
     * Criar log de sincronização em lote
     */
    public function logBatchSync(array $operations): array
    {
        $logs = [];
        
        foreach ($operations as $operation) {
            if (!isset($operation['table_name'], $operation['record_id'], $operation['action'])) {
                continue;
            }
            
            $log = $this->logSyncAttempt(
                $operation['table_name'],
                $operation['record_id'],
                $operation['action']
            );
            
            $logs[] = $log;
        }
        
        return $logs;
    }
    
    /**
     * Exportar logs de sincronização
     */
    public function exportSyncLogs(string $startDate, string $endDate): array
    {
        $sql = "SELECT 
                    created_at,
                    table_name,
                    record_id,
                    action,
                    sync_status,
                    synced_at,
                    error_message
                FROM {$this->table}
                WHERE DATE(created_at) BETWEEN ? AND ?
                ORDER BY created_at DESC";
        
        $stmt = $this->query($sql, [$startDate, $endDate]);
        return $stmt->fetchAll();
    }
    
    /**
     * Monitorar saúde da sincronização
     */
    public function getSyncHealth(): array
    {
        // Taxa de sucesso nas últimas 24 horas
        $sql = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN sync_status = ? THEN 1 ELSE 0 END) as success,
                    SUM(CASE WHEN sync_status = ? THEN 1 ELSE 0 END) as failed,
                    SUM(CASE WHEN sync_status = ? THEN 1 ELSE 0 END) as pending
                FROM {$this->table}
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
        
        $stmt = $this->query($sql, [SYNC_STATUS_SUCCESS, SYNC_STATUS_FAILED, SYNC_STATUS_PENDING]);
        $stats = $stmt->fetch();
        
        // Tempo médio de sincronização
        $sql = "SELECT AVG(TIMESTAMPDIFF(SECOND, created_at, synced_at)) as avg_sync_time
                FROM {$this->table}
                WHERE sync_status = ? 
                AND synced_at IS NOT NULL 
                AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
        
        $stmt = $this->query($sql, [SYNC_STATUS_SUCCESS]);
        $timeStats = $stmt->fetch();
        
        // Últimas falhas
        $sql = "SELECT table_name, record_id, error_message, created_at
                FROM {$this->table}
                WHERE sync_status = ?
                ORDER BY created_at DESC
                LIMIT 10";
        
        $stmt = $this->query($sql, [SYNC_STATUS_FAILED]);
        $recentFailures = $stmt->fetchAll();
        
        $total = (int) $stats['total'];
        $success = (int) $stats['success'];
        
        return [
            'health_score' => $total > 0 ? ($success / $total) * 100 : 100,
            'statistics' => [
                'total' => $total,
                'success' => $success,
                'failed' => (int) $stats['failed'],
                'pending' => (int) $stats['pending'],
                'success_rate' => $total > 0 ? ($success / $total) * 100 : 0
            ],
            'performance' => [
                'avg_sync_time_seconds' => (float) ($timeStats['avg_sync_time'] ?? 0)
            ],
            'recent_failures' => $recentFailures
        ];
    }
}