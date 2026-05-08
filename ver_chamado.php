<?php
require_once 'includes/auth_local.php';
require_once 'includes/notificacoes_whatsapp_clientes.php';

verificar_login();

$usuario_id = $_SESSION['usuario_id'];
$usuario_nome = $_SESSION['usuario_nome'];
$chamado_id = $_GET['id'] ?? '';
$novo = $_GET['novo'] ?? '';
$erro = '';
$sucesso = '';
$csrf_token = obter_csrf_token();

// Validar ID
if (!is_numeric($chamado_id)) {
    header("Location: index.php");
    exit();
}

// Buscar chamado
$chamado = obter_chamado($chamado_id);

if (!$chamado) {
    header("Location: index.php");
    exit();
}

// Processar atualização de status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao'])) {
    $csrf_post = $_POST['csrf_token'] ?? '';
    if (!validar_csrf_token($csrf_post)) {
        $erro = 'Token de segurança inválido. Atualize a página e tente novamente.';
    } else {
    $acao = sanitizar($_POST['acao']);
    
    if ($acao === 'alterar_status') {
        $novo_status = sanitizar($_POST['status']);
        if (atualizar_status_chamado($chamado_id, $novo_status)) {
            $sucesso = "Status atualizado com sucesso!";
            $chamado = obter_chamado($chamado_id);
            
            // Notificar cliente via WhatsApp (se for chamado público)
            try {
                if (!empty($chamado['solicitante_publico']['telefone'])) {
                    $tel = $chamado['solicitante_publico']['telefone'];
                    $nome = $chamado['solicitante_publico']['nome'] ?? 'Cliente';
                    $tipo_msg = ($novo_status === 'resolvido' || $novo_status === 'fechado') ? 'concluido' : 'aceite';
                    $msg = construir_mensagem_notificacao($tipo_msg, [
                        'protocolo' => $chamado_id,
                        'prestador_nome' => $_SESSION['usuario_nome'] ?? 'Equipe'
                    ]);
                    enviar_notificacao_whatsapp_cliente($tel, $msg, $nome, $chamado_id);
                }
            } catch (\Throwable $e) {
                error_log('Erro notificação status change: ' . $e->getMessage());
            }
        } else {
            $erro = "Erro ao atualizar status.";
        }
    }
    
    if ($acao === 'adicionar_comentario') {
        $texto = sanitizar($_POST['comentario']);
        if (!empty($texto)) {
            if (adicionar_comentario($chamado_id, $texto)) {
                $sucesso = "Comentário adicionado com sucesso!";
                $chamado = obter_chamado($chamado_id);
                unset($_POST);
            } else {
                $erro = "Erro ao adicionar comentário.";
            }
        }
    }
    }
}

// Obter comentários
$comentarios = obter_comentarios($chamado_id);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#6366f1">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <link rel="manifest" href="manifest.json">
    <link rel="apple-touch-icon" href="icons/icon-192.png">
    <title>Chamado #<?php echo $chamado_id; ?></title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app-mobile.css">
    <style>
        .detail-caption {
            margin-top: 8px;
            font-size: 12px;
            color: #5f6b7a;
        }

        .detail-caption .optimized {
            color: #2e7d32;
        }

        .mobile-detail-bar {
            display: none;
        }

        [data-theme="dark"] .detail-caption {
            color: var(--text-secondary);
        }

        [data-theme="dark"] .detail-caption .optimized {
            color: #86efac;
        }

        [data-theme="dark"] .mobile-detail-bar {
            background: rgba(10, 10, 10, 0.96);
            border-top-color: var(--border);
        }

        [data-theme="dark"] .mobile-detail-btn {
            background: var(--bg-secondary);
            color: var(--text-primary);
            border-color: var(--border);
        }

        @media (max-width: 768px) {
            .content-full {
                padding-bottom: 92px;
            }

            .mobile-detail-bar {
                position: fixed;
                left: 0;
                right: 0;
                bottom: 0;
                z-index: 120;
                display: flex;
                gap: 8px;
                justify-content: space-between;
                padding: 10px 12px;
                border-top: 1px solid #dbe4ff;
                background: rgba(255, 255, 255, 0.96);
                backdrop-filter: blur(8px);
            }

            .mobile-detail-btn {
                flex: 1;
                border: 1px solid #dbe4ff;
                border-radius: 10px;
                background: #fff;
                color: #1f2937;
                text-align: center;
                text-decoration: none;
                font-weight: 700;
                font-size: 13px;
                padding: 10px;
            }
        }
    </style>
</head>
<body data-user-type="<?php echo htmlspecialchars($_SESSION['usuario_tipo'] ?? 'usuario'); ?>">
    <div class="container">
        <header class="header">
            <div class="header-content">
                <h1><div class="header-logo"><div class="header-logo-bg"><span class="header-logo-nf">NF</span></div><div class="header-logo-bolt">⚡</div><div class="header-logo-line"></div></div> <span class="title-nova">Nova</span><span class="title-fase">Fase</span></h1>
                <div class="user-info">
                    <span><?php echo htmlspecialchars($usuario_nome); ?></span>
                    <a href="logout_local.php" class="btn-logout">Sair</a>
                </div>
            </div>
        </header>
        
        <main class="content-full">
            <div class="chamado-detalhes">
                <div class="chamado-header">
                    <div>
                        <a href="index.php" class="btn-voltar">← Voltar</a>
                        <h2>Chamado #<?php echo $chamado_id; ?></h2>
                        <h3><?php echo htmlspecialchars($chamado['titulo']); ?></h3>
                    </div>
                    <?php if (!empty($novo)): ?>
                        <div class="aviso-sucesso">✓ Chamado criado com sucesso!</div>
                    <?php endif; ?>
                </div>
                
                <?php if (!empty($erro)): ?>
                    <div class="erro"><?php echo $erro; ?></div>
                <?php endif; ?>
                
                <?php if (!empty($sucesso)): ?>
                    <div class="sucesso"><?php echo $sucesso; ?></div>
                <?php endif; ?>
                
                <!-- Informações do Chamado -->
                <div class="chamado-info" id="status-section">
                    <div class="info-coluna">
                        <div class="info-item">
                            <label>Status:</label>
                            <form method="POST" class="status-form">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                <input type="hidden" name="acao" value="alterar_status">
                                <select name="status" onchange="this.form.submit()" class="select-status">
                                    <option value="aberto" <?php echo $chamado['status'] === 'aberto' ? 'selected' : ''; ?>>Aberto</option>
                                    <option value="em_andamento" <?php echo $chamado['status'] === 'em_andamento' ? 'selected' : ''; ?>>Em Andamento</option>
                                    <option value="resolvido" <?php echo $chamado['status'] === 'resolvido' ? 'selected' : ''; ?>>Resolvido</option>
                                    <option value="fechado" <?php echo $chamado['status'] === 'fechado' ? 'selected' : ''; ?>>Fechado</option>
                                </select>
                            </form>
                        </div>
                        
                        <div class="info-item">
                            <label>Prioridade:</label>
                            <span class="badge-priority <?php echo $chamado['priority']; ?>">
                                <?php echo obterPrioridadePT($chamado['priority']); ?>
                            </span>
                        </div>

                    <div class="info-item">
                        <label>Categoria:</label>
                        <span><?php echo htmlspecialchars($chamado['categoria'] ?? 'N/A'); ?></span>
                    </div>

                    <div class="info-item">
                        <label>Origem:</label>
                        <span><?php echo htmlspecialchars(rotulo_origem_chamado($chamado['origem'] ?? 'interna')); ?></span>
                    </div>

                    <div class="info-item">
                        <label>Setor Solicitante:</label>
                        <span><?php echo htmlspecialchars($chamado['setor_solicitante'] ?? 'N/A'); ?></span>
                    </div>

                    <div class="info-item">
                        <label>Equipamento:</label>
                        <?php if (!empty($chamado['equipamento_id'])): ?>
                            <span>
                                <?php echo htmlspecialchars($chamado['equipamento_nome'] ?? 'Equipamento #' . intval($chamado['equipamento_id'])); ?>
                                <?php if (!empty($chamado['equipamento_setor'])): ?>
                                    (<?php echo htmlspecialchars($chamado['equipamento_setor']); ?>)
                                <?php endif; ?>
                                <?php if (!empty($chamado['equipamento_local'])): ?>
                                    - <?php echo htmlspecialchars($chamado['equipamento_local']); ?>
                                <?php endif; ?>
                            </span>
                        <?php else: ?>
                            <span>Não vinculado</span>
                        <?php endif; ?>
                    </div>

                    <div class="info-item">
                        <label>Localização GPS:</label>
                        <?php
                            $gps = $chamado['localizacao_gps'] ?? null;
                            $gps_lat = is_array($gps) && isset($gps['latitude']) ? (float)$gps['latitude'] : null;
                            $gps_lon = is_array($gps) && isset($gps['longitude']) ? (float)$gps['longitude'] : null;
                            $gps_prec = is_array($gps) && isset($gps['precisao_metros']) ? (float)$gps['precisao_metros'] : null;
                            $gps_url = null;
                            if ($gps_lat !== null && $gps_lon !== null) {
                                $gps_url = 'https://www.google.com/maps?q=' . rawurlencode(number_format($gps_lat, 6, '.', '') . ',' . number_format($gps_lon, 6, '.', ''));
                            }
                        ?>
                        <?php if ($gps_url !== null): ?>
                            <span>
                                <?php echo htmlspecialchars(number_format($gps_lat, 6, '.', '') . ', ' . number_format($gps_lon, 6, '.', '')); ?>
                                <?php if ($gps_prec !== null): ?>
                                    (±<?php echo htmlspecialchars(number_format($gps_prec, 1, '.', '')); ?> m)
                                <?php endif; ?>
                                - <a href="<?php echo htmlspecialchars($gps_url); ?>" target="_blank" rel="noopener">Abrir no mapa</a>
                            </span>
                        <?php else: ?>
                            <span>Não informado</span>
                        <?php endif; ?>
                    </div>

                    <?php $solicitante_publico = $chamado['solicitante_publico'] ?? null; ?>
                    <?php if (is_array($solicitante_publico) && !empty(array_filter($solicitante_publico))): ?>
                        <div class="info-item">
                            <label>Solicitante Público:</label>
                            <span>
                                <?php echo htmlspecialchars($solicitante_publico['nome'] ?? 'Não informado'); ?>
                                <?php if (!empty($solicitante_publico['telefone'])): ?>
                                    - <?php echo htmlspecialchars($solicitante_publico['telefone']); ?>
                                <?php endif; ?>
                            </span>
                        </div>

                        <div class="info-item">
                            <label>Endereço do Solicitante:</label>
                            <span><?php echo htmlspecialchars($solicitante_publico['endereco'] ?? 'Não informado'); ?></span>
                        </div>

                        <div class="info-item">
                            <label>Rua do Ponto:</label>
                            <span>
                                <?php echo htmlspecialchars($solicitante_publico['rua'] ?? 'Não informada'); ?>
                                <?php if (!empty($solicitante_publico['numero'])): ?>
                                    - <?php echo htmlspecialchars($solicitante_publico['numero']); ?>
                                <?php endif; ?>
                                <?php if (!empty($solicitante_publico['complemento'])): ?>
                                    - <?php echo htmlspecialchars($solicitante_publico['complemento']); ?>
                                <?php endif; ?>
                            </span>
                        </div>
                    <?php endif; ?>
                        </div>
                        
                        <div class="info-item">
                            <label>Atualizado em:</label>
                            <span><?php echo formatarData($chamado['data_atualizacao']); ?></span>
                        </div>
                    </div>
                </div>
                
                <!-- Descrição -->
                <div class="chamado-section">
                    <h4>Descrição</h4>
                    <div class="descricao">
                        <?php echo nl2br(htmlspecialchars($chamado['descricao'])); ?>
                    </div>
                </div>
                
                <!-- Imagens do Chamado -->
                <?php 
                    $tem_imagens = isset($chamado['imagens']) && !empty($chamado['imagens']);
                    if ($tem_imagens):
                        $imagens = $chamado['imagens'];
                ?>
                <div class="chamado-section">
                    <h4>📸 Imagens Anexadas (<?php echo count($imagens); ?>)</h4>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
                        <?php foreach ($imagens as $index => $img): ?>
                            <?php 
                                $img_data = is_array($img) ? $img : ['data' => $img, 'nome' => 'Imagem ' . ($index + 1)];
                                $nome_imagem = $img_data['nome'] ?? 'Imagem ' . ($index + 1);
                                $info_extra = '';
                                if (isset($img_data['dimensoes'])) {
                                    $info_extra = ' (' . $img_data['dimensoes'] . ')';
                                }
                                $reducao_pct = isset($img_data['reducao_pct']) ? (float)$img_data['reducao_pct'] : null;
                            ?>
                            <div style="text-align: center;">
                                <img src="<?php echo $img_data['data']; ?>" 
                                     alt="<?php echo htmlspecialchars($nome_imagem); ?>" 
                                     loading="lazy"
                                     decoding="async"
                                     style="width: 100%; height: 200px; object-fit: cover; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); cursor: pointer; transition: transform 0.2s;"
                                     onclick="abrirModalImagem('<?php echo $img_data['data']; ?>', '<?php echo htmlspecialchars($nome_imagem . $info_extra); ?>')"
                                     onmouseover="this.style.transform='scale(1.05)'"
                                     onmouseout="this.style.transform='scale(1)'">
                                <div class="detail-caption">
                                    <?php echo htmlspecialchars($nome_imagem); ?>
                                    <?php if (isset($img_data['tamanho'])): ?>
                                        <br><small><?php echo round($img_data['tamanho'] / 1024, 1); ?> KB</small>
                                    <?php endif; ?>
                                    <?php if ($reducao_pct !== null): ?>
                                        <br><small class="optimized">Otimizada: <?php echo $reducao_pct; ?>% menor</small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Comentários -->
                <div class="chamado-section" id="comentarios-section">
                    <h4>Comentários (<?php echo count($comentarios); ?>)</h4>
                    
                    <form method="POST" class="form-comentario">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                        <input type="hidden" name="acao" value="adicionar_comentario">
                        <div class="form-group">
                            <textarea name="comentario" rows="4" placeholder="Adicione um comentário..." required></textarea>
                        </div>
                        <button type="submit" class="btn-primary">Adicionar Comentário</button>
                    </form>
                    
                    <div class="comentarios-list">
                        <?php if (empty($comentarios)): ?>
                            <p class="sem-comentarios">Nenhum comentário ainda.</p>
                        <?php else: ?>
                            <?php foreach ($comentarios as $comentario): ?>
                                <div class="comentario">
                                    <div class="comentario-header">
                                        <strong><?php echo htmlspecialchars($comentario['usuario_nome']); ?></strong>
                                        <small><?php echo formatarData($comentario['data_criacao']); ?></small>
                                    </div>
                                    <div class="comentario-texto">
                                        <?php echo nl2br(htmlspecialchars($comentario['texto'])); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>

        <div class="mobile-detail-bar" aria-label="Atalhos rápidos do chamado">
            <a href="index.php" class="mobile-detail-btn">Voltar</a>
            <button type="button" id="irStatus" class="mobile-detail-btn">Status</button>
            <button type="button" id="irComentarios" class="mobile-detail-btn">Comentários</button>
        </div>
    </div>
    
    <!-- Theme Manager Script -->
    <script src="js/theme-manager.js"></script>
    
    <!-- Modal para Visualizar Imagens -->
    <div id="modalImagem" class="modal-imagem" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.9); z-index: 1000; justify-content: center; align-items: center;">
        <div style="position: relative; max-width: 90%; max-height: 90%;">
            <img id="modalImagemContent" src="" alt="" style="max-width: 100%; max-height: 100%; border-radius: 8px; box-shadow: 0 0 20px rgba(0,0,0,0.5);">
            <button onclick="fecharModalImagem()" style="position: absolute; top: -15px; right: -15px; background: #ff6b6b; color: white; border: none; border-radius: 50%; width: 30px; height: 30px; font-size: 18px; cursor: pointer; line-height: 1;">×</button>
            <div id="modalImagemInfo" style="position: absolute; bottom: -40px; left: 0; right: 0; text-align: center; color: white; font-size: 14px;"></div>
        </div>
    </div>
    
    <script>
        function abrirModalImagem(src, info) {
            document.getElementById('modalImagemContent').src = src;
            document.getElementById('modalImagemInfo').textContent = info;
            document.getElementById('modalImagem').style.display = 'flex';
        }
        
        function fecharModalImagem() {
            document.getElementById('modalImagem').style.display = 'none';
        }
        
        // Fechar modal ao clicar fora da imagem
        document.getElementById('modalImagem').addEventListener('click', function(e) {
            if (e.target === this) {
                fecharModalImagem();
            }
        });
        
        // Fechar modal com tecla ESC
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && document.getElementById('modalImagem').style.display === 'flex') {
                fecharModalImagem();
            }
        });

        document.getElementById('irStatus')?.addEventListener('click', function() {
            document.getElementById('status-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });

        document.getElementById('irComentarios')?.addEventListener('click', function() {
            document.getElementById('comentarios-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    </script>
    <script src="js/pwa-install.js"></script>
    <script src="js/app-mobile.js"></script>
</body>
</html>


