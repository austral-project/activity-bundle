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

namespace Austral\ActivityBundle\Tests\Fixtures\Trash;

use Austral\TrashBundle\Entity\TrashItem as BaseTrashItem;
use Austral\TrashBundle\Repository\TrashItemRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Item of the trash of the application, as in the Skeleton.
 */
#[ORM\Table(name: BaseTrashItem::TABLE)]
#[ORM\UniqueConstraint(name: 'austral_trash_item_object', columns: ['object_class', 'object_id'])]
#[ORM\Index(name: 'austral_trash_item_deleted_at', columns: ['deleted_at'])]
#[ORM\Entity(repositoryClass: TrashItemRepository::class)]
class TrashItem extends BaseTrashItem
{
}
