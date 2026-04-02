# Guia de Publicação em Produção

Este guia coloca o sistema no ar com segurança mínima recomendada.

## 1) Pré-check (10 minutos)

- Confirmar domínio e hospedagem com suporte a PHP + MySQL
- Confirmar versão de PHP disponível (ideal: 8.1+)
- Habilitar SSL (HTTPS)
- Separar credenciais de produção (não usar `root`)

## 2) Backup antes de publicar

Faça um backup da pasta e do banco local.

## 3) Subir arquivos para o servidor

Envie o conteúdo de `sistema_chamados/` para a pasta pública do site (`public_html` ou equivalente).

Recomendação:
- Não publicar arquivos de desenvolvimento desnecessários
- Manter a pasta `data/` gravável (se usada pela aplicação)

## 4) Criar banco de dados no servidor

No painel da hospedagem:
- Crie banco MySQL (ex: `chamados_prod`)
- Crie usuário MySQL (ex: `chamados_user`)
- Defina senha forte
- Associe usuário ao banco com permissões

## 5) Ajustar conexão do sistema

Edite `includes/config.php` em produção:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'SEU_USUARIO_MYSQL');
define('DB_PASS', 'SUA_SENHA_FORTE');
define('DB_NAME', 'SEU_BANCO_MYSQL');
```

## 6) Criar estrutura do banco

Com o site publicado, execute a criação inicial do banco usando a rota de setup do projeto e confirme que as tabelas foram criadas.

Depois, remova ou proteja essa rota de instalação para evitar reexecução por terceiros.

## 7) Desativar acesso ao modo local em produção

Este projeto possui páginas de modo local (exemplo: login local sem banco).

Em produção:
- Bloquear acesso a rotas locais (ex: `login_local.php`, `admin_local.php`)
- Manter apenas fluxo com autenticação e banco de produção

## 8) Pós-publicação (obrigatório)

- Trocar senha padrão de administrador
- Criar usuário administrador real da operação
- Confirmar login, criação de chamado, mudança de status e comentários
- Validar permissões por perfil
- Testar em celular e desktop

## 9) Hardening rápido

- Forçar HTTPS no servidor
- Desativar exibição de erros em produção (`display_errors=Off`)
- Garantir logs habilitados
- Revisar permissões de escrita apenas nas pastas necessárias
- Usar senhas fortes e exclusivas (banco e admin)

## 10) Checklist de Go-Live

- [ ] Domínio apontando para hospedagem
- [ ] Certificado SSL ativo
- [ ] Arquivos publicados
- [ ] Banco criado e conectado
- [ ] Setup executado uma única vez
- [ ] Rotas locais bloqueadas
- [ ] Senha padrão alterada
- [ ] Fluxo principal validado ponta a ponta

---

## Trilha A: cPanel (mais comum)

1. Acesse cPanel -> File Manager -> `public_html`
2. Envie/extraia os arquivos do sistema
3. Acesse cPanel -> MySQL Databases
4. Crie banco, usuário e vínculo
5. Edite `includes/config.php`
6. Execute setup de banco
7. Teste login e fluxo completo
8. Remova/proteja rota de setup

## Trilha B: VPS (Ubuntu + Apache)

Exemplo de caminho:
- Projeto em `/var/www/seu-dominio/`

Passos:
1. Instalar Apache, PHP, MySQL
2. Criar VirtualHost com SSL
3. Subir projeto para `/var/www/seu-dominio/`
4. Ajustar owner/permissões
5. Criar banco e usuário MySQL
6. Ajustar `includes/config.php`
7. Executar setup
8. Testar e bloquear setup/local mode

---

## Comandos úteis (VPS)

```bash
# Criar banco e usuário no MySQL (exemplo)
mysql -u root -p
CREATE DATABASE chamados_prod CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'chamados_user'@'localhost' IDENTIFIED BY 'SENHA_FORTE_AQUI';
GRANT ALL PRIVILEGES ON chamados_prod.* TO 'chamados_user'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

```bash
# Permissões básicas (ajuste conforme ambiente)
sudo chown -R www-data:www-data /var/www/seu-dominio
sudo find /var/www/seu-dominio -type d -exec chmod 755 {} \;
sudo find /var/www/seu-dominio -type f -exec chmod 644 {} \;
```

---

## Validação final (smoke test)

- Abrir tela de login
- Entrar com usuário admin
- Criar chamado com prioridade
- Abrir chamado e mudar status
- Adicionar comentário
- Fazer logout/login novamente e confirmar persistência

Se todos os itens passarem, o sistema está pronto para produção inicial.
