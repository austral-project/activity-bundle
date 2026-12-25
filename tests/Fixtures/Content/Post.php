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
use Austral\Contracts\Trash\TrashableInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateMasterTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * A translated post, with a field of each kind.
 *
 * @extends Entity<Post>
 *
 * @implements TranslateMasterInterface<Post>
 */
#[ORM\Table(name: 'post')]
#[ORM\Entity(repositoryClass: PostRepository::class)]
class Post extends Entity implements TranslateMasterInterface, TrashableInterface, \Stringable
{
  /** @use EntityTranslateMasterTrait<Post> */
  use EntityTranslateMasterTrait;

  #[ORM\Column(type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var Collection<int, TranslateChildInterface<Post>>
   */
  #[ORM\OneToMany(targetEntity: PostTranslate::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  #[ORM\Column(type: Types::STRING, length: 50)]
  protected string $name = '';

  #[ORM\Column(type: Types::BOOLEAN)]
  public bool $enabled = false;

  #[ORM\Column(type: Types::INTEGER)]
  public int $position = 0;

  #[ORM\Column(type: Types::STRING, length: 20, enumType: PostStatus::class)]
  public PostStatus $status = PostStatus::Draft;

  /**
   * @var array<string, mixed>
   */
  #[ORM\Column(type: Types::JSON)]
  public array $options = [];

  #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
  public ?string $apiSecret = null;

  #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
  public ?\DateTimeImmutable $day = null;

  #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
  public ?\DateTimeImmutable $updated = null;

  /**
   * @var Collection<int, Tag>
   */
  #[ORM\ManyToMany(targetEntity: Tag::class, cascade: ['persist'])]
  public Collection $tags;

  /**
   * @var Collection<int, Line>
   */
  #[ORM\OneToMany(targetEntity: Line::class, mappedBy: 'post', cascade: ['persist', 'remove'], orphanRemoval: true)]
  public Collection $lines;

  public function __construct(string $name = '')
  {
    parent::__construct();
    $this->id = Uuid::v7()->toRfc4122();
    $this->name = $name;
    $this->translates = new ArrayCollection();
    $this->tags = new ArrayCollection();
    $this->lines = new ArrayCollection();
  }

  public function __toString(): string
  {
    return $this->name;
  }

  public function getName(): string
  {
    return $this->name;
  }

  public function setName(?string $name): self
  {
    $this->name = $name ?? '';

    return $this;
  }

  public function getTranslateClassname(): string
  {
    return PostTranslate::class;
  }

  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    $translate = new PostTranslate();
    $translate->setMaster($this);
    $translate->setIsReferent(0 === \count($this->getTranslatesByLanguage()));
    $translate->setLanguage($this->getLanguageCurrent());
    $this->setTranslateCurrent($translate);

    return $translate;
  }

  /**
   * A new translation in a language.
   */
  public function translate(string $language, string $title): self
  {
    $this->setCurrentLanguage($language);
    $translate = $this->createNewTranslateByLanguage();
    \assert($translate instanceof PostTranslate);
    $translate->setTitle($title);

    return $this;
  }

  public function addLine(Line $line): self
  {
    $line->post = $this;
    $this->lines->add($line);

    return $this;
  }
}
