<?php
require_once 'includes/auth_local.php';

verificar_login();

if (!eh_admin()) {
    header('Location: index.php');
    exit();
}

$usuario_nome = $_SESSION['usuario_nome'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

define('DATA_EQUIPES', DATA_DIR . '/equipes.json');

function carregar_equipes() {
    return carregar_json(DATA_EQUIPES, []);
}

function salvar_equipes($equipes) {
    salvar_json(DATA_EQUIPES, $equipes);
}

$sucesso = '';
$erro = '';

$prestadores = carregar_json(DATA_DIR . '/prestadores.json', []);
$todos_chamados = obter_chamados();
$equipes = carregar_equipes();

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_post = $_POST['csrf_token'] ?? '';
    if (!is_string($csrf_post) || !hash_equals($csrf_token, $csrf_post)) {
        http_response_code(403);
        exit('Requisição inválida.');
    }

    $acao = sanitizar($_POST['acao'] ?? '');

    if ($acao === 'criar_equipe') {
        $nome_equipe = sanitizar($_POST['nome_equipe'] ?? '');
        $especialidade = sanitizar($_POST['especialidade'] ?? '');
        $membros_ids = $_POST['membros'] ?? [];
        $sla_critica = intval($_POST['sla_critica'] ?? 4);
        $sla_alta = intval($_POST['sla_alta'] ?? 8);
        $sla_media = intval($_POST['sla_media'] ?? 24);
        $sla_baixa = intval($_POST['sla_baixa'] ?? 72);

        if (empty($nome_equipe)) {
            $erro = 'Nome da equipe é obrigatório.';
        } else {
            $novo_id = 1;
            foreach ($equipes as $eq) {
                if (intval($eq['id'] ?? 0) >= $novo_id) {
                    $novo_id = intval($eq['id']) + 1;
                }
            }

            $membros_nomes = [];
            foreach ($prestadores as $p) {
                if (in_array(strval($p['id'] ?? ''), $membros_ids, true)) {
                    $membros_nomes[] = [
                        'id' => intval($p['id']),
                        'nome' => $p['nome'] ?? '',
                        'especialidade' => $p['especialidade'] ?? '',
                    ];
                }
            }

            $equipes[] = [
                'id' => $novo_id,
                'nome' => $nome_equipe,
                'especialidade' => $especialidade,
                'membros' => $membros_nomes,
                'sla' => [
                    'critica' => max(1, $sla_critica),
                    'alta' => max(1, $sla_alta),
                    'media' => max(1, $sla_media),
                    'baixa' => max(1, $sla_baixa),
                ],
                'auto_atribuir' => isset($_POST['auto_atribuir']),
                'categorias_atribuicao' => array_map('trim', explode(',', sanitizar($_POST['categorias_atribuicao'] ?? ''))),
                'data_criacao' => date('Y-m-d H:i:s'),
            ];

            salvar_equipes($equipes);
            $equipes = carregar_equipes();
            $sucesso = 'Equipe criada com sucesso!';
        }
    }

    if ($acao === 'excluir_equipe') {
        $equipe_id = intval($_POST['equipe_id'] ?? 0);
        $equipes = array_values(array_filter($equipes, function ($eq) use ($equipe_id) {
            return intval($eq['id'] ?? 0) !== $equipe_id;
        }));
        salvar_equipes($equipes);
        $sucesso = 'Equipe excluída.';
    }

    if ($acao === 'atribuir_chamado') {
        $chamado_id = intval($_POST['chamado_id'] ?? 0);
        $prestador_id = intval($_POST['prestador_id'] ?? 0);

        if ($chamado_id > 0 && $prestador_id > 0) {
            $chamados_data = carregar_json(DATA_CHAMADOS, []);
            $prestador_nome = '';
            foreach ($prestadores as $p) {
                if (intval($p['id']) === $prestador_id) {
                    $prestador_nome = $p['nome'] ?? '';
                    break;
                }
            }

            foreach ($chamados_data as &$ch) {
                if (intval($ch['id']) === $chamado_id) {
                    $ch['prestador_id'] = $prestador_id;
                    $ch['prestador_nome'] = $prestador_nome;
                    $ch['data_atribuicao'] = date('Y-m-d H:i:s');
                    if ($ch['status'] === 'aberto') {
                        $ch['status'] = 'em_andamento';
                    }
                    break;
                }
            }
            unset($ch);
            salvar_json(DATA_CHAMADOS, $chamados_data);
            $todos_chamados = obter_chamados();
            $sucesso = "Chamado #$chamado_id atribuído a $prestador_nome!";
        }
    }
}

// Métricas dos prestadores
$prestador_metricas = [];
foreach ($prestadores as $p) {
    $p_id = intval($p['id'] ?? 0);
    $prestador_metricas[$p_id] = [
        'nome' => $p['nome'] ?? '',
        'especialidade' => $p['especialidade'] ?? '',
        'telefone' => $p['telefone'] ?? '',
        'total_atribuidos' => 0,
        'em_andamento' => 0,
        'resolvidos' => 0,
        'tempo_medio_horas' => 0,
        'tempos' => [],
        'sla_cumprido' => 0,
        'sla_violado' => 0,
    ];
}

$sla_horas = ['critica' => 4, 'alta' => 8, 'media' => 24, 'baixa' => 72];

foreach ($todos_chamados as $c) {
    $pid = intval($c['prestador_id'] ?? 0);
    if ($pid <= 0 || !isset($prestador_metricas[$pid])) continue;

    $prestador_metricas[$pid]['total_atribuidos']++;
    $status = $c['status'] ?? '';

    if ($status === 'em_andamento') {
        $prestador_metricas[$pid]['em_andamento']++;
    }

    if (in_array($status, ['resolvido', 'fechado'], true)) {
        $prestador_metricas[$pid]['resolvidos']++;
        $criacao = strtotime($c['data_criacao'] ?? 'now');
        $resolucao = strtotime($c['data_resolucao'] ?? $c['data_atualizacao'] ?? 'now');
        if ($criacao && $resolucao && $resolucao > $criacao) {
            $horas = ($resolucao - $criacao) / 3600;
            $prestador_metricas[$pid]['tempos'][] = $horas;

            $limite = $sla_horas[$c['priority'] ?? 'media'] ?? 24;
            if ($horas <= $limite) {
                $prestador_metricas[$pid]['sla_cumprido']++;
            } else {
                $prestador_metricas[$pid]['sla_violado']++;
            }
        }
    }
}

foreach ($prestador_metricas as &$pm) {
    if (!empty($pm['tempos'])) {
        $pm['tempo_medio_horas'] = round(array_sum($pm['tempos']) / count($pm['tempos']), 1);
    }
}
unset($pm);

// Chamados não atribuídos
$chamados_sem_atribuicao = array_filter($todos_chamados, function ($c) {
    return empty($c['prestador_id']) && in_array($c['status'] ?? '', ['aberto', 'em_andamento'], true);
});
usort($chamados_sem_atribuicao, function ($a, $b) {
    $peso = ['critica' => 4, 'alta' => 3, 'media' => 2, 'baixa' => 1];
    $pa = $peso[$a['priority'] ?? 'media'] ?? 0;
    $pb = $peso[$b['priority'] ?? 'media'] ?? 0;
    return $pb - $pa ?: strtotime($a['data_criacao'] ?? '0') - strtotime($b['data_criacao'] ?? '0');
});

// Sugestão de atribuição automática por categoria
function sugerir_prestador($chamado, $equipes, $prestadores, $prestador_metricas) {
    $categoria = mb_strtolower($chamado['categoria'] ?? '');

    foreach ($equipes as $eq) {
        if (!($eq['auto_atribuir'] ?? false)) continue;
        $cats = $eq['categorias_atribuicao'] ?? [];
        foreach ($cats as $cat) {
            if (mb_strtolower(trim($cat)) === $categoria || trim($cat) === '') continue;
        }

        $membros = $eq['membros'] ?? [];
        $melhor_id = 0;
        $menor_carga = PHP_INT_MAX;
        foreach ($membros as $m) {
            $mid = intval($m['id']);
            $carga = ($prestador_metricas[$mid]['em_andamento'] ?? 0);
            if ($carga < $menor_carga) {
                $menor_carga = $carga;
                $melhor_id = $mid;
            }
        }
        if ($melhor_id > 0) return $melhor_id;
    }

    // Fallback: prestador com menor carga
    $melhor = 0;
    $menor = PHP_INT_MAX;
    foreach ($prestadores as $p) {
        $pid = intval($p['id'] ?? 0);
        $esp = mb_strtolower($p['especialidade'] ?? '');
        if (str_contains($esp, $categoria) || $categoria === '') {
            $carga = $prestador_metricas[$pid]['em_andamento'] ?? 0;
            if ($carga < $menor) {
                $menor = $carga;
                $melhor = $pid;
            }
        }
    }
    return $melhor;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#6366f1">
    <title>Gestão de Equipes - Nova⚡Fase</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app-mobile.css">
    <style>
        .equipes-page {
            max-width: 1400px;
            margin: 0 auto;
            padding: 24px 16px 48px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 12px;
        }

        .page-header h2 { font-size: 22px; font-weight: 700; }

        .header-actions { display: flex; gap: 10px; flex-wrap: wrap; }

        .btn-criar {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white; border: none; padding: 10px 20px;
            border-radius: var(--radius-md); font-weight: 600; cursor: pointer; font-size: 14px;
        }

        .btn-back {
            background: var(--bg-tertiary); color: var(--text-primary);
            border: 1px solid var(--border); padding: 10px 20px;
            border-radius: var(--radius-md); font-weight: 600; text-decoration: none; font-size: 14px;
        }

        /* Tabs */
        .tabs { display: flex; gap: 4px; margin-bottom: 24px; border-bottom: 2px solid var(--border); }
        .tab-btn {
            background: none; border: none; padding: 12px 20px; font-weight: 600;
            cursor: pointer; font-size: 14px; color: var(--text-secondary);
            border-bottom: 3px solid transparent; margin-bottom: -2px;
        }
        .tab-btn.active { color: var(--primary); border-bottom-color: var(--primary); }
        .tab-panel { display: none; }
        .tab-panel.active { display: block; }

        /* Cards de Prestador */
        .prestadores-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
            gap: 16px;
            margin-bottom: 32px;
        }

        .prestador-card {
            background: var(--bg-primary);
            border: 1px solid var(--border);
            border-radius: var(--radius-xl);
            padding: 20px;
            box-shadow: var(--shadow-sm);
        }

        .prestador-header {
            display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 12px;
        }

        .prestador-name { font-weight: 700; font-size: 16px; }
        .prestador-spec { font-size: 12px; color: var(--text-secondary); }

        .prestador-stats {
            display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-top: 12px;
        }

        .p-stat {
            text-align: center; padding: 10px; background: var(--bg-secondary);
            border-radius: var(--radius-md);
        }

        .p-stat-value { font-size: 20px; font-weight: 800; }
        .p-stat-label { font-size: 10px; color: var(--text-secondary); text-transform: uppercase; }

        .sla-bar {
            margin-top: 12px; display: flex; align-items: center; gap: 8px;
        }

        .sla-bar-track {
            flex: 1; height: 8px; background: var(--bg-tertiary); border-radius: 4px; overflow: hidden;
        }

        .sla-bar-fill {
            height: 100%; border-radius: 4px; transition: width 0.4s ease;
        }

        .sla-bar-label { font-size: 12px; font-weight: 600; min-width: 40px; }

        .sla-good .sla-bar-fill { background: var(--success); }
        .sla-warn .sla-bar-fill { background: var(--warning); }
        .sla-bad .sla-bar-fill { background: var(--danger); }

        /* Chamados sem atribuição */
        .unassigned-list {
            display: grid; gap: 8px;
        }

        .unassigned-item {
            background: var(--bg-primary); border: 1px solid var(--border);
            border-radius: var(--radius-lg); padding: 14px 16px;
            display: flex; justify-content: space-between; align-items: center; gap: 12px;
            flex-wrap: wrap;
        }

        .unassigned-info { flex: 1; min-width: 200px; }
        .unassigned-title { font-weight: 600; font-size: 14px; }
        .unassigned-meta { font-size: 12px; color: var(--text-secondary); }

        .assign-form { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }

        .assign-form select {
            padding: 8px 10px; border: 1px solid var(--border);
            border-radius: var(--radius-sm); font-size: 13px;
            background: var(--bg-primary); color: var(--text-primary);
        }

        .btn-assign {
            background: var(--primary); color: white; border: none;
            padding: 8px 14px; border-radius: var(--radius-sm);
            font-weight: 600; cursor: pointer; font-size: 13px;
        }

        .badge-prioridade {
            font-size: 11px; padding: 3px 8px; border-radius: 20px; font-weight: 600;
        }

        .badge-critica { background: #fee2e2; color: #991b1b; }
        .badge-alta { background: #fef3c7; color: #92400e; }
        .badge-media { background: #dbeafe; color: #1e40af; }
        .badge-baixa { background: #d1fae5; color: #065f46; }

        /* Equipes */
        .equipes-list { display: grid; gap: 16px; }

        .equipe-card {
            background: var(--bg-primary); border: 1px solid var(--border);
            border-radius: var(--radius-xl); padding: 20px;
        }

        .equipe-header {
            display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;
        }

        .equipe-name { font-weight: 700; font-size: 17px; }

        .equipe-membros { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 10px; }

        .membro-tag {
            background: var(--bg-tertiary); padding: 6px 12px; border-radius: 20px;
            font-size: 12px; font-weight: 600;
        }

        .equipe-sla {
            display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-top: 12px;
        }

        .sla-item {
            text-align: center; padding: 8px; background: var(--bg-secondary);
            border-radius: var(--radius-sm);
        }

        .sla-item-value { font-size: 16px; font-weight: 800; }
        .sla-item-label { font-size: 10px; color: var(--text-secondary); }

        .sucesso { background: #d1fae5; color: #065f46; padding: 12px 16px; border-radius: var(--radius-md); margin-bottom: 16px; font-weight: 600; }
        .erro { background: #fee2e2; color: #991b1b; padding: 12px 16px; border-radius: var(--radius-md); margin-bottom: 16px; font-weight: 600; }

        /* Modal */
        .modal-overlay {
            display: none; position: fixed; inset: 0;
            background: rgba(15,23,42,0.6); z-index: 1200;
            align-items: center; justify-content: center; padding: 16px;
        }
        .modal-overlay.active { display: flex; }

        .modal-card {
            width: min(640px, 100%); max-height: 90vh; overflow-y: auto;
            background: var(--bg-primary); border-radius: var(--radius-xl);
            padding: 24px; box-shadow: var(--shadow-2xl);
        }
        [data-theme="dark"] .modal-card { background: #111827; border: 1px solid rgba(148,163,184,0.2); }

        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .modal-header h3 { font-size: 18px; font-weight: 700; }
        .modal-close { border: none; background: transparent; font-size: 24px; cursor: pointer; color: var(--text-secondary); }

        .form-grid { display: grid; gap: 14px; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .form-group label { display: block; font-weight: 600; font-size: 13px; margin-bottom: 6px; }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%; padding: 10px 12px; border: 1px solid var(--border);
            border-radius: var(--radius-md); background: var(--bg-primary);
            color: var(--text-primary); font-size: 14px;
        }

        .checkbox-label { display: flex; align-items: center; gap: 8px; font-size: 14px; cursor: pointer; }
        .checkbox-label input[type="checkbox"] { width: 18px; height: 18px; }

        .btn-submit {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white; border: none; padding: 12px 24px;
            border-radius: var(--radius-md); font-weight: 600; cursor: pointer; font-size: 14px; width: 100%; margin-top: 8px;
        }

        @media (max-width: 768px) {
            .prestadores-grid { grid-template-columns: 1fr; }
            .equipe-sla { grid-template-columns: repeat(2, 1fr); }
        }
    </style>
</head>
<body data-user-type="<?php echo htmlspecialchars($_SESSION['usuario_tipo'] ?? 'admin'); ?>">
    <div class="container">
        <header class="header" role="banner">
            <div class="header-content">
                <h1>
                    <div class="header-logo"><div class="header-logo-bg"><span class="header-logo-nf">NF</span></div><div class="header-logo-bolt">⚡</div><div class="header-logo-line"></div></div>
                    <span class="title-nova">Nova</span><span class="title-fase">Fase</span>
                </h1>
                <nav class="user-info">
                    <span class="user-name">👤 <?php echo htmlspecialchars($usuario_nome); ?></span>
                    <button class="theme-toggle" onclick="event.preventDefault(); window.themeManager && window.themeManager.toggle();">
                        <span class="theme-toggle-icon">🌙</span>
                    </button>
                    <a href="logout_local.php" class="btn-logout">Sair</a>
                </nav>
            </div>
        </header>

        <main class="equipes-page" id="main-content">
            <?php if ($sucesso): ?>
                <div class="sucesso">✅ <?php echo htmlspecialchars($sucesso); ?></div>
            <?php endif; ?>
            <?php if ($erro): ?>
                <div class="erro">❌ <?php echo htmlspecialchars($erro); ?></div>
            <?php endif; ?>

            <div class="page-header">
                <h2>👥 Gestão de Equipes e Prestadores</h2>
                <div class="header-actions">
                    <button class="btn-criar" onclick="document.getElementById('modalEquipe').classList.add('active');">+ Nova Equipe</button>
                    <a href="index.php" class="btn-back">← Voltar</a>
                </div>
            </div>

            <!-- Tabs -->
            <div class="tabs">
                <button class="tab-btn active" data-tab="prestadores">📊 Prestadores & SLA</button>
                <button class="tab-btn" data-tab="atribuicao">🎯 Atribuição de Chamados (<?php echo count($chamados_sem_atribuicao); ?>)</button>
                <button class="tab-btn" data-tab="equipes">👥 Equipes (<?php echo count($equipes); ?>)</button>
            </div>

            <!-- Tab: Prestadores -->
            <div class="tab-panel active" id="tab-prestadores">
                <?php if (empty($prestadores)): ?>
                    <p style="color: var(--text-secondary); padding: 20px;">Nenhum prestador cadastrado. <a href="admin_local.php">Cadastre prestadores na Administração</a>.</p>
                <?php else: ?>
                    <div class="prestadores-grid">
                        <?php foreach ($prestadores as $p): ?>
                            <?php
                            $pid = intval($p['id'] ?? 0);
                            $pm = $prestador_metricas[$pid] ?? [];
                            $total_sla = ($pm['sla_cumprido'] ?? 0) + ($pm['sla_violado'] ?? 0);
                            $pct_sla = $total_sla > 0 ? round(($pm['sla_cumprido'] ?? 0) / $total_sla * 100) : 100;
                            $sla_class = $pct_sla >= 80 ? 'sla-good' : ($pct_sla >= 50 ? 'sla-warn' : 'sla-bad');
                            ?>
                            <div class="prestador-card">
                                <div class="prestador-header">
                                    <div>
                                        <div class="prestador-name"><?php echo htmlspecialchars($p['nome'] ?? ''); ?></div>
                                        <div class="prestador-spec"><?php echo htmlspecialchars($p['especialidade'] ?? ''); ?></div>
                                    </div>
                                    <span class="badge-prioridade badge-media" style="font-size: 10px;">
                                        <?php echo htmlspecialchars($p['telefone'] ?? ''); ?>
                                    </span>
                                </div>

                                <div class="prestador-stats">
                                    <div class="p-stat">
                                        <div class="p-stat-value" style="color: var(--info);"><?php echo $pm['total_atribuidos'] ?? 0; ?></div>
                                        <div class="p-stat-label">Atribuídos</div>
                                    </div>
                                    <div class="p-stat">
                                        <div class="p-stat-value" style="color: var(--warning);"><?php echo $pm['em_andamento'] ?? 0; ?></div>
                                        <div class="p-stat-label">Em Andamento</div>
                                    </div>
                                    <div class="p-stat">
                                        <div class="p-stat-value" style="color: var(--success);"><?php echo $pm['resolvidos'] ?? 0; ?></div>
                                        <div class="p-stat-label">Resolvidos</div>
                                    </div>
                                </div>

                                <div class="sla-bar <?php echo $sla_class; ?>">
                                    <div class="sla-bar-track">
                                        <div class="sla-bar-fill" style="width: <?php echo $pct_sla; ?>%;"></div>
                                    </div>
                                    <span class="sla-bar-label"><?php echo $pct_sla; ?>% SLA</span>
                                </div>

                                <?php if (($pm['tempo_medio_horas'] ?? 0) > 0): ?>
                                    <div style="margin-top: 8px; font-size: 12px; color: var(--text-secondary);">
                                        ⏱️ Tempo médio: <strong><?php echo $pm['tempo_medio_horas']; ?>h</strong>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Tab: Atribuição -->
            <div class="tab-panel" id="tab-atribuicao">
                <?php if (empty($chamados_sem_atribuicao)): ?>
                    <div style="text-align: center; padding: 40px; color: var(--text-secondary);">
                        ✅ Todos os chamados estão atribuídos!
                    </div>
                <?php else: ?>
                    <div class="unassigned-list">
                        <?php foreach ($chamados_sem_atribuicao as $c): ?>
                            <?php
                            $sugerido = sugerir_prestador($c, $equipes, $prestadores, $prestador_metricas);
                            $badge_class = 'badge-' . ($c['priority'] ?? 'media');
                            ?>
                            <div class="unassigned-item">
                                <div class="unassigned-info">
                                    <div class="unassigned-title">
                                        #<?php echo intval($c['id']); ?> - <?php echo htmlspecialchars($c['titulo'] ?? ''); ?>
                                    </div>
                                    <div class="unassigned-meta">
                                        <span class="badge-prioridade <?php echo $badge_class; ?>">
                                            <?php echo htmlspecialchars(obterPrioridadePT($c['priority'] ?? 'media')); ?>
                                        </span>
                                        &bull; <?php echo htmlspecialchars($c['categoria'] ?? 'Geral'); ?>
                                        &bull; <?php echo date('d/m/Y', strtotime($c['data_criacao'] ?? 'now')); ?>
                                    </div>
                                </div>
                                <form method="POST" class="assign-form">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                    <input type="hidden" name="acao" value="atribuir_chamado">
                                    <input type="hidden" name="chamado_id" value="<?php echo intval($c['id']); ?>">
                                    <select name="prestador_id" required>
                                        <option value="">Selecionar prestador...</option>
                                        <?php foreach ($prestadores as $p): ?>
                                            <option value="<?php echo intval($p['id']); ?>"
                                                <?php echo intval($p['id']) === $sugerido ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($p['nome'] ?? ''); ?>
                                                (<?php echo ($prestador_metricas[intval($p['id'])]['em_andamento'] ?? 0); ?> ativos)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn-assign">Atribuir</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Tab: Equipes -->
            <div class="tab-panel" id="tab-equipes">
                <?php if (empty($equipes)): ?>
                    <div style="text-align: center; padding: 40px; color: var(--text-secondary);">
                        Nenhuma equipe criada ainda. Crie a primeira equipe para organizar seus prestadores.
                    </div>
                <?php else: ?>
                    <div class="equipes-list">
                        <?php foreach ($equipes as $eq): ?>
                            <div class="equipe-card">
                                <div class="equipe-header">
                                    <div>
                                        <div class="equipe-name"><?php echo htmlspecialchars($eq['nome'] ?? ''); ?></div>
                                        <div style="font-size: 12px; color: var(--text-secondary);">
                                            <?php echo htmlspecialchars($eq['especialidade'] ?? ''); ?>
                                            <?php if ($eq['auto_atribuir'] ?? false): ?>
                                                &bull; <span style="color: var(--success);">✓ Auto-atribuição ativa</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                        <input type="hidden" name="acao" value="excluir_equipe">
                                        <input type="hidden" name="equipe_id" value="<?php echo intval($eq['id']); ?>">
                                        <button type="submit" class="btn-back" style="padding: 6px 12px; font-size: 12px; color: var(--danger);"
                                                onclick="return confirm('Excluir equipe?');">🗑️ Excluir</button>
                                    </form>
                                </div>

                                <div class="equipe-membros">
                                    <?php foreach ($eq['membros'] ?? [] as $m): ?>
                                        <span class="membro-tag">👤 <?php echo htmlspecialchars($m['nome'] ?? ''); ?></span>
                                    <?php endforeach; ?>
                                    <?php if (empty($eq['membros'])): ?>
                                        <span style="font-size: 13px; color: var(--text-secondary);">Nenhum membro</span>
                                    <?php endif; ?>
                                </div>

                                <div class="equipe-sla">
                                    <div class="sla-item">
                                        <div class="sla-item-value" style="color: var(--danger);"><?php echo intval($eq['sla']['critica'] ?? 4); ?>h</div>
                                        <div class="sla-item-label">SLA Crítica</div>
                                    </div>
                                    <div class="sla-item">
                                        <div class="sla-item-value" style="color: var(--warning);"><?php echo intval($eq['sla']['alta'] ?? 8); ?>h</div>
                                        <div class="sla-item-label">SLA Alta</div>
                                    </div>
                                    <div class="sla-item">
                                        <div class="sla-item-value" style="color: var(--info);"><?php echo intval($eq['sla']['media'] ?? 24); ?>h</div>
                                        <div class="sla-item-label">SLA Média</div>
                                    </div>
                                    <div class="sla-item">
                                        <div class="sla-item-value" style="color: var(--success);"><?php echo intval($eq['sla']['baixa'] ?? 72); ?>h</div>
                                        <div class="sla-item-label">SLA Baixa</div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- Modal Criar Equipe -->
    <div id="modalEquipe" class="modal-overlay">
        <div class="modal-card">
            <div class="modal-header">
                <h3>👥 Criar Nova Equipe</h3>
                <button class="modal-close" onclick="document.getElementById('modalEquipe').classList.remove('active');">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <input type="hidden" name="acao" value="criar_equipe">
                <div class="form-grid">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Nome da Equipe *</label>
                            <input type="text" name="nome_equipe" required placeholder="Ex: Equipe Elétrica">
                        </div>
                        <div class="form-group">
                            <label>Especialidade Principal</label>
                            <input type="text" name="especialidade" placeholder="Ex: Manutenção Elétrica">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Membros da Equipe</label>
                        <div style="display: grid; gap: 6px; max-height: 150px; overflow-y: auto; padding: 8px; border: 1px solid var(--border); border-radius: var(--radius-md);">
                            <?php foreach ($prestadores as $p): ?>
                                <label class="checkbox-label">
                                    <input type="checkbox" name="membros[]" value="<?php echo intval($p['id']); ?>">
                                    <?php echo htmlspecialchars(($p['nome'] ?? '') . ' - ' . ($p['especialidade'] ?? '')); ?>
                                </label>
                            <?php endforeach; ?>
                            <?php if (empty($prestadores)): ?>
                                <span style="color: var(--text-secondary); font-size: 13px;">Nenhum prestador disponível</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Categorias para Auto-Atribuição (separar por vírgula)</label>
                        <input type="text" name="categorias_atribuicao" placeholder="Ex: Manutenção Elétrica, Iluminação Pública">
                    </div>

                    <label class="checkbox-label">
                        <input type="checkbox" name="auto_atribuir" value="1">
                        Ativar auto-atribuição (distribui chamados automaticamente pela carga de trabalho)
                    </label>

                    <div style="margin-top: 8px;">
                        <label style="font-weight: 700; font-size: 14px; margin-bottom: 8px; display: block;">⏱️ SLA Personalizado (horas)</label>
                        <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px;">
                            <div class="form-group">
                                <label>Crítica</label>
                                <input type="number" name="sla_critica" value="4" min="1">
                            </div>
                            <div class="form-group">
                                <label>Alta</label>
                                <input type="number" name="sla_alta" value="8" min="1">
                            </div>
                            <div class="form-group">
                                <label>Média</label>
                                <input type="number" name="sla_media" value="24" min="1">
                            </div>
                            <div class="form-group">
                                <label>Baixa</label>
                                <input type="number" name="sla_baixa" value="72" min="1">
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn-submit">👥 Criar Equipe</button>
                </div>
            </form>
        </div>
    </div>

    <script src="js/theme-manager.js"></script>
    <script>
        document.querySelectorAll('.tab-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                document.querySelectorAll('.tab-btn').forEach(function(b) { b.classList.remove('active'); });
                document.querySelectorAll('.tab-panel').forEach(function(p) { p.classList.remove('active'); });
                btn.classList.add('active');
                var target = document.getElementById('tab-' + btn.getAttribute('data-tab'));
                if (target) target.classList.add('active');
            });
        });
    </script>
</body>
</html>
