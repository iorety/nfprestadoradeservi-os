<?php
// Sistema de Email Local para Desenvolvimento
// Simula envio de emails para Mailhog ou similar

function enviar_email_local($destinatario, $assunto, $corpo_html) {
    // Registrar email em arquivo de log
    registrar_email_log($destinatario, $assunto, $corpo_html);
    
    // Tentar enviar com sistema local
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type: text/html; charset=UTF-8" . "\r\n";
    $headers .= "From: noreply@servicosnf.com.br" . "\r\n";
    
    // Se Mailhog/localhost SMTP estiver configurado
    if (function_exists('mail')) {
        return @mail($destinatario, $assunto, $corpo_html, $headers);
    }
    
    return false;
}

// Registrar email em arquivo de log
function registrar_email_log($destinatario, $assunto, $corpo_html) {
    $log_dir = __DIR__ . '/../logs';
    
    // Criar diretório de logs se não existir
    if (!is_dir($log_dir)) {
        @mkdir($log_dir, 0777, true);
    }
    
    $log_file = $log_dir . '/emails.log';
    
    $email_record = [
        'timestamp' => date('Y-m-d H:i:s'),
        'destinatario' => $destinatario,
        'assunto' => $assunto,
        'corpo' => strip_tags($corpo_html),
        'corpo_html' => $corpo_html
    ];
    
    $log_entry = json_encode($email_record, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n" . str_repeat("=", 80) . "\n";
    
    file_put_contents($log_file, $log_entry, FILE_APPEND | LOCK_EX);
    
    return true;
}

// GerarHTML de email de notificação
function gerar_email_notificacao($prestador_nome, $chamado_titulo, $categoria, $chamado_id, $descricao_completa = '', $prioridade = 'media') {
    $prioridades_emoji = [
        'baixa' => '🟢 Baixa',
        'media' => '🟡 Média',
        'alta' => '🔴 Alta',
        'critica' => '⚠️ Crítica'
    ];
    
    $prioridade_display = $prioridades_emoji[$prioridade] ?? '🟡 Média';
    
    $html = "
    <html>
    <head>
        <style>
            body { font-family: 'Arial', sans-serif; color: #333; }
            .container { max-width: 600px; margin: 0 auto; background: #f5f5f5; padding: 20px; }
            .card { background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
            h1 { color: #667eea; margin-bottom: 20px; font-size: 24px; }
            h2 { color: #333; font-size: 18px; margin-top: 20px; margin-bottom: 10px; border-bottom: 2px solid #667eea; padding-bottom: 10px; }
            .info { background: #f0f4ff; padding: 15px; border-left: 4px solid #667eea; margin: 15px 0; border-radius: 5px; }
            .detalhe { margin: 12px 0; padding: 10px; background: #f9f9f9; border-left: 3px solid #667eea; }
            .detalhe-label { font-weight: bold; color: #667eea; font-size: 12px; text-transform: uppercase; }
            .detalhe-valor { margin-top: 5px; font-size: 14px; }
            .prioridade { display: inline-block; padding: 8px 12px; border-radius: 5px; font-weight: bold; font-size: 13px; }
            .prioridade-media { background: #fff3cd; color: #856404; }
            .prioridade-alta { background: #f8d7da; color: #721c24; }
            .prioridade-critica { background: #f5c6cb; color: #721c24; }
            .prioridade-baixa { background: #d4edda; color: #155724; }
            .btn { display: inline-block; background: #667eea; color: white; padding: 12px 24px; border-radius: 5px; text-decoration: none; margin-top: 20px; font-weight: bold; }
            .btn:hover { background: #764ba2; }
            .footer { text-align: center; margin-top: 30px; color: #666; font-size: 12px; border-top: 1px solid #ddd; padding-top: 20px; }
            .destaque { background: #ffe5e5; border-left: 4px solid #f44336; padding: 12px; margin: 15px 0; border-radius: 5px; color: #c62828; font-weight: 500; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='card'>
                <h1>🔔 Novo Chamado Disponível!</h1>
                
                <div class='info'>
                    <strong>Olá $prestador_nome,</strong><br>
                    Um novo chamado foi criado em sua especialidade e aguarda sua análise.
                </div>
                
                <h2>📋 Informações do Chamado</h2>
                
                <div class='detalhe'>
                    <div class='detalhe-label'>📌 Título</div>
                    <div class='detalhe-valor'>" . htmlspecialchars($chamado_titulo) . "</div>
                </div>
                
                <div class='detalhe'>
                    <div class='detalhe-label'>🏷️ Categoria/Especialidade</div>
                    <div class='detalhe-valor'>" . htmlspecialchars($categoria) . "</div>
                </div>
                
                <div class='detalhe'>
                    <div class='detalhe-label'>⚡ Nível de Prioridade</div>
                    <div class='detalhe-valor'><span class='prioridade prioridade-$prioridade'>$prioridade_display</span></div>
                </div>
                
                <div class='detalhe'>
                    <div class='detalhe-label'>📝 Descrição</div>
                    <div class='detalhe-valor'>" . htmlspecialchars($descricao_completa ?: $chamado_titulo) . "</div>
                </div>
                
                <div class='detalhe'>
                    <div class='detalhe-label'>🆔 Número do Chamado</div>
                    <div class='detalhe-valor'>#$chamado_id</div>
                </div>
                
                <div class='destaque'>
                    ⚠️ <strong>IMPORTANTE:</strong> Ao aceitar este chamado, você será responsável por anexar as fotos \"ANTES\" e \"DEPOIS\" ao finalizá-lo.
                </div>
                
                <div class='info' style='background: #f0fff0; border-left-color: #4caf50;'>
                    <strong>O que fazer agora?</strong><br>
                    1. Acesse o sistema de chamados<br>
                    2. Clique em \"Ver Detalhes Completos\"<br>
                    3. Revise todas as informações<br>
                    4. Aceite ou recuse o chamado
                </div>
                
                <a href='" . obter_url_base_sistema() . "/meus_chamados_prestador.php' class='btn'>
                    🔍 Ver no Sistema → Detalhes Completos
                </a>
                
                <div class='footer'>
                    <p><strong>Solicitação de Serviços Nova⚡Fase</strong> - " . date('Y') . "</p>
                    <p>Este é um email automático. Clique no botão acima para interagir com o sistema.</p>
                </div>
            </div>
        </div>
    </body>
    </html>
    ";
    
    return $html;
}

// Enviar notificação de novo chamado por email
function notificar_por_email($prestador, $chamado_id) {
    $chamado = function_exists('obter_chamado_por_id')
        ? obter_chamado_por_id($chamado_id)
        : obter_chamado($chamado_id);
    if (!$chamado) {
        return false;
    }

    $categoria = $chamado['categoria'] ?? 'Geral';
    $prioridade = $chamado['priority'] ?? 'media';
    $descricao_completa = $chamado['descricao'] ?? '';
    
    $assunto = "🔔 Novo chamado: $categoria - " . $chamado['titulo'];
    $corpo_html = gerar_email_notificacao($prestador['nome'], $chamado['titulo'], $categoria, $chamado_id, $descricao_completa, $prioridade);

    return enviar_email_local($prestador['email'], $assunto, $corpo_html);
}

// Obter histórico de emails enviados
function obter_historico_emails() {
    $log_file = __DIR__ . '/../logs/emails.log';
    
    if (!file_exists($log_file)) {
        return [];
    }
    
    $conteudo = file_get_contents($log_file);
    $emails = [];
    $blocks = explode(str_repeat("=", 80), $conteudo);
    
    foreach ($blocks as $block) {
        $block = trim($block);
        if (!empty($block)) {
            $email = json_decode($block, true);
            if ($email) {
                $emails[] = $email;
            }
        }
    }
    
    return array_reverse($emails);
}

function gerar_email_alerta_manutencao_admin($admin_nome, $equipamento, $dias_atraso, $data_vencimento) {
    $nome = htmlspecialchars($equipamento['nome'] ?? 'Equipamento');
    $setor = htmlspecialchars($equipamento['setor'] ?? '-');
    $local = htmlspecialchars($equipamento['local'] ?? '-');
    $marca = htmlspecialchars($equipamento['marca'] ?? '-');
    $modelo = htmlspecialchars($equipamento['modelo'] ?? '-');
    $tipo = htmlspecialchars($equipamento['tipo'] ?? '-');
    $atraso = abs(intval($dias_atraso));
    $venc = htmlspecialchars($data_vencimento);
    $id = intval($equipamento['id'] ?? 0);

    return "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; color: #222; }
            .wrap { max-width: 640px; margin: 0 auto; background: #f8fafc; padding: 20px; }
            .card { background: #fff; border-radius: 10px; padding: 24px; border: 1px solid #e5e7eb; }
            h1 { color: #b91c1c; margin: 0 0 14px 0; }
            .warning { background: #fee2e2; border-left: 4px solid #dc2626; padding: 12px; border-radius: 6px; margin: 12px 0; }
            .row { margin: 8px 0; padding: 10px; background: #f8fafc; border-radius: 6px; }
            .label { color: #64748b; font-size: 12px; text-transform: uppercase; font-weight: 700; }
            .value { color: #111827; font-size: 14px; margin-top: 4px; }
            .btn { display: inline-block; margin-top: 16px; background: #0f766e; color: #fff; text-decoration: none; padding: 10px 16px; border-radius: 8px; font-weight: 700; }
            .footer { margin-top: 16px; color: #64748b; font-size: 12px; }
        </style>
    </head>
    <body>
        <div class='wrap'>
            <div class='card'>
                <h1>⚠️ Manutenção Preventiva Vencida</h1>
                <p>Olá " . htmlspecialchars($admin_nome) . ", identificamos um equipamento com manutenção preventiva vencida.</p>

                <div class='warning'>
                    Equipamento <strong>{$nome}</strong> está vencido há <strong>{$atraso} dia(s)</strong>.<br>
                    Data prevista para preventiva: <strong>{$venc}</strong>.
                </div>

                <div class='row'><div class='label'>Equipamento</div><div class='value'>#{$id} - {$nome}</div></div>
                <div class='row'><div class='label'>Setor / Local</div><div class='value'>{$setor} / {$local}</div></div>
                <div class='row'><div class='label'>Tipo</div><div class='value'>{$tipo}</div></div>
                <div class='row'><div class='label'>Marca / Modelo</div><div class='value'>{$marca} / {$modelo}</div></div>

                <a href='" . obter_url_base_sistema() . "/equipamentos_admin.php?editar={$id}' class='btn'>Abrir Equipamento</a>

                <div class='footer'>
                    Alerta gerado automaticamente pelo Solicitação de Serviços Nova⚡Fase em " . date('d/m/Y H:i') . ".
                </div>
            </div>
        </div>
    </body>
    </html>
    ";
}

function notificar_admins_alerta_manutencao($equipamento, $dias_atraso, $data_vencimento) {
    if (!function_exists('carregar_usuarios')) {
        return 0;
    }

    $usuarios = carregar_usuarios();
    $enviados = 0;

    foreach ($usuarios as $usuario) {
        if (($usuario['tipo'] ?? '') !== 'admin') {
            continue;
        }

        $email = trim($usuario['email'] ?? '');
        if ($email === '') {
            continue;
        }

        $assunto = '⚠️ Preventiva vencida: ' . ($equipamento['nome'] ?? 'Equipamento') . ' (' . ($equipamento['setor'] ?? '-') . ')';
        $html = gerar_email_alerta_manutencao_admin($usuario['nome'] ?? 'Admin', $equipamento, $dias_atraso, $data_vencimento);

        enviar_email_local($email, $assunto, $html);
        $enviados++;
    }

    return $enviados;
}
?>


