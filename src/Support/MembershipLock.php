<?php

declare(strict_types=1);

namespace Vimatech\Membership\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Vimatech\Membership\Models\Membership;

final class MembershipLock
{
    /** Laravel retries a deadlock only when this transaction is the outermost one; inside a caller's transaction it is rethrown. */
    private const ATTEMPTS = 3;

    /**
     * Runs the callback in a transaction on the membership connection, holding a lock on the entity's own row.
     * That row exists even when the entity has no membership to lock, so every action on one entity runs after the previous one commits.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public static function forEntity(Model $membershipable, Closure $callback): mixed
    {
        $model = Membership::configuredClass();
        $memberships = (new $model)->getConnection();
        $entities = $membershipable->getConnection();

        return $entities->transaction(function () use ($membershipable, $memberships, $entities, $callback) {
            $membershipable->newQueryWithoutScopes()
                ->whereKey($membershipable->getKey())
                ->lockForUpdate()
                ->value($membershipable->getKeyName());

            return $memberships->getName() === $entities->getName()
                ? $callback()
                : $memberships->transaction($callback);
        }, self::ATTEMPTS);
    }

    /**
     * A plain read under the entity lock can answer from a snapshot the caller's transaction took before the lock
     * (MySQL REPEATABLE READ), so the guards count locked rows. PostgreSQL refuses FOR UPDATE with an aggregate.
     *
     * @param  Builder<Membership>  $query
     * @return Collection<int, mixed>
     */
    public static function currentKeys(Builder $query): Collection
    {
        $key = $query->getModel()->getKeyName();

        return $query->orderBy($key)->lockForUpdate()->pluck($key);
    }

    /** Re-reads a row found by a plain read. Locking the lookup itself would lock the index gap of a member who has no row, and two additions inserting into that gap deadlock. */
    public static function current(Membership $membership): ?Membership
    {
        return $membership->newQueryWithoutScopes()
            ->whereKey($membership->getKey())
            ->lockForUpdate()
            ->first();
    }
}
