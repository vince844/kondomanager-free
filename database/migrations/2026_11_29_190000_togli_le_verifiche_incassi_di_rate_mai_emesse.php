<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le «Verifica incassi» nate all'approvazione del piano per rate mai emesse. Da oggi la verifica nasce quando la rata è emessa; quelle nate prima
 * per una rata ancora in bozza sono compiti per incassi che nessuno ha chiesto, e scaduti stanno nell'Inbox e nell'agenda.
 *
 * Si tolgono solo le verifiche **aperte** di una rata **in bozza** (stato `bozza` e nessuna quota a giornale) **senza una risposta** in
 * `risposte_promemoria`: un «Ricordamelo» o una nota restano, con la loro verifica. Una verifica chiusa, o di una rata emessa, resta. Con la verifica
 * se ne vanno le sue righe di `condominio_evento` e `anagrafica_evento` (sono sue); le cose da fare, le memo e le risposte non puntano a questi
 * compiti, e comunque le loro chiavi lasciano vuoto.
 *
 * Solo dati, nessuna struttura. Rieseguibile: la seconda volta non trova niente. Nel dataset di `UpgradeMigrationsRerunTest`. Tornando indietro non si
 * rimettono: l'emissione le crea quando servono.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('eventi') || ! Schema::hasTable('rate') || ! Schema::hasTable('rate_quote')
            || ! Schema::hasColumns('eventi', ['tipo', 'meta', 'is_completed'])) {
            return;
        }

        $daTogliere = [];
        DB::table('eventi')->where('tipo', 'controllo_incassi')->where('is_completed', false)->orderBy('id')->select(['id', 'meta'])
            ->chunkById(500, function ($righe) use (&$daTogliere) {
                $perRata = [];
                foreach ($righe as $r) {
                    $meta = json_decode((string) ($r->meta ?? ''), true);
                    $rataId = (int) ($meta['context']['rata_id'] ?? 0);
                    if ($rataId > 0) {
                        $perRata[$rataId][] = (int) $r->id;
                    }
                }
                if ($perRata === []) {
                    return;
                }

                $inBozza = DB::table('rate')->whereIn('id', array_keys($perRata))->where('stato', 'bozza')
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('rate_quote')->whereColumn('rate_quote.rata_id', 'rate.id')->whereNotNull('rate_quote.scrittura_contabile_id'))
                    ->pluck('id')->map(fn ($id) => (int) $id)->all();
                foreach ($inBozza as $rataId) {
                    array_push($daTogliere, ...$perRata[$rataId]);
                }
            });

        if ($daTogliere !== [] && Schema::hasTable('risposte_promemoria')) {
            $conRisposta = DB::table('risposte_promemoria')->whereIn('evento_id', $daTogliere)->pluck('evento_id')->map(fn ($id) => (int) $id)->all();
            $daTogliere = array_values(array_diff($daTogliere, $conRisposta));
        }

        foreach (array_chunk($daTogliere, 500) as $ids) {
            DB::transaction(function () use ($ids) {
                foreach (['condominio_evento', 'anagrafica_evento'] as $legame) {
                    if (Schema::hasTable($legame)) {
                        DB::table($legame)->whereIn('evento_id', $ids)->delete();
                    }
                }
                DB::table('eventi')->whereIn('id', $ids)->delete();
            });
        }
    }

    public function down(): void
    {
    }
};
