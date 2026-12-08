<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateUser extends Command
{
    protected $signature = 'scanlation:create-user {name} {email} {password}';

    protected $description = 'Crée un utilisateur pour se connecter à l\'application';

    public function handle(): int
    {
        if (User::where('email', $this->argument('email'))->exists()) {
            $this->error('Un utilisateur avec cet e-mail existe déjà.');

            return self::FAILURE;
        }

        if (strlen($this->argument('password')) < 8) {
            $this->error('Le mot de passe doit contenir au moins 8 caractères.');

            return self::FAILURE;
        }

        User::create([
            'name' => $this->argument('name'),
            'email' => $this->argument('email'),
            'password' => Hash::make($this->argument('password')),
        ]);

        $this->info('Utilisateur créé.');

        return self::SUCCESS;
    }
}