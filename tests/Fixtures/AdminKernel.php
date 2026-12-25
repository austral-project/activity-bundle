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

namespace Austral\ActivityBundle\Tests\Fixtures;

use Austral\ActivityBundle\AustralActivityBundle;
use Austral\ActivityBundle\Tests\Fixtures\Admin\NobodyRule;
use Austral\ActivityBundle\Tests\Fixtures\Admin\PostAdmin;
use Austral\ActivityBundle\Tests\Fixtures\Content\Post;
use Austral\ActivityBundle\Tests\Fixtures\Entity\Activity;
use Austral\ActivityBundle\Tests\Fixtures\Security\Group;
use Austral\ActivityBundle\Tests\Fixtures\Security\Role;
use Austral\ActivityBundle\Tests\Fixtures\Security\User;
use Austral\ActivityBundle\Tests\Fixtures\Trash\TrashItem;
use Austral\AdminBundle\AustralAdminBundle;
use Austral\DesignBundle\AustralDesignBundle;
use Austral\EntityBundle\AustralEntityBundle;
use Austral\EntityBundle\EntityManager\EntityManager;
use Austral\EntityFileBundle\AustralEntityFileBundle;
use Austral\EntityTranslateBundle\AustralEntityTranslateBundle;
use Austral\FilterBundle\AustralFilterBundle;
use Austral\FormBundle\AustralFormBundle;
use Austral\HttpBundle\AustralHttpBundle;
use Austral\ListBundle\AustralListBundle;
use Austral\SecurityBundle\AustralSecurityBundle;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\ToolsBundle\AustralToolsBundle;
use Austral\TrashBundle\AustralTrashBundle;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Psr\Log\LogLevel;
use Scheb\TwoFactorBundle\SchebTwoFactorBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\HttpKernel\Log\Logger;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\TwigComponent\TwigComponentBundle;

/**
 * Application of the functional tests of the bridges: the admin on SQLite, with security-bundle for the users, the
 * module of the posts and a second module on the same entity with the rights by object. The trash and the login with a
 * code are added when the test needs them.
 */
final class AdminKernel extends Kernel
{
  use MicroKernelTrait, TemporaryKernelTrait {
    TemporaryKernelTrait::getCacheDir insteadof MicroKernelTrait;
    TemporaryKernelTrait::getLogDir insteadof MicroKernelTrait;
  }

  /**
   * @param array<string, mixed> $activity  configuration austral_activity
   * @param bool                 $trash     with trash-bundle
   * @param bool                 $twoFactor with the second step of the login
   */
  public function __construct(private readonly array $activity = [], private readonly bool $trash = false, private readonly bool $twoFactor = false)
  {
    parent::__construct('test', false);
  }

  /**
   * @return array<array-key, mixed>
   */
  protected function variant(): array
  {
    return [$this->activity, $this->trash, $this->twoFactor];
  }

  public function registerBundles(): iterable
  {
    yield new FrameworkBundle();
    yield new SecurityBundle();
    yield new TwigBundle();
    yield new TwigComponentBundle();
    yield new DoctrineBundle();
    yield new AustralToolsBundle();
    yield new AustralEntityBundle();
    yield new AustralHttpBundle();
    yield new AustralEntityFileBundle();
    yield new AustralEntityTranslateBundle();
    yield new AustralFormBundle();
    yield new AustralListBundle();
    yield new AustralFilterBundle();
    yield new AustralSecurityBundle();
    // The templates of the admin are those of the design system
    yield new AustralDesignBundle();
    yield new AustralAdminBundle();
    yield new AustralActivityBundle();
    if ($this->trash)
    {
      yield new AustralTrashBundle();
    }
    if ($this->twoFactor)
    {
      yield new SchebTwoFactorBundle();
    }
  }

  /**
   * build
   *
   * symfony/form is only a dev dependency here (pulled by admin-bundle) while symfony/twig-bundle is not: TwigBundle
   * then considers the form unavailable and does not define "twig.extension.form", but FrameworkBundle enables the form.
   * The pass loads the form services of TwigBundle before its ExtensionPass (priority 10) needs them.
   *
   * {@inheritDoc}
   */
  protected function build(ContainerBuilder $container): void
  {
    $container->addCompilerPass(new class implements CompilerPassInterface {
      /**
       * {@inheritDoc}
       */
      public function process(ContainerBuilder $container): void
      {
        if (!$container->has('form.extension') || $container->has('twig.extension.form'))
        {
          return;
        }
        $configDir = \dirname(new \ReflectionClass(TwigBundle::class)->getFileName() ?: '').'/Resources/config';
        new PhpFileLoader($container, new FileLocator($configDir))->load('form.php');
      }
    }, PassConfig::TYPE_BEFORE_OPTIMIZATION, 20);
  }

  protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
  {
    $loader->load(function (ContainerBuilder $container): void {
      $container->loadFromExtension('framework', [
        'secret' => 'test',
        'test' => true,
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
        'csrf_protection' => true,
        'form' => true,
        // symfony/http-client is only a dev dependency here: enabled by hand for the RecaptchaValidator of form-bundle
        'http_client' => true,
        'validation' => ['email_validation_mode' => 'html5'],
        'translator' => ['default_path' => '%kernel.project_dir%/translations', 'fallbacks' => ['en']],
        'default_locale' => 'en',
        'property_access' => true,
        'router' => ['utf8' => true],
        // asset() of the layout of the admin: symfony/asset comes with admin-bundle, not enabled by itself here
        'assets' => true,
      ]);
      $container->loadFromExtension('twig', ['strict_variables' => true]);
      $container->loadFromExtension('doctrine', [
        'dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->getDatabasePath()],
        'orm' => [
          'mappings' => [
            'Activity' => ['type' => 'attribute', 'dir' => __DIR__.'/Entity', 'prefix' => 'Austral\ActivityBundle\Tests\Fixtures\Entity', 'is_bundle' => false],
            'Content' => ['type' => 'attribute', 'dir' => __DIR__.'/Content', 'prefix' => 'Austral\ActivityBundle\Tests\Fixtures\Content', 'is_bundle' => false],
            'Security' => ['type' => 'attribute', 'dir' => __DIR__.'/Security', 'prefix' => 'Austral\ActivityBundle\Tests\Fixtures\Security', 'is_bundle' => false],
          ] + ($this->trash ? ['Trash' => ['type' => 'attribute', 'dir' => __DIR__.'/Trash', 'prefix' => 'Austral\ActivityBundle\Tests\Fixtures\Trash', 'is_bundle' => false]] : []),
        ],
      ]);
      $container->loadFromExtension('austral_activity', ['entities' => ['activity' => Activity::class]] + $this->activity);
      if ($this->trash)
      {
        $container->loadFromExtension('austral_trash', ['entities' => ['item' => TrashItem::class]]);
      }
      $container->loadFromExtension('austral_security', [
        'entities' => ['user' => User::class, 'role' => Role::class, 'group' => Group::class],
        'two_factor' => ['encryption_key' => base64_encode(str_repeat('k', 32))],
      ]);
      $container->loadFromExtension('security', [
        'role_hierarchy' => ['ROLE_ROOT' => ['ROLE_ADMIN_ACCESS', 'ROLE_USER_ACCESS']],
        'password_hashers' => [UserInterface::class => 'plaintext'],
        'providers' => ['austral_security_user' => ['id' => 'austral.security.user_provider']],
        'firewalls' => [
          'austral_admin' => [
            'pattern' => '^%austral_admin.path%',
            'lazy' => true,
            'provider' => 'austral_security_user',
            'user_checker' => 'austral.security.user_checker',
            'form_login' => [
              'login_path' => 'austral_admin_security_login',
              'check_path' => 'austral_admin_security_login',
              'default_target_path' => 'austral_admin_index',
              'enable_csrf' => true,
            ],
            ...$this->twoFactor ? ['two_factor' => [
              'auth_form_path' => 'austral_admin_security_two_factor',
              'check_path' => 'austral_admin_security_two_factor_check',
              'default_target_path' => 'austral_admin_index',
            ]] : [],
            'logout' => ['path' => 'austral_admin_security_logout', 'target' => 'austral_admin_security_login'],
          ],
        ],
        'access_control' => [
          ...$this->twoFactor ? [['path' => '^%austral_admin.path%/login/2fa', 'roles' => 'IS_AUTHENTICATED_2FA_IN_PROGRESS']] : [],
          ['path' => '^%austral_admin.path%/(login|logout|password)', 'roles' => 'PUBLIC_ACCESS'],
          ['path' => '^%austral_admin.path%', 'roles' => 'ROLE_ADMIN_ACCESS'],
        ],
      ]);
      $container->loadFromExtension('twig_component', ['anonymous_template_directory' => 'components/']);
      // The build of the admin (austral_admin_styles(), austral_admin_scripts()): an entrypoints.json of test
      $container->loadFromExtension('austral_admin', [
        'build' => __DIR__.'/build/entrypoints.json',
        'batch_actions' => true,
        'security' => $this->twoFactor ? ['two_factor' => true] : [],
        'modules' => [
          'posts' => ['name' => 'Posts', 'route' => 'posts', 'class' => PostAdmin::class, 'entity_manager' => 'test.entity_manager.post', 'sortable' => true, 'truncate' => true],
          'owned' => ['name' => 'Owned', 'route' => 'owned', 'class' => PostAdmin::class, 'entity_manager' => 'test.entity_manager.post', 'objectRights' => true],
        ],
      ]);
      $container->register('test.entity_manager.post', EntityManager::class)
        ->setArguments([new Reference('doctrine.orm.entity_manager'), new Reference('event_dispatcher'), Post::class])
        ->setPublic(true);
      $container->register(PostAdmin::class)->addTag('austral.admin');
      $container->register(NobodyRule::class)->addTag('austral.admin.object_right');

      // symfony/clock is only a dev dependency here: its service is registered by hand, for the codes of security-bundle
      $container->register('clock', NativeClock::class);
      // The critical errors only (a 500, not the expected 403 / 404) on the output of the tests: the exception
      // behind a 500 is shown with the failure
      $container->register('logger', Logger::class)->setArguments([LogLevel::CRITICAL, 'php://stderr']);
    });
  }

  protected function configureRoutes(RoutingConfigurator $routes): void
  {
    $routes->import('.', 'austral_admin');
  }
}
