<?php
declare(strict_types=1);

/**
 * Named sliders (Banners → Sliders). Each slider keeps its own slides; slides are banners with position = 'slider'
 * and are added / edited with the normal banner form (admin/banners/create?slider=ID). Uses the banners.* permissions.
 */
class AdminSliderController extends Controller
{
    public function index(): void
    {
        $this->view('admin/sliders/index', [
            'title'   => __('sliders'),
            'sliders' => Slider::allWithCounts(),
        ], 'admin');
    }

    /** One slider: its settings + its slides (reorder, pause, edit, delete, add). */
    public function show(string $id): void
    {
        $s = $this->slider((int) $id);
        $this->view('admin/sliders/show', [
            'title'  => $s['name'],
            'slider' => $s,
            'slides' => Slider::slides((int) $s['id']),
        ], 'admin');
    }

    public function create(): void
    {
        $this->form(null, ['show_on' => 'none', 'is_active' => '1', 'sort_order' => '0']);
    }

    public function edit(string $id): void
    {
        $s = $this->slider((int) $id);
        $this->form($s, $s);
    }

    public function store(): void
    {
        $data = $this->validated('admin/sliders/create');
        $id = Slider::create($data);
        $this->onlyOneMain($id, $data['show_on']);
        flash('success', __('slider_saved'));
        redirect('admin/sliders/' . $id);
    }

    public function update(string $id): void
    {
        $s = $this->slider((int) $id);
        $data = $this->validated('admin/sliders/' . (int) $s['id'] . '/edit');
        Slider::updateById((int) $s['id'], $data);
        $this->onlyOneMain((int) $s['id'], $data['show_on']);
        flash('success', __('slider_saved'));
        redirect('admin/sliders/' . (int) $s['id']);
    }

    public function toggle(string $id): void
    {
        $s = $this->slider((int) $id);
        Slider::updateById((int) $s['id'], ['is_active' => (int) $s['is_active'] ? 0 : 1]);
        flash('success', __('slider_saved'));
        back();
    }

    /** Deletes the slider and its slides (and their pictures). */
    public function destroy(string $id): void
    {
        $s = $this->slider((int) $id);
        foreach (Slider::slides((int) $s['id']) as $b) {
            Banner::deleteById((int) $b['id']);
            foreach (['image', 'image_mobile'] as $k) {
                if ($b[$k] && !str_starts_with((string) $b[$k], 'uploads/demo/')) {
                    Upload::delete($b[$k]);
                }
            }
        }
        Slider::deleteById((int) $s['id']);
        flash('success', __('slider_deleted'));
        redirect('admin/sliders');
    }

    /** Drag-and-drop order of the slides: POST ids[] in the new order (JSON answer). */
    public function reorder(string $id): void
    {
        $s = $this->slider((int) $id);
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        $own = array_map('intval', array_column(Slider::slides((int) $s['id']), 'id'));
        $n = 0;
        foreach ($ids as $bid) {
            if (in_array($bid, $own, true)) {
                $this->db->query('UPDATE banners SET sort_order = :o WHERE id = :id', ['o' => ++$n, 'id' => $bid]);
            }
        }
        $this->json(['ok' => true, 'message' => __('slider_order_saved')]);
    }

    private function slider(int $id): array
    {
        $s = Slider::find($id);
        if (!$s) {
            $this->notFound();
        }
        return $s;
    }

    private function form(?array $slider, array $defaults): void
    {
        $old = $_SESSION['_old'] ?? null;
        $this->view('admin/sliders/form', [
            'title'  => __($slider ? 'edit_slider' : 'add_slider'),
            'slider' => $slider,
            'input'  => is_array($old) ? $old : $defaults,
            'errors' => $_SESSION['_errors'] ?? [],
        ], 'admin');
        unset($_SESSION['_errors']);
        Helpers::clearOld();
    }

    private function validated(string $formPath): array
    {
        $in = $this->postData();
        $errors = $this->validate($in, [
            'name'       => 'required|max:120',
            'note'       => 'max:255',
            'show_on'    => 'required|in:' . implode(',', Slider::SHOW_ON),
            'sort_order' => 'integer',
        ]);
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            Helpers::setOld($in);
            flash('error', __('form_has_errors'));
            redirect($formPath);
        }
        return [
            'name'       => trim((string) $in['name']),
            'note'       => trim((string) ($in['note'] ?? '')) ?: null,
            'show_on'    => $in['show_on'],
            'sort_order' => (int) ($in['sort_order'] ?? 0),
            'is_active'  => !empty($in['is_active']) ? 1 : 0,
        ];
    }

    /** Only one slider can be the home (or store) main slider. */
    private function onlyOneMain(int $id, string $showOn): void
    {
        if ($showOn !== 'none') {
            $this->db->query("UPDATE sliders SET show_on = 'none' WHERE show_on = :p AND id <> :id", ['p' => $showOn, 'id' => $id]);
        }
    }
}
