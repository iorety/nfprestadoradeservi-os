<?php
/**
 * FUNÇÕES DE INTEGRAÇÃO - NOTIFICAÇÕES + EVOLUTION API
 * 
 * Envia notificações via WhatsApp usando Evolution API
 * Funciona com qualquer sistema de clientes cadastrados
 */

// ==========================================
// ENVIAR NOTIFICAÇÃO VIA EVOLUTION API
// ==========================================

function enviar_notificacao_whatsapp_cliente($numero, $mensagem, $nome_cliente = null, $id_cliente = null) {
    /**
     * Envia notificação real via WhatsApp (Evolution API)
     * 
     * @param string $numero Número do cliente (com ou sem formatação)
     * @param string $mensagem Texto da mensagem
     * @param string $nome_cliente Opcional: nome do cliente para logging
     * @param int $id_cliente Opcional: ID do cliente para rastreamento
     * 
     * @return array [sucesso => bool, message_id => string, erro => string]
     */
    
    // Carregar API
    require_once __DIR__ . '/whatsapp_api.php';
    $api = new EvolutionWhatsAppAPI();
    
    // Detectar ambiente
    // Se Evolution API estiver disponível no servidor, usar
    // Senão, usar fallback (gerar link wa.me)
    
    $resultado = $api->enviar_mensagem($numero, $mensagem);
    
    // Log detalhado
    $log = [
        'timestamp' => date('Y-m-d H:i:s'),
        'tipo' => 'whatsapp_client',
        'numero' => $numero,
        'nome_cliente' => $nome_cliente,
        'id_cliente' => $id_cliente,
        'sucesso' => $resultado['sucesso'] ? 1 : 0,
        'message_id' => $resultado['message_id'] ?? null,
        'erro' => $resultado['erro'] ?? null,
        'tamanho_msg' => strlen($mensagem)
    ];
    
    // Salvar em histórico
    $arquivo_historico = __DIR__ . '/../data/whatsapp_clientes_historico.json';
    $historico = [];
    
    if (file_exists($arquivo_historico)) {
        $historico = json_decode(file_get_contents($arquivo_historico), true) ?? [];
    }
    
    $historico[] = $log;
    
    // Manter apenas últimos 1000 registros
    if (count($historico) > 1000) {
        $historico = array_slice($historico, -1000);
    }
    
    file_put_contents($arquivo_historico, json_encode($historico, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    
    return $resultado;
}

// ==========================================
// ENVIAR PARA MÚLTIPLOS CLIENTES
// ==========================================

function enviar_notificacao_whatsapp_lote($clientes, $mensagem, $nome_campanha = null) {
    /**
     * Envia notificação em lote para vários clientes
     * 
     * @param array $clientes Array com estrutura:
     *   [
     *     ['numero' => '11987654321', 'nome' => 'João', 'id' => 1],
     *     ['numero' => '11987654322', 'nome' => 'Maria', 'id' => 2],
     *   ]
     * @param string $mensagem Texto das mensagens
     * @param string $nome_campanha Opcional: nome da campanha para logging
     * 
     * @return array Resumo com total, sucesso, falha, etc.
     */
    
    require_once __DIR__ . '/whatsapp_api.php';
    $api = new EvolutionWhatsAppAPI();
    
    $resumo = [
        'timestamp' => date('Y-m-d H:i:s'),
        'campanha' => $nome_campanha ?? 'sem-nome',
        'total' => 0,
        'sucesso' => 0,
        'falha' => 0,
        'detalhes' => []
    ];
    
    $historico_arquivo = __DIR__ . '/../data/whatsapp_clientes_historico.json';
    $historico = [];
    
    if (file_exists($historico_arquivo)) {
        $historico = json_decode(file_get_contents($historico_arquivo), true) ?? [];
    }
    
    foreach ($clientes as $cliente) {
        $numero = $cliente['numero'] ?? $cliente;
        $nome = $cliente['nome'] ?? 'Cliente';
        $id = $cliente['id'] ?? null;
        
        $resumo['total']++;
        
        // Enviar
        $resultado = $api->enviar_mensagem($numero, $mensagem);
        
        if ($resultado['sucesso']) {
            $resumo['sucesso']++;
        } else {
            $resumo['falha']++;
        }
        
        // Registrar no histórico
        $historico[] = [
            'timestamp' => date('Y-m-d H:i:s'),
            'tipo' => 'whatsapp_lote',
            'campanha' => $nome_campanha,
            'numero' => $numero,
            'nome_cliente' => $nome,
            'id_cliente' => $id,
            'sucesso' => $resultado['sucesso'] ? 1 : 0,
            'message_id' => $resultado['message_id'] ?? null,
            'erro' => $resultado['erro'] ?? null
        ];
        
        $resumo['detalhes'][] = [
            'numero' => $numero,
            'nome' => $nome,
            'sucesso' => $resultado['sucesso'],
            'message_id' => $resultado['message_id'] ?? null
        ];
        
        // Aguardar 500ms entre envios
        usleep(500000);
    }
    
    // Salvar histórico
    if (count($historico) > 1000) {
        $historico = array_slice($historico, -1000);
    }
    
    file_put_contents($historico_arquivo, json_encode($historico, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    
    // Calcular taxa
    $resumo['taxa_sucesso'] = $resumo['total'] > 0 ? round(($resumo['sucesso'] / $resumo['total']) * 100, 2) . '%' : '0%';
    
    return $resumo;
}

// ==========================================
// CONSTRUTOR DE MENSAGENS
// ==========================================

function construir_mensagem_notificacao($tipo, $dados) {
    /**
     * Constrói mensagem formatada para notificação
     * 
     * @param string $tipo Tipo: 'criacao', 'aceite', 'concluido', etc.
     * @param array $dados Dados do chamado/solicitação
     * 
     * @return string Mensagem formatada
     */
    
    $mensagens = [
        'criacao' => function($d) {
            return sprintf(
                "✅ *Solicitação Registrada!*\n\n" .
                "Protocolo: %s\n" .
                "Endereço: %s, %s\n" .
                "Descrição: %s\n\n" .
                "Você receberá atualizações neste número.",
                $d['protocolo'] ?? '#????',
                $d['rua'] ?? 'Rua?',
                $d['numero_ponto'] ?? '??',
                substr($d['descricao'] ?? 'N/A', 0, 50)
            );
        },
        
        'aceite' => function($d) {
            return sprintf(
                "🚀 *Solicitação Aceita!*\n\n" .
                "Protocolo: %s\n" .
                "Status: Em andamento\n" .
                "Prestador: %s\n\n" .
                "Acompanhando seu atendimento...",
                $d['protocolo'] ?? '#????',
                $d['prestador_nome'] ?? 'Profissional'
            );
        },
        
        'concluido' => function($d) {
            return sprintf(
                "✨ *Solicitação Concluída!*\n\n" .
                "Protocolo: %s\n" .
                "Status: Finalizado\n\n" .
                "Obrigado por utilizar nossos serviços!",
                $d['protocolo'] ?? '#????'
            );
        }
    ];
    
    if (isset($mensagens[$tipo])) {
        return $mensagens[$tipo]($dados);
    }
    
    return "📬 Notificação de Status\n\nProtocolo: " . ($dados['protocolo'] ?? '????');
}

// ==========================================
// OBTER HISTÓRICO POR CLIENTE
// ==========================================

function obter_notificacoes_cliente($numero, $dias = 30) {
    /**
     * Retorna histórico de notificações enviadas para um cliente
     */
    
    $arquivo = __DIR__ . '/../data/whatsapp_clientes_historico.json';
    
    if (!file_exists($arquivo)) {
        return [];
    }
    
    $historico = json_decode(file_get_contents($arquivo), true) ?? [];
    
    // Normalizar número para comparação
    $numero = preg_replace('/[^0-9]/', '', $numero);
    
    // Filtrar por número
    $resultado = array_filter($historico, function($e) use ($numero) {
        $num_e = preg_replace('/[^0-9]/', '', $e['numero'] ?? '');
        return strpos($num_e, substr($numero, -11)) !== false;
    });
    
    // Filtrar por data
    $data_limite = date('Y-m-d', strtotime("-{$dias} days"));
    $resultado = array_filter($resultado, function($e) use ($data_limite) {
        return substr($e['timestamp'], 0, 10) >= $data_limite;
    });
    
    // Ordenar por data (mais recente primeiro)
    usort($resultado, function($a, $b) {
        return strtotime($b['timestamp']) - strtotime($a['timestamp']);
    });
    
    return array_values($resultado);
}

// ==========================================
// ESTATÍSTICAS DE NOTIFICAÇÕES
// ==========================================

function obter_stats_notificacoes_whatsapp($dias = 7) {
    /**
     * Retorna estatísticas de notificações WhatsApp enviadas
     */
    
    $arquivo = __DIR__ . '/../data/whatsapp_clientes_historico.json';
    
    if (!file_exists($arquivo)) {
        return [
            'total' => 0,
            'sucesso' => 0,
            'falha' => 0,
            'taxa' => '0%'
        ];
    }
    
    $historico = json_decode(file_get_contents($arquivo), true) ?? [];
    
    // Filtrar por data
    $data_limite = date('Y-m-d', strtotime("-{$dias} days"));
    $historico = array_filter($historico, function($e) use ($data_limite) {
        return substr($e['timestamp'], 0, 10) >= $data_limite;
    });
    
    $total = count($historico);
    $sucesso = count(array_filter($historico, fn($e) => $e['sucesso'] === 1));
    $falha = $total - $sucesso;
    $taxa = $total > 0 ? round(($sucesso / $total) * 100, 2) : 0;
    
    return [
        'periodo' => "{$dias} dias",
        'data_inicio' => $data_limite,
        'total' => $total,
        'sucesso' => $sucesso,
        'falha' => $falha,
        'taxa_sucesso' => "{$taxa}%"
    ];
}

?>
