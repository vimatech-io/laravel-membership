<a href="https://vimatech.io/open-source">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://vimatech.io/packages/header/laravel-membership/dark.webp">
    <img alt="Laravel Membership" src="https://vimatech.io/packages/header/laravel-membership/light.webp">
  </picture>
</a>

# Polymorphic memberships for Laravel

[![CI](https://github.com/vimatech-io/laravel-membership/actions/workflows/ci.yml/badge.svg)](https://github.com/vimatech-io/laravel-membership/actions/workflows/ci.yml)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/vimatech/laravel-membership.svg)](https://packagist.org/packages/vimatech/laravel-membership)
[![Total Downloads](https://img.shields.io/packagist/dt/vimatech/laravel-membership.svg)](https://packagist.org/packages/vimatech/laravel-membership)
[![License](https://img.shields.io/packagist/l/vimatech/laravel-membership.svg)](https://packagist.org/packages/vimatech/laravel-membership)

Attach members and roles to any Eloquent model: organizations, teams, projects or workspaces.

It answers two questions: who belongs to what, and with which role.

## Why Laravel Membership?

Most apps need to know who belongs to an organization, which role they have, and how to stop someone removing the last owner. This package does that for any model, so teams, projects and workspaces share the same code. It is backend only: no UI, no billing.

It does not decide what a user can do. Permission packages such as Spatie do that, and they work next to this one.

## Features

| Feature | Supported |
|---|---|
| Polymorphic memberships | Yes |
| Enum roles | Yes |
| Role hierarchy | Yes |
| Guards (last owner, role escalation) | Yes |
| Events | Yes |
| Scopes | Yes |
| Soft deletes | Yes |
| Policy helpers | Yes |
| Invitations | No. Use [laravel-invitations](https://github.com/vimatech-io/laravel-invitations) |
| Permissions | No. Use Spatie |
| Billing | No |
| UI | No |

## Requirements

- PHP 8.3, 8.4 or 8.5
- Laravel 12 or 13

## Installation

```bash
composer require vimatech/laravel-membership
php artisan migrate
```

The package loads its own migration. To publish the config file:

```bash
php artisan vendor:publish --tag=membership-config
```

### If your migrations touch the memberships table

The package migration has no timestamp prefix, so Laravel runs it after all your timestamped migrations. On a fresh database this fails if one of your migrations alters `memberships` or points a foreign key at it.

In that case, publish the migration under a name that sorts before yours, and stop the package from loading its own copy:

```bash
php artisan vendor:publish --tag=membership-migrations
```

```php
// config/membership.php
'run_migrations' => false,
```

Do both. If you publish without disabling `run_migrations`, the migration runs twice and fails with `table "memberships" already exists`. If you disable it without publishing, nothing creates the table.

If your database already recorded `create_memberships_table`, do not run the published migration. Rename the recorded row instead:

```sql
UPDATE migrations SET migration = '0001_01_01_000003_create_memberships_table' WHERE migration = 'create_memberships_table';
```

## Upgrading

Version 1.2.0 drops Laravel 11. The guards now use locking reads, and a few calls throw where they did not before, mostly with `prevent_role_escalation` on. Read the **Upgrading** part of the [1.2.0 entry](https://github.com/vimatech-io/laravel-membership/blob/main/CHANGELOG.md) before you update from 1.1.x.

## Quick start

Give the entity the `HasMembers` trait and the member the `HasMemberships` trait:

```php
use Vimatech\Membership\Concerns\HasMembers;
use Vimatech\Membership\Concerns\HasMemberships;

class Organization extends Model
{
    use HasMembers;
}

class User extends Authenticatable
{
    use HasMemberships;
}
```

Then add a member and check the role. The default roles are `owner`, `admin` and `member`:

```php
$organization = Organization::create(['name' => 'Acme']);
$user = User::create(['name' => 'John']);

$organization->addMember($user, 'owner');

$user->isMemberOf($organization);         // true
$user->hasRole($organization, 'owner');   // true
$organization->isAdmin($user);            // true, an owner counts as an admin
$organization->owners();                  // collection with $user
```

## Roles

Roles can be plain strings or an enum. An enum is optional:

```php
use Vimatech\Membership\Contracts\MembershipRole;

enum OrganizationRole: string implements MembershipRole
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Member = 'member';

    public function level(): int
    {
        return match ($this) {
            self::Owner => 100,
            self::Admin => 50,
            self::Member => 10,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Admin => 'Admin',
            self::Member => 'Member',
        };
    }
}
```

A string role is ranked with the levels in `membership.roles`. If a comparison involves a `MembershipRole` enum, both sides are ranked with that enum's `level()`. A stored role that is not a case of the enum throws `UnsupportedRoleHierarchyException`.

## Managing members

### Add a member

```php
$organization->addMember($user, OrganizationRole::Owner);

// With metadata
$organization->addMember($user, OrganizationRole::Member, metadata: ['source' => 'invitation']);

// With invited_by
$organization->addMember($user, OrganizationRole::Member, invitedBy: $currentUser);

// On behalf of an actor (checked when prevent_role_escalation is on, see Guards)
$organization->addMember($user, OrganizationRole::Member, actor: $currentUser);
```

With `prevent_role_escalation` on, the actor must already be a member of the entity. So add the first member of a new entity without an `actor:`:

```php
$organization->addMember($creator, OrganizationRole::Owner);
```

If a model listener vetoes the write (a `creating`, `saving` or `updating` listener returning `false`), `addMember()` returns the unsaved membership and `MemberAdded` is not dispatched.

With soft deletes on, adding a member who was removed restores their row with the new role, `joined_at`, inviter and metadata.

With `'allow_multiple_owners' => false` (the default is `true`), adding a member with an owner role, or changing a member's role to one, throws `CannotAddMultipleOwnersException` if the entity already has an owner. A member who already holds an owner role can move to another one. Actions on one entity run one after the other (see Concurrency), so two simultaneous additions cannot both pass.

### Remove a member

```php
$organization->removeMember($user);
$organization->removeMember($user, actor: $currentUser);
```

### Update a role

```php
$organization->updateMemberRole($user, OrganizationRole::Admin);
$organization->updateMemberRole($user, OrganizationRole::Admin, actor: $currentUser);
```

### Transfer ownership

```php
use Vimatech\Membership\Actions\TransferOwnership;

app(TransferOwnership::class)->execute($organization, $newOwner);
```

The new owner must already be a member. They get the first role of `membership.owner_roles`. Every other owner is demoted to the first role of `membership.admin_roles` that is not an owner role (`admin` by default). Transferring to a co-owner makes them the sole owner.

Before anything is written, `CannotTransferOwnershipException` is thrown if:

- the new owner is already the only owner,
- `membership.owner_roles` is empty,
- there is an owner to demote and `membership.admin_roles` has no role outside `membership.owner_roles`.

`MembershipNotFoundException` is thrown if the new owner is not a member.

The optional `actor:` argument only goes to `OwnershipTransferred`. The transfer does not check it against the role hierarchy, so authorize the call yourself first.

## Checking and querying

### Check membership

```php
// From entity side
$organization->hasMember($user);
$organization->isAdmin($user);
$organization->hasMemberWithRole($user, OrganizationRole::Owner);

// From member side
$user->isMemberOf($organization);
$user->hasRole($organization, OrganizationRole::Admin);
$user->hasAnyRole($organization, [OrganizationRole::Admin, OrganizationRole::Owner]);
$user->hasRoleAtLeast($organization, OrganizationRole::Member);
```

These lookups are cached until the request (or queue job) ends. Writing a `Membership` model (create, update, delete, restore, force delete) clears its entry, and a transaction rollback on any connection clears all of them. A bulk update or delete through the query builder fires no model event, so it clears nothing. Call `app(\Vimatech\Membership\Queries\FindMembership::class)->flush()` after one.

### Query members

```php
$organization->members();
$organization->membersWithRole(OrganizationRole::Admin);
$organization->admins();
$organization->owners();
```

### Query memberships from member side

```php
$user->memberships()->get();
$user->membershipFor($organization);
$user->ownedMemberships()->get();
$user->adminMemberships()->get();
$user->membershipables();
```

### Scopes

```php
use Vimatech\Membership\Models\Membership;

Membership::forMember($user)->get();
Membership::forMembershipable($organization)->get();
Membership::withRole(OrganizationRole::Admin)->get();
Membership::withAnyRole([OrganizationRole::Admin, OrganizationRole::Owner])->get();
Membership::owners()->get();
Membership::admins()->get();
Membership::joined()->get();
Membership::recent()->get();
```

## Policies and facade

### Policy helpers

```php
use Vimatech\Membership\Support\MembershipGate;

// In a Policy
public function update(User $user, Project $project): bool
{
    return MembershipGate::for($user)->isAdmin($project);
}

public function delete(User $user, Organization $organization): bool
{
    return MembershipGate::for($user)->isOwner($organization);
}

public function view(User $user, Project $project): bool
{
    return MembershipGate::for($user)->isMemberOf($project);
}

// Check a specific role
MembershipGate::for($user)->hasRole($project, 'editor');
```

### Facade (optional)

```php
use Vimatech\Membership\Facades\Membership;

Membership::add($user, $organization, 'admin');
Membership::remove($user, $organization);
Membership::has($user, $organization);
Membership::role($user, $organization); // returns 'admin'
```

## Events

The package dispatches these events:

| Event | When |
|-------|------|
| `MemberAdded` | After a member is added |
| `MemberRemoved` | After a member is removed |
| `MemberRoleUpdated` | After a member's role is changed |
| `OwnershipTransferred` | After ownership is transferred, once per demoted owner |

`MemberAdded`, `MemberRemoved` and `MemberRoleUpdated` carry the `Membership` and the optional `$actor`. `MemberRoleUpdated` also carries `$oldRole` and `$newRole`. `OwnershipTransferred` carries `$previousOwnerMembership`, `$newOwnerMembership` and `$actor`. If the entity had no owner, `$previousOwnerMembership` is the new owner's membership.

Events are dispatched after the transaction on the membership model's connection commits. That includes a transaction you opened on that connection around the call. If it rolls back, no event is dispatched.

A transaction of yours on another connection does not hold events back, and its rollback does not undo the membership write. Either way, a listener cannot cancel the change by throwing.

## Guards

Guards are protections you switch on in `config/membership.php`:

```php
'guards' => [
    'prevent_removing_last_owner' => true,   // on by default
    'prevent_removing_last_admin' => false,
    'prevent_self_demotion' => false,
    'prevent_role_escalation' => false,
],
```

**Without an `$actor`, the actor guards (`prevent_self_demotion` and `prevent_role_escalation`) do not run.** The call is treated as a system operation (a seeder, a console command, a job) and is allowed. Pass the current user whenever there is one:

```php
$organization->updateMemberRole(
    member: $user,
    role: OrganizationRole::Member,
    actor: $currentUser,
);
```

### Last owner and last admin

`prevent_removing_last_owner` and `prevent_removing_last_admin` refuse a removal or role change that would leave the entity without an owner or an admin. Moving to another role of the same set is allowed. They count inside the same transaction as the change.

### Self demotion

`prevent_self_demotion` refuses a role change that lowers the actor's own role.

### Role escalation

`prevent_role_escalation` throws `RoleEscalationException` when:

- the actor is not a member of the entity and adds, changes or removes anyone. The actor is checked before anything about the target is read, so an outsider learns nothing about who is a member.
- the actor adds a member, or changes a member's role, to a role above their own.
- the actor changes the role of, or removes, a member whose current role is above their own. An actor acting on their own membership is not compared with it.

A role change ranks the actor, the member's current role and the new role on one scale. That scale is the new role's enum if it is a `MembershipRole`, otherwise `membership.roles`. A removal has no new role, so it ranks from `membership.roles`.

With this guard on, the actor's role and the removed member's role both need a level there, enum or not. A role without one throws `UnsupportedRoleHierarchyException` naming the key.

## Concurrency

Every action opens a transaction and locks the entity's own row before it reads any membership. So two actions on the same entity run one after the other, and the guards always count what the previous action committed. This holds with or without a transaction of your own, at the default isolation levels (PostgreSQL READ COMMITTED, MySQL REPEATABLE READ).

The entity row exists even before the entity has a member. So two first members, or two owners with `allow_multiple_owners` set to `false`, cannot both pass.

If the entity and the membership model use different connections, the package opens a transaction on each. The entity row stays locked while the membership transaction runs. The two commits are not atomic, but the entity transaction writes nothing.

The cases below only matter if you call the package from your own transaction.

### Lock the entity first

In your own transaction, lock the entity row with `lockForUpdate()` before anything else that touches it. That means before you write its memberships, and before you insert or update a row whose foreign key references it.

A foreign key check takes a shared lock on the referenced row (`FOR KEY SHARE` on PostgreSQL). Two transactions that each insert such a row and then call `addMember()` on the same entity deadlock, because each holds the shared lock the other needs to upgrade.

### Deadlocks and retries

Outside a transaction of yours, an action that deadlocks is retried, up to three attempts.

Inside your transaction, a retry cannot help. The database rolls back your whole transaction and you get a `QueryException` (a `DeadlockException` for a deadlock). Retry it yourself.

On MySQL the locking reads also lock index gaps, so an action inside your transaction can deadlock with an action on a neighbouring entity. For example, two new entities each adding their first owner with `allow_multiple_owners` set to `false`, or two ownership transfers.

### Duplicate member

Say your transaction read an entity's memberships before calling `addMember()`, and another request added the same member in between. The unique index refuses the insert with a `UniqueConstraintViolationException`, not `AlreadyMemberException`.

### PostgreSQL REPEATABLE READ

Run membership changes at READ COMMITTED or SERIALIZABLE.

At REPEATABLE READ, a locking read cannot see a row inserted after your transaction's snapshot. So `allow_multiple_owners` set to `false` does not hold: two owners can be added at once. A change to a row your snapshot does see fails with a serialization error, which you retry.

### MariaDB 11.8 and later

If your transaction reads before calling the package, retry it on `DeadlockException`.

`innodb_snapshot_isolation` is on by default there. After a read, a call can fail with a `DeadlockException` instead of the package's own exception. Calls outside a transaction of yours are not affected. The race tests run on MySQL and PostgreSQL in CI, not on MariaDB.

### Entity that does not exist

An entity with no row (unsaved, or already deleted) has nothing to lock, so actions on it are not serialized. Save the entity before you add members.

## Configuration

```php
// config/membership.php

return [
    // Membership or a class that extends it; anything else is refused
    'models' => [
        'membership' => \Vimatech\Membership\Models\Membership::class,
    ],

    'tables' => [
        'memberships' => 'memberships',
    ],

    // Levels of string roles. A comparison involving a MembershipRole enum
    // ranks both sides with the enum's level() instead.
    'roles' => [
        'owner' => 100,
        'admin' => 50,
        'member' => 10,
    ],

    'owner_roles' => ['owner'],
    'admin_roles' => ['owner', 'admin'],

    // false refuses a second owner on addMember() and updateMemberRole()
    'allow_multiple_owners' => true,

    'guards' => [
        'prevent_removing_last_owner' => true,
        'prevent_removing_last_admin' => false,
        'prevent_self_demotion' => false,
        'prevent_role_escalation' => false,
    ],

    'soft_deletes' => false,

    // Set to false only after publishing the migration; see "If your migrations touch
    // the memberships table" above. Any non-boolean value is refused at boot.
    'run_migrations' => true,
];
```

## Soft deletes

By default, removing a member deletes the row for good. To keep history instead, enable soft deletes:

1. Set `'soft_deletes' => true` in `config/membership.php`.

2. If your app is already in production, create a migration:

```bash
php artisan make:migration add_soft_deletes_to_memberships_table
```

```php
Schema::table('memberships', function (Blueprint $table) {
    $table->softDeletes();
});
```

> If you enable `soft_deletes` **before** the first `php artisan migrate`, the column is added for you.

Once enabled:

```php
$organization->removeMember($user); // soft deletes (sets deleted_at)

$membership = Membership::withoutGlobalScopes()->forMember($user)->first();
$membership->restore();             // restores the membership
$membership->forceDelete();         // permanently deletes
$membership->trashed();             // true if soft deleted

$organization->addMember($user, 'member'); // restores the soft-deleted row
```

Restoring through `addMember()` updates the existing row, so Eloquent fires `updated`, not `created`. `MemberAdded` is dispatched as for any addition.
## Testing

```bash
composer test
composer analyse
composer format
```

## Changelog

See [CHANGELOG.md](https://github.com/vimatech-io/laravel-membership/blob/main/CHANGELOG.md).

## Contributing

Contributions are welcome. Run `composer test`, `composer analyse` and `composer format` before you open a pull request. See [CONTRIBUTING](https://github.com/vimatech-io/laravel-membership/blob/main/CONTRIBUTING.md).

## Security

Do not open a public issue for a vulnerability. Follow the [security policy](https://github.com/vimatech-io/laravel-membership/blob/main/SECURITY.md).

## License

MIT. See the [license file](https://github.com/vimatech-io/laravel-membership/blob/main/LICENSE).

## Credits

Built and maintained by [Vimatech](https://vimatech.io).
Created by [Adel Zemzemi](https://adelzemzemi.com/?utm_source=github&utm_medium=package&utm_campaign=laravel-membership), Senior Laravel Consultant for SaaS.
