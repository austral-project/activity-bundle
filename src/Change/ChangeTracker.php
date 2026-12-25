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

use Austral\Contracts\Translate\TranslateChildInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Change Tracker.
 *
 * The values changed by the flushes of Doctrine on the watched objects: watch() before the save, take() after it.
 * Without watched object, a flush costs nothing.
 *
 * The changes of an object, by field ("title"), hold those of the entities saved with it:
 *   - its translations: "title[fr]";
 *   - the entities that refer to it (OneToMany), and, when it is the only object watched, every other entity of the
 *     flush (blocks of content, SEO of a form...): "lines[Label].quantity" for a value, "lines[Label]" for an entity
 *     added or removed;
 *   - its collections (ManyToMany, read by the CollectionReader): the labels before and after.
 *
 * onFlush notes the entities, after the other listeners; postFlush reads the change sets, which then hold the values
 * changed by the preUpdate listeners: a flush that fails gives nothing. The technical fields (TECHNICAL: id, dates of
 * creation and of update) are left out: alone, they are not a change.
 *
 * An error of the tracker never breaks a flush: it is logged, and the changes of this flush are lost.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ChangeTracker implements ResetInterface
{
  /**
   * Whole names, in lower case, without "_".
   */
  public const array TECHNICAL = ['id', 'created', 'updated', 'createdat', 'updatedat'];

  /**
   * Fields kept for an object.
   */
  public const int MAX_FIELDS = 100;

  private const int LABEL_LENGTH = 60;

  /**
   * The watched objects; their changes: null while the object was not saved.
   *
   * @var \SplObjectStorage<object, array<string, array{before: mixed, after: mixed}>|null>
   */
  private \SplObjectStorage $watched;

  /**
   * The watched objects saved in a transaction of the application still open after the flush: it can be rolled back.
   *
   * @var \WeakMap<object, true>
   */
  private \WeakMap $uncommitted;

  /**
   * Entities of the flush in progress: the entity, its watched object, the prefix and the suffix of its fields, what
   * is done to it and its label.
   *
   * @var list<array{entity: object, owner: object, relation: ?string, language: ?string, action: string, label: string}>
   */
  private array $entities = [];

  /**
   * Collections of the flush in progress: the objects before and after.
   *
   * @var list<array{owner: object, relation: ?string, language: ?string, label: string, entity: object, field: string, change: array{before: mixed, after: mixed}}>
   */
  private array $collections = [];

  /**
   * ChangeTracker constructor
   *
   * @param ValueNormalizer      $values
   * @param SensitiveFields      $sensitive
   * @param CollectionReader     $reader
   * @param LoggerInterface|null $logger
   */
  public function __construct(
    private readonly ValueNormalizer $values,
    private readonly SensitiveFields $sensitive,
    private readonly CollectionReader $reader,
    private readonly ?LoggerInterface $logger = null,
  ) {
    $this->watched = new \SplObjectStorage();
    $this->uncommitted = new \WeakMap();
  }

  /**
   * watch
   *
   * @param object $object
   *
   * @return void
   */
  public function watch(object $object): void
  {
    if (!$this->watched->offsetExists($object))
    {
      $this->watched[$object] = null;
    }
  }

  /**
   * take
   * The changes of a watched object, which is not watched any more.
   *
   * @param object $object
   *
   * @return array<string, array{before: mixed, after: mixed}>|null null when nothing was saved, empty when nothing
   *                                                                really changed
   */
  public function take(object $object): ?array
  {
    if (!$this->watched->offsetExists($object))
    {
      return null;
    }
    $changes = $this->watched[$object];
    unset($this->watched[$object], $this->uncommitted[$object]);

    return $changes;
  }

  /**
   * isSaved
   * A flush saved the watched object, for certain: not in a transaction of the application that was still open after it (it
   * could be rolled back since).
   *
   * @param object $object
   *
   * @return bool
   */
  public function isSaved(object $object): bool
  {
    return $this->watched->offsetExists($object) && null !== $this->watched[$object] && !isset($this->uncommitted[$object]);
  }

  /**
   * onFlush
   *
   * @param OnFlushEventArgs $args
   *
   * @return void
   */
  public function onFlush(OnFlushEventArgs $args): void
  {
    $this->entities = [];
    $this->collections = [];
    if (0 === \count($this->watched))
    {
      return;
    }
    try
    {
      $manager = $args->getObjectManager();
      $unitOfWork = $manager->getUnitOfWork();
      $this->note($manager, $unitOfWork->getScheduledEntityInsertions(), 'insert');
      $this->note($manager, $unitOfWork->getScheduledEntityUpdates(), 'update');
      $this->note($manager, $unitOfWork->getScheduledEntityDeletions(), 'delete');
      $this->noteCollections($manager);
    }
    catch (\Throwable $exception)
    {
      $this->log($exception);
    }
  }

  /**
   * postFlush
   *
   * @param PostFlushEventArgs $args
   *
   * @return void
   */
  public function postFlush(PostFlushEventArgs $args): void
  {
    $entities = $this->entities;
    $collections = $this->collections;
    $this->entities = [];
    $this->collections = [];
    try
    {
      $this->collect($args->getObjectManager(), $entities, $collections);
    }
    catch (\Throwable $exception)
    {
      $this->log($exception);
    }
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->watched = new \SplObjectStorage();
    $this->uncommitted = new \WeakMap();
    $this->entities = [];
    $this->collections = [];
  }

  /**
   * collect
   * The changes of the entities and of the collections noted by onFlush, once they are saved.
   *
   * @param EntityManagerInterface                                                                                                                                     $manager
   * @param list<array{entity: object, owner: object, relation: ?string, language: ?string, action: string, label: string}>                                            $entities
   * @param list<array{owner: object, relation: ?string, language: ?string, label: string, entity: object, field: string, change: array{before: mixed, after: mixed}}> $collections
   *
   * @return void
   */
  private function collect(EntityManagerInterface $manager, array $entities, array $collections): void
  {
    // The transaction of the flush is over: this one is around it
    $uncommitted = $manager->getConnection()->isTransactionActive();
    foreach ($uncommitted ? [...$entities, ...$collections] : [] as $noted)
    {
      $this->uncommitted[$noted['owner']] = true;
    }
    foreach ($entities as $noted)
    {
      if (!$this->watched->offsetExists($noted['owner']))
      {
        continue;
      }
      // Saved, even when no field is kept
      $this->watched[$noted['owner']] ??= [];
      if (null !== $noted['relation'] && 'update' !== $noted['action'])
      {
        $this->addRelated($noted);
      }
      elseif ('delete' !== $noted['action'])
      {
        $this->addFields($manager, $noted);
      }
    }
    foreach ($collections as $noted)
    {
      if ($this->watched->offsetExists($noted['owner']))
      {
        $this->add($noted['owner'], $this->name($noted, $noted['field']), $noted['change']);
      }
    }
  }

  /**
   * note
   *
   * @param EntityManagerInterface   $manager
   * @param array<array-key, object> $entities
   * @param string                   $action   insert, update or delete
   *
   * @return void
   */
  private function note(EntityManagerInterface $manager, array $entities, string $action): void
  {
    foreach ($entities as $entity)
    {
      $place = $this->place($manager, $entity);
      if (null !== $place)
      {
        $this->entities[] = $place + ['action' => $action];
      }
    }
  }

  /**
   * noteCollections
   * A collection replaced is a deletion, then an update: add() keeps the first value before.
   *
   * @param EntityManagerInterface $manager
   *
   * @return void
   */
  private function noteCollections(EntityManagerInterface $manager): void
  {
    foreach ($this->reader->scheduled($manager->getUnitOfWork()) as $scheduled)
    {
      $place = $this->place($manager, $scheduled['owner']);
      $change = null !== $place ? $this->reader->change($manager, $scheduled) : null;
      if (null !== $place && null !== $change)
      {
        $this->collections[] = $place + ['field' => $scheduled['collection']->getMapping()->fieldName, 'change' => $change];
      }
    }
  }

  /**
   * place
   * The watched object an entity belongs to: itself, the master of a translation, an object it refers to (ManyToOne,
   * OneToOne), else the only watched object.
   *
   * @param EntityManagerInterface $manager
   * @param object                 $entity
   *
   * @return array{entity: object, owner: object, relation: ?string, language: ?string, label: string}|null
   */
  private function place(EntityManagerInterface $manager, object $entity): ?array
  {
    $place = ['entity' => $entity, 'owner' => $entity, 'relation' => null, 'language' => null, 'label' => ''];
    if ($this->watched->offsetExists($entity))
    {
      return $place;
    }
    $translated = $this->master($entity);
    $place['language'] = null !== $translated ? $translated['language'] : null;
    if (null !== $translated && $this->watched->offsetExists($translated['master']))
    {
      return ['owner' => $translated['master']] + $place;
    }

    $subject = null !== $translated ? $translated['master'] : $entity;
    $metadata = $manager->getClassMetadata($subject::class);
    $owner = null;
    $relation = null;
    foreach ($metadata->getAssociationMappings() as $mapping)
    {
      if (!$mapping->isToOneOwningSide())
      {
        continue;
      }
      $target = $metadata->getFieldValue($subject, $mapping->fieldName);
      $target = \is_object($target) ? $this->master($target)['master'] ?? $target : null;
      if (null !== $target && $this->watched->offsetExists($target))
      {
        $owner = $target;
        $relation = $mapping->inversedBy;
        break;
      }
    }
    if (null === $owner && 1 === \count($this->watched))
    {
      $this->watched->rewind();
      $owner = $this->watched->current();
    }
    if (null === $owner)
    {
      return null;
    }

    return [
      'owner' => $owner,
      'relation' => $relation ?? lcfirst($metadata->getReflectionClass()->getShortName()),
      'label' => mb_strimwidth($this->values->label($subject), 0, self::LABEL_LENGTH, '…', 'UTF-8'),
    ] + $place;
  }

  /**
   * master
   * The master and the language of a translation; null for another entity, or a translation without master.
   *
   * @param object $entity
   *
   * @return array{master: object, language: string}|null
   */
  private function master(object $entity): ?array
  {
    if (!$entity instanceof TranslateChildInterface)
    {
      return null;
    }
    try
    {
      return ['master' => $entity->getMaster(), 'language' => (string) $entity->getLanguage()];
    }
    catch (\Error)
    {
      return null;
    }
  }

  /**
   * addFields
   *
   * @param EntityManagerInterface                                                                                    $manager
   * @param array{entity: object, owner: object, relation: ?string, language: ?string, action: string, label: string} $noted
   *
   * @return void
   */
  private function addFields(EntityManagerInterface $manager, array $noted): void
  {
    $entity = $noted['entity'];
    $metadata = $manager->getClassMetadata($entity::class);
    $keyname = $this->keyname($entity) ?? $this->keyname($noted['owner']);
    foreach ($manager->getUnitOfWork()->getEntityChangeSet($entity) as $field => $values)
    {
      if (!\is_array($values) || $this->isTechnical($metadata, $entity, $field))
      {
        continue;
      }
      $masked = $this->sensitive->isSensitive($field) || $this->sensitive->isSensitiveValue($field, $keyname);
      $change = $this->values->change($values[0], $values[1], $masked);
      if (null !== $change)
      {
        $this->add($noted['owner'], $this->name($noted, $field), $change);
      }
    }
  }

  /**
   * addRelated
   * An entity of the object added or removed. Removed and added again with the same label (replaced), it is kept with
   * the label before and after.
   *
   * @param array{entity: object, owner: object, relation: ?string, language: ?string, action: string, label: string} $noted
   *
   * @return void
   */
  private function addRelated(array $noted): void
  {
    $name = $this->name($noted);
    $changes = $this->watched[$noted['owner']] ?? [];
    if (!isset($changes[$name]) && \count($changes) >= self::MAX_FIELDS)
    {
      return;
    }
    $inserted = 'insert' === $noted['action'];
    $changes[$name] = [
      'before' => $inserted ? $changes[$name]['before'] ?? null : $noted['label'],
      'after' => $inserted ? $noted['label'] : $changes[$name]['after'] ?? null,
    ];
    $this->watched[$noted['owner']] = $changes;
  }

  /**
   * isTechnical
   *
   * @param ClassMetadata<object> $metadata
   * @param object                $entity
   * @param string                $field
   *
   * @return bool
   */
  private function isTechnical(ClassMetadata $metadata, object $entity, string $field): bool
  {
    if ($metadata->isIdentifier($field) || \in_array(strtolower(str_replace('_', '', $field)), self::TECHNICAL, true))
    {
      return true;
    }
    if (!$entity instanceof TranslateChildInterface)
    {
      return false;
    }

    // A translation: its language is in the name of its fields, its master is the object, the reference is a detail
    return \in_array($field, ['language', 'isReferent'], true) || ($metadata->hasAssociation($field) && 'translates' === ($metadata->getAssociationMapping($field)['inversedBy'] ?? null));
  }

  /**
   * keyname
   * The name of a variable (getKeyname()), used to mask its value.
   *
   * @param object $object
   *
   * @return string|null
   */
  private function keyname(object $object): ?string
  {
    $object = $this->master($object)['master'] ?? $object;
    if (!method_exists($object, 'getKeyname'))
    {
      return null;
    }
    $keyname = $object->getKeyname();

    return \is_string($keyname) ? $keyname : null;
  }

  /**
   * name
   * The name of a field in the changes: "relation[label].field[language]", each part when it is known.
   *
   * @param array{relation: ?string, language: ?string, label: string, ...} $noted
   * @param string|null                                                     $field
   *
   * @return string
   */
  private function name(array $noted, ?string $field = null): string
  {
    $name = null !== $noted['relation'] ? "{$noted['relation']}[{$noted['label']}]" : '';
    if (null !== $field)
    {
      $name .= ('' !== $name ? '.' : '').$field;
    }

    return $name.(null !== $noted['language'] ? "[{$noted['language']}]" : '');
  }

  /**
   * add
   * A value changed by several flushes keeps its first value before; back to it, it is not a change any more.
   *
   * @param object                             $owner
   * @param string                             $name
   * @param array{before: mixed, after: mixed} $change
   *
   * @return void
   */
  private function add(object $owner, string $name, array $change): void
  {
    $changes = $this->watched[$owner] ?? [];
    if (isset($changes[$name]))
    {
      $change['before'] = $changes[$name]['before'];
      if ($change['before'] === $change['after'] && SensitiveFields::MASK !== $change['after'])
      {
        unset($changes[$name]);
        $this->watched[$owner] = $changes;

        return;
      }
    }
    if (isset($changes[$name]) || \count($changes) < self::MAX_FIELDS)
    {
      $changes[$name] = $change;
    }
    $this->watched[$owner] = $changes;
  }

  /**
   * log
   *
   * @param \Throwable $exception
   *
   * @return void
   */
  private function log(\Throwable $exception): void
  {
    $this->entities = [];
    $this->collections = [];
    $this->logger?->error('The changes of the activity log were not read: {message}', ['message' => $exception->getMessage(), 'exception' => $exception]);
  }
}
