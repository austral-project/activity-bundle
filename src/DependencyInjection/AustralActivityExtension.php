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

use Austral\ActivityBundle\Entity\Interfaces\ActivityInterface;
use Austral\AdminBundle\DependencyInjection\AdminModulesPrepender;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * Austral Activity Extension.
 *
 * The bridges are loaded for the bundles enabled in the application: admin-bundle (module of the activity log, actions
 * of the admin), trash-bundle (restore, purge) and SecurityBundle (login, logout). With "austral_activity.enabled:
 * false", no listener is defined; the module, the recorder (which then does nothing) and the purge stay.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralActivityExtension extends Extension implements PrependExtensionInterface
{
  /**
   * The bridges that record: name of the bundle => file of config/bridge.
   */
  private const array RECORDING_BRIDGES = [
    'AustralAdminBundle' => 'bridge/admin_recording.yaml',
    'AustralTrashBundle' => 'bridge/trash.yaml',
    'SecurityBundle' => 'bridge/security.yaml',
  ];

  /**
   * {@inheritDoc}
   */
  public function prepend(ContainerBuilder $container): void
  {
    // The interface of the entity and the module of the admin are added before the configuration of the application
    if (class_exists(AdminModulesPrepender::class))
    {
      AdminModulesPrepender::prepend($container, __DIR__.'/../Bridge/Admin/austral_admin.yaml');
    }
    if ($container->hasExtension('doctrine'))
    {
      $config = $this->processConfiguration(new Configuration(), $container->getExtensionConfig($this->getAlias()));
      $container->prependExtensionConfig('doctrine', [
        'orm' => [
          'resolve_target_entities' => [
            ActivityInterface::class => $config['entities']['activity'],
          ],
        ],
      ]);
    }
  }

  /**
   * load
   *
   * @param array<array-key, mixed> $configs
   * @param ContainerBuilder        $container
   *
   * @return void
   */
  public function load(array $configs, ContainerBuilder $container): void
  {
    $config = $this->processConfiguration(new Configuration(), $configs);
    $container->setParameter('austral.entity.activity.class', $config['entities']['activity']);
    $container->setParameter('austral_activity.enabled', $config['enabled']);
    $container->setParameter('austral_activity.actions', $config['actions']);
    $container->setParameter('austral_activity.changes.enabled', $config['changes']['enabled']);
    $container->setParameter('austral_activity.changes.ignored_fields', $config['changes']['ignored_fields']);
    $container->setParameter('austral_activity.changes.max_length', $config['changes']['max_length']);
    $container->setParameter('austral_activity.modules.exclude', $config['modules']['exclude']);
    $container->setParameter('austral_activity.purge.after_days', $config['purge']['after_days']);

    $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config'));
    $loader->load('services.yaml');
    if ($this->isBundleEnabled($container, 'AustralAdminBundle'))
    {
      $loader->load('bridge/admin.yaml');
    }
    if (!$config['enabled'])
    {
      return;
    }
    $loader->load('recording.yaml');
    foreach (self::RECORDING_BRIDGES as $bundle => $file)
    {
      if ($this->isBundleEnabled($container, $bundle))
      {
        $loader->load($file);
      }
    }
  }

  /**
   * isBundleEnabled
   *
   * @param ContainerBuilder $container
   * @param string           $name      name of the bundle in kernel.bundles
   *
   * @return bool
   */
  private function isBundleEnabled(ContainerBuilder $container, string $name): bool
  {
    $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

    return \is_array($bundles) && isset($bundles[$name]);
  }

  /**
   * {@inheritDoc}
   */
  public function getNamespace(): string
  {
    return 'https://austral.dev/schema/dic/austral_activity';
  }
}
