<?php

namespace App\Http\Controllers;

use App\Models\Chapter;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $works = $user->works()->withCount('chapters')->latest('updated_at')->get();

        $latestChapters = Chapter::query()
            ->with('work')
            ->whereHas('work', fn ($q) => $q->where('user_id', $user->id))
            ->latest('updated_at')
            ->limit(5)
            ->get();

        return view('dashboard', [
            'works' => $works,
            'latestChapters' => $latestChapters,
            'chaptersCount' => $works->sum('chapters_count'),
        ]);
    }
}