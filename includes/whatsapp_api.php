<?php
/**
 * WhatsApp Cloud API - Meta Official
 *
 * Envia notificacoes via WhatsApp usando a API oficial da Meta (Cloud API).
 * Suporta mensagens de texto livre (dentro da janela de 24h) e templates
 * aprovados (para contatos frios / fora da janela de 24h).
 */

class EvolutionWhatsAppAPI {

    private $phone_number_id;
    private $access_token;
    private $waba_id;
    private $template_notificacao;
    private $api_version = "v21.0";
    private $numero_admin;
    private $notificar_admin;
    private $max_retries = 3;
    private $timeout = 30;
    private $log_file       = __DIR__ . "/../data/whatsapp_api.log";
    private $conversas_file = __DIR__ . "/../data/whatsapp_conversas.json";

    public function __construct() { $this->carregar_config(); }

    private function carregar_config() {
        $env_file = __DIR__ . "/../.env";
        $env = [];
        if (file_exists($env_file)) {
            foreach (file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linha) {
                if (strpos(trim($linha), "#") === 0 || strpos($linha, "=") === false) continue;
                list($chave, $valor) = explode("=", $linha, 2);
                $env[trim($chave)] = trim($valor);
            }
        }
        $this->phone_number_id     = $env["WHATSAPP_PHONE_NUMBER_ID"]     ?? "";
        $this->access_token        = $env["WHATSAPP_ACCESS_TOKEN"]         ?? "";
        $this->waba_id             = $env["WHATSAPP_WABA_ID"]              ?? "";
        $this->template_notificacao= $env["WHATSAPP_TEMPLATE_NOTIFICACAO"] ?? "nf_notificacao";
        $this->numero_admin        = $env["WHATSAPP_NUMERO_ADMIN"]         ?? "5566984200403";
        $this->notificar_admin     = ($env["WHATSAPP_NOTIFICAR_ADMIN"]     ?? "true") === "true";
    }

    public function get_numero_admin()    { return $this->numero_admin; }
    public function get_waba_id()         { return $this->waba_id; }
    public function tem_waba_id()         { return !empty($this->waba_id); }
    public function tem_template()        { return !empty($this->template_notificacao); }

    public function notificar_admin($mensagem, $media_url = null) {
        if (!$this->notificar_admin) {
            $this->log("Admin notif desativada");
            return ["sucesso" => false, "erro" => "Notificacao ao admin desativada"];
        }
        return $this->enviar_mensagem($this->numero_admin, $mensagem, $media_url, true);
    }

    public function enviar_mensagem($numero, $mensagem, $media_url = null, $usar_fallback = true) {
        $mensagem = str_replace("[Ser_nome]", "\n", $mensagem);
        $numero   = $this->sanitizar_numero($numero);
        if (!$this->validar_numero($numero)) {
            $this->log("Numero invalido: {$numero}");
            return ["sucesso" => false, "erro" => "Numero invalido: {$numero}"];
        }
        if (empty($this->phone_number_id) || empty($this->access_token)) {
            $this->log("API nao configurada, fallback wa.me");
            return $usar_fallback ? $this->gerar_link_whatsapp_fallback($numero, $mensagem)
                                  : ["sucesso" => false, "erro" => "Cloud API nao configurada"];
        }
        if (!$this->esta_na_janela_24h($numero)) {
            $this->log("Contato frio {$numero} - tentando template nf_notificacao");
            $r = $this->enviar_template_notificacao($numero, $mensagem);
            if ($r["sucesso"]) {
                // NAO registrar janela: template enviado pelo BIZ NAO abre janela 24h
                // Janela so abre quando o usuario responde (via webhook)
                return $r;
            }
            $this->log("nf_notificacao falhou: " . ($r["erro"] ?? "?") . " - tentando atualizacao_chamado");
            // Fallback: template aprovado atualizacao_chamado
            $titulo = mb_substr(preg_replace('/\n.*$/s', '', $mensagem), 0, 60) ?: 'Notificacao';
            $quando = date('d/m/Y H:i');
            $obs    = mb_substr(trim(preg_replace('/[\n\r\t]+/', ' ', strip_tags($mensagem))), 0, 200);
            $r2 = $this->enviar_lembrete_agenda($numero, $titulo, $quando, $obs);
            if ($r2["sucesso"]) {
                $this->log("Fallback atualizacao_chamado OK para {$numero}");
                // NAO registrar janela: template nao abre janela
                return $r2;
            }
            $this->log("Todos os templates falharam para {$numero}: " . ($r2["erro"] ?? "?"));
            return ["sucesso" => false, "erro" => "Contato fora da janela 24h e todos os templates falharam"];
        }
        $this->log("Texto livre para {$numero}");
        $resultado = $this->enviar_com_curl($numero, $mensagem, $media_url);
        if ($resultado["sucesso"]) { return $resultado; }
        for ($t = 2; $t <= $this->max_retries; $t++) {
            sleep(2);
            $resultado = $this->enviar_com_curl($numero, $mensagem, $media_url);
            if ($resultado["sucesso"]) { return $resultado; }
        }
        return ["sucesso" => false, "erro" => "Falha apos {$this->max_retries} tentativas"];
    }

    public function esta_na_janela_24h($numero) {
        $numero   = $this->sanitizar_numero($numero);
        $conversas = $this->carregar_conversas();
        if (!isset($conversas[$numero])) return false;
        return (time() - strtotime($conversas[$numero])) < 86400;
    }

    public function registrar_janela_conversa($numero) {
        $numero   = $this->sanitizar_numero($numero);
        $conversas = $this->carregar_conversas();
        $conversas[$numero] = date("Y-m-d H:i:s");
        $this->salvar_conversas($conversas);
    }

    private function carregar_conversas() {
        if (!file_exists($this->conversas_file)) return [];
        return json_decode(file_get_contents($this->conversas_file), true) ?? [];
    }

    private function salvar_conversas($conversas) {
        $limite = date("Y-m-d H:i:s", time() - 172800);
        foreach ($conversas as $num => $ts) { if ($ts < $limite) unset($conversas[$num]); }
        $dir = dirname($this->conversas_file);
        if (!is_dir($dir)) mkdir($dir, 0777, true);
        file_put_contents($this->conversas_file, json_encode($conversas, JSON_PRETTY_PRINT));
    }

    public function enviar_template_notificacao($numero, $mensagem = "") {
        if (empty($this->template_notificacao)) {
            return ["sucesso" => false, "erro" => "Template nao configurado (WHATSAPP_TEMPLATE_NOTIFICACAO no .env)"];
        }
        // Meta proibe \n, \t e mais de 4 espacos consecutivos em parametros de template
        $texto = trim(preg_replace('/\s+/', ' ', strip_tags($mensagem)));
        $texto = mb_substr($texto, 0, 1024);
        return $this->enviar_template($numero, $this->template_notificacao, "pt_BR", [
            ["type" => "body", "parameters" => [["type" => "text", "text" => $texto]]]
        ]);
    }

    /**
     * Envia lembrete de agenda usando template aprovado 'atualizacao_chamado'.
     * Funciona para contatos frios (sem janela 24h) pois usa template da Meta.
     * Parametros: {{1}}=titulo, {{2}}=quando, {{3}}=observacao
     */
    public function enviar_lembrete_agenda($numero, $titulo, $quando, $obs = "") {
        $numero = $this->sanitizar_numero($numero);
        if (!$this->validar_numero($numero)) {
            $this->log("enviar_lembrete_agenda: numero invalido {$numero}");
            return ["sucesso" => false, "erro" => "Numero invalido: {$numero}"];
        }
        $obs_texto = !empty($obs) ? mb_substr($obs, 0, 200) : "Verifique sua agenda.";
        $resultado = $this->enviar_template($numero, "atualizacao_chamado", "pt_BR", [[
            "type" => "body",
            "parameters" => [
                ["type" => "text", "text" => mb_substr($titulo, 0, 60)],
                ["type" => "text", "text" => mb_substr($quando, 0, 60)],
                ["type" => "text", "text" => $obs_texto]
            ]
        ]]);
        // NAO registrar janela: template enviado pelo BIZ NAO abre janela 24h.
        // Janela so abre quando o usuario responde (registrado via webhook).
        return $resultado;
    }

    public function verificar_conexao() {
        return !empty($this->phone_number_id) && !empty($this->access_token);
    }

    public function verificar_conexao_real() {
        $url = "https://graph.facebook.com/{$this->api_version}/{$this->phone_number_id}";
        $ch  = curl_init();
        curl_setopt_array($ch, [CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ["Authorization: Bearer " . $this->access_token]]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code === 200;
    }

    private function enviar_com_curl($numero, $mensagem, $media_url = null) {
        $url = "https://graph.facebook.com/{$this->api_version}/{$this->phone_number_id}/messages";
        $payload = $media_url
            ? ["messaging_product"=>"whatsapp","to"=>$numero,"type"=>"image","image"=>["link"=>$media_url,"caption"=>$mensagem]]
            : ["messaging_product"=>"whatsapp","to"=>$numero,"type"=>"text","text"=>["body"=>$mensagem]];
        $ch = curl_init();
        curl_setopt_array($ch, [CURLOPT_URL=>$url, CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_TIMEOUT=>$this->timeout, CURLOPT_POST=>true,
            CURLOPT_POSTFIELDS=>json_encode($payload),
            CURLOPT_HTTPHEADER=>["Content-Type: application/json","Authorization: Bearer ".$this->access_token]]);
        $resp = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $cerr = curl_error($ch); curl_close($ch);
        if ($resp === false) return ["sucesso"=>false,"erro"=>"cURL: {$cerr}","http_code"=>0];
        $this->log("HTTP {$code}: {$resp}");
        if ($code >= 200 && $code < 300) {
            $d = json_decode($resp, true);
            return ["sucesso"=>true,"message_id"=>$d["messages"][0]["id"]??null,"timestamp"=>date("Y-m-d H:i:s"),"http_code"=>$code];
        }
        $e = json_decode($resp, true);
        return ["sucesso"=>false,"erro"=>"HTTP {$code}: ".($e["error"]["message"]??$resp),"http_code"=>$code];
    }

    public function enviar_template($numero, $template_name, $language = "pt_BR", $components = []) {
        $this->log("Template {$template_name} para {$numero}");
        $numero = $this->sanitizar_numero($numero);
        if (!$this->validar_numero($numero)) return ["sucesso"=>false,"erro"=>"Numero invalido: {$numero}"];
        if (!$this->verificar_conexao()) return ["sucesso"=>false,"erro"=>"Cloud API nao configurada"];
        $url = "https://graph.facebook.com/{$this->api_version}/{$this->phone_number_id}/messages";
        $payload = ["messaging_product"=>"whatsapp","to"=>$numero,"type"=>"template",
            "template"=>["name"=>$template_name,"language"=>["code"=>$language]]];
        if (!empty($components)) $payload["template"]["components"] = $components;
        $ch = curl_init();
        curl_setopt_array($ch, [CURLOPT_URL=>$url, CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_TIMEOUT=>$this->timeout, CURLOPT_POST=>true,
            CURLOPT_POSTFIELDS=>json_encode($payload),
            CURLOPT_HTTPHEADER=>["Content-Type: application/json","Authorization: Bearer ".$this->access_token]]);
        $resp = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $cerr = curl_error($ch); curl_close($ch);
        if ($resp === false) return ["sucesso"=>false,"erro"=>"cURL: {$cerr}"];
        $this->log("Template HTTP {$code}: {$resp}");
        if ($code >= 200 && $code < 300) {
            $d = json_decode($resp, true);
            return ["sucesso"=>true,"message_id"=>$d["messages"][0]["id"]??null,"timestamp"=>date("Y-m-d H:i:s"),"http_code"=>$code];
        }
        $e = json_decode($resp, true);
        // Template PENDING or not yet approved (error 132001)
        if (($e["error"]["code"] ?? 0) === 132001) {
            $nome = $template_name;
            return ["sucesso"=>false,"erro"=>"Template '{$nome}' ainda nao foi aprovado pela Meta. Aguarde a aprovacao ou use outro template aprovado.","pendente"=>true,"http_code"=>$code];
        }
        return ["sucesso"=>false,"erro"=>"HTTP {$code}: ".($e["error"]["message"]??$resp),"http_code"=>$code];
    }

    public function obter_status_template($nome) {
        if (empty($this->waba_id)) return null;
        $url = "https://graph.facebook.com/{$this->api_version}/{$this->waba_id}/message_templates?name_or_id=".urlencode($nome)."&fields=name,status,language";
        $ch = curl_init();
        curl_setopt_array($ch, [CURLOPT_URL=>$url, CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_TIMEOUT=>10, CURLOPT_HTTPHEADER=>["Authorization: Bearer ".$this->access_token]]);
        $resp = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($resp === false || $code !== 200) return null;
        $d = json_decode($resp, true);
        foreach ($d["data"] ?? [] as $t) {
            if ($t["name"] === $nome) return $t["status"] ?? null;
        }
        return null;
    }

    public function listar_templates($limite = 100) {
        if (empty($this->waba_id)) return ["sucesso"=>false,"erro"=>"WABA ID nao configurado (WHATSAPP_WABA_ID no .env)"];
        $url = "https://graph.facebook.com/{$this->api_version}/{$this->waba_id}/message_templates?limit={$limite}";
        $ch = curl_init();
        curl_setopt_array($ch, [CURLOPT_URL=>$url, CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_TIMEOUT=>15, CURLOPT_HTTPHEADER=>["Authorization: Bearer ".$this->access_token]]);
        $resp = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $d = json_decode($resp, true);
        if ($code === 200 && isset($d["data"])) return ["sucesso"=>true,"templates"=>$d["data"],"total"=>count($d["data"])];
        return ["sucesso"=>false,"erro"=>"HTTP {$code}: ".($d["error"]["message"]??$resp)];
    }

    public function criar_template($name, $category, $language, $components) {
        if (empty($this->waba_id)) return ["sucesso"=>false,"erro"=>"WABA ID nao configurado (WHATSAPP_WABA_ID no .env)"];
        $url = "https://graph.facebook.com/{$this->api_version}/{$this->waba_id}/message_templates";
        $payload = ["name"=>$name,"category"=>$category,"language"=>$language,"components"=>$components,"allow_category_change"=>true];
        $ch = curl_init();
        curl_setopt_array($ch, [CURLOPT_URL=>$url, CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_TIMEOUT=>30, CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($payload),
            CURLOPT_FOLLOWLOCATION=>true,
            CURLOPT_HTTPHEADER=>["Content-Type: application/json","Authorization: Bearer ".$this->access_token]]);
        $resp = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $cerr = curl_error($ch); curl_close($ch);
        if ($resp === false) return ["sucesso"=>false,"erro"=>"cURL: {$cerr}","http_code"=>0];
        $d = json_decode($resp, true);
        $this->log("Criar template {$name} HTTP {$code}: {$resp}");
        if (($code === 200 || $code === 201) && isset($d["id"])) return ["sucesso"=>true,"template_id"=>$d["id"],"status"=>$d["status"]??"PENDING"];
        // Template already exists (subcode 2388024) - treat as success, just pending approval
        if (isset($d["error"]["error_subcode"]) && $d["error"]["error_subcode"] === 2388024) {
            return ["sucesso"=>true,"template_id"=>null,"status"=>"PENDING","aviso"=>"Template ja existe e esta aguardando aprovacao da Meta."];
        }
        return ["sucesso"=>false,"erro"=>"HTTP {$code}: ".($d["error"]["error_user_msg"]??$d["error"]["message"]??$resp),"http_code"=>$code];
    }

    public function criar_template_notificacao_padrao() {
        $nome = $this->template_notificacao ?: "nf_notificacao";
        return $this->criar_template($nome, "UTILITY", "pt_BR", [
            ["type"=>"BODY","text"=>"Ola! NF Servicos informa: {{1}}. Em caso de duvidas, entre em contato conosco.","example"=>["body_text"=>[["Manutencao preventiva agendada para seu equipamento. Por favor, confirme o horario."]]]]
        ]);
    }

    public function excluir_template($nome) {
        if (empty($this->waba_id)) return ["sucesso"=>false,"erro"=>"WABA ID nao configurado"];
        $url = "https://graph.facebook.com/{$this->api_version}/{$this->waba_id}/message_templates?name={$nome}";
        $ch = curl_init();
        curl_setopt_array($ch, [CURLOPT_URL=>$url, CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_TIMEOUT=>10, CURLOPT_CUSTOMREQUEST=>"DELETE",
            CURLOPT_HTTPHEADER=>["Authorization: Bearer ".$this->access_token]]);
        $resp = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $d = json_decode($resp, true);
        if ($code === 200 && ($d["success"]??false)) return ["sucesso"=>true];
        return ["sucesso"=>false,"erro"=>"HTTP {$code}: ".($d["error"]["message"]??$resp)];
    }

    private function sanitizar_numero($numero) {
        $numero = preg_replace("/[^0-9+]/", "", $numero);
        if (strpos($numero, "+55") === 0) $numero = substr($numero, 1);
        elseif (strpos($numero, "+") === 0) $numero = ltrim($numero, "+");
        if (strpos($numero, "55") !== 0) $numero = "55" . $numero;
        // Normalização BR: garante o 9 no celular (DDD + 9 + 8 dígitos = 13 com 55)
        // Se vier sem o 9 (12 com 55) e for celular (1º dígito 6,7,8,9), insere o 9
        if (strlen($numero) === 12 && strpos($numero, "55") === 0) {
            $sem55 = substr($numero, 2); // 10 dígitos: DDD + 8
            if (isset($sem55[2]) && in_array($sem55[2], ['6','7','8','9'], true)) {
                $numero = "55" . substr($sem55, 0, 2) . "9" . substr($sem55, 2);
            }
        }
        return $numero;
    }

    private function validar_numero($numero) {
        if (!preg_match("/^\d+$/", $numero)) return false;
        $sem = strpos($numero, "55") === 0 ? substr($numero, 2) : $numero;
        return strlen($sem) >= 10 && strlen($sem) <= 11;
    }

    public function registrar_envio($numero, $mensagem, $resultado, $tipo_notificacao = "outros") {
        $r = ["timestamp"=>date("Y-m-d H:i:s"),"numero"=>$numero,"mensagem"=>mb_substr($mensagem,0,100),
              "tipo"=>$tipo_notificacao,"sucesso"=>$resultado["sucesso"]?1:0,
              "message_id"=>$resultado["message_id"]??null,"erro"=>$resultado["erro"]??null];
        $arquivo = __DIR__ . "/../data/whatsapp_envios.json";
        $envios = file_exists($arquivo) ? (json_decode(file_get_contents($arquivo), true) ?? []) : [];
        $envios[] = $r;
        $dir = dirname($arquivo);
        if (!is_dir($dir)) mkdir($dir, 0777, true);
        file_put_contents($arquivo, json_encode($envios, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return true;
    }

    public function obter_historico($numero = null, $dias = 7) {
        $arquivo = __DIR__ . "/../data/whatsapp_envios.json";
        if (!file_exists($arquivo)) return [];
        $envios = json_decode(file_get_contents($arquivo), true) ?? [];
        if ($numero) {
            $numero = $this->sanitizar_numero($numero);
            $envios = array_values(array_filter($envios, fn($e) => strpos($e["numero"], substr($numero,-11)) !== false));
        }
        $lim = date("Y-m-d", strtotime("-{$dias} days")) . " 00:00:00";
        $envios = array_values(array_filter($envios, fn($e) => $e["timestamp"] >= $lim));
        usort($envios, fn($a,$b) => strtotime($b["timestamp"]) - strtotime($a["timestamp"]));
        return $envios;
    }

    public function obter_estatisticas($dias = 7) {
        $h = $this->obter_historico(null, $dias); $total = count($h);
        $suc = count(array_filter($h, fn($e) => $e["sucesso"] === 1));
        $por_tipo = [];
        foreach ($h as $e) $por_tipo[$e["tipo"]] = ($por_tipo[$e["tipo"]] ?? 0) + 1;
        return ["periodo"=>"{$dias} dias","total"=>$total,"sucesso"=>$suc,"falha"=>$total-$suc,
                "taxa_sucesso"=>($total>0?round($suc/$total*100,2):0)."%","por_tipo"=>$por_tipo];
    }

    private function log($mensagem) {
        $dir = dirname($this->log_file);
        if (!is_dir($dir)) mkdir($dir, 0777, true);
        file_put_contents($this->log_file, "[".date("Y-m-d H:i:s")."] {$mensagem}\n", FILE_APPEND);
    }

    public function obter_logs($linhas = 50) {
        if (!file_exists($this->log_file)) return [];
        return array_slice(array_filter(explode("\n", file_get_contents($this->log_file))), -$linhas);
    }

    private function gerar_link_whatsapp_fallback($numero, $mensagem) {
        $num = preg_replace("/[^0-9]/", "", $numero);
        if (strpos($num, "55") === 0) $num = substr($num, 2);
        $nf = "55" . $num;
        return ["sucesso"=>true,"tipo"=>"fallback_wame","numero"=>$nf,
                "link"=>"https://wa.me/{$nf}?text=".urlencode($mensagem),
                "message_id"=>null,"timestamp"=>date("Y-m-d H:i:s"),
                "nota"=>"Fallback wa.me - clique no link para abrir WhatsApp"];
    }

    public function set_max_retries($max)  { $this->max_retries = $max; }
    public function set_timeout($s)        { $this->timeout     = $s; }
}