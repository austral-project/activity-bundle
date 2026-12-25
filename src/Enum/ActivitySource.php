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

namespace Austral\ActivityBundle\Enum;

/**
 * Austral Activity Source.
 *
 * Where the action comes from: a page of the admin, or anything else (MCP server, command, code of the application).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum ActivitySource: string
{
  case Admin = 'admin';
  case Other = 'other';
}
