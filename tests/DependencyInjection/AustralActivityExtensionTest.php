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

namespace Austral\ActivityBundle\Tests\DependencyInjection;

use Austral\ActivityBundle\Bridge\Admin\ActivityAdmin;
use Austral\ActivityBundle\Bridge\Admin\Listener\ActivityListener;
use Austral\ActivityBundle\Bridge\Admin\Listener\ConfigurationCheckListener;
use Austral\ActivityBundle\Bridge\Security\Listener\LoginListener;
use Austral\ActivityBundle\Bridge\Trash\Listener\TrashActivityListener;
use Austral\ActivityBundle\Change\ChangeTracker;
use Austral\ActivityBundle\Command\PurgeCommand;
use Austral\ActivityBundle\DependencyInjection\AustralActivityExtension;
use Austral\ActivityBundle\Entity\Interfaces\ActivityInterface;
use Austral\ActivityBundle\EventSubscriber\RequestSubscriber;
use Austral\ActivityBundle\Record\ActivityRecorder;
use Austral\ActivityBundle\Tests\Fixtures\Entity\Activity;
use Austral\ActivityBundle\Tests\Fixtures\ExtensionStub;
use Austral\AdminBundle\AustralAdminBundle;
use Austral\TrashBundle\AustralTrashBundle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The services with and without the optional bundles, and what the bundle adds to Doctrine and to the admin.
 */
final class AustralActivityExtensionTest extends TestCase
{
  private const array BUNDLES = [
    'AustralAdminBundle' => AustralAdminBundle::class,
    'AustralTrashBundle' => AustralTrashBundle::class,
    'SecurityBundle' => SecurityBundle::class,
  ];

  /**
   * The services that record, by bundle.
   */
  private const array RECORDING = [
    'AustralAdminBundle' => ActivityListener::class,
    'AustralTrashBundle' => TrashActivityListener::class,
    'SecurityBundle' => LoginListener::class,
  ];

  public function testTheServicesAreExplicit(): void
  {
    $container = $this->load([], self::BUNDLES);

    foreach ($container->getDefinitions() as $id => $definition)
    {
      if (str_starts_with($id, 'Austral\\'))
      {
        self::assertFalse($definition->isAutowired(), "{$id} is autowired.");
        self::assertFalse($definition->isAutoconfigured(), "{$id} is autoconfigured.");
        self::assertFalse($definition->isPublic(), "{$id} is public: only the austral.* aliases are.");
      }
    }
    foreach (['austral.activity.recorder', 'austral.activity.purger', 'austral.entity_manager.activity'] as $alias)
    {
      self::assertTrue($container->getAlias($alias)->isPublic(), $alias);
    }
    self::assertSame([['command' => 'austral:activity:purge']], $container->getDefinition(PurgeCommand::class)->getTag('console.command'));
    foreach ([ActivityRecorder::class, ChangeTracker::class, ActivityListener::class] as $id)
    {
      self::assertSame([['method' => 'reset']], $container->getDefinition($id)->getTag('kernel.reset'), "{$id} has a state.");
    }
  }

  /**
   * @return iterable<string, array{list<string>}>
   */
  public static function bundles(): iterable
  {
    yield 'none' => [[]];
    foreach (array_keys(self::BUNDLES) as $bundle)
    {
      yield $bundle => [[$bundle]];
    }
  }

  /**
   * @param list<string> $names
   */
  #[DataProvider('bundles')]
  public function testEachBridgeNeedsItsBundle(array $names): void
  {
    $container = $this->load([], array_intersect_key(self::BUNDLES, array_flip($names)));

    self::assertTrue($container->hasDefinition(RequestSubscriber::class));
    self::assertSame(\in_array('AustralAdminBundle', $names, true), $container->hasDefinition(ActivityAdmin::class));
    foreach (self::RECORDING as $bundle => $service)
    {
      self::assertSame(\in_array($bundle, $names, true), $container->hasDefinition($service), $service);
    }
  }

  /**
   * Nothing is recorded, the entries already there can be read and purged.
   */
  public function testTheLogDisabled(): void
  {
    $container = $this->load(['enabled' => false], self::BUNDLES);

    foreach ([RequestSubscriber::class, ChangeTracker::class, ...array_values(self::RECORDING)] as $service)
    {
      self::assertFalse($container->hasDefinition($service), $service);
    }
    foreach ([ActivityAdmin::class, ConfigurationCheckListener::class, PurgeCommand::class, ActivityRecorder::class] as $service)
    {
      self::assertTrue($container->hasDefinition($service), $service);
    }
  }

  public function testTheParameters(): void
  {
    $container = $this->load(['actions' => ['delete'], 'changes' => ['ignored_fields' => ['birthDate'], 'max_length' => 80], 'modules' => ['exclude' => ['log']], 'purge' => ['after_days' => 7]]);

    self::assertSame(Activity::class, $container->getParameter('austral.entity.activity.class'));
    self::assertSame(['delete'], $container->getParameter('austral_activity.actions'));
    self::assertSame(['birthDate'], $container->getParameter('austral_activity.changes.ignored_fields'));
    self::assertSame(80, $container->getParameter('austral_activity.changes.max_length'));
    self::assertSame(['log'], $container->getParameter('austral_activity.modules.exclude'));
    self::assertSame(7, $container->getParameter('austral_activity.purge.after_days'));
  }

  public function testTheConfigurationOfTheOtherBundles(): void
  {
    $container = new ContainerBuilder();
    $container->registerExtension(new ExtensionStub('doctrine'));
    $container->registerExtension(new ExtensionStub('austral_admin'));
    $container->prependExtensionConfig('austral_activity', ['entities' => ['activity' => Activity::class]]);
    new AustralActivityExtension()->prepend($container);

    self::assertSame([['orm' => ['resolve_target_entities' => [ActivityInterface::class => Activity::class]]]], $container->getExtensionConfig('doctrine'));
    $module = $container->getExtensionConfig('austral_admin')[0]['modules']['log']['children']['activity'];
    self::assertSame(ActivityAdmin::class, $module['class']);
    self::assertSame([], array_diff(['create', 'edit', 'duplicate', 'toggle', 'sort'], $module['disabledActions']), 'The entries are not changed.');
    self::assertSame([], array_intersect(['delete', 'truncate'], $module['disabledActions']));
  }

  public function testWithoutDoctrineNorAdmin(): void
  {
    $container = new ContainerBuilder();
    new AustralActivityExtension()->prepend($container);

    self::assertSame([], $container->getExtensionConfig('doctrine'));
    self::assertSame([], $container->getExtensionConfig('austral_admin'));
  }

  /**
   * @param array<string, mixed>        $config
   * @param array<string, class-string> $bundles
   */
  private function load(array $config = [], array $bundles = []): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $container->setParameter('kernel.bundles', $bundles);
    new AustralActivityExtension()->load([$config + ['entities' => ['activity' => Activity::class]]], $container);

    return $container;
  }
}
