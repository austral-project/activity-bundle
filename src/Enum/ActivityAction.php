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

namespace Austral\ActivityBundle\Enum;

/**
 * Austral Activity Action.
 *
 * What was done. The value is saved in the column "action", and used in the option "austral_activity.actions".
 *   - trash, restore, purge: moved to the trash, taken out of it, deleted from it (trash-bundle);
 *   - change: a value changed from the list (switch, choice);
 *   - batch: an action added by an application or a bundle to the batch actions of a list.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum ActivityAction: string
{
  case Create = 'create';
  case Update = 'update';
  case Delete = 'delete';
  case Trash = 'trash';
  case Restore = 'restore';
  case Purge = 'purge';
  case Duplicate = 'duplicate';
  case Change = 'change';
  case Sort = 'sort';
  case Batch = 'batch';
  case Login = 'login';
  case Logout = 'logout';

  /**
   * Entries of the activity log deleted by a user, always recorded.
   */
  case Clear = 'clear';

  /**
   * values
   *
   * @return list<string>
   */
  public static function values(): array
  {
    return array_map(static fn (self $action): string => $action->value, self::cases());
  }

  /**
   * isFinal
   * The object does not exist any more after the action.
   *
   * @return bool
   */
  public function isFinal(): bool
  {
    return \in_array($this, [self::Delete, self::Purge], true);
  }
}
