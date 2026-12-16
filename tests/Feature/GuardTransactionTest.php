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
    $this->membershipReads = [];
    Event::listen(TransactionBeginning::class, fn (TransactionBeginning $e) => $this->transactions[] = $e->connectionName);
    Event::listen(QueryExecuted::class, function (QueryExecuted $query) {
        if ($query->connectionName === 'secondary' && str_starts_with($query->sql, 'select')) {
            $this->membershipReads[] = ['level' => $query->connection->transactionLevel(), 'bindings' => $query->bindings];
        }
    });
});

dataset('membership changes', [
    'add' => [fn (Organization $o, User $second, User $newcomer) => $o->addMember($newcomer, 'member')],
    'remove' => [fn (Organization $o, User $second, User $newcomer) => $o->removeMember($second)],
    'demote' => [fn (Organization $o, User $second, User $newcomer) => $o->updateMemberRole($second, 'member')],
    'transfer' => [fn (Organization $o, User $second, User $newcomer) => app(TransferOwnership::class)->execute($o, $second)],
]);

it('reads memberships only inside one transaction on the membership model connection', function (Closure $change) {
    $change($this->organization, $this->second, $this->newcomer);

    expect($this->transactions)->toBe(['secondary'])
        ->and(collect($this->membershipReads)->pluck('level')->unique()->values()->all())->toBe([1]);
})->with('membership changes');

it('reads the owner and admin rows before any other membership row', function (Closure $change) {
    $change($this->organization, $this->second, $this->newcomer);

    expect($this->membershipReads[0]['bindings'])->toContain('owner', 'admin');
})->with('membership changes');
