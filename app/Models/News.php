<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class News extends Model
{
    use HasFactory;

    protected $table = 'news';

    protected $fillable = [
        'scrape_target_id',
        'source',
        'url',
        'url_hash',
        'title',
        'description',
        'content',
        'content_partial',
        'author',
        'category',
        'image_url',
        'published_at',
        'scraped_at',
    ];

    protected function casts(): array
    {
        return [
            'content_partial' => 'boolean',
            'published_at' => 'datetime',
            'scraped_at' => 'datetime',
        ];
    }

    public function scrapeTarget(): BelongsTo
    {
        return $this->belongsTo(ScrapeTarget::class, 'scrape_target_id');
    }
}