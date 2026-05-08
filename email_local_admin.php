<?php
require_once 'includes/auth_local.php';
require_once 'includes/email_local.php';

verificar_login();

// Apenas admin pode ver este painel
if (!eh_admin()) {
    header("Location: index.php");
    exit();
}

$emails = obter_historico_emails();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico de Emails Locais</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app-mobile.css">
    <style>
        body { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .container { max-width: 1200px; margin: 20px auto; background: white; padding: 30px; border-radius: 10px; }
        h1 { color: #333; margin-bottom: 30px; }
        .stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; border-radius: 8px; text-align: center; }
        .stat-card h3 { margin: 0; font-size: 24px; }
        .stat-card p { margin: 5px 0 0 0; opacity: 0.9; }
        .email-item { background: #f9f9f9; padding: 20px; margin-bottom: 15px; border-radius: 8px; border-left: 4px solid #667eea; }
        .email-header { display: flex; justify-content: space-between; margin-bottom: 12px; }
        .email-header strong { color: #333; }
        .email-timestamp { font-size: 12px; color: #7b8794; }
        .email-assunto { color: #667eea; font-weight: bold; margin-bottom: 10px; }
        .email-corpo { background: white; padding: 15px; border-radius: 6px; border: 1px solid #eee; font-family: monospace; font-size: 12px; max-height: 200px; overflow-y: auto; white-space: pre-wrap; }
        .email-corpo-html { display: none; }
        .btn-toggle { background: #667eea; color: white; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer; font-size: 12px; }
        .btn-toggle:hover { background: #764ba2; }
        .back-link { display: inline-block; margin-bottom: 20px; color: #667eea; text-decoration: none; font-weight: bold; }
        .back-link:hover { text-decoration: underline; }
        .empty-state { text-align: center; padding: 40px; background: #f9f9f9; border-radius: 8px; }
        .empty-state-message { color: #5f6b7a; font-size: 16px; }
        .info-panel { background: #f9f9f9; padding: 20px; border-radius: 8px; margin-top: 30px; border-left: 4px solid #667eea; }

        [data-theme="dark"] {
            background: linear-gradient(135deg, #060606 0%, #101522 100%);
        }

        [data-theme="dark"] .container,
        [data-theme="dark"] .email-item,
        [data-theme="dark"] .info-panel,
        [data-theme="dark"] .empty-state,
        [data-theme="dark"] .email-corpo {
            background: rgba(18, 18, 18, 0.96);
            color: #e5e7eb;
        }

        [data-theme="dark"] h1,
        [data-theme="dark"] h2,
        [data-theme="dark"] h3,
        [data-theme="dark"] .email-header strong,
        [data-theme="dark"] .email-corpo,
        [data-theme="dark"] .info-panel {
            color: #f3f4f6;
        }

        [data-theme="dark"] .email-timestamp,
        [data-theme="dark"] .empty-state-message,
        [data-theme="dark"] .info-panel li,
        [data-theme="dark"] .info-panel code {
            color: #cbd5e1;
        }

        [data-theme="dark"] .email-corpo {
            border-color: rgba(255, 255, 255, 0.08);
        }

        [data-theme="dark"] .back-link {
            color: #93c5fd;
        }
    </style>
</head>
<body data-user-type="<?php echo htmlspecialchars($_SESSION['usuario_tipo'] ?? 'admin'); ?>">
<div class="container">
    <a href="admin_local.php" class="back-link">← Voltar para Admin</a>
    
    <h1>Histórico de Emails Locais</h1>
    
    <div class="stats">
        <div class="stat-card">
            <h3><?php echo count($emails); ?></h3>
            <p>Total de Emails</p>
        </div>
        <div class="stat-card">
            <h3><?php 
                $unique_destinatarios = [];
                foreach ($emails as $email) {
                    $unique_destinatarios[$email['destinatario']] = true;
                }
                echo count($unique_destinatarios);
            ?></h3>
            <p>Destinatários únicos</p>
        </div>
        <div class="stat-card">
            <h3><?php echo date('H:i'); ?></h3>
            <p>Última Atualização</p>
        </div>
    </div>
    
    <?php if (empty($emails)): ?>
        <div class="empty-state">
            <p class="empty-state-message">
                <strong>Nenhum email enviado ainda.</strong><br>
                Crie um novo chamado para enviar notificações por email.
            </p>
        </div>
    <?php else: ?>
    
    <h2>Detalhes dos Emails</h2>
    
    <?php foreach ($emails as $idx => $email): ?>
    <div class="email-item">
        <div class="email-header">
            <div>
                <strong>Para: <?php echo htmlspecialchars($email['destinatario']); ?></strong>
                <span class="email-timestamp"><?php echo $email['timestamp']; ?></span>
            </div>
            <button class="btn-toggle" onclick="toggleEmail(<?php echo $idx; ?>)">Visualizar</button>
        </div>
        
        <div class="email-assunto">
            <?php echo htmlspecialchars($email['assunto']); ?>
        </div>
        
        <div class="email-corpo" id="email-corpo-<?php echo $idx; ?>">
<?php echo htmlspecialchars($email['corpo']); ?>
        </div>
        
        <div class="email-corpo-html" id="email-html-<?php echo $idx; ?>">
            <?php echo $email['corpo_html']; ?>
        </div>
    </div>
    <?php endforeach; ?>
    
    <?php endif; ?>
    
    <div class="info-panel">
        <h3>Como Funciona</h3>
        <ul>
            <li><strong>Emails Locais:</strong> Todos os emails são registrados nesta página</li>
            <li><strong>Mailhog:</strong> Se tiver Mailhog configurado, os emails também aparecem lá</li>
            <li><strong>Modo Simulado:</strong> Funciona sem configuração externa, apenas para testes</li>
            <li><strong>Arquivo de Log:</strong> Emails também são salvos em <code>logs/emails.log</code></li>
        </ul>
    </div>
</div>

<script>
function toggleEmail(index) {
    const corpo = document.getElementById(`email-corpo-${index}`);
    const html = document.getElementById(`email-html-${index}`);
    
    if (corpo.style.display === 'none') {
        corpo.style.display = 'block';
        html.style.display = 'none';
    } else {
        corpo.style.display = 'none';
        html.style.display = 'block';
    }
}
</script>

<!-- Theme Manager Script -->
<script src="js/theme-manager.js"></script>
<script src="js/app-mobile.js"></script>
</body>
</html>


