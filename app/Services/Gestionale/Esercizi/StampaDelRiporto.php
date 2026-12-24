<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Actions\PianoRate\GenerateSaldiAction;
use App\Enums\RuoloAnagraficaImmobile;
use App\Helpers\DateHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Saldo;
use App\Services\Gestionale\VersioniDelRendiconto;
use App\Services\PDF\GruppoCarta;
use App\Services\PDF\PdfService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * La «Stampa del riporto»: che cosa passa dall'esercizio approvato al nuovo, una pagina per condòmino, scritta per chi la riceve (decisione 1263).
 *
 * Le cifre sono quelle che il riporto ha scritto: la riga della chiusura (`righe['persone']`) e il saldo che ne è nato (`saldi.chiusura_id`). Il conguaglio
 * di ogni riga si spiega con la versione approvata dall'assemblea ({@see VersioniDelRendiconto::dellaVersione()}): le spese, le spese personali, le rate,
 * il conguaglio. Il «Passa nel nuovo esercizio» è il `saldo_iniziale` scritto, e una prova lo confronta, persona per persona, con il conguaglio per persona.
 *
 * La rata e la scadenza si dicono solo quando un piano ha già preso il saldo (`saldi.piano_rate_id`) e la rata che lo porta si trova nelle sue quote;
 * altrimenti la pagina dice «con le rate del nuovo anno», e non inventa una rata. Le rate emesse e non pagate che restano sul loro piano (la scelta «Restano
 * sulle rate», o un accordo di rientro che le tiene) sono lette dal giornale delle rate di oggi, non dalla riga della chiusura.
 *
 * Tre porte, usate anche dall'invio per email:
 * - {@see persone()}: gli id delle anagrafiche di un filtro, in ordine di nome;
 * - {@see dati()}: ciò che legge la vista, una voce per persona;
 * - {@see pdf()}: i byte del PDF, una pagina per persona.
 */
final class StampaDelRiporto
{
    public const VISTA = 'pdf.gestionale.stampa_riporto';

    public const TITOLO = 'Stampa del riporto';

    /** Chi riceve una pagina: chi ha qualcosa che passa o una rata dell'anno ancora da pagare (di partenza), tutti, a debito, a credito. */
    public const CHI = ['con_riporto', 'tutte', 'a_debito', 'a_credito'];

    /**
     * Gli id delle anagrafiche di un filtro, in ordine di nome. `a_debito` e `a_credito` guardano ciò che la persona deve in tutto: quello che passa e quello che
     * resta da pagare sulle rate dell'anno approvato.
     *
     * @return list<int>
     */
    public static function persone(ChiusuraEsercizio $c, string $chi = 'con_riporto'): array
    {
        return self::scelte(self::costruisci($c)['voci'], $chi);
    }

    /**
     * Gli id di ognuna delle quattro scelte ({@see CHI}), da una lettura sola: per l'invio, che le conta tutte.
     *
     * @return array<string, list<int>>
     */
    public static function tutteLeScelte(ChiusuraEsercizio $c): array
    {
        $voci = self::costruisci($c)['voci'];

        return array_combine(self::CHI, array_map(fn (string $chi) => self::scelte($voci, $chi), self::CHI));
    }

    /**
     * @param array<int, array<string,mixed>> $voci
     * @return list<int>
     */
    private static function scelte(array $voci, string $chi): array
    {
        $scelte = array_filter($voci, fn (array $v) => match ($chi) {
            'tutte' => true,
            // Il conguaglio già scritto a mano nel nuovo esercizio (Coda 1227) la persona lo deve, anche se la chiusura non porta niente.
            'a_debito' => $v['passa'] + $v['gia_scritto'] + $v['restano_cents'] - $v['credito_cents'] > 0,
            'a_credito' => $v['passa'] + $v['gia_scritto'] + $v['restano_cents'] - $v['credito_cents'] < 0,
            default => $v['passa'] !== 0 || $v['gia_scritto'] !== 0 || $v['restano_cents'] !== 0 || $v['credito_cents'] !== 0 || ($v['acconto_dopo'] ?? null) !== null || ($v['acconto_resta'] ?? null) !== null,
        });

        return array_values(array_map(fn (array $v) => (int) $v['anagrafica_id'], $scelte));
    }

    /**
     * Ciò che legge la vista, una voce per persona nell'ordine dato (un id che non è fra i condòmini della chiusura non c'è).
     *
     * @param  list<int>  $persone
     * @return list<array<string,mixed>>
     */
    public static function dati(ChiusuraEsercizio $c, array $persone): array
    {
        return self::scegli(self::costruisci($c)['voci'], $persone);
    }

    /**
     * I byte del PDF: una pagina per persona, con le cifre e la rata di adesso. `$alla` è il giorno della stampa (adesso, se non c'è).
     *
     * @param  list<int>  $persone
     */
    public static function pdf(ChiusuraEsercizio $c, array $persone, ?CarbonInterface $alla = null): string
    {
        $x = self::costruisci($c);

        return self::genera($x, self::scegli($x['voci'], $persone), $alla ?? DateHelper::adessoUtente());
    }

    /**
     * Un PDF per ognuna delle persone, di una pagina sola, da una lettura sola: per l'invio, dove ogni persona riceve il suo e mai quello di un'altra.
     * Chi non è fra i condòmini della chiusura non c'è.
     *
     * @param  list<int>  $persone
     * @return array<int, string>  i byte, per id dell'anagrafica
     */
    public static function pdfDiOgnuna(ChiusuraEsercizio $c, array $persone, ?CarbonInterface $alla = null): array
    {
        $x = self::costruisci($c);
        $alla ??= DateHelper::adessoUtente();
        $esito = [];
        foreach (self::scegli($x['voci'], $persone) as $voce) {
            $esito[(int) $voce['anagrafica_id']] = self::genera($x, [$voce], $alla);
        }

        return $esito;
    }

    /**
     * @param array<string,mixed> $x  la lettura di {@see costruisci()}
     * @param list<array<string,mixed>> $voci
     */
    private static function genera(array $x, array $voci, CarbonInterface $alla): string
    {
        $mpdf = app(PdfService::class)->generate(self::VISTA, [
            'condominio' => $x['condominio'], 'esercizio' => $x['esercizio'], 'titoloStampa' => self::TITOLO, 'alla' => $x['esercizio']->data_fine->format('Y-m-d'),
            'data_emissione_stampe' => $alla, 'contesto' => $x['contesto'], 'persone' => $voci, 'gruppo_carta' => GruppoCarta::PER_LA_PERSONA,
        ], \App\Http\Controllers\Gestionale\Movimenti\RendicontoConguaglioController::OPZIONI_FOGLIO);

        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    /** @param array<int, array<string,mixed>> $voci @param list<int> $persone @return list<array<string,mixed>> */
    private static function scegli(array $voci, array $persone): array
    {
        $esito = [];
        foreach (array_values(array_unique(array_map('intval', $persone))) as $id) {
            if (isset($voci[$id])) {
                $esito[] = $voci[$id];
            }
        }

        return $esito;
    }

    // --- La lettura ------------------------------------------------------------------------------------------------------------------------

    /**
     * Tutto ciò che serve a una stampa: il condominio, i due esercizi, la frase comune e la voce di ogni persona (per id, in ordine di nome).
     *
     * @return array{condominio: Condominio, esercizio: Esercizio, contesto: array<string,mixed>, voci: array<int, array<string,mixed>>}
     */
    private static function costruisci(ChiusuraEsercizio $c): array
    {
        $esercizio = $c->esercizio;
        $condominio = Condominio::findOrFail($c->condominio_id);
        $nuovo = $c->nuovoEsercizio ?? Esercizio::apertoPiuRecente((int) $c->condominio_id);
        $versione = $c->versione_id === null ? null : RendicontoVersione::find($c->versione_id);
        $letta = $versione === null ? null : VersioniDelRendiconto::dellaVersione($versione);
        $vecchio = AperturaDellEsercizio::detto($esercizio, 'del');
        $nelNuovo = $nuovo === null ? 'nel nuovo esercizio' : AperturaDellEsercizio::detto($nuovo, 'nel');
        $delNuovo = $nuovo === null ? 'del nuovo esercizio' : AperturaDellEsercizio::detto($nuovo, 'del');
        $approvata = $letta === null ? null : $letta['data_delibera'];
        $oggi = DateHelper::oggiUtente();
        $giorno = fn (?string $d) => $d === null ? '' : CarbonImmutable::parse(substr($d, 0, 10))->format('d/m/Y');

        // Le righe del riporto, per persona; quelle della versione, per gestione, persona e unità.
        $riporto = [];
        foreach ((array) ($c->righe['persone'] ?? []) as $r) {
            $riporto[(int) $r['anagrafica_id']][] = $r;
        }
        $dellaVersione = [];
        $altre = [];
        foreach ($letta['conguaglio']['righe'] ?? [] as $r) {
            $dellaVersione[(int) $r['gestione_id'] . '|' . (int) $r['anagrafica_id'] . '|' . (int) $r['immobile_id']] = $r;
        }
        foreach ($letta['conguaglio']['da_altre_gestioni'] ?? [] as $r) {
            $altre[(int) $r['anagrafica_id']] = true;
        }
        // L'inquilino senza rate a cui il condominio chiede la sua parte («All'inquilino», «Due importi»): nella versione la parte sta sulla riga del proprietario,
        // nel riporto passa all'inquilino. Le due pagine lo dicono, perché le cifre di ognuna tornino.
        // Una parte può essere un credito (una nota di credito più grande delle spese): allora le parole sono altre (Coda 1220). Il segno è quello della versione; una
        // versione di prima della 1.13.0-beta.3 non ce l'ha, e lo dice la riga dell'inquilino.
        $parti = [];
        foreach ($letta['conguaglio']['gestioni'] ?? [] as $g) {
            foreach ((array) ($g['conduttori_senza_rate'] ?? []) as $x) {
                $parti[(int) $g['gestione_id'] . '|' . (int) $x['immobile_id'] . '|' . (int) $x['anagrafica_id']] = (int) array_sum((array) $x['voci']);
            }
        }
        foreach ($c->righe['persone'] ?? [] as $r) {
            $parti[(int) $r['gestione_id'] . '|' . (int) $r['immobile_id'] . '|' . (int) $r['anagrafica_id']] ??= (int) $r['conguaglio'];
        }
        $inquilini = [];
        foreach ((array) ($c->scelte['inquilini'] ?? []) as $i) {
            if (in_array($i['scelta'] ?? null, ['inquilino', 'due_importi'], true)) {
                $k = (int) $i['gestione_id'] . '|' . (int) $i['immobile_id'];
                $inquilini[$k] = ['inquilino' => (int) $i['anagrafica_id'], 'scelta' => (string) $i['scelta'], 'credito' => ($parti[$k . '|' . (int) $i['anagrafica_id']] ?? 0) < 0];
            }
        }
        $nomiDellaVersione = [];
        foreach ($letta['conguaglio']['righe'] ?? [] as $r) {
            $nomiDellaVersione[(int) $r['gestione_id'] . '|' . (int) $r['immobile_id']][(int) $r['anagrafica_id']] = (string) $r['nome'];
        }

        $restano = self::rateRimaste((int) $esercizio->id);
        $crediti = self::creditiRimasti((int) $esercizio->id);
        $portate = self::rateEmesseAcuiLaChiusuraHaTolto((int) $c->id);
        // L'acconto che la persona ha versato in questo esercizio per le rate del nuovo (tappa 7, decisione 1352 (2)): una riga sua, che non è nel riporto.
        $accontiDopo = self::accontiPerLEsercizioDopo($c, (int) $esercizio->id);
        // L'acconto che la chiusura ha passato all'ordinaria nuova («Resta un acconto», Coda 1078): non è nel riporto, ma la persona lo ritrova, e la pagina lo dice.
        $accontiResta = self::accontiRimasti($c);
        $ids = array_keys($riporto + $restano + $crediti + $accontiDopo + $accontiResta + array_fill_keys(array_map(fn (array $r) => (int) $r['anagrafica_id'], $letta['conguaglio']['righe'] ?? []), true) + $altre);
        $anagrafiche = $ids === [] ? collect() : Anagrafica::whereIn('id', $ids)->get(['id', 'nome', 'indirizzo'])->keyBy('id');
        $unita = [];
        foreach ($riporto as $righe) {
            foreach ($righe as $r) {
                $unita[(int) $r['immobile_id']] = true;
            }
        }
        $ruoli = self::ruoli($ids, array_keys($unita));
        $piani = self::pianiDeiSaldi($c);
        $altriSaldi = $nuovo === null || $ids === [] ? [] : self::altriSaldi($nuovo, $c, $ids);
        // I saldi scritti a mano che sono già il conguaglio (Coda 1227): vengono dall'anno chiuso, e la nota non dice il contrario.
        $giaScritti = array_flip(array_merge(...array_map(fn (array $r) => array_map('intval', array_column((array) ($r['gia_scritti'] ?? []), 'saldo_id')), array_values((array) ($c->righe['persone'] ?? [])))));
        // E le righe che una successione ha dato agli eredi leggendo uno di quei saldi: il conguaglio scritto a mano a nome di Sarti è arrivato a Dolci così.
        $dallaSuccessione = $giaScritti === [] ? [] : array_flip(\App\Models\Gestionale\Subentro::where('condominio_id', $c->condominio_id)->where('tipo_passaggio', 'successione')->get()
            ->filter(fn (\App\Models\Gestionale\Subentro $s) => array_intersect($s->fontiDellArretrato(), array_keys($giaScritti)) !== [])->flatMap(fn ($s) => $s->saldiDellArretrato())->all());

        $voci = [];
        foreach ($ids as $aid) {
            $nome = trim((string) ($anagrafiche[$aid]->nome ?? ''));
            $sezioni = [];
            $passa = 0;
            $conguaglio = 0;
            $nelSaldo = false;
            $righe = $riporto[$aid] ?? [];
            usort($righe, fn (array $a, array $b) => [(int) $a['immobile_id'], (int) $a['gestione_id']] <=> [(int) $b['immobile_id'], (int) $b['gestione_id']]);
            foreach ($righe as $r) {
                $v = $dellaVersione[(int) $r['gestione_id'] . '|' . $aid . '|' . (int) $r['immobile_id']] ?? null;
                $unitaGestione = (int) $r['gestione_id'] . '|' . (int) $r['immobile_id'];
                $inq = $inquilini[$unitaGestione] ?? null;
                $conInquilino = $inq === null ? null : ($inq['inquilino'] === $aid
                    ? ['ruolo' => 'inquilino', 'scelta' => $inq['scelta'], 'credito' => $inq['credito'], 'altro' => implode(', ', array_diff_key($nomiDellaVersione[$unitaGestione] ?? [], [$aid => true]))]
                    : ['ruolo' => 'proprietario', 'scelta' => $inq['scelta'], 'credito' => $inq['credito'], 'altro' => trim((string) ($anagrafiche[$inq['inquilino']]->nome ?? ''))]);
                $sezione = self::sezione($r, $v, $vecchio, $nelNuovo, $portate, $giorno, $oggi, $conInquilino);
                $sezione['ruolo'] = $ruoli[$aid][(int) $r['immobile_id']] ?? null;
                $sezioni[] = $sezione;
                $passa += (int) $r['totale'];
                $conguaglio += (int) $r['conguaglio'];
                $nelSaldo = $nelSaldo || (int) $r['mai_emesse'] !== 0 || (int) $r['non_pagate'] !== 0;
            }
            $rimaste = $restano[$aid] ?? [];
            $restanoTotale = (int) array_sum(array_column($rimaste, 'residuo'));
            $suoiCrediti = $crediti[$aid] ?? [];
            $creditoTotale = (int) array_sum(array_column($suoiCrediti, 'credito'));
            $conPiano = $piani[$aid] ?? null;

            $nelNuovoRighe = [];
            $altri = $altriSaldi[$aid] ?? [];
            if ($altri !== []) {
                $nelNuovoRighe[] = ['testo' => ucfirst(AperturaDellEsercizio::detto($esercizio, 'dal')) . ', qui sopra', 'importo' => $passa, 'tipo' => 'riga'];
                foreach ($altri as $a) {
                    $nelNuovoRighe[] = ['testo' => $a['descrizione'], 'nota' => match (true) {
                        isset($giaScritti[$a['id']]) => 'è già il conguaglio ' . $vecchio . ', scritto a mano',
                        isset($dallaSuccessione[$a['id']]) => 'comprende il conguaglio ' . $vecchio . ', scritto a mano e passato con la successione',
                        // Il saldo del defunto era già in una rata emessa, e la successione l'ha letto da lì: la riga lo può comprendere, e la nota non dice il contrario.
                        $a['del_passaggio'] && array_sum(array_column($righe, 'gia_scritto')) !== 0 => 'viene dal passaggio, resta com\'è',
                        default => 'non viene ' . AperturaDellEsercizio::detto($esercizio, 'dal') . ', resta com\'è',
                    }, 'importo' => $a['importo'], 'tipo' => 'riga'];
                }
            }

            $voci[$aid] = [
                'anagrafica_id' => $aid, 'nome' => $nome, 'indirizzo' => trim((string) ($anagrafiche[$aid]->indirizzo ?? '')),
                'passa' => $passa, 'conguaglio' => $conguaglio, 'restano_cents' => $restanoTotale, 'credito_cents' => $creditoTotale, 'gia_scritto' => (int) array_sum(array_column($righe, 'gia_scritto')),
                'da_dove' => ['rendiconto' => AperturaDellEsercizio::anno($esercizio), 'approvato_il' => $approvata === null ? null : $giorno($approvata)],
                'quando' => $passa === 0 ? null : self::quando($passa, $conPiano, $nelNuovo, $giorno),
                'sezioni' => $sezioni,
                'restano' => $rimaste === [] ? null : self::fraseDelleRimaste($rimaste, $vecchio, $passa, $restanoTotale, $creditoTotale, $giorno, $oggi),
                'credito' => $suoiCrediti === [] ? null : self::fraseDelCredito($suoiCrediti, $vecchio, $nelNuovo, $passa + $restanoTotale, $creditoTotale),
                'nel_nuovo' => $altri === [] ? null : ['righe' => $nelNuovoRighe, 'parte_da' => $passa + (int) array_sum(array_column($altri, 'importo')), 'nel' => $nelNuovo],
                'acconto_dopo' => isset($accontiDopo[$aid]) ? ['importo' => $accontiDopo[$aid], 'etichetta' => 'Acconto per ' . self::perIlNuovo($nuovo),
                    'testo' => 'Acconto per ' . self::perIlNuovo($nuovo) . ': ' . \App\Helpers\MoneyHelper::format($accontiDopo[$aid])] : null,
                'acconto_resta' => isset($accontiResta[$aid]) ? ['importo' => $accontiResta[$aid]['importo'], 'etichetta' => 'Acconto rimasto ' . $nelNuovo,
                    'testo' => 'Acconto rimasto ' . $nelNuovo . ': ' . \App\Helpers\MoneyHelper::format($accontiResta[$aid]['importo']) . ', portato dalla ' . implode(' e dalla ', $accontiResta[$aid]['gestioni'])] : null,
                'nessuna' => $passa === 0 && $sezioni === [] && $rimaste === [] && $suoiCrediti === [] && ! isset($accontiDopo[$aid]) && ! isset($accontiResta[$aid]),
                'come_leggere' => self::comeLeggere($vecchio, $nelNuovo, $nelSaldo, $rimaste !== []),
                'in_fondo' => self::inFondo($passa, $conPiano, $nelNuovo, $giorno),
            ];
        }
        uasort($voci, fn (array $a, array $b) => [mb_strtolower($a['nome']), $a['anagrafica_id']] <=> [mb_strtolower($b['nome']), $b['anagrafica_id']]);

        return ['condominio' => $condominio, 'esercizio' => $esercizio, 'voci' => $voci, 'contesto' => [
            'titolo' => 'Che cosa passa ' . $nelNuovo,
            'sotto' => ($approvata === null ? 'Il rendiconto ' . $vecchio . ' è approvato.' : 'L\'assemblea del ' . $giorno($approvata) . ' ha approvato il rendiconto ' . trim(AperturaDellEsercizio::anno($esercizio)) . '.')
                . ' Ciò che resta ' . $vecchio . ' passa ' . $nelNuovo . ', con l\'anno da cui viene.',
            'nel_nuovo' => $nelNuovo, 'del_nuovo' => $delNuovo, 'del_vecchio' => $vecchio, 'dal_vecchio' => AperturaDellEsercizio::detto($esercizio, 'dal'), 'anno_vecchio' => AggancioDellaGestione::anni($esercizio),
        ]];
    }

    /**
     * Gli acconti per le rate del nuovo esercizio che le persone hanno versato nell'esercizio che si chiude, in centesimi, per persona: sommati sulle gestioni.
     * Non sono un debito né un credito del conguaglio e non passano nei saldi del nuovo: restano acconti, e la prima rata del nuovo li propone allo scalo.
     *
     * @return array<int, int>
     */
    private static function accontiPerLEsercizioDopo(ChiusuraEsercizio $c, int $esercizioId): array
    {
        $esito = [];
        foreach (app(\App\Services\Gestionale\AccontiDellePersone::class)->perLEsercizioDopo((int) $c->condominio_id, null, null, $esercizioId) as $persona => $perGestione) {
            foreach ($perGestione as $l) {
                if ($l['esercizio_id'] === $esercizioId) {
                    $esito[(int) $persona] = ($esito[(int) $persona] ?? 0) + $l['saldo'];
                }
            }
        }

        return $esito;
    }

    /**
     * Gli acconti che la chiusura ha lasciato come acconti, nell'ordinaria nuova, per persona: la somma e le gestioni da cui vengono.
     *
     * @return array<int, array{importo:int, gestioni:list<string>}>
     */
    private static function accontiRimasti(ChiusuraEsercizio $c): array
    {
        $esito = [];
        foreach ((array) ($c->righe['acconti'] ?? []) as $a) {
            if (($a['scelta'] ?? null) !== 'acconto' || (int) ($a['ordinaria']['id'] ?? 0) === (int) $a['gestione_id']) {
                continue;
            }
            $aid = (int) $a['anagrafica_id'];
            $esito[$aid]['importo'] = ($esito[$aid]['importo'] ?? 0) + (int) $a['importo'];
            $esito[$aid]['gestioni'][] = (string) $a['gestione'];
        }

        return $esito;
    }

    /** «il 2027» per il nuovo esercizio dentro un anno solare, «il Nome» per gli altri, «l'esercizio dopo» se non c'è ancora. */
    private static function perIlNuovo(?Esercizio $nuovo): string
    {
        if ($nuovo === null) {
            return 'l\'esercizio dopo';
        }

        return 'il ' . ($nuovo->data_inizio->format('Y') === $nuovo->data_fine->format('Y') ? $nuovo->data_inizio->format('Y') : (string) $nuovo->nome);
    }

    /**
     * Una unità e una gestione: le spese, le spese personali, le rate, il conguaglio approvato, ciò che si aggiunge e ciò che si toglie, e ciò che passa. Le
     * righe che non tornano con la riga del riporto non si inventano: se la versione non ha le cifre, la sezione parte dal conguaglio.
     *
     * @param  array<string,mixed>  $r  la riga della chiusura
     * @param  array<string,mixed>|null  $v  la riga della versione approvata
     * @param  array<string, list<array<string,mixed>>>  $portate  le rate emesse che la chiusura ha portato, per persona, unità e gestione
     * @return array{titolo:string, righe:list<array<string,mixed>>, passa:int}
     */
    /**
     * @param  array{ruolo: string, scelta: string, credito: bool, altro: string}|null  $inquilino  la scelta per l'inquilino senza rate sulla stessa unità e gestione: chi è
     *     questa persona («proprietario» o «inquilino»), se la parte dell'inquilino è un credito e il nome dell'altro
     */
    private static function sezione(array $r, ?array $v, string $vecchio, string $nelNuovo, array $portate, \Closure $giorno, string $oggi, ?array $inquilino = null): array
    {
        $righe = [];
        $anno = trim($vecchio);
        // Una successione registrata dopo la versione approvata: il conguaglio approvato resta quello votato, e il passaggio agli eredi è una riga sua.
        $diDefunti = (array) ($r['di_defunti'] ?? []);
        $approvato = (int) $r['conguaglio'] + (int) ($r['agli_eredi'] ?? 0) - (int) array_sum(array_column($diDefunti, 'importo'));
        if ($v !== null && ($v['b']['totale'] ?? null) !== null) {
            $spese = [['testo' => 'Le sue spese ' . $vecchio . ', dal rendiconto approvato', 'importo' => (int) $v['a'], 'tipo' => 'riga']];
            if ((int) ($v['personali'] ?? 0) !== 0) {
                $spese[] = ['testo' => '+ Le sue spese personali non ancora chieste', 'importo' => (int) $v['personali'], 'tipo' => 'riga'];
            }
            // Il conguaglio del riporto è quello della versione, meno la parte che il condominio chiede all'inquilino.
            $allInquilino = (int) $v['a'] + (int) ($v['personali'] ?? 0) - (int) $v['b']['totale'] - $approvato;
            // Il segno sta nel testo e l'importo è sempre positivo: un condòmino legge «− € 90,00», mai «− − € 90,00».
            $concordato = ($inquilino['scelta'] ?? null) === 'due_importi' ? ', come concordato' : '';
            $credito = $inquilino['credito'] ?? false;
            if ($allInquilino !== 0 && ($inquilino['ruolo'] ?? null) === 'proprietario') {
                $di = $inquilino['altro'] . ' (inquilino)';
                $spese[] = ['testo' => match (true) {
                    $allInquilino > 0 && ! $credito => '− La parte di ' . $di . ', chiesta direttamente all\'inquilino',
                    $allInquilino > 0 => '− La parte del credito di ' . $di . ' compresa nel suo saldo',
                    $credito => '+ Il credito di ' . $di . ', passato direttamente all\'inquilino',
                    default => '+ La parte di ' . $di . ' che resta a suo carico',
                } . $concordato, 'importo' => abs($allInquilino), 'tipo' => 'riga'];
                $allInquilino = 0;
            } elseif ($allInquilino !== 0 && ($inquilino['ruolo'] ?? null) === 'inquilino') {
                // L'inquilino con una riga sua nella versione (una spesa solo sua) e la parte che stava sulla riga del proprietario, o che torna a lui.
                $di = $inquilino['altro'] === '' ? '' : ' ' . $inquilino['altro'];
                $stava = $di === '' ? null : ', che nel rendiconto stava sulla riga di' . $di;
                $spese[] = ['testo' => match (true) {
                    $allInquilino < 0 && ! $credito => '+ La sua parte' . ($stava ?? ' chiesta dal condominio'),
                    $allInquilino < 0 => '+ La parte del suo credito che resta al proprietario' . $di,
                    $credito => '− Il suo credito' . ($stava ?? ''),
                    default => '− La parte che resta al proprietario' . $di,
                } . $concordato, 'importo' => abs($allInquilino), 'tipo' => 'riga'];
                $allInquilino = 0;
            }
            $spese[] = ['testo' => '− Le rate ' . $vecchio, 'importo' => (int) $v['b']['totale'], 'tipo' => 'riga'];
            // Le righe che non portano al conguaglio non si stampano: un condòmino deve poter rifare il conto.
            if ($allInquilino === 0) {
                $righe = $spese;
            }
        } elseif (($inquilino['ruolo'] ?? null) === 'inquilino') {
            $credito = $inquilino['credito'];
            $righe[] = ['testo' => ($credito ? 'Il suo credito sulle spese ' : 'La sua parte delle spese ') . $vecchio
                . ($inquilino['scelta'] === 'due_importi' ? ', concordat' . ($credito ? 'o' : 'a') . ' con il proprietario' : ', dal rendiconto approvato'),
                'importo' => (int) $r['conguaglio'], 'tipo' => 'riga'];
            $righe[] = ['testo' => '− Le rate ' . $vecchio . ' a suo nome', 'nota' => $inquilino['altro'] === '' ? null : 'le rate erano a nome di ' . $inquilino['altro'], 'importo' => 0, 'tipo' => 'riga'];
        }
        if ($approvato !== 0 || $diDefunti === []) {
            $righe[] = ['testo' => '= Conguaglio approvato', 'importo' => $approvato, 'tipo' => 'k', 'verbo' => true];
        }
        if ((int) ($r['agli_eredi'] ?? 0) !== 0) {
            $righe[] = ['testo' => (int) $r['agli_eredi'] > 0 ? '− Passa agli eredi con l\'arretrato' : '+ Credito passato agli eredi con l\'arretrato', 'importo' => abs((int) $r['agli_eredi']), 'tipo' => 'riga'];
        }
        foreach ($diDefunti as $x) {
            $righe[] = ['testo' => (int) $x['importo'] > 0 ? '+ Conguaglio approvato di ' . $x['nome'] . ', passato agli eredi' : '− Credito di ' . $x['nome'] . ', passato agli eredi', 'importo' => abs((int) $x['importo']), 'tipo' => 'riga'];
        }
        if ((int) $r['mai_emesse'] !== 0) {
            $righe[] = ['testo' => '+ Rate ' . $vecchio . ' mai chieste', 'importo' => (int) $r['mai_emesse'], 'tipo' => 'riga'];
        }
        $dagli = (int) array_sum(array_column((array) $r['di_inquilini'], 'importo'));
        $proprie = (int) $r['non_pagate'] - $dagli;
        if ($proprie !== 0) {
            $chiave = (int) $r['anagrafica_id'] . '|' . (int) $r['immobile_id'] . '|' . (int) $r['gestione_id'];
            $elenco = $portate[$chiave] ?? [];
            if ($elenco !== [] && (int) array_sum(array_column($elenco, 'importo')) === $proprie) {
                foreach ($elenco as $q) {
                    $quando = $q['scadenza'] === null ? '' : ($q['scadenza'] < $oggi ? ', scaduta il ' : ', in scadenza il ') . $giorno($q['scadenza']);
                    $righe[] = ['testo' => '+ Rata ' . $q['numero'] . ' ' . $vecchio . $quando . ', non pagata', 'importo' => (int) $q['importo'], 'tipo' => 'riga'];
                }
            } else {
                $righe[] = ['testo' => '+ Rate ' . $vecchio . ' non pagate', 'importo' => $proprie, 'tipo' => 'riga'];
            }
        }
        foreach ((array) $r['di_inquilini'] as $x) {
            $righe[] = ['testo' => '+ Rate ' . $vecchio . ' non pagate di ' . $x['nome'], 'importo' => (int) $x['importo'], 'tipo' => 'riga'];
        }
        if ((int) $r['chiesto_dopo'] !== 0) {
            $righe[] = ['testo' => ((int) $r['chiesto_dopo'] > 0 ? '− Chiesto dopo la versione approvata' : '+ Non più chiesto dopo la versione approvata'), 'importo' => abs((int) $r['chiesto_dopo']), 'tipo' => 'riga'];
        }
        if ((int) $r['gia_portate'] !== 0) {
            $righe[] = ['testo' => ((int) $r['gia_portate'] > 0 ? '− Già portato con un altro esercizio' : '+ Già portato con un altro esercizio, in meno'), 'importo' => abs((int) $r['gia_portate']), 'tipo' => 'riga'];
        }
        if ((int) ($r['acconto'] ?? 0) !== 0) {
            // Un acconto che resta nella gestione che finisce e che la persona ha scelto di portare nel conguaglio: un credito, che il saldo conta con il segno meno.
            $righe[] = ['testo' => '− Acconto versato, passato nel saldo a credito', 'importo' => abs((int) $r['acconto']), 'tipo' => 'riga'];
        }
        if ((int) ($r['gia_scritto'] ?? 0) !== 0) {
            // Coda 1227: il saldo scritto a mano prima dell'approvazione è già questo conguaglio, e qui passa la differenza.
            $righe[] = ['testo' => ((int) $r['gia_scritto'] > 0 ? '− Già scritto a mano ' : '+ Credito già scritto a mano ') . $nelNuovo, 'importo' => abs((int) $r['gia_scritto']), 'tipo' => 'riga'];
        }
        // Coda 1057: le unità della stessa persona compensate. Il conguaglio approvato resta quello votato; la compensazione è una riga sua, con il segno nel testo.
        foreach ((array) ($r['compensato_con'] ?? []) as $x) {
            $chi = $x['fra'] ? ' (' . $x['unita'] . ')' : '';
            $righe[] = ['testo' => (int) $x['importo'] > 0
                ? '+ Passato ' . ($x['fra'] ? CompensazioneDelleUnita::con('a', (string) $x['gestione'], true) : CompensazioneDelleUnita::con('a', (string) $x['unita'])) . $chi
                : '− Credito ' . ($x['fra'] ? CompensazioneDelleUnita::con('di', (string) $x['gestione'], true) : CompensazioneDelleUnita::con('di', (string) $x['unita'])) . $chi,
                'importo' => abs((int) $x['importo']), 'tipo' => 'riga'];
        }
        $righe[] = ['testo' => '= Passa ' . $nelNuovo, 'importo' => (int) $r['totale'], 'tipo' => 'tot', 'verbo' => true];

        return ['titolo' => trim((string) $r['unita'] . ' · ' . (string) $r['gestione'], ' ·'), 'righe' => $righe, 'passa' => (int) $r['totale']];
    }

    /** Quando si versa o si usa ciò che passa: la rata e la scadenza del piano che ha preso il saldo, o «con le rate del nuovo anno». */
    private static function quando(int $passa, ?array $piano, string $nelNuovo, \Closure $giorno): array
    {
        $etichetta = $passa > 0 ? 'Quando si versa' : 'Quando si usa';
        if ($piano === null) {
            return ['etichetta' => $etichetta, 'valore' => 'con le rate ' . self::delloStesso($nelNuovo), 'sotto' => null];
        }
        $rata = $piano['numero'] === 0 ? 'rata iniziale' : 'rata ' . $piano['numero'];

        return $piano['molte']
            ? ['etichetta' => $etichetta, 'valore' => $piano['scadenza'] === null ? 'con le rate del piano' : 'dal ' . $giorno($piano['scadenza']), 'sotto' => 'divisa nelle rate del piano «' . $piano['nome'] . '»']
            : ['etichetta' => $etichetta, 'valore' => $piano['scadenza'] === null ? 'con la ' . $rata : 'entro il ' . $giorno($piano['scadenza']), 'sotto' => $rata . ' del piano «' . $piano['nome'] . '»'];
    }

    /** «nel 2027» diventa «del 2027» (per «con le rate del 2027»). */
    private static function delloStesso(string $nelNuovo): string
    {
        return preg_replace('/^nell\'/u', 'dell\'', preg_replace('/^nel /u', 'del ', $nelNuovo)) ?? $nelNuovo;
    }

    /** L'ultima riga del foglio: con quale rata le sarà chiesto, o scalato. */
    private static function inFondo(int $passa, ?array $piano, string $nelNuovo, \Closure $giorno): ?string
    {
        if ($passa === 0) {
            return null;
        }
        $chiesto = $passa > 0 ? 'Le sarà chiesto' : 'Le sarà scalato';
        if ($piano === null) {
            return $chiesto . ($passa > 0 ? ' con una rata ' : ' da una rata ') . self::delloStesso($nelNuovo) . ': lo studio le dirà quale.';
        }
        $prep = $passa > 0 ? 'con' : 'dalla';
        if ($piano['molte']) {
            return $chiesto . ($passa > 0 ? ' con le rate' : ' dalle rate') . ' del piano «' . $piano['nome'] . '»' . ($piano['scadenza'] === null ? '' : ', dal ' . $giorno($piano['scadenza'])) . '.';
        }

        return $chiesto . ' ' . $prep . ' ' . ($piano['numero'] === 0 ? 'rata iniziale' : 'rata ' . $piano['numero']) . ' del piano «' . $piano['nome'] . '»'
            . ($piano['scadenza'] === null ? '' : ', entro il ' . $giorno($piano['scadenza'])) . '. Le rate ' . self::delloStesso($nelNuovo) . ' si versano come sempre.';
    }

    /**
     * «Resta da pagare sul piano del 2026: rata 4, scaduta il 30/11/2026, € 200,00. In tutto deve ancora € 300,00.» Con un credito rimasto su una rata il totale
     * lo dice la frase del credito, che viene dopo ({@see fraseDelCredito}).
     *
     * @param  list<array{numero:int, scadenza:?string, residuo:int}>  $rimaste
     * @return array{frase:string, totale:int, in_tutto:?int}
     */
    private static function fraseDelleRimaste(array $rimaste, string $vecchio, int $passa, int $totale, int $credito, \Closure $giorno, string $oggi): array
    {
        $dette = array_map(function (array $q) use ($giorno, $oggi) {
            $quando = $q['scadenza'] === null ? '' : ($q['scadenza'] < $oggi ? ', scaduta il ' : ', in scadenza il ') . $giorno($q['scadenza']);

            return 'rata ' . $q['numero'] . $quando . ', ' . ApprovazioneDellEsercizio::euro((int) $q['residuo']);
        }, $rimaste);
        $inTutto = $passa + $totale - $credito;

        return ['frase' => 'Resta da pagare sul piano ' . $vecchio . ': ' . implode('; ', $dette) . '.'
            . ($inTutto > 0 && $passa !== 0 && $credito === 0 ? ' In tutto deve ancora ' . ApprovazioneDellEsercizio::euro($inTutto) . '.' : ''), 'totale' => $totale, 'in_tutto' => $passa !== 0 ? $inTutto : null];
    }

    /**
     * «Ha ancora un credito di € 100,00 sulla rata 3 del 2026: non è in ciò che passa nel 2027. In tutto deve ancora € 200,00.» (Coda 1086): chi ha versato più di
     * una rata tiene lì la parte in più, e il saldo del nuovo anno non la conta.
     *
     * @param  list<array{numero:int, credito:int}>  $crediti
     */
    private static function fraseDelCredito(array $crediti, string $vecchio, string $nelNuovo, int $deve, int $totale): string
    {
        $numeri = array_values(array_unique(array_column($crediti, 'numero')));
        sort($numeri);
        $ultima = array_pop($numeri);
        $rate = $numeri === [] ? 'sulla rata ' . $ultima : 'sulle rate ' . implode(', ', $numeri) . ' e ' . $ultima;
        $inTutto = $deve - $totale;

        return 'Ha ancora un credito di ' . ApprovazioneDellEsercizio::euro($totale) . ' ' . $rate . ' ' . $vecchio . ': non è in ciò che passa ' . $nelNuovo . '.'
            . match (true) {
                $deve === 0 => '',
                $inTutto > 0 => ' In tutto deve ancora ' . ApprovazioneDellEsercizio::euro($inTutto) . '.',
                $inTutto < 0 => ' In tutto ha un credito di ' . ApprovazioneDellEsercizio::euro(-$inTutto) . '.',
                default => ' In tutto è in pari.',
            };
    }

    private static function comeLeggere(string $vecchio, string $nelNuovo, bool $nelSaldo, bool $restano): string
    {
        $frase = 'Il conguaglio è la differenza fra la sua parte delle spese ' . $vecchio . ', approvata dall\'assemblea, e le rate ' . $vecchio . '.';
        if ($nelSaldo) {
            $frase .= ' Insieme alle rate ' . $vecchio . ' non pagate passa ' . $nelNuovo . ' come un saldo solo: le rate ' . $vecchio . ' qui sotto sono chiuse, non le saranno chieste una seconda volta.';
        }
        if ($restano) {
            $frase .= ' Le rate ' . $vecchio . ' non pagate che restano sul loro piano non sono nel saldo ' . self::delloStesso($nelNuovo) . ': si versano come sempre.';
        }

        return $frase;
    }

    // --- Le letture del giornale delle rate ---------------------------------------------------------------------------------------------------

    /**
     * Le rate emesse dell'esercizio ancora da pagare, per persona: restano sul loro piano, qualunque sia la scelta del clic.
     *
     * @return array<int, list<array{numero:int, scadenza:?string, residuo:int}>>
     */
    private static function rateRimaste(int $esercizioId): array
    {
        $per = [];
        foreach (DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->join('piani_rate as p', 'p.id', '=', 'r.piano_rate_id')
            ->where('p.esercizio_id', $esercizioId)->whereNotNull('q.scrittura_contabile_id')->whereNotNull('q.anagrafica_id')->where('q.stato', '!=', 'annullata')
            ->where(fn ($t) => $t->whereNull('q.tipo')->orWhere('q.tipo', '!=', \App\Models\Gestionale\RataQuote::TIPO_ACCESSORIO))
            ->whereRaw('q.importo - COALESCE(q.importo_pagato, 0) > 0')->orderBy('r.numero_rata')->orderBy('q.id')
            ->get(['q.anagrafica_id', 'r.numero_rata', 'r.data_scadenza as scadenza_rata', 'q.data_scadenza as scadenza_quota', 'q.importo', 'q.importo_pagato']) as $q) {
            $scadenza = $q->scadenza_quota ?? $q->scadenza_rata;
            $per[(int) $q->anagrafica_id][] = ['numero' => (int) $q->numero_rata, 'scadenza' => $scadenza === null ? null : substr((string) $scadenza, 0, 10),
                'residuo' => (int) $q->importo - (int) ($q->importo_pagato ?? 0)];
        }

        return $per;
    }

    /**
     * La parte versata in più sulle rate emesse dell'esercizio, e i crediti emessi e non ancora usati, per persona: restano sulla loro rata.
     *
     * @return array<int, list<array{numero:int, credito:int}>>
     */
    private static function creditiRimasti(int $esercizioId): array
    {
        $per = [];
        foreach (DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->join('piani_rate as p', 'p.id', '=', 'r.piano_rate_id')
            ->where('p.esercizio_id', $esercizioId)->whereNotNull('q.scrittura_contabile_id')->whereNotNull('q.anagrafica_id')->where('q.stato', '!=', 'annullata')
            ->where(fn ($t) => $t->whereNull('q.tipo')->orWhere('q.tipo', '!=', \App\Models\Gestionale\RataQuote::TIPO_ACCESSORIO))
            ->whereRaw('q.importo - COALESCE(q.importo_pagato, 0) < 0')->orderBy('r.numero_rata')->orderBy('q.id')
            ->get(['q.anagrafica_id', 'r.numero_rata', 'q.importo', 'q.importo_pagato']) as $q) {
            $per[(int) $q->anagrafica_id][] = ['numero' => (int) $q->numero_rata, 'credito' => (int) ($q->importo_pagato ?? 0) - (int) $q->importo];
        }

        return $per;
    }

    /**
     * Le rate emesse e non pagate che la chiusura ha portato nel saldo, per persona, unità e gestione d'origine: la riga «+ Rata 4 …, non pagata» di ogni sezione.
     *
     * @return array<string, list<array{numero:int, scadenza:?string, importo:int}>>
     */
    private static function rateEmesseAcuiLaChiusuraHaTolto(int $chiusuraId): array
    {
        $per = [];
        foreach (DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->join('piani_rate as p', 'p.id', '=', 'r.piano_rate_id')
            ->where('q.chiusura_id', $chiusuraId)->where('q.riportato', '!=', 0)->orderBy('r.numero_rata')->orderBy('q.id')
            ->get(['q.anagrafica_id', 'q.immobile_id', 'p.gestione_id', 'r.numero_rata', 'r.data_scadenza as scadenza_rata', 'q.data_scadenza as scadenza_quota', 'q.riportato']) as $q) {
            $scadenza = $q->scadenza_quota ?? $q->scadenza_rata;
            $per[(int) $q->anagrafica_id . '|' . (int) $q->immobile_id . '|' . (int) $q->gestione_id][] = ['numero' => (int) $q->numero_rata,
                'scadenza' => $scadenza === null ? null : substr((string) $scadenza, 0, 10), 'importo' => (int) $q->riportato];
        }

        return $per;
    }

    /**
     * Il piano che ha preso il saldo di ogni persona, con la rata che lo porta: dalle quote del piano che dicono, nei loro dettagli, da quale saldo vengono. Una
     * rata sola, oppure più (il saldo diviso su tutte le rate): in quel caso la prima. Chi non ha un piano, o il cui saldo non si trova nelle quote, non c'è.
     *
     * @return array<int, array{nome:string, numero:int, scadenza:?string, molte:bool}>
     */
    private static function pianiDeiSaldi(ChiusuraEsercizio $c): array
    {
        // La rata si dice solo se il piano ha preso tutto ciò che passa per la persona: con due saldi (ordinaria e riscaldamento) e un piano che ne prende uno,
        // una rata per tutti e due sarebbe inventata, e la pagina dice «con le rate del …».
        $tutti = Saldo::where('chiusura_id', $c->id)->whereNotNull('anagrafica_id')->where('saldo_iniziale', '!=', 0)->get(['id', 'anagrafica_id', 'piano_rate_id']);
        $unPianoSolo = [];
        foreach ($tutti->groupBy('anagrafica_id') as $aid => $suoi) {
            $piani = $suoi->pluck('piano_rate_id')->map(fn ($p) => $p === null ? null : (int) $p)->unique()->values();
            if ($piani->count() === 1 && $piani[0] !== null) {
                $unPianoSolo[(int) $aid] = true;
            }
        }
        $saldi = $tutti->filter(fn (Saldo $s) => isset($unPianoSolo[(int) $s->anagrafica_id]))->values();
        if ($saldi->isEmpty()) {
            return [];
        }
        $perSaldo = $saldi->mapWithKeys(fn (Saldo $s) => [(int) $s->id => [(int) $s->anagrafica_id, (int) $s->piano_rate_id]])->all();
        $nomi = DB::table('piani_rate')->whereIn('id', $saldi->pluck('piano_rate_id')->unique()->all())->pluck('nome', 'id');
        $trovate = [];
        foreach (DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->whereIn('r.piano_rate_id', $saldi->pluck('piano_rate_id')->unique()->all())
            ->whereIn('q.anagrafica_id', $saldi->pluck('anagrafica_id')->unique()->all())->whereNotNull('q.regole_calcolo')->orderBy('r.numero_rata')->orderBy('q.id')
            ->get(['q.anagrafica_id', 'q.regole_calcolo', 'r.piano_rate_id', 'r.numero_rata', 'r.data_scadenza as scadenza_rata', 'q.data_scadenza as scadenza_quota']) as $q) {
            $regole = is_string($q->regole_calcolo) ? (json_decode($q->regole_calcolo, true) ?: []) : (array) $q->regole_calcolo;
            $dettagli = $regole['dettagli_saldo'] ?? [];
            $dettagli = isset($dettagli['saldo_origine_id']) ? [$dettagli] : (array) $dettagli;
            foreach ($dettagli as $d) {
                $saldoId = (int) ($d['saldo_origine_id'] ?? 0);
                if (isset($perSaldo[$saldoId]) && $perSaldo[$saldoId] === [(int) $q->anagrafica_id, (int) $q->piano_rate_id]) {
                    $scadenza = $q->scadenza_quota ?? $q->scadenza_rata;
                    $trovate[(int) $q->anagrafica_id][(int) $q->piano_rate_id][(int) $q->numero_rata . '|' . $q->scadenza_rata] = ['numero' => (int) $q->numero_rata,
                        'scadenza' => $scadenza === null ? null : substr((string) $scadenza, 0, 10)];
                }
            }
        }
        $esito = [];
        foreach ($trovate as $aid => $perPiano) {
            foreach ($perPiano as $pianoId => $rate) {
                $rate = array_values($rate);
                usort($rate, fn (array $a, array $b) => [$a['scadenza'] ?? '9999', $a['numero']] <=> [$b['scadenza'] ?? '9999', $b['numero']]);
                // Un piano solo per persona: chi ha saldi in piani diversi, o uno fuori da un piano, è già rimasto fuori sopra.
                $esito[$aid] ??= ['nome' => (string) ($nomi[$pianoId] ?? ''), 'numero' => $rate[0]['numero'], 'scadenza' => $rate[0]['scadenza'], 'molte' => count($rate) > 1];
            }
        }

        return $esito;
    }

    /**
     * I saldi che la persona ha nel nuovo esercizio e che non vengono da questa chiusura (un acconto scritto a mano, un riporto di un'altra chiusura). Di un saldo
     * scritto per tutta l'unità è la sua parte (Coda 1257): quella che la chiusura ha contato come già il conguaglio, o quella del piano rate.
     *
     * @param  list<int>  $ids
     * @return array<int, list<array{id:int, descrizione:string, importo:int, del_passaggio:bool}>>
     */
    private static function altriSaldi(Esercizio $nuovo, ChiusuraEsercizio $c, array $ids): array
    {
        $per = [];
        foreach (Saldo::where('esercizio_id', $nuovo->id)->whereIn('anagrafica_id', $ids)->whereNull('fornitore_id')->where('saldo_iniziale', '!=', 0)
            ->where(fn ($q) => $q->whereNull('chiusura_id')->orWhere('chiusura_id', '!=', $c->id))->orderBy('id')->get(['id', 'anagrafica_id', 'saldo_iniziale', 'descrizione', 'subentro_id']) as $s) {
            $per[(int) $s->anagrafica_id][] = ['id' => (int) $s->id, 'descrizione' => trim((string) $s->descrizione) === '' ? 'Un saldo scritto a mano' : trim((string) $s->descrizione), 'importo' => (int) $s->saldo_iniziale,
                'del_passaggio' => $s->subentro_id !== null];
        }

        $contati = [];
        foreach ((array) ($c->righe['persone'] ?? []) as $r) {
            foreach ((array) ($r['gia_scritti'] ?? []) as $g) {
                $contati[(int) $g['saldo_id']][(int) $r['anagrafica_id']] = ($contati[(int) $g['saldo_id']][(int) $r['anagrafica_id']] ?? 0) + (int) $g['importo'];
            }
        }
        $dellUnita = Saldo::where('esercizio_id', $nuovo->id)->whereNull('anagrafica_id')->whereNotNull('immobile_id')->whereNull('fornitore_id')->where('saldo_iniziale', '!=', 0)
            ->orderBy('id')->get();
        $quote = $dellUnita->isEmpty() ? [] : app(GenerateSaldiAction::class)->quoteDeiSaldiDellUnita($dellUnita->reject(fn (Saldo $s) => isset($contati[(int) $s->id])));
        foreach ($dellUnita as $s) {
            $parti = $contati[(int) $s->id] ?? $quote[(int) $s->id] ?? [];
            $descrizione = trim((string) $s->descrizione) === '' ? 'Un saldo scritto a mano per l\'unità' : trim((string) $s->descrizione);
            foreach (array_intersect_key($parti, array_flip($ids)) as $aid => $parte) {
                $per[(int) $aid][] = ['id' => (int) $s->id, 'descrizione' => $descrizione . (count($parti) > 1 ? ', la sua parte' : ''), 'importo' => $parte, 'del_passaggio' => false];
            }
        }

        return $per;
    }

    /**
     * Il ruolo di ogni persona su ogni unità («proprietario», «inquilino»): il legame attivo, o l'ultimo.
     *
     * @param  list<int>  $persone
     * @param  list<int>  $unita
     * @return array<int, array<int, string>>
     */
    public static function ruoli(array $persone, array $unita): array
    {
        if ($persone === [] || $unita === []) {
            return [];
        }
        $ruoli = [];
        foreach (DB::table('anagrafica_immobile')->whereIn('anagrafica_id', $persone)->whereIn('immobile_id', $unita)
            ->orderByDesc('attivo')->orderByDesc('data_inizio')->orderByDesc('id')->get(['anagrafica_id', 'immobile_id', 'tipologia']) as $l) {
            if (! isset($ruoli[(int) $l->anagrafica_id][(int) $l->immobile_id])) {
                $ruolo = RuoloAnagraficaImmobile::tryFrom((string) $l->tipologia);
                $ruoli[(int) $l->anagrafica_id][(int) $l->immobile_id] = $ruolo === null ? (string) $l->tipologia : mb_strtolower($ruolo->label());
            }
        }

        return $ruoli;
    }
}
