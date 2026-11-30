<?php

namespace App\Providers;

use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    public function boot(): void
    {
        parent::boot();
        Horizon::auth(fn () => false);
    }

    protected function gate(): void
    { /* Fail closed until administrator MFA and permissions exist. */
    }
}
