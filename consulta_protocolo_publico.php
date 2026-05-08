<?php
require_once 'includes/auth_local.php';

$erro = '';
$chamado_publico = null;
$protocolo_input = trim((string)($_REQUEST['protocolo'] ?? ''));
$telefone_input = trim((string)($_REQUEST['telefone'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $protocolo = intval($protocolo_input);
    $telefone_normalizado = preg_replace('/\D+/', '', $telefone_input);

    if ($protocolo <= 0 || $telefone_normalizado === '') {
        $erro = 'Informe o protocolo e o telefone usado na abertura do chamado.';
    } else {
        $chamado = obter_chamado_por_id($protocolo);
        $telefone_chamado = preg_replace('/\D+/', '', (string)($chamado['solicitante_publico']['telefone'] ?? ''));

        if (!$chamado || ($chamado['origem'] ?? '') !== 'publico_iluminacao') {
            $erro = 'Nenhum chamado público de iluminação foi encontrado com esse protocolo.';
        } elseif ($telefone_chamado === '' || $telefone_chamado !== $telefone_normalizado) {
            $erro = 'Telefone não confere com o protocolo informado.';
        } else {
            $chamado_publico = $chamado;
        }
    }
}

function classe_status_publico($status) {
    $mapa = [
        'aberto' => 'warning',
        'em_andamento' => 'info',
        'resolvido' => 'success',
        'fechado' => 'muted',
    ];

    return $mapa[$status] ?? 'muted';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Consultar Protocolo - Solicitação de Serviços Nova⚡Fase</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app-mobile.css">
    <style>
        .public-page {
            max-width: 980px;
            margin: 0 auto;
            padding: 26px 18px 42px;
        }

        .public-grid {
            display: grid;
            grid-template-columns: minmax(0, 0.95fr) minmax(320px, 1.05fr);
            gap: 20px;
            align-items: start;
        }

        .public-card {
            background: var(--bg-primary);
            border: 1px solid var(--border);
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow-lg);
            padding: 24px;
        }

        .public-card h2,
        .public-card h3 {
            margin-bottom: 10px;
        }

        .public-card p {
            color: var(--text-secondary);
            margin-bottom: 12px;
        }

        .public-form {
            display: grid;
            gap: 16px;
        }

        .public-form label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
        }

        .public-form input {
            width: 100%;
            padding: 14px 16px;
            border-radius: var(--radius-lg);
            border: 1px solid var(--border);
            background: var(--bg-primary);
            color: var(--text-primary);
        }

        .public-form input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.14);
        }

        .public-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .public-actions .btn-secondary,
        .public-actions .btn-primary {
            width: auto;
        }

        .status-box {
            border-radius: var(--radius-lg);
            padding: 16px;
            margin-bottom: 16px;
            border: 1px solid transparent;
        }

        .status-box.error {
            background: rgba(239, 68, 68, 0.10);
            color: #b91c1c;
            border-color: rgba(239, 68, 68, 0.18);
        }

        .protocol-summary {
            display: grid;
            gap: 12px;
        }

        .protocol-chip {
            display: inline-flex;
            width: fit-content;
            border-radius: 999px;
            padding: 6px 12px;
            font-weight: 700;
            background: rgba(99, 102, 241, 0.12);
            color: var(--primary-dark);
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            width: fit-content;
            border-radius: 999px;
            padding: 8px 12px;
            font-weight: 700;
        }

        .status-pill.warning { background: rgba(245, 158, 11, 0.14); color: #92400e; }
        .status-pill.info { background: rgba(59, 130, 246, 0.14); color: #1d4ed8; }
        .status-pill.success { background: rgba(16, 185, 129, 0.14); color: #047857; }
        .status-pill.muted { background: rgba(107, 114, 128, 0.14); color: #374151; }

        .protocol-meta {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }

        .meta-item {
            padding: 14px;
            border-radius: var(--radius-lg);
            background: var(--bg-secondary);
            border: 1px solid var(--border);
        }

        .meta-item small {
            display: block;
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--text-secondary);
            font-size: 12px;
        }

        .meta-item strong,
        .meta-item span,
        .meta-item a {
            color: var(--text-primary);
            word-break: break-word;
        }

        .public-note {
            padding: 14px;
            border-radius: var(--radius-lg);
            background: rgba(59, 130, 246, 0.10);
            color: #1d4ed8;
            border: 1px solid rgba(59, 130, 246, 0.16);
        }

        @media (max-width: 900px) {
            .public-grid,
            .protocol-meta {
                grid-template-columns: 1fr;
            }
        }

        [data-theme="dark"] .public-card,
        [data-theme="dark"] .meta-item,
        [data-theme="dark"] .public-form input {
            background: var(--bg-secondary);
            border-color: var(--border);
        }

        [data-theme="dark"] .public-card p,
        [data-theme="dark"] .meta-item small {
            color: var(--text-secondary);
        }
    </style>
</head>
<body>
    <div class="container">
        <header class="header">
            <div class="header-content">
                <h1><div class="header-logo"><div class="header-logo-bg"><span class="header-logo-nf">NF</span></div><div class="header-logo-bolt">⚡</div><div class="header-logo-line"></div></div> <span class="title-nova">Nova</span><span class="title-fase">Fase</span></h1>
                <div class="user-info">
                    <a href="iluminacao_publica.php" class="theme-toggle">Abrir chamado público</a>
                    <a href="login_local.php" class="theme-toggle">Entrar</a>
                    <button class="theme-toggle" onclick="event.preventDefault(); window.themeManager.toggle();" aria-label="Alternar tema">
                        <span class="theme-toggle-icon" aria-hidden="true">🌙</span>
                    </button>
                </div>
            </div>
        </header>

        <main class="public-page">
            <div class="public-grid">
                <section class="public-card">
                    <h2>Consultar protocolo público</h2>
                    <p>Informe o número do protocolo e o telefone usado no cadastro para acompanhar o andamento do chamado de iluminação pública.</p>

                    <?php if ($erro !== ''): ?>
                        <div class="status-box error"><?php echo htmlspecialchars($erro); ?></div>
                    <?php endif; ?>

                    <form method="POST" class="public-form">
                        <div>
                            <label for="protocolo">Número do protocolo</label>
                            <input type="number" id="protocolo" name="protocolo" min="1" value="<?php echo htmlspecialchars($protocolo_input); ?>" placeholder="Ex.: 145">
                        </div>
                        <div>
                            <label for="telefone">Telefone cadastrado</label>
                            <input type="tel" id="telefone" name="telefone" value="<?php echo htmlspecialchars($telefone_input); ?>" placeholder="Mesmo telefone informado na abertura">
                        </div>
                        <div class="public-actions">
                            <button type="submit" class="btn-primary">Consultar agora</button>
                            <a href="iluminacao_publica.php" class="btn-secondary">Novo chamado</a>
                        </div>
                    </form>
                </section>

                <section class="public-card">
                    <?php if ($chamado_publico): ?>
                        <?php
                            $gps = $chamado_publico['localizacao_gps'] ?? null;
                            $lat = is_array($gps) && isset($gps['latitude']) ? (float)$gps['latitude'] : null;
                            $lon = is_array($gps) && isset($gps['longitude']) ? (float)$gps['longitude'] : null;
                            $mapa_url = ($lat !== null && $lon !== null)
                                ? 'https://www.google.com/maps?q=' . rawurlencode(number_format($lat, 6, '.', '') . ',' . number_format($lon, 6, '.', ''))
                                : null;
                            $solicitante = $chamado_publico['solicitante_publico'] ?? [];
                            $status = $chamado_publico['status'] ?? 'aberto';
                        ?>
                        <div class="protocol-summary">
                            <span class="protocol-chip">Protocolo #<?php echo intval($chamado_publico['id'] ?? 0); ?></span>
                            <span class="status-pill <?php echo classe_status_publico($status); ?>">
                                Status: <?php echo htmlspecialchars(obterStatusPT($status)); ?>
                            </span>
                            <h3><?php echo htmlspecialchars($chamado_publico['titulo'] ?? 'Chamado de iluminação pública'); ?></h3>
                            <p><?php echo nl2br(htmlspecialchars($chamado_publico['descricao'] ?? '')); ?></p>
                        </div>

                        <div class="protocol-meta">
                            <div class="meta-item">
                                <small>Categoria</small>
                                <strong><?php echo htmlspecialchars($chamado_publico['categoria'] ?? 'Iluminação Pública'); ?></strong>
                            </div>
                            <div class="meta-item">
                                <small>Origem</small>
                                <span><?php echo htmlspecialchars(rotulo_origem_chamado($chamado_publico['origem'] ?? 'publico_iluminacao')); ?></span>
                            </div>
                            <div class="meta-item">
                                <small>Aberto em</small>
                                <span><?php echo htmlspecialchars(formatarData($chamado_publico['data_criacao'] ?? '')); ?></span>
                            </div>
                            <div class="meta-item">
                                <small>Atualizado em</small>
                                <span><?php echo htmlspecialchars(formatarData($chamado_publico['data_atualizacao'] ?? '')); ?></span>
                            </div>
                            <div class="meta-item">
                                <small>Rua / ponto</small>
                                <span>
                                    <?php echo htmlspecialchars($solicitante['rua'] ?? 'Não informado'); ?>
                                    <?php if (!empty($solicitante['numero'])): ?> - <?php echo htmlspecialchars($solicitante['numero']); ?><?php endif; ?>
                                    <?php if (!empty($solicitante['complemento'])): ?> - <?php echo htmlspecialchars($solicitante['complemento']); ?><?php endif; ?>
                                </span>
                            </div>
                            <div class="meta-item">
                                <small>Mapa</small>
                                <?php if ($mapa_url): ?>
                                    <a href="<?php echo htmlspecialchars($mapa_url); ?>" target="_blank" rel="noopener">Abrir localização informada</a>
                                <?php else: ?>
                                    <span>GPS não informado</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <h3>Como funciona a consulta</h3>
                        <p>O protocolo é gerado logo após o envio do chamado. Para proteger os dados, a consulta pública exige também o telefone usado no pré-cadastro.</p>
                        <div class="public-note">
                            Se você acabou de abrir a solicitação, o protocolo aparece na confirmação da página de iluminação pública.
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    </div>

    <script src="js/theme-manager.js"></script>
    <script src="js/app-mobile.js"></script>
</body>
</html>