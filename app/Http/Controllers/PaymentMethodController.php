<?php

namespace App\Http\Controllers;

use App\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PaymentMethodController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(): View
    {
        $paymentMethods = PaymentMethod::query()
            ->withCount(['subjects', 'invoices'])
            ->orderBy('name')
            ->get();

        return view('payment-methods.index', compact('paymentMethods'));
    }

    public function create(): View
    {
        return view('payment-methods.create', $this->formData(new PaymentMethod()));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateData($request);
        $payload = $this->buildPayload($data, $request->boolean('is_active', true));

        PaymentMethod::create($payload);

        return redirect()->route('payment-methods.index')->with('success', 'Modalità di pagamento creata con successo.');
    }

    public function edit(PaymentMethod $paymentMethod): View
    {
        return view('payment-methods.edit', $this->formData($paymentMethod));
    }

    public function update(Request $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        $data = $this->validateData($request, $paymentMethod);
        $payload = $this->buildPayload($data, $request->boolean('is_active', false));

        $paymentMethod->update($payload);

        return redirect()->route('payment-methods.index')->with('success', 'Modalità di pagamento aggiornata con successo.');
    }

    public function destroy(PaymentMethod $paymentMethod): RedirectResponse
    {
        if ($paymentMethod->subjects()->exists() || $paymentMethod->invoices()->exists()) {
            return redirect()->route('payment-methods.index')->withErrors([
                'payment_method' => 'Non puoi eliminare una modalità di pagamento già collegata ad anagrafiche o fatture.',
            ]);
        }

        $paymentMethod->delete();

        return redirect()->route('payment-methods.index')->with('success', 'Modalità di pagamento eliminata con successo.');
    }

    private function validateData(Request $request, ?PaymentMethod $paymentMethod = null): array
    {
        $data = $request->validate([
            'method_type' => ['required', Rule::in(array_keys(PaymentMethod::METHOD_TYPES))],
            'installment_plan' => ['nullable', Rule::in(array_keys(PaymentMethod::INSTALLMENT_PLANS))],
            'due_reference' => ['nullable', Rule::in(array_keys(PaymentMethod::DUE_REFERENCES))],
            'additional_days' => ['nullable', 'integer', Rule::in(PaymentMethod::ADDITIONAL_DAYS)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $code = PaymentMethod::buildCode($data);

        validator(
            ['code' => $code],
            ['code' => ['required', Rule::unique('payment_methods', 'code')->ignore($paymentMethod?->id)]]
        )->validate();

        return $data;
    }

    private function buildPayload(array $data, bool $isActive): array
    {
        $data['installment_plan'] = $data['installment_plan'] ?: null;
        $data['due_reference'] = $data['due_reference'] ?: null;
        $data['additional_days'] = $data['additional_days'] ?: null;

        return [
            'name' => PaymentMethod::buildName($data),
            'code' => PaymentMethod::buildCode($data),
            'method_type' => $data['method_type'],
            'installment_plan' => $data['installment_plan'],
            'due_reference' => $data['due_reference'],
            'additional_days' => $data['additional_days'],
            'is_active' => $isActive,
        ];
    }

    private function formData(PaymentMethod $paymentMethod): array
    {
        return [
            'paymentMethod' => $paymentMethod,
            'methodTypeOptions' => PaymentMethod::METHOD_TYPES,
            'installmentPlanOptions' => PaymentMethod::INSTALLMENT_PLANS,
            'dueReferenceOptions' => PaymentMethod::DUE_REFERENCES,
            'additionalDayOptions' => PaymentMethod::ADDITIONAL_DAYS,
        ];
    }
}
