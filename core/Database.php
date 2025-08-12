<?php

namespace VitalH2X\Core;

use PDO;
use PDOException;
use Exception;

/**
 * VitalH2X Database - Singleton para conexão MySQL
 * 
 * Classe singleton para gerenciar conexões MySQL com pool de conexões
 * e configurações baseadas no db.md (vitalh2x_db)
 */
class Database
{
    private static ?Database $instance = null;
    private ?PDO $connection = null;
    private array $config;
    private array $connectionPool = [];
    private int $activeConnections = 0;
    
    /**
     * Construtor privado - padrão Singleton
     */
    private function __construct()
    {
        $this->config = require __DIR__ . '/../config/database.php';
    }
    
    /**
     * Obter instância única da classe (Singleton)
     */
    public static function getInstance(): Database
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        
        return self::$instance;
    }
    
    /**
     * Obter conexão PDO principal
     */
    public function getConnection(): PDO
    {
        if ($this->connection === null) {
            $this->connect();
        }
        
        return $this->connection;
    }
    
    /**
     * Estabelecer conexão com a base de dados
     */
    private function connect(): void
    {
        $attempts = 0;
        $maxAttempts = $this->config['retry']['attempts'];
        
        while ($attempts < $maxAttempts) {
            try {
                $dsn = $this->buildDsn();
                
                $this->connection = new PDO(
                    $dsn,
                    $this->config['username'],
                    $this->config['password'],
                    $this->config['options']
                );
                
                // Configurar timezone conforme db.md (UTC)
                $this->connection->exec("SET time_zone = '{$this->config['timezone']}'");
                
                // Configurar charset conforme db.md
                $this->connection->exec("SET NAMES {$this->config['charset']} COLLATE {$this->config['collation']}");
                
                break;
                
            } catch (PDOException $e) {
                $attempts++;
                
                if ($attempts >= $maxAttempts) {
                    throw new Exception(
                        "Falha na conexão com a base de dados após {$maxAttempts} tentativas: " . $e->getMessage()
                    );
                }
                
                // Aguardar antes da próxima tentativa
                usleep($this->config['retry']['delay'] * 1000);
            }
        }
    }
    
    /**
     * Construir DSN para conexão
     */
    private function buildDsn(): string
    {
        return sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $this->config['host'],
            $this->config['port'],
            $this->config['database'],
            $this->config['charset']
        );
    }
    
    /**
     * Executar query com prepared statement
     */
    public function query(string $sql, array $params = []): \PDOStatement
    {
        $connection = $this->getConnection();
        
        try {
            $startTime = microtime(true);
            
            $stmt = $connection->prepare($sql);
            $stmt->execute($params);
            
            $executionTime = (microtime(true) - $startTime) * 1000;
            
            // Log de queries lentas
            if ($this->config['logging']['enabled'] && 
                $executionTime > $this->config['logging']['slow_query_threshold']) {
                $this->logSlowQuery($sql, $params, $executionTime);
            }
            
            return $stmt;
            
        } catch (PDOException $e) {
            throw new Exception("Erro na execução da query: " . $e->getMessage() . " | SQL: " . $sql);
        }
    }
    
    /**
     * Executar transação
     */
    public function transaction(callable $callback): mixed
    {
        $connection = $this->getConnection();
        
        try {
            $connection->beginTransaction();
            
            $result = $callback($this);
            
            $connection->commit();
            
            return $result;
            
        } catch (Exception $e) {
            $connection->rollBack();
            throw $e;
        }
    }
    
    /**
     * Obter último ID inserido
     */
    public function getLastInsertId(): string
    {
        return $this->getConnection()->lastInsertId();
    }
    
    /**
     * Verificar se tabela existe
     */
    public function tableExists(string $tableName): bool
    {
        $sql = "SELECT COUNT(*) FROM information_schema.tables 
                WHERE table_schema = ? AND table_name = ?";
        
        $stmt = $this->query($sql, [$this->config['database'], $tableName]);
        
        return $stmt->fetchColumn() > 0;
    }
    
    /**
     * Obter informações da base de dados
     */
    public function getDatabaseInfo(): array
    {
        $connection = $this->getConnection();
        
        return [
            'database' => $this->config['database'],
            'charset' => $this->config['charset'],
            'collation' => $this->config['collation'],
            'version' => $connection->getAttribute(PDO::ATTR_SERVER_VERSION),
            'connection_status' => $connection->getAttribute(PDO::ATTR_CONNECTION_STATUS)
        ];
    }
    
    /**
     * Testar conexão
     */
    public function testConnection(): array
    {
        try {
            $connection = $this->getConnection();
            
            // Query simples para testar conexão
            $stmt = $connection->query("SELECT 1 as test");
            $result = $stmt->fetch();
            
            return [
                'status' => 'success',
                'message' => 'Conexão estabelecida com sucesso',
                'database_info' => $this->getDatabaseInfo()
            ];
            
        } catch (Exception $e) {
            return [
                'status' => 'error',
                'message' => 'Falha na conexão: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Executar múltiplas queries (para migration/seeds)
     */
    public function executeBatch(array $queries): array
    {
        $results = [];
        
        foreach ($queries as $sql) {
            try {
                $this->getConnection()->exec($sql);
                $results[] = ['sql' => $sql, 'status' => 'success'];
            } catch (PDOException $e) {
                $results[] = [
                    'sql' => $sql, 
                    'status' => 'error', 
                    'message' => $e->getMessage()
                ];
            }
        }
        
        return $results;
    }
    
    /**
     * Log de queries lentas
     */
    private function logSlowQuery(string $sql, array $params, float $executionTime): void
    {
        $logData = [
            'query' => $sql,
            'params' => $params,
            'execution_time_ms' => round($executionTime, 2),
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        error_log("SLOW QUERY: " . json_encode($logData));
    }
    
    /**
     * Fechar conexão
     */
    public function close(): void
    {
        $this->connection = null;
    }
    
    /**
     * Prevenir clonagem (padrão Singleton)
     */
    private function __clone() {}
    
    /**
     * Prevenir deserialização (padrão Singleton)
     */
    public function __wakeup() 
    {
        throw new Exception("Cannot unserialize singleton");
    }
}