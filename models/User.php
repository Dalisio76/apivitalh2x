<?php

namespace VitalH2X\Models;

use VitalH2X\Models\BaseModel;
use VitalH2X\Utils\Helpers;
use Exception;

/**
 * VitalH2X User Model - Modelo de usuários do sistema
 * 
 * Baseado na tabela users do db.md
 * Roles: admin, cashier, fieldOperator
 */
class User extends BaseModel
{
    protected string $table = 'users';
    protected array $fillable = [
        'email',
        'password_hash',
        'name',
        'role',
        'is_active'
    ];
    
    /**
     * Criar novo usuário
     */
    public function createUser(array $userData): array
    {
        // Hash da senha
        if (isset($userData['password'])) {
            $userData['password_hash'] = Helpers::hashPassword($userData['password']);
            unset($userData['password']);
        }
        
        // Verificar se email já existe
        if (!$this->isUnique('email', $userData['email'])) {
            throw new Exception("Email já está em uso");
        }
        
        return $this->create($userData);
    }
    
    /**
     * Encontrar usuário por email
     */
    public function findByEmail(string $email): ?array
    {
        return $this->findFirst(['email' => $email]);
    }
    
    /**
     * Verificar credenciais de login
     */
    public function verifyCredentials(string $email, string $password): ?array
    {
        $user = $this->findByEmail($email);
        
        if (!$user) {
            return null;
        }
        
        if (!$user['is_active']) {
            throw new Exception("Usuário inativo");
        }
        
        if (!Helpers::verifyPassword($password, $user['password_hash'])) {
            return null;
        }
        
        // Atualizar último login
        $this->updateLastLogin($user['id']);
        
        // Remover hash da senha da resposta
        unset($user['password_hash']);
        
        return $user;
    }
    
    /**
     * Atualizar último login
     */
    public function updateLastLogin(string $userId): void
    {
        $sql = "UPDATE {$this->table} SET last_login = NOW() WHERE id = ?";
        $this->query($sql, [$userId]);
    }
    
    /**
     * Alterar senha
     */
    public function changePassword(string $userId, string $newPassword, string $currentPassword = null): bool
    {
        $user = $this->findById($userId);
        
        if (!$user) {
            throw new Exception("Usuário não encontrado");
        }
        
        // Se senha atual foi fornecida, verificar
        if ($currentPassword !== null) {
            if (!Helpers::verifyPassword($currentPassword, $user['password_hash'])) {
                throw new Exception("Senha atual incorreta");
            }
        }
        
        $newHash = Helpers::hashPassword($newPassword);
        
        $sql = "UPDATE {$this->table} SET password_hash = ?, updated_at = NOW() WHERE id = ?";
        $stmt = $this->query($sql, [$newHash, $userId]);
        
        return $stmt->rowCount() > 0;
    }
    
    /**
     * Obter usuários por role
     */
    public function findByRole(string $role): array
    {
        return $this->findWhere(['role' => $role, 'is_active' => true]);
    }
    
    /**
     * Ativar/desativar usuário
     */
    public function toggleStatus(string $userId): bool
    {
        $user = $this->findById($userId);
        
        if (!$user) {
            throw new Exception("Usuário não encontrado");
        }
        
        $newStatus = !$user['is_active'];
        
        $sql = "UPDATE {$this->table} SET is_active = ?, updated_at = NOW() WHERE id = ?";
        $stmt = $this->query($sql, [$newStatus, $userId]);
        
        return $stmt->rowCount() > 0;
    }
    
    /**
     * Obter estatísticas de usuários
     */
    public function getUserStats(): array
    {
        $stats = $this->getStats();
        
        // Estatísticas por role
        $sql = "SELECT role, COUNT(*) as count FROM {$this->table} WHERE is_active = 1 GROUP BY role";
        $stmt = $this->query($sql);
        $roleStats = $stmt->fetchAll();
        
        $stats['by_role'] = [];
        foreach ($roleStats as $roleStat) {
            $stats['by_role'][$roleStat['role']] = (int) $roleStat['count'];
        }
        
        // Usuários ativos/inativos
        $sql = "SELECT 
                    SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active,
                    SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive
                FROM {$this->table}";
        $stmt = $this->query($sql);
        $statusStats = $stmt->fetch();
        
        $stats['active'] = (int) $statusStats['active'];
        $stats['inactive'] = (int) $statusStats['inactive'];
        
        // Últimos logins
        $sql = "SELECT COUNT(*) as count FROM {$this->table} 
                WHERE last_login >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND is_active = 1";
        $stmt = $this->query($sql);
        $recentLogins = $stmt->fetch();
        
        $stats['recent_logins'] = (int) $recentLogins['count'];
        
        return $stats;
    }
    
    /**
     * Verificar se usuário tem permissão
     */
    public function hasPermission(string $userId, string $permission): bool
    {
        $user = $this->findById($userId);
        
        if (!$user || !$user['is_active']) {
            return false;
        }
        
        $authConfig = require __DIR__ . '/../config/auth.php';
        $userRole = $user['role'];
        
        if (!isset($authConfig['roles'][$userRole])) {
            return false;
        }
        
        $rolePermissions = $authConfig['roles'][$userRole]['permissions'];
        
        // Verificar permissão exata
        if (in_array($permission, $rolePermissions)) {
            return true;
        }
        
        // Verificar permissão com wildcard
        foreach ($rolePermissions as $rolePermission) {
            if (str_ends_with($rolePermission, '.*')) {
                $prefix = substr($rolePermission, 0, -2);
                if (str_starts_with($permission, $prefix . '.')) {
                    return true;
                }
            }
        }
        
        return false;
    }
    
    /**
     * Listar permissões do usuário
     */
    public function getUserPermissions(string $userId): array
    {
        $user = $this->findById($userId);
        
        if (!$user || !$user['is_active']) {
            return [];
        }
        
        $authConfig = require __DIR__ . '/../config/auth.php';
        $userRole = $user['role'];
        
        if (!isset($authConfig['roles'][$userRole])) {
            return [];
        }
        
        return $authConfig['roles'][$userRole]['permissions'];
    }
    
    /**
     * Buscar usuários
     */
    public function searchUsers(string $query, int $page = 1, int $perPage = DEFAULT_PAGE_SIZE): array
    {
        return $this->search($query, ['name', 'email'], $page, $perPage);
    }
    
    /**
     * Obter usuários ativos
     */
    public function getActiveUsers(int $page = 1, int $perPage = DEFAULT_PAGE_SIZE): array
    {
        return $this->findAll($page, $perPage, ['is_active' => true]);
    }
    
    /**
     * Resetar senha (gerar nova senha temporária)
     */
    public function resetPassword(string $userId): string
    {
        $user = $this->findById($userId);
        
        if (!$user) {
            throw new Exception("Usuário não encontrado");
        }
        
        // Gerar senha temporária
        $tempPassword = Helpers::generateRandomString(12);
        $hashedPassword = Helpers::hashPassword($tempPassword);
        
        $sql = "UPDATE {$this->table} SET password_hash = ?, updated_at = NOW() WHERE id = ?";
        $stmt = $this->query($sql, [$hashedPassword, $userId]);
        
        if ($stmt->rowCount() === 0) {
            throw new Exception("Falha ao resetar senha");
        }
        
        return $tempPassword;
    }
    
    /**
     * Validar dados do usuário
     */
    public function validateUserData(array $data, bool $isUpdate = false): array
    {
        $rules = [
            'email' => 'required|email|max:255',
            'name' => 'required|string|max:255',
            'role' => 'required|user_role'
        ];
        
        if (!$isUpdate) {
            $rules['password'] = 'required|min:' . MIN_PASSWORD_LENGTH;
        }
        
        $messages = [
            'email.required' => 'Email é obrigatório',
            'email.email' => 'Email deve ser válido',
            'name.required' => 'Nome é obrigatório',
            'role.required' => 'Role é obrigatório',
            'role.user_role' => 'Role deve ser admin, cashier ou fieldOperator',
            'password.required' => 'Senha é obrigatória',
            'password.min' => 'Senha deve ter pelo menos ' . MIN_PASSWORD_LENGTH . ' caracteres'
        ];
        
        $validator = \VitalH2X\Core\Validator::make($data, $rules, $messages);
        
        if (!$validator->validate()) {
            return $validator->getErrors();
        }
        
        return [];
    }
    
    /**
     * Backup de usuários (sem senhas)
     */
    public function backupUsers(): array
    {
        $sql = "SELECT id, email, name, role, is_active, created_at, updated_at, last_login 
                FROM {$this->table} ORDER BY created_at";
        $stmt = $this->query($sql);
        
        return $stmt->fetchAll();
    }
}