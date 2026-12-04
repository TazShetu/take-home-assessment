<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The ledger: every change to a user's balance, never edited afterwards.
     * Money columns hold whole nanodollars.
     */
    public function up(): void
    {
        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();

            // Null on delete, like generations: a deleted user's charges stay on record.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('generation_id')->nullable()->constrained()->nullOnDelete();

            $table->string('type');

            // Positive adds credit, negative takes it away.
            $table->bigInteger('amount_nanos');
            $table->bigInteger('balance_after_nanos');

            // Made by the browser when the Buy credits dialog opens, so a
            // double click or a retried request credits only once.
            $table->uuid('purchase_key')->nullable()->unique();

            $table->timestamp('created_at')->nullable();

            // A generation can be charged only once, whatever happens upstream.
            $table->unique(['generation_id', 'type']);
            $table->index(['user_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('credit_transactions');
    }
};
