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

namespace Austral\ActivityBundle\Entity\Interfaces;

use Austral\ActivityBundle\Enum\ActivityAction;
use Austral\ActivityBundle\Enum\ActivitySource;
use Austral\Contracts\Entity\EntityInterface;

/**
 * Austral Activity Interface.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityInterface<object>
 */
interface ActivityInterface extends EntityInterface
{
  /**
   * getAction
   *
   * @return ActivityAction
   */
  public function getAction(): ActivityAction;

  /**
   * getModule
   * Path of the module of the admin (e.g. "security/user"); null without module (login, code of the application).
   *
   * @return string|null
   */
  public function getModule(): ?string;

  /**
   * getObjectClass
   *
   * @return string|null
   */
  public function getObjectClass(): ?string;

  /**
   * getObjectId
   * Null without object, or for an action on several objects (sort).
   *
   * @return string|null
   */
  public function getObjectId(): ?string;

  /**
   * getLabel
   * Name of the object when the action was done.
   *
   * @return string|null
   */
  public function getLabel(): ?string;

  /**
   * getUserId
   *
   * @return string|null
   */
  public function getUserId(): ?string;

  /**
   * getUserName
   * Name of the user when the action was done: it stays after the deletion of the user.
   *
   * @return string|null
   */
  public function getUserName(): ?string;

  /**
   * getSource
   *
   * @return ActivitySource
   */
  public function getSource(): ActivitySource;

  /**
   * getChanges
   * The values before and after the action, by field; "***" for the value of a sensitive field.
   *
   * @return array<string, array{before: mixed, after: mixed}>
   */
  public function getChanges(): array;

  /**
   * getCreatedAt
   *
   * @return \DateTimeImmutable
   */
  public function getCreatedAt(): \DateTimeImmutable;
}
