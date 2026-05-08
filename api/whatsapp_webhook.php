<?php
/**
 * WEBHOOK - WhatsApp Cloud API (Meta Official)
 * 
 * Recebe callbacks da Cloud API:
 * - Verificação do webhook (GET com hub.verify_token)
 * - Mensagens recebidas (POST entry[].changes[].value.messages[])
 * - Status de entrega (POST entry[].changes[].value.statuses[])
 */

header('Content-Type: application/json; charset=utf-8');

// ============================================
// CARREGAR .ENV
// ============================================

$env_path = dirname(__DIR__) . '/.env';
if (file_exists($env_path)) {
    $linhas = file($env_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($linhas as $linha) {
        $linha = trim($linha);
        if ($linha === '' || $linha[0] === '#') continue;
        if (strpos($linha, '=') !== false) {
            list($chave, $valor) = explode('=', $linha, 2);
            $_ENV[trim($chave)] = trim($valor);
        }
    }
}

$WEBHOOK_VERIFY_TOKEN = $_ENV['WEBHOOK_VERIFY_TOKEN'] ?? 'sistema_chamados_webhook_2026';

// ============================================
// LOG DO WEBHOOK
// ============================================

$log_dir = dirname(__DIR__) . '/data';
$log_hook = $log_dir . '/whatsapp_webhook.log';
if (!is_dir($log_dir)) {
    mkdir($log_dir, 0755, true);
}

function log_webhook($mensagem) {
    global $log_hook;
    $timestamp = date('Y-m-d H:i:s');
    $linha = "[{$timestamp}] {$mensagem}\n";
    file_put_contents($log_hook, $linha, FILE_APPEND);
}

// ============================================
// VERIFICAÇÃO DO WEBHOOK (GET) - Meta envia isso ao configurar
// ============================================

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $mode = $_GET['hub_mode'] ?? $_GET['hub.mode'] ?? null;
    $token = $_GET['hub_verify_token'] ?? $_GET['hub.verify_token'] ?? null;
    $challenge = $_GET['hub_challenge'] ?? $_GET['hub.challenge'] ?? null;

    log_webhook("GET verificação: mode=$mode, token=$token, challenge=$challenge");

    if ($mode === 'subscribe' && $token === $WEBHOOK_VERIFY_TOKEN) {
        log_webhook("✅ Webhook verificado com sucesso");
        http_response_code(200);
        echo $challenge;
    } else {
        log_webhook("❌ Verificação falhou: token inválido");
        http_response_code(403);
        echo json_encode(['erro' => 'Token de verificação inválido']);
    }
    exit();
}

// ============================================
// RECEBER PAYLOAD (POST)
// ============================================

$body = file_get_contents('php://input');
$data = json_decode($body, true);

log_webhook("Webhook recebido: " . substr($body, 0, 2000));

if (!$data || ($data['object'] ?? null) !== 'whatsapp_business_account') {
    http_response_code(400);
    echo json_encode(['erro' => 'Payload inválido']);
    log_webhook("❌ Payload inválido ou object != whatsapp_business_account");
    exit();
}

// Responder 200 imediatamente (Meta exige resposta rápida)
http_response_code(200);

// ============================================
// PROCESSAR ENTRIES
// ============================================

$entries = $data['entry'] ?? [];

foreach ($entries as $entry) {
    $changes = $entry['changes'] ?? [];
    
    foreach ($changes as $change) {
        $field = $change['field'] ?? null;
        $value = $change['value'] ?? [];
        
        if ($field !== 'messages') continue;
        
        // Processar mensagens recebidas
        $messages = $value['messages'] ?? [];
        foreach ($messages as $msg) {
            handle_incoming_message($msg, $value);
        }
        
        // Processar atualizações de status
        $statuses = $value['statuses'] ?? [];
        foreach ($statuses as $status) {
            handle_status_update($status);
        }
    }
}

echo json_encode(['sucesso' => true]);

// ============================================
// HANDLERS
// ============================================

function handle_incoming_message($msg, $value) {
    $from = $msg['from'] ?? null;
    $msg_id = $msg['id'] ?? null;
    $timestamp = $msg['timestamp'] ?? null;
    $type = $msg['type'] ?? 'unknown';
    
    // Extrair nome do contato
    $contacts = $value['contacts'] ?? [];
    $nome = $contacts[0]['profile']['name'] ?? 'Desconhecido';
    
    // Extrair texto
    $texto = '';
    switch ($type) {
        case 'text':
            $texto = $msg['text']['body'] ?? '';
            break;
        case 'image':
            $texto = '[Imagem] ' . ($msg['image']['caption'] ?? '');
            break;
        case 'document':
            $texto = '[Documento] ' . ($msg['document']['filename'] ?? '');
            break;
        case 'audio':
            $texto = '[Áudio]';
            break;
        case 'video':
            $texto = '[Vídeo] ' . ($msg['video']['caption'] ?? '');
            break;
        case 'location':
            $lat = $msg['location']['latitude'] ?? '';
            $lon = $msg['location']['longitude'] ?? '';
            $texto = "[Localização] $lat, $lon";
            break;
        case 'button':
            $texto = '[Botão] ' . ($msg['button']['text'] ?? '');
            break;
        case 'interactive':
            $texto = '[Interativo] ' . ($msg['interactive']['button_reply']['title'] ?? $msg['interactive']['list_reply']['title'] ?? '');
            break;
        default:
            $texto = "[Tipo: $type]";
    }
    
    log_webhook("📩 Mensagem recebida de $from ($nome): $texto [type=$type, id=$msg_id]");

    // Registrar janela de 24h — cliente iniciou conversa, podemos responder com texto livre
    if ($from) {
        require_once dirname(__DIR__) . '/includes/whatsapp_api.php';
        $api_janela = new EvolutionWhatsAppAPI();
        $api_janela->registrar_janela_conversa($from);
        log_webhook("✅ Janela 24h registrada para {$from}");
    }

    // Salvar mensagem recebida no histórico
    $arquivo = dirname(__DIR__) . '/data/whatsapp_mensagens_recebidas.json';
    $mensagens = file_exists($arquivo) ? json_decode(file_get_contents($arquivo), true) : [];
    
    $mensagens[] = [
        'id' => $msg_id,
        'from' => $from,
        'nome' => $nome,
        'tipo' => $type,
        'texto' => $texto,
        'timestamp' => $timestamp,
        'data_recebido' => date('Y-m-d H:i:s')
    ];
    
    // Manter últimas 500 mensagens
    if (count($mensagens) > 500) {
        $mensagens = array_slice($mensagens, -500);
    }
    
    file_put_contents($arquivo, json_encode($mensagens, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function handle_status_update($status) {
    $msg_id = $status['id'] ?? null;
    $recipient = $status['recipient_id'] ?? null;
    $status_name = $status['status'] ?? null;
    $timestamp = $status['timestamp'] ?? null;
    $errors = $status['errors'] ?? [];
    
    if (!$msg_id || !$status_name) {
        log_webhook("⚠️ Status update incompleto");
        return;
    }
    
    $status_map = [
        'sent' => 'enviado',
        'delivered' => 'entregue',
        'read' => 'lido',
        'failed' => 'erro'
    ];
    
    $novo_status = $status_map[$status_name] ?? $status_name;
    
    $erro_detalhe = '';
    if (!empty($errors)) {
        $erro_detalhe = ' | Erro: ' . ($errors[0]['title'] ?? '') . ' - ' . ($errors[0]['message'] ?? '');
    }
    
    log_webhook("📊 Status: $msg_id → $novo_status (destinatário: $recipient)$erro_detalhe");
    
    // Atualizar histórico de envios
    $arquivo = dirname(__DIR__) . '/data/whatsapp_clientes_historico.json';
    if (!file_exists($arquivo)) return;
    
    $historico = json_decode(file_get_contents($arquivo), true);
    if (!$historico) return;
    
    $atualizado = false;
    foreach ($historico as &$reg) {
        if (($reg['message_id'] ?? null) === $msg_id) {
            $reg['status_webhook'] = $novo_status;
            $reg['timestamp_webhook'] = date('Y-m-d H:i:s');
            if (!empty($errors)) {
                $reg['erro_webhook'] = $errors[0]['title'] ?? 'Erro desconhecido';
            }
            $atualizado = true;
            break;
        }
    }
    
    if ($atualizado) {
        file_put_contents($arquivo, json_encode($historico, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}

?>
