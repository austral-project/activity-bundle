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

namespace Austral\ActivityBundle\Tests\Bridge\Security;

use Austral\ActivityBundle\Tests\Bridge\Admin\AdminWebTestCase;
use Austral\ActivityBundle\Tests\Fixtures\Security\User;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * The logins and the logouts of the admin, and only of the admin.
 */
final class LoginRecordingTest extends AdminWebTestCase
{
  public function testTheLoginThenTheLogout(): void
  {
    $this->submitLogin('secret');
    $this->page('/');

    $entries = $this->entries();
    self::assertCount(1, $entries, 'Once by session, not once by page.');
    self::assertSame(['login', 'admin', null], [$entries[0]['action'], $entries[0]['source'], $entries[0]['module']]);
    self::assertSame($this->root()->getId(), $entries[0]['user_id']);
    self::assertSame((string) $this->root(), $entries[0]['user_name']);

    $this->client->request('GET', self::ADMIN.'/logout');
    self::assertSame(['login', 'logout'], $this->actions());
    self::assertSame($entries[0]['user_id'], $this->entries()[1]['user_id'], 'Written after the end of the session.');
  }

  public function testAWrongPassword(): void
  {
    $this->submitLogin('wrong');

    self::assertSame([], $this->entries());
  }

  /**
   * The password is right, the code is not given yet: not a login.
   */
  public function testTheSecondStep(): void
  {
    $this->start(twoFactor: true);
    $code = null;
    $this->dispatcher()->addListener('austral.security.two_factor.email_code_requested', static function (object $event) use (&$code): void {
      $code = get_object_vars($event)['code'] ?? (method_exists($event, 'getCode') ? $event->getCode() : null);
    });
    $table = $this->doctrine()->getClassMetadata(User::class)->getTableName();
    $this->doctrine()->getConnection()->executeStatement("UPDATE {$table} SET two_factor_method = 'email', two_factor_enabled_at = '2026-01-01 00:00:00'");
    $this->doctrine()->clear();

    $this->submitLogin('secret');
    $this->client->request('GET', self::ADMIN.'/login/2fa');
    self::assertResponseIsSuccessful();
    self::assertIsString($code);
    self::assertSame([], $this->entries());

    $this->client->request('POST', self::ADMIN.'/login/2fa/check', ['_auth_code' => $code]);

    self::assertSame(['login'], $this->actions());
    $this->page('/');
  }

  /**
   * The login of the customers of the site.
   */
  public function testAnotherFirewall(): void
  {
    $user = new InMemoryUser('customer', null);
    $passport = new SelfValidatingPassport(new UserBadge('customer', static fn (): InMemoryUser => $user));
    foreach (['site', 'austral_admin'] as $firewall)
    {
      $token = new PostAuthenticationToken($user, $firewall, []);
      $this->dispatcher()->dispatch(new LoginSuccessEvent($this->createStub(AuthenticatorInterface::class), $passport, $token, Request::create('/'), null, $firewall));
      $this->dispatcher()->dispatch(new LogoutEvent(Request::create('/'), new UsernamePasswordToken($user, $firewall)));
    }
    $this->dispatcher()->dispatch(new LogoutEvent(Request::create('/'), null));

    self::assertSame(['login', 'logout'], $this->actions(), 'Those of austral_admin.');
  }

  private function root(): User
  {
    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => 'root']);
    self::assertInstanceOf(User::class, $user);

    return $user;
  }

  private function submitLogin(string $password): void
  {
    $form = $this->page('/login')->filter('form')->form();
    $values = [];
    foreach (array_keys($form->getValues()) as $name)
    {
      $values += str_contains($name, 'username') ? [$name => 'root'] : [];
      $values += str_contains($name, 'password') ? [$name => $password] : [];
    }
    self::assertCount(2, $values);
    $this->client->submit($form, $values);
    self::assertResponseRedirects();
  }
}
