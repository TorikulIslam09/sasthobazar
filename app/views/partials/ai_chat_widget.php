<?php
/** Website AI chat bubble (included by layouts/main.php when Settings → AI Chat → website chat is on). */
if (!AiBot::webEnabled() || !AiBot::ready()) {
    return;
}
$free = AiBot::engine() === 'free';
$welcome = trim((string) setting('ai_welcome', '')) ?: __($free ? 'aic_welcome_free' : 'aic_welcome_default');
?>
<div class="sb-chat" id="sbChat" data-send="<?= e(url('chat/send')) ?>" data-poll="<?= e(url('chat/poll')) ?>"
     data-welcome="<?= e($welcome) ?>" data-origin="<?= e(rtrim(Helpers::absoluteUrl(''), '/')) ?>"
     data-err="<?= e(__('aic_widget_error')) ?>" data-staff="<?= e(__('staff')) ?>">
    <button type="button" class="sb-chat-fab" data-chat-toggle aria-expanded="false" aria-controls="sbChatBox" aria-label="<?= e(__('aic_widget_open')) ?>">
        <i class="bi bi-chat-dots-fill" aria-hidden="true"></i><span class="sb-chat-dot" hidden></span>
    </button>
    <section class="sb-chat-box" id="sbChatBox" role="dialog" aria-label="<?= e(__('aic_widget_title')) ?>" hidden>
        <header class="sb-chat-head">
            <span class="sb-chat-ava"><i class="bi <?= $free ? 'bi-chat-heart' : 'bi-robot' ?>" aria-hidden="true"></i></span>
            <span class="sb-chat-ttl"><strong><?= e(__('aic_widget_title')) ?></strong><small data-chat-sub><?= e(__($free ? 'aic_widget_sub_free' : 'aic_widget_sub')) ?></small></span>
            <button type="button" class="sb-chat-x sb-chat-mute" data-chat-mute aria-pressed="false" data-on="<?= e(__('aic_sound_on')) ?>" data-off="<?= e(__('aic_sound_off')) ?>" aria-label="<?= e(__('aic_sound')) ?>"><i class="bi bi-volume-up"></i></button>
            <button type="button" class="sb-chat-x" data-chat-toggle aria-label="<?= e(__('close')) ?>"><i class="bi bi-x-lg"></i></button>
        </header>
        <div class="sb-chat-log" data-chat-log aria-live="polite"></div>
        <div class="sb-chat-quick" data-chat-quick>
            <button type="button" data-chat-say="<?= e(__('aic_q_find')) ?>"><?= e(__('aic_q_find')) ?></button>
            <button type="button" data-chat-say="<?= e(__('aic_q_track')) ?>"><?= e(__('aic_q_track')) ?></button>
            <button type="button" data-chat-say="<?= e(__('aic_q_order')) ?>"><?= e(__('aic_q_order')) ?></button>
            <button type="button" data-chat-say="<?= e(__('aic_q_human')) ?>"><?= e(__('aic_q_human')) ?></button>
        </div>
        <form class="sb-chat-form" data-chat-form>
            <textarea rows="1" maxlength="2000" placeholder="<?= e(__('aic_widget_ph')) ?>" aria-label="<?= e(__('aic_widget_ph')) ?>" data-chat-input></textarea>
            <button type="submit" aria-label="<?= e(__('send')) ?>"><i class="bi bi-send-fill"></i></button>
        </form>
        <div class="sb-chat-note"><?= e(__($free ? 'aic_widget_note_free' : 'aic_widget_note')) ?></div>
    </section>
</div>
<script src="<?= e(asset('assets/js/chat.js')) ?>" defer></script>
