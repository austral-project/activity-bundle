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

namespace Austral\ActivityBundle\Record;

use Austral\ActivityBundle\Enum\ActivitySource;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * Austral Activity Writer.
 *
 * Inserts the entries with plain SQL, by groups, out of the unit of work of the ORM: it works when the EntityManager
 * is closed, and the changes waiting in the EntityManager are not flushed. The table is read from the mapping of the
 * entity, the names of the columns are fixed (Entity\Activity).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ActivityWriter
{
  /**
   * Entries by INSERT.
   */
  private const int BATCH = 50;

  /**
   * Column => type of Doctrine.
   */
  private const array COLUMNS = [
    'id' => Types::STRING,
    'action' => Types::STRING,
    'module' => Types::STRING,
    'object_class' => Types::STRING,
    'object_id' => Types::STRING,
    'label' => Types::STRING,
    'user_id' => Types::STRING,
    'user_name' => Types::STRING,
    'source' => Types::STRING,
    'changes' => Types::JSON,
    'created_at' => Types::DATETIME_IMMUTABLE,
  ];

  /**
   * ActivityWriter constructor
   *
   * @param ManagerRegistry $doctrine
   * @param string          $activityClass
   */
  public function __construct(
    private readonly ManagerRegistry $doctrine,
    private readonly string $activityClass,
  ) {
  }

  /**
   * write
   * All the entries or none. In a transaction already open, a savepoint: a failure does not cancel this transaction.
   *
   * @param list<ActivityRecord> $records
   *
   * @return void
   *
   * @throws \LogicException when the entity is not mapped
   */
  public function write(array $records): void
  {
    if ([] === $records)
    {
      return;
    }
    $manager = class_exists($this->activityClass) ? $this->doctrine->getManagerForClass($this->activityClass) : null;
    if (!$manager instanceof EntityManagerInterface)
    {
      throw new \LogicException(\sprintf('The entity "%s" of activity-bundle is not mapped by Doctrine.', $this->activityClass));
    }
    $connection = $manager->getConnection();
    $table = $manager->getConfiguration()->getQuoteStrategy()->getTableName($manager->getClassMetadata($this->activityClass), $connection->getDatabasePlatform());
    $connection->transactional(function (Connection $connection) use ($table, $records): void {
      foreach (array_chunk($records, self::BATCH) as $batch)
      {
        $this->insert($connection, $table, $batch);
      }
    });
  }

  /**
   * insert
   *
   * @param Connection           $connection
   * @param string               $table
   * @param list<ActivityRecord> $records
   *
   * @return void
   */
  private function insert(Connection $connection, string $table, array $records): void
  {
    $parameters = [];
    $types = [];
    foreach ($records as $record)
    {
      array_push($parameters, ...$this->values($record));
      array_push($types, ...array_values(self::COLUMNS));
    }
    $row = '('.implode(', ', array_fill(0, \count(self::COLUMNS), '?')).')';
    $connection->executeStatement(\sprintf('INSERT INTO %s (%s) VALUES %s', $table, implode(', ', array_keys(self::COLUMNS)), implode(', ', array_fill(0, \count($records), $row))), $parameters, $types);
  }

  /**
   * values
   * The values of the columns, in the order of COLUMNS. The ids are UUID v7: the order of the entries of a same second.
   *
   * @param ActivityRecord $record
   *
   * @return list<mixed>
   */
  private function values(ActivityRecord $record): array
  {
    return [
      Uuid::v7()->toRfc4122(),
      $record->action->value,
      $this->cut($record->module),
      $this->cut($record->objectClass),
      $this->cut($record->objectId),
      $this->cut($record->label),
      $this->cut($record->userId, 40),
      $this->cut($record->userName),
      ($record->source ?? ActivitySource::Other)->value,
      $record->changes,
      $record->createdAt ?? new \DateTimeImmutable(),
    ];
  }

  /**
   * cut
   * The value in valid UTF-8, no longer than its column.
   *
   * @param string|null $value
   * @param int         $length
   *
   * @return string|null
   */
  private function cut(?string $value, int $length = 255): ?string
  {
    return null === $value ? null : mb_substr(mb_scrub($value, 'UTF-8'), 0, $length);
  }
}
