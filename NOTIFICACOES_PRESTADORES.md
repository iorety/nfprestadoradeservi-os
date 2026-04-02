# 📋 Sistema de Chamados - Guia de Notificações para Prestadores

## 🎯 Fluxo Completo de Notificações

### 1️⃣ **Usuário cria um chamado**
- Acessa `novo_chamado.php`
- Preenche: Título, Descrição, Prioridade, Categoria
- Pode adicionar uma imagem do problema
- Clica em "Criar Chamado"

### 2️⃣ **TODOS os prestadores são notificados automaticamente**
- ✅ **João Técnico** recebe notificação
- ✅ **Maria Serviços** recebe notificação  
- ✅ **Carlos Construção** recebe notificação

**Fluxo automático:**
```
novo_chamado.php → criar_chamado() → notificar_prestador() para TODOS os prestadores
```

### 3️⃣ **Prestador faz login e vê notificações**
- Login com: `joao.tecnico@local.com` / `joao123`
- Acessa **"📋 Meus Chamados"** no sidebar
- Vê a seção: **"🔔 Notificações de Novos Chamados"**
- Lista todos os chamados abertos com:
  - ✅ Botão "Aceitar"
  - ❌ Botão "Recusar"

### 4️⃣ **Prestador aceita o chamado**
- Seleciona um chamado na notificação
- Clica **"✅ Aceitar"**
- Chamado muda para seção **"📋 Meus Chamados Aceitos"**
- Status do chamado: **Em Andamento**

### 5️⃣ **Prestador finaliza com fotos antes/depois**
- No chamado aceito, preenche:
  - 📷 **Foto ANTES** do serviço
  - 📷 **Foto DEPOIS** do serviço
- Clica **"✅ Finalizar Serviço"**
- Chamado passa para status: **Resolvido**
- Fotos são anexadas permanentemente

### 6️⃣ **Cliente vê o resultado**
- Acessa detalhe do chamado
- Vê as fotos **Antes e Depois**
- Chamado marca como concluído

---

## 🔐 **Credenciais de Teste**

### 👤 Usuários Normais
| Email | Senha | Tipo |
|-------|-------|------|
| `admin@local.com` | `admin123` | Admin |
| `joao@local.com` | `joao123` | Usuário |
| `maria@local.com` | `maria123` | Usuário |

### 🔧 Prestadores de Serviço
| Email | Senha | Especialidade |
|-------|-------|---------------|
| `joao.tecnico@local.com` | `joao123` | ⚡ Manutenção Elétrica |
| `maria.servicos@local.com` | `maria123` | 🧹 Limpeza e Higiene |
| `carlos.construcao@local.com` | `carlos123` | 🔧 Reparos Gerais |

---

## 📱 **URLs Principais**

| Página | URL | Descrição |
|--------|-----|-----------|
| Login | `http://localhost/sistema_chamados/login_local.php` | Tela de entrada |
| Dashboard | `http://localhost/sistema_chamados/index.php` | Painel principal |
| Novo Chamado | `http://localhost/sistema_chamados/novo_chamado.php` | Criar chamado |
| Meus Chamados (Prestador) | `http://localhost/sistema_chamados/meus_chamados_prestador.php` | Gerenciar notificações e chamados |
| Administração | `http://localhost/sistema_chamados/admin_local.php` | Gerenciar usuários |
| Prestadores | `http://localhost/sistema_chamados/prestadores_local.php` | Gerenciar prestadores |

---

## ✅ **Teste Passo a Passo**

### Cenário: Criar chamado e prestador aceitar

**Passo 1: Criar chamado como usuário**
```
1. Login com: joao@local.com / joao123
2. Clique em "+ Novo Chamado"
3. Preencha:
   - Título: "Problema com tomada"
   - Descrição: "A tomada da sala não está funcionando"
   - Prioridade: Média
   - Categoria: Manutenção Elétrica
4. Clique em "Criar Chamado"
```

**Passo 2: Prestador recebe notificação**
```
1. Logout (se necessário)
2. Login com: joao.tecnico@local.com / joao123
3. Clique em "📋 Meus Chamados"
4. Veja o chamado na seção "🔔 Notificações de Novos Chamados"
```

**Passo 3: Prestador aceita o chamado**
```
1. Clique no botão "✅ Aceitar"
2. Chamado move para "📋 Meus Chamados Aceitos"
3. Status muda para "Em Andamento"
```

**Passo 4: Prestador finaliza com fotos**
```
1. No chamado aceito, clique em "Foto ANTES" e selecione uma imagem
2. Clique em "Foto DEPOIS" e selecione outra imagem
3. Clique em "✅ Finalizar Serviço"
4. Status muda para "Resolvido"
```

**Passo 5: Cliente vê as fotos**
```
1. Logout e login com: joao@local.com / joao123
2. Acesse "Dashboard" e clique no chamado
3. Veja a seção "📸 Imagem Anexada" com as fotos antes/depois
```

---

## 🎨 **Funcionalidades**

✅ Notificações automáticas para todos os prestadores  
✅ Aceitar/Recusar chamados  
✅ Fotos antes e depois  
✅ Status de chamados em tempo real  
✅ Comentários nos chamados  
✅ Categorias de serviço  
✅ Prioridades ajustáveis  
✅ Painel administrativo  

---

## 💾 **Dados Armazenados**

- **Usuários**: `includes/usuarios_local.php`
- **Prestadores**: `includes/prestadores_local.php`
- **Chamados**: Sessão PHP (`$_SESSION['chamados']`)
- **Notificações**: Sessão PHP (`$_SESSION['notificacoes_prestadores']`)
- **Fotos**: Sessão PHP (Base64)

> ⚠️ **Nota**: Tudo é perdido ao fazer logout (modo local para testes)

