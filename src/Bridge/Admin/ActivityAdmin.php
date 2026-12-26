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
use Austral\ActivityBundle\Enum\ActivityAction;
use Austral\ActivityBundle\Enum\ActivitySource;
use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\DeleteAdminEvent;
use Austral\AdminBundle\Event\ExportAdminEvent;
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\Contracts\Action\Action;
use Austral\FilterBundle\Filter\ChoiceFilter;
use Austral\FilterBundle\Filter\EnumFilter;
use Austral\FilterBundle\Filter\PeriodFilter;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\ListBundle\Column\ChoicesColumn;
use Austral\ListBundle\Column\DateColumn;
use Austral\ListBundle\Column\ValueColumn;
use Austral\ListBundle\Mapper\ListMapper;

/**
 * Austral Activity Admin.
 *
 * Module log/activity of admin-bundle: the list of the entries (filters on the action, the module, the user, the
 * source and the period, search in the label and the id of the object), and the page of an entry with the values before
 * and after (action "show").
 *
 * The entries cannot be created nor changed. They can be deleted, one by one or all of them, with the roles of these
 * actions; ActivityListener then records an entry "clear". The entries "clear" cannot be deleted here, not even by a root
 * user: only the purge deletes them.
 *
 * The rights: a user reads the actions of every user, but only on the modules that he can list and where the rights by
 * object hide nothing from him (ActivityAccess); a root user reads everything. The restriction is in the query: it applies
 * to the list, to the export, to the page of an entry (404) and to the deletions. An entry without module is read by
 * every user of this module when it is about no object (login, logout, free entry of the application), else by a root
 * user only. The values before and after, which can hold personal data, need the role of the action "show" as well; the
 * list and the export never hold them.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ActivityAdmin extends Admin
{
  public const string ACTION_SHOW = 'show';

  /**
   * ActivityAdmin constructor
   *
   * @param ModuleRegistry    $registry
   * @param AdminUrlGenerator $urls
   * @param ObjectUrlFinder   $objectUrls
   * @param ActivityAccess    $access
   */
  public function __construct(
    private readonly ModuleRegistry $registry,
    private readonly AdminUrlGenerator $urls,
    private readonly ObjectUrlFinder $objectUrls,
    private readonly ActivityAccess $access,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getEvents(): array
  {
    return [
      AdminEvents::EXPORT_CONFIGURE => 'configureExport',
      AdminEvents::DELETE => 'refuseTrace',
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    $builder = $event->getQueryBuilder();
    $root = $event->getRootAlias();
    $this->access->restrict($builder, $root);
    if ($event->is(QueryAdminEvent::CONTEXT_LIST) || $event->is(QueryAdminEvent::CONTEXT_EXPORT))
    {
      // The ids are UUID v7: the order of the entries of a same second
      $builder->orderBy("{$root}.createdAt", 'DESC')->addOrderBy("{$root}.id", 'DESC');
    }
    if ($event->is(QueryAdminEvent::CONTEXT_TRUNCATE))
    {
      // "Delete all" leaves the traces of the deletions
      $builder->andWhere("{$root}.action != :austral_activity_clear")->setParameter('austral_activity_clear', ActivityAction::Clear);
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $module = $event->getModule();
    $urls = $this->urls;
    $mapper = $event->getMapper();
    $mapper
      ->add(new DateColumn('createdAt', ['label' => 'activity.fields.createdAt', 'date_format' => 'Y-m-d H:i:s']))
      ->add(new ChoicesColumn('action', ['label' => 'activity.fields.action', 'choices' => self::actionChoices()]))
      ->add(new ValueColumn('label', ['label' => 'activity.fields.label', 'size' => 'col--wrap']))
      ->add(new ValueColumn('module', [
        'label' => 'activity.fields.module',
        'getter' => fn (ActivityInterface $activity): ?string => $this->moduleLabel($activity->getModule()),
        'translate_value' => true,
      ]))
      ->add(new ValueColumn('userName', ['label' => 'activity.fields.userName']));

    if ($module->isGranted(self::ACTION_SHOW))
    {
      $url = static fn (object $activity): string => $urls->object($module, self::ACTION_SHOW, $activity);
      $mapper->setRowUrl($url);
      $mapper->addRowAction(new Action(self::ACTION_SHOW, [
        'label' => 'activity.actions.show',
        'picto' => 'austral-picto/eye',
        'url' => $url,
      ]), -10);
    }
    $this->protectTraces($mapper);
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $modules = [];
    $paths = $this->access->modulePaths();
    foreach ($this->registry->all() as $path => $definition)
    {
      if ($definition->isEntity() && (null === $paths || \in_array($path, $paths, true)))
      {
        $modules[$this->translationKey($definition)] = $path;
      }
    }
    $event->getMapper()->filter()
      ->add(new SearchFilter('search', ['label' => 'activity.fields.search', 'properties' => ['label', 'objectId']]))
      ->add(new EnumFilter('action', ['label' => 'activity.fields.action', 'enum' => ActivityAction::class, 'label_prefix' => 'activity.action.']))
      ->add(new ChoiceFilter('module', ['label' => 'activity.fields.module', 'choices' => $modules]))
      ->add(new SearchFilter('user', ['label' => 'activity.fields.userName', 'properties' => ['userName', 'userId']]))
      ->add(new EnumFilter('source', ['label' => 'activity.fields.source', 'enum' => ActivitySource::class, 'label_prefix' => 'activity.source.']))
      ->add(new PeriodFilter('createdAt', ['label' => 'activity.fields.createdAt']));
  }

  /**
   * configureExport
   * The path of the module instead of its name, and the technical columns; never the values before and after.
   *
   * @param ExportAdminEvent $event
   *
   * @return void
   */
  public function configureExport(ExportAdminEvent $event): void
  {
    $event->getMapper()
      ->remove('module')
      ->add(new ValueColumn('module', ['label' => 'activity.fields.module']))
      ->add(new ValueColumn('objectClass', ['label' => 'activity.fields.objectClass']))
      ->add(new ValueColumn('objectId', ['label' => 'activity.fields.objectId']))
      ->add(new ValueColumn('source', ['label' => 'activity.fields.source']));
  }

  /**
   * refuseTrace
   * The entry "clear" left by a deletion is not deleted, whatever the action (delete, batch): the log would no longer tell
   * how many entries were deleted. The purge deletes it with the other entries, once it is old enough.
   *
   * @param DeleteAdminEvent $event
   *
   * @return void
   */
  public function refuseTrace(DeleteAdminEvent $event): void
  {
    if ($this->isTrace($event->getObject()))
    {
      $event->refuse('activity.refused.clear');
    }
  }

  /**
   * show
   * Page of an entry: its details, and the values before and after.
   *
   * @param PageAdminEvent $event
   *
   * @return void
   *
   * @throws \LogicException when the entity of the module is not an entry of the activity log
   */
  public function show(PageAdminEvent $event): void
  {
    $activity = $event->getObject();
    if (!$activity instanceof ActivityInterface)
    {
      throw new \LogicException(\sprintf('The module "%s" is not a module of the activity log.', $event->getModule()->getPath()));
    }

    $event->setTemplate('@AustralActivity/admin/activity.html.twig')->addVars([
      'activity' => $activity,
      'module_label' => $this->moduleLabel($activity->getModule()),
      'object_url' => $this->objectUrls->find($activity, $event->getRequest()),
      'list_url' => $this->urls->module($event->getModule()),
    ]);
  }

  /**
   * actionChoices
   * The actions for the ChoicesColumn: value => its translation key and its color.
   *
   * @return array<string, array{label: string, status: string}>
   */
  public static function actionChoices(): array
  {
    $choices = [];
    foreach (ActivityAction::cases() as $action)
    {
      $choices[$action->value] = [
        'label' => "activity.action.{$action->value}",
        'status' => match ($action)
        {
          ActivityAction::Create, ActivityAction::Duplicate, ActivityAction::Restore => 'success',
          ActivityAction::Delete, ActivityAction::Purge, ActivityAction::Clear => 'error',
          ActivityAction::Trash => 'warning',
          ActivityAction::Update, ActivityAction::Change, ActivityAction::Sort, ActivityAction::Batch => 'info',
          ActivityAction::Login, ActivityAction::Logout => 'neutral',
        },
      ];
    }

    return $choices;
  }

  /**
   * protectTraces
   * No button "delete" on the rows of the entries "clear". The other rows keep the default one.
   *
   * @param ListMapper $mapper
   *
   * @return void
   */
  private function protectTraces(ListMapper $mapper): void
  {
    foreach ($mapper->getRowActions() as $default)
    {
      if (ModuleAction::DELETE === $default->getName())
      {
        $mapper->addRowAction(new Action(ModuleAction::DELETE, [
          'granted' => fn (object|array|null $activity = null): bool => $default->isGranted($activity) && !$this->isTrace($activity),
        ] + $default->getOptions()));
      }
    }
  }

  /**
   * isTrace
   *
   * @param mixed $activity
   *
   * @return bool
   */
  private function isTrace(mixed $activity): bool
  {
    return $activity instanceof ActivityInterface && ActivityAction::Clear === $activity->getAction();
  }

  /**
   * moduleLabel
   * The translation key of the name of a module, its path when it does not exist any more.
   *
   * @param string|null $path
   *
   * @return string|null
   */
  private function moduleLabel(?string $path): ?string
  {
    return null !== $path && $this->registry->has($path) ? $this->translationKey($this->registry->get($path)) : $path;
  }

  /**
   * translationKey
   *
   * @param ModuleDefinition $definition
   *
   * @return string
   */
  private function translationKey(ModuleDefinition $definition): string
  {
    return "pages.names.{$definition->getTranslationKey()}.plural";
  }
}
