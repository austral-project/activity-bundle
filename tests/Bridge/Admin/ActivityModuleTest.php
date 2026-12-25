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
use Austral\ActivityBundle\Tests\Fixtures\Content\Post;

/**
 * The module of the log: list, page of an entry, export. Read only.
 */
final class ActivityModuleTest extends AdminWebTestCase
{
  public function testTheListAndItsFilters(): void
  {
    $update = $this->record(['label' => 'A <i>post</i>', 'module' => 'posts', 'userName' => 'Jane', 'changes' => ['name' => ['before' => 'x', 'after' => 'The new value']]]);
    $delete = $this->record(['action' => ActivityAction::Delete, 'label' => 'Other', 'module' => 'owned', 'userName' => 'Paul']);
    $this->login('root');

    $this->page('/log/activity');
    $this->assertPageContains("/log/activity/{$update}/show", "/log/activity/{$delete}/show", 'A &lt;i&gt;post&lt;/i&gt;', 'Jane');
    $this->assertPageNotContains('A <i>post</i>', 'The new value');
    self::assertLessThan(strpos($this->html(), $update), strpos($this->html(), $delete), 'The last one first.');

    foreach ([['action' => 'update'], ['module' => 'posts'], ['search' => 'post'], ['user' => 'Jan']] as $filter)
    {
      $this->page('/log/activity?'.http_build_query(['filters' => ['default' => $filter + ['action' => '', 'module' => '', 'search' => '', 'user' => '']]]));
      $this->assertPageContains($update);
      $this->assertPageNotContains($delete);
    }
  }

  public function testThePageOfAnEntry(): void
  {
    [$post] = $this->posts('First');
    $id = $this->record(['label' => 'A <i>post</i>', 'module' => 'posts', 'objectClass' => Post::class, 'objectId' => $post, 'userName' => '<b>Jane</b>', 'changes' => [
      'name<u>' => ['before' => '<script>alert(1)</script>', 'after' => null],
      'enabled' => ['before' => false, 'after' => true],
      'tags' => ['before' => ['red'], 'after' => ['red', '<em>blue</em>']],
    ]]);
    $this->login('root');

    $crawler = $this->page("/log/activity/{$id}/show");

    $this->assertPageNotContains('A <i>post</i>', '<b>Jane</b>', 'name<u>', '<script>alert(1)', '<em>blue</em>');
    $this->assertPageContains("/posts/{$post}/edit");
    $value = static fn (string $field, string $side): string => trim($crawler->filter('[data-field="'.$field.'"] [data-side="'.$side.'"]')->text());
    self::assertSame('<script>alert(1)</script>', $value('name<u>', 'before'));
    self::assertSame('Empty', $value('name<u>', 'after'));
    self::assertSame(['No', 'Yes'], [$value('enabled', 'before'), $value('enabled', 'after')]);
    self::assertSame('red, <em>blue</em>', $value('tags', 'after'));
  }

  public function testNoLinkToAnObjectThatCannotBeOpened(): void
  {
    [$post] = $this->posts('First');
    $object = ['objectClass' => Post::class, 'objectId' => $post];
    $this->login('root');

    foreach ([
      'deleted' => ['action' => ActivityAction::Delete, 'module' => 'posts'] + $object,
      'gone' => ['module' => 'posts', 'objectId' => 'none'] + $object,
      'unknown module' => ['module' => 'old/posts'] + $object,
      'no object' => ['module' => 'posts'],
      'no module' => $object,
    ] as $case => $values)
    {
      $this->page('/log/activity/'.$this->record($values).'/show');
      self::assertStringNotContainsString('/edit"', $this->html(), $case);
    }
  }

  /**
   * An action not known any more, a user without name: the page is still displayed.
   */
  public function testAnEntryWithoutDetails(): void
  {
    $id = $this->record(['action' => ActivityAction::Login]);
    $this->login('root');

    $this->page("/log/activity/{$id}/show");

    $this->assertPageContains('Login', 'No user', 'No value recorded');
  }

  public function testTheExportWithoutTheValues(): void
  {
    $this->record(['label' => 'The post', 'module' => 'posts', 'objectId' => '12', 'changes' => ['name' => ['before' => 'x', 'after' => 'The new value']]]);
    $this->login('root');

    foreach (['csv', 'json'] as $format)
    {
      ob_start();
      $this->client->request('GET', self::ADMIN."/log/activity/export.{$format}");
      ob_end_clean();
      self::assertResponseIsSuccessful();
      $content = $this->client->getInternalResponse()->getContent();
      self::assertStringContainsString('The post', $content, $format);
      self::assertStringContainsString('posts', $content, $format);
      self::assertStringNotContainsString('The new value', $content, $format);
    }
  }

  public function testTheLogIsReadOnly(): void
  {
    $id = $this->record();
    $this->login('root');

    foreach (["/log/activity/{$id}/delete", '/log/activity/delete-all', '/log/activity/batch', "/log/activity/{$id}/edit", '/log/activity/new', "/log/activity/{$id}/duplicate"] as $url)
    {
      self::assertContains($this->post($url, ['action' => 'delete', 'ids' => [$id]]), [403, 404, 405], $url);
    }
    self::assertCount(1, $this->entries());
  }
}
