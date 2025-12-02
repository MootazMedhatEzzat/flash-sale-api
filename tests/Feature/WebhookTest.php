<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Hold;
use App\Models\Order;
use App\Models\WebhookLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function webhook_with_same_idempotency_key_is_idempotent()
    {
        $product = Product::factory()->create(['stock' => 1]);
        $hold = Hold::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'expires_at' => now()->addMinutes(2),
            'status' => 'active',
            'reference' => (string) \Illuminate\Support\Str::uuid(),
        ]);
        $order = Order::create([
            'hold_id' => $hold->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'price_at_sale' => $product->price,
            'status' => 'pending',
        ]);

        $payload = [
            'event_id' => 'payment_12345',
            'order_id' => $order->id,
            'payment_id' => 'txn_abcde',
            'event_type' => 'payment.succeeded'
        ];

        // First webhook
        $response1 = $this->postJson('/api/payments/webhook', $payload);
        $response1->assertStatus(200);

        // Second webhook, same event id
        $response2 = $this->postJson('/api/payments/webhook', $payload);
        $response2->assertStatus(200);

        // Ensure only one webhook log entry exists
        $this->assertEquals(
            1,
            WebhookLog::where('event_id', 'payment_12345')->count()
        );
        
        // Order should be marked as paid only once
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'paid',
        ]);
    }

    /** @test */
    public function webhook_arriving_before_order_creation_is_handled_gracefully()
    {
        // No order yet; webhook tries to process payment
        $payload = [
            'event_id' => 'payment_early',
            'order_id' => 99999, // non-existent order
            'payment_id' => 'txn_xyz',
            'event_type' => 'payment.succeeded'
        ];

        $response = $this->postJson('/api/payments/webhook', $payload);
        $response->assertStatus(200)
                 ->assertJson(['success' => true]);

        // WebhookLog still written (idempotency tracking)
        $this->assertDatabaseHas('webhook_logs', [
            'event_id' => 'payment_early',
        ]);
    }
}
