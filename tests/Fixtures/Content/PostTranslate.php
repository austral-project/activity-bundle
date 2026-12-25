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

namespace Austral\ActivityBundle\Tests\Fixtures\Content;

use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Translation of a post.
 *
 * @extends Entity<Post>
 *
 * @implements TranslateChildInterface<Post>
 */
#[ORM\Table(name: 'post_translate')]
#[ORM\Entity]
class PostTranslate extends Entity implements TranslateChildInterface
{
  /** @use EntityTranslateChildTrait<Post> */
  use EntityTranslateChildTrait;

  #[ORM\Column(type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var TranslateMasterInterface<Post>
   */
  #[ORM\ManyToOne(targetEntity: Post::class, inversedBy: 'translates')]
  #[ORM\JoinColumn(name: 'master_id', referencedColumnName: 'id', nullable: false)]
  protected TranslateMasterInterface $master;

  #[ORM\Column(type: Types::TEXT)]
  protected string $title = '';

  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::v7()->toRfc4122();
  }

  public function getTitle(): string
  {
    return $this->title;
  }

  public function setTitle(?string $title): self
  {
    $this->title = $title ?? '';

    return $this;
  }
}
