<?php

namespace Tests\Feature;

use App\Enums\ChapterStatus;
use App\Models\Chapter;
use App\Models\Page;
use App\Models\User;
use App\Models\Work;
use App\Services\Storage\PageStorage;
use App\Services\Storage\StagingArea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class PageImportTest extends TestCase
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

    private function url(?Chapter $chapter = null, ?Work $work = null): string
    {
        $chapter ??= $this->chapter;
        $work ??= $this->work;

        return "/works/{$work->id}/chapters/{$chapter->id}/pages";
    }

    private function import(array $files, array $extra = [])
    {
        return $this->actingAs($this->user)
            ->withHeaders(['Accept' => 'application/json'])
            ->post($this->url(), ['images' => $files] + $extra);
    }

    /** @return array<int, string> */
    private function stagingDirectories(): array
    {
        return array_filter(glob(StagingArea::root().'/*') ?: [], 'is_dir');
    }

    /** @return array<int, string> */
    private function storedPageFiles(): array
    {
        return array_values(array_filter(
            $this->disk()->allFiles(),
            fn (string $file) => str_starts_with($file, 'users/')
        ));
    }

    public function test_import_de_plusieurs_formats(): void
    {
        $response = $this->import([
            $this->uploadedImage('a.jpg', 'jpg', 10),
            $this->uploadedImage('b.png', 'png', 50),
            $this->uploadedImage('c.webp', 'webp', 90),
        ]);

        $response->assertOk()
            ->assertJsonPath('imported_count', 3)
            ->assertJsonPath('skipped_count', 0);

        $pages = $this->chapter->pages()->get();

        $this->assertSame([1, 2, 3], $pages->pluck('position')->all());
        $this->assertSame(['image/jpeg', 'image/png', 'image/webp'], $pages->pluck('mime_type')->all());
        $this->assertSame(['a.jpg', 'b.png', 'c.webp'], $pages->pluck('original_name')->all());

        foreach ($pages as $page) {
            $this->disk()->assertExists($page->path);
        }

        $this->assertSame(ChapterStatus::Imported, $this->chapter->fresh()->status);
    }

    public function test_l_extension_stockee_vient_du_contenu_et_non_du_nom(): void
    {
        $this->import([$this->uploadedImage('photo.jpg', 'png', 10)])->assertOk();

        $page = $this->chapter->pages()->first();

        $this->assertSame('image/png', $page->mime_type);
        $this->assertStringEndsWith('.png', $page->path);
    }

    public function test_les_pages_sont_ajoutees_a_la_suite_des_pages_existantes(): void
    {
        $this->makeImagePage($this->chapter, 1, 'png', 10);
        $this->makeImagePage($this->chapter, 2, 'png', 20);

        $this->import([$this->uploadedImage('nouvelle.png', 'png', 30)])->assertOk();

        $this->assertSame([1, 2, 3], $this->chapter->pages()->pluck('position')->all());
        $this->assertSame('nouvelle.png', $this->chapter->pages()->get()->last()->original_name);
    }

    public function test_les_fichiers_invalides_sont_signales_un_par_un_sans_bloquer_les_autres(): void
    {
        $response = $this->import([
            $this->uploadedImage('valide.png', 'png', 30),
            UploadedFile::fake()->createWithContent('notes.jpg', 'ceci n\'est pas une image'),
            $this->uploadedImage('anim.gif', 'gif', 40),
        ]);

        $response->assertOk()
            ->assertJsonPath('imported_count', 1)
            ->assertJsonPath('skipped_count', 2)
            ->assertJsonPath('skipped.0.name', 'notes.jpg')
            ->assertJsonPath('skipped.1.name', 'anim.gif');

        $this->assertStringContainsString('Format non pris en charge', $response->json('skipped.0.reason'));
        $this->assertSame(1, Page::count());
    }

    public function test_un_fichier_deja_importe_est_ignore_comme_doublon(): void
    {
        $this->import([$this->uploadedImage('a.png', 'png', 10)])->assertOk();

        $response = $this->import([$this->uploadedImage('a-bis.png', 'png', 10)]);

        $response->assertOk()->assertJsonPath('imported_count', 0)->assertJsonPath('skipped_count', 1);
        $this->assertStringContainsString('identique à la page 1', $response->json('skipped.0.reason'));
        $this->assertSame(1, Page::count());
    }

    public function test_un_doublon_dans_le_meme_lot_est_ignore(): void
    {
        $response = $this->import([
            $this->uploadedImage('a.png', 'png', 10),
            $this->uploadedImage('copie.png', 'png', 10),
        ]);

        $response->assertOk()->assertJsonPath('imported_count', 1)->assertJsonPath('skipped_count', 1);
    }

    public function test_les_doublons_sont_acceptes_quand_l_option_est_cochee(): void
    {
        $response = $this->import([
            $this->uploadedImage('a.png', 'png', 10),
            $this->uploadedImage('copie.png', 'png', 10),
        ], ['allow_duplicates' => '1']);

        $response->assertOk()->assertJsonPath('imported_count', 2);
        $this->assertSame([1, 2], $this->chapter->pages()->pluck('position')->all());
    }

    public function test_la_limite_de_pages_par_chapitre_est_respectee(): void
    {
        config(['scanlation.import.max_pages_per_chapter' => 2]);

        $response = $this->import([
            $this->uploadedImage('a.png', 'png', 10),
            $this->uploadedImage('b.png', 'png', 50),
            $this->uploadedImage('c.png', 'png', 90),
        ]);

        $response->assertOk()->assertJsonPath('imported_count', 2)->assertJsonPath('skipped_count', 1);
        $this->assertStringContainsString('Limite de 2 pages', $response->json('skipped.0.reason'));
        $this->assertSame(2, Page::count());
    }

    public function test_une_image_trop_lourde_est_ignoree(): void
    {
        config(['scanlation.import.max_image_kb' => 1]);

        $lourde = UploadedFile::fake()->createWithContent('lourde.png', $this->imageBytes('png').str_repeat('x', 2048));

        $response = $this->import([$lourde]);

        $response->assertOk()->assertJsonPath('imported_count', 0)->assertJsonPath('skipped_count', 1);
        $this->assertStringContainsString('trop volumineux', $response->json('skipped.0.reason'));
    }

    public function test_un_chapitre_dont_les_pages_ne_sont_plus_modifiables_refuse_l_import(): void
    {
        $this->chapter->status = ChapterStatus::Imported;
        $this->chapter->save();
        config(['scanlation.pages_editable_statuses' => ['created']]);

        $response = $this->import([$this->uploadedImage('a.png', 'png', 10)]);

        $response->assertStatus(409);
        $this->assertSame(0, Page::count());
        $this->assertSame([], $this->storedPageFiles());
        $this->assertSame([], $this->stagingDirectories());
    }

    public function test_aucun_dossier_temporaire_ne_subsiste_apres_un_import(): void
    {
        $this->import([$this->uploadedImage('a.png', 'png', 10)])->assertOk();
        $this->assertSame([], $this->stagingDirectories());

        $this->import([UploadedFile::fake()->createWithContent('x.jpg', 'faux')])->assertOk();
        $this->assertSame([], $this->stagingDirectories());
    }

    public function test_une_erreur_technique_apres_un_deplacement_annule_tout_et_supprime_les_fichiers(): void
    {
        $this->app->instance(PageStorage::class, new class extends PageStorage
        {
            private int $calls = 0;

            public function moveIntoPlace(string $absoluteSource, string $relativeTarget): void
            {
                if (++$this->calls === 2) {
                    throw new RuntimeException('disque plein simulé');
                }

                parent::moveIntoPlace($absoluteSource, $relativeTarget);
            }
        });

        $response = $this->import([
            $this->uploadedImage('a.png', 'png', 10),
            $this->uploadedImage('b.png', 'png', 50),
        ]);

        $response->assertStatus(500);
        $this->assertSame(0, Page::count());
        $this->assertSame([], $this->storedPageFiles());
        $this->assertSame([], $this->stagingDirectories());
        $this->assertSame(ChapterStatus::Created, $this->chapter->fresh()->status);
    }

    public function test_une_requete_sans_image_est_refusee(): void
    {
        $this->actingAs($this->user)
            ->withHeaders(['Accept' => 'application/json'])
            ->post($this->url(), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('images');
    }

    public function test_un_autre_utilisateur_ne_peut_pas_importer(): void
    {
        $intrus = User::factory()->create();

        $this->actingAs($intrus)
            ->withHeaders(['Accept' => 'application/json'])
            ->post($this->url(), ['images' => [$this->uploadedImage('a.png', 'png', 10)]])
            ->assertForbidden();

        $this->assertSame(0, Page::count());
    }

    public function test_un_visiteur_non_connecte_est_redirige(): void
    {
        $this->post($this->url(), ['images' => [$this->uploadedImage('a.png', 'png', 10)]])
            ->assertRedirect('/connexion');
    }

    public function test_un_chapitre_qui_n_appartient_pas_a_l_oeuvre_de_l_url_donne_404(): void
    {
        $autreOeuvre = $this->makeWork($this->user, 'Autre oeuvre');

        $this->actingAs($this->user)
            ->withHeaders(['Accept' => 'application/json'])
            ->post($this->url($this->chapter, $autreOeuvre), ['images' => [$this->uploadedImage('a.png', 'png', 10)]])
            ->assertNotFound();
    }
}