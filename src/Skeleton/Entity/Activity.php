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

namespace App\Entity\Austral\ActivityBundle;

use Austral\ActivityBundle\Entity\Activity as BaseActivity;
use Austral\ActivityBundle\Repository\ActivityRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Austral Activity Entity.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'austral_activity')]
#[ORM\Index(name: 'austral_activity_created_at', columns: ['created_at'])]
#[ORM\Index(name: 'austral_activity_object', columns: ['object_class', 'object_id'])]
#[ORM\Index(name: 'austral_activity_user', columns: ['user_id'])]
#[ORM\Entity(repositoryClass: ActivityRepository::class)]
class Activity extends BaseActivity
{
}
