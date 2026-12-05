<?php
declare(strict_types=1);

/** Admin top bar helpers (any staff member): live numbers and quick search (JSON). */
class AdminQuickController extends Controller
{
    /** Sidebar badges + today's sales, refreshed by the top bar every minute. */
    public function pulse(): void
    {
        $p = AdminNav::pulse(true);
        header('Cache-Control: no-store');
        $this->json([
            'badges' => array_map(static fn($b) => ['n' => $b[0], 'label' => $b[0] > 99 ? '99+' : num($b[0]), 'c' => $b[1]], $p['badges']),
            'today'  => $p['today'] ? ['orders' => num($p['today']['orders']), 'total' => money($p['today']['total'])] : null,
        ]);
    }

    public function search(): void
    {
        header('Cache-Control: no-store');
        $key = 'adm_search:' . (int) Auth::id();
        if (RateLimiter::tooMany($key, 120)) {
            $this->json(['results' => []]);
        }
        RateLimiter::hit($key, 60);
        $this->json(['results' => AdminNav::search(Helpers::str('q'))]);
    }
}
