<?php
require_once 'includes/auth_local.php';
require_once 'includes/email_local.php';
require_once 'includes/notificacoes_publico.php';
require_once 'includes/notificacoes_whatsapp_clientes.php';

verificar_login();

if (!eh_admin()) {
    header('Location: index.php');
    exit();
}

// ============================================
// PROCESSAR AÇÕES (Aceitar/Finalizar)
// ============================================

$mensagem_acao = '';
$tipo_mensagem = 'sucesso';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = trim((string)($_POST['acao'] ?? ''));
    $id_chamado = intval($_POST['id_chamado'] ?? 0);
    
    if ($id_chamado > 0) {
        $chamado = obter_chamado($id_chamado);
        
        if ($acao === 'aceitar' && $chamado) {
            // ACEITAR CHAMADO
            $chamados = carregar_chamados();
            foreach ($chamados as &$c) {
                if (intval($c['id'] ?? 0) === $id_chamado) {
                    $c['status'] = 'em_andamento';
                    $c['data_aceite'] = date('Y-m-d H:i:s');
                    $c['prestador_id'] = $_SESSION['usuario_id'] ?? null;
                    $c['data_atualizacao'] = date('Y-m-d H:i:s');
                    $chamado = $c;
                    break;
                }
            }
            salvar_chamados($chamados);
            
            // 📱 Enviar notificação de aceite
            enviar_notificacao_publico($id_chamado, 'aceite', $chamado);
            
            // 📱 Enviar notificação WhatsApp ao CLIENTE
            $telefone_cliente = $chamado['solicitante_publico']['telefone'] ?? '';
            $nome_cliente = $chamado['solicitante_publico']['nome'] ?? 'Cliente';
            if (!empty($telefone_cliente)) {
                $mensagem_whatsapp = construir_mensagem_notificacao('aceite', [
                    'protocolo' => $id_chamado,
                    'prestador_nome' => $_SESSION['usuario_nome'] ?? 'Profissional'
                ]);
                $resultado_wpp = enviar_notificacao_whatsapp_cliente(
                    $telefone_cliente,
                    $mensagem_whatsapp,
                    $nome_cliente,
                    $id_chamado
                );
                
                // Se fallback, notificar admin com link para contatar cliente
                if (isset($resultado_wpp['tipo']) && $resultado_wpp['tipo'] === 'fallback_wame') {
                    require_once 'includes/whatsapp_api.php';
                    $api_wpp = new EvolutionWhatsAppAPI();
                    $api_wpp->notificar_admin(
                        "🚀 *Chamado #{$id_chamado} Aceito*\n\n" .
                        "Cliente: {$nome_cliente}\n" .
                        "Tel: {$telefone_cliente}\n\n" .
                        "📱 Notificar cliente:\n" . $resultado_wpp['link']
                    );
                }
            }
            
            $mensagem_acao = '✅ Chamado aceito! Notificação enviada ao solicitante.';
            $tipo_mensagem = 'sucesso';
            
        } elseif ($acao === 'finalizar' && $chamado) {
            // FINALIZAR CHAMADO
            $chamados = carregar_chamados();
            foreach ($chamados as &$c) {
                if (intval($c['id'] ?? 0) === $id_chamado) {
                    $c['status'] = 'resolvido';
                    $c['data_conclusao'] = date('Y-m-d H:i:s');
                    $c['data_atualizacao'] = date('Y-m-d H:i:s');
                    $chamado = $c;
                    break;
                }
            }
            salvar_chamados($chamados);
            
            // 📱 Enviar notificação de conclusão
            enviar_notificacao_publico($id_chamado, 'concluido', $chamado);
            
            // 📱 Enviar notificação WhatsApp ao CLIENTE
            $telefone_cliente = $chamado['solicitante_publico']['telefone'] ?? '';
            $nome_cliente = $chamado['solicitante_publico']['nome'] ?? 'Cliente';
            if (!empty($telefone_cliente)) {
                $mensagem_whatsapp = construir_mensagem_notificacao('concluido', [
                    'protocolo' => $id_chamado
                ]);
                $resultado_wpp = enviar_notificacao_whatsapp_cliente(
                    $telefone_cliente,
                    $mensagem_whatsapp,
                    $nome_cliente,
                    $id_chamado
                );
                
                // Se fallback, notificar admin com link para contatar cliente
                if (isset($resultado_wpp['tipo']) && $resultado_wpp['tipo'] === 'fallback_wame') {
                    require_once 'includes/whatsapp_api.php';
                    $api_wpp = new EvolutionWhatsAppAPI();
                    $api_wpp->notificar_admin(
                        "✨ *Chamado #{$id_chamado} Finalizado*\n\n" .
                        "Cliente: {$nome_cliente}\n" .
                        "Tel: {$telefone_cliente}\n\n" .
                        "📱 Notificar cliente:\n" . $resultado_wpp['link']
                    );
                }
            }
            
            $mensagem_acao = '✨ Serviço finalizado! Notificação enviada ao solicitante.';
            $tipo_mensagem = 'sucesso';
        }
    }
}

$usuario_nome = $_SESSION['usuario_nome'];
$filtro_status = $_GET['status'] ?? 'todos';
$busca = trim((string)($_GET['q'] ?? ''));

$chamados_publicos = obter_chamados_publicos_iluminacao($filtro_status);

if ($busca !== '') {
    $termo = mb_strtolower($busca);
    $chamados_publicos = array_values(array_filter($chamados_publicos, function ($chamado) use ($termo) {
        $solicitante = $chamado['solicitante_publico'] ?? [];
        $texto = mb_strtolower(
            ($chamado['id'] ?? '') . ' ' .
            ($chamado['titulo'] ?? '') . ' ' .
            ($chamado['descricao'] ?? '') . ' ' .
            ($solicitante['nome'] ?? '') . ' ' .
            ($solicitante['telefone'] ?? '') . ' ' .
            ($solicitante['rua'] ?? '') . ' ' .
            ($solicitante['complemento'] ?? '')
        );

        return str_contains($texto, $termo);
    }));
}

$contadores = ['todos' => count(obter_chamados_publicos_iluminacao('todos')), 'aberto' => 0, 'em_andamento' => 0, 'resolvido' => 0, 'fechado' => 0];
foreach (obter_chamados_publicos_iluminacao('todos') as $chamado) {
    $status = $chamado['status'] ?? 'aberto';
    if (isset($contadores[$status])) {
        $contadores[$status]++;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel de Iluminação Pública - Solicitação de Serviços Nova⚡Fase</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app-mobile.css">
    <style>
        .public-admin-wrap {
            max-width: 1360px;
            margin: 0 auto;
            padding: 28px 20px 42px;
        }

        .public-admin-top {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 16px;
            align-items: start;
            margin-bottom: 20px;
        }

        .public-admin-hero {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.10), rgba(59, 130, 246, 0.12));
            border: 1px solid rgba(245, 158, 11, 0.18);
            border-radius: var(--radius-xl);
            padding: 22px;
            box-shadow: var(--shadow-md);
        }

        .public-admin-hero h2 {
            margin: 0 0 8px;
        }

        .public-admin-hero p {
            margin: 0;
            color: var(--text-secondary);
        }

        .public-admin-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .public-admin-actions a {
            text-decoration: none;
        }

        .public-admin-metrics {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 18px;
        }

        .public-admin-card {
            background: var(--bg-primary);
            border: 1px solid var(--border);
            border-radius: var(--radius-lg);
            padding: 16px;
            box-shadow: var(--shadow-sm);
        }

        .public-admin-card small {
            display: block;
            color: var(--text-secondary);
            text-transform: uppercase;
            font-size: 12px;
            letter-spacing: 0.04em;
            margin-bottom: 8px;
        }

        .public-admin-card strong {
            font-size: 26px;
            color: var(--text-primary);
        }

        .public-admin-filterbar {
            display: grid;
            grid-template-columns: 180px minmax(0, 1fr) auto;
            gap: 12px;
            align-items: end;
            margin-bottom: 18px;
        }

        .public-admin-filterbar label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .public-admin-filterbar input,
        .public-admin-filterbar select {
            width: 100%;
            padding: 12px 14px;
            border-radius: var(--radius-md);
            border: 1px solid var(--border);
            background: var(--bg-primary);
            color: var(--text-primary);
        }

        .public-admin-filterbar input:focus,
        .public-admin-filterbar select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.14);
        }

        .public-admin-table-wrap {
            background: var(--bg-primary);
            border: 1px solid var(--border);
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow-md);
            overflow: hidden;
        }

        .public-admin-table {
            width: 100%;
            border-collapse: collapse;
        }

        .public-admin-table th,
        .public-admin-table td {
            padding: 14px 16px;
            border-bottom: 1px solid var(--border);
            vertical-align: top;
        }

        .public-admin-table th {
            background: var(--bg-secondary);
            color: var(--text-secondary);
            text-transform: uppercase;
            font-size: 12px;
            letter-spacing: 0.04em;
            text-align: left;
        }

        .public-admin-table tr:hover {
            background: rgba(99, 102, 241, 0.04);
        }

        .public-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border-radius: 999px;
            padding: 6px 10px;
            font-size: 11px;
            font-weight: 700;
        }

        .public-badge.origin {
            background: rgba(245, 158, 11, 0.14);
            color: #92400e;
        }

        .public-badge.aberto { background: rgba(245, 158, 11, 0.14); color: #92400e; }
        .public-badge.em_andamento { background: rgba(59, 130, 246, 0.14); color: #1d4ed8; }
        .public-badge.resolvido { background: rgba(16, 185, 129, 0.14); color: #047857; }
        .public-badge.fechado { background: rgba(107, 114, 128, 0.14); color: #374151; }

        .public-admin-empty {
            padding: 30px;
            text-align: center;
            color: var(--text-secondary);
        }

        @media (max-width: 1100px) {
            .public-admin-metrics {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .public-admin-filterbar,
            .public-admin-top {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 820px) {
            .public-admin-table-wrap {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }

            .public-admin-table {
                min-width: 980px;
                font-size: 12px;
            }

            .public-admin-table th,
            .public-admin-table td {
                padding: 8px;
                white-space: nowrap;
            }
        }

        @media (max-width: 480px) {
            .public-admin-metrics {
                grid-template-columns: 1fr 1fr;
                gap: 8px;
            }

            .public-admin-wrap {
                padding: 12px 8px;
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
                    <span class="user-name"><?php echo htmlspecialchars($usuario_nome); ?> (Admin)</span>
                    <button class="theme-toggle" onclick="event.preventDefault(); window.themeManager.toggle();" aria-label="Alternar tema">
                        <span class="theme-toggle-icon" aria-hidden="true">🌙</span>
                    </button>
                    <a href="logout_local.php" class="btn-logout">Sair</a>
                </div>
            </div>
        </header>

        <main class="public-admin-wrap">
            <?php if (!empty($mensagem_acao)): ?>
            <div class="alert alert-<?php echo $tipo_mensagem; ?>">
                <?php echo htmlspecialchars($mensagem_acao); ?>
            </div>
            <?php endif; ?>
            
            <div class="public-admin-top">
                <section class="public-admin-hero">
                    <h2>Painel de Iluminação Pública</h2>
                    <p>Acompanhe os chamados vindos do canal público, com foco em solicitante, telefone, rua, GPS e andamento da equipe.</p>
                </section>
                <div class="public-admin-actions">
                    <a href="consulta_protocolo_publico.php" class="btn-secondary">Consulta pública</a>
                    <a href="iluminacao_publica.php" class="btn-secondary">Abrir página pública</a>
                    <a href="admin_local.php" class="btn-secondary">Voltar ao admin</a>
                </div>
            </div>

            <section class="public-admin-metrics">
                <div class="public-admin-card"><small>Total</small><strong><?php echo $contadores['todos']; ?></strong></div>
                <div class="public-admin-card"><small>Abertos</small><strong><?php echo $contadores['aberto']; ?></strong></div>
                <div class="public-admin-card"><small>Em andamento</small><strong><?php echo $contadores['em_andamento']; ?></strong></div>
                <div class="public-admin-card"><small>Resolvidos</small><strong><?php echo $contadores['resolvido']; ?></strong></div>
                <div class="public-admin-card"><small>Fechados</small><strong><?php echo $contadores['fechado']; ?></strong></div>
            </section>

            <form method="GET" class="public-admin-filterbar">
                <div>
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="todos" <?php echo $filtro_status === 'todos' ? 'selected' : ''; ?>>Todos</option>
                        <option value="aberto" <?php echo $filtro_status === 'aberto' ? 'selected' : ''; ?>>Aberto</option>
                        <option value="em_andamento" <?php echo $filtro_status === 'em_andamento' ? 'selected' : ''; ?>>Em andamento</option>
                        <option value="resolvido" <?php echo $filtro_status === 'resolvido' ? 'selected' : ''; ?>>Resolvido</option>
                        <option value="fechado" <?php echo $filtro_status === 'fechado' ? 'selected' : ''; ?>>Fechado</option>
                    </select>
                </div>
                <div>
                    <label for="q">Busca rápida</label>
                    <input type="search" id="q" name="q" value="<?php echo htmlspecialchars($busca); ?>" placeholder="Protocolo, nome, telefone, rua ou descrição">
                </div>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <button type="submit" class="btn-primary">Aplicar</button>
                    <a href="iluminacao_publica_admin.php" class="btn-secondary">Limpar</a>
                </div>
            </form>

            <section class="public-admin-table-wrap">
                <?php if (empty($chamados_publicos)): ?>
                    <div class="public-admin-empty">Nenhum chamado público de iluminação encontrado com os filtros atuais.</div>
                <?php else: ?>
                    <table class="public-admin-table">
                        <thead>
                            <tr>
                                <th>Protocolo</th>
                                <th>Status</th>
                                <th>Solicitante</th>
                                <th>Rua / referência</th>
                                <th>GPS</th>
                                <th>Abertura</th>
                                <th>Ação</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($chamados_publicos as $chamado): ?>
                                <?php
                                    $solicitante = $chamado['solicitante_publico'] ?? [];
                                    $gps = $chamado['localizacao_gps'] ?? [];
                                    $lat = isset($gps['latitude']) ? (float)$gps['latitude'] : null;
                                    $lon = isset($gps['longitude']) ? (float)$gps['longitude'] : null;
                                    $mapa_url = ($lat !== null && $lon !== null)
                                        ? 'https://www.google.com/maps?q=' . rawurlencode(number_format($lat, 6, '.', '') . ',' . number_format($lon, 6, '.', ''))
                                        : null;
                                ?>
                                <tr>
                                    <td>
                                        <strong>#<?php echo intval($chamado['id'] ?? 0); ?></strong><br>
                                        <span class="public-badge origin"><?php echo htmlspecialchars(rotulo_origem_chamado($chamado['origem'] ?? 'publico_iluminacao')); ?></span>
                                    </td>
                                    <td>
                                        <span class="public-badge <?php echo htmlspecialchars($chamado['status'] ?? 'aberto'); ?>"><?php echo htmlspecialchars(obterStatusPT($chamado['status'] ?? 'aberto')); ?></span>
                                    </td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($solicitante['nome'] ?? 'Não informado'); ?></strong><br>
                                        <span><?php echo htmlspecialchars($solicitante['telefone'] ?? 'Sem telefone'); ?></span><br>
                                        <small><?php echo htmlspecialchars($solicitante['endereco'] ?? ''); ?></small>
                                    </td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($solicitante['rua'] ?? 'Não informada'); ?></strong><br>
                                        <span><?php echo htmlspecialchars($solicitante['numero'] ?? ''); ?></span><br>
                                        <small><?php echo htmlspecialchars($solicitante['complemento'] ?? ''); ?></small>
                                    </td>
                                    <td>
                                        <?php if ($mapa_url): ?>
                                            <a href="<?php echo htmlspecialchars($mapa_url); ?>" target="_blank" rel="noopener">
                                                <?php echo htmlspecialchars(number_format($lat, 6, '.', '') . ', ' . number_format($lon, 6, '.', '')); ?>
                                            </a>
                                        <?php else: ?>
                                            <span>Não informado</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars(formatarData($chamado['data_criacao'] ?? '')); ?></td>
                                    <td>
                                        <div class="acoes-chamado">
                                            <a href="ver_chamado.php?id=<?php echo intval($chamado['id'] ?? 0); ?>" class="btn-secondary" title="Ver detalhes">
                                                👁️ Ver
                                            </a>
                                            
                                            <?php 
                                                $status_atual = $chamado['status'] ?? 'aberto';
                                                if ($status_atual === 'aberto'):
                                            ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="acao" value="aceitar">
                                                    <input type="hidden" name="id_chamado" value="<?php echo intval($chamado['id'] ?? 0); ?>">
                                                    <button type="submit" class="btn-success" title="Aceitar e notificar">
                                                        ✅ Aceitar
                                                    </button>
                                                </form>
                                            <?php elseif ($status_atual === 'em_andamento'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="acao" value="finalizar">
                                                    <input type="hidden" name="id_chamado" value="<?php echo intval($chamado['id'] ?? 0); ?>">
                                                    <button type="submit" class="btn-success" title="Finalizar e notificar">
                                                        ✨ Finalizar
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>
        </main>
    </div>

    <script src="js/theme-manager.js"></script>
    <script src="js/app-mobile.js"></script>
</body>
</html>