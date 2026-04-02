# ============================================================
#  subir-para-vps.ps1 — Envia o projeto para o VPS HostGator via SCP
#  Domínio: www.servicosnf.com.br
#
#  Execute no PowerShell do Windows:
#     cd C:\xampp\htdocs\sistema_chamados
#     .\subir-para-vps.ps1
#
#  ANTES DE RODAR:
#  1. Configure as variáveis de ambiente:
#     $env:VPS_IP = "IP_DO_SEU_VPS_HOSTGATOR"
#     $env:VPS_USER = "root"
#  2. Tenha o OpenSSH instalado (Windows 10/11 já vem com ele)
# ============================================================

$VPS_IP     = $env:VPS_IP
$VPS_USER   = if ($env:VPS_USER) { $env:VPS_USER } else { "root" }
$VPS_PASTA  = "/var/www/html/sistema_chamados"
$LOCAL_DIR  = "C:\xampp\htdocs\sistema_chamados"

if ([string]::IsNullOrWhiteSpace($VPS_IP)) {
    Write-Host ""
    Write-Host "  ERRO: Defina a variavel VPS_IP antes de executar:" -ForegroundColor Red
    Write-Host '  $env:VPS_IP = "SEU_IP_DO_VPS"' -ForegroundColor Yellow
    Write-Host ""
    exit 1
}

# Arquivos/pastas a EXCLUIR do envio
$EXCLUDES   = @(
    "data/chamados.json",
    "data/notificacoes_prestadores.json",
    "data/notificacoes_celular_historico.json",
    "data/alertas_equipamentos.json",
    "data/backup_reset_*",
    "logs/*",
    "*.ps1",
    "*.md",
    "*.txt",
    "*.bat",
    "referencia-visual.html",
    "teste_notificacoes_whatsapp.php",
    "empacotar_producao.ps1",
    "sistema_chamados_backup_*"
)

Write-Host ""
Write-Host "============================================================" -ForegroundColor Cyan
Write-Host "  DEPLOY — Sistema de Chamados -> VPS HostGator" -ForegroundColor Cyan
Write-Host "  Dominio: www.servicosnf.com.br" -ForegroundColor Cyan
Write-Host "============================================================" -ForegroundColor Cyan
Write-Host ""
Write-Host "PASSO 1: Criar estrutura no servidor..." -ForegroundColor Yellow
ssh "${VPS_USER}@${VPS_IP}" "mkdir -p ${VPS_PASTA}/data ${VPS_PASTA}/logs"

Write-Host ""
Write-Host "PASSO 2: Enviar arquivos do projeto (pode demorar 1-2 min)..." -ForegroundColor Yellow

# Enviar os arquivos essenciais de configuração data/ (exceto dados de teste)
$pasta_data = Join-Path $LOCAL_DIR "data"
$arquivos_config = @("configuracoes.json", "equipamentos.json", "prestadores.json", "usuarios.json")
foreach ($arq in $arquivos_config) {
    $src = Join-Path $pasta_data $arq
    if (Test-Path $src) {
        Write-Host "  -> Enviando data/$arq"
        scp "$src" "${VPS_USER}@${VPS_IP}:${VPS_PASTA}/data/$arq"
    }
}

# Enviar o resto do projeto (excluindo pasta data/ e logs/)
Write-Host "  -> Enviando arquivos PHP, CSS, JS..."
$pastas = @("css", "js", "includes")
foreach ($pasta in $pastas) {
    $src = Join-Path $LOCAL_DIR $pasta
    if (Test-Path $src) {
        Write-Host "  -> Enviando $pasta/"
        scp -r "$src" "${VPS_USER}@${VPS_IP}:${VPS_PASTA}/"
    }
}

# Enviar arquivos PHP da raiz (excluindo teste)
$phpFiles = Get-ChildItem -Path $LOCAL_DIR -Filter "*.php" |
    Where-Object { $_.Name -ne "teste_notificacoes_whatsapp.php" }
foreach ($f in $phpFiles) {
    Write-Host "  -> Enviando $($f.Name)"
    scp "$($f.FullName)" "${VPS_USER}@${VPS_IP}:${VPS_PASTA}/$($f.Name)"
}

# Enviar .htaccess de produção como .htaccess
Write-Host "  -> Enviando .htaccess de producao"
scp "$LOCAL_DIR\.htaccess.producao" "${VPS_USER}@${VPS_IP}:${VPS_PASTA}/.htaccess"

# Enviar deploy-vps.sh
scp "$LOCAL_DIR\deploy-vps.sh" "${VPS_USER}@${VPS_IP}:/root/deploy-vps.sh"

Write-Host ""
Write-Host "PASSO 3: Ajustando permissoes no servidor..." -ForegroundColor Yellow
ssh "${VPS_USER}@${VPS_IP}" @"
chown -R www-data:www-data ${VPS_PASTA}
find ${VPS_PASTA} -type d -exec chmod 755 {} \;
find ${VPS_PASTA} -type f -exec chmod 644 {} \;
chmod -R 775 ${VPS_PASTA}/data
chmod -R 775 ${VPS_PASTA}/logs
echo 'Permissoes OK'
"@

Write-Host ""
Write-Host "============================================================" -ForegroundColor Green
Write-Host "  UPLOAD CONCLUIDO!" -ForegroundColor Green
Write-Host "============================================================" -ForegroundColor Green
Write-Host ""
Write-Host "  Agora execute no servidor via SSH:" -ForegroundColor Yellow
Write-Host "    ssh ${VPS_USER}@${VPS_IP}" -ForegroundColor White
Write-Host "    bash /root/deploy-vps.sh" -ForegroundColor White
Write-Host ""
Write-Host "  Depois acesse:" -ForegroundColor Yellow
Write-Host "    https://www.servicosnf.com.br" -ForegroundColor White
Write-Host ""
