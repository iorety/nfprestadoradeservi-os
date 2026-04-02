# 🚀 Sistema de Chamados - Modo Local (Sem Banco de Dados)

## ✨ Modo Rápido: Funciona SEM MySQL!

Este sistema foi configurado para funcionar **SEM precisar de banco de dados MySQL**.

### 🎯 Como Usar:

**1. Acesse:**
```
http://localhost/sistema_chamados/login_local.php
```

**2. Faça login com uma das contas de teste:**

| Email | Senha | Tipo |
|-------|-------|------|
| `admin@local.com` | `admin123` | Admin |
| `joao@local.com` | `joao123` | Usuário |
| `maria@local.com` | `maria123` | Usuário |

**3. Pronto!** Sistema pronto para usar!

---

## ✅ Vantagens do Modo Local

✓ **Sem MySQL** - Funciona sem banco de dados
✓ **Sem Configuração** - Pronto para usar
✓ **Rápido** - Não precisa de XAMPP rodando
✓ **Dados em Sessão** - Dados persistem na session do PHP

---

## 📋 Funcionalidades

- ✅ Login com usuários locais
- ✅ Criar chamados
- ✅ Ver chamados
- ✅ Atualizar status
- ✅ Adicionar comentários
- ✅ Filtrar por status/prioridade
- ✅ Painel de administração (admin)

---

## 📁 Arquivos Principais

| Arquivo | Função |
|---------|--------|
| `login_local.php` | Página de login |
| `index.php` | Dashboard |
| `novo_chamado.php` | Criar chamado |
| `ver_chamado.php` | Detalhes do chamado |
| `logout_local.php` | Logout |
| `admin_local.php` | Painel admin |
| `includes/auth_local.php` | Funções de autenticação |
| `includes/usuarios_local.php` | Usuários cadastrados |

---

## 🔐 Gerenciar Usuários Locais

Para adicionar/editar usuários, edite o arquivo:

```
C:\xampp\htdocs\sistema_chamados\includes\usuarios_local.php
```

### Exemplo:
```php
return [
    [
        'id' => 1,
        'nome' => 'Administrador',
        'email' => 'admin@local.com',
        'senha' => 'admin123',
        'tipo' => 'admin'
    ],
    [
        'id' => 2,
        'nome' => 'Novo Usuário',
        'email' => 'novo@local.com',
        'senha' => 'senha123',
        'tipo' => 'usuario'
    ]
];
```

---

## 💡 Como Funciona

### Autenticação
- Usuários armazenados em arquivo PHP (`usuarios_local.php`)
- Senhas simples (em produção, use hash bcrypt!)
- Depois do login, cria uma sessão PHP

### Armazenamento de Dados
- **Chamados**: Armazenados na `$_SESSION`
- **Comentários**: Dentro de cada chamado na sessão
- **Dados**: Persistem enquanto a sessão está ativa
- **Ao fazer logout**: Dados da sessão são perdidos

### Tipos de Usuário
- **admin**: Acesso ao painel de administração
- **usuario**: Acesso apenas às próprias funcionalidades

---

## ⚠️ Limitações

- Dados são perdidos **ao fazer logout ou fechar o navegador**
- Não há persistência permanente de dados
- Máximo de 1 usuário por sessão

### Para Persistência Permanente:
Use a versão com **banco de dados MySQL**:
- `login.php` (em vez de `login_local.php`)
- Instale o banco com: `includes/criar_db.php`

---

## 🎯 URLs Principais

| URL | Descrição |
|-----|-----------|
| `http://localhost/sistema_chamados/login_local.php` | Login |
| `http://localhost/sistema_chamados/index.php` | Dashboard |
| `http://localhost/sistema_chamados/novo_chamado.php` | Novo chamado |
| `http://localhost/sistema_chamados/admin_local.php` | Admin (requer admin) |

---

## 🔒 Segurança

⚠️ **Aviso:** Este é um modo local/desenvolvimento!

Para produção:
- ✅ Use banco de dados MySQL
- ✅ Implemente hash bcrypt para senhas
- ✅ Use HTTPS
- ✅ Valide todas as entradas
- ✅ Implemente CSRF tokens

---

## 🆘 Troubleshooting

### "Senha ou email incorretos"
- Verifique os dados em `usuarios_local.php`
- Certifique-se que o email está correto
- Verifique sensibilidade de maiúsculas/minúsculas

### "Não vejo meus chamados após fazer logout"
- Normal! Dados são perdidos ao fazer logout
- Use banco de dados para persistir dados

### "Preciso de mais usuarios"
- Edite `usuarios_local.php`
- Adicione um novo objeto ao array `return`

---

## 📚 Próximos Passos

1. ✅ Fazer login
2. ✏️ Criar alguns chamados de teste
3. 💬 Testar comentários
4. ⚙️ Explorar a interface
5. 🔄 Considerar versão com MySQL para produção

---

**Este é o modo local/rápido do sistema. Para persistência permanente, configure o banco de dados MySQL!**
