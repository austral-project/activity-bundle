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

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;

/**
 * An extension without configuration, to read what the bundle adds to it.
 */
final class ExtensionStub extends Extension
{
  public function __construct(private readonly string $alias)
  {
  }

  public function getAlias(): string
  {
    return $this->alias;
  }

  /**
   * @param array<array-key, mixed> $configs
   */
  public function load(array $configs, ContainerBuilder $container): void
  {
  }
}
