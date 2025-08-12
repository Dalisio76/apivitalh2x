<?php

namespace VitalH2X\Core;

/**
 * VitalH2X Validator - Validação e sanitização de dados
 * 
 * Sistema de validação rigorosa baseado nas constraints do db.md
 * e regras de negócio do sistema de água
 */
class Validator
{
    private array $data;
    private array $rules;
    private array $errors = [];
    private array $messages = [];
    
    public function __construct(array $data)
    {
        $this->data = $data;
    }
    
    /**
     * Definir regras de validação
     */
    public function rules(array $rules): self
    {
        $this->rules = $rules;
        return $this;
    }
    
    /**
     * Definir mensagens customizadas
     */
    public function messages(array $messages): self
    {
        $this->messages = $messages;
        return $this;
    }
    
    /**
     * Executar validação
     */
    public function validate(): bool
    {
        $this->errors = [];
        
        foreach ($this->rules as $field => $fieldRules) {
            $rules = is_string($fieldRules) ? explode('|', $fieldRules) : $fieldRules;
            $value = $this->data[$field] ?? null;
            
            foreach ($rules as $rule) {
                $this->validateField($field, $value, $rule);
            }
        }
        
        return empty($this->errors);
    }
    
    /**
     * Validar campo específico
     */
    private function validateField(string $field, $value, string $rule): void
    {
        // Separar regra de parâmetros
        $parts = explode(':', $rule);
        $ruleName = $parts[0];
        $parameters = isset($parts[1]) ? explode(',', $parts[1]) : [];
        
        $methodName = 'validate' . ucfirst($ruleName);
        
        if (method_exists($this, $methodName)) {
            $result = $this->$methodName($value, $parameters);
            
            if (!$result) {
                $this->addError($field, $ruleName, $parameters);
            }
        }
    }
    
    /**
     * Adicionar erro
     */
    private function addError(string $field, string $rule, array $parameters = []): void
    {
        $key = "{$field}.{$rule}";
        
        if (isset($this->messages[$key])) {
            $message = $this->messages[$key];
        } else {
            $message = $this->getDefaultMessage($field, $rule, $parameters);
        }
        
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = [];
        }
        
        $this->errors[$field][] = $message;
    }
    
    /**
     * Mensagem padrão de erro
     */
    private function getDefaultMessage(string $field, string $rule, array $parameters): string
    {
        $messages = [
            'required' => "O campo {$field} é obrigatório",
            'email' => "O campo {$field} deve ser um email válido",
            'string' => "O campo {$field} deve ser um texto",
            'numeric' => "O campo {$field} deve ser um número",
            'integer' => "O campo {$field} deve ser um número inteiro",
            'boolean' => "O campo {$field} deve ser verdadeiro ou falso",
            'uuid' => "O campo {$field} deve ser um UUID válido",
            'min' => "O campo {$field} deve ter pelo menos {$parameters[0]} caracteres",
            'max' => "O campo {$field} deve ter no máximo {$parameters[0]} caracteres",
            'between' => "O campo {$field} deve estar entre {$parameters[0]} e {$parameters[1]}",
            'in' => "O valor do campo {$field} é inválido",
            'unique' => "O valor do campo {$field} já está em uso",
            'exists' => "O valor do campo {$field} não existe",
            'decimal' => "O campo {$field} deve ter {$parameters[0]} casas decimais",
            'positive' => "O campo {$field} deve ser um valor positivo",
            'phone' => "O campo {$field} deve ser um telefone válido (+258...)",
            'reference' => "A referência deve ter formato CLI001, CLI002, etc.",
            'counter' => "O contador deve ter formato CNT001, CNT002, etc.",
            'reading_progression' => "A leitura atual deve ser maior que a anterior",
            'valid_month' => "O mês deve estar entre 1 e 12",
            'valid_year' => "O ano deve estar entre 2020 e 2050",
            'payment_method' => "Método de pagamento inválido"
        ];
        
        return $messages[$rule] ?? "O campo {$field} é inválido";
    }
    
    /**
     * Validações específicas
     */
    
    protected function validateRequired($value): bool
    {
        return !is_null($value) && $value !== '' && $value !== [];
    }
    
    protected function validateEmail($value): bool
    {
        return $value === null || filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }
    
    protected function validateString($value): bool
    {
        return $value === null || is_string($value);
    }
    
    protected function validateNumeric($value): bool
    {
        return $value === null || is_numeric($value);
    }
    
    protected function validateInteger($value): bool
    {
        return $value === null || filter_var($value, FILTER_VALIDATE_INT) !== false;
    }
    
    protected function validateBoolean($value): bool
    {
        return $value === null || is_bool($value) || in_array($value, [0, 1, '0', '1', true, false], true);
    }
    
    protected function validateUuid($value): bool
    {
        if ($value === null) return true;
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value) === 1;
    }
    
    protected function validateMin($value, array $parameters): bool
    {
        if ($value === null) return true;
        $min = (int) $parameters[0];
        
        if (is_string($value)) {
            return strlen($value) >= $min;
        }
        
        return (float) $value >= $min;
    }
    
    protected function validateMax($value, array $parameters): bool
    {
        if ($value === null) return true;
        $max = (int) $parameters[0];
        
        if (is_string($value)) {
            return strlen($value) <= $max;
        }
        
        return (float) $value <= $max;
    }
    
    protected function validateBetween($value, array $parameters): bool
    {
        if ($value === null) return true;
        $min = (float) $parameters[0];
        $max = (float) $parameters[1];
        $val = (float) $value;
        
        return $val >= $min && $val <= $max;
    }
    
    protected function validateIn($value, array $parameters): bool
    {
        return $value === null || in_array($value, $parameters, true);
    }
    
    protected function validateDecimal($value, array $parameters): bool
    {
        if ($value === null) return true;
        $decimalPlaces = (int) $parameters[0];
        
        return preg_match('/^\d+(\.\d{1,' . $decimalPlaces . '})?$/', (string) $value) === 1;
    }
    
    protected function validatePositive($value): bool
    {
        return $value === null || (is_numeric($value) && $value > 0);
    }
    
    /**
     * Validações específicas do VitalH2X
     */
    
    protected function validatePhone($value): bool
    {
        if ($value === null) return true;
        // Formato: +258 XX XXX XXXX ou similar
        return preg_match('/^\+258\s?\d{2}\s?\d{3}\s?\d{4}$/', $value) === 1;
    }
    
    protected function validateReference($value): bool
    {
        if ($value === null) return true;
        // Formato: CLI001, CLI002, etc.
        return preg_match('/^CLI\d{3,}$/', $value) === 1;
    }
    
    protected function validateCounter($value): bool
    {
        if ($value === null) return true;
        // Formato: CNT001, CNT002, etc.
        return preg_match('/^CNT\d{3,}$/', $value) === 1;
    }
    
    protected function validateValidMonth($value): bool
    {
        if ($value === null) return true;
        $month = (int) $value;
        return $month >= 1 && $month <= 12;
    }
    
    protected function validateValidYear($value): bool
    {
        if ($value === null) return true;
        $year = (int) $value;
        return $year >= 2020 && $year <= 2050;
    }
    
    protected function validatePaymentMethod($value): bool
    {
        if ($value === null) return true;
        $validMethods = [
            PAYMENT_METHOD_CASH,
            PAYMENT_METHOD_BANK_TRANSFER,
            PAYMENT_METHOD_MOBILE_MONEY,
            PAYMENT_METHOD_CHECK,
            PAYMENT_METHOD_OTHER
        ];
        
        return in_array($value, $validMethods, true);
    }
    
    protected function validateUserRole($value): bool
    {
        if ($value === null) return true;
        $validRoles = [
            USER_ROLE_ADMIN,
            USER_ROLE_CASHIER,
            USER_ROLE_FIELD_OPERATOR
        ];
        
        return in_array($value, $validRoles, true);
    }
    
    protected function validatePaymentStatus($value): bool
    {
        if ($value === null) return true;
        $validStatuses = [
            PAYMENT_STATUS_PENDING,
            PAYMENT_STATUS_PAID,
            PAYMENT_STATUS_OVERDUE,
            PAYMENT_STATUS_PARTIAL
        ];
        
        return in_array($value, $validStatuses, true);
    }
    
    /**
     * Sanitizar dados
     */
    public function sanitize(array $data): array
    {
        $sanitized = [];
        
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                // Remover tags HTML e caracteres especiais
                $value = strip_tags($value);
                $value = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
                $value = trim($value);
            }
            
            $sanitized[$key] = $value;
        }
        
        return $sanitized;
    }
    
    /**
     * Obter erros
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
    
    /**
     * Verificar se há erros
     */
    public function hasErrors(): bool
    {
        return !empty($this->errors);
    }
    
    /**
     * Validação rápida estática
     */
    public static function make(array $data, array $rules, array $messages = []): self
    {
        $validator = new self($data);
        $validator->rules($rules)->messages($messages);
        $validator->validate();
        
        return $validator;
    }
}