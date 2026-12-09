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

namespace WSC\SuluMatomoBundle;

use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use WSC\SuluMatomoBundle\DependencyInjection\WSCSuluMatomoExtension;

/**
 * Sulu-Bundle, das Abrufe von KI-Chatbots serverseitig erkennt und per
 * Matomo HTTP Tracking API (recMode=1) meldet.
 */
final class WSCSuluMatomoBundle extends Bundle
{
    /**
     * Symfony leitet den Alias sonst aus dem Klassennamen ab; "wsc_sulu_matomo" ist lesbarer.
     */
    public function getContainerExtension(): ExtensionInterface
    {
        $extension = $this->extension;
        if (!$extension instanceof ExtensionInterface) {
            $extension = $this->extension = new WSCSuluMatomoExtension();
        }

        return $extension;
    }
}
