<?php

declare(strict_types=1);

use Vimatech\Membership\Tests\Fixtures\Organization;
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
