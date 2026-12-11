<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Membuat atau mereset password TIGA akun uji (1 admin, 2 customer).
 *
 * - Hanya baris users dengan email di ACCOUNTS yang dibuat/diubah; data lain tidak disentuh.
 * - Admin ditentukan oleh users.role = 'admin' (User::isAdmin / canAccessPanel).
 * - Password dibuat acak setiap kali dijalankan dan hanya ditampilkan sekali di terminal.
 *   Password tidak ditulis ke file, log, atau database selain hash-nya.
 */
class TestAccounts extends Command
{
    protected $signature = 'app:test-accounts';

    protected $description = 'Buat atau reset password 3 akun uji (1 admin, 2 customer) tanpa menyentuh data lain';

    /** Domain .test dicadangkan (RFC 2606), jadi tidak mungkin milik pengguna asli. */
    private const ACCOUNTS = [
        ['email' => 'admin.uji@aeroflight.test', 'name' => 'Admin Uji', 'role' => 'admin'],
        ['email' => 'customer1.uji@aeroflight.test', 'name' => 'Customer Uji 1', 'role' => 'customer'],
        ['email' => 'customer2.uji@aeroflight.test', 'name' => 'Customer Uji 2', 'role' => 'customer'],
    ];

    public function handle(): int
    {
        $connection = config('database.default');
        $this->line('Environment : '.app()->environment());
        $this->line('Database    : '.config("database.connections.$connection.database")
            .' @ '.config("database.connections.$connection.host"));
        $this->newLine();

        $existing = User::whereIn('email', array_column(self::ACCOUNTS, 'email'))->get()->keyBy('email');

        $this->table(['Email', 'Role', 'Tindakan'], array_map(fn (array $a) => [
            $a['email'],
            $a['role'],
            $existing->has($a['email']) ? 'reset password (akun sudah ada, id '.$existing[$a['email']]->id.')' : 'buat akun baru',
        ], self::ACCOUNTS));

        $this->line('Hanya 3 baris di tabel users di atas yang akan dibuat/diubah. Tabel dan akun lain tidak disentuh.');

        if (! $this->confirm('Lanjutkan?', false)) {
            $this->warn('Dibatalkan. Tidak ada yang diubah.');

            return self::FAILURE;
        }

        $rows = DB::transaction(function () {
            $rows = [];

            foreach (self::ACCOUNTS as $account) {
                $password = $this->generatePassword();

                $user = User::firstOrNew(['email' => $account['email']]);
                $user->forceFill([
                    'name' => $account['name'],
                    'role' => $account['role'],
                    'password' => $password, // di-hash oleh cast 'hashed' di model User
                    'email_verified_at' => $user->email_verified_at ?? now(),
                    // Pastikan akun uji bisa login tanpa 2FA lama atau sesi "remember me" lama.
                    'two_factor_secret' => null,
                    'two_factor_recovery_codes' => null,
                    'two_factor_confirmed_at' => null,
                    'remember_token' => null,
                ])->save();

                $rows[] = [$account['role'], $account['email'], $password];
            }

            return $rows;
        });

        $base = rtrim(config('app.url'), '/');
        $this->newLine();
        $this->warn('Password hanya ditampilkan SEKALI. Simpan di password manager, jangan di repo atau dokumen.');
        $this->table(['Role', 'Email', 'Password'], $rows);
        $this->line('Login admin    : '.$base.'/admin-aeroflight/login');
        $this->line('Login customer : '.$base.'/login');

        return self::SUCCESS;
    }

    /** 20 karakter acak dengan huruf besar, huruf kecil, angka, dan simbol (memenuhi aturan password production). */
    private function generatePassword(int $length = 20): string
    {
        $sets = ['abcdefghijkmnopqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '-_.@#%+='];
        $all = implode('', $sets);

        $chars = array_map(fn (string $set) => $set[random_int(0, strlen($set) - 1)], $sets);
        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }

        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }
}
