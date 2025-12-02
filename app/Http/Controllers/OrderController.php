<?php

namespace App\Http\Controllers;

use App\Models\Hold;
use App\Models\Order;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'hold_id' => 'required|exists:holds,reference',
        ]);

        $hold = Hold::where('reference', $validated['hold_id'])->first();

        if (!$hold || $hold->status !== 'active' || $hold->expires_at->isPast()) {
            return response()->json(['error' => 'Hold is not valid'], 400);
        }

        if ($hold->order) {
            return response()->json(['error' => 'Hold already converted'], 409);
        }

        $order = Order::create([
            'hold_id' => $hold->id,
            'product_id' => $hold->product_id,
            'quantity' => $hold->quantity,
            'price_at_sale' => $hold->product->price,
            'status' => 'pending',
        ]);

        $hold->update(['status' => 'converted']);

        return response()->json(['order_id' => $order->id, 'status' => $order->status]);
    }
}
