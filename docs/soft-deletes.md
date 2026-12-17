# Soft deletes

How to keep removed members as soft-deleted rows, and how to restore them.

By default, removing a member deletes the row for good. To keep history instead:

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

If you enable `soft_deletes` **before** the first `php artisan migrate`, the column is added for you.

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
