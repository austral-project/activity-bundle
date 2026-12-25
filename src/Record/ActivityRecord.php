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

use Austral\ActivityBundle\Enum\ActivityAction;
use Austral\ActivityBundle\Enum\ActivitySource;

/**
 * Austral Activity Record.
 *
 * An entry to write, given to the ActivityRecorder. The user, the source and the date are completed by the recorder
 * when they are not given.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ActivityRecord
{
  /**
   * ActivityRecord constructor
   *
   * @param ActivityAction                                    $action
   * @param string|null                                       $module      path of the module of the admin
   * @param string|null                                       $objectClass
   * @param string|null                                       $objectId
   * @param string|null                                       $label       name of the object
   * @param array<string, array{before: mixed, after: mixed}> $changes     values ready to be saved in JSON, without secret
   *                                                                       (ChangeTracker, ValueNormalizer)
   * @param ActivitySource|null                               $source
   * @param string|null                                       $userId
   * @param string|null                                       $userName
   * @param \DateTimeImmutable|null                           $createdAt
   */
  public function __construct(
    public readonly ActivityAction $action,
    public readonly ?string $module = null,
    public readonly ?string $objectClass = null,
    public readonly ?string $objectId = null,
    public readonly ?string $label = null,
    public readonly array $changes = [],
    public readonly ?ActivitySource $source = null,
    public readonly ?string $userId = null,
    public readonly ?string $userName = null,
    public readonly ?\DateTimeImmutable $createdAt = null,
  ) {
  }

  /**
   * complete
   * The same entry with its user, its source and its date, those already given are kept.
   *
   * @param array{id: ?string, name: ?string} $user
   * @param ActivitySource                    $source
   * @param \DateTimeImmutable                $createdAt
   *
   * @return self
   */
  public function complete(array $user, ActivitySource $source, \DateTimeImmutable $createdAt): self
  {
    $known = null !== $this->userId || null !== $this->userName;

    return new self(
      $this->action,
      $this->module,
      $this->objectClass,
      $this->objectId,
      $this->label,
      $this->changes,
      $this->source ?? $source,
      $known ? $this->userId : $user['id'],
      $known ? $this->userName : $user['name'],
      $this->createdAt ?? $createdAt,
    );
  }
}
