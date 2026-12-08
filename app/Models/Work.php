<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Work extends Model
{
    protected $fillable = ['title', 'source_lang', 'target_lang', 'description'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(Chapter::class)->orderBy('number');
    }

    public function languageLabel(): string
    {
        $langs = config('scanlation.languages');

        return ($langs[$this->source_lang] ?? $this->source_lang)
            . ' vers '
            . ($langs[$this->target_lang] ?? $this->target_lang);
    }
}