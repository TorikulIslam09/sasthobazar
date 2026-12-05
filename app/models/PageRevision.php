<?php
declare(strict_types=1);

/**
 * Page builder revisions: after every change, a snapshot of ALL sections of the page (built-in blocks included)
 * is stored. A revision can be previewed on the real storefront (admins only) and restored with one click.
 * The newest KEEP revisions per page are kept.
 */
final class PageRevision
{
    public const KEEP = 50;
    /** columns copied into a snapshot (and back on restore) */
    private const COLS = ['id', 'page_key', 'position', 'type', 'admin_label', 'title_en', 'title_bn', 'settings', 'style',
                          'sort_order', 'is_active', 'starts_at', 'ends_at', 'created_by', 'created_at', 'updated_at'];

    private static function db(): Database
    {
        return Database::getInstance();
    }

    /** Current rows of a page in snapshot form. */
    public static function rowsOf(string $page): array
    {
        return self::db()->fetchAll(
            'SELECT ' . implode(', ', array_map(static fn($c) => '`' . $c . '`', self::COLS)) . ' FROM page_sections WHERE page_key = :p ORDER BY position, sort_order, id',
            ['p' => $page]
        );
    }

    /** Store a snapshot of the page as it is now. Identical to the previous one = nothing stored. */
    public static function capture(string $page, string $label): ?int
    {
        $rows = self::rowsOf($page);
        $json = json_encode($rows, JSON_UNESCAPED_UNICODE);
        $last = self::db()->fetch('SELECT id, snapshot FROM page_revisions WHERE page_key = :p ORDER BY id DESC LIMIT 1', ['p' => $page]);
        if ($last && $last['snapshot'] === $json) {
            return null;
        }
        $id = self::db()->insert('page_revisions', [
            'page_key'      => $page,
            'label'         => mb_substr($label, 0, 190),
            'snapshot'      => $json,
            'section_count' => count($rows),
            'created_by'    => Auth::id(),
        ]);
        // keep the newest KEEP per page
        $cut = self::db()->fetchColumn('SELECT id FROM page_revisions WHERE page_key = :p ORDER BY id DESC LIMIT 1 OFFSET ' . self::KEEP, ['p' => $page]);
        if ($cut) {
            self::db()->query('DELETE FROM page_revisions WHERE page_key = :p AND id <= :c', ['p' => $page, 'c' => (int) $cut]);
        }
        return $id;
    }

    /** First visit of a page in the builder: remember how it looked before anything was changed. */
    public static function ensureInitial(string $page): void
    {
        if (!self::db()->fetchColumn('SELECT 1 FROM page_revisions WHERE page_key = :p LIMIT 1', ['p' => $page])) {
            self::capture($page, __('rev_initial'));
        }
    }

    public static function find(int $id): ?array
    {
        $r = self::db()->fetch('SELECT * FROM page_revisions WHERE id = :id', ['id' => $id]);
        return $r ?: null;
    }

    public static function forPage(string $page): array
    {
        return self::db()->fetchAll(
            'SELECT r.id, r.page_key, r.label, r.section_count, r.created_at, u.name AS user_name
               FROM page_revisions r LEFT JOIN users u ON u.id = r.created_by
              WHERE r.page_key = :p ORDER BY r.id DESC',
            ['p' => $page]
        );
    }

    /** Snapshot rows of a revision (for preview / restore). */
    public static function rows(array $rev): array
    {
        $rows = json_decode((string) $rev['snapshot'], true);
        return is_array($rows) ? $rows : [];
    }

    /**
     * Put a page back exactly as in the revision. The current state is saved as a revision first,
     * so a restore can itself be undone.
     */
    public static function restore(array $rev): void
    {
        $page = (string) $rev['page_key'];
        self::capture($page, __('rev_before_restore'));
        $rows = self::rows($rev);
        self::db()->transaction(function (Database $db) use ($page, $rows): void {
            $db->query('DELETE FROM page_sections WHERE page_key = :p', ['p' => $page]);
            foreach ($rows as $r) {
                $row = array_intersect_key($r, array_flip(self::COLS));
                $row['page_key'] = $page;
                // keep the old id unless another page uses it by now
                if (!empty($row['id']) && $db->fetchColumn('SELECT 1 FROM page_sections WHERE id = :id', ['id' => (int) $row['id']])) {
                    unset($row['id']);
                }
                $db->insert('page_sections', $row);
            }
        });
        self::capture($page, __('rev_restored', ['n' => num((int) $rev['id'])]));
    }

    /** Is an uploaded file still used by some revision? (then it must not be deleted) */
    public static function usesFile(string $path): bool
    {
        $needle = '%' . addcslashes(trim((string) json_encode($path), '"'), '%_\\') . '%';
        return (bool) self::db()->fetchColumn('SELECT 1 FROM page_revisions WHERE snapshot LIKE :p LIMIT 1', ['p' => $needle]);
    }

    /* ---------------- Preview: the storefront shows a revision instead of the live sections ---------------- */

    private static ?array $preview = null;

    /** Called on every storefront request: ?pb_rev=ID (admins with page_builder.view only). */
    public static function bootPreview(): void
    {
        $id = (int) ($_GET['pb_rev'] ?? 0);
        if ($id < 1 || !Auth::check() || !Auth::can('page_builder.view')) {
            return;
        }
        $rev = self::find($id);
        if ($rev) {
            self::$preview = ['id' => $id, 'page' => (string) $rev['page_key'], 'rows' => self::rows($rev), 'label' => (string) $rev['label'], 'at' => (string) $rev['created_at']];
        }
    }

    private static bool $booted = false;

    public static function preview(): ?array
    {
        if (!self::$booted) {
            self::$booted = true;
            self::bootPreview();
        }
        return self::$preview;
    }

    /** Rows to use for a page while previewing a revision of it (null = use the live rows). */
    public static function previewRows(string $page): ?array
    {
        $p = self::preview();
        return $p && $p['page'] === $page ? $p['rows'] : null;
    }
}
