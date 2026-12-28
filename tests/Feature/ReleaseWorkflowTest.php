<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Run the workflow's own version calculation in a repository with these tags.
 *
 * @param  list<string>  $tags
 */
function nextRelease(array $tags): string
{
    $workflow = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 2).'/.github/workflows/run-tests.yml'));
    preg_match('/^  RELEASE_LINE: "([^"]+)"$/m', $workflow, $line);
    preg_match('/id: next_version\n        shell: bash\n        run: \|\n((?:          .*\n)+)/', $workflow, $step);

    $directory = sys_get_temp_dir().'/launch-release-'.uniqid();
    mkdir($directory);
    $git = 'git -c user.name=test -c user.email=test@example.com';

    try {
        // The options GitHub Actions gives `shell: bash`.
        Process::fromShellCommandline(
            "set -e\n{$git} init -q .\n{$git} commit -q --allow-empty -m test\n"
                .implode('', array_map(fn (string $tag): string => "git tag {$tag}\n", $tags)),
            $directory,
        )->mustRun();
        (new Process(
            ['bash', '--noprofile', '--norc', '-eo', 'pipefail', '-c', (string) preg_replace('/^          /m', '', $step[1])],
            $directory,
            ['RELEASE_LINE' => $line[1], 'GITHUB_OUTPUT' => "{$directory}/output"],
        ))->mustRun();

        return trim((string) file_get_contents("{$directory}/output"));
    } finally {
        (new Filesystem)->deleteDirectory($directory);
    }
}

it('releases the next version of the declared line', function (array $tags, string $version) {
    expect(nextRelease($tags))->toBe("version={$version}");
})->with([
    'no tags' => [[], 'v0.4.0'],
    'only the previous line' => [['v0.3.9', 'v0.3.10'], 'v0.4.0'],
    'the first release' => [['v0.3.10', 'v0.4.0'], 'v0.4.1'],
    'patches past nine' => [['v0.4.0', 'v0.4.9', 'v0.4.10', 'v0.3.11'], 'v0.4.11'],
    'other tags' => [['v0.4.0-beta.1', 'v0.40.3', 'v0x4.7'], 'v0.4.0'],
])->skipOnWindows();

it('only builds on the supported PHP and Laravel versions', function () {
    $workflow = (string) file_get_contents(dirname(__DIR__, 2).'/.github/workflows/run-tests.yml');
    preg_match_all('/^\s+php: "([^"]+)"$/m', $workflow, $php);
    preg_match_all('/^\s+laravel: "([^"]+)"$/m', $workflow, $laravel);

    expect(array_unique($php[1]))->toBe(['8.5'])
        ->and(array_unique($laravel[1]))->toBe(['13.*'])
        ->and($workflow)->toContain('sodium, openssl, iconv');
});
