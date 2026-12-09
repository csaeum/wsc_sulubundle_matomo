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

$header = <<<'HEADER'
This file is part of WSC Sulu Matomo Bundle.

(c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu

This source file is subject to the GNU Affero General Public License v3
that is bundled with this source code in the file LICENSE.
HEADER;

$finder = PhpCsFixer\Finder::create()
    ->in([__DIR__ . '/src', __DIR__ . '/tests']);

return (new PhpCsFixer\Config())
    // declare_strict_types is a risky rule
    ->setRiskyAllowed(true)
    ->setRules([
        '@PSR12' => true,
        'declare_strict_types' => true,
        'ordered_imports' => true,
        'no_unused_imports' => true,
        'trailing_comma_in_multiline' => true,
        'single_quote' => true,
        'array_syntax' => ['syntax' => 'short'],
        // Enforces the AGPL v3 license header in every PHP file
        'header_comment' => [
            'header' => $header,
            'location' => 'after_declare_strict',
            'comment_type' => 'comment',
        ],
    ])
    ->setFinder($finder);
