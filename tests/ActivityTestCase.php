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

namespace Austral\ActivityBundle\Tests;

use Austral\ActivityBundle\Record\ActivityRecorder;
use Austral\ActivityBundle\Tests\Fixtures\CoreKernel;
use Austral\ActivityBundle\Tests\Fixtures\ExceptionHandlersTrait;
use Austral\ActivityBundle\Tests\Fixtures\FrozenClock;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The activity log in an application without admin, on an empty database in memory.
 */
abstract class ActivityTestCase extends TestCase
{
  use ExceptionHandlersTrait;

  protected KernelInterface $kernel;
  protected EntityManagerInterface $doctrine;
  protected ActivityRecorder $recorder;

  protected function setUp(): void
  {
    $this->start(new CoreKernel());
  }

  protected function tearDown(): void
  {
    // The messages left are written on the output by the logger
    $this->logs();
    $this->kernel->shutdown();
    self::restoreExceptionHandlers();
  }

  protected function start(KernelInterface $kernel): void
  {
    $kernel->boot();
    $this->kernel = $kernel;
    $doctrine = $kernel->getContainer()->get('doctrine.orm.entity_manager');
    self::assertInstanceOf(EntityManagerInterface::class, $doctrine);
    $recorder = $kernel->getContainer()->get('austral.activity.recorder');
    self::assertInstanceOf(ActivityRecorder::class, $recorder);
    $this->doctrine = $doctrine;
    $this->recorder = $recorder;
    new SchemaTool($doctrine)->createSchema($doctrine->getMetadataFactory()->getAllMetadata());
  }

  /**
   * The container of the tests: the private services too.
   */
  protected function services(): ContainerInterface
  {
    $container = $this->kernel->getContainer()->get('test.service_container');
    self::assertInstanceOf(ContainerInterface::class, $container);

    return $container;
  }

  protected function save(object ...$objects): void
  {
    foreach ($objects as $object)
    {
      $this->doctrine->persist($object);
    }
    $this->doctrine->flush();
  }

  /**
   * The entries of the log, from the first to the last.
   *
   * @return list<array<string, mixed>>
   */
  protected function entries(): array
  {
    return array_map(
      static fn (array $row): array => ['changes' => json_decode((string) $row['changes'], true)] + $row,
      $this->doctrine->getConnection()->fetchAllAssociative('SELECT * FROM austral_activity ORDER BY id'),
    );
  }

  protected function now(string $now): void
  {
    $clock = $this->kernel->getContainer()->get('clock');
    self::assertInstanceOf(FrozenClock::class, $clock);
    $clock->setNow($now);
  }

  /**
   * The messages of the logger since the last call.
   *
   * @return list<string>
   */
  protected function logs(): array
  {
    $logger = $this->kernel->getContainer()->get('logger');
    self::assertInstanceOf(BufferingLogger::class, $logger);

    return array_column($logger->cleanLogs(), 1);
  }
}
