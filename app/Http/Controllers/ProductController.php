<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ProductController extends Controller
{
    public function show($id)
    {
        $product = Product::findOrFail($id);
        
        // Cache the available stock calculation for 60 seconds
        $cacheKey = "product_{$id}_available_stock";
        
        $availableStock = Cache::remember($cacheKey, 60, function () use ($product) {
            $reservedStock = $product->holds()
                ->where('status', 'active')
                ->where('expires_at', '>', now())
                ->sum('quantity');
            
            return max(0, $product->stock - $reservedStock);
        });
        
        return response()->json([
            'id' => $product->id,
            'name' => $product->name,
            'price' => $product->price,
            'available_stock' => $availableStock,
        ]);
    }
}
