<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id(); // Auto-incrementing primary key
            $table->string('name'); // Product name (VARCHAR)
            $table->decimal('price', 10, 2); // Price with 2 decimals
            $table->integer('stock')->unsigned(); // Available quantity
            $table->timestamps(); // created_at, updated_at
            
            // Index for faster queries
            $table->index('stock');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
