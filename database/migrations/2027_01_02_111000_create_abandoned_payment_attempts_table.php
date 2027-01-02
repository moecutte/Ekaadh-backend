<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('abandoned_payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('payment_method', 40);
            $table->string('reference', 120)->unique();
            $table->string('provider_reference', 191);
            $table->string('phone_number', 40)->nullable();
            $table->decimal('amount', 12, 2);
            // watching | closed | recovered | duplicate
            $table->string('status', 20)->default('watching')->index();
            $table->string('transaction_id', 191)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('abandoned_payment_attempts');
    }
};
