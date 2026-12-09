<?php

namespace App\Console\Commands;

use App\Domains\Inventory\Actions\FindLedgerMismatches;
use Illuminate\Console\Command;

class VerifyStockLedger extends Command
{
    protected $signature = 'stock:verify';

    protected $description = 'Check that every variant balance equals the sum of its stock movements';

    public function handle(FindLedgerMismatches $findMismatches): int
    {
        $mismatches = $findMismatches->handle();

        if ($mismatches->isEmpty()) {
            $this->info('Every variant balance matches its ledger.');

            return self::SUCCESS;
        }

        $this->error("{$mismatches->count()} variant(s) do not match their ledger:");

        foreach ($mismatches as $row) {
            $this->line("  #{$row->id}: stock {$row->quantity}, ledger {$row->ledger_total}");
        }

        return self::FAILURE;
    }
}
