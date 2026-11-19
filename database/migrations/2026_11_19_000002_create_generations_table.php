<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            // Our own id: sent to Pixelforge as the Idempotency-Key and in metadata,
            // so retries never create a second generation and early webhooks can be matched.
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider_id')->nullable()->unique();

            // pending (not yet accepted by Pixelforge) → queued → processing → succeeded | failed
            $table->string('status')->index();

            $table->text('prompt');
            $table->string('size');
            $table->string('quality');
            $table->json('reference_images');

            // All money is integer nano-USD. Provider = Pixelforge's cost, charge = what the user pays.
            $table->bigInteger('estimated_min_cost_nano');
            $table->bigInteger('estimated_max_cost_nano');
            $table->bigInteger('estimated_min_charge_nano');
            $table->bigInteger('estimated_max_charge_nano');
            // Credits reserved while in flight (the max estimated charge); zeroed once settled.
            $table->bigInteger('hold_nano')->default(0);
            $table->bigInteger('provider_cost_nano')->nullable();
            $table->bigInteger('charge_nano')->nullable();

            $table->json('rates')->nullable();
            $table->json('usage')->nullable();

            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();

            $table->unsignedInteger('submit_attempts')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('billed_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
