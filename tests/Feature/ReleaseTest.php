<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The number of the version, and what stops a release. Works in a copy of the few files that have a number in them.
 */
class ReleaseTest extends TestCase
{
    private string $copy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->copy = "{$this->pages}-release";

        foreach (['bin', 'install', 'docs'] as $folder) {
            File::copyDirectory(base_path($folder), "{$this->copy}/{$folder}");
        }

        foreach (['VERSION', 'CHANGELOG.md'] as $file) {
            copy(base_path($file), "{$this->copy}/{$file}");
        }

        foreach (glob("{$this->copy}/bin/*") ?: [] as $script) {
            chmod($script, 0755);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->copy);

        parent::tearDown();
    }

    public function test_the_same_number_stands_everywhere(): void
    {
        $this->assertSame([0, ''], $this->script('bin/check-release'));

        File::replaceInFile('erbstart-'.trim(File::get("{$this->copy}/VERSION")).'.zip', 'erbstart-9.9.9.zip', "{$this->copy}/docs/hu/installation.md");
        [$code, $faults] = $this->script('bin/check-release');
        $this->assertSame(1, $code);
        $this->assertStringContainsString('docs/hu/installation.md', $faults);
    }

    public function test_a_new_number_goes_everywhere_and_only_that_tag_can_be_released(): void
    {
        File::put("{$this->copy}/CHANGELOG.md", "# Changes\n\n## Unreleased\n\n- Something new.\n\n## 1.0.0 — 2027-01-01\n\n- The first one.\n");
        $this->assertSame(0, $this->script('bin/set-version', '1.2.3')[0]);

        $this->assertSame("1.2.3\n", File::get("{$this->copy}/VERSION"));
        $this->assertStringContainsString('image: ghcr.io/erblab/erbstart:1.2.3', File::get("{$this->copy}/install/compose.yml"));
        $this->assertStringContainsString('unzip -q erbstart-1.2.3.zip', File::get("{$this->copy}/docs/en/installation.md"));
        $this->assertMatchesRegularExpression('/^## 1\.2\.3 — \d{4}-\d\d-\d\d$/m', File::get("{$this->copy}/CHANGELOG.md"));
        $this->assertStringContainsString('## 1.0.0 — 2027-01-01', File::get("{$this->copy}/CHANGELOG.md"));

        $this->assertSame([0, 1, 1], array_map(fn (string $tag): int => $this->script('bin/check-release', $tag)[0], ['v1.2.3', 'v1.2.4', '1.2.3']));

        $notes = new Process(['bin/release-notes'], $this->copy);
        $this->assertSame('- Something new.', trim($notes->mustRun()->getOutput()));

        // The number has gone up, but nobody has written down what has changed.
        $this->assertSame(1, $this->script('bin/set-version', '1.3.0')[0]);
        File::put("{$this->copy}/VERSION", "1.0.1\n");
        $this->assertStringContainsString('CHANGELOG.md', $this->script('bin/check-release', 'v1.0.1')[1]);
        File::put("{$this->copy}/CHANGELOG.md", "# Changes\n\n## 1.0.1 — 2027-01-02\n\n## 1.0.0 — 2027-01-01\n\n- The first one.\n");
        $this->assertStringContainsString('says nothing', $this->script('bin/check-release', 'v1.0.1')[1]);
    }

    public function test_before_the_first_number_nothing_can_be_released(): void
    {
        File::put("{$this->copy}/VERSION", "0.0.0\n");
        $this->assertStringContainsString('has not been any release', $this->script('bin/check-release', 'v0.0.0')[1]);

        foreach (['', '1.2', 'v1.2.3', '1.2.3-beta'] as $odd) {
            $this->assertSame(1, $this->script('bin/set-version', $odd)[0], $odd);
        }
    }

    public function test_packages_and_the_release_wait_for_every_check(): void
    {
        $jobs = [];

        foreach (preg_split('/^  (?=[a-z]+:$)/m', explode("\njobs:\n", (string) file_get_contents(base_path('.github/workflows/release.yml')))[1]) ?: [] as $job) {
            $jobs[(string) strtok($job, ':')] = $job;
        }

        $this->assertStringContainsString('uses: ./.github/workflows/checks.yml', $jobs['checks']);
        $this->assertStringContainsString('needs: [version, checks]', $jobs['image']);
        $this->assertStringContainsString('needs: [version, checks]', $jobs['zip']);
        $this->assertStringContainsString('needs: [image, zip]', $jobs['release']);
        $this->assertStringContainsString("if: github.ref_type == 'tag'", $jobs['release']);
        // Every action by the mark of its content, because a name can be moved to something else.
        foreach (glob(base_path('.github/workflows/*.yml')) ?: [] as $file) {
            preg_match_all('/uses: (?!\.\/)(\S+)/', (string) file_get_contents($file), $actions);
            $this->assertSame([], array_values(preg_grep('/@[0-9a-f]{40}$/', $actions[1], PREG_GREP_INVERT) ?: []), $file);
        }
    }

    /**
     * @return array{int, string} exit code, and the lines about faults
     */
    private function script(string ...$command): array
    {
        $process = new Process($command, $this->copy);
        $code = $process->run();
        $output = $process->getOutput().$process->getErrorOutput();

        return [$code, $code === 0 ? '' : $output];
    }
}
