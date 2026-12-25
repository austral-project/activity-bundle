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

namespace Austral\ActivityBundle\EntityManager;

use Austral\ActivityBundle\Repository\ActivityRepository;
use Austral\EntityBundle\EntityManager\EntityManager;

/**
 * Austral Activity Entity Manager.
 *
 * The entries are written by the ActivityWriter, never by this manager: it reads them.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityManager<object>
 */
class ActivityEntityManager extends EntityManager
{
  /**
   * {@inheritDoc}
   */
  public function getRepository(?string $entity = null): ?ActivityRepository
  {
    return $this->repository instanceof ActivityRepository ? $this->repository : null;
  }
}
