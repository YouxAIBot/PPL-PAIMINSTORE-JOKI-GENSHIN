<?php

namespace App\Filament\Admin\Resources\JokiPackageResource\Pages;

use App\Filament\Admin\Concerns\HasAdminShellLayout;
use App\Filament\Admin\Resources\JokiPackageResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListJokiPackages extends ListRecords
{
    use HasAdminShellLayout;

    protected static string $resource = JokiPackageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
