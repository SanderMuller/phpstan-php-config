<?php declare(strict_types=1);

use Composer\InstalledVersions;
use SanderMuller\PhpstanPhpConfig\Tests\Support\FixtureProject;

/*
 * Runs the real PHPStan binary on a copy of tests/Fixtures/project. src/Broken.php has one
 * return.type error at level 3 and above. These tests prove what the unit tests cannot: that
 * PHPStan loads the config the builder returns, and that a change in the resolved config reaches
 * PHPStan.
 */

beforeEach(function (): void {
    $this->project = FixtureProject::create();
});

afterEach(function (): void {
    $this->project->remove();
});

/**
 * An entry file whose resolved config depends on a flag file, not on its own text. It returns
 * $terminal(): build() or toArray().
 */
function flagConfig(string $terminal): string
{
    return <<<PHP
        \$config = PHPStanConfig::configure(__DIR__)
            ->withPaths(['src'])
            ->withLevel(5)
            ->withTmpDir('.cache/phpstan');

        if (is_file(__DIR__ . '/ignore.flag')) {
            \$config->withIgnoredError(identifier: 'return.type', paths: ['src/*']);
        }

        return \$config->{$terminal}();
        PHP;
}

it('loads the config with -c phpstan.php', function (): void {
    $this->project->writeConfig("return PHPStanConfig::configure(__DIR__)->withPaths(['src'])->withLevel(5)->withTmpDir('.cache/phpstan')->build();");

    $result = $this->project->analyse();

    expect($result['identifiers'])->toBe(['return.type'], $result['output']);
});

it('loads the config through the NEON stub without -c', function (): void {
    $this->project->writeConfig("return PHPStanConfig::configure(__DIR__)->withPaths(['src'])->withLevel(5)->withTmpDir('.cache/phpstan')->build();");
    $this->project->writeNeonStub();

    $result = $this->project->analyse([]);

    expect($result['identifiers'])->toBe(['return.type'], $result['output'])
        ->and($result['output'])->toContain('phpstan.neon.dist');
});

it('reaches PHPStan after each change in the resolved config, and a relative ignore path matches', function (): void {
    $this->project->writeConfig(flagConfig('build'));
    $flag = $this->project->root . '/ignore.flag';

    expect($this->project->analyse()['identifiers'])->toBe(['return.type']);

    touch($flag);
    $ignored = $this->project->analyse();
    expect($ignored['identifiers'])->toBe([], $ignored['output'])->and($ignored['exit'])->toBe(0);

    unlink($flag);
    expect($this->project->analyse()['identifiers'])->toBe(['return.type']);
});

it('documents the stale container that build() prevents: a plain returned array keeps the old result', function (): void {
    $this->project->writeConfig(flagConfig('toArray'));

    expect($this->project->analyse()['identifiers'])->toBe(['return.type']);

    touch($this->project->root . '/ignore.flag');

    // PHPStan keys its container on the hash of each config file. phpstan.php did not change,
    // so PHPStan keeps the container without the ignore. If this starts to fail, PHPStan now
    // hashes what a PHP config returns, and the generated include is no longer needed.
    expect($this->project->analyse()['identifiers'])->toBe(['return.type']);
});

it('generates a baseline and then includes it', function (): void {
    $this->project->writeConfig("return PHPStanConfig::configure(__DIR__)->withPaths(['src'])->withLevel(5)->withTmpDir('.cache/phpstan')->withBaseline()->build();");

    $generate = $this->project->run(['analyse', '-c', 'phpstan.php', '--no-progress', '--generate-baseline']);

    expect($generate->getExitCode())->toBe(0, $generate->getOutput() . $generate->getErrorOutput())
        ->and($this->project->root . '/phpstan-baseline.neon')
        ->toBeFile();

    $result = $this->project->analyse();

    expect($result['identifiers'])->toBe([], $result['output'])->and($result['exit'])->toBe(0);
});

it('excludes a path from analysis', function (): void {
    $this->project->writeConfig("return PHPStanConfig::configure(__DIR__)->withPaths(['src'])->withExcludePaths(['src/Broken.php'])->withLevel(5)->withTmpDir('.cache/phpstan')->build();");

    $result = $this->project->analyse();

    expect($result['identifiers'])->toBe([], $result['output'])->and($result['exit'])->toBe(0);
});

it('still finds the functions of an excluded path only with keepScanning', function (string $arguments, array $identifiers): void {
    file_put_contents($this->project->root . '/src/Broken.php', "<?php declare(strict_types=1);\n\nfunction excludedHelper(): int\n{\n    return 'no int';\n}\n");
    file_put_contents($this->project->root . '/src/Caller.php', "<?php declare(strict_types=1);\n\necho excludedHelper();\n");
    $this->project->writeConfig("return PHPStanConfig::configure(__DIR__)->withPaths(['src'])->withExcludePaths({$arguments})->withLevel(5)->withTmpDir('.cache/phpstan')->build();");

    $result = $this->project->analyse();

    expect($result['identifiers'])->toBe($identifiers, $result['output']);
})->with([
    'keepScanning' => ["['src/Broken.php'], keepScanning: true", []],
    'default' => ["['src/Broken.php']", ['function.notFound']],
]);

it('shows absolute paths in dump-parameters', function (): void {
    $this->project->writeConfig("return PHPStanConfig::configure(__DIR__)->withPaths(['src'])->withLevel(5)->withTmpDir('.cache/phpstan')->build();");

    $process = $this->project->run(['dump-parameters', '-c', 'phpstan.php', '--json']);
    $parameters = json_decode($process->getOutput(), true);

    expect(is_array($parameters) ? $parameters : $process->getErrorOutput())->toMatchArray([
        'paths' => [$this->project->root . '/src'],
        'tmpDir' => $this->project->root . '/.cache/phpstan',
    ]);
});

it('leaves an unknown level to PHPStan, which fails the run', function (): void {
    $this->project->writeConfig("return PHPStanConfig::configure(__DIR__)->withPaths(['src'])->withLevel(11)->withTmpDir('.cache/phpstan')->build();");

    $result = $this->project->analyse();

    expect($result['exit'])->not->toBe(0)
        ->and($result['output'])->toContain('config.level11.neon was not found');
});

it('runs the README example through the NEON stub', function (): void {
    $readme = (string) file_get_contents(dirname(__DIR__, 2) . '/README.md');
    $found = preg_match('/```php\n(<\?php declare\(strict_types=1\);.*?)```/s', $readme, $example);

    expect($found)->toBe(1);

    file_put_contents($this->project->root . '/phpstan.php', $example[1] ?? '');
    mkdir($this->project->root . '/tests');
    $this->project->writeNeonStub();

    $result = $this->project->analyse([]);

    expect($result['identifiers'])->toBe(['return.type'], $result['output']);
});

it('replaces a list that PHPStan sets with withReplacedParameter(), where withParameters() appends to it', function (): void {
    $dump = function (string $method): array {
        $this->project->writeConfig("return PHPStanConfig::configure(__DIR__)->withPaths(['src'])->withLevel(5)->withTmpDir('.cache/phpstan')->{$method}->build();");
        $process = $this->project->run(['dump-parameters', '-c', 'phpstan.php', '--json']);
        $parameters = json_decode($process->getOutput(), associative: true);

        return is_array($parameters) && is_array($parameters['dynamicConstantNames'] ?? null) ? $parameters['dynamicConstantNames'] : [$process->getErrorOutput()];
    };

    $merged = $dump("withParameters(['dynamicConstantNames' => ['MY_FLAG']])");
    $replaced = $dump("withReplacedParameter('dynamicConstantNames', ['MY_FLAG'])");

    expect($merged)->toContain('MY_FLAG')->and(count($merged))->toBeGreaterThan(1)
        ->and($replaced)->toBe(['MY_FLAG']);
});

it('ignores an error with a counted entry and with a list of messages', function (string $ignore): void {
    $this->project->writeConfig("return PHPStanConfig::configure(__DIR__)->withPaths(['src'])->withLevel(5)->withTmpDir('.cache/phpstan')->{$ignore}->build();");

    $result = $this->project->analyse();

    expect($result['identifiers'])->toBe([], $result['output'])->and($result['exit'])->toBe(0);
})->with([
    'count' => ["withIgnoredError(identifier: 'return.type', paths: ['src/Broken.php'], count: 1)"],
    'messages' => ["withIgnoredError(messages: ['#^Never matches$#', '#should return#'], reportUnmatched: false)"],
]);

it('ignores an error with a list of identifiers', function (): void {
    $this->project->writeConfig("return PHPStanConfig::configure(__DIR__)->withPaths(['src'])->withLevel(5)->withTmpDir('.cache/phpstan')->withIgnoredError(identifiers: ['return.type', 'return.missing'], reportUnmatched: false)->build();");

    $result = $this->project->analyse();

    expect($result['identifiers'])->toBe([], $result['output'])->and($result['exit'])->toBe(0);
})->skip(
    fn (): bool => version_compare((string) InstalledVersions::getPrettyVersion('phpstan/phpstan'), '2.1.19', '<'),
    'PHPStan accepts a list of identifiers from 2.1.19.',
);

it('passes stub files to PHPStan as absolute paths', function (): void {
    file_put_contents($this->project->root . '/greeting.stub', "<?php\n\nclass Greeting {}\n");
    $this->project->writeConfig("return PHPStanConfig::configure(__DIR__)->withPaths(['src'])->withLevel(5)->withTmpDir('.cache/phpstan')->withStubFiles(['greeting.stub'])->build();");

    $process = $this->project->run(['dump-parameters', '-c', 'phpstan.php', '--json']);
    $parameters = json_decode($process->getOutput(), associative: true);

    expect(is_array($parameters) && is_array($parameters['stubFiles'] ?? null) ? $parameters['stubFiles'] : [$process->getErrorOutput()])
        ->toContain($this->project->root . '/greeting.stub');
});

it('passes scan files to PHPStan as absolute paths', function (): void {
    file_put_contents($this->project->root . '/helpers.php', "<?php\n\nfunction helper(): int { return 1; }\n");
    $this->project->writeConfig("return PHPStanConfig::configure(__DIR__)->withPaths(['src'])->withLevel(5)->withTmpDir('.cache/phpstan')->withScanFiles(['helpers.php'])->build();");

    $process = $this->project->run(['dump-parameters', '-c', 'phpstan.php', '--json']);
    $parameters = json_decode($process->getOutput(), associative: true);

    expect(is_array($parameters) && is_array($parameters['scanFiles'] ?? null) ? $parameters['scanFiles'] : [$process->getErrorOutput()])
        ->toBe([$this->project->root . '/helpers.php']);
});

it('ignores an error with its exact message', function (string $rawMessage, array $identifiers): void {
    $ignore = var_export($rawMessage, return: true);
    $this->project->writeConfig("return PHPStanConfig::configure(__DIR__)->withPaths(['src'])->withLevel(5)->withTmpDir('.cache/phpstan')->withIgnoredError(rawMessage: {$ignore}, reportUnmatched: false)->build();");

    $result = $this->project->analyse();

    expect($result['identifiers'])->toBe($identifiers, $result['output']);
})->with([
    'the whole message' => ['Function brokenReturn() should return int but returns string.', []],
    'a part of the message' => ['should return', ['return.type']],
])->skip(
    fn (): bool => version_compare((string) InstalledVersions::getPrettyVersion('phpstan/phpstan'), '2.1.24', '<'),
    'PHPStan accepts a rawMessage from 2.1.24.',
);
