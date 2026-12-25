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

namespace Austral\ActivityBundle\Tests\Fixtures\Admin;

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Security\ObjectRightRuleInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Without the role "_ALL_OBJECTS", a user sees nothing in the modules with the rights by object.
 */
final class NobodyRule implements ObjectRightRuleInterface
{
  public function restrict(Module $module, QueryBuilder $queryBuilder, string $rootAlias, string $context): void
  {
    $queryBuilder->andWhere('1 = 0');
  }

  public function isGranted(Module $module, string $action, object $object): bool
  {
    return false;
  }
}
