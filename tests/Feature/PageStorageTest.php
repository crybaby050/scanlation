<?php

namespace Tests\Feature;

use App\Services\Storage\PageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class PageStorageTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PageStorage::DISK);
    }

    public function test_les_dossiers_suivent_la_structure_utilisateur_oeuvre_chapitre(): void
    {
        $chapter = $this->makeChapter();
        $work = $chapter->work;
        $storage = app(PageStorage::class);

        $this->assertSame(
            "users/{$work->user_id}/works/{$work->id}",
            $storage->workDirectory($work)
        );
        $this->assertSame(
            "users/{$work->user_id}/works/{$work->id}/chapters/{$chapter->id}",
            $storage->chapterDirectory($chapter)
        );
    }

    public function test_un_nouveau_chemin_de_page_utilise_un_uuid_et_une_extension_autorisee(): void
    {
        $chapter = $this->makeChapter();
        $storage = app(PageStorage::class);

        $first = $storage->newPagePath($chapter, 'WEBP');
        $second = $storage->newPagePath($chapter, 'webp');

        $this->assertMatchesRegularExpression(
            '#^users/\d+/works/\d+/chapters/\d+/pages/[0-9a-f-]{36}\.webp$#',
            $first
        );
        $this->assertNotSame($first, $second);
    }

    public function test_les_extensions_non_autorisees_sont_refusees(): void
    {
        $chapter = $this->makeChapter();
        $storage = app(PageStorage::class);

        foreach (['gif', 'php', 'svg', ''] as $extension) {
            try {
                $storage->newPagePath($chapter, $extension);
                $this->fail("L'extension « {$extension} » aurait dû être refusée.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_le_chemin_de_la_miniature_se_deduit_de_celui_de_la_page(): void
    {
        $storage = app(PageStorage::class);

        $this->assertSame(
            'users/1/works/2/chapters/3/thumbs/abc.jpg',
            $storage->thumbnailPath('users/1/works/2/chapters/3/pages/abc.png')
        );
    }

    public function test_la_suppression_hors_de_l_arborescence_users_est_refusee(): void
    {
        $storage = app(PageStorage::class);

        foreach (['', '..', 'autre/dossier', 'users/1/../../x'] as $path) {
            try {
                $storage->deleteDirectory($path);
                $this->fail("Le chemin « {$path} » aurait dû être refusé.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}