<?php
require_once 'includes/auth_local.php';

verificar_login();

// Verificar se é admin
if (!eh_admin()) {
    header("Location: index.php");
    exit();
}

$usuario_nome = $_SESSION['usuario_nome'];
$sucesso = '';
$erro = '';

function indice_especialidade_case_insensitive($lista, $valor) {
    $valor_normalizado = mb_strtolower(trim((string)$valor));
    if ($valor_normalizado === '') {
        return null;
    }

    foreach ($lista as $indice => $item) {
        if (mb_strtolower(trim((string)$item)) === $valor_normalizado) {
            return $indice;
        }
    }

    return null;
}

// Carregar prestadores (persistentes em data/prestadores.json)
$prestadores_local = carregar_prestadores();
$especialidades_disponiveis = obter_especialidades_prestadores_configuradas();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_post = $_POST['csrf_token'] ?? '';
    if (!is_string($csrf_post) || !hash_equals($csrf_token, $csrf_post)) {
        http_response_code(403);
        exit('Requisição inválida.');
    }
    $acao = sanitizar($_POST['acao'] ?? '');

    if ($acao === 'adicionar_especialidade') {
        $nova_especialidade = sanitizar($_POST['especialidade_nova'] ?? '');
        if ($nova_especialidade === '') {
            $erro = "Informe o nome da especialidade.";
        } elseif (indice_especialidade_case_insensitive($especialidades_disponiveis, $nova_especialidade) !== null) {
            $erro = "Essa especialidade já existe.";
        } else {
            $especialidades_disponiveis[] = $nova_especialidade;
            $resultado = atualizar_configuracao_especialidades_prestadores($especialidades_disponiveis);
            if ($resultado['ok']) {
                $especialidades_disponiveis = $resultado['especialidades_prestadores'];
                $sucesso = "✅ Especialidade adicionada com sucesso!";
                $_POST = [];
            } else {
                $erro = $resultado['erro'] ?? 'Não foi possível adicionar a especialidade.';
            }
        }
    }

    if ($acao === 'editar_especialidade') {
        $especialidade_atual = sanitizar($_POST['especialidade_atual'] ?? '');
        $especialidade_nova = sanitizar($_POST['especialidade_novo_nome'] ?? '');

        $indice_atual = indice_especialidade_case_insensitive($especialidades_disponiveis, $especialidade_atual);
        $indice_novo = indice_especialidade_case_insensitive($especialidades_disponiveis, $especialidade_nova);

        if ($indice_atual === null) {
            $erro = "Especialidade original não encontrada.";
        } elseif ($especialidade_nova === '') {
            $erro = "Informe o novo nome da especialidade.";
        } elseif ($indice_novo !== null && $indice_novo !== $indice_atual) {
            $erro = "Já existe outra especialidade com esse nome.";
        } else {
            $especialidades_disponiveis[$indice_atual] = $especialidade_nova;
            $resultado = atualizar_configuracao_especialidades_prestadores($especialidades_disponiveis);

            if (!$resultado['ok']) {
                $erro = $resultado['erro'] ?? 'Não foi possível editar a especialidade.';
            } else {
                $especialidades_disponiveis = $resultado['especialidades_prestadores'];

                $total_atualizados = 0;
                foreach ($prestadores_local as &$prestador_item) {
                    if (mb_strtolower(trim((string)($prestador_item['especialidade'] ?? ''))) === mb_strtolower($especialidade_atual)) {
                        $prestador_item['especialidade'] = $especialidade_nova;
                        $total_atualizados++;
                    }
                }
                unset($prestador_item);

                if ($total_atualizados > 0) {
                    salvar_prestadores($prestadores_local);
                }

                $sucesso = "✅ Especialidade editada com sucesso! Prestadores atualizados: {$total_atualizados}.";
                $_POST = [];
            }
        }
    }

    if ($acao === 'excluir_especialidade') {
        $especialidade_excluir = sanitizar($_POST['especialidade_excluir'] ?? '');
        $indice_excluir = indice_especialidade_case_insensitive($especialidades_disponiveis, $especialidade_excluir);

        if ($indice_excluir === null) {
            $erro = "Especialidade não encontrada.";
        } else {
            $em_uso = 0;
            foreach ($prestadores_local as $prestador_item) {
                if (mb_strtolower(trim((string)($prestador_item['especialidade'] ?? ''))) === mb_strtolower($especialidade_excluir)) {
                    $em_uso++;
                }
            }

            if ($em_uso > 0) {
                $erro = "Não é possível excluir. Existem {$em_uso} prestador(es) usando essa especialidade.";
            } else {
                unset($especialidades_disponiveis[$indice_excluir]);
                $especialidades_disponiveis = array_values($especialidades_disponiveis);
                $resultado = atualizar_configuracao_especialidades_prestadores($especialidades_disponiveis);

                if ($resultado['ok']) {
                    $especialidades_disponiveis = $resultado['especialidades_prestadores'];
                    $sucesso = "✅ Especialidade excluída com sucesso!";
                    $_POST = [];
                } else {
                    $erro = $resultado['erro'] ?? 'Não foi possível excluir a especialidade.';
                }
            }
        }
    }

    if ($acao === 'criar_prestador') {
        $nome = sanitizar($_POST['nome'] ?? '');
        $email = sanitizar($_POST['email'] ?? '');
        $telefone = sanitizar($_POST['telefone'] ?? '');
        $especialidade = sanitizar($_POST['especialidade'] ?? '');
        $senha = $_POST['senha'] ?? '';
        $confirmar_senha = $_POST['confirmar_senha'] ?? '';

        // Validações
        if (empty($nome) || empty($email) || empty($telefone) || empty($especialidade) || empty($senha) || empty($confirmar_senha)) {
            $erro = "Todos os campos são obrigatórios!";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erro = "Email inválido!";
        } elseif (strlen($senha) < 6) {
            $erro = "A senha deve ter no mínimo 6 caracteres.";
        } elseif ($senha !== $confirmar_senha) {
            $erro = "As senhas informadas não conferem.";
        } elseif (indice_especialidade_case_insensitive($especialidades_disponiveis, $especialidade) === null) {
            $erro = "Selecione uma especialidade válida da lista.";
        } else {
            // Verificar se email já existe nos prestadores cadastrados
            $email_existe = false;
            foreach ($prestadores_local as $p) {
                if ($p['email'] === $email) {
                    $email_existe = true;
                    break;
                }
            }

            if ($email_existe) {
                $erro = "Este email já está registrado!";
            } else {
                // Criar novo prestador
                $novo_id = 1;
                if (!empty($prestadores_local)) {
                    $ids = array_column($prestadores_local, 'id');
                    $novo_id = max($ids) + 1;
                }

                $novo_prestador = [
                    'id' => $novo_id,
                    'nome' => $nome,
                    'email' => $email,
                    'senha' => password_hash($senha, PASSWORD_BCRYPT),
                    'telefone' => $telefone,
                    'especialidade' => $especialidade,
                    'tipo' => 'prestador'
                ];

                $prestadores_local[] = $novo_prestador;
                salvar_prestadores($prestadores_local);

                $sucesso = "✅ Prestador criado com sucesso!";
                $_POST = [];
            }
        }
    }
}

// Lista de prestadores carregada do arquivo
$todos_prestadores = $prestadores_local;

$uso_especialidades = [];
foreach ($todos_prestadores as $prestador_item) {
    $chave = mb_strtolower(trim((string)($prestador_item['especialidade'] ?? '')));
    if ($chave === '') {
        continue;
    }
    $uso_especialidades[$chave] = ($uso_especialidades[$chave] ?? 0) + 1;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerenciar Prestadores - Solicitação de Serviços Nova⚡Fase</title>
    <link rel="stylesheet" href="css/style.css">
    <!-- Dark mode consolidado em style.css -->
    <link rel="stylesheet" href="css/app-mobile.css">
    <style>
        .admin-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px;
        }
        
        .admin-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        
        .admin-header h2 {
            margin: 0;
        }
        
        .btn-back {
            background: #667eea;
            color: white;
            text-decoration: none;
            padding: 10px 20px;
            border-radius: 5px;
        }
        
        .btn-back:hover {
            background: #764ba2;
        }
        
        .admin-content {
            display: grid;
            grid-template-columns: 1fr 1.5fr;
            gap: 20px;
        }
        
        .form-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }
        
        .prestadores-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }
        
        .form-card h3 {
            margin-top: 0;
            margin-bottom: 20px;
            color: #333;
            border-bottom: 2px solid #667eea;
            padding-bottom: 10px;
        }
        
        .prestadores-card h3 {
            margin-top: 0;
            margin-bottom: 20px;
            color: #333;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #555;
            font-size: 14px;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
            box-sizing: border-box;
        }
        
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 5px rgba(102, 126, 234, 0.3);
        }
        
        .form-button {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 5px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s;
        }
        
        .form-button:hover {
            transform: translateY(-2px);
        }
        
        .sucesso {
            background: #d4edda;
            color: #155724;
            padding: 12px;
            border-radius: 5px;
            border: 1px solid #c3e6cb;
            margin-bottom: 15px;
        }
        
        .erro {
            background: #f8d7da;
            color: #721c24;
            padding: 12px;
            border-radius: 5px;
            border: 1px solid #f5c6cb;
            margin-bottom: 15px;
        }
        
        .prestadores-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }
        
        .prestadores-table th {
            background: #f5f5f5;
            padding: 10px;
            text-align: left;
            font-weight: 600;
            border-bottom: 2px solid #ddd;
            color: #333;
        }
        
        .prestadores-table td {
            padding: 10px;
            border-bottom: 1px solid #eee;
        }
        
        .prestadores-table tr:hover {
            background: #f9f9f9;
        }
        
        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
        }
        
        .badge-novo {
            background: #fff3cd;
            color: #856404;
        }
        
        .badge-ativo {
            background: #d4edda;
            color: #155724;
        }
        
        .info-box {
            background: #e7f3ff;
            border-left: 4px solid #2196F3;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 15px;
            font-size: 13px;
            color: #555;
        }
        
        .info-box code {
            background: white;
            padding: 2px 6px;
            border-radius: 3px;
            font-family: monospace;
        }

        .field-helper {
            display: block;
            margin-top: 6px;
            font-size: 12px;
            color: #5f6b7a;
        }

        .specialties-box {
            margin-top: 15px;
        }

        .specialties-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 10px;
        }

        .specialties-header h4 {
            margin: 0;
            font-size: 15px;
        }

        .specialties-form-inline {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
            margin-bottom: 10px;
        }

        .specialties-input {
            flex: 1;
            min-width: 200px;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 8px 10px;
            font-size: 13px;
            background: #fff;
            color: #222;
        }

        .btn-mini {
            border: none;
            border-radius: 6px;
            padding: 7px 10px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            color: #fff;
            background: #667eea;
        }

        .btn-mini.danger {
            background: #dc2626;
        }

        .btn-mini.secondary {
            background: #475569;
        }

        .btn-mini:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .specialties-table {
            margin-top: 8px;
        }

        .specialties-table td {
            vertical-align: middle;
        }

        .usage-pill {
            display: inline-block;
            border-radius: 999px;
            padding: 2px 8px;
            font-size: 11px;
            font-weight: 700;
            background: #e2e8f0;
            color: #334155;
        }

        .info-box-title {
            color: #1565c0;
        }

        [data-theme="dark"] .form-card,
        [data-theme="dark"] .prestadores-card {
            background: rgba(18, 18, 18, 0.96);
            box-shadow: 0 18px 42px rgba(0, 0, 0, 0.38);
        }

        [data-theme="dark"] .form-card h3,
        [data-theme="dark"] .prestadores-card h3,
        [data-theme="dark"] .prestadores-table th,
        [data-theme="dark"] .prestadores-table td,
        [data-theme="dark"] .form-group label {
            color: #f3f4f6;
        }

        [data-theme="dark"] .prestadores-table th {
            background: rgba(255, 255, 255, 0.06);
            border-bottom-color: rgba(255, 255, 255, 0.12);
        }

        [data-theme="dark"] .prestadores-table td {
            border-bottom-color: rgba(255, 255, 255, 0.08);
        }

        [data-theme="dark"] .prestadores-table tr:hover {
            background: rgba(255, 255, 255, 0.04);
        }

        [data-theme="dark"] .info-box {
            background: rgba(33, 150, 243, 0.14);
            color: #dbeafe;
            border-left-color: #60a5fa;
        }

        [data-theme="dark"] .info-box code {
            background: rgba(255, 255, 255, 0.08);
            color: #f9fafb;
        }

        [data-theme="dark"] .field-helper {
            color: #cbd5e1;
        }

        [data-theme="dark"] .info-box-title {
            color: #93c5fd;
        }

        [data-theme="dark"] .specialties-input {
            background: rgba(255, 255, 255, 0.04);
            border-color: rgba(255, 255, 255, 0.14);
            color: #f3f4f6;
        }

        [data-theme="dark"] .usage-pill {
            background: rgba(148, 163, 184, 0.2);
            color: #cbd5e1;
        }
        
        @media (max-width: 900px) {
            .admin-content {
                grid-template-columns: 1fr;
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
        
        <div class="admin-container">
            <div class="admin-header">
                <h2>🔧 Gerenciar Prestadores de Serviço</h2>
                <a href="admin_local.php" class="btn-back">← Voltar</a>
            </div>
            
            <div class="admin-content">
                <!-- CARD 1: Formulário de Criação de Prestador -->
                <div class="form-card" id="criar-prestador">
                    <h3>➕ Cadastrar Novo Prestador</h3>
                    
                    <!-- Informações sobre prestadores -->
                    <div class="info-box">
                        <strong class="info-box-title">🔧 Sobre Prestadores:</strong><br>
                        <div style="margin-top: 8px; font-size: 12px;">
                            ✓ Recebem notificações de chamados<br>
                            ✓ Podem aceitar/recusar trabalhos<br>
                            ✓ Registram antes/depois com fotos<br>
                            ✓ Acesso exclusivo aos seus chamados
                        </div>
                    </div>
                    
                    <?php if (!empty($sucesso)): ?>
                        <div class="sucesso">✅ <?php echo $sucesso; ?></div>
                    <?php endif; ?>
                    
                    <?php if (!empty($erro)): ?>
                        <div class="erro">❌ <?php echo $erro; ?></div>
                    <?php endif; ?>
                    
                    <form method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="acao" value="criar_prestador">
                        
                        <div class="form-group">
                            <label for="nome">📝 Nome Completo *</label>
                            <input type="text" id="nome" name="nome" required placeholder="Ex: João Técnico">
                            <small class="field-helper">Nome profissional do prestador</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="email">📧 Email *</label>
                            <input type="email" id="email" name="email" required placeholder="Ex: joao@prestador.com">
                            <small class="field-helper">Email único para identificação</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="telefone">📞 Telefone *</label>
                            <input type="tel" id="telefone" name="telefone" required placeholder="Ex: (11) 99999-9999">
                            <small class="field-helper">Número para contato</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="especialidade">🎯 Especialidade *</label>
                            <select id="especialidade" name="especialidade" required>
                                <option value="">-- Selecione uma especialidade --</option>
                                <?php foreach ($especialidades_disponiveis as $esp_item): ?>
                                    <option value="<?php echo htmlspecialchars($esp_item); ?>" <?php echo (($_POST['especialidade'] ?? '') === $esp_item) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($esp_item); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="field-helper">Área de atuação do prestador</small>
                        </div>

                        <div class="form-group">
                            <label for="senha">🔐 Senha inicial *</label>
                            <input type="password" id="senha" name="senha" required minlength="6" placeholder="Mínimo 6 caracteres">
                            <small class="field-helper">O prestador usará esta senha no primeiro acesso</small>
                        </div>

                        <div class="form-group">
                            <label for="confirmar_senha">🔐 Confirmar senha *</label>
                            <input type="password" id="confirmar_senha" name="confirmar_senha" required minlength="6" placeholder="Repita a senha">
                            <small class="field-helper">Confirmação para evitar erro de digitação</small>
                        </div>
                        
                        <button type="submit" class="form-button">🚀 Cadastrar Prestador</button>
                    </form>
                </div>
                
                <!-- CARD 2: Lista de Prestadores -->
                <div class="prestadores-card">
                    <h3>👥 Prestadores Cadastrados</h3>
                    
                    <div class="info-box">
                        Total: <strong><?php echo count($todos_prestadores); ?> prestador(es)</strong>
                    </div>
                    
                    <table class="prestadores-table">
                        <thead>
                            <tr>
                                <th>Nome</th>
                                <th>Email</th>
                                <th>Telefone</th>
                                <th>Especialidade</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($todos_prestadores as $p): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($p['nome']); ?></td>
                                    <td><?php echo htmlspecialchars($p['email']); ?></td>
                                    <td><?php echo htmlspecialchars($p['telefone']); ?></td>
                                    <td><?php echo htmlspecialchars($p['especialidade']); ?></td>
                                    <td>
                                        <span class="badge badge-ativo">✓ Persistente</span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <div class="info-box" style="margin-top: 15px;">
                        <strong>ℹ️ Nota:</strong> Os prestadores criados aqui são salvos em <code>data/prestadores.json</code> e permanecem disponíveis após logout.
                    </div>

                    <div class="info-box specialties-box">
                        <div class="specialties-header">
                            <h4>⚙️ Gerenciar Especialidades</h4>
                            <span class="admin-muted">Total: <?php echo count($especialidades_disponiveis); ?></span>
                        </div>

                        <form method="POST" class="specialties-form-inline">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="acao" value="adicionar_especialidade">
                            <input type="text" name="especialidade_nova" class="specialties-input" placeholder="Nova especialidade" required>
                            <button type="submit" class="btn-mini">Adicionar</button>
                        </form>

                        <table class="prestadores-table specialties-table">
                            <thead>
                                <tr>
                                    <th>Especialidade</th>
                                    <th>Em Uso</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($especialidades_disponiveis as $esp_item): ?>
                                    <?php $uso = $uso_especialidades[mb_strtolower($esp_item)] ?? 0; ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($esp_item); ?></td>
                                        <td><span class="usage-pill"><?php echo intval($uso); ?></span></td>
                                        <td>
                                            <form method="POST" class="specialties-form-inline" style="margin: 0;">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="acao" value="editar_especialidade">
                                                <input type="hidden" name="especialidade_atual" value="<?php echo htmlspecialchars($esp_item); ?>">
                                                <input type="text" name="especialidade_novo_nome" value="<?php echo htmlspecialchars($esp_item); ?>" class="specialties-input" required>
                                                <button type="submit" class="btn-mini secondary">Salvar</button>
                                            </form>
                                            <form method="POST" class="specialties-form-inline" style="margin: 6px 0 0 0;">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="acao" value="excluir_especialidade">
                                                <input type="hidden" name="especialidade_excluir" value="<?php echo htmlspecialchars($esp_item); ?>">
                                                <button type="submit" class="btn-mini danger" <?php echo $uso > 0 ? 'disabled' : ''; ?> onclick="return confirm('Confirma exclusão da especialidade selecionada?');">Excluir</button>
                                                <?php if ($uso > 0): ?>
                                                    <span class="admin-muted">Remova dos prestadores antes de excluir</span>
                                                <?php endif; ?>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Theme Manager Script -->
    <script src="js/theme-manager.js"></script>
    <script src="js/app-mobile.js"></script>
</body>
</html>




