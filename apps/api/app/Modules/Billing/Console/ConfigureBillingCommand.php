<?php

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Application\ConfigureBilling;
use Illuminate\Console\Command;

final class ConfigureBillingCommand extends Command
{
    protected $signature = 'billing:configure';

    protected $description = 'Synchronize environment-configured initial billing plans and feature definitions';

    public function handle(ConfigureBilling $configure): int
    {
        $configure->handle();
        $this->info('Billing plan and feature configuration synchronized. Published price versions were preserved.');

        return self::SUCCESS;
    }
}
