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

namespace PhalconKit\Provider\ReCaptcha;

use PhalconKit\Di\DiInterface;
use PhalconKit\Provider\AbstractServiceProvider;

/**
 * Registers the ReCaptcha verifier service.
 *
 * The provider reads `reCaptcha` config and applies optional hostname, Android
 * package, action, and score-threshold expectations to the verifier. Keeping
 * those expectations in config makes controller validation logic smaller and
 * keeps bot-protection policy centralized.
 */
class ServiceProvider extends AbstractServiceProvider
{
    #[\Override]
    protected string $serviceName = 'reCaptcha';
    
    /**
     * Register the shared `reCaptcha` service.
     *
     * `reCaptcha.secret` must be a non-empty string; the string `"0"` is valid.
     * A custom `reCaptcha.requestMethod` must implement ReCaptcha's typed
     * RequestMethod interface. Resolving the service validates its options.
     * The expected hostname, APK package name, and action are only checked when
     * they are configured; `null` and an empty string both mean "not configured".
     *
     * @throws \RuntimeException When the service is resolved without a secret.
     */
    #[\Override]
    public function register(DiInterface $di): void
    {
        $di->setShared($this->getName(), function () use ($di) {
            
            $config = $di->getConfig();
            
            $options = $config->pathToArray('reCaptcha', []);
            
            $secret = $options['secret'] ?? null;
            $requestMethod = $options['requestMethod'] ?? null;
            
            $reCaptcha = new \ReCaptcha\ReCaptcha($secret ?? '', $requestMethod);

            // ReCaptcha rejects every token when an expected value is an empty string.
            $expectedHostname = $options['expectedHostname'] ?? '';
            if ($expectedHostname !== '') {
                $reCaptcha->setExpectedHostname($expectedHostname);
            }

            $expectedApkPackageName = $options['expectedApkPackageName'] ?? '';
            if ($expectedApkPackageName !== '') {
                /** @psalm-suppress DeprecatedMethod Keep the setting until google/recaptcha 3.0 removes it. */
                $reCaptcha->setExpectedApkPackageName($expectedApkPackageName);
            }

            $expectedAction = $options['expectedAction'] ?? '';
            if ($expectedAction !== '') {
                $reCaptcha->setExpectedAction($expectedAction);
            }

            $reCaptcha->setScoreThreshold($options['scoreThreshold'] ?? 0.5);
            
            return $reCaptcha;
        });
    }
}
