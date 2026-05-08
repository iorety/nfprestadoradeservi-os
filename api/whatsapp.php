<?php
/**
 * API REST - ENVIAR NOTIFICAÇÕES VIA WHATSAPP
 * 
 * Endpoints:
 * POST   /api/whatsapp/enviar           - Enviar para um cliente
 * POST   /api/whatsapp/enviar-lote      - Enviar para múltiplos clientes
 * GET    /api/whatsapp/historico        - Obter histórico de envios
 * GET    /api/whatsapp/estatisticas     - Obter estatísticas
 * GET    /api/whatsapp/conexao          - Verificar status da conexão
 */

// ==========================================
// HEADERS
// ==========================================

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// ==========================================
// CARREGAR DEPENDÊNCIAS
// ==========================================

require_once __DIR__ . '/../includes/whatsapp_api.php';
require_once __DIR__ . '/../includes/auth_local.php';

// Inicializar API
$whatsapp = new EvolutionWhatsAppAPI();

// ==========================================
// PARSING REQUEST
// ==========================================

$metodo = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = str_replace('/api/whatsapp/', '', $path);

// Remover query string
$path = explode('?', $path)[0];

// ==========================================
// ENDPOINTS
// ==========================================

// POST /api/whatsapp/enviar
if ($metodo === 'POST' && $path === 'enviar') {
    handle_enviar_um();
}

// POST /api/whatsapp/enviar-lote
elseif ($metodo === 'POST' && $path === 'enviar-lote') {
    handle_enviar_lote();
}

// GET /api/whatsapp/historico
elseif ($metodo === 'GET' && $path === 'historico') {
    handle_historico();
}

// GET /api/whatsapp/estatisticas
elseif ($metodo === 'GET' && $path === 'estatisticas') {
    handle_estatisticas();
}

// GET /api/whatsapp/conexao
elseif ($metodo === 'GET' && $path === 'conexao') {
    handle_conexao();
}

// GET /api/whatsapp/logs
elseif ($metodo === 'GET' && $path === 'logs') {
    handle_logs();
}

else {
    http_response_code(404);
    echo json_encode([
        'erro' => 'Endpoint não encontrado',
        'caminho' => $path,
        'metodo' => $metodo
    ]);
}

// ==========================================
// HANDLERS
// ==========================================

function handle_enviar_um() {
    global $whatsapp;
    
    // Validar JSON
    $dados = json_decode(file_get_contents('php://input'), true);
    
    if (!$dados) {
        http_response_code(400);
        echo json_encode(['erro' => 'JSON inválido']);
        return;
    }
    
    // Validar campos obrigatórios
    if (empty($dados['numero']) || empty($dados['mensagem'])) {
        http_response_code(400);
        echo json_encode([
            'erro' => 'Campos obrigatórios: numero, mensagem'
        ]);
        return;
    }
    
    $numero = $dados['numero'];
    $mensagem = $dados['mensagem'];
    $media_url = $dados['media_url'] ?? null;
    $tipo = $dados['tipo'] ?? 'outros';
    
    // Enviar
    $resultado = $whatsapp->enviar_mensagem($numero, $mensagem, $media_url);
    
    // Registrar
    $whatsapp->registrar_envio($numero, $mensagem, $resultado, $tipo);
    
    http_response_code($resultado['sucesso'] ? 200 : 400);
    echo json_encode([
        'sucesso' => $resultado['sucesso'],
        'numero' => $numero,
        'message_id' => $resultado['message_id'] ?? null,
        'erro' => $resultado['erro'] ?? null,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
}

function handle_enviar_lote() {
    global $whatsapp;
    
    // Validar JSON
    $dados = json_decode(file_get_contents('php://input'), true);
    
    if (!$dados || empty($dados['clientes'])) {
        http_response_code(400);
        echo json_encode(['erro' => 'Campo obrigatório: clientes (array)']);
        return;
    }
    
    $clientes = $dados['clientes'];
    $mensagem = $dados['mensagem'] ?? '';
    $tipo = $dados['tipo'] ?? 'outros';
    
    $resultados = [];
    $total = count($clientes);
    $sucesso = 0;
    $falha = 0;
    
    foreach ($clientes as $cliente) {
        $numero = $cliente['numero'] ?? $cliente;
        $msg = $cliente['mensagem'] ?? $mensagem;
        
        if (!$numero || !$msg) {
            continue;
        }
        
        $resultado = $whatsapp->enviar_mensagem($numero, $msg);
        $whatsapp->registrar_envio($numero, $msg, $resultado, $tipo);
        
        if ($resultado['sucesso']) {
            $sucesso++;
        } else {
            $falha++;
        }
        
        $resultados[] = [
            'numero' => $numero,
            'sucesso' => $resultado['sucesso'],
            'message_id' => $resultado['message_id'] ?? null,
            'erro' => $resultado['erro'] ?? null
        ];
        
        // Aguardar 500ms entre envios para não sobrecarregar
        usleep(500000);
    }
    
    http_response_code(200);
    echo json_encode([
        'sucesso' => true,
        'resumo' => [
            'total' => $total,
            'sucesso' => $sucesso,
            'falha' => $falha,
            'taxa' => round(($sucesso / $total) * 100, 2) . '%'
        ],
        'detalhes' => $resultados,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
}

function handle_historico() {
    global $whatsapp;
    
    $numero = $_GET['numero'] ?? null;
    $dias = (int)($_GET['dias'] ?? 7);
    
    $historico = $whatsapp->obter_historico($numero, $dias);
    
    http_response_code(200);
    echo json_encode([
        'sucesso' => true,
        'total' => count($historico),
        'filtro' => [
            'numero' => $numero,
            'dias' => $dias
        ],
        'envios' => $historico
    ]);
}

function handle_estatisticas() {
    global $whatsapp;
    
    $dias = (int)($_GET['dias'] ?? 7);
    
    $stats = $whatsapp->obter_estatisticas($dias);
    
    http_response_code(200);
    echo json_encode([
        'sucesso' => true,
        'estatisticas' => $stats
    ]);
}

function handle_conexao() {
    global $whatsapp;
    
    $conectado = $whatsapp->verificar_conexao();
    
    http_response_code(200);
    echo json_encode([
        'sucesso' => true,
        'conectado' => $conectado,
        'status' => $conectado ? 'Pronto para enviar' : 'Desconectado',
        'timestamp' => date('Y-m-d H:i:s')
    ]);
}

function handle_logs() {
    global $whatsapp;
    
    $linhas = (int)($_GET['linhas'] ?? 50);
    
    $logs = $whatsapp->obter_logs($linhas);
    
    http_response_code(200);
    echo json_encode([
        'sucesso' => true,
        'total' => count($logs),
        'logs' => $logs
    ]);
}

?>
