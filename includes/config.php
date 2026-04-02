<?php
// Configura��o do banco de dados
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
define('DB_NAME', getenv('DB_NAME') ?: 'sistema_chamados');

// Conectar ao banco de dados
try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($conn->connect_error) {
        // Se n�o conseguir conectar e n�o for a p�gina de inicializa��o
        $arquivo_atual = basename($_SERVER['PHP_SELF']);
        
        if ($arquivo_atual !== 'iniciar.php' && $arquivo_atual !== 'diagnostico.php') {
            header("Location: iniciar.php");
            exit();
        }
        
        // Para as p�ginas de inicializa��o, deixar o erro aparecer
    }
    
    // Definir charset
    if (!$conn->connect_error) {
        $conn->set_charset("utf8");
    }
} catch (Exception $e) {
    // Se n�o conseguir conectar e n�o for a p�gina de inicializa��o
    $arquivo_atual = basename($_SERVER['PHP_SELF']);
    
    if ($arquivo_atual !== 'iniciar.php' && $arquivo_atual !== 'diagnostico.php') {
        header("Location: iniciar.php");
        exit();
    }
}
?>
