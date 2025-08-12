<?php
/**
 * VitalH2X API - Configuração de Autenticação
 * 
 * Configurações para JWT tokens e sistema de autenticação
 * Baseado nos roles definidos no db.md: admin, cashier, fieldOperator
 */

return [
    // Configurações JWT
    'jwt' => [
        // Chave secreta para assinar tokens (deve ser alterada em produção)
        'secret' => $_ENV['JWT_SECRET'] ?? 'VitalH2X_Super_Secret_Key_2025_Change_In_Production',
        
        // Algoritmo de assinatura
        'algorithm' => 'HS256',
        
        // Tempo de expiração dos tokens (em segundos)
        'access_token_ttl' => 3600,      // 1 hora
        'refresh_token_ttl' => 604800,   // 7 dias
        
        // Issuer (quem emite o token)
        'issuer' => 'vitalh2x-api',
        
        // Audience (para quem é o token)
        'audience' => 'vitalh2x-app'
    ],
    
    // Configurações de refresh token
    'refresh' => [
        'enabled' => true,
        'blacklist_ttl' => 86400, // 24 horas para blacklist de tokens revogados
        'rotation' => true         // Gerar novo refresh token a cada uso
    ],
    
    // Roles e permissões do sistema (baseado no db.md)
    'roles' => [
        'admin' => [
            'name' => 'Administrador',
            'permissions' => [
                'users.*',      // Todas operações com usuários
                'clients.*',    // Todas operações com clientes
                'readings.*',   // Todas operações com leituras
                'payments.*',   // Todas operações com pagamentos
                'sync.*',       // Todas operações de sincronização
                'reports.*'     // Todos relatórios
            ]
        ],
        'cashier' => [
            'name' => 'Operador de Caixa', 
            'permissions' => [
                'clients.read',       // Visualizar clientes
                'clients.search',     // Buscar clientes
                'readings.read',      // Visualizar leituras
                'readings.search',    // Buscar leituras
                'payments.create',    // Processar pagamentos
                'payments.read',      // Visualizar pagamentos
                'payments.update',    // Atualizar pagamentos
                'reports.financial'   // Relatórios financeiros
            ]
        ],
        'fieldOperator' => [
            'name' => 'Operador de Campo',
            'permissions' => [
                'clients.read',       // Visualizar clientes
                'clients.search',     // Buscar clientes
                'readings.create',    // Criar leituras
                'readings.read',      // Visualizar leituras
                'readings.update',    // Atualizar leituras
                'sync.*'             // Sincronização offline/online
            ]
        ]
    ],
    
    // Configurações de segurança
    'security' => [
        // Máximo de tentativas de login por IP
        'max_login_attempts' => 5,
        
        // Tempo de bloqueio após tentativas excessivas (em segundos)
        'lockout_duration' => 900, // 15 minutos
        
        // Requer HTTPS em produção
        'require_https' => $_ENV['APP_ENV'] === 'production',
        
        // Headers de segurança para tokens
        'token_headers' => [
            'Authorization',  // Bearer token
            'X-Auth-Token'   // Token alternativo
        ]
    ],
    
    // Configurações de password hashing
    'password' => [
        'algorithm' => PASSWORD_ARGON2ID,
        'options' => [
            'memory_cost' => 65536, // 64 MB
            'time_cost' => 4,       // 4 iterations  
            'threads' => 3          // 3 threads
        ]
    ],
    
    // Configurações de sessão (se necessário)
    'session' => [
        'driver' => 'database', // Armazenar sessões na BD
        'lifetime' => 120,      // 2 horas em minutos
        'expire_on_close' => false
    ],
    
    // Endpoints que não requerem autenticação
    'public_routes' => [
        'POST:/api/auth/login',
        'POST:/api/auth/refresh',
        'OPTIONS:*' // Requisições OPTIONS para CORS
    ]
];