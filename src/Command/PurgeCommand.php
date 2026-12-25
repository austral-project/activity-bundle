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

namespace Austral\ActivityBundle\Command;

use Austral\ActivityBundle\Purge\ActivityPurger;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Austral Purge Command: austral:activity:purge.
 *
 * Deletes the entries of the activity log older than "austral_activity.purge.after_days" days. To run every day
 * (cron or Symfony Scheduler):
 *
 *   php bin/console austral:activity:purge
 *   php bin/console austral:activity:purge --days=90 --dry-run
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class PurgeCommand extends Command
{
  /**
   * PurgeCommand constructor
   *
   * @param ActivityPurger $purger
   * @param int            $afterDays 0: no purge without --days
   */
  public function __construct(
    private readonly ActivityPurger $purger,
    private readonly int $afterDays,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritDoc}
   */
  protected function configure(): void
  {
    $this
      ->setDescription('Deletes the old entries of the activity log')
      ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Days since the action (default: austral_activity.purge.after_days)')
      ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Counts the entries to delete, deletes nothing');
  }

  /**
   * {@inheritDoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $io = new SymfonyStyle($input, $output);

    $option = $input->getOption('days');
    if (null !== $option && (!\is_string($option) || 1 !== preg_match('/^[1-9]\d{0,5}$/D', $option)))
    {
      $io->error('--days must be a number of days, 1 or more.');

      return Command::INVALID;
    }
    $days = null === $option ? $this->afterDays : (int) $option;
    if (0 === $days)
    {
      $io->note('The purge is disabled (austral_activity.purge.after_days: 0).');

      return Command::SUCCESS;
    }

    if ($input->getOption('dry-run'))
    {
      $io->success(\sprintf('%d entries older than %d day(s) would be deleted.', $this->purger->count($days), $days));

      return Command::SUCCESS;
    }
    $io->success(\sprintf('%d entries older than %d day(s) deleted.', $this->purger->purge($days), $days));

    return Command::SUCCESS;
  }
}
