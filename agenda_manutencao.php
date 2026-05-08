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

define('DATA_AGENDA', DATA_DIR . '/agenda_manutencao.json');

function carregar_agenda() {
    return carregar_json(DATA_AGENDA, []);
}

function salvar_agenda($eventos) {
    salvar_json(DATA_AGENDA, $eventos);
}

$sucesso = '';
$erro = '';

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_post = $_POST['csrf_token'] ?? '';
    if (!is_string($csrf_post) || !hash_equals($csrf_token, $csrf_post)) {
        http_response_code(403);
        exit('Requisição inválida.');
    }

    $acao = sanitizar($_POST['acao'] ?? '');

    if ($acao === 'criar_evento') {
        $titulo = sanitizar($_POST['titulo'] ?? '');
        $descricao = sanitizar($_POST['descricao'] ?? '');
        $data_evento = sanitizar($_POST['data_evento'] ?? '');
        $hora_inicio = sanitizar($_POST['hora_inicio'] ?? '08:00');
        $hora_fim = sanitizar($_POST['hora_fim'] ?? '17:00');
        $tipo = sanitizar($_POST['tipo'] ?? 'preventiva');
        $recorrencia = sanitizar($_POST['recorrencia'] ?? 'nenhuma');
        $equipamento_nome = sanitizar($_POST['equipamento_nome'] ?? '');
        $responsavel = sanitizar($_POST['responsavel'] ?? '');
        $prioridade = sanitizar($_POST['prioridade'] ?? 'media');
        $notas = sanitizar($_POST['notas'] ?? '');

        if (empty($titulo) || empty($data_evento)) {
            $erro = 'Título e data são obrigatórios.';
        } else {
            $eventos = carregar_agenda();
            $novo_id = 1;
            foreach ($eventos as $ev) {
                if (intval($ev['id'] ?? 0) >= $novo_id) {
                    $novo_id = intval($ev['id']) + 1;
                }
            }

            $eventos[] = [
                'id' => $novo_id,
                'titulo' => $titulo,
                'descricao' => $descricao,
                'data_evento' => $data_evento,
                'hora_inicio' => $hora_inicio,
                'hora_fim' => $hora_fim,
                'tipo' => $tipo,
                'recorrencia' => $recorrencia,
                'equipamento_nome' => $equipamento_nome,
                'responsavel' => $responsavel,
                'prioridade' => $prioridade,
                'notas' => $notas,
                'status' => 'agendado',
                'criado_por' => $_SESSION['usuario_nome'] ?? '',
                'data_criacao' => date('Y-m-d H:i:s'),
            ];

            salvar_agenda($eventos);
            $sucesso = 'Manutenção agendada com sucesso!';
        }
    }

    if ($acao === 'concluir_evento') {
        $evento_id = intval($_POST['evento_id'] ?? 0);
        $eventos = carregar_agenda();
        foreach ($eventos as &$ev) {
            if (intval($ev['id']) === $evento_id) {
                $ev['status'] = 'concluido';
                $ev['data_conclusao'] = date('Y-m-d H:i:s');
                break;
            }
        }
        unset($ev);
        salvar_agenda($eventos);
        $sucesso = 'Manutenção marcada como concluída!';
    }

    if ($acao === 'cancelar_evento') {
        $evento_id = intval($_POST['evento_id'] ?? 0);
        $eventos = carregar_agenda();
        foreach ($eventos as &$ev) {
            if (intval($ev['id']) === $evento_id) {
                $ev['status'] = 'cancelado';
                break;
            }
        }
        unset($ev);
        salvar_agenda($eventos);
        $sucesso = 'Manutenção cancelada.';
    }

    if ($acao === 'excluir_evento') {
        $evento_id = intval($_POST['evento_id'] ?? 0);
        $eventos = carregar_agenda();
        $eventos = array_values(array_filter($eventos, function ($ev) use ($evento_id) {
            return intval($ev['id'] ?? 0) !== $evento_id;
        }));
        salvar_agenda($eventos);
        $sucesso = 'Evento excluído.';
    }
}

// Carregar dados
$eventos = carregar_agenda();
$equipamentos = obter_equipamentos();
$prestadores = carregar_json(DATA_DIR . '/prestadores.json', []);

// Mês visualizado
$mes_atual = intval($_GET['mes'] ?? date('n'));
$ano_atual = intval($_GET['ano'] ?? date('Y'));

if ($mes_atual < 1) { $mes_atual = 12; $ano_atual--; }
if ($mes_atual > 12) { $mes_atual = 1; $ano_atual++; }

$primeiro_dia = mktime(0, 0, 0, $mes_atual, 1, $ano_atual);
$dias_no_mes = intval(date('t', $primeiro_dia));
$dia_semana_inicio = intval(date('w', $primeiro_dia)); // 0=Dom
$nome_mes = [
    1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
    5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
    9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro'
][$mes_atual];

// Eventos do mês
$eventos_mes = [];
foreach ($eventos as $ev) {
    $ev_data = $ev['data_evento'] ?? '';
    if (substr($ev_data, 0, 7) === sprintf('%04d-%02d', $ano_atual, $mes_atual)) {
        $dia = intval(substr($ev_data, 8, 2));
        $eventos_mes[$dia][] = $ev;
    }
}

// Próximos eventos (próximos 30 dias)
$hoje = date('Y-m-d');
$proximos = [];
foreach ($eventos as $ev) {
    if (($ev['status'] ?? '') === 'agendado' && ($ev['data_evento'] ?? '') >= $hoje) {
        $proximos[] = $ev;
    }
}
usort($proximos, function ($a, $b) {
    return strcmp($a['data_evento'], $b['data_evento']);
});
$proximos = array_slice($proximos, 0, 10);

// Estatísticas
$stats = ['agendado' => 0, 'concluido' => 0, 'cancelado' => 0, 'atrasado' => 0];
foreach ($eventos as $ev) {
    $st = $ev['status'] ?? 'agendado';
    if ($st === 'agendado' && ($ev['data_evento'] ?? '') < $hoje) {
        $stats['atrasado']++;
    } elseif (isset($stats[$st])) {
        $stats[$st]++;
    }
}

$mes_anterior = $mes_atual - 1;
$ano_anterior = $ano_atual;
if ($mes_anterior < 1) { $mes_anterior = 12; $ano_anterior--; }

$mes_proximo = $mes_atual + 1;
$ano_proximo = $ano_atual;
if ($mes_proximo > 12) { $mes_proximo = 1; $ano_proximo++; }

function tipo_label($tipo) {
    $map = ['preventiva' => '🔧 Preventiva', 'corretiva' => '🔴 Corretiva', 'inspecao' => '🔍 Inspeção', 'calibracao' => '📐 Calibração', 'limpeza' => '🧹 Limpeza'];
    return $map[$tipo] ?? $tipo;
}

function tipo_class($tipo) {
    $map = ['preventiva' => 'tipo-preventiva', 'corretiva' => 'tipo-corretiva', 'inspecao' => 'tipo-inspecao', 'calibracao' => 'tipo-calibracao', 'limpeza' => 'tipo-limpeza'];
    return $map[$tipo] ?? '';
}

function prioridade_cor($p) {
    $map = ['critica' => '#ef4444', 'alta' => '#f59e0b', 'media' => '#3b82f6', 'baixa' => '#10b981'];
    return $map[$p] ?? '#6b7280';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#6366f1">
    <title>Agenda de Manutenções - Nova⚡Fase</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app-mobile.css">
    <style>
        .agenda-page {
            max-width: 1400px;
            margin: 0 auto;
            padding: 24px 16px 48px;
        }

        .agenda-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 12px;
        }

        .agenda-header h2 {
            font-size: 22px;
            font-weight: 700;
        }

        .agenda-actions {
            display: flex;
            gap: 10px;
        }

        .btn-agendar {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: var(--radius-md);
            font-weight: 600;
            cursor: pointer;
            font-size: 14px;
        }

        .btn-voltar {
            background: var(--bg-tertiary);
            color: var(--text-primary);
            border: 1px solid var(--border);
            padding: 10px 20px;
            border-radius: var(--radius-md);
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            font-size: 14px;
        }

        .stats-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 12px;
            margin-bottom: 24px;
        }

        .stat-card {
            background: var(--bg-primary);
            border: 1px solid var(--border);
            border-radius: var(--radius-lg);
            padding: 16px;
            text-align: center;
        }

        .stat-value {
            font-size: 28px;
            font-weight: 800;
        }

        .stat-label {
            font-size: 12px;
            color: var(--text-secondary);
        }

        .stat-card.agendado .stat-value { color: var(--info); }
        .stat-card.concluido .stat-value { color: var(--success); }
        .stat-card.atrasado .stat-value { color: var(--danger); }
        .stat-card.cancelado .stat-value { color: var(--text-light); }

        .agenda-grid {
            display: grid;
            grid-template-columns: 1fr 340px;
            gap: 24px;
        }

        /* Calendário */
        .calendar-card {
            background: var(--bg-primary);
            border: 1px solid var(--border);
            border-radius: var(--radius-xl);
            padding: 24px;
            box-shadow: var(--shadow-sm);
        }

        .calendar-nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .calendar-nav h3 {
            font-size: 18px;
            font-weight: 700;
        }

        .calendar-nav button {
            background: var(--bg-tertiary);
            border: 1px solid var(--border);
            border-radius: var(--radius-sm);
            padding: 8px 14px;
            cursor: pointer;
            font-weight: 600;
            color: var(--text-primary);
        }

        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 2px;
        }

        .calendar-day-header {
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            color: var(--text-secondary);
            padding: 8px 0;
        }

        .calendar-day {
            min-height: 80px;
            background: var(--bg-secondary);
            border-radius: var(--radius-sm);
            padding: 6px;
            position: relative;
            cursor: default;
        }

        .calendar-day.empty {
            background: transparent;
        }

        .calendar-day.today {
            border: 2px solid var(--primary);
            background: rgba(99, 102, 241, 0.05);
        }

        .calendar-day .day-number {
            font-size: 13px;
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 4px;
        }

        .calendar-event {
            font-size: 10px;
            padding: 2px 5px;
            border-radius: 4px;
            margin-bottom: 2px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: white;
            font-weight: 600;
            cursor: pointer;
        }

        .tipo-preventiva { background: #3b82f6; }
        .tipo-corretiva { background: #ef4444; }
        .tipo-inspecao { background: #8b5cf6; }
        .tipo-calibracao { background: #f59e0b; }
        .tipo-limpeza { background: #10b981; }

        .calendar-event.concluido {
            opacity: 0.5;
            text-decoration: line-through;
        }

        .calendar-event.cancelado {
            opacity: 0.3;
            text-decoration: line-through;
        }

        /* Painel Lateral */
        .sidebar-agenda {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .sidebar-card {
            background: var(--bg-primary);
            border: 1px solid var(--border);
            border-radius: var(--radius-xl);
            padding: 20px;
            box-shadow: var(--shadow-sm);
        }

        .sidebar-card h4 {
            font-size: 15px;
            font-weight: 700;
            margin-bottom: 12px;
        }

        .upcoming-list {
            list-style: none;
            padding: 0;
        }

        .upcoming-item {
            padding: 10px 0;
            border-bottom: 1px solid var(--bg-tertiary);
            display: flex;
            gap: 10px;
            align-items: flex-start;
        }

        .upcoming-item:last-child {
            border-bottom: none;
        }

        .upcoming-date {
            min-width: 50px;
            text-align: center;
            padding: 6px;
            border-radius: var(--radius-sm);
            background: var(--bg-tertiary);
        }

        .upcoming-date .day {
            font-size: 18px;
            font-weight: 800;
            line-height: 1;
        }

        .upcoming-date .month {
            font-size: 10px;
            color: var(--text-secondary);
            text-transform: uppercase;
        }

        .upcoming-info {
            flex: 1;
        }

        .upcoming-title {
            font-weight: 600;
            font-size: 13px;
        }

        .upcoming-meta {
            font-size: 11px;
            color: var(--text-secondary);
        }

        .upcoming-actions {
            display: flex;
            gap: 4px;
        }

        .btn-mini {
            font-size: 11px;
            padding: 4px 8px;
            border-radius: 4px;
            border: 1px solid var(--border);
            background: var(--bg-primary);
            cursor: pointer;
            color: var(--text-primary);
        }

        .btn-mini.success { background: var(--success); color: white; border-color: var(--success); }
        .btn-mini.danger { background: var(--danger); color: white; border-color: var(--danger); }

        /* Modal de Agendamento */
        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.6);
            z-index: 1200;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }

        .modal-overlay.active {
            display: flex;
        }

        .modal-card {
            width: min(640px, 100%);
            max-height: 90vh;
            overflow-y: auto;
            background: var(--bg-primary);
            border-radius: var(--radius-xl);
            padding: 24px;
            box-shadow: var(--shadow-2xl);
        }

        [data-theme="dark"] .modal-card {
            background: #111827;
            border: 1px solid rgba(148, 163, 184, 0.2);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .modal-header h3 {
            font-size: 18px;
            font-weight: 700;
        }

        .modal-close {
            border: none;
            background: transparent;
            font-size: 24px;
            cursor: pointer;
            color: var(--text-secondary);
        }

        .form-grid {
            display: grid;
            gap: 14px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            font-size: 13px;
            margin-bottom: 6px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid var(--border);
            border-radius: var(--radius-md);
            background: var(--bg-primary);
            color: var(--text-primary);
            font-size: 14px;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 70px;
        }

        .btn-submit {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: var(--radius-md);
            font-weight: 600;
            cursor: pointer;
            font-size: 14px;
            width: 100%;
            margin-top: 8px;
        }

        .sucesso {
            background: #d1fae5;
            color: #065f46;
            padding: 12px 16px;
            border-radius: var(--radius-md);
            margin-bottom: 16px;
            font-weight: 600;
        }

        .erro {
            background: #fee2e2;
            color: #991b1b;
            padding: 12px 16px;
            border-radius: var(--radius-md);
            margin-bottom: 16px;
            font-weight: 600;
        }

        @media (max-width: 900px) {
            .agenda-grid {
                grid-template-columns: 1fr;
            }

            .calendar-day {
                min-height: 60px;
            }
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
                    <button class="theme-toggle" onclick="event.preventDefault(); window.themeManager && window.themeManager.toggle();" aria-label="Alternar tema">
                        <span class="theme-toggle-icon">🌙</span>
                    </button>
                    <a href="logout_local.php" class="btn-logout">Sair</a>
                </nav>
            </div>
        </header>

        <main class="agenda-page" id="main-content">
            <?php if ($sucesso): ?>
                <div class="sucesso">✅ <?php echo htmlspecialchars($sucesso); ?></div>
            <?php endif; ?>
            <?php if ($erro): ?>
                <div class="erro">❌ <?php echo htmlspecialchars($erro); ?></div>
            <?php endif; ?>

            <div class="agenda-header">
                <h2>📅 Agenda de Manutenções Preventivas</h2>
                <div class="agenda-actions">
                    <button class="btn-agendar" onclick="document.getElementById('modalAgendar').classList.add('active');">+ Nova Manutenção</button>
                    <a href="index.php" class="btn-voltar">← Voltar</a>
                </div>
            </div>

            <div class="stats-row">
                <div class="stat-card agendado">
                    <div class="stat-value"><?php echo $stats['agendado']; ?></div>
                    <div class="stat-label">Agendadas</div>
                </div>
                <div class="stat-card concluido">
                    <div class="stat-value"><?php echo $stats['concluido']; ?></div>
                    <div class="stat-label">Concluídas</div>
                </div>
                <div class="stat-card atrasado">
                    <div class="stat-value"><?php echo $stats['atrasado']; ?></div>
                    <div class="stat-label">Atrasadas</div>
                </div>
                <div class="stat-card cancelado">
                    <div class="stat-value"><?php echo $stats['cancelado']; ?></div>
                    <div class="stat-label">Canceladas</div>
                </div>
            </div>

            <div class="agenda-grid">
                <!-- Calendário -->
                <div class="calendar-card">
                    <div class="calendar-nav">
                        <a href="?mes=<?php echo $mes_anterior; ?>&ano=<?php echo $ano_anterior; ?>"><button type="button">◀ Anterior</button></a>
                        <h3><?php echo $nome_mes . ' ' . $ano_atual; ?></h3>
                        <a href="?mes=<?php echo $mes_proximo; ?>&ano=<?php echo $ano_proximo; ?>"><button type="button">Próximo ▶</button></a>
                    </div>

                    <div class="calendar-grid">
                        <?php foreach (['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'] as $ds): ?>
                            <div class="calendar-day-header"><?php echo $ds; ?></div>
                        <?php endforeach; ?>

                        <?php for ($i = 0; $i < $dia_semana_inicio; $i++): ?>
                            <div class="calendar-day empty"></div>
                        <?php endfor; ?>

                        <?php for ($dia = 1; $dia <= $dias_no_mes; $dia++): ?>
                            <?php
                            $is_today = ($dia === intval(date('j')) && $mes_atual === intval(date('n')) && $ano_atual === intval(date('Y')));
                            $eventos_dia = $eventos_mes[$dia] ?? [];
                            ?>
                            <div class="calendar-day <?php echo $is_today ? 'today' : ''; ?>">
                                <div class="day-number"><?php echo $dia; ?></div>
                                <?php foreach (array_slice($eventos_dia, 0, 3) as $ev): ?>
                                    <div class="calendar-event <?php echo tipo_class($ev['tipo'] ?? 'preventiva'); ?> <?php echo htmlspecialchars($ev['status'] ?? 'agendado'); ?>"
                                         title="<?php echo htmlspecialchars($ev['titulo'] . ' (' . ($ev['hora_inicio'] ?? '') . ')'); ?>">
                                        <?php echo htmlspecialchars($ev['titulo']); ?>
                                    </div>
                                <?php endforeach; ?>
                                <?php if (count($eventos_dia) > 3): ?>
                                    <div style="font-size: 10px; color: var(--text-secondary);">+<?php echo count($eventos_dia) - 3; ?> mais</div>
                                <?php endif; ?>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>

                <!-- Sidebar -->
                <div class="sidebar-agenda">
                    <div class="sidebar-card">
                        <h4>📋 Próximas Manutenções</h4>
                        <?php if (empty($proximos)): ?>
                            <p style="color: var(--text-secondary); font-size: 13px;">Nenhuma manutenção agendada.</p>
                        <?php else: ?>
                            <ul class="upcoming-list">
                                <?php foreach ($proximos as $ev): ?>
                                    <?php
                                    $meses_curtos = [1 => 'Jan', 2 => 'Fev', 3 => 'Mar', 4 => 'Abr', 5 => 'Mai', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago', 9 => 'Set', 10 => 'Out', 11 => 'Nov', 12 => 'Dez'];
                                    $ev_date = strtotime($ev['data_evento']);
                                    ?>
                                    <li class="upcoming-item">
                                        <div class="upcoming-date">
                                            <div class="day"><?php echo date('d', $ev_date); ?></div>
                                            <div class="month"><?php echo $meses_curtos[intval(date('n', $ev_date))] ?? ''; ?></div>
                                        </div>
                                        <div class="upcoming-info">
                                            <div class="upcoming-title"><?php echo htmlspecialchars($ev['titulo']); ?></div>
                                            <div class="upcoming-meta">
                                                <?php echo tipo_label($ev['tipo'] ?? 'preventiva'); ?>
                                                <?php if (!empty($ev['responsavel'])): ?>
                                                    &bull; <?php echo htmlspecialchars($ev['responsavel']); ?>
                                                <?php endif; ?>
                                                <br><?php echo htmlspecialchars(($ev['hora_inicio'] ?? '08:00') . ' - ' . ($ev['hora_fim'] ?? '17:00')); ?>
                                            </div>
                                            <div class="upcoming-actions" style="margin-top: 6px;">
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                                    <input type="hidden" name="acao" value="concluir_evento">
                                                    <input type="hidden" name="evento_id" value="<?php echo intval($ev['id']); ?>">
                                                    <button type="submit" class="btn-mini success" title="Marcar como concluída">✓</button>
                                                </form>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                                    <input type="hidden" name="acao" value="cancelar_evento">
                                                    <input type="hidden" name="evento_id" value="<?php echo intval($ev['id']); ?>">
                                                    <button type="submit" class="btn-mini danger" title="Cancelar">✕</button>
                                                </form>
                                            </div>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>

                    <div class="sidebar-card">
                        <h4>🏷️ Legenda de Tipos</h4>
                        <div style="display: grid; gap: 6px; font-size: 13px;">
                            <div><span class="calendar-event tipo-preventiva" style="display: inline-block; min-width: 14px;">&nbsp;</span> Preventiva</div>
                            <div><span class="calendar-event tipo-corretiva" style="display: inline-block; min-width: 14px;">&nbsp;</span> Corretiva</div>
                            <div><span class="calendar-event tipo-inspecao" style="display: inline-block; min-width: 14px;">&nbsp;</span> Inspeção</div>
                            <div><span class="calendar-event tipo-calibracao" style="display: inline-block; min-width: 14px;">&nbsp;</span> Calibração</div>
                            <div><span class="calendar-event tipo-limpeza" style="display: inline-block; min-width: 14px;">&nbsp;</span> Limpeza</div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Modal Agendar -->
    <div id="modalAgendar" class="modal-overlay">
        <div class="modal-card">
            <div class="modal-header">
                <h3>📅 Agendar Manutenção</h3>
                <button class="modal-close" onclick="document.getElementById('modalAgendar').classList.remove('active');">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <input type="hidden" name="acao" value="criar_evento">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Título *</label>
                        <input type="text" name="titulo" required placeholder="Ex: Manutenção preventiva compressor">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Data *</label>
                            <input type="date" name="data_evento" required value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div class="form-group">
                            <label>Tipo</label>
                            <select name="tipo">
                                <option value="preventiva">🔧 Preventiva</option>
                                <option value="corretiva">🔴 Corretiva</option>
                                <option value="inspecao">🔍 Inspeção</option>
                                <option value="calibracao">📐 Calibração</option>
                                <option value="limpeza">🧹 Limpeza</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Hora Início</label>
                            <input type="time" name="hora_inicio" value="08:00">
                        </div>
                        <div class="form-group">
                            <label>Hora Fim</label>
                            <input type="time" name="hora_fim" value="17:00">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Equipamento</label>
                            <select name="equipamento_nome">
                                <option value="">Nenhum</option>
                                <?php foreach ($equipamentos as $eq): ?>
                                    <option value="<?php echo htmlspecialchars($eq['nome'] ?? ''); ?>">
                                        <?php echo htmlspecialchars(($eq['nome'] ?? '') . ' - ' . ($eq['setor'] ?? '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Responsável</label>
                            <select name="responsavel">
                                <option value="">Selecionar...</option>
                                <?php foreach ($prestadores as $p): ?>
                                    <option value="<?php echo htmlspecialchars($p['nome'] ?? ''); ?>">
                                        <?php echo htmlspecialchars(($p['nome'] ?? '') . ' - ' . ($p['especialidade'] ?? '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Prioridade</label>
                            <select name="prioridade">
                                <option value="baixa">🟢 Baixa</option>
                                <option value="media" selected>🟡 Média</option>
                                <option value="alta">🟠 Alta</option>
                                <option value="critica">🔴 Crítica</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Recorrência</label>
                            <select name="recorrencia">
                                <option value="nenhuma">Sem recorrência</option>
                                <option value="semanal">Semanal</option>
                                <option value="quinzenal">Quinzenal</option>
                                <option value="mensal">Mensal</option>
                                <option value="trimestral">Trimestral</option>
                                <option value="semestral">Semestral</option>
                                <option value="anual">Anual</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Descrição</label>
                        <textarea name="descricao" placeholder="Detalhes da manutenção..."></textarea>
                    </div>

                    <div class="form-group">
                        <label>Notas Adicionais</label>
                        <textarea name="notas" placeholder="Materiais necessários, observações..."></textarea>
                    </div>

                    <button type="submit" class="btn-submit">📅 Agendar Manutenção</button>
                </div>
            </form>
        </div>
    </div>

    <script src="js/theme-manager.js"></script>
</body>
</html>
