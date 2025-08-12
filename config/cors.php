<?php
/**
 * VitalH2X API - Configuração CORS
 * 
 * Configurações de Cross-Origin Resource Sharing para comunicação
 * segura entre a API PHP e o app Flutter
 */

return [
    // Domínios permitidos - produção e desenvolvimento
    'allowed_origins' => [
        'http://localhost:3000',     // Flutter Web dev
        'http://127.0.0.1:3000',    // Flutter Web dev alternativo
        'https://app.vitalh2x.com', // Produção (quando deployado)
        'capacitor://localhost',     // Capacitor (apps mobile)
        'ionic://localhost',         // Ionic (se usado)
        'http://localhost',          // Desenvolvimento Flutter
        'https://localhost'          // Desenvolvimento Flutter HTTPS
    ],
    
    // Métodos HTTP permitidos
    'allowed_methods' => [
        'GET',
        'POST', 
        'PUT',
        'DELETE',
        'OPTIONS',
        'PATCH'
    ],
    
    // Headers permitidos nas requisições
    'allowed_headers' => [
        'Content-Type',
        'Authorization',
        'Accept',
        'Origin',
        'X-Requested-With',
        'X-Auth-Token',
        'X-Api-Key'
    ],
    
    // Headers expostos para o cliente
    'exposed_headers' => [
        'X-Total-Count',
        'X-Page-Count', 
        'X-Current-Page',
        'X-Rate-Limit-Remaining'
    ],
    
    // Permitir credenciais (cookies, headers de auth)
    'supports_credentials' => true,
    
    // Cache de preflight em segundos (24 horas)
    'max_age' => 86400,
    
    // Configurações específicas por ambiente
    'environment' => [
        'development' => [
            'allow_all_origins' => false, // Manter segurança mesmo em dev
            'debug_cors' => true
        ],
        'production' => [
            'allow_all_origins' => false,
            'debug_cors' => false,
            'strict_origin_check' => true
        ]
    ],
    
    // Headers de segurança adicionais
    'security_headers' => [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'X-XSS-Protection' => '1; mode=block',
        'Referrer-Policy' => 'strict-origin-when-cross-origin'
    ]
];