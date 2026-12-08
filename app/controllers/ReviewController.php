<?php
declare(strict_types=1);

/** Anyone can post a product review (one per product): customers with their account, visitors with a name and mobile number. */
class ReviewController extends Controller
{
    public function store(string $id): void
    {
        $product = $this->db->fetch(
            "SELECT id, slug, vendor_id, name_en FROM products WHERE id = :id AND status = 'active' AND deleted_at IS NULL",
            ['id' => (int) $id]
        );
        if (!$product) {
            $this->notFound();
        }
        $back = Storefront::url($product) . '#reviews';

        $in = $this->postData();
        $userId = Auth::type() === 'customer' ? (int) Auth::id() : 0;
        if ($userId === 0 && trim((string) ($in['website'] ?? '')) !== '') {
            // hidden field that only bots fill in
            flash('success', __('review_pending'));
            redirect($back);
        }
        $rules = [
            'rating'  => 'required|in:1,2,3,4,5',
            'title'   => 'max:200',
            'comment' => 'max:2000',
        ];
        if ($userId === 0) {
            $rules = ['guest_name' => 'required|max:120', 'guest_phone' => 'required|phone', 'comment' => 'required|max:2000'] + $rules;
        }
        $errors = $this->validate($in, $rules);
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            Helpers::setOld($in);
            flash('error', __('form_has_errors'));
            redirect(Storefront::url($product) . '#writeReview');
        }

        $key = $userId ? 'review:' . $userId : 'review:ip:' . Helpers::clientIp();
        if (RateLimiter::tooMany($key, Review::MAX_PER_HOUR)) {
            flash('error', __('too_many_requests'));
            redirect($back);
        }
        RateLimiter::hit($key, 3600);

        $result = Review::submit(
            $userId,
            $product,
            (int) $in['rating'],
            ($in['title'] ?? '') !== '' ? $in['title'] : null,
            ($in['comment'] ?? '') !== '' ? $in['comment'] : null,
            $userId ? null : ['name' => trim((string) $in['guest_name']), 'phone' => Auth::normalizePhone((string) $in['guest_phone'])]
        );
        flash($result === 'duplicate' ? 'warning' : 'success', __('review_' . $result));
        redirect($back);
    }
}
