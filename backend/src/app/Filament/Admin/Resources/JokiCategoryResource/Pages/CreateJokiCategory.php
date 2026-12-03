<?php

namespace App\Filament\Admin\Resources\JokiCategoryResource\Pages;

use App\Filament\Admin\Concerns\HasAdminShellLayout;
use App\Filament\Admin\Resources\JokiCategoryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateJokiCategory extends CreateRecord
{
    use HasAdminShellLayout;

    protected static string $resource = JokiCategoryResource::class;
}
