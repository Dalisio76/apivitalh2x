# 📋 VitalH2X API - Estrutura do Projeto
## Sistema de Gestão de Água - API REST PHP + MySQL

---

## 📖 **VISÃO GERAL DO SISTEMA**

O **VitalH2X** é um sistema de gestão de consumo de água que permite:
- **Cadastro de clientes** com contadores individuais
- **Registro de leituras mensais** dos contadores
- **Processamento de pagamentos** com múltiplos métodos
- **Sincronização offline/online** entre app Flutter e servidor
- **Controle de usuários** com diferentes níveis de acesso

### **Arquitetura do Sistema**
```
Flutter App (SQLite) ←→ API REST PHP ←→ MySQL Database
```

---

## 🏗️ **ESTRUTURA COMPLETA DO PROJETO**

```
vitalh2x-api/
├── 📁 config/                         # Configurações do sistema
│   ├── database.php                   # Conexão MySQL + configurações BD
│   ├── cors.php                       # Headers CORS para Flutter
│   ├── auth.php                       # Configurações JWT e autenticação
│   └── constants.php                  # Constantes globais (preços, status)
│
├── 📁 core/                           # Classes fundamentais do sistema
│   ├── Database.php                   # Singleton conexão MySQL
│   ├── Router.php                     # Sistema roteamento API
│   ├── Response.php                   # Padronização respostas JSON
│   └── Validator.php                  # Validação e sanitização dados
│
├── 📁 models/                         # Modelos de dados (ORM simples)
│   ├── BaseModel.php                  # Modelo base com CRUD genérico
│   ├── Client.php                     # Modelo Cliente (consumidores)
│   ├── Reading.php                    # Modelo Leitura (registros mensais)
│   ├── Payment.php                    # Modelo Pagamento (transações)
│   ├── User.php                       # Modelo Usuário (sistema)
│   └── SyncLog.php                    # Modelo Log Sincronização
│
├── 📁 controllers/                    # Controladores da API REST
│   ├── BaseController.php             # Controller base com métodos comuns
│   ├── AuthController.php             # Autenticação (login/logout/refresh)
│   ├── ClientController.php           # CRUD Clientes + busca/estatísticas
│   ├── ReadingController.php          # CRUD Leituras + relatórios mensais
│   ├── PaymentController.php          # CRUD Pagamentos + processamento
│   └── SyncController.php             # Sincronização em lote Flutter↔MySQL
│
├── 📁 middleware/                     # Interceptadores de requisições
│   ├── AuthMiddleware.php             # Verificação JWT e permissões
│   ├── CorsMiddleware.php             # Headers CORS automáticos
│   ├── RateLimitMiddleware.php        # Limitação de requisições por IP
│   └── LogMiddleware.php              # Log automático de requisições
│
├── 📁 services/                       # Serviços de negócio (lógica complexa)
│   ├── AuthService.php                # Lógica autenticação e JWT
│   ├── ClientService.php              # Regras negócio clientes
│   ├── ReadingService.php             # Cálculos consumo e valores
│   ├── PaymentService.php             # Processamento pagamentos
│   └── SyncService.php                # Lógica sincronização dados
│
├── 📁 utils/                          # Utilitários e helpers
│   ├── JWT.php                        # Manipulação tokens JWT
│   ├── Logger.php                     # Sistema logs estruturados
│   ├── Helpers.php                    # Funções auxiliares gerais
│   └── ErrorHandler.php              # Tratamento global de erros
│
├── 📁 routes/                         # Definição de rotas
│   └── api.php                        # Todas as rotas da API REST
│
├── 📁 docs/                           # Documentação técnica
│   ├── endpoints.md                   # Lista completa de endpoints
│   ├── examples.md                    # Exemplos de uso da API
│   └── deployment.md                  # Guia de deploy e configuração
│
├── 📁 tests/ (opcional)               # Testes automatizados
│   ├── unit/                          # Testes unitários
│   └── integration/                   # Testes de integração
│
├── 📄 .htaccess                       # Configurações Apache (URL rewrite)
├── 📄 index.php                       # Ponto de entrada da API
├── 📄 composer.json                   # Dependências PHP (JWT, etc.)
└── 📄 README.md                       # Documentação principal
```

---

## 🚀 **IMPLEMENTAÇÃO POR FASES**

### **📋 FASE 1: CONFIGURAÇÃO BASE (Dias 1-2)**

#### **Passo 1.1: Criar estrutura de pastas**
```bash
mkdir -p vitalh2x-api/{config,core,models,controllers,middleware,services,utils,routes,docs,tests/{unit,integration}}
```

#### **Passo 1.2: Arquivos de configuração**
- [ ] **`config/database.php`** - Configurar conexão MySQL
- [ ] **`config/cors.php`** - Headers CORS para Flutter
- [ ] **`config/auth.php`** - Chaves JWT e configurações
- [ ] **`config/constants.php`** - Preço m³, status, enums

#### **Passo 1.3: Configurações Apache**
- [ ] **`.htaccess`** - URL rewrite e headers segurança
- [ ] **`composer.json`** - Dependências PHP (JWT)

#### **✅ Verificações Fase 1:**
- [ ] Estrutura de pastas criada
- [ ] Arquivos de configuração funcionais
- [ ] Composer instalado e dependências baixadas
- [ ] Teste de conexão MySQL funcionando

---

### **FASE 2: CLASSES FUNDAMENTAIS**

#### **Passo 2.1: Core do sistema**
- [ ] **`core/Database.php`** - Singleton MySQL com pool conexões
- [ ] **`core/Router.php`** - Sistema roteamento dinâmico
- [ ] **`core/Response.php`** - Padronização JSON responses
- [ ] **`core/Validator.php`** - Validação rigorosa dados

#### **Passo 2.2: Utilitários essenciais**
- [ ] **`utils/JWT.php`** - Geração/validação tokens
- [ ] **`utils/Logger.php`** - Sistema logs estruturados
- [ ] **`utils/ErrorHandler.php`** - Tratamento global erros
- [ ] **`utils/Helpers.php`** - Funções auxiliares

#### **✅ Verificações Fase 2:**
- [ ] Conexão database funcionando
- [ ] Sistema roteamento respondendo
- [ ] Respostas JSON padronizadas
- [ ] Logs sendo gravados corretamente

---

### ** FASE 3: MODELOS DE DADOS **

#### **Passo 3.1: Modelo base**
- [ ] **`models/BaseModel.php`** - CRUD genérico, timestamps, paginação

#### **Passo 3.2: Modelos específicos**
- [ ] **`models/User.php`** - Usuários sistema (admin/cashier/field_operator)
- [ ] **`models/Client.php`** - Clientes/consumidores água
- [ ] **`models/Reading.php`** - Leituras mensais contadores
- [ ] **`models/Payment.php`** - Pagamentos e transações
- [ ] **`models/SyncLog.php`** - Controle sincronização

#### **✅ Verificações Fase 3:**
- [ ] CRUD básico funcionando todos modelos
- [ ] Relacionamentos entre tabelas corretos
- [ ] Validações específicas implementadas
- [ ] Timestamps automáticos funcionando

---

### **FASE 4: AUTENTICAÇÃO E SEGURANÇA **

#### **Passo 4.1: Sistema autenticação**
- [ ] **`services/AuthService.php`** - Lógica autenticação
- [ ] **`controllers/AuthController.php`** - Endpoints auth
- [ ] **`middleware/AuthMiddleware.php`** - Verificação JWT

#### **Passo 4.2: Middlewares segurança**
- [ ] **`middleware/CorsMiddleware.php`** - Headers CORS
- [ ] **`middleware/RateLimitMiddleware.php`** - Limite requisições
- [ ] **`middleware/LogMiddleware.php`** - Log automático

#### **✅ Verificações Fase 4:**
- [ ] Login/logout funcionando
- [ ] JWT sendo gerado/validado
- [ ] CORS configurado para Flutter
- [ ] Rate limiting ativo

---

### **FASE 5: CONTROLADORES PRINCIPAIS **

#### **Passo 5.1: Controller base**
- [ ] **`controllers/BaseController.php`** - Métodos comuns

#### **Passo 5.2: Controllers específicos**
- [ ] **`controllers/ClientController.php`** - CRUD clientes
- [ ] **`controllers/ReadingController.php`** - CRUD leituras
- [ ] **`controllers/PaymentController.php`** - CRUD pagamentos
- [ ] **`controllers/SyncController.php`** - Sincronização

#### **✅ Verificações Fase 5:**
- [ ] Todos endpoints CRUD funcionando
- [ ] Validações de entrada implementadas
- [ ] Paginação funcionando
- [ ] Busca e filtros operacionais

---

### ** FASE 6: SERVIÇOS DE NEGÓCIO **

#### **Passo 6.1: Lógica de negócio**
- [ ] **`services/ClientService.php`** - Regras clientes
- [ ] **`services/ReadingService.php`** - Cálculos consumo
- [ ] **`services/PaymentService.php`** - Processamento pagamentos
- [ ] **`services/SyncService.php`** - Sincronização complexa

#### **✅ Verificações Fase 6:**
- [ ] Cálculos automáticos funcionando
- [ ] Regras de negócio implementadas
- [ ] Sincronização em lote operacional
- [ ] Validações complexas ativas

---

### ** FASE 7: ROTEAMENTO E INTEGRAÇÃO **

#### **Passo 7.1: Definição rotas**
- [ ] **`routes/api.php`** - Todas as rotas da API
- [ ] **`index.php`** - Bootstrap da aplicação

#### **Passo 7.2: Testes integração**
- [ ] Testar todos endpoints
- [ ] Validar fluxos completos
- [ ] Verificar performance

#### **✅ Verificações Fase 7:**
- [ ] Todas rotas respondendo
- [ ] Fluxos end-to-end funcionando
- [ ] Performance aceitável
- [ ] Logs completos e úteis

---

## 📊 **ENDPOINTS DA API**

### **🔐 Autenticação - `/api/auth/`**
```
POST   /api/auth/login          # Login usuário
POST   /api/auth/refresh        # Renovar token JWT  
POST   /api/auth/logout         # Logout seguro
GET    /api/auth/me             # Dados usuário atual
```

### **👥 Clientes - `/api/clients/`**
```
GET    /api/clients             # Listar clientes (paginado)
GET    /api/clients/{id}        # Cliente específico
POST   /api/clients             # Criar novo cliente
PUT    /api/clients/{id}        # Atualizar cliente
DELETE /api/clients/{id}        # Deletar cliente
GET    /api/clients/search      # Buscar por nome/referência
GET    /api/clients/with-debt   # Clientes com dívidas
GET    /api/clients/stats       # Estatísticas gerais
```

### **📊 Leituras - `/api/readings/`**
```
GET    /api/readings            # Listar leituras (paginado)
GET    /api/readings/{id}       # Leitura específica
POST   /api/readings            # Criar nova leitura
PUT    /api/readings/{id}       # Atualizar leitura
DELETE /api/readings/{id}       # Deletar leitura
GET    /api/readings/client/{clientId}  # Leituras por cliente
GET    /api/readings/monthly    # Estatísticas mensais
GET    /api/readings/pending    # Leituras pendentes pagamento
```

### **💰 Pagamentos - `/api/payments/`**
```
GET    /api/payments            # Listar pagamentos (paginado)
GET    /api/payments/{id}       # Pagamento específico
POST   /api/payments            # Processar novo pagamento
PUT    /api/payments/{id}       # Atualizar pagamento
DELETE /api/payments/{id}       # Deletar pagamento
GET    /api/payments/client/{clientId}  # Histórico por cliente
GET    /api/payments/stats      # Estatísticas financeiras
```

### **🔄 Sincronização - `/api/sync/`**
```
POST   /api/sync/bulk           # Sincronização em lote
GET    /api/sync/status         # Status sincronização
POST   /api/sync/client/{id}    # Sincronizar cliente específico
POST   /api/sync/reading/{id}   # Sincronizar leitura específica
POST   /api/sync/payment/{id}   # Sincronizar pagamento específico
```

---

## 🔧 **CONVENÇÕES E PADRÕES**

### **📝 Nomenclatura de Arquivos**
- **Classes PHP**: `PascalCase.php` (ex: `ClientController.php`)
- **Configurações**: `lowercase.php` (ex: `database.php`)
- **Rotas**: `lowercase.php` (ex: `api.php`)

### **🎯 Nomenclatura de Métodos**
- **Controllers**: `index()`, `show()`, `store()`, `update()`, `destroy()`
- **Services**: `createClient()`, `calculateConsumption()`, `processPayment()`
- **Models**: `findById()`, `create()`, `update()`, `delete()`

### **📋 Estrutura de Resposta JSON**
```json
{
    "success": true,
    "message": "Operação realizada com sucesso",
    "data": {
        // dados específicos
    },
    "meta": {
        "timestamp": "2025-08-11T10:30:00Z",
        "total": 100,
        "page": 1,
        "per_page": 20
    }
}
```

### **⚠️ Tratamento de Erros**
```json
{
    "success": false,
    "message": "Erro na validação dos dados",
    "error": {
        "code": "VALIDATION_ERROR", 
        "details": {
            "name": ["Nome é obrigatório"],
            "email": ["Email deve ser válido"]
        }
    },
    "meta": {
        "timestamp": "2025-08-11T10:30:00Z"
    }
}
```

---

## 🔒 **SEGURANÇA IMPLEMENTADA**

### **🛡️ Autenticação JWT**
- Tokens com expiração configurável
- Refresh tokens para renovação
- Algoritmo HS256 para assinatura
- Logout com invalidação de token

### **🔐 Validação e Sanitização**
- Validação rigorosa de todos os inputs
- Sanitização automática de dados
- Prevenção de SQL Injection via prepared statements
- Escape de caracteres especiais

### **🚧 Controle de Acesso**
- Roles diferenciadas: `admin`, `cashier`, `field_operator`
- Middleware de autorização por endpoint
- Rate limiting por IP (100 req/hora)
- CORS restrito a domínios autorizados

---

## 📈 **PERFORMANCE E OTIMIZAÇÃO**

### **⚡ Database**
- Índices em campos de busca frequente
- Pool de conexões MySQL
- Prepared statements para cache de queries
- Paginação em todas as listagens

### **🚀 API**
- Compressão GZIP automática
- Cache de headers apropriados
- Logs estruturados para monitoramento
- Respostas JSON otimizadas

---

## ✅ **CHECKLIST FINAL DE QUALIDADE**

### **📋 Cada arquivo deve ter:**
- [ ] Comentários PHPDoc completos
- [ ] Tratamento de erros robusto  
- [ ] Validação de entrada rigorosa
- [ ] Logs de operações importantes
- [ ] Código bem estruturado e legível
- [ ] Comentários em português para manutenção
- [ ] Seguir padrões de nomenclatura
- [ ] Implementar segurança adequada

### **🧪 Testes obrigatórios:**
- [ ] Teste de conexão database
- [ ] Teste de autenticação completa
- [ ] Teste de CRUD todos os modelos
- [ ] Teste de sincronização
- [ ] Teste de performance básica
- [ ] Teste de segurança (SQL injection, XSS)

---

**Este documento serve como guia completo para implementação da API REST VitalH2X. Siga as fases sequencialmente e verifique cada passo antes de prosseguir.**