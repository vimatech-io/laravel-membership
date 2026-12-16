<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Vimatech\Membership\Actions\TransferOwnership;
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
    $this->second = User::create(['name' => 'Second']);
    $this->newcomer = User::create(['name' => 'Newcomer']);
    $this->organization->addMember(User::create(['name' => 'First']), 'owner');
    $this->organization->addMember($this->second, 'owner');

    $this->transactions = [];
    $this->reads = [];
    Event::listen(TransactionBeginning::class, fn (TransactionBeginning $e) => $this->transactions[] = $e->connectionName);
    Event::listen(QueryExecuted::class, function (QueryExecuted $query) {
        if (str_starts_with($query->sql, 'select')) {
            $this->reads[] = [
                'connection' => $query->connectionName,
                'level' => $query->connection->transactionLevel(),
                'table' => str_contains($query->sql, '"organizations"') ? 'organizations' : 'memberships',
            ];
        }
    });
});

dataset('membership changes', [
    'add' => [fn (Organization $o, User $second, User $newcomer) => $o->addMember($newcomer, 'member')],
    'remove' => [fn (Organization $o, User $second, User $newcomer) => $o->removeMember($second)],
    'demote' => [fn (Organization $o, User $second, User $newcomer) => $o->updateMemberRole($second, 'member')],
    'transfer' => [fn (Organization $o, User $second, User $newcomer) => app(TransferOwnership::class)->execute($o, $second)],
]);

it('opens one transaction on the entity connection and one on the membership connection', function (Closure $change) {
    $change($this->organization, $this->second, $this->newcomer);

    expect($this->transactions)->toBe(['testing', 'secondary'])
        ->and(collect($this->reads)->where('table', 'memberships')->pluck('connection')->unique()->all())->toBe(['secondary'])
        ->and(collect($this->reads)->where('table', 'memberships')->pluck('level')->unique()->values()->all())->toBe([1]);
})->with('membership changes');

it('selects the entity row before any membership row', function (Closure $change) {
    $change($this->organization, $this->second, $this->newcomer);

    expect($this->reads[0])->toBe(['connection' => 'testing', 'level' => 1, 'table' => 'organizations']);
})->with('membership changes');
