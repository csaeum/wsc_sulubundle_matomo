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

use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use WSC\SuluMatomoBundle\Config\TrackingConfig;
use WSC\SuluMatomoBundle\Detector\AiBotDetector;

/**
 * Gemeinsame Logik für Cache-Subscriber und Kernel-Listener:
 * entscheiden, ob getrackt wird, Payload bauen und an Matomo senden.
 *
 * Gesendete Felder (Matomo HTTP Tracking API, Bot-Tracking): idsite, rec, recMode, url, ua sowie
 * optional http_status, bw_bytes, pf_srv und source. cip/cdt werden bewusst nicht gesendet
 * (sie bräuchten ein token_auth).
 */
final class AiBotTracker
{
    private ?AiBotDetector $detector = null;

    public function __construct(
        private readonly TrackingConfig $config,
        private ?HttpClientInterface $httpClient = null,
    ) {
    }

    public function getConfig(): TrackingConfig
    {
        return $this->config;
    }

    public function shouldTrack(Request $request): bool
    {
        if (!$this->config->isActive()) {
            return false;
        }

        if (!$request->isMethod(Request::METHOD_GET) || $request->isXmlHttpRequest()) {
            return false;
        }

        // Plain API/JSON calls are no page views
        if ('json' === $request->getPreferredFormat(null)) {
            return false;
        }

        $path = $request->getPathInfo();

        foreach ($this->config->excludedPaths as $excludedPath) {
            if (1 === preg_match('{' . $excludedPath . '}', $path)) {
                return false;
            }
        }

        return $this->getDetector()->isAiBot((string) $request->headers->get('User-Agent', ''));
    }

    /**
     * @return array<string, int|string>
     */
    public function createPayload(Request $request, Response $response, TrackingTarget $target): array
    {
        return [
            'idsite' => $target->siteId,
            'rec' => 1,
            'recMode' => 1,
            'url' => $request->getUri(),
            'http_status' => $response->getStatusCode(),
            'bw_bytes' => $this->getResponseSize($response),
            'pf_srv' => $this->getServerTimeMs($request),
            'ua' => (string) $request->headers->get('User-Agent'),
            'source' => $this->config->source,
        ];
    }

    /**
     * Sendet die Payload an Matomo. Wirft nie.
     *
     * @param array<string, int|string> $payload
     *
     * @return string|null Fehlermeldung oder null bei Erfolg
     */
    public function send(TrackingTarget $target, array $payload): ?string
    {
        if (!$this->config->isActive()) {
            return null;
        }

        $this->httpClient ??= HttpClient::create();

        try {
            $response = $this->httpClient->request('POST', $target->getEndpoint(), [
                'body' => $payload,
                'timeout' => $this->config->timeout,
                'max_duration' => $this->config->timeout,
            ]);

            $statusCode = $response->getStatusCode();

            if ($statusCode >= 400) {
                return \sprintf('Matomo answered HTTP %d for %s (%s): %s', $statusCode, $payload['url'] ?? '', $payload['ua'] ?? '', substr($response->getContent(false), 0, 500));
            }
        } catch (ExceptionInterface $exception) {
            return \sprintf('Matomo not reachable for %s (%s): %s', $payload['url'] ?? '', $payload['ua'] ?? '', $exception->getMessage());
        }

        return null;
    }

    private function getDetector(): AiBotDetector
    {
        return $this->detector ??= new AiBotDetector($this->config->additionalUserAgents, $this->config->ignoredUserAgents);
    }

    private function getResponseSize(Response $response): int
    {
        if ($response->headers->has('Content-Length')) {
            return (int) $response->headers->get('Content-Length');
        }

        if ($response instanceof BinaryFileResponse) {
            return (int) $response->getFile()->getSize();
        }

        if ($response instanceof StreamedResponse) {
            return 0;
        }

        return \strlen((string) $response->getContent());
    }

    private function getServerTimeMs(Request $request): int
    {
        $start = (float) $request->server->get('REQUEST_TIME_FLOAT', microtime(true));

        return max(0, (int) round((microtime(true) - $start) * 1000));
    }
}
