# 📱 Plano de Notificações para Solicitação de Iluminação Pública

## 🎯 Objetivo
Notificar o solicitante em 3 momentos críticos:
1. **Confirmação de Aceite** - Quando um prestador aceita o serviço
2. **Serviço Concluído** - Quando o prestador finaliza o trabalho
3. **Status de Andamento** - Atualizações (pendente, em andamento, etc)

---

## 📊 Arquitetura da Solução

### 1. **Banco de Dados (JSON)**
```json
// data/chamados_publicos.json
{
  "protocolo_ABC123": {
    "id": "ABC123",
    "nome": "João Silva",
    "telefone": "11987654321",
    "whatsapp_habilitado": true,
    "email": "joao@email.com",
    "endereco": "Rua A",
    "rua": "Rua A",
    "numero_ponto": "100",
    "descricao": "Poste apagado",
    "status": "pendente",
    "data_criacao": "2026-04-12 10:30:00",
    "prestador_id": null,
    "data_aceite": null,
    "data_conclusao": null,
    "fotos_antes": [],
    "fotos_depois": []
  }
}
```

### 2. **Webhook de Status**
Quando prestador **aceita** ou **conclui**:
- Sistema dispara notificação WhatsApp/SMS automaticamente
- Registra histórico com timestamp
- Salva status da entrega

---

## 🔧 Implementação

### Passo 1: Estrutura de Dados do Chamado Público
**Arquivo:** `includes/chamados_publicos.php` (NOVO)

```php
function guardar_chamado_publico($dados) {
    // Gera protocolo único
    $protocolo = gerar_protocolo_unico();
    
    // Salva chamado com status 'pendente'
    $chamado = [
        'protocolo' => $protocolo,
        'nome' => $dados['nome'],
        'telefone' => $dados['telefone'],
        'email' => $dados['email'] ?? '',
        'endereco' => $dados['endereco'],
        'rua' => $dados['rua'],
        'descricao' => $dados['descricao'],
        'status' => 'pendente',        // ← Novo
        'data_criacao' => date('Y-m-d H:i:s'),
        'prestador_id' => null,        // ← Será preenchido ao aceitar
        'data_aceite' => null,         // ← Para notificação
        'data_conclusao' => null,      // ← Para notificação
        'notificacoes_enviadas' => []  // ← Rastrear o que foi enviado
    ];
    
    salvar_json(DATA_CHAMADOS_PUBLICOS, $chamado);
    
    // ✅ Enviar confirmação inicial
    enviar_notificacao_protocolo($protocolo, 'criacao', $chamado);
    
    return $protocolo;
}
```

### Passo 2: Sistema de Notificações WhatsApp
**Arquivo:** `includes/notificacoes_publico.php` (NOVO)

```php
function enviar_notificacao_protocolo($protocolo, $evento, $chamado) {
    if (!celular_notificacoes_habilitadas()) {
        return false;
    }
    
    $tipo = celular_tipo_padrao(); // 'whatsapp' ou 'sms'
    $telefone = celular_normalizar_telefone($chamado['telefone']);
    
    $mensagens = [
        'criacao' => "✅ Solicitação registrada!\n\n" .
                     "Protocolo: {$protocolo}\n" .
                     "Endereço: {$chamado['rua']}\n" .
                     "Aguarde um prestador aceitar sua solicitação.",
        
        'aceite' => "🚀 Sua solicitação foi aceita!\n\n" .
                   "Protocolo: {$protocolo}\n" .
                   "Prestador irá iniciar o trabalho em breve.\n" .
                   "Fique atento às atualizações.",
        
        'concluido' => "✨ Trabalho concluído!\n\n" .
                      "Protocolo: {$protocolo}\n" .
                      "Obrigado por usar nosso serviço.\n" .
                      "Se houver problemas, entre em contato."
    ];
    
    $mensagem = $mensagens[$evento] ?? '';
    
    if ($tipo === 'whatsapp') {
        return enviar_whatsapp($telefone, $mensagem, $protocolo);
    } else {
        return enviar_sms($telefone, $mensagem, $protocolo);
    }
}
```

### Passo 3: Integração com Admin Panel
**Arquivo:** `iluminacao_publica_admin.php` (MODIFICAR)

Quando prestador **aceita** chamado:
```php
// Ao clicar "Aceitar Chamado"
$protocolo = $_POST['protocolo'];
$chamado = obter_chamado_publico($protocolo);

// Atualizar status
atualizar_status_chamado_publico($protocolo, 'aceite', [
    'prestador_id' => $_SESSION['usuario_id'],
    'data_aceite' => date('Y-m-d H:i:s')
]);

// ✅ ENVIAR NOTIFICAÇÃO DE ACEITE
enviar_notificacao_protocolo(
    $protocolo, 
    'aceite', 
    $chamado
);
```

Quando prestador **conclui** chamado:
```php
// Ao clicar "Finalizar Serviço"
$protocolo = $_POST['protocolo'];
$chamado = obter_chamado_publico($protocolo);

// Atualizar status
atualizar_status_chamado_publico($protocolo, 'concluido', [
    'data_conclusao' => date('Y-m-d H:i:s'),
    'fotos_depois' => $_FILES['fotos_depois'] ?? []
]);

// ✅ ENVIAR NOTIFICAÇÃO DE CONCLUSÃO
enviar_notificacao_protocolo(
    $protocolo, 
    'concluido', 
    $chamado
);
```

---

## 📱 Fluxo Completo

```
┌─────────────────────────────────────────────────────────┐
│ 1. SOLICITANTE ABRE CHAMADO (iluminacao_publica.php)   │
└─────────────┬───────────────────────────────────────────┘
              │
              ▼
    ✉️ SMS/WhatsApp enviado:
       "✅ Protocolo ABC123 registrado"
              │
              ├─ Salva: chamado_publico.json
              └─ Salva: notificacoes_historico.json
              
┌─────────────────────────────────────────────────────────┐
│ 2. PRESTADOR ACEITA (iluminacao_publica_admin.php)     │
└─────────────┬───────────────────────────────────────────┘
              │
              ▼
    ✉️ SMS/WhatsApp enviado:
       "🚀 Solicitação aceita! Prestador iniciando..."
              │
              ├─ Atualiza: status = 'aceite'
              ├─ Salva: prestador_id
              └─ Salva: data_aceite
              
┌─────────────────────────────────────────────────────────┐
│ 3. PRESTADOR CONCLUI (iluminacao_publica_admin.php)    │
└─────────────┬───────────────────────────────────────────┘
              │
              ▼
    ✉️ SMS/WhatsApp enviado:
       "✨ Trabalho concluído! Fotos anexadas"
              │
              ├─ Atualiza: status = 'concluido'
              ├─ Salva: data_conclusao
              └─ Salva: fotos_depois
```

---

## 🔌 Alternativas de Integração

### **Opção 1: Twilio (Recomendado para Produção)**
```php
// Usa API Twilio para WhatsApp/SMS
// Requer: Conta Twilio + API Key

function enviar_via_twilio($telefone, $mensagem) {
    $client = new Client(TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN);
    $client->messages->create(
        $telefone,
        ["body" => $mensagem]
    );
}
```

### **Opção 2: WhatsApp Business API**
```php
// Integração direta com WhatsApp Business
// Requer: Conta Business + Número verificado
```

### **Opção 3: LOCAL (Desenvolvimento)**
```php
// Apenas registra em arquivo/log
// Perfeito para testes locais

function salvar_notificacao_local($telefone, $mensagem) {
    $log = fopen('data/notificacoes_log.txt', 'a');
    fwrite($log, date('Y-m-d H:i:s') . " → $telefone\n$mensagem\n\n");
    fclose($log);
}
```

---

## 📋 Checklist de Implementação

- [ ] Criar `includes/chamados_publicos.php`
- [ ] Criar `includes/notificacoes_publico.php`
- [ ] Modificar `iluminacao_publica.php` para guardar protocolo
- [ ] Modificar `iluminacao_publica_admin.php` para disparar notificações
- [ ] Criar tabela de histórico de notificações
- [ ] Testar fluxo completo
- [ ] Adicionar painel de rastreamento (consulta_protocolo_publico.php)
- [ ] Integrar com Twilio/WhatsApp Business (produção)

---

## 🧪 Teste Local

```bash
# 1. Registrar chamado
POST /iluminacao_publica.php
nome=João Silva
telefone=11987654321
endereco=Rua A, 100

# 2. Aceitar (como prestador)
POST /iluminacao_publica_admin.php
acao=aceitar
protocolo=ABC123

# 3. Finalizar (como prestador)
POST /iluminacao_publica_admin.php
acao=finalizar
protocolo=ABC123

# 4. Verificar notificações
GET /data/notificacoes_log.txt
```

---

## 💾 Estrutura de Arquivos Final

```
sistema_chamados/
├── includes/
│   ├── chamados_publicos.php        ✨ NOVO
│   ├── notificacoes_publico.php     ✨ NOVO
│   └── notificacoes_celular.php     (existente)
├── data/
│   ├── chamados_publicos.json       ✨ NOVO
│   ├── notificacoes_historico.json  ✨ NOVO
│   └── notificacoes_log.txt         ✨ NOVO
├── iluminacao_publica.php           (modificar)
├── iluminacao_publica_admin.php     (modificar)
└── consulta_protocolo_publico.php   (modificar)
```

---

## 🚀 Próximos Passos

1. **Implementar localmente** com logs
2. **Testar fluxo completo** 
3. **Integrar com Twilio** para produção
4. **Deploy em produção**
5. **Monitorar entregas**

