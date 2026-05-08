<?php
/**
 * NOTIFICAÇÕES PARA CHAMADOS PÚBLICOS
 * Sistema de notificações por Email + WhatsApp
 * 
 * Eventos suportados:
 * - 'criacao': Quando o chamado é criado
 * - 'aceite': Quando um prestador aceita
 * - 'concluido': Quando o serviço é concluído
 */

// Usar funções de email do módulo local
require_once __DIR__ . '/email_local.php';

if (!defined('DATA_NOTIFICACOES_PUBLICO')) {
    define('DATA_NOTIFICACOES_PUBLICO', __DIR__ . '/../data/notificacoes_publico_historico.json');
}

// ============================================
// FUNÇÃO PRINCIPAL
// ============================================

function enviar_notificacao_publico($protocolo, $evento, $chamado) {
    // 1. Enviar EMAIL
    enviar_email_notificacao_publico($protocolo, $evento, $chamado);
    
    // 2. Registrar notificação WhatsApp
    registrar_link_whatsapp_publico($protocolo, $evento, $chamado);
    
    // 3. Registrar histórico
    registrar_historico_notificacao_publico($protocolo, $evento);
    
    return true;
}

// ============================================
// EMAILS
// ============================================

function enviar_email_notificacao_publico($protocolo, $evento, $chamado) {
    // Se não tem email, pula
    if (empty($chamado['email'])) {
        return false;
    }
    
    $emails_templates = [
        'criacao' => [
            'assunto' => "✅ Solicitação Registrada - Protocolo {$protocolo}",
            'corpo' => function($protocolo, $chamado) {
                return "
                <h2 style='color: #2e7d32;'>✅ Sua Solicitação Foi Registrada!</h2>
                
                <div style='background: #f5f5f5; padding: 15px; border-radius: 5px; margin: 20px 0;'>
                    <p><strong>Protocolo:</strong> <span style='font-size: 18px; color: #1976d2;'>{$protocolo}</span></p>
                    <p><strong>Local:</strong> {$chamado['rua']}, nº {$chamado['numero_ponto']}</p>
                    <p><strong>Descrição:</strong> {$chamado['descricao']}</p>
                    <p><strong>Data/Hora:</strong> {$chamado['data_criacao']}</p>
                </div>
                
                <p>Você será notificado por email e WhatsApp quando um prestador aceitar sua solicitação.</p>
                
                <p><strong>📱 Guarde o protocolo para futuras consultas.</strong></p>
                
                <hr>
                <p style='color: #999; font-size: 12px;'>
                    Sistema de Iluminação Pública<br>
                    Este é um email automático, não responda.
                </p>
                ";
            }
        ],
        
        'aceite' => [
            'assunto' => "🚀 Solicitação Aceita - Protocolo {$protocolo}",
            'corpo' => function($protocolo, $chamado) {
                return "
                <h2 style='color: #f57c00;'>🚀 Sua Solicitação Foi Aceita!</h2>
                
                <div style='background: #fff3e0; padding: 15px; border-radius: 5px; margin: 20px 0;'>
                    <p><strong>Protocolo:</strong> {$protocolo}</p>
                    <p><strong>Local:</strong> {$chamado['rua']}, nº {$chamado['numero_ponto']}</p>
                </div>
                
                <p>Um prestador aceitou sua solicitação e iniciará o trabalho em breve.</p>
                <p>Você será notificado quando o serviço for concluído.</p>
                
                <hr>
                <p style='color: #999; font-size: 12px;'>
                    Sistema de Iluminação Pública<br>
                    Este é um email automático, não responda.
                </p>
                ";
            }
        ],
        
        'concluido' => [
            'assunto' => "✨ Trabalho Concluído - Protocolo {$protocolo}",
            'corpo' => function($protocolo, $chamado) {
                return "
                <h2 style='color: #2e7d32;'>✨ Trabalho Concluído!</h2>
                
                <div style='background: #e8f5e9; padding: 15px; border-radius: 5px; margin: 20px 0;'>
                    <p><strong>Protocolo:</strong> {$protocolo}</p>
                    <p><strong>Local:</strong> {$chamado['rua']}, nº {$chamado['numero_ponto']}</p>
                </div>
                
                <p>O serviço foi concluído com sucesso!</p>
                <p>Fotos do trabalho realizado foram anexadas pelo prestador.</p>
                
                <p><strong>Obrigado por usar nosso serviço de iluminação pública!</strong></p>
                
                <hr>
                <p style='color: #999; font-size: 12px;'>
                    Sistema de Iluminação Pública<br>
                    Este é um email automático, não responda.
                </p>
                ";
            }
        ]
    ];
    
    if (!isset($emails_templates[$evento])) {
        return false;
    }
    
    $template = $emails_templates[$evento];
    $assunto = $template['assunto'];
    $corpo_funcao = $template['corpo'];
    $corpo = $corpo_funcao($protocolo, $chamado);
    
    // Enviar usando função existente (se disponível)
    if (function_exists('enviar_email_html')) {
        return enviar_email_html(
            $chamado['email'],
            $assunto,
            $corpo
        );
    } elseif (function_exists('enviar_email_simples')) {
        return enviar_email_simples(
            'contato@sistema.local',
            $chamado['email'],
            $assunto,
            $corpo
        );
    } else {
        // Fallback: salvar em log (usa função de email_local.php)
        registrar_email_log($chamado['email'], $assunto, $corpo);
        return true;
    }
}

// ============================================
// WHATSAPP (via link wa.me)
// ============================================

function registrar_link_whatsapp_publico($protocolo, $evento, $chamado) {
    $telefone = sanitizar_telefone_publico($chamado['telefone']);
    
    $mensagens_whatsapp = [
        'criacao' => "✅ *Solicitação Registrada*\n\n" .
                    "Protocolo: {$protocolo}\n" .
                    "Local: {$chamado['rua']}, nº {$chamado['numero_ponto']}\n" .
                    "Status: Aguardando prestador\n\n" .
                    "Você será notificado quando aceitar! 📱",
        
        'aceite' => "🚀 *Solicitação Aceita!*\n\n" .
                   "Protocolo: {$protocolo}\n" .
                   "Local: {$chamado['rua']}, nº {$chamado['numero_ponto']}\n" .
                   "Status: Em andamento\n\n" .
                   "O prestador iniciará o trabalho em breve! ⏰",
        
        'concluido' => "✨ *Trabalho Concluído!*\n\n" .
                      "Protocolo: {$protocolo}\n" .
                      "Local: {$chamado['rua']}, nº {$chamado['numero_ponto']}\n" .
                      "Status: Finalizado\n\n" .
                      "Obrigado por usar nosso serviço! 🙏"
    ];
    
    $mensagem = $mensagens_whatsapp[$evento] ?? '';
    
    if (empty($mensagem) || empty($telefone)) {
        return false;
    }
    
    $link_whatsapp = gerar_link_whatsapp_publico($telefone, $mensagem);
    
    // Salvar notificação para painel admin
    salvar_notificacao_whatsapp_publico([
        'protocolo' => $protocolo,
        'evento' => $evento,
        'telefone' => $telefone,
        'mensagem' => $mensagem,
        'link' => $link_whatsapp,
        'data_criacao' => date('Y-m-d H:i:s'),
        'status' => 'gerado'
    ]);
    
    return true;
}

function sanitizar_telefone_publico($telefone) {
    // Remove tudo que não é número
    $apenas_numeros = preg_replace('/\D/', '', $telefone);
    
    // Se tiver 11+ dígitos, pega os últimos 11 (remove código país se houver)
    if (strlen($apenas_numeros) > 11) {
        $apenas_numeros = substr($apenas_numeros, -11);
    }
    
    // Se tiver 10, adiciona DDD 11 (São Paulo) como padrão
    if (strlen($apenas_numeros) === 10) {
        $apenas_numeros = '11' . $apenas_numeros;
    }
    
    return $apenas_numeros;
}

function gerar_link_whatsapp_publico($telefone, $mensagem) {
    $mensagem_encoded = urlencode($mensagem);
    return "https://wa.me/55{$telefone}?text={$mensagem_encoded}";
}

function salvar_notificacao_whatsapp_publico($dados) {
    if (!function_exists('carregar_json') || !function_exists('salvar_json')) {
        return false;
    }
    
    $historico = carregar_json(DATA_NOTIFICACOES_PUBLICO, []);
    $historico[] = $dados;
    
    return salvar_json(DATA_NOTIFICACOES_PUBLICO, $historico);
}

// ============================================
// HISTÓRICO
// ============================================

function registrar_historico_notificacao_publico($protocolo, $evento) {
    $arquivo_historico = __DIR__ . '/../data/notificacoes_publico_eventos.json';
    
    $registro = [
        'protocolo' => $protocolo,
        'evento' => $evento,
        'data_evento' => date('Y-m-d H:i:s'),
        'timestamp' => time()
    ];
    
    if (function_exists('carregar_json') && function_exists('salvar_json')) {
        $historico = carregar_json($arquivo_historico, []);
        $historico[] = $registro;
        salvar_json($arquivo_historico, $historico);
    }
}

// ============================================
// CONSULTA DE NOTIFICAÇÕES
// ============================================

function obter_notificacoes_publico($protocolo) {
    if (!function_exists('carregar_json')) {
        return [];
    }
    
    $notificacoes = carregar_json(DATA_NOTIFICACOES_PUBLICO, []);
    return array_filter($notificacoes, function($n) use ($protocolo) {
        return $n['protocolo'] === $protocolo;
    });
}

function obter_link_whatsapp_publico($protocolo, $evento) {
    $notificacoes = obter_notificacoes_publico($protocolo);
    
    foreach ($notificacoes as $notif) {
        if ($notif['evento'] === $evento) {
            return $notif['link'] ?? null;
        }
    }
    
    return null;
}

?>
