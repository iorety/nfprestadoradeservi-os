# 👥 Gerenciamento de Usuários

## Como Criar Usuários

Existem 4 formas diferentes para criar usuários no sistema:

---

## **1️⃣ Via Interface Web (Registros Públicos)**

A forma mais comum e amigável. Qualquer pessoa pode se cadastrar.

### Passos:
1. Acesse: `http://localhost/sistema_chamados/`
2. Clique em **"Criar Conta"** na página de login
3. Preencha os dados:
   - Nome Completo
   - Email
   - Senha (mínimo 6 caracteres)
   - Confirmar Senha
4. Clique em **"Criar Conta"**

### Requisitos de Senha:
- ✅ Mínimo 6 caracteres
- ✅ Use letras, números e símbolos para segurança

---

## **2️⃣ Via Painel de Administração (Admin Only)**

Apenas administradores podem criar novos usuários desta forma.

### Passos:
1. Faça login como **Admin**
2. Clique em **⚙️ Administração** no dashboard
3. Preencha o formulário:
   - **Nome:** Nome completo do usuário
   - **Email:** Email único
   - **Senha:** Senha inicial
   - **Tipo:** Usuário ou Admin
4. Clique em **"Criar Usuário"**

### Vantagens:
- ✅ Admin controla quem é criado
- ✅ Pode criar usuários como Admin
- ✅ Interface visual intuitiva

---

## **3️⃣ Via Linha de Comando (CLI)**

Para criar usuários rapidamente via terminal.

### Sintaxe:
```bash
php criar_usuario_cli.php <nome> <email> <senha> [tipo]
```

### Exemplos:

**Criar usuário comum:**
```bash
php criar_usuario_cli.php "João Silva" joao@email.com 123456
```

**Criar administrador:**
```bash
php criar_usuario_cli.php "Maria Admin" maria@email.com 123456 admin
```

### Navegação:
```bash
# No Windows, na pasta do projeto:
cd C:\xampp\htdocs\sistema_chamados
php criar_usuario_cli.php "Nome" "email@test.com" "senha123"
```

### Requisitos:
- PHP instalado e acessível via command line
- MySQLrodando

---

## **4️⃣ Via Script de Banco de Dados**

Criar usuário diretamente no phpMyAdmin ou CLI do MySQL.

### No phpMyAdmin:
1. Acesse: `http://localhost/phpmyadmin/`
2. Acesse o banco: `sistema_chamados`
3. Vá para a tabela: `usuarios`
4. Clique em **Inserir**
5. Preencha os campos:
   ```
   nome: "Seu Nome"
   email: "seu@email.com"
   senha: [copiar hash de senha bcrypt]
   tipo: "usuario" ou "admin"
   ativo: 1 (para ativar)
   ```

### Gerar Hash de Senha bcrypt:
Use em linha de comando:
```bash
php -r "echo password_hash('sua_senha', PASSWORD_DEFAULT);"
```

Exemplo:
```bash
# Comando completo
php -r "echo password_hash('123456', PASSWORD_DEFAULT);"

# Resultado (copiar):
$2y$10$abcDefgHijKlmnOpQrStuvWxYzABCDEFGHIJKLMNOPQRSTUVWXYZ...
```

---

## 🔐 Credenciais de Teste Padrão

Após instalar o banco de dados, um usuário admin é criado automaticamente:

| Campo | Valor |
|-------|-------|
| **Email** | admin@sistema.com |
| **Senha** | 123456 |
| **Tipo** | Admin |

---

## 👤 Tipos de Usuários

### **Usuário Comum** (usuario)
- Pode criar chamados
- Pode comentar em chamados
- Pode filtrar seus chamados
- ❌ Não pode acessar administração
- ❌ Não pode criar outros usuários

### **Administrator** (admin)
- ✅ Tudo que Usuário Comum pode fazer
- ✅ Acesso ao painel de **Administração**
- ✅ Pode criar, editar e deletar usuários
- ✅ Pode resetar senhas
- ✅ Pode ativar/desativar usuários

---

## 🔄 Gerenciar Usuários (Apenas Admin)

### Acessar Administração:
1. Faça login como Admin
2. Clique em **⚙️ Administração** no dashboard
3. Você verá:
   - ✅ Lista de todos os usuários
   - ✅ Status (Ativo/Inativo)
   - ✅ Tipo de cada usuário

### Ações Disponíveis:

#### **Resetar Senha**
- Clique em **"Resetar Senha"**
- Digite a nova senha
- Confirme o reset

#### **Editar Usuário**
- Clique em **"Editar"**
- Altere nome, email, tipo ou status
- Salve as alterações

#### **Deletar Usuário**
- Clique em **"Deletar"** (em vermelho)
- Confirme a exclusão
- ⚠️ Esta ação não pode ser desfeita!

---

## ✅ Boas Práticas de Segurança

1. **Senhas Fortes**
   - Use mínimo 6 caracteres (mais é melhor!)
   - Combine letras, números e símbolos
   - Não use informações pessoais

2. **Email Único**
   - Cada usuário deve ter um email diferente
   - Valide se o email existe antes de criar

3. **Acesso Admin**
   - Crie apenas o necessário
   - Considere uma terceira conta admin como backup
   - Mude a senha padrão (123456) imediatamente!

4. **Backup de Dados**
   - Faça backup regular do banco de dados
   - Guarde as credenciais de admin em local seguro

5. **Auditoria** (futuro)
   - Log de criação/edição de usuários
   - Rastreamento de login

---

## 🆘 Problemas Comuns

### "Este email já está registrado"
- O email já existe no banco
- Use outro email ou delete o usuário anterior

### "A senha deve ter pelo menos 6 caracteres"
- Escolha uma senha com mínimo 6 caracteres
- Use mais caracteres para maior segurança

### "Email inválido"
- Verifique o formato do email
- Exemplo correto: `usuario@email.com`

### "Erro ao criar usuário"
- Verifique se o MySQL está rodando
- Confirme as permissões do banco de dados

### Esquecer Senha de Admin
Se esquecer a senha da conta admin:

1. **Via phpMyAdmin:**
   - Acesse `http://localhost/phpmyadmin/`
   - Vá em `sistema_chamados` → `usuarios`
   - Edite o usuário admin
   - Cole um novo hash de senha:
   ```
   $2y$10$7OMyC7dLmwBc5XMh5pBSPuMp5L4cKPrKxNfEVfNg8KqPXlqKXj.fW
   ```
   - Senha será: `123456`

2. **Via CLI:**
   ```bash
   php -r "echo password_hash('nova_senha', PASSWORD_DEFAULT);"
   ```
   - Copie o resultado
   - Atualize no phpMyAdmin como acima

---

## 📊 Estrutura de Banco de Dados

### Tabela `usuarios`:
```sql
id              INT (ID único)
nome            VARCHAR (Nome do usuário)
email           VARCHAR UNIQUE (Email único)
senha           VARCHAR (Hash bcrypt)
tipo            VARCHAR (usuario ou admin)
data_criacao    TIMESTAMP (Data de criação)
ativo           BOOLEAN (Ativo/Inativo)
```

### Exemplo de INSERT:
```sql
INSERT INTO usuarios (nome, email, senha, tipo, ativo) 
VALUES ('João Silva', 'joao@email.com', 
        '$2y$10$...hash_bcrypt...', 'usuario', 1);
```

---

## 💡 Dicas Adicionais

✅ **Criar múltiplos admins** para segurança
✅ **Documentar todos os usuários** criados
✅ **Revisar acessos regularmente**
✅ **Usar ferramentas de geração de senha** segura
✅ **Backup periódico** recomendado

---

**Última atualização:** Março de 2026
