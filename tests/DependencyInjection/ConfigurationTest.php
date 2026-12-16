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

namespace WSC\SuluMatomoBundle\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use WSC\SuluMatomoBundle\DependencyInjection\Configuration;

final class ConfigurationTest extends TestCase
{
    /**
     * @param array<array<mixed>> $configs
     *
     * @return array<string, mixed>
     */
    private function process(array $configs): array
    {
        return (new Processor())->processConfiguration(new Configuration(), $configs);
    }

    public function testDefaults(): void
    {
        $config = $this->process([]);

        self::assertNull($config['tracking_url']);
        self::assertNull($config['default_site_id']);
        self::assertSame([], $config['webspaces']);
        self::assertSame([], $config['hosts']);
    }

    public function testExampleFromProjectDocumentation(): void
    {
        $config = $this->process([[
            'tracking_url' => 'https://matomo.example.com',
            'default_site_id' => 1,
            'webspaces' => [
                'website' => ['site_id' => 1],
                'website_b' => ['site_id' => 2, 'tracking_url' => 'https://matomo2.example.com'],
            ],
            'hosts' => ['shop.example.com' => ['site_id' => 3]],
        ]]);

        self::assertSame('https://matomo.example.com', $config['tracking_url']);
        self::assertSame(1, $config['default_site_id']);
        self::assertSame(['site_id' => 2, 'tracking_url' => 'https://matomo2.example.com'], $config['webspaces']['website_b']);
        self::assertSame(['site_id' => 3, 'tracking_url' => null], $config['hosts']['shop.example.com']);
    }

    public function testKeepsWebspaceAndHostKeysUnchanged(): void
    {
        $config = $this->process([[
            'webspaces' => ['my-website' => ['site_id' => 1]],
            'hosts' => ['shop.example.com' => ['site_id' => 3], 'my-shop.example.com' => ['site_id' => 4]],
        ]]);

        self::assertSame(['my-website'], array_keys($config['webspaces']));
        self::assertSame(['shop.example.com', 'my-shop.example.com'], array_keys($config['hosts']));
        self::assertSame(1, $config['webspaces']['my-website']['site_id']);
    }

    /**
     * @param array<string, mixed> $config
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidConfigs')]
    public function testRejectsInvalidValues(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([$config]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidConfigs(): iterable
    {
        yield 'url without scheme' => [['tracking_url' => 'matomo.example.com']];
        yield 'ftp url' => [['tracking_url' => 'ftp://matomo.example.com']];
        yield 'site id zero' => [['default_site_id' => 0]];
        yield 'webspace without site id' => [['webspaces' => ['website' => ['tracking_url' => 'https://m.example.com']]]];
        yield 'webspace site id negative' => [['webspaces' => ['website' => ['site_id' => -1]]]];
        yield 'host with bad url' => [['hosts' => ['a.example.com' => ['site_id' => 1, 'tracking_url' => 'nope']]]];
    }
}
