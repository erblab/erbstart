<?php

namespace App\Console\Commands;

use App\Console\ProgramCommand;
use App\Import\LegacyImport;
use App\Import\LegacyReport;
use App\Support\Labels;

/**
 * Prints only counts, places and codes: names and addresses from the file never appear.
 */
class ImportLegacy extends ProgramCommand
{
    protected $signature = 'erbstart:import-legacy {file} {--save} {--skip-faulty}';

    public function __construct()
    {
        $this->description = __('Take over the JSON file of the predecessor program: a trial run by default, for real with --save');

        parent::__construct();
    }

    public function handle(): int
    {
        $file = $this->argument('file');
        $data = is_file($file) && is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;

        if (! is_array($data) || ! is_array($data['categories'] ?? null) || ! is_array($data['units'] ?? null)) {
            $this->error(__('The file cannot be read, or it is not a file of the predecessor program.'));

            return self::FAILURE;
        }

        if (! LegacyImport::collectionIsEmpty()) {
            $this->error(__('There is already content here. This import only works into an empty collection; the trash counts too.'));

            return self::FAILURE;
        }

        [$report, $saved] = (new LegacyImport($data))->run((bool) $this->option('save'), (bool) $this->option('skip-faulty'));
        $this->show($report);

        if ($saved) {
            $this->info(__('Saved.'));

            return self::SUCCESS;
        }

        if ($this->option('save')) {
            $this->error(__('Nothing was saved, because some rows would be left out. Correct the file, or accept it with --skip-faulty.'));

            return self::FAILURE;
        }

        $this->info(__('This was a trial run, nothing was saved. To do it for real, add --save.'));

        return self::SUCCESS;
    }

    private function show(LegacyReport $report): void
    {
        $this->table([__('What'), __('In the file'), __('Taken over'), __('Left out')], array_map(
            fn (string $table, array $count): array => [Labels::table($table), $count['found'], $count['imported'], $count['skipped']],
            array_keys($report->counts), $report->counts,
        ));

        foreach ([__('Left out rows') => $report->problems, __('Worth a look') => $report->remarks] as $title => $rows) {
            if ($rows !== []) {
                $this->table([$title, __('Code'), __('Reason')], array_map(fn (array $row): array => [$row['place'], $row['code'], LegacyReport::explain($row['code'])], $rows));
            }
        }

        if ($report->leftOut !== []) {
            $this->table([__('Filled fields that have no place here'), __('Count')], array_map(null, array_keys($report->leftOut), $report->leftOut));
        }
    }
}
