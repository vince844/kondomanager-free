<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Riparto;

use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContributoVersato;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RigaRiparto;
use Illuminate\Support\Facades\DB;

/**
 * La quota di una chiamata del piano sul budget di una voce, e quanto del già versato il piano ne toglie.
 *
 * Un capitolo può essere finanziato da più chiamate indipendenti (un acconto e un saldo): la copertura storica del già versato è dell'intera voce, e
 * `CalcoloQuoteService::nettingGiaVersato` ne toglie a ogni chiamata solo la frazione che quella chiamata rappresenta. Questa classe rifà quel conto da fuori il
 * motore, sui dati che il piano ha già scritto, per chi deve dire che cosa il piano ha tolto senza ricalcolarlo: l'atteso del badge «Disallineato»
 * (`PianoRateQuoteService`). Il motore non cambia: è una seconda fonte dichiarata, e un test confronta le due.
 *
 * **Il già versato che resta, sulla parte della voce che resta da chiedere.** Il già versato si toglie una volta sola, e tutto, fra i piani della voce
 * nell'esercizio. Un piano non toglie la sua frazione del già versato intero, ma la sua frazione di quello che gli altri piani attivi non hanno già tolto,
 * sulla parte della voce che gli altri non chiedono già (`dagliAltriPiani`, che legge le righe del riparto degli altri piani: il motore e questa classe
 * la leggono uguale). Con la voce ferma fra un acconto e un saldo il conto dà le cifre di sempre; con la voce cambiata fra un piano e l'altro (alzata da
 * uno sforo, abbassata da «Modifica») il già versato non si toglie più due volte, né resta tolto a metà. Il piano che chiede tutto quello che resta della
 * voce toglie tutto quello che resta del già versato: il centesimo dei due arrotondamenti per difetto non si perde.
 */
final class QuotaDellaChiamata
{
    /**
     * La quota di questa chiamata sul budget della voce: 1 se il piano chiede l'intera voce, altrimenti la frazione che ne chiede. Il piano chiede meno del budget
     * quando forza l'importo del capitolo (`piano_rate_capitoli.importo`) sotto quello del conto: la quota è il distribuito sul conto diviso il nominale, che il
     * fattore di copertura (la parte che resta scoperta) lascia sul rapporto fra l'importo forzato e quello del conto. Non c'è un importo forzato sul conto: la quota
     * è 1. L'importo forzato sta sul capitolo e si divide fra i sottoconti: vale 1 solo se è la somma dei sottoconti, altrimenti non si può dire.
     *
     * @return float|null null se la frazione non si può dire
     */
    public static function perConto(int $pianoRateId, int $contoId): ?float
    {
        $parti = self::partiDellaChiamata($pianoRateId, $contoId);
        if ($parti === null) {
            return null;
        }
        if ($parti['quota'] >= 1.0) {
            return 1.0;
        }
        $piano = PianoRate::query()->whereKey($pianoRateId)->first();
        $altri = $piano === null ? ['lordo' => 0] : self::dagliAltriPiani($piano, $contoId, self::esercizioDelPiano($pianoRateId));
        if ($altri['lordo'] <= 0) {
            return $parti['quota'];
        }
        // La parte della voce che gli altri piani non chiedono già: chi la chiede tutta toglie tutto quello che resta del già versato.
        $resta = $parti['nominale'] - $altri['lordo'];

        return $resta > 0 && $parti['chiesto'] < $resta ? $parti['chiesto'] / $resta : 1.0;
    }

    /**
     * La quota della chiamata sul budget intero della voce (`quota`), con quanto il piano chiede (`chiesto`) e il budget su cui la quota si misura
     * (`nominale`, in centesimi); null se la frazione non si può dire.
     *
     * @return array{quota: float, chiesto: int, nominale: int}|null
     */
    private static function partiDellaChiamata(int $pianoRateId, int $contoId): ?array
    {
        $conto = Conto::query()->whereKey($contoId)->first(['id', 'importo', 'parent_id']);
        if ($conto === null) {
            return null;
        }
        $nominale = abs((int) $conto->importo);
        $forzato = DB::table('piano_rate_capitoli')->where('piano_rate_id', $pianoRateId)->where('conto_id', $contoId)->value('importo');
        if ($forzato === null && $conto->parent_id !== null) {
            $dalCapitolo = DB::table('piano_rate_capitoli')->where('piano_rate_id', $pianoRateId)->where('conto_id', $conto->parent_id)->value('importo');
            if ($dalCapitolo !== null) {
                return abs((int) $dalCapitolo) === abs((int) Conto::query()->where('parent_id', $conto->parent_id)->sum('importo'))
                    ? ['quota' => 1.0, 'chiesto' => 0, 'nominale' => 0] : null;
            }
        }
        if ($forzato === null || $nominale === 0 || abs((int) $forzato) >= $nominale) {
            return ['quota' => 1.0, 'chiesto' => 0, 'nominale' => 0];
        }
        $distribuito = abs((int) DB::table('righe_riparto')->where('piano_rate_id', $pianoRateId)->where('conto_id', $contoId)->where('tipo', RigaRiparto::TIPO_RIPARTO)->sum('importo'));
        $totaleNominale = abs((int) $forzato) > 0 ? (int) round($nominale * $distribuito / abs((int) $forzato)) : 0;

        return $distribuito > 0 && $totaleNominale > 0
            ? ['quota' => min(1.0, $distribuito / $totaleNominale), 'chiesto' => $distribuito, 'nominale' => $totaleNominale] : null;
    }

    /**
     * Quello che gli altri piani attivi della voce hanno già fatto sulla voce, dalle righe del riparto che hanno scritto: il già versato che hanno tolto (e quello che hanno dato da restituire, `eccedenze_gia_versato`),
     * per unità e per parte (`tolto`: `immobile_id => ['' => dell'unità, anagrafica_id => della persona]`) e il lordo che chiedono (`lordo`, in centesimi).
     *
     * Gli altri piani sono quelli fra cui il già versato si divide, come li conta la guardia del motore: della stessa gestione, attivi, del riparto, non
     * straordinari né di soli saldi; dello stesso esercizio, o di tutti se il già versato vale per tutti gli esercizi
     * (`ContributoVersato::ambitoNellEsercizio`). Un piano non ancora generato non ha righe e non conta: il primo che si genera toglie per primo.
     *
     * @return array{tolto: array<int, array<string, int>>, lordo: int}
     */
    public static function dagliAltriPiani(PianoRate $piano, int $contoId, ?int $esercizioId): array
    {
        $vuoto = ['tolto' => [], 'lordo' => 0];
        $ambito = ContributoVersato::ambitoNellEsercizio($contoId, $esercizioId);
        if ($ambito === null || $piano->tipo === 'straordinario') {
            return $vuoto;
        }
        $altri = self::altriPianiDellaVoce($piano, $ambito, $esercizioId);
        if ($altri === []) {
            return $vuoto;
        }

        $righe = DB::table('righe_riparto')->whereIn('piano_rate_id', $altri)->where('conto_id', $contoId)
            ->whereIn('tipo', [RigaRiparto::TIPO_RIPARTO, RigaRiparto::TIPO_NETTING])
            ->get(['tipo', 'anagrafica_id', 'immobile_id', 'riga_descrizione', 'importo']);
        $tolto = [];
        $lordo = 0;
        foreach ($righe as $riga) {
            if ($riga->tipo === RigaRiparto::TIPO_RIPARTO) {
                $lordo += (int) $riga->importo;
                continue;
            }
            $parte = $riga->riga_descrizione === \App\Services\CalcoloQuoteService::NETTING_DELLA_PERSONA ? (string) (int) $riga->anagrafica_id : '';
            $tolto[(int) $riga->immobile_id][$parte] = ($tolto[(int) $riga->immobile_id][$parte] ?? 0) + abs((int) $riga->importo);
        }
        // Il già versato che gli altri piani hanno dato da restituire (l'eccedenza: chi non è più fra i destinatari, o ha versato più della sua quota)
        // è uscito dal già versato come quello tolto: non si ridà una seconda volta. Non ha righe del riparto, perché non riduce nessuna quota.
        foreach (DB::table('eccedenze_gia_versato')->whereIn('piano_rate_id', $altri)->where('conto_id', $contoId)->get(['immobile_id', 'anagrafica_id', 'importo']) as $e) {
            $parte = $e->anagrafica_id === null ? '' : (string) (int) $e->anagrafica_id;
            $tolto[(int) $e->immobile_id][$parte] = ($tolto[(int) $e->immobile_id][$parte] ?? 0) + (int) $e->importo;
        }

        return ['tolto' => $tolto, 'lordo' => max(0, $lordo)];
    }

    /**
     * Gli altri piani fra cui il già versato di una voce si divide, con il piano dato (`dagliAltriPiani`).
     *
     * @return list<int>
     */
    private static function altriPianiDellaVoce(PianoRate $piano, string $ambito, ?int $esercizioId): array
    {
        $competenza = app(CompetenzaDelPiano::class);

        return PianoRate::query()->where('gestione_id', $piano->gestione_id)->where('attivo', true)->where('id', '!=', $piano->id)->delRiparto()
            ->orderBy('id')->get()
            ->reject(fn (PianoRate $p) => $p->tipo === 'straordinario' || $p->eDiSoliSaldi())
            ->filter(fn (PianoRate $p) => $ambito === ContributoVersato::AMBITO_TUTTI_GLI_ESERCIZI || $competenza->esercizioDelPiano($p)?->id === $esercizioId)
            ->map(fn (PianoRate $p) => (int) $p->id)->values()->all();
    }

    /**
     * Le voci da cui il piano e gli altri piani della voce hanno tolto, insieme, più già versato di quello registrato: il già versato tolto più di una
     * volta (i piani generati prima che il motore togliesse solo quello che resta). Per la pagina del piano, in sola lettura: per ogni voce, chi ha la
     * parte che nessun piano chiede, e per ogni piano che ne ha tolto quanto ne ha tolto e quanto ne toglierebbe ricalcolando questo piano (gli altri
     * restano come sono). Vuoto se il piano non ha tolto niente due volte.
     *
     * @return list<array{voce: string, persone: list<array{nome: string, importo: int}>, totale: int, piani: list<array{id: int, nome: string, tolto: int, dopo: int, questo: bool}>}>
     */
    public static function toltoPiuVolte(PianoRate $piano): array
    {
        if ($piano->tipo === 'straordinario' || $piano->eDegliAddebiti()) {
            return [];
        }
        $conti = DB::table('righe_riparto')->where('piano_rate_id', $piano->id)->where('tipo', RigaRiparto::TIPO_NETTING)
            ->distinct()->pluck('conto_id')->map(fn ($id) => (int) $id)->all();
        if ($conti === []) {
            return [];
        }
        $esercizioId = self::esercizioDelPiano((int) $piano->id);
        $esito = [];
        foreach ($conti as $contoId) {
            $ambito = ContributoVersato::ambitoNellEsercizio($contoId, $esercizioId);
            if ($ambito === null) {
                continue;
            }
            $piani = [(int) $piano->id, ...self::altriPianiDellaVoce($piano, $ambito, $esercizioId)];
            $righe = DB::table('righe_riparto')->whereIn('piano_rate_id', $piani)->where('conto_id', $contoId)->where('tipo', RigaRiparto::TIPO_NETTING)
                ->get(['piano_rate_id', 'anagrafica_id', 'immobile_id', 'riga_descrizione', 'importo']);
            $tolto = [];
            $perPiano = [];
            foreach ($righe as $riga) {
                $parte = $riga->riga_descrizione === \App\Services\CalcoloQuoteService::NETTING_DELLA_PERSONA ? (string) (int) $riga->anagrafica_id : '';
                $tolto[(int) $riga->immobile_id][$parte] = ($tolto[(int) $riga->immobile_id][$parte] ?? 0) + abs((int) $riga->importo);
                $perPiano[(int) $riga->piano_rate_id] = ($perPiano[(int) $riga->piano_rate_id] ?? 0) + abs((int) $riga->importo);
            }
            $versati = ContributoVersato::perImmobileESoggetto(Conto::class, $contoId, $esercizioId);
            $persone = [];
            foreach ($tolto as $immobileId => $parti) {
                $registrato = $versati[$immobileId] ?? [];
                // Quello tolto in più, parte per parte; la parte dell'unità oltre la sua si confronta con il resto dell'unità (le righe di prima).
                $inPiu = max(0, array_sum($parti) - array_sum($registrato));
                if ($inPiu <= 0) {
                    continue;
                }
                $chi = collect($parti)->filter(fn ($v, $k) => (string) $k !== '' && $v > (int) ($registrato[(string) $k] ?? 0))->keys()->first();
                $nome = $chi !== null
                    ? (string) \App\Models\Anagrafica::whereKey((int) $chi)->value('nome')
                    : (string) \App\Models\Immobile::whereKey((int) $immobileId)->value('nome');
                $persone[] = ['nome' => $nome, 'importo' => $inPiu];
            }
            if ($persone === []) {
                continue;
            }
            $nomi = PianoRate::whereIn('id', array_keys($perPiano))->pluck('nome', 'id');
            $dopo = self::giaVersatoApplicato((int) $piano->id, $contoId);
            $elenco = [];
            foreach ($piani as $id) {
                if (! isset($perPiano[$id]) && $id !== (int) $piano->id) {
                    continue;
                }
                $elenco[] = ['id' => $id, 'nome' => (string) ($nomi[$id] ?? ''), 'tolto' => (int) ($perPiano[$id] ?? 0),
                    'dopo' => $id === (int) $piano->id ? $dopo : (int) ($perPiano[$id] ?? 0), 'questo' => $id === (int) $piano->id];
            }
            usort($elenco, fn ($a, $b) => $a['id'] <=> $b['id']);
            $esito[] = ['voce' => (string) Conto::whereKey($contoId)->value('nome'), 'persone' => $persone,
                'totale' => (int) array_sum(array_column($persone, 'importo')), 'piani' => $elenco];
        }

        return $esito;
    }

    /**
     * Il già versato di un'unità che resta da togliere, per parte: quello registrato meno quello che gli altri piani hanno già tolto (`dagliAltriPiani`).
     * Una riga di un altro piano scritta per l'unità che supera la parte dell'unità (le righe di prima che le due parti si distinguessero) scende sulle
     * parti delle persone, nell'ordine.
     *
     * @param  array<string, int>  $parti  `'' => dell'unità, anagrafica_id => della persona`
     * @param  array<string, int>  $tolto  la stessa forma, quello che gli altri piani hanno tolto
     * @return array<string, int>
     */
    public static function cheResta(array $parti, array $tolto): array
    {
        $avanzo = 0;
        foreach ($parti as $chiave => $versato) {
            $giaTolto = (int) ($tolto[(string) $chiave] ?? 0);
            $parti[$chiave] = max(0, (int) $versato - $giaTolto);
            if ((string) $chiave === '') {
                $avanzo = max(0, $giaTolto - (int) $versato);
            }
        }
        if (! isset($parti['']) && isset($tolto[''])) {
            $avanzo = (int) $tolto[''];
        }
        foreach ($parti as $chiave => $resta) {
            if ($avanzo <= 0) {
                break;
            }
            if ((string) $chiave === '' || $resta <= 0) {
                continue;
            }
            $giu = min($resta, $avanzo);
            $parti[$chiave] = $resta - $giu;
            $avanzo -= $giu;
        }

        return $parti;
    }

    /**
     * Quanto di un già versato (di una persona, o dell'unità) toglie il piano con questa quota: il pavimento, mai un centesimo in più di quello versato. Il
     * motore arrotonda per difetto perché un acconto e un saldo, indipendenti nel tempo, non possono ridistribuire un resto come fa una chiamata sola.
     */
    public static function applica(int $versato, float $quota): int
    {
        return $quota >= 1.0 ? $versato : (int) floor($versato * $quota);
    }

    /**
     * Il già versato che il piano toglie dalle quote di una voce: la somma, su ogni unità e per ogni parte (di ciascuna persona, e dell'unità), di quello che il
     * motore ne applica (`applica`). Un'unità la cui somma non è positiva non ha niente da togliere, come per il motore. Dove la quota non si può dire non si
     * inventa una frazione: il piano toglie tutto il già versato.
     */
    public static function giaVersatoApplicato(int $pianoRateId, int $contoId): int
    {
        return array_sum(self::giaVersatoApplicatoPerUnita($pianoRateId, $contoId));
    }

    /**
     * Il già versato che il piano toglie da una voce, unità per unità (`immobile_id => centesimi`): per ogni parte, quella che resta dopo gli altri piani
     * (`cheResta`), con la quota del piano sulla parte della voce che resta da chiedere (`perConto`).
     *
     * @return array<int, int>
     */
    public static function giaVersatoApplicatoPerUnita(int $pianoRateId, int $contoId): array
    {
        $esercizio = self::esercizioDelPiano($pianoRateId);
        $versati = ContributoVersato::perImmobileESoggetto(Conto::class, $contoId, $esercizio);
        if ($versati === []) {
            return [];
        }
        $quota = self::perConto($pianoRateId, $contoId) ?? 1.0;
        $piano = PianoRate::query()->whereKey($pianoRateId)->first();
        $tolto = $piano === null ? [] : self::dagliAltriPiani($piano, $contoId, $esercizio)['tolto'];
        $perUnita = [];

        foreach ($versati as $immobileId => $parti) {
            $parti = self::cheResta($parti, $tolto[$immobileId] ?? []);
            if (array_sum($parti) <= 0) {
                continue;
            }
            foreach ($parti as $versato) {
                if ($versato > 0) {
                    $perUnita[(int) $immobileId] = ($perUnita[(int) $immobileId] ?? 0) + self::applica((int) $versato, $quota);
                }
            }
        }

        return $perUnita;
    }

    /**
     * Coda 438: l'esercizio del piano per il già versato, come lo legge il motore (`CompetenzaDelPiano::esercizioDelPiano`): valgono le righe di quell'esercizio
     * e quelle senza esercizio (`ContributoVersato::valeNellEsercizio`). Nullo per un piano che non c'è o che non ha un esercizio.
     */
    public static function esercizioDelPiano(int $pianoRateId): ?int
    {
        $piano = PianoRate::query()->whereKey($pianoRateId)->first();

        return $piano === null ? null : app(CompetenzaDelPiano::class)->esercizioDelPiano($piano)?->id;
    }
}
