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

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Tag of the posts (ManyToMany).
 */
#[ORM\Table(name: 'tag')]
#[ORM\Entity]
class Tag implements \Stringable
{
  #[ORM\Column(type: Types::INTEGER)]
  #[ORM\GeneratedValue]
  #[ORM\Id]
  public ?int $id = null;

  public function __construct(#[ORM\Column(type: Types::STRING, length: 50)] public string $name = '')
  {
  }

  public function __toString(): string
  {
    return $this->name;
  }
}
