<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Money columns hold whole nanodollars (1 nanodollar = 0.000000001 USD).
     */
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->id();

            // Sent to Pixelforge as the Idempotency-Key and as metadata. Random,
            // so local and deployed environments sharing one account never clash.
            $table->uuid()->unique();

            // Null on delete: charges stay in the admin report if a user deletes their account.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->string('pixelforge_id')->nullable()->unique();
            $table->string('status');

            $table->text('prompt');
            $table->string('size');
            $table->string('quality');
            $table->json('reference_images');

            $table->bigInteger('estimated_price_nanos');
            $table->bigInteger('max_price_nanos');

            $table->unsignedInteger('input_text_tokens')->nullable();
            $table->unsignedInteger('input_image_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('reasoning_tokens')->nullable();
            $table->json('rates')->nullable();
            $table->bigInteger('provider_cost_nanos')->nullable();
            $table->bigInteger('price_nanos')->nullable();

            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();

            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();

            $table->unsignedSmallInteger('submit_attempts')->default(0);

            $table->timestamp('provider_created_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable()->index();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'id']);
            $table->index(['status', 'last_synced_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
