<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Vimatech\Membership\Actions\TransferOwnership;
use Vimatech\Membership\Queries\FindMembership;
use Vimatech\Membership\Tests\Fixtures\Organization;
use Vimatech\Membership\Tests\Fixtures\User;

beforeEach(function (): void {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('The pcntl extension is required for the concurrency test.');
    }

    $driver = getenv('MEMBERSHIP_TEST_DRIVER');

    if (! in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
        $this->markTestSkipped('Set MEMBERSHIP_TEST_DRIVER to mysql, mariadb or pgsql to run the concurrency test. It drops and recreates the memberships, users and organizations tables of the target database.');
    }

    config()->set('database.connections.concurrency', [
        'driver' => $driver,
        'host' => getenv('MEMBERSHIP_TEST_HOST') ?: '127.0.0.1',
        'port' => getenv('MEMBERSHIP_TEST_PORT') ?: null,
        'database' => getenv('MEMBERSHIP_TEST_DATABASE') ?: 'membership',
        'username' => getenv('MEMBERSHIP_TEST_USERNAME') ?: 'root',
        'password' => getenv('MEMBERSHIP_TEST_PASSWORD') ?: '',
        'charset' => $driver === 'pgsql' ? 'utf8' : 'utf8mb4',
        'prefix' => '',
    ]);
    config()->set('database.default', 'concurrency');
    DB::purge('concurrency');

    Schema::dropIfExists('memberships');
    Schema::dropIfExists('users');
    Schema::dropIfExists('organizations');
    (require __DIR__.'/../../database/migrations/create_memberships_table.php')->up();
    Schema::create('users', function (Blueprint $table): void {
        $table->id();
        $table->string('name')->nullable();
        $table->string('email')->nullable();
        $table->timestamps();
    });
    Schema::create('organizations', function (Blueprint $table): void {
        $table->id();
        $table->string('name')->nullable();
        $table->timestamps();
    });
});

afterEach(function (): void {
    config()->set('database.default', 'testing');
});

/**
 * Runs each operation in its own process at the same instant and returns how each one ended.
 *
 * @param  array<int, string|null>  $seed  role of each seeded user, null for a user with no membership
 * @param  array<int, Closure(Organization, array<int, User>): mixed>  $operations
 * @return array{outcomes: array<int, string>, roles: array<int, string>}
 */
function race(array $seed, array $operations, bool $insideCallerTransaction): array
{
    $organization = Organization::create(['name' => 'Acme']);
    $users = [];

    foreach ($seed as $role) {
        $users[] = $user = User::create(['name' => 'User']);

        if ($role !== null) {
            $organization->addMember($user, $role);
        }
    }

    DB::disconnect('concurrency');
    $start = microtime(true) + 0.1;
    $children = [];

    foreach ($operations as $index => $operation) {
        $file = sys_get_temp_dir().'/membership-race-'.getmypid().'-'.$index;
        $pid = pcntl_fork();

        if ($pid === 0) {
            DB::purge('concurrency');
            app(FindMembership::class)->flush();
            DB::listen(fn () => usleep(random_int(0, 3000)));

            while (microtime(true) < $start) {
                usleep(100);
            }

            try {
                $act = fn () => $operation(Organization::find($organization->id), User::query()->findMany(array_map(fn (User $u) => $u->id, $users))->all());

                // The plain reads in $act open the caller's snapshot before the package takes its lock.
                $insideCallerTransaction ? DB::transaction($act) : $act();
                $outcome = 'ok';
            } catch (Throwable $e) {
                $outcome = class_basename($e).($e instanceof PDOException || $e instanceof QueryException ? ':'.$e->getCode() : '');
            }

            file_put_contents($file, $outcome);
            exit(0);
        }

        $children[$pid] = $file;
    }

    $outcomes = [];

    foreach ($children as $pid => $file) {
        pcntl_waitpid($pid, $status);
        $outcomes[] = file_get_contents($file) ?: 'no outcome';
        unlink($file);
    }

    DB::reconnect('concurrency');
    sort($outcomes);

    $roles = DB::table('memberships')->where('membershipable_id', $organization->id)->pluck('role')->sort()->values()->all();

    return ['outcomes' => $outcomes, 'roles' => $roles];
}

function iterations(): int
{
    return (int) (getenv('MEMBERSHIP_TEST_ITERATIONS') ?: 20);
}

dataset('caller transaction', [
    'standalone' => false,
    'inside a caller transaction that read first' => true,
]);

it('keeps an owner when the last two owners are removed at once', function (bool $insideCallerTransaction): void {
    for ($i = 0; $i < iterations(); $i++) {
        $result = race(['owner', 'owner'], [
            fn (Organization $o, array $u) => $o->removeMember($u[0]),
            fn (Organization $o, array $u) => $o->removeMember($u[1]),
        ], $insideCallerTransaction);

        expect($result['outcomes'])->toBe(['CannotRemoveLastOwnerException', 'ok'])
            ->and($result['roles'])->toBe(['owner']);
    }
})->with('caller transaction');

it('keeps an owner when the last two owners are demoted at once', function (bool $insideCallerTransaction): void {
    for ($i = 0; $i < iterations(); $i++) {
        $result = race(['owner', 'owner'], [
            fn (Organization $o, array $u) => $o->updateMemberRole($u[0], 'member'),
            fn (Organization $o, array $u) => $o->updateMemberRole($u[1], 'member'),
        ], $insideCallerTransaction);

        expect($result['outcomes'])->toBe(['CannotRemoveLastOwnerException', 'ok'])
            ->and($result['roles'])->toBe(['member', 'owner']);
    }
})->with('caller transaction');

it('keeps an admin when the last two admins are removed at once', function (bool $insideCallerTransaction): void {
    config()->set('membership.guards.prevent_removing_last_admin', true);

    for ($i = 0; $i < iterations(); $i++) {
        $result = race(['admin', 'admin'], [
            fn (Organization $o, array $u) => $o->removeMember($u[0]),
            fn (Organization $o, array $u) => $o->removeMember($u[1]),
        ], $insideCallerTransaction);

        expect($result['outcomes'])->toBe(['CannotRemoveLastAdminException', 'ok'])
            ->and($result['roles'])->toBe(['admin']);
    }
})->with('caller transaction');

it('ends with exactly one owner when ownership is transferred in opposite directions at once', function (bool $insideCallerTransaction): void {
    for ($i = 0; $i < iterations(); $i++) {
        $result = race(['owner', 'admin'], [
            fn (Organization $o, array $u) => app(TransferOwnership::class)->execute($o, $u[1]),
            fn (Organization $o, array $u) => app(TransferOwnership::class)->execute($o, $u[0]),
        ], $insideCallerTransaction);

        expect($result['outcomes'])->toBeIn([['ok', 'ok'], ['CannotTransferOwnershipException', 'ok']])
            ->and($result['roles'])->toBe(['admin', 'owner']);
    }
})->with('caller transaction');

it('adds two members at once to an entity that has none', function (bool $insideCallerTransaction): void {
    for ($i = 0; $i < iterations(); $i++) {
        $result = race([null, null], [
            fn (Organization $o, array $u) => $o->addMember($u[0], 'member'),
            fn (Organization $o, array $u) => $o->addMember($u[1], 'member'),
        ], $insideCallerTransaction);

        expect($result['outcomes'])->toBe(['ok', 'ok'])
            ->and($result['roles'])->toBe(['member', 'member']);
    }
})->with('caller transaction');

it('refuses the second of two simultaneous additions of the same member to an empty entity', function (bool $insideCallerTransaction): void {
    for ($i = 0; $i < iterations(); $i++) {
        $result = race([null], [
            fn (Organization $o, array $u) => $o->addMember($u[0], 'member'),
            fn (Organization $o, array $u) => $o->addMember($u[0], 'member'),
        ], $insideCallerTransaction);

        // A caller snapshot older than the first addition does not show its row: the unique index refuses the second one.
        $refusals = $insideCallerTransaction
            ? [['AlreadyMemberException', 'ok'], ['UniqueConstraintViolationException:23000', 'ok'], ['UniqueConstraintViolationException:23505', 'ok']]
            : [['AlreadyMemberException', 'ok']];

        expect($result['outcomes'])->toBeIn($refusals)
            ->and($result['roles'])->toBe(['member']);
    }
})->with('caller transaction');

it('adds a single owner when two owners are added at once and multiple owners are not allowed', function (bool $insideCallerTransaction): void {
    config()->set('membership.allow_multiple_owners', false);

    for ($i = 0; $i < iterations(); $i++) {
        $result = race([null, null], [
            fn (Organization $o, array $u) => $o->addMember($u[0], 'owner'),
            fn (Organization $o, array $u) => $o->addMember($u[1], 'owner'),
        ], $insideCallerTransaction);

        expect($result['outcomes'])->toBe(['CannotAddMultipleOwnersException', 'ok'])
            ->and($result['roles'])->toBe(['owner']);
    }
})->with('caller transaction');
