<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantDocumentNumbering;
use App\Models\TenantAssistanceSettings;
use App\Models\User;
use App\Support\AccountEmailValidation;
use App\Services\TenantFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class PlatformTenantController extends Controller
{
    public function index()
    {
        $tenants = Tenant::query()->with(['featureSettings', 'assistanceSettings'])->orderBy('name')->get();

        return view('platform.index', [
            'tenants' => $tenants,
            'features' => TenantFeatures::LABELS,
            'numberingStarts' => TenantDocumentNumbering::STARTS,
            'assistanceLabels' => TenantAssistanceSettings::LABELS,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'tenant_name' => ['required', 'string', 'max:255'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255', Rule::unique('account_email_registry', 'email')],
            'features_present' => ['required', 'accepted'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', 'distinct', Rule::in(array_keys(TenantFeatures::LABELS))],
            'numbering' => ['sometimes', 'array:'.implode(',', array_keys(TenantDocumentNumbering::STARTS))],
            'numbering.*' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ]);

        $admin = AccountEmailValidation::run(fn () => DB::transaction(function () use ($validated): User {
            $role = Role::findByName('admin', 'web');
            $tenant = Tenant::create(['name' => $validated['tenant_name'], 'status' => Tenant::STATUS_ACTIVE]);
            $tenant->featureSettings()->updateOrCreate([], app(TenantFeatures::class)->values($validated['features'] ?? []));
            $tenant->documentNumbering()->updateOrCreate([], [
                'start_year' => now()->year,
                ...array_replace(array_fill_keys(array_keys(TenantDocumentNumbering::STARTS), 1), $validated['numbering'] ?? []),
            ]);
            $tenant->assistanceSettings()->updateOrCreate([], TenantAssistanceSettings::DEFAULTS);
            $admin = new User([
                'name' => $validated['admin_name'],
                'email' => $validated['admin_email'],
                'password' => Str::random(48),
                'is_active' => true,
            ]);
            $admin->tenant()->associate($tenant);
            $admin->save();
            $admin->assignRole($role);

            return $admin;
        }), 'admin_email');

        $status = Password::broker('users')->sendResetLink(['email' => $admin->email]);
        if ($status !== Password::RESET_LINK_SENT) {
            return redirect()->route('platform.index')
                ->with('warning', 'Azienda creata, ma non è stato possibile inviare il collegamento al primo amministratore.');
        }

        return redirect()->route('platform.index')
            ->with('success', 'Azienda creata e collegamento inviato al primo amministratore.');
    }

    public function updateFeatures(Request $request, Tenant $tenant)
    {
        $validated = $request->validate([
            'features_present' => ['required', 'accepted'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', 'distinct', Rule::in(array_keys(TenantFeatures::LABELS))],
        ]);

        DB::transaction(function () use ($tenant, $validated): void {
            $tenant = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
            $tenant->featureSettings()->updateOrCreate([], app(TenantFeatures::class)->values($validated['features'] ?? []));
        });

        return redirect()->route('platform.index')->with('success', 'Moduli aziendali aggiornati.');
    }

    public function updateAssistance(Request $request, Tenant $tenant)
    {
        $validated = $request->validate(TenantAssistanceSettings::rules());
        $tenant->assistanceSettings()->firstOrFail()->update($validated);

        return redirect()->route('platform.index')->with('success', 'Impostazioni assistenza aggiornate.');
    }

    public function audit()
    {
        $logs = DB::connection(config('audit.db_connection'))->table('audit_logs')
            ->select(['id', 'tenant_id', 'created_at', 'level', 'message', 'actor_type', 'actor_id', 'model_type', 'model_id'])
            ->orderByDesc('id')
            ->paginate(50);

        return view('platform.audit', compact('logs'));
    }

    public function logout(Request $request)
    {
        Auth::guard('platform')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Sei stato disconnesso.');
    }
}
