<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Services\Storage\PageStorage;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class PagesTableTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PageStorage::DISK);
    }

    public function test_les_pages_sont_supprimees_en_cascade_avec_leur_chapitre(): void
    {
        $chapter = $this->makeChapter();
        $this->makePage($chapter, 1);
        $this->makePage($chapter, 2);

        $chapter->delete();

        $this->assertDatabaseCount('pages', 0);
    }

    public function test_la_contrainte_d_unicite_n_est_pas_verifiee_a_l_insertion(): void
    {
        $chapter = $this->makeChapter();

        $this->makePage($chapter, 1);
        $this->makePage($chapter, 1);

        $this->assertSame(2, Page::count());
    }

    public function test_une_position_en_double_est_refusee_quand_la_contrainte_est_verifiee(): void
    {
        $chapter = $this->makeChapter();
        $this->makePage($chapter, 1);

        $refused = false;

        try {
            DB::transaction(function () use ($chapter) {
                $this->makePage($chapter, 1);

                // Force la vérification des contraintes différées, comme le ferait le COMMIT.
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
        } catch (QueryException) {
            $refused = true;
        }

        $this->assertTrue($refused);
    }

    public function test_la_contrainte_differee_autorise_l_echange_de_deux_positions(): void
    {
        $chapter = $this->makeChapter();
        $a = $this->makePage($chapter, 1);
        $b = $this->makePage($chapter, 2);

        DB::transaction(function () use ($a, $b) {
            DB::table('pages')->where('id', $a->id)->update(['position' => 2]);
            DB::table('pages')->where('id', $b->id)->update(['position' => 1]);

            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        });

        $this->assertSame(2, $a->fresh()->position);
        $this->assertSame(1, $b->fresh()->position);
    }

    public function test_un_decalage_en_une_requete_apres_suppression_est_autorise(): void
    {
        $chapter = $this->makeChapter();
        $first = $this->makePage($chapter, 1);
        $this->makePage($chapter, 2);
        $this->makePage($chapter, 3);

        DB::transaction(function () use ($chapter, $first) {
            $first->delete();

            DB::table('pages')
                ->where('chapter_id', $chapter->id)
                ->where('position', '>', 1)
                ->decrement('position');

            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        });

        $this->assertSame([1, 2], $chapter->pages()->pluck('position')->all());
    }

    public function test_une_position_inferieure_a_un_est_refusee(): void
    {
        $chapter = $this->makeChapter();

        $refused = false;

        try {
            DB::transaction(function () use ($chapter) {
                $this->makePage($chapter, 0);
            });
        } catch (QueryException) {
            $refused = true;
        }

        $this->assertTrue($refused);
    }
}