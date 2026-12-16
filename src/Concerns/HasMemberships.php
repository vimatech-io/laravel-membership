<?php

declare(strict_types=1);

namespace Vimatech\Membership\Concerns;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use Vimatech\Membership\Models\Membership;
use Vimatech\Membership\Queries\FindMembership;
use Vimatech\Membership\Support\RoleComparator;

/**
 * @mixin Model
 */
trait HasMemberships
{
    /**
     * @return MorphMany<Membership, $this>
     */
    public function memberships(): MorphMany
    {
        return $this->morphMany(Membership::configuredClass(), 'member');
    }

    public function isMemberOf(Model $membershipable): bool
    {
        return app(FindMembership::class)->execute($this, $membershipable) !== null;
    }

    public function membershipFor(Model $membershipable): ?Membership
    {
        return app(FindMembership::class)->execute($this, $membershipable);
    }

    public function hasRole(Model $membershipable, string|BackedEnum $role): bool
    {
        $membership = app(FindMembership::class)->execute($this, $membershipable);

        if (! $membership) {
            return false;
        }

        $normalized = app(RoleComparator::class)->normalize($role);

        return $membership->role === $normalized;
    }

    /**
     * @param  array<int, string|BackedEnum>  $roles
     */
    public function hasAnyRole(Model $membershipable, array $roles): bool
    {
        $membership = app(FindMembership::class)->execute($this, $membershipable);

        if (! $membership) {
            return false;
        }

        $normalized = array_map(
            app(RoleComparator::class)->normalize(...),
            $roles
        );

        return in_array($membership->role, $normalized);
    }

    public function hasRoleAtLeast(Model $membershipable, string|BackedEnum $role): bool
    {
        $membership = app(FindMembership::class)->execute($this, $membershipable);

        if (! $membership) {
            return false;
        }

        return app(RoleComparator::class)->isAtLeast($membership->role, $role);
    }

    /**
     * @return Collection<int, Model>
     */
    public function membershipables(?string $type = null): Collection
    {
        $query = $this->memberships()->with('membershipable');

        if ($type) {
            $query->where('membershipable_type', $type);
        }

        return $query->get()->pluck('membershipable');
    }

    /**
     * @return MorphMany<Membership, $this>
     */
    public function ownedMemberships(): MorphMany
    {
        return $this->memberships()->owners();
    }

    /**
     * @return MorphMany<Membership, $this>
     */
    public function adminMemberships(): MorphMany
    {
        return $this->memberships()->admins();
    }
}
