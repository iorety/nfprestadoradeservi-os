<?php
require_once 'includes/auth_local.php';
require_once 'includes/notificacoes_publico.php';
require_once 'includes/notificacoes_whatsapp_clientes.php';

verificar_login();

$usuario_nome = $_SESSION['usuario_nome'];
$sucesso = '';
$erro = '';

// Verificar se é um prestador
if (!eh_prestador() && !eh_admin()) {
    header("Location: index.php");
    exit();
}

// Usar prestador_id para buscar notificações - agora armazenado na SESSION
$prestador_id = $_SESSION['prestador_id'] ?? $_SESSION['usuario_id'];

// Se for admin vendo como prestador, simular ID
if (eh_admin() && isset($_GET['prestador_id'])) {
    $prestador_id = intval($_GET['prestador_id']);
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_post = $_POST['csrf_token'] ?? '';
    if (!is_string($csrf_post) || !hash_equals($csrf_token, $csrf_post)) {
        $erro = "Token de segurança inválido. Atualize a página e tente novamente.";
    } else {
    $acao = sanitizar($_POST['acao'] ?? '');
    
    if ($acao === 'aceitar') {
        $notificacao_id = intval($_POST['notificacao_id']);
        if (aceitar_chamado_prestador($notificacao_id, $prestador_id)) {
            $sucesso = "✅ Chamado aceito! Você pode agora iniciá-lo.";
            
            // Notificar cliente via WhatsApp
            try {
                $notifs = carregar_notificacoes_prestadores();
                $chamado_id_aceito = null;
                foreach ($notifs as $n) {
                    if (intval($n['id'] ?? 0) === $notificacao_id) {
                        $chamado_id_aceito = intval($n['chamado_id'] ?? 0);
                        break;
                    }
                }
                if ($chamado_id_aceito) {
                    $chamado_aceito = obter_chamado($chamado_id_aceito);
                    if ($chamado_aceito && !empty($chamado_aceito['solicitante_publico']['telefone'])) {
                        $tel = $chamado_aceito['solicitante_publico']['telefone'];
                        $nome = $chamado_aceito['solicitante_publico']['nome'] ?? 'Cliente';
                        $msg = construir_mensagem_notificacao('aceite', [
                            'protocolo' => $chamado_id_aceito,
                            'prestador_nome' => $_SESSION['usuario_nome'] ?? 'Profissional'
                        ]);
                        enviar_notificacao_whatsapp_cliente($tel, $msg, $nome, $chamado_id_aceito);
                    }
                }
            } catch (\Throwable $e) {
                error_log('Erro notificação aceite prestador: ' . $e->getMessage());
            }
        } else {
            $erro = "Erro ao aceitar chamado.";
        }
    }
    
    if ($acao === 'recusar') {
        $notificacao_id = intval($_POST['notificacao_id']);
        if (recusar_chamado_prestador($notificacao_id, $prestador_id)) {
            $sucesso = "✅ Chamado recusado com sucesso.";
        } else {
            $erro = "Erro ao recusar chamado.";
        }
    }
    
    if ($acao === 'finalizar') {
        $chamado_id = intval($_POST['chamado_id']);
        
        // Processar imagens antes/depois com compressão
        $foto_antes = '';
        $foto_depois = '';
        $erro_imagem = '';
        
        // Processar foto ANTES
        if (!empty($_FILES['foto_antes']['tmp_name'])) {
            $arquivo = $_FILES['foto_antes']['tmp_name'];
            $resultado_antes = processar_upload_imagem($arquivo, $_FILES['foto_antes']['name'] ?? 'antes.jpg', [
                'max_bytes' => 4 * 1024 * 1024,
                'max_width' => 1600,
                'max_height' => 900,
                'max_megapixels' => 16,
                'force_webp' => true,
                'webp_quality' => 80,
            ]);

            if (!$resultado_antes['ok']) {
                $erro_imagem = 'Foto ANTES inválida: ' . $resultado_antes['erro'];
            } else {
                $foto_antes = $resultado_antes['imagem']['data'];
            }
        }
        
        // Processar foto DEPOIS
        if (!empty($_FILES['foto_depois']['tmp_name']) && empty($erro_imagem)) {
            $arquivo = $_FILES['foto_depois']['tmp_name'];
            $resultado_depois = processar_upload_imagem($arquivo, $_FILES['foto_depois']['name'] ?? 'depois.jpg', [
                'max_bytes' => 4 * 1024 * 1024,
                'max_width' => 1600,
                'max_height' => 900,
                'max_megapixels' => 16,
                'force_webp' => true,
                'webp_quality' => 80,
            ]);

            if (!$resultado_depois['ok']) {
                $erro_imagem = 'Foto DEPOIS inválida: ' . $resultado_depois['erro'];
            } else {
                $foto_depois = $resultado_depois['imagem']['data'];
            }
        }
        
        if (!empty($erro_imagem)) {
            $erro = $erro_imagem;
        } elseif (empty($foto_antes) || empty($foto_depois)) {
            $erro = "Ambas as fotos (antes e depois) são obrigatórias!";
        } else {
            if (adicionar_fotos_antes_depois($chamado_id, $foto_antes, $foto_depois)) {
                if (finalizar_chamado_prestador($chamado_id, $prestador_id)) {
                    $sucesso = "✅ Serviço finalizado e fotos comprimidas/anexadas com sucesso!";
                    
                    // Notificar cliente via WhatsApp
                    try {
                        $chamado_final = obter_chamado($chamado_id);
                        if ($chamado_final && !empty($chamado_final['solicitante_publico']['telefone'])) {
                            $tel = $chamado_final['solicitante_publico']['telefone'];
                            $nome = $chamado_final['solicitante_publico']['nome'] ?? 'Cliente';
                            $msg = construir_mensagem_notificacao('concluido', [
                                'protocolo' => $chamado_id
                            ]);
                            enviar_notificacao_whatsapp_cliente($tel, $msg, $nome, $chamado_id);
                        }
                    } catch (\Throwable $e) {
                        error_log('Erro notificação finalização prestador: ' . $e->getMessage());
                    }
                } else {
                    $erro = "Erro ao finalizar chamado.";
                }
            } else {
                $erro = "Erro ao salvar imagens.";
            }
        }
    }

    if ($acao === 'alterar_minha_senha') {
        $resultado_senha = alterar_senha_conta_logada(
            $_SESSION['usuario_id'] ?? 0,
            $_SESSION['usuario_tipo'] ?? 'prestador',
            $_POST['senha_atual'] ?? '',
            $_POST['nova_senha'] ?? '',
            $_POST['confirmar_nova_senha'] ?? ''
        );

        if (!empty($resultado_senha['ok'])) {
            $sucesso = "✅ Senha alterada com sucesso!";
        } else {
            $erro = $resultado_senha['erro'] ?? 'Não foi possível alterar a senha.';
        }
    }
    }
}

// Obter notificações
$notificacoes = obter_notificacoes_prestador($prestador_id);

// Obter chamados aceitos
$meus_chamados = obter_chamados_prestador($prestador_id);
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
    <title>Meus Chamados - Prestador</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app-mobile.css">
    <link rel="stylesheet" href="css/melhorias-notificacoes.css">
    <style>
        .container-prestador {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .notificacoes-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }
        
        .notificacao-card {
            background: white;
            border-left: 4px solid #ffc107;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .notificacao-card h4 {
            margin-top: 0;
            color: #333;
        }
        
        .chamado-info {
            background: #f5f5f5;
            padding: 10px;
            border-radius: 5px;
            margin: 10px 0;
            font-size: 13px;
        }
        
        .button-group {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
        
        .btn-aceitar {
            flex: 1;
            padding: 10px;
            background: #4caf50;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 600;
        }
        
        .btn-aceitar:hover {
            background: #45a049;
        }
        
        .btn-recusar {
            flex: 1;
            padding: 10px;
            background: #f44336;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 600;
        }
        
        .btn-recusar:hover {
            background: #da190b;
        }
        
        .meus-chamados {
            margin-top: 40px;
        }
        
        .chamado-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            border-left: 4px solid #667eea;
        }
        
        .chamado-card h4 {
            margin-top: 0;
        }
        
        .status-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin: 10px 0;
        }
        
        .status-em-andamento {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-resolvido {
            background: #d4edda;
            color: #155724;
        }
        
        .form-fotos {
            margin-top: 20px;
            padding: 15px;
            background: #f9f9f9;
            border-radius: 5px;
        }
        
        .form-fotos h5 {
            margin-top: 0;
            color: #333;
        }
        
        .foto-grupo {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .foto-input {
            padding: 15px;
            border: 2px dashed #ddd;
            border-radius: 5px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .foto-input:hover {
            border-color: #667eea;
            background: #f0f4ff;
        }
        
        .foto-input input {
            display: none;
        }
        
        .sucesso {
            background: #d4edda;
            color: #155724;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            border-left: 4px solid #28a745;
        }
        
        .erro {
            background: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            border-left: 4px solid #f5c6cb;
        }
        
        .nav-buttons {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .btn-nav {
            padding: 10px 20px;
            background: #667eea;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            border: none;
            cursor: pointer;
        }
        
        .btn-nav:hover {
            background: #764ba2;
        }

        .btn-password-small {
            display: inline-block;
            padding: 7px 12px;
            font-size: 13px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            color: #1e293b;
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none;
        }

        .btn-password-small:hover {
            background: #eef2ff;
            border-color: #94a3b8;
        }
        
        /* Estilos do Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            z-index: 1000;
            overflow-y: auto;
        }
        
        .modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 10px;
            max-width: 700px;
            width: 90%;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #667eea;
            padding-bottom: 15px;
        }
        
        .modal-header h2 {
            margin: 0;
            color: #333;
        }
        
        .modal-close {
            background: none;
            border: none;
            font-size: 28px;
            cursor: pointer;
            color: #7b8794;
        }
        
        .modal-close:hover {
            color: #333;
        }
        
        .modal-detalhes {
            margin-bottom: 20px;
        }
        
        .detalhe-item {
            margin-bottom: 15px;
            padding: 12px;
            background: #f9f9f9;
            border-left: 4px solid #667eea;
            border-radius: 5px;
        }
        
        .detalhe-label {
            font-weight: 600;
            color: #667eea;
            font-size: 13px;
            text-transform: uppercase;
            margin-bottom: 5px;
        }
        
        .detalhe-valor {
            color: #333;
            font-size: 15px;
        }
        
        .imagens-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 15px;
            margin: 15px 0;
        }
        
        .imagem-thumb {
            width: 100%;
            aspect-ratio: 1;
            border-radius: 8px;
            object-fit: cover;
            border: 2px solid #ddd;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .imagem-thumb:hover {
            border-color: #667eea;
            transform: scale(1.05);
        }
        
        .prioridade-badge {
            display: inline-block;
            padding: 8px 12px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 14px;
        }
        
        .prioridade-baixa {
            background: #d4edda;
            color: #155724;
        }
        
        .prioridade-media {
            background: #fff3cd;
            color: #856404;
        }
        
        .prioridade-alta {
            background: #f8d7da;
            color: #721c24;
        }
        
        .prioridade-critica {
            background: #f5c6cb;
            color: #721c24;
        }
        
        .modal-actions {
            display: flex;
            gap: 10px;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
        }
        
        .modal-actions form {
            flex: 1;
        }
        
        .modal-actions button {
            width: 100%;
            padding: 12px;
            font-weight: 600;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 15px;
        }
        
        /* Preview de imagens */
        .preview-container {
            margin-top: 15px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        
        .preview-box {
            border: 2px solid #ddd;
            border-radius: 8px;
            padding: 10px;
            text-align: center;
            background: #f9f9f9;
        }
        
        .preview-box img {
            max-width: 100%;
            max-height: 200px;
            border-radius: 5px;
            margin-top: 10px;
        }
        
        .preview-info {
            font-size: 13px;
            color: #5f6b7a;
            margin-top: 5px;
        }

        .field-helper {
            color: #5f6b7a;
            font-size: 12px;
        }

        .password-input-wrap {
            position: relative;
        }

        .password-input-wrap input {
            width: 100%;
            padding: 10px 46px 10px 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            box-sizing: border-box;
        }

        .password-toggle {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            border: 1px solid #ddd;
            background: #fff;
            border-radius: 6px;
            cursor: pointer;
            width: 32px;
            height: 30px;
            font-size: 14px;
        }

        .image-hint {
            margin-top: 10px;
            font-size: 12px;
            color: #5f6b7a;
        }

        .empty-state-box {
            background: #f0f4ff;
            padding: 20px;
            border-radius: 5px;
            text-align: center;
            margin-top: 20px;
        }
        
        .obrigatorio-aviso {
            background: #ffe5e5;
            border-left: 4px solid #f44336;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 15px;
            color: #c62828;
            font-weight: 500;
        }
        
        .foto-selecionada {
            background: #e8f5e9;
            border-color: #4caf50;
        }

        [data-theme="dark"] .notificacao-card,
        [data-theme="dark"] .chamado-card,
        [data-theme="dark"] .modal-content {
            background: rgba(18, 18, 18, 0.96);
            box-shadow: 0 18px 42px rgba(0, 0, 0, 0.4);
        }

        [data-theme="dark"] .notificacao-card h4,
        [data-theme="dark"] .chamado-card h4,
        [data-theme="dark"] .form-fotos h5,
        [data-theme="dark"] .modal-header h2,
        [data-theme="dark"] .detalhe-valor {
            color: #f3f4f6;
        }

        [data-theme="dark"] .chamado-info,
        [data-theme="dark"] .form-fotos,
        [data-theme="dark"] .detalhe-item,
        [data-theme="dark"] .preview-box {
            background: rgba(255, 255, 255, 0.05);
            color: #e5e7eb;
        }

        [data-theme="dark"] .preview-box,
        [data-theme="dark"] .foto-input,
        [data-theme="dark"] .imagem-thumb,
        [data-theme="dark"] .modal-actions {
            border-color: rgba(255, 255, 255, 0.14);
        }

        [data-theme="dark"] .btn-password-small {
            background: rgba(148, 163, 184, 0.15);
            color: #f3f4f6;
            border-color: rgba(148, 163, 184, 0.35);
        }

        [data-theme="dark"] .foto-input:hover {
            background: rgba(102, 126, 234, 0.16);
        }

        [data-theme="dark"] .modal-close,
        [data-theme="dark"] .preview-info,
        [data-theme="dark"] .field-helper,
        [data-theme="dark"] .image-hint {
            color: #cbd5e1;
        }

        [data-theme="dark"] .password-input-wrap input,
        [data-theme="dark"] .password-toggle {
            background: rgba(255, 255, 255, 0.06);
            color: #f3f4f6;
            border-color: rgba(255, 255, 255, 0.14);
        }

        [data-theme="dark"] .realtime-indicator {
            background: rgba(239, 68, 68, 0.14);
            color: #fecaca;
            border-color: rgba(248, 113, 113, 0.32);
        }

        [data-theme="dark"] .empty-state-box {
            background: rgba(102, 126, 234, 0.14);
            color: #e5e7eb;
            border: 1px solid rgba(129, 140, 248, 0.25);
        }

        /* === Mobile Responsivo === */
        @media (max-width: 768px) {
            .container-prestador {
                padding: 12px 8px;
            }

            .notificacoes-grid {
                grid-template-columns: 1fr;
                gap: 12px;
            }

            .notificacao-card {
                padding: 14px;
            }

            .foto-grupo {
                grid-template-columns: 1fr;
                gap: 10px;
            }

            .preview-container {
                grid-template-columns: 1fr;
                gap: 10px;
            }

            .modal-content {
                padding: 16px;
                width: 95%;
                max-height: 90vh;
            }

            .modal-header h2 {
                font-size: 18px;
            }

            .modal-actions {
                flex-direction: column;
                gap: 8px;
            }

            .modal-actions button {
                min-height: 48px;
                font-size: 14px;
            }

            .imagens-grid {
                grid-template-columns: repeat(auto-fill, minmax(100px, 1fr));
                gap: 8px;
            }

            .nav-buttons {
                flex-wrap: wrap;
            }

            .nav-buttons a,
            .nav-buttons button {
                flex: 1 1 auto;
                min-height: 44px;
                text-align: center;
                font-size: 13px;
            }

            .button-group {
                flex-direction: column;
            }

            .btn-aceitar,
            .btn-recusar {
                min-height: 48px;
                font-size: 15px;
            }

            .chamado-card {
                padding: 14px;
            }

            .detalhe-item {
                padding: 10px;
            }

            .detalhe-label {
                font-size: 12px;
            }

            .detalhe-valor {
                font-size: 14px;
            }
        }

        @media (max-width: 480px) {
            .foto-input {
                padding: 12px;
                font-size: 13px;
            }

            .form-fotos {
                padding: 12px;
            }

            .password-input-wrap input {
                padding-right: 40px;
            }

            .password-toggle {
                width: 28px;
                height: 28px;
                font-size: 12px;
                right: 6px;
            }
        }
    </style>
</head>
<body data-prestador-id="<?php echo $prestador_id; ?>"
    data-user-type="<?php echo htmlspecialchars($_SESSION['usuario_tipo'] ?? 'prestador'); ?>"
    data-texto-obrigatorio="Você DEVE anexar ambas as fotos (ANTES e DEPOIS) para finalizar o serviço!"
    data-texto-confirmar="Tem certeza que deseja recusar este chamado?"
>
    <script src="js/notificacoes_realtime.js"></script>
    
    <!-- MODAL PARA DETALHES DO CHAMADO -->
    <div id="modalDetalhes" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>📋 Detalhes do Chamado</h2>
                <button class="modal-close" onclick="fecharModal()">&times;</button>
            </div>
            
            <div class="modal-detalhes" id="modalBody">
                <!-- Conteúdo carregado dinamicamente -->
            </div>
            
            <div class="modal-actions">
                <form method="POST" id="formularioAceitar">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="acao" value="aceitar">
                    <input type="hidden" name="notificacao_id" id="notifIdAceitar">
                    <button type="submit" class="btn-aceitar" style="width: 100%;">✅ Aceitar Chamado</button>
                </form>
                <form method="POST" id="formularioRecusar">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="acao" value="recusar">
                    <input type="hidden" name="notificacao_id" id="notifIdRecusar">
                    <button type="submit" class="btn-recusar" style="width: 100%;">❌ Recusar</button>
                </form>
            </div>
        </div>
    </div>

    <div id="modalSenhaPrestador" class="modal">
        <div class="modal-content" style="max-width: 520px;">
            <div class="modal-header">
                <h2>🔐 Alterar Minha Senha</h2>
                <button class="modal-close" type="button" onclick="fecharModalSenhaPrestador()">&times;</button>
            </div>

            <form method="POST" style="display: grid; gap: 10px;">
                <input type="hidden" name="acao" value="alterar_minha_senha">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

                <label for="senha_atual" style="font-weight: 600;">Senha atual</label>
                <div class="password-input-wrap">
                    <input type="password" id="senha_atual" name="senha_atual" required minlength="6" placeholder="Digite sua senha atual">
                    <button type="button" class="password-toggle" data-target="senha_atual" aria-label="Mostrar senha">👁</button>
                </div>

                <label for="nova_senha" style="font-weight: 600;">Nova senha</label>
                <div class="password-input-wrap">
                    <input type="password" id="nova_senha" name="nova_senha" required minlength="6" placeholder="Mínimo 6 caracteres">
                    <button type="button" class="password-toggle" data-target="nova_senha" aria-label="Mostrar senha">👁</button>
                </div>

                <label for="confirmar_nova_senha" style="font-weight: 600;">Confirmar nova senha</label>
                <div class="password-input-wrap">
                    <input type="password" id="confirmar_nova_senha" name="confirmar_nova_senha" required minlength="6" placeholder="Repita a nova senha">
                    <button type="button" class="password-toggle" data-target="confirmar_nova_senha" aria-label="Mostrar senha">👁</button>
                </div>

                <button type="submit" class="btn-aceitar" style="max-width: 240px;">Salvar nova senha</button>
            </form>
        </div>
    </div>
    
    <div class="container">
        <header class="header">
            <div class="header-content">
                <h1><div class="header-logo"><div class="header-logo-bg"><span class="header-logo-nf">NF</span></div><div class="header-logo-bolt">⚡</div><div class="header-logo-line"></div></div> <span class="title-nova">Nova</span><span class="title-fase">Fase</span></h1>
                <div class="user-info">
                    <span><?php echo htmlspecialchars($usuario_nome); ?> (Prestador)</span>
                    <a href="logout_local.php" class="btn-logout">Sair</a>
                </div>
            </div>
        </header>
        
        <div class="container-prestador">
            <div class="nav-buttons">
                <a href="index.php" class="btn-nav">← Dashboard</a>
                <button type="button" class="btn-password-small" onclick="abrirModalSenhaPrestador()">Alterar senha</button>
            </div>
            
            <?php if (!empty($sucesso)): ?>
                <div class="sucesso">🎉 <?php echo $sucesso; ?></div>
            <?php endif; ?>
            
            <?php if (!empty($erro)): ?>
                <div class="erro">❌ <?php echo $erro; ?></div>
            <?php endif; ?>
            
            <!-- RESUMO DE NOTIFICAÇÕES -->
            <div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; border-radius: 8px; margin-bottom: 30px;">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
                    <div>
                        <div style="font-size: 32px; font-weight: bold;"><?php echo count($notificacoes); ?></div>
                        <div style="font-size: 14px; opacity: 0.9;">🔔 Notificações Pendentes</div>
                    </div>
                    <div>
                        <div style="font-size: 32px; font-weight: bold;"><?php echo count($meus_chamados); ?></div>
                        <div style="font-size: 14px; opacity: 0.9;">📋 Chamados em Execução</div>
                    </div>
                </div>
            </div>
            
            <!-- NOTIFICAÇÕES DE NOVOS CHAMADOS -->
            <div class="realtime-indicator">
                🔴 Sistema de notificações em tempo real ativo
            </div>
            <?php if (!empty($notificacoes)): ?>
            <div>
                <h2>🔔 Notificações de Novos Chamados <span class="notif-badge"><?php echo count($notificacoes); ?></span></h2>
                <div class="notificacoes-grid">
                    <?php foreach ($notificacoes as $notif): 
                        $chamado = obter_chamado($notif['chamado_id']);
                        if ($chamado):
                            $prioridades_map = ['baixa' => '🟢 Baixa', 'media' => '🟡 Média', 'alta' => '🔴 Alta', 'critica' => '⚠️ Crítica'];
                            $prioridade_display = $prioridades_map[$chamado['priority']] ?? $chamado['priority'];
                    ?>
                    <div class="notificacao-card">
                        <h4><?php echo htmlspecialchars($chamado['titulo']); ?></h4>
                        
                        <div class="chamado-info">
                            <strong>Descrição resumida:</strong><br>
                            <?php echo substr(htmlspecialchars($chamado['descricao']), 0, 80); ?>
                            <?php if (strlen($chamado['descricao']) > 80) echo "..."; ?>
                        </div>
                        
                        <div class="chamado-info">
                            <strong>Prioridade:</strong><br>
                            <?php echo $prioridade_display; ?>
                        </div>
                        
                        <div class="chamado-info">
                            <strong>Categoria:</strong><br>
                            <?php echo htmlspecialchars($chamado['categoria'] ?? 'N/A'); ?>
                        </div>
                        
                        <button 
                            type="button" 
                            class="btn-aceitar" 
                            style="width: 100%; margin-top: 15px;"
                            onclick="abrirDetalhesNotificacao(<?php echo htmlspecialchars(json_encode($chamado)); ?>, <?php echo $notif['id']; ?>)">
                            🔍 Ver Detalhes Completos
                        </button>
                    </div>
                    <?php endif; endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- MEUS CHAMADOS ACEITOS -->
            <?php if (!empty($meus_chamados)): ?>
            <div class="meus-chamados">
                <h2>📋 Meus Chamados Aceitos</h2>
                
                <?php foreach ($meus_chamados as $chamado): ?>
                <div class="chamado-card">
                    <h4><?php echo htmlspecialchars($chamado['titulo']); ?></h4>
                    
                    <span class="status-badge <?php echo $chamado['status'] === 'em_andamento' ? 'status-em-andamento' : 'status-resolvido'; ?>">
                        <?php echo ucfirst($chamado['status']); ?>
                    </span>
                    
                    <p><?php echo nl2br(htmlspecialchars($chamado['descricao'])); ?></p>
                    <p><a href="ver_chamado.php?id=<?php echo $chamado['id']; ?>" class="btn-nav" style="margin-top: 10px; display: inline-block;">🔎 Ver detalhes</a></p>
                    
                    <?php 
                        $fotos = obter_fotos_antes_depois($chamado['id']);
                        if ($fotos):
                    ?>
                    <div style="margin-top: 15px;">
                        <h5>📸 Fotos: Antes e Depois</h5>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                            <div>
                                <strong>Antes:</strong><br>
                                <img src="<?php echo $fotos['antes']; ?>" 
                                     style="max-width: 100%; border-radius: 5px; cursor: pointer; transition: transform 0.2s;"
                                     onclick="abrirModalImagem('<?php echo $fotos['antes']; ?>', 'Foto ANTES - Serviço realizado')"
                                     onmouseover="this.style.transform='scale(1.05)'"
                                     onmouseout="this.style.transform='scale(1)'">
                            </div>
                            <div>
                                <strong>Depois:</strong><br>
                                <img src="<?php echo $fotos['depois']; ?>" 
                                     style="max-width: 100%; border-radius: 5px; cursor: pointer; transition: transform 0.2s;"
                                     onclick="abrirModalImagem('<?php echo $fotos['depois']; ?>', 'Foto DEPOIS - Serviço concluído')"
                                     onmouseover="this.style.transform='scale(1.05)'"
                                     onmouseout="this.style.transform='scale(1)'">
                            </div>
                        </div>
                        <div class="image-hint">
                            💡 Clique nas imagens para visualizar em tamanho maior
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($chamado['status'] === 'em_andamento'): ?>
                    <div class="form-fotos">
                        <h5>📸 Adicionar Fotos - Antes e Depois</h5>
                        
                        <div class="obrigatorio-aviso">
                            ⚠️ As imagens do "ANTES" e "DEPOIS" são <strong>OBRIGATÓRIAS</strong> para finalizar o serviço!
                        </div>
                        
                        <form method="POST" enctype="multipart/form-data" onsubmit="return validarFotos(this)">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="acao" value="finalizar">
                            <input type="hidden" name="chamado_id" value="<?php echo $chamado['id']; ?>">
                            
                            <div class="foto-grupo">
                                <label class="foto-input" id="labelAva">
                                    <div>📷 Foto ANTES</div>
                                    <small class="field-helper">Clique para selecionar</small>
                                    <input 
                                        type="file" 
                                        name="foto_antes" 
                                        accept="image/*" 
                                        onchange="previewImagem(this, 'previewAva', 'labelAva')"
                                    >
                                </label>
                                
                                <label class="foto-input" id="labelDepois">
                                    <div>📷 Foto DEPOIS</div>
                                    <small class="field-helper">Clique para selecionar</small>
                                    <input 
                                        type="file" 
                                        name="foto_depois" 
                                        accept="image/*"
                                        onchange="previewImagem(this, 'previewDepois', 'labelDepois')"
                                    >
                                </label>
                            </div>
                            
                            <div class="preview-container">
                                <div class="preview-box">
                                    <strong>Prévia - ANTES</strong>
                                    <div id="previewAva"></div>
                                    <div class="preview-info" id="infoAva"></div>
                                </div>
                                <div class="preview-box">
                                    <strong>Prévia - DEPOIS</strong>
                                    <div id="previewDepois"></div>
                                    <div class="preview-info" id="infoDepois"></div>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn-aceitar" style="width: 100%;">✅ Finalizar Serviço</button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
                <div class="empty-state-box">
                    <p>Nenhum chamado aceito ainda. Verifique as notificações acima!</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Theme Manager Script -->
    <script src="js/theme-manager.js"></script>
    
    <script>
        const TIPOS_PERMITIDOS = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        const TAMANHO_MAXIMO = 4 * 1024 * 1024;

        // ========================
        // FUNÇÕES DO MODAL
        // ========================
        
        function abrirDetalhesNotificacao(chamado, notificacao_id) {
            const modal = document.getElementById('modalDetalhes');
            const modalBody = document.getElementById('modalBody');
            
            // Mapear prioridades
            const prioridades_map = {
                'baixa': { texto: '🟢 Baixa', class: 'prioridade-baixa' },
                'media': { texto: '🟡 Média', class: 'prioridade-media' },
                'alta': { texto: '🔴 Alta', class: 'prioridade-alta' },
                'critica': { texto: '⚠️ Crítica', class: 'prioridade-critica' }
            };
            
            const prioridade = chamado.priority || 'media';
            const prioridade_info = prioridades_map[prioridade] || prioridades_map['media'];
            
            // Formatar data
            const data = new Date(chamado.data_criacao);
            const data_formatada = data.toLocaleDateString('pt-BR', {
                year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit'
            });
            
            // Preparar imagens
            let imagens_html = '';
            if (chamado.imagens && Array.isArray(chamado.imagens) && chamado.imagens.length > 0) {
                imagens_html = '<strong>📸 Imagens do Chamado:</strong><br>';
                imagens_html += '<div class="imagens-grid">';
                chamado.imagens.forEach((img, idx) => {
                    const src = (img && typeof img === 'object') ? img.data : img;
                    if (src) {
                        imagens_html += `<img src="${src}" class="imagem-thumb" onclick="abrirImagemGrande('${src}')" alt="Imagem ${idx + 1}">`;
                    }
                });
                imagens_html += '</div>';
            }
            
            // Montar HTML do modal
            let html = `
                <div class="detalhe-item">
                    <div class="detalhe-label">📌 Título</div>
                    <div class="detalhe-valor">${htmlEscape(chamado.titulo)}</div>
                </div>
                
                <div class="detalhe-item">
                    <div class="detalhe-label">📝 Descrição Completa</div>
                    <div class="detalhe-valor">${htmlEscape(chamado.descricao).replace(/\n/g, '<br>')}</div>
                </div>
                
                <div class="detalhe-item">
                    <div class="detalhe-label">🏷️ Categoria/Especialidade</div>
                    <div class="detalhe-valor">${htmlEscape(chamado.categoria ?? 'Geral')}</div>
                </div>
                
                <div class="detalhe-item">
                    <div class="detalhe-label">⚡ Prioridade</div>
                    <div class="detalhe-valor">
                        <span class="prioridade-badge ${prioridade_info.class}">${prioridade_info.texto}</span>
                    </div>
                </div>
                
                <div class="detalhe-item">
                    <div class="detalhe-label">📅 Data do Chamado</div>
                    <div class="detalhe-valor">${data_formatada}</div>
                </div>
                
                <div class="detalhe-item">
                    <div class="detalhe-label">❓ Status</div>
                    <div class="detalhe-valor">${htmlEscape(chamado.status || 'Pendente')}</div>
                </div>
                
                ${imagens_html ? '<div class="detalhe-item">' + imagens_html + '</div>' : ''}
            `;
            
            modalBody.innerHTML = html;
            
            // Atualizar IDs dos formulários
            document.getElementById('notifIdAceitar').value = notificacao_id;
            document.getElementById('notifIdRecusar').value = notificacao_id;
            
            // Abrir modal
            modal.classList.add('active');
        }
        
        function fecharModal() {
            const modal = document.getElementById('modalDetalhes');
            modal.classList.remove('active');
        }

        function abrirModalSenhaPrestador() {
            const modalSenha = document.getElementById('modalSenhaPrestador');
            modalSenha.classList.add('active');
        }

        function fecharModalSenhaPrestador() {
            const modalSenha = document.getElementById('modalSenhaPrestador');
            modalSenha.classList.remove('active');
        }
        
        // Fechar modal ao clicar fora
        window.addEventListener('click', function(event) {
            const modal = document.getElementById('modalDetalhes');
            const modalSenha = document.getElementById('modalSenhaPrestador');
            if (event.target === modal) {
                fecharModal();
            }
            if (event.target === modalSenha) {
                fecharModalSenhaPrestador();
            }
        });

        document.querySelectorAll('.password-toggle').forEach((botao) => {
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
        
        // ========================
        // FUNÇÕES DE PREVIEW
        // ========================
        
        function previewImagem(input, previewId, labelId) {
            const file = input.files[0];
            const previewDiv = document.getElementById(previewId);
            const infoDiv = document.getElementById(previewId === 'previewAva' ? 'infoAva' : 'infoDepois');
            const label = document.getElementById(labelId);
            
            if (file) {
                if (!TIPOS_PERMITIDOS.includes(file.type)) {
                    alert('Formato inválido. Use JPG, PNG, GIF ou WebP.');
                    input.value = '';
                    previewDiv.innerHTML = '';
                    infoDiv.textContent = '';
                    label.classList.remove('foto-selecionada');
                    return;
                }

                if (file.size > TAMANHO_MAXIMO) {
                    alert('Imagem muito grande. Máximo de 4MB por foto.');
                    input.value = '';
                    previewDiv.innerHTML = '';
                    infoDiv.textContent = '';
                    label.classList.remove('foto-selecionada');
                    return;
                }

                const reader = new FileReader();
                reader.onload = function(e) {
                    previewDiv.innerHTML = `<img src="${e.target.result}" style="max-width: 100%; max-height: 200px; border-radius: 5px; margin-top: 10px;">`;
                    
                    // Mostrar informações do arquivo
                    const sizeKB = (file.size / 1024).toFixed(2);
                    infoDiv.textContent = `✅ ${file.name} (${sizeKB} KB)`;
                    infoDiv.style.color = '#4caf50';
                    
                    // Realçar label
                    label.classList.add('foto-selecionada');
                };
                reader.readAsDataURL(file);
            } else {
                previewDiv.innerHTML = '';
                infoDiv.textContent = '';
                label.classList.remove('foto-selecionada');
            }
        }
        
        function abrirImagemGrande(src) {
            window.open(src, '_blank');
        }
        
        function htmlEscape(str) {
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }
        
        // ========================
        // VALIDAÇÃO DE IMAGENS
        // ========================
        
        function validarFotos(form) {
            const fotoAntes = form.querySelector('input[name="foto_antes"]').files.length;
            const fotoDepois = form.querySelector('input[name="foto_depois"]').files.length;
            
            if (fotoAntes === 0 || fotoDepois === 0) {
                alert('⚠️ AVISO IMPORTANTE!\n\nVocê DEVE anexar AMBAS as fotos:\n✓ Foto ANTES\n✓ Foto DEPOIS\n\nEssas imagens são essenciais para comprovar o trabalho realizado!');
                return false;
            }
            
            return true;
        }
        
        // ========================
        // MODAL PARA IMAGENS
        // ========================
        
        function abrirModalImagem(src, info) {
            // Criar modal dinamicamente se não existir
            let modal = document.getElementById('modalImagem');
            if (!modal) {
                modal = document.createElement('div');
                modal.id = 'modalImagem';
                modal.className = 'modal-imagem';
                modal.style.cssText = 'display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.9); z-index: 1000; justify-content: center; align-items: center;';
                
                const modalContent = document.createElement('div');
                modalContent.style.cssText = 'position: relative; max-width: 90%; max-height: 90%;';
                
                const img = document.createElement('img');
                img.id = 'modalImagemContent';
                img.style.cssText = 'max-width: 100%; max-height: 100%; border-radius: 8px; box-shadow: 0 0 20px rgba(0,0,0,0.5);';
                
                const closeBtn = document.createElement('button');
                closeBtn.textContent = '×';
                closeBtn.style.cssText = 'position: absolute; top: -15px; right: -15px; background: #ff6b6b; color: white; border: none; border-radius: 50%; width: 30px; height: 30px; font-size: 18px; cursor: pointer; line-height: 1;';
                closeBtn.onclick = fecharModalImagem;
                
                const infoDiv = document.createElement('div');
                infoDiv.id = 'modalImagemInfo';
                infoDiv.style.cssText = 'position: absolute; bottom: -40px; left: 0; right: 0; text-align: center; color: white; font-size: 14px;';
                
                modalContent.appendChild(img);
                modalContent.appendChild(closeBtn);
                modalContent.appendChild(infoDiv);
                modal.appendChild(modalContent);
                document.body.appendChild(modal);
                
                // Eventos para fechar modal
                modal.addEventListener('click', function(e) {
                    if (e.target === this) {
                        fecharModalImagem();
                    }
                });
                
                document.addEventListener('keydown', function(e) {
                    if (e.key === 'Escape' && modal.style.display === 'flex') {
                        fecharModalImagem();
                    }
                });
            }
            
            document.getElementById('modalImagemContent').src = src;
            document.getElementById('modalImagemInfo').textContent = info;
            modal.style.display = 'flex';
        }
        
        function fecharModalImagem() {
            const modal = document.getElementById('modalImagem');
            if (modal) {
                modal.style.display = 'none';
            }
        }
    </script>
    <script src="js/pwa-install.js"></script>
    <script src="js/app-mobile.js"></script>
</body>
</html>




