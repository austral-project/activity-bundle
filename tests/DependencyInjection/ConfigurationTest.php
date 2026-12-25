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

namespace Austral\ActivityBundle\Tests\DependencyInjection;

use Austral\ActivityBundle\DependencyInjection\Configuration;
use Austral\ActivityBundle\Enum\ActivityAction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

final class ConfigurationTest extends TestCase
{
  public function testTheDefaultValues(): void
  {
    self::assertEquals([
      'enabled' => true,
      'actions' => ActivityAction::values(),
      'changes' => ['enabled' => true, 'ignored_fields' => [], 'max_length' => 500],
      'modules' => ['exclude' => []],
      'purge' => ['after_days' => 365],
      'entities' => ['activity' => 'App\Entity\Austral\ActivityBundle\Activity'],
    ], $this->process([]));
  }

  public function testTheValuesOfTheApplication(): void
  {
    $config = $this->process([
      'enabled' => false,
      'actions' => ['delete', 'login', 'delete'],
      'changes' => ['enabled' => false, 'ignored_fields' => ['birthDate'], 'max_length' => 100],
      'purge' => ['after_days' => 0],
    ]);

    self::assertFalse($config['enabled']);
    self::assertSame(['delete', 'login'], $config['actions'], 'Each action once.');
    self::assertSame(['enabled' => false, 'ignored_fields' => ['birthDate'], 'max_length' => 100], $config['changes']);
    self::assertSame(0, $config['purge']['after_days']);
  }

  /**
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function invalidValues(): iterable
  {
    yield 'unknown action' => [['actions' => ['read']]];
    yield 'no action' => [['actions' => []]];
    yield 'negative days' => [['purge' => ['after_days' => -1]]];
    yield 'values too short' => [['changes' => ['max_length' => 10]]];
    yield 'empty path' => [['modules' => ['exclude' => ['']]]];
  }

  /**
   * @param array<string, mixed> $config
   */
  #[DataProvider('invalidValues')]
  public function testTheInvalidValues(array $config): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->process($config);
  }

  /**
   * @param array<string, mixed> $config
   *
   * @return array<string, mixed>
   */
  private function process(array $config): array
  {
    return new Processor()->processConfiguration(new Configuration(), [$config]);
  }
}
