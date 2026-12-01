<?php

namespace App\Modules\Demo\Application;

interface DemoGuard
{
    public function assertSafe(): void;
}
