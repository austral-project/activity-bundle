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

namespace Austral\ActivityBundle\Bridge\Trash\Listener;

use Austral\ActivityBundle\Enum\ActivityAction;
use Austral\ActivityBundle\Record\ActivityRecord;
use Austral\ActivityBundle\Record\ActivityRecorder;
use Austral\TrashBundle\Event\TrashEvent;
use Austral\TrashBundle\Event\TrashEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Austral Trash Activity Listener.
 *
 * Records what trash-bundle does, in the module where the object was deleted: restored, deleted permanently (by a user or
 * by austral:trash:purge), and put in the trash by the code of the application. An object put in the trash from a module of
 * the admin is recorded by the Bridge/Admin (AdminEvents::DELETE_AFTER). One entry for an object and those put in the
 * trash with it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TrashActivityListener implements EventSubscriberInterface
{
  /**
   * TrashActivityListener constructor
   *
   * @param ActivityRecorder $recorder
   */
  public function __construct(private readonly ActivityRecorder $recorder)
  {
  }

  /**
   * {@inheritDoc}
   */
  public static function getSubscribedEvents(): array
  {
    return [
      TrashEvents::TRASHED => 'onTrashed',
      TrashEvents::RESTORED => 'onRestored',
      TrashEvents::PURGED => 'onPurged',
    ];
  }

  /**
   * onTrashed
   *
   * @param TrashEvent $event
   *
   * @return void
   */
  public function onTrashed(TrashEvent $event): void
  {
    if (null === $event->item->getModule())
    {
      $this->record(ActivityAction::Trash, $event);
    }
  }

  /**
   * onRestored
   *
   * @param TrashEvent $event
   *
   * @return void
   */
  public function onRestored(TrashEvent $event): void
  {
    $this->record(ActivityAction::Restore, $event);
  }

  /**
   * onPurged
   *
   * @param TrashEvent $event
   *
   * @return void
   */
  public function onPurged(TrashEvent $event): void
  {
    $this->record(ActivityAction::Purge, $event);
  }

  /**
   * record
   *
   * @param ActivityAction $action
   * @param TrashEvent     $event
   *
   * @return void
   */
  private function record(ActivityAction $action, TrashEvent $event): void
  {
    if ($event->isRoot())
    {
      $item = $event->item;
      $this->recorder->record(new ActivityRecord($action, $item->getModule(), $item->getObjectClass(), $item->getObjectId(), $item->getLabel()));
    }
  }
}
