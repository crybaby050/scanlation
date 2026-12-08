<?php

namespace App\Models;

use App\Services\Storage\PageStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Page extends Model
{
    protected $fillable = [
        'position',
        'original_name',
        'path',
        'mime_type',
        'size_bytes',
        'width',
        'height',
        'sha256',
    ];

    protected static function booted(): void
    {
        // Supprimer une page supprime son image et sa miniature, mais seulement
        // une fois la transaction validée (si elle est annulée, les fichiers restent).
        static::deleted(function (Page $page) {
            app(PageStorage::class)->deletePageFilesAfterCommit($page->path);
        });
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }
}