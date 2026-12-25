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

use Austral\ActivityBundle\Entity\Interfaces\ActivityInterface;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Page\EntityQuery;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Austral Object Url Finder.
 *
 * The URL of the form of the object of an entry, for the user of the session. Null when the user cannot edit it, when it
 * was deleted (or is in the trash), when its module does not exist any more, or has variants: the entry does not keep the
 * variant.
 *
 * The object is read as the form does (EntityQuery): the restrictions of the module and the rights by object apply.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ObjectUrlFinder
{
  /**
   * ObjectUrlFinder constructor
   *
   * @param ModuleRegistry    $registry
   * @param ModuleFactory     $factory
   * @param EntityQuery       $query
   * @param AdminUrlGenerator $urls
   */
  public function __construct(
    private readonly ModuleRegistry $registry,
    private readonly ModuleFactory $factory,
    private readonly EntityQuery $query,
    private readonly AdminUrlGenerator $urls,
  ) {
  }

  /**
   * find
   *
   * @param ActivityInterface $activity
   * @param Request           $request
   *
   * @return string|null
   */
  public function find(ActivityInterface $activity, Request $request): ?string
  {
    $path = $activity->getModule();
    $id = $activity->getObjectId();
    if (null === $path || null === $id || $activity->getAction()->isFinal() || !$this->registry->has($path))
    {
      return null;
    }
    $definition = $this->registry->get($path);
    if (!$definition->isEntity() || $definition->hasVariants())
    {
      return null;
    }
    $module = $this->factory->create($definition);
    if (!$module->isGranted(ModuleAction::EDIT))
    {
      return null;
    }
    try
    {
      $object = $this->query->find($module, $request, $id);
    }
    catch (NotFoundHttpException)
    {
      return null;
    }

    return $module->isGranted(ModuleAction::EDIT, $object) ? $this->urls->object($module, ModuleAction::EDIT, $object) : null;
  }
}
