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

class PageImagesTest extends TestCase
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

    private function imageUrl(Page $page, ?Chapter $chapter = null): string
    {
        $chapter ??= $this->chapter;

        return "/works/{$chapter->work_id}/chapters/{$chapter->id}/pages/{$page->id}/image";
    }

    public function test_le_proprietaire_recoit_l_image_avec_des_en_tetes_sures(): void
    {
        $page = $this->makeImagePage($this->chapter, 1, 'png', 10);

        $response = $this->actingAs($this->user)->get($this->imageUrl($page));

        $response->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertSame($this->disk()->get($page->path), $response->streamedContent());
    }

    public function test_un_autre_utilisateur_ne_peut_pas_voir_l_image(): void
    {
        $page = $this->makeImagePage($this->chapter, 1, 'png', 10);

        $this->actingAs(User::factory()->create())
            ->get($this->imageUrl($page))
            ->assertForbidden();
    }

    public function test_un_visiteur_non_connecte_est_redirige(): void
    {
        $page = $this->makeImagePage($this->chapter, 1, 'png', 10);

        $this->get($this->imageUrl($page))->assertRedirect('/connexion');
    }

    public function test_une_page_d_un_autre_chapitre_donne_404(): void
    {
        $autreChapitre = $this->makeChapter($this->work, 2);
        $etrangere = $this->makeImagePage($autreChapitre, 1, 'png', 10);

        $this->actingAs($this->user)
            ->get($this->imageUrl($etrangere, $this->chapter))
            ->assertNotFound();
    }

    public function test_un_fichier_manquant_donne_404(): void
    {
        $page = $this->makeImagePage($this->chapter, 1, 'png', 10);
        $this->disk()->delete($page->path);

        $this->actingAs($this->user)->get($this->imageUrl($page))->assertNotFound();
    }

       public function test_aucune_url_publique_ne_donne_acces_au_stockage(): void
    {
        $page = $this->makeImagePage($this->chapter, 1, 'png', 10);

        foreach (['/storage/'.$page->path, '/'.$page->path] as $url) {
            $response = $this->get($url);

            // Refusé (403) ou introuvable (404), mais jamais servi.
            $this->assertContains($response->getStatusCode(), [403, 404], $url);
        }
    }
}