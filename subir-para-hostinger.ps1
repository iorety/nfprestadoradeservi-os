# ============================================================
#  subir-para-hostinger.ps1 — Envia o projeto para a Hostinger
#  Domínio: www.servicosnf.com.br
#
#  Execute no PowerShell do Windows:
#     cd C:\xampp\htdocs\sistema_chamados
#     .\subir-para-hostinger.ps1
#
#  ANTES DE RODAR:
#  1. Instale o WinSCP (se não tiver):
#     winget install WinSCP.WinSCP
#  2. Configure as variáveis abaixo com os dados da Hostinger
# ============================================================

# ─── CONFIGURAÇÕES (pegue no hPanel > Hosting > Contas FTP) ───
$FTP_HOST   = "ftp.servicosnf.com.br"      # ou o IP do servidor Hostinger
$FTP_USER   = Read-Host "Usuario FTP/SFTP da Hostinger"
$FTP_PASS   = Read-Host "Senha FTP/SFTP" -AsSecureString
$FTP_PASS_PLAIN = [Runtime.InteropServices.Marshal]::PtrToStringAuto(
    [Runtime.InteropServices.Marshal]::SecureStringToBSTR($FTP_PASS)
)
$REMOTE_DIR = "/public_html"               # Hostinger usa public_html como raiz
$LOCAL_DIR  = "C:\xampp\htdocs\sistema_chamados"

# Arquivos a NÃO enviar
$EXCLUIR = @(
    "*.md", "*.txt", "*.bat", "*.ps1", "*.sh",
    "referencia-visual.html",
    "teste_notificacoes_whatsapp.php",
    "empacotar_producao.ps1",
    ".htaccess.producao-exemplo",
    ".htaccess"
)

Write-Host ""
Write-Host "============================================================" -ForegroundColor Cyan
Write-Host "  DEPLOY — Sistema de Chamados -> Hostinger" -ForegroundColor Cyan
Write-Host "  Dominio: www.servicosnf.com.br" -ForegroundColor Cyan
Write-Host "============================================================" -ForegroundColor Cyan

# ─── METODO 1: Via WinSCP (recomendado) ───
$winscpPath = Get-Command WinSCP.com -ErrorAction SilentlyContinue
if (-not $winscpPath) {
    $winscpPath = @(
        "${env:ProgramFiles}\WinSCP\WinSCP.com",
        "${env:ProgramFiles(x86)}\WinSCP\WinSCP.com",
        "${env:LOCALAPPDATA}\Programs\WinSCP\WinSCP.com"
    ) | Where-Object { Test-Path $_ } | Select-Object -First 1
}

if ($winscpPath) {
    Write-Host ""
    Write-Host "Usando WinSCP para upload SFTP..." -ForegroundColor Yellow

    # Criar pasta temporaria limpa para upload
    $tempDir = "$env:TEMP\sistema_chamados_deploy"
    if (Test-Path $tempDir) { Remove-Item $tempDir -Recurse -Force }
    New-Item -ItemType Directory -Path $tempDir | Out-Null

    # Copiar arquivos (excluindo desnecessarios)
    Write-Host "Preparando arquivos..." -ForegroundColor Yellow
    $itens = Get-ChildItem -Path $LOCAL_DIR -Exclude $EXCLUIR
    foreach ($item in $itens) {
        if ($item.PSIsContainer) {
            Copy-Item $item.FullName -Destination "$tempDir\$($item.Name)" -Recurse
        } else {
            Copy-Item $item.FullName -Destination "$tempDir\$($item.Name)"
        }
    }

    # Renomear .htaccess.producao para .htaccess
    $htaccessProd = "$tempDir\.htaccess.producao"
    if (Test-Path $htaccessProd) {
        Rename-Item $htaccessProd ".htaccess"
        Write-Host "  .htaccess.producao -> .htaccess" -ForegroundColor Gray
    }

    # Limpar chamados de teste
    $chamadosFile = "$tempDir\data\chamados.json"
    if (Test-Path $chamadosFile) {
        "[]" | Set-Content $chamadosFile -Encoding UTF8
    }

    # Limpar logs
    Get-ChildItem "$tempDir\logs\*.log" -ErrorAction SilentlyContinue | Remove-Item -Force

    # Contar arquivos
    $totalFiles = (Get-ChildItem -Path $tempDir -Recurse -File).Count
    Write-Host "Enviando $totalFiles arquivos via SFTP..." -ForegroundColor Yellow

    # Criar script WinSCP
    $scriptFile = "$env:TEMP\winscp_upload.txt"
    @"
open sftp://${FTP_USER}:${FTP_PASS_PLAIN}@${FTP_HOST} -hostkey=*
option batch abort
option confirm off
synchronize remote "${tempDir}" "${REMOTE_DIR}"
chmod 755 ${REMOTE_DIR}/data
chmod 755 ${REMOTE_DIR}/logs
chmod 644 ${REMOTE_DIR}/data/*.json
exit
"@ | Set-Content $scriptFile -Encoding UTF8

    # Executar upload
    & $winscpPath /script=$scriptFile /log="$env:TEMP\winscp_log.txt"
    $exitCode = $LASTEXITCODE

    # Limpar arquivos temporarios (seguranca - contem senha)
    Remove-Item $scriptFile -Force -ErrorAction SilentlyContinue
    Remove-Item $tempDir -Recurse -Force -ErrorAction SilentlyContinue

    if ($exitCode -eq 0) {
        Write-Host ""
        Write-Host "============================================================" -ForegroundColor Green
        Write-Host "  UPLOAD CONCLUIDO COM SUCESSO!" -ForegroundColor Green
        Write-Host "============================================================" -ForegroundColor Green
    } else {
        Write-Host ""
        Write-Host "  ERRO no upload (codigo: $exitCode)" -ForegroundColor Red
        Write-Host "  Verifique o log em: $env:TEMP\winscp_log.txt" -ForegroundColor Yellow
        Write-Host ""
        Write-Host "  Tente o METODO MANUAL (veja abaixo)" -ForegroundColor Yellow
    }

} else {
    # ─── METODO 2: Gerar ZIP para upload manual ───
    Write-Host ""
    Write-Host "WinSCP nao encontrado. Gerando ZIP para upload manual..." -ForegroundColor Yellow

    $tempDir = "$env:TEMP\sistema_chamados_deploy"
    if (Test-Path $tempDir) { Remove-Item $tempDir -Recurse -Force }
    New-Item -ItemType Directory -Path $tempDir | Out-Null

    # Copiar arquivos
    $itens = Get-ChildItem -Path $LOCAL_DIR -Exclude $EXCLUIR
    foreach ($item in $itens) {
        if ($item.PSIsContainer) {
            Copy-Item $item.FullName -Destination "$tempDir\$($item.Name)" -Recurse
        } else {
            Copy-Item $item.FullName -Destination "$tempDir\$($item.Name)"
        }
    }

    # Renomear .htaccess
    $htaccessProd = "$tempDir\.htaccess.producao"
    if (Test-Path $htaccessProd) {
        Rename-Item $htaccessProd ".htaccess"
    }

    # Limpar dados de teste
    $chamadosFile = "$tempDir\data\chamados.json"
    if (Test-Path $chamadosFile) { "[]" | Set-Content $chamadosFile -Encoding UTF8 }
    Get-ChildItem "$tempDir\logs\*.log" -ErrorAction SilentlyContinue | Remove-Item -Force

    # Gerar ZIP
    $zipPath = "C:\xampp\htdocs\sistema_chamados_hostinger.zip"
    if (Test-Path $zipPath) { Remove-Item $zipPath -Force }
    Compress-Archive -Path "$tempDir\*" -DestinationPath $zipPath -Force
    Remove-Item $tempDir -Recurse -Force

    $totalFiles = (Get-ChildItem -Path $zipPath).Length / 1KB
    Write-Host ""
    Write-Host "============================================================" -ForegroundColor Green
    Write-Host "  ZIP GERADO: $zipPath" -ForegroundColor Green
    Write-Host "  Tamanho: $([math]::Round($totalFiles, 1)) KB" -ForegroundColor Green
    Write-Host "============================================================" -ForegroundColor Green
}

# Limpar senha da memoria
$FTP_PASS_PLAIN = $null
[GC]::Collect()

Write-Host ""
Write-Host "  PROXIMOS PASSOS:" -ForegroundColor Yellow
Write-Host "  1. Acesse hPanel > Hosting > Gerenciador de Arquivos" -ForegroundColor White
Write-Host "  2. Verifique se os arquivos estao em public_html/" -ForegroundColor White
Write-Host "  3. Ative SSL em: hPanel > SSL" -ForegroundColor White
Write-Host "  4. Acesse https://www.servicosnf.com.br" -ForegroundColor White
Write-Host ""
