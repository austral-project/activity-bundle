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

namespace Austral\ActivityBundle\Tests\Record;

use Austral\ActivityBundle\Enum\ActivityAction;
use Austral\ActivityBundle\Record\ActivityRecord;
use Austral\ActivityBundle\Record\ActivityRecorder;
use Austral\ActivityBundle\Tests\ActivityTestCase;
use Austral\ActivityBundle\Tests\Fixtures\CoreKernel;
use Austral\ActivityBundle\Tests\Fixtures\Entity\Activity;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The actions kept during the request, written with its response; the log never breaks the request.
 */
final class ActivityRecorderTest extends ActivityTestCase
{
  public function testAnActionOutsideARequestIsWrittenAtOnce(): void
  {
    $this->recorder->record(new ActivityRecord(ActivityAction::Update, 'posts', 'App\Entity\Post', '12', 'The post', ['name' => ['before' => 'a', 'after' => 'b']]));

    $entries = $this->entries();
    self::assertCount(1, $entries);
    self::assertSame(['update', 'posts', 'App\Entity\Post', '12', 'The post', 'other', '2026-12-01 10:00:00'], [$entries[0]['action'], $entries[0]['module'], $entries[0]['object_class'], $entries[0]['object_id'], $entries[0]['label'], $entries[0]['source'], $entries[0]['created_at']]);
    self::assertSame(['name' => ['before' => 'a', 'after' => 'b']], $entries[0]['changes']);
    self::assertNull($entries[0]['user_id']);
  }

  public function testTheActionsOfARequestAreWrittenWithItsResponse(): void
  {
    $request = $this->request();
    $this->recorder->record(new ActivityRecord(ActivityAction::Update));
    $this->recorder->recordLater(static fn (): ActivityRecord => new ActivityRecord(ActivityAction::Change));
    self::assertSame([], $this->entries());

    $this->respond($request, 302);

    self::assertSame(['update', 'change'], $this->actions());
  }

  /**
   * The facts are written, the actions announced before their save are dropped.
   */
  public function testAResponseOfError(): void
  {
    $request = $this->request();
    $this->recorder->recordLater(static fn (): ActivityRecord => new ActivityRecord(ActivityAction::Change));
    $this->recorder->record(new ActivityRecord(ActivityAction::Update));

    $this->respond($request, 500);

    self::assertSame(['update'], $this->actions());
  }

  /**
   * Saved before the error: written, in the order of the actions. A check that fails gives no entry.
   */
  public function testTheActionsSavedBeforeAnError(): void
  {
    $request = $this->request();
    $this->recorder->recordLater(static fn (): ActivityRecord => new ActivityRecord(ActivityAction::Change), static fn (): bool => true);
    $this->recorder->record(new ActivityRecord(ActivityAction::Update));
    $this->recorder->recordLater(static fn (): ActivityRecord => new ActivityRecord(ActivityAction::Sort), static fn (): bool => false);
    $this->recorder->recordLater(static fn (): ActivityRecord => new ActivityRecord(ActivityAction::Duplicate), static fn (): bool => throw new \RuntimeException('Expected.'));

    $this->dispatcher()->dispatch(new ExceptionEvent($this->kernel, $request, HttpKernelInterface::MAIN_REQUEST, new \RuntimeException('Expected.')), KernelEvents::EXCEPTION);
    $this->respond($request, 500);

    self::assertSame(['change', 'update'], $this->actions());
    self::assertCount(1, array_filter($this->logs(), static fn (string $message): bool => str_starts_with($message, 'The activity log')));
  }

  public function testAnException(): void
  {
    $request = $this->request();
    $this->recorder->recordLater(static fn (): ActivityRecord => new ActivityRecord(ActivityAction::Change));
    $this->recorder->record(new ActivityRecord(ActivityAction::Delete));

    $this->dispatcher()->dispatch(new ExceptionEvent($this->kernel, $request, HttpKernelInterface::MAIN_REQUEST, new \RuntimeException('Expected.')), KernelEvents::EXCEPTION);
    // The page of the error is a success for the browser (a redirection of a listener)
    $this->respond($request, 302);

    self::assertSame(['delete'], $this->actions());
  }

  public function testASubRequestWritesNothing(): void
  {
    $request = $this->request();
    $this->recorder->record(new ActivityRecord(ActivityAction::Update));

    $this->dispatcher()->dispatch(new ResponseEvent($this->kernel, $request, HttpKernelInterface::SUB_REQUEST, new Response()), KernelEvents::RESPONSE);

    self::assertSame([], $this->entries());
  }

  public function testAnActionAfterTheResponse(): void
  {
    $request = $this->request();
    $this->respond($request, 200);
    foreach (range(1, 120) as $number)
    {
      $this->recorder->record(new ActivityRecord(ActivityAction::Delete, label: "Post {$number}"));
    }

    $this->dispatcher()->dispatch(new TerminateEvent($this->kernel, $request, new Response()), KernelEvents::TERMINATE);

    self::assertCount(120, $this->entries());
    self::assertSame('Post 120', $this->entries()[119]['label'], 'In the order of the actions.');
  }

  public function testAPendingActionThatFailsDoesNotStopTheOthers(): void
  {
    $request = $this->request();
    $this->recorder->recordLater(static fn (): ActivityRecord => throw new \RuntimeException('Expected.'));
    $this->recorder->recordLater(static fn (): null => null);
    $this->recorder->recordLater(static fn (): ActivityRecord => new ActivityRecord(ActivityAction::Change));

    $this->respond($request, 200);

    self::assertSame(['change'], $this->actions());
    self::assertCount(1, $this->logs());
  }

  public function testTheTableIsMissing(): void
  {
    $this->doctrine->getConnection()->executeStatement('DROP TABLE austral_activity');
    $request = $this->request();
    $this->recorder->record(new ActivityRecord(ActivityAction::Update));

    $this->respond($request, 200);

    self::assertCount(1, $this->logs(), 'Logged, without an exception.');
  }

  /**
   * After an error of Doctrine, its entity manager is closed: the entry is written without it.
   */
  public function testTheEntityManagerClosed(): void
  {
    $this->doctrine->close();

    $this->recorder->record(new ActivityRecord(ActivityAction::Update));

    self::assertSame(['update'], $this->actions());
    self::assertSame([], $this->logs());
  }

  public function testTheLongAndInvalidTexts(): void
  {
    $this->recorder->record(new ActivityRecord(ActivityAction::Update, label: str_repeat('é', 400), userId: str_repeat('1', 60), userName: "Ren\xE9"));

    $entry = $this->entries()[0];
    self::assertSame(255, mb_strlen($entry['label']));
    self::assertSame(40, mb_strlen($entry['user_id']));
    self::assertTrue(mb_check_encoding($entry['user_name'], 'UTF-8'));
  }

  public function testTheResetForgetsTheBuffer(): void
  {
    $request = $this->request();
    $this->recorder->record(new ActivityRecord(ActivityAction::Update));
    $this->recorder->recordLater(static fn (): ActivityRecord => new ActivityRecord(ActivityAction::Change));

    $this->recorder->reset();
    $this->respond($request, 200);

    self::assertSame([], $this->entries());
  }

  public function testTheLogDoesNotRecordItself(): void
  {
    $this->recorder->record(new ActivityRecord(ActivityAction::Delete, objectClass: Activity::class));

    self::assertSame([], $this->entries());
  }

  /**
   * The paths of the configuration, with or without a slash at their ends; the children of the module too.
   */
  public function testTheExcludedModules(): void
  {
    foreach (['log', '/log/', 'log/'] as $path)
    {
      $this->restart(['modules' => ['exclude' => [$path]]]);

      self::assertFalse($this->recorder->accepts(ActivityAction::Update, 'log'), $path);
      self::assertFalse($this->recorder->accepts(ActivityAction::Update, 'log/errors'), $path);
      self::assertTrue($this->recorder->accepts(ActivityAction::Update, 'logistics'), $path);
      self::assertTrue($this->recorder->accepts(ActivityAction::Login), $path);
    }
  }

  public function testTheActionsOfTheConfiguration(): void
  {
    $this->restart(['actions' => ['delete']]);

    $this->recorder->record(new ActivityRecord(ActivityAction::Update));
    $this->recorder->record(new ActivityRecord(ActivityAction::Delete));

    self::assertSame(['delete'], $this->actions());
  }

  public function testTheLogDisabled(): void
  {
    $this->restart(['enabled' => false]);

    $this->recorder->record(new ActivityRecord(ActivityAction::Update));

    self::assertSame([], $this->entries());
  }

  /**
   * @param array<string, mixed> $activity
   */
  private function restart(array $activity): void
  {
    $this->tearDown();
    $this->start(new CoreKernel($activity));
    self::assertInstanceOf(ActivityRecorder::class, $this->recorder);
  }

  private function request(): Request
  {
    $stack = $this->services()->get('request_stack');
    self::assertInstanceOf(RequestStack::class, $stack);
    $stack->push($request = Request::create('/'));

    return $request;
  }

  private function respond(Request $request, int $status): void
  {
    $this->dispatcher()->dispatch(new ResponseEvent($this->kernel, $request, HttpKernelInterface::MAIN_REQUEST, new Response('', $status)), KernelEvents::RESPONSE);
  }

  private function dispatcher(): EventDispatcherInterface
  {
    $dispatcher = $this->kernel->getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

    return $dispatcher;
  }

  /**
   * @return list<string>
   */
  private function actions(): array
  {
    return array_column($this->entries(), 'action');
  }
}
