<?php
declare(strict_types=1);

/**
 * Meta WhatsApp Cloud API webhook (server to server - no CSRF; every POST must carry a valid X-Hub-Signature-256).
 *   GET  /webhooks/whatsapp  verification handshake (hub.mode=subscribe, hub.verify_token, hub.challenge)
 *   POST /webhooks/whatsapp  incoming messages -> stored at once, 200 sent to Meta, then the AI reply is made and sent
 */
class WhatsAppWebhookController extends Controller
{
    public function verify(): void
    {
        $mode = (string) ($_GET['hub_mode'] ?? '');
        $token = (string) ($_GET['hub_verify_token'] ?? '');
        $challenge = (string) ($_GET['hub_challenge'] ?? '');
        $expected = trim((string) setting('wa_verify_token', ''));
        if ($mode === 'subscribe' && $expected !== '' && hash_equals($expected, $token) && preg_match('/^[A-Za-z0-9_-]{1,200}$/', $challenge)) {
            header('Content-Type: text/plain');
            echo $challenge;
            exit;
        }
        http_response_code(403);
        exit;
    }

    public function receive(): void
    {
        $raw = (string) file_get_contents('php://input');
        if (!WhatsApp::validSignature($raw, (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? ''))) {
            http_response_code(403);
            exit;
        }
        $payload = json_decode($raw, true);
        $todo = []; // conversation id => wa phone
        if (is_array($payload) && AiBot::whatsappEnabled()) {
            foreach (WhatsApp::incoming($payload) as $m) {
                $conv = AiBot::waConversation($m['from'], $m['name']);
                if (AiBot::addMessage((int) $conv['id'], 'customer', $m['text'], null, $m['id']) > 0) {
                    $todo[(int) $conv['id']] = $m['from'];
                }
            }
        }

        // answer Meta now (it retries when it waits too long), then work on the replies
        ignore_user_abort(true);
        http_response_code(200);
        header('Content-Type: text/plain');
        header('Content-Length: 2');
        header('Connection: close');
        echo 'OK';
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } else {
            while (ob_get_level() > 0) {
                ob_end_flush();
            }
            flush();
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        foreach ($todo as $convId => $waPhone) {
            $key = 'aiwa:' . $waPhone;
            if (RateLimiter::tooMany($key, 40)) {
                continue;
            }
            RateLimiter::hit($key, 3600);
            $conv = AiBot::find($convId);
            // each WhatsApp chat has its own cart
            $_SESSION = ['cart_token' => 'wa' . hash('sha256', 'wa-cart|' . $convId . '|' . $conv['created_at'] . '|' . (string) setting('wa_app_secret', ''))];
            $ctx = ['channel' => 'whatsapp', 'user' => null, 'wa_phone' => WhatsApp::localPhone($waPhone)];
            try {
                $reply = AiBot::respond($convId, $ctx);
                if ($reply !== null && $reply !== '') {
                    WhatsApp::send($waPhone, $reply);
                }
            } catch (Throwable $e) {
                error_log('[whatsapp #' . $convId . '] ' . $e->getMessage());
                $this->db->update('ai_conversations', ['last_error' => mb_substr($e->getMessage(), 0, 255)], 'id = :id', ['id' => $convId]);
            }
        }
        exit;
    }
}
