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

use Austral\ActivityBundle\Tests\Fixtures\Admin\PostAdmin;
use Austral\ActivityBundle\Tests\Fixtures\Content\Post;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Page\BatchActions;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The actions of the admin in the log: one entry by action, none without a change.
 */
final class RecordingTest extends AdminWebTestCase
{
  public function testACreationThenAnUpdate(): void
  {
    $user = $this->login('root');
    $form = $this->page('/posts/new')->filter('form[name="form"]')->form();
    $this->client->submit($form, ['form[name]' => 'First', 'form[title]' => 'Hello', 'form[apiSecret]' => 'first secret']);
    self::assertResponseRedirects();

    $entries = $this->entries();
    self::assertCount(1, $entries);
    $id = $entries[0]['object_id'];
    self::assertSame(['create', 'posts', Post::class, 'First', $user->getId(), (string) $user, 'admin'], [$entries[0]['action'], $entries[0]['module'], $entries[0]['object_class'], $entries[0]['label'], $entries[0]['user_id'], $entries[0]['user_name'], $entries[0]['source']]);
    self::assertSame(['before' => null, 'after' => 'First'], $entries[0]['changes']['name']);
    self::assertSame(['before' => null, 'after' => 'Hello'], $entries[0]['changes']['title[en]']);
    self::assertNotNull($this->doctrine()->find(Post::class, $id));

    $form = $this->page("/posts/{$id}/edit")->filter('form[name="form"]')->form();
    $this->client->submit($form);
    self::assertResponseRedirects();
    self::assertCount(1, $this->entries(), 'Saved without a change.');

    $this->client->submit($form, ['form[title]' => 'Good morning', 'form[apiSecret]' => 'second secret']);
    $entries = $this->entries();
    self::assertCount(2, $entries);
    self::assertSame('update', $entries[1]['action']);
    self::assertEquals(['title[en]' => ['before' => 'Hello', 'after' => 'Good morning'], 'apiSecret' => ['before' => '***', 'after' => '***']], $entries[1]['changes']);
    self::assertStringNotContainsString(' secret', (string) json_encode($entries));
  }

  /**
   * The account of the user: his password is changed, never written.
   */
  public function testThePasswordOfAUser(): void
  {
    $this->login('root');
    $form = $this->page('/me')->filter('form[name="form"]')->form();
    $values = ['form[firstname]' => 'Zoe'];
    foreach (array_keys($form->getValues()) as $name)
    {
      $values += str_contains($name, 'plainPassword') ? [$name => 'New-passw0rd-of-the-user'] : [];
      $values += str_contains($name, 'currentPassword') ? [$name => 'secret'] : [];
    }
    self::assertGreaterThan(1, \count($values));
    $this->client->submit($form, $values);
    self::assertResponseRedirects();

    $entries = $this->entries();
    self::assertCount(1, $entries);
    self::assertSame(['before' => null, 'after' => 'Zoe'], $entries[0]['changes']['firstname'] ?? null);
    self::assertSame(['before' => '***', 'after' => '***'], $entries[0]['changes']['password'] ?? null);
    self::assertStringNotContainsString('New-passw0rd', (string) json_encode($entries));
  }

  public function testTheValuesAreOptional(): void
  {
    $this->start(['changes' => ['enabled' => false]]);
    [$id] = $this->posts('First');
    $this->login('root');

    $this->client->submit($this->page("/posts/{$id}/edit")->filter('form[name="form"]')->form(), ['form[name]' => 'Second']);

    self::assertSame(['update'], $this->actions());
    self::assertSame([], $this->entries()[0]['changes']);
  }

  public function testTheDeletion(): void
  {
    [$id] = $this->posts('First');
    $this->login('root');

    $this->post("/posts/{$id}/delete");

    $entries = $this->entries();
    self::assertCount(1, $entries);
    self::assertSame(['delete', $id, 'First', Post::class], [$entries[0]['action'], $entries[0]['object_id'], $entries[0]['label'], $entries[0]['object_class']]);
  }

  /**
   * One entry by post, not one more for the action itself.
   */
  public function testTheDeletionOfASelectionAndOfTheWholeList(): void
  {
    $ids = $this->posts('A', 'B', 'C', 'D');
    $this->login('root');

    $this->post('/posts/batch', ['action' => 'delete', 'ids' => \array_slice($ids, 0, 2)]);
    self::assertSame(['delete', 'delete'], $this->actions());
    $this->post('/posts/delete-all');

    self::assertSame(['delete', 'delete', 'delete', 'delete'], $this->actions());
    self::assertSame(['A', 'B', 'C', 'D'], array_column($this->entries(), 'label'));
  }

  public function testAChangeFromTheList(): void
  {
    [$first, $second] = $this->posts('A', 'B');
    $this->login('root');

    self::assertSame(302, $this->post("/posts/{$first}/toggle/enabled", ['value' => '1']));
    self::assertSame(['change'], $this->actions());
    self::assertSame(['enabled' => ['before' => false, 'after' => true]], $this->entries()[0]['changes']);

    // The first post already has the value: nothing for it
    self::assertSame(302, $this->post('/posts/batch', ['action' => 'change.enabled', 'value' => '1', 'ids' => [$first, $second]]));
    self::assertSame(['change', 'change'], $this->actions());
    self::assertSame($second, $this->entries()[1]['object_id']);
  }

  public function testTheDuplication(): void
  {
    [$id] = $this->posts('A');
    $this->login('root');

    $this->post("/posts/{$id}/duplicate");

    self::assertSame(['duplicate'], $this->actions());
    $copy = $this->entries()[0]['object_id'];
    self::assertNotSame($id, $copy);
    self::assertNotNull($this->doctrine()->find(Post::class, $copy), 'The entry is about the copy.');
  }

  public function testTheSort(): void
  {
    $ids = $this->posts('A', 'B', 'C');
    $this->login('root');

    $this->post('/posts/sort', ['ids' => [$ids[1], $ids[0]]]);
    self::assertSame(['sort'], $this->actions(), 'One entry for the list.');
    self::assertEquals(['A' => ['before' => 1, 'after' => 2], 'B' => ['before' => 2, 'after' => 1]], $this->entries()[0]['changes']);

    $this->post('/posts/sort', ['ids' => [$ids[1], $ids[0]]]);
    self::assertSame(['sort'], $this->actions(), 'The same order.');
  }

  public function testAnActionOfTheApplicationOnASelection(): void
  {
    $ids = $this->posts('A', 'B');
    $this->login('root');

    $this->post('/posts/batch', ['action' => PostAdmin::BATCH_ACTION, 'ids' => $ids]);

    self::assertSame(['batch', 'batch'], $this->actions());
    self::assertSame(['A', 'B'], array_column($this->entries(), 'label'));
    self::assertSame([PostAdmin::BATCH_ACTION], array_keys($this->entries()[0]['changes']));
  }

  /**
   * Announced, then refused by another listener before the save.
   */
  public function testTheAbandonedActions(): void
  {
    $ids = $this->posts('A', 'B');
    $this->login('root');
    $this->csrfToken();
    foreach ([AdminEvents::TOGGLE, AdminEvents::SORT, AdminEvents::DUPLICATE, AdminEvents::DELETE_BEFORE] as $event)
    {
      $this->dispatcher()->addListener($event, static fn () => throw new AccessDeniedException('Expected.'));
    }

    self::assertSame(403, $this->post("/posts/{$ids[0]}/toggle/enabled", ['value' => '1']));
    self::assertSame(403, $this->post('/posts/sort', ['ids' => array_reverse($ids)]));
    self::assertSame(403, $this->post("/posts/{$ids[0]}/duplicate"));
    self::assertSame(403, $this->post("/posts/{$ids[0]}/delete"));

    self::assertSame([], $this->entries());
  }

  /**
   * The entities of a selection are saved by chunks: an error in the second one leaves the first one saved, and recorded.
   */
  public function testABatchThatFailsAfterItsFirstChunk(): void
  {
    $ids = $this->posts(...array_map(static fn (int $number): string => "Post {$number}", range(1, BatchActions::CHUNK + 2)));
    $this->login('root');
    $this->csrfToken();
    $changed = 0;
    $this->dispatcher()->addListener(AdminEvents::TOGGLE, static function () use (&$changed): void {
      if (++$changed > BatchActions::CHUNK + 1)
      {
        throw new AccessDeniedException('Expected.');
      }
    });

    self::assertSame(403, $this->post('/posts/batch', ['action' => 'change.enabled', 'value' => '1', 'ids' => $ids]));

    $this->doctrine()->clear();
    $saved = array_map(static fn (Post $post): string => $post->getId(), $this->doctrine()->getRepository(Post::class)->findBy(['enabled' => true]));
    self::assertCount(BatchActions::CHUNK, $saved);
    self::assertSame(array_fill(0, BatchActions::CHUNK, 'change'), $this->actions());
    self::assertEqualsCanonicalizing($saved, array_column($this->entries(), 'object_id'));
  }

  /**
   * The post is deleted, then a listener fails: the deletion is a fact.
   */
  public function testAnExceptionAfterTheDeletion(): void
  {
    [$id] = $this->posts('A');
    $this->login('root');
    $this->csrfToken();
    $this->dispatcher()->addListener(AdminEvents::DELETE_AFTER, static fn () => throw new AccessDeniedException('Expected.'), -2000);

    self::assertSame(403, $this->post("/posts/{$id}/delete"));

    self::assertNull($this->doctrine()->find(Post::class, $id));
    self::assertSame(['delete'], $this->actions());
  }

  /**
   * The state of the listeners is empty after the reset of the services, between two requests of a worker.
   */
  public function testTheNextRequestAfterAReset(): void
  {
    [$id] = $this->posts('A');
    $this->login('root');
    $this->post("/posts/{$id}/toggle/enabled", ['value' => '1']);
    $resetter = static::getContainer()->get('services_resetter');
    self::assertTrue(method_exists($resetter, 'reset'));

    $resetter->reset();
    $this->login('root');
    $this->page('/posts');

    self::assertSame(['change'], $this->actions());
  }

  public function testTheMissingTable(): void
  {
    [$id] = $this->posts('A');
    $this->login('root');
    $this->csrfToken();
    $this->doctrine()->getConnection()->executeStatement('DROP TABLE austral_activity');

    self::assertSame(302, $this->post("/posts/{$id}/delete"));

    self::assertNull($this->doctrine()->find(Post::class, $id));
  }

  public function testTheLogDisabled(): void
  {
    $this->start(['enabled' => false]);
    [$id] = $this->posts('A');
    $this->login('root');

    self::assertSame(302, $this->post("/posts/{$id}/delete"));

    self::assertSame([], $this->entries());
    $this->page('/log/activity');
  }

  public function testTheExcludedModule(): void
  {
    $this->start(['modules' => ['exclude' => ['posts']]]);
    $ids = $this->posts('A', 'B');
    $this->login('root');

    $this->post("/posts/{$ids[0]}/toggle/enabled", ['value' => '1']);
    $this->post("/posts/{$ids[0]}/delete");
    self::assertSame([], $this->entries());
    $this->post("/owned/{$ids[1]}/delete");

    self::assertSame(['owned'], array_column($this->entries(), 'module'));
  }

  public function testTheActionsNotRecorded(): void
  {
    $this->start(['actions' => ['delete']]);
    [$id] = $this->posts('A');
    $this->login('root');

    $this->post("/posts/{$id}/toggle/enabled", ['value' => '1']);
    $this->post("/posts/{$id}/delete");

    self::assertSame(['delete'], $this->actions());
  }
}
