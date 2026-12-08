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
        Schema::create('postback_attempts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('postback_delivery_id')
                ->constrained('postback_deliveries')
                ->restrictOnDelete();

            $table->unsignedSmallInteger('attempt_number');

            $table->unsignedSmallInteger('http_status')->nullable();

            $table->boolean('is_success')->nullable();

            $table->text('response_body')->nullable();
            $table->text('error_message')->nullable();

            $table->unsignedInteger('duration_ms')->nullable();

            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();

            $table->timestamps();

            $table->unique([
                'postback_delivery_id',
                'attempt_number'
            ]);

            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('postback_attempts');
    }
};
