<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Dashboard as BaseDashboard;
use UnitEnum;

/**
 * Panel home page. Extends Filament's dashboard unchanged (same route
 * path `/admin`, same widgets) and only places it in the «نظرة عامة»
 * navigation group with a consistent icon and label.
 */
class Dashboard extends BaseDashboard
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?string $navigationLabel = 'لوحة التحكم';

    protected static ?string $title = 'لوحة التحكم';

    protected static ?int $navigationSort = 1;

    protected static string|UnitEnum|null $navigationGroup = 'نظرة عامة';
}
