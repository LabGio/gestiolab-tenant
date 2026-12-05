<?php

namespace Tests\Feature;

use App\Models\AgendaItem;
use App\Models\Agent;
use App\Models\CodiceIva;
use App\Models\CompanySetting;
use App\Models\Conto;
use App\Models\Customer;
use App\Models\Ddt;
use App\Models\ProcessingType;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Subject;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\ThirdPartyPriceList;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkOrder;
use App\Models\Ticket;
use App\Services\AgendaService;
use App\Services\TenantContext;
use App\Support\TenantTransitionLock;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\PortalAccessSeeder;
use Database\Seeders\SalesAgentDemoSeeder;
use Database\Seeders\SmallBusinessChartOfAccountsSeeder;
use Database\Seeders\TicketWorkOrderDemoSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\LegacyBusinessTestCase as TestCase;

class TenantCriticalAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_document_and_signature_paths_reject_symlinks(): void
    {
        $token = tempnam(sys_get_temp_dir(), 'tenant-storage-');
        $this->assertNotFalse($token);
        $base = $token.'-storage';
        $local = $base.'/local';
        $signatures = $base.'/signatures';
        $tenantId = app(TenantContext::class)->current()->id;
        $ddt = Ddt::factory()->create();
        $tenantPath = $local.'/tenants/'.$tenantId;
        $invoiceDirectory = $tenantPath.'/fatturapa/invoices/invoice-1';
        $signatureDirectory = $signatures.'/tenant-'.$tenantId.'/ddt';
        $invoiceLink = $invoiceDirectory.'/test.xml';
        $signatureName = 'ddt_'.$ddt->id.'_driver_test.png';
        $signaturePath = 'tenant-'.$tenantId.'/ddt/'.$signatureName;
        $signatureLink = $signatureDirectory.'/'.$signatureName;
        $localDisk = \Illuminate\Support\Facades\Storage::disk('local');
        $signatureDisk = \Illuminate\Support\Facades\Storage::disk('signatures');

        try {
            $this->assertTrue(mkdir($local.'/tenants', 0700, true));
            $this->assertTrue(mkdir($signatureDirectory, 0700, true));
            $this->assertNotFalse(file_put_contents($base.'/target', 'private'));
            \Illuminate\Support\Facades\Storage::set('local', \Illuminate\Support\Facades\Storage::build(['driver' => 'local', 'root' => $local]));
            \Illuminate\Support\Facades\Storage::set('signatures', \Illuminate\Support\Facades\Storage::build(['driver' => 'local', 'root' => $signatures]));

            $invoice = new \App\Models\Invoice();
            $invoice->forceFill(['id' => 1, 'tenant_id' => $tenantId]);
            $expected = 'tenants/'.$tenantId.'/fatturapa/invoices/invoice-1/test.xml';
            $this->assertSame($expected, \App\Services\TenantFatturapaStorage::documentPath('invoices', 'test.xml', $invoice));

            $this->assertTrue(symlink($local, $base.'/local-link'));
            \Illuminate\Support\Facades\Storage::set('local', \Illuminate\Support\Facades\Storage::build(['driver' => 'local', 'root' => $base.'/local-link']));
            try {
                \App\Services\TenantFatturapaStorage::documentPath('invoices', 'test.xml', $invoice);
                $this->fail('Una radice storage collegata tramite symlink non deve essere seguita.');
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }
            \Illuminate\Support\Facades\Storage::set('local', \Illuminate\Support\Facades\Storage::build(['driver' => 'local', 'root' => $local]));
            $this->assertTrue(symlink($base, $tenantPath));
            try {
                \App\Services\TenantFatturapaStorage::documentPath('invoices', 'test.xml', $invoice);
                $this->fail('Un symlink di directory non deve essere seguito.');
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }
            unlink($tenantPath);
            $this->assertTrue(mkdir($invoiceDirectory, 0700, true));
            $this->assertTrue(symlink($base.'/target', $invoiceLink));
            $this->assertTrue(symlink($base.'/target', $signatureLink));
            foreach ([
                fn () => \App\Services\TenantFatturapaStorage::assertDocumentPath($expected, 'invoices', $invoice),
                fn () => \App\Services\TenantSignatureStorage::ddt($ddt, 'driver', $signaturePath),
            ] as $check) {
                try {
                    $check();
                    $this->fail('Un symlink di file non deve essere seguito.');
                } catch (AuthorizationException) {
                    $this->assertTrue(true);
                }
            }
            $admin = auth()->user();
            $admin->assignRole(Role::findOrCreate('admin'));
            $ddt->forceFill(['driver_signature_path' => $signaturePath])->save();
            $this->actingAs($admin)->get(route('ddts.signature-image', [$ddt, 'driver']))->assertForbidden();
            $this->put(route('ddts.signatures.update', $ddt), ['driver_signature_clear' => '1'])->assertForbidden();
            $this->assertSame($signaturePath, $ddt->fresh()->driver_signature_path);
            unlink($signatureLink);
            rmdir($signatureDirectory);
            $this->assertTrue(symlink($base, $signatureDirectory));
            $ddt->forceFill(['driver_signature_path' => null])->save();
            $this->put(route('ddts.signatures.update', $ddt), [
                'driver_signature_data' => 'data:image/png;base64,'.base64_encode('test'),
            ])->assertForbidden();
            $this->assertNull($ddt->fresh()->driver_signature_path);
            $this->assertSame('private', file_get_contents($base.'/target'));
        } finally {
            \Illuminate\Support\Facades\Storage::set('local', $localDisk);
            \Illuminate\Support\Facades\Storage::set('signatures', $signatureDisk);
            foreach ([$invoiceLink, $signatureLink, $signatureDirectory, $tenantPath, $base.'/local-link'] as $path) {
                if (is_link($path)) {
                    unlink($path);
                }
            }
            foreach ([$invoiceDirectory, dirname($invoiceDirectory), dirname(dirname($invoiceDirectory)), $tenantPath,
                $local.'/tenants', $local, $signatureDirectory, dirname($signatureDirectory), $signatures] as $directory) {
                if (is_dir($directory)) {
                    rmdir($directory);
                }
            }
            if (is_file($base.'/target')) {
                unlink($base.'/target');
            }
            if (is_dir($base)) {
                rmdir($base);
            }
            unlink($token);
        }
    }

    public function test_audit_uses_route_template_without_path_or_query_secrets(): void
    {
        $company = CompanySetting::factory()->create(['is_active' => true]);
        $contexts = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$contexts): void {
            if ($event->message === 'db.model.updated' && ($event->context['model']['type'] ?? null) === CompanySetting::class) {
                $contexts[] = $event->context;
            }
        });
        Route::middleware('web')->post('/test-audit/{token}', function () use ($company): string {
            $company->update(['company_name' => 'Nome aggiornato']);
            return 'ok';
        });

        $this->post('/test-audit/synthetic-path-secret?token=synthetic-query-secret')->assertOk();
        $this->assertNotEmpty($contexts);
        $this->assertSame('test-audit/{token}', $contexts[0]['request']['url']);
        $content = json_encode($contexts, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('synthetic-path-secret', $content);
        $this->assertStringNotContainsString('synthetic-query-secret', $content);
    }

    public function test_business_admin_cannot_read_or_delete_audit_logs(): void
    {
        $admin = auth()->user();
        Role::findOrCreate('admin');
        $admin->assignRole('admin');
        $other = Tenant::create(['name' => 'Altro', 'status' => Tenant::STATUS_ACTIVE]);
        $currentId = app(TenantContext::class)->current()->id;
        DB::table('audit_logs')->insert([
            ['tenant_id' => $currentId, 'level' => 'INFO', 'message' => 'log corrente'],
            ['tenant_id' => $other->id, 'level' => 'INFO', 'message' => 'log altro'],
            ['tenant_id' => null, 'level' => 'INFO', 'message' => 'log piattaforma'],
        ]);

        $this->get('/audit-logs')->assertNotFound();
        $this->delete('/audit-logs')->assertNotFound();
        $this->get(route('platform.audit'))->assertRedirect(route('login'));

        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $currentId, 'message' => 'log corrente']);
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $other->id, 'message' => 'log altro']);
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => null, 'message' => 'log piattaforma']);
    }

    public function test_audit_retention_deletes_only_expired_events_from_all_tenants(): void
    {
        $name = 'audit_retention_isolated_test';
        $original = config('audit.db_connection');
        config()->set("database.connections.$name", config('database.connections.'.config('database.default')));
        $connection = DB::connection($name);
        $connection->statement('CREATE TEMPORARY TABLE audit_logs (id INTEGER PRIMARY KEY, tenant_id INTEGER NULL, created_at TIMESTAMP NOT NULL)');
        try {
            config()->set('audit.db_connection', $name);
            \Illuminate\Support\Carbon::setTestNow('2026-03-01 12:00:00');
            $connection->table('audit_logs')->insert([
                ['id' => 1, 'tenant_id' => 1, 'created_at' => '2025-03-01 11:59:59'],
                ['id' => 2, 'tenant_id' => 2, 'created_at' => '2025-03-01 12:00:00'],
                ['id' => 3, 'tenant_id' => null, 'created_at' => '2025-02-01 12:00:00'],
                ['id' => 4, 'tenant_id' => 1, 'created_at' => '2025-03-01 12:00:01'],
                ['id' => 5, 'tenant_id' => 2, 'created_at' => '2026-02-01 12:00:00'],
            ]);
            $additional = [];
            for ($id = 10; $id < 1011; $id++) {
                $additional[] = ['id' => $id, 'tenant_id' => 1, 'created_at' => '2025-01-01 12:00:00'];
            }
            $connection->table('audit_logs')->insert($additional);
            $lock = \Mockery::mock(TenantTransitionLock::class);
            $lock->shouldReceive('checkBusinessOperation')->once();
            $this->app->instance(TenantTransitionLock::class, $lock);

            $this->artisan('audit:prune-expired')
                ->expectsOutput('Eventi audit scaduti eliminati: 1004.')
                ->assertSuccessful();
            $this->assertSame([4, 5], $connection->table('audit_logs')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all());
            $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
                ->first(fn ($event) => str_contains($event->command ?? '', 'audit:prune-expired'));
            $this->assertNotNull($event);
            $this->assertSame('0 0 * * *', $event->expression);
            $this->assertTrue($event->withoutOverlapping);
        } finally {
            config()->set('audit.db_connection', $original);
            \Illuminate\Support\Carbon::setTestNow();
            $connection->statement('DROP TEMPORARY TABLE IF EXISTS audit_logs');
            DB::purge($name);
        }
    }

    public function test_logos_are_tenant_separated_and_foreign_paths_cannot_be_deleted(): void
    {
        $admin = auth()->user();
        $admin->assignRole(Role::findOrCreate('admin'));
        $tenantId = app(TenantContext::class)->current()->id;
        $other = Tenant::create(['name' => 'Altra azienda', 'status' => Tenant::STATUS_ACTIVE]);
        $company = CompanySetting::factory()->create([
            'is_active' => true, 'logo_path' => 'storage/company-logos/legacy.png',
        ]);
        $root = tempnam(sys_get_temp_dir(), 'tenant-logos-');
        $this->assertNotFalse($root);
        unlink($root);
        mkdir($root);
        $disk = \Illuminate\Support\Facades\Storage::build(['driver' => 'local', 'root' => $root, 'throw' => true]);
        \Illuminate\Support\Facades\Storage::set('public', $disk);
        $legacy = 'company-logos/legacy.png';
        $foreign = "company-logos/tenant-{$other->id}/foreign.png";
        $newPath = null;
        try {
            $disk->put($legacy, 'legacy');
            $disk->put($foreign, 'foreign');
            $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=', true);
            $this->get(route('company.edit'))->assertSee('Il logo precedente non è più utilizzabile');
            $upload = UploadedFile::fake()->createWithContent('logo.png', $png);
            $this->put(route('company.update'), ['company_name' => 'Azienda', 'logo' => $upload])
                ->assertRedirect(route('company.index'))->assertSessionHas('success');
            $newPath = substr($company->fresh()->logo_path, 8);
            $this->assertStringStartsWith("company-logos/tenant-$tenantId/", $newPath);
            $this->assertTrue($disk->exists($newPath));
            $this->assertTrue($disk->exists($legacy));
            $this->get(route('company.logo', ['filename' => substr($newPath, strlen('company-logos/'))]))->assertOk();
            $ddt = Ddt::factory()->create();
            $html = view('ddts.pdf', ['ddt' => $ddt, 'companyData' => ['logo_path' => 'storage/'.$newPath]])->render();
            $this->assertStringContainsString($disk->path($newPath), $html);
            $oldPath = $newPath;
            $this->put(route('company.update'), [
                'company_name' => 'Azienda', 'logo' => UploadedFile::fake()->createWithContent('new.png', $png),
            ])->assertSessionHas('success');
            $newPath = substr($company->fresh()->logo_path, 8);
            $this->assertNotSame($oldPath, $newPath);
            $this->assertFalse($disk->exists($oldPath));
            $this->assertTrue($disk->exists($newPath));

            $company->forceFill(['logo_path' => 'storage/'.$foreign])->save();
            app(\App\Services\CompanyService::class)->clearCache();
            $this->put(route('company.update'), ['company_name' => 'Azienda', 'remove_logo' => '1'])->assertForbidden();
            $this->assertTrue($disk->exists($foreign));
            $this->assertSame('storage/'.$foreign, $company->fresh()->logo_path);
        } finally {
            $disk->delete($disk->allFiles("company-logos/tenant-$tenantId"));
            $disk->delete([$legacy, $foreign]);
            if (is_dir($root."/company-logos/tenant-$tenantId")) {
                rmdir($root."/company-logos/tenant-$tenantId");
            }
            rmdir($root."/company-logos/tenant-{$other->id}");
            rmdir($root.'/company-logos');
            rmdir($root);
            \Illuminate\Support\Facades\Storage::forgetDisk('public');
        }
    }

    public function test_validation_limits_business_tables_but_keeps_account_email_uniqueness_global(): void
    {
        $tenantId = app(TenantContext::class)->current()->id;
        $other = Tenant::create(['name' => 'Altro', 'status' => Tenant::STATUS_ACTIVE]);
        DB::table('product_categories')->insert([
            ['tenant_id' => $tenantId, 'name' => 'Categoria A'],
            ['tenant_id' => $other->id, 'name' => 'Categoria B'],
        ]);
        User::factory()->create(['tenant_id' => $other->id, 'email' => 'other@example.test']);

        $this->assertTrue(Validator::make(['name' => 'Categoria B'], ['name' => 'unique:product_categories,name'])->passes());
        $this->assertFalse(Validator::make(['name' => 'Categoria A'], ['name' => 'unique:product_categories,name'])->passes());
        $this->assertFalse(Validator::make(['name' => 'Categoria B'], ['name' => 'exists:product_categories,name'])->passes());
        $this->assertFalse(Validator::make(['email' => 'other@example.test'], ['email' => 'unique:users,email'])->passes());
    }

    public function test_worker_selection_and_binding_reject_another_tenant(): void
    {
        Role::findOrCreate('admin');
        auth()->user()->assignRole('admin');
        $other = Tenant::create(['name' => 'Altro', 'status' => Tenant::STATUS_ACTIVE]);
        $local = $this->worker('Locale', 'local@example.test', app(TenantContext::class)->current());
        $foreign = $this->worker('Esterno', 'foreign@example.test', $other);
        DB::table('work_teams')->insert(['tenant_id' => $other->id, 'name' => 'Squadra comune']);

        $this->get(route('work-teams.create'))->assertOk()->assertSee('Locale')->assertDontSee('Esterno');
        $this->get(route('workers.edit', $foreign))->assertNotFound();
        $this->post(route('work-teams.store'), [
            'name' => 'Squadra non valida', 'worker_ids' => [$foreign->id],
        ])->assertSessionHasErrors('worker_ids.0');
        $this->assertDatabaseMissing('work_teams', ['name' => 'Squadra non valida']);
        $this->post(route('work-teams.store'), [
            'name' => 'Squadra comune', 'worker_ids' => [$local->id],
        ])->assertRedirect(route('work-teams.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('work_team_worker', [
            'tenant_id' => $local->tenant_id, 'worker_id' => $local->id,
        ]);
    }

    public function test_price_list_csv_rejects_foreign_ids_and_rolls_back_previous_rows(): void
    {
        $context = app(TenantContext::class);
        $principal = Customer::factory()->create(['is_third_party_principal' => true]);
        $product = Product::factory()->create();
        $processing = ProcessingType::create(['name' => 'Locale', 'code' => 'LOCALE', 'is_active' => true]);
        $priceList = ThirdPartyPriceList::create([
            'principal_customer_id' => $principal->id,
            'product_id' => $product->id,
            'processing_type_id' => $processing->id,
            'unit_price' => 10,
            'currency' => 'EUR',
        ]);
        $other = Tenant::create(['name' => 'Altro', 'status' => Tenant::STATUS_ACTIVE]);
        $context->clear();
        [$foreignPrincipal, $foreignProduct, $foreignProcessing] = $context->runForJob($other->id, function () {
            return [
                Customer::factory()->create(['is_third_party_principal' => true])->id,
                Product::factory()->create()->id,
                ProcessingType::create(['name' => 'Esterno', 'code' => 'ESTERNO', 'is_active' => true])->id,
            ];
        });
        $context->resolveForGuard('web');

        $valid = [$principal->id, $product->id, $processing->id, 77];
        foreach ([
            [$foreignPrincipal, $product->id, $processing->id, 12],
            [$principal->id, $foreignProduct, $processing->id, 12],
            [$principal->id, $product->id, $foreignProcessing, 12],
        ] as $invalid) {
            $csv = "principal_customer_id,product_id,processing_type_id,unit_price\n"
                . implode(',', $valid) . "\n" . implode(',', $invalid) . "\n";
            $this->from('/')->post(route('third-party-price-lists.import'), [
                'csv_file' => UploadedFile::fake()->createWithContent('listino.csv', $csv),
            ])->assertRedirect('/')->assertSessionHasErrors('csv_file');
            $this->assertSame('10.00', $priceList->fresh()->unit_price);
            $this->assertSame(1, ThirdPartyPriceList::count());
        }

        $csv = "principal_customer_id,product_id,processing_type_id,unit_price\n" . implode(',', $valid) . "\n";
        $this->post(route('third-party-price-lists.import'), [
            'csv_file' => UploadedFile::fake()->createWithContent('listino.csv', $csv),
        ])->assertRedirect(route('third-party-price-lists.index'))->assertSessionHasNoErrors();
        $this->assertSame('77.00', $priceList->fresh()->unit_price);

        foreach ([
            "principal_customer_id,product_id\n{$principal->id},{$product->id}\n",
            "principal_customer_id,product_id,unit_price\n{$principal->id},{$product->id},non-valido\n",
        ] as $invalidCsv) {
            $this->from('/')->post(route('third-party-price-lists.import'), [
                'csv_file' => UploadedFile::fake()->createWithContent('listino.csv', $invalidCsv),
            ])->assertRedirect('/')->assertSessionHasErrors('csv_file');
            $this->assertSame('77.00', $priceList->fresh()->unit_price);
        }
    }

    public function test_validation_requires_context_and_filters_array_exists_rules(): void
    {
        Role::findOrCreate('admin');
        $tenantId = app(TenantContext::class)->current()->id;
        $other = Tenant::create(['name' => 'Altro', 'status' => Tenant::STATUS_ACTIVE]);
        DB::table('product_categories')->insert([
            ['tenant_id' => $tenantId, 'name' => 'Locale'],
            ['tenant_id' => $other->id, 'name' => 'Esterno'],
        ]);
        $rules = ['categories' => ['array', Rule::exists('product_categories', 'name')]];
        $this->assertTrue(Validator::make(['categories' => ['Locale']], $rules)->passes());
        $this->assertFalse(Validator::make(['categories' => ['Locale', 'Esterno']], $rules)->passes());
        $this->assertTrue(Validator::make(['role' => 'admin'], ['role' => 'exists:roles,name'])->passes());

        app(TenantContext::class)->clear();
        $this->expectException(AuthorizationException::class);
        Validator::make(['name' => 'Locale'], ['name' => 'exists:product_categories,name'])->passes();
    }

    public function test_restore_endpoints_cannot_restore_another_tenants_records(): void
    {
        $context = app(TenantContext::class);
        $other = Tenant::create(['name' => 'Altro', 'status' => Tenant::STATUS_ACTIVE]);
        $createRecords = function (): array {
            $records = [
                'customers.restore' => Customer::factory()->create(),
                'suppliers.restore' => Supplier::create(['company_name' => 'Fornitore', 'status' => 'ACTIVE']),
                'subjects.restore' => Subject::create(['company_name' => 'Soggetto', 'status' => 'ACTIVE']),
                'products.restore' => Product::factory()->create(),
            ];
            foreach ($records as $record) {
                $record->delete();
            }

            return $records;
        };
        $local = $createRecords();
        $context->clear();
        $foreign = $context->runForJob($other->id, $createRecords);
        $context->resolveForGuard('web');

        foreach ($foreign as $route => $record) {
            $this->patch(route($route, $record->getKey()))->assertNotFound();
            $this->assertSoftDeleted($record);
        }
        foreach ($local as $route => $record) {
            $this->patch(route($route, $record->getKey()))->assertRedirect();
            $this->assertNotSoftDeleted($record);
        }
    }

    public function test_default_ddt_option_bulk_update_stays_within_the_current_tenant(): void
    {
        $currentId = app(TenantContext::class)->current()->id;
        $other = Tenant::create(['name' => 'Altro', 'status' => Tenant::STATUS_ACTIVE]);
        $local = DB::table('ddt_reasons')->where('tenant_id', $currentId)->where('name', 'Reso')->first();
        $foreign = DB::table('ddt_reasons')->where('tenant_id', $other->id)->where('is_default', true)->first();

        $this->put(route('ddt-options.update', ['type' => 'reasons', 'id' => $foreign->id]), [
            'name' => $foreign->name, 'is_default' => true,
        ])->assertNotFound();
        $this->put(route('ddt-options.update', ['type' => 'reasons', 'id' => $local->id]), [
            'name' => $local->name, 'is_default' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('ddt_reasons', ['id' => $local->id, 'is_default' => true]);
        $this->assertDatabaseHas('ddt_reasons', ['id' => $foreign->id, 'is_default' => true]);
        $this->assertSame(1, DB::table('ddt_reasons')->where('tenant_id', $currentId)->where('is_default', true)->count());
    }

    public function test_last_admin_is_counted_within_the_current_tenant(): void
    {
        $this->withoutMiddleware(RoleMiddleware::class);
        Role::findOrCreate('admin');
        $tenant = app(TenantContext::class)->current();
        $other = Tenant::create(['name' => 'Altro', 'status' => Tenant::STATUS_ACTIVE]);
        $localAdmin = User::factory()->create(['tenant_id' => $tenant->id]);
        $otherAdmin = User::factory()->create(['tenant_id' => $other->id]);
        $localAdmin->assignRole('admin');
        $otherAdmin->assignRole('admin');

        $this->from('/')->delete(route('users.destroy', $localAdmin))
            ->assertRedirect('/')->assertSessionHas('error', 'Non puoi eliminare l\'ultimo admin.');
        $this->assertDatabaseHas('users', ['id' => $localAdmin->id]);
    }

    public function test_user_referenced_as_subject_creator_cannot_be_deleted(): void
    {
        $this->withoutMiddleware(RoleMiddleware::class);
        $user = User::factory()->create(['tenant_id' => app(TenantContext::class)->current()->id]);
        Customer::factory()->create(['created_by' => $user->id]);

        $this->from('/')->delete(route('users.destroy', $user))
            ->assertRedirect('/')
            ->assertSessionHas('error', 'Utente collegato a un’anagrafica: eliminazione non consentita.');
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_company_seeder_only_updates_the_current_tenant(): void
    {
        $other = Tenant::create(['name' => 'Altro', 'status' => Tenant::STATUS_ACTIVE]);
        $company = $this->companyForTenant($other);
        $this->seed(CompanySettingSeeder::class);
        $this->assertDatabaseHas('company_settings', ['id' => $company->id, 'is_active' => true]);
        $currentId = app(TenantContext::class)->current()->id;
        $localCompany = CompanySetting::query()->where('tenant_id', $currentId)->where('company_name', 'GestioLab')->firstOrFail();
        $this->assertSame(4, $localCompany->addresses()->where('tenant_id', $currentId)->count());
    }

    public function test_company_edit_creates_local_settings_and_rejects_foreign_model_writes(): void
    {
        Role::findOrCreate('admin');
        auth()->user()->assignRole('admin');
        $other = Tenant::create(['name' => 'Altro', 'status' => Tenant::STATUS_ACTIVE]);
        $foreign = $this->companyForTenant($other);
        $currentId = app(TenantContext::class)->current()->id;
        $this->get(route('company.edit'))->assertOk();
        $this->assertDatabaseHas('company_settings', ['tenant_id' => $currentId, 'company_name' => 'La Tua Azienda']);
        $this->assertNull(CompanySetting::find($foreign->id));
        $foreign->company_name = 'Modifica non consentita';
        try {
            $foreign->save();
            $this->fail('Una configurazione esterna non deve essere modificabile.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('company_settings', ['id' => $foreign->id, 'company_name' => 'Modifica non consentita']);
        }
    }

    public function test_legacy_demo_seeders_are_blocked_before_modifying_data_during_transition(): void
    {
        $category = ProductCategory::create(['name' => 'Da conservare']);
        foreach ([PortalAccessSeeder::class, SalesAgentDemoSeeder::class, TicketWorkOrderDemoSeeder::class] as $seeder) {
            try {
                $this->seed($seeder);
                $this->fail("$seeder deve essere bloccato durante la transizione.");
            } catch (\RuntimeException $exception) {
                $this->assertSame(TenantTransitionLock::MESSAGE, $exception->getMessage());
            }
        }
        $this->assertDatabaseHas('product_categories', ['id' => $category->id]);
    }

    public function test_demo_seeder_creates_new_isolated_tenants_without_touching_existing_data(): void
    {
        $existing = ProductCategory::create(['name' => 'Da conservare']);
        $role = Role::findOrCreate('admin');
        $permission = Permission::findOrCreate('manage users');
        $role->revokePermissionTo($permission);
        DB::table('nature')->insert(['nome' => 'N4', 'rif_legge' => 'Testo preesistente']);
        DB::table('vat_rates')->updateOrInsert(
            ['rate' => 22],
            ['created_at' => '2000-01-01 00:00:00', 'updated_at' => '2000-01-01 00:00:00']
        );
        $context = app(TenantContext::class);
        $context->clear();

        $originalAuditConnection = config('audit.db_connection');
        config(['audit.db_connection' => 'mysql_audit']);
        $this->seed(DatabaseSeeder::class);
        $this->assertSame('mysql_audit', config('audit.db_connection'));
        config(['audit.db_connection' => $originalAuditConnection]);
        $environment = app()->environment();
        app()['env'] = 'local';
        $output = new BufferedOutput();
        try {
            $this->assertSame(0, Artisan::call('db:seed', ['--class' => DatabaseSeeder::class], $output));
        } finally {
            app()['env'] = $environment;
        }

        preg_match_all('/Azienda (\d+): (admin|worker|agent)\+tenant-\d+@gestiolab\.test \/ ([a-zA-Z0-9]+)/', $output->fetch(), $credentials, PREG_SET_ORDER);
        $this->assertCount(6, $credentials);
        foreach ($credentials as [, $tenantId, $type, $password]) {
            $table = match ($type) {
                'admin' => 'users',
                'worker' => 'workers',
                'agent' => 'agents',
            };
            $hash = DB::table($table)->where('tenant_id', $tenantId)->value('password');
            $this->assertNotNull($hash);
            $this->assertTrue(Hash::check($password, $hash));
        }

        $ids = DB::table('tenants')->whereIn('name', ['Azienda demo A', 'Azienda demo B'])->pluck('id');
        $this->assertCount(4, $ids);
        $this->assertDatabaseHas('product_categories', ['id' => $existing->id, 'name' => 'Da conservare']);
        $this->assertDatabaseHas('nature', ['nome' => 'N4', 'rif_legge' => 'Testo preesistente']);
        $this->assertDatabaseHas('vat_rates', ['rate' => 22, 'created_at' => '2000-01-01 00:00:00', 'updated_at' => '2000-01-01 00:00:00']);
        $this->assertFalse($role->fresh()->hasPermissionTo($permission));
        foreach ($ids as $id) {
            $this->assertTrue(DB::table('audit_logs')->where('tenant_id', $id)->exists());
            $this->assertDatabaseHas('users', ['tenant_id' => $id, 'email' => "admin+tenant-$id@gestiolab.test"]);
            $this->assertDatabaseHas('workers', ['tenant_id' => $id, 'email' => "worker+tenant-$id@gestiolab.test"]);
            $this->assertDatabaseHas('agents', ['tenant_id' => $id, 'email' => "agent+tenant-$id@gestiolab.test"]);
            $this->assertDatabaseHas('subjects', ['tenant_id' => $id, 'customer_code' => 'DEMO-001']);
            $this->assertDatabaseHas('products', ['tenant_id' => $id, 'sku' => 'DEMO-001']);
            $this->assertDatabaseHas('codici_iva', ['tenant_id' => $id, 'code' => 'IVA22V']);
            $this->assertDatabaseHas('work_team_worker', ['tenant_id' => $id]);
            $this->assertDatabaseHas('work_order_worker', ['tenant_id' => $id]);
            $context->runForJob($id, function () use ($id) {
                $this->assertSame(1, ProductCategory::where('name', 'Prodotti demo')->count());
                $this->assertSame(1, DB::table('quotes')->where('tenant_id', $id)->count());
                $this->assertSame(1, DB::table('orders')->where('tenant_id', $id)->count());
                $this->assertSame(1, DB::table('ddts')->where('tenant_id', $id)->count());
                $this->assertSame(1, DB::table('invoices')->where('tenant_id', $id)->count());
                $this->assertSame(1, DB::table('sales_cases')->where('tenant_id', $id)->count());
            });
        }
        try {
            $context->current();
            $this->fail('Il seeder deve liberare il contesto tenant.');
        } catch (\LogicException $exception) {
            $this->assertSame('Contesto aziendale non disponibile.', $exception->getMessage());
        }
    }

    public function test_demo_seeder_rolls_back_both_tenants_and_clears_context_on_failure(): void
    {
        $context = app(TenantContext::class);
        $context->clear();
        $before = DB::table('tenants')->count();
        $this->app->instance(PaymentMethodSeeder::class, new class extends PaymentMethodSeeder {
            private int $calls = 0;

            public function run(): void
            {
                if (++$this->calls === 2) {
                    throw new \RuntimeException('Errore di prova.');
                }
                parent::run();
            }
        });

        $originalAuditConnection = config('audit.db_connection');
        config(['audit.db_connection' => 'mysql_audit']);
        try {
            $this->seed(DatabaseSeeder::class);
            $this->fail('Il seeder deve propagare il fallimento.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Errore di prova.', $exception->getMessage());
        } finally {
            $this->assertSame('mysql_audit', config('audit.db_connection'));
            config(['audit.db_connection' => $originalAuditConnection]);
        }

        $this->assertSame($before, DB::table('tenants')->count());
        $this->assertDatabaseMissing('tenants', ['name' => 'Azienda demo A']);
        try {
            $context->current();
            $this->fail('Il contesto tenant deve essere liberato anche dopo un errore.');
        } catch (\LogicException $exception) {
            $this->assertSame('Contesto aziendale non disponibile.', $exception->getMessage());
        }
    }

    public function test_demo_seeder_rejects_production_before_creating_data(): void
    {
        $before = DB::table('tenants')->count();
        $environment = app()->environment();
        app()['env'] = 'production';
        try {
            try {
                (new DatabaseSeeder())->run();
                $this->fail('Il seeder demo deve essere vietato in produzione.');
            } catch (\LogicException $exception) {
                $this->assertSame('I dati demo sono disponibili solo in ambiente locale o testing.', $exception->getMessage());
            }
        } finally {
            app()['env'] = $environment;
        }
        $this->assertSame($before, DB::table('tenants')->count());
    }

    public function test_accounting_seeder_and_vat_access_are_tenant_isolated(): void
    {
        Role::findOrCreate('admin');
        auth()->user()->assignRole('admin');
        $context = app(TenantContext::class);
        $currentId = $context->current()->id;
        $other = Tenant::create(['name' => 'Altro', 'status' => Tenant::STATUS_ACTIVE]);
        $context->clear();
        [$foreignVat, $foreignAccount] = $context->runForJob($other->id, function () {
            $this->seed(SmallBusinessChartOfAccountsSeeder::class);
            $vat = CodiceIva::create(['code' => 'IVA-COMUNE', 'description' => 'IVA esterna']);
            return [$vat->id, Conto::query()->firstOrFail()->id];
        });
        $context->resolveForGuard('web');
        $this->seed(SmallBusinessChartOfAccountsSeeder::class);

        $this->assertDatabaseHas('codici_iva', ['id' => $foreignVat, 'tenant_id' => $other->id]);
        $this->assertDatabaseHas('codici_iva', ['tenant_id' => $other->id, 'code' => 'IVA22V']);
        $this->assertDatabaseHas('codici_iva', ['tenant_id' => $currentId, 'code' => 'IVA22V']);
        $this->get(route('accounting.codici-iva.edit', $foreignVat))->assertNotFound();

        $payload = [
            'code' => 'IVA-COMUNE', 'description' => 'IVA locale', 'rate' => 22,
            'scope' => 'sale', 'special_rule' => 'ordinary',
        ];
        $this->post(route('accounting.codici-iva.store'), $payload)
            ->assertRedirect(route('accounting.codici-iva.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('codici_iva', ['tenant_id' => $currentId, 'code' => 'IVA-COMUNE']);
        $this->post(route('accounting.codici-iva.store'), $payload)->assertSessionHasErrors('code');
        $payload['code'] = 'IVA-ESTERNO';
        $payload['conto_vendite_id'] = $foreignAccount;
        $this->post(route('accounting.codici-iva.store'), $payload)->assertSessionHasErrors('conto_vendite_id');
    }

    public function test_default_company_and_reminder_recipients_stay_in_current_tenant(): void
    {
        $current = app(TenantContext::class)->current();
        $other = Tenant::create(['name' => 'Altro', 'status' => Tenant::STATUS_ACTIVE]);
        $this->companyForTenant($other);
        $this->assertNull(CompanySetting::activeOrFirst());
        $company = CompanySetting::factory()->create(['tenant_id' => $current->id, 'is_active' => false]);
        $this->assertSame($company->id, CompanySetting::activeOrFirst()->id);

        Role::findOrCreate('admin');
        $adminA = User::factory()->create(['tenant_id' => $current->id, 'email' => 'admin-a@example.test']);
        $adminB = User::factory()->create(['tenant_id' => $other->id, 'email' => 'admin-b@example.test']);
        $adminA->assignRole('admin');
        $adminB->assignRole('admin');
        $this->worker('Operaio A', 'worker-a@example.test', $current);
        $this->worker('Operaio B', 'worker-b@example.test', $other);
        $agent = new Agent(['name' => 'Agente B', 'email' => 'agent-b@example.test', 'password' => 'password', 'is_active' => true]);
        $agent->tenant()->associate($other);
        $agent->save();
        $item = AgendaItem::create([
            'reason' => 'Promemoria', 'scheduled_at' => now(), 'visibility_scope' => AgendaItem::VISIBILITY_EVERYONE,
        ]);

        $emails = array_column(app(AgendaService::class)->resolveEmailRecipients($item), 'email');
        $this->assertContains('admin-a@example.test', $emails);
        $this->assertContains('worker-a@example.test', $emails);
        $this->assertNotContains('admin-b@example.test', $emails);
        $this->assertNotContains('worker-b@example.test', $emails);
        $this->assertNotContains('agent-b@example.test', $emails);
    }

    public function test_documents_and_accounts_with_polymorphic_references_cannot_be_deleted(): void
    {
        Role::findOrCreate('admin');
        auth()->user()->assignRole('admin');
        $tenant = app(TenantContext::class)->current();
        $ddt = Ddt::factory()->create();
        WorkOrder::create(['work_orderable_type' => Ddt::class, 'work_orderable_id' => $ddt->id]);
        $ticket = Ticket::create(['customer_id' => $ddt->customer_id, 'title' => 'Assistenza', 'status' => 'open']);
        WorkOrder::create(['work_orderable_type' => Ticket::class, 'work_orderable_id' => $ticket->id]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $worker = $this->worker('Operaio', 'referenced-worker@example.test', $tenant);
        $agent = new Agent(['name' => 'Agente', 'email' => 'referenced-agent@example.test', 'password' => 'password']);
        $agent->tenant()->associate($tenant);
        $agent->save();
        foreach ([$user, $worker, $agent] as $actor) {
            AgendaItem::create([
                'reason' => 'Evento', 'scheduled_at' => now(),
                'created_by_type' => $actor::class, 'created_by_id' => $actor->id,
            ]);
        }

        foreach ([
            ['ddts.destroy', $ddt, 'DDT collegato a una WorkOrder: eliminazione non consentita.'],
            ['tickets.destroy', $ticket, 'Ticket collegato a una WorkOrder: eliminazione non consentita.'],
            ['users.destroy', $user, 'Utente collegato a eventi agenda o WorkOrder: eliminazione non consentita.'],
            ['workers.destroy', $worker, 'Operaio collegato a eventi agenda o WorkOrder: eliminazione non consentita.'],
            ['agents.destroy', $agent, 'Agente collegato a eventi agenda o WorkOrder: eliminazione non consentita.'],
        ] as [$route, $model, $message]) {
            $this->from('/')->delete(route($route, $model))->assertRedirect('/')->assertSessionHas('error', $message);
            $this->assertDatabaseHas($model->getTable(), ['id' => $model->id]);
        }
    }

    private function worker(string $name, string $email, Tenant $tenant): Worker
    {
        $worker = new Worker(['name' => $name, 'email' => $email, 'password' => 'password', 'is_active' => true]);
        $worker->tenant()->associate($tenant);
        $worker->save();

        return $worker;
    }

    private function companyForTenant(Tenant $tenant): CompanySetting
    {
        $context = app(TenantContext::class);
        $context->clear();
        $company = $context->runForJob($tenant->id, fn () => CompanySetting::factory()->create(['is_active' => true]));
        $context->resolveForGuard('web');

        return $company;
    }
}
