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
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use WSC\SuluMatomoBundle\Config\TrackingConfig;
use WSC\SuluMatomoBundle\Tracking\AiBotTracker;
use WSC\SuluMatomoBundle\Tracking\TrackingTarget;

final class AiBotTrackerTest extends TestCase
{
    private const CHATGPT = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot';

    private function tracker(?TrackingConfig $config = null, ?MockHttpClient $client = null): AiBotTracker
    {
        return new AiBotTracker($config ?? new TrackingConfig(enabled: true), $client);
    }

    private function request(string $uri = 'https://www.example.com/page', string $userAgent = self::CHATGPT, string $method = 'GET'): Request
    {
        $request = Request::create($uri, $method);
        $request->headers->set('User-Agent', $userAgent);

        return $request;
    }

    public function testTracksAiChatbotGetRequest(): void
    {
        self::assertTrue($this->tracker()->shouldTrack($this->request()));
    }

    /**
     * @return iterable<string, array{Request}>
     */
    public static function nonTrackableRequests(): iterable
    {
        $ua = static function (string $userAgent, string $uri = 'https://www.example.com/page', string $method = 'GET'): Request {
            $request = Request::create($uri, $method);
            $request->headers->set('User-Agent', $userAgent);

            return $request;
        };

        yield 'browser' => [$ua('Mozilla/5.0 (X11; Linux x86_64) Chrome/120.0 Safari/537.36')];
        yield 'googlebot' => [$ua('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')];
        yield 'no user agent' => [Request::create('https://www.example.com/')];
        yield 'POST' => [$ua(self::CHATGPT, 'https://www.example.com/page', 'POST')];
        yield 'HEAD' => [$ua(self::CHATGPT, 'https://www.example.com/page', 'HEAD')];
        yield 'admin path' => [$ua(self::CHATGPT, 'https://www.example.com/admin/')];
        yield 'admin api' => [$ua(self::CHATGPT, 'https://www.example.com/admin/api/pages')];
        yield 'profiler' => [$ua(self::CHATGPT, 'https://www.example.com/_profiler/abc')];
        yield 'fragment' => [$ua(self::CHATGPT, 'https://www.example.com/_fragment')];
    }

    #[DataProvider('nonTrackableRequests')]
    public function testDoesNotTrack(Request $request): void
    {
        self::assertFalse($this->tracker()->shouldTrack($request));
    }

    public function testDoesNotTrackXhrRequests(): void
    {
        $request = $this->request();
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');

        self::assertFalse($this->tracker()->shouldTrack($request));
    }

    public function testDoesNotTrackJsonRequests(): void
    {
        $request = $this->request();
        $request->headers->set('Accept', 'application/json');

        self::assertFalse($this->tracker()->shouldTrack($request));
    }

    public function testDoesNotTrackWhenDisabled(): void
    {
        self::assertFalse($this->tracker(new TrackingConfig(enabled: false))->shouldTrack($this->request()));
    }

    public function testHonoursCustomExcludedPaths(): void
    {
        $config = new TrackingConfig(enabled: true, excludedPaths: ['^/private']);

        self::assertFalse($this->tracker($config)->shouldTrack($this->request('https://www.example.com/private/x')));
        self::assertTrue($this->tracker($config)->shouldTrack($this->request('https://www.example.com/admin/x')));
    }

    public function testHonoursAdditionalAndIgnoredUserAgents(): void
    {
        $config = new TrackingConfig(enabled: true, additionalUserAgents: ['MyAgent'], ignoredUserAgents: ['ChatGPT-User']);
        $tracker = $this->tracker($config);

        self::assertTrue($tracker->shouldTrack($this->request(userAgent: 'MyAgent/1.0')));
        self::assertFalse($tracker->shouldTrack($this->request()));
    }

    public function testPayloadContainsRequiredAndOptionalFields(): void
    {
        $request = $this->request('https://www.example.com/de/seite?x=1');
        $request->server->set('REQUEST_TIME_FLOAT', microtime(true) - 0.25);
        $response = new Response('hello world', 404);

        $payload = $this->tracker(new TrackingConfig(enabled: true, source: 'website'))
            ->createPayload($request, $response, new TrackingTarget(7, 'https://matomo.example.com'));

        self::assertSame(7, $payload['idsite']);
        self::assertSame(1, $payload['rec']);
        self::assertSame(1, $payload['recMode']);
        self::assertSame('https://www.example.com/de/seite?x=1', $payload['url']);
        self::assertSame(404, $payload['http_status']);
        self::assertSame(11, $payload['bw_bytes']);
        self::assertSame(self::CHATGPT, $payload['ua']);
        self::assertSame('website', $payload['source']);
        self::assertGreaterThanOrEqual(240, $payload['pf_srv']);
        self::assertLessThan(5000, $payload['pf_srv']);
    }

    public function testPayloadSizeUsesContentLengthHeaderWhenPresent(): void
    {
        $response = new Response('abc');
        $response->headers->set('Content-Length', '12345');

        $payload = $this->tracker()->createPayload($this->request(), $response, new TrackingTarget(1, 'https://m.example.com'));

        self::assertSame(12345, $payload['bw_bytes']);
    }

    public function testPayloadSizeOfStreamedResponseIsZero(): void
    {
        $payload = $this->tracker()->createPayload(
            $this->request(),
            new StreamedResponse(static function (): void {
                echo 'x';
            }),
            new TrackingTarget(1, 'https://m.example.com'),
        );

        self::assertSame(0, $payload['bw_bytes']);
    }

    public function testPayloadSizeOfBinaryFileResponse(): void
    {
        $payload = $this->tracker()->createPayload(
            $this->request(),
            new BinaryFileResponse(__FILE__),
            new TrackingTarget(1, 'https://m.example.com'),
        );

        self::assertSame(filesize(__FILE__), $payload['bw_bytes']);
    }

    public function testSendPostsFormEncodedPayloadToMatomoPhp(): void
    {
        $captured = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$captured): MockResponse {
            $captured = ['method' => $method, 'url' => $url, 'body' => $options['body']];

            return new MockResponse('', ['http_code' => 204]);
        });

        $target = new TrackingTarget(3, 'https://matomo.example.com/');
        $payload = ['idsite' => 3, 'rec' => 1, 'recMode' => 1, 'url' => 'https://www.example.com/', 'ua' => self::CHATGPT];

        self::assertNull($this->tracker(client: $client)->send($target, $payload));
        self::assertSame('POST', $captured['method']);
        self::assertSame('https://matomo.example.com/matomo.php', $captured['url']);
        parse_str((string) $captured['body'], $sent);
        self::assertSame('3', $sent['idsite']);
        self::assertSame('1', $sent['recMode']);
        self::assertSame(self::CHATGPT, $sent['ua']);
    }

    public function testSendReturnsErrorOnHttpFailureWithoutThrowing(): void
    {
        $client = new MockHttpClient(new MockResponse('boom', ['http_code' => 500]));

        $error = $this->tracker(client: $client)->send(new TrackingTarget(1, 'https://m.example.com'), ['url' => 'https://www.example.com/', 'ua' => 'x']);

        self::assertNotNull($error);
        self::assertStringContainsString('HTTP 500', $error);
        self::assertStringContainsString('boom', $error);
    }

    public function testSendReturnsErrorOnTransportFailureWithoutThrowing(): void
    {
        $client = new MockHttpClient(static fn (): MockResponse => new MockResponse('', ['error' => 'connection refused']));

        $error = $this->tracker(client: $client)->send(new TrackingTarget(1, 'https://m.example.com'), ['url' => 'https://www.example.com/', 'ua' => 'x']);

        self::assertNotNull($error);
        self::assertStringContainsString('not reachable', $error);
    }

    public function testSendDoesNothingWhenDisabled(): void
    {
        $calls = 0;
        $client = new MockHttpClient(static function () use (&$calls): MockResponse {
            ++$calls;

            return new MockResponse();
        });

        self::assertNull($this->tracker(new TrackingConfig(enabled: false), $client)->send(new TrackingTarget(1, 'https://m.example.com'), []));
        self::assertSame(0, $calls);
    }

    public function testSendUsesConfiguredTimeout(): void
    {
        $options = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $opts) use (&$options): MockResponse {
            $options = $opts;

            return new MockResponse();
        });

        $this->tracker(new TrackingConfig(enabled: true, timeout: 0.7), $client)->send(new TrackingTarget(1, 'https://m.example.com'), ['url' => 'u', 'ua' => 'x']);

        self::assertSame(0.7, $options['timeout']);
        self::assertSame(0.7, $options['max_duration']);
    }
}
