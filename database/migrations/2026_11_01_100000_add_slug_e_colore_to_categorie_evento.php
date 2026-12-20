<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le categorie dell'agenda: la chiave fissa di quelle di serie e il colore di tutte (Coda 936).
 *
 * - `slug`: la chiave con cui il programma ritrova le sue sette, invece che per nome. Le altre, dello studio, restano senza.
 * - `colore`: il nome di uno dei dodici colori pronti. Chi ne ha già uno lo tiene; vuoto vuol dire grigio.
 * - I nomi non cambiano. La descrizione «Auto», scritta dal programma, diventa quella vera, perché ora si legge in una pagina.
 * - «scadenze_amministrative» era un doppione scritto dalla registrazione delle fatture nel ramo di sviluppo, dal 25/02 al 15/03/2026: i suoi eventi
 *   passano a «Scadenze amministrative» e la riga si toglie. Se quella giusta non c'è, è lei a prenderne il nome.
 *
 * La data è quella della prima migrazione dopo la 1.11.0, e non di quando è stata scritta: «crea_i_compiti_delle_segnalazioni_aperte», «crea_i_compiti_da_moderare»
 * e «allinea_i_promemoria_delle_ritenute» scrivono nell'agenda con il codice di oggi, che cerca `slug`. Con una data dopo di loro, chi aggiorna dalla 1.11.0 si
 * fermerebbe lì. Dove quelle sono già passate, questa gira lo stesso.
 *
 * Una guardia per colonna: su MySQL il DDL non è transazionale, e una ripresa fa solo ciò che manca.
 */
return new class extends Migration
{
    private const DI_SERIE = [
        'Manutenzione' => ['manutenzione', 'arancione', 'Attività tecniche programmate o urgenti.'],
        'Assemblea' => ['assemblea', 'viola', 'Incontri ufficiali tra i condomini.'],
        'Pulizia' => ['pulizia', 'celeste', 'Interventi di pulizia ordinaria o straordinaria.'],
        'Generiche' => ['generiche', 'grigio', 'Eventi generici.'],
        'Richieste di intervento' => ['richieste_intervento', 'rosso', 'Segnalazioni dai condomini.'],
        'Scadenze amministrative' => ['scadenze_amministrative', 'blu', 'Promemoria tecnici per l\'amministratore (es. emissione rate).'],
        'Scadenze rate' => ['scadenze_rate', 'verde', 'Scadenze di pagamento rate visibili ai condòmini.'],
    ];

    private const DOPPIONE = 'scadenze_amministrative';

    public function up(): void
    {
        if (! Schema::hasTable('categorie_evento')) {
            return;
        }

        if (! Schema::hasColumn('categorie_evento', 'slug')) {
            Schema::table('categorie_evento', function (Blueprint $tabella) {
                $tabella->string('slug', 60)->nullable()->after('name');
            });
        }

        if (! Schema::hasColumn('categorie_evento', 'colore')) {
            Schema::table('categorie_evento', function (Blueprint $tabella) {
                $tabella->string('colore', 20)->nullable()->after('description');
            });
        }

        DB::transaction(function () {
            $this->togliIlDoppione();

            foreach (self::DI_SERIE as $nome => [$chiave, $colore, $descrizione]) {
                $categoria = DB::table('categorie_evento')->where('slug', $chiave)->first()
                    ?? DB::table('categorie_evento')->whereNull('slug')->where('name', $nome)->orderBy('id')->first();
                if ($categoria === null) {
                    continue;
                }

                DB::table('categorie_evento')->where('id', $categoria->id)->update([
                    'slug' => $chiave,
                    'colore' => $categoria->colore ?? $colore,
                    'description' => $categoria->description === 'Auto' ? $descrizione : $categoria->description,
                ]);
            }
        });
    }

    private function togliIlDoppione(): void
    {
        $doppioni = DB::table('categorie_evento')->where('name', self::DOPPIONE)->orderBy('id')->pluck('id');
        if ($doppioni->isEmpty()) {
            return;
        }

        $giusta = DB::table('categorie_evento')->where('name', 'Scadenze amministrative')->orderBy('id')->value('id');
        if ($giusta === null) {
            $giusta = $doppioni->shift();
            DB::table('categorie_evento')->where('id', $giusta)->update(['name' => 'Scadenze amministrative']);
        }

        DB::table('eventi')->whereIn('category_id', $doppioni)->update(['category_id' => $giusta]);
        DB::table('categorie_evento')->whereIn('id', $doppioni)->delete();
    }

    /** La chiave e il colore sono le uniche cose scritte qui che si tolgono: i nomi e gli eventi restano. */
    public function down(): void
    {
        foreach (['slug', 'colore'] as $colonna) {
            if (Schema::hasColumn('categorie_evento', $colonna)) {
                Schema::table('categorie_evento', fn (Blueprint $tabella) => $tabella->dropColumn($colonna));
            }
        }
    }
};
