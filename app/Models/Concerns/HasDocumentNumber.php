<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use App\Services\DocumentNumbering;
use App\Services\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

trait HasDocumentNumber
{
    public function assertDocumentIssued(): void
    {
        app(TenantContext::class)->assertTenant((int) $this->tenant_id);
        if (!$this->getAttribute(static::DOCUMENT_NUMBER)) {
            throw ValidationException::withMessages([
                'status' => 'Confermare il documento prima di completare questa operazione.',
            ]);
        }
    }

    protected function saveNumberedDocument(array $options): bool
    {
        $type = static::DOCUMENT_TYPE;
        $numberColumn = static::DOCUMENT_NUMBER;
        $dateColumn = static::DOCUMENT_DATE;
        $tenantId = app(TenantContext::class)->current()->getKey();

        return DB::transaction(function () use ($options, $type, $numberColumn, $dateColumn, $tenantId): bool {
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $stored = $this->exists
                ? static::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail()
                : null;
            if (!array_key_exists('status', $this->getAttributes())) {
                $this->status = $stored?->status ?? ($type === 'order' ? 'pending' : 'draft');
            }
            $storedNumber = $stored?->getAttribute($numberColumn);
            $number = $this->getAttribute($numberColumn);
            $date = array_key_exists($dateColumn, $this->getAttributes())
                ? $this->getAttribute($dateColumn)
                : $stored?->getAttribute($dateColumn);

            if (($this->exists && $this->isDirty($numberColumn) && $number !== $storedNumber)
                || (!$this->exists && $number !== null && $number !== '')) {
                throw ValidationException::withMessages([$numberColumn => 'Il numero del documento è assegnato automaticamente.']);
            }

            if ($storedNumber !== null && $storedNumber !== '') {
                if (!$date
                    || Carbon::parse($date)->year !== Carbon::parse($stored->getAttribute($dateColumn))->year) {
                    throw ValidationException::withMessages([$dateColumn => 'Non è possibile cambiare l’anno di un documento numerato.']);
                }
                if ($this->status === 'draft') {
                    throw ValidationException::withMessages(['status' => 'Un documento numerato non può tornare in bozza.']);
                }
                $this->setAttribute($numberColumn, $storedNumber);
            } elseif ($this->status !== 'draft') {
                if (!$date) {
                    throw ValidationException::withMessages([$dateColumn => 'La data del documento è obbligatoria.']);
                }

                return app(DocumentNumbering::class)->issue(
                    $type,
                    Carbon::parse($date)->year,
                    function (string $number) use ($numberColumn, $options): bool {
                        $this->setAttribute($numberColumn, $number);
                        if (!$this->saveForTenant($options)) {
                            throw new RuntimeException('Impossibile salvare il documento numerato.');
                        }

                        return true;
                    },
                );
            }

            return $this->saveForTenant($options);
        });
    }
}
