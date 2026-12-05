<?php
/**
 * Paginator
 *   $p = new Paginator($total, 20);            // page read from ?page=
 *   $rows = $db->fetchAll("... LIMIT {$p->perPage} OFFSET {$p->offset()}");
 *   echo $p->links();
 */
declare(strict_types=1);

final class Paginator
{
    /** Page sizes staff can choose on admin / seller lists (?per_page=) */
    public const SIZES = [10, 20, 50, 100, 500, 1000];

    public int $page;
    public int $pages;

    public function __construct(public int $total, public int $perPage = 20, ?int $page = null)
    {
        $chosen = (int) ($_GET['per_page'] ?? 0);
        if (self::isPanel() && in_array($chosen, self::SIZES, true)) {
            $perPage = $chosen;
        }
        $this->perPage = max(1, min(1000, $perPage));
        $this->pages = max(1, (int) ceil($total / $this->perPage));
        $page ??= (int) ($_GET['page'] ?? 1);
        $this->page = max(1, min($this->pages, $page));
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    /** URL of $page keeping the other query parameters. */
    public function url(int $page): string
    {
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $q = $_GET;
        $q['page'] = $page;
        unset($q['lang']);
        return $path . '?' . http_build_query($q);
    }

    public function links(): string
    {
        // admin / seller lists also show the "per page" choice once there is more than the smallest page
        if ($this->pages > 1 || (self::isPanel() && $this->total > self::SIZES[0])) {
            return View::partial('partials/pagination', ['p' => $this, 'sizes' => self::isPanel() ? self::SIZES : []]);
        }
        return '';
    }

    /** Admin panel or seller panel (the storefront keeps its fixed page sizes). */
    public static function isPanel(): bool
    {
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        return (bool) preg_match('#/(admin|vendor-panel)(/|$)#', $path);
    }

    /** URL of the first page with another page size, keeping the other query parameters. */
    public function sizeUrl(int $size): string
    {
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $q = $_GET;
        unset($q['page'], $q['lang']);
        $q['per_page'] = $size;
        return $path . '?' . http_build_query($q);
    }

    public function from(): int
    {
        return $this->total === 0 ? 0 : $this->offset() + 1;
    }

    public function to(): int
    {
        return min($this->total, $this->offset() + $this->perPage);
    }
}
