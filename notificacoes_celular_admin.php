<?php
require_once 'includes/auth_local.php';
require_once 'includes/email_local.php';
require_once 'includes/notificacoes_celular.php';

verificar_login();

// Apenas admin pode ver este painel
if (!eh_admin()) {
    header("Location: index.php");
    exit();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$sucesso_config = '';
$erro_config    = '';
$resultado_teste = null;
$resultado_diagnostico = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_post = $_POST['csrf_token'] ?? '';
    if (!is_string($csrf_post) || !hash_equals($csrf_token, $csrf_post)) {
        http_response_code(403);
        exit('Requisição inválida.');
    }

    $acao = sanitizar($_POST['acao'] ?? '');

    // ── Salvar configurações CallMeBot ──────────────────────────────────────
    if ($acao === 'salvar_callmebot') {
        $callmebot_ativo   = !empty($_POST['callmebot_ativo']);
        $apikey            = trim(sanitizar($_POST['callmebot_apikey'] ?? ''));
        $telefone_teste    = trim(sanitizar($_POST['callmebot_telefone_teste'] ?? ''));
        $telefone_admin    = trim(sanitizar($_POST['telefone_admin_whatsapp'] ?? ''));

        $config = carregar_configuracoes_sistema();
        $config['callmebot_ativo']           = $callmebot_ativo;
        $config['callmebot_apikey']          = $apikey;
        $config['callmebot_telefone_teste']  = $telefone_teste;
        $config['telefone_admin_whatsapp']   = $telefone_admin;
        $config['atualizado_em']             = date('Y-m-d H:i:s');
        salvar_configuracoes_sistema($config);

        $sucesso_config = '✅ Configurações do CallMeBot salvas com sucesso!';
    }

    // ── Enviar mensagem de teste ────────────────────────────────────────────
    if ($acao === 'testar_callmebot') {
        $config  = carregar_configuracoes_sistema();
        $apikey  = trim((string)($config['callmebot_apikey'] ?? ''));
        $telefone = celular_normalizar_telefone((string)($config['callmebot_telefone_teste'] ?? ''));

        if ($apikey === '') {
            $erro_config = '❌ Configure e salve a API Key antes de testar.';
        } elseif (strlen($telefone) < 10) {
            $erro_config = '❌ Configure e salve um telefone de teste válido antes de testar.';
        } else {
            $mensagem_teste = "🔔 Teste do sistema de chamados!\n\nSe você recebeu esta mensagem, a integração CallMeBot está funcionando corretamente.\n\nData: " . date('d/m/Y H:i:s');
            $resultado_teste = _enviar_callmebot($telefone, $mensagem_teste, $apikey);
            if ($resultado_teste['ok']) {
                $sucesso_config = '✅ Mensagem de teste enviada com sucesso via CallMeBot!';
            } else {
                $erro_config = '❌ Falha ao enviar: ' . htmlspecialchars($resultado_teste['erro'] ?? 'erro desconhecido');
            }
        }
    }

    // ── Diagnóstico rápido do fluxo completo de notificação ────────────────
    if ($acao === 'diagnostico_rapido') {
        $categoria_teste = 'Iluminação Pública';
        $titulo_teste = '[DIAGNÓSTICO] Teste automático de notificação - ' . date('d/m/Y H:i:s');
        $descricao_teste = "Chamado criado automaticamente pelo painel admin para testar envio de notificações por canais (dashboard, WhatsApp/SMS e email).";

        $chamado_teste = criar_chamado(
            $titulo_teste,
            $descricao_teste,
            'alta',
            [
                'usuario_id' => $_SESSION['usuario_id'] ?? null,
                'categoria' => $categoria_teste,
                'origem' => 'diagnostico_admin',
            ]
        );

        $resultado_diagnostico = notificar_prestadores_por_categoria($chamado_teste);
        $total_notificados = intval($resultado_diagnostico['prestadores_notificados'] ?? 0);

        if ($total_notificados > 0) {
            $sucesso_config = '✅ Diagnóstico executado. Chamado de teste #' . intval($chamado_teste['id']) . ' notificou ' . $total_notificados . ' prestador(es).';
        } else {
            $erro_config = '❌ Diagnóstico executado, mas nenhum prestador foi notificado para a categoria ' . $categoria_teste . '.';
        }
    }
}

$config_atual = carregar_configuracoes_sistema();
$historico_celular = obter_historico_notificacoes_celular();
$historico_recente = array_reverse(array_slice($historico_celular, -20));
$celular_ativo = celular_notificacoes_habilitadas();
$logs_notificacao_bruto = function_exists('obter_logs_notificacao_chamados') ? obter_logs_notificacao_chamados(200) : [];

$periodos_validos = ['todos', 'hoje', '7d', '30d'];
$filtro_periodo = (string)($_GET['periodo'] ?? '7d');
if (!in_array($filtro_periodo, $periodos_validos, true)) {
    $filtro_periodo = '7d';
}

$filtro_categoria = trim((string)($_GET['categoria'] ?? 'todas'));
if ($filtro_categoria === '') {
    $filtro_categoria = 'todas';
}

$canais_validos = ['todos', 'whatsapp_ok', 'sms_ok', 'email_ok', 'falha'];
$filtro_canal = (string)($_GET['canal'] ?? 'todos');
if (!in_array($filtro_canal, $canais_validos, true)) {
    $filtro_canal = 'todos';
}

$categorias_disponiveis = [];
foreach ($logs_notificacao_bruto as $item_log) {
    $categoria_log = trim((string)($item_log['chamado']['categoria'] ?? 'Outro'));
    if ($categoria_log === '') {
        $categoria_log = 'Outro';
    }
    $categorias_disponiveis[$categoria_log] = true;
}
$categorias_disponiveis = array_keys($categorias_disponiveis);
sort($categorias_disponiveis, SORT_NATURAL | SORT_FLAG_CASE);

if ($filtro_categoria !== 'todas' && !in_array($filtro_categoria, $categorias_disponiveis, true)) {
    $filtro_categoria = 'todas';
}

$inicio_periodo = null;
if ($filtro_periodo === 'hoje') {
    $inicio_periodo = strtotime('today');
} elseif ($filtro_periodo === '7d') {
    $inicio_periodo = strtotime('-7 days');
} elseif ($filtro_periodo === '30d') {
    $inicio_periodo = strtotime('-30 days');
}

$logs_notificacao = array_values(array_filter($logs_notificacao_bruto, function($item_log) use ($filtro_categoria, $filtro_canal, $inicio_periodo) {
    $categoria_log = trim((string)($item_log['chamado']['categoria'] ?? 'Outro'));
    if ($categoria_log === '') {
        $categoria_log = 'Outro';
    }

    if ($filtro_categoria !== 'todas' && $categoria_log !== $filtro_categoria) {
        return false;
    }

    if ($inicio_periodo !== null) {
        $momento = strtotime((string)($item_log['momento'] ?? ''));
        if ($momento === false || $momento < $inicio_periodo) {
            return false;
        }
    }

    if ($filtro_canal !== 'todos') {
        $resumo = $item_log['resumo'] ?? [];
        $detalhes = $item_log['detalhes'] ?? [];
        if ($filtro_canal === 'whatsapp_ok') {
            if (intval($resumo['whatsapp_enviados'] ?? 0) < 1) return false;
        } elseif ($filtro_canal === 'sms_ok') {
            if (intval($resumo['sms_enviados'] ?? 0) < 1) return false;
        } elseif ($filtro_canal === 'email_ok') {
            if (intval($resumo['emails_enviados'] ?? 0) < 1) return false;
        } elseif ($filtro_canal === 'falha') {
            $tem_falha = false;
            foreach ($detalhes as $det) {
                $r = $det['resultado'] ?? [];
                $p = $det['canais_previstos'] ?? [];
                if ((!empty($p['whatsapp']) && empty($r['whatsapp']))
                    || (!empty($p['sms']) && empty($r['sms']))
                    || (!empty($p['email']) && empty($r['email']))
                    || (!empty($r['erro']))
                ) {
                    $tem_falha = true;
                    break;
                }
            }
            if (!$tem_falha) return false;
        }
    }

    return true;
}));

$logs_notificacao = array_slice($logs_notificacao, 0, 50);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico de Notificações por Celular</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app-mobile.css">
    <style>
        body { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .container { max-width: 1200px; margin: 20px auto; background: white; padding: 30px; border-radius: 10px; }
        h1 { color: #333; margin-bottom: 30px; }
        .stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; border-radius: 8px; text-align: center; }
        .stat-card h3 { margin: 0; font-size: 24px; }
        .stat-card p { margin: 5px 0 0 0; opacity: 0.9; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th { background: #667eea; color: white; padding: 12px; text-align: left; }
        td { padding: 12px; border-bottom: 1px solid #eee; }
        tr:hover { background: #f5f5f5; }
        .badge-sms { background: #3498db; color: white; padding: 4px 8px; border-radius: 4px; font-size: 12px; }
        .badge-whatsapp { background: #27ae60; color: white; padding: 4px 8px; border-radius: 4px; font-size: 12px; }
        .badge-real { background: #16a34a; color: white; padding: 4px 8px; border-radius: 4px; font-size: 12px; }
        .badge-simulado { background: #9ca3af; color: white; padding: 4px 8px; border-radius: 4px; font-size: 12px; }
        .badge-erro { background: #dc2626; color: white; padding: 4px 8px; border-radius: 4px; font-size: 12px; }
        .mensagem { background: #f0f0f0; padding: 10px; border-radius: 5px; border-left: 4px solid #667eea; font-family: monospace; white-space: pre-wrap; font-size: 12px; }
        .box { background: #f9f9f9; padding: 20px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #667eea; }
        .back-link { display: inline-block; margin-bottom: 20px; color: #667eea; text-decoration: none; font-weight: bold; }
        .back-link:hover { text-decoration: underline; }
        .box-warning { margin-top: 20px; background: #fff4e5; border-left-color: #ffa726; }
        .box-info { margin-top: 20px; background: #ebf5fb; border-left-color: #42a5f5; }
        .box-callmebot { background: #f0fdf4; border-left: 4px solid #25d366; padding: 20px; border-radius: 8px; margin-bottom: 20px; }
        .box-neutral { margin-top: 30px; }
        .lead-strong { margin: 0; color: #334155; font-weight: bold; }
        .lead-copy { margin: 8px 0 0 0; color: #5f6b7a; }
        .lead-text { margin: 0; color: #334155; }
        .form-group { margin-bottom: 14px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 5px; color: #334155; font-size: 14px; }
        .form-group input[type="text"], .form-group input[type="password"] { width: 100%; max-width: 420px; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 14px; box-sizing: border-box; }
        .form-group small { color: #6b7280; font-size: 12px; margin-top: 4px; display: block; }
        .toggle-label { display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 600; }
        .btn-salvar { background: #667eea; color: white; border: none; padding: 10px 22px; border-radius: 6px; font-size: 14px; cursor: pointer; font-weight: 600; }
        .btn-salvar:hover { background: #5a6fd6; }
        .btn-testar { background: #25d366; color: white; border: none; padding: 10px 22px; border-radius: 6px; font-size: 14px; cursor: pointer; font-weight: 600; margin-left: 10px; }
        .btn-testar:hover { background: #1da851; }
        .steps { padding-left: 20px; margin: 10px 0 0 0; }
        .steps li { margin-bottom: 8px; color: #374151; font-size: 14px; }
        .steps code { background: #e5e7eb; padding: 2px 6px; border-radius: 4px; font-size: 13px; }
        .sucesso { background: #d1fae5; color: #065f46; padding: 12px 16px; border-radius: 6px; margin-bottom: 16px; font-weight: 600; }
        .erro { background: #fee2e2; color: #991b1b; padding: 12px 16px; border-radius: 6px; margin-bottom: 16px; font-weight: 600; }

        [data-theme="dark"] { background: linear-gradient(135deg, #060606 0%, #101522 100%); }
        [data-theme="dark"] .container,
        [data-theme="dark"] .box,
        [data-theme="dark"] .mensagem {
            background: rgba(18, 18, 18, 0.96);
            color: #e5e7eb;
        }

        [data-theme="dark"] h1,
        [data-theme="dark"] h3,
        [data-theme="dark"] .lead-strong,
        [data-theme="dark"] .lead-text,
        [data-theme="dark"] .box p {
            color: #f3f4f6;
        }

        [data-theme="dark"] .lead-copy,
        [data-theme="dark"] .back-link,
        [data-theme="dark"] code {
            color: #cbd5e1;
        }

        [data-theme="dark"] .box-warning {
            background: rgba(251, 146, 60, 0.12);
        }

        [data-theme="dark"] .box-info {
            background: rgba(66, 165, 245, 0.12);
        }
    </style>
</head>
<body data-user-type="<?php echo htmlspecialchars($_SESSION['usuario_tipo'] ?? 'admin'); ?>">
<div class="container">
    <a href="admin_local.php" class="back-link">← Voltar para Admin</a>
    
    <h1>📱 Notificações por Celular (WhatsApp)</h1>

    <?php if (!empty($sucesso_config)): ?>
        <div class="sucesso"><?php echo htmlspecialchars($sucesso_config); ?></div>
    <?php endif; ?>
    <?php if (!empty($erro_config)): ?>
        <div class="erro"><?php echo $erro_config; ?></div>
    <?php endif; ?>

    <div class="box box-warning">
        <p class="lead-strong">Status atual: <?php echo $celular_ativo ? 'ATIVO' : 'INATIVO'; ?></p>
        <p class="lead-copy">
            <?php
            $callmebot_ok = !empty($config_atual['callmebot_ativo']) && !empty($config_atual['callmebot_apikey']);
            if ($celular_ativo && $callmebot_ok):
            ?>
                Envio Real via CallMeBot ativo. As mensagens chegam de verdade no WhatsApp! 🟢
            <?php elseif ($celular_ativo): ?>
                Modo simulado — histórico salvo localmente. Configure o CallMeBot abaixo para envio real.
            <?php else: ?>
                O envio por celular está desativado na configuração do sistema.
            <?php endif; ?>
        </p>
    </div>

    <!-- ══ CallMeBot Config ══════════════════════════════════════════════ -->
    <div class="box-callmebot">
        <h3 style="margin-top:0; color:#065f46;">🟢 Configuração CallMeBot (WhatsApp Gratuito)</h3>

        <div style="background:#dcfce7; padding:14px; border-radius:6px; margin-bottom:18px;">
            <strong>Como ativar em 3 passos:</strong>
            <ol class="steps">
                <li>Adicione o número <code>+34 644 91 90 95</code> na sua agenda como "CallMeBot"</li>
                <li>Envie a mensagem exata pelo WhatsApp:<br>
                    <code>I allow callmebot to send me messages</code></li>
                <li>Você receberá a <strong>apikey</strong> por WhatsApp em segundos — cole abaixo junto com o seu número</li>
            </ol>
            <small style="color:#374151;">⚠️ O número deve estar no formato internacional sem '+' (ex: <code>5511999990001</code>)</small>
        </div>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="acao" value="salvar_callmebot">

            <div class="form-group">
                <label class="toggle-label">
                    <input type="checkbox" name="callmebot_ativo" value="1" <?php echo !empty($config_atual['callmebot_ativo']) ? 'checked' : ''; ?>>
                    Ativar envio real via CallMeBot
                </label>
                <small>Quando ativo, as notificações chegam de verdade no WhatsApp dos prestadores</small>
            </div>

            <div class="form-group">
                <label for="callmebot_apikey">🔑 API Key do CallMeBot</label>
                <input type="text" id="callmebot_apikey" name="callmebot_apikey"
                       value="<?php echo htmlspecialchars((string)($config_atual['callmebot_apikey'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                       placeholder="Ex: 1234567">
                <small>A apikey que o CallMeBot enviou para o seu WhatsApp</small>
            </div>

            <div class="form-group">
                <label for="callmebot_telefone_teste">📞 Telefone para teste (seu número)</label>
                <input type="text" id="callmebot_telefone_teste" name="callmebot_telefone_teste"
                       value="<?php echo htmlspecialchars((string)($config_atual['callmebot_telefone_teste'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                       placeholder="Ex: 5511999990001 (sem + ou espaços)">
                <small>Número que receberá a mensagem de teste — deve ser o mesmo que ativou o CallMeBot</small>
            </div>

            <div class="form-group">
                <label for="telefone_admin_whatsapp">👤 Telefone do Administrador (recebe TODOS os chamados)</label>
                <input type="text" id="telefone_admin_whatsapp" name="telefone_admin_whatsapp"
                       value="<?php echo htmlspecialchars((string)($config_atual['telefone_admin_whatsapp'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                       placeholder="Ex: 556684200403 (sem + ou espaços)">
                <small>Este número receberá notificação de <strong>todos</strong> os chamados, independente da categoria ou prestador</small>
            </div>

            <button type="submit" class="btn-salvar">💾 Salvar Configurações</button>
        </form>

        <?php if (!empty($config_atual['callmebot_apikey'])): ?>
        <form method="POST" action="" style="display:inline;">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="acao" value="testar_callmebot">
            <button type="submit" class="btn-testar">📲 Enviar mensagem de teste agora</button>
        </form>
        <?php endif; ?>
    </div>

    <div class="box box-info">
        <p class="lead-text"><strong>Telefones dos prestadores:</strong> para que as notificações reais funcionem, cada prestador cadastrado em <code>data/prestadores.json</code> precisa ter o telefone no formato internacional (ex: <code>5511999990001</code>) e ter ativado o CallMeBot <strong>com o próprio número</strong>.</p>
        <p class="lead-text" style="margin-top:8px;">💡 <strong>Alternativa:</strong> o plano Twilio Business permite enviar para qualquer número sem esse pré-requisito.</p>
    </div>

    <div class="box box-neutral">
        <h3>🧪 Diagnóstico rápido de notificação</h3>
        <p class="lead-copy">Cria 1 chamado de teste em Iluminação Pública e dispara o fluxo completo para validar matching de prestador e canais.</p>
        <form method="POST" action="" style="margin-top:12px;">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="acao" value="diagnostico_rapido">
            <button type="submit" class="btn-salvar">▶ Executar diagnóstico agora</button>
        </form>

        <?php if (is_array($resultado_diagnostico)): ?>
            <div style="margin-top:14px; background:#eef2ff; border-radius:8px; padding:12px;">
                <strong>Resumo do último diagnóstico desta execução:</strong><br>
                Prestadores notificados: <?php echo intval($resultado_diagnostico['prestadores_notificados'] ?? 0); ?><br>
                WhatsApp enviados: <?php echo intval($resultado_diagnostico['notificacoes_whatsapp_enviadas'] ?? 0); ?><br>
                SMS enviados: <?php echo intval($resultado_diagnostico['notificacoes_sms_enviadas'] ?? 0); ?><br>
                Emails enviados: <?php echo intval($resultado_diagnostico['emails_enviados'] ?? 0); ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="box box-neutral">
        <h3>📊 Histórico de envios</h3>
        <p>Total de registros: <strong><?php echo count($historico_celular); ?></strong></p>
    </div>

    <div class="box box-neutral">
        <h3>Últimos 20 envios</h3>
        <?php if (empty($historico_recente)): ?>
            <p>Nenhum envio de celular registrado ainda.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Tipo</th>
                        <th>Telefone</th>
                        <th>Status</th>
                        <th>Detalhe</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($historico_recente as $item): ?>
                        <?php
                            $status_val = (string)($item['status'] ?? '-');
                            $badge_class = 'badge-simulado';
                            if ($status_val === 'enviado_real') $badge_class = 'badge-real';
                            elseif (strpos($status_val, 'erro') !== false) $badge_class = 'badge-erro';
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars((string)($item['enviado_em'] ?? '-')); ?></td>
                            <td><span class="badge-whatsapp"><?php echo htmlspecialchars((string)($item['tipo'] ?? '-')); ?></span></td>
                            <td><?php echo htmlspecialchars((string)($item['telefone'] ?? '-')); ?></td>
                            <td><span class="<?php echo $badge_class; ?>"><?php echo htmlspecialchars($status_val); ?></span></td>
                            <td style="font-size:12px; color:#6b7280;"><?php echo htmlspecialchars((string)($item['detalhe'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="box box-neutral">
        <h3>📋 Log detalhado por chamado</h3>

        <form method="GET" action="" style="display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap; margin-bottom:12px;">
            <div>
                <label for="filtro_periodo" style="display:block; font-weight:600; margin-bottom:4px; color:#334155; font-size:14px;">Período</label>
                <select id="filtro_periodo" name="periodo" style="padding:9px 10px; border:1px solid #cbd5e1; border-radius:6px; min-width:130px;">
                    <option value="todos" <?php echo $filtro_periodo === 'todos' ? 'selected' : ''; ?>>Todos</option>
                    <option value="hoje" <?php echo $filtro_periodo === 'hoje' ? 'selected' : ''; ?>>Hoje</option>
                    <option value="7d" <?php echo $filtro_periodo === '7d' ? 'selected' : ''; ?>>Últimos 7 dias</option>
                    <option value="30d" <?php echo $filtro_periodo === '30d' ? 'selected' : ''; ?>>Últimos 30 dias</option>
                </select>
            </div>

            <div>
                <label for="filtro_categoria" style="display:block; font-weight:600; margin-bottom:4px; color:#334155; font-size:14px;">Categoria</label>
                <select id="filtro_categoria" name="categoria" style="padding:9px 10px; border:1px solid #cbd5e1; border-radius:6px; min-width:200px;">
                    <option value="todas" <?php echo $filtro_categoria === 'todas' ? 'selected' : ''; ?>>Todas</option>
                    <?php foreach ($categorias_disponiveis as $categoria_opcao): ?>
                        <option value="<?php echo htmlspecialchars($categoria_opcao, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $filtro_categoria === $categoria_opcao ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($categoria_opcao); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label for="filtro_canal" style="display:block; font-weight:600; margin-bottom:4px; color:#334155; font-size:14px;">Canal</label>
                <select id="filtro_canal" name="canal" style="padding:9px 10px; border:1px solid #cbd5e1; border-radius:6px; min-width:180px;">
                    <option value="todos" <?php echo $filtro_canal === 'todos' ? 'selected' : ''; ?>>Todos os canais</option>
                    <option value="whatsapp_ok" <?php echo $filtro_canal === 'whatsapp_ok' ? 'selected' : ''; ?>>✅ WhatsApp enviado</option>
                    <option value="sms_ok" <?php echo $filtro_canal === 'sms_ok' ? 'selected' : ''; ?>>✅ SMS enviado</option>
                    <option value="email_ok" <?php echo $filtro_canal === 'email_ok' ? 'selected' : ''; ?>>✅ Email enviado</option>
                    <option value="falha" <?php echo $filtro_canal === 'falha' ? 'selected' : ''; ?>>❌ Com falha</option>
                </select>
            </div>

            <button type="submit" class="btn-salvar">Filtrar</button>
            <a href="notificacoes_celular_admin.php" style="padding:10px 16px; background:#e5e7eb; color:#374151; border-radius:6px; font-size:14px; font-weight:600; text-decoration:none;">Limpar</a>
        </form>

        <p style="margin: 0 0 10px 0; color:#475569; font-size:13px;">Mostrando <?php echo count($logs_notificacao); ?> registro(s) com os filtros atuais.</p>

        <?php if (empty($logs_notificacao)): ?>
            <p>Nenhum log detalhado encontrado ainda.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Chamado</th>
                        <th>Canais</th>
                        <th>Prestadores</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs_notificacao as $log_item): ?>
                        <?php
                            $chamado_log = $log_item['chamado'] ?? [];
                            $resumo_log  = $log_item['resumo'] ?? [];
                            $detalhes_log = $log_item['detalhes'] ?? [];

                            $wpp_ok   = intval($resumo_log['whatsapp_enviados'] ?? 0) > 0;
                            $sms_ok   = intval($resumo_log['sms_enviados'] ?? 0) > 0;
                            $email_ok = intval($resumo_log['emails_enviados'] ?? 0) > 0;

                            $tem_falha_row = false;
                            foreach ($detalhes_log as $det) {
                                $r = $det['resultado'] ?? [];
                                $p = $det['canais_previstos'] ?? [];
                                if ((!empty($p['whatsapp']) && empty($r['whatsapp']))
                                    || (!empty($p['sms']) && empty($r['sms']))
                                    || (!empty($p['email']) && empty($r['email']))
                                    || (!empty($r['erro']))
                                ) { $tem_falha_row = true; break; }
                            }
                        ?>
                        <tr style="<?php echo $tem_falha_row ? 'background:#fff1f1;' : ''; ?>">
                            <td style="white-space:nowrap;"><?php echo htmlspecialchars((string)($log_item['momento'] ?? '-')); ?></td>
                            <td>
                                <span style="color:#6366f1;font-weight:600;">#<?php echo intval($chamado_log['id'] ?? 0); ?></span>
                                <span style="margin-left:4px;font-size:12px;background:#f1f5f9;padding:2px 6px;border-radius:4px;"><?php echo htmlspecialchars((string)($chamado_log['categoria'] ?? '')); ?></span><br>
                                <span style="font-size:11px;color:#64748b;"><?php echo htmlspecialchars(mb_strimwidth((string)($chamado_log['titulo'] ?? ''), 0, 60, '…')); ?></span>
                            </td>
                            <td style="white-space:nowrap; font-size:13px;">
                                <?php if ($wpp_ok): ?>
                                    <span style="background:#dcfce7;color:#166534;padding:2px 7px;border-radius:4px;margin:2px 1px;display:inline-block;">📱 WhatsApp</span>
                                <?php elseif (!empty(array_filter($detalhes_log, fn($d) => !empty($d['canais_previstos']['whatsapp'])))): ?>
                                    <span style="background:#fee2e2;color:#991b1b;padding:2px 7px;border-radius:4px;margin:2px 1px;display:inline-block;">📱 WPP ✗</span>
                                <?php endif; ?>

                                <?php if ($sms_ok): ?>
                                    <span style="background:#dbeafe;color:#1e40af;padding:2px 7px;border-radius:4px;margin:2px 1px;display:inline-block;">💬 SMS</span>
                                <?php elseif (!empty(array_filter($detalhes_log, fn($d) => !empty($d['canais_previstos']['sms'])))): ?>
                                    <span style="background:#fee2e2;color:#991b1b;padding:2px 7px;border-radius:4px;margin:2px 1px;display:inline-block;">💬 SMS ✗</span>
                                <?php endif; ?>

                                <?php if ($email_ok): ?>
                                    <span style="background:#fef3c7;color:#92400e;padding:2px 7px;border-radius:4px;margin:2px 1px;display:inline-block;">✉️ Email</span>
                                <?php elseif (!empty(array_filter($detalhes_log, fn($d) => !empty($d['canais_previstos']['email'])))): ?>
                                    <span style="background:#fee2e2;color:#991b1b;padding:2px 7px;border-radius:4px;margin:2px 1px;display:inline-block;">✉️ Email ✗</span>
                                <?php endif; ?>

                                <?php if ($tem_falha_row): ?>
                                    <br><span style="font-size:11px;color:#dc2626;">⚠️ canal(is) com falha</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:12px;">
                                <?php foreach ($detalhes_log as $det): ?>
                                    <?php
                                        $r = $det['resultado'] ?? [];
                                        $tem_erro_det = !empty($r['erro']);
                                        $nome_det = htmlspecialchars((string)($det['prestador_nome'] ?? 'Prestador'));
                                        $esp_det = htmlspecialchars(mb_strimwidth((string)($det['especialidade'] ?? ''), 0, 30, '…'));
                                    ?>
                                    <div style="margin-bottom:4px;">
                                        <strong><?php echo $nome_det; ?></strong>
                                        <span style="color:#64748b;">(<?php echo $esp_det; ?>)</span><br>
                                        Dashboard: <?php echo !empty($r['dashboard']) ? '✅' : '❌'; ?>
                                        WPP: <?php echo !empty($r['whatsapp']) ? '✅' : '—'; ?>
                                        SMS: <?php echo !empty($r['sms']) ? '✅' : '—'; ?>
                                        Email: <?php echo !empty($r['email']) ? '✅' : '—'; ?>
                                        <?php if ($tem_erro_det): ?>
                                            <br><span style="color:#dc2626;font-size:11px;">Erro: <?php echo htmlspecialchars($r['erro']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
<script src="js/theme-manager.js"></script>
<script src="js/app-mobile.js"></script>
</body>
</html>


