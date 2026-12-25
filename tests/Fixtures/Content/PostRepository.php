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

namespace Austral\ActivityBundle\Tests\Fixtures\Content;

use Austral\EntityBundle\Repository\EntityRepository;

/**
 * Repository of the posts (the lists of the admin need a repository of entity-bundle).
 *
 * @extends EntityRepository<Post>
 */
final class PostRepository extends EntityRepository
{
}
