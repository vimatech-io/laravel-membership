<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Vimatech\Membership\Actions\TransferOwnership;
use Vimatech\Membership\Events\MemberAdded;
use Vimatech\Membership\Events\MemberRemoved;
use Vimatech\Membership\Events\MemberRoleUpdated;
use Vimatech\Membership\Events\OwnershipTransferred;
use Vimatech\Membership\Tests\Fixtures\Organization;
use Vimatech\Membership\Tests\Fixtures\User;

beforeEach(function () {
    $this->organization = Organization::create(['name' => 'Acme']);
    $this->owner = User::create(['name' => 'Owner']);
    $this->member = User::create(['name' => 'Member']);
    $this->organization->addMember($this->owner, 'owner');
    $this->organization->addMember($this->member, 'member');

    $this->dispatched = [];
    Event::listen(
        [MemberAdded::class, MemberRemoved::class, MemberRoleUpdated::class, OwnershipTransferred::class],
        fn (object $event) => $this->dispatched[] = $event::class,
    );
});

dataset('membership changes', [
    'add' => [MemberAdded::class, fn (Organization $o, User $owner, User $member) => $o->addMember(User::create(['name' => 'New']), 'member')],
    'remove' => [MemberRemoved::class, fn (Organization $o, User $owner, User $member) => $o->removeMember($member)],
    'update role' => [MemberRoleUpdated::class, fn (Organization $o, User $owner, User $member) => $o->updateMemberRole($member, 'admin')],
    'transfer' => [OwnershipTransferred::class, fn (Organization $o, User $owner, User $member) => app(TransferOwnership::class)->execute($o, $member)],
]);

it('does not dispatch the event of a change that the caller rolls back', function (string $event, Closure $change) {
    try {
        DB::transaction(function () use ($change) {
            $change($this->organization, $this->owner, $this->member);

            throw new RuntimeException('rolled back by the caller');
        });
    } catch (RuntimeException) {
    }

    expect($this->dispatched)->not->toContain($event);
})->with('membership changes');

it('dispatches the event once the caller commits', function (string $event, Closure $change) {
    DB::transaction(function () use ($change, $event) {
        $change($this->organization, $this->owner, $this->member);

        expect($this->dispatched)->not->toContain($event);
    });

    expect($this->dispatched)->toContain($event);
})->with('membership changes');
