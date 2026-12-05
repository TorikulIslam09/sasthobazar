<?php
declare(strict_types=1);

/** Settings → Backup → "Remove demo data" (super admin only). */
class AdminDemoDataController extends Controller
{
    private function onlySuperAdmin(): void
    {
        if (!Auth::isSuperAdmin()) {
            Auth::forbidden();
        }
    }

    public function index(): void
    {
        $this->onlySuperAdmin();
        $this->view('admin/settings/demo_data', [
            'title'   => __('dd_title'),
            'counts'  => DemoData::counts(),
            'sellers' => DemoData::sellers(),
        ], 'admin');
    }

    public function wipe(): void
    {
        $this->onlySuperAdmin();
        $groups = array_values(array_filter((array) ($_POST['groups'] ?? []), 'is_string'));
        $sellers = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['sellers'] ?? [])))));
        if (!$groups && !$sellers) {
            flash('error', __('dd_pick'));
            redirect('admin/settings/demo-data');
        }
        if (trim(Helpers::str('confirm')) !== 'DELETE') {
            flash('error', __('dd_confirm_wrong'));
            redirect('admin/settings/demo-data');
        }
        $me = User::find((int) Auth::id());
        if (!$me || !password_verify((string) ($_POST['password'] ?? ''), (string) $me['password_hash'])) {
            flash('error', __('dd_password_wrong'));
            redirect('admin/settings/demo-data');
        }
        try {
            $backup = Backup::create('beforedemowipe');
        } catch (Throwable $e) {
            flash('error', __('backup_failed') . ' ' . $e->getMessage());
            redirect('admin/settings/demo-data');
        }
        try {
            $done = DemoData::wipe($groups, $sellers);
        } catch (Throwable $e) {
            flash('error', __('dd_failed', ['file' => $backup]) . ' ' . $e->getMessage());
            redirect('admin/settings/demo-data');
        }
        Audit::log('settings.demo_wipe', 'backups', null, null, ['groups' => DemoData::expand($groups, $sellers), 'sellers' => $sellers, 'rows' => $done, 'backup' => $backup]);
        flash('success', __('dd_done', ['n' => num(array_sum($done)), 'file' => $backup]));
        redirect('admin/settings/demo-data');
    }
}
