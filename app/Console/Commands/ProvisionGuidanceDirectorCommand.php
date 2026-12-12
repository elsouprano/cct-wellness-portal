<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ProvisionGuidanceDirectorCommand extends Command
{
    private const FIRST_NAME = 'Ma. Kimberlei Fae';

    private const LAST_NAME = 'Besmonte';

    private const EMAIL = 'makimberleifae.besmonte@citycollegeoftagaytay.edu.ph';

    private const ROLE = 'system_admin';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'guidance-director:provision';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Provision the Guidance Director (system_admin) account without modifying existing administrator accounts';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $existing = User::whereRaw('LOWER(email) = ?', [strtolower(self::EMAIL)])->exists();

        if ($existing) {
            $this->error('Aborted: an account with the target email already exists. No database changes were made.');

            return self::FAILURE;
        }

        $this->info('Target Guidance Director Account:');
        $this->line('  Name: ' . self::FIRST_NAME . ' ' . self::LAST_NAME);
        $this->line('  Email: ' . self::EMAIL);
        $this->line('  Role: Guidance Director (' . self::ROLE . ')');
        $this->line('  Status: Active (email verified)');

        if (! $this->confirm('Proceed with creating this Guidance Director account? Existing administrator accounts will not be modified.', false)) {
            $this->warn('Provisioning cancelled. No database changes were made.');

            return self::SUCCESS;
        }

        // Re-check inside execution right before creation to avoid duplicate insertion
        if (User::whereRaw('LOWER(email) = ?', [strtolower(self::EMAIL)])->exists()) {
            $this->error('Aborted: an account with the target email already exists. No database changes were made.');

            return self::FAILURE;
        }

        $initialPassword = Str::password(32);

        $user = User::forceCreate([
            'first_name' => self::FIRST_NAME,
            'last_name' => self::LAST_NAME,
            'email' => self::EMAIL,
            'password' => Hash::make($initialPassword),
            'role' => self::ROLE,
            'is_active' => true,
            'email_verified_at' => now(),
            'birthdate' => '1990-01-01',
            'program' => 'N/A',
            'section' => 'N/A',
            'contact_number' => 'N/A',
            'address_line1' => 'CCT',
            'city' => 'Tagaytay',
            'province' => 'Cavite',
        ]);

        unset($initialPassword);

        $this->info("Guidance Director account provisioned successfully (User ID: {$user->id}).");
        $this->line('No password was displayed or logged, and no reset email was sent. The user may set their password via /forgot-password.');

        return self::SUCCESS;
    }
}
