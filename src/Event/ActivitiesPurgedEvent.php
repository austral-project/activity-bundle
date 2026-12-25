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

namespace Austral\ActivityBundle\Event;

use Symfony\Contracts\EventDispatcher\Event;

/**
 * Austral Activities Purged Event (ActivityEvents::PURGED).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ActivitiesPurgedEvent extends Event
{
  /**
   * ActivitiesPurgedEvent constructor
   *
   * @param int                $activities number of entries deleted
   * @param \DateTimeImmutable $before     entries older than this date
   */
  public function __construct(
    public readonly int $activities,
    public readonly \DateTimeImmutable $before,
  ) {
  }
}
