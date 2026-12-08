<?php

namespace Tests\Feature;

use App\Enums\ChapterStatus;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChapterTest extends TestCase
{
    use RefreshDatabase;

    private function work(User $user): Work
    {
        return $user->works()->create([
            'title' => 'Mon manhwa',
            'source_lang' => 'en',
            'target_lang' => 'fr',
        ]);
    }

    public function test_ajout_d_un_chapitre(): void
    {
        $user = User::factory()->create();
        $work = $this->work($user);

        $this->actingAs($user)->post("/works/{$work->id}/chapters", [
            'number' => 1,
            'title' => 'Début',
            'source_url' => 'https://exemple.com/manga/chapter/1',
        ])->assertRedirect("/works/{$work->id}");

        $chapter = $work->chapters()->first();
        $this->assertSame(ChapterStatus::Created, $chapter->status);
    }

    public function test_numero_de_chapitre_unique_par_oeuvre(): void
    {
        $user = User::factory()->create();
        $work = $this->work($user);
        $work->chapters()->create(['number' => 1]);

        $this->actingAs($user)->post("/works/{$work->id}/chapters", ['number' => 1])
            ->assertSessionHasErrors('number');

        $this->assertDatabaseCount('chapters', 1);
    }

    public function test_le_meme_numero_est_permis_dans_une_autre_oeuvre(): void
    {
        $user = User::factory()->create();
        $a = $this->work($user);
        $b = $this->work($user);
        $a->chapters()->create(['number' => 1]);

        $this->actingAs($user)->post("/works/{$b->id}/chapters", ['number' => 1])
            ->assertSessionDoesntHaveErrors();

        $this->assertDatabaseCount('chapters', 2);
    }

    public function test_impossible_d_ajouter_un_chapitre_a_l_oeuvre_d_un_autre(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $work = $this->work($owner);

        $this->actingAs($other)->post("/works/{$work->id}/chapters", ['number' => 1])
            ->assertForbidden();

        $this->assertDatabaseCount('chapters', 0);
    }

    public function test_lien_source_invalide_refuse(): void
    {
        $user = User::factory()->create();
        $work = $this->work($user);

        $this->actingAs($user)->post("/works/{$work->id}/chapters", [
            'number' => 1,
            'source_url' => 'pas-un-lien',
        ])->assertSessionHasErrors('source_url');
    }
}