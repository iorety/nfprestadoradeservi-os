<?php
require_once 'includes/auth_local.php';

verificar_login();

if (!eh_admin()) {
    header('Location: index.php');
    exit();
}

function data_para_timestamp_inicio($valor) {
    $valor = trim((string)$valor);
    if ($valor === '') {
        return null;
    }

    $dt = DateTime::createFromFormat('Y-m-d', $valor);
    if (!$dt) {
        return null;
    }

    $dt->setTime(0, 0, 0);
    return $dt->getTimestamp();
}

function data_para_timestamp_fim($valor) {
    $valor = trim((string)$valor);
    if ($valor === '') {
        return null;
    }

    $dt = DateTime::createFromFormat('Y-m-d', $valor);
    if (!$dt) {
        return null;
    }

    $dt->setTime(23, 59, 59);
    return $dt->getTimestamp();
}

function formatar_data_relatorio($valor) {
    if (empty($valor)) {
        return '-';
    }

    $timestamp = strtotime((string)$valor);
    if ($timestamp === false) {
        return '-';
    }

    return date('d/m/Y H:i', $timestamp);
}

$status_permitidos = ['todos', 'aberto', 'em_andamento', 'resolvido', 'fechado'];
$status_filtro = $_GET['status'] ?? 'todos';
if (!in_array($status_filtro, $status_permitidos, true)) {
    $status_filtro = 'todos';
}

$somente_realizados = isset($_GET['somente_realizados']) && $_GET['somente_realizados'] === '1';
$data_inicio = $_GET['data_inicio'] ?? '';
$data_fim = $_GET['data_fim'] ?? '';

$inicio_ts = data_para_timestamp_inicio($data_inicio);
$fim_ts = data_para_timestamp_fim($data_fim);

$usuarios = carregar_usuarios();
$usuarios_map = [];
foreach ($usuarios as $usuario) {
    $id_usuario = intval($usuario['id'] ?? 0);
    if ($id_usuario > 0) {
        $usuarios_map[$id_usuario] = (string)($usuario['nome'] ?? 'Sem nome');
    }
}

$chamados = carregar_chamados();
$chamados_filtrados = [];

foreach ($chamados as $chamado) {
    $status = (string)($chamado['status'] ?? '');

    if ($somente_realizados && !in_array($status, ['resolvido', 'fechado'], true)) {
        continue;
    }

    if ($status_filtro !== 'todos' && $status !== $status_filtro) {
        continue;
    }

    $data_criacao = (string)($chamado['data_criacao'] ?? '');
    $ts_criacao = strtotime($data_criacao);

    if ($inicio_ts !== null && ($ts_criacao === false || $ts_criacao < $inicio_ts)) {
        continue;
    }

    if ($fim_ts !== null && ($ts_criacao === false || $ts_criacao > $fim_ts)) {
        continue;
    }

    $chamados_filtrados[] = $chamado;
}

usort($chamados_filtrados, function ($a, $b) {
    $a_ts = strtotime((string)($a['data_criacao'] ?? '')) ?: 0;
    $b_ts = strtotime((string)($b['data_criacao'] ?? '')) ?: 0;
    return $b_ts <=> $a_ts;
});

$resumo_status = [
    'aberto' => 0,
    'em_andamento' => 0,
    'resolvido' => 0,
    'fechado' => 0,
];

foreach ($chamados_filtrados as $item) {
    $status_item = (string)($item['status'] ?? '');
    if (array_key_exists($status_item, $resumo_status)) {
        $resumo_status[$status_item]++;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatório de Chamados</title>
    <link rel="stylesheet" href="css/app-mobile.css">
    <style>
        body {
            margin: 0;
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
            background: #f4f6f9;
            color: #1f2937;
        }

        .wrapper {
            max-width: 1200px;
            margin: 24px auto;
            padding: 0 16px 24px;
        }

        .header {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 18px;
            margin-bottom: 16px;
        }

        .header h1 {
            margin: 0;
            font-size: 22px;
        }

        .meta {
            margin-top: 8px;
            color: #4b5563;
            font-size: 13px;
            line-height: 1.5;
        }

        .actions {
            margin-top: 14px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn {
            background: #2563eb;
            color: #fff;
            border: none;
            border-radius: 6px;
            padding: 10px 14px;
            font-size: 14px;
            text-decoration: none;
            cursor: pointer;
        }

        .btn.alt {
            background: #475569;
        }

        .summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 10px;
            margin-bottom: 16px;
        }

        .summary-card {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 12px;
        }

        .summary-label {
            font-size: 12px;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 0.02em;
        }

        .summary-value {
            margin-top: 6px;
            font-size: 24px;
            font-weight: 700;
        }

        .table-container {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            overflow: hidden;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }

        thead th {
            background: #eaf1ff;
            color: #1f2937;
            text-align: left;
            padding: 10px;
            border-bottom: 1px solid #dbe4f3;
        }

        tbody td {
            padding: 9px 10px;
            border-bottom: 1px solid #eef2f7;
            vertical-align: top;
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        .empty {
            padding: 18px;
            color: #6b7280;
        }

        @media print {
            body {
                background: #fff;
            }

            .actions {
                display: none;
            }

            .wrapper {
                max-width: 100%;
                margin: 0;
                padding: 0;
            }

            .header,
            .summary,
            .table-container {
                border: none;
                border-radius: 0;
            }

            table {
                font-size: 11px;
            }
        }
    </style>
</head>
<body data-user-type="<?php echo htmlspecialchars($_SESSION['usuario_tipo'] ?? 'admin'); ?>">
    <div class="wrapper">
        <div class="header">
            <h1><div class="header-logo"><div class="header-logo-bg"><span class="header-logo-nf">NF</span></div><div class="header-logo-bolt">⚡</div><div class="header-logo-line"></div></div> Relatório de Chamados</h1>
            <div class="meta">
                <strong>Gerado em:</strong> <?php echo date('d/m/Y H:i:s'); ?><br>
                <strong>Filtro de status:</strong> <?php echo htmlspecialchars($status_filtro === 'todos' ? 'Todos' : obterStatusPT($status_filtro)); ?><br>
                <strong>Período:</strong> <?php echo htmlspecialchars($data_inicio !== '' ? date('d/m/Y', strtotime($data_inicio)) : 'Início livre'); ?> até <?php echo htmlspecialchars($data_fim !== '' ? date('d/m/Y', strtotime($data_fim)) : 'Fim livre'); ?><br>
                <strong>Somente realizados:</strong> <?php echo $somente_realizados ? 'Sim' : 'Não'; ?>
            </div>
            <div class="actions">
                <button class="btn" onclick="window.print()">Exportar para PDF</button>
                <a href="admin_local.php" class="btn alt">Voltar ao painel</a>
            </div>
        </div>

        <div class="summary">
            <div class="summary-card">
                <div class="summary-label">Total filtrado</div>
                <div class="summary-value"><?php echo count($chamados_filtrados); ?></div>
            </div>
            <div class="summary-card">
                <div class="summary-label">Abertos</div>
                <div class="summary-value"><?php echo $resumo_status['aberto']; ?></div>
            </div>
            <div class="summary-card">
                <div class="summary-label">Em andamento</div>
                <div class="summary-value"><?php echo $resumo_status['em_andamento']; ?></div>
            </div>
            <div class="summary-card">
                <div class="summary-label">Resolvidos</div>
                <div class="summary-value"><?php echo $resumo_status['resolvido']; ?></div>
            </div>
            <div class="summary-card">
                <div class="summary-label">Fechados</div>
                <div class="summary-value"><?php echo $resumo_status['fechado']; ?></div>
            </div>
        </div>

        <div class="table-container">
            <?php if (empty($chamados_filtrados)): ?>
                <div class="empty">Nenhum chamado encontrado para os filtros informados.</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Título</th>
                            <th>Solicitante</th>
                            <th>Setor</th>
                            <th>Prioridade</th>
                            <th>Status</th>
                            <th>Abertura</th>
                            <th>Atualização</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($chamados_filtrados as $chamado): ?>
                            <?php
                                $id_usuario = intval($chamado['usuario_id'] ?? 0);
                                $nome_usuario = $usuarios_map[$id_usuario] ?? ('ID ' . $id_usuario);
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string)($chamado['id'] ?? '-')); ?></td>
                                <td><?php echo htmlspecialchars((string)($chamado['titulo'] ?? '-')); ?></td>
                                <td><?php echo htmlspecialchars($nome_usuario); ?></td>
                                <td><?php echo htmlspecialchars((string)($chamado['setor_solicitante'] ?? '-')); ?></td>
                                <td><?php echo htmlspecialchars(obterPrioridadePT((string)($chamado['priority'] ?? '-'))); ?></td>
                                <td><?php echo htmlspecialchars(obterStatusPT((string)($chamado['status'] ?? '-'))); ?></td>
                                <td><?php echo htmlspecialchars(formatar_data_relatorio((string)($chamado['data_criacao'] ?? ''))); ?></td>
                                <td><?php echo htmlspecialchars(formatar_data_relatorio((string)($chamado['data_atualizacao'] ?? ''))); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    <script src="js/app-mobile.js"></script>
</body>
</html>
