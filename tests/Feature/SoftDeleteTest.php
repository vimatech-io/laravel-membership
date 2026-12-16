<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Vimatech\Membership\Models\Membership;
use Vimatech\Membership\Tests\Fixtures\FillableMembership;
use Vimatech\Membership\Tests\Fixtures\Organization;
use Vimatech\Membership\Tests\Fixtures\OrganizationRole;
use Vimatech\Membership\Tests\Fixtures\User;

beforeEach(function () {
    config()->set('membership.soft_deletes', true);

    // Add deleted_at column to the memberships table
    Schema::table('memberships', function (Blueprint $table) {
        $table->softDeletes();
    });

    $this->user = User::create(['name' => 'Adel', 'email' => 'adel@example.com']);
    $this->organization = Organization::create(['name' => 'Vimatech']);
});

it('soft deletes a membership when soft_deletes is enabled', function () {
    $this->organization->addMember($this->user, OrganizationRole::Admin);

    $this->organization->removeMember($this->user);

    // Not in regular query
    expect($this->organization->hasMember($this->user))->toBeFalse();

    // Still in DB
    $trashed = Membership::withoutGlobalScopes()->forMember($this->user)->first();
    expect($trashed)->not->toBeNull()
        ->and($trashed->deleted_at)->not->toBeNull();
});

it('can restore a soft deleted membership', function () {
    $this->organization->addMember($this->user, OrganizationRole::Admin);

    $this->organization->removeMember($this->user);

    $trashed = Membership::withoutGlobalScopes()->forMember($this->user)->first();
    $trashed->restore();

    expect($this->organization->hasMember($this->user))->toBeTrue();
});

it('force deletes a membership', function () {
    $membership = $this->organization->addMember($this->user, OrganizationRole::Admin);

    $membership->forceDelete();

    $record = Membership::withoutGlobalScopes()->forMember($this->user)->first();
    expect($record)->toBeNull();
});

it('trashed returns false when soft_deletes is disabled', function () {
    config()->set('membership.soft_deletes', false);

    $membership = $this->organization->addMember($this->user, OrganizationRole::Admin);

    expect($membership->trashed())->toBeFalse();
});

it('adds back a member whose membership was soft deleted', function () {
    $this->organization->addMember($this->user, OrganizationRole::Admin);
    $this->organization->removeMember($this->user);

    $membership = $this->organization->addMember($this->user, OrganizationRole::Member, metadata: ['source' => 'rejoin']);

    expect($this->organization->hasMember($this->user))->toBeTrue()
        ->and($membership->role)->toBe('member')
        ->and($membership->metadata)->toBe(['source' => 'rejoin'])
        ->and($membership->trashed())->toBeFalse()
        ->and(Membership::withoutGlobalScopes()->forMember($this->user)->count())->toBe(1);
});

it('answers from the database after a membership is restored', function () {
    $this->organization->addMember($this->user, OrganizationRole::Admin);
    $this->organization->removeMember($this->user);
    expect($this->organization->hasMember($this->user))->toBeFalse();

    Membership::withoutGlobalScopes()->forMember($this->user)->first()->restore();

    expect($this->organization->hasMember($this->user))->toBeTrue();
});

it('answers from the database after a membership is force deleted', function () {
    $membership = $this->organization->addMember($this->user, OrganizationRole::Admin);
    expect($this->organization->hasMember($this->user))->toBeTrue();

    $membership->forceDelete();

    expect($this->organization->hasMember($this->user))->toBeFalse();
});

it('restores a soft-deleted membership on a model that does not list deleted_at as fillable', function () {
    config()->set('membership.models.membership', FillableMembership::class);
    $this->organization->addMember($this->user, OrganizationRole::Admin);
    $this->organization->removeMember($this->user);

    $membership = $this->organization->addMember($this->user, OrganizationRole::Member);

    expect($membership->trashed())->toBeFalse()
        ->and($this->organization->hasMember($this->user))->toBeTrue();
});

it('fires the updated model event, not created, when a soft-deleted member is added again', function () {
    $this->organization->addMember($this->user, OrganizationRole::Admin);
    $this->organization->removeMember($this->user);
    $fired = [];
    Membership::created(function () use (&$fired) {
        $fired[] = 'created';
    });
    Membership::updated(function () use (&$fired) {
        $fired[] = 'updated';
    });

    $this->organization->addMember($this->user, OrganizationRole::Member);

    expect($fired)->toBe(['updated']);
});
