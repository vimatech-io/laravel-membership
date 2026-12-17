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

Most apps need to know who belongs to an organization, which role they have, and how to stop someone removing the last owner. This package does that for any model, so teams, projects and workspaces share the same code.

It is backend only: no UI, no billing. It does not decide what a user can do. Permission packages such as Spatie do that, and they work next to this one.

## Features

| Feature | Supported |
|---|---|
| Polymorphic memberships | Yes |
| Enum roles and role hierarchy | Yes |
| Guards (last owner, role escalation) | Yes |
| Events | Yes |
| Scopes | Yes |
| Soft deletes | Yes |
| Policy helpers | Yes |
| Invitations | No. Use [laravel-invitations](https://github.com/vimatech-io/laravel-invitations) |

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

$organization->updateMemberRole($user, 'admin');
$organization->removeMember($user);
```

Use it in a policy:

```php
use Vimatech\Membership\Support\MembershipGate;

public function update(User $user, Project $project): bool
{
    return MembershipGate::for($user)->isAdmin($project);
}
```

- Without an `$actor`, the guards `prevent_self_demotion` and `prevent_role_escalation` do not run. Pass the current user whenever there is one.
- If your own migrations touch the `memberships` table, the package migration can fail on a fresh database. See [Migrations](https://github.com/vimatech-io/laravel-membership/blob/main/docs/migrations.md).
- Calling the package from your own transaction needs care. Lock the entity row first. See [Concurrency](https://github.com/vimatech-io/laravel-membership/blob/main/docs/concurrency.md).

## Documentation

- [Roles](https://github.com/vimatech-io/laravel-membership/blob/main/docs/roles.md): string roles, enum roles and how they are ranked.
- [Managing members](https://github.com/vimatech-io/laravel-membership/blob/main/docs/managing-members.md): add, remove, change a role and transfer ownership.
- [Checking and querying](https://github.com/vimatech-io/laravel-membership/blob/main/docs/querying.md): membership checks, member lists, scopes and the lookup cache.
- [Policies and facade](https://github.com/vimatech-io/laravel-membership/blob/main/docs/policies-and-facade.md): `MembershipGate` and the optional facade.
- [Events](https://github.com/vimatech-io/laravel-membership/blob/main/docs/events.md): the four events and when they fire.
- [Guards](https://github.com/vimatech-io/laravel-membership/blob/main/docs/guards.md): last owner, self demotion and role escalation.
- [Concurrency](https://github.com/vimatech-io/laravel-membership/blob/main/docs/concurrency.md): locking, deadlocks and isolation levels.
- [Migrations](https://github.com/vimatech-io/laravel-membership/blob/main/docs/migrations.md): the table, and what to do when your migrations touch it.
- [Soft deletes](https://github.com/vimatech-io/laravel-membership/blob/main/docs/soft-deletes.md): keep removed members and restore them.
- [Configuration](https://github.com/vimatech-io/laravel-membership/blob/main/docs/configuration.md): every option in `config/membership.php`.

## Testing

```bash
composer test
composer analyse
composer format
```

## Changelog

See [CHANGELOG](https://github.com/vimatech-io/laravel-membership/blob/main/CHANGELOG.md). Upgrade notes for each version are in the same file.

## Contributing

Contributions are welcome. Run `composer test`, `composer analyse` and `composer format` before you open a pull request. See [CONTRIBUTING](https://github.com/vimatech-io/laravel-membership/blob/main/CONTRIBUTING.md).

## Security

Do not open a public issue for a vulnerability. Follow the [security policy](https://github.com/vimatech-io/laravel-membership/blob/main/SECURITY.md).

## License

MIT. See the [license file](https://github.com/vimatech-io/laravel-membership/blob/main/LICENSE).

## Credits

Built and maintained by [Vimatech](https://vimatech.io).
Created by [Adel Zemzemi](https://adelzemzemi.com/?utm_source=github&utm_medium=package&utm_campaign=laravel-membership), senior software and AI engineer, Laravel specialist.
