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

namespace WSC\SuluMatomoBundle\Config;

/**
 * Verhaltens-Konfiguration aus Umgebungsvariablen (.env.local).
 *
 * Bewusst KEINE Bundle-Konfiguration: Der Subscriber im Sulu-HTTP-Cache läuft, bevor der
 * Symfony-Container existiert, und kann deshalb nur Umgebungsvariablen lesen.
 *
 *   WSC_MATOMO_AI_ENABLED=1
 *   WSC_MATOMO_AI_SOURCE=sulu
 *   WSC_MATOMO_AI_TIMEOUT=2
 *   WSC_MATOMO_AI_ADDITIONAL_USER_AGENTS=MyAgent,OtherAgent
 *   WSC_MATOMO_AI_IGNORED_USER_AGENTS=mistralai-user
 *   WSC_MATOMO_AI_EXCLUDED_PATHS=^/admin(/|$),^/_(wdt|profiler|fragment)
 */
final class TrackingConfig
{
    public const DEFAULT_EXCLUDED_PATHS = ['^/admin(/|$)', '^/_(wdt|profiler|fragment)'];

    public const DEFAULT_SOURCE = 'sulu';

    public const DEFAULT_TIMEOUT = 2.0;

    /**
     * @param list<string> $additionalUserAgents
     * @param list<string> $ignoredUserAgents
     * @param list<string> $excludedPaths
     */
    public function __construct(
        public readonly bool $enabled = false,
        public readonly string $source = self::DEFAULT_SOURCE,
        public readonly float $timeout = self::DEFAULT_TIMEOUT,
        public readonly array $additionalUserAgents = [],
        public readonly array $ignoredUserAgents = [],
        public readonly array $excludedPaths = self::DEFAULT_EXCLUDED_PATHS,
    ) {
    }

    /**
     * @param array<string, mixed>|null $env null = $_SERVER + $_ENV
     */
    public static function fromEnvironment(?array $env = null): self
    {
        $env ??= $_SERVER + $_ENV;

        $string = static function (string $key) use ($env): ?string {
            $value = $env[$key] ?? null;

            return \is_scalar($value) && '' !== trim((string) $value) ? trim((string) $value) : null;
        };

        $csv = static fn (string $key): array => array_values(array_filter(
            array_map('trim', explode(',', $string($key) ?? '')),
            static fn (string $value): bool => '' !== $value,
        ));

        $timeout = (float) ($string('WSC_MATOMO_AI_TIMEOUT') ?? self::DEFAULT_TIMEOUT);

        // Drop invalid patterns, otherwise every request would raise a warning
        $excludedPaths = array_values(array_filter(
            $csv('WSC_MATOMO_AI_EXCLUDED_PATHS'),
            static fn (string $pattern): bool => self::isValidPathPattern($pattern),
        ));

        return new self(
            enabled: filter_var($string('WSC_MATOMO_AI_ENABLED') ?? false, \FILTER_VALIDATE_BOOL),
            source: $string('WSC_MATOMO_AI_SOURCE') ?? self::DEFAULT_SOURCE,
            timeout: $timeout > 0 ? $timeout : self::DEFAULT_TIMEOUT,
            additionalUserAgents: $csv('WSC_MATOMO_AI_ADDITIONAL_USER_AGENTS'),
            ignoredUserAgents: $csv('WSC_MATOMO_AI_IGNORED_USER_AGENTS'),
            excludedPaths: [] !== $excludedPaths ? $excludedPaths : self::DEFAULT_EXCLUDED_PATHS,
        );
    }

    /**
     * Global switch. The Matomo URL is no precondition here, it comes from the target configuration.
     */
    public function isActive(): bool
    {
        return $this->enabled;
    }

    /**
     * Validates a pattern from WSC_MATOMO_AI_EXCLUDED_PATHS (delimiter: {}).
     */
    public static function isValidPathPattern(string $pattern): bool
    {
        set_error_handler(static fn (): bool => true);

        try {
            return false !== preg_match('{' . $pattern . '}', '');
        } finally {
            restore_error_handler();
        }
    }
}
