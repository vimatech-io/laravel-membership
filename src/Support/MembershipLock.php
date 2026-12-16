<?php

declare(strict_types=1);

namespace Vimatech\Membership\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Vimatech\Membership\Models\Membership;

final class MembershipLock
{
    // Every action takes this lock before any other row, so concurrent actions lock in one order and cannot deadlock.
    public static function ownersAndAdmins(Model $membershipable): void
    {
        $model = config('membership.models.membership', Membership::class);
        $roles = array_values(array_unique([
            ...config('membership.owner_roles', ['owner']),
            ...config('membership.admin_roles', ['owner', 'admin']),
        ]));

        self::keys($model::query()->forMembershipable($membershipable)->whereIn('role', $roles));
    }

    /**
     * PostgreSQL refuses FOR UPDATE on an aggregate, so the rows are locked and counted in PHP rather than with count().
     *
     * @param  Builder<Membership>  $query
     * @return Collection<int, mixed>
     */
    public static function keys(Builder $query): Collection
    {
        $key = $query->getModel()->getKeyName();

        return $query->orderBy($key)->lockForUpdate()->pluck($key);
    }
}
