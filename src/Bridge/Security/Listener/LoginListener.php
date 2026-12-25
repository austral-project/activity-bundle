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

namespace Austral\ActivityBundle\Bridge\Security\Listener;

use Austral\ActivityBundle\Enum\ActivityAction;
use Austral\ActivityBundle\Record\ActivityRecord;
use Austral\ActivityBundle\Record\ActivityRecorder;
use Austral\ActivityBundle\Record\ActivityUser;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Austral Login Listener.
 *
 * Records the logins and the logouts of the firewall of the admin; not those of the other firewalls (members of the site,
 * API and MCP server, authenticated at each request).
 *
 * With the two-factor authentication (scheb/2fa-bundle), the event of the login is dispatched after the password, then
 * after the code: only the last one, without TwoFactorTokenInterface, is a login. A two-factor step left by the logout is
 * not a logout.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class LoginListener implements EventSubscriberInterface
{
  /**
   * Firewall of admin-bundle (AustralAdminBundle::FIREWALL).
   */
  public const string FIREWALL = 'austral_admin';

  /**
   * LoginListener constructor
   *
   * @param ActivityRecorder $recorder
   * @param ActivityUser     $user
   */
  public function __construct(
    private readonly ActivityRecorder $recorder,
    private readonly ActivityUser $user,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public static function getSubscribedEvents(): array
  {
    return [
      // After the listeners that can still refuse the login
      LoginSuccessEvent::class => ['onLogin', -1024],
      LogoutEvent::class => 'onLogout',
    ];
  }

  /**
   * onLogin
   *
   * @param LoginSuccessEvent $event
   *
   * @return void
   */
  public function onLogin(LoginSuccessEvent $event): void
  {
    if (self::FIREWALL === $event->getFirewallName())
    {
      $this->record(ActivityAction::Login, $event->getAuthenticatedToken());
    }
  }

  /**
   * onLogout
   *
   * @param LogoutEvent $event
   *
   * @return void
   */
  public function onLogout(LogoutEvent $event): void
  {
    // The event does not give the firewall: the token does. No token: the session was already closed
    $token = $event->getToken();
    if (null !== $token && method_exists($token, 'getFirewallName') && self::FIREWALL === $token->getFirewallName())
    {
      $this->record(ActivityAction::Logout, $token);
    }
  }

  /**
   * record
   *
   * @param ActivityAction $action
   * @param TokenInterface $token
   *
   * @return void
   */
  private function record(ActivityAction $action, TokenInterface $token): void
  {
    if ($token instanceof TwoFactorTokenInterface || null === $token->getUser())
    {
      return;
    }
    $user = $this->user->describe($token->getUser());
    $this->recorder->record(new ActivityRecord($action, label: $user['name'], userId: $user['id'], userName: $user['name']));
  }
}
