<?php

namespace App\Filament\Support;

use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;

/**
 * Shared admin table behaviour: readable density, Arabic empty state,
 * sensible pagination and session-persisted search/filters/sort.
 * Presentation only — queries, authorization and actions stay in each
 * resource.
 */
class TableDefaults
{
    public static function apply(
        Table $table,
        string $emptyHeading,
        string $emptyDescription,
        string $emptyIcon = 'heroicon-o-inbox',
        ?string $searchPlaceholder = null,
    ): Table {
        $table
            ->striped()
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->persistRecordsPerPageInSession()
            ->persistSearchInSession()
            ->persistFiltersInSession()
            ->persistSortInSession()
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->emptyStateHeading($emptyHeading)
            ->emptyStateDescription($emptyDescription)
            ->emptyStateIcon($emptyIcon);

        if ($searchPlaceholder !== null) {
            $table->searchPlaceholder($searchPlaceholder);
        }

        return $table;
    }
}
