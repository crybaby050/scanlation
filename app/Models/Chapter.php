<?php

namespace App\Models;

use App\Enums\ChapterStatus;
use App\Services\Storage\PageStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Chapter extends Model
{
    protected $fillable = ['number', 'title', 'source_url', 'status'];

    // Même valeur par défaut que la colonne en base : un nouveau chapitre a toujours un statut,
    // sans avoir besoin d'être rechargé depuis la base.
    protected $attributes = [
        'status' => 'created',
    ];

    protected function casts(): array
    {
        return ['status' => ChapterStatus::class];
    }

    protected static function booted(): void
    {
        // La suppression en cascade des pages est faite par PostgreSQL : PHP n'en est pas
        // informé. On supprime donc ici le dossier du chapitre, après validation de la transaction.
        static::deleted(function (Chapter $chapter) {
            $storage = app(PageStorage::class);
            $storage->deleteDirectoryAfterCommit($storage->chapterDirectory($chapter));
        });
    }

    public function work(): BelongsTo
    {
        return $this->belongsTo(Work::class);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class)->orderBy('position');
    }

    /**
     * Les pages ne sont modifiables que dans les statuts listés dans la configuration.
     */
    public function canEditPages(): bool
    {
        return in_array($this->status->value, config('scanlation.pages_editable_statuses'), true);
    }

    /**
     * Aligne le statut sur le nombre de pages : Created s'il n'y en a aucune, Imported sinon.
     * Ne modifie jamais un autre statut. À appeler dans la transaction de l'opération.
     */
    public function syncStatusWithPages(): void
    {
        if (! in_array($this->status, [ChapterStatus::Created, ChapterStatus::Imported], true)) {
            return;
        }

        $target = $this->pages()->exists() ? ChapterStatus::Imported : ChapterStatus::Created;

        if ($this->status !== $target) {
            $this->status = $target;
            $this->save();
        }
    }
}