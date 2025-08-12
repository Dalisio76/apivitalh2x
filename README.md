# 🚰 VitalH2X API - Sistema de Gestão de Água

API REST completa para gerenciamento de consumo de água com sincronização offline/online para aplicativo Flutter.

## 📋 Visão Geral

O **VitalH2X** é um sistema completo para gestão de:
- 👥 **Clientes** com contadores individuais
- 📊 **Leituras mensais** dos hidrômetros
- 💰 **Pagamentos** com múltiplos métodos
- 🔄 **Sincronização** offline/online Flutter ↔ MySQL
- 🔐 **Controle de usuários** com diferentes níveis de acesso

### 🏗️ Arquitetura
```
Flutter App (SQLite) ←→ API REST PHP ←→ MySQL Database
```

## 🚀 Instalação e Configuração

### Pré-requisitos
- PHP 8.0+
- MySQL 8.0+
- Apache/Nginx
- Composer

### 1. Instalação das Dependências
```bash
composer install
```

### 2. Configuração do Banco de Dados
```bash
# Criar banco de dados
mysql -u root -p -e "CREATE DATABASE vitalh2x_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# Importar estrutura (se disponível)
mysql -u root -p vitalh2x_db < database/schema.sql
```

### 3. Configuração dos Arquivos
Edite os arquivos de configuração em `/config/`:

**database.php**
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'vitalh2x_db');
define('DB_USER', 'seu_usuario');
define('DB_PASS', 'sua_senha');
```

**auth.php**
```php
define('JWT_SECRET', 'sua_chave_secreta_super_forte');
```

### 4. Configuração do Apache
Certifique-se de que o arquivo `.htaccess` está configurado corretamente e que o `mod_rewrite` está habilitado.

### 5. Teste da Instalação
```bash
# Executar script de teste
php test_endpoints.php

# Ou acesse no navegador
http://localhost/apivitalh2x/
```

## 📚 Documentação da API

### 🔐 Autenticação

#### Login
```http
POST /api/auth/login
Content-Type: application/json

{
    "username": "admin",
    "password": "sua_senha"
}
```

**Resposta:**
```json
{
    "success": true,
    "message": "Login realizado com sucesso",
    "data": {
        "token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
        "refresh_token": "refresh_token_aqui",
        "user": {
            "id": "uuid",
            "username": "admin",
            "role": "admin"
        }
    }
}
```

#### Usar Token
```http
GET /api/clients
Authorization: Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...
```

### 👥 Clientes

#### Listar Clientes
```http
GET /api/clients?page=1&per_page=10&active=true
Authorization: Bearer {token}
```

#### Criar Cliente
```http
POST /api/clients
Authorization: Bearer {token}
Content-Type: application/json

{
    "name": "João Silva",
    "address": "Rua das Flores, 123",
    "meter_number": "H2X001234",
    "phone": "(11) 99999-9999",
    "email": "joao@email.com",
    "city": "São Paulo",
    "state": "SP",
    "rate_type": "residential"
}
```

#### Obter Cliente
```http
GET /api/clients/{id}
Authorization: Bearer {token}
```

### 📊 Leituras

#### Criar Leitura
```http
POST /api/readings
Authorization: Bearer {token}
Content-Type: application/json

{
    "client_id": "uuid-do-cliente",
    "current_reading": 1250.5,
    "reading_date": "2024-01-15",
    "notes": "Leitura normal"
}
```

**O sistema calcula automaticamente:**
- Consumo (diferença da leitura anterior)
- Valor a cobrar (baseado na tarifa)
- Data de vencimento

#### Listar Leituras
```http
GET /api/readings?client_id={client_id}&status=pending
Authorization: Bearer {token}
```

### 💰 Pagamentos

#### Processar Pagamento
```http
POST /api/payments
Authorization: Bearer {token}
Content-Type: application/json

{
    "client_id": "uuid-do-cliente",
    "reading_id": "uuid-da-leitura",
    "amount_paid": 85.50,
    "payment_method": "cash",
    "payment_date": "2024-01-15"
}
```

**Métodos de pagamento suportados:**
- `cash` - Dinheiro
- `card` - Cartão
- `pix` - PIX
- `bank_transfer` - Transferência bancária
- `check` - Cheque

#### Gerar Recibo
```http
GET /api/payments/{payment_id}/receipt
Authorization: Bearer {token}
```

### 🔄 Sincronização

#### Iniciar Sincronização
```http
POST /api/sync/start
Authorization: Bearer {token}
Content-Type: application/json

{
    "device_id": "flutter_device_123",
    "sync_type": "incremental",
    "app_version": "1.0.0",
    "last_sync_date": "2024-01-15 10:00:00"
}
```

**Tipos de sincronização:**
- `full` - Sincronização completa
- `incremental` - Apenas dados modificados

#### Upload de Dados
```http
POST /api/sync/upload
Authorization: Bearer {token}
Content-Type: application/json

{
    "sync_id": "uuid-da-sync",
    "data": {
        "clients": [...],
        "readings": [...],
        "payments": [...]
    }
}
```

#### Finalizar Sincronização
```http
POST /api/sync/complete
Authorization: Bearer {token}
Content-Type: application/json

{
    "sync_id": "uuid-da-sync",
    "status": "completed"
}
```

## 🔧 Utilitários

### Calcular Valor
```http
POST /api/utils/calculate/amount
Content-Type: application/json

{
    "consumption": 25,
    "rate_type": "residential"
}
```

### Validar Hidrômetro
```http
POST /api/utils/validate/meter
Content-Type: application/json

{
    "meter_number": "H2X001234"
}
```

## 📊 Relatórios

### Dashboard
```http
GET /api/reports/dashboard
Authorization: Bearer {token}
```

### Relatório Financeiro
```http
GET /api/reports/financial/revenue?start_date=2024-01-01&end_date=2024-01-31
Authorization: Bearer {token}
```

## 🎯 Códigos de Status HTTP

| Código | Significado |
|--------|-------------|
| 200 | Sucesso |
| 201 | Criado com sucesso |
| 400 | Requisição inválida |
| 401 | Não autorizado (token inválido/ausente) |
| 403 | Acesso negado (sem permissão) |
| 404 | Recurso não encontrado |
| 409 | Conflito (dados duplicados) |
| 422 | Erro de validação |
| 429 | Limite de requisições excedido |
| 500 | Erro interno do servidor |

## 🔒 Segurança

### Autenticação JWT
- Tokens com expiração configurável
- Refresh tokens para renovação
- Blacklist de tokens revogados

### Rate Limiting
- Limite de requisições por IP
- Proteção contra ataques DDoS
- Auto-ban para IPs maliciosos

### Validação de Dados
- Sanitização automática de entradas
- Validação rigorosa de tipos de dados
- Proteção contra SQL Injection e XSS

### Logs de Auditoria
- Registro de todas as operações
- Logs de segurança para tentativas de invasão
- Rastreamento de atividades suspeitas

## 🧪 Testes

### Executar Testes Automatizados
```bash
php test_endpoints.php
```

### Teste Manual
```bash
# Verificar status da API
curl -X GET http://localhost/apivitalh2x/api/public/status

# Fazer login
curl -X POST http://localhost/apivitalh2x/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"username":"admin","password":"123456"}'

# Listar clientes
curl -X GET http://localhost/apivitalh2x/api/clients \
  -H "Authorization: Bearer {seu_token}"
```

## ⚡ Performance

### Otimizações Implementadas
- **Paginação** em todas as listagens
- **Cache** de queries frequentes  
- **Índices** otimizados no banco de dados
- **Compressão** de respostas JSON
- **Pool de conexões** MySQL

### Monitoramento
- Logs de performance para requisições lentas
- Métricas de uso de memória
- Estatísticas de tempo de resposta

## 🔄 Sincronização Offline

### Funcionalidades
- **Detecção de conflitos** automática
- **Resolução de conflitos** manual ou automática  
- **Validação de integridade** dos dados
- **Backup automático** antes da sincronização

### Fluxo de Sincronização
1. App Flutter detecta conectividade
2. Inicia sincronização com o servidor
3. Upload das alterações locais
4. Download das alterações do servidor
5. Resolução de conflitos (se houver)
6. Validação final dos dados
7. Confirmação da sincronização

## 🚀 Deploy em Produção

### Configurações de Produção

**1. Desabilitar Debug**
```php
define('DEBUG_MODE', false);
```

**2. Configurar HTTPS**
```apache
RewriteEngine On
RewriteCond %{HTTPS} !=on
RewriteRule ^(.*)$ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
```

**3. Configurar CORS para Flutter**
```php
$corsConfig['allowed_origins'] = [
    'https://app.vitalh2x.com',
    'capacitor://localhost'
];
```

**4. Configurar Backup Automático**
```bash
# Cron job para backup diário
0 2 * * * mysqldump -u root -p vitalh2x_db > /backups/vitalh2x_$(date +\%Y\%m\%d).sql
```

### Monitoramento
- Logs estruturados para análise
- Alertas para erros críticos
- Métricas de performance
- Monitoramento de espaço em disco

## 📞 Suporte

### Problemas Comuns

**1. Erro de Conexão com Banco**
- Verificar credenciais em `config/database.php`
- Confirmar que MySQL está rodando
- Verificar permissões do usuário

**2. Token JWT Inválido**
- Verificar se o token não expirou
- Confirmar chave secreta em `config/auth.php`
- Validar formato do header Authorization

**3. Rate Limit Excedido**
- Aguardar tempo de cooldown
- Verificar se IP não está em blacklist
- Contatar admin para whitelist

### Logs Importantes
```bash
# Logs da API
tail -f /var/log/apache2/error.log

# Logs do VitalH2X
tail -f storage/logs/api_*.log
```

## 📈 Roadmap

### Versão 1.1 (Próxima)
- [ ] Dashboard web completo
- [ ] Relatórios avançados em PDF
- [ ] Integração com gateways de pagamento
- [ ] Notificações push

### Versão 1.2 (Futura)
- [ ] Machine Learning para detecção de vazamentos
- [ ] API de terceiros para CEP/endereços
- [ ] Multi-tenancy (múltiplas empresas)
- [ ] Módulo de cobrança automatizada

---

## 👨‍💻 Desenvolvido por

**VitalH2X Team**
- API REST PHP com arquitetura robusta
- Integração Flutter nativa
- Sincronização offline/online avançada
- Sistema de segurança enterprise

Para suporte técnico, abra uma issue no repositório ou contate a equipe de desenvolvimento.

---

**🚰 VitalH2X - Gestão Inteligente de Água** 💧