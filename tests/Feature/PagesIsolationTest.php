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

class PagesIsolationTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    private User $owner;

    private User $intruder;

    private Work $work;

    private Chapter $chapter;

    private Page $page;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PageStorage::DISK);

        $this->owner = User::factory()->create();
        $this->intruder = User::factory()->create();
        $this->work = $this->makeWork($this->owner);
        $this->chapter = $this->makeChapter($this->work);
        $this->page = $this->makeImagePage($this->chapter, 1, 'png', 10, 40, 60);
    }

    /**
     * Toutes les routes liées à une œuvre, avec leur méthode HTTP.
     *
     * @return array<string, array{0: string, 1: string, 2: bool}> libellé => [méthode, adresse, lecture seule]
     */
    private function routes(): array
    {
        $w = $this->work->id;
        $chapterBase = "/works/{$w}/chapters/{$this->chapter->id}";
        $p = $this->page->id;

        return [
            'oeuvre : afficher' => ['GET', "/works/{$w}", true],
            'oeuvre : formulaire de modification' => ['GET', "/works/{$w}/edit", true],
            'oeuvre : modifier' => ['PUT', "/works/{$w}", false],
            'oeuvre : supprimer' => ['DELETE', "/works/{$w}", false],
            'chapitre : formulaire de création' => ['GET', "/works/{$w}/chapters/create", true],
            'chapitre : créer' => ['POST', "/works/{$w}/chapters", false],
            'chapitre : formulaire de modification' => ['GET', "{$chapterBase}/edit", true],
            'chapitre : modifier' => ['PUT', $chapterBase, false],
            'chapitre : supprimer' => ['DELETE', $chapterBase, false],
            'pages : liste' => ['GET', "{$chapterBase}/pages", true],
            'pages : importer des images' => ['POST', "{$chapterBase}/pages", false],
            'pages : importer un zip' => ['POST', "{$chapterBase}/pages/zip", false],
            'pages : réorganiser' => ['PUT', "{$chapterBase}/pages/order", false],
            'page : supprimer' => ['DELETE', "{$chapterBase}/pages/{$p}", false],
            'page : image' => ['GET', "{$chapterBase}/pages/{$p}/image", true],
            'page : miniature' => ['GET', "{$chapterBase}/pages/{$p}/thumbnail", true],
        ];
    }

    public function test_un_autre_utilisateur_est_refuse_sur_toutes_les_routes_et_rien_n_est_modifie(): void
    {
        foreach ($this->routes() as $label => [$method, $uri]) {
            $response = $this->actingAs($this->intruder)->json($method, $uri);

            $this->assertSame(403, $response->getStatusCode(), $label);
        }

        $this->assertSame(1, Work::count());
        $this->assertSame(1, Chapter::count());
        $this->assertSame(1, Page::count());
        $this->assertSame('Mon manhwa', $this->work->fresh()->title);
        $this->disk()->assertExists($this->page->path);
    }

    public function test_un_visiteur_non_connecte_est_refuse_sur_toutes_les_routes(): void
    {
        foreach ($this->routes() as $label => [$method, $uri]) {
            $this->assertSame(401, $this->json($method, $uri)->getStatusCode(), $label);
        }

        $this->assertSame(1, Page::count());
        $this->disk()->assertExists($this->page->path);
    }

    public function test_le_proprietaire_accede_a_toutes_les_routes_de_lecture(): void
    {
        foreach ($this->routes() as $label => [$method, $uri, $readOnly]) {
            if (! $readOnly) {
                continue;
            }

            $this->assertSame(200, $this->actingAs($this->owner)->json($method, $uri)->getStatusCode(), $label);
        }
    }

    public function test_le_tableau_de_bord_d_un_autre_utilisateur_ne_montre_pas_les_oeuvres_des_autres(): void
    {
        $this->actingAs($this->intruder)->get('/')
            ->assertOk()
            ->assertDontSee('Mon manhwa');

        $this->actingAs($this->owner)->get('/')
            ->assertOk()
            ->assertSee('Mon manhwa');
    }

    public function test_un_chapitre_d_une_autre_oeuvre_est_introuvable_meme_pour_un_utilisateur_connecte(): void
    {
        $intruderWork = $this->makeWork($this->intruder, 'Oeuvre de l\'intrus');
        $foreignChapter = "/works/{$intruderWork->id}/chapters/{$this->chapter->id}";

        $this->actingAs($this->intruder)->get("{$foreignChapter}/pages")->assertNotFound();
        $this->actingAs($this->intruder)->get("{$foreignChapter}/pages/{$this->page->id}/image")->assertNotFound();
    }
}