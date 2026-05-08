<?php
// Funções de autenticação local (sem banco de dados)

// Carregar variáveis de ambiente
require_once __DIR__ . '/env.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && intval($_SERVER['SERVER_PORT']) === 443);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $is_https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    ini_set('session.use_strict_mode', '1');
    session_start();
}

// Pasta para armazenar dados persistentes (JSON)
define('DATA_DIR', __DIR__ . '/../data');
define('DATA_USUARIOS', DATA_DIR . '/usuarios.json');
define('DATA_PRESTADORES', DATA_DIR . '/prestadores.json');
define('DATA_CHAMADOS', DATA_DIR . '/chamados.json');
define('DATA_NOTIFICACOES', DATA_DIR . '/notificacoes_prestadores.json');
define('DATA_EQUIPAMENTOS', DATA_DIR . '/equipamentos.json');
define('DATA_ALERTAS_EQUIPAMENTOS', DATA_DIR . '/alertas_equipamentos.json');
define('DATA_CONFIGURACOES', DATA_DIR . '/configuracoes.json');

function obter_url_base_sistema() {
    $protocolo = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    $pasta = rtrim(dirname($script), '/\\');
    return $protocolo . '://' . $host . $pasta;
}

function setores_solicitante_padrao() {
    return ['Recepção', 'CPD', 'Elétrica', 'Administrativo', 'Financeiro', 'Almoxarifado', 'Produção', 'Comercial', 'Outro'];
}

function setores_criticos_padrao() {
    return ['Recepção', 'CPD', 'Elétrica'];
}

function especialidades_prestadores_padrao() {
    return [
        'Manutenção Elétrica',
        'Manutenção em Ar Condicionado',
        'Limpeza e Higiene',
        'Reparos Gerais',
        'Hidráulica',
        'Telhados e Coberturas',
        'Pintura',
        'Carpintaria',
        'Iluminação Pública',
        'Outro'
    ];
}

function carregar_configuracoes_sistema() {
    return carregar_json(DATA_CONFIGURACOES, []);
}

function salvar_configuracoes_sistema($configuracoes) {
    salvar_json(DATA_CONFIGURACOES, $configuracoes);
}

function normalizar_lista_setores($entrada) {
    if (is_array($entrada)) {
        $itens = $entrada;
    } else {
        $itens = preg_split('/[\r\n,;]+/', strval($entrada));
    }

    $resultado = [];
    $normalizados = [];

    foreach ($itens as $item) {
        $valor = trim(strval($item));
        if ($valor === '') {
            continue;
        }

        $chave = mb_strtolower($valor);
        if (isset($normalizados[$chave])) {
            continue;
        }

        $normalizados[$chave] = true;
        $resultado[] = $valor;
    }

    return $resultado;
}

function obter_setores_solicitante_configurados() {
    $configuracoes = carregar_configuracoes_sistema();
    $setores = normalizar_lista_setores($configuracoes['setores_solicitante'] ?? []);

    if (empty($setores)) {
        return setores_solicitante_padrao();
    }

    return $setores;
}

function obter_setores_criticos_configurados() {
    $configuracoes = carregar_configuracoes_sistema();
    $setores = normalizar_lista_setores($configuracoes['setores_criticos'] ?? []);

    if (empty($setores)) {
        return setores_criticos_padrao();
    }

    return $setores;
}

function obter_especialidades_prestadores_configuradas() {
    $configuracoes = carregar_configuracoes_sistema();
    $especialidades = normalizar_lista_setores($configuracoes['especialidades_prestadores'] ?? []);

    if (empty($especialidades)) {
        return especialidades_prestadores_padrao();
    }

    return $especialidades;
}

function obter_ruas_iluminacao_publica() {
    $configuracoes = carregar_configuracoes_sistema();
    $ruas = normalizar_lista_setores($configuracoes['ruas_iluminacao_publica'] ?? []);

    if (!empty($ruas)) {
        return $ruas;
    }

    $candidatas = [];
    foreach (carregar_equipamentos() as $equipamento) {
        $texto = mb_strtolower(trim(
            ($equipamento['nome'] ?? '') . ' ' .
            ($equipamento['tipo'] ?? '') . ' ' .
            ($equipamento['categoria_padrao_servico'] ?? '') . ' ' .
            ($equipamento['local'] ?? '')
        ));

        if ($texto === '' || !preg_match('/poste|ilumin|luminaria|via publica|publica/', $texto)) {
            continue;
        }

        $local = trim((string)($equipamento['local'] ?? ''));
        if ($local !== '') {
            $candidatas[] = $local;
        }
    }

    foreach (carregar_chamados() as $chamado) {
        if (($chamado['categoria'] ?? '') !== 'Iluminação Pública') {
            continue;
        }

        $solicitante_publico = $chamado['solicitante_publico'] ?? [];
        $rua = trim((string)($solicitante_publico['rua'] ?? ''));
        if ($rua !== '') {
            $candidatas[] = $rua;
        }
    }

    return normalizar_lista_setores($candidatas);
}

function atualizar_configuracao_ruas_iluminacao($ruas) {
    $ruas = normalizar_lista_setores($ruas);

    $configuracoes = carregar_configuracoes_sistema();
    $configuracoes['ruas_iluminacao_publica'] = $ruas;
    $configuracoes['atualizado_em'] = date('Y-m-d H:i:s');

    salvar_configuracoes_sistema($configuracoes);

    return [
        'ok' => true,
        'ruas_iluminacao_publica' => $ruas,
    ];
}

function rotulo_origem_chamado($origem) {
    $mapa = [
        'interna' => 'Interno',
        'publico_iluminacao' => 'Público iluminação',
    ];

    return $mapa[$origem] ?? 'Interno';
}

function obter_chamados_publicos_iluminacao($status = 'todos') {
    $chamados = carregar_chamados();
    $filtrados = array_values(array_filter($chamados, function ($chamado) use ($status) {
        $eh_publico = ($chamado['origem'] ?? 'interna') === 'publico_iluminacao';
        if (!$eh_publico) {
            return false;
        }

        if ($status === 'todos') {
            return true;
        }

        return ($chamado['status'] ?? '') === $status;
    }));

    usort($filtrados, function ($a, $b) {
        return strtotime($b['data_criacao'] ?? 'now') - strtotime($a['data_criacao'] ?? 'now');
    });

    return $filtrados;
}

function atualizar_configuracao_setores($setores_solicitante, $setores_criticos) {
    $setores_solicitante = normalizar_lista_setores($setores_solicitante);
    $setores_criticos = normalizar_lista_setores($setores_criticos);

    if (empty($setores_solicitante)) {
        return [
            'ok' => false,
            'erro' => 'Informe ao menos um setor solicitante.',
        ];
    }

    $setores_solicitante_map = [];
    foreach ($setores_solicitante as $setor) {
        $setores_solicitante_map[mb_strtolower($setor)] = true;
    }

    $setores_criticos_filtrados = [];
    foreach ($setores_criticos as $setor) {
        if (isset($setores_solicitante_map[mb_strtolower($setor)])) {
            $setores_criticos_filtrados[] = $setor;
        }
    }

    $configuracoes = carregar_configuracoes_sistema();
    $configuracoes['setores_solicitante'] = $setores_solicitante;
    $configuracoes['setores_criticos'] = $setores_criticos_filtrados;
    $configuracoes['atualizado_em'] = date('Y-m-d H:i:s');

    salvar_configuracoes_sistema($configuracoes);

    return [
        'ok' => true,
        'setores_solicitante' => $setores_solicitante,
        'setores_criticos' => $setores_criticos_filtrados,
    ];
}

function atualizar_configuracao_especialidades_prestadores($especialidades) {
    $especialidades = normalizar_lista_setores($especialidades);

    if (empty($especialidades)) {
        return [
            'ok' => false,
            'erro' => 'Informe ao menos uma especialidade de prestador.',
        ];
    }

    $configuracoes = carregar_configuracoes_sistema();
    $configuracoes['especialidades_prestadores'] = $especialidades;
    $configuracoes['atualizado_em'] = date('Y-m-d H:i:s');

    salvar_configuracoes_sistema($configuracoes);

    return [
        'ok' => true,
        'especialidades_prestadores' => $especialidades,
    ];
}

function ensure_data_dir() {
    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0755, true);
    }
}

function carregar_json($path, $default = []) {
    if (!file_exists($path)) {
        return $default;
    }
    $json = file_get_contents($path);
    $data = json_decode($json, true);
    return is_array($data) ? $data : $default;
}

function salvar_json($path, $data) {
    ensure_data_dir();
    file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function carregar_usuarios() {
    if (file_exists(DATA_USUARIOS)) {
        return carregar_json(DATA_USUARIOS, []);
    }
    return require_once 'usuarios_local.php';
}

function salvar_usuarios($usuarios) {
    salvar_json(DATA_USUARIOS, $usuarios);
}

function carregar_prestadores() {
    if (file_exists(DATA_PRESTADORES)) {
        return carregar_json(DATA_PRESTADORES, []);
    }
    return require_once 'prestadores_local.php';
}

function salvar_prestadores($prestadores) {
    salvar_json(DATA_PRESTADORES, $prestadores);
}

function carregar_equipamentos() {
    return carregar_json(DATA_EQUIPAMENTOS, []);
}

function salvar_equipamentos($equipamentos) {
    salvar_json(DATA_EQUIPAMENTOS, $equipamentos);
}

function obter_equipamentos($setor = '') {
    $equipamentos = carregar_equipamentos();

    if ($setor !== '') {
        $setor = mb_strtolower($setor);
        $equipamentos = array_filter($equipamentos, function ($eq) use ($setor) {
            return mb_strtolower($eq['setor'] ?? '') === $setor;
        });
    }

    usort($equipamentos, function ($a, $b) {
        return strtotime($b['data_cadastro'] ?? 'now') - strtotime($a['data_cadastro'] ?? 'now');
    });

    return array_values($equipamentos);
}

function criar_equipamento($dados) {
    $equipamentos = carregar_equipamentos();

    $ids = array_column($equipamentos, 'id');
    $novo_id = empty($ids) ? 1 : (max($ids) + 1);

    $equipamento = [
        'id' => $novo_id,
        'setor' => sanitizar($dados['setor'] ?? ''),
        'local' => sanitizar($dados['local'] ?? ''),
        'nome' => sanitizar($dados['nome'] ?? ''),
        'tipo' => sanitizar($dados['tipo'] ?? ''),
        'marca' => sanitizar($dados['marca'] ?? ''),
        'modelo' => sanitizar($dados['modelo'] ?? ''),
        'potencia' => sanitizar($dados['potencia'] ?? ''),
        'capacidade_btu' => sanitizar($dados['capacidade_btu'] ?? ''),
        'tensao' => sanitizar($dados['tensao'] ?? ''),
        'numero_serie' => sanitizar($dados['numero_serie'] ?? ''),
        'patrimonio' => sanitizar($dados['patrimonio'] ?? ''),
        'fabricante' => sanitizar($dados['fabricante'] ?? ''),
        'categoria_padrao_servico' => sanitizar($dados['categoria_padrao_servico'] ?? ''),
        'data_instalacao' => sanitizar($dados['data_instalacao'] ?? ''),
        'periodicidade_preventiva_dias' => max(1, intval($dados['periodicidade_preventiva_dias'] ?? 90)),
        'status' => sanitizar($dados['status'] ?? 'ativo'),
        'observacoes' => sanitizar($dados['observacoes'] ?? ''),
        'historico_manutencao' => [],
        'data_cadastro' => date('Y-m-d H:i:s'),
    ];

    $equipamentos[] = $equipamento;
    salvar_equipamentos($equipamentos);

    return $equipamento;
}

function obter_equipamento_por_id($equipamento_id) {
    $equipamentos = carregar_equipamentos();
    foreach ($equipamentos as $eq) {
        if (intval($eq['id']) === intval($equipamento_id)) {
            return $eq;
        }
    }
    return null;
}

function atualizar_equipamento($equipamento_id, $dados) {
    $equipamentos = carregar_equipamentos();
    $atualizado = false;

    foreach ($equipamentos as &$eq) {
        if (intval($eq['id']) === intval($equipamento_id)) {
            $eq['setor'] = sanitizar($dados['setor'] ?? $eq['setor'] ?? '');
            $eq['local'] = sanitizar($dados['local'] ?? $eq['local'] ?? '');
            $eq['nome'] = sanitizar($dados['nome'] ?? $eq['nome'] ?? '');
            $eq['tipo'] = sanitizar($dados['tipo'] ?? $eq['tipo'] ?? '');
            $eq['marca'] = sanitizar($dados['marca'] ?? $eq['marca'] ?? '');
            $eq['modelo'] = sanitizar($dados['modelo'] ?? $eq['modelo'] ?? '');
            $eq['potencia'] = sanitizar($dados['potencia'] ?? $eq['potencia'] ?? '');
            $eq['capacidade_btu'] = sanitizar($dados['capacidade_btu'] ?? $eq['capacidade_btu'] ?? '');
            $eq['tensao'] = sanitizar($dados['tensao'] ?? $eq['tensao'] ?? '');
            $eq['numero_serie'] = sanitizar($dados['numero_serie'] ?? $eq['numero_serie'] ?? '');
            $eq['patrimonio'] = sanitizar($dados['patrimonio'] ?? $eq['patrimonio'] ?? '');
            $eq['fabricante'] = sanitizar($dados['fabricante'] ?? $eq['fabricante'] ?? '');
            $eq['categoria_padrao_servico'] = sanitizar($dados['categoria_padrao_servico'] ?? $eq['categoria_padrao_servico'] ?? '');
            $eq['data_instalacao'] = sanitizar($dados['data_instalacao'] ?? $eq['data_instalacao'] ?? '');
            $periodicidade_atual = intval($eq['periodicidade_preventiva_dias'] ?? 90);
            $eq['periodicidade_preventiva_dias'] = max(1, intval($dados['periodicidade_preventiva_dias'] ?? $periodicidade_atual));
            $eq['status'] = sanitizar($dados['status'] ?? $eq['status'] ?? 'ativo');
            $eq['observacoes'] = sanitizar($dados['observacoes'] ?? $eq['observacoes'] ?? '');
            $eq['data_atualizacao'] = date('Y-m-d H:i:s');

            if (!isset($eq['historico_manutencao']) || !is_array($eq['historico_manutencao'])) {
                $eq['historico_manutencao'] = [];
            }

            $atualizado = true;
            break;
        }
    }
    unset($eq);

    if ($atualizado) {
        salvar_equipamentos($equipamentos);
    }

    return $atualizado;
}

function adicionar_manutencao_equipamento($equipamento_id, $manutencao) {
    $equipamentos = carregar_equipamentos();
    $adicionado = false;

    foreach ($equipamentos as &$eq) {
        if (intval($eq['id']) === intval($equipamento_id)) {
            if (!isset($eq['historico_manutencao']) || !is_array($eq['historico_manutencao'])) {
                $eq['historico_manutencao'] = [];
            }

            $ids = array_column($eq['historico_manutencao'], 'id');
            $novo_id = empty($ids) ? 1 : (max($ids) + 1);

            $eq['historico_manutencao'][] = [
                'id' => $novo_id,
                'data' => sanitizar($manutencao['data'] ?? ''),
                'tipo' => sanitizar($manutencao['tipo'] ?? 'preventiva'),
                'descricao' => sanitizar($manutencao['descricao'] ?? ''),
                'responsavel' => sanitizar($manutencao['responsavel'] ?? ''),
                'custo' => sanitizar($manutencao['custo'] ?? ''),
                'data_registro' => date('Y-m-d H:i:s'),
            ];

            $eq['data_atualizacao'] = date('Y-m-d H:i:s');
            $adicionado = true;
            break;
        }
    }
    unset($eq);

    if ($adicionado) {
        salvar_equipamentos($equipamentos);
    }

    return $adicionado;
}

function excluir_equipamento($equipamento_id) {
    $equipamentos = carregar_equipamentos();
    $encontrado = false;

    foreach ($equipamentos as $idx => $eq) {
        if (intval($eq['id']) === intval($equipamento_id)) {
            unset($equipamentos[$idx]);
            $encontrado = true;
            break;
        }
    }

    if ($encontrado) {
        salvar_equipamentos(array_values($equipamentos));
    }

    return $encontrado;
}

function carregar_alertas_equipamentos() {
    return carregar_json(DATA_ALERTAS_EQUIPAMENTOS, []);
}

function salvar_alertas_equipamentos($alertas) {
    salvar_json(DATA_ALERTAS_EQUIPAMENTOS, $alertas);
}

function deve_enviar_alerta_equipamento_hoje($equipamento_id, $nivel = 'atrasado') {
    $alertas = carregar_alertas_equipamentos();
    $chave = strval(intval($equipamento_id));
    $hoje = date('Y-m-d');

    if (!isset($alertas[$chave])) {
        return true;
    }

    $ultimo = $alertas[$chave];
    if (($ultimo['data_envio'] ?? '') !== $hoje) {
        return true;
    }

    return ($ultimo['nivel'] ?? '') !== $nivel;
}

function registrar_envio_alerta_equipamento($equipamento_id, $nivel, $dias, $vencimento) {
    $alertas = carregar_alertas_equipamentos();
    $chave = strval(intval($equipamento_id));

    $alertas[$chave] = [
        'equipamento_id' => intval($equipamento_id),
        'nivel' => sanitizar($nivel),
        'dias' => intval($dias),
        'vencimento' => sanitizar($vencimento),
        'data_envio' => date('Y-m-d'),
        'data_hora_envio' => date('Y-m-d H:i:s'),
    ];

    salvar_alertas_equipamentos($alertas);
}

function _verificar_senha_local($senhaInformada, $senhaArmazenada) {
    $senhaInformada = (string)$senhaInformada;
    $senhaArmazenada = (string)($senhaArmazenada ?? '');

    if ($senhaArmazenada === '') {
        return false;
    }

    // Suporta hash bcrypt e texto puro (legado).
    // Senhas bcrypt começam com $2y$ ou $2a$.
    if (strlen($senhaArmazenada) >= 60 && $senhaArmazenada[0] === '$') {
        return password_verify($senhaInformada, $senhaArmazenada);
    }
    // Comparação segura contra timing attacks
    return hash_equals($senhaArmazenada, $senhaInformada);
}

function alterar_senha_conta_logada($usuario_id, $tipo, $senha_atual, $nova_senha, $confirmar_senha) {
    $usuario_id = intval($usuario_id);
    $tipo = mb_strtolower(trim((string)$tipo));
    $senha_atual = (string)$senha_atual;
    $nova_senha = (string)$nova_senha;
    $confirmar_senha = (string)$confirmar_senha;

    if ($usuario_id <= 0) {
        return ['ok' => false, 'erro' => 'Usuário inválido.'];
    }

    if ($senha_atual === '' || $nova_senha === '' || $confirmar_senha === '') {
        return ['ok' => false, 'erro' => 'Preencha todos os campos de senha.'];
    }

    if (strlen($nova_senha) < 6) {
        return ['ok' => false, 'erro' => 'A nova senha deve ter no mínimo 6 caracteres.'];
    }

    if ($nova_senha !== $confirmar_senha) {
        return ['ok' => false, 'erro' => 'A confirmação da nova senha não confere.'];
    }

    if ($senha_atual === $nova_senha) {
        return ['ok' => false, 'erro' => 'A nova senha deve ser diferente da senha atual.'];
    }

    $e_prestador = ($tipo === 'prestador');
    $contas = $e_prestador ? carregar_prestadores() : carregar_usuarios();
    $indice_conta = null;

    foreach ($contas as $idx => $conta) {
        if (intval($conta['id'] ?? 0) === $usuario_id) {
            $indice_conta = $idx;
            break;
        }
    }

    if ($indice_conta === null) {
        return ['ok' => false, 'erro' => 'Conta não encontrada para alteração de senha.'];
    }

    $senha_salva = (string)($contas[$indice_conta]['senha'] ?? '');
    if (!_verificar_senha_local($senha_atual, $senha_salva)) {
        return ['ok' => false, 'erro' => 'Senha atual incorreta.'];
    }

    $contas[$indice_conta]['senha'] = password_hash($nova_senha, PASSWORD_BCRYPT);

    if ($e_prestador) {
        salvar_prestadores(array_values($contas));
    } else {
        salvar_usuarios(array_values($contas));
    }

    return ['ok' => true];
}

function autenticar_local($email, $senha) {
    $usuarios = carregar_usuarios();

    foreach ($usuarios as $idx => $usuario) {
        if ($usuario['email'] === $email && _verificar_senha_local($senha, $usuario['senha'])) {
            // Migração automática: se a senha ainda é texto puro, rehashear e salvar
            if (strlen($usuario['senha']) < 60 || $usuario['senha'][0] !== '$') {
                $usuarios[$idx]['senha'] = password_hash($senha, PASSWORD_BCRYPT);
                salvar_usuarios(array_values($usuarios));
            }
            return $usuarios[$idx];
        }
    }

    $prestadores = carregar_prestadores();
    foreach ($prestadores as $idx => $prestador) {
        if ($prestador['email'] === $email && _verificar_senha_local($senha, $prestador['senha'])) {
            if (strlen($prestador['senha']) < 60 || $prestador['senha'][0] !== '$') {
                $prestadores[$idx]['senha'] = password_hash($senha, PASSWORD_BCRYPT);
                salvar_prestadores(array_values($prestadores));
            }
            return $prestadores[$idx];
        }
    }

    return null;
}

function obter_usuario_local($usuario_id) {
    foreach (carregar_usuarios() as $usuario) {
        if ($usuario['id'] === $usuario_id) {
            return $usuario;
        }
    }
    return null;
}

// Fun��o para fazer login
function fazer_login($usuario) {
    session_regenerate_id(true);

    $_SESSION['usuario_id'] = $usuario['id'];
    $_SESSION['usuario_nome'] = $usuario['nome'];
    $_SESSION['usuario_email'] = $usuario['email'];
    $_SESSION['usuario_tipo'] = $usuario['tipo'];
    
    // Se � prestador, armazenar tamb�m como prestador_id para notifica��es
    if ($usuario['tipo'] === 'prestador') {
        $_SESSION['prestador_id'] = $usuario['id'];
    }
}

// Fun��o para verificar login
function verificar_login() {
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: login_local.php");
        exit();
    }
}

// Fun��o para verificar se � admin
function eh_admin() {
    return isset($_SESSION['usuario_tipo']) && $_SESSION['usuario_tipo'] === 'admin';
}

// Fun��o para fazer logout
function fazer_logout() {
    session_destroy();
    header("Location: login_local.php");
    exit();
}

// Fun��es de sanitiza��o b�sicas
function sanitizar($input) {
    return htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
}

function obter_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function validar_csrf_token($token) {
    $token_sessao = $_SESSION['csrf_token'] ?? '';
    return is_string($token) && $token !== '' && hash_equals($token_sessao, $token);
}

function normalizar_nome_arquivo($nome) {
    $base = pathinfo((string)$nome, PATHINFO_FILENAME);
    $base = preg_replace('/[^A-Za-z0-9_-]/', '_', $base);
    $base = trim($base, '_');
    return $base !== '' ? $base : 'imagem';
}

function gd_disponivel() {
    return function_exists('imagecreatetruecolor')
        && function_exists('imagecopyresampled')
        && function_exists('imagesx')
        && function_exists('imagesy')
        && function_exists('imagedestroy');
}

function criar_recurso_imagem($arquivo_tmp, $mime) {
    switch ($mime) {
        case 'image/jpeg':
            if (!function_exists('imagecreatefromjpeg')) {
                return false;
            }
            return imagecreatefromjpeg($arquivo_tmp);
        case 'image/png':
            if (!function_exists('imagecreatefrompng')) {
                return false;
            }
            return imagecreatefrompng($arquivo_tmp);
        case 'image/gif':
            if (!function_exists('imagecreatefromgif')) {
                return false;
            }
            return imagecreatefromgif($arquivo_tmp);
        case 'image/webp':
            if (function_exists('imagecreatefromwebp')) {
                return imagecreatefromwebp($arquivo_tmp);
            }
            return false;
        default:
            return false;
    }
}

function salvar_recurso_imagem_buffer($recurso, $mime, $qualidade = 82, $compressao_png = 8) {
    ob_start();
    $ok = false;

    switch ($mime) {
        case 'image/jpeg':
            if (!function_exists('imagejpeg')) {
                ob_end_clean();
                return false;
            }
            $ok = imagejpeg($recurso, null, $qualidade);
            break;
        case 'image/png':
            if (!function_exists('imagepng')) {
                ob_end_clean();
                return false;
            }
            $ok = imagepng($recurso, null, $compressao_png);
            break;
        case 'image/gif':
            if (!function_exists('imagegif')) {
                ob_end_clean();
                return false;
            }
            $ok = imagegif($recurso);
            break;
        case 'image/webp':
            if (function_exists('imagewebp')) {
                $ok = imagewebp($recurso, null, $qualidade);
            }
            break;
    }

    $conteudo = ob_get_clean();
    if (!$ok || $conteudo === false || $conteudo === '') {
        return false;
    }

    return $conteudo;
}

function auto_rotacionar_jpeg($recurso, $arquivo_tmp) {
    if (!function_exists('exif_read_data') || !function_exists('imagerotate')) {
        return $recurso;
    }

    $exif = @exif_read_data($arquivo_tmp);
    $orientacao = intval($exif['Orientation'] ?? 1);

    if ($orientacao === 3) {
        return imagerotate($recurso, 180, 0);
    }
    if ($orientacao === 6) {
        return imagerotate($recurso, -90, 0);
    }
    if ($orientacao === 8) {
        return imagerotate($recurso, 90, 0);
    }

    return $recurso;
}

function processar_upload_imagem($arquivo_tmp, $nome_original, $config = []) {
    $cfg = array_merge([
        'max_bytes' => 5 * 1024 * 1024,
        'max_width' => 1920,
        'max_height' => 1080,
        'max_megapixels' => 20,
        'jpeg_quality' => 82,
        'png_compression' => 8,
        'webp_quality' => 80,
        'force_webp' => true,
        'tipos_permitidos' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
    ], $config);

    if (!is_file($arquivo_tmp)) {
        return ['ok' => false, 'erro' => 'Arquivo temporário inválido.'];
    }

    $bytes_originais = filesize($arquivo_tmp);
    if ($bytes_originais === false || $bytes_originais <= 0) {
        return ['ok' => false, 'erro' => 'Não foi possível ler o arquivo enviado.'];
    }

    if ($bytes_originais > $cfg['max_bytes']) {
        return ['ok' => false, 'erro' => 'Imagem excede o limite de tamanho permitido.'];
    }

    $mime = mime_content_type($arquivo_tmp);
    if (!in_array($mime, $cfg['tipos_permitidos'], true)) {
        return ['ok' => false, 'erro' => 'Formato não permitido.'];
    }

    $dimensoes = getimagesize($arquivo_tmp);
    if ($dimensoes === false) {
        return ['ok' => false, 'erro' => 'Arquivo não é uma imagem válida.'];
    }

    $largura_original = intval($dimensoes[0]);
    $altura_original = intval($dimensoes[1]);
    $megapixels = ($largura_original * $altura_original) / 1000000;
    if ($megapixels > $cfg['max_megapixels']) {
        return ['ok' => false, 'erro' => 'Imagem com resolução muito alta.'];
    }

    // Fallback para ambientes sem GD: valida e mantém upload sem otimização.
    if (!gd_disponivel()) {
        $conteudo_original = file_get_contents($arquivo_tmp);
        if ($conteudo_original === false) {
            return ['ok' => false, 'erro' => 'Falha ao ler o arquivo de imagem.'];
        }

        $extensao = pathinfo((string)$nome_original, PATHINFO_EXTENSION);
        if ($extensao === '') {
            $ext_map = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/gif' => 'gif',
                'image/webp' => 'webp',
            ];
            $extensao = $ext_map[$mime] ?? 'img';
        }

        $nome_limpo = normalizar_nome_arquivo($nome_original) . '.' . strtolower((string)$extensao);

        return [
            'ok' => true,
            'imagem' => [
                'data' => 'data:' . $mime . ';base64,' . base64_encode($conteudo_original),
                'nome' => $nome_limpo,
                'tamanho' => $bytes_originais,
                'tamanho_original' => $bytes_originais,
                'reducao_pct' => 0,
                'dimensoes' => $largura_original . 'x' . $altura_original,
                'tipo' => $mime,
            ],
        ];
    }

    $recurso = criar_recurso_imagem($arquivo_tmp, $mime);
    if (!$recurso) {
        return ['ok' => false, 'erro' => 'Processamento indisponível no servidor para esse formato (verifique GD no PHP).'];
    }

    if ($mime === 'image/jpeg') {
        $rotacionada = auto_rotacionar_jpeg($recurso, $arquivo_tmp);
        if ($rotacionada !== $recurso) {
            imagedestroy($recurso);
            $recurso = $rotacionada;
        }
    }

    $largura_atual = imagesx($recurso);
    $altura_atual = imagesy($recurso);
    $ratio = min(1, $cfg['max_width'] / $largura_atual, $cfg['max_height'] / $altura_atual);
    $nova_largura = max(1, (int)round($largura_atual * $ratio));
    $nova_altura = max(1, (int)round($altura_atual * $ratio));

    if ($ratio < 1) {
        $redimensionada = imagecreatetruecolor($nova_largura, $nova_altura);

        if (in_array($mime, ['image/png', 'image/webp'], true)) {
            imagealphablending($redimensionada, false);
            imagesavealpha($redimensionada, true);
            $transparente = imagecolorallocatealpha($redimensionada, 255, 255, 255, 127);
            imagefill($redimensionada, 0, 0, $transparente);
        }

        imagecopyresampled(
            $redimensionada,
            $recurso,
            0,
            0,
            0,
            0,
            $nova_largura,
            $nova_altura,
            $largura_atual,
            $altura_atual
        );

        imagedestroy($recurso);
        $recurso = $redimensionada;
    }

    $mime_saida = $mime;
    if ($cfg['force_webp'] && function_exists('imagewebp')) {
        $mime_saida = 'image/webp';
    }

    $conteudo = salvar_recurso_imagem_buffer(
        $recurso,
        $mime_saida,
        $mime_saida === 'image/webp' ? $cfg['webp_quality'] : $cfg['jpeg_quality'],
        $cfg['png_compression']
    );
    imagedestroy($recurso);

    if ($conteudo === false) {
        return ['ok' => false, 'erro' => 'Falha ao otimizar a imagem.'];
    }

    $extensao = $mime_saida === 'image/webp' ? 'webp' : pathinfo((string)$nome_original, PATHINFO_EXTENSION);
    $nome_limpo = normalizar_nome_arquivo($nome_original) . '.' . strtolower((string)$extensao);
    $bytes_finais = strlen($conteudo);
    $reducao = 0;
    if ($bytes_originais > 0) {
        $reducao = round((1 - ($bytes_finais / $bytes_originais)) * 100, 1);
    }

    return [
        'ok' => true,
        'imagem' => [
            'data' => 'data:' . $mime_saida . ';base64,' . base64_encode($conteudo),
            'nome' => $nome_limpo,
            'tamanho' => $bytes_finais,
            'tamanho_original' => $bytes_originais,
            'reducao_pct' => $reducao,
            'dimensoes' => $nova_largura . 'x' . $nova_altura,
            'tipo' => $mime_saida,
        ],
    ];
}

// Função para formatar data
function formatarData($data) {
    if (is_string($data)) {
        return date('d/m/Y H:i', strtotime($data));
    }
    return date('d/m/Y H:i');
}

// Status em português
function obterStatusPT($status) {
    $statuses = [
        'aberto' => 'Aberto',
        'em_andamento' => 'Em Andamento',
        'resolvido' => 'Resolvido',
        'fechado' => 'Fechado'
    ];
    return $statuses[$status] ?? $status;
}

// Prioridade em português
function obterPrioridadePT($prioridade) {
    $prioridades = [
        'baixa' => 'Baixa',
        'media' => 'Média',
        'alta' => 'Alta',
        'critica' => 'Crítica'
    ];
    return $prioridades[$prioridade] ?? $prioridade;
}

// Fun��es de armazenamento de chamados em arquivo JSON
function carregar_chamados() {
    return carregar_json(DATA_CHAMADOS, []);
}

function salvar_chamados($chamados) {
    salvar_json(DATA_CHAMADOS, $chamados);
}

// Excluir usu�rio pelo ID (admins)
function excluir_usuario($usuario_id) {
    $usuarios = carregar_usuarios();
    $excluido = false;

    foreach ($usuarios as $indice => $usuario) {
        if ($usuario['id'] == $usuario_id) {
            unset($usuarios[$indice]);
            $excluido = true;
            break;
        }
    }

    if ($excluido) {
        salvar_usuarios(array_values($usuarios));
    }

    return $excluido;
}

// Excluir todos os chamados de um usu�rio
function excluir_chamados_por_usuario($usuario_id) {
    $chamados = carregar_chamados();
    $originais = count($chamados);

    $chamados = array_filter($chamados, function ($chamado) use ($usuario_id) {
        return !isset($chamado['usuario_id']) || $chamado['usuario_id'] != $usuario_id;
    });

    $removidos = $originais - count($chamados);
    if ($removidos > 0) {
        salvar_chamados(array_values($chamados));
    }

    return $removidos;
}

// Excluir chamado pelo ID
function excluir_chamado($chamado_id) {
    $chamados = carregar_chamados();
    $excluido = false;

    foreach ($chamados as $indice => $chamado) {
        if ($chamado['id'] == $chamado_id) {
            unset($chamados[$indice]);
            $excluido = true;
            break;
        }
    }

    if ($excluido) {
        salvar_chamados(array_values($chamados));
    }

    return $excluido;
}

// Fun��o para criar chamado
function criar_chamado($titulo, $descricao, $prioridade = 'media', $meta = []) {
    $chamados = carregar_chamados();

    $proximo_id = 1;
    foreach ($chamados as $c) {
        if (isset($c['id']) && $c['id'] >= $proximo_id) {
            $proximo_id = $c['id'] + 1;
        }
    }

    $localizacao_gps = null;
    if (isset($meta['localizacao_gps']) && is_array($meta['localizacao_gps'])) {
        $lat = isset($meta['localizacao_gps']['latitude']) ? (float)$meta['localizacao_gps']['latitude'] : null;
        $lon = isset($meta['localizacao_gps']['longitude']) ? (float)$meta['localizacao_gps']['longitude'] : null;
        $acc = isset($meta['localizacao_gps']['precisao_metros']) ? (float)$meta['localizacao_gps']['precisao_metros'] : null;
        $capturado = isset($meta['localizacao_gps']['capturado_em']) ? trim((string)$meta['localizacao_gps']['capturado_em']) : null;

        if ($lat !== null && $lon !== null && $lat >= -90 && $lat <= 90 && $lon >= -180 && $lon <= 180) {
            $localizacao_gps = [
                'latitude' => round($lat, 6),
                'longitude' => round($lon, 6),
                'precisao_metros' => ($acc !== null && $acc >= 0) ? round($acc, 2) : null,
                'capturado_em' => $capturado !== '' ? $capturado : null,
            ];
        }
    }

    $usuario_id = array_key_exists('usuario_id', $meta)
        ? (($meta['usuario_id'] === null || $meta['usuario_id'] === '') ? null : intval($meta['usuario_id']))
        : ($_SESSION['usuario_id'] ?? null);

    $solicitante_publico = null;
    if (isset($meta['solicitante_publico']) && is_array($meta['solicitante_publico'])) {
        $solicitante_publico = [
            'nome' => sanitizar(trim((string)($meta['solicitante_publico']['nome'] ?? ''))),
            'telefone' => sanitizar(trim((string)($meta['solicitante_publico']['telefone'] ?? ''))),
            'endereco' => sanitizar(trim((string)($meta['solicitante_publico']['endereco'] ?? ''))),
            'rua' => sanitizar(trim((string)($meta['solicitante_publico']['rua'] ?? ''))),
            'numero' => sanitizar(trim((string)($meta['solicitante_publico']['numero'] ?? ''))),
            'complemento' => sanitizar(trim((string)($meta['solicitante_publico']['complemento'] ?? ''))),
        ];
    }

    $chamado = [
        'id' => $proximo_id,
        'titulo' => $titulo,
        'descricao' => $descricao,
        'usuario_id' => $usuario_id,
        'priority' => $prioridade,
        'status' => 'aberto',
        'data_criacao' => date('Y-m-d H:i:s'),
        'data_atualizacao' => date('Y-m-d H:i:s'),
        'comentarios' => [],
        'categoria' => $meta['categoria'] ?? null,
        'setor_solicitante' => $meta['setor_solicitante'] ?? null,
        'equipamento_id' => isset($meta['equipamento_id']) ? intval($meta['equipamento_id']) : null,
        'equipamento_nome' => $meta['equipamento_nome'] ?? null,
        'equipamento_setor' => $meta['equipamento_setor'] ?? null,
        'equipamento_local' => $meta['equipamento_local'] ?? null,
        'localizacao_gps' => $localizacao_gps,
        'imagens' => $meta['imagens'] ?? [],
        'origem' => $meta['origem'] ?? 'interna',
        'solicitante_publico' => $solicitante_publico,
    ];

    $chamados[] = $chamado;
    salvar_chamados($chamados);
    return $chamado;
}

function obter_chamado_por_id($chamado_id) {
    $chamado_id = intval($chamado_id);
    $chamados = carregar_chamados();

    foreach ($chamados as $chamado) {
        if (intval($chamado['id'] ?? 0) === $chamado_id) {
            return $chamado;
        }
    }

    return null;
}

// Fun��o para obter chamados do usu�rio (ou todos para admin)
function obter_chamados() {
    $chamados = carregar_chamados();

    if (!eh_admin()) {
        $chamados = array_filter($chamados, function($c) {
            return isset($c['usuario_id']) && $c['usuario_id'] === $_SESSION['usuario_id'];
        });
    }

    // Ordenar por data de cria��o (mais recentes primeiro)
    usort($chamados, function($a, $b) {
        return strtotime($b['data_criacao']) - strtotime($a['data_criacao']);
    });
    
    return $chamados;
}

// Fun��o para obter chamado por ID (para criador, admin ou prestador notificado/atribu�do)
function obter_chamado($chamado_id) {
    $chamado = obter_chamado_por_id($chamado_id);
    if (!$chamado) {
        return null;
    }

    // Admin pode ver qualquer chamado
    if (eh_admin()) {
        return $chamado;
    }

    // Usu�rio criador do chamado
    if (isset($_SESSION['usuario_id']) && isset($chamado['usuario_id']) && $chamado['usuario_id'] === $_SESSION['usuario_id']) {
        return $chamado;
    }

    // Prestador atribu�do ao chamado
    if (eh_prestador() && isset($chamado['prestador_id']) && $chamado['prestador_id'] === $_SESSION['usuario_id']) {
        return $chamado;
    }

    // Prestador notificado (pode visualizar antes de aceitar)
    if (eh_prestador() && isset($_SESSION['usuario_id'])) {
        $notificacoes = obter_notificacoes_prestador($_SESSION['usuario_id']);
        foreach ($notificacoes as $notif) {
            if (($notif['chamado_id'] ?? null) == $chamado_id) {
                return $chamado;
            }
        }
    }

    return null;
}

function notificar_prestadores_por_categoria($chamado) {
    $categoria = $chamado['categoria'] ?? 'Outro';
    $prioridade_chamado = mb_strtolower((string)($chamado['priority'] ?? 'media'));
    $origem_chamado = (string)($chamado['origem'] ?? 'interna');
    $prestadores = obter_prestadores();
    $categorias_destino = categorias_equivalentes_para_notificacao($categoria);

    $resultado = [
        'prestadores_notificados' => 0,
        'emails_enviados' => 0,
        'notificacoes_whatsapp_enviadas' => 0,
        'notificacoes_sms_enviadas' => 0,
        'detalhes' => [],
    ];

    foreach ($prestadores as $prestador) {
        $especialidade_prestador = (string)($prestador['especialidade'] ?? 'Outro');
        if (!in_array(normalizar_categoria_notificacao($especialidade_prestador), $categorias_destino, true)
            && normalizar_categoria_notificacao($categoria) !== 'outro'
        ) {
            continue;
        }

        $enviar_whatsapp = false;
        $enviar_sms = false;
        $enviar_email = false;
        $usar_fallback_sms = false;

        if ($origem_chamado === 'publico_iluminacao') {
            $enviar_whatsapp = true;
            $enviar_email = true;
            $usar_fallback_sms = true;
        } elseif ($prioridade_chamado === 'critica') {
            $enviar_whatsapp = true;
            $enviar_sms = true;
            $enviar_email = true;
        } elseif ($prioridade_chamado === 'alta') {
            $enviar_whatsapp = true;
            $usar_fallback_sms = true;
            $enviar_email = true;
        } else {
            $enviar_whatsapp = true;
            $enviar_email = true;
        }

        if (function_exists('notificar_prestador_completo')) {
            $resultado_notificacao = notificar_prestador_completo(
                $prestador['id'],
                $chamado['id'],
                $enviar_sms,
                $enviar_whatsapp,
                $usar_fallback_sms
            );

            $resultado['detalhes'][] = [
                'prestador_id' => intval($prestador['id'] ?? 0),
                'prestador_nome' => (string)($prestador['nome'] ?? 'Prestador'),
                'especialidade' => $especialidade_prestador,
                'canais_previstos' => [
                    'dashboard' => true,
                    'whatsapp' => $enviar_whatsapp,
                    'sms' => $enviar_sms || $usar_fallback_sms,
                    'email' => $enviar_email,
                ],
                'resultado' => [
                    'dashboard' => !empty($resultado_notificacao['dashboard']),
                    'whatsapp' => !empty($resultado_notificacao['whatsapp_enviado']),
                    'sms' => !empty($resultado_notificacao['sms_enviado']),
                    'erro' => (string)($resultado_notificacao['erro'] ?? ''),
                ],
            ];

            if (!empty($resultado_notificacao['whatsapp_enviado'])) {
                $resultado['notificacoes_whatsapp_enviadas']++;
            }
            if (!empty($resultado_notificacao['sms_enviado'])) {
                $resultado['notificacoes_sms_enviadas']++;
            }
        } elseif (function_exists('notificar_prestador')) {
            notificar_prestador($prestador['id'], $chamado['id']);
            $resultado['detalhes'][] = [
                'prestador_id' => intval($prestador['id'] ?? 0),
                'prestador_nome' => (string)($prestador['nome'] ?? 'Prestador'),
                'especialidade' => $especialidade_prestador,
                'canais_previstos' => [
                    'dashboard' => true,
                    'whatsapp' => false,
                    'sms' => false,
                    'email' => $enviar_email,
                ],
                'resultado' => [
                    'dashboard' => true,
                    'whatsapp' => false,
                    'sms' => false,
                    'erro' => '',
                ],
            ];
        }

        if ($enviar_email && function_exists('notificar_por_email')) {
            notificar_por_email($prestador, $chamado['id']);
            $resultado['emails_enviados']++;
        }

        $resultado['prestadores_notificados']++;
    }

    // Notificar administrador via WhatsApp (sempre, independente dos prestadores)
    if (function_exists('notificar_admin_whatsapp')) {
        $admin_resultado = notificar_admin_whatsapp($chamado, $resultado['prestadores_notificados']);
        $resultado['admin_whatsapp'] = !empty($admin_resultado['ok']);
        if (!empty($admin_resultado['ok'])) {
            $resultado['notificacoes_whatsapp_enviadas']++;
        }
    }

    registrar_log_notificacao_chamado($chamado, $resultado, $categorias_destino);

    return $resultado;
}

function normalizar_categoria_notificacao($texto) {
    $texto = mb_strtolower(trim((string)$texto), 'UTF-8');

    $mapa = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a',
        'é' => 'e', 'ê' => 'e',
        'í' => 'i',
        'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u',
        'ç' => 'c',
    ];

    $texto = strtr($texto, $mapa);
    $texto = preg_replace('/\s+/', ' ', $texto);

    return $texto;
}

function categorias_equivalentes_para_notificacao($categoria) {
    $categoria_normalizada = normalizar_categoria_notificacao($categoria);
    $equivalentes = [$categoria_normalizada];

    // Fallback automático: chamados de Iluminação Pública também alcançam equipe elétrica.
    if ($categoria_normalizada === 'iluminacao publica') {
        $equivalentes[] = 'manutencao eletrica';
    }

    return array_values(array_unique($equivalentes));
}

function registrar_log_notificacao_chamado($chamado, $resultado, $categorias_destino) {
    $log_dir = __DIR__ . '/../logs';
    if (!is_dir($log_dir)) {
        @mkdir($log_dir, 0777, true);
    }

    $log_file = $log_dir . '/notificacoes_chamados.log';
    $registro = [
        'momento' => date('Y-m-d H:i:s'),
        'chamado' => [
            'id' => intval($chamado['id'] ?? 0),
            'titulo' => (string)($chamado['titulo'] ?? ''),
            'categoria' => (string)($chamado['categoria'] ?? 'Outro'),
            'origem' => (string)($chamado['origem'] ?? 'interna'),
            'prioridade' => (string)($chamado['priority'] ?? 'media'),
        ],
        'categorias_destino' => $categorias_destino,
        'resumo' => [
            'prestadores_notificados' => intval($resultado['prestadores_notificados'] ?? 0),
            'emails_enviados' => intval($resultado['emails_enviados'] ?? 0),
            'whatsapp_enviados' => intval($resultado['notificacoes_whatsapp_enviadas'] ?? 0),
            'sms_enviados' => intval($resultado['notificacoes_sms_enviadas'] ?? 0),
        ],
        'detalhes' => $resultado['detalhes'] ?? [],
    ];

    $linha = json_encode($registro, JSON_UNESCAPED_UNICODE) . PHP_EOL;
    @file_put_contents($log_file, $linha, FILE_APPEND | LOCK_EX);
}

function obter_logs_notificacao_chamados($limite = 20) {
    $limite = max(1, intval($limite));
    $log_file = __DIR__ . '/../logs/notificacoes_chamados.log';
    if (!file_exists($log_file)) {
        return [];
    }

    $linhas = @file($log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($linhas)) {
        return [];
    }

    $linhas = array_slice($linhas, -$limite);
    $registros = [];
    foreach ($linhas as $linha) {
        $item = json_decode($linha, true);
        if (is_array($item)) {
            $registros[] = $item;
        }
    }

    return array_reverse($registros);
}

// Fun��o para atualizar status do chamado
function atualizar_status_chamado($chamado_id, $novo_status) {
    $chamados = carregar_chamados();
    $alterado = false;

    foreach ($chamados as &$chamado) {
        if ($chamado['id'] == $chamado_id) {
            // Apenas o criador ou admin podem alterar o status
            if (eh_admin() || (isset($chamado['usuario_id']) && $chamado['usuario_id'] === $_SESSION['usuario_id'])) {
                $chamado['status'] = $novo_status;
                $chamado['data_atualizacao'] = date('Y-m-d H:i:s');
                $alterado = true;
            }
            break;
        }
    }

    if ($alterado) {
        salvar_chamados($chamados);
    }

    return $alterado;
}

// Fun��o para adicionar coment�rio
function adicionar_comentario($chamado_id, $texto) {
    $chamado = obter_chamado($chamado_id);
    if (!$chamado) {
        return false;
    }

    $chamados = carregar_chamados();
    $alterado = false;

    foreach ($chamados as &$c) {
        if ($c['id'] == $chamado_id) {
            $comentario = [
                'id' => count($c['comentarios']) + 1,
                'usuario_id' => $_SESSION['usuario_id'],
                'usuario_nome' => $_SESSION['usuario_nome'],
                'texto' => $texto,
                'data_criacao' => date('Y-m-d H:i:s')
            ];

            $c['comentarios'][] = $comentario;
            $c['data_atualizacao'] = date('Y-m-d H:i:s');
            $alterado = true;
            break;
        }
    }

    if ($alterado) {
        salvar_chamados($chamados);
    }

    return $alterado;
}

// Fun��o para obter coment�rios do chamado
function obter_comentarios($chamado_id) {
    $chamado = obter_chamado($chamado_id);
    if (!$chamado) {
        return [];
    }

    return $chamado['comentarios'] ?? [];
}

// ========== FUN��ES DE PRESTADORES ==========

// Carregar prestadores
function obter_prestadores() {
    return carregar_prestadores();
}

// Verificar se � prestador
function eh_prestador() {
    return isset($_SESSION['usuario_tipo']) && $_SESSION['usuario_tipo'] === 'prestador';
}

// Obter prestador por ID
function obter_prestador($prestador_id) {
    $prestadores = obter_prestadores();
    foreach ($prestadores as $prestador) {
        if ((int)$prestador['id'] === (int)$prestador_id) {
            return $prestador;
        }
    }
    return null;
}

// Fun��es de notifica��es de prestadores
function carregar_notificacoes_prestadores() {
    return carregar_json(DATA_NOTIFICACOES, []);
}

function salvar_notificacoes_prestadores($notificacoes) {
    salvar_json(DATA_NOTIFICACOES, $notificacoes);
}

function status_notificacao_pendente_aceitacao() {
    return 'pendente_aceitação';
}

function status_notificacao_pendente_aceitacao_legados() {
    return [
        'pendente_aceitação',
        'pendente_aceitacao',
        'pendente_aceita��o',
    ];
}

// Criar notificação para prestador
function notificar_prestador($prestador_id, $chamado_id) {
    $notificacoes = carregar_notificacoes_prestadores();

    $proximo_id = 1;
    foreach ($notificacoes as $n) {
        if (isset($n['id']) && $n['id'] >= $proximo_id) {
            $proximo_id = $n['id'] + 1;
        }
    }

    $notificacao = [
        'id' => $proximo_id,
        'prestador_id' => $prestador_id,
        'chamado_id' => $chamado_id,
        'status' => status_notificacao_pendente_aceitacao(),
        'data_criacao' => date('Y-m-d H:i:s')
    ];

    $notificacoes[] = $notificacao;
    salvar_notificacoes_prestadores($notificacoes);

    return $notificacao;
}

// Obter notificações do prestador
function obter_notificacoes_prestador($prestador_id) {
    $notificacoes = carregar_notificacoes_prestadores();
    $status_validos = status_notificacao_pendente_aceitacao_legados();
    $prestador_id = intval($prestador_id);

    return array_values(array_filter($notificacoes, function($notif) use ($prestador_id, $status_validos) {
        return intval($notif['prestador_id'] ?? 0) === $prestador_id && in_array($notif['status'] ?? '', $status_validos, true);
    }));
}

// Contar notificações pendentes
function contar_notificacoes_pendentes($prestador_id) {
    return count(obter_notificacoes_prestador($prestador_id));
}

// Aceitar chamado (prestador)
function aceitar_chamado_prestador($notificacao_id, $prestador_id) {
    $notificacoes = carregar_notificacoes_prestadores();
    $alterado = false;
    $notificacao_id = intval($notificacao_id);
    $prestador_id = intval($prestador_id);

    foreach ($notificacoes as &$notif) {
        if (intval($notif['id'] ?? 0) === $notificacao_id && intval($notif['prestador_id'] ?? 0) === $prestador_id) {
            $notif['status'] = 'aceito';
            $notif['data_aceitacao'] = date('Y-m-d H:i:s');
            $alterado = true;
            break;
        }
    }

    if ($alterado) {
        salvar_notificacoes_prestadores($notificacoes);

        // Atualizar chamado para atribuir prestador
        $chamados = carregar_chamados();
        foreach ($chamados as &$chamado) {
            if (intval($chamado['id'] ?? 0) === intval($notif['chamado_id'] ?? 0)) {
                if (!isset($chamado['prestador_id'])) {
                    $chamado['prestador_id'] = $prestador_id;
                    $chamado['prestador_nome'] = obter_prestador($prestador_id)['nome'] ?? null;
                    $chamado['status'] = 'em_andamento';
                    $chamado['data_atualizacao'] = date('Y-m-d H:i:s');
                }
                break;
            }
        }

        salvar_chamados($chamados);
    }

    return $alterado;
}

// Recusar chamado (prestador)
function recusar_chamado_prestador($notificacao_id, $prestador_id) {
    $notificacoes = carregar_notificacoes_prestadores();
    $alterado = false;
    $notificacao_id = intval($notificacao_id);
    $prestador_id = intval($prestador_id);

    foreach ($notificacoes as &$notif) {
        if (intval($notif['id'] ?? 0) === $notificacao_id && intval($notif['prestador_id'] ?? 0) === $prestador_id) {
            $notif['status'] = 'recusado';
            $alterado = true;
            break;
        }
    }

    if ($alterado) {
        salvar_notificacoes_prestadores($notificacoes);
    }

    return $alterado;
}

// Obter chamados aceitos pelo prestador
function obter_chamados_prestador($prestador_id) {
    $chamados = carregar_chamados();
    $prestador_id = intval($prestador_id);

    return array_values(array_filter($chamados, function($chamado) use ($prestador_id) {
        return isset($chamado['prestador_id']) && intval($chamado['prestador_id']) === $prestador_id;
    }));
}

// Adicionar fotos antes/depois
function adicionar_fotos_antes_depois($chamado_id, $foto_antes, $foto_depois) {
    $chamados = carregar_chamados();
    $alterado = false;

    foreach ($chamados as &$chamado) {
        if ($chamado['id'] == $chamado_id && isset($chamado['prestador_id'])) {
            $chamado['fotos_antes_depois'] = [
                'antes' => $foto_antes,
                'depois' => $foto_depois,
                'data' => date('Y-m-d H:i:s')
            ];
            $chamado['data_atualizacao'] = date('Y-m-d H:i:s');
            $alterado = true;
            break;
        }
    }

    if ($alterado) {
        salvar_chamados($chamados);
    }

    return $alterado;
}

// Obter fotos antes/depois
function obter_fotos_antes_depois($chamado_id) {
    $chamado = obter_chamado($chamado_id);
    if (!$chamado) {
        return null;
    }

    return $chamado['fotos_antes_depois'] ?? null;
}

// Finalizar chamado (marcar como resolvido)
function finalizar_chamado_prestador($chamado_id, $prestador_id) {
    $chamados = carregar_chamados();
    $alterado = false;
    $chamado_id = intval($chamado_id);
    $prestador_id = intval($prestador_id);

    foreach ($chamados as &$chamado) {
        if (intval($chamado['id'] ?? 0) === $chamado_id && isset($chamado['prestador_id']) && intval($chamado['prestador_id']) === $prestador_id) {
            $chamado['status'] = 'resolvido';
            $chamado['data_conclusao'] = date('Y-m-d H:i:s');
            $chamado['data_atualizacao'] = date('Y-m-d H:i:s');
            $alterado = true;
            break;
        }
    }

    if ($alterado) {
        salvar_chamados($chamados);
    }

    return $alterado;
}

?>
