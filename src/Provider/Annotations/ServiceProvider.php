<?php

declare(strict_types=1);

/**
 * This file is part of the Phalcon Kit.
 *
 * (c) Phalcon Kit Team
 *
 * For the full copyright and license information, please view the LICENSE.txt
 * file that was distributed with this source code.
 */

namespace PhalconKit\Provider\Annotations;

use Phalcon\Annotations\Adapter\AdapterInterface;
use Phalcon\Annotations\Adapter\Memory;
use Phalcon\Annotations\Adapter\Stream;
use Phalcon\Annotations\Reader;
use Phalcon\Annotations\ReaderInterface;
use PhalconKit\Di\DiInterface;
use PhalconKit\Exception\ConfigurationException;
use PhalconKit\Provider\AbstractServiceProvider;

/**
 * Registers the annotations reader service.
 *
 * Adapter configuration is read from `annotations.driver`,
 * `annotations.default`, and `annotations.drivers.<driver>`. The memory
 * adapter is used when no adapter is configured, matching Phalcon's lightweight
 * default for applications that do not need persistent annotation caching.
 * `annotations.default.reader` selects the docblock or the attributes reader.
 */
class ServiceProvider extends AbstractServiceProvider
{
    #[\Override]
    protected string $serviceName = 'annotations';
    
    /**
     * Register the shared `annotations` service.
     */
    #[\Override]
    public function register(DiInterface $di): void
    {
        $di->setShared($this->getName(), function () use ($di) {
            $config = $di->getConfig();
            $annotationsConfig = $config->pathToArray('annotations', []);
            $driverName = $annotationsConfig['driver'] ?? 'memory';
            $driverOptions = $annotationsConfig['drivers'][$driverName] ?? [];
            $defaultOptions = $annotationsConfig['default'] ?? [];
            $options = array_merge($defaultOptions, $driverOptions);

            $adapter = $driverOptions['adapter'] ?? Memory::class;
            if (!is_string($adapter) || $adapter === '') {
                $adapter = Memory::class;
            }

            if (is_a($adapter, Stream::class, true)) {
                $options['annotationsDir'] = self::prepareDirectory((string)($options['annotationsDir'] ?? ''));
            }

            $annotations = new $adapter($options);
            $reader = $options['reader'] ?? Reader::class;
            if ($annotations instanceof AdapterInterface && $reader !== Reader::class) {
                $annotations->setReader(self::createReader($reader));
            }

            return $annotations;
        });
    }

    /**
     * Return the folder with the trailing separator the native adapter needs,
     * because it joins the folder and the file name as they are.
     *
     * @throws ConfigurationException When the folder cannot be created.
     */
    private static function prepareDirectory(string $directory): string
    {
        $directory = rtrim($directory === '' ? '.' : $directory, '/\\') . DIRECTORY_SEPARATOR;
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new ConfigurationException('Annotations directory `' . $directory . '` cannot be created');
        }

        return $directory;
    }

    /**
     * @throws ConfigurationException When the configured class is not an annotations reader.
     */
    private static function createReader(mixed $reader): ReaderInterface
    {
        if (!is_string($reader) || !is_a($reader, ReaderInterface::class, true)) {
            throw new ConfigurationException('Annotations reader must be a class that implements `' . ReaderInterface::class . '`');
        }

        return new $reader();
    }
}
