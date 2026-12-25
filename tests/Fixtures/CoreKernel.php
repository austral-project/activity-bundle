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

namespace Austral\ActivityBundle\Tests\Fixtures;

use Austral\ActivityBundle\AustralActivityBundle;
use Austral\ActivityBundle\Tests\Fixtures\Entity\Activity;
use Austral\EntityBundle\AustralEntityBundle;
use Austral\ToolsBundle\AustralToolsBundle;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\HttpKernel\Kernel;

/**
 * Application with the activity log alone: no admin, no security, no trash. SQLite in memory.
 */
final class CoreKernel extends Kernel
{
  use TemporaryKernelTrait;

  /**
   * @param array<string, mixed> $activity configuration austral_activity
   */
  public function __construct(private readonly array $activity = [])
  {
    parent::__construct('test', false);
  }

  /**
   * @return array<array-key, mixed>
   */
  protected function variant(): array
  {
    return [$this->activity];
  }

  public function registerBundles(): iterable
  {
    yield new FrameworkBundle();
    yield new DoctrineBundle();
    yield new AustralToolsBundle();
    yield new AustralEntityBundle();
    yield new AustralActivityBundle();
  }

  public function registerContainerConfiguration(LoaderInterface $loader): void
  {
    $loader->load(function (ContainerBuilder $container): void {
      $container->loadFromExtension('framework', [
        'secret' => 'test',
        'test' => true,
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'validation' => ['email_validation_mode' => 'html5'],
        'translator' => ['fallbacks' => ['en']],
      ]);
      $container->loadFromExtension('doctrine', [
        'dbal' => ['driver' => 'pdo_sqlite', 'memory' => true],
        'orm' => ['mappings' => [
          'Activity' => ['type' => 'attribute', 'dir' => __DIR__.'/Entity', 'prefix' => 'Austral\ActivityBundle\Tests\Fixtures\Entity', 'is_bundle' => false],
          'Content' => ['type' => 'attribute', 'dir' => __DIR__.'/Content', 'prefix' => 'Austral\ActivityBundle\Tests\Fixtures\Content', 'is_bundle' => false],
        ]],
      ]);
      $container->loadFromExtension('austral_activity', ['entities' => ['activity' => Activity::class]] + $this->activity);
      $container->register('clock', FrozenClock::class)->setArguments(['2026-12-01 10:00:00'])->setPublic(true);
      // The errors of the log are read by the tests
      $container->register('logger', BufferingLogger::class)->setPublic(true);
    });
  }
}
