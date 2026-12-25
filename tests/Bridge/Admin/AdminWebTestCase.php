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

namespace Austral\ActivityBundle\Tests\Bridge\Admin;

use Austral\ActivityBundle\Enum\ActivityAction;
use Austral\ActivityBundle\Record\ActivityRecord;
use Austral\ActivityBundle\Record\ActivityRecorder;
use Austral\ActivityBundle\Tests\Fixtures\AdminKernel;
use Austral\ActivityBundle\Tests\Fixtures\Content\Post;
use Austral\ActivityBundle\Tests\Fixtures\ExceptionHandlersTrait;
use Austral\ActivityBundle\Tests\Fixtures\Security\Group;
use Austral\ActivityBundle\Tests\Fixtures\Security\Role;
use Austral\ActivityBundle\Tests\Fixtures\Security\User;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The test application on an empty database, with root and an editor whose group gives the roles of the test.
 */
abstract class AdminWebTestCase extends WebTestCase
{
  use ExceptionHandlersTrait;

  protected const string ADMIN = '/austral-admin';

  protected KernelBrowser $client;

  private ?string $token = null;

  /**
   * @param array<string, mixed> $options
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new AdminKernel($options['activity'] ?? [], $options['trash'] ?? false, $options['twoFactor'] ?? false);
  }

  protected function setUp(): void
  {
    $this->start();
  }

  protected function tearDown(): void
  {
    parent::tearDown();
    self::restoreExceptionHandlers();
  }

  /**
   * The application, with another configuration if the test needs it.
   *
   * @param array<string, mixed> $activity configuration austral_activity
   */
  protected function start(array $activity = [], bool $trash = false, bool $twoFactor = false): void
  {
    self::ensureKernelShutdown();
    $this->token = null;
    $this->client = static::createClient(['activity' => $activity, 'trash' => $trash, 'twoFactor' => $twoFactor]);
    $this->client->disableReboot();
    $doctrine = $this->doctrine();
    $schemaTool = new SchemaTool($doctrine);
    $metadata = $doctrine->getMetadataFactory()->getAllMetadata();
    $schemaTool->dropSchema($metadata);
    $schemaTool->createSchema($metadata);
    $this->user('root', UserInterface::USER_TYPE_ROOT);
  }

  protected function doctrine(): EntityManagerInterface
  {
    /* @var EntityManagerInterface */
    return static::getContainer()->get('doctrine.orm.entity_manager');
  }

  protected function dispatcher(): EventDispatcherInterface
  {
    /* @var EventDispatcherInterface */
    return static::getContainer()->get('event_dispatcher');
  }

  /**
   * An entry saved by the recorder, outside a request.
   *
   * @param array<string, mixed> $values arguments of ActivityRecord
   *
   * @return string its id
   */
  protected function record(array $values = []): string
  {
    $recorder = static::getContainer()->get('austral.activity.recorder');
    self::assertInstanceOf(ActivityRecorder::class, $recorder);
    $recorder->record(new ActivityRecord(...$values + ['action' => ActivityAction::Update]));
    $entries = $this->entries();

    return $entries[\count($entries) - 1]['id'];
  }

  /**
   * The entries of the log, from the first to the last.
   *
   * @return list<array<string, mixed>>
   */
  protected function entries(): array
  {
    return array_map(
      static fn (array $row): array => ['changes' => json_decode((string) $row['changes'], true)] + $row,
      $this->doctrine()->getConnection()->fetchAllAssociative('SELECT * FROM austral_activity ORDER BY id'),
    );
  }

  /**
   * @return list<string>
   */
  protected function actions(): array
  {
    return array_column($this->entries(), 'action');
  }

  /**
   * Posts saved without the admin: nothing in the log.
   *
   * @return list<string> their ids
   */
  protected function posts(string ...$names): array
  {
    $ids = [];
    foreach ($names as $name)
    {
      $post = new Post($name)->translate('en', "Title of {$name}");
      $post->position = \count($ids) + 1;
      $this->doctrine()->persist($post);
      $ids[] = $post->getId();
    }
    $this->doctrine()->flush();
    $this->doctrine()->clear();

    return $ids;
  }

  /**
   * @param list<string> $roles
   */
  protected function editor(array $roles): void
  {
    $group = new Group();
    $group->setName('Editors')->setKeyname('editors');
    foreach ($roles as $name)
    {
      $role = new Role();
      $role->setRole($name)->setName($name);
      $this->doctrine()->persist($role);
      $group->addRole($role);
    }
    $this->doctrine()->persist($group);
    $this->user('editor', UserInterface::USER_TYPE_ADMIN)->addGroup($group);
    $this->doctrine()->flush();
  }

  protected function user(string $username, string $type): User
  {
    $user = new User();
    $user->setUsername($username)->setEmail("{$username}@austral.dev")->setIsActive(true)->setTypeUser($type)->setLanguage('en');
    $user->setPassword('secret');
    $this->doctrine()->persist($user);
    $this->doctrine()->flush();

    return $user;
  }

  protected function login(string $username): User
  {
    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => $username]);
    self::assertInstanceOf(User::class, $user);
    $this->client->loginUser($user, 'austral_admin');
    $this->token = null;

    return $user;
  }

  /**
   * A page of the admin, which must be displayed.
   */
  protected function page(string $url): Crawler
  {
    $crawler = $this->client->request('GET', self::ADMIN.$url);
    self::assertResponseIsSuccessful();

    return $crawler;
  }

  /**
   * An action of the admin, with the CSRF token of the page.
   *
   * @param array<string, mixed> $data
   *
   * @return int the status of the response
   */
  protected function post(string $url, array $data = []): int
  {
    $this->client->request('POST', self::ADMIN.$url, $data + ['_token' => $this->csrfToken()]);

    return $this->client->getResponse()->getStatusCode();
  }

  /**
   * CSRF token of the admin, read once from a page of the admin.
   */
  protected function csrfToken(): string
  {
    if (null === $this->token)
    {
      $meta = $this->page('/')->filter('meta[name="austral-admin-csrf-token"]');
      self::assertGreaterThan(0, $meta->count(), 'No CSRF token.');
      $this->token = (string) $meta->first()->attr('content');
    }

    return $this->token;
  }

  protected function assertPageContains(string ...$texts): void
  {
    foreach ($texts as $text)
    {
      self::assertTrue(str_contains($this->html(), $text), "Not in the page: {$text}");
    }
  }

  protected function assertPageNotContains(string ...$texts): void
  {
    foreach ($texts as $text)
    {
      self::assertFalse(str_contains($this->html(), $text), "In the page: {$text}");
    }
  }

  /**
   * The source of the page: the texts are escaped in it.
   */
  protected function html(): string
  {
    return (string) $this->client->getResponse()->getContent();
  }
}
