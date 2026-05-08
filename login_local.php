<?php
require_once 'includes/auth_local.php';

// Se já está logado, redirecionar para index
if (isset($_SESSION['usuario_id'])) {
    header("Location: index.php");
    exit();
}

$erro = '';
$csrf_token = obter_csrf_token();

$max_tentativas_login = 5;
$bloqueio_login_segundos = 900;
$agora_login = time();
$bloqueado_ate = intval($_SESSION['login_lock_until'] ?? 0);

if ($bloqueado_ate > $agora_login) {
    $restante = $bloqueado_ate - $agora_login;
    $minutos = (int)ceil($restante / 60);
    $erro = "Muitas tentativas de login. Tente novamente em $minutos minuto(s).";
}

// Verificar se o formulário foi enviado
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_post = $_POST['csrf_token'] ?? '';
    $email = $_POST['email'] ?? '';
    $senha = $_POST['senha'] ?? '';

    if (!validar_csrf_token($csrf_post)) {
        $erro = 'Sessão expirada. Atualize a página e tente novamente.';
    } elseif ($bloqueado_ate > $agora_login) {
        // Mantém a mensagem de bloqueio já definida acima
    } elseif (empty($email) || empty($senha)) {
        $erro = "Email e senha são obrigatórios!";
    } else {
        // Autenticar com usuário local
        $usuario = autenticar_local($email, $senha);

        if ($usuario) {
            unset($_SESSION['login_attempts'], $_SESSION['login_lock_until']);
            fazer_login($usuario);
            header("Location: index.php");
            exit();
        } else {
            $tentativas = intval($_SESSION['login_attempts'] ?? 0) + 1;
            $_SESSION['login_attempts'] = $tentativas;

            if ($tentativas >= $max_tentativas_login) {
                $_SESSION['login_lock_until'] = $agora_login + $bloqueio_login_segundos;
                $_SESSION['login_attempts'] = 0;
                $erro = 'Muitas tentativas de login. Tente novamente em 15 minutos.';
            } else {
                $restantes = $max_tentativas_login - $tentativas;
                $erro = "Email ou senha incorretos! Restam $restantes tentativa(s).";
            }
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
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Nova Fase">
    <link rel="manifest" href="manifest.json">
    <link rel="apple-touch-icon" href="icons/icon-192.png">
    <title>Login - Solicitação de Serviços Nova⚡Fase</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app-mobile.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background:
                radial-gradient(circle at 15% 15%, rgba(255, 255, 255, 0.08), transparent 35%),
                radial-gradient(circle at 85% 85%, rgba(255, 255, 255, 0.06), transparent 35%),
                linear-gradient(135deg, #000000 0%, #0b0b0b 55%, #121212 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            color: #f4f4f5;
        }

        .login-container {
            background: #0f0f10;
            border-radius: 16px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55);
            width: 100%;
            max-width: 420px;
            overflow: hidden;
            position: relative;
            border: 1px solid #27272a;
        }

        .login-header {
            background: linear-gradient(135deg, #000000 0%, #111111 100%);
            padding: 40px 40px 30px;
            text-align: center;
            color: white;
            border-bottom: 1px solid #27272a;
        }

        .login-header .logo {
            width: 100px;
            height: 100px;
            position: relative;
            margin: 0 auto 20px;
            animation: logoFloat 4s ease-in-out infinite;
        }

        .logo-hex {
            width: 100%;
            height: 100%;
            position: relative;
        }

        .logo-hex svg {
            width: 100%;
            height: 100%;
            filter: drop-shadow(0 8px 24px rgba(99, 102, 241, 0.25));
        }

        .logo-hex-icon {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 2;
        }

        .logo-hex-icon i {
            font-size: 36px;
            color: #fbbf24;
            filter: drop-shadow(0 2px 6px rgba(251, 191, 36, 0.4));
        }

        .logo-hex-ring {
            position: absolute;
            inset: -6px;
            border-radius: 50%;
            border: 2px solid transparent;
            border-top-color: rgba(99, 102, 241, 0.4);
            border-right-color: rgba(251, 191, 36, 0.3);
            animation: ringRotate 8s linear infinite;
        }

        @keyframes ringRotate {
            to { transform: rotate(360deg); }
        }

        @keyframes logoFloat {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-6px); }
        }

        .login-header h1 {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 6px;
            color: #ffffff;
            letter-spacing: -0.5px;
        }

        .login-header h1 .accent {
            color: #fbbf24;
            font-weight: 800;
        }

        .login-header p {
            font-size: 13px;
            color: #a1a1aa;
            font-weight: 400;
            letter-spacing: 1px;
        }

        .login-form {
            padding: 40px;
        }

        .access-switcher {
            margin-bottom: 24px;
        }

        .access-title {
            font-size: 14px;
            font-weight: 600;
            color: #e4e4e7;
            margin-bottom: 10px;
            text-align: center;
        }

        .access-tab-buttons {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .access-tab-btn {
            border: 1px solid #3f3f46;
            background: #18181b;
            color: #d4d4d8;
            border-radius: 10px;
            padding: 12px 10px;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .access-tab-btn:hover {
            border-color: #71717a;
            color: #f4f4f5;
            transform: translateY(-1px);
        }

        .access-tab-btn.active {
            background: linear-gradient(135deg, #2d2d34 0%, #3f3f46 100%);
            border-color: #a1a1aa;
            color: #ffffff;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.35);
        }

        .access-panel {
            display: none;
            animation: fadeInPanel 0.25s ease;
        }

        .access-panel.active {
            display: block;
        }

        .access-info-box {
            background: #151517;
            border: 1px solid #2f2f35;
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 18px;
        }

        .access-info-box h3 {
            font-size: 15px;
            color: #f4f4f5;
            margin-bottom: 10px;
        }

        .access-info-box ul {
            margin: 0;
            padding-left: 18px;
            display: grid;
            gap: 6px;
            color: #d4d4d8;
            font-size: 13px;
            line-height: 1.45;
        }

        .form-group {
            margin-bottom: 24px;
            position: relative;
        }

        .form-group label {
            display: block;
            font-weight: 500;
            color: #e4e4e7;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .form-group input {
            width: 100%;
            padding: 16px 20px;
            border: 2px solid #3f3f46;
            border-radius: 12px;
            font-size: 16px;
            font-family: inherit;
            transition: all 0.3s ease;
            background: #18181b;
            color: #f4f4f5;
        }

        .form-group input[type="password"],
        .form-group input.password-visible {
            padding-right: 54px;
        }

        .form-group input:focus {
            outline: none;
            border-color: #a1a1aa;
            background: #111113;
            box-shadow: 0 0 0 3px rgba(161, 161, 170, 0.2);
            transform: translateY(-1px);
        }

        .form-group input:hover {
            border-color: #52525b;
        }

        .password-wrapper {
            position: relative;
        }

        .password-toggle {
            position: absolute;
            right: 6px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #a1a1aa;
            cursor: pointer;
            width: 44px;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            transition: color 0.2s, background 0.2s;
            -webkit-tap-highlight-color: transparent;
            touch-action: manipulation;
            font-size: 18px;
        }

        .password-toggle:hover,
        .password-toggle:active {
            color: #e4e4e7;
            background: rgba(255, 255, 255, 0.06);
        }

        .login-btn {
            width: 100%;
            padding: 16px;
            background: linear-gradient(135deg, #1f1f23 0%, #2d2d34 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            font-family: inherit;
            margin-bottom: 24px;
        }

        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.45);
        }

        .login-btn:active {
            transform: translateY(0);
        }

        .login-btn:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }

        .public-entry {
            margin-top: 22px;
            padding: 18px;
            border-radius: 14px;
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.14), rgba(120, 53, 15, 0.18));
            border: 1px solid rgba(245, 158, 11, 0.32);
        }

        .public-entry h3 {
            margin: 0 0 8px;
            font-size: 16px;
            color: #fff7ed;
        }

        .public-entry p {
            margin: 0 0 14px;
            color: #fde7c3;
            font-size: 14px;
            line-height: 1.5;
        }

        @keyframes led-shine {
            0%, 100% { box-shadow: 0 0 25px rgba(251,191,36,0.35), 0 4px 20px rgba(217,119,6,0.4); }
            50% { box-shadow: 0 0 40px rgba(251,191,36,0.5), 0 4px 25px rgba(217,119,6,0.55), 0 0 80px rgba(251,191,36,0.15); }
        }

        .public-entry-btn {
            display: inline-flex;
            width: 100%;
            max-width: 420px;
            justify-content: center;
            align-items: center;
            gap: 12px;
            padding: 20px 30px;
            border-radius: 16px;
            background: linear-gradient(135deg, #fde68a, #fbbf24, #f59e0b, #d97706);
            color: #451a03;
            text-decoration: none;
            font-weight: 800;
            font-size: 18px;
            letter-spacing: 0.3px;
            border: none;
            cursor: pointer;
            transition: all .3s ease;
            box-shadow: 0 0 25px rgba(251,191,36,0.35), 0 4px 20px rgba(217,119,6,0.4);
            animation: led-shine 3s ease-in-out infinite;
            position: relative;
            overflow: hidden;
        }

        .public-entry-btn::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle at 30% 40%, rgba(255,255,255,0.3) 0%, transparent 50%);
            pointer-events: none;
        }

        .public-entry-btn i {
            font-size: 22px;
            filter: drop-shadow(0 0 6px rgba(69,26,3,0.3));
        }

        .public-entry-btn:hover {
            transform: translateY(-3px) scale(1.02);
            box-shadow: 0 0 50px rgba(251,191,36,0.6), 0 0 80px rgba(245,158,11,0.2);
        }

        .public-entry-links {
            display: grid;
            gap: 10px;
        }

        .public-tab-actions {
            margin-top: 14px;
        }

        .switch-tab-link {
            width: 100%;
            border: 1px solid rgba(245, 158, 11, 0.45);
            border-radius: 12px;
            background: rgba(255, 247, 237, 0.08);
            color: #fde7c3;
            padding: 12px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .switch-tab-link:hover {
            color: #fff7ed;
            transform: translateY(-1px);
        }

        .divider {
            text-align: center;
            position: relative;
            margin: 32px 0;
            color: #a1a1aa;
            font-size: 14px;
        }

        .divider::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 1px;
            background: #3f3f46;
        }

        .divider span {
            background: #0f0f10;
            padding: 0 16px;
            position: relative;
            z-index: 1;
        }

        .test-users {
            background: #151517;
            border: 1px solid #2f2f35;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 24px;
        }

        .test-users h4 {
            color: #f4f4f5;
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .test-users .user-list {
            display: grid;
            gap: 12px;
        }

        .user-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 16px;
            background: #1e1e22;
            border-radius: 8px;
            border: 1px solid #33333a;
            font-family: 'Courier New', monospace;
            font-size: 13px;
            transition: all 0.2s ease;
            color: #e4e4e7;
        }

        .user-item:hover {
            border-color: #a1a1aa;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.4);
        }

        .user-role {
            background: #667eea;
            color: white;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 500;
            text-transform: uppercase;
        }

        .user-role.admin {
            background: #f59e0b;
        }

        .user-role.provider {
            background: #10b981;
        }

        .error-message {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #dc2626;
            padding: 16px;
            border-radius: 12px;
            margin-bottom: 24px;
            border: 1px solid #fca5a5;
            font-size: 14px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .error-message i {
            font-size: 18px;
        }

        .success-message {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            color: #059669;
            padding: 16px;
            border-radius: 12px;
            margin-bottom: 24px;
            border: 1px solid #6ee7b7;
            font-size: 14px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .success-message i {
            font-size: 18px;
        }

        .loading {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .loading::after {
            content: '';
            width: 16px;
            height: 16px;
            border: 2px solid #ffffff;
            border-top: 2px solid transparent;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        @media (max-width: 480px) {
            body {
                padding: 10px;
            }

            .login-container {
                margin: 0;
                max-width: none;
                border-radius: 12px;
            }

            .login-header {
                padding: 28px 20px 22px;
            }

            .login-form {
                padding: 28px 20px;
            }

            .login-header h1 {
                font-size: 22px;
            }

            .login-header .logo {
                width: 76px;
                height: 76px;
                margin-bottom: 14px;
            }

            .logo-hex-icon i {
                font-size: 28px;
            }

            .logo-hex-ring {
                inset: -4px;
            }

            .form-group input {
                padding: 14px 16px;
                font-size: 16px;
                border-radius: 10px;
            }

            .form-group input[type="password"],
            .form-group input.password-visible {
                padding-right: 50px;
            }

            .form-group label {
                font-size: 13px;
                margin-bottom: 6px;
            }

            .login-btn {
                padding: 14px;
                font-size: 15px;
                border-radius: 10px;
            }

            .access-tab-buttons {
                gap: 8px;
            }

            .access-tab-btn {
                padding: 10px 8px;
                font-size: 12px;
            }
        }

        /* Animações de entrada */
        .login-container {
            animation: slideIn 0.6s ease-out;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes fadeInPanel {
            from {
                opacity: 0;
                transform: translateY(8px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Focus trap para acessibilidade */
        .login-container:focus-within {
            box-shadow: 0 24px 70px rgba(0, 0, 0, 0.65);
        }
    </style>
</head>
<body>
    <style>
    .portal-back-btn {
        position: fixed; top: 14px; left: 14px;
        display: inline-flex; align-items: center; gap: 6px;
        padding: 7px 15px;
        background: rgba(10,10,10,0.55);
        border: 1px solid rgba(255,215,0,0.28);
        border-radius: 22px;
        color: rgba(255,215,0,0.88);
        text-decoration: none;
        font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
        font-size: 12px; font-weight: 600; letter-spacing: .3px;
        backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px);
        z-index: 9999;
        transition: all .25s ease;
    }
    .portal-back-btn:hover {
        background: rgba(255,215,0,0.12);
        border-color: rgba(255,215,0,.55);
        color: #FFD700;
        text-decoration: none;
        transform: translateX(-3px);
    }
    </style>
    <a href="../" class="portal-back-btn" title="Voltar ao Portal Grupo N⚡F">&#8592;&nbsp;Portal</a>

    <div class="login-container">
        <div class="login-header">
            <div class="logo">
                <div class="logo-hex">
                    <svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <linearGradient id="hexGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" style="stop-color:#1e1b4b"/>
                                <stop offset="50%" style="stop-color:#312e81"/>
                                <stop offset="100%" style="stop-color:#1e1b4b"/>
                            </linearGradient>
                            <linearGradient id="hexStroke" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" style="stop-color:#6366f1;stop-opacity:0.6"/>
                                <stop offset="50%" style="stop-color:#fbbf24;stop-opacity:0.8"/>
                                <stop offset="100%" style="stop-color:#6366f1;stop-opacity:0.4"/>
                            </linearGradient>
                        </defs>
                        <polygon points="50,3 93,25 93,75 50,97 7,75 7,25" fill="url(#hexGrad)" stroke="url(#hexStroke)" stroke-width="2"/>
                        <polygon points="50,12 84,30 84,70 50,88 16,70 16,30" fill="none" stroke="rgba(99,102,241,0.15)" stroke-width="1"/>
                    </svg>
                </div>
                <div class="logo-hex-icon"><i class="fas fa-bolt"></i></div>
                <div class="logo-hex-ring"></div>
            </div>
            <h1>Nova<span class="accent">⚡</span>Fase</h1>
            <p>Solicitação de Serviços</p>
        </div>

        <div class="login-form">
            <?php if (!empty($erro)): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-triangle"></i>
                    <?php echo htmlspecialchars($erro); ?>
                </div>
            <?php endif; ?>

            <div class="access-switcher">
                <p class="access-title">Selecione o tipo de acesso</p>
                <div class="access-tab-buttons">
                    <button type="button" class="access-tab-btn" data-tab-target="cadastrado">Usuário cadastrado</button>
                    <button type="button" class="access-tab-btn" data-tab-target="publico">Chamado para iluminação Pública</button>
                </div>
            </div>

            <section class="access-panel" id="tab-cadastrado">
                <form method="POST" id="loginForm" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" required autofocus placeholder="seu@email.com" autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label for="senha">Senha</label>
                        <div class="password-wrapper">
                            <input type="password" id="senha" name="senha" required placeholder="Digite sua senha" autocomplete="new-password">
                            <button type="button" class="password-toggle" id="togglePassword" title="Mostrar senha" aria-label="Mostrar ou ocultar senha">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="login-btn" id="loginBtn">
                        <span class="btn-text">Entrar</span>
                    </button>
                </form>
            </section>

            <section class="access-panel" id="tab-publico">
                <div class="public-entry" style="text-align:center; padding:30px 20px;">
                    <a href="iluminacao_publica.php" class="public-entry-btn">
                        <i class="fas fa-lightbulb"></i>
                        Solicitar Reparo de Iluminação Pública
                    </a>
                </div>
            </section>
        </div>
    </div>

    <!-- Theme Manager Script -->
    <script src="js/theme-manager.js"></script>

    <script>
        function activateTab(tabKey) {
            const buttons = document.querySelectorAll('.access-tab-btn, .switch-tab-link');
            const panels = document.querySelectorAll('.access-panel');

            panels.forEach(panel => {
                panel.classList.toggle('active', panel.id === 'tab-' + tabKey);
            });

            buttons.forEach(button => {
                if (button.classList.contains('access-tab-btn')) {
                    button.classList.toggle('active', button.dataset.tabTarget === tabKey);
                }
            });
        }

        document.querySelectorAll('[data-tab-target]').forEach(button => {
            button.addEventListener('click', function() {
                activateTab(this.dataset.tabTarget);
            });
        });

        // Toggle password visibility
        document.getElementById('togglePassword').addEventListener('click', function(e) {
            e.preventDefault();
            const passwordInput = document.getElementById('senha');
            const icon = this.querySelector('i');

            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                passwordInput.classList.add('password-visible');
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
                this.title = 'Ocultar senha';
            } else {
                passwordInput.type = 'password';
                passwordInput.classList.remove('password-visible');
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
                this.title = 'Mostrar senha';
            }
            passwordInput.focus();
        });

        // Form validation and loading state
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const btn = document.getElementById('loginBtn');
            const btnText = btn.querySelector('.btn-text');

            // Basic validation
            const email = document.getElementById('email').value;
            const senha = document.getElementById('senha').value;

            if (!email || !senha) {
                e.preventDefault();
                alert('Por favor, preencha todos os campos.');
                return;
            }

            // Show loading state
            btn.disabled = true;
            btnText.textContent = 'Entrando...';
            btn.innerHTML = '<span class="loading">Entrando...</span>';
        });

        // Clear any previously saved login data from localStorage
        document.addEventListener('DOMContentLoaded', function() {
            localStorage.removeItem('rememberedEmail');
            localStorage.removeItem('rememberedPassword');

            // Clear any browser-autofilled values after a short delay
            setTimeout(function() {
                const emailInput = document.getElementById('email');
                const senhaInput = document.getElementById('senha');
                if (emailInput && !emailInput.dataset.userTyped) emailInput.value = '';
                if (senhaInput && !senhaInput.dataset.userTyped) senhaInput.value = '';
            }, 100);
        });

        // Track user interaction to not clear typed values
        document.querySelectorAll('#email, #senha').forEach(function(input) {
            input.addEventListener('input', function() {
                this.dataset.userTyped = 'true';
            });
        });

        // Enter key support
        document.addEventListener('keypress', function(e) {
            if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') {
                document.getElementById('loginForm').dispatchEvent(new Event('submit'));
            }
        });
    </script>
    <script src="js/pwa-install.js"></script>
    <script src="js/app-mobile.js"></script>
</body>
</html>


