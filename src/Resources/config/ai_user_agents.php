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

// Matches the AI chatbots Matomo stores for recMode=1
// (plugins/BotTracking/BotDetector.php, Matomo 5.x-dev, checked 2026-12-09).
// Add project specific agents via WSC_MATOMO_AI_ADDITIONAL_USER_AGENTS instead of editing this list.
return [
    'chatgpt-user',
    'claude-user',
    'gemini-deep-research',
    'google-gemininotebook',
    'google-notebooklm',
    'mistralai-user',
    'perplexity-user',
];
