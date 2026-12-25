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

namespace Austral\ActivityBundle\Bridge\Admin;

use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\AdminBundle\Security\ObjectAccess;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Austral Activity Access.
 *
 * The modules whose entries a user reads in the activity log: those that he can list, without those where the rights by
 * object hide some objects from him (all their entries are hidden: an entry does not tell whose object it was). A root user
 * reads everything, and he alone the entries of a module removed from the configuration.
 *
 * An entry without module is read by every user of the log when it is about no object (login, logout, free entry of the
 * application); with an object (put in the trash by the code of the application...), by a root user only: no module tells who
 * may see this object.
 *
 * The rights of the module of the activity log itself (ROLE_LOG_ACTIVITY...) are checked by the admin.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ActivityAccess
{
  /**
   * Role that reads the whole log.
   */
  public const string ROLE_ROOT = 'ROLE_ROOT';

  /**
   * ActivityAccess constructor
   *
   * @param AuthorizationCheckerInterface $authorizationChecker
   * @param ModuleFactory                 $modules
   * @param ModuleAccess                  $moduleAccess
   * @param ObjectAccess                  $objectAccess
   */
  public function __construct(
    private readonly AuthorizationCheckerInterface $authorizationChecker,
    private readonly ModuleFactory $modules,
    private readonly ModuleAccess $moduleAccess,
    private readonly ObjectAccess $objectAccess,
  ) {
  }

  /**
   * restrict
   * Restricts a query to the entries that the user reads.
   *
   * @param QueryBuilder $queryBuilder
   * @param string       $rootAlias
   *
   * @return void
   */
  public function restrict(QueryBuilder $queryBuilder, string $rootAlias): void
  {
    if (null !== ($paths = $this->modulePaths()))
    {
      $queryBuilder->andWhere("({$rootAlias}.module IS NULL AND {$rootAlias}.objectClass IS NULL) OR {$rootAlias}.module IN (:austral_activity_modules)")
        ->setParameter('austral_activity_modules', $paths);
    }
  }

  /**
   * modulePaths
   *
   * @return list<string>|null null: every entry (root)
   */
  public function modulePaths(): ?array
  {
    if ($this->authorizationChecker->isGranted(self::ROLE_ROOT))
    {
      return null;
    }
    $paths = [];
    foreach ($this->modules->getRegistry()->all() as $definition)
    {
      if (!$this->moduleAccess->isGranted($definition, ModuleAction::LIST))
      {
        continue;
      }
      // The Module (its Admin, its entity manager) is built only when the rights by object can restrict it
      if (!$definition->isObjectRightsEnabled() || !$this->objectAccess->isRestricted($this->modules->create($definition)))
      {
        $paths[] = $definition->getPath();
      }
    }

    return $paths;
  }
}
