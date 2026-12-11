<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('حذف')];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (($data['role'] ?? null) === 'owner' && $this->record->role !== 'owner' && ! auth()->user()?->isOwner()) {
            throw ValidationException::withMessages(['role' => 'منح دور المالك متاح للمالك فقط.']);
        }

        // Nobody may change their own role or deactivate themselves here.
        if (auth()->id() === $this->record->id) {
            $data['role'] = $this->record->role;
            $data['is_active'] = true;
        }

        return $data;
    }
}
