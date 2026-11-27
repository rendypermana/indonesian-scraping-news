<?php

use Illuminate\Database\Migrations\Migration;

use Illuminate\Database\Schema\Blueprint;

use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scrape_target_id')->nullable()->constrained('scrape_targets')->nullOnDelete();
            $table->enum('source', ['detik', 'kumparan', 'merdeka', 'mediaindonesia']);
            $table->string('url', 2048);
            $table->char('url_hash', 64)->unique();
            $table->string('title', 500);
            $table->text('description')->nullable();
            $table->longText('content')->nullable();
            $table->boolean('content_partial')->default(false);
            $table->string('author', 255)->nullable();
            $table->string('category', 100)->nullable();
            $table->string('image_url', 2048)->nullable();
            $table->dateTime('published_at')->nullable();
            $table->dateTime('scraped_at');
            $table->timestamps();

            $table->index(['source', 'scraped_at']);
            $table->index('published_at');
            if (Illuminate\Support\Facades\DB::getDriverName() === 'mysql') {
                $table->rawIndex('title(191)', 'news_title_index');
            } else {
                $table->index('title', 'news_title_index');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news');
    }
};
