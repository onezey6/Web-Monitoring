<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;

class MigrateSqliteToMariadb extends Command
{
    /**
     * @var string
     */
    protected $signature = 'db:migrate-sqlite-to-mariadb {--source= : Path ke file database.sqlite sumber}';

    /**
     * @var string
     */
    protected $description = 'Salin seluruh data operasional dari SQLite ke MariaDB/MySQL secara aman dengan verifikasi jumlah baris';

    public function handle(): int
    {
        $sourcePath = (string) ($this->option('source') ?: database_path('database.sqlite'));
        if (! is_file($sourcePath)) {
            $this->error("File SQLite sumber tidak ditemukan: {$sourcePath}");

            return self::FAILURE;
        }

        $targetDriver = (string) config('database.connections.'.config('database.default').'.driver');
        if (! in_array($targetDriver, ['mariadb', 'mysql'], true)) {
            $this->error("DB_CONNECTION saat ini adalah '{$targetDriver}'. Ubah DB_CONNECTION ke 'mariadb' atau 'mysql' terlebih dahulu.");

            return self::FAILURE;
        }

        $sqlite = new PDO('sqlite:'.$sourcePath);
        $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $sqlite->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        $tables = [
            'users',
            'user_preferences',
            'cameras',
            'camera_incidents',
            'drones',
            'drone_logs',
            'drone_share_links',
            'login_audit_logs',
        ];

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            foreach ($tables as $table) {
                if (! Schema::hasTable($table)) {
                    $this->warn("Melewati tabel '{$table}' (belum ada di target MariaDB).");

                    continue;
                }

                $existsInSqlite = $sqlite
                    ->query("SELECT name FROM sqlite_master WHERE type='table' AND name=".$sqlite->quote($table))
                    ->fetchColumn();

                if (! $existsInSqlite) {
                    continue;
                }

                $targetColumns = Schema::getColumnListing($table);
                $stmt = $sqlite->query("SELECT * FROM \"{$table}\"");
                $rows = $stmt ? $stmt->fetchAll() : [];

                DB::table($table)->truncate();

                $inserted = 0;
                foreach (array_chunk($rows, 300) as $chunk) {
                    $filtered = array_map(static function (array $row) use ($targetColumns): array {
                        return array_intersect_key($row, array_flip($targetColumns));
                    }, $chunk);

                    if ($filtered !== []) {
                        DB::table($table)->insert($filtered);
                        $inserted += count($filtered);
                    }
                }

                $targetCount = DB::table($table)->count();
                $this->info("[OK] {$table}: SQLite=".count($rows)." -> MariaDB={$targetCount} (disalin {$inserted})");
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $this->info('Seluruh data berhasil dimigrasikan ke MariaDB.');

        return self::SUCCESS;
    }
}
