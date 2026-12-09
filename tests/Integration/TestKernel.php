<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sulu Matomo Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SuluMatomoBundle\Tests\Integration;

use FOS\HttpCache\SymfonyCache\HttpCacheProvider;
use Sulu\Bundle\HttpCacheBundle\Cache\SuluHttpCache;
use Sulu\Component\HttpKernel\SuluKernel;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use WSC\SuluMatomoBundle\HttpCache\AiBotCacheSubscriber;
use WSC\SuluMatomoBundle\WSCSuluMatomoBundle;

/**
 * Kernel for the integration test (run.sh). It boots an existing Sulu test project (WSC_TEST_PROJECT_DIR)
 * without changing a single file of it: the bundle is registered here, configured from env variables,
 * and the cache subscriber is added exactly as a real project does in its own Kernel::getHttpCache().
 *
 * Not part of the unit test suite, not analysed by PHPStan (needs the Sulu project classes).
 */
final class TestKernel extends SuluKernel implements HttpCacheProvider
{
    private ?HttpKernelInterface $httpCache = null;

    public function getProjectDir(): string
    {
        return $_SERVER['WSC_TEST_PROJECT_DIR'] ?? '/var/www/html';
    }

    public function getCacheDir(): string
    {
        return $this->getProjectDir() . '/var/cache/matomo-test/' . $this->environment;
    }

    public function registerBundles(): iterable
    {
        yield from parent::registerBundles();
        yield new WSCSuluMatomoBundle();
    }

    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        parent::configureContainer($container, $loader);

        $container->loadFromExtension('wsc_sulu_matomo', [
            'tracking_url' => $_SERVER['WSC_TEST_MATOMO_URL'] ?? 'http://127.0.0.1:18098',
            'webspaces' => ['website' => ['site_id' => (int) ($_SERVER['WSC_TEST_SITE_ID'] ?? 42)]],
        ]);
    }

    public function getHttpCache(): HttpKernelInterface
    {
        if (!$this->httpCache instanceof HttpKernelInterface) {
            $this->httpCache = new SuluHttpCache($this);
            $this->httpCache->addSubscriber(AiBotCacheSubscriber::fromEnvironment());
        }

        return $this->httpCache;
    }
}
