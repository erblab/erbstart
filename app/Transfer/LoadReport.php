<?php

namespace App\Transfer;

/**
 * What loading a file would do, or has done.
 */
class LoadReport
{
    /** So many are enough to see what is wrong. */
    private const SHOWN = 50;

    /** @var array<string, array{now: int, file: int}> by table */
    public array $counts = [];

    /** @var list<array{place: string, text: string}> while there is any, nothing is loaded */
    public array $problems = [];

    /** @var list<array{place: string, text: string}> worth a look */
    public array $remarks = [];

    public bool $hasLook = false;

    public int $moreProblems = 0;

    public function count(string $table, int $now, int $file): void
    {
        $this->counts[$table] = ['now' => $now, 'file' => $file];
    }

    public function problem(string $place, string $text): void
    {
        count($this->problems) < self::SHOWN ? $this->problems[] = ['place' => $place, 'text' => $text] : $this->moreProblems++;
    }

    public function remark(string $place, string $text): void
    {
        $this->remarks[] = ['place' => $place, 'text' => $text];
    }
}
