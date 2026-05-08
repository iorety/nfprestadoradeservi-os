<?php
require_once 'includes/whatsapp_api.php';

$api = new EvolutionWhatsAppAPI();

echo "═══════════════════════════════════════\n";
echo "📱 REENVIO - Notificação para (19) 98815-5184\n";
echo "═══════════════════════════════════════\n\n";

// Dados do chamado real (do log)
$numero = '(19) 98815-5184';
$protocolo = 5;  // ID do chamado real
$mensagem = "✅ *Solicitação Registrada!*\n\n" .
            "Protocolo: #{$protocolo}\n" .
            "Endereço: rua abo, 151\n" .
            "Descrição: Iluminação Pública - rua abo, nº 151\n\n" .
            "Você receberá atualizações neste número.";

echo "Número: {$numero}\n";
echo "Protocolo: #{$protocolo}\n\n";

$resultado = $api->enviar_mensagem($numero, $mensagem, null, true);

echo "📊 Resultado:\n";
echo json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n\n";

if ($resultado['sucesso']) {
    echo "✅ SUCESSO!\n";
    if ($resultado['tipo'] === 'fallback_wame') {
        echo "🔗 Link: " . $resultado['link'] . "\n";
    }
} else {
    echo "❌ FALHA: " . ($resultado['erro'] ?? 'Desconhecido') . "\n";
}
