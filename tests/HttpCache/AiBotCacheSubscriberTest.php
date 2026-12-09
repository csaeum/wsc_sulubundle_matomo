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

namespace WSC\SuluMatomoBundle\Tests\HttpCache;

use FOS\HttpCache\SymfonyCache\CacheEvent;
use FOS\HttpCache\SymfonyCache\CacheInvalidation;
use FOS\HttpCache\SymfonyCache\Events;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use WSC\SuluMatomoBundle\Config\TrackingConfig;
use WSC\SuluMatomoBundle\HttpCache\AiBotCacheSubscriber;
use WSC\SuluMatomoBundle\Tracking\AiBotTracker;

final class AiBotCacheSubscriberTest extends TestCase
{
    private const BOT = 'Mozilla/5.0 (compatible; Claude-User/1.0; +Claude-User@anthropic.com)';

    /** @var list<array{string, string, array<int|string, mixed>}> */
    private array $sent = [];

    /** @var list<\Closure> */
    private array $deferred = [];

    private function subscriber(bool $enabled = true): AiBotCacheSubscriber
    {
        $this->sent = [];
        $this->deferred = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            parse_str((string) $options['body'], $body);
            $this->sent[] = [$method, $url, $body];

            return new MockResponse('', ['http_code' => 204]);
        });

        return new AiBotCacheSubscriber(
            new AiBotTracker(new TrackingConfig(enabled: $enabled, source: 'test'), $client),
            function (\Closure $task): void {
                $this->deferred[] = $task;
            },
        );
    }

    private function runDeferred(): void
    {
        foreach ($this->deferred as $task) {
            $task();
        }
        $this->deferred = [];
    }

    private function request(string $userAgent = self::BOT, string $method = 'GET', string $uri = 'https://www.example.com/seite'): Request
    {
        $request = Request::create($uri, $method);
        $request->headers->set('User-Agent', $userAgent);

        return $request;
    }

    private function response(bool $withTarget = true, int $status = 200): Response
    {
        $response = new Response('<html></html>', $status);
        if ($withTarget) {
            $response->headers->set(AiBotCacheSubscriber::SITE_ID_HEADER, '4');
            $response->headers->set(AiBotCacheSubscriber::TRACKING_URL_HEADER, 'https://matomo.example.com');
        }

        return $response;
    }

    private function event(Request $request, ?Response $response, int $type = HttpKernelInterface::MAIN_REQUEST): CacheEvent
    {
        return new CacheEvent($this->createStub(CacheInvalidation::class), $request, $response, $type);
    }

    public function testSubscribesToForwardAndHandleEvents(): void
    {
        $events = AiBotCacheSubscriber::getSubscribedEvents();

        self::assertSame('onPreForward', $events[Events::PRE_FORWARD]);
        self::assertSame(['onPostHandle', -1024], $events[Events::POST_HANDLE]);
    }

    public function testPreForwardMarksRequest(): void
    {
        $request = $this->request();

        $this->subscriber()->onPreForward($this->event($request, null));

        self::assertTrue($request->attributes->get(AiBotCacheSubscriber::REQUEST_ATTRIBUTE));
    }

    public function testTracksBotAndSendsAfterDeferral(): void
    {
        $subscriber = $this->subscriber();
        $response = $this->response();

        $subscriber->onPostHandle($this->event($this->request(), $response));

        self::assertSame([], $this->sent, 'must not send before the response is delivered');
        self::assertCount(1, $this->deferred);

        $this->runDeferred();

        self::assertCount(1, $this->sent);
        [$method, $url, $body] = $this->sent[0];
        self::assertSame('POST', $method);
        self::assertSame('https://matomo.example.com/matomo.php', $url);
        self::assertSame('4', $body['idsite']);
        self::assertSame('1', $body['rec']);
        self::assertSame('1', $body['recMode']);
        self::assertSame(self::BOT, $body['ua']);
        self::assertSame('https://www.example.com/seite', $body['url']);
        self::assertSame('200', $body['http_status']);
        self::assertSame('test', $body['source']);
    }

    public function testInternalHeadersAreAlwaysRemoved(): void
    {
        $subscriber = $this->subscriber();

        foreach ([
            [$this->request(), HttpKernelInterface::MAIN_REQUEST],
            [$this->request('Mozilla/5.0 Chrome/120'), HttpKernelInterface::MAIN_REQUEST],
            [$this->request(), HttpKernelInterface::SUB_REQUEST],
            [$this->request(method: 'POST'), HttpKernelInterface::MAIN_REQUEST],
        ] as [$request, $type]) {
            $response = $this->response();
            $subscriber->onPostHandle($this->event($request, $response, $type));

            self::assertFalse($response->headers->has(AiBotCacheSubscriber::SITE_ID_HEADER));
            self::assertFalse($response->headers->has(AiBotCacheSubscriber::TRACKING_URL_HEADER));
        }
    }

    public function testBrowserIsNotTracked(): void
    {
        $this->subscriber()->onPostHandle($this->event($this->request('Mozilla/5.0 Chrome/120'), $this->response()));

        self::assertSame([], $this->deferred);
    }

    public function testSubRequestIsNotTracked(): void
    {
        $this->subscriber()->onPostHandle($this->event($this->request(), $this->response(), HttpKernelInterface::SUB_REQUEST));

        self::assertSame([], $this->deferred);
    }

    public function testMissingTargetHeadersMeanNoTracking(): void
    {
        $this->subscriber()->onPostHandle($this->event($this->request(), $this->response(withTarget: false)));

        self::assertSame([], $this->deferred);
    }

    public function testInvalidTargetHeadersMeanNoTracking(): void
    {
        $response = $this->response(withTarget: false);
        $response->headers->set(AiBotCacheSubscriber::SITE_ID_HEADER, '0');
        $response->headers->set(AiBotCacheSubscriber::TRACKING_URL_HEADER, 'javascript:alert(1)');

        $this->subscriber()->onPostHandle($this->event($this->request(), $response));

        self::assertSame([], $this->deferred);
    }

    public function testPostAndAdminAreNotTracked(): void
    {
        $subscriber = $this->subscriber();

        $subscriber->onPostHandle($this->event($this->request(method: 'POST'), $this->response()));
        $subscriber->onPostHandle($this->event($this->request(uri: 'https://www.example.com/admin/'), $this->response()));

        self::assertSame([], $this->deferred);
    }

    public function testDisabledConfigurationMeansNoTrackingButHeadersAreStripped(): void
    {
        $response = $this->response();

        $this->subscriber(enabled: false)->onPostHandle($this->event($this->request(), $response));

        self::assertSame([], $this->deferred);
        self::assertFalse($response->headers->has(AiBotCacheSubscriber::SITE_ID_HEADER));
    }

    public function testNullResponseIsIgnored(): void
    {
        $this->subscriber()->onPostHandle($this->event($this->request(), null));

        self::assertSame([], $this->deferred);
    }

    public function testSendFailureIsLoggedNotThrown(): void
    {
        $client = new MockHttpClient(new MockResponse('', ['error' => 'down']));
        $deferred = [];
        $subscriber = new AiBotCacheSubscriber(
            new AiBotTracker(new TrackingConfig(enabled: true), $client),
            static function (\Closure $task) use (&$deferred): void {
                $deferred[] = $task;
            },
        );

        $subscriber->onPostHandle($this->event($this->request(), $this->response()));

        $logFile = tempnam(sys_get_temp_dir(), 'wsc-matomo');
        self::assertIsString($logFile);
        $previous = ini_set('error_log', $logFile);

        try {
            $deferred[0]();
        } finally {
            ini_set('error_log', false === $previous ? '' : $previous);
        }

        self::assertStringContainsString('not reachable', (string) file_get_contents($logFile));
        unlink($logFile);
    }

    public function testFromEnvironmentSubscribesToTheSameEvents(): void
    {
        self::assertSame(
            array_keys(AiBotCacheSubscriber::getSubscribedEvents()),
            array_keys(AiBotCacheSubscriber::fromEnvironment()::getSubscribedEvents()),
        );
    }
}
