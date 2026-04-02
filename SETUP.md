# ⚡ SETUP RÁPIDO - Sistema de Chamados

## 🚀 Primeiro Acesso (Leia isto!)

### Passos:

1. **Inicie o MySQL** (Escolha uma opção):

   **Opção A - Script Automático (Recomendado):**
   ```
   C:\xampp\htdocs\sistema_chamados\iniciar_mysql.bat
   ```
   - Clique com botão direito → "Executar como administrador"
   - Aguarde mensagem de sucesso ✅

   **Opção B - XAMPP Control Panel:**
   - Abra: `C:\xampp\xampp-control.exe`
   - Clique "Start" para MySQL
   - Aguarde "Running" (verde)

   **Opção C - PowerShell (Admin):**
   ```powershell
   net start MySQL80
   ```

2. **Acesse o Sistema:**
   ```
   http://localhost/sistema_chamados/
   ```

3. **Vá para a página de inicialização:**
   - Sistema irá redirecionar automaticamente, ou acesse:
   ```
   http://localhost/sistema_chamados/iniciar.php
   ```

4. **Crie o banco de dados:**
   - Clique em "Tentar Novamente" ou "Diagnóstico Completo"
   - O script criará automaticamente banco + usuários

5. **Faça login:**
   - Email: `admin@sistema.com`
   - Senha: `123456`

---

## 🎯 URLs Principais

| Página | URL | Descrição |
|--------|-----|-----------|
| **Iniciar** | `http://localhost/sistema_chamados/iniciar.php` | Verificação de status |
| **Diagnóstico** | `http://localhost/sistema_chamados/diagnostico.php` | Diagnóstico completo |
| **Login** | `http://localhost/sistema_chamados/login.php` | Fazer login |
| **Registrar** | `http://localhost/sistema_chamados/registrar.php` | Criar nova conta |
| **Dashboard** | `http://localhost/sistema_chamados/` | Página principal (requer login) |
| **Admin** | `http://localhost/sistema_chamados/admin.php` | Administração (requer ser admin) |

---

## ✅ Checklist de Inicialização

```
☐ MySQL está rodando (XAMPP Control Panel mostra verde)
☐ Acessa http://localhost/
☐ Acessa http://localhost/sistema_chamados/iniciar.php
☐ Vê mensagem de sucesso ✅
☐ Clica em "Tentar Novamente"
☐ Banco de dados foi criado
☐ Faz login com: admin@sistema.com / 123456
☐ Vê o dashboard de chamados
```

---

## 🆘 Troubleshooting

### MySQL Não Inicia
```
Tente:
1. Fechar XAMPP completamente
2. Abrir XAMPP Control Panel novamente
3. Clicar "Start" para MySQL
4. Aguardar ficar verde
5. Clicar "Refresh" se não aparecer mudança
```

### Porta 3306 Ocupada
```powershell
# Encontrar o processo que usa a porta
netstat -ano | findstr :3306

# Matar o processo (se necessário)
taskkill /PID <PID> /F

# Reiniciar MySQL
net stop MySQL80
net start MySQL80
```

### Página em Branco
- Verifique logs: `C:\xampp\apache\logs\error.log`
- Verifique PHP: `C:\xampp\php\php.ini`
- Reinicie Apache

### "Arquivo não encontrado"
- Verifique se Apache está rodando
- Verifique pasta: `C:\xampp\htdocs\sistema_chamados\`
- Reinicie Apache

---

## 🔧 Comandos Úteis (PowerShell Admin)

```powershell
# Iniciar MySQL
net start MySQL80

# Parar MySQL
net stop MySQL80

# Reiniciar MySQL
net stop MySQL80; Start-Sleep -Seconds 2; net start MySQL80

# Ver se está rodando
netstat -ano | findstr :3306

# Acessar MySQL direto
C:\xampp\mysql\bin\mysql.exe -u root
```

---

## 📚 Documentação Completa

- **Sobre Usuários:** Veja `USUARIOS.md`
- **APIs:** (em desenvolvimento)
- **Segurança:** Consulte `README.md`

---

## 💡 Próximos Passos

1. ✅ Inicializar Sistema (este arquivo)
2. 📝 Ler `README.md` para funcionalidades
3. 👥 Ler `USUARIOS.md` para gerenciar usuários
4. 🎨 Personalizar `css/style.css` se desejar

---

**Precisa de ajuda?** Acesse `http://localhost/sistema_chamados/diagnostico.php`
