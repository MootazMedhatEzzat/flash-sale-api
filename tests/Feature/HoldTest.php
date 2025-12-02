<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Hold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HoldTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function can_create_hold_when_stock_available()
    {
        $product = Product::factory()->create([
            'stock' => 10,
        ]);

        $response = $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'qty' => 3,
        ]);

        $response->assertStatus(201)
                 ->assertJsonStructure([
                     'hold_id',
                     'expires_at',
                 ]);
    }

    /** @test */
    public function cannot_create_hold_when_stock_insufficient()
    {
        $product = Product::factory()->create([
            'stock' => 1,
        ]);

        // First hold takes the last unit
        $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'qty' => 1,
        ])->assertStatus(201);

        // Second hold must fail
        $response = $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'qty' => 1,
        ]);

        $response->assertStatus(400);
    }

    /** @test */
public function expired_hold_makes_stock_available_again()
{
    $product = Product::factory()->create(['stock' => 2]);
    // Create hold for 2 units
    $hold = Hold::create([
        'product_id' => $product->id,
        'quantity' => 2,
        'expires_at' => now()->addMinutes(2),
        'status' => 'active',
        'reference' => (string) \Illuminate\Support\Str::uuid(),
    ]);
    // Fast-forward time by 3 minutes so hold expires
    $this->travel(3)->minutes();

    // Now, new hold for 2 units should succeed
    $response = $this->postJson('/api/holds', [
        'product_id' => $product->id,
        'qty' => 2,
    ]);
    $response->assertStatus(201);
}

/** @test */
public function parallel_holds_do_not_oversell()
{
    $product = Product::factory()->create(['stock' => 1]);

    // Simulate two requests "almost at once"
    $responses = [];
    foreach ([1, 2] as $i) {
        $responses[] = $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'qty' => 1,
        ]);
    }

    // Only one should succeed (201), one should fail (400)
    $successful = collect($responses)->filter(fn($r) => $r->status() === 201)->count();
    $failed = collect($responses)->filter(fn($r) => $r->status() === 400)->count();

    $this->assertEquals(1, $successful);
    $this->assertEquals(1, $failed);
}


}
