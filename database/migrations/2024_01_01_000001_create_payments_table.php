<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('order_id', 50)->unique();
            $table->unsignedBigInteger('amount');
            $table->string('channel', 30);
            $table->string('status', 20)->default('pending')->index();

            // Customer info
            $table->string('customer_name', 100);
            $table->string('customer_phone', 20);
            $table->string('customer_email', 150);
            $table->string('description', 255)->nullable();

            // Gateway response fields
            $table->string('session_id')->nullable();
            $table->string('payment_url')->nullable();
            $table->string('va_number', 30)->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->json('gateway_response')->nullable();

            $table->timestamps();

            $table->index(['order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
