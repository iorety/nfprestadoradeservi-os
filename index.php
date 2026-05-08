<?php
require_once 'includes/auth_local.php';
require_once 'includes/email_local.php';

// Verificar login
verificar_login();

// Variáveis de sessão
$usuario_id = $_SESSION['usuario_id'];
$usuario_nome = $_SESSION['usuario_nome'];
$eh_admin = eh_admin();
$sucesso_senha = '';
$erro_senha = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = sanitizar($_POST['acao'] ?? '');

    if ($acao === 'alterar_minha_senha') {
        $csrf_post = $_POST['csrf_token'] ?? '';
        if (!is_string($csrf_post) || !hash_equals($csrf_token, $csrf_post)) {
            $erro_senha = 'Token de segurança inválido. Atualize a página e tente novamente.';
        } else {
            $resultado_senha = alterar_senha_conta_logada(
                $_SESSION['usuario_id'] ?? 0,
                $_SESSION['usuario_tipo'] ?? 'usuario',
                $_POST['senha_atual'] ?? '',
                $_POST['nova_senha'] ?? '',
                $_POST['confirmar_nova_senha'] ?? ''
            );

            if (!empty($resultado_senha['ok'])) {
                $sucesso_senha = 'Senha alterada com sucesso!';
            } else {
                $erro_senha = $resultado_senha['erro'] ?? 'Não foi possível alterar a senha.';
            }
        }
    }
}

// Contar notificações para prestadores
$notificacoes_pendentes = 0;
if (eh_prestador()) {
    $notificacoes_pendentes = contar_notificacoes_pendentes($usuario_id);
}

// Filtros
$filtro_status = $_GET['status'] ?? 'todos';
$filtro_prioridade = $_GET['prioridade'] ?? 'todos';
$busca = trim($_GET['q'] ?? '');
$ordenacao = $_GET['ordenar'] ?? 'recentes';
$filtro_sla = $_GET['sla'] ?? 'todos';
$filtro_origem = $_GET['origem'] ?? 'todas';

function url_index_com_filtros($estado_atual, $atualizacoes = [], $remover = []) {
    $params = $estado_atual;

    foreach ($atualizacoes as $chave => $valor) {
        $params[$chave] = $valor;
    }

    foreach ($remover as $chave) {
        unset($params[$chave]);
    }

    $defaults = [
        'status' => 'todos',
        'prioridade' => 'todos',
        'q' => '',
        'ordenar' => 'recentes',
        'sla' => 'todos',
        'origem' => 'todas',
    ];

    foreach ($defaults as $chave => $padrao) {
        if (!isset($params[$chave]) || $params[$chave] === $padrao) {
            unset($params[$chave]);
        }
    }

    $query = http_build_query($params);
    return 'index.php' . ($query !== '' ? '?' . $query : '');
}

function prazo_sla_horas($prioridade) {
    $mapa = [
        'critica' => 4,
        'alta' => 8,
        'media' => 24,
        'baixa' => 72
    ];

    return $mapa[$prioridade] ?? 24;
}

function calcular_data_limite_sla($chamado) {
    $prioridade = $chamado['priority'] ?? 'media';
    $base = strtotime($chamado['data_criacao'] ?? 'now');
    $horas = prazo_sla_horas($prioridade);
    return $base + ($horas * 3600);
}

function obter_status_sla($chamado) {
    $status = $chamado['status'] ?? 'aberto';
    if (in_array($status, ['resolvido', 'fechado'], true)) {
        return 'concluido';
    }

    $agora = time();
    $limite = calcular_data_limite_sla($chamado);
    $restante = $limite - $agora;

    if ($restante < 0) {
        return 'vencido';
    }

    if ($restante <= 4 * 3600) {
        return 'urgente';
    }

    return 'normal';
}

function peso_prioridade($prioridade) {
    $mapa = [
        'critica' => 4,
        'alta' => 3,
        'media' => 2,
        'baixa' => 1
    ];

    return $mapa[$prioridade] ?? 0;
}

function data_base_preventiva_dashboard($equipamento) {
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

function alerta_preventiva_dashboard($equipamento) {
    $periodicidade = max(1, intval($equipamento['periodicidade_preventiva_dias'] ?? 90));
    $base = data_base_preventiva_dashboard($equipamento);
    $vencimento = strtotime('+' . $periodicidade . ' days', strtotime($base));
    $hoje = strtotime(date('Y-m-d'));
    $dias = (int)floor(($vencimento - $hoje) / 86400);

    $nivel = 'ok';
    if ($dias < 0) {
        $nivel = 'atrasado';
    } elseif ($dias <= 7) {
        $nivel = 'urgente';
    }

    return [
        'nivel' => $nivel,
        'dias' => $dias,
        'vencimento' => date('Y-m-d', $vencimento),
    ];
}

// Obter chamados
$todos_chamados = obter_chamados();

// Aplicar filtros
$chamados = $todos_chamados;

if ($filtro_status !== 'todos') {
    $chamados = array_filter($chamados, function($c) use ($filtro_status) {
        return $c['status'] === $filtro_status;
    });
}

if ($filtro_prioridade !== 'todos') {
    $chamados = array_filter($chamados, function($c) use ($filtro_prioridade) {
        return $c['priority'] === $filtro_prioridade;
    });
}

if ($busca !== '') {
    $termo = mb_strtolower($busca);
    $chamados = array_filter($chamados, function($c) use ($termo) {
        $id = (string)($c['id'] ?? '');
        $titulo = mb_strtolower($c['titulo'] ?? '');
        $descricao = mb_strtolower($c['descricao'] ?? '');
        $categoria = mb_strtolower($c['categoria'] ?? '');
        $prestador = mb_strtolower($c['prestador_nome'] ?? '');
        $equipamento = mb_strtolower($c['equipamento_nome'] ?? '');
        $equipamento_setor = mb_strtolower($c['equipamento_setor'] ?? '');

        return str_contains($id, $termo)
            || str_contains($titulo, $termo)
            || str_contains($descricao, $termo)
            || str_contains($categoria, $termo)
            || str_contains($prestador, $termo)
            || str_contains($equipamento, $termo)
            || str_contains($equipamento_setor, $termo);
    });
}

if ($filtro_sla !== 'todos') {
    $chamados = array_filter($chamados, function($c) use ($filtro_sla) {
        return obter_status_sla($c) === $filtro_sla;
    });
}

if ($filtro_origem !== 'todas') {
    $chamados = array_filter($chamados, function($c) use ($filtro_origem) {
        $origem = $c['origem'] ?? 'interna';
        if ($filtro_origem === 'publico_iluminacao') {
            return $origem === 'publico_iluminacao';
        }

        if ($filtro_origem === 'interna') {
            return $origem !== 'publico_iluminacao';
        }

        return true;
    });
}

if ($ordenacao === 'antigos') {
    usort($chamados, function($a, $b) {
        return strtotime($a['data_criacao']) - strtotime($b['data_criacao']);
    });
} elseif ($ordenacao === 'prioridade') {
    usort($chamados, function($a, $b) {
        $pesoB = peso_prioridade($b['priority'] ?? 'media');
        $pesoA = peso_prioridade($a['priority'] ?? 'media');
        if ($pesoB !== $pesoA) {
            return $pesoB - $pesoA;
        }
        return strtotime($b['data_criacao']) - strtotime($a['data_criacao']);
    });
}

$metricas = [
    'total' => count($todos_chamados),
    'vencido' => 0,
    'urgente' => 0,
    'concluido' => 0,
    'abertos_ativos' => 0,
];

foreach ($todos_chamados as $item) {
    $sla = obter_status_sla($item);
    if (isset($metricas[$sla])) {
        $metricas[$sla]++;
    }

    if (!in_array($item['status'], ['resolvido', 'fechado'], true)) {
        $metricas['abertos_ativos']++;
    }
}

// Contar chamados por status
$contadores = ['aberto' => 0, 'em_andamento' => 0, 'resolvido' => 0, 'fechado' => 0];
foreach ($todos_chamados as $c) {
    if (isset($contadores[$c['status']])) {
        $contadores[$c['status']]++;
    }
}

$contadores_origem = ['todas' => count($todos_chamados), 'interna' => 0, 'publico_iluminacao' => 0];
foreach ($todos_chamados as $c) {
    if (($c['origem'] ?? 'interna') === 'publico_iluminacao') {
        $contadores_origem['publico_iluminacao']++;
    } else {
        $contadores_origem['interna']++;
    }
}

$alertas_equipamentos = [];
$resumo_alertas_equip = ['atrasado' => 0, 'urgente' => 0];

if ($eh_admin) {
    $equipamentos_dashboard = obter_equipamentos();
    foreach ($equipamentos_dashboard as $eq) {
        $alerta_eq = alerta_preventiva_dashboard($eq);
        if (in_array($alerta_eq['nivel'], ['atrasado', 'urgente'], true)) {
            $alertas_equipamentos[] = [
                'id' => $eq['id'] ?? 0,
                'nome' => $eq['nome'] ?? 'Equipamento',
                'setor' => $eq['setor'] ?? '-',
                'vencimento' => $alerta_eq['vencimento'],
                'dias' => $alerta_eq['dias'],
                'nivel' => $alerta_eq['nivel'],
            ];
            $resumo_alertas_equip[$alerta_eq['nivel']]++;
        }

        if ($alerta_eq['nivel'] === 'atrasado') {
            $eq_id = intval($eq['id'] ?? 0);
            if ($eq_id > 0 && deve_enviar_alerta_equipamento_hoje($eq_id, 'atrasado')) {
                notificar_admins_alerta_manutencao($eq, $alerta_eq['dias'], $alerta_eq['vencimento']);
                registrar_envio_alerta_equipamento($eq_id, 'atrasado', $alerta_eq['dias'], $alerta_eq['vencimento']);
            }
        }
    }

    usort($alertas_equipamentos, function($a, $b) {
        return $a['dias'] <=> $b['dias'];
    });
}

$estado_filtros = [
    'status' => $filtro_status,
    'prioridade' => $filtro_prioridade,
    'q' => $busca,
    'ordenar' => $ordenacao,
    'sla' => $filtro_sla,
    'origem' => $filtro_origem,
];

$filtros_ativos = [];
if ($filtro_status !== 'todos') {
    $filtros_ativos[] = ['rotulo' => 'Status: ' . obterStatusPT($filtro_status), 'chave' => 'status'];
}
if ($filtro_prioridade !== 'todos') {
    $filtros_ativos[] = ['rotulo' => 'Prioridade: ' . obterPrioridadePT($filtro_prioridade), 'chave' => 'prioridade'];
}
if ($filtro_sla !== 'todos') {
    $sla_rotulos = [
        'normal' => 'SLA no prazo',
        'urgente' => 'SLA urgente',
        'vencido' => 'SLA vencido',
        'concluido' => 'SLA concluído',
    ];
    $filtros_ativos[] = ['rotulo' => $sla_rotulos[$filtro_sla] ?? 'SLA: ' . $filtro_sla, 'chave' => 'sla'];
}
if ($ordenacao !== 'recentes') {
    $ord_rotulos = [
        'antigos' => 'Ordenação: mais antigos',
        'prioridade' => 'Ordenação: maior prioridade',
    ];
    $filtros_ativos[] = ['rotulo' => $ord_rotulos[$ordenacao] ?? 'Ordenação personalizada', 'chave' => 'ordenar'];
}
if ($busca !== '') {
    $filtros_ativos[] = ['rotulo' => 'Busca: "' . $busca . '"', 'chave' => 'q'];
}
if ($filtro_origem !== 'todas') {
    $origem_rotulos = [
        'interna' => 'Origem: interno',
        'publico_iluminacao' => 'Origem: público iluminação',
    ];
    $filtros_ativos[] = ['rotulo' => $origem_rotulos[$filtro_origem] ?? 'Origem personalizada', 'chave' => 'origem'];
}

$sla_no_prazo = max(0, $metricas['total'] - $metricas['urgente'] - $metricas['vencido'] - $metricas['concluido']);

$busca_sugestoes = [];
foreach ($todos_chamados as $item) {
    foreach (['titulo', 'categoria', 'equipamento_nome', 'equipamento_setor'] as $campo) {
        $valor = trim((string)($item[$campo] ?? ''));
        if ($valor === '') {
            continue;
        }

        $chave = mb_strtolower($valor);
        if (!isset($busca_sugestoes[$chave])) {
            $busca_sugestoes[$chave] = $valor;
        }

        if (count($busca_sugestoes) >= 10) {
            break 2;
        }
    }
}

$url_sla_urgente = url_index_com_filtros($estado_filtros, ['sla' => 'urgente']);
$url_sla_vencido = url_index_com_filtros($estado_filtros, ['sla' => 'vencido']);
$url_sla_prazo = url_index_com_filtros($estado_filtros, ['sla' => 'normal']);
$url_sla_concluido = url_index_com_filtros($estado_filtros, ['sla' => 'concluido']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#6366f1">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Nova Fase">
    <link rel="manifest" href="manifest.json">
    <link rel="apple-touch-icon" href="icons/icon-192.png">
    <title>Solicitação de Serviços Nova⚡Fase</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app-mobile.css">
    <style>
        .password-modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.65);
            z-index: 1200;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }

        .password-modal.active {
            display: flex;
        }

        .password-modal-card {
            width: min(540px, 100%);
            background: #ffffff;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 18px 40px rgba(0, 0, 0, 0.25);
        }

        [data-theme="dark"] .password-modal-card {
            background: rgba(17, 24, 39, 0.96);
            color: #f3f4f6;
            border: 1px solid rgba(148, 163, 184, 0.25);
        }

        .password-modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 10px;
        }

        .password-modal-close {
            border: none;
            background: transparent;
            font-size: 22px;
            cursor: pointer;
            color: #64748b;
        }

        .password-form-grid {
            display: grid;
            gap: 10px;
            margin-top: 12px;
        }

        .password-form-grid label {
            font-weight: 600;
        }

        .password-form-grid input {
            width: 100%;
            padding: 10px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
        }

        .password-input-wrap {
            position: relative;
        }

        .password-input-wrap input {
            padding-right: 46px;
        }

        .password-toggle {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            border: 1px solid #cbd5e1;
            background: #ffffff;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            width: 32px;
            height: 32px;
        }

        [data-theme="dark"] .password-toggle {
            background: rgba(17, 24, 39, 0.96);
            color: #f3f4f6;
            border-color: rgba(148, 163, 184, 0.35);
        }
    </style>
</head>
<body data-user-type="<?php echo htmlspecialchars($_SESSION['usuario_tipo'] ?? 'usuario'); ?>">
    <a href="#main-content" class="skip-link">Pular para o conteúdo principal</a>
    <div class="container">
        <!-- Header -->
        <header class="header" role="banner">
            <div class="header-content">
                <h1><div class="header-logo"><div class="header-logo-bg"><span class="header-logo-nf">NF</span></div><div class="header-logo-bolt">⚡</div><div class="header-logo-line"></div></div> <span class="title-nova">Nova</span><span class="title-fase">Fase</span></h1>
                <nav class="user-info" role="navigation" aria-label="Menu do usuário">
                    <span class="user-name" aria-label="Usuário logado: <?php echo htmlspecialchars($usuario_nome); ?>">
                        👤 <?php echo htmlspecialchars($usuario_nome); ?>
                    </span>
                    <button class="theme-toggle" onclick="event.preventDefault(); window.themeManager.toggle();" aria-label="Alternar tema escuro/claro">
                        <span class="theme-toggle-icon" aria-hidden="true">🌙</span>
                    </button>
                    <a href="logout_local.php" class="btn-logout" aria-label="Fazer logout">
                        Sair
                    </a>
                </nav>
            </div>
        </header>

        <div class="mobile-action-bar" aria-label="Atalhos rápidos no celular">
            <a href="novo_chamado.php" class="mobile-action-btn primary">+ Chamado</a>
            <button type="button" id="mobileFilterToggle" class="mobile-action-btn">Filtros</button>
            <button type="button" id="mobileSearchFocus" class="mobile-action-btn">Busca</button>
        </div>
        
        <!-- Main Content -->
        <main class="content" id="main-content">
            <!-- Seção de Boas-Vindas para Usuários Leigos -->
            <section class="welcome-section">
                <div class="welcome-content">
                    <h1>Olá, <?php echo htmlspecialchars($usuario_nome); ?>! 👋</h1>
                    <p>Bem-vindo ao Solicitação de Serviços Nova⚡Fase. Aqui você pode facilmente reportar problemas e acompanhar soluções.</p>
                    <div class="quick-actions">
                        <a href="novo_chamado.php" class="quick-action-btn primary" data-tooltip="Clique aqui para criar um novo chamado">
                            📝 Novo Chamado
                        </a>
                        <?php if ($eh_admin): ?>
                            <a href="admin_local.php" class="quick-action-btn" data-tooltip="Gerenciar usuários e configurações do sistema">
                                ⚙️ Administração
                            </a>
                            <a href="iluminacao_publica_admin.php" class="quick-action-btn" data-tooltip="Acompanhar chamados vindos do canal público de iluminação">
                                💡 Iluminação Pública
                            </a>
                            <a href="equipamentos_admin.php" class="quick-action-btn" data-tooltip="Cadastrar equipamentos por setor e controlar dados técnicos">
                                🧰 Equipamentos
                            </a>
                            <a href="notificacoes_celular_admin.php" class="quick-action-btn" data-tooltip="Acompanhar histórico e status das notificações de celular">
                                📱 Notificações
                            </a>
                            <a href="relatorios_avancados.php" class="quick-action-btn" data-tooltip="Relatórios com gráficos, filtros por período e exportação CSV/PDF">
                                📊 Relatórios
                            </a>
                            <a href="gestao_equipes.php" class="quick-action-btn" data-tooltip="Gestão de equipes, atribuição de chamados e controle de SLA">
                                👥 Equipes
                            </a>
                            <a href="agenda_manutencao.php" class="quick-action-btn" data-tooltip="Calendário de manutenções preventivas e programadas">
                                📅 Agenda
                            </a>
                            <a href="painel_publico.php" class="quick-action-btn" data-tooltip="Painel público com status dos serviços em tempo real">
                                🌐 Painel Público
                            </a>
                        <?php endif; ?>
                        <?php if (eh_prestador()): ?>
                            <a href="meus_chamados_prestador.php" class="quick-action-btn" data-tooltip="Ver chamados atribuídos a você">
                                📋 Meus Chamados
                                <?php if ($notificacoes_pendentes > 0): ?>
                                    <span class="notification-badge"><?php echo $notificacoes_pendentes; ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endif; ?>
                        <?php if (!eh_prestador()): ?>
                            <button type="button" class="quick-action-btn" id="abrirModalSenha" data-tooltip="Alterar sua senha de acesso">
                                🔐 Alterar Senha
                            </button>
                        <?php endif; ?>
                        <button class="quick-action-btn" onclick="showInfo('Use os filtros laterais para encontrar chamados específicos')" data-tooltip="Aprenda a usar os filtros">
                            ❓ Ajuda
                        </button>
                    </div>

                    <?php if (!eh_prestador() && $sucesso_senha !== ''): ?>
                        <div class="sucesso" style="margin-top: 12px;">✅ <?php echo htmlspecialchars($sucesso_senha); ?></div>
                    <?php endif; ?>

                    <?php if (!eh_prestador() && $erro_senha !== ''): ?>
                        <div class="erro" style="margin-top: 12px;">❌ <?php echo htmlspecialchars($erro_senha); ?></div>
                    <?php endif; ?>
                </div>
            </section>

            <?php if (!eh_prestador()): ?>
                <div id="modalSenhaConta" class="password-modal" aria-hidden="true">
                    <div class="password-modal-card" role="dialog" aria-modal="true" aria-labelledby="tituloModalSenhaConta">
                        <div class="password-modal-header">
                            <h3 id="tituloModalSenhaConta" style="margin: 0;">Alterar Minha Senha</h3>
                            <button type="button" class="password-modal-close" id="fecharModalSenha" aria-label="Fechar">&times;</button>
                        </div>

                        <form method="POST" class="password-form-grid">
                            <input type="hidden" name="acao" value="alterar_minha_senha">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

                            <label for="senha_atual">Senha atual</label>
                            <div class="password-input-wrap">
                                <input type="password" id="senha_atual" name="senha_atual" required minlength="6" placeholder="Digite sua senha atual">
                                <button type="button" class="password-toggle" data-target="senha_atual" aria-label="Mostrar senha">👁</button>
                            </div>

                            <label for="nova_senha">Nova senha</label>
                            <div class="password-input-wrap">
                                <input type="password" id="nova_senha" name="nova_senha" required minlength="6" placeholder="Mínimo 6 caracteres">
                                <button type="button" class="password-toggle" data-target="nova_senha" aria-label="Mostrar senha">👁</button>
                            </div>

                            <label for="confirmar_nova_senha">Confirmar nova senha</label>
                            <div class="password-input-wrap">
                                <input type="password" id="confirmar_nova_senha" name="confirmar_nova_senha" required minlength="6" placeholder="Repita a nova senha">
                                <button type="button" class="password-toggle" data-target="confirmar_nova_senha" aria-label="Mostrar senha">👁</button>
                            </div>

                            <button type="submit" class="btn-primary" style="max-width: 240px;">Salvar nova senha</button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($eh_admin && !empty($alertas_equipamentos)): ?>
                <section class="equip-alert-section" aria-label="Alertas de manutenção preventiva">
                    <div class="equip-alert-header">
                        <h3>⚠️ Alertas automáticos de equipamentos</h3>
                        <a href="equipamentos_admin.php" class="btn-secondary">Ir para Equipamentos</a>
                    </div>
                    <div class="equip-alert-summary">
                        <span class="alert-chip overdue">Vencidos: <?php echo $resumo_alertas_equip['atrasado']; ?></span>
                        <span class="alert-chip urgent">Urgentes (7 dias): <?php echo $resumo_alertas_equip['urgente']; ?></span>
                    </div>
                    <div class="equip-alert-list">
                        <?php foreach (array_slice($alertas_equipamentos, 0, 6) as $item): ?>
                            <div class="equip-alert-item <?php echo $item['nivel']; ?>">
                                <strong><?php echo htmlspecialchars($item['nome']); ?></strong>
                                <span>Setor: <?php echo htmlspecialchars($item['setor']); ?></span>
                                <span>Vencimento: <?php echo htmlspecialchars(date('d/m/Y', strtotime($item['vencimento']))); ?></span>
                                <span>
                                    <?php if ($item['dias'] < 0): ?>
                                        Atrasado <?php echo abs(intval($item['dias'])); ?> dia(s)
                                    <?php else: ?>
                                        Vence em <?php echo intval($item['dias']); ?> dia(s)
                                    <?php endif; ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Sidebar Amigável -->
            <aside class="sidebar-friendly" id="mobileFiltersPanel" aria-label="Painel de filtros">
                <nav class="menu">
                    <div class="mobile-panel-header">
                        <strong>Filtros e Ações</strong>
                        <button type="button" id="mobileFilterClose" class="btn-secondary">Fechar</button>
                    </div>
                    <div class="sidebar-section">
                        <h3>Ações Rápidas</h3>
                        <a href="novo_chamado.php" class="btn-novo" data-tooltip="Criar um novo chamado para reportar um problema">
                            + Novo Chamado
                        </a>

                        <?php if ($eh_admin): ?>
                            <div class="quick-actions-stack">
                                <a href="admin_local.php#criar-usuario" class="btn-novo btn-accent-purple" data-tooltip="Criar novos usuários no sistema">
                                    👤 Criar Usuário
                                </a>
                                <a href="iluminacao_publica_admin.php" class="btn-novo btn-accent-amber" data-tooltip="Ver chamados públicos de iluminação pública">
                                    💡 Iluminação Pública
                                </a>
                                <a href="admin_local.php" class="btn-novo btn-accent-blue" data-tooltip="Acessar painel administrativo">
                                    ⚙️ Administração
                                </a>
                                <a href="equipamentos_admin.php" class="btn-novo btn-accent-teal" data-tooltip="Cadastrar e controlar equipamentos por setor">
                                    🧰 Equipamentos
                                </a>
                                <a href="notificacoes_celular_admin.php" class="btn-novo btn-accent-purple" data-tooltip="Abrir painel de notificações de celular">
                                    📱 Notificações
                                </a>
                            </div>
                        <?php endif; ?>

                        <?php if (eh_prestador()): ?>
                            <a href="meus_chamados_prestador.php" class="btn-novo btn-accent-amber btn-with-badge" data-tooltip="Ver chamados designados para você">
                                📋 Meus Chamados
                                <?php if ($notificacoes_pendentes > 0): ?>
                                    <span class="notification-badge">
                                        <?php echo $notificacoes_pendentes; ?>
                                    </span>
                                <?php endif; ?>
                            </a>
                        <?php else: ?>
                            <button type="button" id="abrirModalSenhaMobile" class="btn-novo btn-accent-blue" data-tooltip="Alterar sua senha de acesso">
                                🔐 Alterar Senha
                            </button>
                        <?php endif; ?>
                    </div>

                    <div class="sidebar-section">
                        <h3>Filtrar Chamados</h3>
                        <div class="filter-group-friendly">
                            <div class="filter-buttons">
                                <a href="<?php echo htmlspecialchars(url_index_com_filtros($estado_filtros, ['status' => 'todos'])); ?>" class="filter-btn <?php echo $filtro_status === 'todos' ? 'active' : ''; ?>" data-tooltip="Mostrar todos os chamados">
                                    <span>Todos</span>
                                    <span class="count"><?php echo array_sum($contadores); ?></span>
                                </a>
                                <a href="<?php echo htmlspecialchars(url_index_com_filtros($estado_filtros, ['status' => 'aberto'])); ?>" class="filter-btn <?php echo $filtro_status === 'aberto' ? 'active' : ''; ?>" data-tooltip="Mostrar apenas chamados abertos">
                                    <span>Abertos</span>
                                    <span class="count"><?php echo $contadores['aberto'] ?? 0; ?></span>
                                </a>
                                <a href="<?php echo htmlspecialchars(url_index_com_filtros($estado_filtros, ['status' => 'em_andamento'])); ?>" class="filter-btn <?php echo $filtro_status === 'em_andamento' ? 'active' : ''; ?>" data-tooltip="Mostrar chamados em andamento">
                                    <span>Em Andamento</span>
                                    <span class="count"><?php echo $contadores['em_andamento'] ?? 0; ?></span>
                                </a>
                                <a href="<?php echo htmlspecialchars(url_index_com_filtros($estado_filtros, ['status' => 'resolvido'])); ?>" class="filter-btn <?php echo $filtro_status === 'resolvido' ? 'active' : ''; ?>" data-tooltip="Mostrar chamados resolvidos">
                                    <span>Resolvidos</span>
                                    <span class="count"><?php echo $contadores['resolvido'] ?? 0; ?></span>
                                </a>
                                <a href="<?php echo htmlspecialchars(url_index_com_filtros($estado_filtros, ['status' => 'fechado'])); ?>" class="filter-btn <?php echo $filtro_status === 'fechado' ? 'active' : ''; ?>" data-tooltip="Mostrar chamados fechados">
                                    <span>Fechados</span>
                                    <span class="count"><?php echo $contadores['fechado'] ?? 0; ?></span>
                                </a>
                            </div>
                        </div>

                        <div class="filter-group-friendly">
                            <h4 style="margin-bottom: 8px; font-size: 14px;">Por Prioridade</h4>
                            <div class="filter-buttons">
                                <a href="<?php echo htmlspecialchars(url_index_com_filtros($estado_filtros, ['prioridade' => 'todos'])); ?>" class="filter-btn <?php echo $filtro_prioridade === 'todos' ? 'active' : ''; ?>" data-tooltip="Mostrar todas as prioridades">
                                    <span>Todas</span>
                                </a>
                                <a href="<?php echo htmlspecialchars(url_index_com_filtros($estado_filtros, ['prioridade' => 'baixa'])); ?>" class="filter-btn <?php echo $filtro_prioridade === 'baixa' ? 'active' : ''; ?>" data-tooltip="Mostrar chamados de baixa prioridade">
                                    <span>🟢 Baixa</span>
                                </a>
                                <a href="<?php echo htmlspecialchars(url_index_com_filtros($estado_filtros, ['prioridade' => 'media'])); ?>" class="filter-btn <?php echo $filtro_prioridade === 'media' ? 'active' : ''; ?>" data-tooltip="Mostrar chamados de média prioridade">
                                    <span>🟡 Média</span>
                                </a>
                                <a href="<?php echo htmlspecialchars(url_index_com_filtros($estado_filtros, ['prioridade' => 'alta'])); ?>" class="filter-btn <?php echo $filtro_prioridade === 'alta' ? 'active' : ''; ?>" data-tooltip="Mostrar chamados de alta prioridade">
                                    <span>🔴 Alta</span>
                                </a>
                                <a href="<?php echo htmlspecialchars(url_index_com_filtros($estado_filtros, ['prioridade' => 'critica'])); ?>" class="filter-btn <?php echo $filtro_prioridade === 'critica' ? 'active' : ''; ?>" data-tooltip="Mostrar chamados críticos">
                                    <span>⚠️ Crítica</span>
                                </a>
                            </div>
                        </div>

                        <?php if ($eh_admin): ?>
                            <div class="filter-group-friendly">
                                <h4 style="margin-bottom: 8px; font-size: 14px;">Por Origem</h4>
                                <div class="filter-buttons">
                                    <a href="<?php echo htmlspecialchars(url_index_com_filtros($estado_filtros, ['origem' => 'todas'])); ?>" class="filter-btn <?php echo $filtro_origem === 'todas' ? 'active' : ''; ?>">
                                        <span>Todas</span>
                                        <span class="count"><?php echo $contadores_origem['todas']; ?></span>
                                    </a>
                                    <a href="<?php echo htmlspecialchars(url_index_com_filtros($estado_filtros, ['origem' => 'interna'])); ?>" class="filter-btn <?php echo $filtro_origem === 'interna' ? 'active' : ''; ?>">
                                        <span>Internos</span>
                                        <span class="count"><?php echo $contadores_origem['interna']; ?></span>
                                    </a>
                                    <a href="<?php echo htmlspecialchars(url_index_com_filtros($estado_filtros, ['origem' => 'publico_iluminacao'])); ?>" class="filter-btn <?php echo $filtro_origem === 'publico_iluminacao' ? 'active' : ''; ?>">
                                        <span>Iluminação pública</span>
                                        <span class="count"><?php echo $contadores_origem['publico_iluminacao']; ?></span>
                                    </a>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </nav>
            </aside>
            
            <!-- Chamados List -->
            <section class="chamados-list">
                <?php if (empty($chamados)): ?>
                    <div class="vazio">
                        <?php if (!empty($filtros_ativos)): ?>
                            <p>Nenhum chamado encontrado com os filtros atuais.</p>
                            <div style="display:flex; gap:10px; flex-wrap:wrap; justify-content:center; margin-top: 10px;">
                                <a href="index.php" class="btn-secondary">Limpar filtros</a>
                                <a href="novo_chamado.php" class="btn-primary" data-tooltip="Clique para criar um novo chamado">Criar novo chamado</a>
                            </div>
                        <?php else: ?>
                            <p>Você ainda não tem chamados criados.</p>
                            <a href="novo_chamado.php" class="btn-primary" data-tooltip="Clique para criar seu primeiro chamado">Criar um novo chamado</a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="chamados-grid">
                        <?php foreach ($chamados as $chamado): ?>
                            <?php
                                $solicitante_publico = $chamado['solicitante_publico'] ?? [];
                                $search_blob = mb_strtolower(
                                    ($chamado['id'] ?? '') . ' ' .
                                    ($chamado['titulo'] ?? '') . ' ' .
                                    ($chamado['descricao'] ?? '') . ' ' .
                                    ($chamado['categoria'] ?? '') . ' ' .
                                    ($chamado['prestador_nome'] ?? '') . ' ' .
                                    ($chamado['origem'] ?? 'interna') . ' ' .
                                    ($solicitante_publico['nome'] ?? '') . ' ' .
                                    ($solicitante_publico['rua'] ?? '')
                                );
                                $origem_chamado = $chamado['origem'] ?? 'interna';
                            ?>
                            <div class="chamado-card-simple <?php echo $origem_chamado === 'publico_iluminacao' ? 'publico-iluminacao' : ''; ?>" data-tooltip="Clique para ver detalhes completos do chamado" data-search="<?php echo htmlspecialchars($search_blob); ?>">
                                <div class="chamado-status-indicator <?php echo $chamado['status']; ?>"
                                     data-tooltip="Status atual: <?php echo obterStatusPT($chamado['status']); ?>">
                                </div>

                                <?php if ($origem_chamado === 'publico_iluminacao'): ?>
                                    <span class="chamado-origin-badge">Público iluminação</span>
                                <?php endif; ?>

                                <div class="chamado-title">
                                    <a href="ver_chamado.php?id=<?php echo $chamado['id']; ?>">
                                        <?php echo htmlspecialchars(substr($chamado['titulo'], 0, 40)); ?>
                                    </a>
                                </div>

                                <div class="chamado-description">
                                    <?php echo htmlspecialchars(substr($chamado['descricao'], 0, 100)); ?>...
                                </div>

                                <div class="chamado-meta-simple">
                                    <span class="chamado-priority-badge <?php echo $chamado['priority']; ?>"
                                          data-tooltip="Prioridade: <?php echo obterPrioridadePT($chamado['priority']); ?>">
                                        <?php echo obterPrioridadePT($chamado['priority']); ?>
                                    </span>
                                    <small data-tooltip="Data de criação: <?php echo formatarData($chamado['data_criacao']); ?>">
                                        <?php echo formatarData($chamado['data_criacao']); ?>
                                    </small>
                                </div>

                                <?php
                                    $status_sla = obter_status_sla($chamado);
                                    $data_limite_sla = calcular_data_limite_sla($chamado);
                                    $rotulo_sla = 'No prazo';
                                    if ($status_sla === 'urgente') {
                                        $rotulo_sla = 'Urgente';
                                    } elseif ($status_sla === 'vencido') {
                                        $rotulo_sla = 'Vencido';
                                    } elseif ($status_sla === 'concluido') {
                                        $rotulo_sla = 'Concluído';
                                    }
                                ?>
                                <div class="sla-row">
                                    <span class="sla-badge <?php echo $status_sla; ?>">SLA: <?php echo $rotulo_sla; ?></span>
                                    <small>Limite: <?php echo date('d/m/Y H:i', $data_limite_sla); ?></small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>
    
    <!-- Theme Manager Script -->
    <script src="js/theme-manager.js"></script>

    <!-- Melhorias para Usuários Leigos -->
    <script src="js/user-friendly.js"></script>

    <!-- Script de Inicialização -->
    <script>
        // Inicializar funcionalidades quando a página carregar
        document.addEventListener('DOMContentLoaded', function() {
            // Feedback de carregamento inicial
            showLoading('Carregando chamados...');
            setTimeout(() => hideLoading(), 500);

            const cards = document.querySelectorAll('.chamado-card-simple');
            const quickSearch = document.getElementById('q');
            const resultCount = document.getElementById('liveResultCount');
            const clearSearchButton = document.getElementById('clearSearch');
            const chamadosGrid = document.querySelector('.chamados-grid');
            const compactButton = document.getElementById('toggleCompact');
            const saveViewButton = document.getElementById('saveCurrentView');
            const loadViewButton = document.getElementById('loadSavedView');
            const mobileFilterToggle = document.getElementById('mobileFilterToggle');
            const mobileFilterClose = document.getElementById('mobileFilterClose');
            const mobileSearchFocus = document.getElementById('mobileSearchFocus');
            const modalSenhaConta = document.getElementById('modalSenhaConta');
            const abrirModalSenha = document.getElementById('abrirModalSenha');
            const abrirModalSenhaMobile = document.getElementById('abrirModalSenhaMobile');
            const fecharModalSenha = document.getElementById('fecharModalSenha');
            const botoesMostrarSenha = document.querySelectorAll('.password-toggle');

            function toggleModalSenhaConta(abrir) {
                if (!modalSenhaConta) {
                    return;
                }
                modalSenhaConta.classList.toggle('active', !!abrir);
                modalSenhaConta.setAttribute('aria-hidden', abrir ? 'false' : 'true');
            }

            function toggleMobileFilters(forceOpen = null) {
                const shouldOpen = forceOpen === null
                    ? !document.body.classList.contains('mobile-filters-open')
                    : !!forceOpen;

                document.body.classList.toggle('mobile-filters-open', shouldOpen);
            }

            function updateResultCount() {
                if (!resultCount) {
                    return;
                }
                const visible = Array.from(cards).filter(card => card.style.display !== 'none').length;
                resultCount.textContent = `${visible} resultado(s)`;
            }

            function applyLiveFilter() {
                if (!quickSearch) {
                    return;
                }

                const term = quickSearch.value.toLowerCase().trim();
                cards.forEach((card) => {
                    const text = card.getAttribute('data-search') || '';
                    card.style.display = term === '' || text.includes(term) ? '' : 'none';
                });

                updateResultCount();
                updateSearchClearVisibility();
            }

            function updateSearchClearVisibility() {
                if (!clearSearchButton || !quickSearch) {
                    return;
                }
                clearSearchButton.style.visibility = quickSearch.value.trim() === '' ? 'hidden' : 'visible';
            }

            if (quickSearch) {
                let debounce;
                quickSearch.addEventListener('input', () => {
                    clearTimeout(debounce);
                    debounce = setTimeout(applyLiveFilter, 120);
                });

                quickSearch.addEventListener('keydown', (e) => {
                    if (e.key === 'Escape') {
                        quickSearch.value = '';
                        applyLiveFilter();
                    }
                });
            }

            if (clearSearchButton && quickSearch) {
                clearSearchButton.addEventListener('click', () => {
                    quickSearch.value = '';
                    quickSearch.focus();
                    applyLiveFilter();
                });
            }

            if (mobileFilterToggle) {
                mobileFilterToggle.addEventListener('click', () => toggleMobileFilters());
            }

            if (mobileFilterClose) {
                mobileFilterClose.addEventListener('click', () => toggleMobileFilters(false));
            }

            if (mobileSearchFocus && quickSearch) {
                mobileSearchFocus.addEventListener('click', () => {
                    quickSearch.focus();
                    quickSearch.scrollIntoView({ behavior: 'smooth', block: 'center' });
                });
            }

            if (abrirModalSenha) {
                abrirModalSenha.addEventListener('click', () => toggleModalSenhaConta(true));
            }

            if (abrirModalSenhaMobile) {
                abrirModalSenhaMobile.addEventListener('click', () => toggleModalSenhaConta(true));
            }

            if (fecharModalSenha) {
                fecharModalSenha.addEventListener('click', () => toggleModalSenhaConta(false));
            }

            if (modalSenhaConta) {
                modalSenhaConta.addEventListener('click', (e) => {
                    if (e.target === modalSenhaConta) {
                        toggleModalSenhaConta(false);
                    }
                });
            }

            botoesMostrarSenha.forEach((botao) => {
                botao.addEventListener('click', () => {
                    const alvo = document.getElementById(botao.getAttribute('data-target') || '');
                    if (!alvo) {
                        return;
                    }

                    const mostrar = alvo.type === 'password';
                    alvo.type = mostrar ? 'text' : 'password';
                    botao.textContent = mostrar ? '🙈' : '👁';
                    botao.setAttribute('aria-label', mostrar ? 'Ocultar senha' : 'Mostrar senha');
                });
            });

            if (compactButton && chamadosGrid) {
                compactButton.addEventListener('click', () => {
                    chamadosGrid.classList.toggle('compact-mode');
                    const ativo = chamadosGrid.classList.contains('compact-mode');
                    compactButton.textContent = ativo ? 'Modo confortável' : 'Modo compacto';
                    localStorage.setItem('chamados.compactMode', ativo ? '1' : '0');
                });

                const savedCompact = localStorage.getItem('chamados.compactMode') === '1';
                if (savedCompact) {
                    chamadosGrid.classList.add('compact-mode');
                    compactButton.textContent = 'Modo confortável';
                }
            }

            if (saveViewButton) {
                saveViewButton.addEventListener('click', () => {
                    const params = new URLSearchParams(window.location.search);
                    if (quickSearch) {
                        params.set('q', quickSearch.value || '');
                    }
                    localStorage.setItem('chamados.savedView', params.toString());
                    showInfo('Visão atual salva com sucesso.');
                });
            }

            if (loadViewButton) {
                loadViewButton.addEventListener('click', () => {
                    const saved = localStorage.getItem('chamados.savedView');
                    if (!saved) {
                        showInfo('Nenhuma visão salva ainda.');
                        return;
                    }
                    window.location.href = 'index.php?' + saved;
                });
            }

            document.addEventListener('keydown', (e) => {
                if ((e.target.tagName || '').toLowerCase() === 'input' || (e.target.tagName || '').toLowerCase() === 'textarea') {
                    return;
                }

                if (e.key === '/') {
                    e.preventDefault();
                    quickSearch?.focus();
                }

                if (e.key.toLowerCase() === 'n') {
                    window.location.href = 'novo_chamado.php';
                }

                if (e.key.toLowerCase() === 'v') {
                    compactButton?.click();
                }

                if (e.key === 'Escape') {
                    toggleMobileFilters(false);
                    toggleModalSenhaConta(false);
                }
            });

            // Adicionar tooltips explicativos
            const tooltipElements = document.querySelectorAll('[data-tooltip]');
            tooltipElements.forEach(el => {
                el.classList.add('tooltip-friendly');
            });

            // Feedback ao clicar em ações
            document.querySelectorAll('.quick-action-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    if (this.href) {
                        showInfo('Redirecionando...');
                    }
                });
            });

            // Animação de entrada dos cards
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    card.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 100);
            });

            updateResultCount();
            updateSearchClearVisibility();
        });

        // Função auxiliar para mostrar mensagens de ajuda
        function showHelp() {
            showInfo('Use os filtros laterais para encontrar chamados específicos. Clique nos cards para ver detalhes completos.');
        }
    </script>
    <script src="js/pwa-install.js"></script>
    <script src="js/app-mobile.js"></script>
</body>
</html>


