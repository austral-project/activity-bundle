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

namespace Austral\ActivityBundle\Tests\Resources;

use Austral\ActivityBundle\Tests\ActivityTestCase;
use Doctrine\ORM\Tools\SchemaValidator;

/**
 * The entity given to the applications is the one of the tests.
 */
final class SkeletonTest extends ActivityTestCase
{
  /**
   * Same attributes (table, indexes, repository) as the fixture, which the tests check on a real database.
   */
  public function testTheSkeletonIsTheEntityOfTheTests(): void
  {
    $skeleton = (string) file_get_contents(__DIR__.'/../../src/Skeleton/Entity/Activity.php');
    $fixture = (string) file_get_contents(__DIR__.'/../Fixtures/Entity/Activity.php');

    self::assertStringContainsString('namespace App\Entity\Austral\ActivityBundle;', $skeleton);
    self::assertStringContainsString('class Activity extends BaseActivity', $skeleton);
    self::assertSame($this->attributes($fixture), $this->attributes($skeleton));
  }

  /**
   * The entries are written without the ORM: the columns are those of the entity.
   */
  public function testTheTableAndItsColumns(): void
  {
    self::assertSame([], new SchemaValidator($this->doctrine)->validateMapping());
    $columns = array_column($this->doctrine->getConnection()->fetchAllAssociative("PRAGMA table_info('austral_activity')"), 'name');
    sort($columns);

    self::assertSame(['action', 'changes', 'created_at', 'id', 'label', 'module', 'object_class', 'object_id', 'source', 'user_id', 'user_name'], $columns);
  }

  /**
   * @return list<string>
   */
  private function attributes(string $source): array
  {
    preg_match_all('/^#\[ORM\\\\.+$/m', $source, $matches);

    return $matches[0];
  }
}
