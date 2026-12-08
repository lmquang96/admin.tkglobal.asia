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
        Schema::create('postback_configs', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('campaign_id')->nullable();

            $table->string('name');
            $table->text('url');
            $table->string('method', 10)->default('GET');

            $table->json('events');
            $table->json('headers')->nullable();
            $table->json('body')->nullable();

            $table->boolean('is_active')->default(true);

            $table->unsignedTinyInteger('max_attempts')->default(5);
            $table->unsignedSmallInteger('timeout')->default(10);

            $table->timestamps();
            $table->softDeletes();

            $table->index([
                'user_id',
                'campaign_id',
                'is_active'
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('postback_configs');
    }
};
