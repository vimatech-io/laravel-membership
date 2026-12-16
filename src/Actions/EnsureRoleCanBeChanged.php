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
        private readonly EnsureActorOutranks $ensureActorOutranks,
    ) {}

    public function execute(Membership $membership, string|BackedEnum $newRole, ?Model $actor = null): void
    {
        if (! $actor) {
            return;
        }

        $this->checkSelfDemotion($membership, $newRole, $actor);
        $this->ensureActorOutranks->canChangeRole($membership, $newRole, $actor);
    }

    private function checkSelfDemotion(Membership $membership, string|BackedEnum $newRole, Model $actor): void
    {
        if (! config('membership.guards.prevent_self_demotion', false)) {
            return;
        }

        $isSelf = $membership->member_type === $actor->getMorphClass()
            && $membership->member_id == $actor->getKey();

        if (! $isSelf) {
            return;
        }

        if (! $this->roleComparator->isAtLeast($newRole, $membership->role)) {
            throw new SelfDemotionException;
        }
    }
}
