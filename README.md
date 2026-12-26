# Austral Activity Bundle

[![Version](https://img.shields.io/packagist/v/austral/activity-bundle?label=version)](https://packagist.org/packages/austral/activity-bundle)
[![CI](https://github.com/austral-project/activity-bundle/actions/workflows/ci.yml/badge.svg?branch=4.x)](https://github.com/austral-project/activity-bundle/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/austral/activity-bundle/php?version=4.x-dev)](https://packagist.org/packages/austral/activity-bundle)
[![Symfony](https://img.shields.io/badge/symfony-7.4-black)](https://symfony.com/releases/7.4)
[![License](https://img.shields.io/github/license/austral-project/activity-bundle)](LICENSE)

The actions of the users of the back office, recorded in the database: who did what, on which object, when, with the values before and after. The back office shows them in a list.

> This bundle is part of [Austral](https://github.com/austral-project), a modular back office and CMS for Symfony.

## Requirements

- PHP 8.4 or higher
- Symfony 7.4
- Doctrine ORM 3

## Installation

```bash
composer require austral/activity-bundle
```

If you do not use Symfony Flex, register the bundle in `config/bundles.php`:

```php
return [
    // ...
    Austral\ActivityBundle\AustralActivityBundle::class => ['all' => true],
];
```

Create the entity of the application from the skeleton `src/Skeleton/Entity/Activity.php` (`App\Entity\Austral\ActivityBundle\Activity`, table `austral_activity`), then update the database schema:

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

The recording starts at once. The entries are personal data: read [Personal data](#personal-data) before.

## Configuration

All the keys are optional:

```yaml
# config/packages/austral_activity.yaml
austral_activity:
  enabled: true              # false: nothing is recorded, the entries already there can still be read
  actions: [ create, update, delete, trash, restore, purge, duplicate, change, sort, batch, login, logout, clear ]   # the default
  changes:
    enabled: true            # false: the actions without the values before and after
    ignored_fields: []       # words of the names of other fields to mask, e.g. [phone, address]
    max_length: 500          # characters kept of a value (50 to 10000)
  modules:
    exclude: []              # paths of the modules not recorded, their children too, e.g. [log]
  purge:
    after_days: 365          # austral:activity:purge deletes the entries older than 365 days; 0: never
  entities:
    activity: App\Entity\Austral\ActivityBundle\Activity

when@test:
  austral_activity:
    enabled: false
```

## Usage

### What is recorded

| Action | When |
|---|---|
| `create`, `update` | a form of the admin is saved; an `update` only when a value changed |
| `delete` | an object is deleted, one entry by object for a selection or a whole list |
| `trash`, `restore`, `purge` | with trash-bundle: put in the trash, restored, deleted permanently (`austral:trash:purge` included). One entry for an object and those that follow it |
| `duplicate` | an object is duplicated, the entry is about the copy |
| `change` | a value is changed from the list (switch, choice), one entry by object |
| `sort` | the order of a list is changed, one entry with the positions |
| `batch` | an action of the application on a selection, one entry by object with the name of the action |
| `login`, `logout` | in the firewall `austral_admin` only; with the two-factor authentication, after the code |
| `clear` | entries of the activity log are deleted in the admin: one entry by request, with their number and their period |

Each entry has the action, the module, the class, the id and the label of the object, the id and the name of the user, the source and the date. The source is `admin` for a page of the back office, `other` for the rest: MCP server, command, code of the application. The object and the user are kept as texts: the entry stays when they are deleted.

`clear` is always recorded, even when it is not in `actions` or when the module `log` is excluded: the log is not emptied without a trace. Only `enabled: false` stops it. These entries cannot be deleted in the admin, not even by a root user: only the purge deletes them.

An action that was not saved is not recorded. An action already saved when an error happens is recorded.

A failure of the log never breaks an action: the entry is lost and the error is logged.

### Values before and after

The values of `create`, `update`, `duplicate`, `change` and `sort` are read from Doctrine when the object is saved. The entry of an object also has:

- its translations: `title[fr]`;
- the entities saved with it: `lines[Label].quantity` for a value, `lines[Label]` for an entity added or removed;
- its collections: the labels before and after.

An entity is kept as its label, a file as its name. A long text is cut around the first difference. 100 fields are kept at most by entry. The id and the dates of creation and of update are left out.

**Masked values.** A field whose name contains one of these words is recorded as `***`, before and after: `password`, `passwd`, `pwd`, `passphrase`, `secret`, `token`, `credential`, `code`, `key`, `salt`, `hash`, `twofactor`, `iban`, `cardnumber`, `cvv`, `cvc`. The same words mask the keys of a JSON field. `keyname`, `keywords` and the postal, country and language codes are not masked. Add your own words with `changes.ignored_fields`.

The value of a setting whose key says that it is a secret (`getKeyname()`, e.g. `smtp_password`) is masked too.

### Personal data

An entry says what a named person did, and its values can hold the data of others (a customer, a member). Before you enable the log:

- tell the users of the back office that their actions are recorded;
- mask the personal fields that you do not need with `changes.ignored_fields`, or record no value with `changes.enabled: false`;
- exclude the modules that you do not need with `modules.exclude`;
- choose a duration with `purge.after_days`, and run the purge every day. Without the command, the entries are kept for ever.

The IP address is not recorded. The deletion of a user or of an object does not delete its entries: they stay until the purge, or until a user deletes them in the admin.

### Purge

```bash
php bin/console austral:activity:purge                 # every day, by cron or Symfony Scheduler
php bin/console austral:activity:purge --dry-run       # counts, deletes nothing
php bin/console austral:activity:purge --days=90
```

```cron
30 3 * * * php /path/to/project/bin/console austral:activity:purge
```

`after_days: 0` disables the purge without `--days`. `austral.activity.purged` (`ActivitiesPurgedEvent`) is dispatched after the purge.

### Record your own actions

`Austral\ActivityBundle\Record\ActivityRecorder` (`austral.activity.recorder`):

```php
use Austral\ActivityBundle\Enum\ActivityAction;
use Austral\ActivityBundle\Record\ActivityRecord;

// about an object: give its module
$recorder->record(new ActivityRecord(
    ActivityAction::Update,
    module: 'website/pages',
    objectClass: Page::class,
    objectId: $page->getId(),
    label: (string) $page,
    changes: ['status' => ['before' => 'draft', 'after' => 'online']],
));

// about no object
$recorder->record(new ActivityRecord(ActivityAction::Update, label: 'Import of the products'));
```

- The user, the source and the date are added. `userId`, `userName`, `source` and `createdAt` replace them.
- Call it once the action is saved. During a request, the entry is written with the response; in a command, at once.
- The values of `changes` are saved as you give them: never a secret, they are not masked here.
- An entry with an object and without module is read by a root user only.
- `record()` does nothing with `enabled: false`, for an action that is not in `actions` or for an excluded module.

## Administration

With [austral/admin-bundle](https://github.com/austral-project/admin-bundle), the module **Activity log** (`log/activity`) is added to the back office (`src/Bridge/Admin/`). Its entries cannot be created nor changed:

- the list of the entries, the last one first: date, action, element, module, user; filters on the action, the module, the user, the source and the date, search in the name and the id of the element;
- the page of an entry (action `show`): its details, the values before and after, a link to the object when the user can edit it;
- export CSV and JSON, without the values before and after;
- delete an entry, or all of them: only those that the user reads. An entry `clear` keeps who did it, when, how many entries and their period, and cannot be deleted in its turn;
- the checks of the configuration page: recording enabled, purge, excluded modules, table, number of entries.

| Action | Role |
|---|---|
| list | `ROLE_LOG_ACTIVITY` |
| page of an entry, with the values | `ROLE_LOG_ACTIVITY_SHOW` |
| export | `ROLE_LOG_ACTIVITY_DOWNLOAD` |
| delete an entry | `ROLE_LOG_ACTIVITY_DELETE` |
| delete all the entries | `ROLE_LOG_ACTIVITY_TRUNCATE` |

`php bin/console austral:admin:roles` creates these roles. Give them only to the users who may see the actions of the others, and the last two only to those who may erase them. Then each user reads:

| Entries | Read by |
|---|---|
| of a module | the users who can list this module |
| of a module with the rights by object | the users who also have its role `_ALL_OBJECTS`: the others read none of its entries |
| without module nor object (login, logout, free entry) | every user with `ROLE_LOG_ACTIVITY` |
| with an object and without module, or of a module that no longer exists | a root user |

The page of an entry is the template `@AustralActivity/admin/activity.html.twig`, to override in `templates/bundles/AustralActivityBundle/admin/activity.html.twig`. The module is a child of the module "Logs" (`log`, `/log/activity`), next to the errors of log-bundle; without log-bundle, the activity log is its only child. It is disabled in the configuration of admin-bundle:

```yaml
austral_admin:
  modules:
    log:
      children:
        activity: { enabled: false }
```

## Limits

- **Only the actions of the admin are recorded**, and those made with the forms of the admin (MCP server). A command or a controller of the application uses the recorder.
- **Extra actions** (`extendActions`) are not recorded: the bundle does not know what they do. Record them in their method.
- **The creation of a translation** (button "Create the translation") is not recorded. The changes saved then in its form are.
- **A secret in a free text** is not detected: only the names of the fields are read. A password written in a description or in a label is recorded as it is.
- The log is not a proof: a person with access to the database can change it.

## Documentation

The full documentation is available at https://austral.dev.

## Versions

| Bundle | Symfony | PHP | Branch |
|--------|---------|-----|---------|
| 4.x    | 7.4     | ≥ 8.4 | `4.x` |

New bundle in Austral 4.0, there is no 3.x version. See the [CHANGELOG](CHANGELOG.md) and [UPGRADE-4.0](UPGRADE-4.0.md).

## Contributing

Contributions are welcome: see the [contributing guide](https://github.com/austral-project/.github/blob/master/CONTRIBUTING.md). To report a security issue, follow the [security policy](https://github.com/austral-project/.github/blob/master/SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).

## Credits

Created by [Matthieu Beurel](https://www.mbeurel.com). Sponsored by [Yipikai Studio](https://yipikai.studio).
