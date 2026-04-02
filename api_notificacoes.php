<?php
// API para notificações em tempo real (AJAX)
// Retorna notificações pendentes em JSON

require_once 'includes/auth_local.php';

// Headers de segurança
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Apenas aceita AJAX com o header correto
$ajax_header = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'GET'
    || !isset($_GET['prestador_id'])
    || strtolower($ajax_header) !== 'xmlhttprequest'
) {
    http_response_code(400);
    exit();
}

verificar_login();

// Obter notificações em tempo real
$prestador_id = intval($_GET['prestador_id']);

if (!eh_admin() && !eh_prestador()) {
    http_response_code(403);
    exit();
}

// Verificar se é o prestador correto ou admin
$prestador_id_sessao = isset($_SESSION['prestador_id']) ? intval($_SESSION['prestador_id']) : null;
if (!eh_admin() && ($prestador_id_sessao === null || $prestador_id_sessao !== $prestador_id)) {
    http_response_code(403);
    exit();
}

// Buscar notificações
$notificacoes = obter_notificacoes_prestador($prestador_id);

// Formatar resposta JSON
$response = [
    'status' => 'ok',
    'total' => count($notificacoes),
    'notificacoes' => []
];

foreach ($notificacoes as $notif) {
    $chamado = obter_chamado($notif['chamado_id']);
    if ($chamado) {
        $categoria = $chamado['categoria'] ?? 'Geral';
        $response['notificacoes'][] = [
            'id'          => intval($notif['id']),
            'chamado_id'  => intval($notif['chamado_id']),
            'titulo'      => htmlspecialchars($chamado['titulo'] ?? '', ENT_QUOTES, 'UTF-8'),
            'descricao'   => htmlspecialchars($chamado['descricao'] ?? '', ENT_QUOTES, 'UTF-8'),
            'categoria'   => htmlspecialchars($categoria, ENT_QUOTES, 'UTF-8'),
            'prioridade'  => htmlspecialchars($chamado['priority'] ?? 'media', ENT_QUOTES, 'UTF-8'),
            'data_criacao'=> $notif['data_criacao'],
        ];
    }
}

// Retornar JSON
header('Content-Type: application/json');
echo json_encode($response);
?>
