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

namespace Austral\ActivityBundle\Tests\Change;

use Austral\ActivityBundle\Change\ObjectDescriber;
use Austral\ActivityBundle\Change\SensitiveFields;
use Austral\ActivityBundle\Change\ValueNormalizer;
use Austral\ActivityBundle\Tests\ActivityTestCase;
use Austral\ActivityBundle\Tests\Fixtures\Content\Tag;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The values as they are written: readable, short, without secrets.
 */
final class ValueNormalizerTest extends ActivityTestCase
{
  private ValueNormalizer $values;

  protected function setUp(): void
  {
    parent::setUp();
    $registry = $this->kernel->getContainer()->get('doctrine');
    self::assertInstanceOf(ManagerRegistry::class, $registry);
    $this->values = new ValueNormalizer(new SensitiveFields(), new ObjectDescriber($registry), 100);
  }

  public function testTheEmptyValuesAreTheSame(): void
  {
    self::assertNull($this->values->change(null, ''));
    self::assertNull($this->values->change([], null));
    self::assertNotNull($this->values->change(null, false), 'false is a value.');
    self::assertNotNull($this->values->change(null, 0));
  }

  public function testTheArrays(): void
  {
    self::assertNull($this->values->change(['a' => 1, 'b' => 2], ['b' => 2, 'a' => 1]), 'The order of the keys is not a change.');
    self::assertSame(['before' => '[1]', 'after' => '{"é":"/","api":{"password":"***"}}'], $this->normalizedKeys($this->values->change([1], ['é' => '/', 'api' => ['password' => 'x']])));
  }

  /**
   * Only the secret inside changes: the change is noted.
   */
  public function testAHiddenChange(): void
  {
    self::assertSame(['before' => '{"token":"***"}', 'after' => '{"token":"***"}'], $this->values->change(['token' => 'a'], ['token' => 'b']));
  }

  public function testTheLongTextsAreCutAroundTheChange(): void
  {
    $text = str_repeat('é', 400);
    $change = $this->values->change($text.'before', $text.'after');

    self::assertNotNull($change);
    self::assertStringEndsWith('before', $change['before']);
    self::assertStringEndsWith('after', $change['after']);
    self::assertStringStartsWith('…', $change['before']);
    self::assertLessThanOrEqual(102, mb_strlen($change['before']));
    self::assertTrue(mb_check_encoding($change['before'], 'UTF-8'));
  }

  public function testTheLongCollections(): void
  {
    $change = $this->values->change(null, new ArrayCollection(array_map(static fn (int $number): Tag => new Tag("tag {$number}"), range(1, 60))));

    self::assertNotNull($change);
    self::assertCount(51, $change['after']);
    self::assertSame('… (+10)', $change['after'][50]);
  }

  public function testTheMaskedValues(): void
  {
    self::assertSame(['before' => null, 'after' => '***'], $this->values->change(null, 'secret', true));
    self::assertNull($this->values->change('secret', 'secret', true));
  }

  public function testTheObjects(): void
  {
    $this->save($tag = new Tag('red'), $unnamed = new Tag());

    self::assertSame(['before' => 'red', 'after' => "Tag#{$unnamed->id}"], $this->values->change($tag, $unnamed));
    self::assertNotNull($this->values->change($tag, new Tag('red')), 'Another object with the same name.');
  }

  public function testAnInvalidText(): void
  {
    $change = $this->values->change(null, "caf\xE9");

    self::assertNotNull($change);
    self::assertTrue(mb_check_encoding($change['after'], 'UTF-8'));
  }

  /**
   * The keys of the arrays are sorted: "api" comes before "é".
   *
   * @param array{before: mixed, after: mixed}|null $change
   *
   * @return array{before: mixed, after: string}|null
   */
  private function normalizedKeys(?array $change): ?array
  {
    if (null === $change)
    {
      return null;
    }
    $after = json_decode((string) $change['after'], true);
    self::assertIsArray($after);
    krsort($after);

    return ['before' => $change['before'], 'after' => (string) json_encode($after, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE)];
  }
}
