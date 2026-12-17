# Roles

How to use plain string roles or an enum, and how roles are ranked.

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

`membership.owner_roles` and `membership.admin_roles` say which roles count as owner and admin. See [Configuration](https://github.com/vimatech-io/laravel-membership/blob/main/docs/configuration.md).
