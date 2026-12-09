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

namespace WSC\SuluMatomoBundle\Tests\EventListener;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Sulu\Component\Webspace\Analyzer\RequestAnalyzerInterface;
use Sulu\Component\Webspace\Webspace;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use WSC\SuluMatomoBundle\Config\TrackingConfig;
use WSC\SuluMatomoBundle\EventListener\MatomoTrackingListener;
use WSC\SuluMatomoBundle\HttpCache\AiBotCacheSubscriber;
use WSC\SuluMatomoBundle\Tracking\AiBotTracker;
use WSC\SuluMatomoBundle\Tracking\TrackingTargetResolver;

final class MatomoTrackingListenerTest extends TestCase
{
    private const BOT = 'Mozilla/5.0 (compatible; ChatGPT-User/1.0; +https://openai.com/bot)';

    /** @var list<array<int|string, mixed>> */
    private array $sent = [];

    private function listener(string $context = 'website', bool $enabled = true, ?LoggerInterface $logger = null, ?MockResponse $matomo = null, bool $withWebspace = true): MatomoTrackingListener
    {
        $this->sent = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($matomo): MockResponse {
            parse_str((string) $options['body'], $body);
            $this->sent[] = ['url' => $url] + $body;

            return $matomo ?? new MockResponse('', ['http_code' => 204]);
        });

        $analyzer = $this->createStub(RequestAnalyzerInterface::class);
        if ($withWebspace) {
            $webspace = new Webspace();
            $webspace->setKey('website');
            $analyzer->method('getWebspace')->willReturn($webspace);
        }

        $resolver = new TrackingTargetResolver(
            ['tracking_url' => 'https://matomo.example.com', 'webspaces' => ['website' => ['site_id' => 5, 'tracking_url' => null]]],
            $analyzer,
        );

        return new MatomoTrackingListener(new AiBotTracker(new TrackingConfig(enabled: $enabled), $client), $resolver, $context, $logger);
    }

    private function request(string $userAgent = self::BOT): Request
    {
        $request = Request::create('https://www.example.com/seite');
        $request->headers->set('User-Agent', $userAgent);

        return $request;
    }

    private function respond(MatomoTrackingListener $listener, Request $request, ?Response $response = null, int $type = HttpKernelInterface::MAIN_REQUEST): Response
    {
        $response ??= new Response('<html></html>');
        $kernel = $this->createStub(HttpKernelInterface::class);
        $listener->onKernelResponse(new ResponseEvent($kernel, $request, $type, $response));

        return $response;
    }

    private function terminate(MatomoTrackingListener $listener, Request $request, Response $response): void
    {
        $listener->onKernelTerminate(new TerminateEvent($this->createStub(KernelInterface::class), $request, $response));
    }

    public function testBotWithoutCacheIsSentExactlyOnceAfterTerminate(): void
    {
        $listener = $this->listener();
        $request = $this->request();

        $response = $this->respond($listener, $request);
        self::assertSame([], $this->sent, 'must not send before terminate');
        self::assertFalse($response->headers->has(AiBotCacheSubscriber::SITE_ID_HEADER), 'no internal headers without cache');

        $this->terminate($listener, $request, $response);
        $this->terminate($listener, $request, $response);

        self::assertCount(1, $this->sent);
        self::assertSame('https://matomo.example.com/matomo.php', $this->sent[0]['url']);
        self::assertSame('5', $this->sent[0]['idsite']);
        self::assertSame(self::BOT, $this->sent[0]['ua']);
    }

    public function testBrowserIsNotTracked(): void
    {
        $listener = $this->listener();
        $request = $this->request('Mozilla/5.0 Chrome/120');

        $this->terminate($listener, $request, $this->respond($listener, $request));

        self::assertSame([], $this->sent);
    }

    public function testAdminContextIsIgnored(): void
    {
        $listener = $this->listener(context: 'admin');
        $request = $this->request();

        $response = $this->respond($listener, $request);
        $this->terminate($listener, $request, $response);

        self::assertSame([], $this->sent);
    }

    public function testSubRequestIsIgnored(): void
    {
        $listener = $this->listener();
        $request = $this->request();

        $response = $this->respond($listener, $request, type: HttpKernelInterface::SUB_REQUEST);
        $this->terminate($listener, $request, $response);

        self::assertSame([], $this->sent);
    }

    public function testDisabledIsIgnored(): void
    {
        $listener = $this->listener(enabled: false);
        $request = $this->request();

        $this->terminate($listener, $request, $this->respond($listener, $request));

        self::assertSame([], $this->sent);
    }

    public function testNoTargetMeansNoTracking(): void
    {
        $listener = $this->listener(withWebspace: false);
        $request = $this->request();

        $this->terminate($listener, $request, $this->respond($listener, $request));

        self::assertSame([], $this->sent);
    }

    public function testBehindCacheOnlyInternalHeadersAreSetForBotsAndBrowsers(): void
    {
        foreach ([self::BOT, 'Mozilla/5.0 Chrome/120'] as $userAgent) {
            $listener = $this->listener();
            $request = $this->request($userAgent);
            $request->attributes->set(AiBotCacheSubscriber::REQUEST_ATTRIBUTE, true);

            $response = $this->respond($listener, $request);
            $this->terminate($listener, $request, $response);

            self::assertSame('5', $response->headers->get(AiBotCacheSubscriber::SITE_ID_HEADER));
            self::assertSame('https://matomo.example.com', $response->headers->get(AiBotCacheSubscriber::TRACKING_URL_HEADER));
            self::assertSame([], $this->sent, 'the cache subscriber sends, not the kernel');
        }
    }

    public function testSendFailureIsOnlyLogged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(self::stringContains('HTTP 500'));

        $listener = $this->listener(logger: $logger, matomo: new MockResponse('err', ['http_code' => 500]));
        $request = $this->request();

        $this->terminate($listener, $request, $this->respond($listener, $request));
    }

    public function testResetDropsPendingPayload(): void
    {
        $listener = $this->listener();
        $request = $this->request();
        $response = $this->respond($listener, $request);

        $listener->reset();
        $this->terminate($listener, $request, $response);

        self::assertSame([], $this->sent);
    }
}
