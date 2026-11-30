<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * L'eccedenza del già versato che un piano ha dato da restituire, per voce, unità e persona: una riga per eccedenza, scritta dalla generazione del piano
 * con le righe del riparto (e cancellata con loro a ogni generazione).
 *
 * Il già versato si toglie una volta sola fra i piani della voce: il piano che si genera dopo legge quello che gli altri hanno già tolto (le righe
 * `netting` del riparto) e quello che hanno già dato da restituire (queste righe), e del già versato toglie o restituisce solo quello che resta. Un'eccedenza
 * non ha righe del riparto, perché non riduce nessuna quota: senza questa tabella il secondo piano la contava di nuovo per intero.
 * `anagrafica_id` nullo: la parte dell'unità (il già versato registrato senza persona).
 *
 * I piani generati prima di questa versione hanno dato la loro eccedenza senza scriverla: la migrazione la riprende dai compiti dell'Inbox
 * (`riempiDaiCompiti()`) e, se il compito non c'è più (il piano tornato in bozza lo cancella), rifà il conto dalle righe del piano
 * (`riempiDalleRighe()`).
 *
 * Rieseguibile: su MySQL la tabella, le colonne, l'indice e le chiavi esterne sono statement distinti e il DDL non è transazionale, quindi una guardia
 * per ognuno. Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    private const TABELLA = 'eccedenze_gia_versato';

    private const INDICE = 'eccedenze_gia_versato_piano_conto_index';

    /** Colonna => tabella di arrivo: la riga se ne va con il piano, la voce, l'unità o la persona. */
    private const CHIAVI = [
        'piano_rate_id' => 'piani_rate',
        'conto_id'      => 'conti',
        'immobile_id'   => 'immobili',
        'anagrafica_id' => 'anagrafiche',
    ];

    public function up(): void
    {
        $colonne = [
            'piano_rate_id' => fn (Blueprint $t) => $t->unsignedBigInteger('piano_rate_id'),
            'conto_id'      => fn (Blueprint $t) => $t->unsignedBigInteger('conto_id'),
            'immobile_id'   => fn (Blueprint $t) => $t->unsignedBigInteger('immobile_id'),
            'anagrafica_id' => fn (Blueprint $t) => $t->unsignedBigInteger('anagrafica_id')->nullable()->comment('Nullo: la parte dell\'unità.'),
            'importo'       => fn (Blueprint $t) => $t->bigInteger('importo')->comment('In centesimi: quanto il piano ha dato da restituire.'),
        ];

        if (! Schema::hasTable(self::TABELLA)) {
            Schema::create(self::TABELLA, function (Blueprint $table) use ($colonne) {
                $table->id();
                foreach ($colonne as $aggiungi) {
                    $aggiungi($table);
                }
                $table->timestamps();
            });
        }

        foreach ($colonne as $colonna => $aggiungi) {
            if (! Schema::hasColumn(self::TABELLA, $colonna)) {
                Schema::table(self::TABELLA, $aggiungi);
            }
        }

        if (! Schema::hasIndex(self::TABELLA, self::INDICE)) {
            Schema::table(self::TABELLA, fn (Blueprint $table) => $table->index(['piano_rate_id', 'conto_id'], self::INDICE));
        }

        foreach (self::CHIAVI as $colonna => $arrivo) {
            if (Schema::hasTable($arrivo) && ! $this->foreignKeyEsiste(self::TABELLA, $colonna)) {
                Schema::table(self::TABELLA, function (Blueprint $table) use ($colonna, $arrivo) {
                    $table->foreign($colonna, self::TABELLA . "_{$colonna}_foreign")->references('id')->on($arrivo)->cascadeOnDelete();
                });
            }
        }

        $this->riempiDalleRighe($this->riempiDaiCompiti());
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABELLA);
    }

    /**
     * Le eccedenze dei piani generati prima di questa versione: senza le loro righe un piano nuovo sulla stessa voce le conterebbe di nuovo. La cifra sta
     * nel compito dell'Inbox che la generazione ha aperto (`meta.context`: il piano, e per ogni eccedenza voce, unità, persona e centesimi); di ogni
     * piano vale l'ultimo compito, anche chiuso. Si salta, senza fermare l'aggiornamento:
     * - il piano che non c'è più, o che ha già le sue righe (così la migrazione rieseguita non le raddoppia);
     * - l'eccedenza incompleta o di un'altra forma, e quella di una voce, di un'unità o di una persona che non ci sono più;
     * - la voce di cui il piano non ha righe del riparto (generato prima che il programma le scrivesse): il piano nuovo non conta quello che chiede e
     *   misura la sua quota su tutta la voce, e togliere anche l'eccedenza la toglierebbe due volte.
     */
    private function riempiDaiCompiti(): array
    {
        if (! Schema::hasTable('eventi') || ! Schema::hasColumn('eventi', 'meta') || ! Schema::hasTable('piani_rate') || ! Schema::hasTable('righe_riparto')) {
            return [];
        }

        $perPiano = [];
        foreach (DB::table('eventi')->where('meta->type', 'eccedenza_gia_versato_rilevata')->orderByDesc('id')->pluck('meta') as $meta) {
            $contesto = json_decode((string) $meta, true)['context'] ?? null;
            $pianoId = is_array($contesto) ? $this->intero($contesto['piano_rate_id'] ?? null) : null;
            if ($pianoId !== null) {
                $perPiano[$pianoId] ??= (array) ($contesto['eccedenze'] ?? []);
            }
        }

        foreach ($perPiano as $pianoId => $eccedenze) {
            if (! $this->esiste('piani_rate', $pianoId) || DB::table(self::TABELLA)->where('piano_rate_id', $pianoId)->exists()) {
                continue;
            }
            $righe = [];
            foreach ($eccedenze as $e) {
                if (! is_array($e)) {
                    continue;
                }
                $conto = $this->intero($e['conto_id'] ?? null);
                $immobile = $this->intero($e['immobile_id'] ?? null);
                $importo = $this->intero($e['eccedenza'] ?? null);
                // Senza persona è la parte dell'unità.
                $persona = empty($e['anagrafica_id']) ? null : $this->intero($e['anagrafica_id']);
                if ($conto === null || $immobile === null || $importo === null
                    || ! $this->esiste('conti', $conto) || ! $this->esiste('immobili', $immobile)
                    || (! empty($e['anagrafica_id']) && ($persona === null || ! $this->esiste('anagrafiche', $persona)))
                    || ! DB::table('righe_riparto')->where('piano_rate_id', $pianoId)->where('conto_id', $conto)->where('tipo', 'riparto')->exists()) {
                    continue;
                }
                $righe[] = ['piano_rate_id' => $pianoId, 'conto_id' => $conto, 'immobile_id' => $immobile, 'anagrafica_id' => $persona, 'importo' => $importo,
                    'created_at' => now(), 'updated_at' => now()];
            }
            // Tutte le righe del piano con un solo inserimento: o ci sono tutte o nessuna.
            if ($righe !== []) {
                DB::table(self::TABELLA)->insert($righe);
            }
        }

        return array_keys($perPiano);
    }

    /**
     * I piani di prima senza compito. La versione di prima divideva il già versato di una voce in proporzione a quanto il piano ne chiedeva, lo toglieva
     * fino al dovuto e dava indietro il resto: con le righe del riparto (il lordo e il tolto) si rifà quel conto. Solo quando i dati sono ancora quelli:
     * la voce e il già versato non toccati dopo il piano, e il tolto scritto uguale al centesimo a quello rifatto. Altrimenti non si scrive niente:
     * una cifra inventata farebbe pagare di più chi ha già versato.
     *
     * @param  list<int>  $conCompito  i piani con un compito: per loro vale il compito
     */
    private function riempiDalleRighe(array $conCompito): void
    {
        foreach (['piani_rate', 'righe_riparto', 'contributi_versati', 'conti'] as $tabella) {
            if (! Schema::hasTable($tabella)) {
                return;
            }
        }
        $vociColGiaVersato = DB::table('contributi_versati')->where('target_type', \App\Models\Gestionale\Conto::class)->distinct()->pluck('target_id')->all();
        if ($vociColGiaVersato === []) {
            return;
        }
        $coppie = DB::table('righe_riparto')->join('piani_rate', 'piani_rate.id', '=', 'righe_riparto.piano_rate_id')
            ->whereIn('righe_riparto.conto_id', $vociColGiaVersato)->where('righe_riparto.tipo', 'riparto')->where('piani_rate.tipo', '!=', 'straordinario')
            ->whereNotIn('piani_rate.id', $conCompito ?: [0])
            ->select('righe_riparto.piano_rate_id', 'righe_riparto.conto_id', 'piani_rate.esercizio_id')->distinct()->get();

        foreach ($coppie->groupBy('piano_rate_id') as $pianoId => $voci) {
            if (DB::table(self::TABELLA)->where('piano_rate_id', $pianoId)->exists()) {
                continue;
            }
            $righe = [];
            foreach ($voci as $v) {
                array_push($righe, ...$this->eccedenzeDellaVoce((int) $pianoId, (int) $v->conto_id, $v->esercizio_id === null ? null : (int) $v->esercizio_id));
            }
            if ($righe !== []) {
                DB::table(self::TABELLA)->insert($righe);
            }
        }
    }

    /** Le eccedenze che la versione di prima ha dato per una voce di un piano, o nessuna se il conto non torna. */
    private function eccedenzeDellaVoce(int $pianoId, int $conto, ?int $esercizio): array
    {
        $delPiano = DB::table('righe_riparto')->where('piano_rate_id', $pianoId)->where('conto_id', $conto)->whereIn('tipo', ['riparto', 'netting'])
            ->get(['tipo', 'anagrafica_id', 'immobile_id', 'riga_descrizione', 'importo', 'created_at']);
        $natoIl = $delPiano->min('created_at');
        $voce = DB::table('conti')->where('id', $conto)->first(['importo', 'updated_at']);
        $versati = DB::table('contributi_versati')->where('target_type', \App\Models\Gestionale\Conto::class)->where('target_id', $conto)
            ->where(fn ($q) => $q->whereNull('esercizio_id')->when($esercizio !== null, fn ($w) => $w->orWhere('esercizio_id', $esercizio)))
            ->get(['immobile_id', 'anagrafica_id', 'importo_cents', 'updated_at']);
        $lordo = (int) $delPiano->where('tipo', 'riparto')->sum('importo');
        $nominale = abs((int) ($voce->importo ?? 0));
        if ($natoIl === null || $voce === null || $nominale === 0 || $lordo <= 0 || $versati->isEmpty()
            || (string) $voce->updated_at > (string) $natoIl || (string) $versati->max('updated_at') > (string) $natoIl) {
            return [];
        }
        $quota = $lordo < $nominale ? $lordo / $nominale : 1.0;
        $parte = fn (int $versato): int => $quota >= 1.0 ? $versato : (int) floor($versato * $quota);
        // Le descrizioni delle righe del tolto, come le scrive il motore.
        $dellUnita = 'già versato dell\'unità';
        $dellaPersona = 'già versato della persona';

        $esito = [];
        foreach ($versati->groupBy('immobile_id') as $unita => $sue) {
            $righe = $delPiano->where('immobile_id', $unita);
            $dovuto = (int) $righe->where('tipo', 'riparto')->sum('importo');
            if ($dovuto <= 0) {
                continue;
            }
            $tolto = fn (string $descrizione, ?int $persona = null): int => (int) abs($righe->where('tipo', 'netting')->where('riga_descrizione', $descrizione)
                ->when($persona !== null, fn ($c) => $c->where('anagrafica_id', $persona))->sum('importo'));
            foreach ($sue->groupBy(fn ($r) => (int) $r->anagrafica_id) as $persona => $suoi) {
                $versato = $parte((int) $suoi->sum('importo_cents'));
                if ($versato <= 0) {
                    continue;
                }
                $suoDovuto = $persona === 0 ? $dovuto
                    : (int) $righe->where('tipo', 'riparto')->where('anagrafica_id', $persona)->sum('importo') - $tolto($dellUnita, $persona);
                $attesoTolto = min($versato, max(0, $suoDovuto));
                if ($tolto($persona === 0 ? $dellUnita : $dellaPersona, $persona === 0 ? null : $persona) !== $attesoTolto) {
                    return [];
                }
                if ($versato > $attesoTolto) {
                    $esito[] = ['piano_rate_id' => $pianoId, 'conto_id' => $conto, 'immobile_id' => (int) $unita, 'anagrafica_id' => $persona === 0 ? null : $persona,
                        'importo' => $versato - $attesoTolto, 'created_at' => now(), 'updated_at' => now()];
                }
            }
        }

        return $esito;
    }

    /** Un intero maggiore di zero (un identificativo, o dei centesimi), o null. */
    private function intero(mixed $valore): ?int
    {
        $intero = filter_var($valore, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $intero === false ? null : $intero;
    }

    private function esiste(string $tabella, int $id): bool
    {
        return DB::table($tabella)->where('id', $id)->exists();
    }

    /** Esiste una chiave esterna su questa colonna? Su SQLite si legge `PRAGMA foreign_key_list`. */
    private function foreignKeyEsiste(string $tabella, string $colonna): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            foreach (DB::select("PRAGMA foreign_key_list({$tabella})") as $fk) {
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
