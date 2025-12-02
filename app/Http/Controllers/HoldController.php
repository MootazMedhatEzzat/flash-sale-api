<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Hold;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class HoldController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'qty' => 'required|integer|min:1',
        ]);

        try {
            $hold = DB::transaction(function () use ($validated) {
                $product = Product::where('id', $validated['product_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $reservedStock = $product->holds()
                    ->where('status', 'active')
                    ->where('expires_at', '>', now())
                    ->sum('quantity');

                $available = $product->stock - $reservedStock;

                // Log hold attempt with stock availability
                Log::info('Hold attempt', [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'requested_qty' => $validated['qty'],
                    'total_stock' => $product->stock,
                    'reserved_stock' => $reservedStock,
                    'available_stock' => $available,
                    'timestamp' => now()->toIso8601String(),
                ]);

                if ($available < $validated['qty']) {
                    // Log contention/insufficient stock event
                    Log::warning('Hold rejected - Insufficient stock', [
                        'product_id' => $product->id,
                        'requested_qty' => $validated['qty'],
                        'available_stock' => $available,
                        'contention' => true,
                        'timestamp' => now()->toIso8601String(),
                    ]);
                    
                    throw new \RuntimeException('Insufficient stock');
                }

                $hold = Hold::create([
                    'product_id' => $product->id,
                    'quantity' => $validated['qty'],
                    'expires_at' => now()->addMinutes(2),
                    'status' => 'active',
                    'reference' => Str::uuid(),
                ]);

                // Log successful hold creation
                Log::info('Hold created successfully', [
                    'hold_id' => $hold->id,
                    'hold_reference' => $hold->reference,
                    'product_id' => $hold->product_id,
                    'quantity' => $hold->quantity,
                    'expires_at' => $hold->expires_at->toIso8601String(),
                    'remaining_stock' => $available - $validated['qty'],
                    'timestamp' => now()->toIso8601String(),
                ]);

                return $hold;
            });
            
            // Invalidate cache after successful hold creation
            Cache::forget("product_{$validated['product_id']}_available_stock");
            
            // Log cache invalidation
            Log::debug('Cache invalidated for product', [
                'product_id' => $validated['product_id'],
                'cache_key' => "product_{$validated['product_id']}_available_stock",
            ]);
            
        } catch (\RuntimeException $e) {
            return response()->json([
                'error' => $e->getMessage(),
            ], 400);
        } catch (\Exception $e) {
            // Log unexpected errors
            Log::error('Hold creation failed with exception', [
                'product_id' => $validated['product_id'],
                'error_message' => $e->getMessage(),
                'error_trace' => $e->getTraceAsString(),
                'timestamp' => now()->toIso8601String(),
            ]);
            
            return response()->json([
                'error' => 'An error occurred while creating hold',
            ], 500);
        }

        return response()->json([
            'hold_id' => $hold->reference,
            'expires_at' => $hold->expires_at,
        ], 201);
    }
}
