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

namespace Austral\ActivityBundle\EventSubscriber;

use Austral\ActivityBundle\Record\ActivityRecorder;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Austral Request Subscriber.
 *
 * Writes the entries of the activity log at the end of the main request:
 *   - an exception drops the pending actions, except those saved before it (ActivityRecorder::drop());
 *   - the response confirms them (status < 400) or drops them the same way, then everything is written, before the response is sent:
 *     the list opened by the redirection shows them;
 *   - kernel.terminate writes what was recorded after the response (streamed response, other listeners).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class RequestSubscriber implements EventSubscriberInterface
{
  public const int PRIORITY = -1024;

  /**
   * RequestSubscriber constructor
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
      // Before the listeners that set a response: they stop the propagation
      KernelEvents::EXCEPTION => ['onException', 1024],
      KernelEvents::RESPONSE => ['onResponse', self::PRIORITY],
      KernelEvents::TERMINATE => ['onTerminate', self::PRIORITY],
    ];
  }

  /**
   * onException
   *
   * @param ExceptionEvent $event
   *
   * @return void
   */
  public function onException(ExceptionEvent $event): void
  {
    if ($event->isMainRequest())
    {
      $this->recorder->drop();
    }
  }

  /**
   * onResponse
   *
   * @param ResponseEvent $event
   *
   * @return void
   */
  public function onResponse(ResponseEvent $event): void
  {
    if (!$event->isMainRequest())
    {
      return;
    }
    if ($event->getResponse()->getStatusCode() < 400)
    {
      $this->recorder->confirm();
    }
    else
    {
      $this->recorder->drop();
    }
    $this->recorder->flush();
  }

  /**
   * onTerminate
   *
   * @param TerminateEvent $event
   *
   * @return void
   */
  public function onTerminate(TerminateEvent $event): void
  {
    $this->recorder->confirm();
    $this->recorder->flush();
  }
}
