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

/**
 * Status of a post.
 */
enum PostStatus: string
{
  case Draft = 'draft';
  case Published = 'published';
}
