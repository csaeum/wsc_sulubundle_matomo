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

namespace WSC\SuluMatomoBundle\Tests\Config;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\SuluMatomoBundle\Config\TrackingConfig;

final class TrackingConfigTest extends TestCase
{
    public function testDefaultsWithEmptyEnvironment(): void
    {
        $config = TrackingConfig::fromEnvironment([]);

        self::assertFalse($config->enabled);
        self::assertFalse($config->isActive());
        self::assertSame('sulu', $config->source);
        self::assertSame(2.0, $config->timeout);
        self::assertSame([], $config->additionalUserAgents);
        self::assertSame([], $config->ignoredUserAgents);
        self::assertSame(TrackingConfig::DEFAULT_EXCLUDED_PATHS, $config->excludedPaths);
    }

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function enabledValues(): iterable
    {
        yield '1' => ['1', true];
        yield 'true' => ['true', true];
        yield 'on' => ['on', true];
        yield ' 1 trimmed' => [' 1 ', true];
        yield '0' => ['0', false];
        yield 'false' => ['false', false];
        yield 'empty' => ['', false];
        yield 'garbage' => ['maybe', false];
        yield 'array' => [['1'], false];
    }

    #[DataProvider('enabledValues')]
    public function testEnabledSwitch(mixed $value, bool $expected): void
    {
        self::assertSame($expected, TrackingConfig::fromEnvironment(['WSC_MATOMO_AI_ENABLED' => $value])->isActive());
    }

    public function testReadsAllValues(): void
    {
        $config = TrackingConfig::fromEnvironment([
            'WSC_MATOMO_AI_ENABLED' => '1',
            'WSC_MATOMO_AI_SOURCE' => ' website ',
            'WSC_MATOMO_AI_TIMEOUT' => '0.5',
            'WSC_MATOMO_AI_ADDITIONAL_USER_AGENTS' => 'MyAgent, ,OtherAgent,',
            'WSC_MATOMO_AI_IGNORED_USER_AGENTS' => 'mistralai-user',
            'WSC_MATOMO_AI_EXCLUDED_PATHS' => '^/shop,^/api(/|$)',
        ]);

        self::assertSame('website', $config->source);
        self::assertSame(0.5, $config->timeout);
        self::assertSame(['MyAgent', 'OtherAgent'], $config->additionalUserAgents);
        self::assertSame(['mistralai-user'], $config->ignoredUserAgents);
        self::assertSame(['^/shop', '^/api(/|$)'], $config->excludedPaths);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTimeouts(): iterable
    {
        yield 'zero' => ['0'];
        yield 'negative' => ['-3'];
        yield 'text' => ['fast'];
    }

    #[DataProvider('invalidTimeouts')]
    public function testInvalidTimeoutFallsBackToDefault(string $value): void
    {
        self::assertSame(2.0, TrackingConfig::fromEnvironment(['WSC_MATOMO_AI_TIMEOUT' => $value])->timeout);
    }

    public function testInvalidExcludedPathPatternsAreDroppedWithoutWarning(): void
    {
        $config = TrackingConfig::fromEnvironment(['WSC_MATOMO_AI_EXCLUDED_PATHS' => '^/ok,(unclosed,^/also-ok']);

        self::assertSame(['^/ok', '^/also-ok'], $config->excludedPaths);
    }

    public function testOnlyInvalidPatternsFallBackToDefaultExclusions(): void
    {
        $config = TrackingConfig::fromEnvironment(['WSC_MATOMO_AI_EXCLUDED_PATHS' => '(unclosed']);

        self::assertSame(TrackingConfig::DEFAULT_EXCLUDED_PATHS, $config->excludedPaths);
    }

    public function testDefaultExclusionsCoverAdminAndSymfonyInternals(): void
    {
        $config = new TrackingConfig();

        foreach (['/admin', '/admin/', '/admin/api/pages', '/_wdt/abc', '/_profiler/x', '/_fragment'] as $path) {
            self::assertTrue($this->excluded($config, $path), $path);
        }
        foreach (['/', '/administrator-info', '/de/ueber-uns'] as $path) {
            self::assertFalse($this->excluded($config, $path), $path);
        }
    }

    private function excluded(TrackingConfig $config, string $path): bool
    {
        foreach ($config->excludedPaths as $pattern) {
            if (1 === preg_match('{' . $pattern . '}', $path)) {
                return true;
            }
        }

        return false;
    }

    public function testFromEnvironmentFallsBackToGlobals(): void
    {
        $_SERVER['WSC_MATOMO_AI_ENABLED'] = '1';

        try {
            self::assertTrue(TrackingConfig::fromEnvironment()->isActive());
        } finally {
            unset($_SERVER['WSC_MATOMO_AI_ENABLED']);
        }
    }
}
