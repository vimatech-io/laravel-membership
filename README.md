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

Laravel Membership lets you attach members and roles to any Eloquent model: organizations, teams, projects, workspaces, communities, or anything else.

It answers **who belongs to what** and **with which role**, nothing more.

## Why Laravel Membership?

Most Laravel apps eventually need to answer:

- Who belongs to this organization?
- What role does this user have in this project?
- Can we prevent removing the last owner?
- Can the same membership logic work for teams, projects and workspaces?

Laravel Membership provides a small backend-only layer for that.

## Feature Matrix

| Feature | Supported |
|---|---|
| Polymorphic memberships | ✅ |
| Enum roles | ✅ |
| Role hierarchy | ✅ |
| Guards (last owner, etc.) | ✅ |
| Events | ✅ |
| Scopes | ✅ |
| Soft deletes | ✅ |
| Policy helpers | ✅ |
| Invitations | ➕ (use [Laravel Invitation](https://github.com/vimatech-io/laravel-invitations)) |
| Permissions | ❌ (use Spatie) |
| Billing | ❌ |
| UI | ❌ |

## Laravel Membership vs Permissions

Laravel Membership manages:
- **who** belongs to **what**
- **which role** they have

Permission packages (like Spatie) manage:
- **what** users **can do**

They are complementary, not competing.

## Use Cases

- SaaS organizations
- Teams
- Projects
- Workspaces
- Communities
- Collaborative apps
- Multi-tenant applications
- Agency client portals
- Internal company tools

## Requirements

- PHP 8.3+
- Laravel 12 or 13

## Installation

```bash
composer require vimatech/laravel-membership
```

The package loads its own migration automatically, so a fresh application only needs:

```bash
php artisan migrate
```

### Publish config

```bash
php artisan vendor:publish --tag=membership-config
```

### Ordering the migration against your own

The package migration has no timestamp prefix, so Laravel runs it after every timestamped migration your application ships. On a fresh database this fails if one of your own migrations alters `memberships`, or declares a foreign key to it: the table does not exist yet at that point.

If that is your case, publish the migration under a name that sorts before your own, and stop the package from loading its copy:

```bash
php artisan vendor:publish --tag=membership-migrations
```

```php
// config/membership.php
'run_migrations' => false,
```

Do both. Publishing without disabling `run_migrations` runs the migration twice and fails with `table "memberships" already exists`. Disabling it without publishing leaves nothing that creates the table.

On a database that already recorded `create_memberships_table`, do not run the published migration: rename the recorded row instead.

```sql
UPDATE migrations SET migration = '0001_01_01_000003_create_memberships_table' WHERE migration = 'create_memberships_table';
```

## Usage

### Make a model have members

```php
use Vimatech\Membership\Concerns\HasMembers;

class Organization extends Model
{
    use HasMembers;
}
```

### Make a model act as a member

```php
use Vimatech\Membership\Concerns\HasMemberships;

class User extends Authenticatable
{
    use HasMemberships;
}
```

### Create a roles enum (optional)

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

You can also use plain strings: enums are optional. A plain string role is ranked with the levels in `membership.roles`. When a comparison involves a `MembershipRole` enum, both sides are ranked with that enum's `level()`, and a stored role that is not a case of the enum is refused with `UnsupportedRoleHierarchyException`.

### Add a member

```php
$organization->addMember($user, OrganizationRole::Owner);

// With metadata
$organization->addMember($user, OrganizationRole::Member, metadata: ['source' => 'invitation']);

// With invited_by
$organization->addMember($user, OrganizationRole::Member, invitedBy: $currentUser);

// On behalf of an actor, checked when prevent_role_escalation is enabled (see Guards)
$organization->addMember($user, OrganizationRole::Member, actor: $currentUser);
```

With `prevent_role_escalation` enabled, the actor must already be a member of the entity, so the first member of a new entity is added without an `actor:`, for example when its creator becomes its owner:

```php
$organization->addMember($creator, OrganizationRole::Owner);
```

If a model listener vetoes the write (a `creating`, `saving` or `updating` listener returning `false`), `addMember()` returns the unsaved membership and `MemberAdded` is not dispatched.

With soft deletes enabled, adding a member whose membership was removed restores that row with the new role, `joined_at`, inviter and metadata.

With `'allow_multiple_owners' => false`, adding a member with an owner role, or changing a member's role to one, throws `CannotAddMultipleOwnersException` when the entity already has an owner. A member who already holds an owner role may move to another one. The default is `true`. Concurrent additions are checked one after the other (see Concurrency below), so two owners added at the same time cannot both pass.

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

The new owner must already be a member. They get the first role of `membership.owner_roles`, and every other owner is demoted to the first role of `membership.admin_roles` that is not an owner role (`admin` with the default configuration). Transferring to a co-owner makes them the sole owner.

`CannotTransferOwnershipException` is thrown, before anything is written, when the new owner is already the only owner, when `membership.owner_roles` is empty, or when there is an owner to demote and `membership.admin_roles` has no role outside `membership.owner_roles`. `MembershipNotFoundException` is thrown when the new owner is not a member.

An optional `actor:` argument is passed to `OwnershipTransferred` only: the transfer does not check it against the role hierarchy, so authorize the call before making it.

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

These lookups are cached for the rest of the request (or queue job) and cleared when it ends. Writing a `Membership` model (create, update, delete, restore, force delete) clears its entry, and a transaction rollback on any connection clears them all. A bulk update or delete through the query builder fires no model event and does not: call `app(\Vimatech\Membership\Queries\FindMembership::class)->flush()` after one.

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

## Complete Example

```php
use Vimatech\Membership\Concerns\HasMembers;
use Vimatech\Membership\Concerns\HasMemberships;
use Vimatech\Membership\Contracts\MembershipRole;

// 1. Define your models
class Organization extends Model
{
    use HasMembers;
}

class User extends Authenticatable
{
    use HasMemberships;
}

// 2. Define your roles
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
        return $this->name;
    }
}

// 3. Use it
$organization = Organization::create(['name' => 'Vimatech']);
$user = User::create(['name' => 'Adel']);

$organization->addMember($user, OrganizationRole::Owner);

$user->isMemberOf($organization);                              // true
$user->hasRole($organization, OrganizationRole::Owner);        // true
$user->hasRoleAtLeast($organization, OrganizationRole::Admin); // true

$organization->isAdmin($user);  // true (owner is admin)
$organization->owners();        // Collection with $user
```

## Events

The following events are dispatched:

| Event | When |
|-------|------|
| `MemberAdded` | After a member is added |
| `MemberRemoved` | After a member is removed |
| `MemberRoleUpdated` | After a member's role is changed |
| `OwnershipTransferred` | After ownership is transferred, once per demoted owner |

`MemberAdded`, `MemberRemoved` and `MemberRoleUpdated` carry the `Membership` and the optional `$actor`; `MemberRoleUpdated` also carries `$oldRole` and `$newRole`. `OwnershipTransferred` carries `$previousOwnerMembership`, `$newOwnerMembership` and `$actor`. When the entity had no owner, `$previousOwnerMembership` is the new owner's membership.

Events are dispatched once the transaction on the membership model's connection commits, including a transaction your code opened on that connection around the call. If that transaction rolls back, they are not dispatched. A transaction of yours on another connection does not hold them back, and its rollback does not undo the membership write. A listener therefore cannot cancel the change by throwing.

## Guards

Guards are configurable protections in `config/membership.php`:

```php
'guards' => [
    'prevent_removing_last_owner' => true,   // Enabled by default
    'prevent_removing_last_admin' => false,
    'prevent_self_demotion' => false,
    'prevent_role_escalation' => false,
],
```

`prevent_self_demotion` refuses a role change that lowers the actor's own role.

`prevent_role_escalation` refuses, with `RoleEscalationException`:

- any addition, role change or removal on behalf of an actor who is not a member of the entity. The actor is checked before anything about the target is read, so an outsider learns nothing about who is a member;
- adding a member, or changing a member's role, to a role above the actor's;
- changing the role of, or removing, a member whose current role is above the actor's. An actor acting on their own membership is not compared with it.

A role change ranks the actor, the member's current role and the new role on the same scale: the new role's enum when it is a `MembershipRole`, `membership.roles` otherwise. A removal has no new role, so it ranks from `membership.roles`: with this guard on, the actor's role and the removed member's role both need a level there, enum or not. A role without one is refused with `UnsupportedRoleHierarchyException` naming the key.

Both guards check the `$actor` you pass. **Without an `$actor`, neither guard runs**: the call is treated as a system operation (a seeder, a console command, a job) and is allowed. Pass the user making the request whenever there is one:

```php
$organization->updateMemberRole(
    member: $user,
    role: OrganizationRole::Member,
    actor: $currentUser,
);
```

`prevent_removing_last_owner` and `prevent_removing_last_admin` refuse a removal or role change that leaves the entity without an owner or an admin. Moving to another role of the same set is allowed. They count inside the same transaction as the change.

## Concurrency

Every action opens a transaction and locks the entity's own row (the `organizations` row of an organization, for example) for update before it reads any membership. Actions on the same entity therefore run one after the other. The entity row exists even when the entity has no membership yet, so two first members, or two owners with `allow_multiple_owners` set to `false`, cannot both pass.

The memberships the guards count, and the membership an action changes, are read with a locking read. A plain read inside a transaction your code opened earlier can answer from a snapshot older than the lock (MySQL under its default REPEATABLE READ), and would miss what the previous action committed. Under PostgreSQL READ COMMITTED and MySQL REPEATABLE READ, the default levels, the guards count what the previous action committed, whether or not the call runs inside a transaction of yours.

When the entity and the membership model use different connections, the package opens a transaction on each: the entity row stays locked while the membership transaction runs. The two commits are not atomic, but the entity transaction writes nothing.

What this means for your own code:

- In a transaction of your own, lock the entity row (`lockForUpdate()`) before anything else that touches it: before you write its memberships, and before you insert or update a row whose foreign key references it. A foreign key check takes a shared lock on the referenced row (`FOR KEY SHARE` on PostgreSQL), so two transactions that each insert such a row and then call `addMember()` on the same entity deadlock: each holds the shared lock the other needs to upgrade.
- Outside a transaction of yours, an action that deadlocks is retried, up to three attempts. Inside one, a retry could not help: the database rolls back your whole transaction, and you receive the `QueryException` (a `DeadlockException` when it is a deadlock) to retry it yourself. On MySQL, the locking reads also lock index gaps, so an action inside your transaction can deadlock with an action on a neighbouring entity: two new entities each adding their first owner with `allow_multiple_owners` set to `false`, or two transfers of ownership, for example.
- If your transaction read an entity's memberships before calling `addMember()` for the same member, and another request added that member in between, the unique index refuses the insert with a `UniqueConstraintViolationException` instead of `AlreadyMemberException`.
- Under PostgreSQL REPEATABLE READ, a locking read cannot see a row inserted after your transaction's snapshot. A transaction of yours at that level does not keep `allow_multiple_owners` set to `false`: two owners can be added at once. A change to a row your snapshot does see fails with a serialization error you retry. Run membership changes at READ COMMITTED or SERIALIZABLE.
- An entity with no row (unsaved, or already deleted) has nothing to lock, so actions on it are not serialised.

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

    // Set to false only after publishing the migration; see "Ordering the migration
    // against your own" above. Any non-boolean value is refused at boot.
    'run_migrations' => true,
];
```

## Soft Deletes

By default, removing a member permanently deletes the row. To keep membership history instead, enable soft deletes:

1. Set `'soft_deletes' => true` in `config/membership.php`

2. If your app is already in production, create a migration:

```bash
php artisan make:migration add_soft_deletes_to_memberships_table
```

```php
Schema::table('memberships', function (Blueprint $table) {
    $table->softDeletes();
});
```

> If you enable `soft_deletes` **before** running your initial migration, the column is added automatically.

Once enabled:

```php
$organization->removeMember($user); // soft deletes (sets deleted_at)

$membership = Membership::withoutGlobalScopes()->forMember($user)->first();
$membership->restore();             // restores the membership
$membership->forceDelete();         // permanently deletes
$membership->trashed();             // true if soft deleted

$organization->addMember($user, 'member'); // restores the soft-deleted row
```

Restoring on `addMember()` updates the existing row: Eloquent fires `updated`, not `created`. `MemberAdded` is dispatched as for any addition.

## Philosophy

Laravel Membership is intentionally minimal.

The package focuses on:
- Memberships
- Roles
- Role hierarchy
- Membership guards

Design principles:
- Backend-only, UI agnostic
- No auth assumptions
- No User model assumptions
- No permissions system
- No billing assumptions
- Enum-friendly roles
- Polymorphic by default
- Laravel-native API
- Clean and testable actions

It does not aim to become a permissions framework, a billing system, a UI framework, or a complete SaaS platform.

## Testing

```bash
composer test
```

## Contributing

Contributions are welcome.

Please ensure:
- Tests pass (`composer test`)
- PHPStan passes (`composer analyse`)
- Code style is formatted with Pint (`composer format`)

Please see [CONTRIBUTING](CONTRIBUTING.md) for details.

## Security Vulnerabilities

Please review our [Security Policy](SECURITY.md) for reporting vulnerabilities.

## License

The MIT License (MIT). Please see [License File](LICENSE) for more information.

## Credits

Built and maintained by [Vimatech](https://vimatech.io).
Created by [Adel Zemzemi](https://adelzemzemi.com/?utm_source=github&utm_medium=package&utm_campaign=laravel-membership), Senior Laravel Consultant for SaaS.
