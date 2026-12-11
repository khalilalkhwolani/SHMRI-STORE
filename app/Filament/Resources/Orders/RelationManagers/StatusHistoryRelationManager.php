<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StatusHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'statusHistory';

    protected static ?string $title = 'سجل الحالات';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('التاريخ')->dateTime('Y-m-d H:i'),
            TextColumn::make('field')->label('الحقل'),
            TextColumn::make('from_status')->label('من')->placeholder('—'),
            TextColumn::make('to_status')->label('إلى'),
            TextColumn::make('user.name')->label('نفذها')->placeholder('النظام/العميل'),
            TextColumn::make('reason')->label('السبب')->placeholder('—')->limit(80),
        ])->headerActions([])->recordActions([])->toolbarActions([]);
    }
}
