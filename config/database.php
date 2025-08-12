<?php
/**
 * VitalH2X API - Configuração de Base de Dados
 * 
 * Configurações para conexão MySQL baseadas no arquivo db.md
 * Base de dados: vitalh2x_db
 * Charset: utf8mb4_unicode_ci
 * Engine: InnoDB
 */

return [
    // Configurações principais da base de dados
    'host' => $_ENV['DB_HOST'] ?? 'localhost',
    'port' => $_ENV['DB_PORT'] ?? 3306,
    'database' => $_ENV['DB_DATABASE'] ?? 'vitalh2x_db',
    'username' => $_ENV['DB_USERNAME'] ?? 'root',
    'password' => $_ENV['DB_PASSWORD'] ?? '',
    
    // Configurações de charset e collation
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
    
    // Configurações MySQL específicas
    'options' => [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
    ],
    
    // Pool de conexões - configurações para performance
    'pool' => [
        'max_connections' => 10,
        'min_connections' => 2,
        'connection_timeout' => 30,
        'idle_timeout' => 600
    ],
    
    // Timezone da base de dados (UTC conforme db.md)
    'timezone' => '+00:00',
    
    // Configurações de retry para falhas de conexão
    'retry' => [
        'attempts' => 3,
        'delay' => 100 // milliseconds
    ],
    
    // Configurações de logging
    'logging' => [
        'enabled' => $_ENV['DB_LOGGING'] ?? false,
        'slow_query_threshold' => 1000 // milliseconds
    ]
];