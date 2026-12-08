<?php
declare(strict_types=1);

/**
 * CSV import for categories, brands and suppliers (admin/<list>/import). The list is taken from the address.
 * Reads the same file "Export CSV" makes. Creating needs <list>.create, changing existing rows needs <list>.edit.
 */
class AdminListImportController extends Controller
{
    private function kind(): string
    {
        $kind = explode('/', Helpers::currentPath())[1] ?? '';
        if (!in_array($kind, ListImport::KINDS, true)) {
            $this->notFound();
        }
        return $kind;
    }

    private function show(string $kind, ?array $result, array $options): void
    {
        $this->view('admin/imports/form', [
            'title'   => __('limp_title_' . $kind),
            'kind'    => $kind,
            'result'  => $result,
            'options' => $options,
        ], 'admin');
    }

    public function form(): void
    {
        $this->show($this->kind(), null, ['dry_run' => true, 'update_existing' => true]);
    }

    public function template(): void
    {
        $kind = $this->kind();
        Helpers::csvDownload($kind . '-import-template.csv', ListImport::columns($kind), ListImport::sampleRows($kind));
    }

    public function import(): void
    {
        $kind = $this->kind();
        $options = [
            'dry_run'         => Helpers::str('dry_run') === '1',
            'update_existing' => Helpers::str('update_existing') === '1',
            'can_create'      => can($kind . '.create'),
            'can_edit'        => can($kind . '.edit'),
        ];
        $files = Upload::files('file');
        $error = $files ? ListImport::validateUpload($files[0]) : __('import_choose_file');
        if ($error) {
            $this->show($kind, ['fatal' => $error], $options);
            return;
        }
        $result = (new ListImport($kind))->import($files[0]['tmp_name'], $options);
        if (empty($result['fatal']) && !$result['errors'] && !$options['dry_run']) {
            Audit::log($kind . '.import', $kind, null, null, [
                'file' => mb_substr((string) $files[0]['name'], 0, 100), 'created' => $result['created'], 'updated' => $result['updated'],
            ]);
        }
        $this->show($kind, $result, $options);
    }
}
