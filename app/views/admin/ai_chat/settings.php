<?php
/** Settings → AI Chat. Vars: $input, $errors, $webhook, $usage, $curl */
$err = static fn(string $f) => isset($errors[$f]) ? '<div class="invalid-feedback d-block">' . e($errors[$f]) . '</div>' : '';
$cls = static fn(string $f, string $base = 'form-control') => $base . (isset($errors[$f]) ? ' is-invalid' : '');
$val = static fn(string $f) => (string) ($input[$f] ?? '');
$secret = static function (string $f, string $id) use ($val, $cls): string {
    $h = '<input class="' . $cls($f) . '" type="password" id="' . $id . '" name="' . $f . '" value="" autocomplete="new-password" maxlength="1000" placeholder="' . e($val($f . '_set') ? __('secret_saved') : '') . '">';
    if ($val($f . '_set')) {
        $h .= '<div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="clear_' . $f . '" value="1" id="c' . $id . '"><label class="form-check-label small" for="c' . $id . '">' . e(__('clear_saved')) . '</label></div>';
    }
    return $h;
};
?>
<?= View::partial('admin/settings/_nav', ['active' => 'ai_chat']) ?>
<?php if (!$curl): ?><div class="alert alert-danger small"><?= e(__('aic_no_curl')) ?></div><?php endif; ?>
<div class="row g-3">
    <div class="col-lg-8">
        <form method="post" action="<?= e(url('admin/settings/ai-chat')) ?>" class="card border-0 shadow-sm" novalidate>
            <?= csrf_field() ?>
            <div class="card-header bg-white fw-semibold"><i class="bi bi-robot"></i> <?= e(__('aic_assistant')) ?></div>
            <div class="card-body row g-3">
                <div class="col-md-6">
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="ai_chat_enabled" value="1" id="ae" <?= $val('ai_chat_enabled') ? 'checked' : '' ?>><label class="form-check-label fw-semibold" for="ae"><?= e(__('aic_enable_web')) ?></label></div>
                    <div class="form-text"><?= e(__('aic_enable_web_help')) ?></div>
                </div>
                <div class="col-md-6">
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="ai_whatsapp_enabled" value="1" id="aw" <?= $val('ai_whatsapp_enabled') ? 'checked' : '' ?>><label class="form-check-label fw-semibold" for="aw"><?= e(__('aic_enable_wa')) ?></label></div>
                    <div class="form-text"><?= e(__('aic_enable_wa_help')) ?></div>
                </div>
                <div class="col-12">
                    <div class="form-label fw-semibold mb-1"><?= e(__('aic_engine')) ?></div>
                    <div class="row g-2">
                        <?php foreach (['free' => 'bi-chat-heart', 'claude' => 'bi-stars'] as $eng => $icon): ?>
                            <div class="col-md-6">
                                <label class="aic-engine d-flex gap-2 p-2 border rounded h-100">
                                    <input class="form-check-input mt-1" type="radio" name="ai_engine" value="<?= $eng ?>" <?= $val('ai_engine') === $eng ? 'checked' : '' ?>>
                                    <span><strong><i class="bi <?= $icon ?>"></i> <?= e(__('aic_engine_' . $eng)) ?></strong><span class="d-block small text-muted"><?= e(__('aic_engine_' . $eng . '_help')) ?></span></span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="col-12" data-show-when="ai_engine:free">
                    <label class="form-label" for="faq"><?= e(__('aic_faq')) ?></label>
                    <textarea class="<?= $cls('bot_faq') ?> font-monospace small" id="faq" name="bot_faq" rows="7" maxlength="8000" placeholder="<?= e(__('aic_faq_ph')) ?>"><?= e($val('bot_faq')) ?></textarea>
                    <div class="form-text"><?= e(__('aic_faq_help')) ?></div>
                    <?= $err('bot_faq') ?>
                </div>
                <div class="col-md-6" data-show-when="ai_engine:claude">
                    <label class="form-label" for="ak"><?= e(__('aic_api_key')) ?></label>
                    <?= $secret('ai_api_key', 'ak') ?>
                    <div class="form-text"><?= e(__('aic_api_key_help')) ?></div>
                    <?= $err('ai_api_key') ?>
                </div>
                <div class="col-md-3" data-show-when="ai_engine:claude">
                    <label class="form-label" for="ef"><?= e(__('aic_effort')) ?></label>
                    <select class="form-select" id="ef" name="ai_effort">
                        <?php foreach (AiClient::EFFORTS as $x): ?><option value="<?= $x ?>" <?= $val('ai_effort') === $x ? 'selected' : '' ?>><?= e(__('aic_effort_' . $x)) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3" data-show-when="ai_engine:claude">
                    <label class="form-label" for="dl"><?= e(__('aic_daily_limit')) ?></label>
                    <input class="<?= $cls('ai_daily_limit') ?>" type="number" min="0" max="100000" id="dl" name="ai_daily_limit" value="<?= e($val('ai_daily_limit')) ?>">
                    <div class="form-text"><?= e(__('aic_daily_limit_help')) ?></div>
                    <?= $err('ai_daily_limit') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="wl"><?= e(__('aic_welcome')) ?></label>
                    <input class="<?= $cls('ai_welcome') ?>" id="wl" name="ai_welcome" value="<?= e($val('ai_welcome')) ?>" maxlength="300" placeholder="<?= e(__($val('ai_engine') === 'free' ? 'aic_welcome_free' : 'aic_welcome_default')) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="sh"><?= e(__('aic_staff_hours')) ?></label>
                    <input class="<?= $cls('ai_staff_hours') ?>" id="sh" name="ai_staff_hours" value="<?= e($val('ai_staff_hours')) ?>" maxlength="120" placeholder="<?= e(__('aic_staff_hours_ph')) ?>">
                </div>
                <div class="col-12" data-show-when="ai_engine:claude">
                    <label class="form-label" for="ins"><?= e(__('aic_instructions')) ?></label>
                    <textarea class="<?= $cls('ai_instructions') ?>" id="ins" name="ai_instructions" rows="6" maxlength="6000" placeholder="<?= e(__('aic_instructions_ph')) ?>"><?= e($val('ai_instructions')) ?></textarea>
                    <div class="form-text"><?= e(__('aic_instructions_help')) ?></div>
                    <?= $err('ai_instructions') ?>
                </div>
            </div>

            <div class="card-header bg-white fw-semibold border-top"><i class="bi bi-chat-square-heart"></i> <?= e(__('aic_links_title')) ?></div>
            <div class="card-body row g-3">
                <div class="col-12 form-text mt-0"><?= e(__('aic_links_help')) ?></div>
                <div class="col-md-6">
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="chat_wa_button" value="1" id="cwb" <?= $val('chat_wa_button') ? 'checked' : '' ?>><label class="form-check-label fw-semibold" for="cwb"><i class="bi bi-whatsapp text-success"></i> <?= e(__('aic_wa_button')) ?></label></div>
                    <label class="form-label mt-2" for="cwn"><?= e(__('aic_wa_number')) ?></label>
                    <input class="<?= $cls('chat_wa_number') ?>" id="cwn" name="chat_wa_number" value="<?= e($val('chat_wa_number')) ?>" maxlength="20" inputmode="tel" placeholder="<?= e((string) setting('whatsapp_number', '01XXXXXXXXX')) ?>">
                    <div class="form-text"><?= e(__('aic_wa_number_help')) ?></div>
                    <?= $err('chat_wa_number') ?>
                </div>
                <div class="col-md-6">
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="chat_messenger_button" value="1" id="cmb" <?= $val('chat_messenger_button') ? 'checked' : '' ?>><label class="form-check-label fw-semibold" for="cmb"><i class="bi bi-messenger text-primary"></i> <?= e(__('aic_messenger_button')) ?></label></div>
                    <label class="form-label mt-2" for="cmp"><?= e(__('aic_messenger_page')) ?></label>
                    <input class="<?= $cls('chat_messenger_page') ?>" id="cmp" name="chat_messenger_page" value="<?= e($val('chat_messenger_page')) ?>" maxlength="200" placeholder="https://www.facebook.com/YourPage">
                    <div class="form-text"><?= e(__('aic_messenger_help')) ?></div>
                    <?= $err('chat_messenger_page') ?>
                </div>
            </div>

            <div class="card-header bg-white fw-semibold border-top"><i class="bi bi-whatsapp text-success"></i> <?= e(__('aic_wa_setup')) ?></div>
            <div class="card-body row g-3">
                <div class="col-12">
                    <label class="form-label" for="wh"><?= e(__('aic_webhook_url')) ?></label>
                    <div class="input-group"><input class="form-control font-monospace small" id="wh" value="<?= e($webhook) ?>" readonly><button class="btn btn-outline-secondary" type="button" data-copy="#wh"><i class="bi bi-clipboard"></i></button></div>
                    <div class="form-text"><?= e(__('aic_webhook_help')) ?></div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="pn"><?= e(__('aic_wa_phone_id')) ?></label>
                    <input class="<?= $cls('wa_phone_number_id') ?>" id="pn" name="wa_phone_number_id" value="<?= e($val('wa_phone_number_id')) ?>" maxlength="40" inputmode="numeric">
                    <?= $err('wa_phone_number_id') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="vt"><?= e(__('aic_verify_token')) ?></label>
                    <input class="<?= $cls('wa_verify_token') ?> font-monospace" id="vt" name="wa_verify_token" value="<?= e($val('wa_verify_token')) ?>" maxlength="100" placeholder="<?= e(bin2hex(random_bytes(8))) ?>">
                    <div class="form-text"><?= e(__('aic_verify_token_help')) ?></div>
                    <?= $err('wa_verify_token') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="wt"><?= e(__('aic_wa_token')) ?></label>
                    <?= $secret('wa_access_token', 'wt') ?>
                    <div class="form-text"><?= e(__('aic_wa_token_help')) ?></div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="ws"><?= e(__('aic_wa_secret')) ?></label>
                    <?= $secret('wa_app_secret', 'ws') ?>
                    <div class="form-text"><?= e(__('aic_wa_secret_help')) ?></div>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="wv"><?= e(__('aic_api_version')) ?></label>
                    <input class="<?= $cls('wa_api_version') ?>" id="wv" name="wa_api_version" value="<?= e($val('wa_api_version')) ?>" maxlength="10" placeholder="v21.0">
                    <?= $err('wa_api_version') ?>
                </div>
            </div>
            <div class="card-footer bg-white"><button class="btn btn-brand"><i class="bi bi-check2"></i> <?= e(__('save')) ?></button></div>
        </form>
    </div>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold"><?= e(__('aic_test')) ?></div>
            <div class="card-body d-flex flex-wrap gap-2">
                <?php if ($val('ai_engine') === 'claude'): ?><form method="post" action="<?= e(url('admin/settings/ai-chat/test')) ?>"><?= csrf_field() ?><input type="hidden" name="what" value="ai"><button class="btn btn-outline-primary btn-sm" <?= $val('ai_api_key_set') ? '' : 'disabled' ?>><i class="bi bi-plug"></i> <?= e(__('aic_test_ai')) ?></button></form><?php endif; ?>
                <form method="post" action="<?= e(url('admin/settings/ai-chat/test')) ?>"><?= csrf_field() ?><input type="hidden" name="what" value="whatsapp"><button class="btn btn-outline-success btn-sm" <?= $val('wa_access_token_set') ? '' : 'disabled' ?>><i class="bi bi-whatsapp"></i> <?= e(__('aic_test_wa')) ?></button></form>
            </div>
        </div>
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold"><?= e(__('aic_this_month')) ?></div>
            <div class="card-body small">
                <div class="d-flex justify-content-between"><span><?= e(__('aic_chats')) ?></span><strong><?= e(num((int) $usage['chats'])) ?></strong></div>
                <div class="d-flex justify-content-between"><span><?= e(__('aic_tokens_in')) ?></span><strong><?= e(num(number_format((int) $usage['tin']))) ?></strong></div>
                <div class="d-flex justify-content-between"><span><?= e(__('aic_tokens_out')) ?></span><strong><?= e(num(number_format((int) $usage['tout']))) ?></strong></div>
                <div class="form-text"><?= e(__('aic_usage_help')) ?></div>
            </div>
        </div>
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold"><?= e(__('aic_how')) ?></div>
            <div class="card-body small">
                <ol class="ps-3 mb-0">
                    <?php foreach ($val('ai_engine') === 'free' ? ['aic_free_how_1', 'aic_free_how_2', 'aic_free_how_3', 'aic_how_4'] : ['aic_how_1', 'aic_how_2', 'aic_how_3', 'aic_how_4', 'aic_how_5'] as $hk): ?><li><?= e(__($hk)) ?></li><?php endforeach; ?>
                </ol>
            </div>
        </div>
    </div>
</div>
