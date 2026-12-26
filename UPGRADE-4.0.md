# Upgrade to 4.0

`austral/activity-bundle` is new in Austral 4.0: there is no 3.x version to upgrade from.

## Requirements

- PHP 8.4 minimum
- Symfony 7.4
- Doctrine ORM 3
- For the back office, `austral/admin-bundle` 4.0, with `AdminEvents::BATCH` and `ObjectAdminEvent::getDeletion()`

## Installation in an application upgraded from Austral 3.1

```diff
+ "austral/activity-bundle": "^4.0"
```

1. Register the bundle in `config/bundles.php` if you do not use Symfony Flex.
2. Create the entity `App\Entity\Austral\ActivityBundle\Activity` from the skeleton of `src/Skeleton/Entity/`.
3. Create the table: `doctrine:migrations:diff`, then `doctrine:migrations:migrate`.
4. Choose what is recorded and for how long in `config/packages/austral_activity.yaml`, and tell the users of the back office (see the README, "Personal data").
5. Give the roles `ROLE_LOG_ACTIVITY`, `ROLE_LOG_ACTIVITY_SHOW` and `ROLE_LOG_ACTIVITY_DOWNLOAD` to the users who may see the actions of the others (`austral:admin:roles` creates them). Give `ROLE_LOG_ACTIVITY_DELETE` and `ROLE_LOG_ACTIVITY_TRUNCATE` only to those who may erase entries.
6. Run `austral:activity:purge` every day.
