<?php

namespace App\Console\Commands;

use App\Domains\Orders\Actions\ExpirePendingOrders;
use Illuminate\Console\Command;

class ExpirePendingOrdersCommand extends Command
{
    protected $signature = 'orders:expire-pending';

    protected $description = 'Release stock held by abandoned checkouts and mark their orders expired';

    public function handle(ExpirePendingOrders $expire): int
    {
        $count = $expire->handle();

        $this->info("Expired {$count} order(s).");

        return self::SUCCESS;
    }
}
