<?php

namespace App\Models;

use App\Enums\ChapterStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Chapter extends Model
{
    protected $fillable = ['number', 'title', 'source_url', 'status'];

    protected function casts(): array
    {
        return ['status' => ChapterStatus::class];
    }

    public function work(): BelongsTo
    {
        return $this->belongsTo(Work::class);
    }
}