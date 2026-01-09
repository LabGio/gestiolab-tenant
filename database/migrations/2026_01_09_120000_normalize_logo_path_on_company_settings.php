<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $rows = DB::table('company_settings')
            ->select('id', 'logo_path')
            ->whereNotNull('logo_path')
            ->get();

        foreach ($rows as $row) {
            $path = trim((string) $row->logo_path);
            if ($path === '') {
                continue;
            }

            // Skip remote URLs
            if (preg_match('#^https?://#i', $path)) {
                continue;
            }

            // Normalize slashes and common prefixes
            $path = ltrim($path, '/');

            // Strip leading public/ if present (legacy)
            if (str_starts_with($path, 'public/')) {
                $path = substr($path, strlen('public/'));
            }

            // Ensure it starts with storage/
            if (!str_starts_with($path, 'storage/')) {
                $path = 'storage/' . $path;
            }

            // Update only if changed
            if ($path !== $row->logo_path) {
                DB::table('company_settings')
                    ->where('id', $row->id)
                    ->update(['logo_path' => $path]);
            }
        }
    }

    public function down(): void
    {
        $rows = DB::table('company_settings')
            ->select('id', 'logo_path')
            ->whereNotNull('logo_path')
            ->get();

        foreach ($rows as $row) {
            $path = trim((string) $row->logo_path);
            if ($path === '') {
                continue;
            }

            // Revert only obvious case: storage/company-logos/... -> company-logos/...
            if (str_starts_with($path, 'storage/company-logos/')) {
                $reverted = substr($path, strlen('storage/'));
                DB::table('company_settings')
                    ->where('id', $row->id)
                    ->update(['logo_path' => $reverted]);
            }
        }
    }
};
