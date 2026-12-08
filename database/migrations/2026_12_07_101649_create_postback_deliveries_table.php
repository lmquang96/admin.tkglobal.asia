<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('postback_deliveries', function (Blueprint $table) {
            $table->id();

            $table->foreignId('postback_config_id')
                ->constrained('postback_configs')
                ->restrictOnDelete();

            $table->unsignedBigInteger('conversion_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('campaign_id');

            $table->string('event', 50);
            $table->string('event_id', 64);

            $table->text('url');
            $table->string('method', 10)->default('GET');

            $table->json('headers')->nullable();
            $table->json('payload')->nullable();

            $table->string('status', 20)->default('pending');

            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(5);
            $table->unsignedSmallInteger('timeout')->default(10);

            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('last_error')->nullable();

            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('processing_until')->nullable();
            $table->uuid('processing_token')->nullable();
            $table->timestamp('sent_at')->nullable();

            $table->timestamps();

            $table->unique([
                'postback_config_id',
                'event_id'
            ]);

            $table->index(['status', 'next_retry_at']);
            $table->index(['status', 'processing_until']);

            $table->index(['user_id', 'created_at']);
            $table->index(['campaign_id', 'created_at']);
            $table->index(['conversion_id', 'event']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('postback_deliveries');
    }
};
