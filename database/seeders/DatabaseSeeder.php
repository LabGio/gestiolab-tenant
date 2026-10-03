<?php

namespace Database\Seeders;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Keep seeding safe by default
        $this->truncateDomainTables();

        $this->call([
            RolesAndPermissionsSeeder::class,
            PortalAccessSeeder::class,
            VatRateSeeder::class,
            NatureSeeder::class,
            PaymentMethodSeeder::class,
            CustomerSeeder::class,
            AddressSeeder::class,
            ContactSeeder::class,
            TicketWorkOrderDemoSeeder::class,
            ProductCategorySeeder::class,
            ProductSeeder::class,
            SalesAgentDemoSeeder::class,
            QuoteSeeder::class,
            OrderSeeder::class,
            DdtSeeder::class,
            InvoiceSeeder::class,
            CompanySettingSeeder::class,
            SmallBusinessChartOfAccountsSeeder::class,
            ItalianCitiesSeeder::class,
        ]);
    }

    private function truncateDomainTables(): void
    {
        if (app()->environment('production')) {
            return;
        }

        $tables = [
            // Children first
            'work_order_signatures',
            'work_order_time_entries',
            'work_order_worker',
            'work_team_worker',
            'work_orders',
            'ticket_work_logs',
            'tickets',
            'sales_cases',
            'movimenti_contabili',
            'pagamento_scadenza',
            'pagamenti',
            'scadenze',
            'prima_note',
            'invoice_items',
            'ddt_items',
            'order_items',
            'quote_items',
            'supplier_product_aliases',
            'supplier_unmatched_products',
            'received_invoice_lines',
            'received_invoices',
            'codici_iva',
            'conti',
            'piani_dei_conti',
            'invoices',
            'ddts',
            'orders',
            'quotes',
            'agents',
            'products',
            'product_categories',
            'contacts',
            'addresses',
            'subjects',
            'payment_methods',
            'work_teams',
        ];

        Schema::disableForeignKeyConstraints();
        try {
            foreach ($tables as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->truncate();
                }
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
}
