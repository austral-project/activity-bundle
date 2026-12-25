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

namespace Austral\ActivityBundle\Change;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Austral Object Describer.
 *
 * What the activity log keeps of an object: its class (the entity, not a proxy), its id and its label.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ObjectDescriber
{
  /**
   * ObjectDescriber constructor
   *
   * @param ManagerRegistry $doctrine
   */
  public function __construct(private readonly ManagerRegistry $doctrine)
  {
  }

  /**
   * describe
   *
   * @param object $object
   *
   * @return array{class: string, id: ?string, label: ?string}
   */
  public function describe(object $object): array
  {
    return ['class' => $this->className($object), 'id' => $this->id($object), 'label' => $this->label($object)];
  }

  /**
   * className
   *
   * @param object $object
   *
   * @return string
   */
  public function className(object $object): string
  {
    $manager = $this->doctrine->getManagerForClass($object::class);

    return $manager instanceof EntityManagerInterface ? $manager->getClassMetadata($object::class)->getName() : $object::class;
  }

  /**
   * id
   * The value of the identifier; the values of a composite identifier are joined by "-". Null for a new object.
   *
   * @param object $object
   *
   * @return string|null
   */
  public function id(object $object): ?string
  {
    $manager = $this->doctrine->getManagerForClass($object::class);
    if (!$manager instanceof EntityManagerInterface)
    {
      return null;
    }
    $values = [];
    foreach ($manager->getClassMetadata($object::class)->getIdentifierValues($object) as $value)
    {
      $values[] = \is_object($value) && !$value instanceof \Stringable ? (string) $this->id($value) : (string) $value;
    }
    $id = implode('-', $values);

    return '' !== $id ? $id : null;
  }

  /**
   * label
   * The object as a text, else null. Never throws: an object to read again from the database can be deleted.
   *
   * @param object $object
   *
   * @return string|null
   */
  public function label(object $object): ?string
  {
    try
    {
      $label = $object instanceof \Stringable ? trim((string) $object) : '';
    }
    catch (\Throwable)
    {
      return null;
    }

    return '' !== $label ? $label : null;
  }
}
