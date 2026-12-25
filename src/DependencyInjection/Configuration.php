<?php

/*
 * This file is part of the Austral Activity Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\ActivityBundle\DependencyInjection;

use Austral\ActivityBundle\Enum\ActivityAction;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * Austral Activity Configuration.
 *
 * austral_activity:
 *   enabled: true          # false: nothing is recorded, the entries already there can still be read
 *   actions: [ ... ]       # all by default (Enum\ActivityAction)
 *   changes: { enabled: true, ignored_fields: [], max_length: 500 }
 *   modules: { exclude: [] }
 *   purge: { after_days: 365 }
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class Configuration implements ConfigurationInterface
{
  /**
   * {@inheritDoc}
   */
  public function getConfigTreeBuilder(): TreeBuilder
  {
    $treeBuilder = new TreeBuilder('austral_activity');
    $treeBuilder->getRootNode()
      ->addDefaultsIfNotSet()
      ->children()
        ->booleanNode('enabled')->defaultTrue()->info('false: nothing is recorded, the entries already there can still be read')->end()
        ->arrayNode('actions')
          ->info('Actions recorded')
          ->enumPrototype()->values(ActivityAction::values())->end()
          ->defaultValue(ActivityAction::values())
          ->requiresAtLeastOneElement()
          ->validate()
            ->always(static fn (array $actions): array => array_values(array_unique($actions)))
          ->end()
        ->end()
        ->arrayNode('changes')
          ->addDefaultsIfNotSet()
          ->children()
            ->booleanNode('enabled')->defaultTrue()->info('The values before and after are recorded')->end()
            ->arrayNode('ignored_fields')
              ->info('Words of the names of the fields whose values are never recorded, added to those of SensitiveFields (password, token, secret, code, key...)')
              ->scalarPrototype()->cannotBeEmpty()->end()
            ->end()
            ->integerNode('max_length')->min(50)->max(10000)->defaultValue(500)->info('Characters kept of a value')->end()
          ->end()
        ->end()
        ->arrayNode('modules')
          ->addDefaultsIfNotSet()
          ->children()
            ->arrayNode('exclude')
              ->info('Paths of the modules of the admin not recorded, with their children, e.g. [log]')
              ->scalarPrototype()->cannotBeEmpty()->end()
            ->end()
          ->end()
        ->end()
        ->arrayNode('purge')
          ->addDefaultsIfNotSet()
          ->children()
            ->integerNode('after_days')->min(0)->defaultValue(365)->info('Days since the action; 0: no purge')->end()
          ->end()
        ->end()
        ->arrayNode('entities')
          ->addDefaultsIfNotSet()
          ->children()
            ->scalarNode('activity')->cannotBeEmpty()->defaultValue('App\Entity\Austral\ActivityBundle\Activity')->end()
          ->end()
        ->end()
      ->end();

    return $treeBuilder;
  }
}
