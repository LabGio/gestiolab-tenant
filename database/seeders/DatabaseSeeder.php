<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\Customer;
use App\Models\Ddt;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Quote;
use App\Models\SalesCase;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkOrder;
use App\Models\WorkTeam;
use App\Services\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'testing')) {
            throw new LogicException('I dati demo sono disponibili solo in ambiente locale o testing.');
        }

        $auditConnection = config('audit.db_connection');
        config(['audit.db_connection' => DB::getDefaultConnection()]);
        try {
            $credentials = DB::transaction(function (): array {
                $this->callWith(RolesAndPermissionsSeeder::class, ['preserveExisting' => true]);
                $this->callWith(VatRateSeeder::class, ['preserveExisting' => true]);
                $this->callWith(NatureSeeder::class, ['preserveExisting' => true]);

                $credentials = [];
                foreach (['A', 'B'] as $label) {
                    $tenant = Tenant::create(['name' => "Azienda demo $label", 'status' => Tenant::STATUS_ACTIVE]);
                    $credentials[$tenant->id] = app(TenantContext::class)->runForJob($tenant->id, fn () => $this->seedTenant($tenant));
                }

                return $credentials;
            });
        } finally {
            config(['audit.db_connection' => $auditConnection]);
        }

        if (app()->environment('local') && $this->command) {
            $this->command->warn('Credenziali demo generate: conservarle in modo sicuro; non saranno mostrate nuovamente.');
            foreach ($credentials as $tenantId => $accounts) {
                foreach ($accounts as $email => $password) {
                    $this->command->line("Azienda $tenantId: $email / $password");
                }
            }
        }
    }

    private function seedTenant(Tenant $tenant): array
    {
        $this->call([
            CompanySettingSeeder::class,
            SmallBusinessChartOfAccountsSeeder::class,
            PaymentMethodSeeder::class,
        ]);

        $adminPassword = Str::random(48);
        $workerPassword = Str::random(48);
        $agentPassword = Str::random(48);
        $admin = new User([
            'name' => 'Amministratore demo',
            'email' => "admin+tenant-{$tenant->id}@gestiolab.test",
            'password' => $adminPassword,
        ]);
        $admin->tenant()->associate($tenant);
        $admin->save();
        $admin->assignRole('admin');

        $worker = new Worker([
            'name' => 'Operaio demo',
            'email' => "worker+tenant-{$tenant->id}@gestiolab.test",
            'password' => $workerPassword,
            'is_active' => true,
        ]);
        $worker->tenant()->associate($tenant);
        $worker->save();

        $agent = new Agent([
            'name' => 'Agente demo',
            'email' => "agent+tenant-{$tenant->id}@gestiolab.test",
            'password' => $agentPassword,
            'is_active' => true,
        ]);
        $agent->tenant()->associate($tenant);
        $agent->save();

        $customer = Customer::create([
            'customer_code' => 'DEMO-001',
            'company_name' => 'Cliente demo',
            'customer_type' => 'COMPANY',
            'status' => 'ACTIVE',
        ]);
        $category = ProductCategory::create(['name' => 'Prodotti demo']);
        $product = Product::create([
            'category_id' => $category->id, 'sku' => 'DEMO-001', 'name' => 'Prodotto demo',
            'cost_price' => 50, 'selling_price' => 100, 'vat_rate' => 22, 'is_active' => true,
        ]);
        $line = [
            'product_id' => $product->id, 'nameproduct' => $product->name,
            'quantity' => 1, 'price' => 100, 'subtotal' => 100, 'vat_rate' => 22,
        ];

        $quote = Quote::create(['customer_id' => $customer->id, 'quote_date' => now(), 'total' => 100, 'status' => 'draft']);
        $quote->items()->create($line);
        $order = Order::create(['customer_id' => $customer->id, 'quote_id' => $quote->id, 'order_date' => now(), 'total' => 100, 'status' => 'pending']);
        $orderItem = $order->items()->create($line);
        $ddt = Ddt::create(['customer_id' => $customer->id, 'order_id' => $order->id, 'ddt_date' => now(), 'total' => 100, 'status' => 'draft']);
        $ddt->items()->create($line + ['order_item_id' => $orderItem->id]);
        $invoice = Invoice::create(['customer_id' => $customer->id, 'invoice_date' => now(), 'total' => 122, 'status' => 'draft']);
        $invoice->items()->create($line);

        $team = WorkTeam::create(['name' => 'Squadra demo', 'is_active' => true]);
        $team->workers()->attach($worker->id);
        $ticket = Ticket::create(['customer_id' => $customer->id, 'title' => 'Intervento demo', 'status' => 'open']);
        $workOrder = WorkOrder::create([
            'work_orderable_type' => Ticket::class, 'work_orderable_id' => $ticket->id,
            'team_id' => $team->id, 'status' => WorkOrder::STATUS_OPEN,
        ]);
        $workOrder->workers()->attach($worker->id);
        SalesCase::create([
            'customer_id' => $customer->id, 'agent_id' => $agent->id, 'product_id' => $product->id,
            'title' => 'Vendita demo', 'status' => SalesCase::STATUS_PENDING,
        ]);

        return [
            $admin->email => $adminPassword,
            $worker->email => $workerPassword,
            $agent->email => $agentPassword,
        ];
    }
}
