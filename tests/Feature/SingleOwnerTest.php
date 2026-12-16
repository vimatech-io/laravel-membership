<?php

declare(strict_types=1);

use Vimatech\Membership\Actions\EnsureSingleOwner;
use Vimatech\Membership\Actions\TransferOwnership;
use Vimatech\Membership\Exceptions\CannotAddMultipleOwnersException;
use Vimatech\Membership\Tests\Fixtures\Organization;
use Vimatech\Membership\Tests\Fixtures\User;

beforeEach(function () {
    $this->organization = Organization::create(['name' => 'Acme']);
    $this->owner = User::create(['name' => 'Owner']);
    $this->other = User::create(['name' => 'Other']);

    $this->organization->addMember($this->owner, 'owner');
});

it('allows several owners by default', function () {
    $this->organization->addMember($this->other, 'owner');

    expect($this->organization->owners())->toHaveCount(2);
});

it('refuses to add a second owner when multiple owners are not allowed', function () {
    config()->set('membership.allow_multiple_owners', false);

    expect(fn () => $this->organization->addMember($this->other, 'owner'))
        ->toThrow(CannotAddMultipleOwnersException::class);

    expect($this->organization->hasMember($this->other))->toBeFalse();
});

it('refuses to promote a second owner when multiple owners are not allowed', function () {
    config()->set('membership.allow_multiple_owners', false);
    $this->organization->addMember($this->other, 'member');

    expect(fn () => $this->organization->updateMemberRole($this->other, 'owner'))
        ->toThrow(CannotAddMultipleOwnersException::class);

    expect($this->organization->membershipFor($this->other)->role)->toBe('member');
});

it('still transfers ownership when multiple owners are not allowed', function () {
    config()->set('membership.allow_multiple_owners', false);
    $this->organization->addMember($this->other, 'member');

    app(TransferOwnership::class)->execute($this->organization, $this->other);

    expect($this->organization->owners()->pluck('id')->all())->toBe([$this->other->id]);
});

it('does not count the membership being changed as a second owner', function () {
    config()->set('membership.allow_multiple_owners', false);
    config()->set('membership.owner_roles', ['owner', 'founder']);

    app(EnsureSingleOwner::class)->execute($this->organization, 'founder', $this->organization->membershipFor($this->owner));

    expect(fn () => app(EnsureSingleOwner::class)->execute($this->organization, 'founder'))
        ->toThrow(CannotAddMultipleOwnersException::class);
});
