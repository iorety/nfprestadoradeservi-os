<?php
require_once 'includes/auth_local.php';
require_once 'includes/email_local.php';
require_once 'includes/notificacoes_celular.php';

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
$ruas_disponiveis = obter_ruas_iluminacao_publica();
$setores = obter_setores_solicitante_configurados();
$setor_padrao = in_array('Secretaria Obras', $setores, true)
    ? 'Secretaria Obras'
    : ($setores[0] ?? 'Secretaria Obras');
$csrf_token = obter_csrf_token();
$telefone_padrao_cookie = trim((string)($_COOKIE['telefone_publico_padrao'] ?? ''));

$dados_form = [
    'nome' => trim((string)($_POST['nome'] ?? '')),
    'telefone' => trim((string)($_POST['telefone'] ?? $telefone_padrao_cookie)),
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
    }

    $nome = sanitizar($dados_form['nome']);
    $telefone = sanitizar($dados_form['telefone']);
    $endereco = sanitizar($dados_form['endereco']);
    $rua = sanitizar(trim((string)$dados_form['rua']));
    $numero_ponto = sanitizar($dados_form['numero_ponto']);
    $complemento = sanitizar($dados_form['complemento']);
    $descricao_extra = sanitizar($dados_form['descricao_extra']);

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
        $sucesso = 'Solicitação enviada com sucesso. Use o protocolo #' . $protocolo . ' para acompanhamento interno.';

        // Mantém o último telefone informado como padrão para os próximos chamados públicos.
        setcookie('telefone_publico_padrao', $telefone, time() + (60 * 60 * 24 * 180), '/');

        if (($notificacoes['prestadores_notificados'] ?? 0) > 0) {
            $sucesso .= ' Prestadores da especialidade já foram notificados.';
        }
        if (($notificacoes['notificacoes_whatsapp_enviadas'] ?? 0) > 0 || ($notificacoes['notificacoes_sms_enviadas'] ?? 0) > 0) {
            $sucesso .= ' O aviso também foi encaminhado para o celular dos prestadores cadastrados.';
        }

        $dados_form = [
            'nome' => '',
            'telefone' => $telefone,
            'endereco' => '',
            'rua' => '',
            'numero_ponto' => '',
            'complemento' => '',
            'descricao_extra' => '',
            'gps_latitude' => '',
            'gps_longitude' => '',
            'gps_precisao' => '',
            'gps_capturado_em' => '',
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iluminação Pública - Solicitação de Serviços Nova⚡Fase</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/dark-mode.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <style>
        :root {
            --public-bg: var(--bg-secondary);
            --public-panel: var(--bg-primary);
            --public-text: var(--text-primary);
            --public-muted: var(--text-secondary);
            --public-line: var(--border);
            --public-accent: #0f766e;
            --public-accent-dark: #115e59;
            --public-accent-soft: rgba(15, 118, 110, 0.14);
            --public-secondary: #f97316;
            --public-secondary-soft: rgba(249, 115, 22, 0.14);
            --public-success-bg: rgba(16, 185, 129, 0.12);
            --public-success-text: #047857;
            --public-error-bg: rgba(239, 68, 68, 0.10);
            --public-error-text: #b91c1c;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: 'Outfit', sans-serif;
            color: var(--public-text);
            background:
                linear-gradient(120deg, rgba(9, 26, 35, 0.78), rgba(11, 31, 46, 0.72)),
                radial-gradient(circle at 12% 12%, rgba(15, 118, 110, 0.14), transparent 36%),
                radial-gradient(circle at 92% 92%, rgba(249, 115, 22, 0.16), transparent 32%),
                linear-gradient(0deg, rgba(15, 23, 42, 0.02), rgba(15, 23, 42, 0.02)),
                url('https://images.unsplash.com/photo-1477959858617-67f85cf4f1df?auto=format&fit=crop&w=1800&q=80'),
                var(--public-bg);
            background-size: auto, auto, auto, 100% 100%, cover, auto;
            background-position: center, center, center, center, center, center;
            background-attachment: fixed;
            min-height: 100vh;
        }

        .public-page {
            max-width: 1100px;
            margin: 0 auto;
            padding: 28px 18px 42px;
            animation: pageIn 0.55s ease;
        }

        .public-nav {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .public-nav a,
        .public-nav button {
            text-decoration: none;
        }

        .public-top-card {
            background:
                radial-gradient(circle at 0% 0%, rgba(15, 118, 110, 0.18), transparent 40%),
                linear-gradient(120deg, rgba(255, 255, 255, 0.93), rgba(255, 255, 255, 0.98));
            border: 1px solid rgba(15, 118, 110, 0.22);
            border-radius: var(--radius-lg);
            padding: 20px;
            margin-bottom: 14px;
            box-shadow: 0 16px 36px rgba(15, 118, 110, 0.10);
        }

        .public-top-card p {
            margin: 6px 0 0;
            color: var(--public-muted);
        }

        .public-top-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 14px;
        }

        .public-top-actions a {
            text-decoration: none;
        }

        .hero {
            max-width: 860px;
            margin: 0 auto;
        }

        .hero-card,
        .form-card {
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.97), rgba(255, 255, 255, 0.93));
            border: 1px solid rgba(255, 255, 255, 0.64);
            border-radius: 24px;
            box-shadow: 0 24px 50px rgba(31, 41, 51, 0.09);
            position: relative;
            overflow: hidden;
            backdrop-filter: blur(4px);
        }

        .hero-card::before,
        .form-card::before {
            content: '';
            position: absolute;
            top: -80px;
            right: -80px;
            width: 180px;
            height: 180px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(15, 118, 110, 0.16), transparent 65%);
            pointer-events: none;
        }

        .hero-card {
            padding: 28px;
            animation: cardRise 0.55s ease;
        }

        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border-radius: 999px;
            padding: 8px 14px;
            background: var(--public-accent-soft);
            color: var(--public-accent-dark);
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.03em;
            text-transform: uppercase;
        }

        .hero-card h1 {
            margin: 18px 0 12px;
            font-size: clamp(2rem, 4vw, 3.4rem);
            line-height: 1;
        }

        .hero p {
            color: var(--public-muted);
            font-size: 1.02rem;
            line-height: 1.65;
            margin: 0;
        }

        .highlights {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin-top: 24px;
        }

        .highlight {
            padding: 16px;
            border-radius: 18px;
            background: linear-gradient(140deg, rgba(15, 118, 110, 0.10), rgba(249, 115, 22, 0.11));
            border: 1px solid rgba(15, 118, 110, 0.16);
        }

        .highlight strong {
            display: block;
            margin-bottom: 6px;
            font-size: 15px;
        }

        .highlight span {
            color: var(--public-muted);
            font-size: 14px;
            line-height: 1.5;
        }

        .form-card {
            padding: 26px;
            animation: cardRise 0.65s ease;
            animation-delay: 0.06s;
            animation-fill-mode: both;
            scroll-margin-top: 96px;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 18px;
            text-decoration: none;
            color: var(--public-accent-dark);
            font-weight: 600;
        }

        .public-nav .btn-secondary,
        .public-top-actions .btn-secondary,
        .public-entry-btn,
        .map-actions .btn-secondary,
        .submit-row .btn,
        .submit-row .btn-secondary {
            min-height: 46px;
            border-radius: 14px;
            font-weight: 700;
        }

        .public-nav .theme-toggle {
            min-height: 46px;
            min-width: 46px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 14px;
        }

        .status-box {
            border-radius: 18px;
            padding: 16px 18px;
            margin-bottom: 18px;
            font-weight: 500;
            line-height: 1.6;
        }

        .status-box.error {
            background: var(--public-error-bg);
            color: var(--public-error-text);
            border: 1px solid #f5c2c0;
        }

        .status-box.success {
            background: var(--public-success-bg);
            color: var(--public-success-text);
            border: 1px solid #b7e4c7;
        }

        .protocol-chip {
            display: inline-block;
            margin-top: 8px;
            border-radius: 999px;
            background: rgba(22, 101, 52, 0.12);
            padding: 6px 12px;
            font-weight: 700;
        }

        form {
            display: grid;
            gap: 18px;
        }

        .section-title {
            margin: 8px 0 0;
            font-size: 1.15rem;
        }

        .section-copy {
            margin: 6px 0 2px;
            color: var(--public-muted);
            line-height: 1.6;
            font-size: 14px;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .grid-full {
            grid-column: 1 / -1;
        }

        .form-card label {
            display: block;
            margin-bottom: 8px;
            font-size: 14px;
            font-weight: 600;
        }

        .form-card input,
        .form-card select,
        .form-card textarea,
        .form-card button {
            width: 100%;
            font: inherit;
        }

        .form-card input,
        .form-card select,
        .form-card textarea {
            border: 1px solid var(--public-line);
            border-radius: 14px;
            padding: 14px 16px;
            background: linear-gradient(180deg, #ffffff, #fcfefe);
            color: var(--public-text);
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .form-card input:focus,
        .form-card select:focus,
        .form-card textarea:focus {
            outline: none;
            border-color: var(--public-accent);
            box-shadow: 0 0 0 4px rgba(15, 118, 110, 0.16);
        }

        .form-card textarea {
            min-height: 130px;
            resize: vertical;
        }

        .field-note {
            margin-top: 8px;
            color: var(--public-muted);
            font-size: 13px;
            line-height: 1.5;
        }

        .street-hint {
            min-height: 18px;
        }

        .map-shell {
            border: 1px solid var(--public-line);
            border-radius: 20px;
            padding: 12px;
            background: linear-gradient(180deg, rgba(15, 118, 110, 0.06), rgba(255, 255, 255, 0.95));
        }

        #mapaGps {
            width: 100%;
            height: 320px;
            border-radius: 16px;
            overflow: hidden;
        }

        .map-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 12px;
        }

        .btn,
        .btn-secondary {
            border: none;
            border-radius: 14px;
            padding: 14px 18px;
            cursor: pointer;
            font-weight: 700;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: transform 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
        }

        .btn {
            background: linear-gradient(135deg, var(--public-accent) 0%, var(--public-secondary) 100%);
            color: #fff;
            box-shadow: 0 14px 28px rgba(15, 118, 110, 0.20);
        }

        .btn-secondary {
            background: linear-gradient(180deg, #ffffff, #f3f9f8);
            color: var(--public-accent-dark);
            border: 1px solid rgba(15, 118, 110, 0.22);
        }

        .btn:hover,
        .btn-secondary:hover {
            transform: translateY(-1px) scale(1.01);
        }

        .btn:active,
        .btn-secondary:active {
            transform: translateY(0) scale(0.995);
        }

        .gps-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-top: 12px;
        }

        .submit-row {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
        }

        .submit-row .btn,
        .submit-row .btn-secondary {
            width: auto;
            min-width: 180px;
        }

        @media (max-width: 900px) {
            .hero {
                max-width: 100%;
            }

            .highlights,
            .grid,
            .gps-grid {
                grid-template-columns: 1fr;
            }

            .public-page {
                padding: 18px 12px 32px;
            }

            .hero-card,
            .form-card {
                border-radius: 20px;
                padding: 20px;
            }

            .public-top-actions,
            .submit-row,
            .map-actions {
                flex-direction: column;
            }

            .submit-row .btn,
            .submit-row .btn-secondary,
            .map-actions .btn-secondary,
            .public-top-actions .btn-secondary {
                width: 100%;
            }
        }

        @keyframes pageIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes cardRise {
            from {
                opacity: 0;
                transform: translateY(12px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        [data-theme="dark"] .public-top-card,
        [data-theme="dark"] .hero-card,
        [data-theme="dark"] .form-card,
        [data-theme="dark"] input,
        [data-theme="dark"] select,
        [data-theme="dark"] textarea,
        [data-theme="dark"] .btn-secondary,
        [data-theme="dark"] .map-shell {
            background: var(--bg-secondary);
            color: var(--text-primary);
            border-color: var(--border);
        }

        [data-theme="dark"] .highlight {
            background: var(--bg-secondary);
            border-color: var(--border);
        }

        [data-theme="dark"] .field-note,
        [data-theme="dark"] .section-copy,
        [data-theme="dark"] .public-top-card p,
        [data-theme="dark"] .highlight span,
        [data-theme="dark"] .hero p {
            color: var(--text-secondary);
        }
    </style>
</head>
<body>
    <div class="container">
        <header class="header">
            <div class="header-content">
                <h1>Solicitação de Serviços Nova⚡Fase</h1>
                <div class="public-nav">
                    <a href="consulta_protocolo_publico.php" class="btn-secondary">Consultar protocolo</a>
                    <a href="login_local.php" class="btn-secondary">Entrar no sistema</a>
                    <button class="theme-toggle" onclick="event.preventDefault(); window.themeManager.toggle();" aria-label="Alternar tema">
                        <span class="theme-toggle-icon" aria-hidden="true">🌙</span>
                    </button>
                </div>
            </div>
        </header>

        <main class="public-page">
            <div class="public-top-card">
                <strong>Canal público de iluminação</strong>
                <p>Registre pontos apagados, oscilando ou com defeito sem precisar de conta.</p>
                <div class="public-top-actions">
                    <a href="consulta_protocolo_publico.php" class="btn-secondary">Consultar protocolo</a>
                    <a href="login_local.php" class="btn-secondary">Entrar no sistema</a>
                </div>
            </div>

        <div class="hero">
            <section class="form-card" id="cadastro-chamado">
                <a href="login_local.php" class="back-link">← Voltar para o login</a>

                <?php if ($erro !== ''): ?>
                    <div class="status-box error"><?php echo htmlspecialchars($erro); ?></div>
                <?php endif; ?>

                <?php if ($sucesso !== ''): ?>
                    <div class="status-box success">
                        <?php echo htmlspecialchars($sucesso); ?>
                        <?php if ($protocolo !== null): ?>
                            <div class="protocol-chip">Protocolo #<?php echo $protocolo; ?></div>
                            <div class="submit-row" style="margin-top: 12px;">
                                <a href="consulta_protocolo_publico.php?protocolo=<?php echo $protocolo; ?>" class="btn-secondary">Consultar este protocolo</a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" id="formIluminacaoPublica">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                    <div>
                        <h2 class="section-title">Dados para contato</h2>
                        <p class="section-copy">Esses dados servem apenas para identificar e localizar quem abriu a solicitação pública.</p>
                    </div>

                    <div class="grid">
                        <div>
                            <label for="nome">Nome completo</label>
                            <input type="text" id="nome" name="nome" required value="<?php echo htmlspecialchars($dados_form['nome']); ?>" placeholder="Seu nome">
                        </div>
                        <div>
                            <label for="telefone">Telefone com DDD</label>
                            <input type="tel" id="telefone" name="telefone" inputmode="tel" maxlength="15" required value="<?php echo htmlspecialchars($dados_form['telefone']); ?>" placeholder="(00) 00000-0000">
                        </div>
                        <div class="grid-full">
                            <label for="endereco">Endereço do solicitante</label>
                            <input type="text" id="endereco" name="endereco" required value="<?php echo htmlspecialchars($dados_form['endereco']); ?>" placeholder="Rua, número, bairro e complemento">
                        </div>
                    </div>

                    <div>
                        <h2 class="section-title">Local da iluminação</h2>
                        <p class="section-copy">Informe onde está o problema e marque o ponto exato no mapa.</p>
                    </div>

                    <div class="grid">
                        <div>
                            <label for="rua">Rua do ponto com problema</label>
                            <input type="text" id="rua" name="rua" list="ruasIluminacaoList" autocomplete="off" required value="<?php echo htmlspecialchars($dados_form['rua']); ?>" placeholder="Digite ou escolha a rua">
                            <datalist id="ruasIluminacaoList">
                                <?php foreach ($ruas_disponiveis as $rua): ?>
                                    <option value="<?php echo htmlspecialchars($rua); ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                            <div class="field-note">Comece digitando para buscar na lista de ruas. Se a rua não existir, informe manualmente.</div>
                            <div class="field-note street-hint" id="streetHint"></div>
                        </div>
                        <div>
                            <label for="numero_ponto">Número, poste ou identificação</label>
                            <input type="text" id="numero_ponto" name="numero_ponto" value="<?php echo htmlspecialchars($dados_form['numero_ponto']); ?>" placeholder="Ex.: em frente ao nº 320 ou poste 12">
                        </div>
                        <div>
                            <label for="complemento">Ponto de referência</label>
                            <input type="text" id="complemento" name="complemento" value="<?php echo htmlspecialchars($dados_form['complemento']); ?>" placeholder="Esquina, praça, escola, mercado">
                        </div>
                    </div>

                    <div class="map-shell">
                        <div class="map-actions">
                            <button type="button" class="btn-secondary" id="btnUsarMinhaLocalizacao">Usar minha localização</button>
                            <button type="button" class="btn-secondary" id="btnCentralizarRua">Centralizar mapa</button>
                        </div>
                        <div id="mapaGps"></div>
                        <div class="field-note" id="gpsStatus">Clique no mapa para marcar o ponto exato ou use a sua localização atual.</div>

                        <div class="gps-grid">
                            <div>
                                <label for="gps_latitude">Latitude</label>
                                <input type="text" id="gps_latitude" name="gps_latitude" readonly value="<?php echo htmlspecialchars($dados_form['gps_latitude']); ?>">
                            </div>
                            <div>
                                <label for="gps_longitude">Longitude</label>
                                <input type="text" id="gps_longitude" name="gps_longitude" readonly value="<?php echo htmlspecialchars($dados_form['gps_longitude']); ?>">
                            </div>
                            <div>
                                <label for="gps_precisao">Precisão (m)</label>
                                <input type="text" id="gps_precisao" name="gps_precisao" readonly value="<?php echo htmlspecialchars($dados_form['gps_precisao']); ?>">
                            </div>
                        </div>
                        <input type="hidden" id="gps_capturado_em" name="gps_capturado_em" value="<?php echo htmlspecialchars($dados_form['gps_capturado_em']); ?>">
                    </div>

                    <div class="submit-row">
                        <button type="submit" class="btn">Enviar solicitação</button>
                        <a href="login_local.php" class="btn-secondary">Cancelar</a>
                    </div>
                </form>
            </section>
        </div>
        </main>
    </div>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script src="js/theme-manager.js"></script>
    <script>
        const ruaInput = document.getElementById('rua');
        const telefoneInput = document.getElementById('telefone');
        const streetHint = document.getElementById('streetHint');
        const gpsStatus = document.getElementById('gpsStatus');
        const gpsLatitude = document.getElementById('gps_latitude');
        const gpsLongitude = document.getElementById('gps_longitude');
        const gpsPrecisao = document.getElementById('gps_precisao');
        const gpsCapturadoEm = document.getElementById('gps_capturado_em');
        const ruasDisponiveis = <?php echo json_encode(array_values($ruas_disponiveis), JSON_UNESCAPED_UNICODE); ?>;

        function aplicarMascaraTelefone(valor) {
            const numeros = (valor || '').replace(/\D+/g, '').slice(0, 11);

            if (numeros.length <= 10) {
                return numeros
                    .replace(/^(\d{0,2})(\d{0,4})(\d{0,4}).*/, function(_, ddd, parte1, parte2) {
                        let saida = '';
                        if (ddd) {
                            saida += '(' + ddd;
                            if (ddd.length === 2) {
                                saida += ') ';
                            }
                        }
                        if (parte1) {
                            saida += parte1;
                            if (parte1.length === 4 && parte2) {
                                saida += '-';
                            }
                        }
                        if (parte2) {
                            saida += parte2;
                        }
                        return saida;
                    });
            }

            return numeros
                .replace(/^(\d{0,2})(\d{0,5})(\d{0,4}).*/, function(_, ddd, parte1, parte2) {
                    let saida = '';
                    if (ddd) {
                        saida += '(' + ddd;
                        if (ddd.length === 2) {
                            saida += ') ';
                        }
                    }
                    if (parte1) {
                        saida += parte1;
                        if (parte1.length === 5 && parte2) {
                            saida += '-';
                        }
                    }
                    if (parte2) {
                        saida += parte2;
                    }
                    return saida;
                });
        }

        function atualizarDicaRua() {
            if (!streetHint || !ruaInput) {
                return;
            }

            const termo = ruaInput.value.trim().toLowerCase();
            if (termo === '') {
                streetHint.textContent = 'Sugestão: pesquise pelo início do nome da rua ou avenida.';
                return;
            }

            const correspondencias = ruasDisponiveis.filter((rua) => rua.toLowerCase().includes(termo)).slice(0, 3);
            if (correspondencias.length === 0) {
                streetHint.textContent = 'Rua não encontrada na lista. Você pode continuar digitando manualmente.';
                return;
            }

            streetHint.textContent = 'Sugestões: ' + correspondencias.join(' • ');
        }

        atualizarDicaRua();
        ruaInput.addEventListener('input', atualizarDicaRua);

        telefoneInput.addEventListener('input', function() {
            this.value = aplicarMascaraTelefone(this.value);
        });
        telefoneInput.value = aplicarMascaraTelefone(telefoneInput.value);

        const mapa = L.map('mapaGps');
        const centroInicial = [-14.235004, -51.92528];
        mapa.setView(centroInicial, 4);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(mapa);

        let marcador = null;

        function atualizarCamposGps(lat, lng, precisao, mensagem) {
            gpsLatitude.value = Number(lat).toFixed(6);
            gpsLongitude.value = Number(lng).toFixed(6);
            gpsPrecisao.value = precisao ? String(Math.round(precisao)) : '';
            gpsCapturadoEm.value = new Date().toISOString().replace(/\.\d{3}Z$/, 'Z');
            gpsStatus.textContent = mensagem;
            gpsStatus.style.color = '#166534';
        }

        function definirMarcador(lat, lng, precisao, mensagem) {
            if (marcador) {
                marcador.setLatLng([lat, lng]);
            } else {
                marcador = L.marker([lat, lng]).addTo(mapa);
            }

            mapa.setView([lat, lng], Math.max(mapa.getZoom(), 17));
            atualizarCamposGps(lat, lng, precisao, mensagem);
        }

        mapa.on('click', function(evento) {
            definirMarcador(evento.latlng.lat, evento.latlng.lng, null, 'Ponto marcado manualmente no mapa.');
        });

        document.getElementById('btnUsarMinhaLocalizacao').addEventListener('click', function() {
            if (!navigator.geolocation) {
                gpsStatus.textContent = 'Este navegador não suporta geolocalização.';
                gpsStatus.style.color = '#b42318';
                return;
            }

            gpsStatus.textContent = 'Capturando sua localização...';
            gpsStatus.style.color = '#9a3412';

            navigator.geolocation.getCurrentPosition(
                function(posicao) {
                    definirMarcador(
                        posicao.coords.latitude,
                        posicao.coords.longitude,
                        posicao.coords.accuracy || null,
                        'Localização capturada com sucesso.'
                    );
                },
                function(erro) {
                    let mensagem = 'Não foi possível capturar a localização.';
                    if (erro && erro.code === 1) {
                        mensagem = 'Permissão negada para acessar localização.';
                    } else if (erro && erro.code === 2) {
                        mensagem = 'Localização indisponível no momento.';
                    } else if (erro && erro.code === 3) {
                        mensagem = 'Tempo esgotado ao tentar capturar localização.';
                    }
                    gpsStatus.textContent = mensagem;
                    gpsStatus.style.color = '#b42318';
                },
                {
                    enableHighAccuracy: true,
                    timeout: 15000,
                    maximumAge: 0
                }
            );
        });

        document.getElementById('btnCentralizarRua').addEventListener('click', function() {
            if (marcador) {
                mapa.setView(marcador.getLatLng(), 17);
                return;
            }

            mapa.setView(centroInicial, 4);
        });

        if (gpsLatitude.value && gpsLongitude.value) {
            definirMarcador(parseFloat(gpsLatitude.value), parseFloat(gpsLongitude.value), gpsPrecisao.value || null, 'Ponto GPS recuperado do formulário.');
        }

        if (window.location.hash === '#cadastro-chamado') {
            const cardCadastro = document.getElementById('cadastro-chamado');
            if (cardCadastro) {
                requestAnimationFrame(function() {
                    cardCadastro.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    const nomeInput = document.getElementById('nome');
                    if (nomeInput) {
                        nomeInput.focus({ preventScroll: true });
                    }
                });
            }
        }

        document.getElementById('formIluminacaoPublica').addEventListener('submit', function(evento) {
            if (!gpsLatitude.value || !gpsLongitude.value) {
                evento.preventDefault();
                gpsStatus.textContent = 'Marque o ponto no mapa ou capture sua localização antes de enviar.';
                gpsStatus.style.color = '#b42318';
                return;
            }

            if (!ruaInput.value.trim()) {
                evento.preventDefault();
                ruaInput.focus();
            }
        });
    </script>
</body>
</html>