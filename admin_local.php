<?php
require_once 'includes/auth_local.php';

verificar_login();

// Verificar se é admin
if (!eh_admin()) {
    header("Location: index.php");
    exit();
}

$usuario_nome = $_SESSION['usuario_nome'];
$sucesso = '';
$erro = '';

// Carregar usuários (persistentes em data/usuarios.json)
$usuarios_local = carregar_usuarios();

if (!function_exists('carregar_prestadores_admin')) {
    function carregar_prestadores_admin() {
        $arquivo = __DIR__ . '/data/prestadores.json';
        if (!file_exists($arquivo)) {
            return [];
        }

        $conteudo = file_get_contents($arquivo);
        $prestadores = json_decode($conteudo, true);
        return is_array($prestadores) ? $prestadores : [];
    }
}

if (!function_exists('salvar_prestadores_admin')) {
    function salvar_prestadores_admin($prestadores) {
        $arquivo = __DIR__ . '/data/prestadores.json';
        $json = json_encode($prestadores, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        return file_put_contents($arquivo, $json) !== false;
    }
}

if (!function_exists('excluir_prestador_admin')) {
    function excluir_prestador_admin($prestador_id) {
        $prestadores = carregar_prestadores_admin();
        $total_antes = count($prestadores);

        $prestadores_filtrados = array_values(array_filter($prestadores, function ($prestador) use ($prestador_id) {
            return intval($prestador['id'] ?? 0) !== intval($prestador_id);
        }));

        if (count($prestadores_filtrados) === $total_antes) {
            return false;
        }

        return salvar_prestadores_admin($prestadores_filtrados);
    }
}

$todos_prestadores = carregar_prestadores_admin();
$setores_solicitante_config = obter_setores_solicitante_configurados();
$setores_criticos_config = obter_setores_criticos_configurados();
$ruas_iluminacao_config = obter_ruas_iluminacao_publica();

if (!function_exists('indice_setor_case_insensitive')) {
    function indice_setor_case_insensitive($lista, $alvo) {
        $alvo_norm = mb_strtolower(trim((string)$alvo));
        foreach ($lista as $indice => $item) {
            if (mb_strtolower(trim((string)$item)) === $alvo_norm) {
                return $indice;
            }
        }
        return -1;
    }
}

// Processar ações do administrador
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao'])) {
    $csrf_post = $_POST['csrf_token'] ?? '';
    if (!is_string($csrf_post) || !hash_equals($csrf_token, $csrf_post)) {
        http_response_code(403);
        exit('Requisição inválida.');
    }
    $acao = $_POST['acao'];

    if ($acao === 'criar_usuario') {
        $nome = sanitizar($_POST['nome'] ?? '');
        $email = sanitizar($_POST['email'] ?? '');
        $senha = $_POST['senha'] ?? '';
        $confirmar_senha = $_POST['confirmar_senha'] ?? '';
        $tipo = sanitizar($_POST['tipo'] ?? 'usuario');
        $tipo = in_array($tipo, ['usuario', 'admin'], true) ? $tipo : 'usuario';

        // Validações
        if (empty($nome) || empty($email) || empty($senha)) {
            $erro = "Nome, email e senha são obrigatórios!";
        } elseif (strlen($senha) < 6) {
            $erro = "A senha deve ter pelo menos 6 caracteres!";
        } elseif ($senha !== $confirmar_senha) {
            $erro = "As senhas não correspondem!";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erro = "Email inválido!";
        } else {
            // Verificar se email já existe nos usuários cadastrados
            $email_existe = false;
            foreach ($usuarios_local as $u) {
                if ($u['email'] === $email) {
                    $email_existe = true;
                    break;
                }
            }

            if ($email_existe) {
                $erro = "Este email já está registrado!";
            } else {
                // Criar novo usuário
                $novo_id = 1;
                if (!empty($usuarios_local)) {
                    $ids = array_column($usuarios_local, 'id');
                    $novo_id = max($ids) + 1;
                }

                $novo_usuario = [
                    'id' => $novo_id,
                    'nome' => $nome,
                    'email' => $email,
                    'senha' => password_hash($senha, PASSWORD_BCRYPT),
                    'tipo' => $tipo
                ];

                $usuarios_local[] = $novo_usuario;
                salvar_usuarios($usuarios_local);

                $sucesso = "✅ Usuário criado com sucesso!";
                $_POST = [];
                $todos_usuarios = $usuarios_local;
            }
        }
    }

    if ($acao === 'editar_usuario') {
        $usuario_id = intval($_POST['usuario_id'] ?? 0);
        $nome = trim($_POST['nome'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $tipo = $_POST['tipo'] ?? 'usuario';

        if (empty($nome) || empty($email)) {
            $erro = "Nome e email são obrigatórios!";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erro = "Email inválido!";
        } elseif (!in_array($tipo, ['admin', 'usuario'], true)) {
            $erro = "Tipo de usuário inválido!";
        } else {
            $encontrado = false;
            foreach ($usuarios_local as &$u) {
                if (intval($u['id']) === $usuario_id) {
                    // Verificar se email já existe em outro usuário
                    $email_duplicado = false;
                    foreach ($usuarios_local as $outro) {
                        if (intval($outro['id']) !== $usuario_id && $outro['email'] === $email) {
                            $email_duplicado = true;
                            break;
                        }
                    }
                    if ($email_duplicado) {
                        $erro = "Este email já está registrado por outro usuário!";
                    } else {
                        $u['nome'] = $nome;
                        $u['email'] = $email;
                        $u['tipo'] = $tipo;
                        $encontrado = true;

                        // Atualizar sessão se editou o próprio usuário
                        if ($usuario_id === intval($_SESSION['usuario_id'])) {
                            $_SESSION['usuario_nome'] = $nome;
                            $_SESSION['usuario_email'] = $email;
                            $_SESSION['usuario_tipo'] = $tipo;
                            $usuario_nome = $nome;
                        }
                    }
                    break;
                }
            }
            unset($u);

            if ($encontrado) {
                salvar_usuarios($usuarios_local);
                $sucesso = "✅ Usuário atualizado com sucesso!";
                $todos_usuarios = $usuarios_local;
            } elseif (empty($erro)) {
                $erro = "Usuário não encontrado.";
            }
        }
    }

    if ($acao === 'alterar_senha') {
        $usuario_id = intval($_POST['usuario_id'] ?? 0);
        $nova_senha = $_POST['nova_senha'] ?? '';
        $confirmar_nova_senha = $_POST['confirmar_nova_senha'] ?? '';

        if (strlen($nova_senha) < 6) {
            $erro = "A nova senha deve ter pelo menos 6 caracteres!";
        } elseif ($nova_senha !== $confirmar_nova_senha) {
            $erro = "As senhas não correspondem!";
        } else {
            $encontrado = false;
            foreach ($usuarios_local as &$u) {
                if (intval($u['id']) === $usuario_id) {
                    $u['senha'] = password_hash($nova_senha, PASSWORD_BCRYPT);
                    $encontrado = true;
                    break;
                }
            }
            unset($u);

            if ($encontrado) {
                salvar_usuarios($usuarios_local);
                $sucesso = "✅ Senha alterada com sucesso!";
                $todos_usuarios = $usuarios_local;
            } else {
                $erro = "Usuário não encontrado.";
            }
        }
    }

    if ($acao === 'excluir_usuario') {
        $usuario_id = intval($_POST['usuario_id']);

        if ($usuario_id === intval($_SESSION['usuario_id'])) {
            $erro = "Você não pode excluir seu próprio usuário enquanto estiver logado.";
        } else {
            if (excluir_usuario($usuario_id)) {
                $removidos = excluir_chamados_por_usuario($usuario_id);
                $sucesso = "✅ Usuário e seus $removidos chamados relacionados foram excluídos com sucesso!";
                $usuarios_local = carregar_usuarios();
                $todos_usuarios = $usuarios_local;
            } else {
                $erro = "Erro ao excluir usuário. Verifique o ID.";
            }
        }
    }

    if ($acao === 'excluir_chamado') {
        $chamado_id = intval($_POST['chamado_id']);

        if (excluir_chamado($chamado_id)) {
            $sucesso = "✅ Chamado #$chamado_id excluído com sucesso!";
        } else {
            $erro = "Erro ao excluir chamado. Verifique o ID.";
        }
    }

    if ($acao === 'excluir_prestador') {
        $prestador_id = intval($_POST['prestador_id'] ?? 0);

        if ($prestador_id <= 0) {
            $erro = "ID de prestador inválido.";
        } elseif (excluir_prestador_admin($prestador_id)) {
            $sucesso = "✅ Prestador #$prestador_id excluído com sucesso!";
            $todos_prestadores = carregar_prestadores_admin();
        } else {
            $erro = "Erro ao excluir prestador. Verifique o ID.";
        }
    }

    if ($acao === 'salvar_config_setores') {
        $resultado = atualizar_configuracao_setores(
            $_POST['setores_solicitante'] ?? '',
            $_POST['setores_criticos'] ?? ''
        );

        if (!($resultado['ok'] ?? false)) {
            $erro = $resultado['erro'] ?? 'Não foi possível salvar a configuração de setores.';
        } else {
            $setores_solicitante_config = $resultado['setores_solicitante'];
            $setores_criticos_config = $resultado['setores_criticos'];
            $sucesso = 'Configuração de setores salva com sucesso!';
        }
    }

    if ($acao === 'salvar_config_ruas_iluminacao') {
        $resultado = atualizar_configuracao_ruas_iluminacao($_POST['ruas_iluminacao_publica'] ?? '');

        if (!($resultado['ok'] ?? false)) {
            $erro = $resultado['erro'] ?? 'Não foi possível salvar a lista de ruas da iluminação pública.';
        } else {
            $ruas_iluminacao_config = $resultado['ruas_iluminacao_publica'] ?? [];
            $sucesso = 'Lista de ruas da iluminação pública salva com sucesso!';
        }
    }

    if ($acao === 'adicionar_setor_demandante') {
        $novo_setor = trim($_POST['novo_setor_solicitante'] ?? '');

        if ($novo_setor === '') {
            $erro = 'Informe o nome do setor demandante para adicionar.';
        } elseif (indice_setor_case_insensitive($setores_solicitante_config, $novo_setor) >= 0) {
            $erro = 'Este setor já existe na lista.';
        } else {
            $setores_solicitante_config[] = $novo_setor;
            $resultado = atualizar_configuracao_setores($setores_solicitante_config, $setores_criticos_config);

            if (!($resultado['ok'] ?? false)) {
                $erro = $resultado['erro'] ?? 'Não foi possível adicionar o setor demandante.';
            } else {
                $setores_solicitante_config = $resultado['setores_solicitante'];
                $setores_criticos_config = $resultado['setores_criticos'];
                $sucesso = 'Setor demandante adicionado com sucesso!';
            }
        }
    }

    if ($acao === 'editar_setor_demandante') {
        $setor_antigo = trim($_POST['setor_antigo'] ?? '');
        $setor_novo = trim($_POST['setor_novo'] ?? '');

        $indice_antigo = indice_setor_case_insensitive($setores_solicitante_config, $setor_antigo);
        if ($setor_antigo === '' || $setor_novo === '' || $indice_antigo < 0) {
            $erro = 'Setor inválido para edição.';
        } else {
            $indice_existente = indice_setor_case_insensitive($setores_solicitante_config, $setor_novo);
            if ($indice_existente >= 0 && $indice_existente !== $indice_antigo) {
                $erro = 'Já existe um setor com este nome.';
            } else {
                $setores_solicitante_config[$indice_antigo] = $setor_novo;

                $indice_critico = indice_setor_case_insensitive($setores_criticos_config, $setor_antigo);
                if ($indice_critico >= 0) {
                    $setores_criticos_config[$indice_critico] = $setor_novo;
                }

                $resultado = atualizar_configuracao_setores($setores_solicitante_config, $setores_criticos_config);
                if (!($resultado['ok'] ?? false)) {
                    $erro = $resultado['erro'] ?? 'Não foi possível editar o setor demandante.';
                } else {
                    $setores_solicitante_config = $resultado['setores_solicitante'];
                    $setores_criticos_config = $resultado['setores_criticos'];
                    $sucesso = 'Setor demandante atualizado com sucesso!';
                }
            }
        }
    }

    if ($acao === 'excluir_setor_demandante') {
        $setor_excluir = trim($_POST['setor_excluir'] ?? '');
        $indice_excluir = indice_setor_case_insensitive($setores_solicitante_config, $setor_excluir);

        if ($indice_excluir < 0) {
            $erro = 'Setor não encontrado para exclusão.';
        } elseif (count($setores_solicitante_config) <= 1) {
            $erro = 'Deve existir ao menos um setor demandante cadastrado.';
        } else {
            unset($setores_solicitante_config[$indice_excluir]);
            $setores_solicitante_config = array_values($setores_solicitante_config);

            $indice_critico = indice_setor_case_insensitive($setores_criticos_config, $setor_excluir);
            if ($indice_critico >= 0) {
                unset($setores_criticos_config[$indice_critico]);
                $setores_criticos_config = array_values($setores_criticos_config);
            }

            $resultado = atualizar_configuracao_setores($setores_solicitante_config, $setores_criticos_config);
            if (!($resultado['ok'] ?? false)) {
                $erro = $resultado['erro'] ?? 'Não foi possível excluir o setor demandante.';
            } else {
                $setores_solicitante_config = $resultado['setores_solicitante'];
                $setores_criticos_config = $resultado['setores_criticos'];
                $sucesso = 'Setor demandante excluído com sucesso!';
            }
        }
    }

    if ($acao === 'alternar_setor_critico') {
        $setor_alvo = trim($_POST['setor_alvo'] ?? '');
        $indice_setor = indice_setor_case_insensitive($setores_solicitante_config, $setor_alvo);

        if ($indice_setor < 0) {
            $erro = 'Setor inválido para atualização de criticidade.';
        } else {
            $indice_critico = indice_setor_case_insensitive($setores_criticos_config, $setor_alvo);
            if ($indice_critico >= 0) {
                unset($setores_criticos_config[$indice_critico]);
                $setores_criticos_config = array_values($setores_criticos_config);
            } else {
                $setores_criticos_config[] = $setores_solicitante_config[$indice_setor];
            }

            $resultado = atualizar_configuracao_setores($setores_solicitante_config, $setores_criticos_config);
            if (!($resultado['ok'] ?? false)) {
                $erro = $resultado['erro'] ?? 'Não foi possível atualizar setor crítico.';
            } else {
                $setores_solicitante_config = $resultado['setores_solicitante'];
                $setores_criticos_config = $resultado['setores_criticos'];
                $sucesso = 'Criticidade do setor atualizada com sucesso!';
            }
        }
    }

    if ($acao === 'adicionar_setor_demandante_quick') {
        $_POST['acao'] = 'adicionar_setor_demandante';
        $_POST['novo_setor_solicitante'] = trim($_POST['novo_setor_solicitante_quick'] ?? '');
    }

    if ($acao === 'editar_setor_demandante_quick') {
        $_POST['acao'] = 'editar_setor_demandante';
        $_POST['setor_antigo'] = trim($_POST['setor_antigo_quick'] ?? '');
        $_POST['setor_novo'] = trim($_POST['setor_novo_quick'] ?? '');
    }

    if ($acao === 'excluir_setor_demandante_quick') {
        $_POST['acao'] = 'excluir_setor_demandante';
        $_POST['setor_excluir'] = trim($_POST['setor_excluir_quick'] ?? '');
    }

    if ($acao === 'alternar_setor_critico_quick') {
        $_POST['acao'] = 'alternar_setor_critico';
        $_POST['setor_alvo'] = trim($_POST['setor_alvo_quick'] ?? '');
    }

    if (in_array($_POST['acao'] ?? '', ['adicionar_setor_demandante', 'editar_setor_demandante', 'excluir_setor_demandante', 'alternar_setor_critico'], true) && $acao !== ($_POST['acao'] ?? '')) {
        $acao = $_POST['acao'];

        if ($acao === 'adicionar_setor_demandante') {
            $novo_setor = trim($_POST['novo_setor_solicitante'] ?? '');

            if ($novo_setor === '') {
                $erro = 'Informe o nome do setor demandante para adicionar.';
            } elseif (indice_setor_case_insensitive($setores_solicitante_config, $novo_setor) >= 0) {
                $erro = 'Este setor já existe na lista.';
            } else {
                $setores_solicitante_config[] = $novo_setor;
                $resultado = atualizar_configuracao_setores($setores_solicitante_config, $setores_criticos_config);

                if (!($resultado['ok'] ?? false)) {
                    $erro = $resultado['erro'] ?? 'Não foi possível adicionar o setor demandante.';
                } else {
                    $setores_solicitante_config = $resultado['setores_solicitante'];
                    $setores_criticos_config = $resultado['setores_criticos'];
                    $sucesso = 'Setor demandante adicionado com sucesso!';
                }
            }
        }

        if ($acao === 'editar_setor_demandante') {
            $setor_antigo = trim($_POST['setor_antigo'] ?? '');
            $setor_novo = trim($_POST['setor_novo'] ?? '');

            $indice_antigo = indice_setor_case_insensitive($setores_solicitante_config, $setor_antigo);
            if ($setor_antigo === '' || $setor_novo === '' || $indice_antigo < 0) {
                $erro = 'Setor inválido para edição.';
            } else {
                $indice_existente = indice_setor_case_insensitive($setores_solicitante_config, $setor_novo);
                if ($indice_existente >= 0 && $indice_existente !== $indice_antigo) {
                    $erro = 'Já existe um setor com este nome.';
                } else {
                    $setores_solicitante_config[$indice_antigo] = $setor_novo;

                    $indice_critico = indice_setor_case_insensitive($setores_criticos_config, $setor_antigo);
                    if ($indice_critico >= 0) {
                        $setores_criticos_config[$indice_critico] = $setor_novo;
                    }

                    $resultado = atualizar_configuracao_setores($setores_solicitante_config, $setores_criticos_config);
                    if (!($resultado['ok'] ?? false)) {
                        $erro = $resultado['erro'] ?? 'Não foi possível editar o setor demandante.';
                    } else {
                        $setores_solicitante_config = $resultado['setores_solicitante'];
                        $setores_criticos_config = $resultado['setores_criticos'];
                        $sucesso = 'Setor demandante atualizado com sucesso!';
                    }
                }
            }
        }

        if ($acao === 'excluir_setor_demandante') {
            $setor_excluir = trim($_POST['setor_excluir'] ?? '');
            $indice_excluir = indice_setor_case_insensitive($setores_solicitante_config, $setor_excluir);

            if ($indice_excluir < 0) {
                $erro = 'Setor não encontrado para exclusão.';
            } elseif (count($setores_solicitante_config) <= 1) {
                $erro = 'Deve existir ao menos um setor demandante cadastrado.';
            } else {
                unset($setores_solicitante_config[$indice_excluir]);
                $setores_solicitante_config = array_values($setores_solicitante_config);

                $indice_critico = indice_setor_case_insensitive($setores_criticos_config, $setor_excluir);
                if ($indice_critico >= 0) {
                    unset($setores_criticos_config[$indice_critico]);
                    $setores_criticos_config = array_values($setores_criticos_config);
                }

                $resultado = atualizar_configuracao_setores($setores_solicitante_config, $setores_criticos_config);
                if (!($resultado['ok'] ?? false)) {
                    $erro = $resultado['erro'] ?? 'Não foi possível excluir o setor demandante.';
                } else {
                    $setores_solicitante_config = $resultado['setores_solicitante'];
                    $setores_criticos_config = $resultado['setores_criticos'];
                    $sucesso = 'Setor demandante excluído com sucesso!';
                }
            }
        }

        if ($acao === 'alternar_setor_critico') {
            $setor_alvo = trim($_POST['setor_alvo'] ?? '');
            $indice_setor = indice_setor_case_insensitive($setores_solicitante_config, $setor_alvo);

            if ($indice_setor < 0) {
                $erro = 'Setor inválido para atualização de criticidade.';
            } else {
                $indice_critico = indice_setor_case_insensitive($setores_criticos_config, $setor_alvo);
                if ($indice_critico >= 0) {
                    unset($setores_criticos_config[$indice_critico]);
                    $setores_criticos_config = array_values($setores_criticos_config);
                } else {
                    $setores_criticos_config[] = $setores_solicitante_config[$indice_setor];
                }

                $resultado = atualizar_configuracao_setores($setores_solicitante_config, $setores_criticos_config);
                if (!($resultado['ok'] ?? false)) {
                    $erro = $resultado['erro'] ?? 'Não foi possível atualizar setor crítico.';
                } else {
                    $setores_solicitante_config = $resultado['setores_solicitante'];
                    $setores_criticos_config = $resultado['setores_criticos'];
                    $sucesso = 'Criticidade do setor atualizada com sucesso!';
                }
            }
        }
    }
}

// Lista de usuários carregada do arquivo
$todos_usuarios = $usuarios_local;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administração - Solicitação de Serviços Nova⚡Fase</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app-mobile.css">
    <style>
        .admin-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px;
        }
        
        .admin-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        
        .admin-header h2 {
            margin: 0;
        }
        
        .btn-back {
            background: #667eea;
            color: white;
            text-decoration: none;
            padding: 10px 20px;
            border-radius: 5px;
        }
        
        .btn-back:hover {
            background: #764ba2;
        }

        .admin-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .admin-action-equip {
            background: #0f766e;
        }

        .admin-action-providers {
            background: #ff9800;
        }

        .admin-action-email {
            background: #3498db;
        }

        .admin-action-notifs {
            background: #8b5cf6;
        }
        
        .admin-content {
            display: grid;
            grid-template-columns: 1fr 1.5fr;
            gap: 20px;
        }
        
        .form-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }
        
        .usuarios-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .admin-section-shell {
            margin-top: 30px;
        }
        
        .form-card h3 {
            margin-top: 0;
            margin-bottom: 20px;
            color: #333;
            border-bottom: 2px solid #667eea;
            padding-bottom: 10px;
        }
        
        .usuarios-card h3 {
            margin-top: 0;
            margin-bottom: 20px;
            color: #333;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #555;
            font-size: 14px;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
            box-sizing: border-box;
        }

        .form-group textarea {
            min-height: 120px;
            resize: vertical;
            font-family: inherit;
            line-height: 1.5;
        }
        
        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 5px rgba(102, 126, 234, 0.3);
        }
        
        .form-button {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 5px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s;
        }
        
        .form-button:hover {
            transform: translateY(-2px);
        }
        
        .sucesso {
            background: #d4edda;
            color: #155724;
            padding: 12px;
            border-radius: 5px;
            border: 1px solid #c3e6cb;
            margin-bottom: 15px;
        }
        
        .erro {
            background: #f8d7da;
            color: #721c24;
            padding: 12px;
            border-radius: 5px;
            border: 1px solid #f5c6cb;
            margin-bottom: 15px;
        }
        
        .usuarios-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }
        
        .usuarios-table th {
            background: #f5f5f5;
            padding: 10px;
            text-align: left;
            font-weight: 600;
            border-bottom: 2px solid #ddd;
            color: #333;
        }
        
        .usuarios-table td {
            padding: 10px;
            border-bottom: 1px solid #eee;
        }
        
        .usuarios-table tr:hover {
            background: #f9f9f9;
        }
        
        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
        }
        
        .badge-admin {
            background: #667eea;
            color: white;
        }
        
        .badge-usuario {
            background: #e0e0e0;
            color: #333;
        }
        
        .badge-novo {
            background: #fff3cd;
            color: #856404;
        }
        
        .info-box {
            background: #e7f3ff;
            border-left: 4px solid #2196F3;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 15px;
            font-size: 13px;
            color: #555;
        }
        
        .info-box code {
            background: white;
            padding: 2px 6px;
            border-radius: 3px;
            font-family: monospace;
        }

        .admin-muted {
            color: #5f6b7a;
            font-size: 12px;
        }

        .admin-soft-note {
            font-size: 12px;
            color: #7b8794;
        }

        .admin-permissions-note {
            margin-top: 8px;
            padding: 8px;
            background: #f5f5f5;
            border-radius: 4px;
            display: none;
        }

        .admin-box-blue {
            background: #e3f2fd;
            border-left: 4px solid #1976d2;
            margin-bottom: 20px;
        }

        .admin-box-orange {
            background: #fff4e5;
            border-left: 4px solid #fb8c00;
            margin-bottom: 20px;
        }

        .admin-box-cyan {
            background: #eef7ff;
            border-left: 4px solid #2b6cb0;
            margin-bottom: 20px;
        }

        .admin-box-green {
            background: #eefbf7;
            border-left: 4px solid #0f766e;
            margin-bottom: 20px;
        }

        .admin-box-indigo {
            background: #f8faff;
            border-left: 4px solid #2563eb;
        }

        .admin-box-peach {
            background: #fff7ed;
            border-left: 4px solid #ea580c;
        }

        .admin-compat-grid {
            margin-top: 10px;
            display: grid;
            gap: 10px;
        }

        .admin-compat-form {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
        }

        .admin-field-inline {
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 6px;
            background: #fff;
            color: #222;
        }

        .admin-field-inline.flex {
            flex: 1;
            min-width: 220px;
        }

        .admin-field-inline.fixed {
            min-width: 220px;
        }

        .admin-system-panel {
            margin-top: 30px;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .admin-system-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
        }

        .admin-system-warning {
            margin-top: 15px;
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 12px;
            border-radius: 5px;
        }

        .admin-system-warning p {
            margin: 8px 0 0 0;
            color: #856404;
            font-size: 13px;
        }

        .admin-report-filters {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            margin-top: 12px;
            margin-bottom: 12px;
        }

        .admin-report-checkbox {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: #334155;
            margin-bottom: 12px;
        }

        .admin-report-checkbox input {
            width: auto;
        }

        .admin-permissions-split {
            border-top: 1px solid #bbdefb;
            padding-top: 10px;
        }

        .admin-info-list {
            margin-top: 12px;
            font-size: 13px;
        }

        .admin-info-item {
            margin-bottom: 10px;
        }

        [data-theme="dark"] .admin-header h2,
        [data-theme="dark"] .form-card h3,
        [data-theme="dark"] .usuarios-card h3,
        [data-theme="dark"] .usuarios-table th,
        [data-theme="dark"] .usuarios-table td,
        [data-theme="dark"] .admin-system-panel h3 {
            color: var(--text-primary);
        }

        [data-theme="dark"] .form-card,
        [data-theme="dark"] .usuarios-card,
        [data-theme="dark"] .admin-system-panel {
            background: var(--bg-secondary);
            border: 1px solid var(--border);
            box-shadow: var(--shadow-md);
        }

        [data-theme="dark"] .form-group label,
        [data-theme="dark"] .admin-muted,
        [data-theme="dark"] .admin-soft-note,
        [data-theme="dark"] .usuarios-table td,
        [data-theme="dark"] .info-box,
        [data-theme="dark"] .admin-system-warning p {
            color: var(--text-secondary);
        }

        [data-theme="dark"] .usuarios-table th {
            background: var(--bg-tertiary);
            border-bottom-color: var(--border);
        }

        [data-theme="dark"] .usuarios-table td {
            border-bottom-color: var(--border);
        }

        [data-theme="dark"] .usuarios-table tr:hover {
            background: rgba(255, 255, 255, 0.03);
        }

        [data-theme="dark"] .info-box {
            background: var(--bg-tertiary);
            border-left-color: var(--primary);
        }

        [data-theme="dark"] .info-box code {
            background: rgba(255, 255, 255, 0.06);
            color: var(--text-primary);
        }

        [data-theme="dark"] .admin-box-blue,
        [data-theme="dark"] .admin-box-orange,
        [data-theme="dark"] .admin-box-cyan,
        [data-theme="dark"] .admin-box-green,
        [data-theme="dark"] .admin-box-indigo,
        [data-theme="dark"] .admin-box-peach,
        [data-theme="dark"] .admin-system-warning {
            background: var(--bg-tertiary);
        }

        [data-theme="dark"] .admin-field-inline {
            background: var(--bg-primary);
            color: var(--text-primary);
            border-color: var(--border);
        }

        [data-theme="dark"] .admin-permissions-note {
            background: var(--bg-tertiary);
            border: 1px solid var(--border);
        }

        [data-theme="dark"] .admin-soft-note {
            color: var(--text-light);
        }

        [data-theme="dark"] .admin-report-checkbox {
            color: var(--text-secondary);
        }

        [data-theme="dark"] #modalEditarUsuario > div,
        [data-theme="dark"] #modalAlterarSenha > div {
            background: var(--bg-secondary);
            border: 1px solid var(--border);
        }

        [data-theme="dark"] #modalEditarUsuario h3,
        [data-theme="dark"] #modalAlterarSenha h3 {
            color: var(--text-primary);
        }

        [data-theme="dark"] #modalEditarUsuario button[onclick*="fecharModal"],
        [data-theme="dark"] #modalAlterarSenha button[onclick*="fecharModal"] {
            color: var(--text-secondary);
        }

        [data-theme="dark"] #senha_usuario_nome {
            color: var(--text-secondary);
        }

        [data-theme="dark"] .admin-system-warning strong,
        [data-theme="dark"] .admin-box-orange strong,
        [data-theme="dark"] .admin-box-blue strong,
        [data-theme="dark"] .admin-box-cyan strong,
        [data-theme="dark"] .admin-box-green strong,
        [data-theme="dark"] .admin-box-indigo strong,
        [data-theme="dark"] .admin-box-peach strong,
        [data-theme="dark"] .admin-permissions-split strong {
            color: var(--text-primary);
        }
        
        @media (max-width: 900px) {
            .admin-content {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .usuarios-table {
                display: block;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
                font-size: 12px;
            }

            .usuarios-table th,
            .usuarios-table td {
                padding: 8px;
                white-space: nowrap;
            }

            .form-card,
            .usuarios-card,
            .admin-system-panel {
                padding: 14px;
            }

            .admin-actions {
                display: flex;
                flex-wrap: wrap;
                gap: 8px;
            }

            .admin-actions a {
                flex: 1 1 calc(50% - 4px);
                text-align: center;
                min-height: 44px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 12px;
                padding: 8px;
            }

            .admin-header h2 {
                font-size: 18px;
            }

            .admin-compat-form {
                flex-direction: column;
            }

            .admin-field-inline.flex,
            .admin-field-inline.fixed {
                min-width: unset;
                width: 100%;
            }

            .admin-system-grid {
                grid-template-columns: 1fr;
            }

            .admin-report-filters {
                grid-template-columns: 1fr;
            }

            #modalEditarUsuario > div,
            #modalAlterarSenha > div {
                width: min(95vw, 500px);
                padding: 16px;
                max-height: 90vh;
                overflow-y: auto;
            }
        }

        @media (max-width: 480px) {
            .admin-actions a {
                flex: 1 1 100%;
                font-size: 13px;
            }

            .form-card h3,
            .usuarios-card h3 {
                font-size: 16px;
            }
        }
    </style>
</head>
<body data-user-type="<?php echo htmlspecialchars($_SESSION['usuario_tipo'] ?? 'admin'); ?>">
    <div class="container">
        <header class="header">
            <div class="header-content">
                <h1><div class="header-logo"><div class="header-logo-bg"><span class="header-logo-nf">NF</span></div><div class="header-logo-bolt">⚡</div><div class="header-logo-line"></div></div> <span class="title-nova">Nova</span><span class="title-fase">Fase</span></h1>
                <div class="user-info">
                    <span><?php echo htmlspecialchars($usuario_nome); ?> (Admin)</span>
                    <a href="logout_local.php" class="btn-logout">Sair</a>
                </div>
            </div>
        </header>
        
        <div class="admin-container">
            <div class="admin-header">
                <h2>⚙️ Administração (Modo Local)</h2>
                <div class="admin-actions">
                    <a href="iluminacao_publica_admin.php" class="btn-back admin-action-providers">💡 Iluminação Pública</a>
                    <a href="equipamentos_admin.php" class="btn-back admin-action-equip">🧰 Equipamentos</a>
                    <a href="prestadores_local.php" class="btn-back admin-action-providers">🔧 Gerenciar Prestadores</a>
                    <a href="email_local_admin.php" class="btn-back admin-action-email">📧 Histórico Emails</a>
                    <a href="notificacoes_celular_admin.php" class="btn-back admin-action-notifs">📱 Notificações</a>
                    <a href="index.php" class="btn-back">← Voltar</a>
                </div>
            </div>
            
            <div class="admin-content">
                <!-- CARD 1: Formulário de Criação de Usuários -->
                <div class="form-card" id="criar-usuario">
                    <h3>➕ Criar Novo Usuário</h3>
                    
                    <!-- Informações sobre permissões -->
                    <div class="info-box admin-box-blue">
                        <strong>📋 Tipos de Usuário e Permissões:</strong>
                        <div class="admin-info-list">
                            <div class="admin-info-item">
                                <strong>👤 Usuário (Comum)</strong><br>
                                ✓ Criar chamados<br>
                                ✓ Visualizar seus chamados<br>
                                ✓ Adicionar comentários<br>
                                ✗ Não acessa painel admin<br>
                                ✗ Não gerencia usuários
                            </div>
                            <div class="admin-permissions-split">
                                <strong>⚙️ Admin (Administrador)</strong><br>
                                ✓ Todas as permissões de usuário comum<br>
                                ✓ Acessar painel de administração<br>
                                ✓ Criar novos usuários<br>
                                ✓ Visualizar todos os chamados<br>
                                ✓ Gerenciar status de chamados<br>
                                ✓ Visibilidade de todos os usuários
                            </div>
                        </div>
                    </div>
                    
                    <?php if (!empty($sucesso)): ?>
                        <div class="sucesso">✅ <?php echo $sucesso; ?></div>
                    <?php endif; ?>
                    
                    <?php if (!empty($erro)): ?>
                        <div class="erro">❌ <?php echo $erro; ?></div>
                    <?php endif; ?>
                    
                    <form method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="acao" value="criar_usuario">
                        
                        <div class="form-group">
                            <label for="nome">📝 Nome Completo *</label>
                            <input type="text" id="nome" name="nome" required placeholder="Ex: João Silva">
                            <small class="admin-muted">Nome completo do usuário para identificação no sistema</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="email">📧 Email (Username) *</label>
                            <input type="email" id="email" name="email" required placeholder="Ex: joao@empresa.com">
                            <small class="admin-muted">Email único usado para login. Será o identificador principal do usuário</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="senha">🔐 Senha *</label>
                            <input type="password" id="senha" name="senha" required placeholder="Mínimo 6 caracteres">
                            <small class="admin-muted">Senha inicial do usuário. Recomenda-se uma senha segura</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="confirmar_senha">🔐 Confirmar Senha *</label>
                            <input type="password" id="confirmar_senha" name="confirmar_senha" required placeholder="Repita a senha">
                            <small class="admin-muted">Confirme a senha para evitar erros de digitação</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="tipo">👤 Tipo de Usuário *</label>
                            <select id="tipo" name="tipo" required onchange="atualizarDescricaoPermissoes(this.value)">
                                <option value="">-- Selecione um tipo --</option>
                                <option value="usuario">👤 Usuário (Comum) - Acesso básico</option>
                                <option value="admin">⚙️ Admin (Administrador) - Acesso completo</option>
                            </select>
                            <small class="admin-muted">Define o nível de acesso e permissões dentro do sistema</small>
                            <div id="descricao-permissoes" class="admin-muted admin-permissions-note"></div>
                        </div>
                        
                        <button type="submit" class="form-button">🚀 Criar Usuário</button>
                    </form>
                    
                    <script>
                        function atualizarDescricaoPermissoes(tipo) {
                            const div = document.getElementById('descricao-permissoes');
                            if (tipo === 'usuario') {
                                div.innerHTML = '<strong>Permissões:</strong> Criar e visualizar chamados, adicionar comentários';
                                div.style.display = 'block';
                            } else if (tipo === 'admin') {
                                div.innerHTML = '<strong>Permissões:</strong> Acesso total ao sistema, gerenciar usuários, ver todos os chamados';
                                div.style.display = 'block';
                            } else {
                                div.style.display = 'none';
                            }
                        }
                    </script>
                </div>
                
                <!-- CARD 2: Lista de Usuários -->
                <div class="usuarios-card">
                    <h3>👥 Usuários do Sistema</h3>
                    
                    <div class="info-box">
                        Total: <strong><?php echo count($todos_usuarios); ?> usuário(s)</strong>
                    </div>
                    
                    <table class="usuarios-table">
                        <thead>
                            <tr>
                                <th>Email</th>
                                <th>Nome</th>
                                <th>Tipo</th>
                                <th>Origem</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($todos_usuarios as $u): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($u['email']); ?></td>
                                    <td><?php echo htmlspecialchars($u['nome']); ?></td>
                                    <td>
                                        <span class="badge <?php echo ($u['tipo'] === 'admin') ? 'badge-admin' : 'badge-usuario'; ?>">
                                            <?php echo ucfirst($u['tipo']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        📄 Persistente (data/usuarios.json)
                                    </td>
                                    <td>
                                        <div style="display:flex; gap:4px; flex-wrap:wrap;">
                                            <button type="button" class="form-button" style="background:#1976d2; padding:4px 8px; font-size:12px; font-weight:600;" onclick="abrirModalEditar(<?php echo intval($u['id']); ?>, <?php echo htmlspecialchars(json_encode($u['nome']), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode($u['email']), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode($u['tipo']), ENT_QUOTES, 'UTF-8'); ?>)">✏️ Editar</button>
                                            <button type="button" class="form-button" style="background:#ff9800; padding:4px 8px; font-size:12px; font-weight:600;" onclick="abrirModalSenha(<?php echo intval($u['id']); ?>, <?php echo htmlspecialchars(json_encode($u['nome']), ENT_QUOTES, 'UTF-8'); ?>)">🔑 Senha</button>
                                            <?php if (intval($u['id']) !== intval($_SESSION['usuario_id'])): ?>
                                                <form method="POST" style="display:inline;" onsubmit="return confirm('Tem certeza que deseja excluir este usuário e todos os seus chamados?');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                                    <input type="hidden" name="acao" value="excluir_usuario">
                                                    <input type="hidden" name="usuario_id" value="<?php echo htmlspecialchars($u['id']); ?>">
                                                    <button type="submit" class="form-button" style="background:#d32f2f; padding:4px 8px; font-size:12px; font-weight:600;">🗑️ Excluir</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <div class="info-box" style="margin-top: 15px;"><p>
                        <strong>ℹ️ Nota:</strong> Os usuários criados aqui são salvos em <code>data/usuarios.json</code> e permanecem disponíveis após logout.
                    </p></div>
                </div>
            </div>

            <div class="admin-content admin-section-shell">
                <div class="usuarios-card">
                    <h3>🗑️ Chamados do Sistema (Controle Total)</h3>
                    <div class="info-box admin-box-orange">
                        <strong>Atenção:</strong> Esta área permite excluir chamados permanentemente.
                        Esta ação não pode ser desfeita.
                    </div>
                    <table class="usuarios-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Título</th>
                                <th>Usuário ID</th>
                                <th>Status</th>
                                <th>Ação</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                            $todos_chamados = carregar_chamados();
                        
                            if (empty($todos_chamados)) {
                                echo '<tr><td colspan="5" class="admin-muted">Nenhum chamado encontrado</td></tr>';
                            } else {
                                foreach ($todos_chamados as $chamado) {
                                    echo '<tr>';
                                    echo '<td>' . htmlspecialchars($chamado['id']) . '</td>';
                                    echo '<td>' . htmlspecialchars($chamado['titulo']) . '</td>';
                                    echo '<td>' . htmlspecialchars($chamado['usuario_id']) . '</td>';
                                    echo '<td>' . htmlspecialchars($chamado['status']) . '</td>';
                                    echo '<td>';
                                    echo '<form method="POST" style="display:inline;" onsubmit="return confirm(\'Tem certeza que deseja excluir este chamado?\');">';
                                    echo '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') . '">';
                                    echo '<input type="hidden" name="acao" value="excluir_chamado">';
                                    echo '<input type="hidden" name="chamado_id" value="' . htmlspecialchars($chamado['id']) . '">';
                                    echo '<button type="submit" class="form-button" style="background:#d32f2f; margin:0;">Excluir</button>';
                                    echo '</form>';
                                    echo '</td>';
                                    echo '</tr>';
                                }
                            }
                        ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-content admin-section-shell">
                <div class="form-card" style="max-width: 100%;">
                    <h3>📄 Relatório de Chamados</h3>
                    <div class="info-box admin-box-blue">
                        Gere um relatório dos chamados realizados e exporte para PDF com os filtros desejados.
                    </div>

                    <form method="GET" action="relatorio_chamados_admin.php" target="_blank">
                        <div class="admin-report-filters">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label for="data_inicio_relatorio">Data inicial</label>
                                <input type="date" id="data_inicio_relatorio" name="data_inicio">
                            </div>

                            <div class="form-group" style="margin-bottom: 0;">
                                <label for="data_fim_relatorio">Data final</label>
                                <input type="date" id="data_fim_relatorio" name="data_fim">
                            </div>

                            <div class="form-group" style="margin-bottom: 0;">
                                <label for="status_relatorio">Status</label>
                                <select id="status_relatorio" name="status">
                                    <option value="todos">Todos</option>
                                    <option value="aberto">Aberto</option>
                                    <option value="em_andamento">Em andamento</option>
                                    <option value="resolvido">Resolvido</option>
                                    <option value="fechado">Fechado</option>
                                </select>
                            </div>
                        </div>

                        <label class="admin-report-checkbox">
                            <input type="checkbox" name="somente_realizados" value="1" checked>
                            Incluir apenas chamados realizados (resolvidos ou fechados)
                        </label>

                        <button type="submit" class="form-button" style="max-width: 320px;">Gerar Relatório e Exportar PDF</button>
                    </form>
                </div>
            </div>

            <div class="admin-content admin-section-shell">
                <div class="usuarios-card">
                    <h3>🧰 Prestadores do Sistema (Controle Total)</h3>
                    <div class="info-box admin-box-cyan">
                        <strong>Atenção:</strong> Esta área permite excluir prestadores permanentemente.
                        Esta ação não pode ser desfeita.
                    </div>

                    <table class="usuarios-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Nome</th>
                                <th>Email</th>
                                <th>Especialidades</th>
                                <th>Status</th>
                                <th>Ação</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                            if (empty($todos_prestadores)) {
                                echo '<tr><td colspan="6" class="admin-muted">Nenhum prestador encontrado</td></tr>';
                            } else {
                                foreach ($todos_prestadores as $prestador) {
                                    $prestador_id = intval($prestador['id'] ?? 0);
                                    $prestador_nome = $prestador['nome'] ?? ($prestador['razao_social'] ?? 'Sem nome');
                                    $prestador_email = $prestador['email'] ?? '-';

                                    $especialidades = $prestador['especialidades'] ?? '-';
                                    if (is_array($especialidades)) {
                                        $especialidades = implode(', ', $especialidades);
                                    }

                                    $status = 'N/A';
                                    if (isset($prestador['ativo'])) {
                                        $status = $prestador['ativo'] ? 'Ativo' : 'Inativo';
                                    } elseif (isset($prestador['status'])) {
                                        $status = $prestador['status'];
                                    }

                                    echo '<tr>';
                                    echo '<td>' . htmlspecialchars((string)$prestador_id) . '</td>';
                                    echo '<td>' . htmlspecialchars((string)$prestador_nome) . '</td>';
                                    echo '<td>' . htmlspecialchars((string)$prestador_email) . '</td>';
                                    echo '<td>' . htmlspecialchars((string)$especialidades) . '</td>';
                                    echo '<td>' . htmlspecialchars((string)$status) . '</td>';
                                    echo '<td>';

                                    if ($prestador_id > 0) {
                                        echo '<form method="POST" style="display:inline;" onsubmit="return confirm(\'Tem certeza que deseja excluir este prestador?\');">';
                                        echo '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') . '">';
                                        echo '<input type="hidden" name="acao" value="excluir_prestador">';
                                        echo '<input type="hidden" name="prestador_id" value="' . htmlspecialchars((string)$prestador_id) . '">';
                                        echo '<button type="submit" class="form-button" style="background:#d32f2f; margin:0;">Excluir</button>';
                                        echo '</form>';
                                    } else {
                                        echo '<span class="admin-soft-note">Sem ID</span>';
                                    }

                                    echo '</td>';
                                    echo '</tr>';
                                }
                            }
                        ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-content admin-section-shell">
                <div class="form-card" style="max-width: 100%;">
                    <h3>🏢 Governança de Setores (Chamados)</h3>
                    <div class="info-box admin-box-green">
                        Configure os setores disponíveis no formulário de novo chamado e quais deles exigem vínculo obrigatório com equipamento.
                    </div>

                    <form method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="acao" value="salvar_config_setores">

                        <div class="form-group">
                            <label for="setores_solicitante">Setores Solicitantes (um por linha) *</label>
                            <textarea id="setores_solicitante" name="setores_solicitante" required placeholder="Exemplo:&#10;Recepção&#10;CPD&#10;Elétrica"><?php echo htmlspecialchars(implode("\n", $setores_solicitante_config)); ?></textarea>
                            <small class="admin-muted">Esta lista aparece para o usuário no cadastro de chamados.</small>
                        </div>

                        <div class="form-group">
                            <label for="setores_criticos">Setores Críticos (um por linha)</label>
                            <textarea id="setores_criticos" name="setores_criticos" placeholder="Exemplo:&#10;Recepção&#10;CPD"><?php echo htmlspecialchars(implode("\n", $setores_criticos_config)); ?></textarea>
                            <small class="admin-muted">Somente setores presentes na lista acima serão aceitos aqui.</small>
                        </div>

                        <button type="submit" class="form-button" style="max-width: 360px;">Salvar Configuração de Setores</button>
                    </form>

                    <form method="POST" action="" style="margin-top: 18px;">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="acao" value="salvar_config_ruas_iluminacao">

                        <div class="form-group">
                            <label for="ruas_iluminacao_publica">Ruas da Iluminação Pública (uma por linha)</label>
                            <textarea id="ruas_iluminacao_publica" name="ruas_iluminacao_publica" placeholder="Exemplo:&#10;Avenida Brasil&#10;Rua das Palmeiras&#10;Praça Central"><?php echo htmlspecialchars(implode("\n", $ruas_iluminacao_config)); ?></textarea>
                            <small class="admin-muted">Esta lista abastece o seletor da abertura pública de chamados para iluminação. Se ficar vazia, o sistema tenta sugerir ruas com base no histórico.</small>
                        </div>

                        <button type="submit" class="form-button" style="max-width: 360px; background:#b45309;">Salvar Lista de Ruas</button>
                    </form>

                    <div class="info-box" style="margin-top: 15px;">
                        <strong>Setores críticos ativos:</strong>
                        <?php echo empty($setores_criticos_config) ? 'Nenhum' : htmlspecialchars(implode(', ', $setores_criticos_config)); ?>
                    </div>

                    <div class="info-box admin-box-indigo" style="margin-top: 15px;">
                        <strong>Gestão Rápida de Setores Demandantes</strong><br>
                        Adicione, renomeie, marque como crítico e exclua setores de forma individual.
                    </div>

                    <div class="info-box admin-box-peach" style="margin-top: 12px;">
                        <strong>Modo compatível (recomendado se algo não estiver salvando)</strong>
                        <div class="admin-compat-grid">
                            <form method="POST" action="" class="admin-compat-form">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="hidden" name="acao" value="adicionar_setor_demandante_quick">
                                <input type="text" name="novo_setor_solicitante_quick" placeholder="Nome do novo setor" required class="admin-field-inline flex">
                                <button type="submit" class="form-button" style="width:auto; padding:8px 14px; margin:0;">Adicionar</button>
                            </form>

                            <form method="POST" action="" class="admin-compat-form">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="hidden" name="acao" value="excluir_setor_demandante_quick">
                                <select name="setor_excluir_quick" required class="admin-field-inline fixed">
                                    <?php foreach ($setores_solicitante_config as $setor_item): ?>
                                        <option value="<?php echo htmlspecialchars($setor_item); ?>"><?php echo htmlspecialchars($setor_item); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="form-button" style="width:auto; padding:8px 14px; margin:0; background:#dc2626;" onclick="return confirm('Confirma exclusão do setor selecionado?');">Excluir</button>
                            </form>
                        </div>
                    </div>

                    <form method="POST" action="" style="display:flex; gap:10px; flex-wrap: wrap; margin-top: 12px;">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="acao" value="adicionar_setor_demandante">
                        <input type="text" name="novo_setor_solicitante" placeholder="Novo setor demandante" required class="admin-field-inline" style="flex:1; min-width: 240px; padding:10px;">
                        <button type="submit" class="form-button" style="width:auto; padding:10px 16px;">Adicionar Setor</button>
                    </form>

                    <table class="usuarios-table" style="margin-top: 14px;">
                        <thead>
                            <tr>
                                <th>Setor Demandante</th>
                                <th>Crítico</th>
                                <th>Renomear</th>
                                <th>Excluir</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($setores_solicitante_config as $setor_item): ?>
                                <?php
                                    $eh_critico_setor = false;
                                    foreach ($setores_criticos_config as $setor_crit) {
                                        if (mb_strtolower($setor_crit) === mb_strtolower($setor_item)) {
                                            $eh_critico_setor = true;
                                            break;
                                        }
                                    }
                                ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($setor_item); ?></strong></td>
                                    <td>
                                        <form method="POST" action="" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="acao" value="alternar_setor_critico">
                                            <input type="hidden" name="setor_alvo" value="<?php echo htmlspecialchars($setor_item); ?>">
                                            <button type="submit" class="form-button" style="width:auto; padding:6px 10px; margin:0; background: <?php echo $eh_critico_setor ? '#b45309' : '#475569'; ?>;">
                                                <?php echo $eh_critico_setor ? 'Remover crítico' : 'Marcar crítico'; ?>
                                            </button>
                                        </form>
                                    </td>
                                    <td>
                                        <form method="POST" action="" style="display:flex; gap:6px; align-items:center;">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="acao" value="editar_setor_demandante">
                                            <input type="hidden" name="setor_antigo" value="<?php echo htmlspecialchars($setor_item); ?>">
                                            <input type="text" name="setor_novo" value="<?php echo htmlspecialchars($setor_item); ?>" required class="admin-field-inline" style="padding:6px 8px; min-width: 170px;">
                                            <button type="submit" class="form-button" style="width:auto; padding:6px 10px; margin:0; background:#2563eb;">Salvar</button>
                                        </form>
                                    </td>
                                    <td>
                                        <form method="POST" action="" onsubmit="return confirm('Excluir setor demandante <?php echo htmlspecialchars($setor_item); ?>?');" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="acao" value="excluir_setor_demandante">
                                            <input type="hidden" name="setor_excluir" value="<?php echo htmlspecialchars($setor_item); ?>">
                                            <button type="submit" class="form-button" style="width:auto; padding:6px 10px; margin:0; background:#dc2626;">Excluir</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- SEÇÃO DE INFORMAÇÕES ADICIONAIS -->
            <div class="admin-system-panel">
                <h3>📋 Informações do Sistema</h3>
                
                <div class="admin-system-grid">
                    <div class="info-box">
                        <strong>🖥️ Modo de Operação</strong><br>
                        Local (sem banco de dados MySQL)
                    </div>
                    
                    <div class="info-box">
                        <strong>🔑 Autenticação</strong><br>
                        Sessão PHP + usuários persistidos em JSON
                    </div>
                    
                    <div class="info-box">
                        <strong>💾 Armazenamento</strong><br>
                        Arquivos JSON em data/ (persistente)
                    </div>
                    
                    <div class="info-box">
                        <strong>👤 Seu Tipo</strong><br>
                        Admin (Acesso Total)
                    </div>
                </div>
                
                <div class="admin-system-warning">
                    <strong>⚠️ Importante:</strong>
                    <p>
                        Os dados do sistema (usuários, chamados, prestadores e equipamentos) são salvos em arquivos JSON na pasta <code>data/</code>.
                        O logout encerra apenas a sessão atual, sem apagar os dados cadastrados.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Editar Usuário -->
    <div id="modalEditarUsuario" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:9999; justify-content:center; align-items:center;">
        <div style="background:white; border-radius:10px; padding:25px; max-width:450px; width:90%; max-height:90vh; overflow-y:auto; position:relative;">
            <button type="button" onclick="fecharModal('modalEditarUsuario')" style="position:absolute; top:10px; right:15px; background:none; border:none; font-size:22px; cursor:pointer; color:#666;">✕</button>
            <h3 style="margin-top:0; margin-bottom:20px; color:#333; border-bottom:2px solid #1976d2; padding-bottom:10px;">✏️ Editar Usuário</h3>
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="acao" value="editar_usuario">
                <input type="hidden" name="usuario_id" id="editar_usuario_id">
                <div class="form-group">
                    <label for="editar_nome">📝 Nome Completo *</label>
                    <input type="text" id="editar_nome" name="nome" required>
                </div>
                <div class="form-group">
                    <label for="editar_email">📧 Email *</label>
                    <input type="email" id="editar_email" name="email" required>
                </div>
                <div class="form-group">
                    <label for="editar_tipo">👤 Tipo de Usuário *</label>
                    <select id="editar_tipo" name="tipo" required>
                        <option value="usuario">👤 Usuário (Comum)</option>
                        <option value="admin">⚙️ Admin (Administrador)</option>
                    </select>
                </div>
                <button type="submit" class="form-button" style="background:#1976d2;">💾 Salvar Alterações</button>
            </form>
        </div>
    </div>

    <!-- Modal Alterar Senha -->
    <div id="modalAlterarSenha" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:9999; justify-content:center; align-items:center;">
        <div style="background:white; border-radius:10px; padding:25px; max-width:450px; width:90%; max-height:90vh; overflow-y:auto; position:relative;">
            <button type="button" onclick="fecharModal('modalAlterarSenha')" style="position:absolute; top:10px; right:15px; background:none; border:none; font-size:22px; cursor:pointer; color:#666;">✕</button>
            <h3 style="margin-top:0; margin-bottom:20px; color:#333; border-bottom:2px solid #ff9800; padding-bottom:10px;">🔑 Alterar Senha</h3>
            <p id="senha_usuario_nome" style="margin-bottom:15px; color:#555;"></p>
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="acao" value="alterar_senha">
                <input type="hidden" name="usuario_id" id="senha_usuario_id">
                <div class="form-group">
                    <label for="nova_senha">🔐 Nova Senha *</label>
                    <input type="password" id="nova_senha" name="nova_senha" required placeholder="Mínimo 6 caracteres" minlength="6">
                </div>
                <div class="form-group">
                    <label for="confirmar_nova_senha">🔐 Confirmar Nova Senha *</label>
                    <input type="password" id="confirmar_nova_senha" name="confirmar_nova_senha" required placeholder="Repita a nova senha" minlength="6">
                </div>
                <button type="submit" class="form-button" style="background:#ff9800;">🔑 Alterar Senha</button>
            </form>
        </div>
    </div>

    <script>
        function abrirModalEditar(id, nome, email, tipo) {
            document.getElementById('editar_usuario_id').value = id;
            document.getElementById('editar_nome').value = nome;
            document.getElementById('editar_email').value = email;
            document.getElementById('editar_tipo').value = tipo;
            var modal = document.getElementById('modalEditarUsuario');
            modal.style.display = 'flex';
        }

        function abrirModalSenha(id, nome) {
            document.getElementById('senha_usuario_id').value = id;
            document.getElementById('senha_usuario_nome').innerHTML = 'Alterando senha de: <strong>' + nome + '</strong>';
            document.getElementById('nova_senha').value = '';
            document.getElementById('confirmar_nova_senha').value = '';
            var modal = document.getElementById('modalAlterarSenha');
            modal.style.display = 'flex';
        }

        function fecharModal(id) {
            document.getElementById(id).style.display = 'none';
        }

        // Fechar modal ao clicar fora
        document.getElementById('modalEditarUsuario').addEventListener('click', function(e) {
            if (e.target === this) fecharModal('modalEditarUsuario');
        });
        document.getElementById('modalAlterarSenha').addEventListener('click', function(e) {
            if (e.target === this) fecharModal('modalAlterarSenha');
        });
    </script>

    <!-- Theme Manager Script -->
    <script src="js/theme-manager.js"></script>
    <script src="js/app-mobile.js"></script>
</body>
</html>


