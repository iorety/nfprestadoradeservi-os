<?php

if (!defined('DATA_NOTIFICACOES_CELULAR')) {
    define('DATA_NOTIFICACOES_CELULAR', __DIR__ . '/../data/notificacoes_celular_historico.json');
}

function celular_notificacoes_habilitadas() {
    if (!function_exists('carregar_configuracoes_sistema')) {
        return false;
    }

    $configuracoes = carregar_configuracoes_sistema();
    return !empty($configuracoes['notificacoes_celular_ativas']);
}

function celular_tipo_padrao() {
    if (!function_exists('carregar_configuracoes_sistema')) {
        return 'whatsapp';
    }

    $configuracoes = carregar_configuracoes_sistema();
    $tipo = mb_strtolower(trim((string)($configuracoes['notificacoes_celular_tipo'] ?? 'whatsapp')));

    return in_array($tipo, ['whatsapp', 'sms'], true) ? $tipo : 'whatsapp';
}

function celular_normalizar_telefone($telefone) {
    return preg_replace('/\D+/', '', (string)$telefone);
}

function salvar_historico_notificacao_celular($registro) {
    if (function_exists('carregar_json') && function_exists('salvar_json')) {
        $historico = carregar_json(DATA_NOTIFICACOES_CELULAR, []);
        $historico[] = $registro;
        salvar_json(DATA_NOTIFICACOES_CELULAR, $historico);
        return;
    }

    $historico = [];
    if (file_exists(DATA_NOTIFICACOES_CELULAR)) {
        $conteudo = file_get_contents(DATA_NOTIFICACOES_CELULAR);
        $decodificado = json_decode($conteudo, true);
        if (is_array($decodificado)) {
            $historico = $decodificado;
        }
    }

    $historico[] = $registro;
    file_put_contents(DATA_NOTIFICACOES_CELULAR, json_encode($historico, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function enviar_notificacao_celular($telefone, $mensagem, $tipo = 'whatsapp') {
    $telefone_limpo = celular_normalizar_telefone($telefone);

    if ($telefone_limpo === '' || strlen($telefone_limpo) < 10) {
        return [
            'ok' => false,
            'erro' => 'Telefone inválido para envio.',
        ];
    }

    if (!celular_notificacoes_habilitadas()) {
        return [
            'ok' => false,
            'erro' => 'Notificações por celular estão desativadas.',
        ];
    }

    // ─── PRIORIDADE 1: Meta Cloud API (WhatsApp oficial) ───
    if ($tipo === 'whatsapp') {
        $api_file = __DIR__ . '/whatsapp_api.php';
        if (file_exists($api_file)) {
            require_once $api_file;
            $api = new EvolutionWhatsAppAPI();
            if ($api->verificar_conexao()) {
                $resultado_api = $api->enviar_mensagem($telefone_limpo, $mensagem);

                $registro = [
                    'id'         => uniqid('cel_', true),
                    'telefone'   => $telefone_limpo,
                    'tipo'       => 'whatsapp_cloud_api',
                    'mensagem'   => $mensagem,
                    'status'     => !empty($resultado_api['sucesso']) ? 'enviado_real' : 'erro_real',
                    'detalhe'    => $resultado_api['message_id'] ?? ($resultado_api['erro'] ?? null),
                    'enviado_em' => date('Y-m-d H:i:s'),
                ];
                salvar_historico_notificacao_celular($registro);

                if (!empty($resultado_api['sucesso'])) {
                    return [
                        'ok'     => true,
                        'id'     => $registro['id'],
                        'status' => 'enviado_real',
                    ];
                }
                // Cloud API falhou, tentar CallMeBot como fallback
            }
        }
    }

    // ─── PRIORIDADE 2: CallMeBot (fallback) ───
    if ($tipo === 'whatsapp' && function_exists('carregar_configuracoes_sistema')) {
        $config = carregar_configuracoes_sistema();
        $callmebot_ativo = !empty($config['callmebot_ativo']) || (getenv('CALLMEBOT_ATIVO') === 'true');
        $apikey = trim((string)($config['callmebot_apikey'] ?? getenv('CALLMEBOT_APIKEY') ?: ''));

        if ($callmebot_ativo && $apikey !== '') {
            $resultado_real = _enviar_callmebot($telefone_limpo, $mensagem, $apikey);

            $registro = [
                'id'         => uniqid('cel_', true),
                'telefone'   => $telefone_limpo,
                'tipo'       => 'whatsapp_callmebot',
                'mensagem'   => $mensagem,
                'status'     => $resultado_real['ok'] ? 'enviado_real' : 'erro_real',
                'detalhe'    => $resultado_real['detalhe'] ?? null,
                'enviado_em' => date('Y-m-d H:i:s'),
            ];
            salvar_historico_notificacao_celular($registro);

            return [
                'ok'     => $resultado_real['ok'],
                'id'     => $registro['id'],
                'status' => $registro['status'],
                'erro'   => $resultado_real['ok'] ? null : ($resultado_real['erro'] ?? 'Falha no envio'),
            ];
        }
    }

    // Modo simulado (sem credenciais ou tipo SMS)
    $registro = [
        'id'         => uniqid('cel_', true),
        'telefone'   => $telefone_limpo,
        'tipo'       => $tipo,
        'mensagem'   => $mensagem,
        'status'     => 'enviado_simulado',
        'enviado_em' => date('Y-m-d H:i:s'),
    ];

    salvar_historico_notificacao_celular($registro);

    return [
        'ok'     => true,
        'id'     => $registro['id'],
        'status' => $registro['status'],
    ];
}

/**
 * Envia mensagem via CallMeBot WhatsApp API.
 * Documentação: https://www.callmebot.com/blog/free-api-whatsapp-messages/
 *
 * O telefone deve estar no formato internacional sem '+' (ex: 5511999990001).
 * A apikey é fornecida pelo CallMeBot ao ativar o número.
 */
function _enviar_callmebot($telefone, $mensagem, $apikey) {
    $url = 'https://api.callmebot.com/whatsapp.php?'
        . 'phone='   . urlencode('+' . $telefone)
        . '&text='   . urlencode($mensagem)
        . '&apikey=' . urlencode($apikey);

    $context = stream_context_create([
        'http' => [
            'method'          => 'GET',
            'timeout'         => 10,
            'ignore_errors'   => true,
            'follow_location' => 1,
            'max_redirects'   => 3,
        ],
        'ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
        ],
    ]);

    $resposta = @file_get_contents($url, false, $context);

    if ($resposta === false) {
        return ['ok' => false, 'erro' => 'Sem resposta do CallMeBot (timeout ou falha de rede).', 'detalhe' => null];
    }

    // CallMeBot retorna texto com "Message queued." em caso de sucesso
    $ok = (stripos($resposta, 'Message queued') !== false || stripos($resposta, 'queued') !== false);

    return [
        'ok'      => $ok,
        'erro'    => $ok ? null : 'CallMeBot retornou erro: ' . substr(strip_tags($resposta), 0, 120),
        'detalhe' => substr(strip_tags($resposta), 0, 200),
    ];
}

function notificar_prestador_completo($prestador_id, $chamado_id, $enviar_sms = true, $enviar_whatsapp = true, $sms_fallback_quando_whatsapp_falhar = false) {
    if (!function_exists('notificar_prestador') || !function_exists('obter_prestador') || !function_exists('obter_chamado')) {
        return [
            'dashboard' => false,
            'celular' => false,
            'whatsapp_enviado' => false,
            'sms_enviado' => false,
            'erro' => 'Dependências de notificação indisponíveis.',
        ];
    }

    $prestador_id = intval($prestador_id);
    $chamado_id = intval($chamado_id);

    $notificacao_dashboard = notificar_prestador($prestador_id, $chamado_id);
    $resultado = [
        'dashboard' => is_array($notificacao_dashboard),
        'celular' => false,
        'whatsapp_enviado' => false,
        'sms_enviado' => false,
        'erro' => null,
    ];

    if (!celular_notificacoes_habilitadas()) {
        return $resultado;
    }

    $prestador = obter_prestador($prestador_id);
    $chamado = function_exists('obter_chamado_por_id')
        ? obter_chamado_por_id($chamado_id)
        : obter_chamado($chamado_id);

    if (!$prestador || !$chamado) {
        $resultado['erro'] = 'Prestador ou chamado não encontrado para notificação celular.';
        return $resultado;
    }

    if (!$enviar_sms && !$enviar_whatsapp) {
        return $resultado;
    }

    $mensagem = "🔔 Novo chamado disponível!\n\n"
        . "Prestador: " . ($prestador['nome'] ?? 'Prestador') . "\n"
        . "Serviço: " . ($chamado['categoria'] ?? 'Geral') . "\n"
        . "Descrição: " . ($chamado['titulo'] ?? 'Sem título') . "\n\n"
        . 'Acesse: ' . obter_url_base_sistema() . '/meus_chamados_prestador.php';

    $erros = [];

    if ($enviar_whatsapp) {
        $envio_whatsapp = enviar_notificacao_celular($prestador['telefone'] ?? '', $mensagem, 'whatsapp');
        $resultado['whatsapp_enviado'] = !empty($envio_whatsapp['ok']);
        if (!$resultado['whatsapp_enviado']) {
            $erros[] = 'WhatsApp: ' . ($envio_whatsapp['erro'] ?? 'falha no envio');
        }
    }

    $deve_enviar_sms = $enviar_sms;
    if (!$deve_enviar_sms && $sms_fallback_quando_whatsapp_falhar && $enviar_whatsapp && !$resultado['whatsapp_enviado']) {
        $deve_enviar_sms = true;
    }

    if ($deve_enviar_sms) {
        $envio_sms = enviar_notificacao_celular($prestador['telefone'] ?? '', $mensagem, 'sms');
        $resultado['sms_enviado'] = !empty($envio_sms['ok']);
        if (!$resultado['sms_enviado']) {
            $erros[] = 'SMS: ' . ($envio_sms['erro'] ?? 'falha no envio');
        }
    }

    $resultado['celular'] = $resultado['whatsapp_enviado'] || $resultado['sms_enviado'];
    if (!$resultado['celular'] && !empty($erros)) {
        $resultado['erro'] = implode(' | ', $erros);
    }

    return $resultado;
}

function obter_historico_notificacoes_celular() {
    if (function_exists('carregar_json')) {
        return carregar_json(DATA_NOTIFICACOES_CELULAR, []);
    }

    if (!file_exists(DATA_NOTIFICACOES_CELULAR)) {
        return [];
    }

    $conteudo = file_get_contents(DATA_NOTIFICACOES_CELULAR);
    $dados = json_decode($conteudo, true);
    return is_array($dados) ? $dados : [];
}

function obter_telefone_admin_whatsapp() {
    if (!function_exists('carregar_configuracoes_sistema')) {
        return '';
    }

    $config = carregar_configuracoes_sistema();
    return celular_normalizar_telefone($config['telefone_admin_whatsapp'] ?? '');
}

function notificar_admin_whatsapp($chamado, $prestadores_notificados = 0) {
    $telefone_admin = obter_telefone_admin_whatsapp();
    if ($telefone_admin === '' || strlen($telefone_admin) < 10) {
        return ['ok' => false, 'erro' => 'Telefone do administrador não configurado.'];
    }

    if (!celular_notificacoes_habilitadas()) {
        return ['ok' => false, 'erro' => 'Notificações por celular desativadas.'];
    }

    $titulo = $chamado['titulo'] ?? 'Sem título';
    $categoria = $chamado['categoria'] ?? 'Geral';
    $prioridade = mb_strtoupper($chamado['priority'] ?? 'media');
    $origem = ($chamado['origem'] ?? 'interna') === 'publico_iluminacao' ? 'Público' : 'Interno';
    $id = $chamado['id'] ?? '?';

    $mensagem = "📋 *ADMIN* - Novo chamado #$id\n\n"
        . "📌 $titulo\n"
        . "🏷️ $categoria\n"
        . "⚡ Prioridade: $prioridade\n"
        . "📍 Origem: $origem\n"
        . "👷 Prestadores notificados: $prestadores_notificados\n\n"
        . "Acesse: " . obter_url_base_sistema() . "/ver_chamado.php?id=$id";

    return enviar_notificacao_celular($telefone_admin, $mensagem, 'whatsapp');
}

?>
