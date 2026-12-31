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

namespace PhalconKit\Modules\Oauth2\Controllers;

class GithubController extends AbstractController
{
    #[\Override]
    public string $providerName = self::PROVIDER_GITHUB;
    
    #[\Override]
    public string $sessionKey = 'oauth2-github-state';
}
