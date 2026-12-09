<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Page;
use App\Models\User;
use App\Models\Work;
use App\Services\Storage\PageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class PageThumbnailTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    private User $user;

    private Work $work;

    private Chapter $chapter;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PageStorage::DISK);

        $this->user = User::factory()->create();
        $this->work = $this->makeWork($this->user);
        $this->chapter = $this->makeChapter($this->work);
    }

    private function thumbUrl(Page $page, ?Chapter $chapter = null): string
    {
        $chapter ??= $this->chapter;

        return "/works/{$chapter->work_id}/chapters/{$chapter->id}/pages/{$page->id}/thumbnail";
    }

    public function test_le_proprietaire_recoit_une_miniature_jpeg_de_400_px(): void
    {
        $page = $this->makeImagePage($this->chapter, 1, 'png', 10, 800, 1200);

        $response = $this->actingAs($this->user)->get($this->thumbUrl($page));

        $response->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $info = getimagesizefromstring($response->streamedContent());
        $this->assertSame(400, $info[0]);
        $this->assertSame(600, $info[1]);
        $this->assertSame(IMAGETYPE_JPEG, $info[2]);

        $this->disk()->assertExists(app(PageStorage::class)->thumbnailPath($page->path));
    }

    public function test_une_miniature_existante_est_reutilisee(): void
    {
        $page = $this->makeImagePage($this->chapter, 1, 'png', 10, 800, 1200);
        $thumbnailPath = app(PageStorage::class)->thumbnailPath($page->path);

        $this->actingAs($this->user)->get($this->thumbUrl($page))->assertOk();

        $this->disk()->put($thumbnailPath, 'sentinelle');

        $response = $this->actingAs($this->user)->get($this->thumbUrl($page));

        $response->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame('sentinelle', $response->streamedContent());
    }

    public function test_l_original_est_servi_quand_la_miniature_n_est_pas_sure(): void
    {
        config(['scanlation.thumbnail.max_memory_mb' => 0]);

        $page = $this->makeImagePage($this->chapter, 1, 'png', 10, 800, 1200);

        $response = $this->actingAs($this->user)->get($this->thumbUrl($page));

        $response->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame($this->disk()->get($page->path), $response->streamedContent());
        $this->disk()->assertMissing(app(PageStorage::class)->thumbnailPath($page->path));
    }

    public function test_un_autre_utilisateur_ne_peut_pas_voir_la_miniature(): void
    {
        $page = $this->makeImagePage($this->chapter, 1, 'png', 10);

        $this->actingAs(User::factory()->create())
            ->get($this->thumbUrl($page))
            ->assertForbidden();
    }

    public function test_un_visiteur_non_connecte_est_redirige(): void
    {
        $page = $this->makeImagePage($this->chapter, 1, 'png', 10);

        $this->get($this->thumbUrl($page))->assertRedirect('/connexion');
    }

    public function test_une_page_d_un_autre_chapitre_donne_404(): void
    {
        $autreChapitre = $this->makeChapter($this->work, 2);
        $etrangere = $this->makeImagePage($autreChapitre, 1, 'png', 10);

        $this->actingAs($this->user)
            ->get($this->thumbUrl($etrangere, $this->chapter))
            ->assertNotFound();
    }

    public function test_un_fichier_original_manquant_donne_404(): void
    {
        $page = $this->makeImagePage($this->chapter, 1, 'png', 10);
        $this->disk()->delete($page->path);

        $this->actingAs($this->user)->get($this->thumbUrl($page))->assertNotFound();
    }
}