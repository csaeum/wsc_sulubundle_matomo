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

namespace WSC\SuluMatomoBundle\Tests\Detector;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\SuluMatomoBundle\Detector\AiBotDetector;

final class AiBotDetectorTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function aiUserAgents(): iterable
    {
        yield 'ChatGPT' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot', 'chatgpt-user'];
        yield 'Claude' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Claude-User/1.0; +Claude-User@anthropic.com)', 'claude-user'];
        yield 'Perplexity' => ['Mozilla/5.0 (compatible; Perplexity-User/1.0; +https://perplexity.ai/perplexity-user)', 'perplexity-user'];
        yield 'Mistral' => ['Mozilla/5.0 (compatible; MistralAI-User/1.0; +https://docs.mistral.ai/robots)', 'mistralai-user'];
        yield 'Gemini Deep Research' => ['Gemini-Deep-Research', 'gemini-deep-research'];
        yield 'NotebookLM' => ['Google-NotebookLM', 'google-notebooklm'];
        yield 'GeminiNotebook' => ['Google-GeminiNotebook/1.0', 'google-gemininotebook'];
        yield 'lower case' => ['chatgpt-user/1.0', 'chatgpt-user'];
        yield 'upper case' => ['CLAUDE-USER/1.0', 'claude-user'];
    }

    #[DataProvider('aiUserAgents')]
    public function testDetectsAllListedChatbots(string $userAgent, string $expected): void
    {
        $detector = new AiBotDetector();

        self::assertTrue($detector->isAiBot($userAgent));
        self::assertSame($expected, $detector->match($userAgent));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherUserAgents(): iterable
    {
        yield 'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'];
        yield 'GPTBot (training crawler, not a chat visit)' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.1; +https://openai.com/gptbot)'];
        yield 'Chrome' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'];
        yield 'curl' => ['curl/8.5.0'];
        yield 'empty' => [''];
        yield 'blank' => ['   '];
    }

    #[DataProvider('otherUserAgents')]
    public function testIgnoresOtherUserAgents(string $userAgent): void
    {
        $detector = new AiBotDetector();

        self::assertFalse($detector->isAiBot($userAgent));
        self::assertNull($detector->match($userAgent));
    }

    public function testAdditionalUserAgentsAreDetected(): void
    {
        $detector = new AiBotDetector(additionalUserAgents: ['MyAgent', ' OtherAgent ']);

        self::assertSame('myagent', $detector->match('Mozilla/5.0 (compatible; MyAgent/2.0)'));
        self::assertTrue($detector->isAiBot('OtherAgent'));
        self::assertTrue($detector->isAiBot('ChatGPT-User/1.0'));
    }

    public function testIgnoredUserAgentsAreRemovedCaseInsensitively(): void
    {
        $detector = new AiBotDetector(ignoredUserAgents: ['MistralAI-User']);

        self::assertFalse($detector->isAiBot('MistralAI-User/1.0'));
        self::assertTrue($detector->isAiBot('Claude-User/1.0'));
    }

    public function testShortIdentifiersRespectWordBoundaries(): void
    {
        $detector = new AiBotDetector(additionalUserAgents: ['code']);

        self::assertFalse($detector->isAiBot('Mozilla/5.0 VSCode/1.90'));
        self::assertFalse($detector->isAiBot('Mozilla/5.0 Xcode/15'));
        self::assertTrue($detector->isAiBot('Mozilla/5.0 (compatible; code/1.0)'));
    }

    public function testLongerIdentifierWinsOverShorterOne(): void
    {
        $detector = new AiBotDetector(additionalUserAgents: ['claude']);

        self::assertSame('claude-user', $detector->match('Claude-User/1.0'));
    }

    public function testEmptyListNeverMatches(): void
    {
        $detector = new AiBotDetector(userAgents: []);

        self::assertFalse($detector->isAiBot('ChatGPT-User/1.0'));
    }

    public function testRegexMetaCharactersInIdentifiersAreEscaped(): void
    {
        $detector = new AiBotDetector(additionalUserAgents: ['bot(1)', 'a.b']);

        self::assertTrue($detector->isAiBot('x bot(1) y'));
        self::assertTrue($detector->isAiBot('a.b'));
        self::assertFalse($detector->isAiBot('axb'));
    }
}
