<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Subject;
use App\Models\Supplier;
use App\Support\ItalianTaxId;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SubjectDataService
{
    public function validate(Request $request, string $profile, ?Subject $subject = null): array
    {
        $request->merge([
            'vat_number' => ItalianTaxId::normalizeVat($request->input('vat_number')),
            'tax_code' => ItalianTaxId::normalizeTaxCode($request->input('tax_code')),
            'pec' => filled($request->input('pec')) ? strtolower(trim((string) $request->input('pec'))) : null,
            'sdi_code' => filled($request->input('sdi_code')) ? strtoupper(trim((string) $request->input('sdi_code'))) : null,
        ]);

        $ignoreId = $subject?->id ? ','.$subject->id : '';
        $rules = [
            'company_name' => ['required', 'string', 'max:150'],
            'vat_number' => ['nullable', 'string', 'max:20', 'regex:/^\d{11}$/'],
            'tax_code' => ['nullable', 'string', 'max:16'],
            'pec' => ['nullable', 'email', 'max:100'],
            'sdi_code' => ['nullable', 'string', 'size:7', 'regex:/^[A-Z0-9]{7}$/'],
            'payment_terms' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'payment_method_id' => ['nullable', 'exists:payment_methods,id'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'currency_code' => ['nullable', 'string', 'max:3'],
            'address' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string'],
        ];

        if ($profile === 'customer') {
            $rules += [
                'customer_code' => ['required', 'string', 'max:20', 'unique:subjects,customer_code'.$ignoreId],
                'email' => ['required', 'email', 'max:100', 'unique:subjects,email'.$ignoreId],
                'customer_type' => ['nullable', 'in:COMPANY,FREELANCE,PRIVATE'],
                'status' => ['nullable', 'in:ACTIVE,INACTIVE,SUSPENDED'],
                'is_third_party_principal' => ['nullable', 'boolean'],
                'dichiarazione_intento_protocollo' => ['nullable', 'string', 'max:50', 'required_with:dichiarazione_intento_data'],
                'dichiarazione_intento_data' => ['nullable', 'date', 'required_with:dichiarazione_intento_protocollo'],
            ];
        } elseif ($profile === 'supplier') {
            $rules += [
                'vat_number' => [
                    'nullable',
                    'string',
                    'max:20',
                    'regex:/^\d{11}$/',
                    'unique:subjects,vat_number'.$ignoreId,
                ],
                'email' => ['nullable', 'email', 'max:100'],
                'status' => ['required', 'in:ACTIVE,INACTIVE'],
            ];
        } elseif ($profile === 'subject') {
            $rules += [
                'customer_code' => ['nullable', 'string', 'max:20', 'unique:subjects,customer_code'.$ignoreId],
                'email' => ['nullable', 'email', 'max:100', 'unique:subjects,email'.$ignoreId],
                'customer_type' => ['nullable', 'in:COMPANY,FREELANCE,PRIVATE'],
                'status' => ['required', 'in:ACTIVE,INACTIVE,SUSPENDED'],
                'is_third_party_principal' => ['nullable', 'boolean'],
                'dichiarazione_intento_protocollo' => ['nullable', 'string', 'max:50', 'required_with:dichiarazione_intento_data'],
                'dichiarazione_intento_data' => ['nullable', 'date', 'required_with:dichiarazione_intento_protocollo'],
                'is_customer' => ['nullable', 'boolean'],
                'is_supplier' => ['nullable', 'boolean'],
            ];
        } else {
            throw new \InvalidArgumentException('Profilo anagrafica non supportato.');
        }

        $thirdPartyEnabled = app(TenantFeatures::class)->enabled('third_party');
        if (!$thirdPartyEnabled && $request->has('is_third_party_principal')) {
            throw ValidationException::withMessages([
                'is_third_party_principal' => 'Il modulo conto terzi non è attivo.',
            ]);
        }

        $data = $request->validate($rules);

        if ($profile === 'subject') {
            $data['is_customer'] = $request->boolean('is_customer');
            $data['is_supplier'] = $request->boolean('is_supplier');
            if (! $data['is_customer'] && ! $data['is_supplier']) {
                throw ValidationException::withMessages([
                    'is_customer' => 'Seleziona almeno un ruolo tra Cliente e Fornitore.',
                ]);
            }
        } else {
            $data['is_customer'] = $profile === 'customer' || (bool) $subject?->is_customer;
            $data['is_supplier'] = $profile === 'supplier' || (bool) $subject?->is_supplier;
        }

        $data['is_third_party_principal'] = $thirdPartyEnabled
            ? $request->boolean('is_third_party_principal')
            : (bool) $subject?->is_third_party_principal;

        if (! $data['is_customer']) {
            if (!$thirdPartyEnabled && $data['is_third_party_principal']) {
                throw ValidationException::withMessages([
                    'is_customer' => 'Riattiva il modulo conto terzi prima di rimuovere il ruolo cliente.',
                ]);
            }
            $data['customer_code'] = null;
            $data['customer_type'] = null;
            $data['credit_limit'] = 0;
            $data['is_third_party_principal'] = false;
            $data['dichiarazione_intento_protocollo'] = null;
            $data['dichiarazione_intento_data'] = null;
        }

        return $data;
    }

    public function save(array $data, string $profile, ?Subject $subject = null): Subject
    {
        $model = $subject ?? match ($profile) {
            'customer' => new Customer,
            'supplier' => new Supplier,
            'subject' => new Subject,
            default => throw new \InvalidArgumentException('Profilo anagrafica non supportato.'),
        };

        $model->fill($data);
        $model->save();

        return $model;
    }
}
