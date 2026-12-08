<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_tableau_de_bord_exige_une_connexion(): void
    {
        $this->get('/')->assertRedirect('/connexion');
    }

    public function test_connexion_avec_bons_identifiants(): void
    {
        $user = User::factory()->create(['password' => bcrypt('motdepasse123')]);

        $this->post('/connexion', [
            'email' => $user->email,
            'password' => 'motdepasse123',
        ])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_connexion_refusee_avec_mauvais_mot_de_passe(): void
    {
        $user = User::factory()->create();

        $this->post('/connexion', [
            'email' => $user->email,
            'password' => 'faux',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}