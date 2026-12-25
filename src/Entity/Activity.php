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

namespace Austral\ActivityBundle\Entity;

use Austral\ActivityBundle\Entity\Interfaces\ActivityInterface;
use Austral\ActivityBundle\Enum\ActivityAction;
use Austral\ActivityBundle\Enum\ActivitySource;
use Austral\EntityBundle\Entity\Entity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Austral Activity.
 *
 * One line by action done by a user. The rows are written by the ActivityWriter (DBAL), so the names of the columns
 * are fixed: an application can add nullable columns, not rename these. There is no setter: an entry is never
 * changed. The object and the user are not associations: the entry stays after their deletion.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 */
#[ORM\MappedSuperclass]
abstract class Activity extends Entity implements ActivityInterface
{
  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var ActivityAction
   */
  #[ORM\Column(name: 'action', type: Types::STRING, length: 20, enumType: ActivityAction::class)]
  protected ActivityAction $action = ActivityAction::Update;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'module', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $module = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'object_class', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $objectClass = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'object_id', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $objectId = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'label', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $label = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'user_id', type: Types::STRING, length: 40, nullable: true)]
  protected ?string $userId = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'user_name', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $userName = null;

  /**
   * @var ActivitySource
   */
  #[ORM\Column(name: 'source', type: Types::STRING, length: 20, enumType: ActivitySource::class)]
  protected ActivitySource $source = ActivitySource::Other;

  /**
   * @var array<string, array{before: mixed, after: mixed}>
   */
  #[ORM\Column(name: 'changes', type: Types::JSON)]
  protected array $changes = [];

  /**
   * @var \DateTimeImmutable
   */
  #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
  protected \DateTimeImmutable $createdAt;

  /**
   * Activity constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::v7()->toRfc4122();
    $this->createdAt = new \DateTimeImmutable();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->label ?? $this->module ?? $this->action->value;
  }

  /**
   * arrayObject
   * The entry without its changes: they can hold personal data.
   *
   * @return array<string, mixed>
   */
  public function arrayObject(): array
  {
    return [
      'id' => $this->getId(),
      'action' => $this->action->value,
      'module' => $this->module,
      'objectClass' => $this->objectClass,
      'objectId' => $this->objectId,
      'label' => $this->label,
      'userId' => $this->userId,
      'userName' => $this->userName,
      'source' => $this->source->value,
      'createdAt' => $this->createdAt->format(\DATE_ATOM),
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function getAction(): ActivityAction
  {
    return $this->action;
  }

  /**
   * {@inheritDoc}
   */
  public function getModule(): ?string
  {
    return $this->module;
  }

  /**
   * {@inheritDoc}
   */
  public function getObjectClass(): ?string
  {
    return $this->objectClass;
  }

  /**
   * {@inheritDoc}
   */
  public function getObjectId(): ?string
  {
    return $this->objectId;
  }

  /**
   * {@inheritDoc}
   */
  public function getLabel(): ?string
  {
    return $this->label;
  }

  /**
   * {@inheritDoc}
   */
  public function getUserId(): ?string
  {
    return $this->userId;
  }

  /**
   * {@inheritDoc}
   */
  public function getUserName(): ?string
  {
    return $this->userName;
  }

  /**
   * {@inheritDoc}
   */
  public function getSource(): ActivitySource
  {
    return $this->source;
  }

  /**
   * {@inheritDoc}
   */
  public function getChanges(): array
  {
    return $this->changes;
  }

  /**
   * {@inheritDoc}
   */
  public function getCreatedAt(): \DateTimeImmutable
  {
    return $this->createdAt;
  }
}
