<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ScrapeTarget extends Model
{
    use HasFactory;

    protected $fillable = [
        'parent_id',
        'url',
        'url_hash',
        'source',
        'type',
        'status',
        'is_recurring',
        'recurring_interval_minutes',
        'attempts',
        'next_attempt_at',
        'last_scraped_at',
        'started_at',
        'error_message',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_recurring' => 'boolean',
            'recurring_interval_minutes' => 'integer',
            'attempts' => 'integer',
            'next_attempt_at' => 'datetime',
            'last_scraped_at' => 'datetime',
            'started_at' => 'datetime',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(ScrapeTarget::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(ScrapeTarget::class, 'parent_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function news(): HasOne
    {
        return $this->hasOne(News::class, 'scrape_target_id');
    }
}