# Changelog

All notable changes to `vimatech/laravel-membership` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.2.0] - 2026-12-17

This release drops Laravel 11 and closes several authorization and concurrency holes. If you enabled `prevent_role_escalation`, or call the package from your own transactions, read **Upgrading** first.

### Added

- `Membership::configuredClass()` returns the configured membership model class, checked.
- `membership.allow_multiple_owners` (default `true`). Set it to `false` and `AddMember` and `UpdateMemberRole` throw `CannotAddMultipleOwnersException` instead of creating a second owner. `EnsureSingleOwner` and that exception already shipped, but nothing called or threw them, and the config key they read was missing.

### Removed

- **Breaking:** Laravel 11 support. Laravel 11 stopped receiving security fixes on 12 March 2026. Advisories published on 9 December 2026 cover every 11.x release and no fix is coming, so Composer 2.11 refuses to install them unless advisory blocking is off. An application on Laravel 11 stays on the last release that declared it.

### Changed

- **Breaking for code that builds actions by hand:** `AddMember`, `RemoveMember`, `UpdateMemberRole`, `TransferOwnership` and `EnsureRoleCanBeChanged` take different constructor dependencies. Resolve them from the container, for example `app(AddMember::class)`. Code that calls `new` on them must be updated.
- Every action now locks the entity's own row in a transaction on the entity's connection, and reads the memberships it checks or changes with a locking read. Outside a transaction of yours, an action that deadlocks is retried, up to three attempts. See Concurrency in the README.
- A `membership.models.membership` that does not extend `Membership` is now refused with an `InvalidArgumentException` naming the key. Before, the actions wrote rows through whatever class it named.
- Roles passed to `hasRole()`, `hasAnyRole()`, `hasMemberWithRole()`, `MembershipGate::hasRole()` and the `withRole()` and `withAnyRole()` scopes now go through `RoleComparator::normalize()`. An int-backed enum raises a `TypeError` there. It never matched a stored role anyway.
- `EnsureNotLastOwner::execute()` and `EnsureNotLastAdmin::execute()` accept the new role as an optional second argument. `EnsureSingleOwner::execute()` accepts the membership being changed as an optional third argument. Existing calls still work.
- `composer.json` requires `laravel/framework` instead of separate `illuminate/*` components. The package uses `Illuminate\Foundation\Events\Dispatchable` and helpers like `config()`, `app()`, `config_path()` and `database_path()`, which only the framework ships. A Laravel application already has it, so nothing changes there. A project with only `illuminate/*` components used to install the package and fail at runtime. It is now refused at install.
- `composer.json` metadata: `homepage` points to `https://vimatech.io/open-source/` and the author entry has a `homepage`. No code change.

### Fixed

Authorization:

- `hasRoleAtLeast()` and the self-demotion and role-escalation guards ranked the two roles of a comparison from two different tables. The stored role (a string) used `membership.roles`, while a required enum role used its own `level()`. With enum levels 3, 2 and 1 and the default levels 100, 50 and 10, a plain member passed `hasRoleAtLeast($entity, Role::Admin)`. When either side is a `MembershipRole` enum, both sides are now ranked by that enum.
- With `prevent_role_escalation` on, a role change by an actor who is not a member of the entity is now refused. The guard used to return silently, so a member of another tenant could promote anyone. The actor is checked before anything about the target is read: a role change to the member's current role used to return the membership to any actor.
- With `prevent_role_escalation` on, an actor can no longer change the role of, or remove, a member whose current role is above their own. An admin could demote or remove an owner. A role change ranks the member's current role on the new role's scale. A removal ranks from `membership.roles`.
- With `prevent_role_escalation` on, `AddMember` and `RemoveMember` now check the actor they receive. It only reached the event, so an admin could add an owner and a non-member could add anyone.

Ownership and roles:

- `TransferOwnership` demotes every owner other than the new one. It demoted only the owner with the oldest `created_at`, so a transfer between two owners left two owners, and the one picked within the same second was arbitrary. `OwnershipTransferred` is dispatched once per demoted owner.
- `TransferOwnership` no longer throws a `TypeError` when the previous owner's member record was deleted. Such an entity could never change owner.
- The last owner or admin can move to another role of the same set, for example between two roles listed in `membership.owner_roles`. Any role change of the last member of the set used to be refused.

Soft deletes and cache:

- With soft deletes on, a removed member can be added again. The unique index on member and entity ignores `deleted_at`, so the insert failed. The soft-deleted row is now restored with the new role, `joined_at`, inviter and metadata. No schema change is needed. The restore updates the existing row, so Eloquent fires `updated`, not `created`.
- The membership lookup cache is cleared when a `Membership` model is created, updated, deleted, restored or force deleted, and entirely when a transaction rolls back. Only the package actions cleared it, so a change made through the model, or undone by a rollback, kept answering from the old lookup until the end of the request.
- A membership model that overrides `booted()` without calling its parent keeps the soft delete scope and the cache clearing. Both were registered in `Membership::booted()`, so such a subclass listed removed members and served stale lookups.

Concurrency and events:

- Actions on one entity no longer race. Every action locks the entity's row before it reads any membership, so actions on the same entity run one after the other. The guards count with a locking read, so they see what the previous action committed, even inside a transaction of yours that read before the call. Before, they counted before any transaction opened: two concurrent removals or demotions could both pass and leave the entity without an owner, and two owners could be added at once with `allow_multiple_owners` set to `false`. PostgreSQL REPEATABLE READ is the exception: see Upgrading.
- Actions open their transaction on the connection of the configured membership model. They used the default connection, which a membership model on another connection never joined.
- `MemberAdded`, `MemberRemoved`, `MemberRoleUpdated` and `OwnershipTransferred` are now dispatched after the transaction commits, and not at all if it rolls back. They were dispatched inside it, so listeners acted on changes a rollback later undid.
- `addMember()` no longer dispatches `MemberAdded` when a model listener vetoes the insert or the restore. It used to announce a member that was never written.

Tooling:

- `composer analyse` passes on Laravel 12 as well as Laravel 13.

### Deprecated

- `InvalidRoleException`. The package never throws it. It will be removed in 2.0.0.
- `FindMembership::forget()`. Nothing calls it, because a `Membership` model now clears its own cache entry when written. It will be removed in 2.0.0.

### Upgrading

Default setup:

- With the default configuration (`prevent_role_escalation` off, `allow_multiple_owners` on, roles as plain strings or as an enum whose levels match `membership.roles`), nothing changes for code that calls the package.

Roles and guards:

- If your `MembershipRole` enum declares levels that differ from `membership.roles`, `hasRoleAtLeast()` and the guards now follow the enum. A stored role that is not a case of the enum it is compared to throws `UnsupportedRoleHierarchyException`. Before, it was ranked from `membership.roles`.
- If you enabled `prevent_role_escalation`, it now also refuses actors who are not members of the entity, and changes or removals aimed at a member ranked above the actor, on `addMember()`, `updateMemberRole()` and `removeMember()`. Calls without an `$actor` are still not checked. Where 1.1.1 let such a call through, it now throws `RoleEscalationException`. Map it, and `SelfDemotionException`, to a 403 response in your exception handler, as you would any authorization failure.
- If you enabled `prevent_role_escalation`, add the first member of a new entity without an `actor:`. The actor must already be a member, so a creator adding themselves as owner is refused with `RoleEscalationException`.
- If you enabled `prevent_role_escalation` and your roles enum declares a role that `membership.roles` does not list, add it to `membership.roles`. A removal on behalf of an actor ranks from there, and a missing role now throws `UnsupportedRoleHierarchyException` where the removal used to go through unchecked.

Owners:

- If you have more than one owner per entity, `TransferOwnership` now demotes all of them, and your `OwnershipTransferred` listeners run once per demoted owner.
- If you call `EnsureSingleOwner::execute()` directly, it now follows `membership.allow_multiple_owners`, which the package configuration sets to `true`. The call no longer enforces a single owner. Under 1.1.1 the class defaulted to `false` because the key was not in the configuration. Set `'allow_multiple_owners' => false` to keep enforcing it.

Transactions:

- If your own transactions write memberships, or insert rows whose foreign key references the entity, and then call the package, lock the entity row first, as the package now does. Otherwise two such transactions can deadlock.
- If your transactions call the package on MySQL, be ready to retry them on `DeadlockException`. The locking reads lock index gaps, so an action can deadlock with one on a neighbouring entity.
- If your transactions call the package at PostgreSQL REPEATABLE READ, run them at READ COMMITTED or SERIALIZABLE instead. At REPEATABLE READ a locking read cannot see an owner added after your snapshot, so `allow_multiple_owners` set to `false` does not hold there.
- If your transactions call the package on MariaDB 11.8 or later, be ready to retry them on `DeadlockException` too. With `innodb_snapshot_isolation` on, the default there, a call made after your transaction has read can fail that way instead of with the package's own exception.
- A listener on a membership event that throws no longer rolls the change back, because the change is committed before the event is dispatched. Move any veto into your own validation before calling the package.

Models and cache:

- If `membership.models.membership` names a class that does not extend `Membership`, make it extend `Membership`. The configuration is now refused.
- If you listen to Eloquent `created` on memberships, a member added back after a soft delete now fires `updated` instead.
- If you write memberships through the query builder (`Membership::query()->update(...)`), call `app(FindMembership::class)->flush()` afterwards. A bulk write fires no model event and leaves cached lookups in place.

## [1.1.1] - 2026-10-05

### Fixed

- `TransferOwnership` no longer leaves an entity without an owner when ownership is transferred to the member who already holds it. The previous owner's row was demoted, then the promotion of the same row was skipped because Eloquent saw no change on the second instance it held, and `OwnershipTransferred` was dispatched anyway. The call now throws `CannotTransferOwnershipException` and changes nothing.
- `TransferOwnership` no longer guesses the role the previous owner is demoted to. It read the second entry of `membership.admin_roles` and fell back to `admin` when there was none: with `admin_roles` set to `['owner']` the previous owner became `admin`, a role the configuration never declared, and with `['admin', 'owner']` it stayed `owner`, leaving two owners. The previous owner now gets the first role of `membership.admin_roles` that is not in `membership.owner_roles`. When there is none, or when `membership.owner_roles` is empty, the call throws `CannotTransferOwnershipException` naming the key to fix, before anything is written.

### Upgrading

- With the default configuration nothing changes: the previous owner is still demoted to `admin`.
- If `membership.admin_roles` does not list the owner role first, the previous owner is now demoted to the first non-owner role of the list instead of its second entry. With `['admin', 'manager']` the previous owner used to become `manager` and now becomes `admin`; with `['manager']` they used to become `admin` and now become `manager`. Order `admin_roles` so that the role previous owners should get is the first non-owner role.
- A transfer to the current owner now throws. It previously removed the only owner, so no caller could rely on its result; if your code can reach that case, check the member's role before calling.
- If `membership.admin_roles` lists only owner roles, add the role previous owners should keep, for example `'admin_roles' => ['owner', 'admin']`.

## [1.1.0] - 2026-09-26

### Added

- `membership.run_migrations` (default `true`). Set it to `false` to stop the package from loading its own migration, and ship the published copy in your application instead. Any value other than a boolean is refused at boot with an `InvalidArgumentException` naming the key.

### Changed

- `vendor:publish --tag=membership-migrations` now writes `database/migrations/0001_01_01_000003_create_memberships_table.php` instead of `create_memberships_table.php`. The migration the package loads itself has no timestamp prefix, and Laravel runs migrations in basename order, so it always ran after every timestamped migration of the application. On a fresh database (`migrate:fresh`, CI, a new environment) an application migration that altered `memberships` or declared a foreign key to it failed with the table missing. The published name sorts right after Laravel's own `0001_01_01` migrations, before anything the application adds. A file published by an earlier version kept the old basename, replaced the package's copy and therefore still ran last.

### Upgrading

- Nothing changes unless you opt in. `run_migrations` defaults to `true`, and the loaded migration keeps the name `create_memberships_table` that existing databases already recorded, so no migration becomes pending on upgrade.
- To have `memberships` created before your own migrations: set `'run_migrations' => false` in `config/membership.php`, then run `php artisan vendor:publish --tag=membership-migrations`. Do both. Publishing without disabling `run_migrations` runs the migration twice and fails with `table "memberships" already exists`; disabling it without publishing leaves nothing that creates the table.
- On a database that already recorded `create_memberships_table`, the published migration shows as pending and would fail on the existing table. Rename the recorded row instead of running it: `UPDATE migrations SET migration = '0001_01_01_000003_create_memberships_table' WHERE migration = 'create_memberships_table'`.
- If you published `create_memberships_table.php` with an earlier version to customise the table, that file still replaces the package's copy and still runs last. Rename it to `0001_01_01_000003_create_memberships_table.php`, set `run_migrations` to `false`, and rename the recorded row as above.

## [1.0.2] - 2026-09-01

### Fixed

- The self-demotion and role-escalation guards no longer pass silently on a role they cannot rank. Both looked the level up themselves and skipped the check whenever either side was absent from `membership.roles`, so with the guard explicitly enabled a change to a custom role outside the map was permitted with nothing raised. They now go through `RoleComparator::isAtLeast()`, which was already the loud path and already threw `UnsupportedRoleHierarchyException` for exactly this case. The guards simply were not using it.

- The membership lookup cache is cleared when the application terminates instead of relying on `scoped()` bindings being dropped between requests. Laravel clears scoped bindings in one place only, between queue jobs, so under a worker loop written without Octane the cache survived the request that built it, and a membership revoked or granted elsewhere in the meantime was answered from the previous request's result. A revoked member could still be found as a member.

## [1.0.1] - 2026-06-26

### Changed

- Unify CI into a single workflow and test against Laravel 13.
- Add Dependabot, `.gitattributes` (`export-ignore`) and align project meta (CONTRIBUTING, SECURITY, LICENSE).

## [1.0.0] - 2026-05-21

### Added

- Backend-only polymorphic membership layer
- Single `memberships` table architecture
- `HasMembers` and `HasMemberships` traits
- Enum-based roles via `MembershipRole` contract
- Role hierarchy support with `RoleComparator`
- Actions: `AddMember`, `RemoveMember`, `UpdateMemberRole`
- Guards: `EnsureNotLastOwner`, `EnsureNotLastAdmin`, `EnsureRoleCanBeChanged`
- Events: `MemberAdded`, `MemberRemoved`, `MemberRoleUpdated`
- `MembershipGate` policy helper
- `FindMembership` query class
- Optional facade support
- Soft delete support
- Configurable `config/membership.php`
- Laravel 11, 12 and 13 support
- Pest test suite
- PHPStan level 6
- Laravel Pint formatting
- GitHub Actions CI workflows

[Unreleased]: https://github.com/vimatech-io/laravel-membership/compare/v1.2.0...HEAD
[1.2.0]: https://github.com/vimatech-io/laravel-membership/compare/v1.1.1...v1.2.0
[1.1.1]: https://github.com/vimatech-io/laravel-membership/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/vimatech-io/laravel-membership/compare/v1.0.2...v1.1.0
[1.0.2]: https://github.com/vimatech-io/laravel-membership/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/vimatech-io/laravel-membership/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/vimatech-io/laravel-membership/releases/tag/v1.0.0
