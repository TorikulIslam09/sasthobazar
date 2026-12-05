<?php
declare(strict_types=1);

/**
 * Admin → Settings → Email templates: the super admin writes the subject / text of every automatic email
 * (Bangla + English), previews it, sends a test to himself and can go back to the default text.
 * On / off per email stays in Settings → Notifications.
 */
class AdminEmailTemplateController extends Controller
{
    private function key(string $key): string
    {
        if (!isset(EmailTemplate::DEFAULTS[$key])) {
            $this->notFound();
        }
        if (!EmailTemplate::get($key)) { // e.g. a new event after an update
            EmailTemplate::seed();
        }
        return $key;
    }

    public function index(): void
    {
        $this->view('admin/settings/email_templates', [
            'title'     => __('etpl_title'),
            'templates' => EmailTemplate::all(),
            'matrix'    => Notifier::matrix(),
            'mailOn'    => Messenger::mailDriver() !== 'log',
        ], 'admin');
    }

    public function edit(string $key): void
    {
        $key = $this->key($key);
        $this->view('admin/settings/email_template_form', [
            'title'  => __('etpl_title') . ' · ' . __('etpl_' . $key),
            'key'    => $key,
            't'      => ($_SESSION['_old'] ?? []) + EmailTemplate::get($key),
            'errors' => $_SESSION['_errors'] ?? [],
            'on'     => Notifier::matrix()[$key]['email'] ?? true,
        ], 'admin');
        unset($_SESSION['_errors']);
        Helpers::clearOld();
    }

    public function update(string $key): void
    {
        $key = $this->key($key);
        $in = [];
        foreach (['subject_bn' => 200, 'subject_en' => 200, 'body_bn' => 5000, 'body_en' => 5000, 'button_bn' => 60, 'button_en' => 60] as $f => $max) {
            $in[$f] = trim(str_replace("\r\n", "\n", mb_substr((string) ($_POST[$f] ?? ''), 0, $max)));
        }
        $errors = [];
        foreach (['subject_bn', 'body_bn'] as $f) {
            if ($in[$f] === '') {
                $errors[$f] = __('v_required');
            }
        }
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            Helpers::setOld($in);
            flash('error', __('form_has_errors'));
            redirect('admin/settings/email-templates/' . $key);
        }
        $before = EmailTemplate::get($key);
        $this->db->update('email_templates', $in + ['updated_by' => Auth::id()], 'event_key = :k', ['k' => $key]);
        EmailTemplate::flush();
        Audit::log('settings.email_template', 'email_templates', (int) $before['id'], array_intersect_key($before, $in), $in);
        flash('success', __('etpl_saved', ['name' => __('etpl_' . $key)]));
        redirect('admin/settings/email-templates/' . $key);
    }

    /** Back to the original text. */
    public function reset(string $key): void
    {
        $key = $this->key($key);
        $this->db->update('email_templates', EmailTemplate::defaultRow($key) + ['updated_by' => Auth::id()], 'event_key = :k', ['k' => $key]);
        EmailTemplate::flush();
        Audit::log('settings.email_template_reset', 'email_templates', null, null, ['event' => $key]);
        flash('success', __('etpl_reset_done'));
        redirect('admin/settings/email-templates/' . $key);
    }

    /** The email as the customer sees it, with example values (opened in a new tab / the preview frame). */
    public function preview(string $key): void
    {
        $key = $this->key($key);
        $lang = Helpers::str('lang') === 'en' ? 'en' : 'bn';
        header('Content-Type: text/html; charset=UTF-8');
        echo Helpers::withLang($lang, static function () use ($key, $lang) {
            [$subject, $html] = EmailTemplate::compose($key, EmailTemplate::sample($key), $lang);
            return Messenger::layout($subject, $html);
        });
    }

    /** Send the example email to the logged-in admin. */
    public function test(string $key): void
    {
        $key = $this->key($key);
        $to = (string) (Auth::user()['email'] ?? '');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            flash('error', __('etpl_no_admin_email'));
            redirect('admin/settings/email-templates/' . $key);
        }
        $lang = Helpers::str('lang') === 'en' ? 'en' : 'bn';
        [$subject, $html] = EmailTemplate::compose($key, EmailTemplate::sample($key), $lang);
        $id = Messenger::email($to, '[TEST] ' . $subject, $html, 'test', (int) Auth::id(), true);
        $status = (string) $this->db->fetchColumn('SELECT status FROM message_logs WHERE id = :id', ['id' => $id]);
        flash($status === 'failed' ? 'error' : 'success', __($status === 'sent' ? 'etpl_test_sent' : ($status === 'failed' ? 'etpl_test_failed' : 'etpl_test_logged'), ['email' => $to]));
        redirect('admin/settings/email-templates/' . $key);
    }
}
