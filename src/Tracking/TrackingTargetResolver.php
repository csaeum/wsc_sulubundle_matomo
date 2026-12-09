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

use Sulu\Component\Webspace\Analyzer\RequestAnalyzerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Ermittelt Matomo-URL und Site-ID für einen Request.
 *
 * Reihenfolge: Webspace-Eintrag, Host-Eintrag, Standard (default_site_id + tracking_url).
 * Ein Eintrag ohne eigene tracking_url nutzt die Standard-URL. Ist das Ziel unvollständig oder
 * ungültig, wird nicht auf die nächste Stufe zurückgefallen: Wer einen Webspace konfiguriert,
 * will ihn nicht still unter einer fremden Site-ID sehen.
 */
final class TrackingTargetResolver
{
    /**
     * @param array{
     *     tracking_url?: string|null,
     *     default_site_id?: int|null,
     *     webspaces?: array<string, array{site_id: int, tracking_url?: string|null}>,
     *     hosts?: array<string, array{site_id: int, tracking_url?: string|null}>,
     * } $targets Die verarbeitete Bundle-Konfiguration (Parameter wsc_sulu_matomo.targets)
     */
    public function __construct(
        private readonly array $targets,
        private readonly RequestAnalyzerInterface $requestAnalyzer,
    ) {
    }

    public function resolve(Request $request): ?TrackingTarget
    {
        $defaultUrl = $this->targets['tracking_url'] ?? null;

        $webspaceKey = $this->requestAnalyzer->getWebspace()?->getKey();
        if (null !== $webspaceKey && isset($this->targets['webspaces'][$webspaceKey])) {
            return $this->createFromEntry($this->targets['webspaces'][$webspaceKey], $defaultUrl);
        }

        $host = strtolower($request->getHost());
        foreach ($this->targets['hosts'] ?? [] as $configuredHost => $entry) {
            if (strtolower((string) $configuredHost) === $host) {
                return $this->createFromEntry($entry, $defaultUrl);
            }
        }

        return TrackingTarget::create($this->targets['default_site_id'] ?? null, $defaultUrl);
    }

    /**
     * @param array{site_id: int, tracking_url?: string|null} $entry
     */
    private function createFromEntry(array $entry, ?string $defaultUrl): ?TrackingTarget
    {
        return TrackingTarget::create($entry['site_id'], $entry['tracking_url'] ?? $defaultUrl);
    }
}
