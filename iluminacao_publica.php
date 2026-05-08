<?php
require_once 'includes/auth_local.php';
require_once 'includes/email_local.php';
require_once 'includes/notificacoes_celular.php';
require_once 'includes/notificacoes_publico.php';
require_once 'includes/notificacoes_whatsapp_clientes.php';

function normalizar_coordenada_publica($valor, $min, $max) {
    $valor = str_replace(',', '.', trim((string)$valor));
    if ($valor === '' || !is_numeric($valor)) {
        return null;
    }

    $numero = (float)$valor;
    if ($numero < $min || $numero > $max) {
        return null;
    }

    return round($numero, 6);
}

$erro = '';
$sucesso = '';
$protocolo = null;

// PRG: recuperar mensagem de sucesso da sessão após redirect
if (isset($_GET['enviado']) && $_GET['enviado'] === '1' && isset($_SESSION['flash_sucesso'])) {
    $sucesso = $_SESSION['flash_sucesso'];
    $protocolo = $_SESSION['flash_protocolo'] ?? null;
    unset($_SESSION['flash_sucesso'], $_SESSION['flash_protocolo']);
}

$ruas_disponiveis = obter_ruas_iluminacao_publica();
$setores = obter_setores_solicitante_configurados();
$setor_padrao = in_array('Secretaria Obras', $setores, true)
    ? 'Secretaria Obras'
    : ($setores[0] ?? 'Secretaria Obras');
$csrf_token = obter_csrf_token();

$dados_form = [
    'nome' => trim((string)($_POST['nome'] ?? '')),
    'telefone' => trim((string)($_POST['telefone'] ?? '')),
    'endereco' => trim((string)($_POST['endereco'] ?? '')),
    'rua' => trim((string)($_POST['rua'] ?? '')),
    'numero_ponto' => trim((string)($_POST['numero_ponto'] ?? '')),
    'complemento' => trim((string)($_POST['complemento'] ?? '')),
    'descricao_extra' => trim((string)($_POST['descricao_extra'] ?? '')),
    'gps_latitude' => trim((string)($_POST['gps_latitude'] ?? '')),
    'gps_longitude' => trim((string)($_POST['gps_longitude'] ?? '')),
    'gps_precisao' => trim((string)($_POST['gps_precisao'] ?? '')),
    'gps_capturado_em' => trim((string)($_POST['gps_capturado_em'] ?? '')),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_post = $_POST['csrf_token'] ?? '';
    if (!validar_csrf_token($csrf_post)) {
        $erro = 'Sessão expirada. Atualize a página e tente novamente.';
    } else {

    $nome = trim($dados_form['nome']);
    $telefone = trim($dados_form['telefone']);
    $endereco = trim($dados_form['endereco']);
    $rua = trim($dados_form['rua']);
    $numero_ponto = trim($dados_form['numero_ponto']);
    $complemento = trim($dados_form['complemento']);
    $descricao_extra = trim($dados_form['descricao_extra']);

    $gps_latitude = normalizar_coordenada_publica($dados_form['gps_latitude'], -90, 90);
    $gps_longitude = normalizar_coordenada_publica($dados_form['gps_longitude'], -180, 180);
    $gps_precisao_raw = str_replace(',', '.', $dados_form['gps_precisao']);
    $gps_precisao = null;
    if ($gps_precisao_raw !== '' && is_numeric($gps_precisao_raw)) {
        $gps_precisao = round((float)$gps_precisao_raw, 2);
    }

    $gps_timestamp = null;
    if ($dados_form['gps_capturado_em'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $dados_form['gps_capturado_em'])) {
        $gps_timestamp = $dados_form['gps_capturado_em'];
    }

    $telefone_numeros = preg_replace('/\D+/', '', $dados_form['telefone']);

    if ($nome === '' || $telefone === '' || $endereco === '' || $rua === '') {
        $erro = 'Nome, telefone, endereço e rua do ponto são obrigatórios.';
    } elseif (strlen($telefone_numeros) < 10) {
        $erro = 'Informe um telefone com DDD para contato.';
    } elseif ($gps_latitude === null || $gps_longitude === null) {
        $erro = 'Marque ou capture o ponto GPS da iluminação antes de enviar.';
    } else {
        $titulo = 'Iluminação Pública - ' . $rua;
        if ($numero_ponto !== '') {
            $titulo .= ' - ' . $numero_ponto;
        }

        $descricao_linhas = [
            'Solicitação pública de manutenção em iluminação pública.',
            '',
            'Solicitante: ' . $nome,
            'Telefone: ' . $telefone,
            'Endereço do solicitante: ' . $endereco,
            'Rua do ponto com problema: ' . $rua,
        ];

        if ($numero_ponto !== '') {
            $descricao_linhas[] = 'Número/identificação do ponto: ' . $numero_ponto;
        }
        if ($complemento !== '') {
            $descricao_linhas[] = 'Ponto de referência: ' . $complemento;
        }
        if ($descricao_extra !== '') {
            $descricao_linhas[] = '';
            $descricao_linhas[] = 'Detalhes informados:';
            $descricao_linhas[] = $descricao_extra;
        }

        $gps_meta = [
            'latitude' => $gps_latitude,
            'longitude' => $gps_longitude,
            'precisao_metros' => $gps_precisao,
            'capturado_em' => $gps_timestamp,
        ];

        $chamado = criar_chamado(
            $titulo,
            implode("\n", $descricao_linhas),
            'media',
            [
                'usuario_id' => null,
                'categoria' => 'Iluminação Pública',
                'setor_solicitante' => $setor_padrao,
                'localizacao_gps' => $gps_meta,
                'origem' => 'publico_iluminacao',
                'solicitante_publico' => [
                    'nome' => $nome,
                    'telefone' => $telefone,
                    'endereco' => $endereco,
                    'rua' => $rua,
                    'numero' => $numero_ponto,
                    'complemento' => $complemento,
                ],
            ]
        );

        $notificacoes = notificar_prestadores_por_categoria($chamado);
        $protocolo = intval($chamado['id'] ?? 0);
        
        // 📱 NOTIFICAÇÕES (protegidas contra erros para não impedir o PRG)
        try {
        $chamado_publico = array_merge($chamado, [
            'nome' => $nome,
            'telefone' => $telefone,
            'email' => trim((string)($_POST['email'] ?? '')),
            'endereco' => $endereco,
            'rua' => $rua,
            'numero_ponto' => $numero_ponto,
            'descricao' => $titulo,
            'data_criacao' => date('Y-m-d H:i:s')
        ]);
        enviar_notificacao_publico($protocolo, 'criacao', $chamado_publico);
        
        // 📱 Enviar notificação WhatsApp ao CLIENTE
        $mensagem_cliente = construir_mensagem_notificacao('criacao', [
            'protocolo' => $protocolo,
            'rua' => $rua,
            'numero_ponto' => $numero_ponto,
            'descricao' => $titulo
        ]);
        $resultado_cliente = enviar_notificacao_whatsapp_cliente($telefone, $mensagem_cliente, $nome, $protocolo);
        
        // 📢 Notificar ADMIN com dados do chamado + link para contato com cliente
        require_once 'includes/whatsapp_api.php';
        $api_wpp = new EvolutionWhatsAppAPI();
        $msg_admin = "📋 *Novo Chamado Registrado*\n\n" .
                     "Protocolo: #{$protocolo}\n" .
                     "Solicitante: {$nome}\n" .
                     "Telefone: {$telefone}\n" .
                     "Local: {$rua}, nº {$numero_ponto}\n" .
                     "Descrição: {$titulo}\n" .
                     "Data: " . date('d/m/Y H:i') . "\n\n";
        
        // Se o envio direto ao cliente gerou fallback (link wa.me), inclui o link na msg do admin
        if (isset($resultado_cliente['tipo']) && $resultado_cliente['tipo'] === 'fallback_wame') {
            $msg_admin .= "⚠️ *Envio direto indisponível*\n" .
                          "📱 Clique para notificar o cliente:\n" .
                          $resultado_cliente['link'];
        } else {
            $msg_admin .= "✅ Cliente notificado via WhatsApp automaticamente.";
        }
        $api_wpp->notificar_admin($msg_admin);
        } catch (\Throwable $e) {
            error_log('Erro nas notificações do chamado #' . $protocolo . ': ' . $e->getMessage());
        }
        
        $sucesso = 'Solicitação enviada com sucesso. Use o protocolo #' . $protocolo . ' para acompanhamento interno.';

        if (($notificacoes['prestadores_notificados'] ?? 0) > 0) {
            $sucesso .= ' Prestadores da especialidade já foram notificados.';
        }
        if (($notificacoes['notificacoes_whatsapp_enviadas'] ?? 0) > 0 || ($notificacoes['notificacoes_sms_enviadas'] ?? 0) > 0) {
            $sucesso .= ' O aviso também foi encaminhado para o celular dos prestadores cadastrados.';
        }

        // PRG: salvar na sessão e redirecionar para evitar resubmissão
        $_SESSION['flash_sucesso'] = $sucesso;
        $_SESSION['flash_protocolo'] = $protocolo;
        header('Location: iluminacao_publica.php?enviado=1');
        exit;
    }
    } // end else (CSRF valid)
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportar Problema - Iluminação Pública</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Outfit', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: var(--bg-secondary, #f9fafb);
            color: var(--text-primary, #1f2937);
            min-height: 100vh;
        }

        /* ── Top Bar ── */
        .top-bar {
            background: linear-gradient(135deg, var(--primary, #6366f1) 0%, var(--secondary, #ec4899) 100%);
            color: #fff;
            padding: 16px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: var(--shadow-lg, 0 10px 15px -3px rgba(0,0,0,0.1));
        }
        .top-bar-title { display: flex; align-items: center; gap: 10px; }
        .top-bar-title span.icon { font-size: 24px; }
        .top-bar-title h1 { font-size: 17px; font-weight: 600; }
        .top-bar-links { display: flex; gap: 8px; }
        .top-bar-links a {
            color: rgba(255,255,255,0.92);
            text-decoration: none;
            font-size: 13px;
            padding: 8px 14px;
            border-radius: var(--radius-md, 10px);
            border: 1px solid rgba(255,255,255,0.28);
            transition: var(--transition, all 0.3s cubic-bezier(0.4,0,0.2,1));
            backdrop-filter: blur(4px);
        }
        .top-bar-links a:hover { background: rgba(255,255,255,0.18); }

        /* ── Wizard Container ── */
        .wizard-wrap {
            max-width: 560px;
            margin: 0 auto;
            padding: 24px 16px 48px;
        }

        /* ── Progress Steps ── */
        .steps {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0;
            margin-bottom: 28px;
            padding: 0 10px;
        }
        .step-item {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .step-circle {
            width: 38px; height: 38px;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 15px;
            background: var(--bg-tertiary, #f3f4f6);
            color: var(--text-light, #9ca3af);
            transition: var(--transition, all 0.3s cubic-bezier(0.4,0,0.2,1));
            flex-shrink: 0;
        }
        .step-circle.active {
            background: var(--primary, #6366f1);
            color: #fff;
            box-shadow: 0 4px 16px rgba(99,102,241,0.35);
        }
        .step-circle.done {
            background: var(--success, #10b981);
            color: #fff;
        }
        .step-label {
            font-size: 13px;
            font-weight: 600;
            color: var(--text-light, #9ca3af);
            display: none;
            transition: var(--transition);
        }
        .step-item.active .step-label { display: block; color: var(--primary, #6366f1); }
        .step-item.done .step-label { display: block; color: var(--success, #10b981); }
        .step-line {
            width: 44px; height: 3px;
            background: var(--bg-tertiary, #f3f4f6);
            border-radius: 3px;
            margin: 0 6px;
            transition: background 0.4s ease;
        }
        .step-line.done { background: var(--success, #10b981); }

        /* ── Cards ── */
        .card {
            background: var(--bg-primary, #ffffff);
            border-radius: var(--radius-xl, 18px);
            padding: 28px 24px;
            box-shadow: var(--shadow-lg, 0 10px 15px -3px rgba(0,0,0,0.1));
            border: 1px solid var(--border, #e5e7eb);
            animation: slideUp 0.4s cubic-bezier(0.4,0,0.2,1);
        }

        .card-header {
            text-align: center;
            margin-bottom: 28px;
        }
        .card-header .card-icon {
            width: 56px; height: 56px;
            margin: 0 auto 12px;
            display: flex; align-items: center; justify-content: center;
            font-size: 28px;
            background: linear-gradient(135deg, rgba(99,102,241,0.1), rgba(236,72,153,0.1));
            border-radius: 16px;
        }
        .card-header h2 {
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 6px;
            color: var(--text-primary, #1f2937);
        }
        .card-header p {
            font-size: 14px;
            color: var(--text-secondary, #6b7280);
            line-height: 1.55;
        }

        /* ── Form Fields ── */
        .field { margin-bottom: 20px; }
        .field label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 6px;
            color: var(--text-primary, #1f2937);
        }
        .field label .req { color: var(--danger, #ef4444); margin-left: 2px; }

        .field input,
        .field textarea {
            width: 100%;
            font: inherit;
            padding: 13px 16px;
            border: 1.5px solid var(--border, #e5e7eb);
            border-radius: var(--radius-lg, 14px);
            font-size: 15px;
            color: var(--text-primary, #1f2937);
            background: var(--bg-primary, #ffffff);
            transition: var(--transition, all 0.3s cubic-bezier(0.4,0,0.2,1));
        }
        .field input:focus,
        .field textarea:focus {
            outline: none;
            border-color: var(--primary, #6366f1);
            box-shadow: 0 0 0 3px rgba(99,102,241,0.15);
        }
        .field textarea { min-height: 90px; resize: vertical; }
        .field .hint {
            font-size: 12px;
            color: var(--text-light, #9ca3af);
            margin-top: 5px;
        }

        /* ── Map ── */
        .map-container { margin-bottom: 18px; }
        .map-container > label { color: var(--text-primary, #1f2937) !important; }
        #mapaGps {
            width: 100%;
            height: 280px;
            border-radius: var(--radius-lg, 14px);
            overflow: hidden;
            border: 1.5px solid var(--border, #e5e7eb);
        }
        .map-btn-row {
            display: flex;
            gap: 10px;
            margin-bottom: 10px;
        }
        .map-btn {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 13px 12px;
            border: 1.5px solid var(--border, #e5e7eb);
            border-radius: var(--radius-lg, 14px);
            background: var(--bg-primary, #fff);
            font: inherit;
            font-size: 14px;
            font-weight: 600;
            color: var(--primary, #6366f1);
            cursor: pointer;
            transition: var(--transition, all 0.3s cubic-bezier(0.4,0,0.2,1));
        }
        .map-btn:hover { border-color: var(--primary, #6366f1); background: rgba(99,102,241,0.04); }
        .map-btn:active { transform: scale(0.97); }
        .map-btn .ico { font-size: 18px; }

        .gps-status {
            text-align: center;
            padding: 10px 14px;
            border-radius: var(--radius-md, 10px);
            font-size: 13px;
            font-weight: 500;
            margin-top: 10px;
            transition: var(--transition, all 0.3s cubic-bezier(0.4,0,0.2,1));
        }
        .gps-status.ok { background: rgba(16,185,129,0.1); color: #047857; }
        .gps-status.waiting { background: rgba(245,158,11,0.1); color: #92400e; }
        .gps-status.error { background: rgba(239,68,68,0.08); color: #b91c1c; }

        .gps-hidden { display: none; }

        /* ── Navigation Buttons ── */
        .nav-btns {
            display: flex;
            gap: 12px;
            margin-top: 28px;
        }
        .nav-btns .btn-back {
            flex: 0 0 auto;
            padding: 14px 18px;
            border: 1.5px solid var(--border, #e5e7eb);
            border-radius: var(--radius-lg, 14px);
            background: var(--bg-primary, #fff);
            font: inherit;
            font-size: 15px;
            font-weight: 600;
            color: var(--text-secondary, #6b7280);
            cursor: pointer;
            transition: var(--transition, all 0.3s cubic-bezier(0.4,0,0.2,1));
        }
        .nav-btns .btn-back:hover { border-color: var(--text-light, #9ca3af); background: var(--bg-secondary, #f9fafb); }
        .nav-btns .btn-next,
        .nav-btns .btn-submit {
            flex: 1;
            padding: 14px 24px;
            border: none;
            border-radius: var(--radius-lg, 14px);
            font: inherit;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: var(--transition, all 0.3s cubic-bezier(0.4,0,0.2,1));
        }
        .nav-btns .btn-next {
            background: linear-gradient(135deg, var(--primary, #6366f1), var(--primary-dark, #4f46e5));
            color: #fff;
            box-shadow: 0 6px 20px rgba(99,102,241,0.28);
        }
        .nav-btns .btn-next:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 28px rgba(99,102,241,0.35);
        }
        .nav-btns .btn-next:active { transform: translateY(0); }
        .nav-btns .btn-submit {
            background: linear-gradient(135deg, var(--primary, #6366f1) 0%, var(--secondary, #ec4899) 100%);
            color: #fff;
            box-shadow: 0 6px 24px rgba(99,102,241,0.3);
        }
        .nav-btns .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(99,102,241,0.38);
        }
        .nav-btns .btn-submit:active { transform: translateY(0); }

        /* ── Success Card ── */
        .success-card {
            text-align: center;
            padding: 40px 24px;
        }
        .success-card .success-icon { font-size: 56px; margin-bottom: 16px; }
        .success-card h2 { font-size: 22px; font-weight: 700; color: var(--success, #10b981); margin-bottom: 8px; }
        .success-card p { color: var(--text-secondary, #6b7280); line-height: 1.6; margin-bottom: 16px; }
        .success-card .protocol-box {
            display: inline-block;
            background: rgba(16,185,129,0.08);
            border: 2px solid rgba(16,185,129,0.25);
            border-radius: 16px;
            padding: 16px 28px;
            margin: 12px 0 20px;
        }
        .success-card .protocol-box .label { font-size: 11px; color: #047857; text-transform: uppercase; font-weight: 700; letter-spacing: 0.06em; }
        .success-card .protocol-box .number { font-size: 32px; font-weight: 700; color: #047857; }
        .success-links { display: flex; flex-direction: column; gap: 10px; margin-top: 12px; }
        .success-links a {
            display: flex; align-items: center; justify-content: center; gap: 8px;
            padding: 14px;
            border-radius: var(--radius-lg, 14px);
            font-weight: 600;
            text-decoration: none;
            font-size: 15px;
            transition: var(--transition, all 0.3s cubic-bezier(0.4,0,0.2,1));
        }
        .success-links .link-primary {
            background: linear-gradient(135deg, var(--primary, #6366f1), var(--primary-dark, #4f46e5));
            color: #fff;
            box-shadow: 0 4px 14px rgba(99,102,241,0.25);
        }
        .success-links .link-primary:hover { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(99,102,241,0.3); }
        .success-links .link-secondary {
            border: 1.5px solid var(--border, #e5e7eb);
            color: var(--text-secondary, #6b7280);
            background: var(--bg-primary, #fff);
        }
        .success-links .link-secondary:hover { border-color: var(--primary, #6366f1); color: var(--primary, #6366f1); }

        /* ── Error Box ── */
        .error-box {
            background: rgba(239,68,68,0.06);
            border: 1px solid rgba(239,68,68,0.2);
            color: #b91c1c;
            border-radius: var(--radius-lg, 14px);
            padding: 14px 18px;
            margin-bottom: 20px;
            font-size: 14px;
            font-weight: 500;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }
        .error-box .ico { font-size: 20px; flex-shrink: 0; }

        /* ── Step Sections ── */
        .step-section { display: none; opacity: 0; transform: translateY(12px); }
        .step-section.active { display: block; animation: slideUp 0.4s cubic-bezier(0.4,0,0.2,1) forwards; }

        /* ── Review Section ── */
        .review-list { list-style: none; padding: 0; }
        .review-list li {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            padding: 13px 0;
            border-bottom: 1px solid var(--bg-tertiary, #f3f4f6);
            font-size: 14px;
            gap: 12px;
        }
        .review-list li:last-child { border-bottom: none; }
        .review-list .rl-label { color: var(--text-secondary, #6b7280); font-weight: 500; flex-shrink: 0; }
        .review-list .rl-value { color: var(--text-primary, #1f2937); font-weight: 600; text-align: right; word-break: break-word; }

        /* ── Dark Mode ── */
        [data-theme="dark"] body { background: #0f172a; color: #e2e8f0; }
        [data-theme="dark"] .top-bar { background: linear-gradient(135deg, #4338ca, #9333ea); }
        [data-theme="dark"] .card { background: #1e293b; border-color: #334155; box-shadow: 0 10px 25px rgba(0,0,0,0.25); }
        [data-theme="dark"] .card-header .card-icon { background: linear-gradient(135deg, rgba(99,102,241,0.15), rgba(236,72,153,0.12)); }
        [data-theme="dark"] .card-header h2 { color: #f1f5f9; }
        [data-theme="dark"] .card-header p,
        [data-theme="dark"] .field .hint { color: #94a3b8; }
        [data-theme="dark"] .field label,
        [data-theme="dark"] .map-container > label { color: #cbd5e1 !important; }
        [data-theme="dark"] .field input,
        [data-theme="dark"] .field textarea { background: #0f172a; border-color: #334155; color: #e2e8f0; }
        [data-theme="dark"] .field input:focus,
        [data-theme="dark"] .field textarea:focus { border-color: #818cf8; box-shadow: 0 0 0 3px rgba(129,140,248,0.15); background: #1e293b; }
        [data-theme="dark"] .map-btn { background: #0f172a; border-color: #334155; color: #a5b4fc; }
        [data-theme="dark"] .map-btn:hover { border-color: #818cf8; }
        [data-theme="dark"] #mapaGps { border-color: #334155; }
        [data-theme="dark"] .nav-btns .btn-back { background: #0f172a; border-color: #334155; color: #94a3b8; }
        [data-theme="dark"] .nav-btns .btn-back:hover { background: #1e293b; }
        [data-theme="dark"] .step-circle { background: #334155; color: #64748b; }
        [data-theme="dark"] .step-line { background: #334155; }
        [data-theme="dark"] .step-item.active .step-label { color: #a5b4fc; }
        [data-theme="dark"] .review-list li { border-color: #334155; }
        [data-theme="dark"] .review-list .rl-label { color: #94a3b8; }
        [data-theme="dark"] .review-list .rl-value { color: #e2e8f0; }
        [data-theme="dark"] .success-card h2 { color: #34d399; }
        [data-theme="dark"] .success-card .protocol-box { background: rgba(16,185,129,0.1); border-color: #065f46; }
        [data-theme="dark"] .success-links .link-secondary { background: #0f172a; border-color: #334155; color: #cbd5e1; }
        [data-theme="dark"] .success-links .link-secondary:hover { border-color: #818cf8; color: #a5b4fc; }
        [data-theme="dark"] .error-box { background: rgba(239,68,68,0.08); border-color: rgba(239,68,68,0.2); }

        @keyframes slideUp {
            from { opacity: 0; transform: translateY(12px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 600px) {
            .top-bar { padding: 12px 14px; }
            .top-bar-title h1 { font-size: 15px; }
            .top-bar-links a { font-size: 12px; padding: 7px 10px; }
            .wizard-wrap { padding: 18px 12px 36px; }
            .card { padding: 22px 18px; border-radius: 16px; }
            .step-label { display: none !important; }
            .card-header .card-icon { width: 48px; height: 48px; font-size: 24px; border-radius: 14px; }

            /* Nav buttons: stack vertically, next/submit first */
            .nav-btns {
                flex-direction: column-reverse;
                gap: 10px;
                margin-top: 24px;
            }
            .nav-btns .btn-next,
            .nav-btns .btn-submit {
                width: 100%;
                padding: 16px 24px;
                font-size: 17px;
            }
            .nav-btns .btn-back {
                width: 100%;
                text-align: center;
                padding: 14px 18px;
            }

            /* Map taller on mobile for easier tap */
            #mapaGps {
                height: 250px;
            }
            .map-btn-row {
                flex-direction: column;
                gap: 8px;
            }
            .map-btn {
                padding: 14px 12px;
            }
        }
    </style>
</head>
<body>
    <!-- Top Bar -->
    <div class="top-bar">
        <div class="top-bar-title">
            <span class="icon">💡</span>
            <h1>Iluminação Pública</h1>
        </div>
        <div class="top-bar-links">
            <a href="consulta_protocolo_publico.php">📋 Consultar</a>
            <a href="login_local.php">🔒 Entrar</a>
        </div>
    </div>

    <div class="wizard-wrap">

        <!-- Progress Steps -->
        <div class="steps" id="stepsBar">
            <div class="step-item active" data-step="1">
                <div class="step-circle active">1</div>
                <span class="step-label">Seus dados</span>
            </div>
            <div class="step-line"></div>
            <div class="step-item" data-step="2">
                <div class="step-circle">2</div>
                <span class="step-label">O problema</span>
            </div>
            <div class="step-line"></div>
            <div class="step-item" data-step="3">
                <div class="step-circle">3</div>
                <span class="step-label">Confirmar</span>
            </div>
        </div>

        <?php if ($erro !== ''): ?>
            <div class="error-box"><span class="ico">⚠️</span> <?php echo htmlspecialchars($erro); ?></div>
        <?php endif; ?>

        <?php if ($sucesso !== ''): ?>
            <div class="card">
                <div class="success-card">
                    <div class="success-icon">✅</div>
                    <h2>Solicitação enviada!</h2>
                    <p>Sua reclamação foi registrada com sucesso. Guarde o número do protocolo para acompanhar.</p>
                    <?php if ($protocolo !== null): ?>
                        <div class="protocol-box">
                            <div class="label">Protocolo</div>
                            <div class="number">#<?php echo $protocolo; ?></div>
                        </div>
                    <?php endif; ?>
                    <div class="success-links">
                        <?php if ($protocolo !== null): ?>
                            <a href="consulta_protocolo_publico.php?protocolo=<?php echo $protocolo; ?>" class="link-primary">📋 Acompanhar meu protocolo</a>
                        <?php endif; ?>
                        <a href="iluminacao_publica.php" class="link-secondary">💡 Reportar outro problema</a>
                    </div>
                </div>
            </div>
        <?php else: ?>

        <form method="POST" id="formWizard">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

            <!-- ══ STEP 1: Dados pessoais ══ -->
            <div class="step-section active" id="step1">
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon">👤</div>
                        <h2>Seus dados</h2>
                        <p>Precisamos saber quem está reportando para entrar em contato se necessário.</p>
                    </div>

                    <div class="field">
                        <label for="nome">Seu nome <span class="req">*</span></label>
                        <input type="text" id="nome" name="nome" required value="<?php echo htmlspecialchars($dados_form['nome']); ?>" placeholder="Ex: Maria da Silva" autocomplete="name">
                    </div>

                    <div class="field">
                        <label for="telefone">Telefone com DDD <span class="req">*</span></label>
                        <input type="tel" id="telefone" name="telefone" inputmode="tel" maxlength="15" required value="<?php echo htmlspecialchars($dados_form['telefone']); ?>" placeholder="(00) 00000-0000" autocomplete="tel">
                        <div class="hint">Você receberá atualizações por WhatsApp neste número.</div>
                    </div>

                    <div class="field">
                        <label for="endereco">Seu endereço <span class="req">*</span></label>
                        <input type="text" id="endereco" name="endereco" required value="<?php echo htmlspecialchars($dados_form['endereco']); ?>" placeholder="Rua, número e bairro onde você mora" autocomplete="street-address">
                    </div>

                    <div class="nav-btns">
                        <button type="button" class="btn-next" onclick="irParaEtapa(2)">Continuar →</button>
                    </div>
                </div>
            </div>

            <!-- ══ STEP 2: Local do problema ══ -->
            <div class="step-section" id="step2">
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon">📍</div>
                        <h2>Onde está o problema?</h2>
                        <p>Informe a rua e marque no mapa o poste ou ponto com defeito.</p>
                    </div>

                    <div class="field">
                        <label for="rua">Rua do poste com problema <span class="req">*</span></label>
                        <input type="text" id="rua" name="rua" list="ruasIluminacaoList" autocomplete="off" required value="<?php echo htmlspecialchars($dados_form['rua']); ?>" placeholder="Digite o nome da rua">
                        <datalist id="ruasIluminacaoList">
                            <?php foreach ($ruas_disponiveis as $rua): ?>
                                <option value="<?php echo htmlspecialchars($rua); ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                        <div class="hint" id="streetHint">Comece a digitar para ver sugestões.</div>
                    </div>

                    <div class="field">
                        <label for="numero_ponto">Número ou referência do poste</label>
                        <input type="text" id="numero_ponto" name="numero_ponto" value="<?php echo htmlspecialchars($dados_form['numero_ponto']); ?>" placeholder="Ex: em frente ao nº 320, poste 12">
                    </div>

                    <div class="field">
                        <label for="complemento">Ponto de referência</label>
                        <input type="text" id="complemento" name="complemento" value="<?php echo htmlspecialchars($dados_form['complemento']); ?>" placeholder="Ex: esquina da padaria, em frente à escola">
                    </div>

                    <div class="field">
                        <label for="descricao_extra">Quer descrever melhor o problema?</label>
                        <textarea id="descricao_extra" name="descricao_extra" placeholder="Ex: O poste está apagado há 3 dias, fica escuro e perigoso à noite..."><?php echo htmlspecialchars($dados_form['descricao_extra']); ?></textarea>
                    </div>

                    <!-- Mapa -->
                    <div class="map-container">
                        <label style="display:block; font-size:14px; font-weight:600; margin-bottom:8px; color:#334155;">Marque o local no mapa <span class="req">*</span></label>
                        <div class="map-btn-row">
                            <button type="button" class="map-btn" id="btnUsarMinhaLocalizacao">
                                <span class="ico">📍</span> Usar minha localização
                            </button>
                            <button type="button" class="map-btn" id="btnCentralizarRua">
                                <span class="ico">🔍</span> Centralizar
                            </button>
                        </div>
                        <div id="mapaGps"></div>
                        <div class="gps-status waiting" id="gpsStatus">Toque no mapa ou use o botão acima para marcar o local.</div>
                    </div>

                    <div class="gps-hidden">
                        <input type="text" id="gps_latitude" name="gps_latitude" readonly value="<?php echo htmlspecialchars($dados_form['gps_latitude']); ?>">
                        <input type="text" id="gps_longitude" name="gps_longitude" readonly value="<?php echo htmlspecialchars($dados_form['gps_longitude']); ?>">
                        <input type="text" id="gps_precisao" name="gps_precisao" readonly value="<?php echo htmlspecialchars($dados_form['gps_precisao']); ?>">
                        <input type="hidden" id="gps_capturado_em" name="gps_capturado_em" value="<?php echo htmlspecialchars($dados_form['gps_capturado_em']); ?>">
                    </div>

                    <div class="nav-btns">
                        <button type="button" class="btn-back" onclick="irParaEtapa(1)">← Voltar</button>
                        <button type="button" class="btn-next" onclick="irParaEtapa(3)">Continuar →</button>
                    </div>
                </div>
            </div>

            <!-- ══ STEP 3: Revisão e envio ══ -->
            <div class="step-section" id="step3">
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon">✅</div>
                        <h2>Tudo certo?</h2>
                        <p>Confira os dados antes de enviar. Você pode voltar para corrigir.</p>
                    </div>

                    <ul class="review-list" id="reviewList">
                        <li><span class="rl-label">Nome</span><span class="rl-value" id="revNome">—</span></li>
                        <li><span class="rl-label">Telefone</span><span class="rl-value" id="revTelefone">—</span></li>
                        <li><span class="rl-label">Seu endereço</span><span class="rl-value" id="revEndereco">—</span></li>
                        <li><span class="rl-label">Rua do problema</span><span class="rl-value" id="revRua">—</span></li>
                        <li><span class="rl-label">Nº/Poste</span><span class="rl-value" id="revNumero">—</span></li>
                        <li><span class="rl-label">Referência</span><span class="rl-value" id="revComplemento">—</span></li>
                        <li><span class="rl-label">Localização GPS</span><span class="rl-value" id="revGps">—</span></li>
                    </ul>

                    <div class="nav-btns">
                        <button type="button" class="btn-back" onclick="irParaEtapa(2)">← Voltar</button>
                        <button type="submit" class="btn-submit">📩 Enviar solicitação</button>
                    </div>
                </div>
            </div>
        </form>

        <?php endif; ?>

        <div style="text-align:center; margin-top:24px; padding-top:20px; border-top:1px solid var(--border,#e5e7eb);">
            <a href="login_local.php" style="display:inline-flex; align-items:center; justify-content:center; gap:8px; width:100%; max-width:560px; padding:16px 28px; border-radius:var(--radius-lg,14px); background:linear-gradient(135deg, var(--primary,#6366f1), var(--secondary,#ec4899)); color:#fff; font-weight:700; font-size:16px; text-decoration:none; box-shadow:0 6px 24px rgba(99,102,241,0.3); transition:var(--transition,all .3s cubic-bezier(.4,0,.2,1));">🏠 Voltar à tela inicial</a>
        </div>
    </div>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script src="js/theme-manager.js"></script>
    <script>
        /* ── Elements ── */
        const ruaInput = document.getElementById('rua');
        const telefoneInput = document.getElementById('telefone');
        const streetHint = document.getElementById('streetHint');
        const gpsStatus = document.getElementById('gpsStatus');
        const gpsLatitude = document.getElementById('gps_latitude');
        const gpsLongitude = document.getElementById('gps_longitude');
        const gpsPrecisao = document.getElementById('gps_precisao');
        const gpsCapturadoEm = document.getElementById('gps_capturado_em');
        const ruasDisponiveis = <?php echo json_encode(array_values($ruas_disponiveis), JSON_UNESCAPED_UNICODE); ?>;

        let etapaAtual = 1;
        let mapaInit = false;
        let mapa, marcador;

        /* ── Wizard Navigation ── */
        function irParaEtapa(n) {
            // Validar antes de avançar
            if (n > etapaAtual) {
                if (etapaAtual === 1 && !validarEtapa1()) return;
                if (etapaAtual === 2 && !validarEtapa2()) return;
            }

            etapaAtual = n;
            document.querySelectorAll('.step-section').forEach(s => s.classList.remove('active'));
            const stepEl = document.getElementById('step' + n);
            if (stepEl) stepEl.classList.add('active');

            // Atualizar progress bar
            document.querySelectorAll('.step-item').forEach(item => {
                const s = parseInt(item.dataset.step);
                const circle = item.querySelector('.step-circle');
                const label = item.querySelector('.step-label');
                item.classList.remove('active', 'done');
                circle.classList.remove('active', 'done');
                if (s < n) { item.classList.add('done'); circle.classList.add('done'); circle.textContent = '✓'; }
                else if (s === n) { item.classList.add('active'); circle.classList.add('active'); circle.textContent = s; }
                else { circle.textContent = s; }
            });
            document.querySelectorAll('.step-line').forEach((line, i) => {
                line.classList.toggle('done', i < n - 1);
            });

            // Inicializar mapa na etapa 2
            if (n === 2 && !mapaInit) {
                setTimeout(initMapa, 100);
                mapaInit = true;
            }
            if (n === 2 && mapa) {
                setTimeout(() => mapa.invalidateSize(), 150);
            }

            // Preencher revisão na etapa 3
            if (n === 3) preencherRevisao();

            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function validarEtapa1() {
            const nome = document.getElementById('nome').value.trim();
            const tel = document.getElementById('telefone').value.replace(/\D/g, '');
            const end = document.getElementById('endereco').value.trim();
            if (!nome) { document.getElementById('nome').focus(); alert('Por favor, informe seu nome.'); return false; }
            if (tel.length < 10) { document.getElementById('telefone').focus(); alert('Informe um telefone válido com DDD.'); return false; }
            if (!end) { document.getElementById('endereco').focus(); alert('Por favor, informe seu endereço.'); return false; }
            return true;
        }

        function validarEtapa2() {
            const rua = document.getElementById('rua').value.trim();
            if (!rua) { document.getElementById('rua').focus(); alert('Informe a rua onde está o problema.'); return false; }
            if (!gpsLatitude.value || !gpsLongitude.value) {
                gpsStatus.textContent = '⚠️ Você precisa marcar o local no mapa antes de continuar.';
                gpsStatus.className = 'gps-status error';
                return false;
            }
            return true;
        }

        function preencherRevisao() {
            document.getElementById('revNome').textContent = document.getElementById('nome').value || '—';
            document.getElementById('revTelefone').textContent = document.getElementById('telefone').value || '—';
            document.getElementById('revEndereco').textContent = document.getElementById('endereco').value || '—';
            document.getElementById('revRua').textContent = document.getElementById('rua').value || '—';
            document.getElementById('revNumero').textContent = document.getElementById('numero_ponto').value || 'Não informado';
            document.getElementById('revComplemento').textContent = document.getElementById('complemento').value || 'Não informado';
            document.getElementById('revGps').textContent = gpsLatitude.value
                ? gpsLatitude.value + ', ' + gpsLongitude.value
                : 'Não marcado';
        }

        /* ── Phone Mask ── */
        function mascaraTelefone(valor) {
            const n = (valor || '').replace(/\D/g, '').slice(0, 11);
            if (n.length <= 10) {
                return n.replace(/^(\d{2})(\d{4})(\d{0,4})/, '($1) $2-$3').replace(/-$/, '');
            }
            return n.replace(/^(\d{2})(\d{5})(\d{0,4})/, '($1) $2-$3').replace(/-$/, '');
        }

        if (telefoneInput) {
            telefoneInput.addEventListener('input', function() { this.value = mascaraTelefone(this.value); });
            telefoneInput.value = mascaraTelefone(telefoneInput.value);
        }

        /* ── Street Hint ── */
        function atualizarDicaRua() {
            if (!streetHint || !ruaInput) return;
            const termo = ruaInput.value.trim().toLowerCase();
            if (!termo) { streetHint.textContent = 'Comece a digitar para ver sugestões.'; return; }
            const matches = ruasDisponiveis.filter(r => r.toLowerCase().includes(termo)).slice(0, 3);
            streetHint.textContent = matches.length ? 'Sugestões: ' + matches.join(' · ') : 'Rua não encontrada na lista. Pode digitar manualmente.';
        }
        if (ruaInput) { ruaInput.addEventListener('input', atualizarDicaRua); atualizarDicaRua(); }

        /* ── Map ── */
        function initMapa() {
            mapa = L.map('mapaGps');
            mapa.setView([-14.235004, -51.92528], 4);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap'
            }).addTo(mapa);

            mapa.on('click', function(e) {
                definirMarcador(e.latlng.lat, e.latlng.lng, null, '✅ Ponto marcado no mapa!');
            });

            // Restaurar marcador se já tinha GPS
            if (gpsLatitude.value && gpsLongitude.value) {
                definirMarcador(parseFloat(gpsLatitude.value), parseFloat(gpsLongitude.value), null, '✅ Localização recuperada.');
            }
        }

        function definirMarcador(lat, lng, precisao, msg) {
            if (marcador) { marcador.setLatLng([lat, lng]); }
            else { marcador = L.marker([lat, lng]).addTo(mapa); }
            mapa.setView([lat, lng], Math.max(mapa.getZoom(), 17));
            gpsLatitude.value = Number(lat).toFixed(6);
            gpsLongitude.value = Number(lng).toFixed(6);
            gpsPrecisao.value = precisao ? String(Math.round(precisao)) : '';
            gpsCapturadoEm.value = new Date().toISOString().replace(/\.\d{3}Z$/, 'Z');
            gpsStatus.textContent = msg;
            gpsStatus.className = 'gps-status ok';
        }

        document.getElementById('btnUsarMinhaLocalizacao').addEventListener('click', function() {
            if (!navigator.geolocation) {
                gpsStatus.textContent = '❌ Seu navegador não suporta localização.';
                gpsStatus.className = 'gps-status error';
                return;
            }
            gpsStatus.textContent = '⏳ Capturando sua localização...';
            gpsStatus.className = 'gps-status waiting';

            navigator.geolocation.getCurrentPosition(
                function(pos) {
                    definirMarcador(pos.coords.latitude, pos.coords.longitude, pos.coords.accuracy, '✅ Localização capturada!');
                },
                function(err) {
                    const msgs = { 1: '🔒 Permissão negada. Libere a localização nas configurações.', 2: '❌ Localização indisponível.', 3: '⏰ Tempo esgotado.' };
                    gpsStatus.textContent = msgs[err.code] || '❌ Erro ao capturar localização.';
                    gpsStatus.className = 'gps-status error';
                },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
            );
        });

        document.getElementById('btnCentralizarRua').addEventListener('click', function() {
            if (marcador && mapa) mapa.setView(marcador.getLatLng(), 17);
        });

        /* ── Form Submit Validation ── */
        document.getElementById('formWizard')?.addEventListener('submit', function(e) {
            if (!gpsLatitude.value || !gpsLongitude.value) {
                e.preventDefault();
                irParaEtapa(2);
                gpsStatus.textContent = '⚠️ Marque o local no mapa antes de enviar!';
                gpsStatus.className = 'gps-status error';
            }
        });

        /* ── If form had errors, go to step 1 ── */
        <?php if ($erro !== '' && $sucesso === ''): ?>
            irParaEtapa(1);
        <?php endif; ?>
    </script>
    <script src="js/app-mobile.js"></script>
</body>
</html>