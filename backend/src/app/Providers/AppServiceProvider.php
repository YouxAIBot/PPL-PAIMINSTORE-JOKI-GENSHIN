<?php

namespace App\Providers;

use App\Notifications\Channels\SafeMailChannel;
use App\Policies\ActivityPolicy;
use App\Services\Admin\SafeDelete;
use Filament\Actions\DeleteAction;
use Filament\Actions\MountableAction;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\VerticalAlignment;
use Filament\Tables\Actions\DeleteAction as TableDeleteAction;
use Filament\Tables\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(MailChannel::class, SafeMailChannel::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        NotificationFacade::extend('fcm', fn ($app) => $app->make(\App\Notifications\Channels\FcmChannel::class));

        Gate::policy(Activity::class, ActivityPolicy::class);
        Page::formActionsAlignment(Alignment::Right);
        Notifications::alignment(Alignment::End);
        Notifications::verticalAlignment(VerticalAlignment::End);
        Page::$reportValidationErrorUsing = function (ValidationException $exception) {
            Notification::make()
                ->title($exception->getMessage())
                ->danger()
                ->send();
        };
        MountableAction::configureUsing(function (MountableAction $action) {
            $action->modalFooterActionsAlignment(Alignment::Right);
        });

        $this->guardDeleteActions();
    }

    /**
     * Semua tombol Hapus di panel memakai aturan yang sama dari SafeDelete.
     */
    private function guardDeleteActions(): void
    {
        $refuse = function (DeleteAction|TableDeleteAction|DeleteBulkAction $action, string $reason): void {
            Notification::make()->title('Tidak bisa dihapus')->body($reason)->warning()->persistent()->send();
            $action->cancel();
        };

        $single = fn (DeleteAction|TableDeleteAction $action) => $action
            ->before(function (Model $record) use ($action, $refuse): void {
                if ($reason = app(SafeDelete::class)->reason($record)) {
                    $refuse($action, $reason);
                }
            })
            ->using(fn (Model $record): bool => app(SafeDelete::class)->delete($record))
            ->failureNotificationTitle('Data gagal dihapus');

        DeleteAction::configureUsing($single);
        TableDeleteAction::configureUsing($single);

        DeleteBulkAction::configureUsing(fn (DeleteBulkAction $action) => $action
            ->before(function (Collection $records) use ($action, $refuse): void {
                foreach ($records as $record) {
                    if ($reason = app(SafeDelete::class)->reason($record)) {
                        $refuse($action, ($record->getAttribute('name') ?? 'Data').': '.$reason);
                    }
                }
            })
            ->using(fn (Collection $records) => $records->each(fn (Model $record): bool => app(SafeDelete::class)->delete($record))));
    }
}
