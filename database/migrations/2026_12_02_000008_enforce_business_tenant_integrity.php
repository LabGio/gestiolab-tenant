<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'company_settings', 'company_addresses', 'subjects', 'addresses', 'contacts',
        'product_categories', 'products', 'orders', 'quotes', 'ddts', 'invoices',
        'credit_notes', 'order_items', 'quote_items', 'ddt_items', 'invoice_items',
        'credit_note_items', 'piani_dei_conti', 'conti', 'prima_note',
        'movimenti_contabili', 'scadenze', 'pagamenti', 'pagamento_scadenza',
        'work_teams', 'work_team_worker', 'work_orders', 'work_order_time_entries',
        'work_order_signatures', 'sales_cases', 'agenda_items', 'agenda_item_reminders',
        'tickets', 'ticket_work_logs', 'stock_movements', 'product_serials',
        'received_invoices', 'received_invoice_lines', 'supplier_product_aliases',
        'supplier_product_code_aliases', 'supplier_unmatched_products',
        'fatturapa_notifications', 'advance_invoice_relations', 'customer_subscriptions',
        'subscriptions', 'ddt_freight_types', 'ddt_goods_appearances', 'ddt_item_serials',
        'ddt_reasons', 'ddt_transportation_methods', 'inbound_ddt_items', 'inbound_ddts',
        'payment_methods', 'processing_types', 'third_party_price_lists', 'work_order_worker',
    ];

    // Each entry supplements an existing single-column foreign key.
    private const RELATIONS = [
        'addresses' => ['customer_id' => 'subjects'],
        'advance_invoice_relations' => ['advance_invoice_id' => 'invoices', 'final_invoice_id' => 'invoices'],
        'agenda_item_reminders' => ['agenda_item_id' => 'agenda_items'],
        'agenda_items' => ['assigned_agent_id' => 'agents', 'assigned_worker_id' => 'workers', 'recurrence_parent_id' => 'agenda_items', 'subject_id' => 'subjects'],
        'company_addresses' => ['company_setting_id' => 'company_settings'],
        'contacts' => ['customer_id' => 'subjects'],
        'conti' => ['parent_id' => 'conti', 'piano_dei_conti_id' => 'piani_dei_conti'],
        'credit_note_items' => ['credit_note_id' => 'credit_notes', 'product_id' => 'products'],
        'credit_notes' => ['customer_id' => 'subjects', 'invoice_id' => 'invoices'],
        'customer_subscriptions' => ['customer_id' => 'subjects', 'subscription_id' => 'subscriptions'],
        'ddt_item_serials' => ['ddt_item_id' => 'ddt_items', 'product_serial_id' => 'product_serials'],
        'ddt_items' => ['ddt_id' => 'ddts', 'invoice_item_id' => 'invoice_items', 'order_item_id' => 'order_items', 'processing_type_id' => 'processing_types', 'product_id' => 'products', 'third_party_price_list_id' => 'third_party_price_lists'],
        'ddts' => ['customer_id' => 'subjects', 'inbound_ddt_id' => 'inbound_ddts', 'invoice_id' => 'invoices', 'order_id' => 'orders', 'principal_customer_id' => 'subjects', 'shipping_address_id' => 'addresses', 'work_order_id' => 'work_orders'],
        'fatturapa_notifications' => ['credit_note_id' => 'credit_notes', 'invoice_id' => 'invoices', 'parent_notification_id' => 'fatturapa_notifications', 'received_invoice_id' => 'received_invoices'],
        'inbound_ddt_items' => ['inbound_ddt_id' => 'inbound_ddts', 'product_id' => 'products'],
        'inbound_ddts' => ['created_by' => 'users', 'principal_customer_id' => 'subjects'],
        'invoice_items' => ['conto_id' => 'conti', 'invoice_id' => 'invoices', 'product_id' => 'products'],
        'invoices' => ['customer_id' => 'subjects', 'customer_subscription_id' => 'customer_subscriptions', 'final_invoice_id' => 'invoices', 'order_id' => 'orders', 'payment_method_id' => 'payment_methods', 'shipping_address_id' => 'addresses'],
        'movimenti_contabili' => ['conto_id' => 'conti', 'prima_nota_id' => 'prima_note'],
        'order_items' => ['order_id' => 'orders', 'product_id' => 'products'],
        'orders' => ['customer_id' => 'subjects', 'quote_id' => 'quotes'],
        'pagamenti' => ['company_setting_id' => 'company_settings', 'invoice_id' => 'invoices', 'prima_nota_id' => 'prima_note', 'received_invoice_id' => 'received_invoices'],
        'pagamento_scadenza' => ['pagamento_id' => 'pagamenti', 'scadenza_id' => 'scadenze'],
        'piani_dei_conti' => ['company_setting_id' => 'company_settings'],
        'prima_note' => ['company_setting_id' => 'company_settings', 'invoice_id' => 'invoices', 'received_invoice_id' => 'received_invoices'],
        'product_categories' => ['parent_id' => 'product_categories'],
        'product_serials' => ['invoice_id' => 'invoices', 'invoice_item_id' => 'invoice_items', 'product_id' => 'products', 'received_invoice_id' => 'received_invoices'],
        'products' => ['category_id' => 'product_categories'],
        'quote_items' => ['product_id' => 'products', 'quote_id' => 'quotes'],
        'quotes' => ['customer_id' => 'subjects', 'parent_quote_id' => 'quotes', 'sales_case_id' => 'sales_cases'],
        'received_invoice_lines' => ['conto_id' => 'conti', 'product_id' => 'products', 'received_invoice_id' => 'received_invoices'],
        'received_invoices' => ['supplier_id' => 'subjects'],
        'sales_cases' => ['agent_id' => 'agents', 'created_by' => 'users', 'current_quote_id' => 'quotes', 'customer_id' => 'subjects', 'product_id' => 'products', 'updated_by' => 'users'],
        'scadenze' => ['company_setting_id' => 'company_settings', 'invoice_id' => 'invoices', 'prima_nota_id' => 'prima_note', 'received_invoice_id' => 'received_invoices'],
        'stock_movements' => ['created_by' => 'users', 'ddt_id' => 'ddts', 'product_id' => 'products', 'received_invoice_id' => 'received_invoices', 'received_invoice_line_id' => 'received_invoice_lines'],
        'subjects' => ['payment_method_id' => 'payment_methods'],
        'supplier_product_aliases' => ['product_id' => 'products', 'supplier_id' => 'subjects'],
        'supplier_product_code_aliases' => ['product_id' => 'products', 'supplier_id' => 'subjects'],
        'supplier_unmatched_products' => ['resolved_product_id' => 'products', 'supplier_id' => 'subjects'],
        'third_party_price_lists' => ['principal_customer_id' => 'subjects', 'processing_type_id' => 'processing_types', 'product_id' => 'products'],
        'ticket_work_logs' => ['ticket_id' => 'tickets', 'user_id' => 'users'],
        'tickets' => ['customer_id' => 'subjects', 'customer_subscription_id' => 'customer_subscriptions', 'invoice_id' => 'invoices'],
        'work_order_signatures' => ['work_order_id' => 'work_orders'],
        'work_order_time_entries' => ['work_order_id' => 'work_orders', 'worker_id' => 'workers'],
        'work_order_worker' => ['work_order_id' => 'work_orders', 'worker_id' => 'workers'],
        'work_orders' => ['ddt_id' => 'ddts', 'team_id' => 'work_teams'],
        'work_team_worker' => ['work_team_id' => 'work_teams', 'worker_id' => 'workers'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            throw new RuntimeException('La migrazione dei vincoli tenant richiede MySQL.');
        }

        $this->assertCompatibleData();

        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedBigInteger('tenant_id')->nullable(false)->change();
            });
        }

        foreach ($this->parentTables() as $parent) {
            Schema::table($parent, function (Blueprint $table) use ($parent) {
                $table->unique([$this->parentKey($parent), 'tenant_id'], $this->indexName($parent));
            });
        }

        foreach (self::RELATIONS as $child => $relations) {
            foreach ($relations as $column => $parent) {
                Schema::table($child, function (Blueprint $table) use ($child, $column, $parent) {
                    $table->foreign([$column, 'tenant_id'], $this->foreignName($child, $column))
                        ->references([$this->parentKey($parent), 'tenant_id'])->on($parent)
                        ->restrictOnDelete()->restrictOnUpdate();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::RELATIONS as $child => $relations) {
            foreach ($relations as $column => $parent) {
                Schema::table($child, function (Blueprint $table) use ($child, $column) {
                    $table->dropForeign($this->foreignName($child, $column));
                });
            }
        }

        foreach ($this->parentTables() as $parent) {
            Schema::table($parent, function (Blueprint $table) use ($parent) {
                $table->dropUnique($this->indexName($parent));
            });
        }

        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedBigInteger('tenant_id')->nullable()->change();
            });
        }
    }

    private function assertCompatibleData(): void
    {
        $problems = [];
        foreach (self::TABLES as $table) {
            if (DB::table($table)->whereNull('tenant_id')->exists()) {
                $problems[] = "$table: tenant_id NULL";
            }
        }

        foreach (self::RELATIONS as $child => $relations) {
            foreach ($relations as $column => $parent) {
                $invalid = DB::table("$child as child")
                    ->leftJoin("$parent as parent", "child.$column", '=', 'parent.' . $this->parentKey($parent))
                    ->whereNotNull("child.$column")
                    ->where(function ($query) {
                        $query->whereNull('parent.tenant_id')
                            ->orWhereColumn('child.tenant_id', '!=', 'parent.tenant_id');
                    })->exists();
                if ($invalid) {
                    $problems[] = "$child.$column: riferimento senza tenant o tra tenant diversi";
                }
            }
        }

        if ($problems !== []) {
            throw new RuntimeException("Impossibile applicare i vincoli tenant:\n" . implode("\n", $problems));
        }
    }

    private function parentTables(): array
    {
        $parents = [];
        foreach (self::RELATIONS as $relations) {
            $parents = array_merge($parents, array_values($relations));
        }

        return array_values(array_unique($parents));
    }

    private function parentKey(string $table): string
    {
        return $table === 'addresses' ? 'address_id' : 'id';
    }

    private function indexName(string $table): string
    {
        return 'tenant_ref_' . $table;
    }

    private function foreignName(string $table, string $column): string
    {
        return 'tenant_fk_' . substr(hash('sha256', "$table.$column"), 0, 20);
    }
};
