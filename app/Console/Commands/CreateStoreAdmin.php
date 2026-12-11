<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateStoreAdmin extends Command
{
    protected $signature = 'shmri:create-admin';

    protected $description = 'Create or update the first SHMRI store owner account';

    public function handle(): int
    {
        $name = $this->ask('اسم المدير');
        $email = Str::lower(trim((string) $this->ask('البريد الإلكتروني')));
        $password = $this->secret('كلمة المرور (12 حرفًا على الأقل)');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen((string) $password) < 12) {
            $this->error('تحقق من البريد الإلكتروني واستخدم كلمة مرور لا تقل عن 12 حرفًا.');

            return self::FAILURE;
        }

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => Hash::make($password), 'role' => 'owner', 'is_active' => true],
        );

        $this->info("تم تجهيز حساب المدير: {$user->email}");
        $this->warn('احتفظ ببيانات الدخول في مكان آمن ولا تشاركها.');

        return self::SUCCESS;
    }
}
