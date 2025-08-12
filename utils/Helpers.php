<?php

namespace VitalH2X\Utils;

use DateTime;
use Exception;

/**
 * VitalH2X Helpers - Funções auxiliares gerais
 * 
 * Coleção de funções utilitárias para uso em todo o sistema
 */
class Helpers
{
    /**
     * Gerar UUID v4
     */
    public static function generateUuid(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff)
        );
    }
    
    /**
     * Gerar hash seguro de senha
     */
    public static function hashPassword(string $password): string
    {
        $options = [
            'memory_cost' => 65536, // 64 MB
            'time_cost' => 4,       // 4 iterations
            'threads' => 3          // 3 threads
        ];
        
        return password_hash($password, PASSWORD_ARGON2ID, $options);
    }
    
    /**
     * Verificar senha
     */
    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }
    
    /**
     * Sanitizar string
     */
    public static function sanitizeString(string $input): string
    {
        // Remover tags HTML
        $input = strip_tags($input);
        
        // Converter caracteres especiais
        $input = htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
        
        // Remover espaços extras
        $input = trim($input);
        
        return $input;
    }
    
    /**
     * Validar email
     */
    public static function isValidEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
    
    /**
     * Validar UUID
     */
    public static function isValidUuid(string $uuid): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid) === 1;
    }
    
    /**
     * Calcular consumo de água baseado nas leituras
     */
    public static function calculateConsumption(float $previousReading, float $currentReading): float
    {
        if ($currentReading < $previousReading) {
            throw new Exception("A leitura atual não pode ser menor que a anterior");
        }
        
        return round($currentReading - $previousReading, 3);
    }
    
    /**
     * Calcular valor da conta de água
     */
    public static function calculateBillAmount(float $consumption): float
    {
        $amount = $consumption * WATER_PRICE_PER_M3;
        
        // Aplicar taxa mínima se o valor calculado for menor
        if ($amount < MINIMUM_MONTHLY_FEE) {
            $amount = MINIMUM_MONTHLY_FEE;
        }
        
        return round($amount, 2);
    }
    
    /**
     * Formatar valor monetário
     */
    public static function formatCurrency(float $value): string
    {
        return number_format(
            $value, 
            CURRENCY_DECIMAL_PLACES, 
            DECIMAL_SEPARATOR, 
            THOUSAND_SEPARATOR
        ) . ' ' . CURRENCY_SYMBOL;
    }
    
    /**
     * Formatar leitura de contador
     */
    public static function formatReading(float $reading): string
    {
        return number_format($reading, READING_DECIMAL_PLACES, '.', '') . ' m³';
    }
    
    /**
     * Gerar próxima referência de cliente
     */
    public static function generateClientReference(int $lastNumber = 0): string
    {
        $nextNumber = $lastNumber + 1;
        return 'CLI' . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
    }
    
    /**
     * Gerar próximo número de contador
     */
    public static function generateCounterNumber(int $lastNumber = 0): string
    {
        $nextNumber = $lastNumber + 1;
        return 'CNT' . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
    }
    
    /**
     * Formatar telefone moçambicano
     */
    public static function formatPhoneMozambique(string $phone): string
    {
        // Remover todos os caracteres não numéricos
        $phone = preg_replace('/\D/', '', $phone);
        
        // Se começar com 258, manter
        if (str_starts_with($phone, '258')) {
            $phone = '+' . $phone;
        } elseif (str_starts_with($phone, '84') || str_starts_with($phone, '85') || str_starts_with($phone, '86') || str_starts_with($phone, '87')) {
            // Adicionar código do país
            $phone = '+258 ' . $phone;
        }
        
        return $phone;
    }
    
    /**
     * Obter período atual (mês/ano)
     */
    public static function getCurrentPeriod(): array
    {
        return [
            'month' => (int) date('n'),
            'year' => (int) date('Y')
        ];
    }
    
    /**
     * Obter próximo período
     */
    public static function getNextPeriod(int $month, int $year): array
    {
        if ($month === 12) {
            return ['month' => 1, 'year' => $year + 1];
        }
        
        return ['month' => $month + 1, 'year' => $year];
    }
    
    /**
     * Obter período anterior
     */
    public static function getPreviousPeriod(int $month, int $year): array
    {
        if ($month === 1) {
            return ['month' => 12, 'year' => $year - 1];
        }
        
        return ['month' => $month - 1, 'year' => $year];
    }
    
    /**
     * Formatar período para exibição
     */
    public static function formatPeriod(int $month, int $year): string
    {
        $months = [
            1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
            5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
            9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro'
        ];
        
        return $months[$month] . ' ' . $year;
    }
    
    /**
     * Calcular idade de uma data
     */
    public static function calculateAge(string $birthDate): int
    {
        $birth = new DateTime($birthDate);
        $today = new DateTime();
        
        return $today->diff($birth)->y;
    }
    
    /**
     * Verificar se data está no formato correto
     */
    public static function isValidDate(string $date, string $format = 'Y-m-d'): bool
    {
        $d = DateTime::createFromFormat($format, $date);
        return $d && $d->format($format) === $date;
    }
    
    /**
     * Converter array para XML
     */
    public static function arrayToXml(array $data, string $rootElement = 'root'): string
    {
        $xml = new \SimpleXMLElement("<{$rootElement}/>");
        
        array_walk_recursive($data, function($value, $key) use ($xml) {
            $xml->addChild($key, htmlspecialchars($value));
        });
        
        return $xml->asXML();
    }
    
    /**
     * Limitar string por caracteres
     */
    public static function truncateString(string $string, int $limit = 100, string $suffix = '...'): string
    {
        if (mb_strlen($string) <= $limit) {
            return $string;
        }
        
        return mb_substr($string, 0, $limit) . $suffix;
    }
    
    /**
     * Gerar string aleatória
     */
    public static function generateRandomString(int $length = 32): string
    {
        return bin2hex(random_bytes($length / 2));
    }
    
    /**
     * Verificar se string é JSON válido
     */
    public static function isValidJson(string $json): bool
    {
        json_decode($json);
        return json_last_error() === JSON_ERROR_NONE;
    }
    
    /**
     * Obter tamanho do arquivo formatado
     */
    public static function formatFileSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        
        for ($i = 0; $bytes > 1024; $i++) {
            $bytes /= 1024;
        }
        
        return round($bytes, 2) . ' ' . $units[$i];
    }
    
    /**
     * Verificar se ambiente é produção
     */
    public static function isProduction(): bool
    {
        return ($_ENV['APP_ENV'] ?? 'development') === 'production';
    }
    
    /**
     * Verificar se modo debug está ativo
     */
    public static function isDebugMode(): bool
    {
        return defined('DEBUG_MODE') && DEBUG_MODE === true;
    }
    
    /**
     * Obter IP real do cliente
     */
    public static function getRealIpAddress(): string
    {
        $ipKeys = [
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_X_CLUSTER_CLIENT_IP',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR'
        ];
        
        foreach ($ipKeys as $key) {
            if (array_key_exists($key, $_SERVER) === true) {
                $ip = $_SERVER[$key];
                
                // Se for lista de IPs, pegar o primeiro
                if (strpos($ip, ',') !== false) {
                    $ip = explode(',', $ip)[0];
                }
                
                $ip = trim($ip);
                
                if (filter_var($ip, FILTER_VALIDATE_IP, 
                    FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                    return $ip;
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    }
    
    /**
     * Slug generator (para URLs amigáveis)
     */
    public static function createSlug(string $string): string
    {
        // Converter para minúsculas
        $string = strtolower($string);
        
        // Remover acentos
        $string = iconv('UTF-8', 'ASCII//TRANSLIT', $string);
        
        // Substituir espaços e caracteres especiais por hífens
        $string = preg_replace('/[^a-z0-9]+/', '-', $string);
        
        // Remover hífens duplos
        $string = preg_replace('/-+/', '-', $string);
        
        // Remover hífens do início e fim
        return trim($string, '-');
    }
    
    /**
     * Paginar array
     */
    public static function paginateArray(array $data, int $page = 1, int $perPage = 20): array
    {
        $total = count($data);
        $offset = ($page - 1) * $perPage;
        
        return [
            'data' => array_slice($data, $offset, $perPage),
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => ceil($total / $perPage),
                'has_next' => $page < ceil($total / $perPage),
                'has_prev' => $page > 1
            ]
        ];
    }
}