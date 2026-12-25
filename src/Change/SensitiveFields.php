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

/**
 * Austral Sensitive Fields.
 *
 * The fields whose values are never recorded: only the fact that they changed is kept ("***"). A field is sensitive
 * when its name contains one of the words of WORDS or of "austral_activity.changes.ignored_fields", whatever the case
 * and the separators (apiKey, api_key, API-KEY). When in doubt a field is masked: ALLOWED lists the usual names that
 * hold no secret (the configuration goes before it).
 *
 * A value kept beside its name (a configuration variable) follows the name: see isSensitiveValue().
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SensitiveFields
{
  public const string MASK = '***';

  public const array WORDS = [
    'password', 'passwd', 'pwd', 'passphrase', 'secret', 'token', 'credential', 'code', 'key', 'salt', 'hash', 'twofactor',
    'iban', 'cardnumber', 'cvv', 'cvc',
  ];

  /**
   * Whole names, without separators.
   */
  public const array ALLOWED = ['keyname', 'keywords', 'postcode', 'postalcode', 'zipcode', 'countrycode', 'languagecode'];

  /**
   * Words of the name of a variable whose value is a secret: fewer than WORDS, a name is a free text.
   */
  private const array VALUE_WORDS = ['password', 'passwd', 'secret', 'token', 'credential', 'apikey', 'privatekey', 'dsn'];

  /**
   * @var list<string>
   */
  private readonly array $configured;

  /**
   * SensitiveFields constructor
   *
   * @param list<string> $fields austral_activity.changes.ignored_fields
   */
  public function __construct(array $fields = [])
  {
    $this->configured = array_values(array_filter(array_map($this->normalize(...), $fields), static fn (string $field): bool => '' !== $field));
  }

  /**
   * isSensitive
   *
   * @param string $field
   *
   * @return bool
   */
  public function isSensitive(string $field): bool
  {
    $name = $this->normalize($field);
    if ($this->contains($name, $this->configured))
    {
      return true;
    }

    return !\in_array($name, self::ALLOWED, true) && $this->contains($name, self::WORDS);
  }

  /**
   * isSensitiveValue
   * The field is the value ("value...", "content...") of an object whose name says that it is a secret, e.g. the
   * content of the variable "smtp_password".
   *
   * @param string      $field
   * @param string|null $keyname name of the object
   *
   * @return bool
   */
  public function isSensitiveValue(string $field, ?string $keyname): bool
  {
    if (null === $keyname || 1 !== preg_match('/^(value|content)/i', $field))
    {
      return false;
    }

    return $this->contains($this->normalize($keyname), [...self::VALUE_WORDS, ...$this->configured]);
  }

  /**
   * contains
   *
   * @param string       $name
   * @param list<string> $words
   *
   * @return bool
   */
  private function contains(string $name, array $words): bool
  {
    foreach ($words as $word)
    {
      if (str_contains($name, $word))
      {
        return true;
      }
    }

    return false;
  }

  /**
   * normalize
   *
   * @param string $name
   *
   * @return string
   */
  private function normalize(string $name): string
  {
    return (string) preg_replace('/[^a-z0-9]/', '', strtolower($name));
  }
}
