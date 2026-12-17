<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Vimatech\Membership\Events\MemberAdded;
use Vimatech\Membership\Models\Membership;
use Vimatech\Membership\Tests\Fixtures\Organization;
use Vimatech\Membership\Tests\Fixtures\QuietMembership;
use Vimatech\Membership\Tests\Fixtures\User;

beforeEach(function () {
    $this->organization = Organization::create(['name' => 'Acme']);
    $this->user = User::create(['name' => 'Admin']);
});

it('answers from the database after a membership model is updated directly', function () {
    $membership = $this->organization->addMember($this->user, 'admin');
    expect($this->organization->isAdmin($this->user))->toBeTrue();

    $membership->update(['role' => 'member']);

    expect($this->organization->isAdmin($this->user))->toBeFalse();
});

it('answers from the database after a membership model is deleted directly', function () {
    $membership = $this->organization->addMember($this->user, 'admin');
    expect($this->user->isMemberOf($this->organization))->toBeTrue();

    $membership->delete();

    expect($this->user->isMemberOf($this->organization))->toBeFalse();
});

it('answers from the database after a membership model is created directly', function () {
    expect($this->user->isMemberOf($this->organization))->toBeFalse();

    $this->organization->memberships()->create([
        'member_type' => $this->user->getMorphClass(),
        'member_id' => $this->user->getKey(),
        'role' => 'member',
    ]);

    expect($this->user->isMemberOf($this->organization))->toBeTrue();
});

it('forgets the previous member when a membership is moved to another member', function () {
    $membership = $this->organization->addMember($this->user, 'admin');
    $other = User::create(['name' => 'Other']);
    expect($this->user->isMemberOf($this->organization))->toBeTrue();

    $membership->update(['member_id' => $other->getKey()]);

    expect($this->user->isMemberOf($this->organization))->toBeFalse()
        ->and($other->isMemberOf($this->organization))->toBeTrue();
});

it('forgets a cached membership written through a model whose booted() does not call its parent', function () {
    config()->set('membership.models.membership', QuietMembership::class);
    $membership = $this->organization->addMember($this->user, 'admin');
    expect($this->organization->isAdmin($this->user))->toBeTrue();

    $membership->update(['role' => 'member']);

    expect($this->organization->isAdmin($this->user))->toBeFalse();
});

it('forgets what it cached inside a transaction that rolls back', function () {
    try {
        DB::transaction(function () {
            $this->organization->addMember($this->user, 'member');
            expect($this->user->isMemberOf($this->organization))->toBeTrue();

            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }

    expect($this->user->isMemberOf($this->organization))->toBeFalse();
});

it('does not announce a member whose insert a model listener vetoed', function () {
    $announced = false;
    Event::listen(MemberAdded::class, function () use (&$announced) {
        $announced = true;
    });
    Membership::creating(fn () => false);

    $membership = $this->organization->addMember($this->user, 'member');

    expect($membership->exists)->toBeFalse()
        ->and($announced)->toBeFalse();
});
