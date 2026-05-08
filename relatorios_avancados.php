<?php
require_once 'includes/auth_local.php';

verificar_login();

if (!eh_admin()) {
    header('Location: index.php');
    exit();
}

$usuario_nome = $_SESSION['usuario_nome'];

// Filtros
$data_inicio = sanitizar($_GET['data_inicio'] ?? '');
$data_fim = sanitizar($_GET['data_fim'] ?? '');
$filtro_status = sanitizar($_GET['status'] ?? 'todos');
$filtro_categoria = sanitizar($_GET['categoria'] ?? 'todas');
$filtro_prioridade = sanitizar($_GET['prioridade'] ?? 'todas');

// Periodos rápidos
$periodo_rapido = sanitizar($_GET['periodo'] ?? '');
if ($periodo_rapido === '7d') {
    $data_inicio = date('Y-m-d', strtotime('-7 days'));
    $data_fim = date('Y-m-d');
} elseif ($periodo_rapido === '30d') {
    $data_inicio = date('Y-m-d', strtotime('-30 days'));
    $data_fim = date('Y-m-d');
} elseif ($periodo_rapido === '90d') {
    $data_inicio = date('Y-m-d', strtotime('-90 days'));
    $data_fim = date('Y-m-d');
} elseif ($periodo_rapido === 'mes') {
    $data_inicio = date('Y-m-01');
    $data_fim = date('Y-m-t');
} elseif ($periodo_rapido === 'ano') {
    $data_inicio = date('Y-01-01');
    $data_fim = date('Y-12-31');
}

$todos_chamados = obter_chamados();
$prestadores = carregar_json(DATA_DIR . '/prestadores.json', []);
$usuarios = carregar_usuarios();

// Map de nomes
$usuarios_map = [];
foreach ($usuarios as $u) {
    $usuarios_map[intval($u['id'] ?? 0)] = $u['nome'] ?? 'Sem nome';
}
foreach ($prestadores as $p) {
    $usuarios_map['p_' . intval($p['id'] ?? 0)] = $p['nome'] ?? '';
}

// Aplicar filtros
$chamados_filtrados = [];
foreach ($todos_chamados as $c) {
    $ts = strtotime($c['data_criacao'] ?? '');

    if ($data_inicio !== '' && $ts < strtotime($data_inicio)) continue;
    if ($data_fim !== '' && $ts > strtotime($data_fim . ' 23:59:59')) continue;
    if ($filtro_status !== 'todos' && ($c['status'] ?? '') !== $filtro_status) continue;
    if ($filtro_categoria !== 'todas' && ($c['categoria'] ?? '') !== $filtro_categoria) continue;
    if ($filtro_prioridade !== 'todas' && ($c['priority'] ?? '') !== $filtro_prioridade) continue;

    $chamados_filtrados[] = $c;
}

// Todas as categorias
$categorias_unicas = [];
foreach ($todos_chamados as $c) {
    $cat = $c['categoria'] ?? 'Outro';
    $categorias_unicas[$cat] = true;
}
$categorias_unicas = array_keys($categorias_unicas);
sort($categorias_unicas);

// === MÉTRICAS ===
$total_filtrado = count($chamados_filtrados);
$contadores_status = ['aberto' => 0, 'em_andamento' => 0, 'resolvido' => 0, 'fechado' => 0];
$contadores_prioridade = ['critica' => 0, 'alta' => 0, 'media' => 0, 'baixa' => 0];
$contadores_categoria = [];
$por_mes = [];
$tempos_resolucao = [];
$sla_horas = ['critica' => 4, 'alta' => 8, 'media' => 24, 'baixa' => 72];
$sla_cumprido = 0;
$sla_violado = 0;
$por_prestador = [];
$por_dia_semana = [0 => 0, 1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0];
$por_origem = ['interna' => 0, 'publico_iluminacao' => 0];

foreach ($chamados_filtrados as $c) {
    $status = $c['status'] ?? 'aberto';
    if (isset($contadores_status[$status])) $contadores_status[$status]++;

    $prio = $c['priority'] ?? 'media';
    if (isset($contadores_prioridade[$prio])) $contadores_prioridade[$prio]++;

    $cat = $c['categoria'] ?? 'Outro';
    $contadores_categoria[$cat] = ($contadores_categoria[$cat] ?? 0) + 1;

    $ts = strtotime($c['data_criacao'] ?? '');
    if ($ts) {
        $mes_key = date('Y-m', $ts);
        $por_mes[$mes_key] = ($por_mes[$mes_key] ?? 0) + 1;
        $por_dia_semana[intval(date('w', $ts))]++;
    }

    $origem = ($c['origem'] ?? 'interna') === 'publico_iluminacao' ? 'publico_iluminacao' : 'interna';
    $por_origem[$origem]++;

    $pnome = $c['prestador_nome'] ?? '';
    if ($pnome !== '') {
        $por_prestador[$pnome] = ($por_prestador[$pnome] ?? 0) + 1;
    }

    if (in_array($status, ['resolvido', 'fechado'], true)) {
        $criacao = strtotime($c['data_criacao'] ?? 'now');
        $resolucao = strtotime($c['data_resolucao'] ?? $c['data_atualizacao'] ?? 'now');
        if ($criacao && $resolucao && $resolucao > $criacao) {
            $horas = ($resolucao - $criacao) / 3600;
            $tempos_resolucao[] = $horas;
            $limite = $sla_horas[$prio] ?? 24;
            if ($horas <= $limite) { $sla_cumprido++; } else { $sla_violado++; }
        }
    }
}

$tempo_medio = count($tempos_resolucao) > 0 ? round(array_sum($tempos_resolucao) / count($tempos_resolucao), 1) : 0;
$tempo_min = count($tempos_resolucao) > 0 ? round(min($tempos_resolucao), 1) : 0;
$tempo_max = count($tempos_resolucao) > 0 ? round(max($tempos_resolucao), 1) : 0;
$taxa_resolucao = $total_filtrado > 0 ? round(($contadores_status['resolvido'] + $contadores_status['fechado']) / $total_filtrado * 100, 1) : 0;
$total_sla = $sla_cumprido + $sla_violado;
$pct_sla = $total_sla > 0 ? round($sla_cumprido / $total_sla * 100, 1) : 100;

// Ordenar por mês
ksort($por_mes);
arsort($contadores_categoria);
arsort($por_prestador);

$dias_semana_nomes = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

// Exportação CSV
if (isset($_GET['exportar']) && $_GET['exportar'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=relatorio_chamados_' . date('Y-m-d') . '.csv');
    $saida = fopen('php://output', 'w');
    fprintf($saida, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8
    fputcsv($saida, ['ID', 'Título', 'Categoria', 'Prioridade', 'Status', 'Origem', 'Prestador', 'Data Criação', 'Setor']);
    foreach ($chamados_filtrados as $c) {
        fputcsv($saida, [
            $c['id'] ?? '',
            $c['titulo'] ?? '',
            $c['categoria'] ?? '',
            obterPrioridadePT($c['priority'] ?? 'media'),
            obterStatusPT($c['status'] ?? 'aberto'),
            ($c['origem'] ?? 'interna') === 'publico_iluminacao' ? 'Público' : 'Interno',
            $c['prestador_nome'] ?? '-',
            $c['data_criacao'] ?? '',
            $c['setor_solicitante'] ?? '',
        ]);
    }
    fclose($saida);
    exit();
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#6366f1">
    <title>Relatórios Avançados - Nova⚡Fase</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app-mobile.css">
    <style>
        .relatorios-page {
            max-width: 1400px;
            margin: 0 auto;
            padding: 24px 16px 48px;
        }

        .page-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 20px; flex-wrap: wrap; gap: 12px;
        }

        .page-header h2 { font-size: 22px; font-weight: 700; }

        .header-actions { display: flex; gap: 10px; flex-wrap: wrap; }

        .btn-export {
            padding: 10px 16px; border-radius: var(--radius-md); font-weight: 600;
            font-size: 13px; cursor: pointer; border: 1px solid var(--border);
            text-decoration: none; display: inline-flex; align-items: center; gap: 6px;
        }

        .btn-csv { background: #059669; color: white; border-color: #059669; }
        .btn-pdf { background: #dc2626; color: white; border-color: #dc2626; }
        .btn-back { background: var(--bg-tertiary); color: var(--text-primary); }

        /* Filtros */
        .filtros-bar {
            background: var(--bg-primary); border: 1px solid var(--border);
            border-radius: var(--radius-xl); padding: 20px; margin-bottom: 24px;
            box-shadow: var(--shadow-sm);
        }

        .filtros-bar h4 { margin-bottom: 12px; font-size: 14px; }

        .filtros-grid {
            display: flex; gap: 10px; flex-wrap: wrap; align-items: end;
        }

        .filtro-group label {
            display: block; font-size: 11px; font-weight: 600;
            color: var(--text-secondary); margin-bottom: 4px; text-transform: uppercase;
        }

        .filtro-group select,
        .filtro-group input {
            padding: 8px 10px; border: 1px solid var(--border);
            border-radius: var(--radius-sm); font-size: 13px;
            background: var(--bg-primary); color: var(--text-primary);
        }

        .filtro-btn {
            padding: 8px 16px; background: var(--primary); color: white;
            border: none; border-radius: var(--radius-sm); font-weight: 600;
            cursor: pointer; font-size: 13px;
        }

        .periodo-rapido {
            display: flex; gap: 4px; margin-top: 10px;
        }

        .periodo-btn {
            padding: 5px 12px; border: 1px solid var(--border);
            border-radius: 20px; font-size: 11px; font-weight: 600;
            background: var(--bg-secondary); color: var(--text-secondary);
            cursor: pointer; text-decoration: none;
        }

        .periodo-btn.active { background: var(--primary); color: white; border-color: var(--primary); }

        /* Cards de Métricas */
        .metrics-row {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 12px; margin-bottom: 24px;
        }

        .metric-card {
            background: var(--bg-primary); border: 1px solid var(--border);
            border-radius: var(--radius-lg); padding: 16px; text-align: center;
            box-shadow: var(--shadow-sm);
        }

        .metric-value { font-size: 28px; font-weight: 800; }
        .metric-label { font-size: 11px; color: var(--text-secondary); text-transform: uppercase; }

        /* Gráficos */
        .charts-grid {
            display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 24px;
        }

        .chart-card {
            background: var(--bg-primary); border: 1px solid var(--border);
            border-radius: var(--radius-xl); padding: 20px; box-shadow: var(--shadow-sm);
        }

        .chart-card h4 { font-size: 15px; margin-bottom: 14px; }

        .chart-wrapper { position: relative; height: 280px; }

        /* Tabela */
        .table-card {
            background: var(--bg-primary); border: 1px solid var(--border);
            border-radius: var(--radius-xl); overflow: hidden; box-shadow: var(--shadow-sm);
        }

        .table-header {
            padding: 16px 20px; border-bottom: 1px solid var(--border);
            display: flex; justify-content: space-between; align-items: center;
        }

        .table-header h4 { font-size: 15px; }

        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        thead th {
            background: var(--bg-tertiary); color: var(--text-primary);
            text-align: left; padding: 10px 14px; font-weight: 600; font-size: 12px;
        }
        tbody td { padding: 10px 14px; border-bottom: 1px solid var(--bg-tertiary); }
        tbody tr:last-child td { border-bottom: none; }
        tbody tr:hover { background: var(--bg-secondary); }

        .badge-sm {
            font-size: 10px; padding: 3px 8px; border-radius: 12px; font-weight: 600;
        }

        .badge-aberto { background: #fef3c7; color: #92400e; }
        .badge-em_andamento { background: #dbeafe; color: #1e40af; }
        .badge-resolvido { background: #d1fae5; color: #065f46; }
        .badge-fechado { background: #f3f4f6; color: #6b7280; }
        .badge-critica { background: #fee2e2; color: #991b1b; }
        .badge-alta { background: #fef3c7; color: #92400e; }
        .badge-media { background: #dbeafe; color: #1e40af; }
        .badge-baixa { background: #d1fae5; color: #065f46; }

        .sucesso { background: #d1fae5; color: #065f46; padding: 12px; border-radius: var(--radius-md); margin-bottom: 16px; }

        @media (max-width: 900px) {
            .charts-grid { grid-template-columns: 1fr; }
        }

        @media print {
            .header, .filtros-bar, .header-actions, .btn-export, .periodo-rapido { display: none !important; }
            .relatorios-page { padding: 0; max-width: 100%; }
            .chart-card, .metric-card, .table-card { break-inside: avoid; box-shadow: none; border: 1px solid #ddd; }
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

        <main class="relatorios-page" id="main-content">
            <div class="page-header">
                <h2>📊 Relatórios Avançados</h2>
                <div class="header-actions">
                    <?php
                    $export_params = http_build_query(array_filter([
                        'data_inicio' => $data_inicio,
                        'data_fim' => $data_fim,
                        'status' => $filtro_status !== 'todos' ? $filtro_status : '',
                        'categoria' => $filtro_categoria !== 'todas' ? $filtro_categoria : '',
                        'prioridade' => $filtro_prioridade !== 'todas' ? $filtro_prioridade : '',
                        'exportar' => 'csv',
                    ]));
                    ?>
                    <a href="?<?php echo htmlspecialchars($export_params); ?>" class="btn-export btn-csv">📥 Exportar CSV/Excel</a>
                    <button class="btn-export btn-pdf" onclick="window.print();">🖨️ Exportar PDF</button>
                    <a href="index.php" class="btn-export btn-back">← Voltar</a>
                </div>
            </div>

            <!-- Filtros -->
            <div class="filtros-bar">
                <h4>🔍 Filtros</h4>
                <form method="GET" class="filtros-grid">
                    <div class="filtro-group">
                        <label>Data Início</label>
                        <input type="date" name="data_inicio" value="<?php echo htmlspecialchars($data_inicio); ?>">
                    </div>
                    <div class="filtro-group">
                        <label>Data Fim</label>
                        <input type="date" name="data_fim" value="<?php echo htmlspecialchars($data_fim); ?>">
                    </div>
                    <div class="filtro-group">
                        <label>Status</label>
                        <select name="status">
                            <option value="todos">Todos</option>
                            <option value="aberto" <?php echo $filtro_status === 'aberto' ? 'selected' : ''; ?>>Aberto</option>
                            <option value="em_andamento" <?php echo $filtro_status === 'em_andamento' ? 'selected' : ''; ?>>Em Andamento</option>
                            <option value="resolvido" <?php echo $filtro_status === 'resolvido' ? 'selected' : ''; ?>>Resolvido</option>
                            <option value="fechado" <?php echo $filtro_status === 'fechado' ? 'selected' : ''; ?>>Fechado</option>
                        </select>
                    </div>
                    <div class="filtro-group">
                        <label>Categoria</label>
                        <select name="categoria">
                            <option value="todas">Todas</option>
                            <?php foreach ($categorias_unicas as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo $filtro_categoria === $cat ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filtro-group">
                        <label>Prioridade</label>
                        <select name="prioridade">
                            <option value="todas">Todas</option>
                            <option value="critica" <?php echo $filtro_prioridade === 'critica' ? 'selected' : ''; ?>>Crítica</option>
                            <option value="alta" <?php echo $filtro_prioridade === 'alta' ? 'selected' : ''; ?>>Alta</option>
                            <option value="media" <?php echo $filtro_prioridade === 'media' ? 'selected' : ''; ?>>Média</option>
                            <option value="baixa" <?php echo $filtro_prioridade === 'baixa' ? 'selected' : ''; ?>>Baixa</option>
                        </select>
                    </div>
                    <button type="submit" class="filtro-btn">Aplicar</button>
                </form>
                <div class="periodo-rapido">
                    <a href="?periodo=7d" class="periodo-btn <?php echo $periodo_rapido === '7d' ? 'active' : ''; ?>">7 dias</a>
                    <a href="?periodo=30d" class="periodo-btn <?php echo $periodo_rapido === '30d' ? 'active' : ''; ?>">30 dias</a>
                    <a href="?periodo=90d" class="periodo-btn <?php echo $periodo_rapido === '90d' ? 'active' : ''; ?>">90 dias</a>
                    <a href="?periodo=mes" class="periodo-btn <?php echo $periodo_rapido === 'mes' ? 'active' : ''; ?>">Este mês</a>
                    <a href="?periodo=ano" class="periodo-btn <?php echo $periodo_rapido === 'ano' ? 'active' : ''; ?>">Este ano</a>
                    <a href="relatorios_avancados.php" class="periodo-btn">Todos</a>
                </div>
            </div>

            <!-- Métricas -->
            <div class="metrics-row">
                <div class="metric-card">
                    <div class="metric-value" style="color: var(--primary);"><?php echo $total_filtrado; ?></div>
                    <div class="metric-label">Total Chamados</div>
                </div>
                <div class="metric-card">
                    <div class="metric-value" style="color: var(--warning);"><?php echo $contadores_status['aberto']; ?></div>
                    <div class="metric-label">Abertos</div>
                </div>
                <div class="metric-card">
                    <div class="metric-value" style="color: var(--success);"><?php echo $taxa_resolucao; ?>%</div>
                    <div class="metric-label">Taxa Resolução</div>
                </div>
                <div class="metric-card">
                    <div class="metric-value" style="color: var(--info);"><?php echo $tempo_medio; ?>h</div>
                    <div class="metric-label">Tempo Médio</div>
                </div>
                <div class="metric-card">
                    <div class="metric-value" style="color: <?php echo $pct_sla >= 80 ? 'var(--success)' : 'var(--danger)'; ?>;"><?php echo $pct_sla; ?>%</div>
                    <div class="metric-label">SLA Cumprido</div>
                </div>
                <div class="metric-card">
                    <div class="metric-value" style="color: var(--text-secondary);"><?php echo $tempo_min; ?>h / <?php echo $tempo_max; ?>h</div>
                    <div class="metric-label">Min / Máx Resolução</div>
                </div>
            </div>

            <!-- Gráficos -->
            <div class="charts-grid">
                <div class="chart-card">
                    <h4>📈 Chamados por Mês</h4>
                    <div class="chart-wrapper">
                        <canvas id="chartMensal"></canvas>
                    </div>
                </div>
                <div class="chart-card">
                    <h4>🎯 Distribuição por Status</h4>
                    <div class="chart-wrapper">
                        <canvas id="chartStatus"></canvas>
                    </div>
                </div>
                <div class="chart-card">
                    <h4>🏷️ Chamados por Categoria</h4>
                    <div class="chart-wrapper">
                        <canvas id="chartCategoria"></canvas>
                    </div>
                </div>
                <div class="chart-card">
                    <h4>📅 Chamados por Dia da Semana</h4>
                    <div class="chart-wrapper">
                        <canvas id="chartDiaSemana"></canvas>
                    </div>
                </div>
                <div class="chart-card">
                    <h4>⚡ Distribuição por Prioridade</h4>
                    <div class="chart-wrapper">
                        <canvas id="chartPrioridade"></canvas>
                    </div>
                </div>
                <div class="chart-card">
                    <h4>👷 Top Prestadores</h4>
                    <div class="chart-wrapper">
                        <canvas id="chartPrestador"></canvas>
                    </div>
                </div>
            </div>

            <!-- Tabela Detalhada -->
            <div class="table-card">
                <div class="table-header">
                    <h4>📋 Chamados Detalhados (<?php echo $total_filtrado; ?>)</h4>
                </div>
                <div style="overflow-x: auto;">
                    <table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Título</th>
                                <th>Categoria</th>
                                <th>Prioridade</th>
                                <th>Status</th>
                                <th>Prestador</th>
                                <th>Data</th>
                                <th>Setor</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($chamados_filtrados)): ?>
                                <tr><td colspan="8" style="text-align: center; padding: 20px; color: var(--text-secondary);">Nenhum chamado encontrado com os filtros selecionados.</td></tr>
                            <?php else: ?>
                                <?php foreach (array_slice($chamados_filtrados, 0, 100) as $c): ?>
                                    <tr>
                                        <td><strong><?php echo intval($c['id']); ?></strong></td>
                                        <td><?php echo htmlspecialchars(mb_substr($c['titulo'] ?? '', 0, 50)); ?></td>
                                        <td><?php echo htmlspecialchars($c['categoria'] ?? '-'); ?></td>
                                        <td><span class="badge-sm badge-<?php echo htmlspecialchars($c['priority'] ?? 'media'); ?>"><?php echo htmlspecialchars(obterPrioridadePT($c['priority'] ?? 'media')); ?></span></td>
                                        <td><span class="badge-sm badge-<?php echo htmlspecialchars($c['status'] ?? 'aberto'); ?>"><?php echo htmlspecialchars(obterStatusPT($c['status'] ?? 'aberto')); ?></span></td>
                                        <td><?php echo htmlspecialchars($c['prestador_nome'] ?? '-'); ?></td>
                                        <td><?php echo date('d/m/Y', strtotime($c['data_criacao'] ?? 'now')); ?></td>
                                        <td><?php echo htmlspecialchars($c['setor_solicitante'] ?? '-'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if ($total_filtrado > 100): ?>
                                    <tr><td colspan="8" style="text-align: center; color: var(--text-secondary); font-size: 12px;">Mostrando 100 de <?php echo $total_filtrado; ?> chamados. Exporte para ver todos.</td></tr>
                                <?php endif; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="js/theme-manager.js"></script>
    <script>
        var fontColor = getComputedStyle(document.documentElement).getPropertyValue('--text-secondary').trim() || '#6b7280';
        var gridColor = getComputedStyle(document.documentElement).getPropertyValue('--border').trim() || '#e5e7eb';

        Chart.defaults.color = fontColor;
        Chart.defaults.borderColor = gridColor;

        // Chamados por Mês
        new Chart(document.getElementById('chartMensal'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_values(array_map(function($k) {
                    $parts = explode('-', $k);
                    $meses = ['','Jan','Fev','Mar','Abr','Mai','Jun','Jul','Ago','Set','Out','Nov','Dez'];
                    return ($meses[intval($parts[1] ?? 0)] ?? '') . '/' . substr($parts[0] ?? '', 2);
                }, array_keys($por_mes)))); ?>,
                datasets: [{
                    label: 'Chamados',
                    data: <?php echo json_encode(array_values($por_mes)); ?>,
                    backgroundColor: '#6366f1',
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
            }
        });

        // Status (Donut)
        new Chart(document.getElementById('chartStatus'), {
            type: 'doughnut',
            data: {
                labels: ['Abertos', 'Em Andamento', 'Resolvidos', 'Fechados'],
                datasets: [{
                    data: [<?php echo $contadores_status['aberto']; ?>, <?php echo $contadores_status['em_andamento']; ?>, <?php echo $contadores_status['resolvido']; ?>, <?php echo $contadores_status['fechado']; ?>],
                    backgroundColor: ['#f59e0b', '#3b82f6', '#10b981', '#9ca3af'],
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { padding: 12, usePointStyle: true } } }
            }
        });

        // Categoria (Horizontal Bar)
        new Chart(document.getElementById('chartCategoria'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_keys(array_slice($contadores_categoria, 0, 8))); ?>,
                datasets: [{
                    label: 'Chamados',
                    data: <?php echo json_encode(array_values(array_slice($contadores_categoria, 0, 8))); ?>,
                    backgroundColor: ['#6366f1','#ec4899','#10b981','#f59e0b','#3b82f6','#8b5cf6','#ef4444','#14b8a6'],
                    borderRadius: 6
                }]
            },
            options: {
                indexAxis: 'y', responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { x: { beginAtZero: true, ticks: { stepSize: 1 } } }
            }
        });

        // Dia da Semana
        new Chart(document.getElementById('chartDiaSemana'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($dias_semana_nomes); ?>,
                datasets: [{
                    label: 'Chamados',
                    data: <?php echo json_encode(array_values($por_dia_semana)); ?>,
                    backgroundColor: '#ec4899',
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
            }
        });

        // Prioridade (Polar Area)
        new Chart(document.getElementById('chartPrioridade'), {
            type: 'polarArea',
            data: {
                labels: ['Crítica', 'Alta', 'Média', 'Baixa'],
                datasets: [{
                    data: [<?php echo $contadores_prioridade['critica']; ?>, <?php echo $contadores_prioridade['alta']; ?>, <?php echo $contadores_prioridade['media']; ?>, <?php echo $contadores_prioridade['baixa']; ?>],
                    backgroundColor: ['rgba(239,68,68,0.7)', 'rgba(245,158,11,0.7)', 'rgba(59,130,246,0.7)', 'rgba(16,185,129,0.7)']
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { padding: 12, usePointStyle: true } } }
            }
        });

        // Top Prestadores
        new Chart(document.getElementById('chartPrestador'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_keys(array_slice($por_prestador, 0, 8))); ?>,
                datasets: [{
                    label: 'Chamados',
                    data: <?php echo json_encode(array_values(array_slice($por_prestador, 0, 8))); ?>,
                    backgroundColor: '#8b5cf6',
                    borderRadius: 6
                }]
            },
            options: {
                indexAxis: 'y', responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { x: { beginAtZero: true, ticks: { stepSize: 1 } } }
            }
        });
    </script>
</body>
</html>
