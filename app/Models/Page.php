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

    public function humanSize(): string
    {
        if ($this->size_bytes >= 1048576) {
            return number_format($this->size_bytes / 1048576, 1, ',', ' ').' Mo';
        }

        return number_format(max($this->size_bytes, 1) / 1024, 0, ',', ' ').' Ko';
    }
}