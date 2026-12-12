<?php

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Support\TableDefaults;
use App\Models\AuditLog;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static ?string $navigationLabel = 'سجل التدقيق';

    protected static ?string $modelLabel = 'سجل تدقيق';

    protected static ?string $pluralModelLabel = 'سجل التدقيق';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?int $navigationSort = 2;

    protected static string|\UnitEnum|null $navigationGroup = 'الإدارة';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return TableDefaults::apply($table, 'لا توجد سجلات تدقيق مطابقة', 'الإجراءات الحساسة في اللوحة تُوثَّق هنا بمن نفّذها وقيمها قبل وبعد. غيّر الفلاتر لعرض الكل.', 'heroicon-o-clipboard-document-list', 'ابحث بالفاعل أو الإجراء…')
            ->columns([
                TextColumn::make('created_at')->label('التاريخ')->dateTime('Y-m-d H:i')->sortable()->visibleFrom('md'),
                TextColumn::make('user.name')->label('الفاعل')->placeholder('النظام')->searchable(),
                TextColumn::make('action')->label('الإجراء')->badge()->searchable(),
                TextColumn::make('auditable_type')->label('السجل')->visibleFrom('md')
                    ->formatStateUsing(fn (?string $state, AuditLog $record): string => $state
                        ? class_basename($state).' #'.$record->auditable_id
                        : '—'),
                TextColumn::make('old_values')->label('قبل')
                    ->formatStateUsing(fn ($state): string => $state ? json_encode($state, JSON_UNESCAPED_UNICODE) : '—')
                    ->limit(60)->toggleable(),
                TextColumn::make('new_values')->label('بعد')
                    ->formatStateUsing(fn ($state): string => $state ? json_encode($state, JSON_UNESCAPED_UNICODE) : '—')
                    ->limit(60)->toggleable(),
                TextColumn::make('ip_address')->label('IP')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('action')->label('الإجراء')->options([
                    'stock.adjusted' => 'تعديل مخزون',
                    'store_settings.updated' => 'تعديل إعدادات',
                    'user.created' => 'إنشاء موظف',
                    'user.updated' => 'تعديل موظف/صلاحيات',
                    'user.deleted' => 'حذف موظف',
                    'product.deleted' => 'حذف منتج',
                    'category.deleted' => 'حذف تصنيف',
                    'banner.deleted' => 'حذف بنر',
                    'storepage.deleted' => 'حذف صفحة',
                    'inquiry.deleted' => 'حذف استفسار',
                    'catalog.initial_import' => 'استيراد كتالوج أولي',
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditLogs::route('/'),
        ];
    }
}
