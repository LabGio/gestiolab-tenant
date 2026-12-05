<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantDocumentNumbering;
use App\Models\TenantAssistanceSettings;
use App\Models\TenantFatturapaSettings;
use App\Models\TenantMailDelivery;
use App\Models\User;
use App\Models\FatturapaNotification;
use App\Support\AccountEmailValidation;
use App\Services\TenantFeatures;
use App\Services\ReliableTenantMail;
use App\Services\MailDeliveryStateException;
use App\Services\TenantAutomationRecovery;
use App\Services\TenantAutomationRecoveryException;
use App\Services\TenantLifecycle;
use App\Services\AuditDatabaseFailure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class PlatformTenantController extends Controller
{
    public function index()
    {
        $tenants = Tenant::query()->orderBy('name')->get();

        return view('platform.index', [
            'tenants' => $tenants,
            'features' => TenantFeatures::LABELS,
            'numberingStarts' => TenantDocumentNumbering::STARTS,
            'auditFailureToken' => app(AuditDatabaseFailure::class)->current(),
            'uncertainMail' => TenantMailDelivery::query()->with('tenant')
                ->whereIn('status', ['sending', 'uncertain'])->orderBy('id')->get(),
            'orphanedAutomations' => app(TenantAutomationRecovery::class)->orphaned(),
            'missedReminders' => DB::table('tenant_missed_agenda_reminders as missed')
                ->join('tenants', 'tenants.id', '=', 'missed.tenant_id')
                ->whereNull('missed.acknowledged_at')
                ->select('missed.*', 'tenants.name as tenant_name')
                ->orderBy('missed.id')->get(),
        ]);
    }

    public function show(Tenant $tenant)
    {
        $tenant->load(['featureSettings', 'assistanceSettings', 'fatturapaSettings']);

        return view('platform.tenant', [
            'tenant' => $tenant,
            'features' => TenantFeatures::LABELS,
            'assistanceLabels' => TenantAssistanceSettings::LABELS,
            'fatturapaLabels' => TenantFatturapaSettings::LABELS,
        ]);
    }

    public function acknowledgeAuditFailure(Request $request, AuditDatabaseFailure $failure)
    {
        $validated = $request->validate(['token' => ['required', 'regex:/\A[a-f0-9]{32}\z/']]);
        if (!$failure->acknowledge($validated['token'])) {
            return redirect()->route('platform.index')->withErrors(['audit' => 'La segnalazione audit è cambiata: verificare nuovamente.']);
        }

        \Illuminate\Support\Facades\Log::info('Guasto audit database preso in carico dalla piattaforma', [
            'platform_account_id' => auth('platform')->id(),
        ]);
        return redirect()->route('platform.index')->with('success', 'Segnalazione audit presa in carico. Verificare il ripristino e gli eventi mancanti.');
    }

    public function updateStatus(Request $request, Tenant $tenant, TenantLifecycle $lifecycle)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([Tenant::STATUS_ACTIVE, Tenant::STATUS_SUSPENDED])],
        ]);
        try {
            $lifecycle->changeStatus((int) $tenant->id, $validated['status']);
        } catch (TenantAutomationRecoveryException $exception) {
            return redirect()->route('platform.tenants.show', $tenant)->withErrors(['status' => $exception->getMessage()]);
        }

        return redirect()->route('platform.tenants.show', $tenant)->with('success', 'Stato aziendale aggiornato.');
    }

    public function fatturapaUnmatched()
    {
        $notifications = FatturapaNotification::withoutGlobalScope('tenant')
            ->platformReview()
            ->with('tenant:id,name')
            ->select(['id', 'tenant_id', 'status', 'received_at'])
            ->orderByDesc('id')
            ->paginate(50);

        return view('platform.fatturapa_unmatched', compact('notifications'));
    }

    public function acknowledgeMissedReminder(int $reminder)
    {
        $updated = DB::table('tenant_missed_agenda_reminders')
            ->where('id', $reminder)->whereNull('acknowledged_at')
            ->update(['acknowledged_at' => now(), 'updated_at' => now()]);
        if ($updated !== 1) {
            return redirect()->route('platform.index')->withErrors(['reminder' => 'La segnalazione non richiede più una verifica.']);
        }
        \Illuminate\Support\Facades\Log::info('Promemoria scaduto verificato dalla piattaforma', [
            'missed_reminder_id' => $reminder,
            'platform_account_id' => auth('platform')->id(),
        ]);

        return redirect()->route('platform.index')->with('success', 'Promemoria preso in carico; non sarà inviato automaticamente.');
    }

    public function resolveAutomation(Request $request, int $schedule, TenantAutomationRecovery $recovery)
    {
        $validated = $request->validate([
            'token' => ['required', 'uuid'],
            'resolution' => ['required', Rule::in(['completed', 'retry'])],
        ]);
        try {
            $recovery->resolve($schedule, $validated['token'], $validated['resolution']);
        } catch (TenantAutomationRecoveryException $exception) {
            return redirect()->route('platform.index')->withErrors(['automation' => $exception->getMessage()]);
        }

        return redirect()->route('platform.index')->with('success', 'Pianificazione verificata.');
    }

    public function resolveMail(Request $request, TenantMailDelivery $delivery, ReliableTenantMail $mail)
    {
        $validated = $request->validate([
            'resolution' => ['required', Rule::in(['sent', 'retry_authorized'])],
        ]);
        try {
            $mail->resolve($delivery, $validated['resolution']);
        } catch (MailDeliveryStateException $exception) {
            return redirect()->route('platform.index')->withErrors(['mail' => $exception->getMessage()]);
        }

        return redirect()->route('platform.index')->with('success', 'Esito email aggiornato.');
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
            $tenant->fatturapaSettings()->updateOrCreate([], TenantFatturapaSettings::DEFAULTS);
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

        return redirect()->route('platform.tenants.show', $tenant)->with('success', 'Moduli aziendali aggiornati.');
    }

    public function updateAssistance(Request $request, Tenant $tenant)
    {
        $validated = $request->validate(TenantAssistanceSettings::rules());
        $tenant->assistanceSettings()->firstOrFail()->update($validated);

        return redirect()->route('platform.tenants.show', $tenant)->with('success', 'Impostazioni assistenza aggiornate.');
    }

    public function updateFatturapa(Request $request, Tenant $tenant)
    {
        $validated = $request->validate(TenantFatturapaSettings::rules());
        $validated['xml_sistema_emittente'] ??= '';
        $tenant->fatturapaSettings()->firstOrFail()->update($validated);

        return redirect()->route('platform.tenants.show', $tenant)->with('success', 'Impostazioni FatturaPA aggiornate.');
    }

    public function updateFatturapaKey(Request $request, Tenant $tenant)
    {
        $validated = $request->validate([
            'api_key' => ['required', 'string', 'max:512', 'regex:/\A[^\s\x00-\x1f\x7f]+\z/u'],
            'verified' => ['required', 'accepted'],
        ]);

        DB::transaction(function () use ($tenant, $validated): void {
            DB::table('tenant_fatturapa_key_lock')->where('id', 1)->lockForUpdate()->first()
                ?? throw new \LogicException('Blocco credenziali FatturaPA non configurato.');

            foreach (TenantFatturapaSettings::query()->where('tenant_id', '!=', $tenant->id)->whereNotNull('api_key')->cursor() as $other) {
                if (hash_equals($other->api_key, $validated['api_key'])) {
                    throw ValidationException::withMessages(['api_key' => 'La chiave è già associata a un’altra azienda.']);
                }
            }

            $settings = $tenant->fatturapaSettings()->firstOrFail();
            $settings->api_key = $validated['api_key'];
            $settings->key_version = (string) Str::uuid();
            $settings->save();
        });

        return redirect()->route('platform.tenants.show', $tenant)->with('success', 'Chiave FatturaPA aggiornata.');
    }

    public function destroyFatturapaKey(Tenant $tenant)
    {
        DB::transaction(function () use ($tenant): void {
            DB::table('tenant_fatturapa_key_lock')->where('id', 1)->lockForUpdate()->first()
                ?? throw new \LogicException('Blocco credenziali FatturaPA non configurato.');
            $settings = $tenant->fatturapaSettings()->firstOrFail();
            $settings->api_key = null;
            $settings->key_version = null;
            $settings->save();
        });

        return redirect()->route('platform.tenants.show', $tenant)->with('success', 'Chiave FatturaPA rimossa.');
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
