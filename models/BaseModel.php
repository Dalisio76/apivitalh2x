<?php

namespace VitalH2X\Models;

use Exception;
use PDO;
use VitalH2X\Core\Database;
use VitalH2X\Utils\Helpers;

/**
 * VitalH2X BaseModel - Modelo base com CRUD genérico
 * 
 * Classe base para todos os modelos com operações CRUD,
 * timestamps automáticos e paginação
 */
abstract class BaseModel
{
    protected Database $db;
    protected string $table;
    protected string $primaryKey = 'id';
    protected array $fillable = [];
    protected array $timestamps = ['created_at', 'updated_at'];
    protected bool $useUuid = true;
    
    public function __construct()
    {
        $this->db = Database::getInstance();
    }
    
    /**
     * Encontrar registro por ID
     */
    public function findById(string $id): ?array
    {
        $sql = "SELECT * FROM {$this->table} WHERE {$this->primaryKey} = ?";
        $stmt = $this->db->query($sql, [$id]);
        
        $result = $stmt->fetch();
        return $result ?: null;
    }
    
    /**
     * Encontrar todos os registros com paginação
     */
    public function findAll(int $page = 1, int $perPage = DEFAULT_PAGE_SIZE, array $conditions = []): array
    {
        $offset = ($page - 1) * $perPage;
        
        // Construir WHERE clause
        $whereClause = '';
        $params = [];
        
        if (!empty($conditions)) {
            $whereConditions = [];
            foreach ($conditions as $field => $value) {
                $whereConditions[] = "{$field} = ?";
                $params[] = $value;
            }
            $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);
        }
        
        // Query principal
        $sql = "SELECT * FROM {$this->table} {$whereClause} ORDER BY created_at DESC LIMIT ? OFFSET ?";
        $params[] = $perPage;
        $params[] = $offset;
        
        $stmt = $this->db->query($sql, $params);
        $data = $stmt->fetchAll();
        
        // Contar total
        $countSql = "SELECT COUNT(*) as total FROM {$this->table} {$whereClause}";
        $countParams = array_slice($params, 0, -2); // Remover LIMIT e OFFSET
        $countStmt = $this->db->query($countSql, $countParams);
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
     * Encontrar por condições
     */
    public function findWhere(array $conditions): array
    {
        $whereConditions = [];
        $params = [];
        
        foreach ($conditions as $field => $value) {
            if (is_array($value)) {
                // Para condições IN
                $placeholders = str_repeat('?,', count($value) - 1) . '?';
                $whereConditions[] = "{$field} IN ({$placeholders})";
                $params = array_merge($params, $value);
            } else {
                $whereConditions[] = "{$field} = ?";
                $params[] = $value;
            }
        }
        
        $whereClause = implode(' AND ', $whereConditions);
        $sql = "SELECT * FROM {$this->table} WHERE {$whereClause}";
        
        $stmt = $this->db->query($sql, $params);
        return $stmt->fetchAll();
    }
    
    /**
     * Encontrar primeiro registro por condições
     */
    public function findFirst(array $conditions): ?array
    {
        $results = $this->findWhere($conditions);
        return $results[0] ?? null;
    }
    
    /**
     * Criar novo registro
     */
    public function create(array $data): array
    {
        // Filtrar apenas campos permitidos
        $data = $this->filterFillable($data);
        
        // Adicionar UUID se necessário
        if ($this->useUuid && !isset($data[$this->primaryKey])) {
            $data[$this->primaryKey] = Helpers::generateUuid();
        }
        
        // Adicionar timestamps
        if (in_array('created_at', $this->timestamps)) {
            $data['created_at'] = date('Y-m-d H:i:s');
        }
        if (in_array('updated_at', $this->timestamps)) {
            $data['updated_at'] = date('Y-m-d H:i:s');
        }
        
        // Construir query
        $fields = implode(', ', array_keys($data));
        $placeholders = ':' . implode(', :', array_keys($data));
        
        $sql = "INSERT INTO {$this->table} ({$fields}) VALUES ({$placeholders})";
        
        $this->db->query($sql, $data);
        
        // Retornar o registro criado
        return $this->findById($data[$this->primaryKey]);
    }
    
    /**
     * Atualizar registro
     */
    public function update(string $id, array $data): ?array
    {
        // Filtrar apenas campos permitidos
        $data = $this->filterFillable($data);
        
        // Adicionar timestamp de atualização
        if (in_array('updated_at', $this->timestamps)) {
            $data['updated_at'] = date('Y-m-d H:i:s');
        }
        
        // Construir query
        $setParts = [];
        foreach (array_keys($data) as $field) {
            $setParts[] = "{$field} = :{$field}";
        }
        
        $setClause = implode(', ', $setParts);
        $sql = "UPDATE {$this->table} SET {$setClause} WHERE {$this->primaryKey} = :id";
        
        $data['id'] = $id;
        $this->db->query($sql, $data);
        
        // Retornar o registro atualizado
        return $this->findById($id);
    }
    
    /**
     * Deletar registro
     */
    public function delete(string $id): bool
    {
        $sql = "DELETE FROM {$this->table} WHERE {$this->primaryKey} = ?";
        $stmt = $this->db->query($sql, [$id]);
        
        return $stmt->rowCount() > 0;
    }
    
    /**
     * Verificar se registro existe
     */
    public function exists(string $id): bool
    {
        $sql = "SELECT 1 FROM {$this->table} WHERE {$this->primaryKey} = ?";
        $stmt = $this->db->query($sql, [$id]);
        
        return $stmt->rowCount() > 0;
    }
    
    /**
     * Contar registros
     */
    public function count(array $conditions = []): int
    {
        $whereClause = '';
        $params = [];
        
        if (!empty($conditions)) {
            $whereConditions = [];
            foreach ($conditions as $field => $value) {
                $whereConditions[] = "{$field} = ?";
                $params[] = $value;
            }
            $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);
        }
        
        $sql = "SELECT COUNT(*) as total FROM {$this->table} {$whereClause}";
        $stmt = $this->db->query($sql, $params);
        
        return (int) $stmt->fetch()['total'];
    }
    
    /**
     * Buscar por texto
     */
    public function search(string $query, array $fields, int $page = 1, int $perPage = DEFAULT_PAGE_SIZE): array
    {
        $offset = ($page - 1) * $perPage;
        $searchConditions = [];
        $params = [];
        
        foreach ($fields as $field) {
            $searchConditions[] = "{$field} LIKE ?";
            $params[] = "%{$query}%";
        }
        
        $whereClause = implode(' OR ', $searchConditions);
        
        // Query principal
        $sql = "SELECT * FROM {$this->table} WHERE ({$whereClause}) ORDER BY created_at DESC LIMIT ? OFFSET ?";
        $params[] = $perPage;
        $params[] = $offset;
        
        $stmt = $this->db->query($sql, $params);
        $data = $stmt->fetchAll();
        
        // Contar total
        $countSql = "SELECT COUNT(*) as total FROM {$this->table} WHERE ({$whereClause})";
        $countParams = array_slice($params, 0, -2);
        $countStmt = $this->db->query($countSql, $countParams);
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
     * Executar transação
     */
    public function transaction(callable $callback): mixed
    {
        return $this->db->transaction($callback);
    }
    
    /**
     * Executar query crua
     */
    protected function query(string $sql, array $params = []): \PDOStatement
    {
        return $this->db->query($sql, $params);
    }
    
    /**
     * Filtrar apenas campos permitidos
     */
    private function filterFillable(array $data): array
    {
        if (empty($this->fillable)) {
            return $data;
        }
        
        $filtered = [];
        foreach ($this->fillable as $field) {
            if (array_key_exists($field, $data)) {
                $filtered[$field] = $data[$field];
            }
        }
        
        return $filtered;
    }
    
    /**
     * Verificar se campo é único
     */
    public function isUnique(string $field, $value, string $excludeId = null): bool
    {
        $params = [$value];
        $sql = "SELECT COUNT(*) as count FROM {$this->table} WHERE {$field} = ?";
        
        if ($excludeId) {
            $sql .= " AND {$this->primaryKey} != ?";
            $params[] = $excludeId;
        }
        
        $stmt = $this->db->query($sql, $params);
        $result = $stmt->fetch();
        
        return $result['count'] == 0;
    }
    
    /**
     * Obter próximo número sequencial
     */
    protected function getNextSequence(string $field, string $prefix = ''): string
    {
        $sql = "SELECT MAX(CAST(SUBSTRING({$field}, " . (strlen($prefix) + 1) . ") AS UNSIGNED)) as max_num FROM {$this->table}";
        
        if (!empty($prefix)) {
            $sql .= " WHERE {$field} LIKE '{$prefix}%'";
        }
        
        $stmt = $this->db->query($sql);
        $result = $stmt->fetch();
        $maxNum = $result['max_num'] ?? 0;
        
        return $prefix . str_pad($maxNum + 1, 3, '0', STR_PAD_LEFT);
    }
    
    /**
     * Backup de dados
     */
    public function backup(): array
    {
        $sql = "SELECT * FROM {$this->table} ORDER BY created_at";
        $stmt = $this->db->query($sql);
        
        return $stmt->fetchAll();
    }
    
    /**
     * Estatísticas básicas
     */
    public function getStats(): array
    {
        $total = $this->count();
        
        $stats = ['total' => $total];
        
        // Estatísticas por data se houver created_at
        if (in_array('created_at', $this->timestamps)) {
            $sql = "SELECT 
                        COUNT(*) as today,
                        SUM(CASE WHEN DATE(created_at) = CURDATE() - INTERVAL 1 DAY THEN 1 ELSE 0 END) as yesterday,
                        SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as last_week,
                        SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) as last_month
                    FROM {$this->table}
                    WHERE DATE(created_at) = CURDATE()";
            
            $stmt = $this->db->query($sql);
            $dateStats = $stmt->fetch();
            
            $stats = array_merge($stats, $dateStats);
        }
        
        return $stats;
    }
}