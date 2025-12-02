<?php

namespace App\Console\Commands;

use App\Models\Hold;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ExpireHolds extends Command
{
    protected $signature = 'holds:expire';
    protected $description = 'Expire old holds and release stock';

    public function handle()
    {
        // Use DB transaction with lock to prevent double-processing
        $expiredCount = DB::transaction(function () {
            $holds = Hold::where('status', 'active')
                ->where('expires_at', '<=', now())
                ->lockForUpdate() // Prevent race conditions
                ->get();

            foreach ($holds as $hold) {
                $hold->update(['status' => 'expired']);
                
                // Clear cache for this product
                \Cache::forget("product_{$hold->product_id}_available_stock");
                
                Log::info("Hold expired", [
                    'hold_id' => $hold->id,
                    'product_id' => $hold->product_id,
                    'quantity' => $hold->quantity,
                ]);
            }

            return $holds->count();
        });

        $this->info("Expired {$expiredCount} holds.");
        
        return 0;
    }
}
