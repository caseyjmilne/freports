<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->string('customer_name');
            $table->string('customer_email');
            $table->string('status')->default('paid');
            $table->string('country');
            $table->decimal('total', 10, 2);
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('country');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
