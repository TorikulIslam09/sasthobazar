<?php
declare(strict_types=1);

/**
 * "View as": the super admin opens an employee's admin panel, a seller's vendor panel or a customer's account
 * without their password. A bar on every page shows it and brings the admin back. Super admin only; never
 * another super admin; passwords can't be changed meanwhile; every start / stop is in the audit log.
 */
class AdminViewAsController extends Controller
{
    private const HOME = ['employee' => 'admin', 'vendor' => 'vendor-panel', 'customer' => 'account'];

    public function start(string $id): void
    {
        if (!Auth::isSuperAdmin()) {
            Auth::forbidden();
        }
        $back = trim(Helpers::str('back'), '/');
        $back = preg_match('#^admin(/[A-Za-z0-9/_\-?=&%.]*)?$#', $back) ? $back : 'admin';
        $u = $this->db->fetch('SELECT * FROM users WHERE id = :id AND deleted_at IS NULL', ['id' => (int) $id]);
        if (!$u || !isset(self::HOME[$u['user_type']]) || (int) $u['id'] === Auth::id()) {
            $this->notFound();
        }
        if ($u['status'] !== 'active') {
            flash('error', __('va_not_active'));
            redirect($back);
        }
        Auth::startViewAs($u, $back);
        flash('info', __('va_started', ['name' => $u['name']]));
        redirect(self::HOME[$u['user_type']]);
    }

    /** From the bar on any page (storefront, vendor panel or admin), so it has no panel guard. */
    public function stop(): void
    {
        $back = Auth::stopViewAs();
        if ($back === null) {
            redirect('');
        }
        flash('success', __('va_stopped'));
        redirect($back);
    }
}
