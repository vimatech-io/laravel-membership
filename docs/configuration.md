# Configuration

Every option in `config/membership.php`.

Publish the file with `php artisan vendor:publish --tag=membership-config`.

```php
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

    // Set to false only after publishing the migration.
    // Any non-boolean value is refused at boot.
    'run_migrations' => true,
];
```

See [Migrations](https://github.com/vimatech-io/laravel-membership/blob/main/docs/migrations.md) for `run_migrations`, [Guards](https://github.com/vimatech-io/laravel-membership/blob/main/docs/guards.md) for `guards`, [Roles](https://github.com/vimatech-io/laravel-membership/blob/main/docs/roles.md) for `roles`, and [Soft deletes](https://github.com/vimatech-io/laravel-membership/blob/main/docs/soft-deletes.md) for `soft_deletes`.
