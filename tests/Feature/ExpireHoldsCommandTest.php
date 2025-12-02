<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Hold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ExpireHoldsCommandTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function expired_holds_are_marked_as_expired_by_command()
    {
        $product = Product::factory()->create(['stock' => 10]);

        // Create an expired hold
        $expiredHold = Hold::create([
            'product_id' => $product->id,
            'quantity' => 2,
            'expires_at' => now()->subMinutes(5), // 5 minutes ago
            'status' => 'active',
            'reference' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        // Create a valid (not expired) hold
        $validHold = Hold::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'expires_at' => now()->addMinutes(2), // still valid
            'status' => 'active',
            'reference' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        // Run the expiry command
        Artisan::call('holds:expire');

        // Assert expired hold is marked as expired
        $this->assertDatabaseHas('holds', [
            'id' => $expiredHold->id,
            'status' => 'expired',
        ]);

        // Assert valid hold is still active
        $this->assertDatabaseHas('holds', [
            'id' => $validHold->id,
            'status' => 'active',
        ]);
    }
}
