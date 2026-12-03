<?php

namespace App\Filament\Admin\Resources\JokiPackageResource\Pages;

use App\Filament\Admin\Concerns\HasAdminShellLayout;
use App\Filament\Admin\Resources\JokiPackageResource;
use Filament\Resources\Pages\CreateRecord;

class CreateJokiPackage extends CreateRecord
{
    use HasAdminShellLayout;

    protected static string $resource = JokiPackageResource::class;
}
