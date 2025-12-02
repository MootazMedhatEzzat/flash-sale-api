<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\WebhookLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function handle(Request $request)
    {
        $payload = $request->all();

        $eventId = $payload['event_id'] ?? null;
        $paymentId = $payload['payment_id'] ?? null;
        $orderId = $payload['order_id'] ?? null;
        $eventType = $payload['event_type'] ?? 'payment.succeeded';

        // Log webhook receipt
        Log::info('Webhook received', [
            'event_id' => $eventId,
            'event_type' => $eventType,
            'order_id' => $orderId,
            'payment_id' => $paymentId,
            'timestamp' => now()->toIso8601String(),
        ]);

        if (!$eventId || !$orderId) {
            Log::error('Invalid webhook payload - Missing required fields', [
                'payload' => $payload,
                'missing_fields' => array_filter([
                    'event_id' => !$eventId,
                    'order_id' => !$orderId,
                ]),
                'timestamp' => now()->toIso8601String(),
            ]);
            
            return response()->json(['error' => 'Invalid payload'], 400);
        }

        // Idempotency: skip if already processed
        if (WebhookLog::where('event_id', $eventId)->exists()) {
            Log::info('Webhook deduplicated - Already processed', [
                'event_id' => $eventId,
                'order_id' => $orderId,
                'dedupe' => true,
                'timestamp' => now()->toIso8601String(),
            ]);
            
            return response()->json(['message' => 'Already processed'], 200);
        }

        // Create webhook log entry
        WebhookLog::create([
            'event_id'   => $eventId,
            'event_type' => $eventType,
            'payload'    => $payload,
        ]);

        Log::debug('Webhook logged to database', [
            'event_id' => $eventId,
            'event_type' => $eventType,
        ]);

        /** Payment success: mark order as paid **/
        $order = Order::find($orderId);
        
        if ($order) {
            $previousStatus = $order->status;
            
            $order->update([
                'status' => 'paid',
                'payment_id' => $paymentId
            ]);
            
            Log::info('Order status updated via webhook', [
                'order_id' => $order->id,
                'previous_status' => $previousStatus,
                'new_status' => 'paid',
                'payment_id' => $paymentId,
                'event_id' => $eventId,
                'timestamp' => now()->toIso8601String(),
            ]);
        } else {
            // Log when webhook arrives before order creation (out-of-order)
            Log::warning('Webhook received for non-existent order', [
                'event_id' => $eventId,
                'order_id' => $orderId,
                'payment_id' => $paymentId,
                'out_of_order' => true,
                'timestamp' => now()->toIso8601String(),
            ]);
        }

        return response()->json(['success' => true]);
    }
}
