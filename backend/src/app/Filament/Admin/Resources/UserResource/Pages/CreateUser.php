<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Concerns\HasAdminShellLayout;
use App\Filament\Admin\Resources\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    use HasAdminShellLayout;

    protected static string $resource = UserResource::class;

    /** Akun yang dibuat admin tidak perlu verifikasi email lagi. */
    protected function afterCreate(): void
    {
        $this->record->forceFill(['email_verified_at' => now()])->save();
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
