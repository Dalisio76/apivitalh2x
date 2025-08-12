<?php

namespace VitalH2X\Core;

/**
 * VitalH2X Response - Padronização de respostas JSON
 * 
 * Classe para padronizar todas as respostas da API conforme
 * estrutura definida no projeto.md
 */
class Response
{
    /**
     * Enviar resposta JSON de sucesso
     */
    public static function json(
        array $data, 
        int $statusCode = 200, 
        array $meta = [],
        string $message = null
    ): void {
        // Definir content type
        header('Content-Type: application/json; charset=utf-8');
        
        // Definir status code
        http_response_code($statusCode);
        
        // Preparar meta dados padrão
        $defaultMeta = [
            'timestamp' => date('c'), // ISO 8601
            'status_code' => $statusCode
        ];
        
        // Merge com meta dados fornecidos
        $meta = array_merge($defaultMeta, $meta);
        
        // Estrutura da resposta conforme projeto.md
        $response = [
            'success' => $statusCode >= 200 && $statusCode < 300,
            'data' => $data,
            'meta' => $meta
        ];
        
        // Adicionar mensagem se fornecida
        if ($message !== null) {
            $response['message'] = $message;
        }
        
        // Enviar resposta
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    
    /**
     * Resposta de sucesso (200)
     */
    public static function success(
        array $data = [], 
        string $message = 'Operação realizada com sucesso',
        array $meta = []
    ): void {
        self::json($data, 200, $meta, $message);
    }
    
    /**
     * Resposta de criação (201)
     */
    public static function created(
        array $data = [], 
        string $message = 'Recurso criado com sucesso',
        array $meta = []
    ): void {
        self::json($data, 201, $meta, $message);
    }
    
    /**
     * Resposta sem conteúdo (204)
     */
    public static function noContent(): void
    {
        http_response_code(204);
        exit;
    }
    
    /**
     * Resposta de erro de validação (400)
     */
    public static function validationError(
        array $errors, 
        string $message = 'Erro na validação dos dados'
    ): void {
        $response = [
            'success' => false,
            'message' => $message,
            'error' => [
                'code' => ERROR_VALIDATION,
                'details' => $errors
            ],
            'meta' => [
                'timestamp' => date('c'),
                'status_code' => 400
            ]
        ];
        
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(400);
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    
    /**
     * Resposta de erro de autenticação (401)
     */
    public static function unauthorized(
        string $message = 'Não autorizado'
    ): void {
        $response = [
            'success' => false,
            'message' => $message,
            'error' => [
                'code' => ERROR_AUTHENTICATION,
                'details' => 'Token de acesso inválido ou expirado'
            ],
            'meta' => [
                'timestamp' => date('c'),
                'status_code' => 401
            ]
        ];
        
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    
    /**
     * Resposta de erro de autorização (403)
     */
    public static function forbidden(
        string $message = 'Acesso negado'
    ): void {
        $response = [
            'success' => false,
            'message' => $message,
            'error' => [
                'code' => ERROR_AUTHORIZATION,
                'details' => 'Usuário não tem permissão para esta operação'
            ],
            'meta' => [
                'timestamp' => date('c'),
                'status_code' => 403
            ]
        ];
        
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(403);
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    
    /**
     * Resposta de recurso não encontrado (404)
     */
    public static function notFound(
        string $message = 'Recurso não encontrado'
    ): void {
        $response = [
            'success' => false,
            'message' => $message,
            'error' => [
                'code' => ERROR_NOT_FOUND,
                'details' => 'O recurso solicitado não foi encontrado'
            ],
            'meta' => [
                'timestamp' => date('c'),
                'status_code' => 404
            ]
        ];
        
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(404);
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    
    /**
     * Resposta de limite de requisições excedido (429)
     */
    public static function rateLimited(
        string $message = 'Limite de requisições excedido'
    ): void {
        $response = [
            'success' => false,
            'message' => $message,
            'error' => [
                'code' => ERROR_RATE_LIMIT,
                'details' => 'Muitas requisições. Tente novamente mais tarde'
            ],
            'meta' => [
                'timestamp' => date('c'),
                'status_code' => 429
            ]
        ];
        
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(429);
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    
    /**
     * Resposta de erro interno (500)
     */
    public static function serverError(
        string $message = 'Erro interno do servidor',
        string $details = null
    ): void {
        $response = [
            'success' => false,
            'message' => $message,
            'error' => [
                'code' => ERROR_SERVER,
                'details' => DEBUG_MODE && $details ? $details : 'Erro interno do servidor'
            ],
            'meta' => [
                'timestamp' => date('c'),
                'status_code' => 500
            ]
        ];
        
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    
    /**
     * Resposta com paginação
     */
    public static function paginated(
        array $data,
        int $total,
        int $page = 1,
        int $perPage = DEFAULT_PAGE_SIZE,
        string $message = null
    ): void {
        $totalPages = ceil($total / $perPage);
        
        $meta = [
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => $totalPages,
                'has_next' => $page < $totalPages,
                'has_prev' => $page > 1
            ]
        ];
        
        // Headers de paginação
        header(HEADER_TOTAL_COUNT . ': ' . $total);
        header(HEADER_PAGE_COUNT . ': ' . $totalPages);
        header(HEADER_CURRENT_PAGE . ': ' . $page);
        
        self::json($data, 200, $meta, $message);
    }
    
    /**
     * Resposta CORS para requisições OPTIONS
     */
    public static function cors(): void
    {
        // Headers CORS serão definidos pelo middleware
        // Apenas enviar resposta vazia
        http_response_code(200);
        exit;
    }
    
    /**
     * Resposta customizada de erro
     */
    public static function error(
        string $code,
        string $message,
        $details = null,
        int $statusCode = 400
    ): void {
        $response = [
            'success' => false,
            'message' => $message,
            'error' => [
                'code' => $code,
                'details' => $details
            ],
            'meta' => [
                'timestamp' => date('c'),
                'status_code' => $statusCode
            ]
        ];
        
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($statusCode);
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    
    /**
     * Definir headers customizados
     */
    public static function setHeaders(array $headers): void
    {
        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }
    }
}