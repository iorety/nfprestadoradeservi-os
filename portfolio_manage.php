<?php
/**
 * portfolio_manage.php
 * Operações autenticadas de gerenciamento de arquivos do portfólio.
 * POST action=list   → lista arquivos da pasta
 * POST action=rename → renomeia arquivo
 * POST action=delete → exclui arquivo
 */
header('Content-Type: application/json; charset=utf-8');

$ALLOWED_FOLDERS = ['manutencao', 'eletrica', 'solar', 'climatizacao', 'outros'];
$ALLOWED_EXT     = ['jpg', 'jpeg', 'png', 'webp'];
$BASE_DIR        = __DIR__ . '/assets/portfolio/';
$BASE_URL        = 'assets/portfolio/';

define('UP_USER', 'nfserviços');
define('UP_PASS', '@Ricakaue120687');

function json_error(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}

function safe_filename(string $name): string {
    $name = preg_replace('/[^a-zA-Z0-9\-_\. ]/', '', $name);
    $name = trim(str_replace(' ', '_', $name));
    return $name ?: 'foto';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Método não permitido.');
}

$pass = $_POST['pass'] ?? '';
if ($pass !== UP_PASS) {
    json_error('Não autorizado.', 403);
}

$action = $_POST['action'] ?? '';
$folder = $_POST['folder'] ?? '';

if (!in_array($folder, $ALLOWED_FOLDERS, true)) {
    json_error('Pasta inválida.');
}

$dir = $BASE_DIR . $folder . '/';

// ─── LIST ────────────────────────────────────────────────────
if ($action === 'list') {
    $files = [];
    if (is_dir($dir)) {
        foreach (scandir($dir) as $f) {
            $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
            if (!in_array($ext, $ALLOWED_EXT, true)) continue;
            $path = $dir . $f;
            $mtime = filemtime($path);
            $files[] = [
                'name'    => $f,
                'src'     => $BASE_URL . $folder . '/' . $f,
                'size'    => round(filesize($path) / 1024),   // KB
                'date'    => date('d/m/Y H:i', $mtime),
                'mtime'   => $mtime,
            ];
        }
        sort($files);
    }
    echo json_encode(['ok' => true, 'files' => $files]);
    exit;
}

// ─── RENAME ──────────────────────────────────────────────────
if ($action === 'rename') {
    $old_name = basename($_POST['old_name'] ?? '');
    $new_name = safe_filename($_POST['new_name'] ?? '');

    if (!$old_name || !$new_name) json_error('Nome inválido.');

    $old_ext = strtolower(pathinfo($old_name, PATHINFO_EXTENSION));
    if (!in_array($old_ext, $ALLOWED_EXT, true)) json_error('Extensão não permitida.');

    // Garante que mantém a extensão original
    $new_base = pathinfo($new_name, PATHINFO_FILENAME) ?: $new_name;
    $new_file = $new_base . '.' . $old_ext;

    $old_path = $dir . $old_name;
    $new_path = $dir . $new_file;

    if (!file_exists($old_path)) json_error('Arquivo não encontrado.');
    if (file_exists($new_path) && $old_path !== $new_path) json_error('Já existe um arquivo com esse nome.');

    if (rename($old_path, $new_path)) {
        echo json_encode(['ok' => true, 'new_name' => $new_file, 'src' => $BASE_URL . $folder . '/' . $new_file]);
    } else {
        json_error('Falha ao renomear.');
    }
    exit;
}

// ─── DELETE ──────────────────────────────────────────────────
if ($action === 'delete') {
    $name = basename($_POST['name'] ?? '');
    $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));

    if (!$name || !in_array($ext, $ALLOWED_EXT, true)) json_error('Arquivo inválido.');

    $path = $dir . $name;
    if (!file_exists($path)) json_error('Arquivo não encontrado.');

    if (unlink($path)) {
        echo json_encode(['ok' => true]);
    } else {
        json_error('Falha ao excluir.');
    }
    exit;
}

json_error('Ação desconhecida.');
