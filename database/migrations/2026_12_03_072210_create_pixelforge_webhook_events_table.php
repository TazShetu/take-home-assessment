<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * One row per webhook event we have processed. The unique event_id is what
     * makes a repeated delivery of the same event a no-op.
     */
    public function up(): void
    {
        Schema::create('pixelforge_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id')->unique();
            $table->string('type');
            $table->string('pixelforge_generation_id')->nullable()->index();

            // Null when the event matched none of our generations.
            $table->foreignId('generation_id')->nullable()->constrained()->nullOnDelete();

            $table->unsignedInteger('delivery_attempt')->nullable();

            // Set in the same transaction that records the event, so it is
            // never null once committed.
            $table->string('outcome')->nullable();

            $table->json('payload');
            $table->timestamp('created_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pixelforge_webhook_events');
    }
};
