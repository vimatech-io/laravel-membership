<?php

declare(strict_types=1);

namespace Vimatech\Membership\Tests\Fixtures;

use Vimatech\Membership\Models\Membership;

class QuietMembership extends Membership
{
    protected static function booted(): void {}
}
