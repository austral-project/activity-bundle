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
 * The entries of a user: those of the modules that he can list, without restriction by object.
 */
final class ActivityRightsTest extends AdminWebTestCase
{
  private const array ACTIVITY = ['ROLE_LOG_ACTIVITY', 'ROLE_LOG_ACTIVITY_SHOW', 'ROLE_LOG_ACTIVITY_DOWNLOAD'];

  public function testNoLogWithoutItsRole(): void
  {
    $this->editor(['ROLE_POSTS']);
    $this->login('editor');

    $this->client->request('GET', self::ADMIN.'/log/activity');

    self::assertResponseStatusCodeSame(403);
  }

  /**
   * The values before and after need their own role.
   */
  public function testTheListWithoutThePages(): void
  {
    $id = $this->record(['module' => 'posts', 'label' => 'The post']);
    $this->editor(['ROLE_LOG_ACTIVITY', 'ROLE_POSTS']);
    $this->login('editor');

    $this->page('/log/activity');
    $this->assertPageContains('The post');
    $this->assertPageNotContains("/log/activity/{$id}/show");
    $this->client->request('GET', self::ADMIN."/log/activity/{$id}/show");
    self::assertResponseStatusCodeSame(403);
    $this->client->request('GET', self::ADMIN.'/log/activity/export.csv');
    self::assertResponseStatusCodeSame(403);
  }

  public function testTheModulesOfTheUser(): void
  {
    $this->editor([...self::ACTIVITY, 'ROLE_POSTS']);
    $this->login('editor');

    $this->assertVisible(posts: true, owned: false);
  }

  /**
   * The module is listed, but the user does not see all its objects: he would read the values of the others here.
   */
  public function testAModuleRestrictedByObject(): void
  {
    $this->editor([...self::ACTIVITY, 'ROLE_OWNED']);
    $this->login('editor');

    $this->assertVisible(posts: false, owned: false);
  }

  public function testAModuleWithAllItsObjects(): void
  {
    $this->editor([...self::ACTIVITY, 'ROLE_OWNED', 'ROLE_OWNED_ALL_OBJECTS']);
    $this->login('editor');

    $this->assertVisible(posts: false, owned: true);
  }

  public function testRoot(): void
  {
    $this->login('root');

    $this->assertVisible(posts: true, owned: true, removed: true);
  }

  /**
   * The list, the export and the page of the entries of each module.
   */
  private function assertVisible(bool $posts, bool $owned, bool $removed = false): void
  {
    $expected = ['posts' => $posts, 'owned' => $owned, 'old/posts' => $removed, 'login' => true, 'free' => true, 'orphan' => $removed];
    $ids = [
      'posts' => $this->record(['module' => 'posts', 'label' => 'Entry of posts']),
      'owned' => $this->record(['module' => 'owned', 'label' => 'Entry of owned']),
      'old/posts' => $this->record(['module' => 'old/posts', 'label' => 'Entry of old/posts']),
      // Without module: the role of the log is enough
      'login' => $this->record(['action' => ActivityAction::Login, 'label' => 'Entry of login']),
      'free' => $this->record(['label' => 'Entry of free']),
      // About an object, but no module tells who may see it: root only
      'orphan' => $this->record(['action' => ActivityAction::Trash, 'objectClass' => Post::class, 'objectId' => '1', 'label' => 'Entry of orphan']),
    ];

    $this->page('/log/activity');
    $list = $this->html();
    ob_start();
    $this->client->request('GET', self::ADMIN.'/log/activity/export.csv');
    ob_end_clean();
    self::assertResponseIsSuccessful();
    $export = $this->client->getInternalResponse()->getContent();
    foreach ($expected as $module => $visible)
    {
      self::assertSame($visible, str_contains($list, $ids[$module]), "List: {$module}");
      self::assertSame($visible, str_contains($export, "Entry of {$module}"), "Export: {$module}");
      $this->client->request('GET', self::ADMIN."/log/activity/{$ids[$module]}/show");
      self::assertSame($visible ? 200 : 404, $this->client->getResponse()->getStatusCode(), "Page: {$module}");
    }
  }
}
