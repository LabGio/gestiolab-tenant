<?php

namespace App\Http\Requests;

use App\Models\CompanySetting;
use App\Models\Conto;
use App\Models\PianoDeiConti;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateContoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $sottocontoCode = preg_replace('/\D/', '', (string) $this->input('sottoconto_code', ''));
        $contoParentId = (int) $this->input('conto_parent_id');
        $parentCode = null;

        if ($contoParentId > 0) {
            $parentCode = Conto::query()->whereKey($contoParentId)->value('code');
        }

        $code = null;
        if ($parentCode && strlen($sottocontoCode) === 5) {
            $code = preg_replace('/\D/', '', (string) $parentCode) . $sottocontoCode;
        }

        $this->merge([
            'mastro_id' => $this->input('mastro_id') !== null ? (int) $this->input('mastro_id') : null,
            'conto_parent_id' => $contoParentId > 0 ? $contoParentId : null,
            'sottoconto_code' => $sottocontoCode,
            'code' => $code,
            'system_key' => trim((string) $this->input('system_key', '')),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:asset,liability,equity,revenue,expense'],
            'mastro_id' => ['required', 'integer', 'exists:conti,id'],
            'conto_parent_id' => ['required', 'integer', 'exists:conti,id'],
            'sottoconto_code' => ['required', 'regex:/^\d{5}$/'],
            'code' => ['required', 'regex:/^\d{10}$/'],
            'system_key' => ['nullable', 'string', 'max:100'],
            'default_codice_iva_id' => ['nullable', 'integer', 'exists:codici_iva,id'],
            'deducibilita_percentuale' => ['required', 'numeric', 'min:0', 'max:100', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $company = CompanySetting::active();
            $piano = PianoDeiConti::defaultFor($company);
            $current = $this->route('conto');

            $mastro = Conto::query()
                ->where('piano_dei_conti_id', $piano->id)
                ->find($this->integer('mastro_id'));

            $contoParent = Conto::query()
                ->where('piano_dei_conti_id', $piano->id)
                ->find($this->integer('conto_parent_id'));

            if (!$mastro || (int) $mastro->level !== 1 || $mastro->parent_id !== null) {
                $validator->errors()->add('mastro_id', 'Il mastro selezionato non è valido per il piano attivo.');
            }

            if (!$contoParent || (int) $contoParent->level !== 2) {
                $validator->errors()->add('conto_parent_id', 'Il conto padre selezionato non è valido per il piano attivo.');
            }

            if ($mastro && $contoParent && (int) $contoParent->parent_id !== (int) $mastro->id) {
                $validator->errors()->add('conto_parent_id', 'Il conto padre selezionato non appartiene al mastro scelto.');
            }

            if ($current && (int) $current->piano_dei_conti_id !== (int) $piano->id) {
                $validator->errors()->add('code', 'Il conto da aggiornare non appartiene al piano attivo.');
            }

            if ($this->filled('code')) {
                $exists = Conto::query()
                    ->where('piano_dei_conti_id', $piano->id)
                    ->where('code', $this->string('code')->toString())
                    ->where('id', '!=', $current?->id)
                    ->exists();

                if ($exists) {
                    $validator->errors()->add('sottoconto_code', 'Il sottoconto selezionato genera un codice già presente nel piano.');
                }
            }

            if ($this->filled('system_key')) {
                $keyExists = Conto::query()
                    ->where('system_key', $this->string('system_key')->toString())
                    ->where('id', '!=', $current?->id)
                    ->exists();

                if ($keyExists) {
                    $validator->errors()->add('system_key', 'La chiave di sistema indicata è già assegnata a un altro conto.');
                }
            }
        });
    }
}
