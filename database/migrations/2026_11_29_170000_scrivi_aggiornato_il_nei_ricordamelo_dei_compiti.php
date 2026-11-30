<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * I «Ricordamelo» già scritti sui compiti dell'Inbox: fino a oggi `dati.aggiornato_il` c'era solo per i commenti, gli allegati e «Da moderare», e senza
 * quel giorno un compito riaperto dal programma (lo storno di un incasso, la segnalazione riaperta) restava nascosto fino al giorno scelto
 * (`Evento::scopeCompitiAperti`). Per ogni risposta `compito` in stato `ricordamelo` senza `aggiornato_il`, il giorno diventa quello in cui la risposta è
 * stata scritta (`updated_at`, in UTC come lo scrive il «Ricordamelo»).
 *
 * Solo dati, nessuna struttura. Rieseguibile: tocca solo le righe dove la chiave manca, la seconda volta non ne trova. Nel dataset di
 * `UpgradeMigrationsRerunTest`. Tornando indietro le righe restano come sono.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('risposte_promemoria') || ! Schema::hasColumns('risposte_promemoria', ['argomento', 'stato', 'dati', 'updated_at'])) {
            return;
        }

        DB::table('risposte_promemoria')->where('argomento', 'compito')->where('stato', 'ricordamelo')->orderBy('id')
            ->chunkById(500, function ($righe) {
                foreach ($righe as $r) {
                    $dati = json_decode((string) ($r->dati ?? ''), true);
                    $dati = is_array($dati) ? $dati : [];
                    if (($dati['aggiornato_il'] ?? null) !== null) {
                        continue;
                    }
                    $il = $r->updated_at === null ? CarbonImmutable::now('UTC') : CarbonImmutable::parse((string) $r->updated_at, config('app.timezone'))->utc();
                    DB::table('risposte_promemoria')->where('id', $r->id)->update(['dati' => json_encode(array_merge($dati, ['aggiornato_il' => $il->format('Y-m-d H:i:s')]),
                        JSON_UNESCAPED_UNICODE)]);
                }
            });
    }

    public function down(): void
    {
    }
};
