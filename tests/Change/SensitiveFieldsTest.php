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

use Austral\ActivityBundle\Change\SensitiveFields;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The fields whose values are never in the log.
 */
final class SensitiveFieldsTest extends TestCase
{
  /**
   * @return iterable<string, array{string, bool}>
   */
  public static function fields(): iterable
  {
    foreach (['password', 'plainPassword', 'apiKey', 'api_secret', 'resetToken', 'twoFactorCode', 'salt', 'IBAN', 'passwordHash'] as $field)
    {
      yield $field => [$field, true];
    }
    foreach (['name', 'title', 'keyname', 'keywords', 'postcode', 'zipCode', 'country_code', 'enabled'] as $field)
    {
      yield $field => [$field, false];
    }
  }

  #[DataProvider('fields')]
  public function testTheNames(string $field, bool $sensitive): void
  {
    self::assertSame($sensitive, new SensitiveFields()->isSensitive($field));
  }

  public function testTheFieldsOfTheConfiguration(): void
  {
    $fields = new SensitiveFields(['birth_date', 'keyname']);

    self::assertTrue($fields->isSensitive('birthDate'));
    self::assertTrue($fields->isSensitive('keyname'), 'The configuration wins over the names allowed.');
    self::assertTrue($fields->isSensitive('password'), 'The names of the bundle stay.');
    self::assertFalse($fields->isSensitive('name'));
  }

  /**
   * A setting with a key: its value is secret because of its key, not of its field.
   */
  public function testTheValuesOfTheSettings(): void
  {
    $fields = new SensitiveFields();

    self::assertTrue($fields->isSensitiveValue('valueText', 'mailer_dsn'));
    self::assertTrue($fields->isSensitiveValue('content', 'recaptcha.secret'));
    self::assertFalse($fields->isSensitiveValue('valueText', 'site_name'));
    self::assertFalse($fields->isSensitiveValue('name', 'mailer_dsn'));
    self::assertFalse($fields->isSensitiveValue('valueText', null));
  }
}
