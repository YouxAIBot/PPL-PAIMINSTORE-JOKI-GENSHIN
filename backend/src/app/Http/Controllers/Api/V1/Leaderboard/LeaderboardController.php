<?php

namespace App\Http\Controllers\Api\V1\Leaderboard;

use App\Http\Controllers\Controller;
use App\Services\Leaderboard\LeaderboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LeaderboardController extends Controller
{
    public function __construct(private LeaderboardService $leaderboard) {}

    public function index(Request $request): JsonResponse
    {
        $period = $request->validate([
            'period' => ['nullable', Rule::in(array_keys(LeaderboardService::PERIODS))],
        ])['period'] ?? 'all';
        $userId = $request->user()->id;

        // Nama pengguna yang memilih anonim tidak pernah dikirim ke pengguna lain.
        $present = fn (object $row): array => [
            'rank' => $row->rank,
            'name' => $row->show_on_leaderboard || $row->user_id === $userId ? $row->name : 'Anonim',
            'total_spent' => $row->total_spent,
            'order_count' => $row->order_count,
            'is_me' => $row->user_id === $userId,
        ];
        $me = $this->leaderboard->forUser($period, $userId);

        return response()->json(['data' => [
            'period' => $period,
            'items' => $this->leaderboard->top($period)->map($present)->all(),
            'me' => $me ? $present($me) : null,
        ]]);
    }

    public function visibility(Request $request): JsonResponse
    {
        $data = $request->validate(['show' => ['required', 'boolean']]);
        $request->user()->update(['show_on_leaderboard' => $data['show']]);

        return response()->json(['data' => ['show_on_leaderboard' => $request->user()->show_on_leaderboard]]);
    }
}
