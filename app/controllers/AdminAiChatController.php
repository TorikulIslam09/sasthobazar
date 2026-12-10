<?php
declare(strict_types=1);

/**
 * AI chat inbox (website + WhatsApp): read chats, reply as staff, take over / hand back to the bot, close;
 * and Settings → AI Chat (API key, WhatsApp connection, bot instructions).
 */
class AdminAiChatController extends Controller
{
    private const SETTINGS = [
        'ai_chat_enabled' => 'bool', 'ai_whatsapp_enabled' => 'bool', 'ai_engine' => 'string', 'bot_faq' => 'text', 'ai_effort' => 'string', 'ai_daily_limit' => 'int',
        'ai_welcome' => 'string', 'ai_staff_hours' => 'string', 'ai_instructions' => 'text',
        'ai_api_key' => 'string', 'wa_phone_number_id' => 'string', 'wa_access_token' => 'string', 'wa_app_secret' => 'string',
        'wa_verify_token' => 'string', 'wa_api_version' => 'string',
        'chat_wa_button' => 'bool', 'chat_wa_number' => 'string', 'chat_messenger_button' => 'bool', 'chat_messenger_page' => 'string',
    ];
    private const SECRETS = ['ai_api_key', 'wa_access_token', 'wa_app_secret'];

    /* ---------------- inbox ---------------- */

    public function index(): void
    {
        $f = [
            'view'    => in_array(Helpers::str('view'), ['staff', 'open', 'closed', 'all'], true) ? Helpers::str('view') : 'open',
            'channel' => in_array(Helpers::str('channel'), ['web', 'whatsapp'], true) ? Helpers::str('channel') : '',
            'q'       => mb_substr(Helpers::str('q'), 0, 60),
        ];
        $where = ['1 = 1'];
        $p = [];
        match ($f['view']) {
            'staff'  => $where[] = "c.status = 'open' AND c.needs_staff = 1",
            'open'   => $where[] = "c.status = 'open'",
            'closed' => $where[] = "c.status = 'closed'",
            default  => null,
        };
        if ($f['channel'] !== '') {
            $where[] = 'c.channel = :ch';
            $p['ch'] = $f['channel'];
        }
        if ($f['q'] !== '') {
            $where[] = '(c.name LIKE :q1 OR c.phone LIKE :q2 OR c.wa_phone LIKE :q3)';
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $p += ['q1' => $like, 'q2' => $like, 'q3' => $like];
        }
        $w = implode(' AND ', $where);
        $pager = new Paginator((int) $this->db->fetchColumn("SELECT COUNT(*) FROM ai_conversations c WHERE {$w}", $p), 30);
        $chats = $this->db->fetchAll(
            "SELECT c.id, c.channel, c.name, c.phone, c.wa_phone, c.mode, c.status, c.needs_staff, c.handover_reason, c.last_error,
                    c.last_message_at, c.turns, c.tokens_in, c.tokens_out, c.user_id,
                    (SELECT m.body FROM ai_messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_body,
                    (SELECT m.sender FROM ai_messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_sender
               FROM ai_conversations c WHERE {$w}
           ORDER BY c.needs_staff DESC, c.last_message_at DESC
              LIMIT {$pager->perPage} OFFSET {$pager->offset()}",
            $p
        );
        $counts = $this->db->fetch(
            "SELECT SUM(status = 'open' AND needs_staff = 1) AS staff, SUM(status = 'open') AS open, SUM(status = 'closed') AS closed, COUNT(*) AS total,
                    (SELECT COUNT(*) FROM ai_messages WHERE sender = 'bot' AND created_at >= CURDATE()) AS bot_today
               FROM ai_conversations"
        );
        $this->view('admin/ai_chat/index', [
            'title'  => __('aic_title'),
            'chats'  => $chats,
            'pager'  => $pager,
            'f'      => $f,
            'counts' => $counts,
            'ready'  => AiBot::ready(),
        ], 'admin');
    }

    private function chat(int $id): array
    {
        $c = AiBot::find($id);
        if (!$c) {
            $this->notFound();
        }
        return $c;
    }

    public function show(string $id): void
    {
        $c = $this->chat((int) $id);
        $orders = [];
        $phone = $c['phone'] ?: WhatsApp::localPhone((string) $c['wa_phone']);
        if ($c['user_id'] || $phone) {
            $orders = $this->db->fetchAll(
                'SELECT id, order_no, status, grand_total, source, created_at FROM orders
                  WHERE (user_id = :u) OR (customer_phone = :p AND :p2 <> \'\') ORDER BY id DESC LIMIT 5',
                ['u' => (int) $c['user_id'], 'p' => (string) $phone, 'p2' => (string) $phone]
            );
        }
        $this->view('admin/ai_chat/show', [
            'title'    => __('aic_title') . ' #' . $c['id'],
            'c'        => $c,
            'messages' => AiBot::messages((int) $c['id'], 0, 500),
            'orders'   => $orders,
            'waClosed' => $c['channel'] === 'whatsapp' && (!$c['last_customer_at'] || strtotime((string) $c['last_customer_at']) < time() - 86400),
        ], 'admin');
    }

    /** New messages for the open thread (staff page polls every few seconds). */
    public function poll(string $id): void
    {
        $c = $this->chat((int) $id);
        $out = [];
        foreach (AiBot::messages((int) $c['id'], (int) Helpers::input('after', 0), 100) as $m) {
            $out[] = ['id' => (int) $m['id'], 'from' => $m['sender'], 'text' => $m['body'], 'name' => (string) ($m['staff_name'] ?? ''), 'at' => Helpers::dt($m['created_at'], 'd M, h:i A')];
        }
        $this->json(['ok' => true, 'messages' => $out, 'mode' => $c['mode'], 'status' => $c['status']]);
    }

    public function reply(string $id): void
    {
        $c = $this->chat((int) $id);
        $text = trim(mb_substr(Helpers::str('body'), 0, 3000));
        if ($text === '') {
            flash('error', __('v_required'));
            redirect('admin/ai-chat/' . $c['id']);
        }
        if ($c['channel'] === 'whatsapp') {
            if (!$c['last_customer_at'] || strtotime((string) $c['last_customer_at']) < time() - 86400) {
                flash('error', __('aic_wa_window'));
                redirect('admin/ai-chat/' . $c['id']);
            }
            try {
                WhatsApp::send((string) $c['wa_phone'], $text);
            } catch (RuntimeException $e) {
                flash('error', $e->getMessage());
                redirect('admin/ai-chat/' . $c['id']);
            }
        }
        AiBot::addMessage((int) $c['id'], 'staff', $text, (int) Auth::id());
        // a person is answering now: the bot keeps quiet until it is handed back
        $this->db->update('ai_conversations', ['mode' => 'human', 'needs_staff' => 0, 'status' => 'open'], 'id = :id', ['id' => (int) $c['id']]);
        redirect('admin/ai-chat/' . $c['id']);
    }

    public function action(string $id): void
    {
        $c = $this->chat((int) $id);
        $set = match (Helpers::str('do')) {
            'bot'    => ['mode' => 'bot', 'needs_staff' => 0, 'last_error' => null],
            'human'  => ['mode' => 'human'],
            'close'  => ['status' => 'closed', 'needs_staff' => 0],
            'reopen' => ['status' => 'open'],
            default  => null,
        };
        if ($set) {
            $this->db->update('ai_conversations', $set, 'id = :id', ['id' => (int) $c['id']]);
            if (Helpers::str('do') === 'bot') {
                AiBot::addMessage((int) $c['id'], 'system', 'Assistant resumed by ' . (Auth::user()['name'] ?? 'staff'));
            }
            Auth::audit('ai_chat.' . Helpers::str('do'), 'ai_conversations', (int) $c['id']);
            flash('success', __('saved'));
        }
        redirect('admin/ai-chat/' . $c['id']);
    }

    /* ---------------- settings ---------------- */

    public function settings(): void
    {
        $old = $_SESSION['_old'] ?? null;
        $values = [];
        foreach (self::SETTINGS as $k => $type) {
            $s = setting($k, '');
            $values[$k] = $type === 'bool' ? ($s ? '1' : '') : (string) $s;
        }
        $values['ai_effort'] = AiClient::effort();
        $values['ai_engine'] = AiBot::engine();
        $values['ai_daily_limit'] = (string) (int) setting('ai_daily_limit', 500);
        $values['wa_api_version'] = WhatsApp::apiVersion();
        foreach (self::SECRETS as $k) {
            $values[$k . '_set'] = $values[$k] !== '' ? '1' : '';
            $values[$k] = '';
        }
        $usage = $this->db->fetch(
            "SELECT COALESCE(SUM(tokens_in), 0) AS tin, COALESCE(SUM(tokens_out), 0) AS tout, COUNT(*) AS chats
               FROM ai_conversations WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"
        );
        $this->view('admin/ai_chat/settings', [
            'title'   => __('aic_settings'),
            'input'   => is_array($old) ? array_merge($values, $old) : $values,
            'errors'  => $_SESSION['_errors'] ?? [],
            'webhook' => Helpers::absoluteUrl('webhooks/whatsapp'),
            'usage'   => $usage,
            'curl'    => function_exists('curl_init'),
        ], 'admin');
        unset($_SESSION['_errors']);
        Helpers::clearOld();
    }

    public function saveSettings(): void
    {
        $in = $this->postData();
        $errors = $this->validate($in, [
            'ai_engine'          => 'required|in:free,claude',
            'bot_faq'            => 'max:8000',
            'ai_effort'          => 'required|in:' . implode(',', AiClient::EFFORTS),
            'ai_daily_limit'     => 'required|integer|gte:0|lte:100000',
            'ai_welcome'         => 'max:300',
            'ai_staff_hours'     => 'max:120',
            'ai_instructions'    => 'max:6000',
            'ai_api_key'         => 'max:300',
            'wa_phone_number_id' => 'max:40',
            'wa_access_token'    => 'max:1000',
            'wa_app_secret'      => 'max:200',
            'wa_verify_token'    => 'max:100',
            'wa_api_version'     => 'max:10',
        ]);
        if (($in['wa_phone_number_id'] ?? '') !== '' && !preg_match('/^\d{5,40}$/', (string) $in['wa_phone_number_id'])) {
            $errors['wa_phone_number_id'] = __('v_integer');
        }
        if (($in['wa_api_version'] ?? '') !== '' && !preg_match('/^v\d{1,2}\.\d$/', (string) $in['wa_api_version'])) {
            $errors['wa_api_version'] = __('v_in');
        }
        if (($in['wa_verify_token'] ?? '') !== '' && !preg_match('/^[A-Za-z0-9_-]{8,100}$/', (string) $in['wa_verify_token'])) {
            $errors['wa_verify_token'] = __('aic_verify_token_help');
        }
        if (($in['ai_engine'] ?? '') === 'claude' && trim((string) ($in['ai_api_key'] ?? '')) === '' && (trim((string) setting('ai_api_key', '')) === '' || !empty($in['clear_ai_api_key']))) {
            $errors['ai_api_key'] = __('aic_key_needed');
        }
        // Messenger: accept the page link (facebook.com/name, m.me/name, profile.php?id=123) or just the name / id
        $pg = trim((string) ($in['chat_messenger_page'] ?? ''));
        if ($pg !== '') {
            if (preg_match('~[?&]id=(\d{5,30})~', $pg, $m)) {
                $pg = $m[1];
            } elseif (preg_match('~^(?:https?://)?(?:www\.|m\.|web\.)?(?:facebook\.com|fb\.com|m\.me)/(?:pg/)?([A-Za-z0-9.]{3,80})/?~i', $pg, $m)) {
                $pg = $m[1];
            }
            if (!preg_match('/^[A-Za-z0-9.]{3,80}$/', $pg) || in_array(strtolower($pg), ['profile.php', 'pages', 'groups'], true)) {
                $errors['chat_messenger_page'] = __('aic_messenger_bad');
            }
            $in['chat_messenger_page'] = $pg;
        }
        $wn = trim((string) ($in['chat_wa_number'] ?? ''));
        if ($wn !== '' && wa_link($wn) === '') {
            $errors['chat_wa_number'] = __('v_phone');
        }
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            foreach (self::SECRETS as $k) {
                unset($in[$k]);
            }
            Helpers::setOld($in);
            flash('error', __('form_has_errors'));
            redirect('admin/settings/ai-chat');
        }
        $values = [];
        foreach (self::SETTINGS as $k => $type) {
            if (in_array($k, self::SECRETS, true) && trim((string) ($in[$k] ?? '')) === '' && empty($in['clear_' . $k])) {
                continue; // keep the saved secret when the field is left empty
            }
            $v = $type === 'bool' ? (!empty($in[$k]) ? '1' : '0') : trim((string) ($in[$k] ?? ''));
            $values[$k] = [$v, 'ai_chat', $type];
        }
        Setting::saveMany($values);
        flash('success', __('settings_saved'));
        redirect('admin/settings/ai-chat');
    }

    /** Check the Claude API key (one tiny request) and the WhatsApp token. */
    public function test(): void
    {
        $what = Helpers::str('what');
        try {
            if ($what === 'whatsapp') {
                flash('success', __('aic_test_ok') . ' ' . WhatsApp::check());
            } else {
                $res = AiClient::create('You are a connection test. Reply with the single word: OK', [], [['role' => 'user', 'content' => 'Test']], 200);
                flash('success', __('aic_test_ok') . ' ' . mb_substr(AiClient::text($res), 0, 40) . ' (' . (string) ($res->model ?? AiClient::MODEL) . ')');
            }
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/settings/ai-chat');
    }
}
