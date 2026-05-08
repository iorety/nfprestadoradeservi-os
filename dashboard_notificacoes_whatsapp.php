<?php
/**
 * DASHBOARD DE MONITORAMENTO - NOTIFICAÇÕES WHATSAPP
 * 
 * Visualiza estatísticas, histórico e status em tempo real
 */

require_once 'includes/auth_local.php';
require_once 'includes/notificacoes_whatsapp_clientes.php';

verificar_login();

// Apenas admins podem acessar
if (!eh_admin()) {
    header('Location: index.php');
    exit();
}

$stats = obter_stats_notificacoes_whatsapp(7);
$historico = obter_notificacoes_cliente(null, 7);
$filtro_numero = $_GET['numero'] ?? null;

if ($filtro_numero) {
    $historico = obter_notificacoes_cliente($filtro_numero, 7);
}

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Notificações WhatsApp</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .dashboard {
            padding: 20px;
            max-width: 1200px;
            margin: 0 auto;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }

        .stat-card.success {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
        }

        .stat-card.warning {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }

        .stat-card h3 {
            margin: 0;
            font-size: 14px;
            opacity: 0.9;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .stat-card .number {
            font-size: 48px;
            font-weight: bold;
            margin: 10px 0;
        }

        .stat-card .percentage {
            font-size: 12px;
            opacity: 0.8;
        }

        .filter-section {
            background: #f5f5f5;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .filter-section form {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .filter-section input {
            flex: 1;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            max-width: 300px;
        }

        .table-container {
            overflow-x: auto;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            background: #33475b;
            color: white;
            padding: 12px;
            text-align: left;
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        td {
            padding: 12px;
            border-bottom: 1px solid #f0f0f0;
        }

        tr:hover {
            background: #f9f9f9;
        }

        .status-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-success {
            background: #d4edda;
            color: #155724;
        }

        .status-failure {
            background: #f8d7da;
            color: #721c24;
        }

        .type-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
        }

        .type-criacao {
            background: #e3f2fd;
            color: #1976d2;
        }

        .type-aceite {
            background: #f3e5f5;
            color: #7b1fa2;
        }

        .type-concluido {
            background: #e8f5e9;
            color: #388e3c;
        }

        .type-outros {
            background: #fff3e0;
            color: #e65100;
        }

        .empty-state {
            text-align: center;
            padding: 40px;
            color: #999;
        }

        .empty-state svg {
            width: 80px;
            height: 80px;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .btn-group {
            display: flex;
            gap: 10px;
        }

        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-primary {
            background: #667eea;
            color: white;
        }

        .btn-primary:hover {
            background: #5568d3;
        }

        .btn-secondary {
            background: #f5f5f5;
            color: #333;
            border: 1px solid #ddd;
        }

        .btn-secondary:hover {
            background: #e0e0e0;
        }

        .chart-container {
            background: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #f0f0f0;
        }

        .header h1 {
            margin: 0;
            font-size: 28px;
            color: #33475b;
        }

        .last-update {
            font-size: 13px;
            color: #999;
            margin-top: 5px;
        }

        .refresh-btn {
            background: #667eea;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
        }

        .refresh-btn:hover {
            background: #5568d3;
        }

        .tipo-column {
            max-width: 150px;
        }

        .telefone-column {
            max-width: 140px;
        }

        .mensagem-column {
            max-width: 250px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .pagination {
            display: flex;
            justify-content: center;
            gap: 5px;
            margin-top: 20px;
            padding: 20px;
        }

        .pagination a, .pagination span {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            text-decoration: none;
            color: #667eea;
        }

        .pagination a:hover {
            background: #667eea;
            color: white;
        }

        .pagination .active {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }
    </style>
</head>
<body>
    <div class="dashboard">
        <div class="header">
            <div>
                <h1><div class="header-logo"><div class="header-logo-bg"><span class="header-logo-nf">NF</span></div><div class="header-logo-bolt">⚡</div><div class="header-logo-line"></div></div> Dashboard - Notificações WhatsApp</h1>
                <div class="last-update">Última atualização: <?php echo date('d/m/Y H:i:s'); ?></div>
            </div>
            <button class="refresh-btn" onclick="location.reload()">🔄 Atualizar</button>
        </div>

        <!-- CARDS DE ESTATÍSTICAS -->
        <div class="stats-grid">
            <div class="stat-card success">
                <h3>Total Enviado</h3>
                <div class="number"><?php echo $stats['total']; ?></div>
                <div class="percentage">últimos 7 dias</div>
            </div>

            <div class="stat-card success">
                <h3>Entregues</h3>
                <div class="number"><?php echo $stats['sucesso']; ?></div>
                <div class="percentage">✅ Sucesso</div>
            </div>

            <div class="stat-card warning">
                <h3>Falhados</h3>
                <div class="number"><?php echo $stats['falha']; ?></div>
                <div class="percentage">❌ Erro</div>
            </div>

            <div class="stat-card">
                <h3>Taxa de Sucesso</h3>
                <div class="number"><?php echo $stats['taxa_sucesso']; ?></div>
                <div class="percentage">entrega bem-sucedida</div>
            </div>
        </div>

        <!-- TIPOS DE NOTIFICAÇÃO -->
        <div class="chart-container">
            <h2>📬 Notificações por Tipo</h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-top: 20px;">
                <?php foreach (($stats['por_tipo'] ?? []) as $tipo => $quantidade): ?>
                    <div style="background: #f5f5f5; padding: 15px; border-radius: 8px; text-align: center;">
                        <div style="font-size: 24px; font-weight: bold; color: #667eea;"><?php echo $quantidade; ?></div>
                        <div style="font-size: 13px; color: #666; margin-top: 5px; text-transform: capitalize;">
                            <?php
                                $tipos = [
                                    'criacao' => '✅ Criação',
                                    'aceite' => '🚀 Aceite',
                                    'concluido' => '✨ Conclusão'
                                ];
                                echo $tipos[$tipo] ?? ucfirst($tipo);
                            ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- FILTRO -->
        <div class="filter-section">
            <form method="GET" action="">
                <input type="text" name="numero" placeholder="Filtrar por número de telefone..." value="<?php echo htmlspecialchars($filtro_numero ?? ''); ?>">
                <button type="submit" class="btn btn-primary">🔍 Buscar</button>
                <?php if ($filtro_numero): ?>
                    <a href="?" class="btn btn-secondary">✕ Limpar</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- TABELA DE HISTÓRICO -->
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th style="width: 120px;">Data/Hora</th>
                        <th style="width: 100px;">Tipo</th>
                        <th style="width: 140px;">Telefone</th>
                        <th style="width: 150px;">Cliente</th>
                        <th style="width: 200px;">Mensagem</th>
                        <th style="width: 80px;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($historico) > 0): ?>
                        <?php foreach ($historico as $registro): ?>
                            <tr>
                                <td>
                                    <span style="font-size: 12px; color: #999;">
                                        <?php echo date('d/m H:i', strtotime($registro['timestamp'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php
                                        $tipo_class = 'type-' . ($registro['tipo'] ?? 'outros');
                                        $tipo_label = [
                                            'criacao' => '✅ Criação',
                                            'aceite' => '🚀 Aceite',
                                            'concluido' => '✨ Conclusão',
                                            'whatsapp_client' => '📱 Cliente',
                                            'whatsapp_lote' => '📤 Lote'
                                        ][$registro['tipo']] ?? 'Outro';
                                    ?>
                                    <span class="type-badge <?php echo $tipo_class; ?>">
                                        <?php echo $tipo_label; ?>
                                    </span>
                                </td>
                                <td>
                                    <span style="font-family: monospace; font-size: 12px;">
                                        <?php echo htmlspecialchars($registro['numero'] ?? 'N/A'); ?>
                                    </span>
                                </td>
                                <td>
                                    <span style="font-size: 13px;">
                                        <?php echo htmlspecialchars($registro['nome_cliente'] ?? 'N/A'); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="mensagem-column" title="<?php echo htmlspecialchars($registro['mensagem'] ?? ''); ?>">
                                        <?php echo htmlspecialchars(substr($registro['mensagem'] ?? '', 0, 50)); ?>...
                                    </span>
                                </td>
                                <td>
                                    <?php if ($registro['sucesso']): ?>
                                        <span class="status-badge status-success">✅ Entregue</span>
                                    <?php else: ?>
                                        <span class="status-badge status-failure">❌ Falhou</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="empty-state">
                                <div>
                                    📭 Nenhum registro encontrado
                                </div>
                                <?php if ($filtro_numero): ?>
                                    <div style="font-size: 12px; margin-top: 10px;">
                                        Tente outro número para filtrar
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- INFORMAÇÕES DO SISTEMA -->
        <div class="chart-container" style="margin-top: 30px;">
            <h2>ℹ️ Informações do Sistema</h2>
            <table style="font-size: 13px;">
                <tr>
                    <td style="width: 200px; color: #666;"><strong>Período de Dados:</strong></td>
                    <td><?php echo $stats['periodo']; ?></td>
                </tr>
                <tr>
                    <td style="color: #666;"><strong>Data Inicial:</strong></td>
                    <td><?php echo $stats['data_inicio']; ?></td>
                </tr>
                <tr>
                    <td style="color: #666;"><strong>Arquivo de Dados:</strong></td>
                    <td><code>data/whatsapp_clientes_historico.json</code></td>
                </tr>
                <tr>
                    <td style="color: #666;"><strong>Arquivo de Logs:</strong></td>
                    <td><code>data/whatsapp_api.log</code></td>
                </tr>
                <tr>
                    <td style="color: #666;"><strong>API:</strong></td>
                    <td>WhatsApp Cloud API (Meta Official)</td>
                </tr>
                <tr>
                    <td style="color: #666;"><strong>Documentação:</strong></td>
                    <td><a href="API_WHATSAPP_DOCUMENTACAO.md" target="_blank" style="color: #667eea; text-decoration: none;">API_WHATSAPP_DOCUMENTACAO.md</a></td>
                </tr>
            </table>
        </div>

        <!-- AÇÕES RÁPIDAS -->
        <div class="chart-container" style="margin-top: 30px; text-align: center;">
            <h2>⚡ Ações Rápidas</h2>
            <div class="btn-group" style="justify-content: center; margin-top: 20px;">
                <button class="btn btn-primary" onclick="verificarConexao()">Testing Conexão</button>
                <a href="teste_api_whatsapp_simples.php" target="_blank" class="btn btn-secondary">🧪 Executar Teste</a>
                <a href="iluminacao_publica.php" class="btn btn-secondary">💡 Nova Solicitação</a>
            </div>
        </div>
    </div>

    <script>
        function verificarConexao() {
            fetch('/sistema_chamados/api/whatsapp.php/conexao')
                .then(r => r.json())
                .then(data => {
                    if (data.conectado) {
                        alert('✅ WhatsApp Cloud API: Conectado\n\n' + data.status);
                    } else {
                        alert('⚠️ WhatsApp Cloud API: Desconectado\n\n' + data.status);
                    }
                })
                .catch(e => alert('❌ Erro ao verificar conexão: ' + e.message));
        }

        // Auto-refresh a cada 5 minutos
        setTimeout(() => {
            // location.reload();
        }, 5 * 60 * 1000);
    </script>
</body>
</html>

