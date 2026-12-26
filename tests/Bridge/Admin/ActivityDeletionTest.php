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
use Austral\ActivityBundle\Purge\ActivityPurger;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Deletion of the entries of the activity log: its roles, its limits and the entry "clear" that it leaves.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ActivityDeletionTest extends AdminWebTestCase
{
  private const string MODULE = 'log/activity';

  public function testAnEntry(): void
  {
    $id = $this->record(['label' => 'The first', 'createdAt' => new \DateTimeImmutable('2026-01-02 03:04:05')]);
    $this->record(['label' => 'The second']);
    $this->login('root');

    self::assertSame(302, $this->post("/log/activity/{$id}/delete"));

    $entries = $this->entries();
    self::assertSame(['The second', '1 (2026-01-02 03:04)'], array_column($entries, 'label'));
    $clear = $entries[1];
    self::assertSame(['clear', self::MODULE, 'admin'], [$clear['action'], $clear['module'], $clear['source']]);
    self::assertNotNull($clear['user_id']);
    self::assertNotNull($clear['user_name']);
    self::assertNull($clear['object_class']);
    self::assertNull($clear['object_id']);
    self::assertSame([], $clear['changes'], 'Nothing of the deleted entry is kept.');
  }

  /**
   * More entries than a group of the deletion: still one entry "clear".
   */
  public function testEveryEntry(): void
  {
    for ($day = 1; $day <= 230; ++$day)
    {
      $this->record(['createdAt' => new \DateTimeImmutable('2026-01-01 10:00:00')->modify("+{$day} days")]);
    }
    $this->login('root');

    self::assertSame(302, $this->post('/log/activity/delete-all'));

    self::assertSame([['clear', '230 (2026-01-02 10:00 - 2026-08-19 10:00)']], $this->summary());
  }

  /**
   * "Delete all" leaves the traces, and adds one only for the other entries.
   */
  public function testEveryEntryButTheTraces(): void
  {
    $this->record(['createdAt' => new \DateTimeImmutable('2026-01-02 03:04:05')]);
    $this->login('root');
    $this->post('/log/activity/delete-all');
    $trace = $this->entries();

    self::assertSame(302, $this->post('/log/activity/delete-all'));
    self::assertSame($trace, $this->entries(), 'Nothing else to delete: no new trace.');

    $this->record(['createdAt' => new \DateTimeImmutable('2026-01-03 03:04:05')]);
    $this->post('/log/activity/delete-all');
    self::assertSame([['clear', '1 (2026-01-02 03:04)'], ['clear', '1 (2026-01-03 03:04)']], $this->summary());
  }

  /**
   * Even for root: no button on its row, and the deletion is refused with its reason.
   */
  public function testTheTraceIsLocked(): void
  {
    $this->record();
    $this->login('root');
    $this->post('/log/activity/delete-all');
    $trace = $this->entries()[0]['id'];
    $id = $this->record();

    $this->page('/log/activity');
    $this->assertPageContains("/log/activity/{$trace}/show", "/log/activity/{$id}/delete");
    $this->assertPageNotContains("/log/activity/{$trace}/delete");

    $this->post("/log/activity/{$trace}/delete");
    self::assertSame(['clear', 'update'], $this->actions());
    $this->page('/log/activity');
    $this->assertPageContains('This entry is the trace of a deletion in the log.');
  }

  /**
   * The purge deletes the traces as the other entries.
   */
  public function testThePurgeDeletesTheTraces(): void
  {
    $this->record(['action' => ActivityAction::Clear, 'createdAt' => new \DateTimeImmutable('-2 years')]);
    $this->record(['action' => ActivityAction::Clear]);
    $purger = static::getContainer()->get('austral.activity.purger');
    self::assertInstanceOf(ActivityPurger::class, $purger);

    self::assertSame(1, $purger->purge(365));
    self::assertCount(1, $this->entries());
  }

  public function testTheEmptyLog(): void
  {
    $this->login('root');

    self::assertSame(302, $this->post('/log/activity/delete-all'));

    self::assertSame([], $this->entries());
  }

  /**
   * @param array<string, mixed> $configuration
   */
  #[DataProvider('provideConfigurations')]
  public function testTheTraceDoesNotDependOnTheConfiguration(array $configuration): void
  {
    $this->start($configuration);
    // Another action can be left out by the configuration
    $id = $this->record(['action' => ActivityAction::Update]);
    $this->login('root');

    $this->post("/log/activity/{$id}/delete");

    self::assertSame(['clear'], $this->actions());
  }

  /**
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function provideConfigurations(): iterable
  {
    yield 'excluded module' => [['modules' => ['exclude' => ['log']]]];
    yield 'other actions' => [['actions' => ['update']]];
    yield 'no values' => [['changes' => ['enabled' => false]]];
  }

  /**
   * @param list<string> $roles
   * @param list<string> $left  labels of the entries of the posts left
   */
  #[DataProvider('provideRoles')]
  public function testTheRoles(array $roles, int $delete, int $truncate, array $left): void
  {
    $id = $this->record(['module' => 'posts', 'label' => 'One']);
    $this->record(['module' => 'posts', 'label' => 'Two']);
    $hidden = $this->record(['module' => 'owned', 'label' => 'Hidden']);
    $this->editor(['ROLE_LOG', 'ROLE_LOG_ACTIVITY', 'ROLE_POSTS', ...$roles]);
    $this->login('editor');

    self::assertSame($delete, $this->post("/log/activity/{$id}/delete"));
    self::assertSame(302 === $delete ? 404 : 403, $this->post("/log/activity/{$hidden}/delete"), 'An entry that he does not read.');
    self::assertSame($truncate, $this->post('/log/activity/delete-all'));

    $labels = array_column(array_filter($this->entries(), static fn (array $entry): bool => 'clear' !== $entry['action']), 'label');
    self::assertSame([...$left, 'Hidden'], $labels);
  }

  /**
   * @return iterable<string, array{list<string>, int, int, list<string>}>
   */
  public static function provideRoles(): iterable
  {
    yield 'none' => [[], 403, 403, ['One', 'Two']];
    yield 'delete' => [['ROLE_LOG_ACTIVITY_DELETE'], 302, 403, ['Two']];
    yield 'truncate' => [['ROLE_LOG_ACTIVITY_TRUNCATE'], 403, 302, []];
  }

  /**
   * The entry "clear" is read by every user of the module, and found by the filters.
   */
  public function testTheTraceInTheAdmin(): void
  {
    $this->record();
    $this->login('root');
    $this->post('/log/activity/delete-all');
    $id = $this->entries()[0]['id'];
    $this->editor(['ROLE_LOG', 'ROLE_LOG_ACTIVITY', 'ROLE_LOG_ACTIVITY_SHOW']);
    $this->login('editor');

    foreach ([['action' => 'clear'], ['module' => self::MODULE]] as $filter)
    {
      $this->page('/log/activity?'.http_build_query(['filters' => ['default' => $filter + ['action' => '', 'module' => '', 'search' => '', 'user' => '']]]));
      $this->assertPageContains("/log/activity/{$id}/show", 'Log entries deleted');
    }
    $this->page("/log/activity/{$id}/show");
    $this->assertPageContains('Log entries deleted', 'No value recorded');
  }

  /**
   * @return list<array{string, string}> action and label of the entries
   */
  private function summary(): array
  {
    return array_map(static fn (array $entry): array => [$entry['action'], $entry['label']], $this->entries());
  }
}
