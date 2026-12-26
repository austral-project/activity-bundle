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

namespace Austral\ActivityBundle\Bridge\Admin\Listener;

use Austral\ActivityBundle\Change\ChangeTracker;
use Austral\ActivityBundle\Change\ObjectDescriber;
use Austral\ActivityBundle\Entity\Interfaces\ActivityInterface;
use Austral\ActivityBundle\Enum\ActivityAction;
use Austral\ActivityBundle\Record\ActivityRecord;
use Austral\ActivityBundle\Record\ActivityRecorder;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\BatchAdminEvent;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ObjectAdminEvent;
use Austral\AdminBundle\Event\SortAdminEvent;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Page\BatchActionFactory;
use Austral\TrashBundle\Entity\Interfaces\TrashItemInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Activity Listener.
 *
 * Records the actions of admin-bundle, wherever they come from (page of the admin, MCP server):
 *   - DELETE_AFTER and FORM_SAVE_AFTER: facts, the object is saved. A form saved without change is not recorded;
 *   - DUPLICATE, TOGGLE and SORT: announced before the save, recorded once confirmed (ActivityRecorder::recordLater())
 *     and only when Doctrine did save a change; after an error, only those already saved. A sort is one entry, with the positions of the objects moved;
 *   - BATCH: the actions added by an application or a bundle, one entry by object, with the name of the action and its
 *     value. Those of the admin (delete, change of a value) already have their entries.
 *
 * The deletion of entries of the activity log itself is one entry by request (action "clear"), with their number and their
 * period: the log is not emptied without a trace.
 *
 * The objects of the trash are left to the Bridge/Trash. An error here never breaks the action: it is logged.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ActivityListener implements EventSubscriberInterface, ResetInterface
{
  /**
   * Status of ObjectAdminEvent::getDeletion() given by trash-bundle.
   */
  private const string TRASHED = 'trashed';

  /**
   * The objects to delete, described before their deletion: it can remove their id.
   *
   * @var \WeakMap<object, array{class: string, id: ?string, label: ?string}>
   */
  private \WeakMap $deleted;

  /**
   * The entries of the activity log deleted by the request: their number, the first and the last date.
   *
   * @var array{count: int, from: \DateTimeInterface, to: \DateTimeInterface}|null
   */
  private ?array $cleared = null;

  /**
   * ActivityListener constructor
   *
   * @param ActivityRecorder     $recorder
   * @param ChangeTracker        $changes
   * @param ObjectDescriber      $objects
   * @param bool                 $changesEnabled austral_activity.changes.enabled
   * @param LoggerInterface|null $logger
   */
  public function __construct(
    private readonly ActivityRecorder $recorder,
    private readonly ChangeTracker $changes,
    private readonly ObjectDescriber $objects,
    private readonly bool $changesEnabled = true,
    private readonly ?LoggerInterface $logger = null,
  ) {
    $this->deleted = new \WeakMap();
  }

  /**
   * {@inheritDoc}
   */
  public static function getSubscribedEvents(): array
  {
    return [
      // Before the listeners that could save
      AdminEvents::FORM_SAVE_BEFORE => ['onFormSaveBefore', 1024],
      AdminEvents::DELETE_BEFORE => ['onDeleteBefore', 1024],
      AdminEvents::DUPLICATE => ['onDuplicate', 1024],
      AdminEvents::TOGGLE => ['onToggle', 1024],
      AdminEvents::SORT => ['onSort', 1024],
      // After them
      AdminEvents::FORM_SAVE_AFTER => ['onFormSaveAfter', -1024],
      AdminEvents::DELETE_AFTER => ['onDeleteAfter', -1024],
      AdminEvents::BATCH => ['onBatch', -1024],
    ];
  }

  /**
   * onFormSaveBefore
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  public function onFormSaveBefore(FormAdminEvent $event): void
  {
    if ($this->recorder->accepts($event->isCreate() ? ActivityAction::Create : ActivityAction::Update, $event->getModule()->getPath()))
    {
      $this->changes->watch($event->getObject());
    }
  }

  /**
   * onFormSaveAfter
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  public function onFormSaveAfter(FormAdminEvent $event): void
  {
    $this->guard(function () use ($event): void {
      $changes = $this->changes->take($event->getObject());
      if ($event->isCreate() || (null !== $changes && [] !== $changes))
      {
        $this->recorder->record($this->build($event->isCreate() ? ActivityAction::Create : ActivityAction::Update, $event->getModule()->getPath(), $event->getObject(), $changes ?? []));
      }
    });
  }

  /**
   * onDeleteBefore
   *
   * @param ObjectAdminEvent $event
   *
   * @return void
   */
  public function onDeleteBefore(ObjectAdminEvent $event): void
  {
    if ($event->getObject() instanceof ActivityInterface)
    {
      return;
    }
    $this->guard(function () use ($event): void {
      $this->deleted[$event->getObject()] = $this->objects->describe($event->getObject());
    });
  }

  /**
   * onDeleteAfter
   *
   * @param ObjectAdminEvent $event
   *
   * @return void
   */
  public function onDeleteAfter(ObjectAdminEvent $event): void
  {
    $object = $event->getObject();
    if ($object instanceof TrashItemInterface)
    {
      return;
    }
    if ($object instanceof ActivityInterface)
    {
      $this->clear($event->getModule()->getPath(), $object);

      return;
    }
    $this->guard(function () use ($event, $object): void {
      $description = $this->deleted[$object] ?? $this->objects->describe($object);
      unset($this->deleted[$object]);
      $this->recorder->record(new ActivityRecord(
        self::TRASHED === $event->getDeletion() ? ActivityAction::Trash : ActivityAction::Delete,
        $event->getModule()->getPath(),
        $description['class'],
        $description['id'],
        $description['label'],
      ));
    });
  }

  /**
   * onDuplicate
   *
   * @param ObjectAdminEvent $event
   *
   * @return void
   */
  public function onDuplicate(ObjectAdminEvent $event): void
  {
    $this->later(ActivityAction::Duplicate, $event);
  }

  /**
   * onToggle
   *
   * @param ObjectAdminEvent $event
   *
   * @return void
   */
  public function onToggle(ObjectAdminEvent $event): void
  {
    $this->later(ActivityAction::Change, $event);
  }

  /**
   * onSort
   *
   * @param SortAdminEvent $event
   *
   * @return void
   */
  public function onSort(SortAdminEvent $event): void
  {
    $objects = $event->getObjects();
    $module = $event->getModule()->getPath();
    if ([] === $objects || !$this->recorder->accepts(ActivityAction::Sort, $module))
    {
      return;
    }
    foreach ($objects as $object)
    {
      $this->changes->watch($object);
    }
    $field = $event->getField();
    $this->recorder->recordLater(fn (): ?ActivityRecord => $this->sorted($module, $objects, $field), fn (): bool => array_any($objects, $this->changes->isSaved(...)));
  }

  /**
   * onBatch
   *
   * @param BatchAdminEvent $event
   *
   * @return void
   */
  public function onBatch(BatchAdminEvent $event): void
  {
    $name = $event->getAction()->getName();
    if (ModuleAction::DELETE === $name || str_starts_with($name, BatchActionFactory::CHANGE_PREFIX))
    {
      return;
    }
    $this->guard(function () use ($event, $name): void {
      foreach ($event->getObjects() as $object)
      {
        if (!$object instanceof TrashItemInterface)
        {
          $description = $this->objects->describe($object);
          $this->recorder->record(new ActivityRecord(
            ActivityAction::Batch,
            $event->getModule()->getPath(),
            $description['class'],
            $description['id'],
            $description['label'],
            [$name => ['before' => null, 'after' => $event->getValue() ?? true]],
          ));
        }
      }
    });
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->deleted = new \WeakMap();
    $this->cleared = null;
  }

  /**
   * clear
   * An entry of the activity log was deleted: the first one of the request announces the entry "clear", written with the
   * response, once they are all counted. After an error, it has those already deleted.
   *
   * @param string            $module
   * @param ActivityInterface $activity
   *
   * @return void
   */
  private function clear(string $module, ActivityInterface $activity): void
  {
    $date = $activity->getCreatedAt();
    if (null !== $this->cleared)
    {
      $this->cleared = ['count' => $this->cleared['count'] + 1, 'from' => min($this->cleared['from'], $date), 'to' => max($this->cleared['to'], $date)];

      return;
    }
    $this->cleared = ['count' => 1, 'from' => $date, 'to' => $date];
    $this->recorder->recordLater(function () use ($module): ?ActivityRecord {
      $cleared = $this->cleared;
      $this->cleared = null;
      if (null === $cleared)
      {
        return null;
      }
      $period = array_unique([$cleared['from']->format('Y-m-d H:i'), $cleared['to']->format('Y-m-d H:i')]);

      // No object: every user of the module reads this entry. The label is not a sentence, it is saved without language
      return new ActivityRecord(ActivityAction::Clear, $module, label: \sprintf('%d (%s)', $cleared['count'], implode(' - ', $period)));
    }, static fn (): bool => true);
  }

  /**
   * later
   * An action on an object announced before its save: recorded when it is confirmed and something was saved.
   *
   * @param ActivityAction   $action
   * @param ObjectAdminEvent $event
   *
   * @return void
   */
  private function later(ActivityAction $action, ObjectAdminEvent $event): void
  {
    $object = $event->getObject();
    $module = $event->getModule()->getPath();
    if (!$this->recorder->accepts($action, $module))
    {
      return;
    }
    $this->changes->watch($object);
    $this->recorder->recordLater(function () use ($action, $module, $object): ?ActivityRecord {
      $changes = $this->changes->take($object);

      return null !== $changes && [] !== $changes ? $this->build($action, $module, $object, $changes) : null;
    }, fn (): bool => $this->changes->isSaved($object));
  }

  /**
   * sorted
   *
   * @param string       $module
   * @param list<object> $objects
   * @param string       $field   field of the position
   *
   * @return ActivityRecord|null null when no position was saved
   */
  private function sorted(string $module, array $objects, string $field): ?ActivityRecord
  {
    $changes = [];
    foreach ($objects as $object)
    {
      $change = $this->changes->take($object)[$field] ?? null;
      if (null !== $change && \count($changes) < ChangeTracker::MAX_FIELDS)
      {
        $description = $this->objects->describe($object);
        $label = $description['label'] ?? $description['id'] ?? '';
        $changes[isset($changes[$label]) ? "{$label} ({$description['id']})" : $label] = $change;
      }
    }
    if ([] === $changes)
    {
      return null;
    }

    return new ActivityRecord(ActivityAction::Sort, $module, $this->objects->className($objects[0]), changes: $this->changesEnabled ? $changes : []);
  }

  /**
   * build
   *
   * @param ActivityAction                                    $action
   * @param string                                            $module
   * @param object                                            $object
   * @param array<string, array{before: mixed, after: mixed}> $changes
   *
   * @return ActivityRecord
   */
  private function build(ActivityAction $action, string $module, object $object, array $changes): ActivityRecord
  {
    $description = $this->objects->describe($object);

    return new ActivityRecord($action, $module, $description['class'], $description['id'], $description['label'], $this->changesEnabled ? $changes : []);
  }

  /**
   * guard
   *
   * @param \Closure(): void $call
   *
   * @return void
   */
  private function guard(\Closure $call): void
  {
    try
    {
      $call();
    }
    catch (\Throwable $exception)
    {
      $this->logger?->error('The action was not recorded in the activity log: {message}', ['message' => $exception->getMessage(), 'exception' => $exception]);
    }
  }
}
