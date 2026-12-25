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

namespace Austral\ActivityBundle\Repository;

use Austral\ActivityBundle\Entity\Interfaces\ActivityInterface;
use Austral\EntityBundle\Repository\EntityRepository;

/**
 * Austral Activity Repository.
 *
 * @extends EntityRepository<ActivityInterface>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ActivityRepository extends EntityRepository
{
}
