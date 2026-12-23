<?php

namespace App\Console\Commands;

use App\Services\Procurement\InventoryLedgerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class BackfillGrnInventory extends Command
{
    protected $signature = 'inventory:backfill-grns';

    protected $description = 'Backfill and reconcile existing posted GRNs into immutable inventory movements without reposting journals';

    public function handle(InventoryLedgerService $ledger): int
    {
        try {
            $result = $ledger->backfill();
            $this->line(json_encode($result, JSON_PRETTY_PRINT));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::error('Inventory backfill stopped', ['exception' => $e]);
            $this->error($e instanceof \DomainException ? $e->getMessage() : 'Inventory backfill failed and was rolled back. See the application log.');

            return self::FAILURE;
        }
    }
}
