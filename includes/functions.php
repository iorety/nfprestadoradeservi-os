<?php
session_start();

// Verificar se usuário está logado
function verificarLogin() {
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: login_local.php");
        exit();
    }
}

// Hash de senha
function hashSenha($senha) {
    return password_hash($senha, PASSWORD_DEFAULT);
}

// Verificar senha
function verificarSenha($senha, $hash) {
    return password_verify($senha, $hash);
}

// Logout
function fazerLogout() {
    session_destroy();
    header("Location: login_local.php");
    exit();
}

// Sanitizar entrada
function sanitizar($input) {
    return htmlspecialchars((string)$input, ENT_QUOTES, 'UTF-8');
}

// Formatar data
function formatarData($data) {
    return date('d/m/Y H:i', strtotime($data));
}

// Obter nome do usuário
function obterNomeUsuario($usuario_id) {
    global $conn;

    $usuario_id = intval($usuario_id);
    if ($usuario_id <= 0) {
        return "Desconhecido";
    }

    $stmt = $conn->prepare("SELECT nome FROM usuarios WHERE id = ?");
    if (!$stmt) {
        return "Desconhecido";
    }

    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $stmt->close();
        return $row['nome'];
    }

    $stmt->close();
    return "Desconhecido";
}

// Obter status em português
function obterStatusPT($status) {
    $statuses = array(
        'aberto' => 'Aberto',
        'em_andamento' => 'Em Andamento',
        'resolvido' => 'Resolvido',
        'fechado' => 'Fechado'
    );
    return isset($statuses[$status]) ? $statuses[$status] : $status;
}

// Obter prioridade em português
function obterPrioridadePT($prioridade) {
    $prioridades = array(
        'baixa' => 'Baixa',
        'media' => 'Média',
        'alta' => 'Alta',
        'critica' => 'Crítica'
    );
    return isset($prioridades[$prioridade]) ? $prioridades[$prioridade] : $prioridade;
}
?>
