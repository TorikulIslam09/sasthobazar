<?php
declare(strict_types=1);

/**
 * Admin: Page Builder - add sections (banner, products, reviews, text, FAQ, video ...) to any storefront page,
 * at any position, with colours / spacing / width / device / schedule. Reorder, show / hide, duplicate, delete.
 * Permissions: page_builder.view / create / edit / delete.
 */
class AdminPageBuilderController extends Controller
{
    /** page key => label, CMS pages included. */
    private function pages(): array
    {
        $out = [];
        foreach (Section::PAGES as $k) {
            $out[$k] = __('pb_page_' . $k);
        }
        foreach ($this->db->fetchAll('SELECT slug, title_en, title_bn FROM pages ORDER BY sort_order, id') as $p) {
            $out['page:' . $p['slug']] = __('pb_page_cms', ['title' => tr($p['title_bn'], $p['title_en'])]);
        }
        return $out;
    }

    private function pageKey(): string
    {
        $k = Helpers::str('page') ?: 'home';
        return Section::validPage($k) ? $k : 'home';
    }

    /** Public URL of a page key (for "View page"). */
    public static function pageUrl(string $key): ?string
    {
        return match (true) {
            $key === 'home', $key === 'all' => url('/'),
            $key === 'store' => url('store'),
            $key === 'products' => url('products'),
            $key === 'offers' => url('offers'),
            $key === 'cart' => url('cart'),
            $key === 'prescription' => url('prescription'),
            str_starts_with($key, 'page:') => url('page/' . substr($key, 5)),
            default => null,
        };
    }

    public function index(): void
    {
        $page = $this->pageKey();
        PageBlocks::ensure($page); // Home / Store: built-in blocks are listed with the sections
        PageRevision::ensureInitial($page);
        $rows = $this->db->fetchAll('SELECT * FROM page_sections WHERE page_key = :p ORDER BY sort_order, id', ['p' => $page]);
        $byPos = [];
        foreach (Section::positionsFor($page) as $pos) {
            $byPos[$pos] = [];
        }
        foreach ($rows as $r) {
            $byPos[$r['position']][] = $r;
        }
        $counts = array_column($this->db->fetchAll('SELECT page_key, COUNT(*) AS n FROM page_sections GROUP BY page_key'), 'n', 'page_key');
        $this->view('admin/page_builder/index', [
            'title'  => __('page_builder'),
            'page'   => $page,
            'pages'  => $this->pages(),
            'byPos'  => $byPos,
            'counts' => $counts,
            'viewUrl' => self::pageUrl($page),
        ], 'admin');
    }

    public function create(): void
    {
        $page = $this->pageKey();
        $positions = Section::positionsFor($page);
        $pos = in_array(Helpers::str('position'), $positions, true) ? Helpers::str('position') : 'bottom';
        $type = Helpers::str('type');
        if (!isset(Section::types()[$type]) || $type === 'block') {
            $this->view('admin/page_builder/types', ['title' => __('pb_add_section'), 'page' => $page, 'pages' => $this->pages(), 'position' => $pos,
                                                     'after' => (int) Helpers::str('after'), 'back' => self::backUrl()], 'admin');
            return;
        }
        $this->form(['id' => null, 'page_key' => $page, 'position' => $pos, 'type' => $type, 'admin_label' => '', 'title_en' => '', 'title_bn' => '',
                     'settings' => '{}', 'style' => '{"card":1,"padding":"md","width":"boxed","show_on":"all"}', 'is_active' => 1, 'starts_at' => null, 'ends_at' => null]);
    }

    public function edit(string $id): void
    {
        $this->form($this->find($id));
    }

    private function find(string $id): array
    {
        $s = $this->db->fetch('SELECT * FROM page_sections WHERE id = :id', ['id' => (int) $id]);
        if (!$s) {
            $this->notFound();
        }
        return $s;
    }

    private function form(array $s): void
    {
        $old = $_SESSION['_old'] ?? null;
        if ($s['type'] === 'block') {
            $this->view('admin/page_builder/block_form', [
                'title' => __('pb_edit_section'),
                's'     => $s,
                'key'   => PageBlocks::keyOf($s),
                'style' => json_decode((string) $s['style'], true) ?: [],
            ], 'admin');
            return;
        }
        $this->view('admin/page_builder/form', [
            'title'      => $s['id'] ? __('pb_edit_section') : __('pb_add_section'),
            's'          => $s,
            'set'        => is_array($old['_set'] ?? null) ? $old['_set'] : (json_decode((string) $s['settings'], true) ?: []),
            'style'      => is_array($old['_style'] ?? null) ? $old['_style'] : (json_decode((string) $s['style'], true) ?: []),
            'old'        => is_array($old) ? $old : [],
            'fields'     => Section::types()[$s['type']][1],
            'pages'      => $this->pages(),
            'categories' => Category::allById(),
            'brands'     => $this->db->fetchAll('SELECT id, name, name_bn FROM brands WHERE is_active = 1 ORDER BY name'),
            'errors'     => $_SESSION['_errors'] ?? [],
        ], 'admin');
        unset($_SESSION['_errors']);
        Helpers::clearOld();
    }

    /**
     * Clean the posted settings for a type. Images: new upload replaces, "remove" clears, otherwise the old file stays.
     * @return array{0: array, 1: array, 2: array} [settings, errors, files to delete after save]
     */
    private function cleanSettings(string $type, array $current, ?array $given = null): array
    {
        $fields = Section::types()[$type][1];
        $import = $given !== null; // a template being inserted / imported: same cleaning, no uploads
        $in = $given ?? ($_POST['set'] ?? []);
        $in = is_array($in) ? $in : [];
        $str = static fn($v, int $max) => mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, $max);
        $out = [];
        $errors = [];
        $drop = [];
        foreach ($fields as $name => $def) {
            [$kind] = $def;
            $extra = $def[1] ?? null;
            switch ($kind) {
                case 'text_i18n':
                case 'textarea_i18n':
                case 'html_i18n':
                    $max = $kind === 'text_i18n' ? 200 : ($kind === 'textarea_i18n' ? 1000 : 60000);
                    foreach (['bn', 'en'] as $l) {
                        $v = $str($in[$name . '_' . $l] ?? '', $max);
                        $out[$name . '_' . $l] = $kind === 'html_i18n' ? Html::clean($v) : $v;
                    }
                    break;
                case 'link':
                    $v = $str($in[$name] ?? '', 255);
                    if ($v !== '' && !Menu::validLink($v)) {
                        $errors[$name] = __('appr_bad_link');
                    }
                    $out[$name] = $v;
                    break;
                case 'video':
                    $v = $str($in[$name] ?? '', 255);
                    if ($v !== '' && Section::videoEmbed($v) === null) {
                        $errors[$name] = __('pb_bad_video');
                    }
                    $out[$name] = $v;
                    break;
                case 'select':
                    $v = (string) ($in[$name] ?? '');
                    $out[$name] = in_array($v, $extra, true) ? $v : $extra[0];
                    break;
                case 'number':
                    [$min, $max, $dflt] = $extra;
                    $out[$name] = isset($in[$name]) && is_numeric($in[$name]) ? max($min, min($max, (int) $in[$name])) : $dflt;
                    break;
                case 'checkbox':
                    $out[$name] = empty($in[$name]) ? 0 : 1;
                    break;
                case 'category':
                    $v = (int) ($in[$name] ?? 0);
                    $out[$name] = isset(Category::allById()[$v]) ? $v : 0;
                    break;
                case 'brand':
                    $out[$name] = (int) ($in[$name] ?? 0);
                    break;
                case 'multi_category': // several categories / brands, stored as "3,7,12"
                case 'multi_brand':
                    $vals = is_array($in[$name] ?? null) ? $in[$name] : preg_split('/[\s,]+/', (string) ($in[$name] ?? ''));
                    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $vals))));
                    if ($kind === 'multi_category') {
                        $ids = array_values(array_filter($ids, static fn($i) => isset(Category::allById()[$i])));
                    }
                    $out[$name] = implode(',', array_slice($ids, 0, 50));
                    break;
                case 'ids':
                    $out[$name] = implode(',', array_slice(array_values(array_unique(array_filter(array_map('intval', preg_split('/[\s,]+/', $str($in[$name] ?? '', 500)))))), 0, 24));
                    break;
                case 'image':
                    if ($import) { // only an existing file in uploads/sections is accepted
                        $v = $str($in[$name] ?? '', 255);
                        $ok = $v !== '' && str_starts_with($v, 'uploads/sections/') && !str_contains($v, '..') && is_file(ROOT_PATH . '/public/' . $v);
                        $out[$name] = $ok ? $v : '';
                        break;
                    }
                    $cur = (string) ($current[$name] ?? '');
                    if ($this->previewing) { // live preview: nothing is uploaded; a new picture comes as a small data: image
                        $out[$name] = LivePreview::dataImage($_POST['_pv_img'][$name] ?? null) ?? (!empty($in['remove_' . $name]) ? '' : $cur);
                        break;
                    }
                    $f = Upload::files('img_' . $name)[0] ?? null;
                    if ($f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        if ($e = Upload::validateImage($f, 4 * 1024 * 1024)) {
                            $errors[$name] = $e;
                            $out[$name] = $cur;
                        } else {
                            $out[$name] = Upload::storeImage($f, 'sections');
                            if ($cur !== '') {
                                $drop[] = $cur;
                            }
                        }
                    } elseif (!empty($in['remove_' . $name])) {
                        $out[$name] = '';
                        if ($cur !== '') {
                            $drop[] = $cur;
                        }
                    } else {
                        $out[$name] = $cur;
                    }
                    break;
                case 'repeater':
                    $items = [];
                    foreach (array_slice(is_array($in[$name] ?? null) ? $in[$name] : [], 0, 30) as $row) {
                        if (!is_array($row)) {
                            continue;
                        }
                        $item = [];
                        foreach ($extra as $sub => $subKind) {
                            $v = $str($row[$sub] ?? '', $subKind === 'textarea' ? 1500 : 200);
                            if ($subKind === 'rating') {
                                $v = max(0, min(5, (int) $v));
                            } elseif ($subKind === 'icon' && $v !== '' && !preg_match('/^bi-[a-z0-9-]{1,40}$/', $v)) {
                                $v = '';
                            } elseif ($subKind === 'link' && $v !== '' && !Menu::validLink($v)) {
                                $v = '';
                            }
                            $item[$sub] = $v;
                        }
                        if (implode('', array_map('strval', array_diff_key($item, ['rating' => 1, 'icon' => 1]))) !== '') {
                            $items[] = $item;
                        }
                    }
                    $out[$name] = $items;
                    break;
            }
        }
        if ($type === 'banner' && ($out['image'] ?? '') === '' && !isset($errors['image'])) {
            $errors['image'] = __('pb_need_image');
        }
        return [$out, $errors, $drop];
    }

    private function cleanStyle(?array $given = null): array
    {
        $in = $given ?? (is_array($_POST['style'] ?? null) ? $_POST['style'] : []);
        if ($given !== null) { // stored style (template): bg / color are kept when they are valid
            $given['use_bg'] = ($given['bg'] ?? '') !== '' ? 1 : 0;
            $given['use_color'] = ($given['color'] ?? '') !== '' ? 1 : 0;
            $given['card'] = !isset($given['card']) || !empty($given['card']) ? 1 : 0;
            $in = $given;
        }
        $color = static fn($v) => is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : '';
        return [
            'card'    => empty($in['card']) ? 0 : 1,
            'bg'      => empty($in['use_bg']) ? '' : $color($in['bg'] ?? ''),
            'color'   => empty($in['use_color']) ? '' : $color($in['color'] ?? ''),
            'padding' => isset(Section::PADDINGS[$in['padding'] ?? '']) ? $in['padding'] : 'md',
            'width'   => ($in['width'] ?? '') === 'full' ? 'full' : 'boxed',
            'show_on' => in_array($in['show_on'] ?? '', ['all', 'desktop', 'mobile'], true) ? $in['show_on'] : 'all',
        ];
    }

    /** Common fields + validation; redirects back with errors. */
    private function save(?array $s): void
    {
        $type = $s ? $s['type'] : Helpers::str('type');
        if (!isset(Section::types()[$type]) || (!$s && $type === 'block')) {
            $this->notFound();
        }
        if ($s && $type === 'block') {
            $this->saveBlock($s);
        }
        $page = (string) ($_POST['page_key'] ?? ($s['page_key'] ?? 'home'));
        if (!Section::validPage($page)) {
            $page = 'home';
        }
        $pos = (string) ($_POST['position'] ?? 'bottom');
        if (!in_array($pos, Section::positionsFor($page), true)) {
            $pos = 'bottom';
        }
        $current = $s ? (json_decode((string) $s['settings'], true) ?: []) : [];
        [$set, $errors, $drop] = $this->cleanSettings($type, $current);
        $style = $this->cleanStyle();
        $date = static function (string $k): ?string {
            $v = trim((string) ($_POST[$k] ?? ''));
            return $v !== '' && strtotime($v) ? date('Y-m-d H:i:s', strtotime($v)) : null;
        };
        $row = [
            'page_key'    => $page,
            'position'    => $pos,
            'admin_label' => mb_substr(trim((string) ($_POST['admin_label'] ?? '')), 0, 120) ?: null,
            'title_en'    => mb_substr(trim((string) ($_POST['title_en'] ?? '')), 0, 200) ?: null,
            'title_bn'    => mb_substr(trim((string) ($_POST['title_bn'] ?? '')), 0, 200) ?: null,
            'settings'    => json_encode($set, JSON_UNESCAPED_UNICODE),
            'style'       => json_encode($style),
            'is_active'   => empty($_POST['is_active']) ? 0 : 1,
            'starts_at'   => $date('starts_at'),
            'ends_at'     => $date('ends_at'),
        ];
        if ($row['starts_at'] && $row['ends_at'] && $row['ends_at'] <= $row['starts_at']) {
            $errors['ends_at'] = __('pb_bad_schedule');
        }
        if ($errors) {
            // images uploaded in this failed attempt are removed again; the form asks to choose them again
            foreach ($set as $k => $v) {
                if (is_string($v) && str_starts_with($v, 'uploads/sections/') && ($current[$k] ?? '') !== $v) {
                    Upload::delete($v);
                    $set[$k] = (string) ($current[$k] ?? '');
                }
            }
            $_SESSION['_errors'] = $errors;
            Helpers::setOld(array_merge(array_map(static fn($v) => is_scalar($v) ? (string) $v : '', $_POST), ['_set' => $set, '_style' => $style]));
            flash('error', __('form_has_errors'));
            if ($s) {
                redirect('admin/page-builder/' . (int) $s['id'] . '/edit');
            }
            redirect('admin/page-builder/create?' . http_build_query(['page' => $page, 'position' => $pos, 'type' => $type]));
        }
        if ($s) {
            $row['updated_at'] = date('Y-m-d H:i:s');
            if ($row['page_key'] !== $s['page_key'] || $row['position'] !== $s['position']) {
                $row['sort_order'] = $this->nextSort($row['page_key'], $row['position']);
            }
            $this->db->update('page_sections', $row, 'id = :id', ['id' => (int) $s['id']]);
            Audit::log('page_builder.update', 'page_sections', (int) $s['id'], ['type' => $s['type'], 'page' => $s['page_key']], ['page' => $page, 'position' => $pos]);
            $id = (int) $s['id'];
            if ($s['page_key'] !== $page) {
                $this->rev($s['page_key'], __('rev_moved_out', ['name' => $this->nameOf($s)]));
            }
            $this->rev($page, __('rev_edited', ['name' => $this->nameOf(array_merge($s, $row))]));
        } else {
            $row += ['type' => $type, 'sort_order' => $this->nextSort($page, $pos), 'created_by' => Auth::id()];
            $id = $this->db->insert('page_sections', $row);
            if ((int) ($_POST['after'] ?? 0) > 0) { // "+ add below" on the live page
                $this->placeAfter($id, (int) $_POST['after']);
            }
            Audit::log('page_builder.create', 'page_sections', $id, null, ['type' => $type, 'page' => $page, 'position' => $pos]);
            $this->rev($page, __('rev_added', ['name' => $this->nameOf($row)]));
        }
        $this->deleteUnused($drop);
        flash('success', __('pb_saved'));
        if (empty($_POST['stay']) && ($back = self::backUrl())) {
            self::goBack($back . '#pbx-' . $id);
        }
        redirect(!empty($_POST['stay']) ? 'admin/page-builder/' . $id . '/edit' : 'admin/page-builder?page=' . rawurlencode($page) . '#s' . $id);
    }

    /** Delete uploaded image files that no section uses any more (copies made with "Duplicate" share files). */
    private function deleteUnused(array $paths): void
    {
        foreach ($paths as $v) {
            if (!is_string($v) || !str_starts_with($v, 'uploads/sections/')) {
                continue;
            }
            $needle = '%' . addcslashes(trim((string) json_encode($v), '"'), '%_\\') . '%';
            if (!$this->db->fetchColumn('SELECT 1 FROM page_sections WHERE settings LIKE :p', ['p' => $needle]) && !PageRevision::usesFile($v)
                && !$this->db->fetchColumn('SELECT 1 FROM section_templates WHERE data LIKE :p', ['p' => $needle])) {
                Upload::delete($v);
            }
        }
    }

    private function nextSort(string $page, string $pos): int
    {
        return (int) $this->db->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM page_sections WHERE page_key = :p AND position = :o', ['p' => $page, 'o' => $pos]);
    }

    public function store(): void
    {
        $this->save(null);
    }

    public function update(string $id): void
    {
        $this->save($this->find($id));
    }

    public function toggle(string $id): void
    {
        $s = $this->find($id);
        $this->db->update('page_sections', ['is_active' => (int) $s['is_active'] ? 0 : 1, 'updated_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => (int) $s['id']]);
        Audit::log('page_builder.toggle', 'page_sections', (int) $s['id'], ['is_active' => $s['is_active']], ['is_active' => (int) $s['is_active'] ? 0 : 1]);
        $this->rev($s['page_key'], __((int) $s['is_active'] ? 'rev_hidden' : 'rev_shown', ['name' => $this->nameOf($s)]));
        redirect('admin/page-builder?page=' . rawurlencode($s['page_key']) . '#s' . (int) $s['id']);
    }

    /** Up / down within its page + position (renumbers 10, 20, 30 ...). */
    public function move(string $id): void
    {
        $s = $this->find($id);
        $ids = array_map('intval', array_column($this->db->fetchAll(
            'SELECT id FROM page_sections WHERE page_key = :p AND position = :o ORDER BY sort_order, id',
            ['p' => $s['page_key'], 'o' => $s['position']]
        ), 'id'));
        $pos = array_search((int) $s['id'], $ids, true);
        $to = Helpers::str('dir') === 'up' ? $pos - 1 : $pos + 1;
        if ($pos !== false && $to >= 0 && $to < count($ids)) {
            [$ids[$pos], $ids[$to]] = [$ids[$to], $ids[$pos]];
            $this->db->transaction(function (Database $db) use ($ids): void {
                foreach ($ids as $i => $sid) {
                    $db->update('page_sections', ['sort_order' => ($i + 1) * 10], 'id = :id', ['id' => $sid]);
                }
            });
            $this->rev($s['page_key'], __('rev_moved', ['name' => $this->nameOf($s)]));
        }
        redirect('admin/page-builder?page=' . rawurlencode($s['page_key']) . '#s' . (int) $s['id']);
    }

    /** Copy (hidden until switched on). Images are shared by path, so deleting one copy's image never removes the other's file. */
    public function duplicate(string $id): void
    {
        $s = $this->find($id);
        $this->noBlock($s);
        $copy = $s;
        unset($copy['id'], $copy['created_at'], $copy['updated_at']);
        $copy['admin_label'] = mb_substr(($s['admin_label'] ?: __('pb_type_' . $s['type'])) . ' (' . __('pb_copy') . ')', 0, 120);
        $copy['is_active'] = 0;
        $copy['sort_order'] = $this->nextSort($s['page_key'], $s['position']);
        $copy['created_by'] = Auth::id();
        $newId = $this->db->insert('page_sections', $copy);
        Audit::log('page_builder.duplicate', 'page_sections', $newId, ['from' => (int) $s['id']], null);
        $this->rev($s['page_key'], __('rev_copied', ['name' => $this->nameOf($s)]));
        flash('success', __('pb_duplicated'));
        redirect('admin/page-builder?page=' . rawurlencode($s['page_key']) . '#s' . $newId);
    }

    public function destroy(string $id): void
    {
        $s = $this->find($id);
        $this->noBlock($s);
        $this->db->delete('page_sections', 'id = :id', ['id' => (int) $s['id']]);
        $this->deleteUnused(array_filter(json_decode((string) $s['settings'], true) ?: [], 'is_string'));
        Audit::log('page_builder.delete', 'page_sections', (int) $s['id'], ['type' => $s['type'], 'page' => $s['page_key']], null);
        $this->rev($s['page_key'], __('rev_deleted', ['name' => $this->nameOf($s)]));
        flash('success', __('pb_deleted'));
        redirect('admin/page-builder?page=' . rawurlencode($s['page_key']));
    }

    /** Built-in blocks are hidden, not deleted or copied. */
    private function noBlock(array $s): void
    {
        if ($s['type'] === 'block') {
            flash('error', __('pb_block_no_delete'));
            redirect('admin/page-builder?page=' . rawurlencode($s['page_key']) . '#s' . (int) $s['id']);
        }
    }

    /* ---------------- Live preview of unsaved changes ---------------- */

    /** True while building a preview (no uploads, nothing saved). */
    private bool $previewing = false;

    /**
     * POST admin/page-builder/preview: the form's current values → a draft in the session.
     * Answers JSON: the address of "this section only" and of "the whole page" with the draft in place.
     */
    public function preview(): void
    {
        $id = (int) ($_POST['_pv_id'] ?? 0);
        $s = $id ? $this->db->fetch('SELECT * FROM page_sections WHERE id = :id', ['id' => $id]) : null;
        $type = $s ? $s['type'] : Helpers::str('type');
        if (!isset(Section::types()[$type])) {
            $this->json(['ok' => false], 422);
        }
        $page = (string) ($_POST['page_key'] ?? ($s['page_key'] ?? 'home'));
        $page = Section::validPage($page) ? $page : 'home';
        $pos = (string) ($_POST['position'] ?? ($s['position'] ?? 'bottom'));
        $pos = in_array($pos, Section::positionsFor($page), true) ? $pos : ($s['position'] ?? 'bottom');
        $title = static fn(string $k) => mb_substr(trim((string) ($_POST[$k] ?? '')), 0, 200) ?: null;
        if ($type === 'block') { // built-in block: title + devices only
            $style = json_decode((string) $s['style'], true) ?: [];
            $style['show_on'] = in_array($_POST['show_on'] ?? '', ['all', 'desktop', 'mobile'], true) ? $_POST['show_on'] : 'all';
            $row = ['title_en' => $title('title_en'), 'title_bn' => $title('title_bn'), 'style' => json_encode($style)] + $s;
        } else {
            $this->previewing = true;
            [$set] = $this->cleanSettings($type, $s ? (json_decode((string) $s['settings'], true) ?: []) : []);
            $this->previewing = false;
            $row = [
                'id'         => $s ? (int) $s['id'] : 2147483000, // a new section gets a stand-in id
                'type'       => $type,
                'page_key'   => $page,
                'position'   => $pos,
                'admin_label' => null,
                'title_en'   => $title('title_en'),
                'title_bn'   => $title('title_bn'),
                'settings'   => json_encode($set, JSON_UNESCAPED_UNICODE),
                'style'      => json_encode($this->cleanStyle()),
                'sort_order' => $s && $s['page_key'] === $page && $s['position'] === $pos ? (int) $s['sort_order'] : $this->previewSort($page, $pos),
            ];
        }
        // shown even when switched off / scheduled, so the admin sees what he is making
        $row['is_active'] = 1;
        $row['starts_at'] = $row['ends_at'] = null;
        $token = LivePreview::put('section', $row);
        $this->json([
            'ok'      => true,
            'section' => $type === 'block' ? null : url('admin/page-builder/preview/' . $token),
            'page'    => LivePreview::pageUrl($row['page_key']) . '?pb_draft=' . $token . '#pb-draft',
        ]);
    }

    /** Where a new section would go: below the one it was added after, else at the end. */
    private function previewSort(string $page, string $pos): int
    {
        $after = (int) ($_POST['after'] ?? 0);
        if ($after > 0 && ($a = $this->db->fetch('SELECT sort_order FROM page_sections WHERE id = :id AND page_key = :p AND position = :o', ['id' => $after, 'p' => $page, 'o' => $pos]))) {
            return (int) $a['sort_order'];
        }
        return $this->nextSort($page, $pos);
    }

    /** GET admin/page-builder/preview/{token}: the draft section alone, with the storefront's look. */
    public function previewShow(string $token): void
    {
        $row = LivePreview::get('section', $token);
        $html = $row ? Section::renderOne($row) : '';
        $this->view('admin/page_builder/preview', [
            'title' => __('lp_title'),
            'html'  => $html,
            'page'  => $row['page_key'] ?? 'home',
        ], 'preview');
    }

    /** Built-in block: only its title (bn / en), devices, schedule and on / off can change. */
    private function saveBlock(array $s): void
    {
        $date = static function (string $k): ?string {
            $v = trim((string) ($_POST[$k] ?? ''));
            return $v !== '' && strtotime($v) ? date('Y-m-d H:i:s', strtotime($v)) : null;
        };
        $show = (string) ($_POST['show_on'] ?? 'all');
        $style = json_decode((string) $s['style'], true) ?: [];
        $style['show_on'] = in_array($show, ['all', 'desktop', 'mobile'], true) ? $show : 'all';
        $row = [
            'title_en'   => mb_substr(trim((string) ($_POST['title_en'] ?? '')), 0, 200) ?: null,
            'title_bn'   => mb_substr(trim((string) ($_POST['title_bn'] ?? '')), 0, 200) ?: null,
            'style'      => json_encode($style),
            'is_active'  => empty($_POST['is_active']) ? 0 : 1,
            'starts_at'  => $date('starts_at'),
            'ends_at'    => $date('ends_at'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($row['starts_at'] && $row['ends_at'] && $row['ends_at'] <= $row['starts_at']) {
            flash('error', __('pb_bad_schedule'));
            redirect('admin/page-builder/' . (int) $s['id'] . '/edit');
        }
        $this->db->update('page_sections', $row, 'id = :id', ['id' => (int) $s['id']]);
        Audit::log('page_builder.update', 'page_sections', (int) $s['id'], ['block' => PageBlocks::keyOf($s)], $row);
        $this->rev($s['page_key'], __('rev_edited', ['name' => $this->nameOf($s)]));
        flash('success', __('pb_saved'));
        if ($back = self::backUrl()) {
            self::goBack($back . '#pbx-' . (int) $s['id']);
        }
        redirect('admin/page-builder?page=' . rawurlencode($s['page_key']) . '#s' . (int) $s['id']);
    }

    /**
     * Drag-and-drop order: POST ids[] (top to bottom) of one page + position → sort_order 10, 20, 30 …
     * Answers JSON for the drag-and-drop list, or redirects back for a normal form post.
     */
    public function reorder(): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        $rows = $ids ? $this->db->fetchAll(
            'SELECT id, page_key, position FROM page_sections WHERE id IN (' . implode(',', $ids) . ')'
        ) : [];
        $groups = array_unique(array_map(static fn($r) => $r['page_key'] . '|' . $r['position'], $rows));
        $ok = $rows && count($rows) === count($ids) && count($groups) === 1;
        if ($ok) {
            $this->db->transaction(function (Database $db) use ($ids): void {
                foreach ($ids as $i => $sid) {
                    $db->update('page_sections', ['sort_order' => ($i + 1) * 10], 'id = :id', ['id' => $sid]);
                }
            });
            Audit::log('page_builder.reorder', 'page_sections', null, null, ['ids' => $ids]);
            $this->rev($rows[0]['page_key'], __('rev_reordered'));
        }
        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            $this->json(['ok' => $ok, 'message' => __($ok ? 'pb_order_saved' : 'v_in')], $ok ? 200 : 422);
        }
        flash($ok ? 'success' : 'error', __($ok ? 'pb_order_saved' : 'v_in'));
        redirect('admin/page-builder?page=' . rawurlencode($rows[0]['page_key'] ?? 'home'));
    }

    /** "back" = the storefront page the admin came from (live editing); only local paths are accepted. */
    private static function backUrl(): ?string
    {
        $b = (string) ($_POST['back'] ?? $_GET['back'] ?? '');
        $unsafe = str_contains($b, "\r") || str_contains($b, "\n") || str_contains($b, '\\');
        return $b !== '' && str_starts_with($b, '/') && !str_starts_with($b, '//') && !$unsafe && strlen($b) <= 500 ? $b : null;
    }

    /** Redirect to a full local path (the live page) instead of an admin route. */
    private static function goBack(string $path): void
    {
        header('Location: ' . $path, true, 302);
        exit;
    }

    /** Put a new section right after another one of the same page + position (renumbers 10, 20, 30 …). */
    private function placeAfter(int $newId, int $afterId): void
    {
        $a = $this->db->fetch('SELECT page_key, position FROM page_sections WHERE id = :id', ['id' => $afterId]);
        $n = $this->db->fetch('SELECT page_key, position FROM page_sections WHERE id = :id', ['id' => $newId]);
        if (!$a || !$n || $a['page_key'] !== $n['page_key'] || $a['position'] !== $n['position']) {
            return;
        }
        $ids = array_map('intval', array_column($this->db->fetchAll(
            'SELECT id FROM page_sections WHERE page_key = :p AND position = :o AND id <> :n ORDER BY sort_order, id',
            ['p' => $a['page_key'], 'o' => $a['position'], 'n' => $newId]
        ), 'id'));
        $at = array_search($afterId, $ids, true);
        array_splice($ids, $at === false ? count($ids) : $at + 1, 0, [$newId]);
        foreach ($ids as $i => $sid) {
            $this->db->update('page_sections', ['sort_order' => ($i + 1) * 10], 'id = :id', ['id' => $sid]);
        }
    }

    /* ---------------- Revisions ---------------- */

    /** Snapshot after a change (never breaks the change itself). */
    private function rev(string $page, string $label): void
    {
        try {
            PageRevision::capture($page, $label);
        } catch (Throwable $e) {
            error_log('[page revision] ' . $e->getMessage());
        }
    }

    /** Human name of a section / block row for revision labels. */
    private function nameOf(array $s): string
    {
        $bk = PageBlocks::keyOf($s);
        if ($bk !== '') {
            return PageBlocks::label((string) $s['page_key'], $bk);
        }
        return (string) (($s['admin_label'] ?? '') ?: (Section::title($s) ?: __('pb_type_' . ($s['type'] ?? ''))));
    }

    /** Revision history of a page. */
    public function revisions(): void
    {
        $page = $this->pageKey();
        PageRevision::ensureInitial($page);
        $this->view('admin/page_builder/revisions', [
            'title'     => __('rev_title'),
            'page'      => $page,
            'pages'     => $this->pages(),
            'revisions' => PageRevision::forPage($page),
            'viewUrl'   => self::pageUrl($page),
        ], 'admin');
    }

    /** Put the page back as it was in a revision (the current state is saved as a revision first). */
    public function restore(string $id): void
    {
        $rev = PageRevision::find((int) $id);
        if (!$rev) {
            $this->notFound();
        }
        PageRevision::restore($rev);
        Section::flush();
        Audit::log('page_builder.restore', 'page_revisions', (int) $rev['id'], null, ['page' => $rev['page_key']]);
        flash('success', __('rev_restored_ok', ['when' => dt($rev['created_at'])]));
        redirect('admin/page-builder?page=' . rawurlencode((string) $rev['page_key']));
    }

    /* ---------------- Templates ---------------- */

    private const TPL_FORMAT = 'sasthobazar-sections';

    /** A section row → template entry (portable: no ids, no page). */
    private static function toTemplate(array $s): array
    {
        return [
            'type'        => (string) $s['type'],
            'position'    => (string) $s['position'],
            'admin_label' => $s['admin_label'],
            'title_en'    => $s['title_en'],
            'title_bn'    => $s['title_bn'],
            'settings'    => json_decode((string) $s['settings'], true) ?: [],
            'style'       => json_decode((string) $s['style'], true) ?: [],
        ];
    }

    private function storeTemplate(string $name, string $kind, array $sections): int
    {
        return $this->db->insert('section_templates', [
            'name'          => mb_substr(trim($name), 0, 150) ?: __('tpl_untitled'),
            'kind'          => $kind,
            'data'          => json_encode($sections, JSON_UNESCAPED_UNICODE),
            'section_count' => count($sections),
            'created_by'    => Auth::id(),
        ]);
    }

    private function findTemplate(string $id): array
    {
        $t = $this->db->fetch('SELECT * FROM section_templates WHERE id = :id', ['id' => (int) $id]);
        if (!$t) {
            $this->notFound();
        }
        return $t;
    }

    /** Template library. */
    public function templates(): void
    {
        $this->view('admin/page_builder/templates', [
            'title'     => __('tpl_title'),
            'templates' => $this->db->fetchAll('SELECT t.*, u.name AS user_name FROM section_templates t LEFT JOIN users u ON u.id = t.created_by ORDER BY t.kind DESC, t.name'),
            'pages'     => $this->pages(),
            'page'      => $this->pageKey(),
            'position'  => Helpers::str('position'),
        ], 'admin');
    }

    /** Save one section as a template. */
    public function saveSectionTemplate(string $id): void
    {
        $s = $this->find($id);
        $this->noBlock($s);
        $tid = $this->storeTemplate((string) ($_POST['name'] ?? '') ?: $this->nameOf($s), 'section', [self::toTemplate($s)]);
        Audit::log('page_builder.template_save', 'section_templates', $tid, null, ['from_section' => (int) $s['id']]);
        flash('success', __('tpl_saved'));
        redirect('admin/page-builder/templates');
    }

    /** Save all of a page's own sections (not the built-in blocks) as one page template. */
    public function savePageTemplate(): void
    {
        $page = $this->pageKey();
        $rows = array_values(array_filter(
            $this->db->fetchAll('SELECT * FROM page_sections WHERE page_key = :p ORDER BY position, sort_order, id', ['p' => $page]),
            static fn($r) => $r['type'] !== 'block'
        ));
        if (!$rows) {
            flash('error', __('tpl_page_empty'));
            redirect('admin/page-builder?page=' . rawurlencode($page));
        }
        $pages = $this->pages();
        $tid = $this->storeTemplate((string) ($_POST['name'] ?? '') ?: ($pages[$page] ?? $page), 'page', array_map([self::class, 'toTemplate'], $rows));
        Audit::log('page_builder.template_save', 'section_templates', $tid, null, ['from_page' => $page]);
        flash('success', __('tpl_saved'));
        redirect('admin/page-builder/templates');
    }

    /** Insert a template's sections into a page (new copies, at the end of the chosen position). */
    public function insertTemplate(string $id): void
    {
        $t = $this->findTemplate($id);
        $page = (string) ($_POST['page_key'] ?? 'home');
        if (!Section::validPage($page)) {
            flash('error', __('v_in'));
            redirect('admin/page-builder/templates');
        }
        $positions = Section::positionsFor($page);
        $pos = in_array($_POST['position'] ?? '', $positions, true) ? (string) $_POST['position'] : (in_array('main', $positions, true) ? 'main' : 'bottom');
        $keepPos = !empty($_POST['keep_positions']);
        $types = Section::types();
        $n = 0;
        $firstId = 0;
        foreach (array_slice(json_decode((string) $t['data'], true) ?: [], 0, 60) as $sec) {
            $type = (string) ($sec['type'] ?? '');
            if (!isset($types[$type]) || $type === 'block') {
                continue;
            }
            [$set, $bad] = $this->cleanSettings($type, [], is_array($sec['settings'] ?? null) ? $sec['settings'] : []);
            foreach (array_keys($bad) as $k) { // invalid link / video in a template: dropped, not kept
                if (isset($set[$k]) && is_string($set[$k])) {
                    $set[$k] = '';
                }
            }
            $where = $keepPos && in_array($sec['position'] ?? '', $positions, true) ? (string) $sec['position'] : $pos;
            $newId = $this->db->insert('page_sections', [
                'page_key'    => $page,
                'position'    => $where,
                'type'        => $type,
                'admin_label' => mb_substr(trim((string) ($sec['admin_label'] ?? '')), 0, 120) ?: null,
                'title_en'    => mb_substr(trim((string) ($sec['title_en'] ?? '')), 0, 200) ?: null,
                'title_bn'    => mb_substr(trim((string) ($sec['title_bn'] ?? '')), 0, 200) ?: null,
                'settings'    => json_encode($set, JSON_UNESCAPED_UNICODE),
                'style'       => json_encode($this->cleanStyle(is_array($sec['style'] ?? null) ? $sec['style'] : [])),
                'sort_order'  => $this->nextSort($page, $where),
                'is_active'   => 1,
                'created_by'  => Auth::id(),
            ]);
            $firstId = $firstId ?: $newId;
            $n++;
        }
        if (!$n) {
            flash('error', __('tpl_nothing'));
            redirect('admin/page-builder/templates');
        }
        $this->rev($page, __('rev_template', ['name' => $t['name']]));
        Audit::log('page_builder.template_insert', 'section_templates', (int) $t['id'], null, ['page' => $page, 'sections' => $n]);
        flash('success', __('tpl_inserted', ['n' => num($n)]));
        redirect('admin/page-builder?page=' . rawurlencode($page) . '#s' . $firstId);
    }

    public function renameTemplate(string $id): void
    {
        $t = $this->findTemplate($id);
        $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150);
        if ($name !== '') {
            $this->db->update('section_templates', ['name' => $name], 'id = :id', ['id' => (int) $t['id']]);
            flash('success', __('tpl_renamed'));
        }
        redirect('admin/page-builder/templates');
    }

    public function deleteTemplate(string $id): void
    {
        $t = $this->findTemplate($id);
        $this->db->delete('section_templates', 'id = :id', ['id' => (int) $t['id']]);
        Audit::log('page_builder.template_delete', 'section_templates', (int) $t['id'], ['name' => $t['name']], null);
        flash('success', __('tpl_deleted'));
        redirect('admin/page-builder/templates');
    }

    /** Download a template as a JSON file (to keep or to use on another SasthoBazar site). */
    public function exportTemplate(string $id): void
    {
        $t = $this->findTemplate($id);
        $file = preg_replace('/[^a-z0-9]+/', '-', strtolower(Helpers::slugify((string) $t['name']) ?: 'template')) . '.json';
        header('Content-Type: application/json; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . trim($file, '-') . '"');
        header('X-Content-Type-Options: nosniff');
        echo json_encode([
            'format'   => self::TPL_FORMAT,
            'version'  => 1,
            'name'     => $t['name'],
            'kind'     => $t['kind'],
            'sections' => json_decode((string) $t['data'], true) ?: [],
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    /** Upload a template JSON file. Only known section types are kept; their settings are cleaned like the editor does. */
    public function importTemplate(): void
    {
        $f = Upload::files('file')[0] ?? null;
        $raw = $f && ($f['error'] ?? 1) === UPLOAD_ERR_OK && (int) $f['size'] <= 1048576 && is_uploaded_file((string) $f['tmp_name'])
            ? (string) file_get_contents((string) $f['tmp_name']) : '';
        $j = json_decode($raw, true);
        if (!is_array($j) || ($j['format'] ?? '') !== self::TPL_FORMAT || !is_array($j['sections'] ?? null)) {
            flash('error', __('tpl_bad_file'));
            redirect('admin/page-builder/templates');
        }
        $types = Section::types();
        $sections = [];
        foreach (array_slice($j['sections'], 0, 60) as $sec) {
            $type = is_array($sec) ? (string) ($sec['type'] ?? '') : '';
            if (!isset($types[$type]) || $type === 'block') {
                continue;
            }
            [$set, $bad] = $this->cleanSettings($type, [], is_array($sec['settings'] ?? null) ? $sec['settings'] : []);
            foreach (array_keys($bad) as $k) { // invalid link / video in a template: dropped, not kept
                if (isset($set[$k]) && is_string($set[$k])) {
                    $set[$k] = '';
                }
            }
            $sections[] = [
                'type'        => $type,
                'position'    => preg_replace('/[^a-z_]/', '', (string) ($sec['position'] ?? 'main')),
                'admin_label' => mb_substr(trim((string) ($sec['admin_label'] ?? '')), 0, 120) ?: null,
                'title_en'    => mb_substr(trim((string) ($sec['title_en'] ?? '')), 0, 200) ?: null,
                'title_bn'    => mb_substr(trim((string) ($sec['title_bn'] ?? '')), 0, 200) ?: null,
                'settings'    => $set,
                'style'       => $this->cleanStyle(is_array($sec['style'] ?? null) ? $sec['style'] : []),
            ];
        }
        if (!$sections) {
            flash('error', __('tpl_nothing'));
            redirect('admin/page-builder/templates');
        }
        $tid = $this->storeTemplate((string) ($j['name'] ?? '') ?: __('tpl_imported'), ($j['kind'] ?? '') === 'page' ? 'page' : 'section', $sections);
        Audit::log('page_builder.template_import', 'section_templates', $tid, null, ['sections' => count($sections)]);
        flash('success', __('tpl_imported_ok', ['n' => num(count($sections))]));
        redirect('admin/page-builder/templates');
    }
}
