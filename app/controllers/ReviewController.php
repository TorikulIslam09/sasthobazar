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
        $makeAccount = $userId === 0 && !empty($in['make_account']);
        if ($userId === 0) {
            $rules = ['guest_name' => 'required|max:120', 'guest_phone' => 'required|phone', 'comment' => 'required|max:2000'] + $rules;
        }
        if ($makeAccount) {
            $rules['password'] = 'required|min:8|max:72';
        }
        $errors = $this->validate($in, $rules);
        if ($makeAccount && !isset($errors['guest_phone']) && User::phoneExists(Auth::normalizePhone((string) $in['guest_phone']))) {
            $errors['guest_phone'] = __('rv_phone_has_account');
        }
        if ($makeAccount && !$errors) {
            // same limit as the sign-up page: at most 5 new accounts per IP per hour
            $rateKey = 'register|' . Helpers::clientIp();
            if (RateLimiter::tooMany($rateKey, 5)) {
                $errors['password'] = __('register_too_many', ['minutes' => num((int) ceil(RateLimiter::availableIn($rateKey) / 60))]);
            } else {
                RateLimiter::hit($rateKey, 3600);
            }
        }
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            unset($in['password']);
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

        if ($makeAccount) {
            // new customer account from the review form: log in, then the review is saved as theirs
            $phone = Auth::normalizePhone((string) $in['guest_phone']);
            $userId = User::createCustomer(trim((string) $in['guest_name']), $phone, null, (string) $in['password']);
            Auth::audit('user.register', 'user', $userId, null, ['via' => 'review'], $userId);
            Auth::login(User::find($userId));
            Cart::mergeGuest($userId);
            $linked = Guest::linkOrders(User::find($userId));
            Guest::clear();
            if ($linked > 0) {
                flash('info', __('guest_orders_linked', ['n' => num($linked)]));
            }
            flash('success', __('registered'));
        }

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
