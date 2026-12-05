<?php
declare(strict_types=1);

/** Admin → Contact messages: messages from the Contact page form. Opening one marks it read. */
class AdminContactMessageController extends Controller
{
    public const STATUSES = ['new', 'read', 'replied', 'closed'];

    public function index(): void
    {
        $status = in_array(Helpers::str('status'), self::STATUSES, true) ? Helpers::str('status') : '';
        $q = mb_substr(Helpers::str('q'), 0, 80);
        $w = ['1 = 1'];
        $p = [];
        if ($status !== '') {
            $w[] = 'status = :st';
            $p['st'] = $status;
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $w[] = '(name LIKE :a OR email LIKE :b OR phone LIKE :c OR message LIKE :d)';
            $p += ['a' => $like, 'b' => $like, 'c' => $like, 'd' => $like];
        }
        $where = implode(' AND ', $w);
        $pager = new Paginator((int) $this->db->fetchColumn("SELECT COUNT(*) FROM contact_messages WHERE {$where}", $p), 25);
        $this->view('admin/contact_messages/index', [
            'title'    => __('contact_messages'),
            'rows'     => $this->db->fetchAll("SELECT * FROM contact_messages WHERE {$where} ORDER BY id DESC LIMIT 25 OFFSET " . $pager->offset(), $p),
            'pager'    => $pager,
            'status'   => $status,
            'q'        => $q,
            'counts'   => array_column($this->db->fetchAll('SELECT status, COUNT(*) AS n FROM contact_messages GROUP BY status'), 'n', 'status'),
        ], 'admin');
    }

    public function show(string $id): void
    {
        $m = $this->find((int) $id);
        if ($m['status'] === 'new' && can('contact_messages.edit')) {
            $this->db->update('contact_messages', ['status' => 'read', 'handled_by' => Auth::id()], 'id = :id', ['id' => (int) $m['id']]);
            $m['status'] = 'read';
        }
        $this->view('admin/contact_messages/show', [
            'title'   => __('contact_messages') . ' · CM' . str_pad((string) $m['id'], 5, '0', STR_PAD_LEFT),
            'm'       => $m,
            'history' => $this->db->fetchAll('SELECT id, status, created_at, LEFT(message, 90) AS excerpt FROM contact_messages WHERE (email = :e OR phone = :p) AND id <> :id ORDER BY id DESC LIMIT 10',
                ['e' => $m['email'], 'p' => $m['phone'], 'id' => (int) $m['id']]),
        ], 'admin');
    }

    public function update(string $id): void
    {
        $m = $this->find((int) $id);
        $status = in_array(Helpers::str('status'), self::STATUSES, true) ? Helpers::str('status') : $m['status'];
        $note = mb_substr(trim((string) ($_POST['admin_note'] ?? '')), 0, 1000);
        $this->db->update('contact_messages', ['status' => $status, 'admin_note' => $note !== '' ? $note : null, 'handled_by' => Auth::id()], 'id = :id', ['id' => (int) $m['id']]);
        Audit::log('contact.update', 'contact_messages', (int) $m['id'], ['status' => $m['status']], ['status' => $status]);
        flash('success', __('contact_updated'));
        redirect('admin/contact-messages/' . (int) $m['id']);
    }

    public function destroy(string $id): void
    {
        $m = $this->find((int) $id);
        $this->db->delete('contact_messages', 'id = :id', ['id' => (int) $m['id']]);
        Audit::log('contact.delete', 'contact_messages', (int) $m['id'], ['email' => $m['email']], null);
        flash('success', __('contact_deleted'));
        redirect('admin/contact-messages');
    }

    private function find(int $id): array
    {
        $m = $this->db->fetch('SELECT * FROM contact_messages WHERE id = :id', ['id' => $id]);
        if (!$m) {
            $this->notFound();
        }
        return $m;
    }
}
