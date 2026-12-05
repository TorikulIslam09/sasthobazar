<?php
declare(strict_types=1);

/**
 * Admin → Customers → Send message: custom SMS / email to one customer, ticked customers or a whole group.
 * Permission notifications.send. Messages are recorded in Admin → SMS & Email log.
 */
class AdminCustomerMessageController extends Controller
{
    /** Who the message is for, from the query / form: [audience, ids, guest phones]. */
    private function target(): array
    {
        $audience = in_array(Helpers::str('audience'), CustomerMessage::AUDIENCES, true) ? Helpers::str('audience') : 'selected';
        $ids = array_map('intval', (array) ($_REQUEST['ids'] ?? []));
        $guests = array_map('strval', (array) ($_REQUEST['g'] ?? []));
        if ($audience === 'selected' && !$ids && !$guests) {
            $audience = 'all';
        }
        return [$audience, $ids, $guests];
    }

    public function compose(): void
    {
        [$audience, $ids, $guests] = $this->target();
        $list = CustomerMessage::recipients($audience, $ids, $guests);
        $old = $_SESSION['_old'] ?? [];
        $this->view('admin/customers/message', [
            'title'    => __('cmsg_title'),
            'audience' => $audience,
            'ids'      => $ids,
            'guests'   => $guests,
            'list'     => array_slice($list, 0, CustomerMessage::MAX),
            'reach'    => CustomerMessage::reach(array_slice($list, 0, CustomerMessage::MAX)),
            'tooMany'  => count($list) > CustomerMessage::MAX,
            'smsOn'    => Messenger::smsDriver() !== 'log',
            'mailOn'   => Messenger::mailDriver() !== 'log',
            'old'      => $old,
            'errors'   => $_SESSION['_errors'] ?? [],
        ], 'admin');
        unset($_SESSION['_errors']);
        Helpers::clearOld();
    }

    public function send(): void
    {
        [$audience, $ids, $guests] = $this->target();
        $sms = !empty($_POST['via_sms']);
        $email = !empty($_POST['via_email']);
        $subject = trim(mb_substr(Helpers::str('subject'), 0, 150));
        $text = trim(str_replace("\r\n", "\n", mb_substr((string) ($_POST['message'] ?? ''), 0, 2000)));
        $errors = [];
        if (!$sms && !$email) {
            $errors['via'] = __('cmsg_pick_channel');
        }
        if (mb_strlen($text) < 3) {
            $errors['message'] = __('cmsg_write_text');
        }
        if ($email && $subject === '') {
            $errors['subject'] = __('v_required');
        }
        $list = CustomerMessage::recipients($audience, $ids, $guests);
        if (!$list) {
            $errors['audience'] = __('cmsg_nobody');
        } elseif (count($list) > CustomerMessage::MAX) {
            $errors['audience'] = __('cmsg_too_many', ['n' => num(CustomerMessage::MAX)]);
        }
        $query = http_build_query(['audience' => $audience, 'ids' => $ids, 'g' => $guests]);
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            Helpers::setOld(['subject' => $subject, 'message' => $text, 'via_sms' => $sms ? '1' : '', 'via_email' => $email ? '1' : '']);
            flash('error', __('form_has_errors'));
            redirect('admin/customers/message?' . $query);
        }
        $done = CustomerMessage::send($list, $sms, $email, $subject, $text);
        Audit::log('customers.message', 'users', null, null, [
            'audience' => $audience, 'recipients' => count($list), 'sms' => $done['sms'], 'email' => $done['email'],
            'subject' => $subject, 'text' => mb_substr($text, 0, 300),
        ]);
        if ($done['sms'] + $done['email'] === 0) {
            flash('warning', __('cmsg_none_sent'));
            redirect('admin/customers/message?' . $query);
        }
        flash('success', __('cmsg_sent', ['sms' => num($done['sms']), 'email' => num($done['email'])])
            . (Messenger::smsDriver() === 'log' && $done['sms'] || Messenger::mailDriver() === 'log' && $done['email'] ? ' ' . __('cmsg_log_only') : ''));
        redirect(can('notifications.view') ? 'admin/messages?event=admin_message' : 'admin/customers');
    }
}
