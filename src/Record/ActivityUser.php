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

use Austral\Contracts\Entity\EntityInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Austral Activity User.
 *
 * Id and name of the user of an action: the user of the session, or the one of a login. No user in the console and
 * the workers.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ActivityUser
{
  /**
   * ActivityUser constructor
   *
   * @param TokenStorageInterface|null $tokenStorage symfony/security-core is optional
   */
  public function __construct(private readonly ?TokenStorageInterface $tokenStorage = null)
  {
  }

  /**
   * current
   *
   * @return array{id: ?string, name: ?string}
   */
  public function current(): array
  {
    return $this->describe($this->tokenStorage?->getToken()?->getUser());
  }

  /**
   * describe
   *
   * @param UserInterface|null $user
   *
   * @return array{id: ?string, name: ?string}
   */
  public function describe(?UserInterface $user): array
  {
    if (null === $user)
    {
      return ['id' => null, 'name' => null];
    }

    return [
      'id' => $user instanceof EntityInterface ? $user->getId() : null,
      'name' => $user instanceof \Stringable ? (string) $user : $user->getUserIdentifier(),
    ];
  }
}
