<?php

declare(strict_types=1);

namespace Vimatech\Membership\Queries;

use Illuminate\Database\Eloquent\Model;
use Vimatech\Membership\Models\Membership;

final class FindMembership
{
    /** @var array<string, Membership|null> */
    private array $cache = [];

    public function execute(Model $member, Model $membershipable): ?Membership
    {
        $key = $this->cacheKey($member, $membershipable);

        if (array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        $model = config('membership.models.membership', Membership::class);

        return $this->cache[$key] = $model::query()
            ->forMember($member)
            ->forMembershipable($membershipable)
            ->first();
    }

    /**
     * @deprecated 1.2.0 The model clears its own entry when written. Will be removed in 2.0.0.
     */
    public function forget(Model $member, Model $membershipable): void
    {
        unset($this->cache[$this->cacheKey($member, $membershipable)]);
    }

    public function forgetMembership(Membership $membership): void
    {
        foreach ([$membership->getRawOriginal(), $membership->getAttributes()] as $row) {
            unset($this->cache[$this->key(
                $row['member_type'] ?? '',
                $row['member_id'] ?? '',
                $row['membershipable_type'] ?? '',
                $row['membershipable_id'] ?? '',
            )]);
        }
    }

    public function flush(): void
    {
        $this->cache = [];
    }

    private function cacheKey(Model $member, Model $membershipable): string
    {
        return $this->key($member->getMorphClass(), $member->getKey(), $membershipable->getMorphClass(), $membershipable->getKey());
    }

    private function key(string $memberType, int|string $memberId, string $membershipableType, int|string $membershipableId): string
    {
        return $memberType.':'.$memberId.'|'.$membershipableType.':'.$membershipableId;
    }
}
