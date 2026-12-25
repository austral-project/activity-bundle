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

namespace Austral\ActivityBundle\Change;

use Doctrine\Common\Collections\Collection;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Austral Value Normalizer.
 *
 * The value of a field as the activity log keeps it: null, a boolean, a number, a short text, or a list of short texts
 * (objects of a collection). The representation is stable: the same value gives the same text.
 *   - date: ISO 8601; enum: its value; file: its name; entity: its label, else its class and its id;
 *   - array: JSON, its keys sorted (the JSON columns of MySQL and PostgreSQL do not keep their order), the values of the
 *     sensitive keys masked;
 *   - long text: cut around the first difference.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ValueNormalizer
{
  /**
   * Objects of a collection kept in a list.
   */
  private const int MAX_ITEMS = 50;

  private const int MAX_DEPTH = 8;

  /**
   * Characters kept before the first difference of a long text.
   */
  private const int CONTEXT = 40;

  /**
   * ValueNormalizer constructor
   *
   * @param SensitiveFields $sensitive
   * @param ObjectDescriber $objects
   * @param int             $maxLength austral_activity.changes.max_length
   */
  public function __construct(
    private readonly SensitiveFields $sensitive,
    private readonly ObjectDescriber $objects,
    private readonly int $maxLength,
  ) {
  }

  /**
   * change
   * The values before and after, null when they are the same: the same date in another object, the same JSON in another
   * order, a text that was null and is empty.
   *
   * @param mixed $before
   * @param mixed $after
   * @param bool  $masked the values are not kept, only the fact that they changed
   *
   * @return array{before: mixed, after: mixed}|null
   */
  public function change(mixed $before, mixed $after, bool $masked = false): ?array
  {
    $from = $this->normalize($before);
    $to = $this->normalize($after);
    if ($from === $to && !$this->isOpaque($before, $after))
    {
      return null;
    }
    if ($masked)
    {
      return ['before' => null === $from ? null : SensitiveFields::MASK, 'after' => null === $to ? null : SensitiveFields::MASK];
    }
    $start = \is_string($from) && \is_string($to) ? $this->firstDifference($from, $to) : 0;

    return ['before' => $this->cut($from, $start), 'after' => $this->cut($to, $start)];
  }

  /**
   * normalize
   * The whole value, not cut.
   *
   * @param mixed $value
   *
   * @return bool|int|float|string|list<string>|null
   */
  private function normalize(mixed $value): bool|int|float|string|array|null
  {
    return match (true)
    {
      null === $value, '' === $value, [] === $value => null,
      \is_bool($value), \is_int($value) => $value,
      \is_float($value) => is_finite($value) ? $value : (string) $value,
      \is_string($value) => mb_scrub($value, 'UTF-8'),
      $value instanceof Collection => $this->items($value),
      \is_array($value) => $this->json($value),
      \is_object($value) => $this->object($value),
      default => get_debug_type($value),
    };
  }

  /**
   * object
   *
   * @param object $value
   *
   * @return string
   */
  private function object(object $value): string
  {
    return match (true)
    {
      $value instanceof \DateTimeInterface => $value->format(\DATE_ATOM),
      $value instanceof \BackedEnum => (string) $value->value,
      $value instanceof \UnitEnum => $value->name,
      $value instanceof \DateTimeZone => $value->getName(),
      $value instanceof UploadedFile => mb_scrub($value->getClientOriginalName(), 'UTF-8'),
      $value instanceof \SplFileInfo => mb_scrub($value->getFilename(), 'UTF-8'),
      $value instanceof \JsonSerializable => $this->json($value->jsonSerialize()),
      default => mb_scrub($this->label($value), 'UTF-8'),
    };
  }

  /**
   * label
   * The label of an object, else the short name of its class and its id.
   *
   * @param object $value
   *
   * @return string
   */
  public function label(object $value): string
  {
    $label = $this->objects->label($value);
    if (null !== $label)
    {
      return $label;
    }
    $class = $this->objects->className($value);
    $position = strrpos($class, '\\');
    $id = $this->objects->id($value);

    return (false === $position ? $class : substr($class, $position + 1)).(null !== $id ? '#'.$id : '');
  }

  /**
   * items
   * The labels of the objects of a collection, the other values as they are; null when it is empty.
   *
   * @param Collection<array-key, mixed> $values
   *
   * @return list<string>|null
   */
  private function items(Collection $values): ?array
  {
    $items = [];
    foreach ($values as $value)
    {
      $item = \is_object($value) ? $this->object($value) : $this->normalize($value);
      $items[] = \is_array($item) ? implode(', ', $item) : (string) $item;
    }

    return [] !== $items ? $items : null;
  }

  /**
   * json
   *
   * @param mixed $value
   *
   * @return string
   */
  private function json(mixed $value): string
  {
    $json = json_encode($this->clean($value, 0), \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_PARTIAL_OUTPUT_ON_ERROR);

    return \is_string($json) ? $json : get_debug_type($value);
  }

  /**
   * clean
   * The values of the sensitive keys masked, the keys sorted (not those of a list), the objects as texts.
   *
   * @param mixed $value
   * @param int   $depth
   *
   * @return mixed
   */
  private function clean(mixed $value, int $depth): mixed
  {
    if (\is_object($value))
    {
      return $this->object($value);
    }
    if (!\is_array($value))
    {
      return $value;
    }
    if ($depth >= self::MAX_DEPTH)
    {
      return 'array('.\count($value).')';
    }
    if (!array_is_list($value))
    {
      ksort($value);
    }
    $cleaned = [];
    foreach ($value as $key => $item)
    {
      $masked = \is_string($key) && $this->sensitive->isSensitive($key) && null !== $item && '' !== $item;
      $cleaned[$key] = $masked ? SensitiveFields::MASK : $this->clean($item, $depth + 1);
    }

    return $cleaned;
  }

  /**
   * isOpaque
   * Two different objects or arrays with the same text: another entity with the same label, a masked secret that
   * changed. The change is kept, although the texts are the same.
   *
   * @param mixed $before
   * @param mixed $after
   *
   * @return bool
   */
  private function isOpaque(mixed $before, mixed $after): bool
  {
    if (\is_array($before) && \is_array($after))
    {
      return $before != $after;
    }
    if (!\is_object($before) || !\is_object($after) || $before === $after || $before instanceof \DateTimeInterface || $before instanceof Collection)
    {
      return false;
    }

    return $before::class !== $after::class || $this->objects->id($before) !== $this->objects->id($after);
  }

  /**
   * firstDifference
   *
   * @param string $before
   * @param string $after
   *
   * @return int position in characters
   */
  private function firstDifference(string $before, string $after): int
  {
    // The XOR of two texts starts with a NUL byte for each byte they share
    $bytes = strspn($before ^ $after, "\0");

    return mb_strlen(mb_strcut($before, 0, $bytes, 'UTF-8'), 'UTF-8');
  }

  /**
   * cut
   *
   * @param bool|int|float|string|list<string>|null $value
   * @param int                                     $start first difference of the text
   *
   * @return bool|int|float|string|list<string>|null
   */
  private function cut(bool|int|float|string|array|null $value, int $start): bool|int|float|string|array|null
  {
    if (\is_array($value))
    {
      $items = array_map(fn (string $item): string => mb_strimwidth($item, 0, $this->maxLength, '…', 'UTF-8'), \array_slice($value, 0, self::MAX_ITEMS));

      return \count($value) > self::MAX_ITEMS ? [...$items, '… (+'.(\count($value) - self::MAX_ITEMS).')'] : $items;
    }
    if (!\is_string($value) || mb_strlen($value, 'UTF-8') <= $this->maxLength)
    {
      return $value;
    }
    $from = max(0, min($start - self::CONTEXT, mb_strlen($value, 'UTF-8') - $this->maxLength));
    $end = $from + $this->maxLength < mb_strlen($value, 'UTF-8') ? '…' : '';

    return ($from > 0 ? '…' : '').mb_substr($value, $from, $this->maxLength, 'UTF-8').$end;
  }
}
