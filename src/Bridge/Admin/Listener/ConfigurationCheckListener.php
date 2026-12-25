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

namespace Austral\ActivityBundle\Bridge\Admin\Listener;

use Austral\ActivityBundle\EntityManager\ActivityEntityManager;
use Austral\AdminBundle\Configuration\ConfigurationCheck;
use Austral\AdminBundle\Event\ConfigurationCheckEvent;
use Austral\AdminBundle\Module\ModuleRegistry;

/**
 * Austral Configuration Check Listener (austral.admin.configuration_check).
 *
 * The checks of activity-bundle on the configuration page of the admin: the actions are recorded, the paths of the
 * excluded modules exist, their table can be read, and the number of entries.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ConfigurationCheckListener
{
  public const string CATEGORY = 'activity';

  /**
   * ConfigurationCheckListener constructor
   *
   * @param ActivityEntityManager $activities
   * @param ModuleRegistry        $registry
   * @param bool                  $recordingEnabled austral_activity.enabled
   * @param int                   $purgeAfterDays   austral_activity.purge.after_days
   * @param list<string>          $excludedModules  austral_activity.modules.exclude
   */
  public function __construct(
    private readonly ActivityEntityManager $activities,
    private readonly ModuleRegistry $registry,
    private readonly bool $recordingEnabled,
    private readonly int $purgeAfterDays,
    private readonly array $excludedModules,
  ) {
  }

  /**
   * __invoke
   *
   * @param ConfigurationCheckEvent $event
   *
   * @return void
   */
  public function __invoke(ConfigurationCheckEvent $event): void
  {
    $event->add(ConfigurationCheck::check(self::CATEGORY, 'activity_enabled', $this->recordingEnabled, 'activity.configuration.enabled.entitled', 'activity.configuration.enabled.description'));
    // Without purge, the personal data of the entries are kept for ever
    $event->add(new ConfigurationCheck(self::CATEGORY, 'activity_purge', $this->purgeAfterDays > 0 ? ConfigurationCheck::STATUS_SUCCESS : ConfigurationCheck::STATUS_WARNING, 'activity.configuration.purge.entitled', 'activity.configuration.purge.description', (string) $this->purgeAfterDays));
    $unknown = array_values(array_filter($this->excludedModules, fn (string $path): bool => !$this->registry->has(trim($path, '/'))));
    if ([] !== $unknown)
    {
      $event->add(new ConfigurationCheck(self::CATEGORY, 'activity_modules', ConfigurationCheck::STATUS_WARNING, 'activity.configuration.modules.entitled', 'activity.configuration.modules.description', $unknown));
    }
    try
    {
      $count = $this->activities->countAll();
    }
    catch (\Throwable)
    {
      $event->add(new ConfigurationCheck(self::CATEGORY, 'activity_table', ConfigurationCheck::STATUS_ERROR, 'activity.configuration.table.entitled', 'activity.configuration.table.description'));

      return;
    }
    $event->add(new ConfigurationCheck(self::CATEGORY, 'activity_count', ConfigurationCheck::STATUS_INFO, 'activity.configuration.count.entitled', 'activity.configuration.count.description', (string) $count));
  }
}
