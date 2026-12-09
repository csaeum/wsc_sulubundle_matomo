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

use Sulu\Component\HttpKernel\SuluKernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use WSC\SuluMatomoBundle\Tests\Integration\TestKernel;

// Front controller of the integration test: a copy of the Sulu project's public/index.php that boots
// TestKernel instead of App\Kernel. Usage: see tests/Integration/run.sh

$projectDir = $_SERVER['WSC_TEST_PROJECT_DIR'] ?? '/var/www/html';
$bundleDir = \dirname(__DIR__, 3);

$loader = require $projectDir . '/vendor/autoload.php';
$loader->addPsr4('WSC\\SuluMatomoBundle\\Tests\\Integration\\', $bundleDir . '/tests/Integration/');
$loader->addPsr4('WSC\\SuluMatomoBundle\\', $bundleDir . '/src/');

(new Dotenv())->bootEnv($projectDir . '/.env');

$suluContext = SuluKernel::CONTEXT_WEBSITE;
if (1 === preg_match('/^\/admin(\/|$)/', (string) $_SERVER['REQUEST_URI'])) {
    $suluContext = SuluKernel::CONTEXT_ADMIN;
}

$kernel = new TestKernel((string) $_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG'], $suluContext);

if ('dev' !== $_SERVER['APP_ENV'] && SuluKernel::CONTEXT_WEBSITE === $suluContext) {
    $kernel = $kernel->getHttpCache();
}

Request::enableHttpMethodParameterOverride();
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
