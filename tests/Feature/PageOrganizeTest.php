<?php

namespace Tests\Feature;

use App\Enums\ChapterStatus;
use App\Models\Chapter;
use App\Models\Page;
use App\Models\User;
use App\Models\Work;
use App\Services\Pages\PageOrganizer;
use App\Services\Storage\PageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class PageOrganizeTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    private User $user;

    private Work $work;

    private Chapter $chapter;

    /** @var array<int, Page> */
    private array $pages;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PageStorage::DISK);

        $this->user = User::factory()->create();
        $this->work = $this->makeWork($this->user);
        $this->chapter = $this->makeChapter($this->work);

        $this->pages = [
            $this->makeImagePage($this->chapter, 1, 'png', 10),
            $this->makeImagePage($this->chapter, 2, 'png', 50),
            $this->makeImagePage($this->chapter, 3, 'png', 90),
        ];

        $this->chapter->syncStatusWithPages();
    }

    private function base(?Chapter $chapter = null): string
    {
        $chapter ??= $this->chapter;

        return "/works/{$chapter->work_id}/chapters/{$chapter->id}/pages";
    }

    /** @return array<int, int> */
    private function currentOrder(): array
    {
        return $this->chapter->pages()->pluck('id')->all();
    }

    public function test_supprimer_une_page_ferme_le_trou_et_supprime_le_fichier(): void
    {
        $removed = $this->pages[1];

        $this->actingAs($this->user)
            ->deleteJson($this->base().'/'.$removed->id)
            ->assertOk();

        $this->assertSame([$this->pages[0]->id, $this->pages[2]->id], $this->currentOrder());
        $this->assertSame([1, 2], $this->chapter->pages()->pluck('position')->all());
        $this->disk()->assertMissing($removed->path);
        $this->disk()->assertExists($this->pages[0]->path);
        $this->assertSame(ChapterStatus::Imported, $this->chapter->fresh()->status);
    }

    public function test_supprimer_la_derniere_page_ramene_le_chapitre_a_cree(): void
    {
        foreach ($this->pages as $page) {
            $this->actingAs($this->user)->deleteJson($this->base().'/'.$page->id)->assertOk();
        }

        $this->assertSame(0, Page::count());
        $this->assertSame(ChapterStatus::Created, $this->chapter->fresh()->status);
    }

    public function test_supprimer_via_un_formulaire_classique_redirige(): void
    {
        $this->actingAs($this->user)
            ->delete($this->base().'/'.$this->pages[0]->id)
            ->assertRedirect();

        $this->assertSame(2, Page::count());
    }

    public function test_reorganiser_les_pages(): void
    {
        $newOrder = [$this->pages[2]->id, $this->pages[0]->id, $this->pages[1]->id];

        $this->actingAs($this->user)
            ->putJson($this->base().'/order', ['order' => $newOrder])
            ->assertOk();

        $this->assertSame($newOrder, $this->currentOrder());
        $this->assertSame([1, 2, 3], $this->chapter->pages()->pluck('position')->all());
    }

    public function test_une_liste_incoherente_est_refusee_sans_rien_modifier(): void
    {
        $before = $this->currentOrder();
        $autreChapitre = $this->makeChapter($this->work, 2);
        $etrangere = $this->makeImagePage($autreChapitre, 1, 'png', 120);

        $invalides = [
            'page manquante' => [$this->pages[0]->id, $this->pages[1]->id],
            'identifiant en double' => [$this->pages[0]->id, $this->pages[0]->id, $this->pages[1]->id],
            'page d\'un autre chapitre' => [$this->pages[0]->id, $this->pages[1]->id, $etrangere->id],
            'page en trop' => [$this->pages[0]->id, $this->pages[1]->id, $this->pages[2]->id, $etrangere->id],
        ];

        foreach ($invalides as $label => $order) {
            $this->actingAs($this->user)
                ->putJson($this->base().'/order', ['order' => $order])
                ->assertStatus(409);

            $this->assertSame($before, $this->currentOrder(), $label);
        }
    }

    public function test_une_requete_sans_ordre_est_refusee(): void
    {
        $this->actingAs($this->user)
            ->putJson($this->base().'/order', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('order');
    }

    public function test_les_modifications_sont_refusees_quand_le_chapitre_n_est_plus_modifiable(): void
    {
        config(['scanlation.pages_editable_statuses' => ['created']]);

        $before = $this->currentOrder();

        $this->actingAs($this->user)
            ->deleteJson($this->base().'/'.$this->pages[0]->id)
            ->assertStatus(409);

        $this->actingAs($this->user)
            ->putJson($this->base().'/order', ['order' => array_reverse($before)])
            ->assertStatus(409);

        $this->assertSame($before, $this->currentOrder());
        $this->disk()->assertExists($this->pages[0]->path);
    }

    public function test_un_autre_utilisateur_ne_peut_ni_supprimer_ni_reorganiser(): void
    {
        $intrus = User::factory()->create();
        $before = $this->currentOrder();

        $this->actingAs($intrus)->deleteJson($this->base().'/'.$this->pages[0]->id)->assertForbidden();
        $this->actingAs($intrus)->putJson($this->base().'/order', ['order' => array_reverse($before)])->assertForbidden();

        $this->assertSame($before, $this->currentOrder());
        $this->disk()->assertExists($this->pages[0]->path);
    }

    public function test_une_page_d_un_autre_chapitre_donne_404(): void
    {
        $autreChapitre = $this->makeChapter($this->work, 2);
        $etrangere = $this->makeImagePage($autreChapitre, 1, 'png', 120);

        $this->actingAs($this->user)
            ->deleteJson($this->base().'/'.$etrangere->id)
            ->assertNotFound();

        $this->assertSame(1, $autreChapitre->pages()->count());
    }

    public function test_le_chapitre_est_verrouille_avant_toute_lecture_des_pages(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        app(PageOrganizer::class)->deletePage($this->chapter, $this->pages[0]);

        $queries = array_map(fn (array $q) => strtolower($q['query']), DB::getQueryLog());
        DB::disableQueryLog();

        $first = function (callable $test) use ($queries): ?int {
            foreach ($queries as $index => $sql) {
                if ($test($sql)) {
                    return $index;
                }
            }

            return null;
        };

        $timeout = $first(fn (string $sql) => str_contains($sql, 'lock_timeout'));
        $lock = $first(fn (string $sql) => str_contains($sql, 'for update'));
        $firstPagesQuery = $first(fn (string $sql) => str_contains($sql, '"pages"'));

        $this->assertNotNull($timeout, 'Le délai de verrou n\'est pas défini.');
        $this->assertNotNull($lock, 'Le chapitre n\'est pas verrouillé.');
        $this->assertNotNull($firstPagesQuery);
        $this->assertLessThan($lock, $timeout);
        $this->assertLessThan($firstPagesQuery, $lock);
    }
}