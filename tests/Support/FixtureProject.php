<?php declare(strict_types=1);

namespace SanderMuller\PhpstanPhpConfig\Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * A copy of tests/Fixtures/project in a temporary directory, and the real PHPStan binary to run
 * on it.
 */
final readonly class FixtureProject
{
    private function __construct(
        public string $root,
    ) {}

    public static function create(): self
    {
        $root = TemporaryDirectory::create();
        self::copy(__DIR__ . '/../Fixtures/project', $root);

        return new self($root);
    }

    /**
     * Writes phpstan.php: the PHPStanConfig import, then $body.
     */
    public function writeConfig(string $body, string $file = 'phpstan.php'): void
    {
        file_put_contents(
            $this->root . '/' . $file,
            "<?php declare(strict_types=1);\n\nuse SanderMuller\\PhpstanPhpConfig\\PHPStanConfig;\n\n" . $body . "\n",
        );
    }

    public function writeNeonStub(): void
    {
        file_put_contents($this->root . '/phpstan.neon.dist', "includes:\n    - phpstan.php\n");
    }

    /**
     * Runs "phpstan analyse" with the JSON error format.
     *
     * @param list<string> $arguments
     * @return array{exit: int, identifiers: list<string>, output: string}
     */
    public function analyse(array $arguments = ['-c', 'phpstan.php']): array
    {
        $process = $this->run(['analyse', '--error-format=json', '--no-progress', ...$arguments]);
        $result = json_decode($process->getOutput(), true);
        $identifiers = [];

        foreach (is_array($result) && is_array($result['files'] ?? null) ? $result['files'] : [] as $file) {
            foreach (is_array($file) && is_array($file['messages'] ?? null) ? $file['messages'] : [] as $message) {
                $identifiers[] = is_array($message) && is_string($message['identifier'] ?? null) ? $message['identifier'] : '?';
            }
        }

        return [
            'exit' => (int) $process->getExitCode(),
            'identifiers' => $identifiers,
            'output' => $process->getOutput() . $process->getErrorOutput(),
        ];
    }

    /**
     * Runs the PHPStan binary of this package in the project directory. PAO_DISABLE keeps
     * laravel/pao from replacing the output when an AI agent runs the tests.
     *
     * @param list<string> $arguments
     */
    public function run(array $arguments): Process
    {
        $process = new Process(
            [(string) new PhpExecutableFinder()->find(), dirname(__DIR__, 2) . '/vendor/bin/phpstan', ...$arguments],
            $this->root,
            ['PAO_DISABLE' => '1'],
            timeout: 300,
        );
        $process->run();

        return $process;
    }

    public function remove(): void
    {
        TemporaryDirectory::remove($this->root);
    }

    private static function copy(string $source, string $target): void
    {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($items as $item) {
            assert($item instanceof SplFileInfo);
            $destination = $target . '/' . substr($item->getPathname(), strlen($source) + 1);

            if ($item->isDir()) {
                mkdir($destination, 0o777, true);

                continue;
            }

            copy($item->getPathname(), $destination);
        }
    }
}
