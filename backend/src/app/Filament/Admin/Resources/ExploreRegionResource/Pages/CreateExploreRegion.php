<?php

namespace App\Filament\Admin\Resources\ExploreRegionResource\Pages;

use App\Filament\Admin\Concerns\HasAdminShellLayout;
use App\Filament\Admin\Resources\ExploreRegionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateExploreRegion extends CreateRecord
{
    use HasAdminShellLayout;

    protected static string $resource = ExploreRegionResource::class;
}
