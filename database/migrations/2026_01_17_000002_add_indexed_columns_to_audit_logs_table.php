<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasActorType = Schema::hasColumn('audit_logs', 'actor_type');
        $hasActorId = Schema::hasColumn('audit_logs', 'actor_id');
        $hasActorEmail = Schema::hasColumn('audit_logs', 'actor_email');
        $hasModelType = Schema::hasColumn('audit_logs', 'model_type');
        $hasModelId = Schema::hasColumn('audit_logs', 'model_id');
        $hasIp = Schema::hasColumn('audit_logs', 'ip');
        $hasRequestId = Schema::hasColumn('audit_logs', 'request_id');
        $hasContext = Schema::hasColumn('audit_logs', 'context');

        Schema::table('audit_logs', function (Blueprint $table) use (
            $hasActorType,
            $hasActorId,
            $hasActorEmail,
            $hasModelType,
            $hasModelId,
            $hasIp,
            $hasRequestId,
            $hasContext,
        ) {
            if (!$hasActorType) {
                $table->string('actor_type', 32)->nullable()->after('channel');
            }
            if (!$hasActorId) {
                $table->unsignedBigInteger('actor_id')->nullable()->after('actor_type');
            }
            if (!$hasActorEmail) {
                $table->string('actor_email', 191)->nullable()->after('actor_id');
            }

            if (!$hasModelType) {
                $table->string('model_type', 191)->nullable()->after('actor_email');
            }
            if (!$hasModelId) {
                $table->string('model_id', 64)->nullable()->after('model_type');
            }

            if (!$hasIp) {
                $table->string('ip', 64)->nullable()->after('model_id');
            }
            if (!$hasRequestId) {
                $table->string('request_id', 128)->nullable()->after('ip');
            }

            if (!$hasContext) {
                $table->json('context')->nullable();
            }
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index(['actor_type', 'actor_id']);
            $table->index(['model_type', 'model_id']);
            $table->index(['message']);
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['actor_type', 'actor_id']);
            $table->dropIndex(['model_type', 'model_id']);
            $table->dropIndex(['message']);

            if (Schema::hasColumn('audit_logs', 'request_id')) {
                $table->dropColumn('request_id');
            }
            if (Schema::hasColumn('audit_logs', 'ip')) {
                $table->dropColumn('ip');
            }
            if (Schema::hasColumn('audit_logs', 'model_id')) {
                $table->dropColumn('model_id');
            }
            if (Schema::hasColumn('audit_logs', 'model_type')) {
                $table->dropColumn('model_type');
            }
            if (Schema::hasColumn('audit_logs', 'actor_email')) {
                $table->dropColumn('actor_email');
            }
            if (Schema::hasColumn('audit_logs', 'actor_id')) {
                $table->dropColumn('actor_id');
            }
            if (Schema::hasColumn('audit_logs', 'actor_type')) {
                $table->dropColumn('actor_type');
            }
        });
    }
};
