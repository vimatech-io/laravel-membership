<?php

declare(strict_types=1);

namespace Vimatech\Membership\Actions;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Vimatech\Membership\Exceptions\SelfDemotionException;
use Vimatech\Membership\Models\Membership;
use Vimatech\Membership\Support\RoleComparator;

final class EnsureRoleCanBeChanged
{
    public function __construct(
        private readonly RoleComparator $roleComparator,
        private readonly EnsureActorRankAllows $ensureActorRankAllows,
    ) {}

    public function execute(Membership $membership, string|BackedEnum $newRole, ?Model $actor = null): void
    {
        if (! $actor) {
            return;
        }

        $this->checkSelfDemotion($membership, $newRole, $actor);
        $this->ensureActorRankAllows->roleChange($membership, $newRole, $actor);
    }

    private function checkSelfDemotion(Membership $membership, string|BackedEnum $newRole, Model $actor): void
    {
        if (! config('membership.guards.prevent_self_demotion', false)) {
            return;
        }

        if (! $membership->isHeldBy($actor)) {
            return;
        }

        if (! $this->roleComparator->isAtLeast($newRole, $membership->role)) {
            throw new SelfDemotionException;
        }
    }
}
