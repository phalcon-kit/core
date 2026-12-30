<?php

/**
 * This file is part of the Phalcon Kit.
 *
 * (c) Phalcon Kit Team
 *
 * For the full copyright and license information, please view the LICENSE.txt
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PhalconKit\Tests\Unit\Support;

use Phalcon\Annotations\AttributesReader;
use Phalcon\Annotations\Reader;
use Phalcon\Mvc\Model\Manager as ModelsManager;
use Phalcon\Mvc\Model\Query\Lang;
use Phalcon\Mvc\View\Engine\Volt\Compiler;
use Phalcon\Session\Adapter\Noop;
use Phalcon\Session\Adapter\Stream as SessionStream;
use Phalcon\Support\Settings;
use PhalconKit\Bootstrap\Config as BootstrapConfig;
use PhalconKit\Cache\Cache;
use PhalconKit\Cli\Dispatcher;
use PhalconKit\Cli\Task;
use PhalconKit\Di\Di;
use PhalconKit\Encryption\Security;
use PhalconKit\Exception\ConfigurationException;
use PhalconKit\Provider\Annotations\ServiceProvider as AnnotationsProvider;
use PhalconKit\Provider\Cache\ServiceProvider as CacheProvider;
use PhalconKit\Support\Debug;
use PhalconKit\Tests\Unit\AbstractUnit;
use PhalconKit\Tests\Unit\Support\Fixtures\CompositeUniqueRecord;
use PhalconKit\Tests\Unit\Support\Fixtures\SourceAttributeRecord;
use PHPUnit\Framework\Attributes\DataProvider;

/** Protect Core behavior that Phalcon 5.24 and 5.25 changed or made available. */
final class Phalcon525CompatibilityTest extends AbstractUnit
{
    private string $directory = '';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/phalconkit-525-' . bin2hex(random_bytes(8)) . '/';
        mkdir($this->directory);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function streamLayouts(): iterable
    {
        yield 'default layout' => [[], 'ab/cd/ef/'];
        yield 'limited depth' => [['dirDepth' => 1], 'ab/'];
        yield 'environment strings' => [['dirChunkLength' => '3', 'dirDepth' => '2'], 'abc/def/'];
    }

    /** @param array<string, mixed> $options */
    #[DataProvider('streamLayouts')]
    public function testStreamCacheDriverUsesTheConfiguredFolderLayout(array $options, string $folders): void
    {
        $di = new Di();
        $di->setShared('config', new BootstrapConfig(['cache' => [
            'cli' => 'stream',
            'default' => ['prefix' => 'kit_'],
            'drivers' => ['stream' => ['storageDir' => $this->directory] + $options],
        ]]));
        (new CacheProvider($di))->register($di);

        $cache = $di->getTyped('cache', Cache::class);
        $this->assertTrue($cache->set('abcdefgh', 'stored'));
        $this->assertSame('stored', $cache->get('abcdefgh'));
        $this->assertFileExists($this->directory . 'kit_/' . $folders . 'abcdefgh');
    }

    public function testDefaultStreamCacheConfigurationNamesTheNativeOptions(): void
    {
        $stream = (new BootstrapConfig())->pathToArray('cache.drivers.stream');

        $this->assertStringEndsWith('/cache/data/', $stream['storageDir']);
        $this->assertSame(2, (int) $stream['dirChunkLength']);
        $this->assertSame(0, (int) $stream['dirDepth']);
    }

    /** The PHQL parser reads the runtime setting since 5.24, so Core must not re-enable literals. */
    public function testModelSetupKeepsPhqlLiteralsDisabledInIni(): void
    {
        $ini = (string) ini_get('phalcon.orm.enable_literals');
        $setting = Settings::get('orm.enable_literals');

        try {
            ini_set('phalcon.orm.enable_literals', '0');
            CompositeUniqueRecord::setup();
            $this->assertFalse(Settings::get('orm.enable_literals'));
            try {
                Lang::parsePHQL('SELECT * FROM IniLiteralProbe WHERE id = 525');
                $this->fail('Expected the literal to be rejected.');
            } catch (\Phalcon\Mvc\Model\Exception $exception) {
                $this->assertStringContainsStringIgnoringCase('literals', $exception->getMessage());
            }

            CompositeUniqueRecord::setup(['phqlLiterals' => true]);
            $this->assertTrue(Settings::get('orm.enable_literals'));
        } finally {
            ini_set('phalcon.orm.enable_literals', $ini);
            CompositeUniqueRecord::setup();
            Settings::set('orm.enable_literals', $setting);
        }
    }

    public function testAttributesReaderSelectsTheTableFromTheSourceAttribute(): void
    {
        $this->assertSame('source_attribute_record', $this->annotatedSource(Reader::class));
        $this->assertSame('customers', $this->annotatedSource(AttributesReader::class));
    }

    public function testAnnotationsReaderMustImplementTheNativeContract(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->annotatedSource(\stdClass::class);
    }

    public function testStreamAnnotationsStayInsideTheConfiguredFolder(): void
    {
        $di = $this->annotationsContainer([
            'driver' => 'file',
            'drivers' => ['file' => ['annotationsDir' => $this->directory . 'annotations']],
        ]);
        $di->get('annotations')->get(SourceAttributeRecord::class);

        $this->assertSame([], glob($this->directory . '*.php'));
        $this->assertCount(1, glob($this->directory . 'annotations/*.php') ?: []);
    }

    private function annotatedSource(string $reader): string
    {
        $di = $this->annotationsContainer(['driver' => 'memory', 'default' => ['reader' => $reader]]);
        $manager = new ModelsManager();
        $manager->setDI($di);

        return $manager->getModelSource(
            (new \ReflectionClass(SourceAttributeRecord::class))->newInstanceWithoutConstructor()
        );
    }

    /** @param array<string, mixed> $annotations */
    private function annotationsContainer(array $annotations): Di
    {
        $di = new Di();
        $di->setShared('config', new BootstrapConfig(['annotations' => $annotations]));
        (new AnnotationsProvider($di))->register($di);

        return $di;
    }

    public function testDebugPageShowsPreviousExceptionsEscaped(): void
    {
        $html = (new Debug())->renderHtml(
            new \RuntimeException('Outer failure', 0, new \LogicException('Root <b>cause</b>', 0, new \DomainException('First cause')))
        );

        $this->assertStringContainsString('Previous: <code>LogicException</code> Root &lt;b&gt;cause&lt;/b&gt;', $html);
        $this->assertStringContainsString('Previous: <code>DomainException</code> First cause', $html);
        $this->assertStringNotContainsString('Root <b>cause</b>', $html);
    }

    public function testDebugPageLinksPhalconKitClassesOnlyToPhalconKitDocs(): void
    {
        $debug = new Debug();
        $debug->setShowBackTrace(true);
        $dispatcher = new Dispatcher();
        $task = new class extends Task {
            public function failAction(): void
            {
                throw new \RuntimeException('Task failure');
            }
        };

        try {
            $dispatcher->callActionMethod($task, 'failAction');
            $this->fail('Expected the task to throw.');
        } catch (\RuntimeException $exception) {
            $html = $debug->renderHtml($exception);
        }

        $this->assertStringContainsString('/docs/api/classes/PhalconKit/Cli/Dispatcher.md">PhalconKit\Cli\Dispatcher</a>', $html);
        $this->assertDoesNotMatchRegularExpression('#docs\.phalcon\.io/[^"\']*phalconkit#i', $html);
    }

    /** Core passes positional parameters only; tasks read options from the dispatcher. */
    public function testCliOptionsStayOnTheDispatcherAndNeverReachTheAction(): void
    {
        $dispatcher = new Dispatcher();
        $dispatcher->setOptions(['verbose' => true, 'name' => 'from option']);
        $task = new class {
            public function greetAction(string $name, string $greeting = 'Hello'): string
            {
                return $greeting . ' ' . $name;
            }
        };

        $this->assertSame('Hello Ada', $dispatcher->callActionMethod($task, 'greetAction', ['Ada', 'format' => 'json']));
        $this->assertSame(['verbose' => true, 'name' => 'from option'], $dispatcher->getOptions());
    }

    public function testSessionAdaptersCreateTheirOwnIdentifiers(): void
    {
        foreach ([new Noop(), new SessionStream(['savePath' => $this->directory])] as $adapter) {
            $this->assertInstanceOf(\SessionIdInterface::class, $adapter);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $adapter->create_sid());
        }
    }

    public function testEmptyHashCostUsesTheConfiguredWorkFactor(): void
    {
        $security = new Security();
        $security->setDefaultHash(Security::CRYPT_BLOWFISH_Y);
        $security->setWorkFactor(5);

        foreach (['', null, 0] as $cost) {
            $this->assertStringStartsWith('$2y$05$', $security->hash('secret', ['cost' => $cost]));
        }
        $this->assertStringStartsWith('$2y$06$', $security->hash('secret', ['cost' => '6']));
    }

    public function testCompiledLayoutIsReusableByAnotherChildWithoutSourceChecks(): void
    {
        file_put_contents($this->directory . 'layout.volt', '[{% block body %}{% endblock %}]');
        $compiler = new Compiler();
        $compiler->setOptions(['path' => $this->directory, 'stat' => false]);

        foreach (['first', 'second'] as $child) {
            $template = $this->directory . $child . '.volt';
            file_put_contents($template, '{% extends "' . $this->directory . 'layout.volt" %}{% block body %}' . $child . '{% endblock %}');
            $compiler->compile($template);
            $this->assertSame('[' . $child . ']', file_get_contents($compiler->getCompiledTemplatePath()));
        }
        $this->assertSame([], glob($this->directory . '*.tmp.*'));
    }
}
