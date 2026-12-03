<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\Customer;
use App\Models\CodiceIva;
use App\Models\Ddt;
use App\Models\FatturapaNotification;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\Worker;
use App\Services\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantDatabaseIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_subject_creator_must_belong_to_the_same_tenant(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $local = User::factory()->create(['tenant_id' => $a->id]);
        $foreign = User::factory()->create(['tenant_id' => $b->id]);
        $subject = DB::table('subjects')->insertGetId([
            'tenant_id' => $a->id, 'company_name' => 'Cliente', 'created_by' => $local->id,
        ]);
        $this->assertMysqlError(1452, fn () => DB::table('subjects')->where('id', $subject)->update(['created_by' => $foreign->id]));
        $this->assertMysqlError(1452, fn () => DB::table('subjects')->where('id', $subject)->update(['created_by' => 99999999]));
        $this->assertMysqlError(1451, fn () => DB::table('users')->where('id', $local->id)->delete());
        DB::table('subjects')->where('id', $subject)->update(['created_by' => null]);
        DB::table('users')->where('id', $local->id)->delete();
        $this->assertDatabaseMissing('users', ['id' => $local->id]);
    }

    public function test_mysql_enforces_ownership_and_same_tenant_product_category(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $categoryA = DB::table('product_categories')->insertGetId(['tenant_id' => $a->id, 'name' => 'A']);
        $categoryB = DB::table('product_categories')->insertGetId(['tenant_id' => $b->id, 'name' => 'B']);
        $product = [
            'tenant_id' => $a->id, 'category_id' => $categoryA,
            'sku' => 'SKU', 'name' => 'Prodotto', 'cost_price' => 1, 'selling_price' => 2,
        ];
        $id = DB::table('products')->insertGetId($product);
        $this->assertDatabaseHas('products', ['id' => $id, 'tenant_id' => $a->id]);

        $this->assertMysqlError(1452, fn () => DB::table('products')->where('id', $id)->update(['category_id' => $categoryB]));
        $this->assertMysqlError(1452, fn () => DB::table('products')->where('id', $id)->update(['tenant_id' => $b->id]));
        $this->assertMysqlError(1048, fn () => DB::table('products')->where('id', $id)->update(['tenant_id' => null]));
        $this->assertMysqlError(1062, fn () => DB::table('products')->insert($product));

        $product['tenant_id'] = $b->id;
        $product['category_id'] = $categoryB;
        DB::table('products')->insert($product);
        DB::table('product_categories')->where('id', $categoryA)->delete();
        $this->assertNull(DB::table('products')->where('id', $id)->value('category_id'));
    }

    public function test_mysql_enforces_both_sides_of_the_worker_pivot_and_preserves_cascade(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $team = DB::table('work_teams')->insertGetId(['tenant_id' => $a->id, 'name' => 'A']);
        $workerA = new Worker(['name' => 'A', 'email' => 'a@example.test', 'password' => 'test']);
        $workerA->tenant()->associate($a);
        $workerA->save();
        $workerB = new Worker(['name' => 'B', 'email' => 'b@example.test', 'password' => 'test']);
        $workerB->tenant()->associate($b);
        $workerB->save();

        $this->assertMysqlError(1452, fn () => DB::table('work_team_worker')->insert([
            'tenant_id' => $a->id, 'work_team_id' => $team, 'worker_id' => $workerB->id,
        ]));
        $this->assertMysqlError(1452, fn () => DB::table('work_team_worker')->insert([
            'tenant_id' => $b->id, 'work_team_id' => $team, 'worker_id' => $workerB->id,
        ]));

        DB::table('work_team_worker')->insert(['tenant_id' => $a->id, 'work_team_id' => $team, 'worker_id' => $workerA->id]);
        DB::table('work_teams')->where('id', $team)->delete();
        $this->assertDatabaseMissing('work_team_worker', ['work_team_id' => $team, 'worker_id' => $workerA->id]);
    }

    public function test_mysql_rejects_cross_tenant_document_children_even_when_using_raw_sql(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        [$orderA, $productA] = $this->documentAndProduct($a);
        [$orderB, $productB] = $this->documentAndProduct($b);
        $item = [
            'tenant_id' => $a->id, 'order_id' => $orderA->id, 'product_id' => $productA->id,
            'nameproduct' => 'Prodotto', 'quantity' => 1, 'price' => 1, 'subtotal' => 1,
        ];
        $itemId = DB::table('order_items')->insertGetId($item);
        $this->assertMysqlError(1452, fn () => DB::table('order_items')->where('id', $itemId)->update(['order_id' => $orderB->id]));
        $this->assertMysqlError(1452, fn () => DB::table('order_items')->where('id', $itemId)->update(['product_id' => $productB->id]));
        $item['order_id'] = $orderB->id;
        $this->assertMysqlError(1452, fn () => DB::table('order_items')->insert($item));
        DB::table('orders')->where('id', $orderA->id)->delete();
        $this->assertDatabaseMissing('order_items', ['id' => $itemId]);
    }

    public function test_serial_numbers_are_unique_per_tenant_and_require_a_local_product(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        [, $productA] = $this->documentAndProduct($a);
        [, $productB] = $this->documentAndProduct($b);
        DB::table('product_serials')->insert([
            'tenant_id' => $a->id, 'product_id' => $productA->id, 'serial_number' => 'SER-1',
        ]);
        DB::table('product_serials')->insert([
            'tenant_id' => $b->id, 'product_id' => $productB->id, 'serial_number' => 'SER-1',
        ]);
        $this->assertMysqlError(1062, fn () => DB::table('product_serials')->insert([
            'tenant_id' => $a->id, 'product_id' => $productA->id, 'serial_number' => 'SER-1',
        ]));
        $this->assertMysqlError(1452, fn () => DB::table('product_serials')->insert([
            'tenant_id' => $a->id, 'product_id' => $productB->id, 'serial_number' => 'SER-2',
        ]));
    }

    public function test_fatturapa_notification_identifiers_are_unique_per_tenant(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $notification = [
            'tenant_id' => $a->id, 'fatturapa_notification_id' => 'NOTIFICA-1',
            'notification_type' => 'test', 'status' => 'pending', 'notification_data' => '{}',
        ];
        $idA = DB::table('fatturapa_notifications')->insertGetId($notification);
        $notification['tenant_id'] = $b->id;
        $idB = DB::table('fatturapa_notifications')->insertGetId($notification);
        $this->assertMysqlError(1062, fn () => DB::table('fatturapa_notifications')->insert($notification));
        $notification['fatturapa_notification_id'] = null;
        DB::table('fatturapa_notifications')->insert([$notification, $notification]);
        app(TenantContext::class)->runForJob($a->id, function () use ($idA, $idB) {
            $this->assertNotNull(FatturapaNotification::find($idA));
            $this->assertNull(FatturapaNotification::find($idB));
        });
    }

    public function test_new_tenants_receive_separate_default_ddt_options(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        foreach ([
            'ddt_goods_appearances' => ['Scatole', 3],
            'ddt_transportation_methods' => ['Mittente', 3],
            'ddt_freight_types' => ['Franco', 3],
            'ddt_reasons' => ['Vendita', 4],
        ] as $table => [$default, $count]) {
            foreach ([$a, $b] as $tenant) {
                $this->assertSame($count, DB::table($table)->where('tenant_id', $tenant->id)->count());
                $this->assertSame($default, DB::table($table)->where('tenant_id', $tenant->id)->where('is_default', true)->value('name'));
            }
        }
    }

    public function test_mysql_enforces_polymorphic_tenant_ownership_and_restricts_deletion(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        [$ddtA, $unassignedDdtA, $workOrder] = app(TenantContext::class)->runForJob($a->id, function () {
            $customer = Customer::create([
                'customer_code' => 'A', 'company_name' => 'Cliente A',
                'customer_type' => 'COMPANY', 'status' => 'ACTIVE',
            ]);
            $ddt = Ddt::create(['customer_id' => $customer->id, 'ddt_date' => '2026-12-02']);
            $unassignedDdt = Ddt::create(['customer_id' => $customer->id, 'ddt_date' => '2026-12-02']);
            $workOrder = WorkOrder::create(['work_orderable_type' => Ddt::class, 'work_orderable_id' => $ddt->id]);
            return [$ddt, $unassignedDdt, $workOrder];
        });
        $actorA = User::factory()->create(['tenant_id' => $a->id]);
        $actorB = User::factory()->create(['tenant_id' => $b->id]);
        DB::table('work_orders')->where('id', $workOrder->id)->update([
            'closed_by_type' => User::class, 'closed_by_id' => $actorA->id,
        ]);

        $this->assertMysqlError(1452, fn () => DB::table('work_orders')->where('id', $workOrder->id)->update(['closed_by_id' => $actorB->id]));
        $this->assertMysqlError(3819, fn () => DB::table('work_orders')->where('id', $workOrder->id)->update(['work_orderable_type' => User::class]));
        $this->assertMysqlError(3819, fn () => DB::table('work_orders')->where('id', $workOrder->id)->update(['work_orderable_type' => null]));
        $this->assertMysqlError(1452, fn () => DB::table('work_orders')->insert([
            'tenant_id' => $b->id, 'work_orderable_type' => Ddt::class, 'work_orderable_id' => $unassignedDdtA->id,
        ]));
        $this->assertMysqlError(1451, fn () => DB::table('ddts')->where('id', $ddtA->id)->delete());
        $this->assertMysqlError(1451, fn () => DB::table('users')->where('id', $actorA->id)->delete());
    }

    public function test_mysql_checks_agenda_actor_types_pairs_and_tenant_on_insert_and_update(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $userA = User::factory()->create(['tenant_id' => $a->id]);
        $userB = User::factory()->create(['tenant_id' => $b->id]);
        $item = DB::table('agenda_items')->insertGetId([
            'tenant_id' => $a->id, 'reason' => 'Evento', 'scheduled_at' => now(),
            'created_by_type' => User::class, 'created_by_id' => $userA->id,
        ]);

        foreach (['created_by', 'updated_by'] as $prefix) {
            $this->assertMysqlError(1452, fn () => DB::table('agenda_items')->where('id', $item)->update([
                "{$prefix}_type" => User::class, "{$prefix}_id" => $userB->id,
            ]));
            $this->assertMysqlError(3819, fn () => DB::table('agenda_items')->where('id', $item)->update([
                "{$prefix}_type" => Ddt::class, "{$prefix}_id" => $userA->id,
            ]));
            $this->assertMysqlError(3819, fn () => DB::table('agenda_items')->where('id', $item)->update([
                "{$prefix}_type" => User::class, "{$prefix}_id" => null,
            ]));
            $this->assertMysqlError(3819, fn () => DB::table('agenda_items')->where('id', $item)->update([
                "{$prefix}_type" => null, "{$prefix}_id" => $userA->id,
            ]));
        }
        $this->assertMysqlError(1451, fn () => DB::table('users')->where('id', $userA->id)->delete());
    }

    public function test_vat_codes_and_account_links_are_isolated_by_tenant(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $accounts = [];
        foreach ([$a, $b] as $tenant) {
            $piano = DB::table('piani_dei_conti')->insertGetId(['tenant_id' => $tenant->id, 'name' => 'Piano']);
            $accounts[] = DB::table('conti')->insertGetId([
                'tenant_id' => $tenant->id, 'piano_dei_conti_id' => $piano,
                'code' => '1', 'name' => 'Conto', 'type' => 'asset',
            ]);
        }
        [$accountA, $accountB] = $accounts;
        $vatA = DB::table('codici_iva')->insertGetId([
            'tenant_id' => $a->id, 'code' => 'IVA22', 'description' => 'IVA', 'conto_vendite_id' => $accountA,
        ]);
        $vatB = DB::table('codici_iva')->insertGetId([
            'tenant_id' => $b->id, 'code' => 'IVA22', 'description' => 'IVA', 'conto_vendite_id' => $accountB,
        ]);

        $this->assertMysqlError(1062, fn () => DB::table('codici_iva')->insert([
            'tenant_id' => $a->id, 'code' => 'IVA22', 'description' => 'Duplicato',
        ]));
        $this->assertMysqlError(1048, fn () => DB::table('codici_iva')->where('id', $vatA)->update(['tenant_id' => null]));
        $this->assertMysqlError(1452, fn () => DB::table('codici_iva')->where('id', $vatA)->update(['conto_vendite_id' => $accountB]));
        $this->assertMysqlError(1452, fn () => DB::table('conti')->where('id', $accountA)->update(['default_codice_iva_id' => $vatB]));
        DB::table('conti')->where('id', $accountA)->update(['default_codice_iva_id' => $vatA]);
        $item = app(TenantContext::class)->runForJob($a->id, function () use ($vatA) {
            $invoice = Invoice::factory()->create();
            $product = Product::factory()->create();
            return $invoice->items()->create([
                'product_id' => $product->id, 'nameproduct' => 'Prodotto',
                'quantity' => 1, 'price' => 1, 'subtotal' => 1, 'codice_iva_id' => $vatA,
            ]);
        });
        $this->assertMysqlError(1452, fn () => DB::table('invoice_items')->where('id', $item->id)->update(['codice_iva_id' => $vatB]));
        app(TenantContext::class)->runForJob($a->id, function () use ($vatA, $vatB) {
            $this->assertNotNull(CodiceIva::find($vatA));
            $this->assertNull(CodiceIva::find($vatB));
        });
        DB::table('codici_iva')->where('id', $vatA)->delete();
        $this->assertNull(DB::table('conti')->where('id', $accountA)->value('default_codice_iva_id'));
        $this->assertNull(DB::table('invoice_items')->where('id', $item->id)->value('codice_iva_id'));
    }

    private function documentAndProduct(Tenant $tenant): array
    {
        return app(TenantContext::class)->runForJob($tenant->id, function () use ($tenant) {
            $customer = Customer::create([
                'customer_code' => 'C-' . $tenant->id, 'company_name' => 'Cliente',
                'customer_type' => 'COMPANY', 'status' => 'ACTIVE',
            ]);
            $category = ProductCategory::create(['name' => 'Categoria']);
            $product = Product::create([
                'category_id' => $category->id, 'sku' => 'SKU', 'name' => 'Prodotto',
                'cost_price' => 1, 'selling_price' => 2,
            ]);
            $order = Order::create([
                'customer_id' => $customer->id, 'order_date' => '2026-12-02', 'total' => 1,
            ]);

            return [$order, $product];
        });
    }

    private function assertMysqlError(int $code, callable $operation): void
    {
        try {
            $operation();
            $this->fail("MySQL avrebbe dovuto restituire l'errore $code.");
        } catch (QueryException $exception) {
            $this->assertSame($code, $exception->errorInfo[1]);
        }
    }
}
