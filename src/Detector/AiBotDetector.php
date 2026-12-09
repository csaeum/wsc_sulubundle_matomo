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

namespace WSC\SuluMatomoBundle\Detector;

/**
 * Erkennt AI-Chatbots anhand des User-Agents.
 *
 * Die Standardliste (Resources/config/ai_user_agents.php) entspricht den Chatbots, die Matomo bei
 * recMode=1 speichert. Anders als ein einfaches str_contains() prüft der Detector auf Wortgrenzen,
 * damit kurze zusätzliche Kennungen nicht in fremden Tokens anschlagen (z. B. "code" in "VSCode").
 */
final class AiBotDetector
{
    private readonly ?string $pattern;

    /**
     * @param list<string>      $additionalUserAgents
     * @param list<string>      $ignoredUserAgents
     * @param list<string>|null $userAgents           null = Standardliste laden
     */
    public function __construct(
        array $additionalUserAgents = [],
        array $ignoredUserAgents = [],
        ?array $userAgents = null,
    ) {
        $userAgents ??= self::loadDefaultUserAgents();

        $normalize = static fn (string $ua): string => strtolower(trim($ua));

        $needles = array_diff(
            array_map($normalize, [...$userAgents, ...$additionalUserAgents]),
            array_map($normalize, $ignoredUserAgents),
            [''],
        );

        // Longer identifiers first, so "claude-user" wins over "claude"
        $needles = array_values(array_unique($needles));
        usort($needles, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));

        $this->pattern = [] === $needles
            ? null
            : '/(?<![a-z0-9])(?:' . implode('|', array_map(static fn (string $n): string => preg_quote($n, '/'), $needles)) . ')(?![a-z0-9])/i';
    }

    public function isAiBot(string $userAgent): bool
    {
        return null !== $this->match($userAgent);
    }

    /**
     * Liefert die erkannte Kennung (z. B. "chatgpt-user") oder null.
     */
    public function match(string $userAgent): ?string
    {
        if (null === $this->pattern || '' === trim($userAgent)) {
            return null;
        }

        return 1 === preg_match($this->pattern, $userAgent, $matches) ? strtolower($matches[0]) : null;
    }

    /**
     * @return list<string>
     */
    private static function loadDefaultUserAgents(): array
    {
        $list = require \dirname(__DIR__) . '/Resources/config/ai_user_agents.php';

        return \is_array($list) ? array_values(array_filter($list, '\is_string')) : [];
    }
}
