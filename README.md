# 📋 Sistema de Chamados

Um sistema web completo para gerenciamento de chamados (tickets) com autenticação de usuários, desenvolvido em PHP com MySQL.

## 🎉 **MELHORIAS PARA USUÁRIOS LEIGOS (2026)**

Este sistema foi aprimorado com funcionalidades especiais para usuários não-técnicos, tornando-o mais intuitivo e fácil de usar:

### ✨ **Novos Recursos para Usuários Leigos:**

- 🎯 **Onboarding Interativo**: Modal de boas-vindas com tutorial passo-a-passo para novos usuários
- 🏠 **Dashboard Amigável**: Seção de boas-vindas com ações rápidas e botões proeminentes
- 📋 **Cards Intuitivos**: Design visual simplificado com indicadores de status coloridos
- 🔍 **Sidebar Melhorada**: Filtros mais fáceis de entender com contadores visuais
- 💡 **Tooltips Explicativos**: Ajuda contextual em todos os elementos importantes
- 📢 **Sistema de Feedback**: Mensagens visuais claras para ações do usuário
- ⏳ **Estados de Loading**: Indicadores visuais durante operações
- ⚠️ **Confirmações Amigáveis**: Diálogos de confirmação intuitivos
- 📱 **Mobile Otimizado**: Interface totalmente responsiva para dispositivos móveis
- ⌨️ **Navegação por Teclado**: Suporte completo para acessibilidade

### 🧪 **Como Testar as Melhorias:**

1. **Arquivo de Teste**: Abra `teste_melhorias.html` no navegador para ver todas as funcionalidades
2. **Interface Principal**: Faça login no sistema para ver o dashboard aprimorado
3. **Onboarding**: Para novos usuários, o tutorial aparecerá automaticamente
4. **Interatividade**: Clique nos botões e explore os tooltips e feedback visual

## 🚀 Funcionalidades

- ✅ **Autenticação de Usuários** com login e senha
- ✅ **Criar Chamados** com título, descrição, prioridade e múltiplas imagens anexadas
- ✅ **Gerenciar Status** (Aberto, Em Andamento, Resolvido, Fechado)
- ✅ **Filtrar Chamados** por status e prioridade
- ✅ **Adicionar Comentários** em cada chamado
- ✅ **Admin pode visualizar TODOS os chamados** (não apenas os próprios)
- ✅ **Prestadores podem aceitar chamados e visualizar suas informações**
- ✅ **Interface Responsiva** para desktop e mobile
- ✅ **Design Moderno** com gradientes e animações
- ✅ **Melhorias para Usuários Leigos** (onboarding, tooltips, feedback visual)

## 📋 Requisitos

- XAMPP instalado (Apache + MySQL + PHP)
- PHP 7.0 ou superior
- MySQL 5.7 ou superior
- Navegador moderno

## 🔧 Instalação

### 1. **Preparar o banco de dados**

Acesse o arquivo de instalação do banco de dados:
```
http://localhost/sistema_chamados/includes/criar_db.php
```

Isso irá:
- Criar o banco de dados `sistema_chamados`
- Criar as tabelas necessárias (usuarios, chamados, comentarios)
- Criar um usuário de teste

### 2. **Configurar conexão (opcional)**

Se não estiver usando as credenciais padrão do XAMPP, edite o arquivo:
```
C:\xampp\htdocs\sistema_chamados\includes\config.php
```

Altere as constantes:
```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'sistema_chamados');
```

## 🔐 Credenciais de Teste

Após executar o script de instalação, você poderá logar com:

- **Email:** admin@sistema.com
- **Senha:** 123456

## 📖 Como Usar

### 1. **Acessar o Sistema**

Abra seu navegador e acesse:
```
http://localhost/sistema_chamados/
```

### 2. **Login**

Use as credenciais de teste fornecidas acima.

> 💾 **Persistência:** Os dados de chamados, usuários e prestadores são salvos em arquivos dentro da pasta `data/`, então persistem entre logins.

### 3. **Criar um Chamado**

- Clique no botão "**+ Novo Chamado**" na barra lateral
- Preencha o título e descrição
- Selecione a prioridade
- Clique em "Criar Chamado"

### 4. **Gerenciar Chamados**

- Use os filtros na barra lateral para filtrar por status ou prioridade
- Clique em um chamado para ver seus detalhes
- Altere o status usando o dropdown
- Adicione comentários para comunicação interna

## 📁 Estrutura de Pastas

```
sistema_chamados/
├── includes/
│   ├── config.php          # Configuração do banco de dados
│   ├── functions.php       # Funções auxiliares
│   └── criar_db.php        # Script para criar banco de dados
├── css/
│   └── style.css           # Estilos da aplicação
├── js/                     # Pasta para scripts JavaScript (vazia)
├── login.php               # Página de login
├── index.php               # Dashboard principal
├── novo_chamado.php        # Criar novo chamado
├── ver_chamado.php         # Visualizar detalhes do chamado
├── logout.php              # Logout
└── README.md               # Este arquivo
```

## 🔑 Segurança

- ✅ Senhas armazenadas com hash bcrypt
- ✅ Validação de entrada com sanitização
- ✅ Proteção contra SQL Injection
- ✅ Verificação de sessão em todas as páginas protegidas
- ✅ XSS Protection com htmlspecialchars()

## 🛠️ Funcionalidades Técnicas

### Autenticação
- Sistema de sessão PHP
- Passwords com hash bcrypt (PASSWORD_DEFAULT)
- Logout com destruição de sessão

### Banco de Dados
- Tabela `usuarios` com dados de autenticação
- Tabela `chamados` com informações dos tickets
- Tabela `comentarios` com discussões por chamado
- Relacionamentos via Foreign Keys

### Funcionalidades
- CRUD completo para chamados
- Filtros dinâmicos de status e prioridade
- Sistema de comentários com timestamps
- Contador de chamados por status

## 📊 Prioridades de Chamados

- 🟢 **Baixa** - Sem urgência
- 🟡 **Média** - Normal
- 🔴 **Alta** - Urgente
- ⚠️ **Crítica** - Máxima urgência

## 🔄 Status dos Chamados

- **Aberto** - Chamado criado, aguardando ação
- **Em Andamento** - Sendo trabalhado
- **Resolvido** - Problema solucionado
- **Fechado** - Finalizado definitivamente

## 💡 Dicas de Uso

1. **Organize por prioridade**: Use a barra de filtros para focar nos chamados mais importantes
2. **Mantenha histórico**: Use comentários para documentar o progresso
3. **Atualize status regularmente**: Isso ajuda no acompanhamento
4. **Descrições detalhadas**: Quanto mais informação, mais fácil resolver

## 🔮 Possíveis Melhorias Futuras

- [ ] Sistema de usuários (criar, editar, deletar)
- [ ] Atribuição de chamados para equipes
- [ ] Níveis de permissão (admin, suporte, usuário)
- [ ] Notificações por email
- [ ] Anexos em chamados
- [ ] Relatórios e estatísticas
- [ ] API REST
- [ ] Dashboard com gráficos

## ❓ Problemas Comuns

### "Conexão falhou"
- Verifique se o MySQL está rodando
- Confirme as credenciais em `config.php`
- Verifique se o XAMPP está iniciado

### "Erro ao criar banco de dados"
- Acesse http://localhost/phpmyadmin
- Verifique se consegue criar um banco de dados manualmente
- Verifique as permissões do usuário MySQL

### "Página em branco"
- Verifique os logs do Apache em `C:\xampp\apache\logs`
- Ative o display_errors no php.ini

## 📝 Licença

Este projeto é de uso livre e aberto para modificações.

## 👨‍💻 Desenvolvido por

Sistema de Chamados v1.0

---

**Última atualização:** Março de 2026
