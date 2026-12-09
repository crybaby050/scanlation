<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\User;
use App\Models\Work;
use App\Services\Storage\PageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class PageIndexTest extends TestCase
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

    private function url(?Chapter $chapter = null): string
    {
        $chapter ??= $this->chapter;

        return "/works/{$chapter->work_id}/chapters/{$chapter->id}/pages";
    }

    public function test_un_visiteur_non_connecte_est_redirige(): void
    {
        $this->get($this->url())->assertRedirect('/connexion');
    }

    public function test_un_autre_utilisateur_n_a_pas_acces_a_la_page(): void
    {
        $this->actingAs(User::factory()->create())->get($this->url())->assertForbidden();
    }

    public function test_un_chapitre_qui_n_appartient_pas_a_l_oeuvre_de_l_url_donne_404(): void
    {
        $autreOeuvre = $this->makeWork($this->user, 'Autre oeuvre');

        $this->actingAs($this->user)
            ->get("/works/{$autreOeuvre->id}/chapters/{$this->chapter->id}/pages")
            ->assertNotFound();
    }

    public function test_un_chapitre_vide_propose_l_import_et_annonce_l_absence_de_pages(): void
    {
        $this->actingAs($this->user)->get($this->url())
            ->assertOk()
            ->assertSee('Aucune page pour le moment')
            ->assertSee('Importer des images')
            ->assertSee('id="import-form"', false)
            ->assertSee('id="drop-zone"', false);
    }

    public function test_la_grille_affiche_les_pages_avec_miniatures_et_liens(): void
    {
        $a = $this->makeImagePage($this->chapter, 1, 'png', 10, 800, 1200);
        $b = $this->makeImagePage($this->chapter, 2, 'jpg', 50, 800, 1200);

        $response = $this->actingAs($this->user)->get($this->url())->assertOk();

        $response->assertSee('Page 1')
            ->assertSee('Page 2')
            ->assertSee('page-1.png')
            ->assertSee('page-2.jpg')
            ->assertSee('data-id="'.$a->id.'"', false)
            ->assertSee('data-id="'.$b->id.'"', false)
            ->assertSee('/pages/'.$a->id.'/thumbnail', false)
            ->assertSee('/pages/'.$a->id.'/image', false)
            ->assertSee('data-editable="1"', false)
            ->assertSee('id="toggle-reading"', false)
            ->assertSee('data-move="up"', false);
    }

    public function test_les_pages_sont_affichees_dans_l_ordre_de_lecture(): void
    {
        // Créées dans l'ordre inverse de leur position.
        $this->makeImagePage($this->chapter, 2, 'png', 50);
        $this->makeImagePage($this->chapter, 1, 'png', 10);

        $this->actingAs($this->user)->get($this->url())
            ->assertOk()
            ->assertSeeInOrder(['page-1.png', 'page-2.png']);
    }

    public function test_les_doublons_possibles_sont_signales(): void
    {
        // Même teinte = même contenu = même empreinte.
        $this->makeImagePage($this->chapter, 1, 'png', 10);
        $this->makeImagePage($this->chapter, 2, 'png', 10);

        $this->actingAs($this->user)->get($this->url())->assertOk()->assertSee('Doublon possible');

        $autre = $this->makeChapter($this->work, 2);
        $this->makeImagePage($autre, 1, 'png', 10);
        $this->makeImagePage($autre, 2, 'png', 90);

        $this->actingAs($this->user)->get($this->url($autre))->assertOk()->assertDontSee('Doublon possible');
    }

    public function test_un_chapitre_non_modifiable_masque_les_commandes_de_modification(): void
    {
        $this->makeImagePage($this->chapter, 1, 'png', 10);
        $this->chapter->syncStatusWithPages();
        config(['scanlation.pages_editable_statuses' => ['created']]);

        $this->actingAs($this->user)->get($this->url())
            ->assertOk()
            ->assertSee('ne peuvent plus être modifiées')
            ->assertSee('data-editable="0"', false)
            ->assertDontSee('id="import-form"', false)
            ->assertDontSee('data-move=', false)
            ->assertDontSee('pages-reorder.js', false);
    }

    public function test_le_rapport_d_import_en_session_est_affiche(): void
    {
        $report = [
            'imported' => [],
            'skipped' => [['name' => 'anim.gif', 'reason' => 'Format non pris en charge']],
            'imported_count' => 2,
            'skipped_count' => 1,
        ];

        $this->withSession(['import_report' => $report])
            ->actingAs($this->user)
            ->get($this->url())
            ->assertOk()
            ->assertSee('anim.gif')
            ->assertSee('Format non pris en charge');
    }

    public function test_la_page_contient_le_jeton_csrf_et_les_scripts(): void
    {
        $this->makeImagePage($this->chapter, 1, 'png', 10);

        $this->actingAs($this->user)->get($this->url())
            ->assertOk()
            ->assertSee('name="csrf-token"', false)
            ->assertSee('js/pages-upload.js', false)
            ->assertSee('js/pages-reorder.js', false)
            ->assertSee('js/pages-view.js', false);
    }

    public function test_la_page_de_l_oeuvre_propose_un_lien_vers_les_pages_avec_leur_nombre(): void
    {
        $this->makeImagePage($this->chapter, 1, 'png', 10);
        $this->makeImagePage($this->chapter, 2, 'png', 50);

        $this->actingAs($this->user)->get("/works/{$this->work->id}")
            ->assertOk()
            ->assertSee('Pages (2)')
            ->assertSee($this->url(), false);
    }
}