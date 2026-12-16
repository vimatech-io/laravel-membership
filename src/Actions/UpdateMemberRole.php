<?php

declare(strict_types=1);

namespace Vimatech\Membership\Actions;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Vimatech\Membership\Events\MemberRoleUpdated;
use Vimatech\Membership\Exceptions\MembershipNotFoundException;
use Vimatech\Membership\Models\Membership;
use Vimatech\Membership\Support\MembershipLock;
use Vimatech\Membership\Support\RoleComparator;

final class UpdateMemberRole
{
    public function __construct(
        private readonly RoleComparator $roleComparator,
        private readonly EnsureNotLastOwner $ensureNotLastOwner,
        private readonly EnsureNotLastAdmin $ensureNotLastAdmin,
        private readonly EnsureRoleCanBeChanged $ensureRoleCanBeChanged,
        private readonly EnsureSingleOwner $ensureSingleOwner,
        private readonly EnsureActorRankAllows $ensureActorRankAllows,
    ) {}

    public function execute(
        Model $membershipable,
        Model $member,
        string|BackedEnum $role,
        ?Model $actor = null,
    ): Membership {
        $model = Membership::configuredClass();

        return MembershipLock::forEntity($membershipable, function () use ($model, $membershipable, $member, $role, $actor): Membership {
            $this->ensureActorRankAllows->ensureActorIsMember($membershipable, $actor);

            $membership = $model::query()
                ->forMember($member)
                ->forMembershipable($membershipable)
                ->lockForUpdate()
                ->first() ?? throw new MembershipNotFoundException;

            $newRole = $this->roleComparator->normalize($role);
            $oldRole = $membership->role;

            $this->ensureRoleCanBeChanged->execute($membership, $role, $actor);

            if ($oldRole === $newRole) {
                return $membership;
            }

            $this->ensureNotLastOwner->execute($membership, $newRole);
            $this->ensureNotLastAdmin->execute($membership, $newRole);

            $this->ensureSingleOwner->execute($membershipable, $newRole, $membership);

            $membership->update(['role' => $newRole]);

            MemberRoleUpdated::dispatch($membership, $oldRole, $newRole, $actor);

            return $membership;
        });
    }
}
