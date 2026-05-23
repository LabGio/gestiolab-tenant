<?php

namespace Database\Seeders;

use App\Models\CodiceIva;
use App\Models\CompanySetting;
use App\Models\Conto;
use App\Models\PianoDeiConti;
use App\Services\Accounting\AccountingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use SplFileObject;

class CsvChartOfAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);
        $rows = $this->loadRows(database_path('../pianodeiconti.csv'));

        DB::transaction(function () use ($piano, $rows): void {
            CodiceIva::query()->delete();
            Conto::query()->delete();

            $accounts = $this->seedAccounts($piano, $rows);
            $this->assignSystemAccounts($piano, $accounts);
            $this->seedVatCodes($piano);
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadRows(string $path): array
    {
        if (!is_file($path)) {
            throw new RuntimeException('CSV piano dei conti non trovato: ' . $path);
        }

        $file = new SplFileObject($path);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY);
        $file->setCsvControl(';');

        $header = null;
        $rows = [];

        foreach ($file as $lineNumber => $record) {
            if (!is_array($record) || $record === [null]) {
                continue;
            }

            if ($header === null) {
                $header = $record;
                continue;
            }

            $data = $this->combineRecord($header, $record);
            $sourceCode = trim((string) ($data['Conto'] ?? ''));

            if ($sourceCode === '') {
                continue;
            }

            $code = $this->normalizeCode($sourceCode);

            if ($code === '') {
                continue;
            }

            $rows[$code] = [
                'code' => $code,
                'parent_code' => $this->resolveParentCode($code),
                'name' => $this->limitValue($data['Descrizione'] ?? $data['Desc.Compl.'] ?? $code, 255),
                'description' => $this->limitValue($data['Desc.Compl.'] ?? $data['Descrizione'] ?? $code, 255),
                'type' => $this->resolveType($code),
                'level' => substr_count($code, '/') + 1,
                'is_postable' => !str_contains($sourceCode, '***'),
                'is_active' => $this->isCurrentlyActive(
                    (string) ($data['Dt.Ini.Val.'] ?? ''),
                    (string) ($data['Dt.Fin.Val.'] ?? '')
                ),
                'line' => $lineNumber + 1,
            ];
        }

        $rows = array_values($rows);

        usort($rows, function (array $left, array $right): int {
            return [$left['level'], $left['code']] <=> [$right['level'], $right['code']];
        });

        return $rows;
    }

    /**
     * @param array<int, string|null> $header
     * @param array<int, string|null> $record
     * @return array<string, string>
     */
    private function combineRecord(array $header, array $record): array
    {
        $data = [];

        foreach ($header as $index => $column) {
            $name = trim(str_replace("\xEF\xBB\xBF", '', (string) $column));

            if ($name === '') {
                continue;
            }

            $data[$name] = trim((string) ($record[$index] ?? ''));
        }

        return $data;
    }

    private function normalizeCode(string $sourceCode): string
    {
        $code = preg_replace('/\s+\*{3}$/', '', trim($sourceCode));
        $code = preg_replace('/\s+/', '/', (string) $code);

        return trim((string) $code, '/');
    }

    private function resolveParentCode(string $code): ?string
    {
        $segments = explode('/', $code);

        if (count($segments) <= 1) {
            return null;
        }

        array_pop($segments);

        return implode('/', $segments);
    }

    private function resolveType(string $code): string
    {
        $class = (int) explode('/', $code)[0];

        if ($class >= 1 && $class <= 29) {
            return 'asset';
        }

        if ($class >= 30 && $class <= 57) {
            return 'liability';
        }

        if ($class >= 58 && $class <= 65) {
            return 'revenue';
        }

        if ($class >= 66 && $class <= 94) {
            return 'expense';
        }

        return 'equity';
    }

    private function isCurrentlyActive(string $startDate, string $endDate): bool
    {
        $today = Carbon::today();
        $from = $this->parseCsvDate($startDate);
        $to = $this->parseCsvDate($endDate);

        if ($from && $from->isFuture()) {
            return false;
        }

        if ($to && $to->lt($today)) {
            return false;
        }

        return true;
    }

    private function parseCsvDate(string $value): ?Carbon
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        try {
            return Carbon::createFromFormat('d/m/Y', $value)->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function limitValue(string $value, int $limit): string
    {
        $value = preg_replace('/\s+/', ' ', trim($value));

        return Str::limit((string) $value, $limit, '');
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, Conto>
     */
    private function seedAccounts(PianoDeiConti $piano, array $rows): array
    {
        $created = [];

        foreach ($rows as $row) {
            $parent = $row['parent_code'] ? ($created[$row['parent_code']] ?? null) : null;

            $created[$row['code']] = Conto::query()->create([
                'piano_dei_conti_id' => $piano->id,
                'parent_id' => $parent?->id,
                'code' => $row['code'],
                'name' => $row['name'],
                'description' => $row['description'],
                'type' => $row['type'],
                'level' => $row['level'],
                'is_postable' => $row['is_postable'],
                'is_active' => $row['is_active'],
            ]);
        }

        return $created;
    }

    /**
     * @param array<string, Conto> $accounts
     */
    private function assignSystemAccounts(PianoDeiConti $piano, array $accounts): void
    {
        $candidates = [
            'vat_credit' => '18/20/005',
            'vat_debit' => '48/05/045',
            'split_payment_vat' => '48/05/060',
            'bank' => '24/05/001',
            'cash' => '24/15/005',
            'sales_revenue' => '58/10/005',
            'purchases_expense' => '66/25/005',
        ];

        foreach ($candidates as $systemKey => $code) {
            $account = $accounts[$code] ?? null;

            if (!$account || !$account->is_postable) {
                continue;
            }

            $account->system_key = $systemKey;
            $account->save();
        }

        $service = new AccountingService();

        foreach (array_keys((array) config('accounting.system_accounts', [])) as $systemKey) {
            $service->getOrCreateSystemAccount($piano, $systemKey);
        }
    }

    private function seedVatCodes(PianoDeiConti $piano): void
    {
        $accounts = Conto::query()
            ->where('piano_dei_conti_id', $piano->id)
            ->whereIn('system_key', [
                'vat_debit',
                'vat_credit',
                'sales_revenue',
                'purchases_expense',
                'split_payment_vat',
            ])
            ->get()
            ->keyBy('system_key');

        $vatCodes = [
            [
                'code' => 'IVA22V',
                'description' => 'Vendita 22%',
                'rate' => 22,
                'nature' => null,
                'scope' => 'sale',
                'conto_iva_debito_id' => $accounts['vat_debit']->id ?? null,
                'conto_vendite_id' => $accounts['sales_revenue']->id ?? null,
            ],
            [
                'code' => 'IVA22A',
                'description' => 'Acquisto 22%',
                'rate' => 22,
                'nature' => null,
                'scope' => 'purchase',
                'conto_iva_credito_id' => $accounts['vat_credit']->id ?? null,
                'conto_acquisti_id' => $accounts['purchases_expense']->id ?? null,
            ],
            [
                'code' => 'N3.5',
                'description' => 'Dichiarazione intento',
                'rate' => 0,
                'nature' => 'N3.5',
                'scope' => 'sale',
                'conto_vendite_id' => $accounts['sales_revenue']->id ?? null,
            ],
            [
                'code' => 'RC',
                'description' => 'Reverse charge',
                'rate' => 0,
                'nature' => 'N6',
                'scope' => 'reverse_charge',
                'conto_iva_debito_id' => $accounts['vat_debit']->id ?? null,
                'conto_iva_credito_id' => $accounts['vat_credit']->id ?? null,
                'conto_acquisti_id' => $accounts['purchases_expense']->id ?? null,
            ],
            [
                'code' => 'SPLIT22',
                'description' => 'Split payment 22%',
                'rate' => 22,
                'nature' => null,
                'scope' => 'split_payment',
                'conto_iva_debito_id' => $accounts['vat_debit']->id ?? null,
                'conto_vendite_id' => $accounts['sales_revenue']->id ?? null,
            ],
        ];

        foreach ($vatCodes as $vatCode) {
            CodiceIva::query()->updateOrCreate(
                ['code' => $vatCode['code']],
                array_merge($vatCode, [
                    'detraibilita_percent' => 100,
                    'is_active' => true,
                ])
            );
        }

        foreach ([
            'sales_revenue' => 'IVA22V',
            'purchases_expense' => 'IVA22A',
        ] as $systemKey => $vatCode) {
            $account = $accounts[$systemKey] ?? null;
            $vat = CodiceIva::query()->where('code', $vatCode)->first();

            if (!$account || !$vat) {
                continue;
            }

            $account->default_codice_iva_id = $vat->id;
            $account->save();
        }
    }
}
