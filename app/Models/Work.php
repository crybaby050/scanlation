<?php

namespace App\Models;

use App\Services\Storage\PageStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Work extends Model
{
    protected $fillable = ['title', 'source_lang', 'target_lang', 'description'];

    protected static function booted(): void
    {
        // Même principe que pour Chapter : le dossier de l'œuvre entière est supprimé
        // après validation de la transaction.
        static::deleted(function (Work $work) {
            $storage = app(PageStorage::class);
            $storage->deleteDirectoryAfterCommit($storage->workDirectory($work));
        });
    }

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