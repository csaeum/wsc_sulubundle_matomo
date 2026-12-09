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

namespace WSC\SuluMatomoBundle\Tracking;

/**
 * Wohin ein Request getrackt wird: Matomo-Installation und Site-ID.
 */
final class TrackingTarget
{
    public function __construct(
        public readonly int $siteId,
        public readonly string $trackingUrl,
    ) {
    }

    /**
     * Erzeugt ein Ziel nur, wenn Site-ID und eine gültige http(s)-URL vorhanden sind.
     */
    public static function create(int|string|null $siteId, ?string $trackingUrl): ?self
    {
        $siteId = (int) $siteId;
        $trackingUrl = trim((string) $trackingUrl);

        if ($siteId <= 0 || !self::isValidUrl($trackingUrl)) {
            return null;
        }

        return new self($siteId, $trackingUrl);
    }

    public function getEndpoint(): string
    {
        return rtrim($this->trackingUrl, '/') . '/matomo.php';
    }

    private static function isValidUrl(string $url): bool
    {
        return false !== filter_var($url, \FILTER_VALIDATE_URL)
            && \in_array(strtolower((string) parse_url($url, \PHP_URL_SCHEME)), ['http', 'https'], true);
    }
}
