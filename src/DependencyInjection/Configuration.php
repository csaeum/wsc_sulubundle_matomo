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

namespace WSC\SuluMatomoBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * Ziel-Konfiguration: Matomo-URL und Site-ID je Webspace oder Host.
 *
 * Das Verhalten (aktiv, Timeout, User-Agents, Ausschlüsse) steht bewusst nicht hier,
 * sondern in Env-Variablen, weil der HTTP-Cache vor dem Container läuft.
 */
final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder(WSCSuluMatomoExtension::ALIAS);
        $root = $treeBuilder->getRootNode();

        $root
            ->children()
                ->scalarNode('tracking_url')
                    ->info('Standard-URL der Matomo-Installation, z. B. https://matomo.example.com')
                    ->defaultNull()
                    ->validate()
                        ->ifTrue(static fn (mixed $v): bool => null !== $v && !self::isHttpUrl($v))
                        ->thenInvalid('"tracking_url" must be a valid http(s) URL, got %s.')
                    ->end()
                ->end()
                ->integerNode('default_site_id')
                    ->info('Site-ID, wenn weder Webspace noch Host passen')
                    ->defaultNull()
                    ->min(1)
                ->end()
                ->append($this->targetMap('webspaces', 'Site-ID je Webspace-Key'))
                ->append($this->targetMap('hosts', 'Site-ID je Host-Name'))
            ->end();

        return $treeBuilder;
    }

    private function targetMap(string $name, string $info): ArrayNodeDefinition
    {
        $node = new ArrayNodeDefinition($name);
        $node
            ->info($info)
            // Webspace-Keys und Hosts enthalten "-" bzw. ".", Symfony würde "-" sonst zu "_" umschreiben.
            ->normalizeKeys(false)
            ->useAttributeAsKey('key')
            ->arrayPrototype()
                ->children()
                    ->integerNode('site_id')->isRequired()->min(1)->end()
                    ->scalarNode('tracking_url')
                        ->defaultNull()
                        ->validate()
                            ->ifTrue(static fn (mixed $v): bool => null !== $v && !self::isHttpUrl($v))
                            ->thenInvalid('"tracking_url" must be a valid http(s) URL, got %s.')
                        ->end()
                    ->end()
                ->end()
            ->end();

        return $node;
    }

    private static function isHttpUrl(mixed $value): bool
    {
        return \is_string($value)
            && false !== filter_var($value, \FILTER_VALIDATE_URL)
            && \in_array(strtolower((string) parse_url($value, \PHP_URL_SCHEME)), ['http', 'https'], true);
    }
}
