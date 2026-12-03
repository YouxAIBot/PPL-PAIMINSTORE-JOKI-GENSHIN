<?php

namespace App\Filament\Admin\Concerns;

trait HasAdminShellLayout
{
    public function getLayout(): string
    {
        return 'filament.admin.layouts.shell';
    }
}
