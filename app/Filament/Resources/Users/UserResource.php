<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Password;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationLabel = 'الموظفون';

    protected static ?string $modelLabel = 'موظف';

    protected static ?string $pluralModelLabel = 'الموظفون';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 10;

    protected static string|\UnitEnum|null $navigationGroup = 'الإدارة';

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Role options the current user may assign: only an owner can grant
     * the owner role.
     *
     * @return array<string, string>
     */
    public static function assignableRoles(): array
    {
        $roles = ['admin' => 'مدير', 'staff' => 'موظف'];

        if (auth()->user()?->isOwner()) {
            $roles = ['owner' => 'مالك'] + $roles;
        }

        return $roles;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('الاسم')->required()->maxLength(120),
            TextInput::make('email')->label('البريد الإلكتروني')->email()->required()->maxLength(190)
                ->unique(ignoreRecord: true),
            TextInput::make('password')->label('كلمة المرور')->password()->revealable()
                ->rule(Password::min(12))
                ->required(fn (string $operation): bool => $operation === 'create')
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->helperText('12 حرفًا على الأقل. اتركها فارغة عند التحرير للإبقاء على الحالية.'),
            Select::make('role')->label('الدور')->options(fn (): array => self::assignableRoles())
                ->required()->default('staff')
                ->helperText('المالك: كل شيء. المدير: إدارة الكتالوج والمخزون والإعدادات. الموظف: الكتالوج والاستفسارات دون حذف أو مخزون أو إعدادات.'),
            Toggle::make('is_active')->label('الحساب نشط')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('الاسم')->searchable()->sortable(),
                TextColumn::make('email')->label('البريد')->searchable(),
                TextColumn::make('role')->label('الدور')->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'owner' => 'مالك',
                        'admin' => 'مدير',
                        default => 'موظف',
                    }),
                IconColumn::make('is_active')->label('نشط')->boolean(),
                TextColumn::make('created_at')->label('أُنشئ')->dateTime('Y-m-d')->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')->label('الدور')->options([
                    'owner' => 'مالك', 'admin' => 'مدير', 'staff' => 'موظف',
                ]),
                TernaryFilter::make('is_active')->label('الحالة'),
            ])
            ->recordActions([
                EditAction::make()->label('تعديل'),
                DeleteAction::make()->label('حذف')->requiresConfirmation(),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
