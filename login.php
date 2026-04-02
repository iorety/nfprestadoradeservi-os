<?php
// Redirecionamento compatibilidade para login local principal
header('Location: login_local.php');
exit();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Solicitação de Serviços Nova⚡Fase</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }
        .login-container {
            background: white;
            padding: 40px;
            border-radius: 10px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            width: 100%;
            max-width: 400px;
        }
        h1 {
            color: #333;
            margin-bottom: 30px;
            text-align: center;
            font-size: 28px;
        }
        .form-group {
            margin-bottom: 20px;
        }
        label {
            display: block;
            margin-bottom: 8px;
            color: #555;
            font-weight: 500;
        }
        input, select {
            width: 100%;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 5px;
            font-size: 16px;
            transition: border-color 0.3s;
        }
        input:focus, select:focus {
            outline: none;
            border-color: #667eea;
        }
        button {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s;
        }
        button:hover {
            transform: translateY(-2px);
        }
        .info {
            background: #f0f4ff;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            color: #667eea;
            font-size: 14px;
            border-left: 4px solid #667eea;
        }
        .example-users {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 5px;
            margin-top: 20px;
            font-size: 13px;
            color: #5f6b7a;
        }
        .example-users strong {
            display: block;
            margin-bottom: 10px;
            color: #333;
        }
        .example-users p {
            margin-bottom: 5px;
        }

        [data-theme="dark"] .example-users {
            background: rgba(255, 255, 255, 0.05);
            color: #cbd5e1;
        }

        [data-theme="dark"] .example-users strong {
            color: #f3f4f6;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <h1>🔐 Login</h1>
        
        <div class="info">
            ℹ️ <strong>Modo DEBUG Local</strong><br>
            Digite qualquer nome de usuário e escolha seu tipo de acesso.
        </div>
        
        <form method="POST">
            <div class="form-group">
                <label for="usuario">👤 Nome de Usuário:</label>
                <input type="text" id="usuario" name="usuario" placeholder="Digite seu nome" required autofocus>
            </div>
            
            <div class="form-group">
                <label for="tipo">🏷️ Tipo de Acesso:</label>
                <select id="tipo" name="tipo" required>
                    <option value="cliente">Cliente</option>
                    <option value="prestador">Prestador de Serviço</option>
                    <option value="admin">Administrador</option>
                </select>
            </div>
            
            <button type="submit">✅ Entrar</button>
        </form>
        
    </div>
</body>
</html>




