#!/usr/bin/env bash
# ============================================================
#  deploy-vps.sh — Setup completo para VPS HostGator Ubuntu
#  Sistema de Chamados — Nova Fase
#  Domínio: www.servicosnf.com.br
#
#  Uso (execute NO SERVIDOR via SSH como root):
#    ssh root@IP_DO_VPS
#    bash deploy-vps.sh
# ============================================================
set -euo pipefail

# ─── CONFIGURACOES ──────────────────────────────────────────
DOMINIO="servicosnf.com.br"
DOMINIO_WWW="www.servicosnf.com.br"
EMAIL_SSL="admin@servicosnf.com.br"
PASTA_APP="/var/www/html/sistema_chamados"
USUARIO_WWW="www-data"
# ────────────────────────────────────────────────────────────

COLOR_GREEN='\033[0;32m'
COLOR_YELLOW='\033[1;33m'
COLOR_RED='\033[0;31m'
NC='\033[0m'
ok()   { echo -e "${COLOR_GREEN}[OK]${NC} $1"; }
info() { echo -e "${COLOR_YELLOW}[->]${NC} $1"; }
err()  { echo -e "${COLOR_RED}[ERRO]${NC} $1"; exit 1; }

[[ $EUID -ne 0 ]] && err "Execute com sudo: sudo ./deploy-vps.sh"

# ─── 1. Sistema up-to-date ──────────────────────────────────
info "Atualizando sistema..."
apt-get update -q
apt-get upgrade -y -q
ok "Sistema atualizado"

# ─── 2. Apache + PHP + extensões ────────────────────────────
info "Instalando Apache, PHP 8.2 e extensões..."
apt-get install -y -q \
    apache2 \
    php8.2 \
    php8.2-cli \
    php8.2-common \
    php8.2-mbstring \
    php8.2-xml \
    php8.2-curl \
    php8.2-zip \
    php8.2-bcmath \
    php8.2-intl \
    libapache2-mod-php8.2 \
    unzip curl wget git

# Ativar módulos Apache necessários
a2enmod rewrite headers expires deflate
ok "Apache e PHP instalados"

# ─── 3. Certbot (SSL gratuito via Let's Encrypt) ────────────
info "Instalando Certbot..."
apt-get install -y -q certbot python3-certbot-apache
ok "Certbot instalado"

# ─── 4. Criar pasta do projeto ──────────────────────────────
info "Criando estrutura de pastas..."
mkdir -p "${PASTA_APP}"
mkdir -p "${PASTA_APP}/data"
mkdir -p "${PASTA_APP}/logs"
ok "Pastas criadas em ${PASTA_APP}"

# ─── 5. VirtualHost HTTP (base para SSL) ────────────────────
info "Configurando VirtualHost..."
VHOST_FILE="/etc/apache2/sites-available/${DOMINIO}.conf"
cat > "${VHOST_FILE}" <<APACHECONF
<VirtualHost *:80>
    ServerName ${DOMINIO}
    ServerAlias ${DOMINIO_WWW}
    ServerAdmin ${EMAIL_SSL}
    DocumentRoot ${PASTA_APP}

    # Modo produção
    SetEnv APP_ENV production

    <Directory ${PASTA_APP}>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    # Bloquear acesso direto à pasta data/ e arquivos sensíveis
    <DirectoryMatch "^${PASTA_APP}/data">
        Require all denied
    </DirectoryMatch>

    <DirectoryMatch "^${PASTA_APP}/includes">
        Require all denied
    </DirectoryMatch>

    <DirectoryMatch "^${PASTA_APP}/logs">
        Require all denied
    </DirectoryMatch>

    ErrorLog \${APACHE_LOG_DIR}/sistema_chamados-error.log
    CustomLog \${APACHE_LOG_DIR}/sistema_chamados-access.log combined
</VirtualHost>
APACHECONF

a2ensite "${DOMINIO}.conf"
a2dissite 000-default.conf 2>/dev/null || true
systemctl reload apache2
ok "VirtualHost configurado para ${DOMINIO}"

# ─── 6. Aguardar upload do projeto ──────────────────────────
echo ""
echo "============================================================"
echo "  PASSO MANUAL NECESSÁRIO"
echo "============================================================"
echo ""
echo "  Agora envie os arquivos do projeto para:"
echo "  ${PASTA_APP}"
echo ""
echo "  Opções:"
echo "    a) Via SCP do seu Windows (PowerShell):"
echo "       scp -r C:/xampp/htdocs/sistema_chamados/* ${VPS_USER:-root}@${DOMINIO}:${PASTA_APP}/"
echo ""
echo "    b) Via Git (se tiver repositório):"
echo "       cd ${PASTA_APP} && git clone URL_DO_REPO ."
echo ""
read -rp "Pressione ENTER quando os arquivos estiverem no servidor..."

# ─── 7. Permissões ──────────────────────────────────────────
info "Ajustando permissões..."
chown -R "${USUARIO_WWW}:${USUARIO_WWW}" "${PASTA_APP}"
find "${PASTA_APP}" -type d -exec chmod 755 {} \;
find "${PASTA_APP}" -type f -exec chmod 644 {} \;
# A pasta data/ precisa ser gravável pelo Apache (para salvar os JSON)
chmod -R 775 "${PASTA_APP}/data"
chmod -R 775 "${PASTA_APP}/logs"
ok "Permissões configuradas"

# ─── 8. Ativar .htaccess de produção ────────────────────────
if [[ -f "${PASTA_APP}/.htaccess.producao" ]]; then
    cp "${PASTA_APP}/.htaccess.producao" "${PASTA_APP}/.htaccess"
    ok ".htaccess de produção ativado"
else
    info "Aviso: .htaccess.producao não encontrado. Configure manualmente."
fi

# ─── 9. SSL com Let's Encrypt ───────────────────────────────
info "Gerando certificado SSL com Let's Encrypt..."
certbot --apache --non-interactive --agree-tos \
    --email "${EMAIL_SSL}" \
    --domains "${DOMINIO},${DOMINIO_WWW}" \
    --redirect
ok "SSL ativado para ${DOMINIO} e ${DOMINIO_WWW}"

# ─── 10. Renovação automática SSL ───────────────────────────
(crontab -l 2>/dev/null || true; echo "0 3 * * * certbot renew --quiet") | sort -u | crontab -
ok "Renovação SSL automática configurada"

# ─── 11. php.ini de produção ────────────────────────────────
info "Configurando PHP para produção..."
PHP_INI="/etc/php/8.2/apache2/php.ini"
if [[ -f "${PHP_INI}" ]]; then
    sed -i 's/^display_errors = On/display_errors = Off/' "${PHP_INI}"
    sed -i 's/^display_startup_errors = On/display_startup_errors = Off/' "${PHP_INI}"
    sed -i 's/^log_errors = Off/log_errors = On/' "${PHP_INI}"
    sed -i 's/^expose_php = On/expose_php = Off/' "${PHP_INI}"
    ok "php.ini ajustado para produção"
fi

# ─── 12. Reiniciar Apache ────────────────────────────────────
systemctl restart apache2
ok "Apache reiniciado"

# ─── RESUMO FINAL ────────────────────────────────────────────
echo ""
echo "============================================================"
echo -e "${COLOR_GREEN}  DEPLOY CONCLUÍDO!${NC}"
echo "============================================================"
echo ""
echo "  Site:        https://${DOMINIO_WWW}"
echo "  Projeto:     ${PASTA_APP}"
echo "  Logs Apache: /var/log/apache2/sistema_chamados-error.log"
echo ""
echo "  PRÓXIMOS PASSOS:"
echo "  1. Acesse https://${DOMINIO_WWW} e confirme que carrega"
echo "  2. Faça login e troque a senha padrão do admin AGORA"
echo "  3. Crie os usuários definitivos da sua operação"
echo "  4. Verifique o fluxo: criar chamado → mudar status → comentar"
echo ""
echo "  SEGURANÇA — confirme que estão BLOQUEADOS (devem retornar 403):"
echo "  - https://${DOMINIO_WWW}/data/usuarios.json"
echo "  - https://${DOMINIO_WWW}/deploy-vps.sh"
echo ""
echo "  LOGIN PADRÃO:"
echo "  - URL:   https://${DOMINIO_WWW}/login_local.php"
echo ""
