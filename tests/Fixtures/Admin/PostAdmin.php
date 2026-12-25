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

namespace Austral\ActivityBundle\Tests\Fixtures\Admin;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\BatchAdminEvent;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Page\BatchAction;
use Austral\FormBundle\Field\TextField;
use Austral\ListBundle\Column\SwitchColumn;
use Austral\ListBundle\Column\ValueColumn;

/**
 * Module of the posts: a form, a column changed from the list, an action of the application on a selection.
 */
final class PostAdmin extends Admin
{
  public const string BATCH_ACTION = 'notify';

  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()
      ->add(new ValueColumn('name'))
      ->add(new SwitchColumn('enabled', $event->toggle('enabled')));
    $event->addBatchAction(new BatchAction(self::BATCH_ACTION, [
      'label' => 'Notify',
      'granted' => true,
      'handler' => static function (BatchAdminEvent $event): void {},
    ]));
  }

  public function configureFormMapper(FormAdminEvent $event): void
  {
    $event->getMapper()->addFieldset('general')
      ->add(TextField::create('name'))
      ->add(TextField::create('apiSecret'))
      ->add(TextField::create('title'));
  }
}
