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

namespace Austral\ActivityBundle\Tests\Change;

use Austral\ActivityBundle\Change\ChangeTracker;
use Austral\ActivityBundle\Tests\ActivityTestCase;
use Austral\ActivityBundle\Tests\Fixtures\Content\Line;
use Austral\ActivityBundle\Tests\Fixtures\Content\Post;
use Austral\ActivityBundle\Tests\Fixtures\Content\PostStatus;
use Austral\ActivityBundle\Tests\Fixtures\Content\PostTranslate;
use Austral\ActivityBundle\Tests\Fixtures\Content\Tag;

/**
 * The values before and after, read from what Doctrine saves.
 */
final class ChangeTrackerTest extends ActivityTestCase
{
  private ChangeTracker $tracker;
  private Post $post;

  protected function setUp(): void
  {
    parent::setUp();
    $tracker = $this->services()->get(ChangeTracker::class);
    self::assertInstanceOf(ChangeTracker::class, $tracker);
    $this->tracker = $tracker;
    $this->post = new Post('First')->translate('en', 'Hello');
    $this->post->tags->add(new Tag('red'));
    $this->post->addLine(new Line('L1'));
    $this->post->day = new \DateTimeImmutable('2026-01-01 08:00:00 UTC');
    $this->save($this->post);
  }

  public function testNothingWithoutWatch(): void
  {
    $this->post->setName('Second');
    $this->doctrine->flush();

    self::assertNull($this->tracker->take($this->post));
  }

  public function testTheSimpleFields(): void
  {
    $changes = $this->changes(static function (Post $post): void {
      $post->setName('Second');
      $post->enabled = true;
      $post->status = PostStatus::Published;
      $post->day = new \DateTimeImmutable('2026-02-01 08:00:00 UTC');
    });

    self::assertEquals([
      'name' => ['before' => 'First', 'after' => 'Second'],
      'enabled' => ['before' => false, 'after' => true],
      'status' => ['before' => 'draft', 'after' => 'published'],
      'day' => ['before' => '2026-01-01T08:00:00+00:00', 'after' => '2026-02-01T08:00:00+00:00'],
    ], $changes);
  }

  public function testAValueRemoved(): void
  {
    self::assertSame(['day' => ['before' => '2026-01-01T08:00:00+00:00', 'after' => null]], $this->changes(static function (Post $post): void {
      $post->day = null;
    }));
  }

  /**
   * Saved without a change: an equal date in a new object, or the date of the update alone.
   */
  public function testNoChange(): void
  {
    self::assertSame([], $this->changes(static function (Post $post): void {
      $post->day = new \DateTimeImmutable('2026-01-01 08:00:00 UTC');
      $post->updated = new \DateTimeImmutable();
    }));
    self::assertEmpty($this->changes(static function (Post $post): void {}));
  }

  public function testTheTranslations(): void
  {
    $changes = $this->changes(static function (Post $post): void {
      $post->setCurrentLanguage('en');
      $translate = $post->getTranslateCurrent();
      self::assertInstanceOf(PostTranslate::class, $translate);
      $translate->setTitle('Good morning');
      $post->translate('fr', 'Bonjour');
    });

    self::assertEquals([
      'title[en]' => ['before' => 'Hello', 'after' => 'Good morning'],
      'title[fr]' => ['before' => null, 'after' => 'Bonjour'],
    ], $changes);
  }

  public function testTheTags(): void
  {
    $blue = new Tag('blue');
    $changes = $this->changes(static function (Post $post) use ($blue): void {
      $post->tags->clear();
      $post->tags->add($blue);
    });

    self::assertSame(['before' => ['red'], 'after' => ['blue']], $changes['tags'] ?? null);
  }

  /**
   * Read again from the database: clear() empties the collection without loading it.
   */
  public function testTheTagsNotLoaded(): void
  {
    $this->doctrine->clear();
    $post = $this->doctrine->find(Post::class, $this->post->getId());
    self::assertNotNull($post);
    $this->post = $post;

    self::assertSame(['tags' => ['before' => ['red'], 'after' => null]], $this->changes(static function (Post $post): void {
      $post->tags->clear();
    }));
  }

  public function testTheLines(): void
  {
    $changes = $this->changes(static function (Post $post): void {
      $line = $post->lines->first();
      self::assertInstanceOf(Line::class, $line);
      $line->quantity = 5;
      $post->addLine(new Line('L2'));
    });
    self::assertEquals([
      'lines[L1].quantity' => ['before' => 1, 'after' => 5],
      'lines[L2]' => ['before' => null, 'after' => 'L2'],
    ], $changes);

    self::assertSame(['lines[L1]' => ['before' => 'L1', 'after' => null]], $this->changes(static function (Post $post): void {
      $post->lines->remove(0);
    }));
  }

  public function testTheSecrets(): void
  {
    $this->post->apiSecret = 'first secret';
    $this->post->options = ['color' => 'red', 'token' => 'first token'];
    $this->doctrine->flush();

    $changes = $this->changes(static function (Post $post): void {
      $post->apiSecret = 'second secret';
      $post->options = ['color' => 'blue', 'token' => 'second token'];
    });

    self::assertSame(['before' => '***', 'after' => '***'], $changes['apiSecret'] ?? null, 'The change is known, not the values.');
    self::assertSame(['before' => '{"color":"red","token":"***"}', 'after' => '{"color":"blue","token":"***"}'], $changes['options'] ?? null);
  }

  /**
   * Several flushes in the action: the first value before, the last value after.
   */
  public function testTwoFlushes(): void
  {
    $this->tracker->watch($this->post);
    $this->post->setName('Second');
    $this->doctrine->flush();
    $this->post->setName('Third');
    $this->doctrine->flush();
    self::assertSame(['name' => ['before' => 'First', 'after' => 'Third']], $this->tracker->take($this->post));

    $this->tracker->watch($this->post);
    $this->post->setName('Fourth');
    $this->doctrine->flush();
    $this->post->setName('Third');
    $this->doctrine->flush();
    self::assertSame([], $this->tracker->take($this->post), 'Back to the first value.');
  }

  public function testTheReset(): void
  {
    $this->tracker->watch($this->post);
    $this->tracker->reset();
    $this->post->setName('Second');
    $this->doctrine->flush();

    self::assertNull($this->tracker->take($this->post));
  }

  /**
   * Saved for certain: after the flush, not before it, and not in a transaction that can still be rolled back.
   */
  public function testSavedOrNot(): void
  {
    self::assertFalse($this->tracker->isSaved($this->post), 'Not watched.');
    $this->tracker->watch($this->post);
    $this->post->setName('Second');
    self::assertFalse($this->tracker->isSaved($this->post), 'Not saved yet.');
    $this->doctrine->flush();
    self::assertTrue($this->tracker->isSaved($this->post));
    $this->tracker->take($this->post);
    self::assertFalse($this->tracker->isSaved($this->post), 'Not watched any more.');

    $this->tracker->watch($this->post);
    $this->doctrine->getConnection()->beginTransaction();
    $this->post->setName('Third');
    $this->doctrine->flush();
    $this->doctrine->getConnection()->rollBack();
    self::assertFalse($this->tracker->isSaved($this->post), 'Rolled back.');
  }

  /**
   * What the log remembers of a change of the post.
   *
   * @param \Closure(Post): void $change
   *
   * @return array<string, array{before: mixed, after: mixed}>|null
   */
  private function changes(\Closure $change): ?array
  {
    $this->tracker->watch($this->post);
    $change($this->post);
    $this->doctrine->flush();

    return $this->tracker->take($this->post);
  }
}
