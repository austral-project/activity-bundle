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

namespace Austral\ActivityBundle\Tests\Fixtures;

use Symfony\Component\Filesystem\Filesystem;

/**
 * Folders of a kernel of the tests, in the temporary folder: a container by configuration, built again for each run of
 * PHPUnit (without debug, a change of the bundle would not be seen).
 */
trait TemporaryKernelTrait
{
  /**
   * @var array<string, true>
   */
  private static array $built = [];

  /**
   * What changes the container, besides the class of the kernel.
   *
   * @return array<array-key, mixed>
   */
  abstract protected function variant(): array;

  public function boot(): void
  {
    $folder = $this->getFolder();
    if (!isset(self::$built[$folder]))
    {
      self::$built[$folder] = true;
      new Filesystem()->remove($folder);
      new Filesystem()->mkdir($folder);
    }
    parent::boot();
  }

  public function getProjectDir(): string
  {
    return \dirname(__DIR__, 2);
  }

  public function getCacheDir(): string
  {
    return $this->getFolder().'/cache';
  }

  public function getLogDir(): string
  {
    return $this->getFolder().'/logs';
  }

  public function getDatabasePath(): string
  {
    return $this->getFolder().'/test.sqlite';
  }

  private function getFolder(): string
  {
    return sys_get_temp_dir().'/austral-activity-tests/'.hash('xxh128', serialize([static::class, $this->variant()]));
  }
}
