<?php

namespace Tests\Feature;

use App\Models\Hold;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function can_create_order_from_valid_hold()
    {
        $product = Product::factory()->create(['stock' => 5]);

        $hold = Hold::create([
            'product_id' => $product->id,
            'quantity' => 2,
            'expires_at' => now()->addMinutes(2),
            'status' => 'active',
            'reference' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        $response = $this->postJson('/api/orders', [
            'hold_id' => $hold->reference,
        ]);

        $response->assertStatus(200)
                 ->assertJsonFragment([
                     'status' => 'pending',
                 ]);

        $this->assertDatabaseHas('orders', [
            'hold_id' => $hold->id,
            'quantity' => 2,
        ]);
    }
}
