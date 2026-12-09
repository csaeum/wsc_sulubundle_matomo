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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\SuluMatomoBundle\Tracking\TrackingTarget;

final class TrackingTargetTest extends TestCase
{
    public function testCreatesTargetWithValidData(): void
    {
        $target = TrackingTarget::create('7', ' https://matomo.example.com ');

        self::assertNotNull($target);
        self::assertSame(7, $target->siteId);
        self::assertSame('https://matomo.example.com', $target->trackingUrl);
    }

    /**
     * @return iterable<string, array{int|string|null, string|null}>
     */
    public static function invalidTargets(): iterable
    {
        yield 'no site id' => [null, 'https://matomo.example.com'];
        yield 'zero site id' => [0, 'https://matomo.example.com'];
        yield 'text site id' => ['abc', 'https://matomo.example.com'];
        yield 'no url' => [1, null];
        yield 'empty url' => [1, '  '];
        yield 'no scheme' => [1, 'matomo.example.com'];
        yield 'ftp' => [1, 'ftp://matomo.example.com'];
        yield 'javascript' => [1, 'javascript:alert(1)'];
    }

    #[DataProvider('invalidTargets')]
    public function testRejectsInvalidData(int|string|null $siteId, ?string $url): void
    {
        self::assertNull(TrackingTarget::create($siteId, $url));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function endpointUrls(): iterable
    {
        yield 'plain' => ['https://matomo.example.com'];
        yield 'trailing slash' => ['https://matomo.example.com/'];
        yield 'multiple slashes' => ['https://matomo.example.com///'];
    }

    #[DataProvider('endpointUrls')]
    public function testEndpointHasNoDoubleSlash(string $url): void
    {
        self::assertSame('https://matomo.example.com/matomo.php', (new TrackingTarget(1, $url))->getEndpoint());
    }

    public function testEndpointKeepsSubdirectoryInstallations(): void
    {
        self::assertSame('http://example.com/analytics/matomo.php', (new TrackingTarget(1, 'http://example.com/analytics/'))->getEndpoint());
    }
}
