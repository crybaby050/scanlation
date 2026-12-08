<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkTest extends TestCase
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

    public function test_creation_d_une_oeuvre_anglais_vers_francais(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/works', [
            'title' => 'Mon manhwa',
            'source_lang' => 'en',
            'target_lang' => 'fr',
        ])->assertRedirect();

        $this->assertDatabaseHas('works', ['title' => 'Mon manhwa', 'user_id' => $user->id]);
    }

    public function test_le_coreen_n_est_pas_encore_active(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/works', [
            'title' => 'Test',
            'source_lang' => 'ko',
            'target_lang' => 'fr',
        ])->assertSessionHasErrors('source_lang');

        $this->assertDatabaseCount('works', 0);
    }

    public function test_un_utilisateur_ne_voit_pas_l_oeuvre_d_un_autre(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $work = $this->work($owner);

        $this->actingAs($other)->get("/works/{$work->id}")->assertForbidden();
        $this->actingAs($other)->delete("/works/{$work->id}")->assertForbidden();
        $this->assertDatabaseHas('works', ['id' => $work->id]);
    }

    public function test_suppression_d_une_oeuvre_supprime_ses_chapitres(): void
    {
        $user = User::factory()->create();
        $work = $this->work($user);
        $work->chapters()->create(['number' => 1]);

        $this->actingAs($user)->delete("/works/{$work->id}")->assertRedirect('/');

        $this->assertDatabaseCount('works', 0);
        $this->assertDatabaseCount('chapters', 0);
    }

    public function test_le_tableau_de_bord_affiche_les_oeuvres(): void
    {
        $user = User::factory()->create();
        $this->work($user);

        $this->actingAs($user)->get('/')->assertOk()->assertSee('Mon manhwa');
    }
}