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

namespace Austral\ActivityBundle\Tests;

use Austral\ActivityBundle\AustralActivityBundle;
use Austral\ActivityBundle\DependencyInjection\AustralActivityExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The bundle: its extension and its resources at the root of the package.
 */
final class BundleTest extends TestCase
{
  public function testTheBundleAddsItsExtension(): void
  {
    $extension = new AustralActivityBundle()->getContainerExtension();

    self::assertInstanceOf(AustralActivityExtension::class, $extension);
    self::assertSame('austral_activity', $extension->getAlias());
  }

  public function testThePathIsTheRootOfThePackage(): void
  {
    self::assertSame(\dirname(__DIR__), new AustralActivityBundle()->getPath());
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function resourceFiles(): iterable
  {
    foreach (['config/services.yaml', 'config/recording.yaml', 'config/bridge/admin.yaml', 'config/bridge/admin_recording.yaml', 'config/bridge/security.yaml', 'config/bridge/trash.yaml', 'translations/austral.en.yaml', 'translations/austral.fr.yaml', 'templates/admin/activity.html.twig'] as $file)
    {
      yield $file => [$file];
    }
  }

  #[DataProvider('resourceFiles')]
  public function testTheResourcesAreAtTheRootOfThePackage(string $file): void
  {
    self::assertFileExists(new AustralActivityBundle()->getPath().'/'.$file);
  }
}
