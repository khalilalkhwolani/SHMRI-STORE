<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateStoreAdmin extends Command
{
    protected $signature = 'shmri:create-admin {--initial-from-env : Provision only the first owner from deployment secrets}';

    protected $description = 'Create or update the first SHMRI store owner account';

    public function handle(): int
    {
        if ($this->option('initial-from-env')) {
            return $this->createInitialOwner();
        }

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
    /**
     * Non-interactive, one-time provisioning for environments without a shell.
     * Never overwrites an account or prints the password.
     */
    private function createInitialOwner(): int
    {
        if (User::query()->exists()) {
            $this->info('Initial account already exists; provisioning skipped.');

            return self::SUCCESS;
        }

        $email = Str::lower(trim((string) getenv('INITIAL_OWNER_EMAIL')));
        $password = (string) getenv('INITIAL_OWNER_PASSWORD');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12 || strlen($password) > 72) {
            $this->error('Initial owner credentials are missing or invalid.');

            return self::FAILURE;
        }

        User::query()->create([
            'email' => $email,
            'name' => 'مالك المتجر',
            'password' => Hash::make($password),
            'role' => 'owner',
            'is_active' => true,
        ]);

        $this->info('Initial owner provisioned. Remove the bootstrap secrets from the environment.');

        return self::SUCCESS;
    }
}
