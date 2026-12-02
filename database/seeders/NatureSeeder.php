<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class NatureSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(bool $preserveExisting = false): void
    {
        $nature = [
            ['nome' => 'N1', 'rif_legge' => 'Escluse ex art. 15 DPR 633/72'],
            ['nome' => 'N2.1', 'rif_legge' => 'Non soggette ad IVA ai sensi degli artt. da 7 a 7-septies DPR 633/72'],
            ['nome' => 'N2.2', 'rif_legge' => 'Non soggette - altri casi'],
            ['nome' => 'N3.1', 'rif_legge' => 'Non imponibili - esportazioni (art. 8 DPR 633/72)'],
            ['nome' => 'N3.2', 'rif_legge' => 'Non imponibili - cessioni intracomunitarie (art. 41 DL 331/93)'],
            ['nome' => 'N3.3', 'rif_legge' => 'Non imponibili - cessioni verso San Marino (art. 71 DPR 633/72)'],
            ['nome' => 'N3.4', 'rif_legge' => 'Non imponibili - operazioni assimilate alle cessioni all\'esportazione (art. 8-bis DPR 633/72)'],
            ['nome' => 'N3.5', 'rif_legge' => 'Non imponibili - a seguito di dichiarazioni d\'intento (art. 8, c.1, lett. c DPR 633/72)'],
            ['nome' => 'N3.6', 'rif_legge' => 'Non imponibili - altre operazioni che non concorrono alla formazione del plafond'],
            ['nome' => 'N4', 'rif_legge' => 'Esenti (art. 10 DPR 633/72)'],
            ['nome' => 'N5', 'rif_legge' => 'Regime del margine / IVA non esposta in fattura'],
            ['nome' => 'N6.1', 'rif_legge' => 'Inversione contabile - cessione di rottami e altri materiali di recupero (art. 74, c. 7 e 8 DPR 633/72)'],
            ['nome' => 'N6.2', 'rif_legge' => 'Inversione contabile - cessione di oro e argento puro (art. 17, c. 5 DPR 633/72)'],
            ['nome' => 'N6.3', 'rif_legge' => 'Inversione contabile - subappalto nel settore edile (art. 17, c. 6, lett. a DPR 633/72)'],
            ['nome' => 'N6.4', 'rif_legge' => 'Inversione contabile - cessione di fabbricati (art. 17, c. 6, lett. a-bis DPR 633/72)'],
            ['nome' => 'N6.5', 'rif_legge' => 'Inversione contabile - cessione di telefoni cellulari (art. 17, c. 6, lett. b DPR 633/72)'],
            ['nome' => 'N6.6', 'rif_legge' => 'Inversione contabile - cessione di prodotti elettronici (art. 17, c. 6, lett. c DPR 633/72)'],
            ['nome' => 'N6.7', 'rif_legge' => 'Inversione contabile - prestazioni comparto edile e settori connessi (art. 17, c. 6, lett. a-ter DPR 633/72)'],
            ['nome' => 'N6.8', 'rif_legge' => 'Inversione contabile - operazioni settore energetico (art. 17, c. 6, lett. d-bis, d-ter, d-quater DPR 633/72)'],
            ['nome' => 'N6.9', 'rif_legge' => 'Inversione contabile - altri casi'],
            ['nome' => 'N7', 'rif_legge' => 'IVA assolta in altro Stato UE (regimi OSS/IOSS o analoghi)'],
        ];

        foreach ($nature as $item) {
            if ($preserveExisting) {
                if (!DB::table('nature')->where('nome', $item['nome'])->exists()) {
                    DB::table('nature')->insert($item);
                }
            } else {
                DB::table('nature')->updateOrInsert(
                    ['nome' => $item['nome']],
                    ['rif_legge' => $item['rif_legge']]
                );
            }
        }
    }
}
