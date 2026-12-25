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

namespace Austral\ActivityBundle\Change;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\AssociationMapping;
use Doctrine\ORM\PersistentCollection;
use Doctrine\ORM\UnitOfWork;

/**
 * Austral Collection Reader.
 *
 * The ManyToMany collections changed by a flush, read in onFlush for the ChangeTracker: their snapshots are lost after the
 * flush. The changes are the labels of the objects before and after, masked for a sensitive field.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CollectionReader
{
  /**
   * CollectionReader constructor
   *
   * @param ValueNormalizer $values
   * @param SensitiveFields $sensitive
   */
  public function __construct(
    private readonly ValueNormalizer $values,
    private readonly SensitiveFields $sensitive,
  ) {
  }

  /**
   * scheduled
   * The collections of the flush, those of the deleted entities left out. A collection emptied or replaced comes twice: its
   * deletion (deleted: true), then its new objects.
   *
   * @param UnitOfWork $unitOfWork
   *
   * @return list<array{owner: object, collection: PersistentCollection<array-key, object>, deleted: bool}>
   */
  public function scheduled(UnitOfWork $unitOfWork): array
  {
    $scheduled = [];
    foreach ([[$unitOfWork->getScheduledCollectionDeletions(), true], [$unitOfWork->getScheduledCollectionUpdates(), false]] as [$collections, $deleted])
    {
      foreach ($collections as $collection)
      {
        $owner = $collection->getOwner();
        if (null !== $owner && $collection->getMapping()->isManyToManyOwningSide() && !$unitOfWork->isScheduledForDelete($owner))
        {
          $scheduled[] = ['owner' => $owner, 'collection' => $collection, 'deleted' => $deleted];
        }
      }
    }

    return $scheduled;
  }

  /**
   * change
   *
   * @param EntityManagerInterface                                                                   $manager
   * @param array{owner: object, collection: PersistentCollection<array-key, object>, deleted: bool} $scheduled an item of scheduled()
   *
   * @return array{before: mixed, after: mixed}|null null when the objects are the same
   */
  public function change(EntityManagerInterface $manager, array $scheduled): ?array
  {
    ['owner' => $owner, 'collection' => $collection, 'deleted' => $deleted] = $scheduled;
    $mapping = $collection->getMapping();
    $before = $collection->getSnapshot();
    if ($deleted && [] === $before)
    {
      // PersistentCollection::clear() forgets the snapshot: the objects are still in the database
      $before = $this->savedObjects($manager, $owner, $mapping);
    }
    $after = $deleted ? [] : $collection->toArray();

    $compare = static fn (object $a, object $b): int => spl_object_id($a) <=> spl_object_id($b);
    if ([] === array_udiff($before, $after, $compare) && [] === array_udiff($after, $before, $compare))
    {
      return null;
    }

    return $this->values->change(new ArrayCollection(array_values($before)), new ArrayCollection(array_values($after)), $this->sensitive->isSensitive($mapping->fieldName));
  }

  /**
   * savedObjects
   * The objects of a collection as they are in the database.
   *
   * @param EntityManagerInterface $manager
   * @param object                 $owner
   * @param AssociationMapping     $mapping
   *
   * @return list<object>
   */
  private function savedObjects(EntityManagerInterface $manager, object $owner, AssociationMapping $mapping): array
  {
    /** @var list<object> $objects */
    $objects = $manager->createQueryBuilder()
      ->select('target')
      ->from($mapping->targetEntity, 'target')
      ->from($manager->getClassMetadata($owner::class)->getName(), 'owner')
      ->where('owner = :owner')
      ->andWhere("target MEMBER OF owner.{$mapping->fieldName}")
      ->setParameter('owner', $owner)
      ->getQuery()
      ->getResult();

    return $objects;
  }
}
