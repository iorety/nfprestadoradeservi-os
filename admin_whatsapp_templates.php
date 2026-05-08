<?php
require_once "includes/auth_local.php";
verificar_login();
require_once "includes/whatsapp_api.php";

$api = new EvolutionWhatsAppAPI();
$msg_ok = "";
$msg_err = "";

// ─── Processar ações POST ─────────────────────────────────────────────────
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $acao = $_POST["acao"] ?? "";

    if ($acao === "salvar_waba") {
        $waba_new = preg_replace("/[^0-9]/", "", $_POST["waba_id"] ?? "");
        $tpl_new  = preg_replace("/[^a-z0-9_]/", "", strtolower(trim($_POST["template_nome"] ?? "nf_notificacao")));
        if ($waba_new && $tpl_new) {
            $env_file = __DIR__ . "/.env";
            $conteudo = file_get_contents($env_file);
            // Atualiza ou insere WHATSAPP_WABA_ID
            if (preg_match("/^WHATSAPP_WABA_ID=/m", $conteudo)) {
                $conteudo = preg_replace("/^WHATSAPP_WABA_ID=.*/m", "WHATSAPP_WABA_ID={$waba_new}", $conteudo);
            } else {
                $conteudo .= "\nWHATSAPP_WABA_ID={$waba_new}";
            }
            // Atualiza ou insere WHATSAPP_TEMPLATE_NOTIFICACAO
            if (preg_match("/^WHATSAPP_TEMPLATE_NOTIFICACAO=/m", $conteudo)) {
                $conteudo = preg_replace("/^WHATSAPP_TEMPLATE_NOTIFICACAO=.*/m", "WHATSAPP_TEMPLATE_NOTIFICACAO={$tpl_new}", $conteudo);
            } else {
                $conteudo .= "\nWHATSAPP_TEMPLATE_NOTIFICACAO={$tpl_new}";
            }
            file_put_contents($env_file, $conteudo);
            $msg_ok = "Configurações salvas. Recarregue a página para ver as atualizações.";
            // Recarregar api com novos dados
            $api = new EvolutionWhatsAppAPI();
        } else {
            $msg_err = "Preencha o WABA ID (apenas dígitos) e o nome do template.";
        }
    }

    if ($acao === "criar_template") {
        $res = $api->criar_template_notificacao_padrao();
        if ($res["sucesso"]) {
            $msg_ok = "Template criado com sucesso! ID: " . htmlspecialchars($res["template_id"]) . " — Status: " . htmlspecialchars($res["status"]);
        } else {
            $msg_err = "Erro ao criar template: " . htmlspecialchars($res["erro"] ?? "");
        }
    }

    if ($acao === "criar_template_custom") {
        $tname = preg_replace("/[^a-z0-9_]/", "", strtolower(trim($_POST["nome"] ?? "")));
        $cat   = in_array($_POST["categoria"] ?? "", ["UTILITY","MARKETING"]) ? $_POST["categoria"] : "UTILITY";
        $corpo = trim($_POST["corpo"] ?? "");
        if ($tname && $corpo) {
            $res = $api->criar_template($tname, $cat, "pt_BR", [
                ["type"=>"BODY","text"=>$corpo,"example"=>["body_text"=>[[$corpo]]]]
            ]);
            if ($res["sucesso"]) {
                $msg_ok = "Template \"{$tname}\" criado! ID: " . htmlspecialchars($res["template_id"]);
            } else {
                $msg_err = "Erro: " . htmlspecialchars($res["erro"] ?? "");
            }
        } else {
            $msg_err = "Nome e corpo são obrigatórios.";
        }
    }

    if ($acao === "excluir_template") {
        $nome = preg_replace("/[^a-z0-9_]/", "", strtolower(trim($_POST["nome"] ?? "")));
        if ($nome) {
            $res = $api->excluir_template($nome);
            $msg_ok  = $res["sucesso"] ? "Template \"{$nome}\" excluído." : "";
            $msg_err = !$res["sucesso"] ? "Erro: " . htmlspecialchars($res["erro"] ?? "") : "";
        }
    }

    if ($acao === "teste_envio") {
        $num = preg_replace("/\D/","", $_POST["numero_teste"] ?? "");
        $txt = trim($_POST["msg_teste"] ?? "Teste de template NF Serviços.");
        if (strlen($num) >= 10) {
            $res = $api->enviar_template_notificacao($num, $txt);
            if ($res["sucesso"]) {
                $api->registrar_janela_conversa($num);
                $msg_ok = "Template enviado para {$num}! ID: " . htmlspecialchars($res["message_id"] ?? "");
            } else {
                $msg_err = "Falha: " . htmlspecialchars($res["erro"] ?? "");
            }
        } else {
            $msg_err = "Número inválido.";
        }
    }
}

// ─── Listar templates ─────────────────────────────────────────────────────
$templates_list = $api->tem_waba_id() ? $api->listar_templates() : ["sucesso"=>false,"erro"=>"Configure o WABA ID abaixo."];
$waba_id_atual  = $api->get_waba_id();
$tpl_atual      = $api->tem_template() ? "" : "";

// Ler do .env direto para mostrar no form
$env_raw = file_exists(__DIR__."/.env") ? file_get_contents(__DIR__."/.env") : "";
preg_match("/^WHATSAPP_WABA_ID=(.*)/m", $env_raw, $m_waba);
preg_match("/^WHATSAPP_TEMPLATE_NOTIFICACAO=(.*)/m", $env_raw, $m_tpl);
$form_waba = trim($m_waba[1] ?? "");
$form_tpl  = trim($m_tpl[1]  ?? "nf_notificacao");
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>WhatsApp Templates — Admin</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
</head>
<body class="bg-light">
<div class="container py-4">
<div class="d-flex align-items-center mb-4 gap-3">
  <i class="bi bi-whatsapp text-success fs-2"></i>
  <div>
    <h4 class="mb-0">Gerenciar Templates WhatsApp</h4>
    <small class="text-muted">Configuração de templates para contatos frios (fora da janela de 24h)</small>
  </div>
  <a href="admin_local.php" class="btn btn-sm btn-outline-secondary ms-auto"><i class="bi bi-arrow-left"></i> Voltar</a>
</div>

<?php if ($msg_ok): ?><div class="alert alert-success"><i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($msg_ok) ?></div><?php endif; ?>
<?php if ($msg_err): ?><div class="alert alert-danger"><i class="bi bi-exclamation-triangle me-2"></i><?= htmlspecialchars($msg_err) ?></div><?php endif; ?>

<!-- Status da API -->
<div class="card mb-4">
  <div class="card-header fw-semibold bg-success text-white"><i class="bi bi-info-circle me-2"></i>Status da Integração</div>
  <div class="card-body">
    <div class="row g-3">
      <div class="col-md-3">
        <div class="border rounded p-3 text-center">
          <div class="text-<?= $api->verificar_conexao() ? "success" : "danger" ?>"><i class="bi bi-circle-fill"></i></div>
          <div class="small mt-1">Cloud API</div>
          <div class="fw-bold"><?= $api->verificar_conexao() ? "Configurada" : "Não configurada" ?></div>
        </div>
      </div>
      <div class="col-md-3">
        <div class="border rounded p-3 text-center">
          <div class="text-<?= !empty($form_waba) ? "success" : "warning" ?>"><i class="bi bi-circle-fill"></i></div>
          <div class="small mt-1">WABA ID</div>
          <div class="fw-bold"><?= !empty($form_waba) ? "Configurado" : "Pendente" ?></div>
        </div>
      </div>
      <div class="col-md-3">
        <div class="border rounded p-3 text-center">
          <div class="text-info"><i class="bi bi-circle-fill"></i></div>
          <div class="small mt-1">Template Padrão</div>
          <div class="fw-bold"><?= htmlspecialchars($form_tpl) ?></div>
        </div>
      </div>
      <div class="col-md-3">
        <div class="border rounded p-3 text-center">
          <div class="text-<?= isset($templates_list["sucesso"]) && $templates_list["sucesso"] ? "success" : "secondary" ?>"><i class="bi bi-circle-fill"></i></div>
          <div class="small mt-1">Templates</div>
          <div class="fw-bold"><?= isset($templates_list["total"]) ? $templates_list["total"] . " encontrados" : "N/D" ?></div>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
<!-- Coluna Esquerda -->
<div class="col-md-5">

  <!-- Configurar WABA ID -->
  <div class="card mb-4">
    <div class="card-header fw-semibold"><i class="bi bi-gear me-2"></i>Configuração WABA</div>
    <div class="card-body">
      <div class="alert alert-info py-2 small mb-3">
        <i class="bi bi-lightbulb me-1"></i>
        Encontre o WABA ID em: <strong>business.facebook.com → Configurações → Contas do WhatsApp</strong>
      </div>
      <form method="POST">
        <input type="hidden" name="acao" value="salvar_waba">
        <div class="mb-3">
          <label class="form-label fw-semibold">WABA ID <small class="text-muted">(15-16 dígitos)</small></label>
          <input type="text" name="waba_id" class="form-control" placeholder="Ex: 123456789012345"
                 value="<?= htmlspecialchars($form_waba) ?>" pattern="[0-9]+" maxlength="20">
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Nome do template padrão</label>
          <input type="text" name="template_nome" class="form-control" placeholder="nf_notificacao"
                 value="<?= htmlspecialchars($form_tpl) ?>" pattern="[a-z0-9_]+">
          <div class="form-text">Apenas letras minúsculas, números e _</div>
        </div>
        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-save me-1"></i>Salvar Configuração</button>
      </form>
    </div>
  </div>

  <!-- Criar template padrão -->
  <div class="card mb-4">
    <div class="card-header fw-semibold"><i class="bi bi-plus-circle me-2"></i>Template Padrão de Notificação</div>
    <div class="card-body">
      <p class="text-muted small">
        Cria o template <strong><?= htmlspecialchars($form_tpl) ?></strong> com categoria UTILITY e um parâmetro <code>{{1}}</code>.
        Após criação, aguarde aprovação da Meta (geralmente minutos a horas).
      </p>
      <?php if (empty($form_waba)): ?>
        <div class="alert alert-warning py-2 small">Configure o WABA ID primeiro.</div>
      <?php else: ?>
        <form method="POST">
          <input type="hidden" name="acao" value="criar_template">
          <button type="submit" class="btn btn-success w-100" onclick="return confirm('Criar template padrão de notificação?')">
            <i class="bi bi-whatsapp me-1"></i>Criar template "<?= htmlspecialchars($form_tpl) ?>"
          </button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- Teste de envio -->
  <div class="card mb-4">
    <div class="card-header fw-semibold"><i class="bi bi-send me-2"></i>Teste de Envio (Template)</div>
    <div class="card-body">
      <form method="POST">
        <input type="hidden" name="acao" value="teste_envio">
        <div class="mb-2">
          <label class="form-label small">Número (com DDD, sem +55)</label>
          <input type="text" name="numero_teste" class="form-control form-control-sm" placeholder="14981852248">
        </div>
        <div class="mb-2">
          <label class="form-label small">Mensagem de teste</label>
          <textarea name="msg_teste" class="form-control form-control-sm" rows="3">Olá! 🔧 NF Serviços — Teste de template para notificação de manutenção preventiva.</textarea>
        </div>
        <button type="submit" class="btn btn-outline-success btn-sm w-100">
          <i class="bi bi-send me-1"></i>Enviar via template
        </button>
      </form>
    </div>
  </div>

</div>
<!-- Coluna Direita -->
<div class="col-md-7">

  <!-- Criar template customizado -->
  <div class="card mb-4">
    <div class="card-header fw-semibold"><i class="bi bi-pencil-square me-2"></i>Criar Template Customizado</div>
    <div class="card-body">
      <?php if (empty($form_waba)): ?>
        <div class="alert alert-warning py-2 small">Configure o WABA ID primeiro.</div>
      <?php else: ?>
      <form method="POST">
        <input type="hidden" name="acao" value="criar_template_custom">
        <div class="row g-2 mb-2">
          <div class="col-8">
            <label class="form-label small">Nome do template</label>
            <input type="text" name="nome" class="form-control form-control-sm" placeholder="meu_template_util" pattern="[a-z0-9_]+">
            <div class="form-text small">Apenas letras minúsculas, números e _</div>
          </div>
          <div class="col-4">
            <label class="form-label small">Categoria</label>
            <select name="categoria" class="form-select form-select-sm">
              <option value="UTILITY">UTILITY</option>
              <option value="MARKETING">MARKETING</option>
            </select>
          </div>
        </div>
        <div class="mb-2">
          <label class="form-label small">Corpo da mensagem <span class="text-muted">(use {{1}}, {{2}}... para parâmetros)</span></label>
          <textarea name="corpo" class="form-control form-control-sm" rows="4" placeholder="Olá {{1}}! Sua manutenção preventiva está agendada para {{2}}."></textarea>
          <div class="form-text small">Max 1024 chars. Templates UTILITY são aprovados mais rapidamente.</div>
        </div>
        <button type="submit" class="btn btn-primary btn-sm w-100">
          <i class="bi bi-plus-lg me-1"></i>Criar Template
        </button>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- Lista de templates -->
  <div class="card">
    <div class="card-header fw-semibold d-flex justify-content-between align-items-center">
      <span><i class="bi bi-list-ul me-2"></i>Templates Existentes</span>
      <?php if ($api->tem_waba_id()): ?>
        <a href="?" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i></a>
      <?php endif; ?>
    </div>
    <div class="card-body p-0">
      <?php if (!$templates_list["sucesso"]): ?>
        <div class="p-3 text-muted small"><i class="bi bi-info-circle me-1"></i><?= htmlspecialchars($templates_list["erro"] ?? "") ?></div>
      <?php elseif (empty($templates_list["templates"])): ?>
        <div class="p-3 text-muted small">Nenhum template encontrado.</div>
      <?php else: ?>
        <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead class="table-light"><tr><th>Nome</th><th>Categoria</th><th>Status</th><th>Idioma</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($templates_list["templates"] as $tpl): ?>
            <?php
              $status_class = match($tpl["status"] ?? "") {
                "APPROVED" => "success", "PENDING","IN_APPEAL" => "warning", "REJECTED","DISABLED","PAUSED" => "danger", default => "secondary"
              };
            ?>
            <tr>
              <td><code class="small"><?= htmlspecialchars($tpl["name"]) ?></code></td>
              <td><span class="badge bg-secondary"><?= htmlspecialchars($tpl["category"] ?? "") ?></span></td>
              <td><span class="badge bg-<?= $status_class ?>"><?= htmlspecialchars($tpl["status"] ?? "") ?></span></td>
              <td class="text-muted small"><?= htmlspecialchars($tpl["language"] ?? "") ?></td>
              <td>
                <form method="POST" class="d-inline" onsubmit="return confirm('Excluir template <?= htmlspecialchars($tpl["name"]) ?>?')">
                  <input type="hidden" name="acao" value="excluir_template">
                  <input type="hidden" name="nome" value="<?= htmlspecialchars($tpl["name"]) ?>">
                  <button class="btn btn-sm btn-outline-danger py-0 px-1"><i class="bi bi-trash"></i></button>
                </form>
              </td>
            </tr>
            <?php if (!empty($tpl["components"])): ?>
              <?php foreach ($tpl["components"] as $comp): ?>
                <?php if ($comp["type"] === "BODY"): ?>
                  <tr class="table-light">
                    <td colspan="5" class="small text-muted ps-4 py-1">
                      <i class="bi bi-chat-text me-1"></i><?= htmlspecialchars(mb_substr($comp["text"] ?? "", 0, 120)) ?>
                    </td>
                  </tr>
                <?php endif; ?>
              <?php endforeach; ?>
            <?php endif; ?>
          <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Instrução para contatos frios -->
  <div class="card mt-4 border-primary">
    <div class="card-header bg-primary text-white fw-semibold"><i class="bi bi-lightbulb me-2"></i>Como funciona para contatos frios</div>
    <div class="card-body small">
      <ol class="mb-0">
        <li>Configure o <strong>WABA ID</strong> acima e salve.</li>
        <li>Clique em <strong>Criar template padrão</strong> — o template é enviado à Meta para aprovação.</li>
        <li>Após aprovação (normalmente minutos a horas), o template fica disponível.</li>
        <li>A partir daí, qualquer notificação para número sem interação nas últimas 24h usará automaticamente o template aprovado.</li>
        <li>Números que já tiveram conversa recente continuam recebendo texto livre.</li>
      </ol>
    </div>
  </div>

</div>
</div>
</div>
</body>
</html>