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

namespace WSC\SuluMatomoBundle\Tests\Tracking;

use PHPUnit\Framework\TestCase;
use Sulu\Component\Webspace\Analyzer\RequestAnalyzerInterface;
use Sulu\Component\Webspace\Webspace;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\HttpFoundation\Request;
use WSC\SuluMatomoBundle\DependencyInjection\Configuration;
use WSC\SuluMatomoBundle\Tracking\TrackingTargetResolver;

final class TrackingTargetResolverTest extends TestCase
{
    private const TARGETS = [
        'tracking_url' => 'https://matomo.example.com',
        'default_site_id' => 9,
        'webspaces' => [
            'website' => ['site_id' => 1, 'tracking_url' => null],
            'website_b' => ['site_id' => 2, 'tracking_url' => 'https://matomo2.example.com'],
            'broken' => ['site_id' => 5, 'tracking_url' => null],
        ],
        'hosts' => [
            'shop.example.com' => ['site_id' => 3, 'tracking_url' => null],
        ],
    ];

    /**
     * @param array<string, mixed> $targets
     */
    private function resolver(?string $webspaceKey, array $targets = self::TARGETS): TrackingTargetResolver
    {
        $analyzer = $this->createStub(RequestAnalyzerInterface::class);
        if (null === $webspaceKey) {
            $analyzer->method('getWebspace')->willReturn(null);
        } else {
            $webspace = new Webspace();
            $webspace->setKey($webspaceKey);
            $analyzer->method('getWebspace')->willReturn($webspace);
        }

        return new TrackingTargetResolver($targets, $analyzer);
    }

    public function testResolvesWebspaceWithHyphenAndHostWithHyphenFromProcessedConfig(): void
    {
        $targets = (new Processor())->processConfiguration(new Configuration(), [[
            'tracking_url' => 'https://matomo.example.com',
            'webspaces' => ['my-website' => ['site_id' => 7]],
            'hosts' => ['my-shop.example.com' => ['site_id' => 8]],
        ]]);

        $byWebspace = $this->resolver('my-website', $targets)->resolve(Request::create('https://www.example.com/'));
        self::assertNotNull($byWebspace);
        self::assertSame(7, $byWebspace->siteId);

        $byHost = $this->resolver(null, $targets)->resolve(Request::create('https://my-shop.example.com/'));
        self::assertNotNull($byHost);
        self::assertSame(8, $byHost->siteId);
    }

    public function testWebspaceEntryUsesDefaultUrl(): void
    {
        $target = $this->resolver('website')->resolve(Request::create('https://www.example.com/'));

        self::assertNotNull($target);
        self::assertSame(1, $target->siteId);
        self::assertSame('https://matomo.example.com', $target->trackingUrl);
    }

    public function testWebspaceEntryUrlOverridesDefaultUrl(): void
    {
        $target = $this->resolver('website_b')->resolve(Request::create('https://www.example.com/'));

        self::assertNotNull($target);
        self::assertSame(2, $target->siteId);
        self::assertSame('https://matomo2.example.com', $target->trackingUrl);
    }

    public function testWebspaceWinsOverHost(): void
    {
        $target = $this->resolver('website')->resolve(Request::create('https://shop.example.com/'));

        self::assertSame(1, $target?->siteId);
    }

    public function testHostEntryIsUsedWithoutMatchingWebspace(): void
    {
        $target = $this->resolver('unknown')->resolve(Request::create('https://Shop.Example.com/'));

        self::assertSame(3, $target?->siteId);
    }

    public function testHostEntryIsUsedWithoutWebspace(): void
    {
        self::assertSame(3, $this->resolver(null)->resolve(Request::create('https://shop.example.com/'))?->siteId);
    }

    public function testFallsBackToDefault(): void
    {
        $target = $this->resolver('unknown')->resolve(Request::create('https://other.example.com/'));

        self::assertNotNull($target);
        self::assertSame(9, $target->siteId);
        self::assertSame('https://matomo.example.com', $target->trackingUrl);
    }

    public function testNoTargetWithoutAnyConfiguration(): void
    {
        self::assertNull($this->resolver('website', [])->resolve(Request::create('https://www.example.com/')));
        self::assertNull($this->resolver(null, ['default_site_id' => 1])->resolve(Request::create('https://www.example.com/')));
        self::assertNull($this->resolver(null, ['tracking_url' => 'https://m.example.com'])->resolve(Request::create('https://www.example.com/')));
    }

    public function testConfiguredWebspaceWithoutUrlDoesNotFallBackToDefaultSite(): void
    {
        $targets = ['default_site_id' => 9, 'webspaces' => ['broken' => ['site_id' => 5, 'tracking_url' => null]]];

        self::assertNull($this->resolver('broken', $targets)->resolve(Request::create('https://www.example.com/')));
    }
}
