<?php
declare(strict_types=1);

/**
 * Data export & import centre: every module's data in one place (DataExchange registry).
 * Export needs the module's view (or export) permission, import its create / edit permission.
 */
class AdminDataController extends Controller
{
    public function index(): void
    {
        $this->view('admin/data/index', ['title' => __('dx_title'), 'sets' => DataExchange::sets()], 'admin');
    }

    private function set(string $key, bool $import = false): array
    {
        $set = DataExchange::get($key);
        if (!$set || !isset($set['sql']) || ($import && !isset($set['import']))) {
            $this->notFound();
        }
        if ($import ? !DataExchange::canImport($set) : !DataExchange::canExport($set)) {
            Auth::forbidden();
        }
        return $set;
    }

    public function export(string $key): void
    {
        $this->set($key);
        [$header, $rows] = DataExchange::rows($key);
        Audit::log('data.export', $key, null, null, ['rows' => count($rows)]);
        Helpers::csvDownload($key . '-' . date('Ymd-His') . '.csv', $header, $rows);
    }

    public function template(string $key): void
    {
        [$header, $rows] = DataExchange::template($this->set($key, true));
        Helpers::csvDownload($key . '-import-template.csv', $header, $rows);
    }

    public function importForm(string $key): void
    {
        $this->show($key, $this->set($key, true), null, ['dry_run' => true, 'update_existing' => true]);
    }

    public function import(string $key): void
    {
        $set = $this->set($key, true);
        $options = [
            'dry_run'         => Helpers::str('dry_run') === '1',
            'update_existing' => Helpers::str('update_existing') === '1',
            'can_create'      => can($set['module'] . '.create'),
            'can_edit'        => can($set['module'] . '.edit'),
        ];
        $files = Upload::files('file');
        $error = $files ? DataExchange::validateUpload($files[0]) : __('import_choose_file');
        if ($error) {
            $this->show($key, $set, ['fatal' => $error], $options);
            return;
        }
        $result = DataExchange::import($key, $files[0]['tmp_name'], $options);
        if (empty($result['fatal']) && !$result['errors'] && !$options['dry_run']) {
            Audit::log('data.import', $key, null, null, ['file' => mb_substr((string) $files[0]['name'], 0, 100), 'created' => $result['created'], 'updated' => $result['updated']]);
            Helpers::clearSettingsCache();
        }
        $this->show($key, $set, $result, $options);
    }

    private function show(string $key, array $set, ?array $result, array $options): void
    {
        $this->view('admin/data/import', [
            'title'   => __('dx_import_of', ['name' => DataExchange::label($set)]),
            'key'     => $key,
            'set'     => $set,
            'rules'   => DataExchange::rules($set),
            'result'  => $result,
            'options' => $options,
        ], 'admin');
    }
}
