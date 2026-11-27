<?php

use Illuminate\Database\Migrations\Migration;

use Illuminate\Database\Schema\Blueprint;

use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scrape_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('scrape_targets')->nullOnDelete();
            $table->string('url', 2048);
            $table->char('url_hash', 64)->unique();
            $table->enum('source', ['detik', 'kumparan', 'merdeka', 'mediaindonesia']);
            $table->enum('type', ['article', 'listing']);
            $table->enum('status', ['pending', 'processing', 'done', 'failed'])->default('pending');
            $table->boolean('is_recurring')->default(false);
            $table->unsignedSmallInteger('recurring_interval_minutes')->default(30);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('last_scraped_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->text('error_message')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);
            $table->index(['source', 'status']);
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scrape_targets');
    }
};
