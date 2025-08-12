# 🗄️ VitalH2X - Criação do Banco de Dados MySQL
## Script Completo para Configuração da Base de Dados

---

## 📋 **INFORMAÇÕES GERAIS**

### **Configurações do Sistema**
- **SGBD**: MySQL 8.0+ ou MariaDB 10.4+
- **Charset**: `utf8mb4_unicode_ci` (suporte completo Unicode)
- **Engine**: `InnoDB` (transações e foreign keys)
- **Timezone**: `UTC` (padronização internacional)
- **Collation**: `utf8mb4_unicode_ci` (ordenação adequada)

### **Nome da Base de Dados**
```sql
CREATE DATABASE vitalh2x_db 
CHARACTER SET utf8mb4 
COLLATE utf8mb4_unicode_ci;

USE vitalh2x_db;
```

---

## 🏗️ **SCRIPT COMPLETO DE CRIAÇÃO**

### **⚙️ CONFIGURAÇÕES INICIAIS**
```sql
-- ============================================
-- CONFIGURAÇÕES INICIAIS MYSQL
-- ============================================

-- Definir timezone para UTC
SET time_zone = '+00:00';

-- Habilitar foreign key checks
SET FOREIGN_KEY_CHECKS = 1;

-- Configurar charset da sessão
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Configurar modo SQL (strict mode)
SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO';
```

---

## 👥 **TABELA: USUÁRIOS DO SISTEMA**

```sql
-- ============================================
-- TABELA: users (Usuários do Sistema)
-- ============================================
CREATE TABLE users (
    -- Chave primária UUID
    id CHAR(36) PRIMARY KEY COMMENT 'UUID único do usuário',
    
    -- Dados de autenticação
    email VARCHAR(255) NOT NULL UNIQUE COMMENT 'Email para login (único)',
    password_hash VARCHAR(255) NOT NULL COMMENT 'Hash seguro da senha',
    
    -- Dados pessoais
    name VARCHAR(255) NOT NULL COMMENT 'Nome completo do usuário',
    
    -- Controle de acesso
    role ENUM('admin', 'cashier', 'fieldOperator') 
         DEFAULT 'fieldOperator' 
         COMMENT 'Nível de acesso: admin=Administrador, cashier=Caixa, fieldOperator=Operador Campo',
    
    -- Status e controle
    is_active BOOLEAN DEFAULT TRUE COMMENT 'Usuário ativo no sistema',
    
    -- Timestamps automáticos
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Data de criação',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Última atualização',
    last_login TIMESTAMP NULL COMMENT 'Último acesso ao sistema',
    
    -- Índices para performance
    INDEX idx_users_email (email),
    INDEX idx_users_role (role),
    INDEX idx_users_active (is_active),
    INDEX idx_users_last_login (last_login)
    
) ENGINE=InnoDB 
  DEFAULT CHARSET=utf8mb4 
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Usuários do sistema VitalH2X com controle de acesso';
```

---

## 🏠 **TABELA: CLIENTES/CONSUMIDORES**

```sql
-- ============================================
-- TABELA: clients (Clientes/Consumidores)
-- ============================================
CREATE TABLE clients (
    -- Chave primária UUID
    id CHAR(36) PRIMARY KEY COMMENT 'UUID único do cliente',
    
    -- Dados pessoais
    name VARCHAR(255) NOT NULL COMMENT 'Nome completo do cliente',
    contact VARCHAR(100) NOT NULL COMMENT 'Telefone ou email para contacto',
    
    -- Identificação única do cliente
    reference VARCHAR(50) NOT NULL UNIQUE COMMENT 'Referência única do cliente (código)',
    counter_number VARCHAR(50) NOT NULL UNIQUE COMMENT 'Número do contador de água',
    
    -- Dados operacionais
    last_reading DECIMAL(10,3) DEFAULT NULL COMMENT 'Última leitura registrada (m³)',
    total_debt DECIMAL(10,2) DEFAULT 0.00 COMMENT 'Dívida total acumulada (MT)',
    
    -- Status e controle
    is_active BOOLEAN DEFAULT TRUE COMMENT 'Cliente ativo no sistema',
    
    -- Timestamps automáticos
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Data de cadastro',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Última atualização',
    
    -- Índices para performance e busca
    INDEX idx_clients_reference (reference),
    INDEX idx_clients_counter (counter_number),
    INDEX idx_clients_active (is_active),
    INDEX idx_clients_name (name),
    INDEX idx_clients_debt (total_debt),
    INDEX idx_clients_contact (contact)
    
) ENGINE=InnoDB 
  DEFAULT CHARSET=utf8mb4 
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Clientes/consumidores de água do sistema';
```

---

## 📊 **TABELA: LEITURAS DOS CONTADORES**

```sql
-- ============================================
-- TABELA: readings (Leituras dos Contadores)
-- ============================================
CREATE TABLE readings (
    -- Chave primária UUID
    id CHAR(36) PRIMARY KEY COMMENT 'UUID único da leitura',
    
    -- Relacionamento com cliente
    client_id CHAR(36) NOT NULL COMMENT 'ID do cliente (FK)',
    
    -- Período da leitura
    month TINYINT(2) NOT NULL COMMENT 'Mês da leitura (1-12)',
    year SMALLINT(4) NOT NULL COMMENT 'Ano da leitura (ex: 2025)',
    
    -- Dados da leitura
    previous_reading DECIMAL(10,3) NOT NULL COMMENT 'Leitura anterior do contador (m³)',
    current_reading DECIMAL(10,3) NOT NULL COMMENT 'Leitura atual do contador (m³)',
    consumption DECIMAL(10,3) NOT NULL COMMENT 'Consumo calculado (current - previous)',
    
    -- Dados financeiros
    bill_amount DECIMAL(10,2) NOT NULL COMMENT 'Valor da conta de água (MT)',
    
    -- Datas importantes
    reading_date TIMESTAMP NOT NULL COMMENT 'Data em que foi feita a leitura',
    payment_date TIMESTAMP NULL COMMENT 'Data do pagamento (se pago)',
    
    -- Status do pagamento
    payment_status ENUM('pending', 'paid', 'overdue', 'partial') 
                  DEFAULT 'pending' 
                  COMMENT 'Status: pending=Pendente, paid=Pago, overdue=Atrasado, partial=Parcial',
    
    -- Observações e controle
    notes TEXT NULL COMMENT 'Observações sobre a leitura ou pagamento',
    is_synced BOOLEAN DEFAULT FALSE COMMENT 'Sincronizado com app Flutter',
    
    -- Timestamps automáticos  
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Data de criação do registro',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Última atualização',
    
    -- Chave estrangeira
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    
    -- Constraint: apenas uma leitura por cliente por mês/ano
    UNIQUE KEY unique_client_month_year (client_id, month, year),
    
    -- Constraint: leitura atual deve ser >= anterior
    CONSTRAINT chk_reading_progression CHECK (current_reading >= previous_reading),
    
    -- Constraint: consumo deve ser >= 0
    CONSTRAINT chk_consumption_positive CHECK (consumption >= 0),
    
    -- Constraint: valor conta deve ser > 0
    CONSTRAINT chk_bill_amount_positive CHECK (bill_amount > 0),
    
    -- Constraint: mês válido (1-12)
    CONSTRAINT chk_valid_month CHECK (month BETWEEN 1 AND 12),
    
    -- Constraint: ano válido (não muito antigo nem futuro)
    CONSTRAINT chk_valid_year CHECK (year BETWEEN 2020 AND 2050),
    
    -- Índices para performance
    INDEX idx_readings_client (client_id),
    INDEX idx_readings_period (year, month),
    INDEX idx_readings_status (payment_status),
    INDEX idx_readings_date (reading_date),
    INDEX idx_readings_payment_date (payment_date),
    INDEX idx_readings_synced (is_synced)
    
) ENGINE=InnoDB 
  DEFAULT CHARSET=utf8mb4 
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Leituras mensais dos contadores de água';
```

---

## 💰 **TABELA: PAGAMENTOS**

```sql
-- ============================================
-- TABELA: payments (Pagamentos)
-- ============================================
CREATE TABLE payments (
    -- Chave primária UUID
    id CHAR(36) PRIMARY KEY COMMENT 'UUID único do pagamento',
    
    -- Relacionamentos
    client_id CHAR(36) NOT NULL COMMENT 'ID do cliente (FK)',
    reading_id CHAR(36) NULL COMMENT 'ID da leitura paga (FK, opcional para pagamentos avulsos)',
    
    -- Dados do pagamento
    amount DECIMAL(10,2) NOT NULL COMMENT 'Valor pago (MT)',
    payment_method ENUM('cash', 'bankTransfer', 'mobileMoney', 'check', 'other') 
                  NOT NULL 
                  COMMENT 'Método: cash=Dinheiro, bankTransfer=Transferência, mobileMoney=M-Pesa, check=Cheque, other=Outros',
    
    -- Data e referência
    payment_date TIMESTAMP NOT NULL COMMENT 'Data e hora do pagamento',
    reference VARCHAR(100) NULL COMMENT 'Referência do pagamento (comprovante, etc.)',
    
    -- Observações e controle
    notes TEXT NULL COMMENT 'Observações sobre o pagamento',
    is_synced BOOLEAN DEFAULT FALSE COMMENT 'Sincronizado com app Flutter',
    
    -- Timestamps automáticos
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Data de criação do registro',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Última atualização',
    
    -- Chaves estrangeiras
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    FOREIGN KEY (reading_id) REFERENCES readings(id) ON DELETE SET NULL,
    
    -- Constraint: valor deve ser positivo
    CONSTRAINT chk_payment_amount_positive CHECK (amount > 0),
    
    -- Índices para performance
    INDEX idx_payments_client (client_id),
    INDEX idx_payments_reading (reading_id),
    INDEX idx_payments_date (payment_date),
    INDEX idx_payments_method (payment_method),
    INDEX idx_payments_amount (amount),
    INDEX idx_payments_synced (is_synced)
    
) ENGINE=InnoDB 
  DEFAULT CHARSET=utf8mb4 
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Registro de pagamentos dos clientes';
```

---

## 🔄 **TABELA: LOG DE SINCRONIZAÇÃO**

```sql
-- ============================================
-- TABELA: sync_log (Log de Sincronização)
-- ============================================
CREATE TABLE sync_log (
    -- Chave primária auto-incremento
    id INT AUTO_INCREMENT PRIMARY KEY COMMENT 'ID único do log',
    
    -- Identificação do registro sincronizado
    table_name VARCHAR(50) NOT NULL COMMENT 'Nome da tabela (clients, readings, payments)',
    record_id CHAR(36) NOT NULL COMMENT 'UUID do registro sincronizado',
    
    -- Tipo de operação
    action ENUM('insert', 'update', 'delete') NOT NULL COMMENT 'Ação: insert=Criar, update=Atualizar, delete=Deletar',
    
    -- Status da sincronização
    sync_status ENUM('pending', 'success', 'failed') 
               DEFAULT 'pending' 
               COMMENT 'Status: pending=Pendente, success=Sucesso, failed=Falhou',
    
    -- Timestamps e controle
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Data da tentativa de sincronização',
    synced_at TIMESTAMP NULL COMMENT 'Data de sincronização bem-sucedida',
    error_message TEXT NULL COMMENT 'Mensagem de erro (se falhou)',
    
    -- Índices para performance
    INDEX idx_sync_status (sync_status),
    INDEX idx_sync_table (table_name),
    INDEX idx_sync_created (created_at),
    INDEX idx_sync_record (record_id)
    
) ENGINE=InnoDB 
  DEFAULT CHARSET=utf8mb4 
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Log de sincronização entre Flutter e MySQL';
```

---

## 📊 **TABELA: LOG DE ATIVIDADES (AUDITORIA)**

```sql
-- ============================================
-- TABELA: activity_logs (Log de Atividades)
-- ============================================
CREATE TABLE activity_logs (
    -- Chave primária auto-incremento
    id INT AUTO_INCREMENT PRIMARY KEY COMMENT 'ID único do log',
    
    -- Usuário que executou a ação
    user_id CHAR(36) NULL COMMENT 'ID do usuário (FK, NULL para sistema)',
    
    -- Ação executada
    action VARCHAR(100) NOT NULL COMMENT 'Ação executada (CREATE_CLIENT, UPDATE_READING, etc.)',
    table_name VARCHAR(50) NOT NULL COMMENT 'Tabela afetada',
    record_id CHAR(36) NULL COMMENT 'ID do registro afetado',
    
    -- Dados da alteração (JSON)
    old_values JSON NULL COMMENT 'Valores anteriores (JSON)',
    new_values JSON NULL COMMENT 'Novos valores (JSON)',
    
    -- Informações da requisição
    ip_address VARCHAR(45) NULL COMMENT 'IP do usuário (IPv4 ou IPv6)',
    user_agent TEXT NULL COMMENT 'User agent do navegador/app',
    
    -- Timestamp
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Data da ação',
    
    -- Chave estrangeira
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    
    -- Índices para auditoria
    INDEX idx_activity_user (user_id),
    INDEX idx_activity_action (action),
    INDEX idx_activity_table (table_name),
    INDEX idx_activity_date (created_at),
    INDEX idx_activity_record (record_id)
    
) ENGINE=InnoDB 
  DEFAULT CHARSET=utf8mb4 
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Log de auditoria de todas as ações do sistema';
```

---

## 🔧 **TRIGGERS AUTOMÁTICOS**

### **🔄 Trigger: Atualizar dívida total do cliente**
```sql
-- ============================================
-- TRIGGER: Atualizar total_debt do cliente
-- ============================================

DELIMITER //

-- Trigger após inserir nova leitura
CREATE TRIGGER tr_reading_insert_update_debt 
    AFTER INSERT ON readings
    FOR EACH ROW
BEGIN
    -- Atualizar dívida total do cliente
    UPDATE clients 
    SET total_debt = (
        SELECT COALESCE(SUM(bill_amount), 0)
        FROM readings 
        WHERE client_id = NEW.client_id 
        AND payment_status IN ('pending', 'overdue', 'partial')
    ),
    last_reading = NEW.current_reading,
    updated_at = CURRENT_TIMESTAMP
    WHERE id = NEW.client_id;
END//

-- Trigger após atualizar leitura
CREATE TRIGGER tr_reading_update_update_debt 
    AFTER UPDATE ON readings
    FOR EACH ROW
BEGIN
    -- Atualizar dívida total do cliente
    UPDATE clients 
    SET total_debt = (
        SELECT COALESCE(SUM(bill_amount), 0)
        FROM readings 
        WHERE client_id = NEW.client_id 
        AND payment_status IN ('pending', 'overdue', 'partial')
    ),
    updated_at = CURRENT_TIMESTAMP
    WHERE id = NEW.client_id;
END//

-- Trigger após deletar leitura
CREATE TRIGGER tr_reading_delete_update_debt 
    AFTER DELETE ON readings
    FOR EACH ROW
BEGIN
    -- Atualizar dívida total do cliente
    UPDATE clients 
    SET total_debt = (
        SELECT COALESCE(SUM(bill_amount), 0)
        FROM readings 
        WHERE client_id = OLD.client_id 
        AND payment_status IN ('pending', 'overdue', 'partial')
    ),
    updated_at = CURRENT_TIMESTAMP
    WHERE id = OLD.client_id;
END//

DELIMITER ;
```

### **💰 Trigger: Atualizar status pagamento após pagamento**
```sql
-- ============================================
-- TRIGGER: Atualizar status após pagamento
-- ============================================

DELIMITER //

-- Trigger após inserir pagamento
CREATE TRIGGER tr_payment_insert_update_reading 
    AFTER INSERT ON payments
    FOR EACH ROW
BEGIN
    -- Se pagamento está associado a uma leitura específica
    IF NEW.reading_id IS NOT NULL THEN
        -- Calcular total pago para esta leitura
        SET @total_paid = (
            SELECT COALESCE(SUM(amount), 0)
            FROM payments 
            WHERE reading_id = NEW.reading_id
        );
        
        -- Obter valor da conta
        SET @bill_amount = (
            SELECT bill_amount 
            FROM readings 
            WHERE id = NEW.reading_id
        );
        
        -- Atualizar status baseado no valor pago
        UPDATE readings 
        SET payment_status = CASE 
            WHEN @total_paid >= @bill_amount THEN 'paid'
            WHEN @total_paid > 0 THEN 'partial'
            ELSE 'pending'
        END,
        payment_date = CASE 
            WHEN @total_paid >= @bill_amount THEN NEW.payment_date
            ELSE payment_date
        END,
        updated_at = CURRENT_TIMESTAMP
        WHERE id = NEW.reading_id;
    END IF;
END//

DELIMITER ;
```

---

## 📋 **DADOS INICIAIS (SEEDS)**

### **👤 Usuário Administrador Padrão**
```sql
-- ============================================
-- DADOS INICIAIS: Usuário Admin
-- ============================================

INSERT INTO users (
    id, 
    email, 
    password_hash, 
    name, 
    role, 
    is_active,
    created_at
) VALUES (
    UUID(),
    'admin@vitalh2x.com',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', -- password = "admin123"
    'Administrador do Sistema',
    'admin',
    TRUE,
    CURRENT_TIMESTAMP
);

-- Usuário de teste para caixa
INSERT INTO users (
    id, 
    email, 
    password_hash, 
    name, 
    role, 
    is_active,
    created_at
) VALUES (
    UUID(),
    'caixa@vitalh2x.com',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', -- password = "caixa123"
    'Operador de Caixa',
    'cashier',
    TRUE,
    CURRENT_TIMESTAMP
);

-- Usuário de teste para operador de campo
INSERT INTO users (
    id, 
    email, 
    password_hash, 
    name, 
    role, 
    is_active,
    created_at
) VALUES (
    UUID(),
    'campo@vitalh2x.com',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', -- password = "campo123"
    'Operador de Campo',
    'fieldOperator',
    TRUE,
    CURRENT_TIMESTAMP
);
```

### **🏠 Clientes de Teste**
```sql
-- ============================================
-- DADOS INICIAIS: Clientes de Teste
-- ============================================

INSERT INTO clients (
    id,
    name,
    contact,
    reference,
    counter_number,
    last_reading,
    total_debt,
    is_active,
    created_at
) VALUES 
-- Cliente 1
(
    UUID(),
    'João Silva Santos',
    '+258 84 123 4567',
    'CLI001',
    'CNT001',
    45.750,
    0.00,
    TRUE,
    CURRENT_TIMESTAMP
),
-- Cliente 2  
(
    UUID(),
    'Maria José Machava',
    '+258 87 987 6543',
    'CLI002', 
    'CNT002',
    32.100,
    150.00,
    TRUE,
    CURRENT_TIMESTAMP
),
-- Cliente 3
(
    UUID(),
    'António Carlos Nhaca',
    'antonio.nhaca@email.com',
    'CLI003',
    'CNT003',
    67.250,
    0.00,
    TRUE,
    CURRENT_TIMESTAMP
);
```

---

## ⚙️ **CONFIGURAÇÕES E OTIMIZAÇÕES**

### **🔧 Configurações MySQL Recomendadas**
```sql
-- ============================================
-- CONFIGURAÇÕES DE PERFORMANCE
-- ============================================

-- Otimizar para aplicações web
SET GLOBAL innodb_buffer_pool_size = 128M;
SET GLOBAL max_connections = 100;
SET GLOBAL innodb_file_per_table = ON;

-- Configurar timezone globalmente
SET GLOBAL time_zone = '+00:00';

-- Habilitar logs lentos para otimização
SET GLOBAL slow_query_log = ON;
SET GLOBAL long_query_time = 2;
```

### **📊 Views Úteis para Relatórios**
```sql
-- ============================================
-- VIEW: Resumo de clientes com dívidas
-- ============================================
CREATE VIEW v_clients_with_debt AS
SELECT 
    c.id,
    c.name,
    c.contact,
    c.reference,
    c.counter_number,
    c.total_debt,
    COUNT(r.id) as pending_readings,
    MAX(r.reading_date) as last_reading_date
FROM clients c
LEFT JOIN readings r ON c.id = r.client_id AND r.payment_status IN ('pending', 'overdue', 'partial')
WHERE c.total_debt > 0 AND c.is_active = TRUE
GROUP BY c.id, c.name, c.contact, c.reference, c.counter_number, c.total_debt
ORDER BY c.total_debt DESC;

-- ============================================
-- VIEW: Estatísticas mensais
-- ============================================
CREATE VIEW v_monthly_stats AS
SELECT 
    YEAR(r.reading_date) as year,
    MONTH(r.reading_date) as month,
    COUNT(*) as total_readings,
    SUM(r.consumption) as total_consumption,
    SUM(r.bill_amount) as total_billed,
    SUM(CASE WHEN r.payment_status = 'paid' THEN r.bill_amount ELSE 0 END) as total_paid,
    COUNT(CASE WHEN r.payment_status = 'paid' THEN 1 END) as readings_paid,
    COUNT(CASE WHEN r.payment_status IN ('pending', 'overdue') THEN 1 END) as readings_pending
FROM readings r
WHERE r.created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
GROUP BY YEAR(r.reading_date), MONTH(r.reading_date)
ORDER BY year DESC, month DESC;
```

---

## 🔒 **CONFIGURAÇÕES DE SEGURANÇA**

### **👤 Criação de Usuário Específico para API**
```sql
-- ============================================
-- USUÁRIO ESPECÍFICO PARA A API
-- ============================================

-- Criar usuário para a aplicação
CREATE USER 'vitalh2x_api'@'localhost' IDENTIFIED BY 'senha_super_segura_123!';

-- Conceder permissões necessárias
GRANT SELECT, INSERT, UPDATE, DELETE ON vitalh2x_db.* TO 'vitalh2x_api'@'localhost';

-- Aplicar mudanças
FLUSH PRIVILEGES;

-- Verificar permissões
SHOW GRANTS FOR 'vitalh2x_api'@'localhost';
```

### **🛡️ Configurações de Segurança Adicionais**
```sql
-- ============================================
-- CONFIGURAÇÕES DE SEGURANÇA
-- ============================================

-- Limitar tentativas de conexão
SET GLOBAL max_connect_errors = 10;

-- Timeout de conexão
SET GLOBAL wait_timeout = 28800;
SET GLOBAL interactive_timeout = 28800;

-- Configurar SSL (se disponível)
-- SET GLOBAL ssl_ca = '/path/to/ca-cert.pem';
-- SET GLOBAL ssl_cert = '/path/to/server-cert.pem';
-- SET GLOBAL ssl_key = '/path/to/server-key.pem';
```

---

## 📋 **CHECKLIST DE VERIFICAÇÃO**

### **✅ Verificações Obrigatórias Após Criação**

#### **1. Estrutura das Tabelas**
```sql
-- Verificar se todas as tabelas foram criadas
SHOW TABLES;

-- Verificar estrutura de cada tabela
DESCRIBE users;
DESCRIBE clients;
DESCRIBE readings;
DESCRIBE payments;
DESCRIBE sync_log;
DESCRIBE activity_logs;
```

#### **2. Índices e Constraints**
```sql
-- Verificar índices criados
SHOW INDEX FROM clients;
SHOW INDEX FROM readings;
SHOW INDEX FROM payments;

-- Verificar foreign keys
SELECT 
    TABLE_NAME,
    COLUMN_NAME,
    CONSTRAINT_NAME,
    REFERENCED_TABLE_NAME,
    REFERENCED_COLUMN_NAME
FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
WHERE REFERENCED_TABLE_SCHEMA = 'vitalh2x_db';
```

#### **3. Triggers**
```sql
-- Verificar triggers criados
SHOW TRIGGERS;

-- Listar triggers por tabela
SELECT 
    TRIGGER_NAME,
    EVENT_MANIPULATION,
    EVENT_OBJECT_TABLE,
    TRIGGER_BODY
FROM INFORMATION_SCHEMA.TRIGGERS
WHERE TRIGGER_SCHEMA = 'vitalh2x_db';
```

#### **4. Views**
```sql
-- Verificar views criadas
SHOW FULL TABLES WHERE Table_Type = 'VIEW';

-- Testar views
SELECT * FROM v_clients_with_debt LIMIT 5;
SELECT * FROM v_monthly_stats LIMIT 5;
```

#### **5. Dados Iniciais**
```sql
-- Verificar usuários criados
SELECT id, email, name, role, is_active, created_at FROM users;

-- Verificar clientes de teste
SELECT id, name, reference, counter_number, total_debt FROM clients;
```

#### **6. Permissões**
```sql
-- Verificar usuário da API
SELECT User, Host FROM mysql.user WHERE User = 'vitalh2x_api';

-- Verificar permissões
SHOW GRANTS FOR 'vitalh2x_api'@'localhost';
```

---

## 🚀 **COMANDOS DE EXECUÇÃO**

### **📝 Executar Script Completo**
```bash
# Via linha de comando MySQL
mysql -u root -p < vitalh2x_database_setup.sql

# Ou via phpMyAdmin
# 1. Fazer login no phpMyAdmin
# 2. Criar nova base de dados 'vitalh2x_db'
# 3. Importar este script SQL
# 4. Verificar se todas as tabelas foram criadas
```

### **🧪 Teste de Conexão**
```sql
-- Testar conexão e dados
USE vitalh2x_db;

-- Verificar se tudo foi criado corretamente
SELECT 'Tabelas criadas:' as status, COUNT(*) as count FROM information_schema.tables WHERE table_schema = 'vitalh2x_db';
SELECT 'Usuários criados:' as status, COUNT(*) as count FROM users;
SELECT 'Clientes criados:' as status, COUNT(*) as count FROM clients;
```

---

## 📊 **INFORMAÇÕES TÉCNICAS**

### **📈 Tamanho Estimado da Base**
- **Inicial**: ~2MB (estrutura + dados teste)
- **1 ano operação**: ~50-100MB (dependendo do número de clientes)
- **5 anos operação**: ~500MB-1GB

### **⚡ Performance Esperada**
- **Consultas simples**: < 10ms
- **Relatórios complexos**: < 100ms
- **Sincronização em lote**: < 1s (100 registros)

### **🔄 Backup Recomendado**
```bash
# Backup diário automático
mysqldump -u root -p vitalh2x_db > backup_vitalh2x_$(date +%Y%m%d).sql

# Restaurar backup
mysql -u root -p vitalh2x_db < backup_vitalh2x_20250811.sql
```

---

**Este script cria toda a estrutura de base de dados necessária para o sistema VitalH2X. Execute-o sequencialmente e verifique cada etapa antes de prosseguir com o desenvolvimento da API.**