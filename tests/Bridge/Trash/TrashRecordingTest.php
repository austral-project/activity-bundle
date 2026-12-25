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

namespace Austral\ActivityBundle\Tests\Bridge\Trash;

use Austral\ActivityBundle\Tests\Bridge\Admin\AdminWebTestCase;
use Austral\ActivityBundle\Tests\Fixtures\Content\Post;
use Austral\ActivityBundle\Tests\Fixtures\Trash\TrashItem;
use Austral\TrashBundle\Trash\TrashManager;

/**
 * The trash in the log: each action once, with the module of the object.
 */
final class TrashRecordingTest extends AdminWebTestCase
{
  protected function setUp(): void
  {
    $this->start(trash: true);
  }

  public function testTheTrashThenTheRestorationThenThePurge(): void
  {
    [$id] = $this->posts('A');
    $this->login('root');

    $this->post("/posts/{$id}/delete");
    self::assertSame(['trash'], $this->actions());
    $this->post('/trash/'.$this->items()['A'].'/restore');
    self::assertSame(['trash', 'restore'], $this->actions());
    $this->post("/posts/{$id}/delete");
    $this->post('/trash/'.$this->items()['A'].'/delete');

    self::assertSame(['trash', 'restore', 'trash', 'purge'], $this->actions());
    foreach ($this->entries() as $entry)
    {
      self::assertSame(['posts', Post::class, $id, 'A', 'admin'], [$entry['module'], $entry['object_class'], $entry['object_id'], $entry['label'], $entry['source']]);
      self::assertNotNull($entry['user_name']);
    }
  }

  public function testTheBatchActionsAndTheEmptying(): void
  {
    $ids = $this->posts('A', 'B', 'C', 'D');
    $this->login('root');

    $this->post('/posts/batch', ['action' => 'delete', 'ids' => \array_slice($ids, 0, 2)]);
    $this->post('/posts/delete-all');
    self::assertSame(['trash', 'trash', 'trash', 'trash'], $this->actions());
    $items = $this->items();
    $this->post('/trash/batch', ['action' => 'restore', 'ids' => [$items['A']]]);
    $this->post('/trash/batch', ['action' => 'delete', 'ids' => [$items['B']]]);
    $this->post('/trash/delete-all');

    self::assertSame(['restore', 'purge', 'purge', 'purge'], \array_slice($this->actions(), 4));
  }

  /**
   * Outside the admin: no event of the admin, the trash tells it.
   */
  public function testTheTrashOfTheApplication(): void
  {
    [$id] = $this->posts('A');
    $trash = static::getContainer()->get('austral.trash.manager');
    self::assertInstanceOf(TrashManager::class, $trash);
    $post = $this->doctrine()->find(Post::class, $id);
    self::assertNotNull($post);

    $trash->purge($trash->trash($post));

    self::assertSame(['trash', 'purge'], $this->actions());
    self::assertSame([null, null], array_column($this->entries(), 'module'));
    self::assertSame(['other', 'other'], array_column($this->entries(), 'source'));
  }

  /**
   * The object in the trash has no form any more: no link to it.
   */
  public function testThePageOfAnEntry(): void
  {
    [$id] = $this->posts('A');
    $this->login('root');
    $this->post("/posts/{$id}/delete");

    $this->page('/log/activity/'.$this->entries()[0]['id'].'/show');

    $this->assertPageContains('Moved to the trash');
    $this->assertPageNotContains("/posts/{$id}/edit");
  }

  /**
   * @return array<string, string> the ids of the items of the trash by label
   */
  private function items(): array
  {
    $this->doctrine()->clear();
    $items = [];
    foreach ($this->doctrine()->getRepository(TrashItem::class)->findAll() as $item)
    {
      $items[$item->getLabel()] = $item->getId();
    }

    return $items;
  }
}
