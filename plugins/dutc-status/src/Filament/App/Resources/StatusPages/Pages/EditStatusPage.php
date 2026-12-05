<?php

namespace WindingDuke77\DutcStatus\Filament\App\Resources\StatusPages\Pages;

use WindingDuke77\DutcStatus\Filament\Admin\Resources\StatusPages\Pages\EditStatusPage as AdminEditStatusPage;
use WindingDuke77\DutcStatus\Filament\App\Resources\StatusPages\StatusPageResource;

/** The same tabs as the admin's, for the person's own page. */
class EditStatusPage extends AdminEditStatusPage
{
    protected static string $resource = StatusPageResource::class;
}
