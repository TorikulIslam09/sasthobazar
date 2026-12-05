<?php
declare(strict_types=1);

/** Admin → Settings → Go-live check: everything the public shop needs, green / yellow / red, with a link to fix each. */
class AdminGoLiveController extends Controller
{
    public function index(): void
    {
        $checks = GoLiveCheck::run();
        $this->view('admin/settings/go_live', [
            'title'   => __('gl_title'),
            'checks'  => $checks,
            'summary' => GoLiveCheck::summary($checks),
        ], 'admin');
    }
}
