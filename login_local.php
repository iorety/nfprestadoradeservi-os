<?php
require_once 'includes/auth_local.php';

// Se já está logado, redirecionar para index
if (isset($_SESSION['usuario_id'])) {
    header("Location: index.php");
    exit();
}

$erro = '';
$mostrar_usuarios_teste = false;
$csrf_token = obter_csrf_token();

$max_tentativas_login = 5;
$bloqueio_login_segundos = 900;
$agora_login = time();
$bloqueado_ate = intval($_SESSION['login_lock_until'] ?? 0);

$app_env = strtolower((string)getenv('APP_ENV'));
if (in_array($app_env, ['local', 'dev', 'development', 'debug'], true)) {
    $mostrar_usuarios_teste = true;
}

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
    <title>Login - Solicitação de Serviços Nova⚡Fase</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/dark-mode.css">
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
            width: 80px;
            height: 80px;
            background: rgba(255, 255, 255, 0.08);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 32px;
            backdrop-filter: blur(10px);
        }

        .login-header h1 {
            font-size: 28px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .login-header p {
            opacity: 0.9;
            font-size: 16px;
            font-weight: 400;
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

        .password-toggle {
            position: absolute;
            right: 16px;
            top: 44px;
            background: none;
            border: none;
            color: #a1a1aa;
            cursor: pointer;
            padding: 4px;
            border-radius: 4px;
            transition: color 0.2s;
        }

        .password-toggle:hover {
            color: #e4e4e7;
        }

        .form-options {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }

        .remember-me {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            color: #d4d4d8;
        }

        .remember-me input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: #e4e4e7;
        }

        .forgot-password {
            font-size: 14px;
            color: #e4e4e7;
            text-decoration: none;
            font-weight: 500;
            transition: color 0.2s;
        }

        .forgot-password:hover {
            color: #ffffff;
            text-decoration: underline;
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

        .public-entry-btn {
            display: inline-flex;
            width: 100%;
            justify-content: center;
            align-items: center;
            gap: 10px;
            padding: 14px 16px;
            border-radius: 12px;
            background: #fff7ed;
            color: #9a3412;
            text-decoration: none;
            font-weight: 700;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .public-entry-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 24px rgba(0, 0, 0, 0.22);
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
            .login-container {
                margin: 20px;
                max-width: none;
            }

            .login-header,
            .login-form {
                padding: 30px 24px;
            }

            .login-header h1 {
                font-size: 24px;
            }

            .form-options {
                flex-direction: column;
                gap: 16px;
                align-items: flex-start;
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
    <div class="login-container">
        <div class="login-header">
            <div class="logo">
                <i class="fas fa-tools"></i>
            </div>
            <h1>Solicitação de Serviços Nova⚡Fase</h1>
            <p>Gerencie seus serviços com eficiência</p>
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
                <div class="access-info-box">
                    <h3>Informações para usuário cadastrado</h3>
                    <ul>
                        <li>Use email e senha já cadastrados no sistema.</li>
                        <li>Clientes, prestadores e administradores entram por esta aba.</li>
                        <li>Após login, você acessa sua área completa de chamados.</li>
                    </ul>
                </div>

                <form method="POST" id="loginForm">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" required autofocus placeholder="seu@email.com">
                    </div>

                    <div class="form-group">
                        <label for="senha">Senha</label>
                        <input type="password" id="senha" name="senha" required placeholder="Digite sua senha">
                        <button type="button" class="password-toggle" id="togglePassword" title="Mostrar senha">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>

                    <div class="form-options">
                        <label class="remember-me">
                            <input type="checkbox" id="remember" name="remember">
                            Lembrar de mim
                        </label>
                        <a href="#" class="forgot-password" onclick="alert('Funcionalidade em desenvolvimento')">Esqueceu a senha?</a>
                    </div>

                    <button type="submit" class="login-btn" id="loginBtn">
                        <span class="btn-text">Entrar</span>
                    </button>
                </form>

                <?php if ($mostrar_usuarios_teste): ?>
                    <div class="divider">
                        <span>Usuários de Teste</span>
                    </div>

                    <div class="test-users">
                        <h4><i class="fas fa-users"></i> Credenciais para Teste</h4>
                        <div class="user-list">
                            <div class="user-item">
                                <span>admin@local.com / admin123</span>
                                <span class="user-role admin">Admin</span>
                            </div>
                            <div class="user-item">
                                <span>joao@local.com / joao123</span>
                                <span class="user-role">Cliente</span>
                            </div>
                            <div class="user-item">
                                <span>maria@local.com / maria123</span>
                                <span class="user-role">Cliente</span>
                            </div>
                            <div class="user-item">
                                <span>joao.tecnico@local.com / joao123</span>
                                <span class="user-role provider">Prestador</span>
                            </div>
                            <div class="user-item">
                                <span>maria.servicos@local.com / maria123</span>
                                <span class="user-role provider">Prestador</span>
                            </div>
                            <div class="user-item">
                                <span>carlos.construcao@local.com / carlos123</span>
                                <span class="user-role provider">Prestador</span>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </section>

            <section class="access-panel" id="tab-publico">
                <div class="access-info-box">
                    <h3>Informações para acesso público</h3>
                    <ul>
                        <li>Não precisa ter conta para abrir chamado de iluminação pública.</li>
                        <li>Você informa nome, telefone, endereço, rua e ponto do problema.</li>
                        <li>Depois, acompanhe usando protocolo + telefone cadastrado.</li>
                    </ul>
                </div>

                <div class="public-entry">
                    <h3>Iluminação pública sem login</h3>
                    <p>Use os botões abaixo para abrir uma solicitação pública ou acompanhar o andamento pelo protocolo.</p>
                    <div class="public-entry-links">
                        <a href="iluminacao_publica.php#cadastro-chamado" class="public-entry-btn">
                            <i class="fas fa-lightbulb"></i>
                            Solicitar manutenção em iluminação pública
                        </a>
                        <a href="consulta_protocolo_publico.php" class="public-entry-btn">
                            <i class="fas fa-search-location"></i>
                            Consultar protocolo público
                        </a>
                    </div>
                    <div class="public-tab-actions">
                        <button type="button" class="switch-tab-link" data-tab-target="cadastrado">
                            Tenho cadastro e quero entrar
                        </button>
                    </div>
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
        document.getElementById('togglePassword').addEventListener('click', function() {
            const passwordInput = document.getElementById('senha');
            const icon = this.querySelector('i');

            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
                this.title = 'Ocultar senha';
            } else {
                passwordInput.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
                this.title = 'Mostrar senha';
            }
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

        // Remember me functionality
        document.addEventListener('DOMContentLoaded', function() {
            const rememberCheckbox = document.getElementById('remember');
            const emailInput = document.getElementById('email');

            // Load saved email if exists
            const savedEmail = localStorage.getItem('rememberedEmail');
            if (savedEmail) {
                emailInput.value = savedEmail;
                rememberCheckbox.checked = true;
            }

            // Save email when form is submitted
            document.getElementById('loginForm').addEventListener('submit', function() {
                if (rememberCheckbox.checked) {
                    localStorage.setItem('rememberedEmail', emailInput.value);
                } else {
                    localStorage.removeItem('rememberedEmail');
                }
            });
        });

        // Enhanced UX features
        document.querySelectorAll('input').forEach(input => {
            input.addEventListener('focus', function() {
                this.parentElement.classList.add('focused');
            });

            input.addEventListener('blur', function() {
                this.parentElement.classList.remove('focused');
            });
        });

        // Enter key support
        document.addEventListener('keypress', function(e) {
            if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') {
                document.getElementById('loginForm').dispatchEvent(new Event('submit'));
            }
        });
    </script>
</body>
</html>


