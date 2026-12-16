<?php

declare(strict_types=1);

namespace Vimatech\Membership\Tests\Fixtures;

use Vimatech\Membership\Models\Membership;

class SecondaryMembership extends Membership
{
    protected $connection = 'secondary';
}
