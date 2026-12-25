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

namespace Austral\ActivityBundle\Tests\Purge;

use Austral\ActivityBundle\Command\PurgeCommand;
use Austral\ActivityBundle\Enum\ActivityAction;
use Austral\ActivityBundle\Event\ActivitiesPurgedEvent;
use Austral\ActivityBundle\Event\ActivityEvents;
use Austral\ActivityBundle\Purge\ActivityPurger;
use Austral\ActivityBundle\Record\ActivityRecord;
use Austral\ActivityBundle\Tests\ActivityTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * The old entries are deleted, by the service and by its command.
 */
final class ActivityPurgerTest extends ActivityTestCase
{
  protected function setUp(): void
  {
    parent::setUp();
    foreach (['old' => '2025-01-01', 'recent' => '2026-11-01'] as $label => $date)
    {
      $this->recorder->record(new ActivityRecord(ActivityAction::Update, label: $label, createdAt: new \DateTimeImmutable($date)));
    }
  }

  public function testOnlyTheOldEntries(): void
  {
    $events = [];
    $dispatcher = $this->kernel->getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
    $dispatcher->addListener(ActivityEvents::PURGED, static function (ActivitiesPurgedEvent $event) use (&$events): void {
      $events[] = [$event->activities, $event->before->format('Y-m-d')];
    });

    self::assertSame(1, $this->purger()->count(365));
    self::assertSame(1, $this->purger()->purge(365));

    self::assertSame(['recent'], $this->labels());
    self::assertSame([[1, '2025-12-01']], $events);
  }

  /**
   * More entries than a batch of the purge.
   */
  public function testManyEntries(): void
  {
    foreach (range(1, 501) as $number)
    {
      $this->recorder->record(new ActivityRecord(ActivityAction::Update, createdAt: new \DateTimeImmutable('2025-01-01')));
    }

    self::assertSame(502, $this->purger()->purge(365));
    self::assertSame(['recent'], $this->labels());
  }

  public function testOneDayAtLeast(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    $this->purger()->purge(0);
  }

  public function testTheCommand(): void
  {
    $tester = new CommandTester(new Application($this->kernel)->find('austral:activity:purge'));

    self::assertSame(Command::SUCCESS, $tester->execute(['--dry-run' => true]));
    self::assertStringContainsString('1 entries older than 365 day(s) would be deleted.', $this->display($tester));
    self::assertCount(2, $this->entries());
    self::assertSame(Command::SUCCESS, $tester->execute([]));
    self::assertStringContainsString('1 entries older than 365 day(s) deleted.', $this->display($tester));
    self::assertSame(['recent'], $this->labels());
  }

  public function testZeroDayIsNever(): void
  {
    $this->now('2036-12-01');
    $tester = new CommandTester(new PurgeCommand($this->purger(), 0));

    self::assertSame(Command::SUCCESS, $tester->execute([]));
    self::assertStringContainsString('The purge is disabled', $this->display($tester));
    self::assertCount(2, $this->entries());
    self::assertSame(Command::SUCCESS, $tester->execute(['--days' => '30']), 'The option replaces the configuration.');
    self::assertSame([], $this->entries());
  }

  public function testTheInvalidDays(): void
  {
    $tester = new CommandTester(new PurgeCommand($this->purger(), 365));
    foreach (['0', '-1', 'ten', '1.5', '', '99999999'] as $days)
    {
      self::assertSame(Command::INVALID, $tester->execute(['--days' => $days]), "--days={$days}");
    }
    self::assertCount(2, $this->entries());
  }

  private function purger(): ActivityPurger
  {
    $purger = $this->kernel->getContainer()->get('austral.activity.purger');
    self::assertInstanceOf(ActivityPurger::class, $purger);

    return $purger;
  }

  /**
   * @return list<string>
   */
  private function labels(): array
  {
    return array_column($this->entries(), 'label');
  }

  private function display(CommandTester $tester): string
  {
    return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
  }
}
