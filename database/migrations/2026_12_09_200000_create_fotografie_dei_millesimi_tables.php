<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La fotografia dei millesimi (1.13.0-beta.3, Coda 956, progetto della tappa 3, sezioni 0.2 e 2): ogni esercizio che non è in corso tiene i suoi
 * millesimi, le tabelle delle voci e le percentuali fra proprietario, inquilino e usufruttuario, e il consuntivo di quell'anno legge quelli, non le
 * tabelle di oggi. Tre tabelle e una colonna:
 *
 *  - `fotografie_dei_millesimi`, la testata: una riga per esercizio, tipo (`tabella` o `voce`), oggetto e gestione (0 = tutte, mai nullo: sta nella
 *    chiave unica, e in MySQL e SQLite due NULL non si scontrano). La riga dice «fotografato», anche se è vuota (una voce senza tabelle);
 *  - `fotografie_dei_valori`: il millesimo di ogni unità di una tabella fotografata, con la colonna «escluso» di `quote_tabella`;
 *  - `fotografie_delle_divisioni`: le tabelle di una voce fotografata, con l'id del legame di allora (senza chiave esterna: il registro dei passaggi
 *    salva quegli id), il coefficiente e le percentuali per ruolo (JSON);
 *  - `gestioni.stagione_per_anno`, falso di serie: una stagione a cavallo che aveva già conguagliato il primo anno con la regola vecchia resta annuale.
 *
 * **Riempimento** (scettico del progetto, A3): per ogni esercizio non in corso, le tabelle e le voci del condominio con i valori di oggi, origine
 * «aggiornamento». Non cambia nessuna cifra: sono i valori che il consuntivo di quell'anno legge già; ferma quelli di dopo. Condominio per condominio,
 * ognuno nella sua transazione, saltando le testate che ci sono: si può rilanciare. I valori si copiano con un `INSERT … SELECT`, senza caricare le
 * righe in PHP.
 *
 * **`stagione_per_anno`** (B4): vero per le gestioni che sono una stagione a cavallo il cui esercizio d'inizio, il giorno dell'aggiornamento, è
 * approvato, bloccato o ha una versione del rendiconto approvata. La regola «è una stagione a cavallo» è **copiata** da
 * `App\Services\Riparto\StagioneDelPiano::dellaGestione` com'è il 09/12/2026 (un'ordinaria diversa dalla prima dell'esercizio, con le due date, che
 * esce dall'esercizio, non più lunga di un anno) e non chiama nessuna classe dell'applicazione: una migrazione non deve cambiare quando cambia il
 * codice. Si scrive solo per i condomini che in questa corsa hanno ricevuto delle testate nuove: rilanciata, non cambia niente.
 *
 * Rieseguibile: una guardia per ogni tabella, indice, chiave esterna e colonna. Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    private const TESTATE = 'fotografie_dei_millesimi';

    private const VALORI = 'fotografie_dei_valori';

    private const DIVISIONI = 'fotografie_delle_divisioni';

    private const UNICO_TESTATE = 'fotografie_dei_millesimi_oggetto_unique';

    private const UNICO_VALORI = 'fotografie_dei_valori_unique';

    private const UNICO_DIVISIONI = 'fotografie_delle_divisioni_unique';

    /** Tabella => colonna => [tabella di arrivo, regola alla cancellazione]. */
    private const CHIAVI = [
        self::TESTATE => ['esercizio_id' => ['esercizi', 'cascade']],
        self::VALORI => ['fotografia_id' => [self::TESTATE, 'cascade'], 'immobile_id' => ['immobili', 'cascade']],
        self::DIVISIONI => ['fotografia_id' => [self::TESTATE, 'cascade'], 'tabella_id' => ['tabelle', 'cascade']],
    ];

    public function up(): void
    {
        if (! Schema::hasTable(self::TESTATE)) {
            Schema::create(self::TESTATE, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('esercizio_id');
                $table->string('tipo', 10)->comment('«tabella» o «voce».');
                $table->unsignedBigInteger('oggetto_id')->comment('La tabella o la voce (`conti`); senza chiave esterna, si toglie nel codice con l\'oggetto.');
                $table->unsignedBigInteger('gestione_id')->default(0)->comment('0 = tutte le gestioni; una gestione = la fotografia di quella stagione, che vince.');
                $table->string('origine', 20)->comment('apertura, aggiornamento, importazione, cambio, anche_per.');
                $table->timestamps();
            });
        }
        if (! Schema::hasTable(self::VALORI)) {
            Schema::create(self::VALORI, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('fotografia_id');
                $table->unsignedBigInteger('immobile_id');
                $table->decimal('valore', 12, 5)->nullable()->comment('Come `quote_tabella.valore`, nullo compreso.');
                $table->boolean('escluso')->default(false);
            });
        }
        if (! Schema::hasTable(self::DIVISIONI)) {
            Schema::create(self::DIVISIONI, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('fotografia_id');
                $table->unsignedBigInteger('tabella_id');
                $table->unsignedBigInteger('legame_id')->comment('L\'id di `conto_tabella_millesimale` di allora; senza chiave esterna.');
                $table->decimal('coefficiente', 5, 2)->default(100.00);
                $table->json('ripartizioni')->nullable()->comment('[{soggetto, percentuale}] di `conto_tabella_ripartizioni`.');
            });
        }

        if (! Schema::hasIndex(self::TESTATE, self::UNICO_TESTATE)) {
            Schema::table(self::TESTATE, fn (Blueprint $t) => $t->unique(['esercizio_id', 'tipo', 'oggetto_id', 'gestione_id'], self::UNICO_TESTATE));
        }
        if (! Schema::hasIndex(self::VALORI, self::UNICO_VALORI)) {
            Schema::table(self::VALORI, fn (Blueprint $t) => $t->unique(['fotografia_id', 'immobile_id'], self::UNICO_VALORI));
        }
        if (! Schema::hasIndex(self::DIVISIONI, self::UNICO_DIVISIONI)) {
            Schema::table(self::DIVISIONI, fn (Blueprint $t) => $t->unique(['fotografia_id', 'tabella_id'], self::UNICO_DIVISIONI));
        }

        foreach (self::CHIAVI as $tabella => $colonne) {
            foreach ($colonne as $colonna => [$arrivo, $regola]) {
                if (Schema::hasTable($arrivo) && ! $this->chiaveEsiste($tabella, $colonna)) {
                    Schema::table($tabella, function (Blueprint $t) use ($tabella, $colonna, $arrivo, $regola) {
                        $chiave = $t->foreign($colonna, "{$tabella}_{$colonna}_foreign")->references('id')->on($arrivo);
                        $regola === 'cascade' ? $chiave->cascadeOnDelete() : $chiave->restrictOnDelete();
                    });
                }
            }
        }

        if (! Schema::hasColumn('gestioni', 'stagione_per_anno')) {
            Schema::table('gestioni', fn (Blueprint $t) => $t->boolean('stagione_per_anno')->default(false)
                ->comment('Una stagione a cavallo già conguagliata per anno con la regola di prima: resta annuale (1.13.0-beta.3, Coda 984).'));
        }

        $this->riempi();
    }

    public function down(): void
    {
        Schema::dropIfExists(self::DIVISIONI);
        Schema::dropIfExists(self::VALORI);
        Schema::dropIfExists(self::TESTATE);
        if (Schema::hasColumn('gestioni', 'stagione_per_anno')) {
            Schema::table('gestioni', fn (Blueprint $t) => $t->dropColumn('stagione_per_anno'));
        }
    }

    /** Condominio per condominio, ognuno nella sua transazione: le testate che mancano e, per chi ne ha ricevute, `stagione_per_anno`. */
    private function riempi(): void
    {
        foreach (DB::table('condomini')->orderBy('id')->pluck('id') as $condominioId) {
            DB::transaction(function () use ($condominioId) {
                $nuove = $this->fotografaIlCondominio((int) $condominioId);
                if ($nuove > 0) {
                    $this->segnaLeStagioniGiaConguagliate((int) $condominioId);
                }
            });
        }
    }

    /** Quante testate ha scritto: le tabelle e le voci del condominio, con i valori di oggi, per ogni esercizio non in corso che non le ha. */
    private function fotografaIlCondominio(int $condominioId): int
    {
        $esercizi = DB::table('esercizi')->where('condominio_id', $condominioId)->where('stato', '!=', 'aperto')->orderBy('id')->pluck('id')->all();
        if ($esercizi === []) {
            return 0;
        }
        $tabelle = DB::table('tabelle')->where('condominio_id', $condominioId)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $voci = DB::table('conti')->join('piani_conti', 'piani_conti.id', '=', 'conti.piano_conto_id')->join('gestioni', 'gestioni.id', '=', 'piani_conti.gestione_id')
            ->where('gestioni.condominio_id', $condominioId)->orderBy('conti.id')->pluck('conti.id')->map(fn ($id) => (int) $id)->all();
        if ($tabelle === [] && $voci === []) {
            return 0;
        }

        // Le divisioni di oggi di ogni voce, scritte una volta per il condominio: le tabelle con il coefficiente e le percentuali per ruolo.
        $divisioni = [];
        foreach (array_chunk($voci, 500) as $parte) {
            $legami = DB::table('conto_tabella_millesimale')->whereIn('conto_id', $parte)->orderBy('id')->get(['id', 'conto_id', 'tabella_id', 'coefficiente']);
            $ripartizioni = DB::table('conto_tabella_ripartizioni')->whereIn('conto_tabella_millesimale_id', $legami->pluck('id')->all() ?: [0])
                ->orderBy('id')->get(['conto_tabella_millesimale_id', 'soggetto', 'percentuale'])->groupBy('conto_tabella_millesimale_id');
            foreach ($legami as $l) {
                $divisioni[(int) $l->conto_id][] = ['legame_id' => (int) $l->id, 'tabella_id' => (int) $l->tabella_id, 'coefficiente' => $l->coefficiente,
                    'ripartizioni' => json_encode(($ripartizioni[$l->id] ?? collect())->map(fn ($r) => ['soggetto' => (string) $r->soggetto, 'percentuale' => (string) $r->percentuale])->values()->all())];
            }
        }

        $adesso = now();
        $scritte = 0;
        foreach ($esercizi as $esercizioId) {
            foreach (['tabella' => $tabelle, 'voce' => $voci] as $tipo => $oggetti) {
                $hanno = DB::table(self::TESTATE)->where('esercizio_id', $esercizioId)->where('tipo', $tipo)->where('gestione_id', 0)->pluck('oggetto_id')
                    ->map(fn ($id) => (int) $id)->flip()->all();
                $mancano = array_values(array_filter($oggetti, fn (int $id) => ! isset($hanno[$id])));
                foreach (array_chunk($mancano, 500) as $parte) {
                    DB::table(self::TESTATE)->insert(array_map(fn (int $id) => ['esercizio_id' => $esercizioId, 'tipo' => $tipo, 'oggetto_id' => $id, 'gestione_id' => 0,
                        'origine' => 'aggiornamento', 'created_at' => $adesso, 'updated_at' => $adesso], $parte));
                    $scritte += count($parte);
                    $ids = DB::table(self::TESTATE)->where('esercizio_id', $esercizioId)->where('tipo', $tipo)->where('gestione_id', 0)->whereIn('oggetto_id', $parte)
                        ->pluck('id', 'oggetto_id')->all();
                    if ($tipo === 'tabella') {
                        // Con un INSERT … SELECT: 3.000 unità per dieci tabelle per tre anni sono 90.000 righe, e non passano da PHP.
                        $sorgente = DB::table('quote_tabella as q')->join(self::TESTATE . ' as f', 'f.oggetto_id', '=', 'q.tabella_id')
                            ->where('f.esercizio_id', $esercizioId)->where('f.tipo', 'tabella')->where('f.gestione_id', 0)->whereIn('f.id', array_values($ids))
                            ->select('f.id', 'q.immobile_id', 'q.valore', 'q.escluso');
                        DB::table(self::VALORI)->insertUsing(['fotografia_id', 'immobile_id', 'valore', 'escluso'], $sorgente);

                        continue;
                    }
                    $righe = [];
                    foreach ($parte as $voceId) {
                        foreach ($divisioni[$voceId] ?? [] as $d) {
                            $righe[] = ['fotografia_id' => (int) $ids[$voceId]] + $d;
                        }
                    }
                    foreach (array_chunk($righe, 500) as $righeDelPezzo) {
                        DB::table(self::DIVISIONI)->insert($righeDelPezzo);
                    }
                }
            }
        }

        return $scritte;
    }

    /**
     * `gestioni.stagione_per_anno` vero per le stagioni a cavallo il cui esercizio d'inizio è approvato, bloccato (o un altro stato che non riceve più
     * registrazioni), o ha una versione approvata del rendiconto, o il cui conguaglio è già riportato a mano in un altro anno (un saldo con quell'origine). La regola è la copia di `StagioneDelPiano::dellaGestione` (vedi il blocco in testa).
     */
    private function segnaLeStagioniGiaConguagliate(int $condominioId): void
    {
        $giorno = fn ($d) => $d === null ? null : substr((string) $d, 0, 10);
        $gestioni = DB::table('gestioni')->where('condominio_id', $condominioId)->where('tipo', 'ordinaria')->whereNotNull('data_inizio')->whereNotNull('data_fine')->get();
        foreach ($gestioni as $g) {
            $dal = $giorno($g->data_inizio);
            $al = $giorno($g->data_fine);
            if ($al < $dal || CarbonImmutable::parse($dal)->diffInDays(CarbonImmutable::parse($al)) + 1 > 366) {
                continue;
            }
            // Gli esercizi legati che hanno un giorno in comune con la stagione; quello d'inizio è il primo che contiene il suo primo giorno, altrimenti il primo.
            $legati = DB::table('esercizi')->join('esercizio_gestione as eg', 'eg.esercizio_id', '=', 'esercizi.id')->where('eg.gestione_id', $g->id)
                ->orderBy('esercizi.data_inizio')->get(['esercizi.id', 'esercizi.data_inizio', 'esercizi.data_fine', 'esercizi.stato'])
                ->filter(fn ($e) => $giorno($e->data_inizio) <= $al && $giorno($e->data_fine) >= $dal)->values();
            $inizio = $legati->first(fn ($e) => $giorno($e->data_inizio) <= $dal && $giorno($e->data_fine) >= $dal) ?? $legati->first();
            if ($inizio === null) {
                continue;
            }
            // Una stagione a cavallo: esce dall'esercizio (non ci sta tutta dentro) e non è la prima ordinaria dell'esercizio.
            $staDentro = $dal >= $giorno($inizio->data_inizio) && $al <= $giorno($inizio->data_fine);
            // Né è una stagione l'annuale che esce di qualche giorno: copre tutto l'esercizio, e fuori ha meno giorni che dentro.
            $giorni = fn (string $da, string $a) => (int) CarbonImmutable::parse($da)->diffInDays(CarbonImmutable::parse($a)) + 1;
            $dellEsercizio = $giorni($giorno($inizio->data_inizio), $giorno($inizio->data_fine));
            $sborda = $dal <= $giorno($inizio->data_inizio) && $al >= $giorno($inizio->data_fine) && $giorni($dal, $al) - $dellEsercizio < $dellEsercizio;
            if ($staDentro || $sborda || $this->eLaPrimaOrdinaria((int) $g->id, (int) $inizio->id)) {
                continue;
            }
            $conguagliato = ! in_array((string) $inizio->stato, ['aperto', 'terminato'], true)
                || (Schema::hasTable('rendiconto_versioni') && DB::table('rendiconto_versioni')->where('esercizio_id', $inizio->id)->where('stato', 'approvata')->exists())
                // Il conguaglio del primo anno riportato a mano nell'anno dopo, con l'origine scritta sul saldo: letto come stagione intera, quel saldo resterebbe e il
                // conguaglio dell'anno dopo non lo richiederebbe più. La coppia di un passaggio (`subentro_id`) ha la stessa forma, ma non è un conguaglio: una
                // vendita dal 01/01 dentro la stagione segnava la gestione, e tutto il condominio tornava alle cifre di prima (prova in una copia, 12/12/2026).
                || (Schema::hasColumn('saldi', 'esercizio_origine_id') && DB::table('saldi')->where('gestione_id', $g->id)->where('esercizio_origine_id', $inizio->id)
                    ->where('esercizio_id', '!=', $inizio->id)->when(Schema::hasColumn('saldi', 'subentro_id'), fn ($q) => $q->whereNull('subentro_id'))->exists());
            if ($conguagliato) {
                DB::table('gestioni')->where('id', $g->id)->update(['stagione_per_anno' => true]);
            }
        }
    }

    /** La prima ordinaria dell'esercizio, nell'ordine del wizard: agganciata attiva, poi attiva, poi la più vecchia. */
    private function eLaPrimaOrdinaria(int $gestioneId, int $esercizioId): bool
    {
        $prima = DB::table('gestioni')->join('esercizio_gestione as eg', 'eg.gestione_id', '=', 'gestioni.id')->where('eg.esercizio_id', $esercizioId)->where('gestioni.tipo', 'ordinaria')
            ->get(['gestioni.id', 'gestioni.attiva as g_attiva', 'eg.attiva as eg_attiva'])
            ->sortBy(fn ($r) => [$r->eg_attiva ? 0 : 1, $r->g_attiva ? 0 : 1, (int) $r->id])->first();

        return $prima !== null && (int) $prima->id === $gestioneId;
    }

    /** Esiste una chiave esterna su questa colonna? Su SQLite si legge `PRAGMA foreign_key_list`. */
    private function chiaveEsiste(string $tabella, string $colonna): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            foreach (DB::select('PRAGMA foreign_key_list(' . $tabella . ')') as $fk) {
                if (($fk->from ?? null) === $colonna) {
                    return true;
                }
            }

            return false;
        }

        return DB::selectOne('
            SELECT COUNT(*) AS n
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE table_schema = DATABASE()
              AND table_name = ?
              AND column_name = ?
              AND referenced_table_name IS NOT NULL
        ', [$tabella, $colonna])->n > 0;
    }
};
