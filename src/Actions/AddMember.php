<?php

declare(strict_types=1);

namespace Vimatech\Membership\Actions;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Vimatech\Membership\Events\MemberAdded;
use Vimatech\Membership\Exceptions\AlreadyMemberException;
use Vimatech\Membership\Models\Membership;
use Vimatech\Membership\Support\MembershipLock;
use Vimatech\Membership\Support\RoleComparator;

final class AddMember
{
    public function __construct(
        private readonly RoleComparator $roleComparator,
        private readonly EnsureActorRankAllows $ensureActorRankAllows,
        private readonly EnsureSingleOwner $ensureSingleOwner,
    ) {}

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function execute(
        Model $membershipable,
        Model $member,
        string|BackedEnum $role,
        ?Model $invitedBy = null,
        array $metadata = [],
        ?Model $actor = null,
    ): Membership {
        $model = Membership::configuredClass();

        return MembershipLock::forEntity($membershipable, function () use ($model, $membershipable, $member, $role, $invitedBy, $metadata, $actor): Membership {
            $this->ensureActorRankAllows->addition($membershipable, $role, $actor);

            $existing = $model::query()
                ->withoutGlobalScope(SoftDeletingScope::class)
                ->forMember($member)
                ->forMembershipable($membershipable)
                ->first();
            $existing = $existing ? MembershipLock::current($existing) : null;

            if ($existing && ! $existing->trashed()) {
                throw new AlreadyMemberException;
            }

            $attributes = [
                'role' => $this->roleComparator->normalize($role),
                'joined_at' => now(),
                'invited_by_type' => $invitedBy?->getMorphClass(),
                'invited_by_id' => $invitedBy?->getKey(),
                'metadata' => $metadata ?: null,
            ];

            $this->ensureSingleOwner->execute($membershipable, $attributes['role']);

            $membership = $existing?->fill($attributes) ?? new $model([
                'member_type' => $member->getMorphClass(),
                'member_id' => $member->getKey(),
                'membershipable_type' => $membershipable->getMorphClass(),
                'membershipable_id' => $membershipable->getKey(),
                ...$attributes,
            ]);

            $added = $existing ? $membership->restore() : $membership->save();

            if ($added) {
                MemberAdded::dispatch($membership, $actor);
            }

            return $membership;
        });
    }
}
