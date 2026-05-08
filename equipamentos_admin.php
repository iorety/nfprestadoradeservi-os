<?php
require_once 'includes/auth_local.php';

verificar_login();

if (!eh_admin()) {
    header('Location: index.php');
    exit();
}

$usuario_nome = $_SESSION['usuario_nome'];
$sucesso = '';
$erro = '';
$equipamento_em_edicao = null;
$equipamento_edicao_id = intval($_GET['editar'] ?? 0);
$csrf_token = obter_csrf_token();

function obter_data_base_preventiva($equipamento) {
    $historico = $equipamento['historico_manutencao'] ?? [];
    $datas = [];

    foreach ($historico as $item) {
        if (($item['tipo'] ?? '') === 'preventiva') {
            $data = trim($item['data'] ?? '');
            if ($data !== '') {
                $datas[] = $data;
            }
        }
    }

    if (!empty($datas)) {
        rsort($datas);
        return $datas[0];
    }

    $instalacao = trim($equipamento['data_instalacao'] ?? '');
    if ($instalacao !== '') {
        return $instalacao;
    }

    $cadastro = trim($equipamento['data_cadastro'] ?? '');
    if ($cadastro !== '') {
        return date('Y-m-d', strtotime($cadastro));
    }

    return date('Y-m-d');
}

function calcular_alerta_preventivo($equipamento) {
    $periodicidade = max(1, intval($equipamento['periodicidade_preventiva_dias'] ?? 90));
    $data_base = obter_data_base_preventiva($equipamento);
    $base_ts = strtotime($data_base);
    $vencimento_ts = strtotime('+' . $periodicidade . ' days', $base_ts);
    $hoje_ts = strtotime(date('Y-m-d'));
    $dias_restantes = (int)floor(($vencimento_ts - $hoje_ts) / 86400);

    $nivel = 'ok';
    if ($dias_restantes < 0) {
        $nivel = 'atrasado';
    } elseif ($dias_restantes <= 7) {
        $nivel = 'urgente';
    } elseif ($dias_restantes <= 15) {
        $nivel = 'atencao';
    }

    return [
        'nivel' => $nivel,
        'dias_restantes' => $dias_restantes,
        'data_base' => $data_base,
        'data_vencimento' => date('Y-m-d', $vencimento_ts),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_post = $_POST['csrf_token'] ?? '';
    if (!validar_csrf_token($csrf_post)) {
        $erro = 'Sessão expirada. Atualize a página e tente novamente.';
    }

    $acao = $_POST['acao'] ?? '';

    if (empty($erro) && $acao === 'cadastrar_equipamento') {
        $setor = trim($_POST['setor'] ?? '');
        $local = trim($_POST['local'] ?? '');
        $nome = trim($_POST['nome'] ?? '');

        if ($setor === '' || $local === '' || $nome === '') {
            $erro = 'Setor, local e nome do equipamento são obrigatórios.';
        } else {
            criar_equipamento([
                'setor' => $setor,
                'local' => $local,
                'nome' => $nome,
                'tipo' => $_POST['tipo'] ?? '',
                'marca' => $_POST['marca'] ?? '',
                'modelo' => $_POST['modelo'] ?? '',
                'potencia' => $_POST['potencia'] ?? '',
                'capacidade_btu' => $_POST['capacidade_btu'] ?? '',
                'tensao' => $_POST['tensao'] ?? '',
                'numero_serie' => $_POST['numero_serie'] ?? '',
                'patrimonio' => $_POST['patrimonio'] ?? '',
                'fabricante' => $_POST['fabricante'] ?? '',
                'categoria_padrao_servico' => $_POST['categoria_padrao_servico'] ?? '',
                'data_instalacao' => $_POST['data_instalacao'] ?? '',
                'periodicidade_preventiva_dias' => $_POST['periodicidade_preventiva_dias'] ?? 90,
                'status' => $_POST['status'] ?? 'ativo',
                'observacoes' => $_POST['observacoes'] ?? '',
            ]);

            $sucesso = 'Equipamento cadastrado com sucesso!';
            $_POST = [];
        }
    }

    if (empty($erro) && $acao === 'editar_equipamento') {
        $equipamento_id = intval($_POST['equipamento_id'] ?? 0);
        $setor = trim($_POST['setor'] ?? '');
        $local = trim($_POST['local'] ?? '');
        $nome = trim($_POST['nome'] ?? '');

        if ($equipamento_id <= 0 || $setor === '' || $local === '' || $nome === '') {
            $erro = 'Para editar, informe ID válido e campos obrigatórios (setor, local e nome).';
            $equipamento_edicao_id = $equipamento_id;
        } else {
            $ok = atualizar_equipamento($equipamento_id, [
                'setor' => $setor,
                'local' => $local,
                'nome' => $nome,
                'tipo' => $_POST['tipo'] ?? '',
                'marca' => $_POST['marca'] ?? '',
                'modelo' => $_POST['modelo'] ?? '',
                'potencia' => $_POST['potencia'] ?? '',
                'capacidade_btu' => $_POST['capacidade_btu'] ?? '',
                'tensao' => $_POST['tensao'] ?? '',
                'numero_serie' => $_POST['numero_serie'] ?? '',
                'patrimonio' => $_POST['patrimonio'] ?? '',
                'fabricante' => $_POST['fabricante'] ?? '',
                'categoria_padrao_servico' => $_POST['categoria_padrao_servico'] ?? '',
                'data_instalacao' => $_POST['data_instalacao'] ?? '',
                'periodicidade_preventiva_dias' => $_POST['periodicidade_preventiva_dias'] ?? 90,
                'status' => $_POST['status'] ?? 'ativo',
                'observacoes' => $_POST['observacoes'] ?? '',
            ]);

            if ($ok) {
                $sucesso = 'Equipamento atualizado com sucesso!';
                $equipamento_edicao_id = $equipamento_id;
            } else {
                $erro = 'Não foi possível atualizar o equipamento.';
                $equipamento_edicao_id = $equipamento_id;
            }
        }
    }

    if (empty($erro) && $acao === 'adicionar_manutencao') {
        $equipamento_id = intval($_POST['equipamento_id'] ?? 0);
        $data_manutencao = trim($_POST['data_manutencao'] ?? '');
        $tipo_manutencao = trim($_POST['tipo_manutencao'] ?? 'preventiva');
        $descricao_manutencao = trim($_POST['descricao_manutencao'] ?? '');

        if ($equipamento_id <= 0 || $descricao_manutencao === '') {
            $erro = 'Para registrar manutenção, informe um equipamento e descrição.';
            $equipamento_edicao_id = $equipamento_id;
        } else {
            $ok = adicionar_manutencao_equipamento($equipamento_id, [
                'data' => $data_manutencao,
                'tipo' => $tipo_manutencao,
                'descricao' => $descricao_manutencao,
                'responsavel' => $_POST['responsavel_manutencao'] ?? '',
                'custo' => $_POST['custo_manutencao'] ?? '',
            ]);

            if ($ok) {
                $sucesso = 'Manutenção registrada com sucesso!';
                $equipamento_edicao_id = $equipamento_id;
            } else {
                $erro = 'Não foi possível registrar manutenção.';
                $equipamento_edicao_id = $equipamento_id;
            }
        }
    }

    if (empty($erro) && $acao === 'excluir_equipamento') {
        $equipamento_id = intval($_POST['equipamento_id'] ?? 0);
        if ($equipamento_id <= 0) {
            $erro = 'ID de equipamento inválido.';
        } elseif (excluir_equipamento($equipamento_id)) {
            $sucesso = 'Equipamento excluído com sucesso!';
        } else {
            $erro = 'Não foi possível excluir o equipamento.';
        }
    }
}

$filtro_setor = trim($_GET['setor'] ?? '');
$equipamentos_export = obter_equipamentos($filtro_setor);

$export = trim($_GET['export'] ?? '');
if ($export === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=equipamentos_' . date('Ymd_His') . '.csv');

    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'ID', 'Setor', 'Local', 'Equipamento', 'Tipo', 'Marca', 'Modelo', 'Potencia',
        'Capacidade BTU', 'Tensao', 'Numero Serie', 'Patrimonio', 'Fabricante',
        'Categoria Padrao Servico', 'Data Instalacao', 'Periodicidade Preventiva (dias)', 'Status', 'Ultima Preventiva',
        'Proxima Preventiva', 'Dias para vencimento', 'Descricao Ultima Manutencao',
        'Quantidade Manutencoes', 'Observacoes'
    ], ';');

    foreach ($equipamentos_export as $eq) {
        $historico = $eq['historico_manutencao'] ?? [];
        $ultimo = empty($historico) ? null : end($historico);
        $alerta = calcular_alerta_preventivo($eq);

        fputcsv($out, [
            $eq['id'] ?? '',
            $eq['setor'] ?? '',
            $eq['local'] ?? '',
            $eq['nome'] ?? '',
            $eq['tipo'] ?? '',
            $eq['marca'] ?? '',
            $eq['modelo'] ?? '',
            $eq['potencia'] ?? '',
            $eq['capacidade_btu'] ?? '',
            $eq['tensao'] ?? '',
            $eq['numero_serie'] ?? '',
            $eq['patrimonio'] ?? '',
            $eq['fabricante'] ?? '',
            $eq['categoria_padrao_servico'] ?? '',
            $eq['data_instalacao'] ?? '',
            $eq['periodicidade_preventiva_dias'] ?? 90,
            $eq['status'] ?? '',
            $alerta['data_base'],
            $alerta['data_vencimento'],
            $alerta['dias_restantes'],
            $ultimo['descricao'] ?? '',
            count($historico),
            $eq['observacoes'] ?? '',
        ], ';');
    }

    fclose($out);
    exit();
}

if ($export === 'pdf') {
    $titulo = 'Inventario de Equipamentos';
    if ($filtro_setor !== '') {
        $titulo .= ' - Setor: ' . $filtro_setor;
    }
    ?>
    <!DOCTYPE html>
    <html lang="pt-BR">
    <head>
        <meta charset="UTF-8">
        <title><?php echo htmlspecialchars($titulo); ?></title>
        <style>
            body { font-family: Arial, sans-serif; margin: 20px; color: #111; }
            h1 { margin: 0 0 8px 0; font-size: 20px; }
            p { margin: 0 0 14px 0; color: #444; }
            table { width: 100%; border-collapse: collapse; font-size: 12px; }
            th, td { border: 1px solid #ccc; padding: 6px; text-align: left; vertical-align: top; }
            th { background: #f2f2f2; }
            .badge { font-weight: bold; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <div class="no-print" style="margin-bottom:10px;">
            <button onclick="window.print()">Imprimir / Salvar como PDF</button>
            <a href="equipamentos_admin.php<?php echo $filtro_setor !== '' ? '?setor=' . urlencode($filtro_setor) : ''; ?>">Voltar</a>
        </div>
        <h1><?php echo htmlspecialchars($titulo); ?></h1>
        <p>Gerado em <?php echo date('d/m/Y H:i'); ?></p>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Setor/Local</th>
                    <th>Equipamento</th>
                    <th>Marca/Modelo</th>
                    <th>Status</th>
                    <th>Preventiva</th>
                    <th>Alerta</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($equipamentos_export)): ?>
                    <tr><td colspan="7">Nenhum equipamento encontrado.</td></tr>
                <?php else: ?>
                    <?php foreach ($equipamentos_export as $eq): ?>
                        <?php $alerta = calcular_alerta_preventivo($eq); ?>
                        <tr>
                            <td>#<?php echo intval($eq['id'] ?? 0); ?></td>
                            <td><?php echo htmlspecialchars(($eq['setor'] ?? '-') . ' / ' . ($eq['local'] ?? '-')); ?></td>
                            <td><?php echo htmlspecialchars(($eq['nome'] ?? '-') . ' (' . ($eq['tipo'] ?? '-') . ')'); ?></td>
                            <td><?php echo htmlspecialchars(($eq['marca'] ?? '-') . ' / ' . ($eq['modelo'] ?? '-')); ?></td>
                            <td><?php echo htmlspecialchars($eq['status'] ?? '-'); ?></td>
                            <td>Base: <?php echo htmlspecialchars($alerta['data_base']); ?><br>Vence: <?php echo htmlspecialchars($alerta['data_vencimento']); ?></td>
                            <td><?php echo $alerta['dias_restantes'] < 0 ? 'Atrasado ' . abs($alerta['dias_restantes']) . ' dia(s)' : 'Em ' . $alerta['dias_restantes'] . ' dia(s)'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </body>
    </html>
    <?php
    exit();
}

$equipamentos = obter_equipamentos($filtro_setor);

if ($equipamento_edicao_id > 0) {
    $equipamento_em_edicao = obter_equipamento_por_id($equipamento_edicao_id);
}

$setores_unicos = [];
foreach (obter_equipamentos() as $eq) {
    $setor_item = trim($eq['setor'] ?? '');
    if ($setor_item !== '') {
        $setores_unicos[$setor_item] = true;
    }
}
$setores_unicos = array_keys($setores_unicos);
sort($setores_unicos);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cadastro de Equipamentos</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app-mobile.css">
    <style>
        .equip-page {
            max-width: 1400px;
            margin: 0 auto;
            padding: 24px 16px;
        }

        .equip-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            gap: 10px;
            flex-wrap: wrap;
        }

        .equip-grid {
            display: grid;
            grid-template-columns: 1.1fr 1.6fr;
            gap: 16px;
        }

        .equip-card {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 18px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }

        .equip-card h3 {
            margin-top: 0;
            margin-bottom: 14px;
            color: #1f2937;
        }

        .equip-form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .equip-form-grid .full {
            grid-column: 1 / -1;
        }

        .equip-form-grid label {
            display: block;
            margin-bottom: 5px;
            font-size: 12px;
            font-weight: 600;
            color: #334155;
        }

        .equip-form-grid input,
        .equip-form-grid select,
        .equip-form-grid textarea {
            width: 100%;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: 9px 10px;
            font-size: 14px;
            background: #fff;
        }

        .equip-form-grid textarea {
            min-height: 80px;
            resize: vertical;
        }

        .equip-alert-ok {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 12px;
        }

        .equip-alert-erro {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fca5a5;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 12px;
        }

        .equip-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }

        .equip-table th,
        .equip-table td {
            padding: 9px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
            vertical-align: top;
        }

        .equip-table th {
            background: #f8fafc;
            font-weight: 700;
            color: #334155;
        }

        .equip-status {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
        }

        .status-ativo { background: #dcfce7; color: #166534; }
        .status-manutencao { background: #fff7ed; color: #9a3412; }
        .status-inativo { background: #f3f4f6; color: #374151; }

        .alerta-preventiva {
            display: inline-block;
            margin-top: 4px;
            padding: 3px 8px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
        }

        .alerta-ok { background: #dcfce7; color: #166534; }
        .alerta-atencao { background: #fef3c7; color: #92400e; }
        .alerta-urgente { background: #fde68a; color: #92400e; }
        .alerta-atrasado { background: #fee2e2; color: #991b1b; }

        .equip-filtro {
            display: flex;
            gap: 8px;
            margin-bottom: 12px;
            align-items: end;
            flex-wrap: wrap;
        }

        .equip-header-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-full {
            width: 100%;
            text-align: center;
        }

        .section-gap-top {
            margin-top: 8px;
        }

        .table-action-link {
            margin-bottom: 6px;
            display: inline-block;
        }

        .section-separator {
            margin: 16px 0;
            border: none;
            border-top: 1px solid #e5e7eb;
        }

        .maintenance-title {
            margin-bottom: 10px;
        }

        .maintenance-form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .full-span {
            grid-column: 1 / -1;
        }

        .equip-filter-label {
            font-size: 12px;
            font-weight: 600;
            color: #334155;
        }

        .equip-empty-note {
            color: #64748b;
        }

        .btn-danger-soft {
            background: #fee2e2;
            color: #991b1b;
            border-color: #fecaca;
        }

        .maintenance-history-box {
            margin-top: 12px;
            max-height: 220px;
            overflow: auto;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 8px;
            background: #fafafa;
        }

        .maintenance-history-item {
            padding: 8px;
            border-bottom: 1px solid #e5e7eb;
        }

        .maintenance-history-item:last-child {
            border-bottom: none;
        }

        .maintenance-history-description {
            margin-top: 4px;
        }

        .maintenance-history-meta {
            color: #64748b;
        }

        [data-theme="dark"] .maintenance-history-box {
            background: var(--bg-tertiary);
            border-color: var(--border);
        }

        [data-theme="dark"] .maintenance-history-item {
            border-bottom-color: var(--border);
        }

        [data-theme="dark"] .maintenance-history-description {
            color: var(--text-primary);
        }

        [data-theme="dark"] .maintenance-history-meta {
            color: var(--text-secondary);
        }

        [data-theme="dark"] .equip-filter-label {
            color: var(--text-secondary);
        }

        [data-theme="dark"] .equip-empty-note {
            color: var(--text-secondary);
        }

        [data-theme="dark"] .btn-danger-soft {
            background: rgba(220, 38, 38, 0.18);
            color: #fecaca;
            border-color: rgba(248, 113, 113, 0.35);
        }

        [data-theme="dark"] .section-separator {
            border-top-color: var(--border);
        }

        @media (max-width: 1000px) {
            .equip-grid {
                grid-template-columns: 1fr;
            }

            .equip-form-grid {
                grid-template-columns: 1fr;
            }

            .maintenance-form-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .equip-table {
                display: block;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
                font-size: 12px;
            }

            .equip-table th,
            .equip-table td {
                padding: 7px 8px;
                white-space: nowrap;
            }

            .equip-header-actions {
                flex-direction: column;
            }

            .equip-header-actions a {
                text-align: center;
                min-height: 44px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
            }

            .equip-filtro {
                flex-direction: column;
                align-items: stretch;
            }

            .equip-filtro input,
            .equip-filtro select,
            .equip-filtro button {
                width: 100%;
                min-height: 44px;
            }

            .equip-card {
                padding: 14px;
            }

            .equip-page {
                padding: 12px 8px;
            }

            .equip-header h2 {
                font-size: 18px;
            }
        }

        @media (max-width: 480px) {
            .equip-card h3 {
                font-size: 16px;
            }

            .equip-form-grid label {
                font-size: 13px;
            }

            .equip-form-grid input,
            .equip-form-grid select,
            .equip-form-grid textarea {
                font-size: 16px;
                padding: 10px;
            }
        }
    </style>
</head>
<body data-user-type="<?php echo htmlspecialchars($_SESSION['usuario_tipo'] ?? 'admin'); ?>">
    <div class="container">
        <header class="header">
            <div class="header-content">
                <h1><div class="header-logo"><div class="header-logo-bg"><span class="header-logo-nf">NF</span></div><div class="header-logo-bolt">⚡</div><div class="header-logo-line"></div></div> <span class="title-nova">Nova</span><span class="title-fase">Fase</span></h1>
                <div class="user-info">
                    <span><?php echo htmlspecialchars($usuario_nome); ?> (Admin)</span>
                    <a href="logout_local.php" class="btn-logout">Sair</a>
                </div>
            </div>
        </header>

        <main class="equip-page">
            <div class="equip-header">
                <h2>🧰 Cadastro de Equipamentos por Setor</h2>
                <div class="equip-header-actions">
                    <a href="admin_local.php" class="btn-secondary">← Voltar para Administração</a>
                    <a href="index.php" class="btn-secondary">Dashboard</a>
                    <a href="equipamentos_admin.php?export=csv<?php echo $filtro_setor !== '' ? '&setor=' . urlencode($filtro_setor) : ''; ?>" class="btn-secondary">Exportar CSV</a>
                    <a href="equipamentos_admin.php?export=pdf<?php echo $filtro_setor !== '' ? '&setor=' . urlencode($filtro_setor) : ''; ?>" class="btn-secondary" target="_blank">Exportar PDF</a>
                </div>
            </div>

            <div class="equip-grid">
                <section class="equip-card">
                    <h3><?php echo $equipamento_em_edicao ? 'Editar Equipamento' : 'Novo Equipamento'; ?></h3>

                    <?php if ($sucesso !== ''): ?>
                        <div class="equip-alert-ok"><?php echo htmlspecialchars($sucesso); ?></div>
                    <?php endif; ?>

                    <?php if ($erro !== ''): ?>
                        <div class="equip-alert-erro"><?php echo htmlspecialchars($erro); ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="acao" value="<?php echo $equipamento_em_edicao ? 'editar_equipamento' : 'cadastrar_equipamento'; ?>">
                        <?php if ($equipamento_em_edicao): ?>
                            <input type="hidden" name="equipamento_id" value="<?php echo intval($equipamento_em_edicao['id']); ?>">
                        <?php endif; ?>

                        <div class="equip-form-grid">
                            <div>
                                <label for="setor">Setor *</label>
                                <input id="setor" name="setor" required placeholder="Ex: Recepção" value="<?php echo htmlspecialchars($equipamento_em_edicao['setor'] ?? ($_POST['setor'] ?? '')); ?>">
                            </div>
                            <div>
                                <label for="local">Local *</label>
                                <input id="local" name="local" required placeholder="Ex: Parede lateral" value="<?php echo htmlspecialchars($equipamento_em_edicao['local'] ?? ($_POST['local'] ?? '')); ?>">
                            </div>

                            <div>
                                <label for="nome">Equipamento *</label>
                                <input id="nome" name="nome" required placeholder="Ex: Ar-condicionado da recepção" value="<?php echo htmlspecialchars($equipamento_em_edicao['nome'] ?? ($_POST['nome'] ?? '')); ?>">
                            </div>
                            <div>
                                <label for="tipo">Tipo</label>
                                <input id="tipo" name="tipo" placeholder="Ex: Split Hi-Wall" value="<?php echo htmlspecialchars($equipamento_em_edicao['tipo'] ?? ($_POST['tipo'] ?? '')); ?>">
                            </div>

                            <div>
                                <label for="marca">Marca</label>
                                <input id="marca" name="marca" placeholder="Ex: LG" value="<?php echo htmlspecialchars($equipamento_em_edicao['marca'] ?? ($_POST['marca'] ?? '')); ?>">
                            </div>
                            <div>
                                <label for="modelo">Modelo</label>
                                <input id="modelo" name="modelo" placeholder="Ex: Dual Inverter 12000" value="<?php echo htmlspecialchars($equipamento_em_edicao['modelo'] ?? ($_POST['modelo'] ?? '')); ?>">
                            </div>

                            <div>
                                <label for="potencia">Potência</label>
                                <input id="potencia" name="potencia" placeholder="Ex: 1.100 W" value="<?php echo htmlspecialchars($equipamento_em_edicao['potencia'] ?? ($_POST['potencia'] ?? '')); ?>">
                            </div>
                            <div>
                                <label for="capacidade_btu">Capacidade (BTU)</label>
                                <input id="capacidade_btu" name="capacidade_btu" placeholder="Ex: 12000" value="<?php echo htmlspecialchars($equipamento_em_edicao['capacidade_btu'] ?? ($_POST['capacidade_btu'] ?? '')); ?>">
                            </div>

                            <div>
                                <label for="tensao">Tensão</label>
                                <input id="tensao" name="tensao" placeholder="Ex: 220V" value="<?php echo htmlspecialchars($equipamento_em_edicao['tensao'] ?? ($_POST['tensao'] ?? '')); ?>">
                            </div>
                            <div>
                                <label for="fabricante">Fabricante</label>
                                <input id="fabricante" name="fabricante" placeholder="Ex: LG Electronics" value="<?php echo htmlspecialchars($equipamento_em_edicao['fabricante'] ?? ($_POST['fabricante'] ?? '')); ?>">
                            </div>

                            <div>
                                <label for="categoria_padrao_servico">Categoria padrão de serviço</label>
                                <?php $cat_padrao = $equipamento_em_edicao['categoria_padrao_servico'] ?? ($_POST['categoria_padrao_servico'] ?? ''); ?>
                                <select id="categoria_padrao_servico" name="categoria_padrao_servico">
                                    <option value="" <?php echo $cat_padrao === '' ? 'selected' : ''; ?>>-- Sem categoria padrão --</option>
                                    <option value="Manutenção Elétrica" <?php echo $cat_padrao === 'Manutenção Elétrica' ? 'selected' : ''; ?>>⚡ Manutenção Elétrica</option>
                                    <option value="Manutenção em Ar Condicionado" <?php echo $cat_padrao === 'Manutenção em Ar Condicionado' ? 'selected' : ''; ?>>❄️ Manutenção em Ar Condicionado</option>
                                    <option value="Limpeza e Higiene" <?php echo $cat_padrao === 'Limpeza e Higiene' ? 'selected' : ''; ?>>🧹 Limpeza e Higiene</option>
                                    <option value="Reparos Gerais" <?php echo $cat_padrao === 'Reparos Gerais' ? 'selected' : ''; ?>>🔧 Reparos Gerais</option>
                                    <option value="Hidráulica" <?php echo $cat_padrao === 'Hidráulica' ? 'selected' : ''; ?>>💧 Hidráulica</option>
                                    <option value="Telhados e Coberturas" <?php echo $cat_padrao === 'Telhados e Coberturas' ? 'selected' : ''; ?>>🏠 Telhados e Coberturas</option>
                                    <option value="Pintura" <?php echo $cat_padrao === 'Pintura' ? 'selected' : ''; ?>>🎨 Pintura</option>
                                    <option value="Carpintaria" <?php echo $cat_padrao === 'Carpintaria' ? 'selected' : ''; ?>>🪵 Carpintaria</option>
                                    <option value="Iluminação Pública" <?php echo $cat_padrao === 'Iluminação Pública' ? 'selected' : ''; ?>>💡 Iluminação Pública</option>
                                    <option value="Outro" <?php echo $cat_padrao === 'Outro' ? 'selected' : ''; ?>>📋 Outro</option>
                                </select>
                            </div>

                            <div>
                                <label for="numero_serie">Nº de Série</label>
                                <input id="numero_serie" name="numero_serie" placeholder="Ex: ACX9382910" value="<?php echo htmlspecialchars($equipamento_em_edicao['numero_serie'] ?? ($_POST['numero_serie'] ?? '')); ?>">
                            </div>
                            <div>
                                <label for="patrimonio">Patrimônio</label>
                                <input id="patrimonio" name="patrimonio" placeholder="Ex: PAT-001245" value="<?php echo htmlspecialchars($equipamento_em_edicao['patrimonio'] ?? ($_POST['patrimonio'] ?? '')); ?>">
                            </div>

                            <div>
                                <label for="data_instalacao">Data de Instalação</label>
                                <input id="data_instalacao" type="date" name="data_instalacao" value="<?php echo htmlspecialchars($equipamento_em_edicao['data_instalacao'] ?? ($_POST['data_instalacao'] ?? '')); ?>">
                            </div>
                            <div>
                                <label for="periodicidade_preventiva_dias">Periodicidade Preventiva (dias)</label>
                                <input id="periodicidade_preventiva_dias" type="number" min="1" name="periodicidade_preventiva_dias" value="<?php echo htmlspecialchars((string)($equipamento_em_edicao['periodicidade_preventiva_dias'] ?? ($_POST['periodicidade_preventiva_dias'] ?? 90))); ?>">
                            </div>
                            <div>
                                <label for="status">Status</label>
                                <select id="status" name="status">
                                    <?php $status_form = $equipamento_em_edicao['status'] ?? ($_POST['status'] ?? 'ativo'); ?>
                                    <option value="ativo" <?php echo $status_form === 'ativo' ? 'selected' : ''; ?>>Ativo</option>
                                    <option value="manutencao" <?php echo $status_form === 'manutencao' ? 'selected' : ''; ?>>Em manutenção</option>
                                    <option value="inativo" <?php echo $status_form === 'inativo' ? 'selected' : ''; ?>>Inativo</option>
                                </select>
                            </div>

                            <div class="full">
                                <label for="observacoes">Observações técnicas</label>
                                <textarea id="observacoes" name="observacoes" placeholder="Ex: condensadora no corredor técnico, última limpeza em jan/2026"><?php echo htmlspecialchars($equipamento_em_edicao['observacoes'] ?? ($_POST['observacoes'] ?? '')); ?></textarea>
                            </div>

                            <div class="full">
                                <button class="btn-primary btn-full" type="submit"><?php echo $equipamento_em_edicao ? 'Salvar Alterações' : 'Cadastrar Equipamento'; ?></button>
                                <?php if ($equipamento_em_edicao): ?>
                                    <a href="equipamentos_admin.php" class="btn-secondary btn-full section-gap-top">Cancelar Edição</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>

                    <?php if ($equipamento_em_edicao): ?>
                        <?php $historico = $equipamento_em_edicao['historico_manutencao'] ?? []; ?>
                        <hr class="section-separator">
                        <h3 class="maintenance-title">Histórico de Manutenção</h3>

                        <form method="POST" class="maintenance-form-grid">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="acao" value="adicionar_manutencao">
                            <input type="hidden" name="equipamento_id" value="<?php echo intval($equipamento_em_edicao['id']); ?>">

                            <div>
                                <label for="data_manutencao">Data</label>
                                <input id="data_manutencao" type="date" name="data_manutencao">
                            </div>
                            <div>
                                <label for="tipo_manutencao">Tipo</label>
                                <select id="tipo_manutencao" name="tipo_manutencao">
                                    <option value="preventiva">Preventiva</option>
                                    <option value="corretiva">Corretiva</option>
                                    <option value="inspecao">Inspeção</option>
                                </select>
                            </div>

                            <div class="full-span">
                                <label for="descricao_manutencao">Descrição *</label>
                                <textarea id="descricao_manutencao" name="descricao_manutencao" required placeholder="Ex: limpeza de filtro, recarga de gás, troca de capacitor"></textarea>
                            </div>

                            <div>
                                <label for="responsavel_manutencao">Responsável</label>
                                <input id="responsavel_manutencao" name="responsavel_manutencao" placeholder="Ex: João Técnico">
                            </div>
                            <div>
                                <label for="custo_manutencao">Custo</label>
                                <input id="custo_manutencao" name="custo_manutencao" placeholder="Ex: 450,00">
                            </div>

                            <div class="full-span">
                                <button type="submit" class="btn-secondary btn-full">Registrar Manutenção</button>
                            </div>
                        </form>

                        <div class="maintenance-history-box">
                            <?php if (empty($historico)): ?>
                                <small class="maintenance-history-meta">Sem manutenção registrada para este equipamento.</small>
                            <?php else: ?>
                                <?php foreach (array_reverse($historico) as $h): ?>
                                    <div class="maintenance-history-item">
                                        <strong><?php echo htmlspecialchars(ucfirst($h['tipo'] ?? 'manutenção')); ?></strong>
                                        <small class="maintenance-history-meta"> • <?php echo htmlspecialchars(($h['data'] ?? '') !== '' ? $h['data'] : ($h['data_registro'] ?? '')); ?></small>
                                        <div class="maintenance-history-description"><?php echo htmlspecialchars($h['descricao'] ?? ''); ?></div>
                                        <small class="maintenance-history-meta">Responsável: <?php echo htmlspecialchars($h['responsavel'] ?? '-'); ?> | Custo: <?php echo htmlspecialchars($h['custo'] ?? '-'); ?></small>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="equip-card">
                    <h3>Inventário de Equipamentos</h3>

                    <form method="GET" class="equip-filtro">
                        <div>
                            <label for="setorFiltro" class="equip-filter-label">Filtrar por setor</label>
                            <select id="setorFiltro" name="setor">
                                <option value="">Todos os setores</option>
                                <?php foreach ($setores_unicos as $setor_item): ?>
                                    <option value="<?php echo htmlspecialchars($setor_item); ?>" <?php echo $filtro_setor === $setor_item ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($setor_item); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <button type="submit" class="btn-secondary">Aplicar</button>
                            <a href="equipamentos_admin.php" class="btn-secondary">Limpar</a>
                        </div>
                    </form>

                    <div style="overflow-x:auto;">
                        <table class="equip-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Setor / Local</th>
                                    <th>Equipamento</th>
                                    <th>Categoria padrão</th>
                                    <th>Marca / Modelo</th>
                                    <th>Potência</th>
                                    <th>Preventiva</th>
                                    <th>Status</th>
                                    <th>Ação</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($equipamentos)): ?>
                                    <tr>
                                        <td colspan="9" class="equip-empty-note">Nenhum equipamento cadastrado.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($equipamentos as $eq): ?>
                                        <?php
                                            $alerta = calcular_alerta_preventivo($eq);
                                            $classe_alerta = 'alerta-ok';
                                            $texto_alerta = 'No prazo';
                                            if ($alerta['nivel'] === 'atrasado') {
                                                $classe_alerta = 'alerta-atrasado';
                                                $texto_alerta = 'Atrasado ' . abs($alerta['dias_restantes']) . ' dia(s)';
                                            } elseif ($alerta['nivel'] === 'urgente') {
                                                $classe_alerta = 'alerta-urgente';
                                                $texto_alerta = 'Vence em ' . $alerta['dias_restantes'] . ' dia(s)';
                                            } elseif ($alerta['nivel'] === 'atencao') {
                                                $classe_alerta = 'alerta-atencao';
                                                $texto_alerta = 'Próximo (' . $alerta['dias_restantes'] . ' dias)';
                                            } else {
                                                $texto_alerta = 'Vence em ' . $alerta['dias_restantes'] . ' dia(s)';
                                            }
                                        ?>
                                        <tr>
                                            <td>#<?php echo intval($eq['id']); ?></td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($eq['setor'] ?? '-'); ?></strong><br>
                                                <small><?php echo htmlspecialchars($eq['local'] ?? '-'); ?></small>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($eq['nome'] ?? '-'); ?></strong><br>
                                                <small><?php echo htmlspecialchars($eq['tipo'] ?? '-'); ?></small>
                                            </td>
                                            <td>
                                                <small><?php echo htmlspecialchars($eq['categoria_padrao_servico'] ?? '-'); ?></small>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($eq['marca'] ?? '-'); ?><br>
                                                <small><?php echo htmlspecialchars($eq['modelo'] ?? '-'); ?></small>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($eq['potencia'] ?? '-'); ?><br>
                                                <small><?php echo htmlspecialchars(($eq['capacidade_btu'] ?? '') !== '' ? ($eq['capacidade_btu'] . ' BTU') : '-'); ?></small>
                                            </td>
                                            <td>
                                                <small>Base: <?php echo htmlspecialchars($alerta['data_base']); ?></small><br>
                                                <small>Venc: <?php echo htmlspecialchars($alerta['data_vencimento']); ?></small><br>
                                                <span class="alerta-preventiva <?php echo $classe_alerta; ?>"><?php echo htmlspecialchars($texto_alerta); ?></span>
                                            </td>
                                            <td>
                                                <?php $status = $eq['status'] ?? 'ativo'; ?>
                                                <span class="equip-status status-<?php echo htmlspecialchars($status); ?>"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $status))); ?></span>
                                            </td>
                                            <td>
                                                <a href="equipamentos_admin.php?editar=<?php echo intval($eq['id']); ?>" class="btn-secondary table-action-link">Editar / Histórico</a>
                                                <form method="POST" onsubmit="return confirm('Excluir este equipamento do inventário?');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                                    <input type="hidden" name="acao" value="excluir_equipamento">
                                                    <input type="hidden" name="equipamento_id" value="<?php echo intval($eq['id']); ?>">
                                                    <button type="submit" class="btn-secondary btn-danger-soft">Excluir</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </main>
    </div>
    <script src="js/app-mobile.js"></script>
</body>
</html>


