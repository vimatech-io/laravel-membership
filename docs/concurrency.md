# Concurrency

How the package serializes actions on one entity, and what to do when you call it from your own transaction.

Every action opens a transaction and locks the entity's own row before it reads any membership. So two actions on the same entity run one after the other, and the guards always count what the previous action committed. This holds with or without a transaction of your own, at the default isolation levels (PostgreSQL READ COMMITTED, MySQL REPEATABLE READ).

The entity row exists even before the entity has a member. So two first members, or two owners with `allow_multiple_owners` set to `false`, cannot both pass.

If the entity and the membership model use different connections, the package opens a transaction on each. The entity row stays locked while the membership transaction runs. The two commits are not atomic, but the entity transaction writes nothing.

The cases below only matter if you call the package from your own transaction.

## Lock the entity first

In your own transaction, lock the entity row with `lockForUpdate()` before anything else that touches it. That means before you write its memberships, and before you insert or update a row whose foreign key references it.

A foreign key check takes a shared lock on the referenced row (`FOR KEY SHARE` on PostgreSQL). Two transactions that each insert such a row and then call `addMember()` on the same entity deadlock, because each holds the shared lock the other needs to upgrade.

## Deadlocks and retries

Outside a transaction of yours, an action that deadlocks is retried, up to three attempts.

Inside your transaction, a retry cannot help. The database rolls back your whole transaction and you get a `QueryException` (a `DeadlockException` for a deadlock). Retry it yourself.

On MySQL the locking reads also lock index gaps, so an action inside your transaction can deadlock with an action on a neighbouring entity. For example, two new entities each adding their first owner with `allow_multiple_owners` set to `false`, or two ownership transfers.

## Duplicate member

Say your transaction read an entity's memberships before calling `addMember()`, and another request added the same member in between. The unique index refuses the insert with a `UniqueConstraintViolationException`, not `AlreadyMemberException`.

## PostgreSQL REPEATABLE READ

Run membership changes at READ COMMITTED or SERIALIZABLE.

At REPEATABLE READ, a locking read cannot see a row inserted after your transaction's snapshot. So `allow_multiple_owners` set to `false` does not hold: two owners can be added at once. A change to a row your snapshot does see fails with a serialization error, which you retry.

## MariaDB 11.8 and later

If your transaction reads before calling the package, retry it on `DeadlockException`.

`innodb_snapshot_isolation` is on by default there. After a read, a call can fail with a `DeadlockException` instead of the package's own exception. Calls outside a transaction of yours are not affected. The concurrency tests run on MySQL and PostgreSQL, not on MariaDB.

## Entity that does not exist

An entity with no row (unsaved, or already deleted) has nothing to lock, so actions on it are not serialized. Save the entity before you add members.
