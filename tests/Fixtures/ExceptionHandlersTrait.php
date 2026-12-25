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

use Symfony\Component\ErrorHandler\ErrorHandler;

/**
 * FrameworkBundle::boot() registers the ErrorHandler of Symfony as exception handler (without symfony/runtime): it is
 * removed after the test, PHPUnit fails a test that leaves a handler (risky).
 */
trait ExceptionHandlersTrait
{
  private static function restoreExceptionHandlers(): void
  {
    while (true)
    {
      $handler = set_exception_handler(static fn (\Throwable $exception) => null);
      restore_exception_handler();
      if (!\is_array($handler) || !$handler[0] instanceof ErrorHandler)
      {
        return;
      }
      restore_exception_handler();
    }
  }
}
