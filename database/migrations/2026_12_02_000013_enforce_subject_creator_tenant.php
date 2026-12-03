<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            throw new RuntimeException('La migrazione dei vincoli tenant richiede MySQL.');
        }

        $invalid = DB::table('subjects as subject')
            ->leftJoin('users as creator', 'subject.created_by', '=', 'creator.id')
            ->whereNotNull('subject.created_by')
            ->where(function ($query) {
                $query->whereNull('creator.tenant_id')
                    ->orWhereColumn('subject.tenant_id', '!=', 'creator.tenant_id');
            })->exists();

        if ($invalid) {
            throw new RuntimeException('subjects.created_by: riferimento senza tenant o tra tenant diversi.');
        }

        Schema::table('subjects', function (Blueprint $table) {
            $table->foreign(['created_by', 'tenant_id'], 'tenant_fk_subject_created_by')
                ->references(['id', 'tenant_id'])->on('users')
                ->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropForeign('tenant_fk_subject_created_by');
        });
    }
};
