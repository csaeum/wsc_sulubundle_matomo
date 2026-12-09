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

// Mock Matomo endpoint for the integration test (router script of `php -S`).
// Appends one JSON line per request to $MOCK_MATOMO_LOG. MOCK_MATOMO_DELAY (seconds) simulates a slow Matomo.

$delay = (int) (getenv('MOCK_MATOMO_DELAY') ?: 0);
if ($delay > 0) {
    sleep($delay);
}

$line = json_encode([
    'method' => $_SERVER['REQUEST_METHOD'] ?? '',
    'path' => parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), \PHP_URL_PATH),
    'body' => $_POST,
], \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);

file_put_contents((string) getenv('MOCK_MATOMO_LOG'), $line . "\n", \FILE_APPEND | \LOCK_EX);

http_response_code(204);
