<?php
// database/seeders/ItalianCitiesSeeder.php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ItalianCitiesSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $base = base_path('json_address');
        $regionsJson = $this->loadJson($base . '/gi_regioni.json');
        $provincesJson = $this->loadJson($base . '/gi_province.json');
        $citiesJson = $this->loadJson($base . '/gi_comuni.json');
        $comuniCapJson = $this->loadJson($base . '/gi_comuni_cap.json');
        $capJson = $this->loadJson($base . '/gi_cap.json');

        DB::transaction(function () use ($now, $regionsJson, $provincesJson, $citiesJson, $comuniCapJson, $capJson) {
            // 1) Country IT (idempotente)
            DB::table('countries')->upsert(
                [[
                    'code' => 'IT',
                    'name' => 'Italia',
                    'phone_code' => '+39',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]],
                ['code'],
                ['name', 'phone_code', 'updated_at']
            );

            $italyId = DB::table('countries')->where('code', 'IT')->value('id');
            if (!$italyId) {
                throw new \RuntimeException('Impossibile determinare l\'ID del paese IT in tabella countries.');
            }

            // Cleanup legacy/demo regions (e.g. LOM/LAZ/...) to avoid mixing datasets.
            // Official ISTAT region codes are 2-digit numeric strings (01..20).
            $invalidRegionIds = DB::table('administrative_regions')
                ->where('country_id', $italyId)
                ->get(['id', 'code'])
                ->filter(function ($row) {
                    $code = (string) ($row->code ?? '');
                    return $code !== '' && !preg_match('/^\d{2}$/', $code);
                })
                ->pluck('id')
                ->all();

            if ($invalidRegionIds !== []) {
                DB::table('administrative_regions')->whereIn('id', $invalidRegionIds)->delete();
            }

            // 2) Regioni (administrative_regions)
            $seededRegions = 0;
            foreach ($regionsJson as $region) {
                $regionCode = (string) ($region['codice_regione'] ?? '');
                $regionName = (string) ($region['denominazione_regione'] ?? '');

                if ($regionCode === '' || $regionName === '') {
                    continue;
                }

                DB::table('administrative_regions')->updateOrInsert(
                    [
                        'country_id' => $italyId,
                        'code' => $regionCode,
                    ],
                    [
                        'name' => $regionName,
                        'type' => 'region',
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
                $seededRegions++;
            }

            $regionIds = DB::table('administrative_regions')
                ->where('country_id', $italyId)
                ->pluck('id', 'code')
                ->all();

            // 3) Province (administrative_areas)
            $seededProvinces = 0;
            foreach ($provincesJson as $province) {
                $regionCode = (string) ($province['codice_regione'] ?? '');
                $provinceCode = (string) ($province['sigla_provincia'] ?? '');
                $provinceName = (string) ($province['denominazione_provincia'] ?? '');
                $provinceType = (string) ($province['tipologia_provincia'] ?? 'province');

                if ($regionCode === '' || $provinceCode === '' || $provinceName === '') {
                    continue;
                }

                $regionId = $regionIds[$regionCode] ?? null;
                if (!$regionId) {
                    continue;
                }

                DB::table('administrative_areas')->updateOrInsert(
                    [
                        'country_id' => $italyId,
                        'code' => $provinceCode,
                    ],
                    [
                        'region_id' => $regionId,
                        'name' => $provinceName,
                        'type' => $provinceType,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
                $seededProvinces++;
            }

            $provinceIds = DB::table('administrative_areas')
                ->where('country_id', $italyId)
                ->pluck('id', 'code')
                ->all();

            $provinceRegionIds = DB::table('administrative_areas')
                ->where('country_id', $italyId)
                ->pluck('region_id', 'code')
                ->all();

            // Cleanup a few legacy/demo comuni inserted with the wrong province.
            // (The previous sample seeder placed some cities under the wrong area_id).
            $legacyWrongCities = [
                ['name' => 'Salerno', 'wrong_province' => 'NA'],
                ['name' => 'Modena', 'wrong_province' => 'BO'],
                ['name' => 'Parma', 'wrong_province' => 'BO'],
                ['name' => 'Padova', 'wrong_province' => 'VE'],
                ['name' => 'Treviso', 'wrong_province' => 'VE'],
                ['name' => 'Prato', 'wrong_province' => 'FI'],
                ['name' => 'Livorno', 'wrong_province' => 'FI'],
                ['name' => 'Novara', 'wrong_province' => 'TO'],
                ['name' => 'Brescia', 'wrong_province' => 'BG'],
                ['name' => 'Monza', 'wrong_province' => 'MI'],
                ['name' => 'Viterbo', 'wrong_province' => 'RM'],
            ];

            foreach ($legacyWrongCities as $item) {
                $wrongAreaId = $provinceIds[$item['wrong_province']] ?? null;
                if (!$wrongAreaId) {
                    continue;
                }
                DB::table('cities')
                    ->where('country_id', $italyId)
                    ->where('area_id', $wrongAreaId)
                    ->where('name', $item['name'])
                    ->delete();
            }

            $legacyLocalityNames = [
                'Quarto Oggiaro',
                'Navigli',
                'Eur',
                'Trastevere',
                'Vomero',
                'Posillipo',
                'Lingotto',
                'Oltrarno',
            ];

            DB::table('localities')
                ->whereIn('name', $legacyLocalityNames)
                ->whereIn('city_id', function ($q) use ($italyId) {
                    $q->select('id')->from('cities')->where('country_id', $italyId);
                })
                ->delete();

            // 4) Comuni (cities)
            $seededCities = 0;
            $comuneByIstat = [];
            foreach ($citiesJson as $comune) {
                $istat = (string) ($comune['codice_istat'] ?? '');
                $provinceCode = (string) ($comune['sigla_provincia'] ?? '');
                $name = (string) ($comune['denominazione_ita'] ?? '');

                if ($istat !== '' && $provinceCode !== '' && $name !== '') {
                    $comuneByIstat[$istat] = [
                        'sigla_provincia' => $provinceCode,
                        'name' => $name,
                    ];
                }

                if ($provinceCode === '' || $name === '') {
                    continue;
                }

                $areaId = $provinceIds[$provinceCode] ?? null;
                $regionId = $provinceRegionIds[$provinceCode] ?? null;

                if (!$areaId) {
                    continue;
                }

                DB::table('cities')->updateOrInsert(
                    [
                        'country_id' => $italyId,
                        'area_id' => $areaId,
                        'name' => $name,
                    ],
                    [
                        'region_id' => $regionId,
                        'normalized_name' => $this->normalizeName($name),
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
                $seededCities++;
            }

            // 5) CAP (postal_codes)
            // Primary CAP mapping: first CAP we find for each ISTAT in gi_comuni_cap.json
            $primaryCapByIstat = [];
            foreach ($comuniCapJson as $row) {
                $istat = (string) ($row['codice_istat'] ?? '');
                $cap = (string) ($row['cap'] ?? '');
                if ($istat !== '' && $cap !== '' && !isset($primaryCapByIstat[$istat])) {
                    $primaryCapByIstat[$istat] = $cap;
                }
            }

            $cityKeyToId = DB::table('cities')
                ->where('country_id', $italyId)
                ->select(['id', 'area_id', 'name'])
                ->get()
                ->mapWithKeys(function ($row) {
                    $key = ((string) $row->area_id) . '|' . (string) $row->name;
                    return [$key => (int) $row->id];
                })
                ->all();

            $postalRows = [];
            $seededCaps = 0;
            foreach ($capJson as $capRow) {
                $istat = (string) ($capRow['codice_istat'] ?? '');
                $cap = (string) ($capRow['cap'] ?? '');

                if ($istat === '' || $cap === '') {
                    continue;
                }

                $comune = $comuneByIstat[$istat] ?? null;
                if (!$comune) {
                    continue;
                }

                $provinceCode = (string) ($comune['sigla_provincia'] ?? '');
                $name = (string) ($comune['name'] ?? '');

                if ($provinceCode === '' || $name === '') {
                    continue;
                }

                $areaId = $provinceIds[$provinceCode] ?? null;
                if (!$areaId) {
                    continue;
                }

                $cityId = $cityKeyToId[((string) $areaId) . '|' . $name] ?? null;
                if (!$cityId) {
                    continue;
                }

                $postalRows[] = [
                    'city_id' => $cityId,
                    'code' => $cap,
                    'is_primary' => (($primaryCapByIstat[$istat] ?? null) === $cap),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($postalRows) >= 1000) {
                    DB::table('postal_codes')->upsert(
                        $postalRows,
                        ['code', 'city_id'],
                        ['is_primary', 'updated_at']
                    );
                    $seededCaps += count($postalRows);
                    $postalRows = [];
                }
            }

            if ($postalRows !== []) {
                DB::table('postal_codes')->upsert(
                    $postalRows,
                    ['code', 'city_id'],
                    ['is_primary', 'updated_at']
                );
                $seededCaps += count($postalRows);
            }

            // 6) Localities: dataset non presente nei JSON forniti (si lascia la tabella vuota)

            if ($this->command) {
                $this->command->info("Italia seed completato: regioni={$seededRegions}, province={$seededProvinces}, comuni={$seededCities}, CAP={$seededCaps}.");
                $this->command->info('Nota: non risultano dati frazioni/localities nei JSON (tabella localities non popolata).');
            }
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadJson(string $path): array
    {
        if (!is_file($path)) {
            throw new \RuntimeException("File JSON non trovato: {$path}");
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException("Impossibile leggere il file JSON: {$path}");
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException("JSON non valido o non-array: {$path}");
        }

        return $decoded;
    }

    private function normalizeName(string $value): string
    {
        $normalized = Str::of($value)
            ->ascii()
            ->upper()
            ->replace(['\'', '’'], ' ')
            ->replace(['/', '-'], ' ')
            ->replaceMatches('/[^A-Z0-9 ]+/', ' ')
            ->squish()
            ->toString();

        return $normalized;
    }
}
