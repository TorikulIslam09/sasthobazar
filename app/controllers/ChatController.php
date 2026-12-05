<?php
declare(strict_types=1);

/**
 * Website chat bubble (JSON).
 *   POST /chat/send   {text, after}  -> stores the message, gets the AI reply (unless staff are handling the chat)
 *   GET  /chat/poll   ?after=ID      -> new messages since ID (staff replies arrive this way)
 * The PHP session is released before the AI call, so the rest of the site stays fast in other tabs while it thinks.
 */
class ChatController extends Controller
{
    private function available(): bool
    {
        return AiBot::webEnabled() && AiBot::ready();
    }

    private function out(?array $conv, int $after, array $extra = []): void
    {
        $msgs = [];
        if ($conv) {
            foreach (AiBot::messages((int) $conv['id'], max(0, $after), 100) as $m) {
                $msgs[] = ['id' => (int) $m['id'], 'from' => $m['sender'], 'text' => $m['body'],
                           'name' => $m['sender'] === 'staff' ? (string) ($m['staff_name'] ?? '') : '', 'at' => $m['created_at']];
            }
        }
        $this->json($extra + ['ok' => true, 'messages' => $msgs, 'human' => $conv && $conv['mode'] === 'human']);
    }

    public function poll(): void
    {
        if (!$this->available()) {
            $this->json(['ok' => false], 404);
        }
        $conv = AiBot::webConversation(false);
        $this->out($conv, (int) Helpers::input('after', 0));
    }

    public function send(): void
    {
        if (!$this->available()) {
            $this->json(['ok' => false], 404);
        }
        $text = trim(mb_substr((string) Helpers::input('text', ''), 0, AiBot::MAX_CUSTOMER_TEXT));
        $after = (int) Helpers::input('after', 0);
        if ($text === '') {
            $this->json(['ok' => false, 'error' => __('v_required')], 422);
        }
        foreach (['aichat:ip:' . Helpers::clientIp() => 40, 'aichat:s:' . session_id() => 20] as $key => $max) {
            if (RateLimiter::tooMany($key, $max)) {
                $this->json(['ok' => false, 'error' => __('too_many_requests')], 429);
            }
            RateLimiter::hit($key, 600);
        }

        $conv = AiBot::webConversation(true);
        $convId = (int) $conv['id'];
        AiBot::addMessage($convId, 'customer', $text);
        $user = Auth::type() === 'customer' ? Auth::user() : null;
        if ($user && !$conv['user_id']) {
            $this->db->update('ai_conversations', ['user_id' => (int) $user['id'], 'name' => $user['name'], 'phone' => $user['phone']], 'id = :id', ['id' => $convId]);
        }

        if ($conv['mode'] === 'bot') {
            Cart::ownerCondition(); // make sure the guest cart token exists before the session is released
            session_write_close();
            ignore_user_abort(true);
            $ctx = ['channel' => 'web', 'user' => $user, 'wa_phone' => ''];
            AiBot::respond($convId, $ctx);
            if (!empty($ctx['remember_orders'])) {
                // orders placed by a guest in chat: remember them in this browser (like the checkout does)
                @session_start();
                foreach ($ctx['remember_orders'] as $no) {
                    Guest::rememberOrder($no);
                }
                session_write_close();
            }
        }
        $this->out(AiBot::find($convId), $after, ['cart_count' => Cart::count()]);
    }
}
