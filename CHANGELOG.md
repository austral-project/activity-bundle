# Changelog

All notable changes to this bundle are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). All Austral bundles share the same major and minor version.

## [Unreleased]

First version of `austral/activity-bundle`: the actions of the users of the back office, recorded in the database.

### Added

- The module of the activity log is a child of the module "Logs" (`log`), next to the errors of log-bundle (`/log/activity`, roles `ROLE_LOG_ACTIVITY`, `ROLE_LOG_ACTIVITY_SHOW`, `ROLE_LOG_ACTIVITY_DOWNLOAD`, `ROLE_LOG_ACTIVITY_DELETE`, `ROLE_LOG_ACTIVITY_TRUNCATE`, translations `pages.names.logActivity`); the container `log` is declared as in log-bundle, so that it exists without it.
- `Activity` entity (mapped superclass, without setter), its interface, its repository, its entity manager (`austral.entity_manager.activity`) and the skeleton `App\Entity\Austral\ActivityBundle\Activity` (table `austral_activity`).
- `ActivityAction` enum: `create`, `update`, `delete`, `trash`, `restore`, `purge`, `duplicate`, `change`, `sort`, `batch`, `login`, `logout`, `clear`; `ActivitySource` enum: `admin`, `other`.
- `Record\ActivityRecorder` (`austral.activity.recorder`) and `Record\ActivityRecord`: the entries of a request are written with its response, in SQL; the actions that were not saved are left out; a failure is logged and never breaks an action.
- `Change\ChangeTracker`: the values before and after, read from the flushes of Doctrine, with the translations, the collections and the entities saved with the object.
- `Change\SensitiveFields`: the values of the fields whose name says that they are a secret are masked (`***`); `austral_activity.changes.ignored_fields` adds words.
- `austral:activity:purge` command and `Purge\ActivityPurger` (`austral.activity.purger`): deletes the entries older than `austral_activity.purge.after_days` days; `--days`, `--dry-run`; event `austral.activity.purged` (`ActivitiesPurgedEvent`).
- Bridge with admin-bundle: records the forms, the deletions, the duplications, the changes from the list, the sorts and the batch actions; module `log/activity` (list, filters, page of an entry, export without the values, deletion of an entry or of all of them), restricted to the modules of the user; checks of the configuration page.
- Deletion of entries of the activity log in the admin: recorded as one entry `clear` by request, with their number and their period, whatever `actions` and `modules.exclude`. The entries `clear` cannot be deleted in the admin, only by the purge.
- Bridge with trash-bundle: records the restorations and the permanent deletions.
- Bridge with SecurityBundle: records the logins and the logouts of the firewall `austral_admin`.
- Configuration `austral_activity`: `enabled`, `actions`, `changes` (`enabled`, `ignored_fields`, `max_length`), `modules.exclude`, `purge.after_days`, `entities.activity`.
- Translations `austral.en.yaml` / `austral.fr.yaml`.
- Tests on SQLite: configuration, container, recorder, changes, masked values, purge, bridges and module of the admin.
