<?php
declare(strict_types=1);

/**
 * Visual page builder (Admin → Page Builder).
 *  index      list of pages that can be built (Home, Store, every CMS page) + "New page"
 *  editor     full-screen editor: widgets left, the real page in the middle (an iframe, ?pb_canvas=1), settings right
 *  draft      the editor saves its tree here while you work (visitors do not see drafts)
 *  publish    visitors see the draft from now on (a revision keeps a copy)
 *  unpublish  back to the page's old design (the draft is kept)
 * Every tree is cleaned by PageLayout::sanitize() before it is stored.
 */
class AdminBuilderController extends Controller
{
    /** page key from the request (home | store | page:{slug} of an existing page) or 404 */
    private function key(?string $given = null): string
    {
        $k = trim((string) ($given ?? ($_GET['page'] ?? $_POST['page'] ?? '')));
        if (!PageLayout::editable($k)) {
            if ($this->wantsJson()) {
                $this->json(['error' => __('pbe_bad_page')], 404);
            }
            $this->notFound();
        }
        return $k;
    }

    private function wantsJson(): bool
    {
        return str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') || str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json');
    }

    /** JSON body of a fetch() POST. */
    private function body(): array
    {
        $raw = (string) file_get_contents('php://input', false, null, 0, 4 * 1024 * 1024);
        $d = json_decode($raw, true);
        return is_array($d) ? $d : [];
    }

    private function userId(): int
    {
        return (int) (Auth::user()['id'] ?? 0);
    }

    public function index(): void
    {
        $rows = [];
        try {
            foreach ($this->db->fetchAll('SELECT page_key, published IS NOT NULL AS live, draft <> published OR (published IS NULL AND draft IS NOT NULL) AS changed, updated_at, published_at FROM page_layouts') as $r) {
                $rows[$r['page_key']] = $r;
            }
        } catch (Throwable) {
            flash('error', __('pbe_not_migrated'));
        }
        $pages = [];
        foreach (['home', 'store'] as $k) {
            $pages[] = ['key' => $k, 'name' => __('pb_page_' . $k), 'url' => PageLayout::pageUrl($k), 'icon' => $k === 'home' ? 'bi-house' : 'bi-shop', 'active' => 1, 'state' => $rows[$k] ?? null];
        }
        foreach (PageLayout::SYSTEM as $k => $icon) {
            $pages[] = ['key' => $k, 'name' => __('pb_page_' . $k), 'url' => PageLayout::pageUrl($k), 'icon' => $icon, 'active' => 1, 'state' => $rows[$k] ?? null];
        }
        foreach ($this->db->fetchAll('SELECT id, slug, title_en, title_bn, is_active FROM pages ORDER BY sort_order, id') as $p) {
            $k = 'page:' . $p['slug'];
            $pages[] = ['key' => $k, 'name' => tr($p['title_bn'], $p['title_en']), 'url' => PageLayout::pageUrl($k), 'icon' => 'bi-file-earmark-text',
                        'active' => (int) $p['is_active'], 'state' => $rows[$k] ?? null, 'id' => (int) $p['id']];
        }
        $this->view('admin/builder/index', ['title' => __('page_builder'), 'pages' => $pages], 'admin');
    }

    /** New CMS page made with the builder (starts with a heading; hidden until published). */
    public function createPage(): void
    {
        $in = $this->postData();
        $titleEn = mb_substr(trim((string) ($in['title_en'] ?? '')), 0, 200);
        $titleBn = mb_substr(trim((string) ($in['title_bn'] ?? '')), 0, 200);
        $slug = strtolower(trim((string) ($in['slug'] ?? '')));
        if ($slug === '') {
            $slug = Helpers::slugify($titleEn !== '' ? $titleEn : $titleBn);
        }
        if ($titleEn === '' || !preg_match('/^[a-z0-9-]{1,180}$/', $slug)) {
            flash('error', __('pbe_page_need_title'));
            redirect('admin/builder');
        }
        if ($this->db->fetchColumn('SELECT 1 FROM pages WHERE slug = :s', ['s' => $slug])) {
            flash('error', __('pbe_slug_taken', ['slug' => $slug]));
            redirect('admin/builder');
        }
        $id = $this->db->insert('pages', [
            'slug' => $slug, 'title_en' => $titleEn, 'title_bn' => $titleBn !== '' ? $titleBn : null,
            'content_en' => '', 'content_bn' => '', 'show_in_footer' => !empty($in['show_in_footer']) ? 1 : 0,
            'sort_order' => (int) $this->db->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM pages'), 'is_active' => 0,
        ]);
        $key = 'page:' . $slug;
        $tree = PageLayout::sanitize(['sections' => [PageLayout::container([12], [[
            PageLayout::widget('heading', ['text_en' => $titleEn, 'text_bn' => $titleBn, 'tag' => 'h1', 'size' => 'lg'], $key),
            PageLayout::widget('text', [], $key),
        ]])]], $key);
        PageLayout::saveDraft($key, $tree, $this->userId());
        Audit::log('pages.create', 'pages', $id, null, ['slug' => $slug, 'builder' => true]);
        redirect('admin/builder/edit?page=' . rawurlencode($key));
    }

    /** The full-screen editor. */
    public function editor(): void
    {
        $key = $this->key();
        try {
            $tree = PageLayout::editorTree($key);
            $row = PageLayout::row($key);
            if (!$row || $row['draft'] === null) { // first visit: the converted page becomes the draft (visitors still see the old design)
                PageLayout::saveDraft($key, $tree, $this->userId());
                $row = PageLayout::row($key);
            }
        } catch (Throwable) { // page_layouts table missing → migrations not run yet
            flash('error', __('pbe_not_migrated'));
            redirect('admin/builder');
        }
        $pages = [['home', __('pb_page_home')], ['store', __('pb_page_store')]];
        foreach (array_keys(PageLayout::SYSTEM) as $k) {
            $pages[] = [$k, __('pb_page_' . $k)];
        }
        foreach ($this->db->fetchAll('SELECT slug, title_en, title_bn FROM pages ORDER BY sort_order, id') as $p) {
            $pages[] = ['page:' . $p['slug'], tr($p['title_bn'], $p['title_en'])];
        }
        $active = 1;
        if (str_starts_with($key, 'page:')) {
            $active = (int) $this->db->fetchColumn('SELECT is_active FROM pages WHERE slug = :s', ['s' => substr($key, 5)]);
        }
        $this->view('admin/builder/editor', [
            'title'     => __('pbe_title') . ' · ' . PageLayout::pageName($key),
            'key'       => $key,
            'name'      => PageLayout::pageName($key),
            'tree'      => $tree,
            'live'      => $row && $row['published'] !== null,
            'changed'   => $row && $row['draft'] !== $row['published'],
            'pageOn'    => $active,
            'pages'     => $pages,
            'schema'    => PageLayout::schema($key),
            'canvasUrl' => PageLayout::pageUrl($key) . (str_contains(PageLayout::pageUrl($key), '?') ? '&' : '?') . 'pb_canvas=1',
            'previewUrl' => PageLayout::pageUrl($key) . '?pb_preview=1',
        ], null);
    }

    /** POST JSON {page, tree} → clean + store as the draft. */
    public function draft(): void
    {
        $d = $this->body();
        $key = $this->key((string) ($d['page'] ?? ''));
        $tree = PageLayout::sanitize($d['tree'] ?? [], $key);
        PageLayout::saveDraft($key, $tree, $this->userId());
        $row = PageLayout::row($key);
        $this->json(['ok' => true, 'tree' => $tree, 'changed' => $row && $row['draft'] !== $row['published']]);
    }

    /** POST JSON {page, tree?} → (save +) publish. */
    public function publish(): void
    {
        $d = $this->body();
        $key = $this->key((string) ($d['page'] ?? ''));
        if (isset($d['tree'])) {
            PageLayout::saveDraft($key, PageLayout::sanitize($d['tree'], $key), $this->userId());
        }
        try {
            PageLayout::publish($key, $this->userId());
        } catch (RuntimeException) {
            $this->json(['error' => __('pbe_nothing_to_publish')], 422);
        }
        if (!empty($d['show_page']) && str_starts_with($key, 'page:')) { // a hidden CMS page goes live with its first publish
            $this->db->query('UPDATE pages SET is_active = 1 WHERE slug = :s', ['s' => substr($key, 5)]);
        }
        Section::flush();
        Audit::log('page_builder.publish', 'page_layouts', null, null, ['page' => $key]);
        $this->json(['ok' => true, 'message' => __('pbe_published')]);
    }

    /** Back to the old design (blocks / sections / page text). The draft is kept for later. */
    public function unpublish(): void
    {
        $d = $this->body();
        $key = $this->key((string) ($d['page'] ?? ''));
        PageLayout::unpublish($key);
        Audit::log('page_builder.unpublish', 'page_layouts', null, null, ['page' => $key]);
        $this->json(['ok' => true, 'message' => __('pbe_unpublished_done')]);
    }

    /** Revisions of a page (newest first) or one revision's tree (?id=). */
    public function revisions(): void
    {
        $key = $this->key();
        $id = (int) ($_GET['id'] ?? 0);
        if ($id) {
            $r = $this->db->fetch('SELECT data FROM page_layout_revisions WHERE id = :id AND page_key = :k', ['id' => $id, 'k' => $key]);
            if (!$r) {
                $this->json(['error' => __('pbe_not_found')], 404);
            }
            $this->json(['tree' => PageLayout::sanitize(json_decode((string) $r['data'], true) ?: [], $key)]);
        }
        $rows = $this->db->fetchAll(
            'SELECT r.id, r.created_at, u.name FROM page_layout_revisions r LEFT JOIN users u ON u.id = r.created_by WHERE r.page_key = :k ORDER BY r.id DESC LIMIT 30',
            ['k' => $key]
        );
        $this->json(array_map(static fn($r) => ['id' => (int) $r['id'], 'when' => dt($r['created_at'], 'd M Y, h:i A'), 'by' => (string) ($r['name'] ?? '')], $rows));
    }

    /** Ready-made trees: "home" (the agreed 22-part homepage), "legacy" (the page's old design converted again). */
    public function template(): void
    {
        $key = $this->key();
        $name = (string) ($_GET['name'] ?? '');
        $tree = match ($name) {
            'home' => PageLayout::homeTemplate(),
            'legacy' => PageLayout::fromLegacy($key),
            default => null,
        };
        if ($tree === null) {
            $this->json(['error' => __('pbe_not_found')], 404);
        }
        $this->json(['tree' => PageLayout::sanitize($tree, $key)]);
    }

    /** Image upload from the settings panel → {path, url}. */
    public function upload(): void
    {
        $f = Upload::files('image')[0] ?? null;
        if (!$f) {
            $this->json(['error' => __('upload_failed', ['name' => ''])], 422);
        }
        if ($err = Upload::validateImage($f, 5 * 1024 * 1024)) {
            $this->json(['error' => $err], 422);
        }
        try {
            $path = Upload::storeImage($f, 'sections');
        } catch (Throwable $e) {
            error_log('[builder upload] ' . $e->getMessage());
            $this->json(['error' => __('upload_failed', ['name' => (string) ($f['name'] ?? '')])], 500);
        }
        $this->json(['path' => $path, 'url' => url($path)]);
    }

    /** Product search for "Pick products" (?q= text, or ?ids=1,2 for the names of picked ones). */
    public function products(): void
    {
        $ids = ProductQuery::ints($_GET['ids'] ?? '');
        if ($ids) {
            $rows = $this->db->fetchAll('SELECT id, name_en, name_bn, sku, status FROM products WHERE id IN (' . implode(',', array_slice($ids, 0, 60)) . ') AND deleted_at IS NULL');
        } else {
            $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
            if (mb_strlen($q) < 2) {
                $this->json([]);
            }
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $rows = $this->db->fetchAll(
                'SELECT id, name_en, name_bn, sku, status FROM products
                  WHERE deleted_at IS NULL AND (name_en LIKE :a OR name_bn LIKE :b OR sku = :c OR generic_name LIKE :d)
               ORDER BY status = \'active\' DESC, sold_count DESC, id DESC LIMIT 20',
                ['a' => $like, 'b' => $like, 'c' => $q, 'd' => $like]
            );
        }
        $this->json(array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => tr($r['name_bn'], $r['name_en']), 'sku' => (string) $r['sku'], 'active' => $r['status'] === 'active'], $rows));
    }
}
