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
use Tests\Concerns\BuildsZip;
use Tests\TestCase;

class ZipImportTest extends TestCase
{
    use BuildsLibrary, BuildsZip, RefreshDatabase;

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

    private function pagesUrl(?Chapter $chapter = null): string
    {
        $chapter ??= $this->chapter;

        return "/works/{$chapter->work_id}/chapters/{$chapter->id}/pages";
    }

    private function importZip(string $bytes, array $extra = [], string $name = 'chapitre.zip')
    {
        return $this->actingAs($this->user)
            ->withHeaders(['Accept' => 'application/json'])
            ->post($this->pagesUrl().'/zip', ['archive' => UploadedFile::fake()->createWithContent($name, $bytes)] + $extra);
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

    public function test_import_d_une_archive_avec_plusieurs_formats(): void
    {
        $zip = $this->zipBytes([
            'a.jpg' => $this->imageBytes('jpg', 20, 20, 10),
            'b.png' => $this->imageBytes('png', 20, 20, 50),
            'c.webp' => $this->imageBytes('webp', 20, 20, 90),
        ]);

        $this->importZip($zip)
            ->assertOk()
            ->assertJsonPath('imported_count', 3)
            ->assertJsonPath('skipped_count', 0);

        $pages = $this->chapter->pages()->get();

        $this->assertSame([1, 2, 3], $pages->pluck('position')->all());
        $this->assertSame(['image/jpeg', 'image/png', 'image/webp'], $pages->pluck('mime_type')->all());

        foreach ($pages as $page) {
            $this->disk()->assertExists($page->path);
        }

        $this->assertSame(ChapterStatus::Imported, $this->chapter->fresh()->status);
    }

    public function test_les_images_sont_triees_dans_l_ordre_naturel_des_noms(): void
    {
        $zip = $this->zipBytes([
            'page10.png' => $this->imageBytes('png', 20, 20, 10),
            'page2.png' => $this->imageBytes('png', 20, 20, 50),
            'page1.png' => $this->imageBytes('png', 20, 20, 90),
        ]);

        $this->importZip($zip)->assertOk();

        $this->assertSame(
            ['page1.png', 'page2.png', 'page10.png'],
            $this->chapter->pages()->pluck('original_name')->all()
        );
    }

    public function test_le_tri_naturel_s_applique_au_chemin_complet(): void
    {
        $zip = $this->zipBytes([
            'b/002.png' => $this->imageBytes('png', 20, 20, 10),
            'b/010.png' => $this->imageBytes('png', 20, 20, 50),
            'a/100.png' => $this->imageBytes('png', 20, 20, 90),
        ]);

        $this->importZip($zip)->assertOk();

        $this->assertSame(
            ['100.png', '002.png', '010.png'],
            $this->chapter->pages()->pluck('original_name')->all()
        );
    }

    public function test_les_dossiers_et_fichiers_systeme_sont_ignores_sans_bruit(): void
    {
        $zip = $this->zipBytes([
            'chapitre/' => '',
            '__MACOSX/._a.png' => 'x',
            '.DS_Store' => 'x',
            'Thumbs.db' => 'x',
            'a.png' => $this->imageBytes('png', 20, 20, 10),
        ]);

        $this->importZip($zip)
            ->assertOk()
            ->assertJsonPath('imported_count', 1)
            ->assertJsonPath('skipped_count', 0);
    }

    public function test_les_fichiers_qui_ne_sont_pas_des_images_sont_signales(): void
    {
        $zip = $this->zipBytes([
            'notes.txt' => 'bonjour',
            'autre.zip' => 'PK',
            'a.png' => $this->imageBytes('png', 20, 20, 10),
        ]);

        $response = $this->importZip($zip);

        $response->assertOk()->assertJsonPath('imported_count', 1)->assertJsonPath('skipped_count', 2);
        $this->assertStringContainsString('Extension non prise en charge', $response->json('skipped.0.reason'));
        $this->assertStringContainsString('Extension non prise en charge', $response->json('skipped.1.reason'));
    }

    public function test_une_fausse_image_est_signalee_sans_bloquer_les_autres(): void
    {
        $zip = $this->zipBytes([
            'fausse.png' => 'ceci n\'est pas une image',
            'ok.png' => $this->imageBytes('png', 20, 20, 10),
        ]);

        $response = $this->importZip($zip);

        $response->assertOk()->assertJsonPath('imported_count', 1)->assertJsonPath('skipped_count', 1);
        $this->assertStringContainsString('Format non pris en charge', $response->json('skipped.0.reason'));
    }

    public function test_une_entree_trop_lourde_est_ignoree(): void
    {
        config(['scanlation.import.max_image_kb' => 1]);

        $zip = $this->zipBytes([
            'lourde.png' => $this->imageBytes('png', 20, 20, 10).str_repeat('x', 3000),
            'petite.png' => $this->imageBytes('png', 10, 10, 30),
        ]);

        $response = $this->importZip($zip);

        $response->assertOk()->assertJsonPath('imported_count', 1)->assertJsonPath('skipped_count', 1);
        $this->assertStringContainsString('trop volumineux', $response->json('skipped.0.reason'));
    }

    public function test_les_pages_sont_ajoutees_a_la_suite_des_pages_existantes(): void
    {
        $this->makeImagePage($this->chapter, 1, 'png', 10);
        $this->makeImagePage($this->chapter, 2, 'png', 20);

        $zip = $this->zipBytes([
            'a.png' => $this->imageBytes('png', 20, 20, 30),
            'b.png' => $this->imageBytes('png', 20, 20, 40),
        ]);

        $this->importZip($zip)->assertOk();

        $this->assertSame([1, 2, 3, 4], $this->chapter->pages()->pluck('position')->all());
        $this->assertSame(['a.png', 'b.png'], $this->chapter->pages()->get()->slice(2)->pluck('original_name')->values()->all());
    }

    public function test_les_doublons_sont_ignores_puis_acceptes_avec_l_option(): void
    {
        $zip = $this->zipBytes([
            'a.png' => $this->imageBytes('png', 20, 20, 10),
            'copie.png' => $this->imageBytes('png', 20, 20, 10),
        ]);

        $response = $this->importZip($zip);

        $response->assertOk()->assertJsonPath('imported_count', 1)->assertJsonPath('skipped_count', 1);
        $this->assertStringContainsString('Doublon', $response->json('skipped.0.reason'));

        $this->importZip($zip, ['allow_duplicates' => '1'])->assertOk()->assertJsonPath('imported_count', 2);
        $this->assertSame(3, Page::count());
    }

    public function test_une_archive_sans_image_utilisable_ne_cree_aucune_page(): void
    {
        $this->importZip($this->zipBytes(['notes.txt' => 'bonjour']))
            ->assertOk()
            ->assertJsonPath('imported_count', 0)
            ->assertJsonPath('skipped_count', 1);

        $this->assertSame(0, Page::count());
        $this->assertSame(ChapterStatus::Created, $this->chapter->fresh()->status);
    }

    public function test_une_archive_ne_contenant_que_des_fichiers_systeme_est_refusee(): void
    {
        $response = $this->importZip($this->zipBytes(['.DS_Store' => 'x', 'Thumbs.db' => 'x']));

        $response->assertStatus(422);
        $this->assertStringContainsString('Aucune image', $response->json('message'));
    }

    public function test_aucun_dossier_temporaire_ne_subsiste_apres_un_succes_ni_apres_un_rejet(): void
    {
        $this->importZip($this->zipBytes(['a.png' => $this->imageBytes('png', 20, 20, 10)]))->assertOk();
        $this->assertSame([], $this->stagingDirectories());

        $this->importZip($this->zipBytes(['bombe.png' => str_repeat("\0", 3 * 1024 * 1024)]))->assertStatus(422);
        $this->assertSame([], $this->stagingDirectories());
    }

    public function test_une_erreur_technique_apres_un_deplacement_annule_tout(): void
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

        $zip = $this->zipBytes([
            'a.png' => $this->imageBytes('png', 20, 20, 10),
            'b.png' => $this->imageBytes('png', 20, 20, 50),
        ]);

        $this->importZip($zip)->assertStatus(500);

        $this->assertSame(0, Page::count());
        $this->assertSame([], $this->storedPageFiles());
        $this->assertSame([], $this->stagingDirectories());
        $this->assertSame(ChapterStatus::Created, $this->chapter->fresh()->status);
    }

    public function test_une_requete_sans_archive_est_refusee(): void
    {
        $this->actingAs($this->user)
            ->withHeaders(['Accept' => 'application/json'])
            ->post($this->pagesUrl().'/zip', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('archive');
    }

    public function test_une_archive_trop_grosse_est_refusee(): void
    {
        config(['scanlation.import.zip.max_archive_mb' => 0]);

        $this->importZip($this->zipBytes(['a.png' => $this->imageBytes('png', 20, 20, 10)]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('archive');

        $this->assertSame(0, Page::count());
    }

    public function test_un_fichier_qui_n_est_pas_une_archive_est_refuse(): void
    {
        $this->importZip('ceci n\'est pas une archive')->assertStatus(422);

        $this->assertSame(0, Page::count());
        $this->assertSame([], $this->stagingDirectories());
    }

    public function test_la_page_du_chapitre_propose_l_import_zip_seulement_si_modifiable(): void
    {
        $this->actingAs($this->user)->get($this->pagesUrl())
            ->assertOk()
            ->assertSee('id="zip-form"', false)
            ->assertSee('js/pages-zip.js', false);

        $this->makeImagePage($this->chapter, 1, 'png', 10);
        $this->chapter->syncStatusWithPages();
        config(['scanlation.pages_editable_statuses' => ['created']]);

        $this->actingAs($this->user)->get($this->pagesUrl())
            ->assertOk()
            ->assertDontSee('id="zip-form"', false);
    }

    public function test_un_autre_utilisateur_ne_peut_pas_importer_d_archive(): void
    {
        $this->actingAs(User::factory()->create())
            ->withHeaders(['Accept' => 'application/json'])
            ->post($this->pagesUrl().'/zip', [
                'archive' => UploadedFile::fake()->createWithContent('a.zip', $this->zipBytes(['a.png' => $this->imageBytes('png', 20, 20, 10)])),
            ])
            ->assertForbidden();

        $this->assertSame(0, Page::count());
    }

    public function test_un_visiteur_non_connecte_est_redirige(): void
    {
        $this->post($this->pagesUrl().'/zip', [
            'archive' => UploadedFile::fake()->createWithContent('a.zip', $this->zipBytes(['a.png' => $this->imageBytes('png', 20, 20, 10)])),
        ])->assertRedirect('/connexion');
    }

    public function test_un_chapitre_qui_n_appartient_pas_a_l_oeuvre_de_l_url_donne_404(): void
    {
        $autreOeuvre = $this->makeWork($this->user, 'Autre oeuvre');

        $this->actingAs($this->user)
            ->withHeaders(['Accept' => 'application/json'])
            ->post("/works/{$autreOeuvre->id}/chapters/{$this->chapter->id}/pages/zip", [
                'archive' => UploadedFile::fake()->createWithContent('a.zip', $this->zipBytes(['a.png' => $this->imageBytes('png', 20, 20, 10)])),
            ])
            ->assertNotFound();
    }

    public function test_un_chapitre_dont_les_pages_ne_sont_plus_modifiables_refuse_l_archive(): void
    {
        $this->chapter->status = ChapterStatus::Imported;
        $this->chapter->save();
        config(['scanlation.pages_editable_statuses' => ['created']]);

        $this->importZip($this->zipBytes(['a.png' => $this->imageBytes('png', 20, 20, 10)]))->assertStatus(409);

        $this->assertSame(0, Page::count());
        $this->assertSame([], $this->stagingDirectories());
    }
}