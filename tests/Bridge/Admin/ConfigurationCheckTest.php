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

use Austral\AdminBundle\Configuration\ConfigurationCheck;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\ConfigurationCheckEvent;
use Symfony\Component\HttpFoundation\Request;

/**
 * The log in the page of the configuration.
 */
final class ConfigurationCheckTest extends AdminWebTestCase
{
  public function testTheLogEnabled(): void
  {
    $this->record();

    $checks = $this->checks();

    self::assertSame(ConfigurationCheck::STATUS_SUCCESS, $checks['activity_enabled']->status);
    self::assertSame(ConfigurationCheck::STATUS_SUCCESS, $checks['activity_purge']->status);
    self::assertSame('1', $checks['activity_count']->value);
  }

  /**
   * The names of the users would be kept for ever.
   */
  public function testWithoutPurge(): void
  {
    $this->start(['enabled' => false, 'purge' => ['after_days' => 0]]);

    $checks = $this->checks();

    self::assertNotSame(ConfigurationCheck::STATUS_SUCCESS, $checks['activity_enabled']->status);
    self::assertSame(ConfigurationCheck::STATUS_WARNING, $checks['activity_purge']->status);
  }

  public function testWithoutTheTable(): void
  {
    $this->doctrine()->getConnection()->executeStatement('DROP TABLE austral_activity');

    self::assertSame(ConfigurationCheck::STATUS_ERROR, $this->checks()['activity_table']->status);
  }

  public function testThePage(): void
  {
    $this->login('root');

    $this->page('/status-configuration');

    $this->assertPageContains('Entries of the activity log');
  }

  /**
   * @return array<string, ConfigurationCheck>
   */
  private function checks(): array
  {
    $event = $this->dispatcher()->dispatch(new ConfigurationCheckEvent(Request::create('/')), AdminEvents::CONFIGURATION_CHECK);

    return array_column($event->getChecksByCategory()['activity'] ?? [], null, 'key');
  }
}
