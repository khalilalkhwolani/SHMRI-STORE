<?php

namespace App\Filament\Resources\Inquiries;

use App\Filament\Resources\Inquiries\Pages\EditInquiry;
use App\Filament\Resources\Inquiries\Pages\ListInquiries;
use App\Models\Inquiry;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class InquiryResource extends Resource
{
    protected static ?string $model = Inquiry::class;

    protected static ?string $navigationLabel = 'الاستفسارات';

    protected static ?string $modelLabel = 'استفسار';

    protected static ?string $pluralModelLabel = 'الاستفسارات';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?int $navigationSort = 3;

    protected static string|\UnitEnum|null $navigationGroup = 'العمليات';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('اسم العميل')->disabled()->dehydrated(false),
            TextInput::make('phone')->label('رقم التواصل')->disabled()->dehydrated(false),
            TextInput::make('email')->label('البريد الإلكتروني')->disabled()->dehydrated(false),
            TextInput::make('product.name')->label('المنتج')->disabled()->dehydrated(false),
            TextInput::make('quantity')->label('الكمية')->disabled()->dehydrated(false),
            Textarea::make('message')->label('رسالة العميل')->rows(5)->disabled()->dehydrated(false),
            Select::make('status')->label('الحالة')->options([
                'new' => 'جديد',
                'in_progress' => 'قيد المتابعة',
                'answered' => 'تم الرد',
                'closed' => 'مغلق',
            ])->required(),
            Textarea::make('internal_note')->label('ملاحظة داخلية')->rows(4)->maxLength(3000),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('التاريخ')->dateTime('Y-m-d H:i')->sortable(),
            TextColumn::make('name')->label('الاسم')->searchable(),
            TextColumn::make('phone')->label('رقم التواصل')->searchable(),
            TextColumn::make('product.name')->label('المنتج')->placeholder('استفسار عام'),
            TextColumn::make('quantity')->label('الكمية')->placeholder('—'),
            TextColumn::make('message')->label('الرسالة')->limit(45)->placeholder('—'),
            TextColumn::make('is_presentation')->label('النطاق')->badge()
                ->formatStateUsing(fn ($state) => $state ? 'استفسار عرض' : 'استفسار مؤسسة')
                ->color(fn ($state) => $state ? 'warning' : 'success'),
            TextColumn::make('status')->label('الحالة')->badge()->formatStateUsing(fn (string $state) => match ($state) {
                'in_progress' => 'قيد المتابعة', 'answered' => 'تم الرد', 'closed' => 'مغلق', default => 'جديد',
            }),
        ])->filters([
            SelectFilter::make('status')->label('الحالة')->options([
                'new' => 'جديد', 'in_progress' => 'قيد المتابعة', 'answered' => 'تم الرد', 'closed' => 'مغلق',
            ]),
            SelectFilter::make('is_presentation')->label('النطاق')->options([0 => 'استفسارات المؤسسة', 1 => 'استفسارات العرض']),
        ])->recordActions([
            EditAction::make()->label('متابعة'),
            DeleteAction::make()->label('حذف')->requiresConfirmation(),
        ])->toolbarActions([
            BulkActionGroup::make([DeleteBulkAction::make()->label('حذف المحدد')]),
        ])->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInquiries::route('/'),
            'edit' => EditInquiry::route('/{record}/edit'),
        ];
    }
}
