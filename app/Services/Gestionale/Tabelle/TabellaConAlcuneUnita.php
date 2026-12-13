<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Tabelle;

use App\Enums\RuoloAnagraficaImmobile;
use App\Helpers\DateHelper;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\Tabella;
use App\Models\User;
use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\RegistroModifiche;
use Illuminate\Support\Facades\DB;

/**
 * Coda 1016 (decisioni 1275 e 1276): «Una tabella con alcune unità». Per una spesa che serve solo ad alcune unità (il tetto dei box A e C) la tabella nasce
 * in un gesto solo: le unità scelte, il valore di ognuna (i loro millesimi di una tabella di partenza, o 1 a testa) e, se si vuole, i valori riportati a 1000.
 *
 * **I valori li calcola il server**, dalla tabella di partenza e dalle unità: la pagina manda le unità, la tabella, il modo, «Riporta a 1000» e il nome, e
 * mostra un'anteprima con la stessa regola (`resources/js/lib/gestionale/tabelle/tabellaConAlcuneUnita.ts`, provata sugli stessi casi:
 * `tests/Fixtures/tabella_con_alcune_unita_casi.json`).
 *
 * Tutto si calcola in interi, in unità di 10^-5 (la colonna `quote_tabella.valore` è `decimal(12,5)`): nessuna virgola mobile fra il valore letto e quello
 * scritto. «Riporta a 1000» è il metodo dei resti maggiori, a pari resto il primo dell'elenco, come `MoneyHelper::ripartisciPerQuote()` che il motore
 * di riparto usa per i centesimi: il totale fa sempre 1000 esatti, con i decimali della tabella.
 *
 * **Con «Riporta a 1000» la tabella nuova ha almeno due decimali** (la colonna ne tiene cinque), anche in parti uguali: con zero decimali 12 e 17 su 29
 * diventerebbero 414 e 586 e le quote cambierebbero davvero, e una cantina da 3 su 10.000 andrebbe a zero senza che nessuno lo sapesse (scettico 2b, M3).
 * Se un valore maggiore di zero diventa comunque zero, la tabella non nasce e la frase dice quale unità.
 */
final class TabellaConAlcuneUnita
{
    public const MODO_MILLESIMI = 'millesimi';
    public const MODO_UGUALI = 'uguali';

    /** Le unità di 10^-5 in un'unità: la scala di `quote_tabella.valore`. */
    private const SCALA = 100000;

    /** Il tipo e l'unità di misura di una tabella nata qui: come le tabelle nate dal modulo «Nuova tabella» dei millesimi. */
    private const TIPO = 'standard';
    private const QUOTA = 'millesimi';

    /**
     * I valori di ogni unità scelta, nell'ordine dato, e le unità che non ne hanno.
     *
     * @param  list<int>  $unita  gli id delle unità, nell'ordine in cui la tabella le scrive (a pari resto il primo prende il centesimo)
     * @return array{valori: array<int, string>, senza_valore: list<int>, azzerate: list<int>, decimali: int}
     *         `valori`: id unità => valore come testo col punto, con almeno i decimali della tabella nuova («12.50»);
     *         `azzerate`: le unità con un valore maggiore di zero che «Riporta a 1000» porterebbe a zero
     */
    public static function valori(array $unita, string $modo, bool $riporta, ?Tabella $partenza): array
    {
        $decimali = self::decimaliDellaTabellaNuova($partenza, $riporta);

        $interi = [];
        $senza = [];
        if ($modo === self::MODO_UGUALI) {
            foreach ($unita as $id) {
                $interi[$id] = self::SCALA;
            }
        } else {
            $deiMillesimi = $partenza === null ? [] : self::interiDellaTabella($partenza);
            foreach ($unita as $id) {
                $v = $deiMillesimi[$id] ?? 0;
                if ($v <= 0) {
                    $senza[] = $id;
                    $interi[$id] = 0;
                } else {
                    $interi[$id] = $v;
                }
            }
        }

        $azzerate = [];
        if ($riporta) {
            $prima = $interi;
            $interi = self::riportaA1000($interi, $decimali);
            $azzerate = array_values(array_filter(array_keys($interi), fn ($id) => $prima[$id] > 0 && $interi[$id] <= 0));
        }

        return [
            'valori' => array_map(fn (int $v) => self::testo($v, $decimali), $interi),
            'senza_valore' => $senza,
            'azzerate' => $azzerate,
            'decimali' => $decimali,
        ];
    }

    /** I decimali della tabella nuova: quelli della tabella di partenza; con «Riporta a 1000» almeno due. */
    public static function decimaliDellaTabellaNuova(?Tabella $partenza, bool $riporta): int
    {
        $decimali = self::decimaliDi($partenza);

        return $riporta ? max(2, $decimali) : $decimali;
    }

    /** I decimali della tabella nuova: quelli della tabella di partenza, 2 se non c'è. */
    public static function decimaliDi(?Tabella $partenza): int
    {
        return max(0, min(5, (int) ($partenza?->numero_decimali ?? 2)));
    }

    /**
     * «Riporta a 1000»: i valori in proporzione, con il totale di 1000 esatti ai decimali della tabella. Le unità senza valore (zero) restano zero. Con il
     * totale a zero non c'è niente da riportare e i valori restano com'erano.
     *
     * @param  array<int, int>  $interi  id => valore in unità di 10^-5
     * @return array<int, int>  id => valore in unità di 10^-5
     */
    public static function riportaA1000(array $interi, int $decimali): array
    {
        $totale = array_sum($interi);
        if ($totale <= 0) {
            return $interi;
        }

        // Il bersaglio nell'unità dei decimali della tabella (a due decimali: 100000 centesimi di millesimo), e ogni valore ne è la parte `v × bersaglio / totale`.
        $bersaglio = 1000 * (10 ** $decimali);
        $parti = [];
        $resti = [];
        foreach ($interi as $id => $v) {
            $prodotto = $v * $bersaglio;
            $parti[$id] = intdiv($prodotto, $totale);
            $resti[$id] = $prodotto % $totale;
        }

        $avanzo = $bersaglio - array_sum($parti);
        arsort($resti); // stabile da PHP 8: a pari resto vince chi viene prima nell'elenco
        foreach (array_keys($resti) as $id) {
            if ($avanzo <= 0) {
                break;
            }
            if ($interi[$id] > 0) {
                $parti[$id]++;
                $avanzo--;
            }
        }

        // Dall'unità dei decimali della tabella alle unità di 10^-5.
        $perCinque = 10 ** (5 - $decimali);

        return array_map(fn (int $p) => $p * $perCinque, $parti);
    }

    /** Un valore in unità di 10^-5 come testo col punto, con almeno `$decimali` decimali e senza zeri di coda oltre quelli. */
    public static function testo(int $intero, int $decimali): string
    {
        $parteIntera = intdiv($intero, self::SCALA);
        $frazione = rtrim(str_pad((string) ($intero % self::SCALA), 5, '0', STR_PAD_LEFT), '0');
        if (strlen($frazione) < $decimali) {
            $frazione = str_pad($frazione, $decimali, '0');
        }

        return $frazione === '' ? (string) $parteIntera : $parteIntera . '.' . $frazione;
    }

    /** Il valore letto dal database («12.50000», o un numero) in unità di 10^-5. */
    public static function intero(mixed $valore): int
    {
        return $valore === null ? 0 : (int) round(((float) $valore) * self::SCALA);
    }

    /** @return array<int, int> id unità => valore in unità di 10^-5, per le righe con un valore */
    private static function interiDellaTabella(Tabella $tabella): array
    {
        return DB::table('quote_tabella')->where('tabella_id', $tabella->id)->whereNotNull('valore')->pluck('valore', 'immobile_id')
            ->mapWithKeys(fn ($v, $id) => [(int) $id => self::intero($v)])->all();
    }

    /** Il nome di un'unità come lo vede l'amministratore: il nome, e se manca la sua etichetta («Int. 4»). */
    public static function nomeDellUnita(Immobile $immobile): string
    {
        $nome = trim((string) $immobile->nome);

        return $nome !== '' ? $nome : $immobile->etichetta;
    }

    /**
     * La frase per le unità scelte che non hanno millesimi nella tabella di partenza (assenti o a zero): con zero non pagherebbero niente, e nessuno lo
     * saprebbe. Il server rifiuta, la finestra lo dice prima con le stesse parole.
     *
     * @param  list<string>  $nomi
     */
    public static function fraseSenzaMillesimi(array $nomi, string $tabella): string
    {
        if (count($nomi) === 1) {
            return $nomi[0] . ' non ha millesimi in «' . $tabella . '»: toglila dalla scelta o scegli «In parti uguali».';
        }

        return self::elenco($nomi) . ' non hanno millesimi in «' . $tabella . '»: toglile dalla scelta o scegli «In parti uguali».';
    }

    /**
     * La frase per le unità che «Riporta a 1000» porterebbe a zero: non pagherebbero niente. Il server rifiuta, la finestra lo dice prima con le stesse
     * parole. La strada: togliere «Riporta a 1000» o togliere l'unità dalla scelta.
     *
     * @param  list<string>  $nomi
     */
    public static function fraseRiportaAZero(array $nomi): string
    {
        if (count($nomi) === 1) {
            return 'Con «Riporta a 1000» ' . $nomi[0] . ' andrebbe a 0 e non pagherebbe niente: togli «Riporta a 1000» o toglila dalla scelta.';
        }

        return 'Con «Riporta a 1000» ' . self::elenco($nomi) . ' andrebbero a 0 e non pagherebbero niente: togli «Riporta a 1000» o toglile dalla scelta.';
    }

    /** @param list<string> $voci «A, B e C» */
    private static function elenco(array $voci): string
    {
        $ultima = array_pop($voci);

        return $voci === [] ? (string) $ultima : implode(', ', $voci) . ' e ' . $ultima;
    }

    /**
     * La tabella che c'è già con **le stesse unità e gli stessi valori, uno per uno**: due tabelle con le stesse proporzioni ma valori diversi (12.50 e
     * 17.50 contro 416.67 e 583.33) sono due tabelle diverse. Si guardano le sole tabelle in millesimi del condominio, senza unità escluse.
     *
     * @param  array<int, string>  $valori  id unità => valore come testo
     */
    public static function esistente(Condominio $condominio, array $valori): ?Tabella
    {
        $attesi = array_map(fn ($v) => self::intero($v), $valori);
        ksort($attesi);

        $candidate = Tabella::query()->where('condominio_id', $condominio->id)->where('quota', self::QUOTA)
            ->has('quote', '=', count($attesi))->orderBy('id')->get();

        foreach ($candidate as $tabella) {
            $righe = DB::table('quote_tabella')->where('tabella_id', $tabella->id)->get(['immobile_id', 'valore', 'escluso']);
            if ($righe->contains(fn ($r) => (bool) $r->escluso || $r->valore === null)) {
                continue;
            }
            $trovati = $righe->mapWithKeys(fn ($r) => [(int) $r->immobile_id => self::intero($r->valore)])->all();
            ksort($trovati);
            if ($trovati === $attesi) {
                return $tabella;
            }
        }

        return null;
    }

    /**
     * Le unità del condominio per la finestra: raggruppate per palazzina e scala, con i titolari di diritto reale di oggi e il valore in ogni tabella in
     * millesimi. Una lettura sola per ogni cosa, non una per unità.
     *
     * @return array{unita: list<array<string, mixed>>, tabelle: list<array<string, mixed>>, nomi: list<string>, predefinita: ?int}
     */
    public static function datiPerLaFinestra(Condominio $condominio): array
    {
        $immobili = Immobile::query()->where('condominio_id', $condominio->id)->with(['palazzina:id,name', 'scala:id,name,palazzina_id'])->get();
        $titolari = self::titolariDi($immobili->pluck('id')->all());

        // Come nella bozza approvata: prima le palazzine e le scale con il loro nome, **in fondo** le unità senza scala (e, per ultime, quelle senza palazzina).
        // Il nome vuoto verrebbe prima di ogni altro: si ordina prima per «ce l'ha o no».
        $unita = $immobili->sort(fn (Immobile $a, Immobile $b) => [
            ($a->palazzina === null) <=> ($b->palazzina === null),
            strnatcasecmp((string) $a->palazzina?->name, (string) $b->palazzina?->name),
            ($a->scala === null) <=> ($b->scala === null),
            strnatcasecmp((string) $a->scala?->name, (string) $b->scala?->name),
            strnatcasecmp(self::nomeDellUnita($a), self::nomeDellUnita($b)),
            $a->id <=> $b->id,
        ] <=> [0, 0, 0, 0, 0, 0])->values()->map(fn (Immobile $i) => [
            'id' => (int) $i->id,
            'nome' => self::nomeDellUnita($i),
            'palazzina' => $i->palazzina ? ['id' => (int) $i->palazzina->id, 'nome' => (string) $i->palazzina->name] : null,
            'scala' => $i->scala ? ['id' => (int) $i->scala->id, 'nome' => (string) $i->scala->name] : null,
            'proprietari' => $titolari[(int) $i->id] ?? [],
        ])->all();

        $tabelle = Tabella::query()->where('condominio_id', $condominio->id)->where('quota', self::QUOTA)->withCount('quote')->orderBy('nome')->get();
        $valori = DB::table('quote_tabella')->whereIn('tabella_id', $tabelle->pluck('id'))->whereNotNull('valore')->get(['tabella_id', 'immobile_id', 'valore'])
            ->groupBy('tabella_id');
        $elenco = $tabelle->map(function (Tabella $t) use ($valori) {
            $decimali = self::decimaliDi($t);

            return [
                'id' => (int) $t->id,
                'nome' => (string) $t->nome,
                'decimali' => $decimali,
                'valori' => ($valori[$t->id] ?? collect())->mapWithKeys(fn ($r) => [(int) $r->immobile_id => self::testo(self::intero($r->valore), $decimali)])->all(),
            ];
        })->values()->all();

        // I nomi di tutte le tabelle, anche in metri cubi o in persone: il nome proposto non ne ripete uno.
        $nomi = Tabella::query()->where('condominio_id', $condominio->id)->pluck('nome')->map(fn ($n) => (string) $n)->all();

        return ['unita' => $unita, 'tabelle' => $elenco, 'nomi' => $nomi, 'predefinita' => self::predefinita($condominio, $tabelle)];
    }

    /** La tabella generale che si propone: quella scelta per le assemblee, poi «Proprietà», poi la più piena. */
    private static function predefinita(Condominio $condominio, $tabelle): ?int
    {
        if ($tabelle->isEmpty()) {
            return null;
        }
        $scelta = $condominio->getAttribute('tabella_proprieta_id');
        if ($scelta !== null && $tabelle->contains('id', (int) $scelta)) {
            return (int) $scelta;
        }
        $proprieta = $tabelle->first(fn (Tabella $t) => mb_strtolower(trim((string) $t->nome)) === 'proprietà');
        if ($proprieta !== null) {
            return (int) $proprieta->id;
        }

        return (int) $tabelle->sortByDesc('quote_count')->first()->id;
    }

    /** @param list<int> $immobili @return array<int, list<string>> id unità => nomi dei titolari di diritto reale di oggi */
    private static function titolariDi(array $immobili): array
    {
        if ($immobili === []) {
            return [];
        }
        $oggi = DateHelper::oggiUtente();
        $per = [];
        $righe = DB::table('anagrafica_immobile')->join('anagrafiche', 'anagrafiche.id', '=', 'anagrafica_immobile.anagrafica_id')
            ->whereIn('anagrafica_immobile.immobile_id', $immobili)->where('anagrafica_immobile.attivo', true)
            ->whereIn('anagrafica_immobile.tipologia', array_map(fn ($r) => $r->value, RuoloAnagraficaImmobile::titolariDiDirittoReale()))
            ->where(fn ($q) => $q->whereNull('anagrafica_immobile.data_fine')->orWhere('anagrafica_immobile.data_fine', '>=', $oggi))
            ->orderBy('anagrafica_immobile.data_inizio')->orderBy('anagrafica_immobile.id')->get(['anagrafica_immobile.immobile_id', 'anagrafiche.nome']);
        foreach ($righe as $r) {
            $nome = trim((string) $r->nome);
            if ($nome !== '' && ! in_array($nome, $per[(int) $r->immobile_id] ?? [], true)) {
                $per[(int) $r->immobile_id][] = $nome;
            }
        }

        return $per;
    }

    /**
     * Crea la tabella, le sue quote e la riga del registro, in una transazione. I valori sono quelli di `valori()`: chi chiama ha già escluso le unità
     * senza valore.
     *
     * @param  list<int>  $unita  nell'ordine in cui si scrivono
     */
    public function crea(Condominio $condominio, ?Tabella $partenza, array $unita, string $modo, bool $riporta, string $nome, User $autore): Tabella
    {
        $nome = trim($nome);
        $calcolo = self::valori($unita, $modo, $riporta, $partenza);
        $gesto = Gesto::su('millesimi', 'tabella', null, 'Tabella «' . $nome . '»')->azione('creata')->nelCondominio((int) $condominio->id);

        return DB::transaction(function () use ($condominio, $partenza, $unita, $modo, $riporta, $nome, $autore, $calcolo, $gesto) {
            return RegistroModifiche::durante($gesto, function (Gesto $g) use ($condominio, $partenza, $unita, $modo, $riporta, $nome, $autore, $calcolo) {
                $tabella = new Tabella();
                $tabella->condominio_id = $condominio->id;
                $tabella->nome = $nome;
                $tabella->tipo = self::TIPO;
                $tabella->quota = self::QUOTA;
                $tabella->numero_decimali = $calcolo['decimali'];
                $tabella->attiva = true;
                $tabella->created_by = $autore->id;
                $tabella->save();

                foreach ($unita as $id) {
                    $tabella->quote()->create(['immobile_id' => $id, 'valore' => $calcolo['valori'][$id], 'coefficienti' => null, 'created_by' => $autore->id]);
                }

                $come = $modo === self::MODO_UGUALI ? 'in parti uguali' : 'millesimi di «' . $partenza?->nome . '»';
                $g->oggetto((int) $tabella->id, 'Tabella «' . $tabella->nome . '»')
                    ->riepilogo('Tabella «' . $tabella->nome . '» creata con alcune unità: ' . count($unita) . (count($unita) === 1 ? ' unità, ' : ' unità, ')
                        . $come . ($riporta ? ', riportati a 1000' : ''));

                return $tabella;
            });
        });
    }
}
