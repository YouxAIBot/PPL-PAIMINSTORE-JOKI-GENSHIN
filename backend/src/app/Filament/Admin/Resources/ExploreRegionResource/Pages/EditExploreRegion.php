<?php

namespace App\Filament\Admin\Resources\ExploreRegionResource\Pages;

use App\Filament\Admin\Concerns\HasAdminShellLayout;
use App\Filament\Admin\Resources\ExploreRegionResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditExploreRegion extends EditRecord
{
    use HasAdminShellLayout;

    protected static string $resource = ExploreRegionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
