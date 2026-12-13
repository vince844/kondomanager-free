<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Riparto;

use App\Enums\NaturaGestione;
use App\Helpers\DateHelper;
use App\Models\Esercizio;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestione;
use App\Services\Gestionale\AccontiDellePersone;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use App\Services\Gestionale\CreazioneDellaGestione;
use App\Services\Gestionale\DeliberaDellOpera;
use App\Services\Gestionale\Esercizi\AggancioDellaGestione;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Services\Subentro\FrasiObbligati;
use Illuminate\Support\Facades\DB;

/**
 * «Chiudi i lavori» e «Riapri i lavori» (1.13.0-beta.3, Coda 1037, decisioni 1298 e 1348). La fine di una straordinaria si può lasciare vuota: i lavori
 * restano in corso, e il conguaglio si propone quando l'amministratore li chiude, con il giorno in cui sono finiti. Prima di confermare la finestra dice le
 * cifre del conguaglio e in quale rendiconto va.
 *
 * - **Il giorno** non viene prima dell'inizio né dopo oggi (1348 (3): una data futura farebbe finire l'opera da sola), e non dove un rendiconto approvato
 *   ha già detto altro ({@see DateDellOpera}); l'esercizio che lo contiene deve esserci, e la gestione deve stare in quello, se no il conguaglio non si
 *   proporrebbe mai.
 * - **Le cifre** sono quelle del motore del rendiconto: la fine si scrive dentro una transazione annullata alla fine, e si legge il conguaglio
 *   dell'esercizio della fine ({@see ConguaglioDelRendiconto::leggi()}). Nessun conto a parte.
 * - **Il clic** scrive la fine, e rifà il periodo della gestione in ogni esercizio in cui sta.
 * - **Riaprire** toglie la fine, finché un rendiconto approvato non l'ha già conguagliata.
 */
final class LavoriDellOpera
{
    /** La gestione è una straordinaria: per le altre la fine resta obbligatoria e si scrive dal modulo. */
    private const SCRIVI_IL_GIORNO = 'Scrivi il giorno in cui sono finiti i lavori.';

    public static function opera(Gestione $gestione): bool
    {
        return NaturaGestione::daStringa($gestione->tipo) === NaturaGestione::Straordinaria;
    }

    /** Perché i lavori non si chiudono con quel giorno; null se si chiudono. */
    public static function rifiutoDellaChiusura(Gestione $gestione, ?string $giorno): ?string
    {
        if (! self::opera($gestione)) {
            return 'Si chiudono i lavori solo di una gestione straordinaria.';
        }
        if ($gestione->data_fine !== null) {
            return 'I lavori di «' . $gestione->nome . '» sono già chiusi, il ' . self::data($gestione->data_fine) . ': per cambiare il giorno riaprili prima.';
        }
        if ($giorno === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $giorno) || ! checkdate((int) substr($giorno, 5, 2), (int) substr($giorno, 8, 2), (int) substr($giorno, 0, 4))) {
            return self::SCRIVI_IL_GIORNO;
        }
        $inizio = $gestione->data_inizio?->toDateString();
        if ($inizio !== null && $giorno < $inizio) {
            return 'I lavori non finiscono prima di cominciare: «' . $gestione->nome . '» è in corso dal ' . self::data($inizio) . '.';
        }
        $oggi = DateHelper::oggiUtente();
        if ($giorno > $oggi) {
            return 'I lavori si chiudono quando sono finiti: il giorno è al più oggi, il ' . self::data($oggi) . '.';
        }
        if (($rifiuto = DateDellOpera::rifiuto($gestione, $giorno)) !== null) {
            return $rifiuto;
        }
        $esercizio = self::esercizioDelGiorno($gestione, $giorno);
        if ($esercizio === null) {
            return 'Nessun esercizio del condominio contiene il ' . self::data($giorno) . ': il conguaglio non avrebbe un rendiconto. Apri prima quell\'esercizio.';
        }
        if (! $esercizio->gestioni()->whereKey($gestione->id)->exists()) {
            $anni = AggancioDellaGestione::anni($esercizio);
            // «Aggancia al 2027» sta nell'elenco delle gestioni di un esercizio della gestione che non è in corso: l'ultimo che la ha.
            $da = Esercizio::query()->join('esercizio_gestione as eg', 'eg.esercizio_id', '=', 'esercizi.id')->where('eg.gestione_id', $gestione->id)
                ->orderByDesc('esercizi.data_inizio')->first(['esercizi.*']);

            return 'La gestione non è nel ' . $anni . ', dove i lavori finiscono, e lì il conguaglio non si proporrebbe' . ($esercizio->stato === Esercizio::IN_CORSO
                ? ': portala lì con «Aggancia al ' . $anni . '»' . ($da === null ? '' : ', dall\'elenco delle gestioni del ' . AggancioDellaGestione::anni($da)) . ', poi chiudi i lavori.' : '.');
        }

        return null;
    }

    /** Perché i lavori non si riaprono; null se si riaprono. */
    public static function rifiutoDellaRiapertura(Gestione $gestione): ?string
    {
        if (! self::opera($gestione)) {
            return 'Si riaprono i lavori solo di una gestione straordinaria.';
        }
        if ($gestione->data_fine === null) {
            return 'I lavori di «' . $gestione->nome . '» sono già in corso.';
        }

        return DateDellOpera::rifiuto($gestione, null);
    }

    /**
     * Lo stato dei lavori per le pagine (l'elenco delle gestioni, «Modifica gestione»): in corso o finiti il giorno, e se «Riapri i lavori» si può;
     * null per una gestione che non è un'opera.
     *
     * @return array{in_corso: bool, fine: ?string, si_riapre: bool}|null
     */
    public static function stato(Gestione $gestione): ?array
    {
        if (! self::opera($gestione)) {
            return null;
        }

        return ['in_corso' => $gestione->data_fine === null, 'fine' => $gestione->data_fine?->toDateString(),
            'si_riapre' => $gestione->data_fine !== null && self::rifiutoDellaRiapertura($gestione) === null];
    }

    /**
     * Che cosa dice la finestra «Chiudi i lavori» con quel giorno: il rifiuto, o il rendiconto e le cifre del conguaglio, con gli avvisi che non fermano.
     *
     * `acconti` (Coda 1078): un riquadro per ogni acconto rimasto nella gestione, con il suo titolo e la sua frase; si decide in «Approva il …». Sta a parte dagli avvisi:
     * ha un titolo, e gli avvisi sono frasi sole.
     *
     * @return array{nome: string, dal: ?string, rifiuto: ?string, rendiconto?: string, cifre?: array<string,mixed>, avvisi?: list<string>, acconti?: list<array{titolo:string, frase:string}>}
     */
    public static function anteprimaDellaChiusura(Gestione $gestione, ?string $giorno): array
    {
        // Il nome e l'inizio vanno sempre: la finestra si apre anche da una pagina che non li ha (la scheda del rendiconto).
        $chi = ['nome' => (string) $gestione->nome, 'dal' => $gestione->data_inizio?->toDateString()];
        if (($rifiuto = self::rifiutoDellaChiusura($gestione, $giorno)) !== null) {
            // La finestra appena aperta, senza il giorno: non è un errore, il pulsante resta spento finché non lo scrivi.
            return $chi + ['rifiuto' => $rifiuto === self::SCRIVI_IL_GIORNO && ($giorno ?? '') === '' ? null : $rifiuto];
        }
        $esercizio = self::esercizioDelGiorno($gestione, (string) $giorno);
        // Coda 1039: la fine decide anche l'anno dei millesimi di un'opera ratificata dopo; la finestra lo dice prima del clic.
        $millesimi = DeliberaDellOpera::millesimi($gestione);
        [$cifre, $cambio] = self::conLaFine($gestione, (string) $giorno, fn () => [self::cifre($gestione, $esercizio), DeliberaDellOpera::fraseDelCambio($gestione, $millesimi)]);

        $speseDopo = self::speseDopoIlGiorno($gestione, (string) $giorno, $esercizio);

        return $chi + ['rifiuto' => null, 'rendiconto' => AperturaDellEsercizio::anno($esercizio), 'cifre' => $cifre,
            'avvisi' => [...($cambio === null ? [] : [$cambio]), ...($speseDopo === null ? [] : [$speseDopo]), ...self::avvisi($gestione)],
            'acconti' => self::accontiRimasti($gestione, $esercizio)];
    }

    /**
     * Le spese dei lavori scritte dopo il giorno scelto in un esercizio che viene dopo quello della fine (decisione 1365 (3)): non entrano nel conguaglio
     * dei lavori, si conguagliano da sole nel loro anno ({@see DateDellOpera}: «le spese scritte dopo la fine si conguagliano nel loro anno»). Chiudere resta
     * possibile: la finestra lo dice prima del clic. Una spesa dopo il giorno ma nello stesso esercizio va nello stesso conguaglio, e non si dice.
     *
     * Le spese sono le righe delle voci di spesa della gestione, come le legge il rendiconto ({@see \App\Services\Gestionale\SpesaPerVoceService}): dare meno
     * avere per scrittura, con lo storno sommato alla scrittura che storna (`scrittura_padre_id`), senza le fatture contestate. L'anno è quello
     * dell'esercizio della scrittura, che è quello in cui il rendiconto la legge.
     */
    private static function speseDopoIlGiorno(Gestione $gestione, string $giorno, Esercizio $esercizio): ?string
    {
        $voci = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')->where('pc.gestione_id', $gestione->id)->where('conti.tipo', 'spesa')
            ->pluck('conti.id')->all();
        if ($voci === []) {
            return null;
        }
        $spese = DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', fn ($j) => $j->on('rs.scrittura_id', '=', 'sc.id')->whereNull('sc.deleted_at'))
            ->where('sc.condominio_id', $gestione->condominio_id)
            ->whereIn('rs.voce_spesa_id', $voci)
            ->whereDate('sc.data_competenza', '>', $giorno)
            ->whereNotNull('sc.esercizio_id')->where('sc.esercizio_id', '!=', $esercizio->id)
            ->whereNotExists(fn ($sub) => \App\Services\Gestionale\SpesaPerVoceService::legataAContestata($sub))
            ->groupBy(DB::raw('COALESCE(sc.scrittura_padre_id, sc.id)'))
            ->selectRaw('MIN(sc.data_competenza) as giorno, MIN(sc.esercizio_id) as esercizio_id')
            ->selectRaw("SUM(CASE WHEN rs.tipo_riga = 'dare' THEN rs.importo ELSE -rs.importo END) as importo")
            ->get()
            ->filter(fn ($r) => (int) $r->importo > 0)
            ->values();
        if ($spese->isEmpty()) {
            return null;
        }
        $totale = (int) $spese->sum(fn ($r) => (int) $r->importo);
        $ultima = self::data($spese->max(fn ($r) => self::giorno($r->giorno)));
        $anni = Esercizio::query()->whereIn('id', $spese->pluck('esercizio_id')->map(fn ($id) => (int) $id)->unique()->all())->orderBy('data_inizio')->get()
            ->map(fn (Esercizio $e) => AperturaDellEsercizio::detto($e, 'nel'))->all();
        $dove = count($anni) > 1 ? implode(', ', array_slice($anni, 0, -1)) . ' e ' . $anni[count($anni) - 1] : (string) ($anni[0] ?? '');

        return $spese->count() === 1
            ? 'C\'è una spesa dei lavori del ' . $ultima . ' (' . self::euro($totale) . ') dopo il giorno scelto: con questo giorno si conguaglia ' . $dove . '.'
            : 'Ci sono ' . $spese->count() . ' spese dei lavori dopo il giorno scelto (' . self::euro($totale) . ' in tutto, l\'ultima del ' . $ultima . '): con questo giorno si conguagliano ' . $dove . '.';
    }

    /**
     * Gli acconti che restano nella gestione (la parte «per l'anno dopo» non conta): chiudere i lavori non li tocca, e la scelta si fa in «Approva il …» dell'esercizio
     * della fine. Chi non ha quote nella gestione può spostarli o rimborsarli subito dalla dashboard; chi ha quote li vede proposti allo scalo.
     *
     * @return list<array{titolo:string, frase:string}>
     */
    private static function accontiRimasti(Gestione $gestione, Esercizio $esercizio): array
    {
        $acconti = app(AccontiDellePersone::class);
        $condominioId = (int) $gestione->condominio_id;
        $saldi = $acconti->saldi($condominioId, null, (int) $gestione->id);
        if ($saldi === []) {
            return [];
        }
        $nomi = DB::table('anagrafiche')->whereIn('id', array_keys($saldi))->pluck('nome', 'id');
        $approva = 'Approva ' . AperturaDellEsercizio::detto($esercizio, 'il');
        $avvisi = [];
        foreach ($saldi as $aid => $perGestione) {
            $l = $perGestione[(int) $gestione->id] ?? null;
            $utile = $l === null ? 0 : (int) $l['saldo'] - (int) ($l['anno_dopo'] ?? 0);
            if ($utile <= 0) {
                continue;
            }
            $senza = $acconti->senzaQuote($condominioId, (int) $aid, (int) $gestione->id);
            $nome = (string) ($nomi[$aid] ?? '');
            $avvisi[] = ['nome' => $nome, 'titolo' => $senza ? 'Un acconto dove non ci sono quote' : 'Un acconto non scalato',
                'frase' => $nome . ' ha ' . self::euro($utile) . ' nella ' . FrasiObbligati::gestione($gestione->nome) . ($senza ? ', dove non ha millesimi.' : ', e nessuna rata l\'ha scalato.')
                    . ' Chiudere i lavori non lo tocca: ' . ($senza ? 'lo sposti o lo rimborsi dalla dashboard' : 'la prima emissione lo propone allo scalo')
                    . ', e se resta lo decidi in «' . $approva . '».'];
        }
        usort($avvisi, fn (array $a, array $b) => mb_strtolower($a['nome']) <=> mb_strtolower($b['nome']));

        return array_map(fn (array $a) => ['titolo' => $a['titolo'], 'frase' => $a['frase']], $avvisi);
    }

    /**
     * Che cosa dice la finestra «Riapri i lavori»: il rifiuto, o il conguaglio che non si propone più e dove era.
     *
     * @return array{nome: string, fine: ?string, rifiuto: ?string, rendiconto?: ?string, cifre?: ?array<string,mixed>, avvisi?: list<string>}
     */
    public static function anteprimaDellaRiapertura(Gestione $gestione): array
    {
        $chi = ['nome' => (string) $gestione->nome, 'fine' => $gestione->data_fine?->toDateString()];
        if (($rifiuto = self::rifiutoDellaRiapertura($gestione)) !== null) {
            return $chi + ['rifiuto' => $rifiuto];
        }
        $esercizio = self::esercizioDelGiorno($gestione, $gestione->data_fine->toDateString());
        $legata = $esercizio !== null && $esercizio->gestioni()->whereKey($gestione->id)->exists();
        $millesimi = DeliberaDellOpera::millesimi($gestione);
        $cambio = self::conLaFine($gestione, null, fn () => DeliberaDellOpera::fraseDelCambio($gestione, $millesimi));

        return $chi + ['rifiuto' => null, 'rendiconto' => $legata ? AperturaDellEsercizio::anno($esercizio) : null, 'cifre' => $legata ? self::cifre($gestione, $esercizio) : null,
            'avvisi' => $cambio === null ? [] : [$cambio]];
    }

    /** «Chiudi i lavori»: la fine scritta, e il periodo della gestione rifatto in ogni esercizio in cui sta. Chi chiama ha già controllato il rifiuto. */
    public static function chiudi(Gestione $gestione, string $giorno): void
    {
        DB::transaction(fn () => self::scriviLaFine($gestione, $giorno, registra: true));
    }

    /** «Riapri i lavori»: la fine tolta, e il periodo rifatto. Chi chiama ha già controllato il rifiuto. */
    public static function riapri(Gestione $gestione): void
    {
        DB::transaction(fn () => self::scriviLaFine($gestione, null, registra: true));
    }

    // --- Dentro -------------------------------------------------------------------------------------------------------------------------

    /** La fine e i periodi: con il registro delle modifiche per il clic, senza per l'anteprima, che si annulla. */
    private static function scriviLaFine(Gestione $gestione, ?string $fine, bool $registra): void
    {
        $gestione->data_fine = $fine;
        $registra ? $gestione->save() : $gestione->saveQuietly();
        $esercizi = Esercizio::query()->join('esercizio_gestione as eg', 'eg.esercizio_id', '=', 'esercizi.id')->where('eg.gestione_id', $gestione->id)
            ->get(['esercizi.*', 'eg.data_inizio as periodo_dal', 'eg.data_fine as periodo_al']);
        foreach ($esercizi as $esercizio) {
            // Un periodo vuoto (come lo lascia l'importatore) resta vuoto: chiudere i lavori non ne inventa uno.
            if ($esercizio->periodo_dal === null && $esercizio->periodo_al === null) {
                continue;
            }
            $periodo = CreazioneDellaGestione::periodoNellEsercizio($gestione, $esercizio);
            // Solo il periodo che cambia: un anno approvato con i lavori in corso tiene il suo, che è già tutto l'anno.
            if (self::giorno($periodo['data_inizio']) === self::giorno($esercizio->periodo_dal) && self::giorno($periodo['data_fine']) === self::giorno($esercizio->periodo_al)) {
                continue;
            }
            $scrivi = fn () => $esercizio->gestioni()->updateExistingPivot($gestione->id, $periodo);
            $registra ? RegistroModifiche::legame($gestione, 'esercizi', 'Esercizi', $scrivi) : $scrivi();
        }
    }

    /** La lettura con la fine data, annullata dopo: niente di scritto resta. */
    private static function conLaFine(Gestione $gestione, ?string $fine, \Closure $leggi): mixed
    {
        DB::beginTransaction();
        try {
            self::scriviLaFine($gestione, $fine, registra: false);

            return $leggi();
        } finally {
            DB::rollBack();
            $gestione->refresh();
        }
    }

    /**
     * Le cifre del conguaglio dei lavori nel rendiconto dell'esercizio: spesi (le spese divise e quelle personali), chiesti con le rate, il conguaglio, e
     * quante persone versano e quante hanno un credito. `non_calcolabile`: perché il conguaglio non si calcola (per esempio la delibera senza data).
     *
     * @return array{spesi: int, chiesti: int, conguaglio: int, versano: int, a_credito: int, non_disponibili: int, non_calcolabile: ?string}
     */
    private static function cifre(Gestione $gestione, Esercizio $esercizio): array
    {
        $letto = app(ConguaglioDelRendiconto::class)->leggi($esercizio);
        $g = $letto['gestioni'][$gestione->id] ?? null;
        $vuote = ['spesi' => 0, 'chiesti' => 0, 'conguaglio' => 0, 'versano' => 0, 'a_credito' => 0, 'non_disponibili' => 0];
        if ($g === null) {
            return $vuote + ['non_calcolabile' => 'La gestione non è nel rendiconto ' . AperturaDellEsercizio::anno($esercizio) . '.'];
        }
        if (($g['non_calcolabile'] ?? null) !== null) {
            return $vuote + ['non_calcolabile' => (string) $g['non_calcolabile']];
        }
        $t = $g['totali'] ?? [];
        $perPersona = [];
        foreach ($letto['persone'][$gestione->id] ?? [] as $aid => $perUnita) {
            foreach ($perUnita as $riga) {
                if (($riga['conguaglio'] ?? null) !== null) {
                    $perPersona[$aid] = ($perPersona[$aid] ?? 0) + (int) $riga['conguaglio'];
                }
            }
        }

        return ['spesi' => (int) ($t['a'] ?? 0) + (int) ($t['personali'] ?? 0), 'chiesti' => (int) ($t['b'] ?? 0), 'conguaglio' => (int) ($t['conguaglio'] ?? 0),
            'versano' => count(array_filter($perPersona, fn (int $c) => $c > 0)), 'a_credito' => count(array_filter($perPersona, fn (int $c) => $c < 0)),
            'non_disponibili' => (int) ($t['non_disponibili'] ?? 0), 'non_calcolabile' => null];
    }

    /** @return list<string> le fatture dei lavori ancora da pagare e le rate dei piani non ancora emesse: non fermano, si sanno. */
    private static function avvisi(Gestione $gestione): array
    {
        $avvisi = [];
        $fatture = FatturaPassiva::query()->where('condominio_id', $gestione->condominio_id)->conResiduo()
            ->where(fn ($q) => FatturaPassiva::dellaGestione($q, (int) $gestione->id))->with('fornitore')->get()->filter(fn (FatturaPassiva $f) => $f->residuo > 0)->values();
        if ($fatture->isNotEmpty()) {
            $residuo = (int) $fatture->sum(fn (FatturaPassiva $f) => $f->residuo);
            $fornitore = $fatture->count() === 1 ? trim((string) ($fatture[0]->fornitore?->ragione_sociale ?? '')) : '';
            $avvisi[] = ($fatture->count() === 1 ? '1 fattura dei lavori è ancora da pagare' : $fatture->count() . ' fatture dei lavori sono ancora da pagare') . ', '
                . self::euro($residuo) . ($fornitore === '' ? '' : ' di ' . $fornitore) . ': il conguaglio ' . ($fatture->count() === 1 ? 'la conta lo stesso, perché è una spesa' : 'le conta lo stesso, perché sono spese') . ' dei lavori.';
        }
        $piani = DB::table('piani_rate')->where('gestione_id', $gestione->id)->where('stato', 'approvato')->orderBy('id')->get(['id', 'nome']);
        foreach ($piani as $p) {
            $rate = DB::table('rate')->where('piano_rate_id', $p->id)->where('numero_rata', '>', 0);
            $tutte = (clone $rate)->count();
            $emesse = (clone $rate)->whereExists(\App\Models\Gestionale\Rata::aGiornale())->count();
            if ($tutte > 0 && $emesse < $tutte) {
                $avvisi[] = 'Del piano «' . $p->nome . '» ' . ($emesse === 1 ? 'è stata emessa 1 rata' : 'sono state emesse ' . $emesse . ' rate') . ' su ' . $tutte . '.';
            }
        }

        return $avvisi;
    }

    /** L'esercizio del condominio che contiene il giorno. */
    private static function esercizioDelGiorno(Gestione $gestione, string $giorno): ?Esercizio
    {
        return Esercizio::query()->where('condominio_id', $gestione->condominio_id)->whereDate('data_inizio', '<=', $giorno)->whereDate('data_fine', '>=', $giorno)
            ->orderBy('data_inizio')->first();
    }

    private static function giorno(mixed $data): ?string
    {
        return $data === null || $data === '' ? null : substr($data instanceof \DateTimeInterface ? $data->format('Y-m-d') : (string) $data, 0, 10);
    }

    private static function data(mixed $data): string
    {
        return implode('/', array_reverse(explode('-', (string) self::giorno($data))));
    }

    private static function euro(int $centesimi): string
    {
        return '€ ' . number_format($centesimi / 100, 2, ',', '.');
    }
}
