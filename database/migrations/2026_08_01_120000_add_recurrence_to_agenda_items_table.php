<?php

use App\Models\AgendaItem;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agenda_items', function (Blueprint $table) {
            $table->string('recurrence_frequency', 20)
                ->default(AgendaItem::RECURRENCE_NONE)
                ->after('status')
                ->index();
            $table->foreignId('recurrence_parent_id')
                ->nullable()
                ->after('updated_by_id')
                ->constrained('agenda_items')
                ->nullOnDelete()
                ->unique();
        });
    }

    public function down(): void
    {
        Schema::table('agenda_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recurrence_parent_id');
            $table->dropIndex(['recurrence_frequency']);
            $table->dropColumn('recurrence_frequency');
        });
    }
};
