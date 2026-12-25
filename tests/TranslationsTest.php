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

use Austral\ActivityBundle\Enum\ActivityAction;
use Austral\ActivityBundle\Enum\ActivitySource;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The texts of the admin (domain austral): the same keys and the same parameters in English and in French, the keys
 * used by the code present.
 */
#[CoversNothing]
final class TranslationsTest extends TestCase
{
  private const string ROOT = __DIR__.'/..';

  public function testTheSameKeysInEveryLanguage(): void
  {
    self::assertSame(array_keys($this->messages('en')), array_keys($this->messages('fr')));
  }

  public function testTheSameParametersInEveryLanguage(): void
  {
    $french = $this->messages('fr');
    foreach ($this->messages('en') as $key => $message)
    {
      self::assertSame($this->parameters($message), $this->parameters($french[$key] ?? ''), $key);
    }
  }

  public function testTheKeysOfTheCode(): void
  {
    $keys = [];
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT.'/src', \FilesystemIterator::SKIP_DOTS)) as $file)
    {
      if ($file instanceof \SplFileInfo && 'php' === $file->getExtension())
      {
        preg_match_all("/'(activity\\.(?:actions|fields|changes|show|configuration)\\.[a-zA-Z_.]+)'/", (string) file_get_contents($file->getPathname()), $matches);
        array_push($keys, ...$matches[1]);
      }
    }
    // Built with the value of the enumerations
    foreach (ActivityAction::values() as $action)
    {
      $keys[] = "activity.action.{$action}";
    }
    foreach (ActivitySource::cases() as $source)
    {
      $keys[] = "activity.source.{$source->value}";
    }

    self::assertNotSame([], $keys);
    self::assertSame([], array_values(array_diff($keys, array_keys($this->messages('en')))));
  }

  /**
   * @return list<string>
   */
  private function parameters(string $message): array
  {
    preg_match_all('/%[a-z]+%/', $message, $matches);
    $parameters = array_values(array_unique($matches[0]));
    sort($parameters);

    return $parameters;
  }

  /**
   * The messages of a language by key, sorted by key.
   *
   * @return array<string, string>
   */
  private function messages(string $language): array
  {
    $values = Yaml::parseFile(self::ROOT."/translations/austral.{$language}.yaml");
    self::assertIsArray($values);
    $messages = $this->flatten($values);
    ksort($messages);

    return $messages;
  }

  /**
   * The keys in a tree, never flat keys.
   *
   * @param array<mixed> $values
   *
   * @return array<string, string>
   */
  private function flatten(array $values, string $prefix = ''): array
  {
    $messages = [];
    foreach ($values as $key => $value)
    {
      self::assertStringNotContainsString('.', (string) $key, "A flat key: {$prefix}{$key}.");
      if (\is_array($value))
      {
        $messages = [...$messages, ...$this->flatten($value, "{$prefix}{$key}.")];
        continue;
      }
      self::assertIsString($value, "{$prefix}{$key}");
      self::assertNotSame('', trim($value), "{$prefix}{$key}");
      $messages["{$prefix}{$key}"] = $value;
    }

    return $messages;
  }
}
