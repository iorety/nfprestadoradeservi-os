# 📱 API WhatsApp - Documentação Completa

## 🎯 Visão Geral

API REST para enviar notificações via WhatsApp para clientes cadastrados usando Evolution API.

**Status:** ✅ Pronto para uso  
**Ambiente:** Evolution API em 140.238.191.49:8080  
**Autenticação:** Não requerida (local)

---

## 🚀 Quick Start

### 1. Enviar Mensagem para um Cliente

```bash
curl -X POST http://localhost/sistema_chamados/api/whatsapp.php/enviar \
  -H "Content-Type: application/json" \
  -d '{
    "numero": "11987654321",
    "mensagem": "✅ Sua solicitação foi registrada!",
    "tipo": "criacao"
  }'
```

**Resposta:**
```json
{
  "sucesso": true,
  "numero": "11987654321",
  "message_id": "wamid.xx...",
  "erro": null,
  "timestamp": "2026-04-12 10:30:00"
}
```

### 2. Enviar para Múltiplos Clientes (Lote)

```bash
curl -X POST http://localhost/sistema_chamados/api/whatsapp.php/enviar-lote \
  -H "Content-Type: application/json" \
  -d '{
    "tipo": "criacao",
    "mensagem": "✅ Sistema de notificações ativado!",
    "clientes": [
      {"numero": "11987654321", "nome": "João"},
      {"numero": "11987654322", "nome": "Maria"},
      {"numero": "11987654323", "nome": "Pedro"}
    ]
  }'
```

**Resposta:**
```json
{
  "sucesso": true,
  "resumo": {
    "total": 3,
    "sucesso": 3,
    "falha": 0,
    "taxa": "100%"
  },
  "detalhes": [
    {"numero": "11987654321", "sucesso": true, "message_id": "wamid.xx..."},
    {"numero": "11987654322", "sucesso": true, "message_id": "wamid.xx..."},
    {"numero": "11987654323", "sucesso": true, "message_id": "wamid.xx..."}
  ],
  "timestamp": "2026-04-12 10:30:00"
}
```

---

## 📚 Referência Completa de Endpoints

### POST `/api/whatsapp.php/enviar`

**Enviar mensagem para um cliente**

#### Request Body
```json
{
  "numero": "11987654321",           // Obrigatório
  "mensagem": "Texto da notificação", // Obrigatório
  "tipo": "criacao",                 // Opcional: criacao|aceite|concluido|outros
  "media_url": null                  // Opcional: URL da mídia (imagem, documento)
}
```

#### Response (200 OK)
```json
{
  "sucesso": true,
  "numero": "11987654321",
  "message_id": "wamid.xxx",
  "erro": null,
  "timestamp": "2026-04-12 10:30:00"
}
```

#### Response (400 Bad Request)
```json
{
  "sucesso": false,
  "numero": "11987654321",
  "message_id": null,
  "erro": "Número inválido: 123",
  "timestamp": "2026-04-12 10:30:00"
}
```

---

### POST `/api/whatsapp.php/enviar-lote`

**Enviar mensagens para múltiplos clientes**

#### Request Body
```json
{
  "clientes": [
    {"numero": "11987654321", "nome": "João", "mensagem": "Msg customizada 1"},
    {"numero": "11987654322", "nome": "Maria"},
    "11987654323"  // Também aceita apenas o número
  ],
  "mensagem": "Mensagem padrão",     // Usado se cliente não tiver uma específica
  "tipo": "criacao"                  // Opcional: para categorização no histórico
}
```

#### Response (200 OK)
```json
{
  "sucesso": true,
  "resumo": {
    "total": 3,
    "sucesso": 2,
    "falha": 1,
    "taxa": "66.67%"
  },
  "detalhes": [
    {
      "numero": "11987654321",
      "sucesso": true,
      "message_id": "wamid.xxx",
      "erro": null
    },
    {
      "numero": "11987654322",
      "sucesso": true,
      "message_id": "wamid.yyy",
      "erro": null
    },
    {
      "numero": "11987654323",
      "sucesso": false,
      "message_id": null,
      "erro": "Número inválido"
    }
  ],
  "timestamp": "2026-04-12 10:30:00"
}
```

---

### GET `/api/whatsapp.php/historico`

**Obter histórico de mensagens enviadas**

#### Query Parameters
```
numero=11987654321  // Opcional: filtrar por número
dias=7             // Opcional: últimos N dias (padrão: 7)
```

#### Example
```bash
curl "http://localhost/sistema_chamados/api/whatsapp.php/historico?numero=11987654321&dias=30"
```

#### Response (200 OK)
```json
{
  "sucesso": true,
  "total": 5,
  "filtro": {
    "numero": "11987654321",
    "dias": 30
  },
  "envios": [
    {
      "timestamp": "2026-04-12 10:30:00",
      "numero": "11987654321",
      "mensagem": "✅ Solicitação registrada...",
      "tipo": "criacao",
      "sucesso": 1,
      "message_id": "wamid.xxx",
      "erro": null,
      "tentativas": 1
    },
    {
      "timestamp": "2026-04-11 15:45:00",
      "numero": "11987654321",
      "mensagem": "🚀 Seu atendimento...",
      "tipo": "aceite",
      "sucesso": 1,
      "message_id": "wamid.yyy",
      "erro": null,
      "tentativas": 1
    }
  ]
}
```

---

### GET `/api/whatsapp.php/estatisticas`

**Obter estatísticas de envios**

#### Query Parameters
```
dias=7  // Opcional: últimos N dias (padrão: 7)
```

#### Example
```bash
curl "http://localhost/sistema_chamados/api/whatsapp.php/estatisticas?dias=30"
```

#### Response (200 OK)
```json
{
  "sucesso": true,
  "estatisticas": {
    "periodo": "7 dias",
    "total": 150,
    "sucesso": 148,
    "falha": 2,
    "taxa_sucesso": "98.67%",
    "por_tipo": {
      "criacao": 50,
      "aceite": 48,
      "concluido": 50,
      "outros": 2
    }
  }
}
```

---

### GET `/api/whatsapp.php/conexao`

**Verificar status da conexão com Evolution API**

#### Example
```bash
curl "http://localhost/sistema_chamados/api/whatsapp.php/conexao"
```

#### Response (200 OK - Conectado)
```json
{
  "sucesso": true,
  "conectado": true,
  "status": "Pronto para enviar",
  "timestamp": "2026-04-12 10:30:00"
}
```

#### Response (200 OK - Desconectado)
```json
{
  "sucesso": true,
  "conectado": false,
  "status": "Desconectado",
  "timestamp": "2026-04-12 10:30:00"
}
```

---

### GET `/api/whatsapp.php/logs`

**Obter logs de operação da API**

#### Query Parameters
```
linhas=50  // Opcional: últimas N linhas de log
```

#### Example
```bash
curl "http://localhost/sistema_chamados/api/whatsapp.php/logs?linhas=100"
```

#### Response (200 OK)
```json
{
  "sucesso": true,
  "total": 45,
  "logs": [
    "[2026-04-12 10:30:00] 📤 Tentando enviar para 11987654321",
    "[2026-04-12 10:30:00] 🔄 Tentativa 1/3",
    "[2026-04-12 10:30:01] ✅ Mensagem enviada com sucesso para 11987654321",
    "[2026-04-12 10:30:02] 📤 Tentando enviar para 11987654322",
    "[2026-04-12 10:30:02] ❌ Número inválido: 123"
  ]
}
```

---

## 💻 Integração com PHP

### Exemplo 1: Usar no Sistema de Notificações

```php
<?php
// Incluir arquivo de integração
require_once 'includes/notificacoes_whatsapp_clientes.php';

// Ao criar um novo chamado/solicitação:
$numero_cliente = '11987654321';
$dados_chamado = [
    'protocolo' => 'NSH-2026-0001',
    'rua' => 'Rua das Flores',
    'numero_ponto' => '100',
    'descricao' => 'Poste apagado',
    'email' => 'cliente@email.com'
];

// Construir mensagem
$mensagem = construir_mensagem_notificacao('criacao', $dados_chamado);

// Enviar
$resultado = enviar_notificacao_whatsapp_cliente(
    $numero_cliente, 
    $mensagem,
    'João da Silva',
    123456  // ID do cliente (opcional)
);

if ($resultado['sucesso']) {
    echo "✅ Notificação enviada!";
} else {
    echo "❌ Erro: " . $resultado['erro'];
}
?>
```

### Exemplo 2: Enviar em Lote

```php
<?php
require_once 'includes/notificacoes_whatsapp_clientes.php';

// Array com clientes cadastrados
$clientes = [
    ['numero' => '11987654321', 'nome' => 'João', 'id' => 1],
    ['numero' => '11987654322', 'nome' => 'Maria', 'id' => 2],
    ['numero' => '11987654323', 'nome' => 'Pedro', 'id' => 3],
];

$mensagem = "📬 Notificação importante sobre seu atendimento!";

// Enviar para todos
$resumo = enviar_notificacao_whatsapp_lote(
    $clientes,
    $mensagem,
    'Notificacao_Importante_2026_04'
);

echo "Total: " . $resumo['total'] . "\n";
echo "Sucesso: " . $resumo['sucesso'] . "\n";
echo "Falha: " . $resumo['falha'] . "\n";
echo "Taxa: " . $resumo['taxa_sucesso'] . "\n";
?>
```

### Exemplo 3: Integrar com Banco de Dados

```php
<?php
require_once 'includes/notificacoes_whatsapp_clientes.php';

// Obter clientes do banco de dados (exemplo com MySQL)
$mysqli = new mysqli('localhost', 'user', 'pass', 'database');
$resultado = $mysqli->query("SELECT id, nome, telefone FROM clientes WHERE ativo = 1");

$clientes = [];
while ($row = $resultado->fetch_assoc()) {
    $clientes[] = [
        'id' => $row['id'],
        'nome' => $row['nome'],
        'numero' => $row['telefone']
    ];
}

// Enviar notificação em lote
$resumo = enviar_notificacao_whatsapp_lote(
    $clientes,
    "✅ Sua solicitação foi recebida!",
    "Campanha_Notificacao_Abril_2026"
);

var_dump($resumo);
?>
```

### Exemplo 4: Histórico de Notificações

```php
<?php
require_once 'includes/notificacoes_whatsapp_clientes.php';

// Obter histórico de um cliente
$numero = '11987654321';
$historico = obter_notificacoes_cliente($numero, 30);

foreach ($historico as $notif) {
    echo sprintf(
        "%s - %s | Sucesso: %s\n",
        $notif['timestamp'],
        $notif['tipo'],
        $notif['sucesso'] ? '✅' : '❌'
    );
}

// Obter estatísticas gerais
$stats = obter_stats_notificacoes_whatsapp(7);
echo "Taxa de sucesso: " . $stats['taxa_sucesso'];
?>
```

---

## 🔧 Configuração

### Alterar URL da Evolution API

```php
// No arquivo includes/whatsapp_api.php
$whatsapp = new EvolutionWhatsAppAPI();
$whatsapp->set_api_url('http://seu-servidor:8080');
$whatsapp->set_instance_name('sua-instancia');
$whatsapp->set_max_retries(5);
$whatsapp->set_timeout(60);
```

### Dados de Entrada Suportados

#### Formatos de Número
- ✅ `11987654321` (sem formatação)
- ✅ `(11) 98765-4321` (com parênteses)
- ✅ `11 98765-4321` (com espaços)
- ✅ `+55 11 98765-4321` (com código país)
- ✅ `+5511987654321` (código país sem formatação)

Todos serão automaticamente normalizados para `5511987654321`

---

## 📊 Armazenamento de Dados

### Histórico de Notificações WhatsApp
```
data/whatsapp_clientes_historico.json
```
Registra todas as notificações enviadas com:
- Timestamp
- Número
- Nome do cliente
- ID do cliente
- Tipo (criacao, aceite, concluido, outros)
- Status (sucesso/falha)
- Camada de lote (campanha)

### Logs da API
```
data/whatsapp_api.log
```
Registro detalhado de operações para debug

### Arquivo de Envios
```
data/whatsapp_envios.json
```
Índice de mensagens com IDs para rastreamento

---

## ⚠️ Tratamento de Erros

### Códigos de Erro Comuns

| Erro | Causa | Solução |
|------|-------|---------|
| "Número inválido" | Formato incorreto | Verifique formatação do número |
| "Evolution API não está acessível" | Servidor offline | Verifique 140.238.191.49:8080 |
| "HTTP 401" | Não autenticado | Verifique token da Evolution API |
| "HTTP 500" | Erro interno | Verifique logs da Evolution API |
| "Falha após N tentativas" | Muitas tentativas falharam | Verifique conectividade |

### Retry Automático

- ✅ 3 tentativas por padrão (configurável)
- ✅ Aguarda 2 segundos entre tentativas
- ✅ Força IPv4 para evitar problemas com DNS
- ✅ Timeout de 30 segundos por tentativa

---

## 🧪 Teste Rápido

### Verificar Conexão

```bash
curl "http://localhost/sistema_chamados/api/whatsapp.php/conexao"
```

### Enviar Mensagem de Teste

```bash
curl -X POST "http://localhost/sistema_chamados/api/whatsapp.php/enviar" \
  -H "Content-Type: application/json" \
  -d '{
    "numero": "11987654321",
    "mensagem": "🧪 Teste de notificação - API WhatsApp",
    "tipo": "outros"
  }'
```

### Verificar Logs

```bash
curl "http://localhost/sistema_chamados/api/whatsapp.php/logs?linhas=20"
```

---

## 📝 Notas Importantes

1. **IPv4 Forçado**: API força IPv4 para evitar problemas com DNS da Evolution API
2. **Taxa Limite**: Envios em lote aguardam 500ms entre mensagens para não sobrecarregar
3. **Armazenamento**: Mantém histórico de últimos 1000 registros (automático)
4. **Sem Autenticação**: API local pode ser protegida com Apache/.htaccess se necessário
5. **Timeout**: 30 segundos por tentativa (aumentar se necessário)

---

## 🚀 Próximos Passos

1. **Integrar com Iluminação Pública**
   ```php
   require_once 'includes/notificacoes_whatsapp_clientes.php';
   enviar_notificacao_whatsapp_cliente($numero, $mensagem);
   ```

2. **Dashboard de Estatísticas**
   - Criar página que consulta `/api/whatsapp.php/estatisticas`
   - Mostrar taxa de entrega, volume mensal, etc.

3. **Webhook de Confirmação**
   - Implementar endpoint para receber confirmação de entrega da Evolution API
   - Atualizar status de mensagem no histórico

4. **Campanha em Lote**
   - Criar interface para selecionar clientes e enviar campanha
   - Salvar templates de mensagens

---

## 📞 Suporte

Para dúvidas ou problemas:
1. Verificar logs em `/data/whatsapp_api.log`
2. Testar conexão: `GET /api/whatsapp.php/conexao`
3. Verificar histórico: `GET /api/whatsapp.php/historico`

