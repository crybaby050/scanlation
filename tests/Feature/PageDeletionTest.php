<?php

namespace Tests\Feature;

use App\Services\Storage\PageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class PageDeletionTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PageStorage::DISK);
    }

    private function thumb(string $pagePath): string
    {
        return app(PageStorage::class)->thumbnailPath($pagePath);
    }

    public function test_supprimer_une_page_supprime_son_image_et_sa_miniature_seulement(): void
    {
        $chapter = $this->makeChapter();
        $keep = $this->makePage($chapter, 1);
        $drop = $this->makePage($chapter, 2);

        $drop->delete();

        $this->disk()->assertMissing($drop->path);
        $this->disk()->assertMissing($this->thumb($drop->path));
        $this->disk()->assertExists($keep->path);
        $this->disk()->assertExists($this->thumb($keep->path));
    }

    public function test_supprimer_un_chapitre_supprime_ses_fichiers_et_pas_ceux_des_autres(): void
    {
        $work = $this->makeWork();
        $chapterA = $this->makeChapter($work, 1);
        $chapterB = $this->makeChapter($work, 2);
        $pageA = $this->makePage($chapterA);
        $pageB = $this->makePage($chapterB);

        $chapterA->delete();

        $this->disk()->assertMissing($pageA->path);
        $this->disk()->assertMissing($this->thumb($pageA->path));
        $this->disk()->assertExists($pageB->path);
        $this->assertDatabaseCount('pages', 1);
    }

    public function test_supprimer_une_oeuvre_supprime_tous_ses_fichiers_et_pas_ceux_des_autres(): void
    {
        $workA = $this->makeWork(null, 'Oeuvre A');
        $workB = $this->makeWork(null, 'Oeuvre B');
        $pageA1 = $this->makePage($this->makeChapter($workA, 1));
        $pageA2 = $this->makePage($this->makeChapter($workA, 2));
        $pageB = $this->makePage($this->makeChapter($workB, 1));

        $workA->delete();

        $this->disk()->assertMissing($pageA1->path);
        $this->disk()->assertMissing($pageA2->path);
        $this->disk()->assertMissing($this->thumb($pageA2->path));
        $this->disk()->assertExists($pageB->path);
        $this->assertDatabaseCount('pages', 1);
    }

    public function test_la_suppression_passe_aussi_par_les_routes_de_la_phase_1(): void
    {
        $work = $this->makeWork();
        $user = $work->user;
        $chapter = $this->makeChapter($work);
        $page = $this->makePage($chapter);

        $this->actingAs($user)
            ->delete("/works/{$work->id}/chapters/{$chapter->id}")
            ->assertRedirect("/works/{$work->id}");

        $this->disk()->assertMissing($page->path);

        $chapter2 = $this->makeChapter($work, 2);
        $page2 = $this->makePage($chapter2);

        $this->actingAs($user)->delete("/works/{$work->id}")->assertRedirect('/');

        $this->disk()->assertMissing($page2->path);
    }

    public function test_une_transaction_annulee_ne_supprime_aucun_fichier(): void
    {
        $chapter = $this->makeChapter();
        $page = $this->makePage($chapter);

        try {
            DB::transaction(function () use ($chapter) {
                $chapter->delete();

                throw new RuntimeException('échec simulé');
            });
        } catch (RuntimeException) {
            // attendu
        }

        $this->assertDatabaseHas('chapters', ['id' => $chapter->id]);
        $this->disk()->assertExists($page->path);
    }

    public function test_les_fichiers_ne_sont_supprimes_qu_apres_la_validation(): void
    {
        $chapter = $this->makeChapter();
        $page = $this->makePage($chapter);

        DB::transaction(function () use ($chapter, $page) {
            $chapter->delete();

            $this->disk()->assertExists($page->path);
        });

        $this->disk()->assertMissing($page->path);
    }
}