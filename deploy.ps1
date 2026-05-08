# ============================================
# DEPLOY - Sistema de Chamados → Oracle Cloud
# ============================================
# Uso: .\deploy.ps1
# ============================================

$servidor = "129.121.49.95"
$usuario = "root"
$chave = "C:\Users\Ricardo Soares\.ssh\id_ed25519"
$portaSSH = 22022
$pastaLocal = "C:\xampp\htdocs\sistema_chamados"
$pastaRemota = "/var/www/html/sistema_chamados"

# Arquivos/pastas que NAO devem ser enviados
$excluir = @(".git", ".env", "deploy.ps1", "*.md", "*.ps1", "*.bat", "*.sh", "logs")

Write-Host ""
Write-Host "========================================" -ForegroundColor Cyan
Write-Host "  DEPLOY - Sistema de Chamados" -ForegroundColor Cyan
Write-Host "  Servidor: $servidor" -ForegroundColor Cyan
Write-Host "========================================" -ForegroundColor Cyan
Write-Host ""

# Montar lista de exclusoes para scp/rsync
$excluirArgs = ($excluir | ForEach-Object { "--exclude='$_'" }) -join " "

# Verificar conexao SSH
Write-Host "[1/4] Verificando conexao com o servidor..." -ForegroundColor Yellow
$teste = ssh -o ConnectTimeout=10 chamados "echo OK" 2>&1
if ($teste -ne "OK") {
    Write-Host "  ERRO: Nao foi possivel conectar ao servidor!" -ForegroundColor Red
    Write-Host "  $teste" -ForegroundColor Red
    exit 1
}
Write-Host "  Conectado!" -ForegroundColor Green

# Fazer backup remoto antes do deploy
Write-Host "[2/4] Criando backup no servidor..." -ForegroundColor Yellow
$dataBackup = Get-Date -Format "yyyyMMdd_HHmmss"
ssh chamados "cp -r ${pastaRemota} ${pastaRemota}_backup_${dataBackup}" 2>&1 | Out-Null
Write-Host "  Backup: ${pastaRemota}_backup_${dataBackup}" -ForegroundColor Green

# Sincronizar arquivos
Write-Host "[3/4] Enviando arquivos..." -ForegroundColor Yellow

# Criar pasta temporaria no servidor
ssh chamados "rm -rf /tmp/deploy_chamados && mkdir -p /tmp/deploy_chamados"

# Copiar todos os arquivos exceto os ignorados
$arquivos = Get-ChildItem -Path $pastaLocal -Recurse -File | Where-Object {
    $relativePath = $_.FullName.Replace("$pastaLocal\", "")
    $excluirItem = $false
    foreach ($pattern in $excluir) {
        if ($relativePath -like "${pattern}*" -or $relativePath -like "*\${pattern}*" -or $_.Name -like $pattern) {
            $excluirItem = $true
            break
        }
    }
    -not $excluirItem
}

$total = $arquivos.Count
$atual = 0
$enviados = 0

foreach ($arquivo in $arquivos) {
    $atual++
    $relativePath = $arquivo.FullName.Replace("$pastaLocal\", "").Replace("\", "/")
    $remoteDir = "/tmp/deploy_chamados/" + (Split-Path $relativePath -Parent).Replace("\", "/")
    
    # Criar diretorio remoto se necessario
    ssh chamados "mkdir -p '${remoteDir}'" 2>&1 | Out-Null
    
    # Copiar arquivo
    scp -P 22022 -q -i "C:\Users\Ricardo Soares\.ssh\id_ed25519" $arquivo.FullName "root@129.121.49.95:/tmp/deploy_chamados/${relativePath}" 2>&1 | Out-Null
    $enviados++
    
    # Progresso a cada 10 arquivos
    if ($atual % 10 -eq 0 -or $atual -eq $total) {
        $pct = [math]::Round(($atual / $total) * 100)
        Write-Host "  [$atual/$total] ${pct}% - $relativePath" -ForegroundColor Gray
    }
}

Write-Host "  $enviados arquivos enviados!" -ForegroundColor Green

# Aplicar no servidor
Write-Host "[4/4] Aplicando no servidor..." -ForegroundColor Yellow
ssh chamados "rsync -a --exclude='.env' --exclude='data/' --exclude='logs/' /tmp/deploy_chamados/ ${pastaRemota}/ && chown -R www-data:www-data ${pastaRemota} && find ${pastaRemota} -type d -exec chmod 755 {} \; && find ${pastaRemota} -type f -exec chmod 644 {} \; && chmod 775 ${pastaRemota}/data && chmod 775 ${pastaRemota}/logs && systemctl reload apache2 && rm -rf /tmp/deploy_chamados && echo DEPLOY_OK"

Write-Host ""
Write-Host "========================================" -ForegroundColor Green
Write-Host "  DEPLOY CONCLUIDO COM SUCESSO!" -ForegroundColor Green
Write-Host "  https://servicosnf.com.br" -ForegroundColor Green
Write-Host "========================================" -ForegroundColor Green
Write-Host ""
