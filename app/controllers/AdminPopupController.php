<?php
declare(strict_types=1);

/** Popups: promotional / banner popups and age verification (uses the banners.* permissions). */
class AdminPopupController extends Controller
{
    public function index(): void
    {
        $this->view('admin/popups/index', [
            'title'  => __('popups'),
            'popups' => $this->db->fetchAll("SELECT * FROM popups ORDER BY FIELD(type, 'age', 'promo'), sort_order, id"),
        ], 'admin');
    }

    public function create(): void
    {
        $type = Helpers::str('type') === 'age' ? 'age' : 'promo';
        $this->form(null, [
            'type' => $type, 'layout' => 'center', 'size' => 'md', 'animation' => 'zoom', 'show_on' => $type === 'age' ? 'categories' : 'all',
            'trigger_type' => 'delay', 'trigger_value' => '3', 'frequency' => 'day', 'device' => 'all', 'lang' => 'all',
            'min_age' => '18', 'remember_days' => '30', 'sort_order' => '0', 'is_active' => '1', 'category_ids' => [],
        ]);
    }

    public function edit(string $id): void
    {
        $p = $this->popup((int) $id);
        $in = $p;
        foreach (['starts_at', 'ends_at'] as $k) {
            $in[$k] = $p[$k] ? date('Y-m-d\TH:i', strtotime($p[$k])) : '';
        }
        $in['category_ids'] = Popup::categoryIds($p);
        $this->form($p, $in);
    }

    private function popup(int $id): array
    {
        $p = Popup::find($id);
        if (!$p) {
            $this->notFound();
        }
        return $p;
    }

    private function form(?array $popup, array $defaults): void
    {
        $old = $_SESSION['_old'] ?? null;
        $input = is_array($old) ? $old : $defaults;
        $input['category_ids'] = array_map('intval', is_array($input['category_ids'] ?? null) ? $input['category_ids'] : []);
        $this->view('admin/popups/form', [
            'title'      => __($popup ? 'pop_edit' : 'pop_add'),
            'popup'      => $popup,
            'input'      => $input,
            'errors'     => $_SESSION['_errors'] ?? [],
            'categories' => Category::tree(),
        ], 'admin');
        unset($_SESSION['_errors']);
        Helpers::clearOld();
    }

    public function store(): void
    {
        [$data, $image] = $this->validated(null, 'admin/popups/create?type=' . (($_POST['type'] ?? '') === 'age' ? 'age' : 'promo'));
        Popup::create($data + ['image' => $image]);
        flash('success', __('pop_saved'));
        redirect('admin/popups');
    }

    public function update(string $id): void
    {
        $p = $this->popup((int) $id);
        [$data, $image] = $this->validated($p, 'admin/popups/' . (int) $id . '/edit');
        if ($image !== null) {
            Upload::delete($p['image']);
            $data['image'] = $image;
        } elseif (!empty($_POST['remove_image'])) {
            Upload::delete($p['image']);
            $data['image'] = null;
        }
        Popup::updateById((int) $id, $data);
        flash('success', __('pop_saved'));
        redirect('admin/popups');
    }

    public function toggle(string $id): void
    {
        $p = $this->popup((int) $id);
        Popup::updateById((int) $id, ['is_active' => (int) $p['is_active'] ? 0 : 1]);
        flash('success', __('pop_saved'));
        back();
    }

    public function destroy(string $id): void
    {
        $p = $this->popup((int) $id);
        Popup::deleteById((int) $id);
        if (!str_starts_with((string) $p['image'], 'uploads/demo/')) {
            Upload::delete($p['image']);
        }
        flash('success', __('pop_deleted'));
        redirect('admin/popups');
    }

    /** The switches above the list. */
    public function saveSettings(): void
    {
        Setting::saveMany([
            'popups_enabled'       => [empty($_POST['popups_enabled']) ? '0' : '1', 'popups', 'bool'],
            'popups_skip_checkout' => [empty($_POST['popups_skip_checkout']) ? '0' : '1', 'popups', 'bool'],
            'popups_skip_staff'    => [empty($_POST['popups_skip_staff']) ? '0' : '1', 'popups', 'bool'],
        ]);
        flash('success', __('settings_saved'));
        redirect('admin/popups');
    }

    /** @return array{0: array, 1: ?string} [data, new image path or null] */
    private function validated(?array $popup, string $formPath): array
    {
        $in = $this->postData();
        $cats = array_values(array_unique(array_filter(array_map('intval', is_array($_POST['category_ids'] ?? null) ? $_POST['category_ids'] : []))));
        $cats = array_values(array_intersect($cats, array_map('intval', array_keys(Category::allById()))));
        $in['category_ids'] = $cats;
        $errors = $this->validate($in, [
            'name'           => 'required|max:150',
            'type'           => 'required|in:' . implode(',', Popup::TYPES),
            'title'          => 'max:200',
            'title_bn'       => 'max:200',
            'body'           => 'max:2000',
            'body_bn'        => 'max:2000',
            'link_url'       => 'max:255',
            'button_text'    => 'max:60',
            'button_text_bn' => 'max:60',
            'min_age'        => 'integer|gte:1|lte:99',
            'remember_days'  => 'integer|gte:0|lte:365',
            'layout'         => 'required|in:' . implode(',', Popup::LAYOUTS),
            'size'           => 'required|in:' . implode(',', Popup::SIZES),
            'animation'      => 'required|in:' . implode(',', Popup::ANIMATIONS),
            'show_on'        => 'required|in:' . implode(',', Popup::SHOW_ON),
            'paths'          => 'max:2000',
            'trigger_type'   => 'required|in:' . implode(',', Popup::TRIGGERS),
            'trigger_value'  => 'integer|gte:0|lte:600',
            'frequency'      => 'required|in:' . implode(',', Popup::FREQUENCIES),
            'device'         => 'required|in:' . implode(',', Popup::DEVICES),
            'lang'           => 'required|in:' . implode(',', Popup::LANGS),
            'sort_order'     => 'integer',
        ]);
        $type = ($in['type'] ?? '') === 'age' ? 'age' : 'promo';
        $link = trim((string) ($in['link_url'] ?? ''));
        if ($link !== '' && !isset($errors['link_url'])
            && (str_starts_with(strtolower($link), 'javascript:')
                || (!preg_match('/^https?:\/\/[^\s<>"]+$/i', $link) && !preg_match('/^\/?[A-Za-z0-9\-._~\/?&=%+#]*$/', $link)))) {
            $errors['link_url'] = __('v_banner_link');
        }
        if (($in['show_on'] ?? '') === 'categories' && !$cats) {
            $errors['category_ids'] = __('pop_v_categories');
        }
        if (($in['show_on'] ?? '') === 'pages' && !Popup::paths(['paths' => $in['paths'] ?? ''])) {
            $errors['paths'] = __('pop_v_paths');
        }
        if (($in['trigger_type'] ?? '') === 'scroll' && (int) ($in['trigger_value'] ?? 0) > 100) {
            $errors['trigger_value'] = __('pop_v_scroll');
        }
        $dates = [];
        foreach (['starts_at', 'ends_at'] as $k) {
            $v = (string) ($in[$k] ?? '');
            $dates[$k] = null;
            if ($v !== '') {
                $d = DateTime::createFromFormat('!Y-m-d\TH:i', $v);
                if (!$d) {
                    $errors[$k] = __('v_date');
                } else {
                    $dates[$k] = $d->format('Y-m-d H:i:00');
                }
            }
        }
        if ($dates['starts_at'] && $dates['ends_at'] && $dates['ends_at'] <= $dates['starts_at']) {
            $errors['ends_at'] = __('v_end_after_start');
        }
        $files = array_slice(Upload::files('image'), 0, 1);
        if ($files && ($e = Upload::validateImage($files[0]))) {
            $errors['image'] = $e;
        }
        $hasImage = $files || ($popup && !empty($popup['image']) && empty($_POST['remove_image']));
        if ($type === 'promo' && !$hasImage && trim((string) ($in['title'] ?? '')) === '' && trim((string) ($in['title_bn'] ?? '')) === '' && !isset($errors['image'])) {
            $errors['title'] = __('popup_needs_content');
        }

        if ($errors) {
            $_SESSION['_errors'] = $errors;
            Helpers::setOld($in);
            flash('error', __('form_has_errors'));
            redirect($formPath);
        }
        $image = $files ? Upload::storeImage($files[0], 'banners') : null;
        $nul = static fn(string $k) => trim((string) ($in[$k] ?? '')) !== '' ? trim((string) $in[$k]) : null;
        $age = $type === 'age';
        return [[
            'name'           => trim((string) $in['name']),
            'type'           => $type,
            'title'          => $nul('title'),
            'title_bn'       => $nul('title_bn'),
            'body'           => $nul('body'),
            'body_bn'        => $nul('body_bn'),
            'link_url'       => $link !== '' ? $link : null,
            'button_text'    => $nul('button_text'),
            'button_text_bn' => $nul('button_text_bn'),
            'min_age'        => max(1, (int) ($in['min_age'] ?? 18)),
            'remember_days'  => (int) ($in['remember_days'] ?? 30),
            'layout'         => $age ? 'center' : $in['layout'],
            'size'           => $in['size'],
            'animation'      => $in['animation'],
            'show_on'        => $in['show_on'],
            'category_ids'   => $in['show_on'] === 'categories' ? implode(',', $cats) : null,
            'paths'          => $in['show_on'] === 'pages' ? implode("\n", Popup::paths(['paths' => $in['paths'] ?? ''])) : null,
            'trigger_type'   => $age ? 'delay' : $in['trigger_type'],
            'trigger_value'  => $age ? 0 : (int) ($in['trigger_value'] ?? 3),
            'frequency'      => $in['frequency'],
            'device'         => $age ? 'all' : $in['device'],
            'lang'           => $in['lang'],
            'sort_order'     => (int) ($in['sort_order'] ?? 0),
            'starts_at'      => $dates['starts_at'],
            'ends_at'        => $dates['ends_at'],
            'is_active'      => !empty($in['is_active']) ? 1 : 0,
        ], $image];
    }
}
