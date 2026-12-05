<?php
declare(strict_types=1);

/** Printable staff ID card (front + back). Needs a profile photo. */
class AdminIdCardController extends Controller
{
    /** My own card (any staff member). */
    public function mine(): void
    {
        $u = User::findStaff((int) Auth::id());
        if (!$u) {
            $this->notFound();
        }
        $this->show($u, true);
    }

    /** An employee's card (Employees → ID card). */
    public function employee(string $id): void
    {
        $u = User::findStaff((int) $id);
        if (!$u) {
            $this->notFound();
        }
        if ((int) $u['id'] === Auth::id()) {
            redirect('admin/profile/id-card');
        }
        if ($u['user_type'] === 'super_admin' && !Auth::isSuperAdmin()) {
            Auth::forbidden();
        }
        $this->show($u, false);
    }

    /** A seller's card (Vendors → shop page → ID card). */
    public function vendor(string $id): void
    {
        $v = $this->db->fetch('SELECT user_id FROM vendors WHERE id = :id AND deleted_at IS NULL', ['id' => (int) $id]);
        $u = $v ? User::find((int) $v['user_id']) : null;
        if (!$u || $u['user_type'] !== 'vendor') {
            $this->notFound();
        }
        $this->show($u, false, 'admin/vendors/' . (int) $id);
    }

    private function show(array $u, bool $mine, ?string $back = null): void
    {
        self::render($u, $mine, $back ?? ($mine ? 'admin/profile' : 'admin/employees'), 'admin/profile');
    }

    /** Shared with the vendor panel. */
    public static function render(array $u, bool $mine, string $backUrl, string $photoUrl): void
    {
        View::render('admin/id_card/show', [
            'title'    => __('idc_title') . ' - ' . $u['name'],
            'card'     => IdCard::ready($u) ? IdCard::data($u) : null,
            'user'     => $u,
            'mine'     => $mine,
            'backUrl'  => $backUrl,
            'photoUrl' => $photoUrl,
        ], null);
    }
}
