<?php
/**
 * VitalH2X API - Constantes Globais
 * 
 * Constantes do sistema baseadas nos ENUMs e valores definidos no db.md
 * Preços, status, configurações gerais do sistema de água
 */

// Configurações de preços e valores
define('WATER_PRICE_PER_M3', floatval($_ENV['WATER_PRICE_PER_M3'] ?? 25.00)); // MT por m³
define('MINIMUM_MONTHLY_FEE', floatval($_ENV['MINIMUM_MONTHLY_FEE'] ?? 50.00)); // Taxa mínima mensal
define('CONNECTION_FEE', floatval($_ENV['CONNECTION_FEE'] ?? 500.00)); // Taxa de ligação

// Status de pagamento (conforme db.md - tabela readings)
define('PAYMENT_STATUS_PENDING', 'pending');
define('PAYMENT_STATUS_PAID', 'paid');
define('PAYMENT_STATUS_OVERDUE', 'overdue');
define('PAYMENT_STATUS_PARTIAL', 'partial');

// Métodos de pagamento (conforme db.md - tabela payments)
define('PAYMENT_METHOD_CASH', 'cash');
define('PAYMENT_METHOD_BANK_TRANSFER', 'bankTransfer');
define('PAYMENT_METHOD_MOBILE_MONEY', 'mobileMoney');
define('PAYMENT_METHOD_CHECK', 'check');
define('PAYMENT_METHOD_OTHER', 'other');

// Roles de usuários (conforme db.md - tabela users)
define('USER_ROLE_ADMIN', 'admin');
define('USER_ROLE_CASHIER', 'cashier');
define('USER_ROLE_FIELD_OPERATOR', 'fieldOperator');

// Status de sincronização (conforme db.md - tabela sync_log)
define('SYNC_STATUS_PENDING', 'pending');
define('SYNC_STATUS_SUCCESS', 'success');
define('SYNC_STATUS_FAILED', 'failed');

// Ações de sincronização (conforme db.md - tabela sync_log)
define('SYNC_ACTION_INSERT', 'insert');
define('SYNC_ACTION_UPDATE', 'update');
define('SYNC_ACTION_DELETE', 'delete');

// Tabelas do sistema para sincronização
define('TABLE_CLIENTS', 'clients');
define('TABLE_READINGS', 'readings');
define('TABLE_PAYMENTS', 'payments');
define('TABLE_USERS', 'users');
define('TABLE_SYNC_LOG', 'sync_log');
define('TABLE_ACTIVITY_LOGS', 'activity_logs');

// Configurações de paginação
define('DEFAULT_PAGE_SIZE', 20);
define('MAX_PAGE_SIZE', 100);
define('MIN_PAGE_SIZE', 5);

// Configurações de validação
define('MIN_PASSWORD_LENGTH', 8);
define('MAX_NAME_LENGTH', 255);
define('MAX_CONTACT_LENGTH', 100);
define('MAX_REFERENCE_LENGTH', 50);
define('MAX_COUNTER_NUMBER_LENGTH', 50);

// Configurações de tempo (em segundos)
define('SESSION_TIMEOUT', 3600);        // 1 hora
define('TOKEN_REFRESH_THRESHOLD', 900); // 15 minutos antes de expirar
define('RATE_LIMIT_WINDOW', 3600);      // 1 hora
define('RATE_LIMIT_MAX_REQUESTS', 1000); // Máximo de requisições por hora

// Configurações de files e uploads
define('MAX_UPLOAD_SIZE', 5242880); // 5MB
define('ALLOWED_IMAGE_TYPES', ['jpg', 'jpeg', 'png', 'gif']);
define('UPLOAD_PATH', '/uploads/');

// Configurações de logs
define('LOG_LEVEL_ERROR', 'error');
define('LOG_LEVEL_WARNING', 'warning');
define('LOG_LEVEL_INFO', 'info');
define('LOG_LEVEL_DEBUG', 'debug');

// Configurações de relatórios
define('REPORT_DATE_FORMAT', 'Y-m-d');
define('REPORT_DATETIME_FORMAT', 'Y-m-d H:i:s');
define('REPORT_TIMEZONE', 'UTC');

// Configurações de validação de leituras
define('MIN_READING_VALUE', 0);
define('MAX_READING_VALUE', 999999.999);
define('READING_DECIMAL_PLACES', 3);

// Configurações de moeda e formatação
define('CURRENCY_SYMBOL', 'MT');
define('CURRENCY_DECIMAL_PLACES', 2);
define('THOUSAND_SEPARATOR', ',');
define('DECIMAL_SEPARATOR', '.');

// Códigos de erro da API
define('ERROR_VALIDATION', 'VALIDATION_ERROR');
define('ERROR_AUTHENTICATION', 'AUTHENTICATION_ERROR');
define('ERROR_AUTHORIZATION', 'AUTHORIZATION_ERROR');
define('ERROR_NOT_FOUND', 'NOT_FOUND_ERROR');
define('ERROR_SERVER', 'SERVER_ERROR');
define('ERROR_RATE_LIMIT', 'RATE_LIMIT_ERROR');
define('ERROR_SYNC', 'SYNC_ERROR');

// Headers da API
define('HEADER_TOTAL_COUNT', 'X-Total-Count');
define('HEADER_PAGE_COUNT', 'X-Page-Count');
define('HEADER_CURRENT_PAGE', 'X-Current-Page');
define('HEADER_RATE_LIMIT', 'X-Rate-Limit-Remaining');

// Configurações específicas do ambiente
$environment = $_ENV['APP_ENV'] ?? 'development';

if ($environment === 'production') {
    define('DEBUG_MODE', false);
    define('LOG_LEVEL', LOG_LEVEL_ERROR);
    define('CACHE_TTL', 3600); // 1 hora
} else {
    define('DEBUG_MODE', true);
    define('LOG_LEVEL', LOG_LEVEL_DEBUG);
    define('CACHE_TTL', 60); // 1 minuto
}

// Array com todas as constantes para facilitar acesso
return [
    'pricing' => [
        'water_price_per_m3' => WATER_PRICE_PER_M3,
        'minimum_monthly_fee' => MINIMUM_MONTHLY_FEE,
        'connection_fee' => CONNECTION_FEE
    ],
    'payment_statuses' => [
        PAYMENT_STATUS_PENDING,
        PAYMENT_STATUS_PAID, 
        PAYMENT_STATUS_OVERDUE,
        PAYMENT_STATUS_PARTIAL
    ],
    'payment_methods' => [
        PAYMENT_METHOD_CASH,
        PAYMENT_METHOD_BANK_TRANSFER,
        PAYMENT_METHOD_MOBILE_MONEY,
        PAYMENT_METHOD_CHECK,
        PAYMENT_METHOD_OTHER
    ],
    'user_roles' => [
        USER_ROLE_ADMIN,
        USER_ROLE_CASHIER,
        USER_ROLE_FIELD_OPERATOR
    ],
    'sync_statuses' => [
        SYNC_STATUS_PENDING,
        SYNC_STATUS_SUCCESS,
        SYNC_STATUS_FAILED
    ]
];