<?php
require_once 'includes/auth_local.php';

// Página pública - NÃO requer login
$todos_chamados = obter_chamados();

// Métricas gerais
$contadores = ['aberto' => 0, 'em_andamento' => 0, 'resolvido' => 0, 'fechado' => 0];
$por_categoria = [];
$resolvidos_recentes = [];
$tempos_resolucao = [];

foreach ($todos_chamados as $c) {
    $status = $c['status'] ?? 'aberto';
    if (isset($contadores[$status])) {
        $contadores[$status]++;
    }

    $cat = $c['categoria'] ?? 'Outro';
    if (!isset($por_categoria[$cat])) {
        $por_categoria[$cat] = ['aberto' => 0, 'em_andamento' => 0, 'resolvido' => 0, 'fechado' => 0];
    }
    if (isset($por_categoria[$cat][$status])) {
        $por_categoria[$cat][$status]++;
    }

    if (in_array($status, ['resolvido', 'fechado'], true)) {
        $resolvidos_recentes[] = $c;

        $criacao = strtotime($c['data_criacao'] ?? 'now');
        $resolucao = strtotime($c['data_resolucao'] ?? $c['data_atualizacao'] ?? 'now');
        if ($criacao && $resolucao && $resolucao > $criacao) {
            $tempos_resolucao[] = ($resolucao - $criacao) / 3600;
        }
    }
}

usort($resolvidos_recentes, function ($a, $b) {
    return strtotime($b['data_criacao'] ?? '0') - strtotime($a['data_criacao'] ?? '0');
});
$resolvidos_recentes = array_slice($resolvidos_recentes, 0, 10);

$total = array_sum($contadores);
$tempo_medio = count($tempos_resolucao) > 0 ? array_sum($tempos_resolucao) / count($tempos_resolucao) : 0;
$taxa_resolucao = $total > 0 ? round(($contadores['resolvido'] + $contadores['fechado']) / $total * 100, 1) : 0;

// Chamados abertos recentes (para mostrar demanda ativa) - sem dados sensíveis
$abertos_recentes = array_filter($todos_chamados, function ($c) {
    return in_array($c['status'] ?? '', ['aberto', 'em_andamento'], true);
});
usort($abertos_recentes, function ($a, $b) {
    return strtotime($b['data_criacao'] ?? '0') - strtotime($a['data_criacao'] ?? '0');
});
$abertos_recentes = array_slice($abertos_recentes, 0, 8);

function status_label_publico($status) {
    $map = [
        'aberto' => '🟡 Aberto',
        'em_andamento' => '🔵 Em Andamento',
        'resolvido' => '🟢 Resolvido',
        'fechado' => '⚫ Fechado',
    ];
    return $map[$status] ?? $status;
}

function status_class_publico($status) {
    $map = [
        'aberto' => 'status-aberto',
        'em_andamento' => 'status-andamento',
        'resolvido' => 'status-resolvido',
        'fechado' => 'status-fechado',
    ];
    return $map[$status] ?? '';
}

function prioridade_label_publico($prioridade) {
    $map = [
        'critica' => '🔴 Crítica',
        'alta' => '🟠 Alta',
        'media' => '🟡 Média',
        'baixa' => '🟢 Baixa',
    ];
    return $map[$prioridade] ?? $prioridade;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#6366f1">
    <title>Painel de Serviços - Nova⚡Fase</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app-mobile.css">
    <style>
        .public-dashboard {
            max-width: 1200px;
            margin: 0 auto;
            padding: 24px 16px 48px;
        }

        .public-header {
            text-align: center;
            margin-bottom: 32px;
        }

        .public-header h1 {
            font-size: 28px;
            font-weight: 800;
            margin-bottom: 8px;
        }

        .public-header p {
            color: var(--text-secondary);
            font-size: 15px;
        }

        .public-header .update-time {
            font-size: 12px;
            color: var(--text-light);
            margin-top: 6px;
        }

        .metrics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 16px;
            margin-bottom: 32px;
        }

        .metric-card {
            background: var(--bg-primary);
            border: 1px solid var(--border);
            border-radius: var(--radius-xl);
            padding: 20px;
            text-align: center;
            box-shadow: var(--shadow-sm);
            transition: var(--transition);
        }

        .metric-card:hover {
            box-shadow: var(--shadow-md);
            transform: translateY(-2px);
        }

        .metric-icon {
            font-size: 28px;
            margin-bottom: 8px;
        }

        .metric-value {
            font-size: 32px;
            font-weight: 800;
            color: var(--primary);
            line-height: 1.2;
        }

        .metric-label {
            font-size: 13px;
            color: var(--text-secondary);
            margin-top: 4px;
        }

        .metric-card.success .metric-value { color: var(--success); }
        .metric-card.warning .metric-value { color: var(--warning); }
        .metric-card.danger .metric-value { color: var(--danger); }
        .metric-card.info .metric-value { color: var(--info); }

        .dashboard-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-bottom: 32px;
        }

        .dashboard-card {
            background: var(--bg-primary);
            border: 1px solid var(--border);
            border-radius: var(--radius-xl);
            padding: 24px;
            box-shadow: var(--shadow-sm);
        }

        .dashboard-card h3 {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .category-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid var(--bg-tertiary);
        }

        .category-row:last-child {
            border-bottom: none;
        }

        .category-name {
            font-weight: 600;
            font-size: 14px;
        }

        .category-badges {
            display: flex;
            gap: 6px;
        }

        .cat-badge {
            font-size: 11px;
            padding: 3px 8px;
            border-radius: 20px;
            font-weight: 600;
        }

        .cat-badge.aberto { background: #fef3c7; color: #92400e; }
        .cat-badge.andamento { background: #dbeafe; color: #1e40af; }
        .cat-badge.resolvido { background: #d1fae5; color: #065f46; }

        .ticket-list-public {
            list-style: none;
            padding: 0;
        }

        .ticket-list-public li {
            padding: 12px 0;
            border-bottom: 1px solid var(--bg-tertiary);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .ticket-list-public li:last-child {
            border-bottom: none;
        }

        .ticket-info {
            flex: 1;
            min-width: 0;
        }

        .ticket-title {
            font-weight: 600;
            font-size: 14px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .ticket-meta {
            font-size: 12px;
            color: var(--text-secondary);
            margin-top: 2px;
        }

        .status-badge {
            font-size: 11px;
            padding: 4px 10px;
            border-radius: 20px;
            font-weight: 600;
            white-space: nowrap;
        }

        .status-aberto { background: #fef3c7; color: #92400e; }
        .status-andamento { background: #dbeafe; color: #1e40af; }
        .status-resolvido { background: #d1fae5; color: #065f46; }
        .status-fechado { background: #f3f4f6; color: #6b7280; }

        .progress-bar-container {
            margin-top: 20px;
        }

        .progress-label {
            display: flex;
            justify-content: space-between;
            font-size: 13px;
            margin-bottom: 6px;
        }

        .progress-bar {
            height: 12px;
            background: var(--bg-tertiary);
            border-radius: 6px;
            overflow: hidden;
            display: flex;
        }

        .progress-segment {
            height: 100%;
            transition: width 0.5s ease;
        }

        .progress-segment.resolvido { background: var(--success); }
        .progress-segment.andamento { background: var(--info); }
        .progress-segment.aberto { background: var(--warning); }
        .progress-segment.fechado { background: #9ca3af; }

        .public-footer {
            text-align: center;
            margin-top: 32px;
            padding-top: 24px;
            border-top: 1px solid var(--border);
        }

        .public-footer a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
            margin: 0 12px;
        }

        .public-footer a:hover {
            text-decoration: underline;
        }

        .chart-container {
            position: relative;
            height: 220px;
            margin-top: 12px;
        }

        @media (max-width: 768px) {
            .dashboard-grid {
                grid-template-columns: 1fr;
            }

            .metrics-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <header class="header" role="banner">
            <div class="header-content">
                <h1>
                    <div class="header-logo">
                        <div class="header-logo-bg"><span class="header-logo-nf">NF</span></div>
                        <div class="header-logo-bolt">⚡</div>
                        <div class="header-logo-line"></div>
                    </div>
                    <span class="title-nova">Nova</span><span class="title-fase">Fase</span>
                </h1>
                <nav class="user-info">
                    <a href="consulta_protocolo_publico.php" style="color: white; text-decoration: none; font-weight: 600; padding: 0.5rem 1rem; background: rgba(255,255,255,0.1); border-radius: var(--radius-md); border: 1px solid rgba(255,255,255,0.2);">
                        🔍 Consultar Protocolo
                    </a>
                    <a href="login_local.php" style="color: white; text-decoration: none; font-weight: 600; padding: 0.5rem 1rem; background: rgba(255,255,255,0.15); border-radius: var(--radius-md); border: 1px solid rgba(255,255,255,0.2);">
                        🔐 Área Interna
                    </a>
                </nav>
            </div>
        </header>

        <main class="public-dashboard" id="main-content">
            <div class="public-header">
                <h1>📊 Painel de Serviços em Tempo Real</h1>
                <p>Acompanhe o status dos serviços de manutenção e solicitações da Nova⚡Fase</p>
                <div class="update-time">🕐 Atualizado em: <?php echo date('d/m/Y H:i:s'); ?> &nbsp;|&nbsp; <a href="" style="color: var(--primary);">↻ Atualizar</a></div>
            </div>

            <!-- Métricas Principais -->
            <div class="metrics-grid">
                <div class="metric-card">
                    <div class="metric-icon">📋</div>
                    <div class="metric-value"><?php echo $total; ?></div>
                    <div class="metric-label">Total de Chamados</div>
                </div>
                <div class="metric-card warning">
                    <div class="metric-icon">🟡</div>
                    <div class="metric-value"><?php echo $contadores['aberto']; ?></div>
                    <div class="metric-label">Abertos</div>
                </div>
                <div class="metric-card info">
                    <div class="metric-icon">🔧</div>
                    <div class="metric-value"><?php echo $contadores['em_andamento']; ?></div>
                    <div class="metric-label">Em Andamento</div>
                </div>
                <div class="metric-card success">
                    <div class="metric-icon">✅</div>
                    <div class="metric-value"><?php echo $contadores['resolvido'] + $contadores['fechado']; ?></div>
                    <div class="metric-label">Resolvidos</div>
                </div>
                <div class="metric-card">
                    <div class="metric-icon">⏱️</div>
                    <div class="metric-value"><?php echo $tempo_medio > 0 ? number_format($tempo_medio, 1) . 'h' : '-'; ?></div>
                    <div class="metric-label">Tempo Médio Resolução</div>
                </div>
                <div class="metric-card success">
                    <div class="metric-icon">📈</div>
                    <div class="metric-value"><?php echo $taxa_resolucao; ?>%</div>
                    <div class="metric-label">Taxa de Resolução</div>
                </div>
            </div>

            <!-- Barra de Progresso Geral -->
            <div class="dashboard-card" style="margin-bottom: 24px;">
                <h3>📊 Progresso Geral dos Serviços</h3>
                <div class="progress-bar-container">
                    <div class="progress-label">
                        <span>Abertos: <?php echo $contadores['aberto']; ?></span>
                        <span>Em Andamento: <?php echo $contadores['em_andamento']; ?></span>
                        <span>Resolvidos: <?php echo $contadores['resolvido']; ?></span>
                        <span>Fechados: <?php echo $contadores['fechado']; ?></span>
                    </div>
                    <?php
                    $pct_aberto = $total > 0 ? ($contadores['aberto'] / $total * 100) : 0;
                    $pct_andamento = $total > 0 ? ($contadores['em_andamento'] / $total * 100) : 0;
                    $pct_resolvido = $total > 0 ? ($contadores['resolvido'] / $total * 100) : 0;
                    $pct_fechado = $total > 0 ? ($contadores['fechado'] / $total * 100) : 0;
                    ?>
                    <div class="progress-bar">
                        <div class="progress-segment resolvido" style="width: <?php echo $pct_resolvido; ?>%;" title="Resolvido"></div>
                        <div class="progress-segment andamento" style="width: <?php echo $pct_andamento; ?>%;" title="Em Andamento"></div>
                        <div class="progress-segment aberto" style="width: <?php echo $pct_aberto; ?>%;" title="Aberto"></div>
                        <div class="progress-segment fechado" style="width: <?php echo $pct_fechado; ?>%;" title="Fechado"></div>
                    </div>
                </div>
            </div>

            <div class="dashboard-grid">
                <!-- Status por Categoria -->
                <div class="dashboard-card">
                    <h3>🏷️ Serviços por Categoria</h3>
                    <?php if (empty($por_categoria)): ?>
                        <p style="color: var(--text-secondary);">Nenhum chamado registrado ainda.</p>
                    <?php else: ?>
                        <?php foreach ($por_categoria as $cat => $counts): ?>
                            <div class="category-row">
                                <span class="category-name"><?php echo htmlspecialchars($cat); ?></span>
                                <div class="category-badges">
                                    <?php if ($counts['aberto'] > 0): ?>
                                        <span class="cat-badge aberto"><?php echo $counts['aberto']; ?> aberto(s)</span>
                                    <?php endif; ?>
                                    <?php if ($counts['em_andamento'] > 0): ?>
                                        <span class="cat-badge andamento"><?php echo $counts['em_andamento']; ?> andamento</span>
                                    <?php endif; ?>
                                    <?php if ($counts['resolvido'] + $counts['fechado'] > 0): ?>
                                        <span class="cat-badge resolvido"><?php echo $counts['resolvido'] + $counts['fechado']; ?> resolvido(s)</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Demandas Ativas -->
                <div class="dashboard-card">
                    <h3>🔧 Demandas Ativas</h3>
                    <?php if (empty($abertos_recentes)): ?>
                        <p style="color: var(--text-secondary);">Nenhuma demanda ativa no momento. ✅</p>
                    <?php else: ?>
                        <ul class="ticket-list-public">
                            <?php foreach ($abertos_recentes as $c): ?>
                                <li>
                                    <div class="ticket-info">
                                        <div class="ticket-title">#<?php echo intval($c['id']); ?> - <?php echo htmlspecialchars($c['categoria'] ?? 'Geral'); ?></div>
                                        <div class="ticket-meta">
                                            <?php echo prioridade_label_publico($c['priority'] ?? 'media'); ?>
                                            &bull; <?php echo date('d/m/Y', strtotime($c['data_criacao'] ?? 'now')); ?>
                                        </div>
                                    </div>
                                    <span class="status-badge <?php echo status_class_publico($c['status']); ?>">
                                        <?php echo status_label_publico($c['status']); ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <!-- Últimos Resolvidos -->
                <div class="dashboard-card">
                    <h3>✅ Últimos Serviços Concluídos</h3>
                    <?php if (empty($resolvidos_recentes)): ?>
                        <p style="color: var(--text-secondary);">Nenhum chamado resolvido ainda.</p>
                    <?php else: ?>
                        <ul class="ticket-list-public">
                            <?php foreach (array_slice($resolvidos_recentes, 0, 6) as $c): ?>
                                <li>
                                    <div class="ticket-info">
                                        <div class="ticket-title">#<?php echo intval($c['id']); ?> - <?php echo htmlspecialchars($c['categoria'] ?? 'Geral'); ?></div>
                                        <div class="ticket-meta">
                                            <?php echo date('d/m/Y', strtotime($c['data_criacao'] ?? 'now')); ?>
                                        </div>
                                    </div>
                                    <span class="status-badge status-resolvido">✅ Concluído</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <!-- Gráfico de Status (Chart.js) -->
                <div class="dashboard-card">
                    <h3>📉 Distribuição de Status</h3>
                    <div class="chart-container">
                        <canvas id="statusChart"></canvas>
                    </div>
                </div>
            </div>

            <div class="public-footer">
                <p style="color: var(--text-secondary); font-size: 14px; margin-bottom: 12px;">
                    Sistema de Solicitação de Serviços Nova⚡Fase
                </p>
                <a href="consulta_protocolo_publico.php">🔍 Consultar Protocolo</a>
                <a href="iluminacao_publica.php">💡 Solicitar Iluminação Pública</a>
                <a href="login_local.php">🔐 Área Interna</a>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="js/theme-manager.js"></script>
    <script>
        const ctx = document.getElementById('statusChart');
        if (ctx) {
            new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: ['Abertos', 'Em Andamento', 'Resolvidos', 'Fechados'],
                    datasets: [{
                        data: [<?php echo $contadores['aberto']; ?>, <?php echo $contadores['em_andamento']; ?>, <?php echo $contadores['resolvido']; ?>, <?php echo $contadores['fechado']; ?>],
                        backgroundColor: ['#f59e0b', '#3b82f6', '#10b981', '#9ca3af'],
                        borderWidth: 2,
                        borderColor: '#ffffff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { padding: 16, usePointStyle: true }
                        }
                    }
                }
            });
        }

        // Auto-refresh a cada 60 segundos
        setTimeout(function () { location.reload(); }, 60000);
    </script>
</body>
</html>
