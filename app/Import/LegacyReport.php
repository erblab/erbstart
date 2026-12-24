<?php

namespace App\Import;

/**
 * What the import found. Holds only counts, places and codes, never the content itself, so it can be shown to anyone.
 */
class LegacyReport
{
    /** @var array<string, array{found: int, imported: int, skipped: int}> by table */
    public array $counts = [];

    /** @var list<array{place: string, code: string}> rows that were left out */
    public array $problems = [];

    /** @var list<array{place: string, code: string}> worth a look, but imported */
    public array $remarks = [];

    /** @var array<string, int> field => how many times it is filled in the file */
    public array $leftOut = [];

    public function found(string $table): void
    {
        $this->counts[$table] ??= ['found' => 0, 'imported' => 0, 'skipped' => 0];
        $this->counts[$table]['found']++;
    }

    public function imported(string $table): void
    {
        $this->counts[$table]['imported']++;
    }

    public function skipped(string $table, string $place, string $code): void
    {
        $this->counts[$table]['skipped']++;
        $this->problems[] = ['place' => $place, 'code' => $code];
    }

    public function remark(string $place, string $code): void
    {
        $this->remarks[] = ['place' => $place, 'code' => $code];
    }

    /**
     * Counts the filled fields the program has no place for.
     *
     * @param  array<array-key, mixed>  $row
     * @param  list<string>  $known
     */
    public function leftOut(string $section, array $row, array $known): void
    {
        foreach (array_diff_key($row, array_flip($known)) as $field => $value) {
            if ($value !== null && $value !== '' && $value !== []) {
                $this->leftOut["{$section}.{$field}"] = ($this->leftOut["{$section}.{$field}"] ?? 0) + 1;
            }
        }
    }

    public static function explain(string $code): string
    {
        return match ($code) {
            'bad-structure' => __('Not in the expected form'),
            'missing-name' => __('Has no name or title'),
            'bad-address' => __('The address is missing or not allowed'),
            'unknown-unit' => __('Refers to a unit that is not in the file'),
            'unit-code-taken' => __('Another unit already has this address part'),
            'bad-network' => __('Not a valid network'),
            'network-taken' => __('The network already belongs to another unit'),
            'parent-skipped' => __('What it belongs to was left out'),
            'refused' => __('Breaks a rule of the program'),
            'no-unit' => __('Belongs to no unit, so nobody will see it'),
            'setting-refused' => __('Not a valid setting, the present one stays'),
            default => $code,
        };
    }
}
