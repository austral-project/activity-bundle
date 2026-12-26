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

namespace Austral\ActivityBundle\Record;

use Austral\ActivityBundle\Entity\Interfaces\ActivityInterface;
use Austral\ActivityBundle\Enum\ActivityAction;
use Austral\ActivityBundle\Enum\ActivitySource;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Activity Recorder.
 *
 * Receives the entries of the activity log. During a request they are kept in memory, then written together at the end
 * of the main request (RequestSubscriber):
 *   - record(): a fact, the action is done; written even when the request fails after it;
 *   - recordLater(): an action announced before it is saved (duplicate, toggle, sort); its entry is built by
 *     confirm(), when the response is not an error. After an error, drop() keeps only the entries of the actions that are
 *     known to be saved (a batch that fails after its first entities) and forgets the others.
 * Out of a request (command, worker), a fact is written at once.
 *
 * The entries whose action is not in "austral_activity.actions", or whose module is in
 * "austral_activity.modules.exclude" (with its children), are ignored, and the entries of the activity log itself.
 *
 * The recorder never throws: an entry that cannot be built or written is lost, and the error is logged.
 *
 * An application records its own actions with record():
 *
 *   $recorder->record(new ActivityRecord(ActivityAction::Update, label: 'Import of the products'));
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ActivityRecorder implements ResetInterface
{
  /**
   * Attribute of the routes of admin-bundle (AdminRouteLoader::ATTRIBUTE_ADMIN).
   */
  private const string ATTRIBUTE_ADMIN = '_austral_admin';

  /**
   * The facts, and the builders of the pending entries, in the order of the actions.
   *
   * @var list<ActivityRecord|array{build: \Closure(): ?ActivityRecord, saved: (\Closure(): bool)|null}>
   */
  private array $buffer = [];

  /**
   * ActivityRecorder constructor
   *
   * @param ActivityWriter       $writer
   * @param ActivityUser         $user
   * @param bool                 $enabled         austral_activity.enabled
   * @param list<string>         $actions         austral_activity.actions
   * @param list<string>         $excludedModules austral_activity.modules.exclude
   * @param RequestStack|null    $requestStack
   * @param LoggerInterface|null $logger
   * @param ClockInterface|null  $clock
   */
  public function __construct(
    private readonly ActivityWriter $writer,
    private readonly ActivityUser $user,
    private readonly bool $enabled,
    private readonly array $actions,
    private readonly array $excludedModules = [],
    private readonly ?RequestStack $requestStack = null,
    private readonly ?LoggerInterface $logger = null,
    private readonly ?ClockInterface $clock = null,
  ) {
  }

  /**
   * accepts
   * The action of this module is recorded.
   *
   * @param ActivityAction $action
   * @param string|null    $module path of the module
   *
   * @return bool
   */
  public function accepts(ActivityAction $action, ?string $module = null): bool
  {
    if (!$this->enabled)
    {
      return false;
    }
    if (ActivityAction::Clear === $action)
    {
      // Neither the actions nor the excluded modules: the log must not be emptied without a trace
      return true;
    }
    if (!\in_array($action->value, $this->actions, true))
    {
      return false;
    }
    foreach (null !== $module ? $this->excludedModules : [] as $excluded)
    {
      if (str_starts_with("{$module}/", trim($excluded, '/').'/'))
      {
        return false;
      }
    }

    return true;
  }

  /**
   * record
   * An action that is done.
   *
   * @param ActivityRecord $record
   *
   * @return void
   */
  public function record(ActivityRecord $record): void
  {
    if (!$this->accepts($record->action, $record->module) || $this->isOwnEntity($record->objectClass))
    {
      return;
    }
    $record = $this->guard(fn (): ActivityRecord => $record->complete($this->user->current(), $this->source(), $this->now()));
    if (null === $record)
    {
      return;
    }
    if (null === $this->requestStack?->getMainRequest())
    {
      $this->guard(fn () => $this->writer->write([$record]));

      return;
    }
    $this->buffer[] = $record;
  }

  /**
   * recordLater
   * An action announced before it is saved: the entry is built when the action is confirmed (its id, its label and its
   * changes are then known). The builder returns null when nothing was changed.
   *
   * @param \Closure(): ?ActivityRecord $builder
   * @param (\Closure(): bool)|null     $isSaved asked after an error: true when the action was saved before it; without it,
   *                                             the entry is dropped
   *
   * @return void
   */
  public function recordLater(\Closure $builder, ?\Closure $isSaved = null): void
  {
    if (!$this->enabled)
    {
      return;
    }
    $user = $this->guard($this->user->current(...)) ?? ['id' => null, 'name' => null];
    $source = $this->source();
    $now = $this->now();
    $this->buffer[] = [
      'build' => static fn (): ?ActivityRecord => $builder()?->complete($user, $source, $now),
      'saved' => $isSaved,
    ];
  }

  /**
   * confirm
   * The pending actions were saved: their entries become facts.
   *
   * @return void
   */
  public function confirm(): void
  {
    $this->resolve(false);
  }

  /**
   * drop
   * The request failed: the pending actions saved before the error become facts, the others are forgotten.
   *
   * @return void
   */
  public function drop(): void
  {
    $this->resolve(true);
  }

  /**
   * flush
   * Writes the facts of the buffer; the pending entries stay in it.
   *
   * @return void
   */
  public function flush(): void
  {
    $records = [];
    $pending = [];
    foreach ($this->buffer as $entry)
    {
      if ($entry instanceof ActivityRecord)
      {
        $records[] = $entry;
        continue;
      }
      $pending[] = $entry;
    }
    $this->buffer = $pending;
    if ([] !== $records)
    {
      $this->guard(fn () => $this->writer->write($records));
    }
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->buffer = [];
  }

  /**
   * resolve
   * Replaces the pending entries of the buffer by their records, in the order of the actions.
   *
   * @param bool $failed true: only those of the actions known to be saved
   *
   * @return void
   */
  private function resolve(bool $failed): void
  {
    $buffer = $this->buffer;
    $this->buffer = [];
    foreach ($buffer as $entry)
    {
      if ($entry instanceof ActivityRecord)
      {
        $this->buffer[] = $entry;
        continue;
      }
      if ($failed && (null === $entry['saved'] || true !== $this->guard($entry['saved'])))
      {
        continue;
      }
      $record = $this->guard($entry['build']);
      if (null !== $record && $this->accepts($record->action, $record->module) && !$this->isOwnEntity($record->objectClass))
      {
        $this->buffer[] = $record;
      }
    }
  }

  /**
   * isOwnEntity
   * The entity is the one of the activity log: it does not record itself.
   *
   * @param string|null $class
   *
   * @return bool
   */
  private function isOwnEntity(?string $class): bool
  {
    return null !== $class && is_a($class, ActivityInterface::class, true);
  }

  /**
   * guard
   * The result of the call, null when it fails: the activity log never breaks an action.
   *
   * @template T
   *
   * @param \Closure(): T $call
   *
   * @return T|null
   */
  private function guard(\Closure $call): mixed
  {
    try
    {
      return $call();
    }
    catch (\Throwable $exception)
    {
      $this->logger?->error('The activity log was not written: {message}', ['message' => $exception->getMessage(), 'exception' => $exception]);

      return null;
    }
  }

  /**
   * source
   *
   * @return ActivitySource
   */
  private function source(): ActivitySource
  {
    return true === $this->requestStack?->getMainRequest()?->attributes->get(self::ATTRIBUTE_ADMIN) ? ActivitySource::Admin : ActivitySource::Other;
  }

  /**
   * now
   *
   * @return \DateTimeImmutable
   */
  private function now(): \DateTimeImmutable
  {
    return $this->clock?->now() ?? new \DateTimeImmutable();
  }
}
