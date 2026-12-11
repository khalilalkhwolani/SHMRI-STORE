<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (($data['role'] ?? null) === 'owner' && ! auth()->user()?->isOwner()) {
            throw ValidationException::withMessages(['role' => 'منح دور المالك متاح للمالك فقط.']);
        }

        return $data;
    }
}
