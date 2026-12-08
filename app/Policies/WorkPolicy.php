<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Work;

class WorkPolicy
{
    // Une œuvre (et ses chapitres) n'est accessible qu'à son propriétaire.
    public function manage(User $user, Work $work): bool
    {
        return $work->user_id === $user->id;
    }
}