<?php /** Text widget (rich text, cleaned on save). Vars: $set, $t */
$body = $t('body');
if (trim(strip_tags($body, '<img>')) === '') { return; }
?>
<div class="sb-prose pbw-text"><?= Html::clean($body) ?></div>
