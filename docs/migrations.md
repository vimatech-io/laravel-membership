# Migrations

How the package creates its table, and what to do when your own migrations touch the `memberships` table.

The package loads its own migration. Run `php artisan migrate` and the `memberships` table is created.

## If your migrations touch the memberships table

The package migration has no timestamp prefix, so Laravel runs it after all your timestamped migrations. On a fresh database this fails if one of your migrations alters `memberships` or points a foreign key at it.

In that case, publish the migration under a name that sorts before yours, and stop the package from loading its own copy:

```bash
php artisan vendor:publish --tag=membership-migrations
```

```php
// config/membership.php
'run_migrations' => false,
```

Do both. If you publish without disabling `run_migrations`, the migration runs twice and fails with `table "memberships" already exists`. If you disable it without publishing, nothing creates the table. Any non-boolean value is refused at boot.

If your database already recorded `create_memberships_table`, do not run the published migration. Rename the recorded row instead:

```sql
UPDATE migrations SET migration = '0001_01_01_000003_create_memberships_table' WHERE migration = 'create_memberships_table';
```
