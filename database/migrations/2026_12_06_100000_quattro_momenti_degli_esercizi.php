<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Helpers\DateHelper;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * I quattro momenti dell'esercizio (1.13.0-beta.2, progetto dell'apertura, sezione 1): `esercizi.stato` passa da `aperto`/`chiuso` a `aperto` (in corso:
 * il nome nel database resta), `terminato`, `approvato`, `bloccato`.
 *
 * ## In tre tempi su MySQL (scettico del progetto, A3)
 *
 * 1. la colonna si allarga a cinque valori, i vecchi e i nuovi, così le righe si possono portare;
 * 2. le righe si portano (qui sotto);
 * 3. la colonna si stringe ai quattro.
 *
 * Interrotta a metà, si riprende: la guardia legge il tipo della colonna con `SHOW COLUMNS` (non basta sapere che la colonna c'è) e allarga solo se non è
 * già quella finale; i passi sulle righe trovano solo ciò che resta da fare. Su SQLite (le prove) la colonna diventa una stringa, come in
 * `2026_03_27_065941_alter_tipo_categoria_enum_on_conti_contabili_table.php`, e solo se ha ancora il vincolo CHECK dei due valori: rifare la tabella una
 * seconda volta cancellerebbe a cascata le sue righe figlie, perché dentro una transazione SQLite non spegne le chiavi esterne.
 *
 * ## Le righe
 *
 * Le regole, in quest'ordine:
 *
 * - **Un chiuso dopo l'aperto** (decisione 1127, R1): un `chiuso` che comincia dopo la fine dell'aperto del condominio (il più recente, se sono più d'uno)
 *   diventa `bloccato`; senza aperti, un `chiuso` che comincia dopo oggi. È il primo passo del giro a tre passi di oggi (creare il 2027 «chiuso», chiudere
 *   il 2026, aprire il 2027): il wizard aprirà quell'esercizio con le sue date (1121, punto 3).
 * - **I chiusi che restano** (decisione 1118, che cambia la 1092): un `chiuso` il cui periodo, alla data della migrazione, non è finito o è finito da meno
 *   di 180 giorni diventa `terminato`; gli altri `bloccato`. L'anno appena chiuso a mano ha ancora fatture e bonifici da ricevere e il rendiconto da
 *   approvare. La regola sta tutta in `chiusi()`, e i giorni in una costante.
 * - **Più `aperto` nello stesso condominio** (decisione 1093): il più recente (la data di inizio più tarda; a pari data l'ultimo scritto, come
 *   `Esercizio::apertoPiuRecente`) resta in corso, gli altri `terminato`.
 * - **Un condominio senza aperto** (decisione 1127, R2): se ha un terminato, il più recente torna in corso. È il secondo passo del giro. Con soli bloccati
 *   resta senza in corso, come prima.
 * - **Un terminato non sta mai prima di un approvato o di un bloccato** (decisione 1120, con la 1127 R3): se ne ha uno dopo di sé, per data di inizio,
 *   diventa `bloccato`; contano solo gli approvati e i bloccati che cominciano prima dell'in corso (quello di R1, dopo l'in corso, no). Caso: 2024 aperto
 *   da un'importazione, 2025 chiuso da più di 180 giorni, 2026 aperto → 2024 e 2025 bloccati, 2026 in corso.
 *
 * Il registro delle modifiche non ha righe di questa migrazione: è il programma che aggiorna i dati, non un gesto dell'amministratore.
 *
 * Che cosa non fa: `down()` riporta i tre momenti nuovi a `chiuso`, ma non può rifare i doppi `aperto` che la migrazione ha terminato, e il
 * terminato che la R2 della 1127 ha riportato in corso resta `aperto`: tornando indietro, quel condominio ha l'aperto che prima non aveva.
 */
return new class extends Migration
{
    /** Decisione 1118: un esercizio chiuso a mano finito da meno di questi giorni diventa terminato. Sono i 180 giorni dell'art. 1130 n. 10 c.c. */
    private const GIORNI_PER_RESTARE_TERMINATO = 180;

    private const TIPO_LARGO = "enum('aperto','chiuso','terminato','approvato','bloccato')";

    private const TIPO_FINALE = "enum('aperto','terminato','approvato','bloccato')";

    public function up(): void
    {
        $mysql = $this->suMysql();

        // 1. La colonna accetta i valori nuovi.
        if ($mysql) {
            if ($this->tipoSuMysql() !== self::TIPO_FINALE) {
                DB::statement("ALTER TABLE esercizi MODIFY COLUMN stato ENUM('aperto','chiuso','terminato','approvato','bloccato') NOT NULL DEFAULT 'aperto'");
            }
        } elseif (DB::getDriverName() !== 'sqlite' || $this->haIlVincoloSuSqlite()) {
            Schema::table('esercizi', function (Blueprint $table) {
                $table->string('stato', 20)->default('aperto')->change();
            });
        }

        // 2. Le righe.
        $this->chiusiDopoLAperto();
        $this->chiusi();
        $this->doppiAperti();
        $this->terminatoInCorsoSenzaAperto();
        $this->terminatiPrimaDiUnChiuso();

        // 3. La colonna si stringe ai quattro valori.
        if ($mysql && $this->tipoSuMysql() !== self::TIPO_FINALE) {
            DB::statement("ALTER TABLE esercizi MODIFY COLUMN stato ENUM('aperto','terminato','approvato','bloccato') NOT NULL DEFAULT 'aperto'");
        }
    }

    public function down(): void
    {
        $mysql = $this->suMysql();
        if ($mysql && $this->tipoSuMysql() !== self::TIPO_LARGO) {
            DB::statement("ALTER TABLE esercizi MODIFY COLUMN stato ENUM('aperto','chiuso','terminato','approvato','bloccato') NOT NULL DEFAULT 'aperto'");
        }
        DB::table('esercizi')->whereIn('stato', ['terminato', 'approvato', 'bloccato'])->update(['stato' => 'chiuso']);
        if ($mysql) {
            DB::statement("ALTER TABLE esercizi MODIFY COLUMN stato ENUM('aperto','chiuso') NOT NULL DEFAULT 'aperto'");
        }
    }

    /**
     * Decisione 1127, R1: un `chiuso` che comincia dopo la fine dell'aperto più recente del condominio è `bloccato`; senza aperti, un `chiuso` che comincia
     * dopo oggi (il giorno dell'amministratore, a Roma). Le date si confrontano come giorni, come in `doppiAperti()`.
     */
    private function chiusiDopoLAperto(): void
    {
        $oggi = DateHelper::oggiUtente();
        $perCondominio = DB::table('esercizi')->whereIn('stato', ['aperto', 'chiuso'])->get(['id', 'condominio_id', 'stato', 'data_inizio', 'data_fine'])
            ->groupBy('condominio_id');
        $daBloccare = [];
        foreach ($perCondominio as $esercizi) {
            $aperto = $esercizi->where('stato', 'aperto')->sortByDesc(fn ($e) => substr((string) $e->data_inizio, 0, 10) . sprintf('|%020d', $e->id))->first();
            $dopo = $aperto !== null ? substr((string) $aperto->data_fine, 0, 10) : $oggi;
            foreach ($esercizi->where('stato', 'chiuso') as $e) {
                if (substr((string) $e->data_inizio, 0, 10) > $dopo) {
                    $daBloccare[] = (int) $e->id;
                }
            }
        }
        foreach (array_chunk($daBloccare, 500) as $blocco) {
            DB::table('esercizi')->whereIn('id', $blocco)->update(['stato' => 'bloccato']);
        }
    }

    /**
     * Decisione 1118, la regola dei chiusi in un punto solo: terminato se il periodo non è finito o è finito da meno di
     * `GIORNI_PER_RESTARE_TERMINATO` giorni alla data della migrazione (il giorno dell'amministratore, a Roma); bloccato altrimenti.
     */
    private function chiusi(): void
    {
        $soglia = CarbonImmutable::parse(DateHelper::oggiUtente())->subDays(self::GIORNI_PER_RESTARE_TERMINATO)->toDateString();

        // `whereDate`: su SQLite una data scritta con l'ora («2026-06-09 00:00:00») confrontata come testo sarebbe dopo «2026-06-09».
        DB::table('esercizi')->where('stato', 'chiuso')->whereDate('data_fine', '>', $soglia)->update(['stato' => 'terminato']);
        DB::table('esercizi')->where('stato', 'chiuso')->update(['stato' => 'bloccato']);
    }

    /** Decisione 1093: con più `aperto` nello stesso condominio resta in corso il più recente; gli altri terminano. */
    private function doppiAperti(): void
    {
        $perCondominio = DB::table('esercizi')->where('stato', 'aperto')->get(['id', 'condominio_id', 'data_inizio'])->groupBy('condominio_id');
        $daTerminare = [];
        foreach ($perCondominio as $aperti) {
            if ($aperti->count() < 2) {
                continue;
            }
            // Il più recente: la data di inizio più tarda (letta come giorno), a pari data l'ultimo scritto.
            $piuRecente = $aperti->sortByDesc(fn ($e) => substr((string) $e->data_inizio, 0, 10) . sprintf('|%020d', $e->id))->first();
            foreach ($aperti as $e) {
                if ((int) $e->id !== (int) $piuRecente->id) {
                    $daTerminare[] = (int) $e->id;
                }
            }
        }
        foreach (array_chunk($daTerminare, 500) as $blocco) {
            DB::table('esercizi')->whereIn('id', $blocco)->update(['stato' => 'terminato']);
        }
    }

    /** Decisione 1127, R2: un condominio senza aperto, con almeno un terminato, riporta in corso il terminato più recente (data di inizio, poi id). */
    private function terminatoInCorsoSenzaAperto(): void
    {
        $conAperto = DB::table('esercizi')->where('stato', 'aperto')->distinct()->pluck('condominio_id')->map(fn ($id) => (int) $id)->all();
        $perCondominio = DB::table('esercizi')->where('stato', 'terminato')->whereNotIn('condominio_id', $conAperto)
            ->get(['id', 'condominio_id', 'data_inizio'])->groupBy('condominio_id');
        foreach ($perCondominio as $terminati) {
            $piuRecente = $terminati->sortByDesc(fn ($e) => substr((string) $e->data_inizio, 0, 10) . sprintf('|%020d', $e->id))->first();
            DB::table('esercizi')->where('id', $piuRecente->id)->update(['stato' => 'aperto']);
        }
    }

    /**
     * Decisione 1120: un terminato con dopo di sé, per data di inizio, un approvato o un bloccato dello stesso condominio diventa bloccato. Con la 1127
     * (R3) contano solo gli approvati e i bloccati che cominciano prima dell'in corso: uno dopo l'in corso (il passo 1 del giro) non tocca chi gli sta prima.
     */
    private function terminatiPrimaDiUnChiuso(): void
    {
        $condomini = DB::table('esercizi')->where('stato', 'terminato')->distinct()->pluck('condominio_id');
        $daBloccare = [];
        foreach ($condomini as $condominioId) {
            $esercizi = DB::table('esercizi')->where('condominio_id', $condominioId)->get(['id', 'stato', 'data_inizio'])
                ->sortByDesc(fn ($e) => substr((string) $e->data_inizio, 0, 10));
            $inCorso = $esercizi->firstWhere('stato', 'aperto');
            $inizioInCorso = $inCorso !== null ? substr((string) $inCorso->data_inizio, 0, 10) : null;
            // Dal più recente al più vecchio: la data di inizio più tarda fra gli approvati e i bloccati visti fin qui, prima dell'in corso.
            $chiusoPiuTardi = null;
            foreach ($esercizi as $e) {
                $inizio = substr((string) $e->data_inizio, 0, 10);
                if ($e->stato === 'terminato' && $chiusoPiuTardi !== null && $chiusoPiuTardi > $inizio) {
                    $daBloccare[] = (int) $e->id;
                }
                $primaDellInCorso = $inizioInCorso === null || $inizio < $inizioInCorso;
                if (in_array($e->stato, ['approvato', 'bloccato'], true) && $primaDellInCorso && ($chiusoPiuTardi === null || $inizio > $chiusoPiuTardi)) {
                    $chiusoPiuTardi = $inizio;
                }
            }
        }
        foreach (array_chunk($daBloccare, 500) as $blocco) {
            DB::table('esercizi')->whereIn('id', $blocco)->update(['stato' => 'bloccato']);
        }
    }

    private function suMysql(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    /** Il tipo della colonna su MySQL, scritto come lo dice `SHOW COLUMNS`, in minuscolo e senza spazi: «enum('aperto','chiuso')». */
    private function tipoSuMysql(): string
    {
        $colonna = DB::selectOne("SHOW COLUMNS FROM esercizi LIKE 'stato'");

        return strtolower(str_replace(' ', '', (string) ($colonna->Type ?? $colonna->type ?? '')));
    }

    /** Se su SQLite la colonna ha ancora il CHECK dei due valori di prima (la tabella non è ancora stata rifatta). */
    private function haIlVincoloSuSqlite(): bool
    {
        $sql = (string) DB::table('sqlite_master')->where('type', 'table')->where('name', 'esercizi')->value('sql');

        return (bool) preg_match('/check\s*\(\s*["`]?stato["`]?\s+in\s*\(/i', $sql);
    }
};
