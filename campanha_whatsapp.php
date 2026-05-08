<?php
/**
 * CAMPANHA EM LOTE - ENVIO PARA MÚLTIPLOS CLIENTES
 * 
 * Interface para criar e enviar campanhas de notificação WhatsApp
 */

require_once 'includes/auth_local.php';
require_once 'includes/notificacoes_whatsapp_clientes.php';

verificar_login();

// Apenas admins
if (!eh_admin()) {
    header('Location: index.php');
    exit();
}

$mensagem_resultado = '';
$tipo_resultado = '';
$resumo_campanha = null;

// ============================================
// PROCESSAR ENVIO DE CAMPANHA
// ============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['acao'] === 'enviar_campanha') {
    $nome_campanha = trim($_POST['nome_campanha'] ?? '');
    $tipo_notificacao = trim($_POST['tipo'] ?? '');
    $mensagem = trim($_POST['mensagem'] ?? '');
    $clientes_json = $_POST['clientes'] ?? '[]';
    
    // Validações
    if (!$nome_campanha) {
        $mensagem_resultado = 'Nome da campanha é obrigatório';
        $tipo_resultado = 'erro';
    } elseif (!$tipo_notificacao) {
        $mensagem_resultado = 'Tipo de notificação é obrigatório';
        $tipo_resultado = 'erro';
    } elseif (!$mensagem) {
        $mensagem_resultado = 'Mensagem é obrigatória';
        $tipo_resultado = 'erro';
    } else {
        $clientes = json_decode($clientes_json, true) ?? [];
        
        if (count($clientes) === 0) {
            $mensagem_resultado = 'Selecione pelo menos 1 cliente';
            $tipo_resultado = 'erro';
        } else {
            // Enviar campanha
            $resumo_campanha = enviar_notificacao_whatsapp_lote(
                $clientes,
                $mensagem,
                $nome_campanha
            );
            
            $mensagem_resultado = sprintf(
                '✅ Campanha enviada! %d de %d mensagens entregues com sucesso',
                $resumo_campanha['sucesso'],
                $resumo_campanha['total']
            );
            $tipo_resultado = 'sucesso';
        }
    }
}

// ============================================
// CARREGAR CLIENTES CADASTRADOS
// ============================================

$clientes_disponiveis = [];

// TODO: Integrar com banco de dados real
// Por enquanto, usar array estático para exemplo
$clientes_disponiveis = [
    ['numero' => '11987654321', 'nome' => 'João Silva', 'email' => 'joao@example.com'],
    ['numero' => '11987654322', 'nome' => 'Maria Santos', 'email' => 'maria@example.com'],
    ['numero' => '11987654323', 'nome' => 'Pedro Costa', 'email' => 'pedro@example.com'],
    ['numero' => '11987654324', 'nome' => 'Ana Oliveira', 'email' => 'ana@example.com'],
    ['numero' => '11987654325', 'nome' => 'Carlos Mendes', 'email' => 'carlos@example.com'],
];

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Campanha WhatsApp - Envio em Lote</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .container {
            max-width: 1000px;
            margin: 30px auto;
            padding: 0 20px;
        }

        .header {
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #f0f0f0;
        }

        .header h1 {
            margin: 0;
            color: #33475b;
            font-size: 28px;
        }

        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: none;
        }

        .alert.show {
            display: block;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .form-section {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            margin-bottom: 25px;
        }

        .form-section h2 {
            margin-top: 0;
            color: #33475b;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
            font-size: 14px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
            font-family: inherit;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .clientes-list {
            background: #f9f9f9;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            max-height: 400px;
            overflow-y: auto;
            padding: 15px;
        }

        .cliente-item {
            display: flex;
            align-items: center;
            padding: 12px;
            background: white;
            border: 1px solid #f0f0f0;
            border-radius: 5px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: all 0.3s;
        }

        .cliente-item:hover {
            background: #f5f5f5;
            border-color: #667eea;
        }

        .cliente-item input[type="checkbox"] {
            width: auto;
            margin-right: 12px;
            cursor: pointer;
        }

        .cliente-info {
            flex: 1;
        }

        .cliente-nome {
            font-weight: 600;
            color: #333;
        }

        .cliente-telefone {
            font-size: 12px;
            color: #999;
            font-family: monospace;
        }

        .selected-count {
            background: #667eea;
            color: white;
            padding: 8px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            display: inline-block;
            margin-top: 15px;
        }

        .btn-group {
            display: flex;
            gap: 10px;
            margin-top: 25px;
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 5px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-primary {
            background: #667eea;
            color: white;
            flex: 1;
        }

        .btn-primary:hover {
            background: #5568d3;
        }

        .btn-primary:disabled {
            background: #ccc;
            cursor: not-allowed;
        }

        .btn-secondary {
            background: #f5f5f5;
            color: #333;
            border: 1px solid #ddd;
        }

        .btn-secondary:hover {
            background: #e0e0e0;
        }

        .template-buttons {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 10px;
            margin-top: 10px;
        }

        .template-btn {
            padding: 10px;
            border: 1px solid #ddd;
            background: white;
            border-radius: 5px;
            cursor: pointer;
            font-size: 12px;
            transition: all 0.3s;
        }

        .template-btn:hover {
            border-color: #667eea;
            background: #f5f7ff;
            color: #667eea;
        }

        .resultado {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .resultado-item {
            padding: 12px;
            background: #f9f9f9;
            border: 1px solid #f0f0f0;
            border-radius: 5px;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .resultado-status {
            font-weight: 600;
        }

        .resultado-status.sucesso {
            color: #28a745;
        }

        .resultado-status.erro {
            color: #dc3545;
        }

        .progress-bar {
            width: 100%;
            height: 30px;
            background: #e0e0e0;
            border-radius: 5px;
            overflow: hidden;
            margin: 15px 0;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
            width: 0%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 12px;
            transition: width 0.3s;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-top: 20px;
        }

        .stat {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 8px;
            text-align: center;
        }

        .stat.success {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
        }

        .stat.error {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }

        .stat-value {
            font-size: 32px;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 12px;
            opacity: 0.9;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><div class="header-logo"><div class="header-logo-bg"><span class="header-logo-nf">NF</span></div><div class="header-logo-bolt">⚡</div><div class="header-logo-line"></div></div> Campanha WhatsApp - Envio em Lote</h1>
            <p style="color: #999; margin: 10px 0 0 0;">Envie notificações para múltiplos clientes de uma vez</p>
        </div>

        <!-- ALERTA -->
        <?php if ($mensagem_resultado): ?>
            <div class="alert show alert-<?php echo $tipo_resultado; ?>">
                <?php echo htmlspecialchars($mensagem_resultado); ?>
            </div>
        <?php endif; ?>

        <!-- RESULTADO DA CAMPANHA -->
        <?php if ($resumo_campanha): ?>
            <div class="resultado">
                <h2>📊 Resultado da Campanha</h2>

                <div class="progress-bar">
                    <div class="progress-fill success" style="width: <?php echo round(($resumo_campanha['sucesso'] / $resumo_campanha['total']) * 100); ?>%;">
                        <?php echo round(($resumo_campanha['sucesso'] / $resumo_campanha['total']) * 100); ?>%
                    </div>
                </div>

                <div class="stats-grid">
                    <div class="stat">
                        <div class="stat-value"><?php echo $resumo_campanha['total']; ?></div>
                        <div class="stat-label">Total</div>
                    </div>
                    <div class="stat success">
                        <div class="stat-value"><?php echo $resumo_campanha['sucesso']; ?></div>
                        <div class="stat-label">Entregues</div>
                    </div>
                    <div class="stat error">
                        <div class="stat-value"><?php echo $resumo_campanha['falha']; ?></div>
                        <div class="stat-label">Falhados</div>
                    </div>
                </div>

                <h3 style="margin-top: 25px;">📋 Detalhes:</h3>
                <?php foreach ($resumo_campanha['detalhes'] as $detalhe): ?>
                    <div class="resultado-item">
                        <div>
                            <strong><?php echo htmlspecialchars($detalhe['numero']); ?></strong>
                            <div style="font-size: 12px; color: #999;">
                                <?php echo htmlspecialchars($detalhe['nome'] ?? 'Cliente'); ?>
                            </div>
                        </div>
                        <div class="resultado-status <?php echo $detalhe['sucesso'] ? 'sucesso' : 'erro'; ?>">
                            <?php echo $detalhe['sucesso'] ? '✅ OK' : '❌ Erro'; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div style="margin-top: 20px; text-align: center;">
                    <button class="btn btn-primary" onclick="location.reload();">🔄 Nova Campanha</button>
                </div>
            </div>
        <?php else: ?>
            <!-- FORMULÁRIO DE CAMPANHA -->
            <form method="POST" action="">
                <input type="hidden" name="acao" value="enviar_campanha">

                <!-- INFORMAÇÕES DA CAMPANHA -->
                <div class="form-section">
                    <h2>📝 Informações da Campanha</h2>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="nome_campanha">Nome da Campanha</label>
                            <input type="text" id="nome_campanha" name="nome_campanha" placeholder="Ex: Campanha_Abril_2026" required>
                        </div>

                        <div class="form-group">
                            <label for="tipo">Tipo de Notificação</label>
                            <select id="tipo" name="tipo" required>
                                <option value="">Selecione um tipo...</option>
                                <option value="criacao">✅ Criação de Solicitação</option>
                                <option value="aceite">🚀 Aceite de Solicitação</option>
                                <option value="concluido">✨ Conclusão de Solicitação</option>
                                <option value="outros">📬 Outros</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- MENSAGEM -->
                <div class="form-section">
                    <h2>💬 Mensagem</h2>

                    <div class="form-group">
                        <label for="mensagem">Texto da Mensagem</label>
                        <textarea id="mensagem" name="mensagem" placeholder="Digite a mensagem que será enviada para os clientes..." required></textarea>
                        <small style="color: #999; display: block; margin-top: 5px;">
                            <strong>Dicas:</strong> Use emojis para destacar, mantenha a mensagem concisa e clara
                        </small>
                    </div>

                    <div class="form-group">
                        <label>Templates Rápidos</label>
                        <div class="template-buttons">
                            <button type="button" class="template-btn" onclick="setTemplate('✅ Olá! Sua solicitação foi registrada com sucesso. Você será notificado em breve sobre o andamento.')">
                                Criação
                            </button>
                            <button type="button" class="template-btn" onclick="setTemplate('🚀 Boa notícia! Sua solicitação foi aceita e em breve será iniciado o atendimento.')">
                                Aceite
                            </button>
                            <button type="button" class="template-btn" onclick="setTemplate('✨ Excelente! Sua solicitação foi concluída com sucesso. Obrigado por nos escolher!')">
                                Conclusão
                            </button>
                        </div>
                    </div>
                </div>

                <!-- SELEÇÃO DE CLIENTES -->
                <div class="form-section">
                    <h2>👥 Selecionar Clientes (<?php echo count($clientes_disponiveis); ?> disponíveis)</h2>

                    <div class="clientes-list">
                        <?php foreach ($clientes_disponiveis as $cliente): ?>
                            <label class="cliente-item">
                                <input type="checkbox" class="cliente-check" data-cliente='<?php echo json_encode($cliente); ?>'>
                                <div class="cliente-info">
                                    <div class="cliente-nome"><?php echo htmlspecialchars($cliente['nome']); ?></div>
                                    <div class="cliente-telefone"><?php echo htmlspecialchars($cliente['numero']); ?></div>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div>
                        <button type="button" class="btn btn-secondary" style="margin-top: 10px;" onclick="selecionarTodos()">
                            ✓ Selecionar Todos
                        </button>
                        <button type="button" class="btn btn-secondary" style="margin-top: 10px; margin-left: 5px;" onclick="desSelecionarTodos()">
                            ✕ Desselecionar Todos
                        </button>
                    </div>

                    <div class="selected-count" id="contador">
                        Nenhum cliente selecionado
                    </div>

                    <input type="hidden" id="clientes" name="clientes" value="[]">
                </div>

                <!-- BOTÕES DE AÇÃO -->
                <div class="btn-group">
                    <button type="submit" class="btn btn-primary">📤 Enviar Campanha</button>
                    <a href="index.php" class="btn btn-secondary">← Voltar</a>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <script>
        function setTemplate(texto) {
            document.getElementById('mensagem').value = texto;
            document.getElementById('mensagem').focus();
        }

        function selecionarTodos() {
            document.querySelectorAll('.cliente-check').forEach(cb => cb.checked = true);
            atualizarSelecionados();
        }

        function desSelecionarTodos() {
            document.querySelectorAll('.cliente-check').forEach(cb => cb.checked = false);
            atualizarSelecionados();
        }

        function atualizarSelecionados() {
            const checkboxes = document.querySelectorAll('.cliente-check:checked');
            const contador = document.getElementById('contador');
            const inputClientes = document.getElementById('clientes');

            const clientes = [];
            checkboxes.forEach(cb => {
                clientes.push(JSON.parse(cb.dataset.cliente));
            });

            inputClientes.value = JSON.stringify(clientes);

            if (clientes.length === 0) {
                contador.textContent = 'Nenhum cliente selecionado';
            } else if (clientes.length === 1) {
                contador.textContent = '1 cliente selecionado';
            } else {
                contador.textContent = clientes.length + ' clientes selecionados';
            }
        }

        // Atualizar quando checkboxes mudarem
        document.querySelectorAll('.cliente-check').forEach(cb => {
            cb.addEventListener('change', atualizarSelecionados);
        });

        // Inicializar
        atualizarSelecionados();
    </script>
</body>
</html>

