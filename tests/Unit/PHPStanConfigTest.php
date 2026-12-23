<?php declare(strict_types=1);

use Faker\Generator;
use SanderMuller\PhpstanPhpConfig\PHPStanConfig;
use SanderMuller\PhpstanPhpConfig\Tests\Support\TemporaryDirectory;

beforeEach(function (): void {
    $this->root = TemporaryDirectory::create();
    mkdir($this->root . '/vendor/acme/rules/presets', 0o777, true);
    mkdir($this->root . '/vendor/composer', 0o777, true);
    file_put_contents($this->root . '/vendor/acme/rules/presets/strict.neon', "parameters: []\n");
});

afterEach(function (): void {
    TemporaryDirectory::remove($this->root);
});

/**
 * @return array<mixed>
 */
function parametersOf(PHPStanConfig $config): array
{
    $parameters = $config->toArray()['parameters'] ?? [];

    return is_array($parameters) ? $parameters : [];
}

describe('configure()', function (): void {
    it('returns a builder for the real path of the root', function (): void {
        $config = PHPStanConfig::configure($this->root . '/vendor/..')->withPaths(['src']);

        expect(parametersOf($config)['paths'])->toBe([$this->root . '/src']);
    });

    it('throws when the root is not a directory', function (): void {
        PHPStanConfig::configure($this->root . '/missing');
    })->throws(RuntimeException::class, 'is not a directory');
});

describe('paths', function (): void {
    it('resolves each path form against the project root', function (): void {
        $config = PHPStanConfig::configure($this->root)->withPaths([
            'src',
            './tests',
            '/opt/absolute',
            'C:\\windows\\path',
            'phar://phpstan.phar/stubs',
            '%currentWorkingDirectory%/app',
            'tests/*',
            '*/tests/*',
            'src/./Models/../Actions',
            '../shared',
        ]);

        expect(parametersOf($config)['paths'])->toBe([
            $this->root . '/src',
            $this->root . '/tests',
            '/opt/absolute',
            'C:\\windows\\path',
            'phar://phpstan.phar/stubs',
            '%currentWorkingDirectory%/app',
            $this->root . '/tests/*',
            '*/tests/*',
            $this->root . '/src/Actions',
            dirname($this->root) . '/shared',
        ]);
    });

    it('replaces the paths on each withPaths() call', function (): void {
        $config = PHPStanConfig::configure($this->root)->withPaths(['app'])->withPaths(['src']);

        expect(parametersOf($config)['paths'])->toBe([$this->root . '/src']);
    });

    it('resolves every expandRelativePaths key that comes in through withParameters()', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withParameters([
                'scanFiles' => ['helpers.php'],
                'scanDirectories' => ['legacy'],
                'stubFiles' => ['stubs/Model.stub'],
                'tmpDir' => '.cache/phpstan',
                'ignoreErrors' => [['identifier' => 'x', 'path' => 'src/One.php']],
                'excludePaths' => ['analyse' => ['generated'], 'analyseAndScan' => ['build']],
                'symfony' => ['containerXmlPath' => 'var/container.xml'],
            ])
            ->withConfig(['attributeServicesDirectories' => ['src/Services']]);

        $array = $config->toArray();

        expect($array['parameters'])->toMatchArray([
            'scanFiles' => [$this->root . '/helpers.php'],
            'scanDirectories' => [$this->root . '/legacy'],
            'stubFiles' => [$this->root . '/stubs/Model.stub'],
            'tmpDir' => $this->root . '/.cache/phpstan',
            'ignoreErrors' => [['identifier' => 'x', 'path' => $this->root . '/src/One.php']],
            'excludePaths' => ['analyse' => [$this->root . '/generated'], 'analyseAndScan' => [$this->root . '/build']],
            'symfony' => ['containerXmlPath' => $this->root . '/var/container.xml'],
        ])->and($array['attributeServicesDirectories'])->toBe([$this->root . '/src/Services']);
    });

    it('passes the path parameters of other extensions as given', function (): void {
        $config = PHPStanConfig::configure($this->root)->withParameters(['facadeSpyTestPaths' => ['tests/*']]);

        expect(parametersOf($config)['facadeSpyTestPaths'])->toBe(['tests/*']);
    });

    it('appends additional paths to the paths set before', function (): void {
        $config = PHPStanConfig::configure($this->root)->withPaths(['app'])->withAdditionalPaths(['packages/rating/src', 'app']);

        expect(parametersOf($config)['paths'])->toBe([$this->root . '/app', $this->root . '/packages/rating/src']);
    });

    it('sets the paths with additional paths when none is set', function (): void {
        $config = PHPStanConfig::configure($this->root)->withAdditionalPaths(['src']);

        expect(parametersOf($config)['paths'])->toBe([$this->root . '/src']);
    });

    it('appends exclude paths to analyseAndScan', function (): void {
        $config = PHPStanConfig::configure($this->root)->withExcludePaths(['bootstrap/cache'])->withExcludePaths(['.cache']);

        expect(parametersOf($config)['excludePaths'])->toBe(['analyseAndScan' => [$this->root . '/bootstrap/cache', $this->root . '/.cache']]);
    });

    it('appends exclude paths to analyse with keepScanning', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withExcludePaths(['.cache'])
            ->withExcludePaths(['tests/Pest.php'], keepScanning: true)
            ->withExcludePaths(['tests/helpers.php'], keepScanning: true);

        expect(parametersOf($config)['excludePaths'])->toBe([
            'analyseAndScan' => [$this->root . '/.cache'],
            'analyse' => [$this->root . '/tests/Pest.php', $this->root . '/tests/helpers.php'],
        ]);
    });

    it('turns a list of exclude paths into analyseAndScan, which a PHP config needs', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withParameters(['excludePaths' => ['build']])
            ->withExcludePaths(['.cache'])
            ->withParameters(['excludePaths' => ['analyse' => ['generated']]]);

        expect(parametersOf($config)['excludePaths'])->toBe([
            'analyseAndScan' => [$this->root . '/.cache', $this->root . '/build'],
            'analyse' => [$this->root . '/generated'],
        ]);
    });

    it('adds exclude paths to analyseAndScan when the map form is in use', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withParameters(['excludePaths' => ['analyse' => ['generated']]])
            ->withExcludePaths(['build']);

        expect(parametersOf($config)['excludePaths'])->toBe([
            'analyse' => [$this->root . '/generated'],
            'analyseAndScan' => [$this->root . '/build'],
        ]);
    });

    it('appends bootstrap files and resolves them', function (): void {
        $config = PHPStanConfig::configure($this->root)->withBootstrapFiles(['a.php'])->withBootstrapFiles(['b.php']);

        expect(parametersOf($config)['bootstrapFiles'])->toBe([$this->root . '/a.php', $this->root . '/b.php']);
    });

    it('appends stub files and resolves them', function (): void {
        $config = PHPStanConfig::configure($this->root)->withStubFiles(['stubs/a.stub'])->withStubFiles(['stubs/b.stub', 'stubs/a.stub']);

        expect(parametersOf($config)['stubFiles'])->toBe([$this->root . '/stubs/a.stub', $this->root . '/stubs/b.stub']);
    });

    it('appends scan files and resolves them', function (): void {
        $config = PHPStanConfig::configure($this->root)->withScanFiles(['tests/Pest.php'])->withScanFiles(['tests/Pest.php', 'helpers.php']);

        expect(parametersOf($config)['scanFiles'])->toBe([$this->root . '/tests/Pest.php', $this->root . '/helpers.php']);
    });

    it('sets the level and the tmpDir, replacing an earlier value', function (): void {
        $config = PHPStanConfig::configure($this->root)->withLevel(5)->withLevel('max')->withTmpDir('one')->withTmpDir('.cache/phpstan');

        expect(parametersOf($config))->toMatchArray(['level' => 'max', 'tmpDir' => $this->root . '/.cache/phpstan']);
    });
});

describe('includes', function (): void {
    it('adds bleeding edge once however often it is called', function (): void {
        $config = PHPStanConfig::configure($this->root)->withBleedingEdge()->withBleedingEdge();

        expect($config->toArray()['includes'])->toBe([PHPStanConfig::BLEEDING_EDGE]);
    });

    it('includes the baseline only when the file exists', function (): void {
        expect(PHPStanConfig::configure($this->root)->withBaseline()->toArray())->not->toHaveKey('includes');

        file_put_contents($this->root . '/phpstan-baseline.neon', "parameters: []\n");

        expect(PHPStanConfig::configure($this->root)->withBaseline()->toArray()['includes'])
            ->toBe([$this->root . '/phpstan-baseline.neon']);
    });

    it('stores a relative, an absolute and a vendor/composer/.. form of one include as one entry', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withIncludes(['vendor/acme/rules/presets/strict.neon'])
            ->withIncludes([$this->root . '/vendor/acme/rules/presets/strict.neon'])
            ->withConfig(['includes' => [$this->root . '/vendor/composer/../acme/rules/presets/strict.neon']]);

        expect($config->toArray()['includes'])->toBe([$this->root . '/vendor/acme/rules/presets/strict.neon']);
    });

    it('keeps an include whose file does not exist as given, made absolute', function (): void {
        $config = PHPStanConfig::configure($this->root)->withIncludes(['missing.neon']);

        expect($config->toArray()['includes'])->toBe([$this->root . '/missing.neon']);
    });
});

describe('rules and ignored errors', function (): void {
    it('appends rules without duplicates', function (): void {
        $config = PHPStanConfig::configure($this->root)->withRules(['App\\RuleA', 'App\\RuleB'])->withRules(['App\\RuleA']);

        expect($config->toArray()['rules'])->toBe(['App\\RuleA', 'App\\RuleB']);
    });

    it('appends an ignored error and leaves out the null arguments', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withIgnoredError(identifier: 'trait.unused', reportUnmatched: false)
            ->withIgnoredError(message: '#^Some message$#', paths: ['tests/*']);

        expect(parametersOf($config)['ignoreErrors'])->toBe([
            ['identifier' => 'trait.unused', 'reportUnmatched' => false],
            ['message' => '#^Some message$#', 'paths' => [$this->root . '/tests/*']],
        ]);
    });

    it('appends an ignored error with a list of identifiers', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withIgnoredError(message: '#mixed#', identifiers: ['cast.int', 'cast.string']);

        expect($config->toArray())->toBe(['parameters' => ['ignoreErrors' => [
            ['identifiers' => ['cast.int', 'cast.string'], 'message' => '#mixed#'],
        ]]]);
    });

    it('refuses an identifier together with identifiers', function (): void {
        PHPStanConfig::configure($this->root)->withIgnoredError(identifier: 'cast.int', identifiers: ['cast.string']);
    })->throws(InvalidArgumentException::class, 'not both');

    it('needs an identifier, a message or a raw message for an ignored error', function (): void {
        PHPStanConfig::configure($this->root)->withIgnoredError(paths: ['tests/*']);
    })->throws(InvalidArgumentException::class, 'needs an identifier, identifiers, a message, messages or a rawMessage');

    it('writes a list of messages', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withIgnoredError(identifier: 'staticMethod.dynamicCall', reportUnmatched: false, messages: ['#Builder#', '#View::title#']);

        expect(parametersOf($config)['ignoreErrors'])->toBe([
            ['identifier' => 'staticMethod.dynamicCall', 'messages' => ['#Builder#', '#View::title#'], 'reportUnmatched' => false],
        ]);
    });

    it('takes a message or messages, not both', function (): void {
        PHPStanConfig::configure($this->root)->withIgnoredError(message: '#a#', messages: ['#b#']);
    })->throws(InvalidArgumentException::class, 'takes a message or messages, not both');

    it('writes a raw message as given', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withIgnoredError(paths: ['src/A.php'], count: 2, rawMessage: 'Method App\\A::b() should return int but returns string|null.');

        expect(parametersOf($config)['ignoreErrors'])->toBe([
            ['rawMessage' => 'Method App\\A::b() should return int but returns string|null.', 'path' => $this->root . '/src/A.php', 'count' => 2],
        ]);
    });

    it('takes a raw message or a message, not both', function (): void {
        PHPStanConfig::configure($this->root)->withIgnoredError(message: '#a#', rawMessage: 'b');
    })->throws(InvalidArgumentException::class, 'takes a rawMessage or a message pattern, not both');

    it('takes a raw message or messages, not both', function (): void {
        PHPStanConfig::configure($this->root)->withIgnoredError(messages: ['#a#'], rawMessage: 'b');
    })->throws(InvalidArgumentException::class, 'takes a rawMessage or a message pattern, not both');

    it('writes a counted entry with the singular path', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withIgnoredError(identifier: 'return.type', paths: ['src/Broken.php'], count: 2);

        expect(parametersOf($config)['ignoreErrors'])->toBe([
            ['identifier' => 'return.type', 'path' => $this->root . '/src/Broken.php', 'count' => 2],
        ]);
    });

    it('needs a path with a count', function (): void {
        PHPStanConfig::configure($this->root)->withIgnoredError(identifier: 'return.type', count: 1);
    })->throws(InvalidArgumentException::class, 'needs exactly one path with a count');

    it('takes only one path with a count', function (): void {
        PHPStanConfig::configure($this->root)->withIgnoredError(identifier: 'return.type', paths: ['src/A.php', 'src/B.php'], count: 1);
    })->throws(InvalidArgumentException::class, 'needs exactly one path with a count');
});

describe('withService()', function (): void {
    it('appends a service and leaves out empty arguments and tags', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withService('\\App\\PHPStan\\StrExtension', tags: ['phpstan.broker.dynamicFunctionReturnTypeExtension'])
            ->withService('App\\PHPStan\\TokenExtension', arguments: ['parser' => '@currentPhpVersionSimpleDirectParser']);

        expect($config->toArray()['services'])->toBe([
            ['class' => 'App\\PHPStan\\StrExtension', 'tags' => ['phpstan.broker.dynamicFunctionReturnTypeExtension']],
            ['class' => 'App\\PHPStan\\TokenExtension', 'arguments' => ['parser' => '@currentPhpVersionSimpleDirectParser']],
        ]);
    });
});

describe('withReplacedParameter()', function (): void {
    it('replaces the value at a dotted path and keeps its siblings', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withParameters(['laravel' => ['staticMacroClasses' => ['A'], 'rules' => ['modelMake' => false]]])
            ->withReplacedParameter('laravel.staticMacroClasses', ['B', 'C']);

        expect(parametersOf($config)['laravel'])->toBe([
            'staticMacroClasses' => ['_prevent_merging' => true, 'B', 'C'],
            'rules' => ['modelMake' => false],
        ]);
    });

    it('sets a scalar without the replace marker', function (): void {
        $config = PHPStanConfig::configure($this->root)->withReplacedParameter('strictRules.allRules', false);

        expect(parametersOf($config)['strictRules'])->toBe(['allRules' => false]);
    });

    it('rejects a path with an empty segment', function (): void {
        PHPStanConfig::configure($this->root)->withReplacedParameter('laravel..rules', []);
    })->throws(InvalidArgumentException::class, 'is not a dotted parameter path');
});

describe('withParameters() and withConfig()', function (): void {
    it('merges maps, appends lists and replaces scalars', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withParameters(['strictRules' => ['allRules' => true, 'booleansInConditions' => true], 'paths' => ['src'], 'level' => 5])
            ->withParameters(['strictRules' => ['allRules' => false], 'paths' => ['tests'], 'level' => 8]);

        expect(parametersOf($config))->toBe([
            'strictRules' => ['allRules' => false, 'booleansInConditions' => true],
            'paths' => [$this->root . '/src', $this->root . '/tests'],
            'level' => 8,
        ]);
    });

    it('replaces each given key with replace: true', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withExcludePaths(['bootstrap/cache', '.cache'])
            ->withParameters(['level' => 5])
            ->withParameters(['excludePaths' => ['.cache']], replace: true);

        expect(parametersOf($config))->toBe(['excludePaths' => ['analyseAndScan' => [$this->root . '/.cache']], 'level' => 5]);
    });

    it('merges or replaces top-level sections', function (): void {
        $service = ['class' => 'App\\Extension', 'tags' => ['phpstan.broker.dynamicMethodReturnTypeExtension']];
        $config = PHPStanConfig::configure($this->root)
            ->withConfig(['services' => [$service]])
            ->withConfig(['services' => [$service + ['arguments' => ['x']]]]);

        expect($config->toArray()['services'])->toHaveCount(2);

        $config->withConfig(['services' => [$service]], replace: true);

        expect($config->toArray()['services'])->toBe([$service]);
    });

    it('rejects a value that var_export() cannot write', function (): void {
        PHPStanConfig::configure($this->root)->withParameters(['custom' => ['loader' => static fn (): bool => true]])->toArray();
    })->throws(InvalidArgumentException::class, 'The config value at "parameters.custom.loader" is Closure');
});

describe('without*()', function (): void {
    it('removes an include in any path form', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withIncludes([$this->root . '/vendor/composer/../acme/rules/presets/strict.neon'])
            ->withBleedingEdge()
            ->withoutIncludes(['vendor/acme/rules/presets/strict.neon']);

        expect($config->toArray()['includes'])->toBe([PHPStanConfig::BLEEDING_EDGE]);
    });

    it('acts on the entries present at the time of the call', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withRules(['App\\RuleA'])
            ->withoutRules(['\\App\\RuleA'])
            ->withRules(['App\\RuleA']);

        expect($config->toArray()['rules'])->toBe(['App\\RuleA']);
    });

    it('removes one identifier from a list, and the entry when its list is empty', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withIgnoredError(identifiers: ['cast.int', 'cast.string'])
            ->withIgnoredError(identifiers: ['cast.int'])
            ->withoutIgnoredErrors(['cast.int']);

        expect($config->toArray())->toBe(['parameters' => ['ignoreErrors' => [['identifiers' => ['cast.string']]]]]);
    });

    it('removes every ignored error with the identifier', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withIgnoredError(identifier: 'trait.unused')
            ->withIgnoredError(identifier: 'method.internalClass', paths: ['tests/*'])
            ->withIgnoredError(identifier: 'trait.unused', paths: ['src/*'])
            ->withoutIgnoredErrors(['trait.unused']);

        expect(parametersOf($config)['ignoreErrors'])->toBe([
            ['identifier' => 'method.internalClass', 'paths' => [$this->root . '/tests/*']],
        ]);
    });

    it('throws and lists what is present when nothing matches', function (callable $call, string $message): void {
        $config = PHPStanConfig::configure($this->root)
            ->withBleedingEdge()
            ->withRules(['App\\RuleA'])
            ->withIgnoredError(identifier: 'trait.unused');

        expect(fn () => $call($config))->toThrow(InvalidArgumentException::class, $message);
    })->with([
        'include' => [fn (PHPStanConfig $config) => $config->withoutIncludes(['phpstan-baseline.neon']), 'Present: ' . PHPStanConfig::BLEEDING_EDGE],
        'rule' => [fn (PHPStanConfig $config) => $config->withoutRules(['App\\RuleB']), 'Present: App\\RuleA'],
        'ignored error' => [fn (PHPStanConfig $config) => $config->withoutIgnoredErrors(['argument.type']), 'Present: trait.unused'],
    ]);

    it('says none when the builder holds no entry', function (): void {
        PHPStanConfig::configure($this->root)->withoutRules(['App\\RuleA']);
    })->throws(InvalidArgumentException::class, 'Present: none');
});

describe('withCognitiveComplexity()', function (): void {
    it('replaces the limits given and keeps the other', function (): void {
        $config = PHPStanConfig::configure($this->root)
            ->withCognitiveComplexity(class: 40, function: 9)
            ->withCognitiveComplexity(class: 60);

        expect(parametersOf($config)['cognitive_complexity'])->toBe(['class' => 60, 'function' => 9]);
    });

    it('accepts a limit of zero', function (): void {
        $config = PHPStanConfig::configure($this->root)->withCognitiveComplexity(function: 0);

        expect(parametersOf($config)['cognitive_complexity'])->toBe(['function' => 0]);
    });

    it('rejects a call without a limit', function (): void {
        PHPStanConfig::configure($this->root)->withCognitiveComplexity();
    })->throws(InvalidArgumentException::class, 'needs a class limit, a function limit or both');
});

it('merges the stubbed methods of each class', function (): void {
    $config = PHPStanConfig::configure($this->root)
        ->withStubbedMethods(Generator::class, ['vtt' => 'string'])
        ->withStubbedMethods(Generator::class, ['videoTime' => 'int'])
        ->withStubbedMethods('\\Acme\\Fluent', ['instant' => '$this']);

    expect($config->toArray())->toBe(['parameters' => ['stubbedMethods' => [
        Generator::class => ['vtt' => 'string', 'videoTime' => 'int'],
        'Acme\\Fluent' => ['instant' => '$this'],
    ]]]);
});
