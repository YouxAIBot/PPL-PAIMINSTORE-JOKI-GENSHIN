<?php

namespace App\Filament\Admin\Pages;

use App\Models\LeaderboardReset;
use App\Services\Audit\ActivityLogger;
use App\Services\Leaderboard\LeaderboardService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class Leaderboard extends Page
{
    protected static ?string $title = 'Leaderboard';

    protected static ?string $slug = 'leaderboard';

    protected static string $view = 'filament.admin.pages.leaderboard';

    protected static string $layout = 'filament.admin.layouts.shell';

    public string $period = 'all';

    public function getHeading(): string
    {
        return '';
    }

    public function setPeriod(string $period): void
    {
        if (array_key_exists($period, LeaderboardService::PERIODS)) {
            $this->period = $period;
        }
    }

    public function resetLeaderboard(): void
    {
        $reset = LeaderboardReset::create(['admin_id' => auth()->id(), 'reset_at' => now()]);

        app(ActivityLogger::class)->record(
            actorId: auth()->id(),
            action: 'leaderboard.reset',
            entityType: 'leaderboard',
            entityId: (int) $reset->getKey(),
            ip: request()->ip(),
        );

        Notification::make()->title('Leaderboard dimulai dari nol')->success()->send();
    }

    public function rows(): Collection
    {
        return app(LeaderboardService::class)->top($this->period);
    }

    public function startsAt(): ?Carbon
    {
        return app(LeaderboardService::class)->startsAt($this->period);
    }
}
