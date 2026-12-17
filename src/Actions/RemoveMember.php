<?php

declare(strict_types=1);

namespace Vimatech\Membership\Actions;

use Illuminate\Database\Eloquent\Model;
use Vimatech\Membership\Events\MemberRemoved;
use Vimatech\Membership\Exceptions\MembershipNotFoundException;
use Vimatech\Membership\Models\Membership;
use Vimatech\Membership\Support\MembershipLock;

final class RemoveMember
{
    public function __construct(
        private readonly EnsureNotLastOwner $ensureNotLastOwner,
        private readonly EnsureNotLastAdmin $ensureNotLastAdmin,
        private readonly EnsureActorRankAllows $ensureActorRankAllows,
    ) {}

    public function execute(
        Model $membershipable,
        Model $member,
        ?Model $actor = null,
    ): bool {
        $model = Membership::configuredClass();

        return MembershipLock::forEntity($membershipable, function () use ($model, $membershipable, $member, $actor): bool {
            $this->ensureActorRankAllows->ensureActorIsMember($membershipable, $actor);

            $membership = $model::query()
                ->forMember($member)
                ->forMembershipable($membershipable)
                ->lockForUpdate()
                ->first() ?? throw new MembershipNotFoundException;

            $this->ensureActorRankAllows->removal($membership, $actor);
            $this->ensureNotLastOwner->execute($membership);
            $this->ensureNotLastAdmin->execute($membership);

            $deleted = (bool) $membership->delete();

            MemberRemoved::dispatch($membership, $actor);

            return $deleted;
        });
    }
}
