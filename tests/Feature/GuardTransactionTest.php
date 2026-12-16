<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Vimatech\Membership\Tests\Fixtures\Organization;
use Vimatech\Membership\Tests\Fixtures\SecondaryMembership;
use Vimatech\Membership\Tests\Fixtures\User;

beforeEach(function () {
    config()->set('database.connections.secondary', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ]);
    config()->set('membership.models.membership', SecondaryMembership::class);
    config()->set('membership.guards.prevent_removing_last_admin', true);

    DB::setDefaultConnection('secondary');
    (require __DIR__.'/../../database/migrations/create_memberships_table.php')->up();
    DB::setDefaultConnection('testing');

    $this->organization = Organization::create(['name' => 'Acme']);
    $this->first = User::create(['name' => 'First']);
    $this->second = User::create(['name' => 'Second']);
    $this->organization->addMember($this->first, 'owner');
    $this->organization->addMember($this->second, 'owner');

    $this->transactions = [];
    $this->guardReads = [];
    Event::listen(TransactionBeginning::class, fn (TransactionBeginning $e) => $this->transactions[] = $e->connectionName);
    Event::listen(QueryExecuted::class, function (QueryExecuted $query) {
        if (str_starts_with($query->sql, 'select') && str_contains($query->sql, '"role" in')) {
            $this->guardReads[] = [$query->connectionName, $query->connection->transactionLevel()];
        }
    });
});

dataset('guarded changes', [
    'remove' => [fn (Organization $o, User $u) => $o->removeMember($u)],
    'demote' => [fn (Organization $o, User $u) => $o->updateMemberRole($u, 'member')],
]);

it('counts the remaining owners and admins inside a transaction on the membership connection', function (Closure $change) {
    $change($this->organization, $this->second);

    expect($this->transactions)->toBe(['secondary'])
        ->and($this->guardReads)->toHaveCount(2)
        ->and($this->guardReads)->each->toBe(['secondary', 1]);
})->with('guarded changes');
