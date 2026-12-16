<?php

declare(strict_types=1);

namespace Vimatech\Membership\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Vimatech\Membership\Models\Membership;

final class MembershipLock
{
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
        $model = config('membership.models.membership', Membership::class);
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
        });
    }
}
