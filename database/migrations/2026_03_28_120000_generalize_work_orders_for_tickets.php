<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('work_orders', 'work_orderable_type')) {
            Schema::table('work_orders', function (Blueprint $table) {
                $table->string('work_orderable_type')->nullable()->after('ddt_id');
            });
        }

        if (!Schema::hasColumn('work_orders', 'work_orderable_id')) {
            Schema::table('work_orders', function (Blueprint $table) {
                $table->unsignedBigInteger('work_orderable_id')->nullable()->after('work_orderable_type');
            });
        }

        if (!$this->hasIndex('work_orders', 'work_orders_ddt_id_idx')) {
            Schema::table('work_orders', function (Blueprint $table) {
                $table->index('ddt_id', 'work_orders_ddt_id_idx');
            });
        }

        Schema::table('work_orders', function (Blueprint $table) {
            if ($this->hasIndex('work_orders', 'work_orders_ddt_id_unique')) {
                $table->dropUnique('work_orders_ddt_id_unique');
            }

            $table->foreignId('ddt_id')->nullable()->change();

            if (!$this->hasIndex('work_orders', 'work_orders_work_orderable_lookup')) {
                $table->index(['work_orderable_type', 'work_orderable_id'], 'work_orders_work_orderable_lookup');
            }
        });

        DB::table('work_orders')
            ->whereNotNull('ddt_id')
            ->update([
                'work_orderable_type' => 'App\\Models\\Ddt',
                'work_orderable_id' => DB::raw('ddt_id'),
            ]);

        if (!$this->hasIndex('work_orders', 'work_orders_work_orderable_unique')) {
            Schema::table('work_orders', function (Blueprint $table) {
                $table->unique(['work_orderable_type', 'work_orderable_id'], 'work_orders_work_orderable_unique');
            });
        }

        Schema::table('work_order_time_entries', function (Blueprint $table) {
            $table->foreignId('worker_id')->nullable()->change();
        });

        if (!Schema::hasColumn('work_order_time_entries', 'included_minutes')) {
            Schema::table('work_order_time_entries', function (Blueprint $table) {
                $table->unsignedInteger('included_minutes')->default(0)->after('minutes');
            });
        }

        if (!Schema::hasColumn('work_order_time_entries', 'extra_minutes')) {
            Schema::table('work_order_time_entries', function (Blueprint $table) {
                $table->unsignedInteger('extra_minutes')->default(0)->after('included_minutes');
            });
        }

        if (!Schema::hasColumn('work_order_time_entries', 'deferred_minutes')) {
            Schema::table('work_order_time_entries', function (Blueprint $table) {
                $table->unsignedInteger('deferred_minutes')->default(0)->after('extra_minutes');
            });
        }

        $ticketLogs = DB::table('ticket_work_logs as twl')
            ->join('tickets as t', 't.id', '=', 'twl.ticket_id')
            ->leftJoin('users as u', 'u.id', '=', 'twl.user_id')
            ->select([
                'twl.*',
                't.title as ticket_title',
                't.description as ticket_description',
                't.status as ticket_status',
                't.created_at as ticket_created_at',
                't.updated_at as ticket_updated_at',
                'u.name as user_name',
            ])
            ->orderBy('twl.id')
            ->get();

        $workOrderIds = [];

        foreach ($ticketLogs as $log) {
            if (!isset($workOrderIds[$log->ticket_id])) {
                $existingId = DB::table('work_orders')
                    ->where('work_orderable_type', 'App\\Models\\Ticket')
                    ->where('work_orderable_id', $log->ticket_id)
                    ->value('id');

                if (!$existingId) {
                    $existingId = DB::table('work_orders')->insertGetId([
                        'ddt_id' => null,
                        'work_orderable_type' => 'App\\Models\\Ticket',
                        'work_orderable_id' => $log->ticket_id,
                        'team_id' => null,
                        'status' => $log->ticket_status ?: 'open',
                        'job_description' => $log->ticket_description ?: $log->ticket_title,
                        'internal_notes' => null,
                        'customer_notes' => null,
                        'scheduled_at' => null,
                        'started_at' => $log->created_at,
                        'completed_at' => $log->ticket_status === 'closed' ? ($log->ticket_updated_at ?: $log->updated_at) : null,
                        'created_at' => $log->ticket_created_at ?: $log->created_at,
                        'updated_at' => $log->ticket_updated_at ?: $log->updated_at,
                    ]);
                }

                $workOrderIds[$log->ticket_id] = $existingId;
            }

            $startedAt = $log->created_at ? Carbon::parse($log->created_at) : now();
            $endedAt = (clone $startedAt)->addMinutes((int) $log->minutes);

            $noteParts = ['Importato dal work log legacy'];
            if (!empty($log->user_name)) {
                $noteParts[] = 'utente: ' . $log->user_name;
            }
            if (!empty($log->description)) {
                $noteParts[] = trim((string) $log->description);
            }

            $legacyNote = implode(' · ', array_filter($noteParts));

            $alreadyImported = DB::table('work_order_time_entries')
                ->where('work_order_id', $workOrderIds[$log->ticket_id])
                ->where('started_at', $startedAt)
                ->where('ended_at', $endedAt)
                ->where('minutes', (int) $log->minutes)
                ->where('note', $legacyNote)
                ->exists();

            if ($alreadyImported) {
                continue;
            }

            DB::table('work_order_time_entries')->insert([
                'work_order_id' => $workOrderIds[$log->ticket_id],
                'worker_id' => null,
                'started_at' => $startedAt,
                'ended_at' => $endedAt,
                'minutes' => (int) $log->minutes,
                'included_minutes' => (int) ($log->included_minutes ?? 0),
                'extra_minutes' => (int) ($log->extra_minutes ?? 0),
                'deferred_minutes' => (int) ($log->deferred_minutes ?? 0),
                'note' => $legacyNote,
                'created_at' => $log->created_at,
                'updated_at' => $log->updated_at,
            ]);
        }
    }

    public function down(): void
    {
        $ticketWorkOrderIds = DB::table('work_orders')
            ->where('work_orderable_type', 'App\\Models\\Ticket')
            ->pluck('id');

        if ($ticketWorkOrderIds->isNotEmpty()) {
            DB::table('work_order_signatures')->whereIn('work_order_id', $ticketWorkOrderIds)->delete();
            DB::table('work_order_worker')->whereIn('work_order_id', $ticketWorkOrderIds)->delete();
            DB::table('work_order_time_entries')->whereIn('work_order_id', $ticketWorkOrderIds)->delete();
            DB::table('work_orders')->whereIn('id', $ticketWorkOrderIds)->delete();
        }

        DB::table('work_orders')
            ->where('work_orderable_type', 'App\\Models\\Ddt')
            ->update([
                'ddt_id' => DB::raw('work_orderable_id'),
            ]);

        Schema::table('work_order_time_entries', function (Blueprint $table) {
            $table->dropColumn(['included_minutes', 'extra_minutes', 'deferred_minutes']);
            $table->foreignId('worker_id')->nullable(false)->change();
        });

        Schema::table('work_orders', function (Blueprint $table) {
            if ($this->hasIndex('work_orders', 'work_orders_work_orderable_unique')) {
                $table->dropUnique('work_orders_work_orderable_unique');
            }

            if ($this->hasIndex('work_orders', 'work_orders_work_orderable_lookup')) {
                $table->dropIndex('work_orders_work_orderable_lookup');
            }

            $table->dropColumn(['work_orderable_type', 'work_orderable_id']);
            $table->foreignId('ddt_id')->nullable(false)->change();

            if ($this->hasIndex('work_orders', 'work_orders_ddt_id_idx')) {
                $table->dropIndex('work_orders_ddt_id_idx');
            }

            if (!$this->hasIndex('work_orders', 'work_orders_ddt_id_unique')) {
                $table->unique('ddt_id');
            }
        });
    }

    private function hasIndex(string $table, string $index): bool
    {
        $driver = Schema::getConnection()->getDriverName();

        return match ($driver) {
            'mysql', 'mariadb' => !empty(DB::select('SHOW INDEX FROM `' . $table . '` WHERE Key_name = ?', [$index])),
            'sqlite' => collect(DB::select('PRAGMA index_list(' . "'" . $table . "'" . ')'))->contains(fn ($row) => ($row->name ?? null) === $index),
            'pgsql' => !empty(DB::select('SELECT 1 FROM pg_indexes WHERE tablename = ? AND indexname = ?', [$table, $index])),
            default => false,
        };
    }
};
