# 📱 Sistema de Notificações por Celular (SMS/WhatsApp)

## 🎯 Objetivo
Notificar prestadores de serviços **via WhatsApp** quando novos chamados são criados na plataforma.

---

## ✅ COMO FUNCIONA

### Fluxo Completo:
```
1. Usuário cria ticket
         ↓
2. Sistema escolhe prestadores da especialidade
         ↓
3. Envia notificação para prestador em até 3 canais:
   ✅ SESSION (em-tempo real no dashboard)
   ✅ WhatsApp (mensagem instantânea em URL simulada)
   ✅ Histórico admin
```

### Exemplo de Mensagem WhatsApp:
```
🔔 Novo chamado disponível!

Prestador: João Técnico
Serviço: Manutenção Elétrica
Descrição: Problema com fiação elétrica

Acesse: http://localhost/sistema_chamados/meus_chamados_prestador.php
```

---

## 🧪 TESTE RÁPIDO

### Passo 1: Criar um Chamado
1. Login: `joao@local.com` / `joao123`
2. Novo Chamado:
   - Título: "Reparo de fiação"
   - Categoria: **⚡ Manutenção Elétrica**
   - Imagem: Selecione qualquer uma
3. Clique: "📤 ENVIAR CHAMADO"

✅ Você deve ver: **"✅ Chamado criado! Notificado(s) 1 prestador(es) via WhatsApp!"**

### Passo 2: Verificar Notificação (Admin)
1. Login como: `admin@local.com` / `admin123`
2. Vá em: **"📱 Histórico SMS/WhatsApp"** (no painel admin)
3. Você verá:
   - ✅ Total de notificações
   - ✅ Prestador notificado
   - ✅ Mensagem exata enviada
   - ✅ Telefone do prestador

### Passo 3: Verificar em Painel do Prestador
1. Login como: `joao.tecnico@local.com` / `joao123`
2. Acesse: **"📋 Meus Chamados"**
3. Você verá:
   - ✅ Seção "🔔 Notificações de Novos Chamados"
   - ✅ Badge com número de notificações
   - ✅ Ticket que foi notificado

---

## 📋 Tabela de Especialidades vs Prestadores

| Especialidade | Prestador | Telefone | 🔔 Notificado |
|---|---|---|---|
| **Manutenção Elétrica** ⚡ | João Técnico | (11) 99999-0001 | ✅ |
| **Limpeza e Higiene** 🧹 | Maria Serviços | (11) 99999-0002 | ✅ |
| **Reparos Gerais** 🔧 | Carlos Construção | (11) 99999-0003 | ✅ |
| **Outro** 📋 | Todos | N/A | ✅ Todos |

---

## 🔐 URLs Importantes

| Função | URL | Acesso |
|--------|-----|--------|
| Criar Ticket | `/novo_chamado.php` | Usuário |
| Ver Notificações | `/meus_chamados_prestador.php` | Prestador |
| Histórico SMS/WhatsApp | `/notificacoes_celular_admin.php` | Admin |
| Ver SESSION | `/debug_notificacoes.php` | Qualquer um |

---

## 🚀 Configuração para Produção (Twilio)

### 1. Criar Conta Twilio
- Acesse: https://www.twilio.com
- Criar conta gratuita (com tokens de teste)
- Obter: Account SID, Auth Token, Número de telefone

### 2. Configurar em PHP
Edite `includes/notificacoes_celular.php`:

```php
function enviar_twilio($telefone, $mensagem, $tipo = 'whatsapp') {
    require 'vendor/autoload.php';
    use Twilio\Rest\Client;
    
    $account_sid = 'SEU_ACCOUNT_SID';
    $auth_token = 'SEU_AUTH_TOKEN';
    $client = new Client($account_sid, $auth_token);
    
    if ($tipo === 'whatsapp') {
        $message = $client->messages->create(
            "whatsapp:+55$telefone",
            array("from" => "whatsapp:+55NUMERO_TWILIO", "body" => $mensagem)
        );
    } else {
        $message = $client->messages->create(
            "+55$telefone",
            array("from" => "NUMERO_TWILIO", "body" => $mensagem)
        );
    }
    
    return $message->sid;
}
```

### 3. Instalar Twilio SDK
```bash
composer require twilio/sdk
```

### 4. Descomentar Função
Em `includes/notificacoes_celular.php`, descomente:
```php
// return enviar_twilio($telefone, $mensagem, $tipo);
```

---

## 📊 Estatísticas de Teste

Após criar alguns chamados, você verá no **Histórico SMS/WhatsApp**:

```
Total de Notificações: 3
Enviadas via WhatsApp: 3
Enviadas via SMS: 0
```

---

## 🐛 Troubleshooting

### ❓ Notificação não aparece no histórico?
- Verifique se `notificacoes_celular.php` foi incluído
- Verifique se SESSION está ativa
- Verifique se `notificar_prestador_completo()` está sendo chamada

### ❓ Prestador não recebe no dashboard?
- Verifique se `prestador_id` foi armazenado na SESSION após login
- Verifique se a especialidade bate exatamente
- Acesse `/debug_notificacoes.php` para verificar

### ❓ WhatsApp/SMS não funciona em produção?
- Verifique credenciais Twilio
- Verifique se telefone está no formato correto (+55...)
- Verifique se conta Twilio tem saldo

---

## 💡 Próximos Passos

- [ ] Integrar com Twilio em produção
- [ ] Adicionar histórico de SMS/WhatsApp em banco de dados
- [ ] Implementar confirmação de entrega
- [ ] Adicionar sistema de respostas por WhatsApp
- [ ] Implementar notificações push

---

## 📞 Contato/Suporte

Para dúvidas sobre configuração, consulte:
- Documentação Twilio: https://www.twilio.com/docs/
- Este arquivo de ajuda
- Painel admin em `/notificacoes_celular_admin.php`

