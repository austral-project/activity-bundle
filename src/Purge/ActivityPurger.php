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

namespace Austral\ActivityBundle\Purge;

use Austral\ActivityBundle\Event\ActivitiesPurgedEvent;
use Austral\ActivityBundle\Event\ActivityEvents;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Austral Activity Purger.
 *
 * Deletes the entries older than X days, by batches of ids.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ActivityPurger
{
  private const int BATCH = 500;

  /**
   * ActivityPurger constructor
   *
   * @param ManagerRegistry          $doctrine
   * @param EventDispatcherInterface $dispatcher
   * @param string                   $activityClass
   * @param ClockInterface|null      $clock
   */
  public function __construct(
    private readonly ManagerRegistry $doctrine,
    private readonly EventDispatcherInterface $dispatcher,
    private readonly string $activityClass,
    private readonly ?ClockInterface $clock = null,
  ) {
  }

  /**
   * count
   * The entries that purge() would delete.
   *
   * @param int $afterDays
   *
   * @return int
   */
  public function count(int $afterDays): int
  {
    return (int) $this->purgeable($this->before($afterDays))->select('COUNT(activity.id)')->getQuery()->getSingleScalarResult();
  }

  /**
   * purge
   *
   * @param int $afterDays days since the action (at least 1)
   *
   * @return int number of entries deleted
   */
  public function purge(int $afterDays): int
  {
    $before = $this->before($afterDays);
    $manager = $this->manager();
    $deleted = 0;
    do
    {
      $ids = array_column($this->purgeable($before)->select('activity.id')->setMaxResults(self::BATCH)->getQuery()->getScalarResult(), 'id');
      if ([] === $ids)
      {
        break;
      }
      $deleted += (int) $manager->createQueryBuilder()
        ->delete($this->activityClass, 'activity')
        ->where('activity.id IN (:ids)')
        ->setParameter('ids', $ids)
        ->getQuery()
        ->execute();
    }
    while (self::BATCH === \count($ids));

    $this->dispatcher->dispatch(new ActivitiesPurgedEvent($deleted, $before), ActivityEvents::PURGED);

    return $deleted;
  }

  /**
   * purgeable
   *
   * @param \DateTimeImmutable $before
   *
   * @return QueryBuilder
   */
  private function purgeable(\DateTimeImmutable $before): QueryBuilder
  {
    return $this->manager()->createQueryBuilder()
      ->from($this->activityClass, 'activity')
      ->where('activity.createdAt < :before')
      ->setParameter('before', $before, Types::DATETIME_IMMUTABLE);
  }

  /**
   * before
   *
   * @param int $afterDays
   *
   * @return \DateTimeImmutable
   *
   * @throws \InvalidArgumentException
   */
  private function before(int $afterDays): \DateTimeImmutable
  {
    if ($afterDays < 1)
    {
      throw new \InvalidArgumentException('The entries of the activity log are purged at least 1 day after the action.');
    }

    return ($this->clock?->now() ?? new \DateTimeImmutable())->modify("-{$afterDays} days");
  }

  /**
   * manager
   *
   * @return EntityManagerInterface
   *
   * @throws \LogicException
   */
  private function manager(): EntityManagerInterface
  {
    $manager = class_exists($this->activityClass) ? $this->doctrine->getManagerForClass($this->activityClass) : null;
    if (!$manager instanceof EntityManagerInterface)
    {
      throw new \LogicException(\sprintf('The entity "%s" of activity-bundle is not mapped by Doctrine.', $this->activityClass));
    }

    return $manager;
  }
}
