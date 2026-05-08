<?php
require_once 'includes/auth_local.php';
require_once 'includes/email_local.php';
require_once 'includes/notificacoes_celular.php';

verificar_login();

$usuario_id = $_SESSION['usuario_id'];
$usuario_nome = $_SESSION['usuario_nome'];
$sucesso = '';
$erro = '';
$equipamentos = obter_equipamentos();
$equipamentos_por_id = [];
$setores_solicitante = obter_setores_solicitante_configurados();
$setores_criticos = obter_setores_criticos_configurados();
$csrf_token = obter_csrf_token();

function inferir_categoria_por_equipamento($equipamento) {
    $categoria_padrao = trim($equipamento['categoria_padrao_servico'] ?? '');
    if ($categoria_padrao !== '') {
        return $categoria_padrao;
    }

    $texto = mb_strtolower(trim(
        ($equipamento['nome'] ?? '') . ' ' .
        ($equipamento['tipo'] ?? '') . ' ' .
        ($equipamento['setor'] ?? '') . ' ' .
        ($equipamento['local'] ?? '')
    ));

    if ($texto === '') {
        return 'Outro';
    }

    if (preg_match('/poste|ilumin|luminaria|via publica|publica/', $texto)) {
        return 'Iluminação Pública';
    }
    if (preg_match('/ar|climat|condens|evapor|split|compressor|refriger/', $texto)) {
        return 'Manutenção em Ar Condicionado';
    }
    if (preg_match('/bomba|hidra|encan|tornei|vazamento|caixa d.agua|tubula/', $texto)) {
        return 'Hidráulica';
    }
    if (preg_match('/telha|calha|forro|cobertura/', $texto)) {
        return 'Telhados e Coberturas';
    }
    if (preg_match('/limpeza|higiene|sanit|coleta/', $texto)) {
        return 'Limpeza e Higiene';
    }
    if (preg_match('/pintura|tinta|pared/', $texto)) {
        return 'Pintura';
    }
    if (preg_match('/porta|janela|armario|madeira|carpint/', $texto)) {
        return 'Carpintaria';
    }
    if (preg_match('/motor|eletr|painel|disjuntor|tomada|lampad|gerador/', $texto)) {
        return 'Manutenção Elétrica';
    }

    return 'Reparos Gerais';
}

function normalizar_coordenada($valor, $min, $max) {
    $valor = str_replace(',', '.', trim((string)$valor));
    if ($valor === '') {
        return null;
    }

    if (!is_numeric($valor)) {
        return null;
    }

    $numero = (float)$valor;
    if ($numero < $min || $numero > $max) {
        return null;
    }

    return round($numero, 6);
}

foreach ($equipamentos as $eq) {
    $eq['categoria_sugerida'] = inferir_categoria_por_equipamento($eq);
    $equipamentos_por_id[intval($eq['id'])] = $eq;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_post = $_POST['csrf_token'] ?? '';
    if (!validar_csrf_token($csrf_post)) {
        $erro = 'Sessão expirada. Atualize a página e tente novamente.';
    }

    $titulo = sanitizar($_POST['titulo'] ?? '');
    $descricao = sanitizar($_POST['descricao'] ?? '');
    $prioridade = sanitizar($_POST['prioridade'] ?? 'media');
    $categoria = sanitizar($_POST['categoria'] ?? '');
    $setor_solicitante = sanitizar($_POST['setor_solicitante'] ?? '');
    $equipamento_id = intval($_POST['equipamento_id'] ?? 0);
    $gps_latitude = normalizar_coordenada($_POST['gps_latitude'] ?? '', -90, 90);
    $gps_longitude = normalizar_coordenada($_POST['gps_longitude'] ?? '', -180, 180);
    $gps_precisao_raw = str_replace(',', '.', trim((string)($_POST['gps_precisao'] ?? '')));
    $gps_precisao = null;
    if ($gps_precisao_raw !== '' && is_numeric($gps_precisao_raw)) {
        $gps_precisao_num = (float)$gps_precisao_raw;
        if ($gps_precisao_num >= 0 && $gps_precisao_num <= 50000) {
            $gps_precisao = round($gps_precisao_num, 2);
        }
    }
    $gps_capturado_em = trim((string)($_POST['gps_capturado_em'] ?? ''));
    $gps_timestamp = null;
    if ($gps_capturado_em !== '' && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $gps_capturado_em)) {
        $gps_timestamp = $gps_capturado_em;
    }
    $equipamento_meta = [
        'equipamento_id' => null,
        'equipamento_nome' => null,
        'equipamento_setor' => null,
        'equipamento_local' => null,
    ];

    if ($equipamento_id > 0) {
        if (!isset($equipamentos_por_id[$equipamento_id])) {
            $erro = 'Equipamento selecionado não foi encontrado.';
        } else {
            $eq = $equipamentos_por_id[$equipamento_id];

            if ($categoria === '') {
                $categoria = sanitizar($eq['categoria_sugerida'] ?? 'Outro');
            }

            $equipamento_meta = [
                'equipamento_id' => intval($eq['id']),
                'equipamento_nome' => $eq['nome'] ?? null,
                'equipamento_setor' => $eq['setor'] ?? null,
                'equipamento_local' => $eq['local'] ?? null,
            ];
        }
    }

    $imagens_base64 = [];
    
    // Processar upload de imagens (suporta múltiplas)
    if (isset($_FILES['imagens']) && is_array($_FILES['imagens']['tmp_name'])) {
        $max_uploads = 5;
        $total_arquivos = count($_FILES['imagens']['tmp_name']);
        
        if ($total_arquivos > $max_uploads) {
            $erro = "Você pode enviar no máximo $max_uploads imagens por chamado.";
        } else {
            for ($i = 0; $i < $total_arquivos; $i++) {
                if (empty($_FILES['imagens']['tmp_name'][$i])) {
                    continue;
                }

                $arquivo = $_FILES['imagens']['tmp_name'][$i];
                $nome_original = $_FILES['imagens']['name'][$i];
                $resultado = processar_upload_imagem($arquivo, $nome_original, [
                    'max_bytes' => 5 * 1024 * 1024,
                    'max_width' => 1920,
                    'max_height' => 1080,
                    'max_megapixels' => 20,
                    'force_webp' => true,
                    'webp_quality' => 82,
                ]);

                if (!$resultado['ok']) {
                    $erro = 'Erro na imagem "' . sanitizar($nome_original) . '": ' . $resultado['erro'];
                    break;
                }

                $imagens_base64[] = $resultado['imagem'];
            }
        }
    }
    
    if (empty($erro)) {
        if (empty($titulo) || empty($descricao) || empty($categoria) || empty($setor_solicitante)) {
            $erro = "Título, descrição, setor e categoria são obrigatórios!";
        } elseif ($categoria === 'Iluminação Pública' && ($gps_latitude === null || $gps_longitude === null)) {
            $erro = 'Para chamados de Iluminação Pública, capture o ponto GPS antes de enviar.';
        } elseif (!in_array($setor_solicitante, $setores_solicitante, true)) {
            $erro = 'Setor solicitante inválido. Atualize a página e tente novamente.';
        } elseif (in_array($setor_solicitante, $setores_criticos, true) && $equipamento_id <= 0) {
            $erro = "Para o setor $setor_solicitante é obrigatório vincular um equipamento cadastrado.";
        } else {
            $gps_meta = null;
            if ($gps_latitude !== null && $gps_longitude !== null) {
                $gps_meta = [
                    'latitude' => $gps_latitude,
                    'longitude' => $gps_longitude,
                    'precisao_metros' => $gps_precisao,
                    'capturado_em' => $gps_timestamp,
                ];
            }

            $chamado = criar_chamado($titulo, $descricao, $prioridade, [
                'categoria' => $categoria,
                'setor_solicitante' => $setor_solicitante,
                'equipamento_id' => $equipamento_meta['equipamento_id'],
                'equipamento_nome' => $equipamento_meta['equipamento_nome'],
                'equipamento_setor' => $equipamento_meta['equipamento_setor'],
                'equipamento_local' => $equipamento_meta['equipamento_local'],
                'localizacao_gps' => $gps_meta,
                'imagens' => $imagens_base64
            ]);

            $resultado_notificacoes = notificar_prestadores_por_categoria($chamado);
            $prestadores_notificados = $resultado_notificacoes['prestadores_notificados'] ?? 0;
            $notificacoes_whatsapp_enviadas = $resultado_notificacoes['notificacoes_whatsapp_enviadas'] ?? 0;
            $notificacoes_sms_enviadas = $resultado_notificacoes['notificacoes_sms_enviadas'] ?? 0;
            $emails_enviados = $resultado_notificacoes['emails_enviados'] ?? 0;

            echo "<!-- Categoria do chamado: $categoria -->";
            echo "<!-- Prestadores notificados: $prestadores_notificados -->";

            $sucesso = "✅ Chamado criado! Notificado(s) $prestadores_notificados prestador(es) por:\n✔ Dashboard em tempo real";
            if ($emails_enviados > 0) {
                $sucesso .= "\n✔ Email local ($emails_enviados envio(s))";
            }
            if ($notificacoes_whatsapp_enviadas > 0) {
                $sucesso .= "\n✔ WhatsApp ($notificacoes_whatsapp_enviadas envio(s))";
            }
            if ($notificacoes_sms_enviadas > 0) {
                $sucesso .= "\n✔ SMS ($notificacoes_sms_enviadas envio(s))";
            }
            if ($notificacoes_whatsapp_enviadas === 0 && $notificacoes_sms_enviadas === 0) {
                $sucesso .= "\nℹ️ Celular desativado ou sem telefone válido";
            }
            $sucesso .= "\n✔ Sistema de histórico";
        }
    }
}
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
    <title>Novo Chamado</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app-mobile.css">
    <style>
        .image-upload-container {
            margin-top: 20px;
            padding: 20px;
            background: #f9f9f9;
            border: 2px dashed #667eea;
            border-radius: 8px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .image-upload-container:hover {
            background: #f0f4ff;
            border-color: #764ba2;
        }
        
        .image-upload-container.dragover {
            background: #e3f2fd;
            border-color: #1976d2;
        }
        
        #imagem {
            display: none;
        }
        
        .image-preview {
            margin-top: 15px;
            display: none;
        }

        .categoria-shortcuts {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 10px;
            margin-bottom: 12px;
        }

        .categoria-shortcut {
            border: 1px solid #d1d5db;
            border-radius: 8px;
            background: #ffffff;
            color: #111827;
            font-weight: 600;
            padding: 10px 12px;
            cursor: pointer;
            transition: all 0.2s ease;
            text-align: left;
        }

        .categoria-shortcut:hover {
            border-color: #2563eb;
            background: #eff6ff;
        }

        .categoria-shortcut.active {
            border-color: #1d4ed8;
            background: #dbeafe;
            color: #1e3a8a;
        }
        
        .preview-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
            gap: 12px;
        }
        
        .preview-grid img {
            width: 100%;
            height: 120px;
            object-fit: cover;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }
        
        .image-preview-info {
            margin-top: 10px;
            padding: 10px;
            background: #e8f5e9;
            border-left: 4px solid #4caf50;
            border-radius: 4px;
            font-size: 13px;
            color: #2e7d32;
        }
        
        .btn-remover-imagem {
            background: #ff6b6b;
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            margin-top: 10px;
        }
        
        .btn-remover-imagem:hover {
            background: #ff5252;
        }
        
        .upload-icon {
            font-size: 32px;
            margin-bottom: 10px;
        }
        
        .upload-text {
            color: #5f6b7a;
            font-size: 14px;
        }
        
        .upload-sublabel {
            color: #7b8794;
            font-size: 12px;
            margin-top: 5px;
        }

        .field-helper {
            color: #5f6b7a;
            font-size: 12px;
        }

        .preview-file-meta {
            color: #5f6b7a;
            font-size: 11px;
        }

        .mobile-compose-bar {
            display: none;
        }

        [data-theme="dark"] .upload-text,
        [data-theme="dark"] .upload-sublabel,
        [data-theme="dark"] .field-helper,
        [data-theme="dark"] .preview-file-meta {
            color: var(--text-secondary);
        }

        [data-theme="dark"] .mobile-compose-bar {
            background: rgba(10, 10, 10, 0.96);
            border-top-color: var(--border);
        }

        [data-theme="dark"] .mobile-compose-btn {
            background: var(--bg-secondary);
            color: var(--text-primary);
            border-color: var(--border);
        }

        @media (max-width: 768px) {
            .content {
                padding-bottom: 90px;
            }

            .categoria-shortcuts {
                grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
                gap: 8px;
            }

            .categoria-shortcut {
                padding: 10px;
                font-size: 13px;
                min-height: 44px;
            }

            .image-upload-container {
                padding: 14px;
            }

            .preview-grid {
                grid-template-columns: repeat(auto-fit, minmax(90px, 1fr));
                gap: 8px;
            }

            .preview-grid img {
                height: 90px;
            }

            .mobile-compose-bar {
                position: fixed;
                left: 0;
                right: 0;
                bottom: 0;
                z-index: 120;
                display: flex;
                gap: 8px;
                justify-content: space-between;
                background: rgba(255, 255, 255, 0.96);
                border-top: 1px solid #dbe4ff;
                backdrop-filter: blur(8px);
                padding: 10px 12px;
            }

            .mobile-compose-btn {
                flex: 1;
                text-align: center;
                border: 1px solid #dbe4ff;
                background: #fff;
                color: #1f2937;
                border-radius: 10px;
                padding: 10px;
                font-weight: 700;
                font-size: 13px;
                text-decoration: none;
            }

            .mobile-compose-btn.primary {
                border: none;
                color: #fff;
                background: linear-gradient(135deg, #6366f1, #ec4899);
            }
        }

        @media (max-width: 480px) {
            .categoria-shortcuts {
                grid-template-columns: 1fr 1fr;
            }

            .categoria-shortcut {
                font-size: 12px;
                padding: 8px;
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
        
        <main class="content">
            <div class="form-container">
                <div class="form-header">
                    <a href="index.php" class="btn-voltar">← Voltar</a>
                    <h2>Novo Chamado</h2>
                </div>
                
                <?php if (!empty($erro)): ?>
                    <div class="erro"><?php echo $erro; ?></div>
                <?php endif; ?>
                
                <form method="POST" id="formNovoChamado" class="form" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="form-group">
                        <label for="titulo">Título do Chamado:</label>
                        <input type="text" id="titulo" name="titulo" required placeholder="Descreva o assunto do chamado">
                    </div>
                    
                    <div class="form-group">
                        <label for="descricao">Descrição Detalhada:</label>
                        <textarea id="descricao" name="descricao" rows="10" required placeholder="Descreva o problema ou solicitação em detalhes"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="prioridade">Prioridade:</label>
                        <select id="prioridade" name="prioridade">
                            <option value="baixa">🟢 Baixa</option>
                            <option value="media" selected>🟡 Média</option>
                            <option value="alta">🔴 Alta</option>
                            <option value="critica">⚠️ Crítica</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="setor_solicitante">🏢 Setor Solicitante:</label>
                        <?php $setor_solicitante_form = $_POST['setor_solicitante'] ?? ''; ?>
                        <select id="setor_solicitante" name="setor_solicitante" required>
                            <option value="">-- Selecione o setor --</option>
                            <?php foreach ($setores_solicitante as $setor): ?>
                                <option value="<?php echo htmlspecialchars($setor); ?>" <?php echo $setor_solicitante_form === $setor ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($setor); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small id="setorCriticoAviso" class="field-helper">Setores críticos exigem equipamento vinculado</small>
                    </div>

                    <div class="form-group">
                        <label for="equipamento_id">🧰 Equipamento (opcional):</label>
                        <select id="equipamento_id" name="equipamento_id">
                            <option value="0">-- Selecione um equipamento cadastrado --</option>
                            <?php
                                $setor_atual = '';
                                $equipamento_selecionado = intval($_POST['equipamento_id'] ?? 0);
                            ?>
                            <?php foreach ($equipamentos as $eq): ?>
                                <?php
                                    $setor_eq = $eq['setor'] ?? 'Sem setor';
                                    if ($setor_eq !== $setor_atual) {
                                        if ($setor_atual !== '') {
                                            echo '</optgroup>';
                                        }
                                        echo '<optgroup label="' . htmlspecialchars($setor_eq) . '">';
                                        $setor_atual = $setor_eq;
                                    }

                                    $label_eq = ($eq['nome'] ?? 'Equipamento') . ' - ' . ($eq['local'] ?? '-');
                                    $id_eq = intval($eq['id'] ?? 0);
                                    $categoria_sugerida = $eq['categoria_sugerida'] ?? 'Outro';
                                ?>
                                <option value="<?php echo $id_eq; ?>" data-categoria-sugerida="<?php echo htmlspecialchars($categoria_sugerida); ?>" <?php echo $equipamento_selecionado === $id_eq ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($label_eq); ?>
                                </option>
                            <?php endforeach; ?>
                            <?php if (!empty($equipamentos)): ?>
                                </optgroup>
                            <?php endif; ?>
                        </select>
                        <small class="field-helper">Vincule o chamado a um equipamento já cadastrado para facilitar histórico e manutenção</small>
                    </div>

                    <div class="form-group">
                        <label for="categoria">🔧 Categoria de Serviço:</label>
                        <?php $categoria_selecionada = $_POST['categoria'] ?? ''; ?>
                        <div class="categoria-shortcuts" role="group" aria-label="Atalhos de categoria">
                            <button type="button" class="categoria-shortcut" data-categoria="Iluminação Pública">💡 Iluminação Pública</button>
                            <button type="button" class="categoria-shortcut" data-categoria="Manutenção Elétrica">⚡ Manutenção Elétrica</button>
                            <button type="button" class="categoria-shortcut" data-categoria="Manutenção em Ar Condicionado">❄️ Manutenção em Ar Condicionado</button>
                        </div>
                        <select id="categoria" name="categoria" required>
                            <option value="" <?php echo $categoria_selecionada === '' ? 'selected' : ''; ?>>-- Selecione uma categoria --</option>
                            <option value="Manutenção Elétrica" <?php echo $categoria_selecionada === 'Manutenção Elétrica' ? 'selected' : ''; ?>>⚡ Manutenção Elétrica</option>
                            <option value="Manutenção em Ar Condicionado" <?php echo $categoria_selecionada === 'Manutenção em Ar Condicionado' ? 'selected' : ''; ?>>❄️ Manutenção em Ar Condicionado</option>
                            <option value="Limpeza e Higiene" <?php echo $categoria_selecionada === 'Limpeza e Higiene' ? 'selected' : ''; ?>>🧹 Limpeza e Higiene</option>
                            <option value="Reparos Gerais" <?php echo $categoria_selecionada === 'Reparos Gerais' ? 'selected' : ''; ?>>🔧 Reparos Gerais</option>
                            <option value="Hidráulica" <?php echo $categoria_selecionada === 'Hidráulica' ? 'selected' : ''; ?>>💧 Hidráulica</option>
                            <option value="Telhados e Coberturas" <?php echo $categoria_selecionada === 'Telhados e Coberturas' ? 'selected' : ''; ?>>🏠 Telhados e Coberturas</option>
                            <option value="Pintura" <?php echo $categoria_selecionada === 'Pintura' ? 'selected' : ''; ?>>🎨 Pintura</option>
                            <option value="Carpintaria" <?php echo $categoria_selecionada === 'Carpintaria' ? 'selected' : ''; ?>>🪵 Carpintaria</option>
                            <option value="Iluminação Pública" <?php echo $categoria_selecionada === 'Iluminação Pública' ? 'selected' : ''; ?>>💡 Iluminação Pública</option>
                            <option value="Outro" <?php echo $categoria_selecionada === 'Outro' ? 'selected' : ''; ?>>📋 Outro</option>
                        </select>
                        <small id="categoriaSugestao" class="field-helper">A categoria é usada para notificar prestadores especializados</small>
                    </div>

                    <div class="form-group" id="gpsBlock">
                        <label for="gps_latitude">📍 Localização GPS (para Iluminação Pública):</label>
                        <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 10px;">
                            <button type="button" id="btnCapturarGps" class="btn-secondary">Usar minha localização</button>
                            <a id="gpsMapaLink" href="#" target="_blank" rel="noopener" class="btn-secondary" style="display: none;">Abrir no mapa</a>
                        </div>

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px;">
                            <input type="text" id="gps_latitude" name="gps_latitude" placeholder="Latitude" value="<?php echo htmlspecialchars($_POST['gps_latitude'] ?? ''); ?>" readonly>
                            <input type="text" id="gps_longitude" name="gps_longitude" placeholder="Longitude" value="<?php echo htmlspecialchars($_POST['gps_longitude'] ?? ''); ?>" readonly>
                            <input type="text" id="gps_precisao" name="gps_precisao" placeholder="Precisão (m)" value="<?php echo htmlspecialchars($_POST['gps_precisao'] ?? ''); ?>" readonly>
                        </div>
                        <input type="hidden" id="gps_capturado_em" name="gps_capturado_em" value="<?php echo htmlspecialchars($_POST['gps_capturado_em'] ?? ''); ?>">
                        <small id="gpsStatus" class="field-helper">Dica: ative o GPS do celular para maior precisão.</small>
                    </div>
                    
                    <!-- Upload de Imagens -->
                    <div class="form-group">
                        <label>📸 Adicionar Imagens (Opcional)</label>
                        
                        <div class="image-upload-container" id="dragDropArea">
                            <div class="upload-icon">📷</div>
                            <div class="upload-text"><strong>Clique aqui ou arraste imagens</strong></div>
                            <div class="upload-sublabel">
                                📋 Até 5 imagens • JPG, PNG, GIF, WebP<br>
                                📏 Máx. 1920x1080px • 5MB por imagem<br>
                                ⚡ Imagens grandes serão comprimidas automaticamente
                            </div>
                        </div>
                        
                        <input type="file" id="imagens" name="imagens[]" accept="image/*" multiple>
                        
                        <div class="image-preview" id="imagePreview">
                            <div class="preview-grid" id="previewGrid"></div>
                            <div class="image-preview-info" id="previewInfo">
                                ✅ Imagens selecionadas! Serão comprimidas e anexadas ao chamado.
                            </div>
                            <button type="button" class="btn-remover-imagem" onclick="removerImagens()">❌ Remover todas as imagens</button>
                        </div>
                    </div>
                    
                    <div class="form-buttons">
                        <button type="submit" class="btn-primary">Criar Chamado</button>
                        <a href="index.php" class="btn-secondary">Cancelar</a>
                    </div>
                </form>
                
                <script>
                    const dragDropArea = document.getElementById('dragDropArea');
                    const fileInput = document.getElementById('imagens');
                    const setorSolicitanteSelect = document.getElementById('setor_solicitante');
                    const equipamentoSelect = document.getElementById('equipamento_id');
                    const categoriaSelect = document.getElementById('categoria');
                    const categoriaShortcuts = Array.from(document.querySelectorAll('.categoria-shortcut'));
                    const categoriaSugestao = document.getElementById('categoriaSugestao');
                    const setorCriticoAviso = document.getElementById('setorCriticoAviso');
                    const gpsBlock = document.getElementById('gpsBlock');
                    const gpsStatus = document.getElementById('gpsStatus');
                    const gpsLatitudeInput = document.getElementById('gps_latitude');
                    const gpsLongitudeInput = document.getElementById('gps_longitude');
                    const gpsPrecisaoInput = document.getElementById('gps_precisao');
                    const gpsCapturadoEmInput = document.getElementById('gps_capturado_em');
                    const gpsMapaLink = document.getElementById('gpsMapaLink');
                    const btnCapturarGps = document.getElementById('btnCapturarGps');
                    const preview = document.getElementById('imagePreview');
                    const previewGrid = document.getElementById('previewGrid');
                    const previewInfo = document.getElementById('previewInfo');
                    const MAX_FILES = 5;
                    const MAX_BYTES = 5 * 1024 * 1024;
                    const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
                    const SETORES_CRITICOS = <?php echo json_encode($setores_criticos, JSON_UNESCAPED_UNICODE); ?>;

                    function validarRegraSetorCriticoFrontend() {
                        if (!setorSolicitanteSelect || !equipamentoSelect || !setorCriticoAviso) {
                            return true;
                        }

                        const setorSelecionado = setorSolicitanteSelect.value;
                        const exigeEquipamento = SETORES_CRITICOS.includes(setorSelecionado);
                        const possuiEquipamento = parseInt(equipamentoSelect.value || '0', 10) > 0;

                        if (exigeEquipamento) {
                            setorCriticoAviso.textContent = 'Setor crítico selecionado: é obrigatório informar equipamento cadastrado.';
                            setorCriticoAviso.style.color = '#b91c1c';
                            if (!possuiEquipamento) {
                                return false;
                            }
                        } else {
                            setorCriticoAviso.textContent = 'Setores críticos exigem equipamento vinculado';
                            setorCriticoAviso.style.color = '';
                        }

                        return true;
                    }

                    function atualizarCategoriaPorEquipamento() {
                        if (!equipamentoSelect || !categoriaSelect || !categoriaSugestao) {
                            return;
                        }

                        const option = equipamentoSelect.options[equipamentoSelect.selectedIndex];
                        const categoriaSugerida = option ? option.getAttribute('data-categoria-sugerida') : '';

                        if (!categoriaSugerida) {
                            categoriaSugestao.textContent = 'A categoria é usada para notificar prestadores especializados';
                            return;
                        }

                        if (!categoriaSelect.value || categoriaSelect.value === 'Outro') {
                            categoriaSelect.value = categoriaSugerida;
                        }

                        categoriaSugestao.textContent = `Categoria sugerida pelo equipamento: ${categoriaSugerida}`;
                    }

                    function categoriaExigeGps() {
                        return categoriaSelect && categoriaSelect.value === 'Iluminação Pública';
                    }

                    function atualizarAtalhosCategoria() {
                        if (!categoriaSelect || categoriaShortcuts.length === 0) {
                            return;
                        }

                        const categoriaAtual = categoriaSelect.value;
                        categoriaShortcuts.forEach((botao) => {
                            const ativa = botao.getAttribute('data-categoria') === categoriaAtual;
                            botao.classList.toggle('active', ativa);
                            botao.setAttribute('aria-pressed', ativa ? 'true' : 'false');
                        });
                    }

                    function atualizarVisibilidadeGps() {
                        if (!gpsBlock || !categoriaSelect) {
                            return;
                        }

                        const exigeGps = categoriaExigeGps();
                        gpsBlock.style.display = exigeGps ? 'block' : 'none';

                        if (!gpsStatus) {
                            return;
                        }

                        if (exigeGps) {
                            gpsStatus.textContent = 'Categoria Iluminação Pública: é obrigatório capturar o ponto GPS.';
                            gpsStatus.style.color = '#b91c1c';
                        } else {
                            gpsStatus.textContent = 'Dica: ative o GPS do celular para maior precisão.';
                            gpsStatus.style.color = '';
                        }
                    }

                    function atualizarLinkMapa() {
                        if (!gpsMapaLink || !gpsLatitudeInput || !gpsLongitudeInput) {
                            return;
                        }

                        const lat = gpsLatitudeInput.value;
                        const lon = gpsLongitudeInput.value;

                        if (!lat || !lon) {
                            gpsMapaLink.style.display = 'none';
                            gpsMapaLink.removeAttribute('href');
                            return;
                        }

                        gpsMapaLink.href = `https://www.google.com/maps?q=${encodeURIComponent(lat + ',' + lon)}`;
                        gpsMapaLink.style.display = 'inline-block';
                    }

                    function capturarGps() {
                        if (!navigator.geolocation) {
                            if (gpsStatus) {
                                gpsStatus.textContent = 'Este navegador não suporta geolocalização.';
                                gpsStatus.style.color = '#b91c1c';
                            }
                            return;
                        }

                        if (gpsStatus) {
                            gpsStatus.textContent = 'Capturando localização...';
                            gpsStatus.style.color = '#1d4ed8';
                        }

                        navigator.geolocation.getCurrentPosition(
                            (position) => {
                                const lat = position.coords.latitude.toFixed(6);
                                const lon = position.coords.longitude.toFixed(6);
                                const acc = Math.round(position.coords.accuracy || 0);
                                const capturadoEm = new Date().toISOString().replace(/\.\d{3}Z$/, 'Z');

                                gpsLatitudeInput.value = lat;
                                gpsLongitudeInput.value = lon;
                                gpsPrecisaoInput.value = acc > 0 ? acc.toString() : '';
                                gpsCapturadoEmInput.value = capturadoEm;

                                atualizarLinkMapa();

                                if (gpsStatus) {
                                    gpsStatus.textContent = `Ponto GPS capturado com sucesso. Precisão estimada: ${acc} m.`;
                                    gpsStatus.style.color = '#166534';
                                }
                            },
                            (error) => {
                                let mensagem = 'Não foi possível capturar sua localização.';
                                if (error && error.code === 1) {
                                    mensagem = 'Permissão de localização negada. Autorize o GPS no navegador e tente novamente.';
                                } else if (error && error.code === 2) {
                                    mensagem = 'Localização indisponível no momento. Verifique GPS/rede e tente novamente.';
                                } else if (error && error.code === 3) {
                                    mensagem = 'Tempo de localização esgotado. Tente novamente em local aberto.';
                                }

                                if (gpsStatus) {
                                    gpsStatus.textContent = mensagem;
                                    gpsStatus.style.color = '#b91c1c';
                                }
                            },
                            {
                                enableHighAccuracy: true,
                                timeout: 15000,
                                maximumAge: 0,
                            }
                        );
                    }

                    if (equipamentoSelect) {
                        equipamentoSelect.addEventListener('change', atualizarCategoriaPorEquipamento);
                        atualizarCategoriaPorEquipamento();
                    }

                    if (categoriaSelect) {
                        categoriaSelect.addEventListener('change', function() {
                            atualizarVisibilidadeGps();
                            atualizarAtalhosCategoria();
                        });
                    }

                    if (categoriaShortcuts.length > 0) {
                        categoriaShortcuts.forEach((botao) => {
                            botao.addEventListener('click', function() {
                                if (!categoriaSelect) {
                                    return;
                                }

                                const categoriaDestino = botao.getAttribute('data-categoria') || '';
                                categoriaSelect.value = categoriaDestino;
                                categoriaSelect.dispatchEvent(new Event('change'));
                            });
                        });
                    }

                    if (btnCapturarGps) {
                        btnCapturarGps.addEventListener('click', capturarGps);
                    }

                    atualizarVisibilidadeGps();
                    atualizarLinkMapa();
                    atualizarAtalhosCategoria();

                    if (setorSolicitanteSelect) {
                        setorSolicitanteSelect.addEventListener('change', validarRegraSetorCriticoFrontend);
                    }
                    if (equipamentoSelect) {
                        equipamentoSelect.addEventListener('change', validarRegraSetorCriticoFrontend);
                    }

                    const formChamado = document.querySelector('form.form');
                    if (formChamado) {
                        formChamado.addEventListener('submit', function(e) {
                            if (!validarRegraSetorCriticoFrontend()) {
                                e.preventDefault();
                                alert('Para este setor crítico, selecione um equipamento cadastrado antes de criar o chamado.');
                                return;
                            }

                            if (categoriaExigeGps()) {
                                const temLatitude = gpsLatitudeInput && gpsLatitudeInput.value;
                                const temLongitude = gpsLongitudeInput && gpsLongitudeInput.value;
                                if (!temLatitude || !temLongitude) {
                                    e.preventDefault();
                                    alert('Para chamados de Iluminação Pública, capture o ponto GPS antes de enviar.');
                                    if (gpsStatus) {
                                        gpsStatus.textContent = 'Capture a localização antes de enviar o chamado.';
                                        gpsStatus.style.color = '#b91c1c';
                                    }
                                    if (btnCapturarGps) {
                                        btnCapturarGps.focus();
                                    }
                                }
                            }
                        });
                    }

                    validarRegraSetorCriticoFrontend();

                    // Drag and drop
                    dragDropArea.addEventListener('dragover', (e) => {
                        e.preventDefault();
                        dragDropArea.classList.add('dragover');
                    });

                    dragDropArea.addEventListener('dragleave', () => {
                        dragDropArea.classList.remove('dragover');
                    });

                    dragDropArea.addEventListener('drop', (e) => {
                        e.preventDefault();
                        dragDropArea.classList.remove('dragover');

                        const filesValidos = validarArquivos(e.dataTransfer.files);
                        if (filesValidos.length > 0) {
                            atualizarInputArquivos(filesValidos);
                            exibirPreviews(filesValidos);
                        }
                    });

                    // Click para selecionar
                    dragDropArea.addEventListener('click', () => {
                        fileInput.click();
                    });

                    // Quando arquivos são selecionados via input
                    fileInput.addEventListener('change', (e) => {
                        if (e.target.files.length > 0) {
                            const filesValidos = validarArquivos(e.target.files);
                            if (filesValidos.length > 0) {
                                atualizarInputArquivos(filesValidos);
                                exibirPreviews(filesValidos);
                            } else {
                                removerImagens();
                            }
                        }
                    });

                    function atualizarInputArquivos(files) {
                        const dataTransfer = new DataTransfer();
                        files.forEach(file => dataTransfer.items.add(file));
                        fileInput.files = dataTransfer.files;
                    }

                    function validarArquivos(fileList) {
                        const files = Array.from(fileList);
                        const erros = [];

                        if (files.length > MAX_FILES) {
                            erros.push(`Máximo de ${MAX_FILES} imagens por chamado.`);
                        }

                        const filesValidos = files.slice(0, MAX_FILES).filter((file) => {
                            if (!ALLOWED_TYPES.includes(file.type)) {
                                erros.push(`${file.name}: formato não suportado.`);
                                return false;
                            }
                            if (file.size > MAX_BYTES) {
                                erros.push(`${file.name}: excede 5MB.`);
                                return false;
                            }
                            return true;
                        });

                        if (erros.length > 0) {
                            alert('Algumas imagens não puderam ser adicionadas:\n\n' + erros.join('\n'));
                        }

                        return filesValidos;
                    }

                    function exibirPreviews(files) {
                        previewGrid.innerHTML = '';

                        Array.from(files).forEach(file => {
                            const reader = new FileReader();
                            reader.onload = (e) => {
                                const card = document.createElement('div');
                                card.style.display = 'flex';
                                card.style.flexDirection = 'column';
                                card.style.gap = '6px';

                                const img = document.createElement('img');
                                img.src = e.target.result;
                                img.style.cursor = 'pointer';
                                img.onclick = () => abrirModalImagem(e.target.result, file.name);

                                const meta = document.createElement('small');
                                meta.className = 'preview-file-meta';
                                meta.textContent = `${file.name} (${(file.size / 1024 / 1024).toFixed(2)} MB)`;

                                card.appendChild(img);
                                card.appendChild(meta);
                                previewGrid.appendChild(card);
                            };
                            reader.readAsDataURL(file);
                        });

                        preview.style.display = 'block';
                        dragDropArea.style.display = 'none';

                        // Calcular tamanho total e mostrar informações
                        let totalSize = 0;
                        let totalFiles = files.length;
                        Array.from(files).forEach(file => totalSize += file.size);
                        
                        const sizeMB = (totalSize / 1024 / 1024).toFixed(2);
                        previewInfo.innerText = `✅ ${totalFiles} imagem(s) selecionada(s) - ${sizeMB} MB. Otimização automática + conversão inteligente para melhor desempenho.`;
                    }

                    function removerImagens() {
                        fileInput.value = '';
                        preview.style.display = 'none';
                        dragDropArea.style.display = 'block';
                        previewGrid.innerHTML = '';
                    }
                    
                    // Função para abrir modal de imagem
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
            </div>
        </main>

        <div class="mobile-compose-bar" aria-label="Ações rápidas no celular">
            <a href="index.php" class="mobile-compose-btn">Voltar</a>
            <button type="button" id="mobileTopo" class="mobile-compose-btn">Topo</button>
            <button type="submit" form="formNovoChamado" class="mobile-compose-btn primary">Criar</button>
        </div>
    </div>
    
    <!-- Theme Manager Script -->
    <script src="js/theme-manager.js"></script>
    <script>
        document.getElementById('mobileTopo')?.addEventListener('click', function() {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    </script>
    <script src="js/pwa-install.js"></script>
    <script src="js/app-mobile.js"></script>
</body>
</html>


