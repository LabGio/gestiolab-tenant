<?php

use App\Models\Agent;
use App\Models\Ddt;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Worker;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MORPHS = [
        'work_orders' => [
            'work_orderable' => ['ddt' => [Ddt::class, 'ddts'], 'ticket' => [Ticket::class, 'tickets']],
            'closed_by' => ['user' => [User::class, 'users'], 'worker' => [Worker::class, 'workers'], 'agent' => [Agent::class, 'agents']],
            'reopened_by' => ['user' => [User::class, 'users'], 'worker' => [Worker::class, 'workers'], 'agent' => [Agent::class, 'agents']],
        ],
        'agenda_items' => [
            'created_by' => ['user' => [User::class, 'users'], 'worker' => [Worker::class, 'workers'], 'agent' => [Agent::class, 'agents']],
            'updated_by' => ['user' => [User::class, 'users'], 'worker' => [Worker::class, 'workers'], 'agent' => [Agent::class, 'agents']],
        ],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            throw new RuntimeException('La migrazione delle relazioni polimorfiche richiede MySQL.');
        }

        $this->assertCompatibleData();

        foreach (self::MORPHS as $tableName => $morphs) {
            Schema::table($tableName, function (Blueprint $table) use ($morphs) {
                foreach ($morphs as $prefix => $types) {
                    foreach ($types as $label => [$class]) {
                        $expression = 'IF(BINARY `' . $prefix . '_type` = 0x' . bin2hex($class)
                            . ', `' . $prefix . '_id`, NULL)';
                        $table->unsignedBigInteger($this->column($prefix, $label))->nullable()->storedAs($expression);
                    }
                }
            });

            foreach ($morphs as $prefix => $types) {
                $type = "`{$prefix}_type`";
                $id = "`{$prefix}_id`";
                $allowed = implode(', ', array_map(
                    fn (array $target) => '0x' . bin2hex($target[0]),
                    array_values($types),
                ));
                DB::statement("ALTER TABLE `$tableName` ADD CONSTRAINT `{$this->checkName($tableName, $prefix)}` "
                    . "CHECK (($type IS NULL AND $id IS NULL) OR "
                    . "($type IS NOT NULL AND $id IS NOT NULL AND BINARY $type IN ($allowed)))");

                foreach ($types as $label => [$class, $parent]) {
                    Schema::table($tableName, function (Blueprint $table) use ($tableName, $prefix, $label, $parent) {
                        $table->foreign([$this->column($prefix, $label), 'tenant_id'], $this->foreignName($tableName, $prefix, $label))
                            ->references(['id', 'tenant_id'])->on($parent)
                            ->restrictOnDelete()->restrictOnUpdate();
                    });
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::MORPHS as $tableName => $morphs) {
            foreach ($morphs as $prefix => $types) {
                foreach ($types as $label => $target) {
                    Schema::table($tableName, function (Blueprint $table) use ($tableName, $prefix, $label) {
                        $table->dropForeign($this->foreignName($tableName, $prefix, $label));
                    });
                }
                DB::statement("ALTER TABLE `$tableName` DROP CHECK `{$this->checkName($tableName, $prefix)}`");
            }

            Schema::table($tableName, function (Blueprint $table) use ($morphs) {
                foreach ($morphs as $prefix => $types) {
                    foreach ($types as $label => $target) {
                        $table->dropColumn($this->column($prefix, $label));
                    }
                }
            });
        }
    }

    private function assertCompatibleData(): void
    {
        $problems = [];
        foreach (self::MORPHS as $table => $morphs) {
            foreach ($morphs as $prefix => $types) {
                $type = $prefix . '_type';
                $id = $prefix . '_id';
                $classes = array_column(array_values($types), 0);
                $placeholders = implode(', ', array_fill(0, count($classes), '?'));
                $invalidPair = DB::table($table)->where(function ($query) use ($type, $id, $classes, $placeholders) {
                    $query->where(fn ($q) => $q->whereNull($type)->whereNotNull($id))
                        ->orWhere(fn ($q) => $q->whereNotNull($type)->whereNull($id))
                        ->orWhere(fn ($q) => $q->whereNotNull($type)->whereRaw("BINARY `$type` NOT IN ($placeholders)", $classes));
                })->exists();
                if ($invalidPair) {
                    $problems[] = "$table.$prefix: tipo o identificativo non valido";
                }

                foreach ($types as [$class, $parent]) {
                    $invalidReference = DB::table("$table as child")
                        ->leftJoin("$parent as parent", "child.$id", '=', 'parent.id')
                        ->whereRaw("BINARY child.`$type` = ?", [$class])
                        ->where(function ($query) {
                            $query->whereNull('parent.tenant_id')
                                ->orWhereColumn('child.tenant_id', '!=', 'parent.tenant_id');
                        })->exists();
                    if ($invalidReference) {
                        $problems[] = "$table.$prefix: riferimento a $parent mancante o di altro tenant";
                    }
                }
            }
        }

        if ($problems !== []) {
            throw new RuntimeException("Impossibile applicare i vincoli polimorfici:\n" . implode("\n", $problems));
        }
    }

    private function column(string $prefix, string $label): string
    {
        return "poly_{$prefix}_{$label}_id";
    }

    private function checkName(string $table, string $prefix): string
    {
        return 'tenant_poly_check_' . substr(hash('sha256', "$table.$prefix"), 0, 16);
    }

    private function foreignName(string $table, string $prefix, string $label): string
    {
        return 'tenant_poly_fk_' . substr(hash('sha256', "$table.$prefix.$label"), 0, 16);
    }
};
