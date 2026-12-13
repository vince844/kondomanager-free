<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Le rate emesse prima che la coda dell'approvazione passasse (Coda 1068). Fino alla 1.13.0-beta.2 la coda creava lo stesso, dopo, il compito «Emettere
 * rata» e i promemoria dei condòmini segnati come non emessi: nel portale la rata restava «In attesa di emissione», e chi doveva pagarla non poteva segnalare
 * il pagamento né usare il credito. Dalla Coda 873 non succede più; qui si sistemano quelle già rimaste così.
 *
 * Per ogni rata **a giornale** (almeno una quota con la sua scrittura, {@see \App\Models\Gestionale\Rata::aGiornale()}):
 * - i promemoria dei condòmini segnati **non emessi** diventano emessi e visibili. Se allora era stato scelto di non renderli visibili non è rimasto scritto:
 *   si mostrano, perché la rata è già chiesta. Le cifre, lo stato e il resto del promemoria non cambiano, e nessuno riceve un avviso;
 * - il compito «Emettere rata» ancora **aperto** se ne va, come fa l'emissione, con le sue righe di `condominio_evento` e `anagrafica_evento`.
 *
 * Restano come sono: le rate in bozza; i promemoria già emessi, anche quelli nascosti per scelta; quelli più vecchi del campo `is_emitted`, che il portale
 * legge già come emessi; i compiti già chiusi.
 *
 * Solo dati, nessuna struttura. Rieseguibile: la seconda volta non trova niente. Nel dataset di `UpgradeMigrationsRerunTest`; il prima e dopo è in
 * `tests/Feature/Gestionale/RateRimasteInAttesaDiEmissioneTest.php`. Tornando indietro non si rimettono: erano dati sbagliati.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('eventi') || ! Schema::hasTable('rate_quote') || ! Schema::hasColumns('eventi', ['tipo', 'meta', 'visibility', 'is_completed'])
            || ! Schema::hasColumn('rate_quote', 'scrittura_contabile_id')) {
            return;
        }

        $promemoria = 0;
        $this->delleRateAGiornale('scadenza_rata_condomino', false, function (array $eventi) use (&$promemoria) {
            foreach ($eventi as $id => $meta) {
                // Le stesse forme di «falso» che legge il portale (`PaymentReportingController`); senza il campo, il promemoria è di prima e vale come emesso.
                if (! array_key_exists('is_emitted', $meta) || ! in_array($meta['is_emitted'], [false, 0, '0', 'false'], true)) {
                    continue;
                }
                $meta['is_emitted'] = true;
                $meta['is_published'] = true;
                DB::table('eventi')->where('id', $id)->update(['meta' => json_encode($meta), 'visibility' => 'private']);
                $promemoria++;
            }
        });

        $compiti = 0;
        $this->delleRateAGiornale('emissione_rata', true, function (array $eventi) use (&$compiti) {
            $ids = array_keys($eventi);
            foreach (['condominio_evento', 'anagrafica_evento'] as $legame) {
                if (Schema::hasTable($legame)) {
                    DB::table($legame)->whereIn('evento_id', $ids)->delete();
                }
            }
            $compiti += DB::table('eventi')->whereIn('id', $ids)->delete();
        });

        if ($promemoria + $compiti > 0) {
            Log::info("Migrazione delle rate già emesse: {$promemoria} promemoria segnati emessi, {$compiti} compiti «Emettere rata» tolti.");
        }
    }

    public function down(): void
    {
    }

    /**
     * Gli eventi di un tipo che parlano di una rata a giornale, a blocchi, ognuno nella sua transazione. Il numero della rata sta nel `meta`, scritto
     * come numero o come testo.
     *
     * @param callable(array<int, array<string, mixed>>): void $lavora riceve id dell'evento => meta
     */
    private function delleRateAGiornale(string $tipo, bool $soloAperti, callable $lavora): void
    {
        DB::table('eventi')->where('tipo', $tipo)->when($soloAperti, fn ($q) => $q->where('is_completed', false))->select(['id', 'meta'])->chunkById(500, function ($righe) use ($lavora) {
            $eventi = [];
            $rate = [];
            foreach ($righe as $riga) {
                $meta = json_decode((string) ($riga->meta ?? ''), true);
                $rataId = is_array($meta) ? (int) ($meta['context']['rata_id'] ?? 0) : 0;
                if ($rataId > 0) {
                    $eventi[(int) $riga->id] = $meta;
                    $rate[(int) $riga->id] = $rataId;
                }
            }
            if ($rate === []) {
                return;
            }

            $aGiornale = DB::table('rate_quote')->whereIn('rata_id', array_unique(array_values($rate)))->whereNotNull('scrittura_contabile_id')
                ->distinct()->pluck('rata_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
            $suoi = array_filter($eventi, fn (int $id) => isset($aGiornale[$rate[$id]]), ARRAY_FILTER_USE_KEY);
            if ($suoi !== []) {
                DB::transaction(fn () => $lavora($suoi));
            }
        });
    }
};
