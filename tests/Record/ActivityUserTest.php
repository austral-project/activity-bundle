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

namespace Austral\ActivityBundle\Tests\Record;

use Austral\ActivityBundle\Record\ActivityUser;
use Austral\ActivityBundle\Tests\Fixtures\Security\User;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Who did the action.
 */
final class ActivityUserTest extends TestCase
{
  public function testNobody(): void
  {
    foreach ([new ActivityUser(), new ActivityUser(new TokenStorage())] as $user)
    {
      self::assertSame(['id' => null, 'name' => null], $user->current());
    }
  }

  public function testTheUserOfTheAdmin(): void
  {
    $user = new User();
    $user->setUsername('jane')->setEmail('jane@austral.dev')->setFirstname('Jane');
    $storage = new TokenStorage();
    $storage->setToken(new UsernamePasswordToken($user, 'austral_admin'));

    self::assertSame(['id' => $user->getId(), 'name' => (string) $user], new ActivityUser($storage)->current());
  }

  public function testAnotherUser(): void
  {
    self::assertSame(['id' => null, 'name' => 'api'], new ActivityUser()->describe(new InMemoryUser('api', null)));
  }
}
