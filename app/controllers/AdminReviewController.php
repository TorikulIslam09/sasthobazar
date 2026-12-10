<?php
declare(strict_types=1);

/** Review moderation: approve / reject / delete (one or many), filters, auto-approve switch. Product ratings follow. */
class AdminReviewController extends Controller
{
    public function index(): void
    {
        $status = in_array(Helpers::str('status'), ['pending', 'approved', 'rejected'], true) ? Helpers::str('status') : '';
        $rating = (int) Helpers::str('rating');
        $q = mb_substr(Helpers::str('q'), 0, 60);
        $where = ['1 = 1'];
        $p = [];
        if ($status !== '') {
            $where[] = 'r.status = :st';
            $p['st'] = $status;
        }
        if ($rating >= 1 && $rating <= 5) {
            $where[] = 'r.rating = :ra';
            $p['ra'] = $rating;
        }
        if ($q !== '') {
            $where[] = '(pr.name_en LIKE :q1 OR r.comment LIKE :q2 OR r.title LIKE :q3 OR u.name LIKE :q4 OR u.phone LIKE :q5 OR r.guest_name LIKE :q6 OR r.guest_phone LIKE :q7)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $p += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like, 'q5' => $like, 'q6' => $like, 'q7' => $like];
        }
        $w = implode(' AND ', $where);
        $from = 'FROM reviews r JOIN products pr ON pr.id = r.product_id LEFT JOIN users u ON u.id = r.user_id LEFT JOIN vendors v ON v.id = r.vendor_id';
        $pager = new Paginator((int) $this->db->fetchColumn("SELECT COUNT(*) {$from} WHERE {$w}", $p), 25);
        $this->view('admin/reviews/index', [
            'title'   => __('reviews'),
            'status'  => $status,
            'rating'  => $rating,
            'q'       => $q,
            'counts'  => array_column($this->db->fetchAll('SELECT status, COUNT(*) AS n FROM reviews GROUP BY status'), 'n', 'status'),
            'reviews' => $this->db->fetchAll(
                "SELECT r.*, pr.name_en AS product_name, pr.slug AS product_slug, COALESCE(u.name, r.guest_name) AS customer_name, COALESCE(u.phone, r.guest_phone) AS customer_phone, v.shop_name
                 {$from} WHERE {$w} ORDER BY r.status = 'pending' DESC, r.id DESC LIMIT {$pager->perPage} OFFSET {$pager->offset()}",
                $p
            ),
            'pager'   => $pager,
            'auto'    => (bool) setting('review_auto_approve', true),
        ], 'admin');
    }

    /** POST action = approve | reject | delete, ids[] = review ids */
    public function moderate(): void
    {
        $action = (string) ($_POST['action'] ?? '');
        $ids = array_values(array_unique(array_map('intval', array_filter((array) ($_POST['ids'] ?? []), static fn($v) => ctype_digit((string) $v)))));
        if (!$ids || !in_array($action, ['approve', 'reject', 'delete'], true)) {
            flash('error', __('reviews_pick'));
            back();
        }
        if ($action === 'delete' && !can('reviews.delete')) {
            Auth::forbidden();
        }
        $in = implode(',', $ids);
        $products = array_map('intval', array_column($this->db->fetchAll("SELECT DISTINCT product_id FROM reviews WHERE id IN ({$in})"), 'product_id'));
        if ($action === 'delete') {
            $this->db->query("DELETE FROM reviews WHERE id IN ({$in})");
        } else {
            $this->db->query("UPDATE reviews SET status = :st WHERE id IN ({$in})", ['st' => $action === 'approve' ? 'approved' : 'rejected']);
        }
        foreach ($products as $pid) {
            Review::recalculate($pid);
        }
        Audit::log('reviews.' . $action, 'reviews', count($ids) === 1 ? $ids[0] : null, null, ['ids' => $ids]);
        flash('success', __('reviews_done_' . $action, ['n' => num(count($ids))]));
        back();
    }

    /** Correct a review: stars, title, text, visitor name and the shop's reply. */
    public function update(string $id): void
    {
        $r = $this->db->fetch('SELECT id, product_id, user_id FROM reviews WHERE id = :id', ['id' => (int) $id]);
        if (!$r) {
            $this->notFound();
        }
        $in = [
            'rating'       => (int) ($_POST['rating'] ?? 0),
            'title'        => trim(Helpers::str('title')),
            'comment'      => trim(Helpers::str('comment')),
            'vendor_reply' => trim(Helpers::str('vendor_reply')),
        ];
        $errors = $this->validate($in, ['title' => 'max:200', 'comment' => 'max:3000', 'vendor_reply' => 'max:2000']);
        if ($in['rating'] < 1 || $in['rating'] > 5) {
            $errors['rating'] = __('rating');
        }
        $set = ['rating' => $in['rating'], 'title' => $in['title'] !== '' ? $in['title'] : null, 'comment' => $in['comment'] !== '' ? $in['comment'] : null,
                'vendor_reply' => $in['vendor_reply'] !== '' ? $in['vendor_reply'] : null];
        if ($r['user_id'] === null) { // visitor review: the name shown on the site can be corrected too
            $name = trim(Helpers::str('guest_name'));
            if ($name === '' || mb_strlen($name) > 120) {
                $errors['guest_name'] = __('rv_your_name');
            }
            $set['guest_name'] = $name;
        }
        if ($errors) {
            flash('error', implode(' · ', array_unique($errors)));
            back();
        }
        $old = $this->db->fetch('SELECT rating, title, comment, vendor_reply, guest_name FROM reviews WHERE id = :id', ['id' => (int) $id]);
        if ($set['vendor_reply'] !== null && $set['vendor_reply'] !== ($old['vendor_reply'] ?? null)) {
            $set['replied_at'] = date('Y-m-d H:i:s');
        }
        $set['updated_at'] = date('Y-m-d H:i:s');
        $this->db->update('reviews', $set, 'id = :id', ['id' => (int) $id]);
        Review::recalculate((int) $r['product_id']);
        Audit::log('reviews.update', 'reviews', (int) $id, $old, array_intersect_key($set, $old));
        flash('success', __('rv_edit_saved'));
        back();
    }

    public function settings(): void
    {
        $v = !empty($_POST['review_auto_approve']) ? '1' : '0';
        $this->db->query("UPDATE settings SET value = :v WHERE `key` = 'review_auto_approve'", ['v' => $v]);
        Helpers::clearSettingsCache();
        Audit::log('settings.update', 'settings', null, null, ['review_auto_approve' => $v]);
        flash('success', __('settings_saved'));
        redirect('admin/reviews');
    }
}
