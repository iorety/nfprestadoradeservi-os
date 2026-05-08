<?php
/**
 * Pareamento WhatsApp - Evolution API
 * Sistema de Chamados - Iluminação Pública
 * 
 * Acesso: /sistema_chamados/whatsapp_connect.php?key=CHAVE_ADMIN
 */

$ADMIN_KEY = 'SistemaChamados_Ev0_2026!';
$EVOLUTION_URL = 'http://127.0.0.1:8080';
$INSTANCE = 'default';

// Autenticação via query string
if (($_GET['key'] ?? '') !== $ADMIN_KEY) {
    http_response_code(403);
    die('<!DOCTYPE html><html><body style="background:#0F172A;color:#E2E8F0;display:flex;align-items:center;justify-content:center;height:100vh;font-family:sans-serif"><h2>🔒 Acesso negado</h2></body></html>');
}

$action = $_GET['action'] ?? 'qrcode';

function evolutionRequest(string $url, string $method = 'GET', ?string $body = null): array {
    global $ADMIN_KEY;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'apikey: ' . $ADMIN_KEY
        ]
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($body) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    } elseif ($method === 'DELETE') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    }
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    return [
        'code' => $httpCode, 
        'body' => json_decode($response, true) ?? $response,
        'error' => $error
    ];
}

// Verificar status da instância
$status = evolutionRequest("{$EVOLUTION_URL}/instance/connectionState/{$INSTANCE}");
$state = $status['body']['instance']['state'] ?? 'unknown';

// Se a API não respondeu
if ($status['code'] === 0) {
    $state = 'api_offline';
}

// Ações
if ($action === 'restart') {
    evolutionRequest("{$EVOLUTION_URL}/instance/restart/{$INSTANCE}", 'POST');
    sleep(2);
    header('Location: ?key=' . urlencode($ADMIN_KEY) . '&action=qrcode');
    exit;
}

if ($action === 'logout') {
    evolutionRequest("{$EVOLUTION_URL}/instance/logout/{$INSTANCE}", 'DELETE');
    sleep(2);
    header('Location: ?key=' . urlencode($ADMIN_KEY) . '&action=qrcode');
    exit;
}

// Buscar QR Code se não conectado
$qrData = null;
$pairingCode = null;
if ($state !== 'open') {
    $connect = evolutionRequest("{$EVOLUTION_URL}/instance/connect/{$INSTANCE}");
    if (isset($connect['body']['base64'])) {
        $qrData = $connect['body']['base64'];
    }
    if (isset($connect['body']['pairingCode'])) {
        $pairingCode = $connect['body']['pairingCode'];
    }
}

// Info da instância se conectado
$instanceInfo = null;
if ($state === 'open') {
    $fetchResult = evolutionRequest("{$EVOLUTION_URL}/instance/fetchInstances?instanceName={$INSTANCE}");
    $instanceInfo = $fetchResult['body'][0] ?? null;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WhatsApp - Sistema Chamados</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #0F172A; color: #E2E8F0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { background: #1E293B; border-radius: 16px; padding: 32px; max-width: 460px; width: 100%; text-align: center; box-shadow: 0 25px 50px rgba(0,0,0,0.5); }
        h1 { font-size: 1.5rem; margin-bottom: 8px; }
        .subtitle { color: #94A3B8; font-size: 0.875rem; margin-bottom: 24px; }
        .status { padding: 8px 16px; border-radius: 8px; display: inline-block; font-weight: 600; font-size: 0.875rem; margin-bottom: 20px; }
        .status-open { background: #059669; color: #fff; }
        .status-connecting { background: #D97706; color: #fff; }
        .status-close { background: #DC2626; color: #fff; }
        .status-unknown, .status-api_offline { background: #6B7280; color: #fff; }
        .qr-container { background: #fff; border-radius: 12px; padding: 16px; display: inline-block; margin: 16px 0; }
        .qr-container img { max-width: 280px; display: block; }
        .pairing-code { background: #334155; border-radius: 8px; padding: 12px; font-family: monospace; font-size: 1.5rem; letter-spacing: 4px; margin: 16px 0; color: #22D3EE; }
        .btn { display: inline-block; padding: 10px 20px; border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 0.875rem; margin: 4px; cursor: pointer; border: none; transition: opacity 0.2s; }
        .btn:hover { opacity: 0.85; }
        .btn-primary { background: #2563EB; color: #fff; }
        .btn-success { background: #059669; color: #fff; }
        .btn-danger { background: #DC2626; color: #fff; }
        .btn-outline { background: transparent; border: 1px solid #475569; color: #CBD5E1; }
        .info { background: #1E3A5F; border-radius: 8px; padding: 16px; font-size: 0.8rem; color: #93C5FD; margin-top: 16px; text-align: left; line-height: 1.7; }
        .connected-info { background: #064E3B; border-radius: 8px; padding: 16px; font-size: 0.85rem; color: #6EE7B7; margin: 16px 0; text-align: left; line-height: 1.7; }
        .refresh { color: #94A3B8; font-size: 0.75rem; margin-top: 12px; }
        .test-result { background: #334155; border-radius: 8px; padding: 12px; font-size: 0.8rem; color: #CBD5E1; margin-top: 12px; text-align: left; word-break: break-all; }
        .footer { margin-top: 20px; padding-top: 16px; border-top: 1px solid #334155; font-size: 0.7rem; color: #64748B; }
    </style>
    <?php if ($state !== 'open'): ?>
    <meta http-equiv="refresh" content="10">
    <?php endif; ?>
</head>
<body>
<div class="card">
    <h1>📱 WhatsApp Connect</h1>
    <p class="subtitle">Sistema de Chamados - Iluminação Pública</p>
    
    <div class="status status-<?= htmlspecialchars($state) ?>">
        <?php
        echo match($state) {
            'open' => '✅ Conectado',
            'connecting' => '🔄 Aguardando conexão...',
            'close' => '❌ Desconectado',
            'api_offline' => '⚠️ API Offline',
            default => '❓ ' . htmlspecialchars($state)
        };
        ?>
    </div>
    
    <?php if ($state === 'api_offline'): ?>
    <p style="margin:16px 0;color:#F87171;">
        A Evolution API não está respondendo.<br>
        Verifique se o container Docker está rodando.
    </p>
    <div class="info">
        <strong>Comandos para verificar:</strong><br>
        <code style="color:#22D3EE">cd /opt/evolution-api && docker compose ps</code><br>
        <code style="color:#22D3EE">docker compose logs --tail=20</code><br>
        <code style="color:#22D3EE">docker compose restart</code>
    </div>
    
    <?php elseif ($state === 'open'): ?>
    <p style="margin-top:8px;color:#10B981;font-size:1.1rem;">
        ✅ WhatsApp conectado com sucesso!
    </p>
    
    <div class="connected-info">
        <strong>📋 Informações:</strong><br>
        <?php if ($instanceInfo): ?>
        • Instância: <strong><?= htmlspecialchars($instanceInfo['instance']['instanceName'] ?? 'default') ?></strong><br>
        • Número: <strong><?= htmlspecialchars($instanceInfo['instance']['owner'] ?? 'N/A') ?></strong><br>
        <?php endif; ?>
        • Status: <strong>Online</strong><br>
        • Notificações automáticas: <strong>Ativas</strong>
    </div>
    
    <?php
    // Teste rápido de envio
    if (isset($_GET['test'])) {
        $testNum = preg_replace('/[^0-9]/', '', $_GET['test']);
        if (strlen($testNum) >= 10) {
            $testMsg = "✅ *Teste de Conexão*\n\nSistema de Chamados - Iluminação Pública\nData: " . date('d/m/Y H:i:s') . "\n\nEsta é uma mensagem de teste. Se você recebeu, a integração está funcionando!";
            $testResult = evolutionRequest(
                "{$EVOLUTION_URL}/message/sendText/{$INSTANCE}",
                'POST',
                json_encode(['number' => "55{$testNum}", 'text' => $testMsg])
            );
            echo '<div class="test-result">';
            echo '<strong>📤 Teste de envio para ' . htmlspecialchars($testNum) . ':</strong><br>';
            if ($testResult['code'] === 201 || $testResult['code'] === 200) {
                echo '✅ Mensagem enviada com sucesso!';
            } else {
                echo '❌ Erro: ' . htmlspecialchars(json_encode($testResult['body']));
            }
            echo '</div>';
        }
    }
    ?>
    
    <div style="margin-top:20px;">
        <form style="display:inline-flex;gap:8px;align-items:center;flex-wrap:wrap;justify-content:center;" method="get">
            <input type="hidden" name="key" value="<?= htmlspecialchars($ADMIN_KEY) ?>">
            <input type="text" name="test" placeholder="DDD + Número (ex: 66984200403)" 
                   style="padding:8px 12px;border-radius:8px;border:1px solid #475569;background:#0F172A;color:#E2E8F0;font-size:0.85rem;width:220px;">
            <button type="submit" class="btn btn-success">📤 Testar Envio</button>
        </form>
    </div>
    
    <div style="margin-top:16px;">
        <a href="?key=<?= urlencode($ADMIN_KEY) ?>&action=logout" class="btn btn-danger" onclick="return confirm('Desconectar WhatsApp?')">🔌 Desconectar</a>
        <a href="?key=<?= urlencode($ADMIN_KEY) ?>" class="btn btn-outline">🔄 Atualizar</a>
    </div>
    
    <?php elseif ($qrData): ?>
    <div class="qr-container">
        <img src="<?= htmlspecialchars($qrData) ?>" alt="QR Code WhatsApp">
    </div>
    
    <?php if ($pairingCode): ?>
    <p style="color:#94A3B8;font-size:0.75rem;margin-bottom:4px;">Ou use o código de pareamento:</p>
    <div class="pairing-code"><?= htmlspecialchars($pairingCode) ?></div>
    <?php endif; ?>
    
    <div class="info">
        <strong>📖 Como conectar:</strong><br>
        1. Abra o <strong>WhatsApp</strong> no celular<br>
        2. Vá em <strong>⋮ Menu > Dispositivos vinculados</strong><br>
        3. Toque em <strong>Vincular dispositivo</strong><br>
        4. <strong>Escaneie o QR Code</strong> acima<br><br>
        ⏱️ O QR Code expira em ~60 segundos. Se expirar, a página atualiza automaticamente.
    </div>
    <p class="refresh">⏳ Atualizando automaticamente a cada 10 segundos...</p>
    
    <div style="margin-top:16px;">
        <a href="?key=<?= urlencode($ADMIN_KEY) ?>&action=restart" class="btn btn-primary">🔄 Gerar Novo QR</a>
    </div>
    
    <?php else: ?>
    <p style="margin:16px 0;color:#94A3B8;">QR Code ainda não disponível. Aguarde ou reinicie.</p>
    <a href="?key=<?= urlencode($ADMIN_KEY) ?>&action=restart" class="btn btn-primary">🔄 Reiniciar Instância</a>
    <p class="refresh">⏳ Atualizando automaticamente a cada 10 segundos...</p>
    <?php endif; ?>
    
    <div class="footer">
        Evolution API v2.2.3 • Servidor: 129.121.49.95 • <?= date('d/m/Y H:i:s') ?>
    </div>
</div>
</body>
</html>
