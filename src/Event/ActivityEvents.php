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

/**
 * Austral Activity Events.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ActivityEvents
{
  /**
   * Old entries were purged by the ActivityPurger (ActivitiesPurgedEvent).
   */
  public const string PURGED = 'austral.activity.purged';
}
