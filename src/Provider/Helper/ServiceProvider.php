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

namespace PhalconKit\Provider\Helper;

use PhalconKit\Di\DiInterface;
use PhalconKit\Support\HelperFactory;
use PhalconKit\Provider\AbstractServiceProvider;

/**
 * Registers the helper factory service.
 *
 * Helper service aliases are read from the `helpers` config section and passed
 * to `PhalconKit\Support\HelperFactory`, allowing applications to add or replace
 * helper implementations while keeping the same DI service name.
 */
class ServiceProvider extends AbstractServiceProvider
{
    #[\Override]
    protected string $serviceName = 'helper';
    
    /**
     * Register the shared `helper` service.
     */
    #[\Override]
    public function register(DiInterface $di): void
    {
        $di->setShared($this->getName(), function () use ($di) {
            
            $config = $di->getConfig();
            $helperServices = $config->pathToArray('helpers') ?? [];
            
            return new HelperFactory($helperServices);
        });
    }
}
