<?php

namespace VitalH2X\Utils;

/**
 * VitalH2X Logger - Sistema de logs estruturados
 * 
 * Sistema de logs para auditoria e monitoramento da API
 */
class Logger
{
    private string $logPath;
    private string $dateFormat;
    private string $logLevel;
    
    public function __construct()
    {
        $this->logPath = __DIR__ . '/../storage/logs/';
        $this->dateFormat = 'Y-m-d H:i:s';
        $this->logLevel = LOG_LEVEL;
        
        // Criar diretório se não existir
        if (!is_dir($this->logPath)) {
            mkdir($this->logPath, 0755, true);
        }
    }
    
    /**
     * Log de erro
     */
    public function error(string $message, array $context = []): void
    {
        $this->log(LOG_LEVEL_ERROR, $message, $context);
    }
    
    /**
     * Log de warning
     */
    public function warning(string $message, array $context = []): void
    {
        $this->log(LOG_LEVEL_WARNING, $message, $context);
    }
    
    /**
     * Log de info
     */
    public function info(string $message, array $context = []): void
    {
        $this->log(LOG_LEVEL_INFO, $message, $context);
    }
    
    /**
     * Log de debug
     */
    public function debug(string $message, array $context = []): void
    {
        $this->log(LOG_LEVEL_DEBUG, $message, $context);
    }
    
    /**
     * Log de auditoria (atividades do usuário)
     */
    public function audit(string $action, array $context = []): void
    {
        $logData = [
            'timestamp' => date($this->dateFormat),
            'level' => 'AUDIT',
            'action' => $action,
            'user_id' => $context['user_id'] ?? null,
            'ip_address' => $this->getClientIP(),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'context' => $context
        ];
        
        $this->writeToFile('audit', $logData);
    }
    
    /**
     * Log de requisições da API
     */
    public function apiRequest(array $data = []): void
    {
        $logData = [
            'timestamp' => date($this->dateFormat),
            'method' => $_SERVER['REQUEST_METHOD'] ?? null,
            'uri' => $_SERVER['REQUEST_URI'] ?? null,
            'ip_address' => $this->getClientIP(),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'response_time' => $data['response_time'] ?? null,
            'status_code' => $data['status_code'] ?? null,
            'user_id' => $data['user_id'] ?? null
        ];
        
        $this->writeToFile('api', $logData);
    }
    
    /**
     * Log de sincronização
     */
    public function sync(string $operation, array $context = []): void
    {
        $logData = [
            'timestamp' => date($this->dateFormat),
            'level' => 'SYNC',
            'operation' => $operation,
            'table' => $context['table'] ?? null,
            'record_id' => $context['record_id'] ?? null,
            'status' => $context['status'] ?? null,
            'error' => $context['error'] ?? null,
            'context' => $context
        ];
        
        $this->writeToFile('sync', $logData);
    }
    
    /**
     * Log de segurança
     */
    public function security(string $event, array $context = []): void
    {
        $logData = [
            'timestamp' => date($this->dateFormat),
            'level' => 'SECURITY',
            'event' => $event,
            'ip_address' => $this->getClientIP(),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'user_id' => $context['user_id'] ?? null,
            'severity' => $context['severity'] ?? 'medium',
            'context' => $context
        ];
        
        $this->writeToFile('security', $logData);
    }
    
    /**
     * Log genérico
     */
    private function log(string $level, string $message, array $context = []): void
    {
        // Verificar se deve logar baseado no nível
        if (!$this->shouldLog($level)) {
            return;
        }
        
        $logData = [
            'timestamp' => date($this->dateFormat),
            'level' => strtoupper($level),
            'message' => $message,
            'context' => $context,
            'file' => $this->getCallerInfo()
        ];
        
        $this->writeToFile('app', $logData);
    }
    
    /**
     * Verificar se deve logar baseado no nível
     */
    private function shouldLog(string $level): bool
    {
        $levels = [
            LOG_LEVEL_DEBUG => 0,
            LOG_LEVEL_INFO => 1,
            LOG_LEVEL_WARNING => 2,
            LOG_LEVEL_ERROR => 3
        ];
        
        $currentLevelValue = $levels[$this->logLevel] ?? 1;
        $requestedLevelValue = $levels[$level] ?? 1;
        
        return $requestedLevelValue >= $currentLevelValue;
    }
    
    /**
     * Escrever no arquivo de log
     */
    private function writeToFile(string $type, array $data): void
    {
        $filename = $type . '_' . date('Y-m-d') . '.log';
        $filepath = $this->logPath . $filename;
        
        $logLine = json_encode($data, JSON_UNESCAPED_UNICODE) . PHP_EOL;
        
        file_put_contents($filepath, $logLine, FILE_APPEND | LOCK_EX);
    }
    
    /**
     * Obter IP do cliente
     */
    private function getClientIP(): string
    {
        $ipKeys = ['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
        
        foreach ($ipKeys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = $_SERVER[$key];
                
                // Se for lista de IPs, pegar o primeiro
                if (strpos($ip, ',') !== false) {
                    $ip = explode(',', $ip)[0];
                }
                
                return trim($ip);
            }
        }
        
        return 'unknown';
    }
    
    /**
     * Obter informações do chamador
     */
    private function getCallerInfo(): array
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 4);
        
        // Procurar o primeiro arquivo que não seja este Logger
        foreach ($trace as $frame) {
            if (isset($frame['file']) && !str_contains($frame['file'], 'Logger.php')) {
                return [
                    'file' => basename($frame['file']),
                    'line' => $frame['line'] ?? null
                ];
            }
        }
        
        return [];
    }
    
    /**
     * Limpar logs antigos (rotação)
     */
    public function rotateLogs(int $daysToKeep = 30): int
    {
        $deletedFiles = 0;
        $cutoffDate = date('Y-m-d', strtotime("-{$daysToKeep} days"));
        
        $files = glob($this->logPath . '*.log');
        
        foreach ($files as $file) {
            $filename = basename($file);
            
            // Extrair data do nome do arquivo (formato: type_YYYY-MM-DD.log)
            if (preg_match('/_(\d{4}-\d{2}-\d{2})\.log$/', $filename, $matches)) {
                $fileDate = $matches[1];
                
                if ($fileDate < $cutoffDate) {
                    unlink($file);
                    $deletedFiles++;
                }
            }
        }
        
        return $deletedFiles;
    }
    
    /**
     * Obter logs por filtro
     */
    public function getLogs(string $type = 'app', string $date = null, string $level = null): array
    {
        $date = $date ?? date('Y-m-d');
        $filename = $type . '_' . $date . '.log';
        $filepath = $this->logPath . $filename;
        
        if (!file_exists($filepath)) {
            return [];
        }
        
        $logs = [];
        $lines = file($filepath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        
        foreach ($lines as $line) {
            $logData = json_decode($line, true);
            
            if ($logData === null) {
                continue;
            }
            
            // Filtrar por nível se especificado
            if ($level && isset($logData['level']) && $logData['level'] !== strtoupper($level)) {
                continue;
            }
            
            $logs[] = $logData;
        }
        
        return array_reverse($logs); // Mais recentes primeiro
    }
    
    /**
     * Estatísticas dos logs
     */
    public function getLogStats(string $date = null): array
    {
        $date = $date ?? date('Y-m-d');
        $stats = [];
        
        $types = ['app', 'audit', 'api', 'sync', 'security'];
        
        foreach ($types as $type) {
            $logs = $this->getLogs($type, $date);
            $stats[$type] = [
                'total' => count($logs),
                'by_level' => []
            ];
            
            foreach ($logs as $log) {
                $level = $log['level'] ?? 'unknown';
                $stats[$type]['by_level'][$level] = ($stats[$type]['by_level'][$level] ?? 0) + 1;
            }
        }
        
        return $stats;
    }
    
    /**
     * Instância singleton para facilitar uso
     */
    private static ?Logger $instance = null;
    
    public static function getInstance(): Logger
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        
        return self::$instance;
    }
    
    /**
     * Métodos estáticos para facilitar uso
     */
    public static function logError(string $message, array $context = []): void
    {
        self::getInstance()->error($message, $context);
    }
    
    public static function logInfo(string $message, array $context = []): void
    {
        self::getInstance()->info($message, $context);
    }
    
    public static function logAudit(string $action, array $context = []): void
    {
        self::getInstance()->audit($action, $context);
    }
    
    public static function logSecurity(string $event, array $context = []): void
    {
        self::getInstance()->security($event, $context);
    }
}