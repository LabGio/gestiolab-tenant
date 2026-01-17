<?php
// database/seeders/ItalianCitiesSeeder.php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ItalianCitiesSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Inserimento Italia come paese (idempotente)
        $italyId = DB::table('countries')->where('code', 'IT')->value('id');

        if (!$italyId) {
            DB::table('countries')->insert([
                'code' => 'IT',
                'name' => 'Italia',
                'phone_code' => '+39',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $italyId = DB::table('countries')->where('code', 'IT')->value('id');
        }

        if (!$italyId) {
            throw new \RuntimeException('Impossibile determinare l\'ID del paese IT in tabella countries.');
        }

        // 2. Inserimento di 5 regioni italiane rappresentative
        $regions = [
            ['code' => 'LOM', 'name' => 'Lombardia', 'type' => 'region'],
            ['code' => 'LAZ', 'name' => 'Lazio', 'type' => 'region'],
            ['code' => 'CAM', 'name' => 'Campania', 'type' => 'region'],
            ['code' => 'EMR', 'name' => 'Emilia-Romagna', 'type' => 'region'],
            ['code' => 'VEN', 'name' => 'Veneto', 'type' => 'region'],
            ['code' => 'TOS', 'name' => 'Toscana', 'type' => 'region'],
            ['code' => 'PIE', 'name' => 'Piemonte', 'type' => 'region'],
            ['code' => 'PUG', 'name' => 'Puglia', 'type' => 'region'],
            ['code' => 'SIC', 'name' => 'Sicilia', 'type' => 'region'],
            ['code' => 'SAR', 'name' => 'Sardegna', 'type' => 'region'],
        ];

        $regionIds = [];
        foreach ($regions as $region) {
            DB::table('administrative_regions')->updateOrInsert(
                [
                    'country_id' => $italyId,
                    'code' => $region['code'],
                ],
                [
                'country_id' => $italyId,
                'code' => $region['code'],
                'name' => $region['name'],
                'type' => $region['type'],
                'created_at' => now(),
                'updated_at' => now(),
                ]
            );
        }

        // Rebuild mapping from DB to avoid any drift/mismatch
        $regionIds = DB::table('administrative_regions')
            ->where('country_id', $italyId)
            ->pluck('id', 'code')
            ->all();

        // 3. Inserimento di 10 province (una per regione + alcune extra)
        $provinces = [
            ['region' => 'LOM', 'code' => 'MI', 'name' => 'Milano', 'type' => 'province'],
            ['region' => 'LOM', 'code' => 'BG', 'name' => 'Bergamo', 'type' => 'province'],
            ['region' => 'LAZ', 'code' => 'RM', 'name' => 'Roma', 'type' => 'province'],
            ['region' => 'LAZ', 'code' => 'LT', 'name' => 'Latina', 'type' => 'province'],
            ['region' => 'CAM', 'code' => 'NA', 'name' => 'Napoli', 'type' => 'province'],
            ['region' => 'EMR', 'code' => 'BO', 'name' => 'Bologna', 'type' => 'province'],
            ['region' => 'VEN', 'code' => 'VE', 'name' => 'Venezia', 'type' => 'province'],
            ['region' => 'VEN', 'code' => 'VR', 'name' => 'Verona', 'type' => 'province'],
            ['region' => 'TOS', 'code' => 'FI', 'name' => 'Firenze', 'type' => 'province'],
            ['region' => 'PIE', 'code' => 'TO', 'name' => 'Torino', 'type' => 'province'],
        ];

        $provinceIds = [];
        foreach ($provinces as $province) {
            $regionId = $regionIds[$province['region']] ?? null;
            if (!$regionId) {
                throw new \RuntimeException("Regione mancante per codice {$province['region']} durante il seed delle province.");
            }

            DB::table('administrative_areas')->updateOrInsert(
                [
                    'country_id' => $italyId,
                    'region_id' => $regionId,
                    'code' => $province['code'],
                ],
                [
                    'country_id' => $italyId,
                    'region_id' => $regionId,
                    'code' => $province['code'],
                    'name' => $province['name'],
                    'type' => $province['type'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        // Rebuild mapping from DB (same reason as regions)
        $provinceIds = DB::table('administrative_areas')
            ->where('country_id', $italyId)
            ->pluck('id', 'code')
            ->all();

        // 4. Inserimento di 50 comuni italiani
        $comuni = [
            // Lombardia - Milano
            ['area_id' => $provinceIds['MI'], 'region_id' => $regionIds['LOM'], 'name' => 'Milano', 'normalized_name' => 'MILANO'],
            ['area_id' => $provinceIds['MI'], 'region_id' => $regionIds['LOM'], 'name' => 'Sesto San Giovanni', 'normalized_name' => 'ESTO SAN GIOVANNI'],
            ['area_id' => $provinceIds['MI'], 'region_id' => $regionIds['LOM'], 'name' => 'Cinisello Balsamo', 'normalized_name' => 'CINISELLO BALSAMO'],
            ['area_id' => $provinceIds['MI'], 'region_id' => $regionIds['LOM'], 'name' => 'Rho', 'normalized_name' => 'RHO'],
            ['area_id' => $provinceIds['MI'], 'region_id' => $regionIds['LOM'], 'name' => 'Cologno Monzese', 'normalized_name' => 'COLOGNO MONZESE'],

            // Lombardia - Bergamo
            ['area_id' => $provinceIds['BG'], 'region_id' => $regionIds['LOM'], 'name' => 'Bergamo', 'normalized_name' => 'BERGAMO'],
            ['area_id' => $provinceIds['BG'], 'region_id' => $regionIds['LOM'], 'name' => 'Dalmine', 'normalized_name' => 'DALMINE'],
            ['area_id' => $provinceIds['BG'], 'region_id' => $regionIds['LOM'], 'name' => 'Treviglio', 'normalized_name' => 'TREVIGLIO'],
            ['area_id' => $provinceIds['BG'], 'region_id' => $regionIds['LOM'], 'name' => 'Seriate', 'normalized_name' => 'SERIATE'],

            // Lazio - Roma
            ['area_id' => $provinceIds['RM'], 'region_id' => $regionIds['LAZ'], 'name' => 'Roma', 'normalized_name' => 'ROMA'],
            ['area_id' => $provinceIds['RM'], 'region_id' => $regionIds['LAZ'], 'name' => 'Guidonia Montecelio', 'normalized_name' => 'GUIDONIA MONTECELIO'],
            ['area_id' => $provinceIds['RM'], 'region_id' => $regionIds['LAZ'], 'name' => 'Fiumicino', 'normalized_name' => 'FIUMICINO'],
            ['area_id' => $provinceIds['RM'], 'region_id' => $regionIds['LAZ'], 'name' => 'Tivoli', 'normalized_name' => 'TIVOLI'],
            ['area_id' => $provinceIds['RM'], 'region_id' => $regionIds['LAZ'], 'name' => 'Velletri', 'normalized_name' => 'VELLETRI'],

            // Lazio - Latina
            ['area_id' => $provinceIds['LT'], 'region_id' => $regionIds['LAZ'], 'name' => 'Latina', 'normalized_name' => 'LATINA'],
            ['area_id' => $provinceIds['LT'], 'region_id' => $regionIds['LAZ'], 'name' => 'Aprilia', 'normalized_name' => 'APRILIA'],
            ['area_id' => $provinceIds['LT'], 'region_id' => $regionIds['LAZ'], 'name' => 'Formia', 'normalized_name' => 'FORMIA'],

            // Campania - Napoli
            ['area_id' => $provinceIds['NA'], 'region_id' => $regionIds['CAM'], 'name' => 'Napoli', 'normalized_name' => 'NAPOLI'],
            ['area_id' => $provinceIds['NA'], 'region_id' => $regionIds['CAM'], 'name' => 'Giugliano in Campania', 'normalized_name' => 'GIUGLIANO IN CAMPANIA'],
            ['area_id' => $provinceIds['NA'], 'region_id' => $regionIds['CAM'], 'name' => 'Torre del Greco', 'normalized_name' => 'TORRE DEL GRECO'],
            ['area_id' => $provinceIds['NA'], 'region_id' => $regionIds['CAM'], 'name' => 'Pozzuoli', 'normalized_name' => 'POZZUOLI'],
            ['area_id' => $provinceIds['NA'], 'region_id' => $regionIds['CAM'], 'name' => 'Casoria', 'normalized_name' => 'CASORIA'],

            // Emilia-Romagna - Bologna
            ['area_id' => $provinceIds['BO'], 'region_id' => $regionIds['EMR'], 'name' => 'Bologna', 'normalized_name' => 'BOLOGNA'],
            ['area_id' => $provinceIds['BO'], 'region_id' => $regionIds['EMR'], 'name' => 'Imola', 'normalized_name' => 'IMOLA'],
            ['area_id' => $provinceIds['BO'], 'region_id' => $regionIds['EMR'], 'name' => 'San Lazzaro di Savena', 'normalized_name' => 'SAN LAZZARO DI SAVENA'],
            ['area_id' => $provinceIds['BO'], 'region_id' => $regionIds['EMR'], 'name' => 'Casalecchio di Reno', 'normalized_name' => 'CASALECCHIO DI RENO'],

            // Veneto - Venezia
            ['area_id' => $provinceIds['VE'], 'region_id' => $regionIds['VEN'], 'name' => 'Venezia', 'normalized_name' => 'VENEZIA'],
            ['area_id' => $provinceIds['VE'], 'region_id' => $regionIds['VEN'], 'name' => 'Chioggia', 'normalized_name' => 'CHIOGGIA'],
            ['area_id' => $provinceIds['VE'], 'region_id' => $regionIds['VEN'], 'name' => 'San Donà di Piave', 'normalized_name' => 'SAN DONA DI PIAVE'],

            // Veneto - Verona
            ['area_id' => $provinceIds['VR'], 'region_id' => $regionIds['VEN'], 'name' => 'Verona', 'normalized_name' => 'VERONA'],
            ['area_id' => $provinceIds['VR'], 'region_id' => $regionIds['VEN'], 'name' => 'Villafranca di Verona', 'normalized_name' => 'VILLAFRANCA DI VERONA'],
            ['area_id' => $provinceIds['VR'], 'region_id' => $regionIds['VEN'], 'name' => 'Legnago', 'normalized_name' => 'LEGNAGO'],

            // Toscana - Firenze
            ['area_id' => $provinceIds['FI'], 'region_id' => $regionIds['TOS'], 'name' => 'Firenze', 'normalized_name' => 'FIRENZE'],
            ['area_id' => $provinceIds['FI'], 'region_id' => $regionIds['TOS'], 'name' => 'Scandicci', 'normalized_name' => 'SCANDICCI'],
            ['area_id' => $provinceIds['FI'], 'region_id' => $regionIds['TOS'], 'name' => 'Sesto Fiorentino', 'normalized_name' => 'ESTO FIORENTINO'],
            ['area_id' => $provinceIds['FI'], 'region_id' => $regionIds['TOS'], 'name' => 'Empoli', 'normalized_name' => 'EMPOLI'],

            // Piemonte - Torino
            ['area_id' => $provinceIds['TO'], 'region_id' => $regionIds['PIE'], 'name' => 'Torino', 'normalized_name' => 'TORINO'],
            ['area_id' => $provinceIds['TO'], 'region_id' => $regionIds['PIE'], 'name' => 'Moncalieri', 'normalized_name' => 'MONCALIERI'],
            ['area_id' => $provinceIds['TO'], 'region_id' => $regionIds['PIE'], 'name' => 'Rivoli', 'normalized_name' => 'RIVOLI'],
            ['area_id' => $provinceIds['TO'], 'region_id' => $regionIds['PIE'], 'name' => 'Collegno', 'normalized_name' => 'COLLEGNO'],
            ['area_id' => $provinceIds['TO'], 'region_id' => $regionIds['PIE'], 'name' => 'Nichelino', 'normalized_name' => 'NICHELINO'],

            // Altri comuni importanti
            ['area_id' => $provinceIds['NA'], 'region_id' => $regionIds['CAM'], 'name' => 'Salerno', 'normalized_name' => 'SALERNO'],
            ['area_id' => $provinceIds['BO'], 'region_id' => $regionIds['EMR'], 'name' => 'Modena', 'normalized_name' => 'MODENA'],
            ['area_id' => $provinceIds['BO'], 'region_id' => $regionIds['EMR'], 'name' => 'Parma', 'normalized_name' => 'PARMA'],
            ['area_id' => $provinceIds['VE'], 'region_id' => $regionIds['VEN'], 'name' => 'Padova', 'normalized_name' => 'PADOVA'],
            ['area_id' => $provinceIds['VE'], 'region_id' => $regionIds['VEN'], 'name' => 'Treviso', 'normalized_name' => 'TREVISO'],
            ['area_id' => $provinceIds['FI'], 'region_id' => $regionIds['TOS'], 'name' => 'Prato', 'normalized_name' => 'PRATO'],
            ['area_id' => $provinceIds['FI'], 'region_id' => $regionIds['TOS'], 'name' => 'Livorno', 'normalized_name' => 'LIVORNO'],
            ['area_id' => $provinceIds['TO'], 'region_id' => $regionIds['PIE'], 'name' => 'Novara', 'normalized_name' => 'NOVARA'],
            ['area_id' => $provinceIds['BG'], 'region_id' => $regionIds['LOM'], 'name' => 'Brescia', 'normalized_name' => 'BRESCIA'],
            ['area_id' => $provinceIds['MI'], 'region_id' => $regionIds['LOM'], 'name' => 'Monza', 'normalized_name' => 'MONZA'],
            ['area_id' => $provinceIds['RM'], 'region_id' => $regionIds['LAZ'], 'name' => 'Viterbo', 'normalized_name' => 'VITERBO'],
        ];

        $cityIds = [];
        foreach ($comuni as $comune) {
            DB::table('cities')->updateOrInsert(
                [
                    'country_id' => $italyId,
                    'area_id' => $comune['area_id'],
                    'region_id' => $comune['region_id'],
                    'name' => $comune['name'],
                ],
                [
                    'country_id' => $italyId,
                    'area_id' => $comune['area_id'],
                    'region_id' => $comune['region_id'],
                    'name' => $comune['name'],
                    'normalized_name' => $comune['normalized_name'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            $cityId = DB::table('cities')
                ->where('country_id', $italyId)
                ->where('area_id', $comune['area_id'])
                ->where('region_id', $comune['region_id'])
                ->where('name', $comune['name'])
                ->value('id');

            if (!$cityId) {
                throw new \RuntimeException("Impossibile determinare l'ID della città {$comune['name']} durante il seed.");
            }

            $cityIds[$comune['name']] = (int) $cityId;
        }

        // 5. Inserimento CAP per alcuni comuni
        $capExamples = [
            ['Milano' => ['20121', '20122', '20123']],
            ['Roma' => ['00118', '00119', '00120']],
            ['Napoli' => ['80121', '80122', '80123']],
            ['Torino' => ['10121', '10122', '10123']],
            ['Firenze' => ['50121', '50122', '50123']],
            ['Bologna' => ['40121', '40122', '40123']],
            ['Venezia' => ['30121', '30122', '30123']],
            ['Verona' => ['37121', '37122', '37123']],
            ['Bergamo' => ['24121', '24122', '24123']],
            ['Latina' => ['04100', '04101', '04102']],
        ];

        foreach ($capExamples as $cityCaps) {
            foreach ($cityCaps as $cityName => $caps) {
                if (isset($cityIds[$cityName])) {
                    foreach ($caps as $index => $cap) {
                        DB::table('postal_codes')->updateOrInsert(
                            [
                                'city_id' => $cityIds[$cityName],
                                'code' => $cap,
                            ],
                            [
                                'is_primary' => ($index === 0), // Il primo CAP è principale
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]
                        );
                    }
                }
            }
        }

        // 6. Inserimento di alcune frazioni
        $frazioni = [
            ['Milano' => 'Quarto Oggiaro'],
            ['Milano' => 'Navigli'],
            ['Roma' => 'Eur'],
            ['Roma' => 'Trastevere'],
            ['Napoli' => 'Vomero'],
            ['Napoli' => 'Posillipo'],
            ['Torino' => 'Lingotto'],
            ['Firenze' => 'Oltrarno'],
        ];

        foreach ($frazioni as $frazione) {
            foreach ($frazione as $cityName => $localityName) {
                if (isset($cityIds[$cityName])) {
                    DB::table('localities')->updateOrInsert(
                        [
                            'city_id' => $cityIds[$cityName],
                            'name' => $localityName,
                        ],
                        [
                            'normalized_name' => strtoupper($localityName),
                            'postal_code' => null, // Puoi inserire CAP specifici se disponibili
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]
                    );
                }
            }
        }

        $this->command->info('Inseriti 50 comuni italiani con relativi CAP e frazioni!');
    }
}
