<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Actions\PianoRate\GenerateRateQuotesAction;
use App\Enums\TipoMovimentoContabile;
use App\Exceptions\Gestionale\ChiusuraRifiutataException;
use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\RigaScrittura;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Saldo;
use App\Services\Gestionale\AccontiDellePersone;
use App\Services\Gestionale\Debiti\Scadenza;
use App\Services\Gestionale\DoubleEntryValidator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Le scritture di chiusura nel giornale (1.13.0-beta.3, tappa 4b, decisioni 1268 e 1307): l'unica classe che le scrive.
 *
 * - **Il conguaglio di ciascuno** ({@see delRiporto()}), nell'esercizio approvato, alla sua data di fine: DARE «Crediti verso condomini» a chi deve, AVERE
 *   «Riporti da esercizi precedenti» a chi ha da avere, con la persona e l'unità e senza la rata. Le rate emesse e non pagate nel giornale ci sono già.
 * - **Lo spostamento** nel nuovo esercizio, solo dove serve: la rata di un inquilino che il riporto ha dato ai proprietari, e un conguaglio a credito che si
 *   compensa con le rate portate.
 * - **Il conguaglio già scritto a mano** (Coda 1227), nel nuovo esercizio: la rata che ha preso quel saldo ha già scritto il debito della persona, con la
 *   contropartita sui riporti senza una persona. La scrittura toglie dalla persona ciò che la chiusura aveva messo, e chiude quella contropartita.
 * - **L'acconto che resta in una gestione che finisce** ({@see degliAcconti()}, Coda 1078), nel nuovo esercizio: esce dal «2101» della gestione di prima e va ai
 *   riporti con la persona; con «Resta un acconto» ne esce una seconda scrittura, che lo mette sul «2101» dell'ordinaria nuova.
 * - **Il risultato dell'anno** ({@see ilRisultato()}): ciò che resta fra quote e costi, sui «Riporti da esercizi precedenti», senza una persona.
 * - **La rata che prende il conguaglio** ({@see allEmissione()}): una figlia dell'emissione toglie il debito dalla riga di chiusura, perché la rata lo ha
 *   appena scritto con il suo numero.
 * - **Lo storno** ({@see storna()}), quando l'approvazione si annulla o si rifanno le scelte.
 *
 * **Se un esercizio dopo è già approvato o bloccato** («Riporta il conguaglio» di una riga rimasta fuori), la data di fine dell'esercizio cambierebbe quel
 * rendiconto: la scrittura va nell'esercizio in corso, e prende la cifra dal risultato dell'anno chiuso, che la comprendeva (decisione 1081).
 *
 * **Chi le legge.** Le letture per persona (i debiti, l'estratto conto, gli interessi) le ignorano, tranne quelle sul conto degli anticipi (un acconto portato da una
 * chiusura è ancora un acconto): il conguaglio per loro è nel saldo del nuovo esercizio, e
 * le rate portate le toglie {@see CorrezioneDelRiporto}. Le comprendono la situazione patrimoniale, il mastrino e il giornale. Il rendiconto di un esercizio si
 * legge senza la sua chiusura, e così resta quello che l'assemblea ha votato.
 */
final class ScrittureDiChiusura
{
    /** Il conto dove sta un conguaglio a credito fino alla sua rata, e il risultato dell'anno (decisioni 1268 (3) e 1307). */
    private const RIPORTI = 'passate_gestioni';

    private const CREDITI = 'crediti_condomini';

    private const QUOTE = 'gestione_rate';

    /** L'acconto di una persona (2101): le scritture di chiusura che lo portano via da una gestione che finisce, o lo mettono in un'altra, lo leggono le letture (Coda 1078). */
    private const ANTICIPI = AccontiDellePersone::RUOLO;

    // --- Chi le legge -----------------------------------------------------------------------------------------------------------------------

    /**
     * Toglie da una lettura del giornale (alias `sc` sulle scritture) le scritture delle chiusure di un esercizio. Quelle degli altri esercizi restano.
     *
     * @template T
     *
     * @param  T  $query  una query, o una condizione di join
     * @return T
     */
    public static function senzaQuelleDi(mixed $query, ?int $esercizioId): mixed
    {
        $ids = $esercizioId === null ? [] : DB::table('chiusure_degli_esercizi')->where('esercizio_id', $esercizioId)->pluck('id')->all();

        return $ids === [] ? $query : $query->where(fn ($q) => $q->whereNull('sc.chiusura_id')->orWhereNotIn('sc.chiusura_id', $ids));
    }

    // --- Il riporto -------------------------------------------------------------------------------------------------------------------------

    /**
     * Le scritture di un riporto, del primo clic o di «Riporta il conguaglio»: una per gestione d'origine nell'esercizio approvato, e dove serve una nel nuovo.
     * Alla fine controlla, persona per persona, che le righe scritte siano il suo riporto: se non tornano si ferma, e niente resta scritto.
     *
     * @param  list<array<string,mixed>>  $righe  le righe del riporto ({@see RiportoDellaChiusura::$righe})
     * @param  array<int, array{riportato:int, emessa:bool, rata_id:int, anagrafica_id:int}>  $quote  le quote che il riporto porta, già segnate
     * @param  list<array<string,mixed>>  $acconti  gli acconti rimasti con la scelta fatta ({@see RiportoDellaChiusura::$acconti})
     * @param  list<array{anagrafica_id:int, nome:string, da:int, a:int, importo:int, fra:bool}>  $compensate  le unità della stessa persona compensate (Coda 1057),
     *                                                                                                          con gli indici di `$righe`
     *
     * @throws ChiusuraRifiutataException
     */
    public static function delRiporto(ChiusuraEsercizio $chiusura, Esercizio $nuovo, array $righe, array $quote, array $acconti = [], array $compensate = []): void
    {
        $esercizio = $chiusura->esercizio;
        $conti = self::conti((int) $chiusura->condominio_id);
        $maiEmesse = self::maiEmesse($quote, $conti);
        $nelNuovo = self::giornoNel($nuovo);
        // Con un esercizio dopo già chiuso alla scrittura il conguaglio esce dal risultato dell'anno, che la riga rimasta fuori aveva già abbassato o alzato.
        $tardi = self::unEsercizioDopoEChiuso($esercizio);
        [$dove, $giorno, $contropartita] = $tardi ? [$nuovo, $nelNuovo, self::RIPORTI] : [$esercizio, $esercizio->data_fine->format('Y-m-d'), self::QUOTE];
        $chiusa = 'Chiusura ' . self::del($esercizio);
        $scritto = [];
        foreach (collect($righe)->groupBy(fn (array $r) => (int) $r['gestione_id']) as $g => $sue) {
            $approvato = [];
            $dopo = [];
            $aMano = [];
            $conguagli = 0;
            $rateMaiEmesse = 0;
            foreach ($sue as $r) {
                $chi = ['anagrafica_id' => (int) $r['anagrafica_id'], 'immobile_id' => ((int) $r['immobile_id']) ?: null];
                $conguaglio = (int) $r['conguaglio'] - (int) $r['chiesto_dopo'] - (int) $r['gia_portate'];
                $delle = array_values(array_intersect_key($maiEmesse, array_flip($r['quote'])));
                $importo = $conguaglio + (int) array_sum(array_column($delle, 'netto'));

                // La persona: ciò che deve fra i crediti, ciò che ha da avere fra i riporti.
                $approvato[] = [$importo > 0 ? self::CREDITI : self::RIPORTI, $importo, $chi, self::notaDelConguaglio($r, $delle)];

                // Il saldo scritto a mano nel nuovo esercizio che è già questo conguaglio (Coda 1227): alla fine dell'anno chiuso la persona lo deve, e nel nuovo lo
                // chiede già il suo saldo. Resta la differenza, che può cambiare segno: € 98,03 con € 100,00 a mano lascia un credito di € 1,97.
                $giaScritto = (int) ($r['gia_scritto'] ?? 0);
                if ($giaScritto !== 0) {
                    $nota = 'Il conguaglio di ' . $r['nome'] . ' già scritto a mano nei saldi ' . self::del($nuovo);
                    $differenza = $importo - $giaScritto;
                    $aMano[] = [self::CREDITI, max(0, $differenza) - max(0, $importo), $chi, $nota];
                    $aMano[] = [self::RIPORTI, max(0, -$importo) - max(0, -$differenza), $chi, $nota];
                    $aMano[] = [self::RIPORTI, $giaScritto, [], $nota];
                    $importo = $differenza;
                }

                // La contropartita del conguaglio: le spese di una sola unità chiudono la riga che la fattura ha scritto, il resto va sulle quote.
                $personali = (int) array_sum(array_column($r['personali'], 'importo'));
                $approvato[] = [self::CREDITI, -$personali, ['immobile_id' => $chi['immobile_id']], 'Spese di una sola unità nel conguaglio di ' . $r['nome']];
                $conguagli += $conguaglio - $personali;

                // Le rate mai emesse: le contropartite dell'emissione che non c'è stata.
                foreach ($delle as $q) {
                    $rateMaiEmesse += $q['gestione'];
                    $approvato[] = [self::CREDITI, -$q['anticipazione'], ['immobile_id' => $chi['immobile_id']], 'Spese di una sola unità nella ' . $q['rata'] . ' di ' . $r['nome']];
                    $approvato[] = [self::RIPORTI, -$q['pregresso'], [], 'Riporto da esercizi precedenti nella ' . $q['rata'] . ' di ' . $r['nome']];
                }

                // Nel nuovo esercizio: la rata dell'inquilino passa ai proprietari, e un conguaglio a credito si compensa con le rate portate.
                foreach ($r['di_inquilini'] as $i) {
                    $dopo[] = [self::CREDITI, (int) $i['importo'], $chi, 'Rata di ' . $i['nome'] . ' passata a ' . $r['nome']];
                    $dopo[] = [self::CREDITI, -(int) $i['importo'], ['anagrafica_id' => (int) $i['anagrafica_id'], 'immobile_id' => $chi['immobile_id']], 'Rata passata a ' . $r['nome']];
                }
                // L'acconto che entra nel saldo non è un conguaglio: lo sposta qui sotto, a parte, e non cambia ciò che il conguaglio e le rate portate compensano.
                // Nemmeno ciò che l'unità dà o prende da un'altra della stessa persona (Coda 1057): ha le sue scritture, e qui si conta il totale senza. Con il totale e
                // basta il box a zero (conguaglio − € 50,00, passato all'appartamento) sembrerebbe un credito che si compensa con le sue rate.
                $acconto = (int) ($r['acconto'] ?? 0);
                $senza = (int) $r['totale'] - (int) ($r['compensato'] ?? 0);
                $sposta = max(0, -($senza - $acconto)) - max(0, -$importo);
                $dopo[] = [self::CREDITI, $sposta, $chi, $sposta < 0 ? 'Il conguaglio a credito di ' . $r['nome'] . ' si compensa con le sue rate' : 'Il credito di ' . $r['nome'] . ' va con il conguaglio'];
                $dopo[] = [self::RIPORTI, -$sposta, $chi, $sposta < 0 ? 'Il conguaglio a credito di ' . $r['nome'] . ' si compensa con le sue rate' : 'Il credito di ' . $r['nome'] . ' va con il conguaglio'];
                // Un debito che l'acconto in saldo compensa (il saldo è uno solo, con il segno): la parte di credito dell'acconto pareggia il debito, senza passare dai riporti due volte.
                $compensa = max(0, $senza) - max(0, $senza - $acconto);
                $dopo[] = [self::CREDITI, $compensa, $chi, 'L\'acconto di ' . $r['nome'] . ' compensa ciò che deve nel saldo'];
                $dopo[] = [self::RIPORTI, -$compensa, $chi, 'L\'acconto di ' . $r['nome'] . ' compensa ciò che deve nel saldo'];
            }
            $approvato[] = [$contropartita, -$conguagli, [], 'Conguagli ' . self::del($esercizio)];
            $approvato[] = [self::QUOTE, -$rateMaiEmesse, [], 'Rate mai emesse, nel conguaglio'];
            $nome = (string) ($sue->first()['gestione'] ?? '');
            $nome = $nome === '' ? '' : ' — ' . $nome;
            self::scrivi($chiusura, $dove, $giorno, $g ?: null, $chiusa . ', conguagli' . $nome, $approvato, $conti);
            self::scrivi($chiusura, $nuovo, $nelNuovo, $g ?: null, $chiusa . ', conguagli già scritti a mano' . $nome, $aMano, $conti);
            self::scrivi($chiusura, $nuovo, $nelNuovo, $g ?: null, $chiusa . ', rate portate nel conguaglio' . $nome, $dopo, $conti);
            self::somma($scritto, [...$approvato, ...$aMano, ...$dopo]);
        }
        self::degliAcconti($chiusura, $nuovo, $nelNuovo, $acconti, $conti, $scritto);
        self::delleUnitaCompensate($chiusura, $nuovo, $nelNuovo, $righe, $compensate, $conti, $scritto);
        self::controlla($chiusura, $righe, $quote, $scritto);

        // Una rata mai emessa che aveva dentro il conguaglio di un esercizio prima: il suo debito è già in quella chiusura, e questa lo ha appena scritto con la rata.
        $rate = array_values(array_unique(array_column(array_filter($quote, fn (array $q) => ! $q['emessa']), 'rata_id')));
        foreach (Rata::whereIn('id', $rate ?: [0])->orderBy('id')->get() as $rata) {
            self::conguagliPassatiAllaRata($rata, array_keys($quote), $dove, $giorno, $conti, chiusura: $chiusura);
        }
    }

    /**
     * Gli acconti rimasti in una gestione che finisce, nel nuovo esercizio (Coda 1078). Per ognuno, con tutte e due le scelte: una scrittura sulla gestione di prima, che
     * toglie l'acconto dal «2101» e lo mette ai riporti con la persona e l'unità (nulla se ha più unità). Con «Resta un acconto» ne segue una seconda sull'ordinaria
     * nuova, che lo toglie dai riporti e lo rimette sul «2101»: senza il segno «per l'anno dopo», perché la prima emissione del nuovo anno lo propone allo scalo.
     * Con «Nel conguaglio» il credito resta ai riporti, ed è il `Saldo` del riporto a portarlo.
     *
     * @param  list<array<string,mixed>>  $acconti
     * @param  array<string,array<string,int>>  $scritto  le somme per persona e unità, per il controllo
     */
    private static function degliAcconti(ChiusuraEsercizio $chiusura, Esercizio $nuovo, string $giorno, array $acconti, array $conti, array &$scritto): void
    {
        $chiusa = 'Chiusura ' . self::del($chiusura->esercizio);
        foreach ($acconti as $a) {
            $resta = ($a['scelta'] ?? null) === RiportoDellaChiusura::ACCONTO_RESTA;
            $nellaStessa = $resta && (int) ($a['ordinaria']['id'] ?? 0) === (int) $a['gestione_id'];
            if ($nellaStessa || ! in_array($a['scelta'] ?? null, [RiportoDellaChiusura::ACCONTO_NEL_CONGUAGLIO, RiportoDellaChiusura::ACCONTO_RESTA], true)) {
                continue;
            }
            $chi = ['anagrafica_id' => (int) $a['anagrafica_id'], 'immobile_id' => $a['immobile_id'] === null ? null : (int) $a['immobile_id']];
            $importo = (int) $a['importo'];
            $dove = ' — ' . $a['gestione'];
            $nota = 'Acconto di ' . $a['nome'] . ($resta ? ' passato all\'ordinaria «' . $a['ordinaria']['nome'] . '»' : ' passato nel conguaglio');
            $uscita = [[self::ANTICIPI, $importo, $chi, $nota], [self::RIPORTI, -$importo, $chi, $nota]];
            self::scrivi($chiusura, $nuovo, $giorno, (int) $a['gestione_id'], $chiusa . ', acconto' . $dove, $uscita, $conti);
            self::somma($scritto, $uscita);
            if ($resta) {
                $notaIn = 'Acconto di ' . $a['nome'] . ' portato dalla ' . $a['gestione'] . ' con la chiusura ' . self::del($chiusura->esercizio);
                $entrata = [[self::RIPORTI, $importo, $chi, $notaIn], [self::ANTICIPI, -$importo, $chi, $notaIn]];
                self::scrivi($chiusura, $nuovo, $giorno, (int) $a['ordinaria']['id'], $chiusa . ', acconto portato' . ' — ' . $a['ordinaria']['nome'], $entrata, $conti);
                self::somma($scritto, $entrata);
            }
        }
    }

    /**
     * Le unità della stessa persona compensate (Coda 1057), nel nuovo esercizio.
     *
     * Ogni gamba va nella gestione d'origine della sua riga, come le scritture del riporto: lì sta il credito verso il condomino, e lì lo chiude la rata che
     * chiede il saldo ({@see conguagliNellaRata()}). Con una straordinaria portata sull'ordinaria la gestione di arrivo è un'altra, e una gamba scritta lì
     * lascerebbe aperti i crediti di tutte e due le gestioni.
     *
     * - **Nella stessa gestione di arrivo:** una scrittura per gestione d'origine, «unità della stessa persona compensate»: DARE «Riporti da esercizi precedenti»
     *   sull'unità che dà, AVERE «Crediti verso condomini» su quella che prende, con la persona. Se le due righe vengono da due gestioni, ognuna ha la sua scrittura,
     *   legate dalla persona senza unità come qui sotto.
     * - **Fra gestioni (1385):** due scritture, una per gestione, sul modello degli acconti: in quella che dà, DARE «Riporti» sull'unità, AVERE «Riporti» sulla persona
     *   senza unità; in quella che prende, DARE «Riporti» sulla persona senza unità, AVERE «Crediti» sull'unità. La riga della persona senza unità, sommata, fa zero.
     *   Nessun giroconto: la liquidità è una sola, del condominio.
     *
     * @param  list<array<string,mixed>>  $righe
     * @param  list<array{anagrafica_id:int, nome:string, da:int, a:int, importo:int, fra:bool}>  $compensate
     * @param  array<string,array<string,int>>  $scritto
     */
    private static function delleUnitaCompensate(ChiusuraEsercizio $chiusura, Esercizio $nuovo, string $giorno, array $righe, array $compensate, array $conti, array &$scritto): void
    {
        $chiusa = 'Chiusura ' . self::del($chiusura->esercizio);
        $stesse = [];
        $passate = [];
        $arrivate = [];
        foreach ($compensate as $m) {
            $da = $righe[$m['da']];
            $a = $righe[$m['a']];
            $persona = (int) $m['anagrafica_id'];
            // Le gestioni d'origine, dove si scrive; i nomi di arrivo, che dicono dove va il credito.
            $gDa = (int) $da['gestione_id'];
            $gA = (int) $a['gestione_id'];
            $nomeA = self::nomeDellArrivo($righe, $m['a'], $m['da']);
            $nomeDa = self::nomeDellArrivo($righe, $m['da'], $m['a']);
            $x = (int) $m['importo'];
            $unitaDa = (string) $da['unita'];
            $unitaA = (string) $a['unita'];
            if (! $m['fra']) {
                $nota = 'Il credito di ' . $m['nome'] . ' ' . CompensazioneDelleUnita::con('su', $unitaDa) . ' paga ' . CompensazioneDelleUnita::con('', $unitaA);
                $stesse[$gDa]['nome'] = (string) $da['gestione'];
                $stesse[$gDa]['righe'][] = [self::RIPORTI, $x, ['anagrafica_id' => $persona, 'immobile_id' => (int) $da['immobile_id']], $nota];
                if ($gDa !== $gA) {
                    $stesse[$gDa]['righe'][] = [self::RIPORTI, -$x, ['anagrafica_id' => $persona, 'immobile_id' => null], $nota];
                    $stesse[$gA]['nome'] = (string) $a['gestione'];
                    $stesse[$gA]['righe'][] = [self::RIPORTI, $x, ['anagrafica_id' => $persona, 'immobile_id' => null], $nota];
                }
                $stesse[$gA]['righe'][] = [self::CREDITI, -$x, ['anagrafica_id' => $persona, 'immobile_id' => (int) $a['immobile_id']], $nota];

                continue;
            }
            $notaDa = 'Il credito di ' . $m['nome'] . ' passa ' . CompensazioneDelleUnita::con('a', $nomeA, true) . ', scelto dall\'amministratore';
            $notaA = 'Il credito di ' . $m['nome'] . ' ' . CompensazioneDelleUnita::con('da', $nomeDa, true) . ' paga ' . CompensazioneDelleUnita::con('', $unitaA) . ', scelto dall\'amministratore';
            $passate[$gDa . '|' . $gA] ??= ['gestione' => $gDa, 'causale' => $chiusa . ', credito passato ' . CompensazioneDelleUnita::con('a', $nomeA, true) . ' — ' . $da['gestione'], 'righe' => []];
            $passate[$gDa . '|' . $gA]['righe'][] = [self::RIPORTI, $x, ['anagrafica_id' => $persona, 'immobile_id' => (int) $da['immobile_id']], $notaDa];
            $passate[$gDa . '|' . $gA]['righe'][] = [self::RIPORTI, -$x, ['anagrafica_id' => $persona, 'immobile_id' => null], $notaDa];
            $arrivate[$gDa . '|' . $gA] ??= ['gestione' => $gA, 'causale' => $chiusa . ', credito ' . CompensazioneDelleUnita::con('da', $nomeDa, true) . ' — ' . $a['gestione'], 'righe' => []];
            $arrivate[$gDa . '|' . $gA]['righe'][] = [self::RIPORTI, $x, ['anagrafica_id' => $persona, 'immobile_id' => null], $notaA];
            $arrivate[$gDa . '|' . $gA]['righe'][] = [self::CREDITI, -$x, ['anagrafica_id' => $persona, 'immobile_id' => (int) $a['immobile_id']], $notaA];
        }
        foreach ($stesse as $g => $s) {
            self::scrivi($chiusura, $nuovo, $giorno, $g ?: null, $chiusa . ', unità della stessa persona compensate — ' . $s['nome'], $s['righe'], $conti);
            self::somma($scritto, $s['righe']);
        }
        foreach ([...array_values($passate), ...array_values($arrivate)] as $s) {
            self::scrivi($chiusura, $nuovo, $giorno, $s['gestione'] ?: null, $s['causale'], $s['righe'], $conti);
            self::somma($scritto, $s['righe']);
        }
    }

    /** Il nome della gestione di arrivo di una riga, come lo ha scritto la compensazione nella riga che le sta di fronte. */
    private static function nomeDellArrivo(array $righe, int $quale, int $diFronte): string
    {
        foreach ((array) ($righe[$diFronte]['compensato_con'] ?? []) as $x) {
            if ((int) $x['immobile_id'] === (int) $righe[$quale]['immobile_id']) {
                return (string) $x['gestione'];
            }
        }

        return (string) (DB::table('gestioni')->where('id', (int) $righe[$quale]['gestione_di_arrivo'])->value('nome') ?? '');
    }

    /** @param list<array{0:string, 1:int, 2:array<string,?int>, 3:string}> $righe */
    private static function somma(array &$scritto, array $righe): void
    {
        foreach ($righe as [$ruolo, $centesimi, $chi]) {
            if (($chi['anagrafica_id'] ?? null) !== null) {
                $k = $chi['anagrafica_id'] . '|' . (int) $chi['immobile_id'];
                $scritto[$k][$ruolo] = ($scritto[$k][$ruolo] ?? 0) + $centesimi;
            }
        }
    }

    /**
     * Il legame fra il giornale e le letture per persona (controllo 8.18): le righe di questo riporto sui «Crediti verso condomini», meno la correzione delle
     * rate che porta ({@see CorrezioneDelRiporto}), sono ciò che la persona deve nel saldo del nuovo esercizio; quelle sui «Riporti da esercizi precedenti», ciò
     * che ha da avere. Comprende l'inquilino che ha dato le sue rate ai proprietari, e non ha una riga sua.
     */
    private static function controlla(ChiusuraEsercizio $chiusura, array $righe, array $quote, array $scritto): void
    {
        $attesi = [];
        foreach ($righe as $r) {
            $k = (int) $r['anagrafica_id'] . '|' . (int) $r['immobile_id'];
            $attesi[$k][self::CREDITI] = ($attesi[$k][self::CREDITI] ?? 0) + max(0, (int) $r['totale']);
            $attesi[$k][self::RIPORTI] = ($attesi[$k][self::RIPORTI] ?? 0) - max(0, -(int) $r['totale']);
        }
        // Senza un giorno: una rata emessa con la data di domani è emessa, e il suo debito è nel giornale.
        $rate = array_values(array_unique(array_column($quote, 'rata_id')));
        foreach ($rate === [] ? [] : (new CorrezioneDelRiporto)->quote((int) $chiusura->condominio_id, '9999-12-30', null, $rate) as $q) {
            if (isset($quote[$q->quota_id])) {
                $k = $q->anagrafica_id . '|' . (int) $q->immobile_id;
                $scritto[$k][self::CREDITI] = ($scritto[$k][self::CREDITI] ?? 0) - $q->correzione;
            }
        }
        foreach (array_unique([...array_keys($attesi), ...array_keys($scritto)]) as $k) {
            foreach ([self::CREDITI, self::RIPORTI] as $ruolo) {
                $atteso = $attesi[$k][$ruolo] ?? 0;
                $trovato = $scritto[$k][$ruolo] ?? 0;
                if ($atteso !== $trovato) {
                    throw new ChiusuraRifiutataException('non_torna', 'Le scritture di chiusura non tornano con il riporto di ' . (Anagrafica::whereKey((int) explode('|', $k)[0])->value('nome') ?? 'un condòmino')
                        . ': nel giornale ' . MoneyHelper::format($trovato) . ', nel riporto ' . MoneyHelper::format($atteso) . '. È un errore del programma, non dei tuoi dati: non è cambiato niente.');
                }
            }
        }
    }

    /** «del 2026», «del 2025/2026»: come lo dicono i saldi del riporto. */
    private static function del(Esercizio $esercizio): string
    {
        return 'del ' . AggancioDellaGestione::anni($esercizio);
    }

    private static function unEsercizioDopoEChiuso(Esercizio $esercizio): bool
    {
        return Esercizio::query()->where('condominio_id', $esercizio->condominio_id)->where('data_inizio', '>', $esercizio->data_inizio)->get()->contains(fn (Esercizio $e) => $e->chiusoAllaScrittura());
    }

    /**
     * Ciò che l'emissione avrebbe scritto per le quote mai emesse che il riporto porta, con la stessa funzione dell'emissione, rata per rata.
     *
     * @return array<int, array{netto:int, gestione:int, anticipazione:int, pregresso:int, rata:string}> quota => le parti
     */
    private static function maiEmesse(array $quote, array $conti): array
    {
        $ids = array_keys(array_filter($quote, fn (array $q) => ! $q['emessa']));
        $esito = [];
        foreach ($ids === [] ? [] : RataQuote::with('rata')->whereIn('id', $ids)->orderBy('id')->get()->groupBy('rata_id') as $dellaRata) {
            $rata = $dellaRata->first()->rata;
            foreach (RataQuote::scritturaDiEmissione($dellaRata, $conti[self::RIPORTI] ?? null) as $id => $v) {
                $esito[$id] = ['netto' => $v['gestione'] + $v['anticipazione'] + $v['pregresso'], 'gestione' => $v['gestione'], 'anticipazione' => $v['anticipazione'],
                    'pregresso' => $v['pregresso'], 'rata' => 'rata ' . $rata->numero_rata . ' mai emessa'];
            }
        }

        return $esito;
    }

    private static function notaDelConguaglio(array $r, array $maiEmesse): string
    {
        $rate = array_unique(array_column($maiEmesse, 'rata'));

        return 'Conguaglio di ' . $r['nome'] . ($r['unita'] === '' ? '' : ', ' . $r['unita']) . ($rate === [] ? '' : ', con la ' . implode(' e la ', $rate));
    }

    // --- La rata che prende il conguaglio ---------------------------------------------------------------------------------------------------

    /**
     * La figlia dell'emissione di una rata che ha dentro dei conguagli a debito: DARE «Riporti da esercizi precedenti», AVERE «Crediti verso condomini» della
     * persona, senza rata. La rata ha appena scritto lo stesso debito con il suo numero, e senza la figlia il giornale lo avrebbe due volte. Un conguaglio a
     * credito non ne ha bisogno: sta già fra i riporti, da dove l'emissione lo prende.
     *
     * @param  Collection<int, RataQuote>  $emesse  le quote che l'emissione ha portato a giornale: chi ha la quota rimasta indietro ha ancora il suo conguaglio
     */
    public static function allEmissione(ScritturaContabile $emissione, Rata $rata, Collection $emesse): void
    {
        self::conguagliPassatiAllaRata($rata, $emesse->pluck('id')->all(), Esercizio::findOrFail($emissione->esercizio_id), $emissione->data_competenza->format('Y-m-d'),
            self::conti((int) $emissione->condominio_id), padreId: (int) $emissione->id);
    }

    /**
     * La rata che l'emissione lascia in bozza, perché il credito che aveva dentro è già stato usato prima: di suo non porta niente a giornale, ma il conguaglio a
     * debito che quel credito ha compensato è chiesto lì, e fra i crediti della chiusura sarebbe chiesto una seconda volta. Nasce senza un'emissione: la toglie
     * {@see togliDalPiano()}.
     *
     * @param  Collection<int, RataQuote>  $quote  le quote che si volevano emettere
     */
    public static function allaRataInBozza(Rata $rata, Collection $quote, Esercizio $esercizio, string $giorno): void
    {
        self::conguagliPassatiAllaRata($rata, $quote->pluck('id')->all(), $esercizio, Scadenza::giorno($giorno), self::conti((int) $esercizio->condominio_id));
    }

    /**
     * Le rate del piano si cancellano (il ricalcolo, l'eliminazione): i conguagli passati a una sua rata rimasta in bozza tornano fra i crediti della chiusura, e
     * li prende chi li prenderà. Quelli di una rata emessa li toglie «Annulla emissione», che viene prima.
     */
    public static function togliDalPiano(PianoRate $piano): void
    {
        $rate = DB::table('rate')->where('piano_rate_id', $piano->id)->pluck('id')->all();
        $ids = $rate === [] ? [] : DB::table('scritture_contabili as sc')->whereNotNull('sc.chiusura_id')->whereNull('sc.scrittura_padre_id')->where('sc.tipo_movimento', TipoMovimentoContabile::CHIUSURA->value)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('righe_scritture as r')->whereColumn('r.scrittura_id', 'sc.id')->where('r.riferimento_type', Rata::class)->whereIn('r.riferimento_id', $rate))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('scritture_contabili as st')->whereColumn('st.scrittura_padre_id', 'sc.id')->whereNull('st.deleted_at'))->pluck('sc.id')->all();
        if ($ids === []) {
            return;
        }
        // Le righe in blocco, senza gli eventi del modello: la guardia si chiede qui. Le testate una per una, perché il registro delle modifiche le conti nel gesto.
        GuardiaDegliEsercizi::controlla(ScritturaContabile::whereIn('id', $ids)->pluck('esercizio_id'), 'i conguagli passati alle rate del piano');
        RigaScrittura::whereIn('scrittura_id', $ids)->delete();
        ScritturaContabile::whereIn('id', $ids)->get()->each(fn (ScritturaContabile $s) => $s->forceDelete());
    }

    /**
     * Una scrittura per chiusura e per gestione d'origine: il debito esce dalla gestione di prima, ed è già in quella della rata. La riga porta la rata nel
     * riferimento e non in `rata_id`, che la farebbe leggere come un incasso.
     *
     * @param  list<int>  $quote  le quote della rata che si scrivono adesso
     * @param  ChiusuraEsercizio|null  $chiusura  la chiusura che scrive, per una rata mai emessa: le scritture sono sue, e «Annulla» le storna. Senza, sono della
     *                                            chiusura che ha scritto il conguaglio.
     */
    private static function conguagliPassatiAllaRata(Rata $rata, array $quote, Esercizio $esercizio, string $giorno, array $conti, ?ChiusuraEsercizio $chiusura = null, ?int $padreId = null): void
    {
        $chiavi = array_flip(array_map('intval', $quote));
        $indietro = [];
        foreach (DB::table('rate_quote')->where('rata_id', $rata->id)->whereNotNull('anagrafica_id')->get(['id', 'anagrafica_id', 'immobile_id']) as $q) {
            if (! isset($chiavi[(int) $q->id])) {
                $indietro[$q->anagrafica_id . '|' . (int) $q->immobile_id] = true;
            }
        }
        $parti = array_filter(self::conguagliNellaRata($rata), fn (array $p) => ! isset($indietro[$p['anagrafica_id'] . '|' . (int) $p['immobile_id']]));
        if ($parti === []) {
            return;
        }
        // Una volta sola: chi è già passato a questa rata, con un'emissione o con la chiusura dell'esercizio della rata, non ci passa di nuovo.
        $passati = DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')->whereNull('sc.deleted_at')->whereNotNull('sc.chiusura_id')
            ->where('rs.conto_contabile_id', $conti[self::CREDITI] ?? 0)->where('rs.riferimento_type', Rata::class)->where('rs.riferimento_id', $rata->id)
            ->groupBy('rs.anagrafica_id', 'rs.immobile_id')->select('rs.anagrafica_id', 'rs.immobile_id')
            ->selectRaw("SUM(CASE WHEN rs.tipo_riga = 'dare' THEN rs.importo ELSE -rs.importo END) as n")->get()->filter(fn ($r) => (int) $r->n !== 0)
            ->mapWithKeys(fn ($r) => [$r->anagrafica_id . '|' . (int) $r->immobile_id => true])->all();
        $parti = array_filter($parti, fn (array $p) => ! isset($passati[$p['anagrafica_id'] . '|' . (int) $p['immobile_id']]));
        $dellaRata = ['riferimento_type' => Rata::class, 'riferimento_id' => (int) $rata->id];
        foreach (collect($parti)->groupBy(fn (array $p) => $p['chiusura_id'] . '|' . $p['gestione_id']) as $sue) {
            $righe = [[self::RIPORTI, (int) $sue->sum('importo'), $dellaRata, 'Conguagli passati alla rata ' . $rata->numero_rata]];
            foreach ($sue as $p) {
                $righe[] = [self::CREDITI, -$p['importo'], ['anagrafica_id' => $p['anagrafica_id'], 'immobile_id' => $p['immobile_id']] + $dellaRata, 'Conguaglio passato alla rata ' . $rata->numero_rata];
            }
            self::scrivi($chiusura ?? ChiusuraEsercizio::findOrFail($sue->first()['chiusura_id']), $esercizio, $giorno, $sue->first()['gestione_id'] ?: null,
                'Conguagli passati alla rata ' . $rata->numero_rata . ' — ' . $rata->descrizione, $righe, $conti, $padreId);
        }
    }

    /**
     * I saldi delle chiusure che il piano ha messo nelle sue rate, a debito e a credito, rata per rata, con la stessa divisione dei conguagli che passano alla
     * rata ({@see conguagliNellaRata()}, {@see parteDellaRata()}). Solo letti: l'estratto conto della persona dice che sono già in una rata (Coda 1119). Una
     * lettura per piano (i saldi, il metodo, le rate), non una per rata; con `$anagraficaId` solo i saldi di quella persona.
     *
     * @return list<array{rata_id:int, numero_rata:int, anagrafica_id:int, immobile_id:?int, importo:int, esercizio_id:int}>
     */
    public static function saldiDelleChiusureNelPiano(int $pianoId, ?int $anagraficaId = null): array
    {
        $saldi = Saldo::query()->where('piano_rate_id', $pianoId)->whereNotNull('chiusura_id')->where('saldo_iniziale', '!=', 0)
            ->when($anagraficaId !== null, fn ($q) => $q->where('anagrafica_id', $anagraficaId))->orderBy('id')->get();
        if ($saldi->isEmpty()) {
            return [];
        }
        $metodo = (string) DB::table('piani_rate')->where('id', $pianoId)->value('metodo_distribuzione');
        $rate = DB::table('rate')->where('piano_rate_id', $pianoId)->orderBy('numero_rata')->orderBy('id')
            ->select(['id', 'numero_rata'])->addSelect(['con_quote' => DB::table('rate_quote')->selectRaw('1')->whereColumn('rate_quote.rata_id', 'rate.id')->limit(1)])
            ->get();
        $dopoLoZero = $rate->where('numero_rata', '>', 0)->count();
        $prima = $rate->filter(fn ($r) => $r->con_quote !== null)->min('numero_rata');
        $scritte = self::partiScritteNelleQuote($pianoId, $saldi);
        $esito = [];
        foreach ($rate as $r) {
            foreach ($saldi as $s) {
                $importo = $scritte !== null ? (int) ($scritte[(int) $r->id][(int) $s->id] ?? 0)
                    : self::parteDellaRata($metodo, (int) $s->saldo_iniziale, $dopoLoZero, $prima === null ? null : (int) $prima, (int) $r->numero_rata);
                if ($importo !== 0) {
                    $esito[] = ['rata_id' => (int) $r->id, 'numero_rata' => (int) $r->numero_rata, 'anagrafica_id' => (int) $s->anagrafica_id,
                        'immobile_id' => $s->immobile_id === null ? null : (int) $s->immobile_id, 'importo' => $importo, 'esercizio_id' => (int) $s->esercizio_id];
                }
            }
        }

        return $esito;
    }

    /**
     * I conguagli a debito che il piano ha messo in questa rata, con la stessa divisione della generazione. La gestione è quella d'origine, dalle righe della
     * chiusura: il saldo ha solo quella d'arrivo.
     *
     * @return list<array{chiusura_id:int, gestione_id:int, anagrafica_id:int, immobile_id:?int, importo:int}>
     */
    private static function conguagliNellaRata(Rata $rata): array
    {
        $saldi = Saldo::query()->where('piano_rate_id', $rata->piano_rate_id)->whereNotNull('chiusura_id')->where('saldo_iniziale', '>', 0)->orderBy('id')->get();
        if ($saldi->isEmpty()) {
            return [];
        }
        $piano = PianoRate::findOrFail($rata->piano_rate_id);
        $dopoLoZero = DB::table('rate')->where('piano_rate_id', $piano->id)->where('numero_rata', '>', 0)->count();
        // Una rata senza nemmeno una quota non si emette: è la rata zero quando i saldi di ognuno si compensano, e allora la sua parte va con la prima che ne ha.
        $prima = DB::table('rate')->where('piano_rate_id', $piano->id)->whereExists(fn ($q) => $q->selectRaw('1')->from('rate_quote')->whereColumn('rate_quote.rata_id', 'rate.id'))->min('numero_rata');
        $k = (int) $rata->numero_rata;
        // Anche di una chiusura che nel giornale non ha scritto niente: il debito di un saldo fatto di sole rate portate è sulle righe di quelle rate.
        $origine = [];
        foreach (ChiusuraEsercizio::whereIn('id', $saldi->pluck('chiusura_id')->unique()->all())->get() as $c) {
            foreach ((array) ($c->righe['persone'] ?? []) as $r) {
                if (($r['saldo_id'] ?? null) !== null) {
                    $origine[(int) $r['saldo_id']] = (int) $r['gestione_id'];
                }
            }
        }
        $scritte = self::partiScritteNelleQuote((int) $piano->id, $saldi, (int) $rata->id);
        $esito = [];
        foreach ($saldi as $s) {
            $importo = $scritte !== null ? (int) ($scritte[(int) $rata->id][(int) $s->id] ?? 0)
                : self::parteDellaRata((string) $piano->metodo_distribuzione, (int) $s->saldo_iniziale, $dopoLoZero, $prima === null ? null : (int) $prima, $k);
            if ($importo !== 0) {
                $esito[] = ['chiusura_id' => (int) $s->chiusura_id, 'gestione_id' => $origine[(int) $s->id] ?? (int) $s->gestione_id, 'anagrafica_id' => (int) $s->anagrafica_id,
                    'immobile_id' => $s->immobile_id === null ? null : (int) $s->immobile_id, 'importo' => $importo];
            }
        }

        return $esito;
    }

    /**
     * Con le due regole dei saldi degli anni prima, una per i debiti e una per i crediti (`regole_rate.pregresso`, PR 86, Coda 782), la parte di ogni saldo
     * non si ricava dal metodo: `metodo_distribuzione` dice la sola regola dei debiti, «Una rata a scelta» vi si salva come `prima_rata`, e «A esaurimento»
     * dipende dalla spesa di ogni rata. La generazione la scrive nelle quote, saldo per saldo (`regole_calcolo.dettagli_saldo[].quota_nella_rata` con
     * `saldo_origine_id`), e la si legge da lì: le quote a € 0,00 «pagata» di una coppia che si compensa la portano anche loro. Il caso: debiti nella rata 3,
     * il conguaglio di € 300,00 di Bianchi sta nella rata 3, non nella 1 che `metodo_distribuzione` direbbe. Un piano senza le due regole resta sul metodo
     * ({@see parteDellaRata()}), e la risposta è null.
     *
     * @param  Collection<int, Saldo>  $saldi  i saldi delle chiusure del piano
     * @return array<int, array<int, int>>|null rata => saldo => centesimi, con il segno
     */
    private static function partiScritteNelleQuote(int $pianoId, Collection $saldi, ?int $rataId = null): ?array
    {
        $regole = DB::table('piani_rate')->where('id', $pianoId)->value('regole_rate');
        $regole = is_string($regole) ? (json_decode($regole, true) ?: []) : (array) $regole;
        if (! isset($regole['pregresso'])) {
            return null;
        }
        $suoi = $saldi->mapWithKeys(fn (Saldo $s) => [(int) $s->id => true])->all();
        $parti = [];
        // Le quote di tutto il piano (o della rata), non solo quelle delle persone dei saldi: si riconosce il saldo dal suo `saldo_origine_id`. Dopo un passaggio
        // della bozza la parte di chi esce sta nella quota gemella che gli resta; ma quando il suo debito e il suo credito di prima si compensano nella
        // rata (il pregresso è zero) la quota passa intera a chi entra, con i `dettagli_saldo` di chi esce e senza gemella (`RegistraSubentroAction`).
        // Il caso: Bianchi, € 300,00 di conguaglio a debito e € 300,00 di credito nella rata 3, vende a Verdi; il conguaglio di Bianchi passa alla rata 3
        // anche se la quota ora è di Verdi. Lette a blocchi, non tutte le regole del piano insieme.
        DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $pianoId)
            ->when($rataId !== null, fn ($q) => $q->where('rate.id', $rataId))
            ->select(['rate_quote.id', 'rate_quote.rata_id', 'rate_quote.regole_calcolo'])
            ->lazyById(500, 'rate_quote.id', 'id')
            ->each(function ($q) use ($suoi, &$parti) {
                $r = is_string($q->regole_calcolo) ? (json_decode($q->regole_calcolo, true) ?: []) : (array) $q->regole_calcolo;
                $dettagli = $r['dettagli_saldo'] ?? [];
                foreach (isset($dettagli['saldo_origine_id']) ? [$dettagli] : (array) $dettagli as $d) {
                    if (is_array($d) && isset($d['saldo_origine_id'], $d['quota_nella_rata'], $suoi[(int) $d['saldo_origine_id']])) {
                        $parti[(int) $q->rata_id][(int) $d['saldo_origine_id']] = ($parti[(int) $q->rata_id][(int) $d['saldo_origine_id']] ?? 0) + (int) $d['quota_nella_rata'];
                    }
                }
            });

        return $parti;
    }

    /**
     * La parte di un saldo che la generazione mette nella rata numero `$k`: con «tutte le rate» una fetta su ogni rata dopo la zero, con gli altri metodi tutto
     * sulla prima rata che ha quote (`$prima`). Una regola sola per il giornale ({@see conguagliNellaRata()}) e per l'estratto conto ({@see saldiDelleChiusureNelPiano()}).
     * Per i piani con le due regole dei saldi degli anni prima la parte si legge dalle quote ({@see partiScritteNelleQuote()}).
     */
    private static function parteDellaRata(string $metodo, int $saldo, int $dopoLoZero, ?int $prima, int $k): int
    {
        return match ($metodo) {
            'tutte_rate' => $k === 0 ? 0 : GenerateRateQuotesAction::fettina($saldo, $dopoLoZero, $k),
            default => $prima !== null && $k === $prima ? $saldo : 0,
        };
    }

    // --- Il risultato dell'anno -------------------------------------------------------------------------------------------------------------

    /**
     * Il risultato dell'anno, gestione per gestione: ciò che resta fra le quote e i costi dopo i conguagli, portato sui «Riporti da esercizi precedenti» senza
     * una persona. Nel caso normale è zero, perché il conguaglio ha diviso tutte le spese. Si può chiamare di nuovo: scrive solo ciò che manca.
     *
     * - **I costi**: le righe sui conti di costo negli esercizi della gestione, per la gestione della voce. Una riga sola raccoglie quelli senza una voce e quelli di una
     *   gestione che non è di questo esercizio (dati vecchi): senza, resterebbero nell'anno e nessuno lo direbbe.
     * - **Le quote**: quelle dei piani che il conguaglio ha contato, in qualunque esercizio siano state emesse (la rata 4 del 2026 emessa a febbraio), più quelle
     *   ancora da emettere che il riporto non ha preso, più ciò che l'esercizio ha su «Quote emesse» senza un piano del riparto.
     * - Di un'opera o di una stagione in corso, niente: il suo risultato si scrive quando finisce.
     *
     * - **Con un esercizio dopo già chiuso** il risultato resta quello scritto. Fa eccezione l'anno approvato senza il riparto: contava già i conguagli, e adesso che
     *   si scrivono, nell'esercizio in corso, ci va anche la riga che lo chiude.
     *
     * @param  Esercizio  $nuovo  l'esercizio in corso
     * @param  bool  $riportato  falso con il riparto non ancora approvato: i conguagli non sono scritti, e il risultato è quello che sarà dopo averli riportati
     * @param  bool  $soloLetto  vero per la pagina «Approva il …»: stesse cifre e stesse cause, e niente nel giornale (la chiusura può non essere salvata)
     * @return list<array{gestione_id:?int, gestione:?string, importo:int, cause: array<string,int>}> per `righe.risultato`: positivo, le quote superano i costi
     */
    public static function ilRisultato(ChiusuraEsercizio $chiusura, RiportoDellaChiusura $riporto, Esercizio $nuovo, bool $riportato = true, bool $soloLetto = false): array
    {
        $esercizio = $chiusura->esercizio;
        $prima = collect((array) ($chiusura->righe['risultato'] ?? []))->keyBy(fn (array $r) => (int) ($r['gestione_id'] ?? 0));
        $tardi = self::unEsercizioDopoEChiuso($esercizio);
        // Lo stato con cui la chiusura è scritta: chi riporta l'ha già cambiato, e lo salva alla fine.
        if ($tardi && ! $chiusura->wasRecentlyCreated && $chiusura->getOriginal('stato') !== ChiusuraEsercizio::RIPORTO_RINVIATO) {
            return $prima->values()->all();
        }
        [$dove, $giorno] = $tardi ? [$nuovo, self::giornoNel($nuovo)] : [$esercizio, $esercizio->data_fine->format('Y-m-d')];
        $conti = self::conti((int) $chiusura->condominio_id);
        $conguagli = [];
        foreach ($riporto->righe as $r) {
            $conguagli[(int) $r['gestione_id']] = ($conguagli[(int) $r['gestione_id']] ?? 0) + (int) $r['conguaglio'] - (int) $r['chiesto_dopo'] - (int) $r['gia_portate']
                - (int) array_sum(array_column($r['personali'], 'importo'));
        }
        $gestioni = array_filter($riporto->gestioniLette(), fn (array $g) => ! $g['in_corso']);
        $esito = [];
        $sue = DB::table('esercizio_gestione')->where('esercizio_id', $esercizio->id)->pluck('gestione_id')->map(fn ($id) => (int) $id)->all();
        foreach ([...array_keys($gestioni), 0] as $g) {
            $sua = $gestioni[$g] ?? ['nome' => null, 'esercizi' => [(int) $esercizio->id], 'piani' => []];
            $costi = self::costi((int) $chiusura->condominio_id, $sua['esercizi'], $g ?: null);
            [$quote, $diPersone, $emesse] = self::quote((int) $chiusura->condominio_id, $sua['esercizi'], $g ?: null, $sua['piani'], $conti, $sue);
            $senzaVoce = $costi;
            $costi += $g === 0 ? self::costi((int) $chiusura->condominio_id, $sua['esercizi'], null, $sue) : 0;
            // I conguagli che il clic scriverà non sono ancora nel giornale: chi li legge soltanto li somma, come se ci fossero (l'anno dopo li somma più sotto).
            $manca = $quote - $costi + (! $riportato || ($soloLetto && ! $tardi) ? $conguagli[$g] ?? 0 : 0);
            if (! $soloLetto) {
                self::scrivi($chiusura, $dove, $giorno, $g ?: null,
                    'Chiusura ' . self::del($esercizio) . ', risultato dell\'anno' . ($sua['nome'] === null ? '' : ' — ' . $sua['nome']), [
                        [self::QUOTE, $manca, [], 'Risultato ' . self::del($esercizio)],
                        [self::RIPORTI, -$manca, [], 'Risultato ' . self::del($esercizio)],
                    ], $conti);
            }
            // Riportati tardi i conguagli sono già sui riporti, con la contropartita: del risultato resta ciò che non hanno chiuso.
            $importo = (int) ($prima[$g]['importo'] ?? 0) + $manca + ($tardi && $riportato ? $conguagli[$g] ?? 0 : 0);
            if ($importo !== 0) {
                $esito[] = ['gestione_id' => $g ?: null, 'gestione' => $sua['nome'], 'importo' => $importo, 'cause' => $g === 0
                    ? array_filter(['senza_voce' => -$senzaVoce, 'altra_gestione' => $senzaVoce - $costi, 'altro' => $importo + $costi], fn (int $c) => $c !== 0)
                    : self::leCause($importo, $g, $costi, (int) $sua['spese'], $diPersone, $emesse - (int) $sua['emesse'], $riporto)];
            }
        }

        return $esito;
    }

    /**
     * I costi di una gestione negli esercizi dati; senza la gestione, quelli senza una voce, o con `$tranne` quelli di ogni altra gestione.
     *
     * @param  list<int>  $esercizi
     * @param  list<int>|null  $tranne
     */
    private static function costi(int $condominioId, array $esercizi, ?int $gestioneId, ?array $tranne = null): int
    {
        return (int) DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
            ->leftJoin('conti as v', 'v.id', '=', 'rs.voce_spesa_id')->leftJoin('piani_conti as pc', 'pc.id', '=', 'v.piano_conto_id')
            ->whereNull('sc.deleted_at')->whereNull('cc.deleted_at')->where('sc.condominio_id', $condominioId)->whereIn('sc.esercizio_id', $esercizi)->where('sc.tipo_movimento', '<>', 'apertura')
            ->where('cc.tipo', 'costo')->tap(fn ($q) => match (true) {
                $gestioneId !== null => $q->where('pc.gestione_id', $gestioneId),
                $tranne !== null => $q->whereNotNull('pc.gestione_id')->whereNotIn('pc.gestione_id', $tranne),
                default => $q->whereNull('pc.gestione_id'),
            })
            ->sum(DB::raw("CASE WHEN rs.tipo_riga = 'dare' THEN rs.importo ELSE -rs.importo END"));
    }

    /**
     * Le quote di una gestione, quante di loro sono contributi chiesti a una persona sola, e quante le rate emesse dei piani contati.
     *
     * @param  list<int>  $esercizi
     * @param  list<int>  $piani  i piani che il conguaglio ha contato
     * @param  list<int>  $sue  le gestioni dell'esercizio: la riga senza gestione prende anche le quote di ogni altra
     * @return array{0:int, 1:int, 2:int}
     */
    private static function quote(int $condominioId, array $esercizi, ?int $gestioneId, array $piani, array $conti, array $sue): array
    {
        $righe = fn () => DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')->whereNull('sc.deleted_at')
            ->where('sc.condominio_id', $condominioId)->where('rs.conto_contabile_id', $conti[self::QUOTE] ?? 0);
        $somma = fn ($q) => (int) $q->sum(DB::raw("CASE WHEN rs.tipo_riga = 'avere' THEN rs.importo ELSE -rs.importo END"));
        // Di chi è un'emissione lo dice la rata delle sue righe.
        $delleRate = fn (array $ids) => fn ($q) => $q->selectRaw('1')->from('righe_scritture as x')->join('rate as r', 'r.id', '=', 'x.rata_id')->whereColumn('x.scrittura_id', 'sc.id')
            ->whereIn('r.piano_rate_id', $ids ?: [0]);
        $delRiparto = PianoRate::query()->where('condominio_id', $condominioId)->delRiparto()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $degliAddebiti = PianoRate::query()->where('condominio_id', $condominioId)->degliAddebiti()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $chiusure = DB::table('chiusure_degli_esercizi')->whereIn('esercizio_id', $esercizi)->pluck('id')->all();

        $emesse = $piani === [] ? 0 : $somma($righe()->whereExists($delleRate($piani)));
        // Il resto: le rettifiche, gli addebiti a una persona, e le scritture della chiusura di questi esercizi, ovunque siano state scritte.
        $altro = fn () => $righe()->where('sc.tipo_movimento', '<>', 'apertura')
            ->when($gestioneId === null, fn ($q) => $q->where(fn ($w) => $w->whereNull('sc.gestione_id')->orWhereNotIn('sc.gestione_id', $sue)), fn ($q) => $q->where('sc.gestione_id', $gestioneId))
            ->where(fn ($q) => $q->where(fn ($w) => $w->whereNull('sc.chiusura_id')->whereIn('sc.esercizio_id', $esercizi))->orWhereIn('sc.chiusura_id', $chiusure ?: [0]))
            ->whereNotExists($delleRate($delRiparto));
        $daEmettere = 0;
        if ($piani !== []) {
            $rate = DB::table('rate')->whereIn('piano_rate_id', $piani)->pluck('id')->all();
            foreach (array_chunk($rate, 100) as $gruppo) {
                foreach (RataQuote::query()->whereIn('rata_id', $gruppo)->whereNotNull('anagrafica_id')->whereNull('chiusura_id')->whereNull('scrittura_contabile_id')->where('stato', '!=', 'annullata')
                    ->orderBy('id')->get()->groupBy('rata_id') as $dellaRata) {
                    $daEmettere += (int) array_sum(array_column(RataQuote::scritturaDiEmissione($dellaRata, $conti[self::RIPORTI] ?? null), 'gestione'));
                }
            }
        }

        return [$emesse + $somma($altro()) + $daEmettere, $degliAddebiti === [] ? 0 : $somma($altro()->whereExists($delleRate($degliAddebiti))), $emesse];
    }

    /**
     * Perché il risultato non è zero, per la frase della pagina. Le cause si leggono dalla versione approvata: la loro somma è il risultato, e ciò che non si
     * spiega sta in `altro`. Le spese del giornale che il conguaglio non legge (le fatture contestate) sono di nessuno, non «dopo la versione».
     *
     * `emissioni`: le rate emesse valgono nel giornale più o meno delle quote del conguaglio. Prima della 1.10 l'emissione metteva fra le quote anche i saldi degli
     * anni prima, che adesso vanno dove erano: fra i riporti.
     *
     * @param  int  $lette  le spese che il conguaglio legge oggi
     * @param  int  $emissioni  quanto le rate emesse hanno nel giornale in più delle quote che il conguaglio legge
     * @return array<string,int> solo le cause diverse da zero
     */
    private static function leCause(int $importo, int $g, int $costi, int $lette, int $diPersone, int $emissioni, RiportoDellaChiusura $riporto): array
    {
        $v = $riporto->dellaVersione($g);
        $cause = [
            'dopo_la_versione' => $v['costi'] === null ? 0 : $v['costi'] - $lette,
            'di_nessuno' => $lette - $costi - $v['di_nessuno'],
            'contributi_di_una_persona' => $diPersone,
            'gia_versato' => -$v['gia_versato'],
            'righe_fuori' => -$v['fuori'],
            'emissioni' => $emissioni,
        ];
        $cause['altro'] = $importo - (int) array_sum($cause);

        return array_filter($cause, fn (int $c) => $c !== 0);
    }

    // --- Lo storno --------------------------------------------------------------------------------------------------------------------------

    /**
     * Una rettifica figlia per ogni scrittura della chiusura non ancora stornata: stessa data, stesso esercizio, righe al contrario. Si chiama con l'esercizio
     * già tornato terminato. Le figlie di un'emissione non ci sono: con un piano che ha preso il riporto l'approvazione non si annulla.
     */
    public static function storna(ChiusuraEsercizio $chiusura): void
    {
        $scritture = ScritturaContabile::with('righe')->where('chiusura_id', $chiusura->id)->where('tipo_movimento', TipoMovimentoContabile::CHIUSURA->value)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('scritture_contabili as st')->whereColumn('st.scrittura_padre_id', 'scritture_contabili.id')
                ->where('st.tipo_movimento', TipoMovimentoContabile::RETTIFICA->value)->whereNull('st.deleted_at'))->orderBy('id')->get();
        foreach ($scritture as $s) {
            $storno = ScritturaContabile::create(['condominio_id' => $s->condominio_id, 'esercizio_id' => $s->esercizio_id, 'gestione_id' => $s->gestione_id,
                'data_registrazione' => DateHelper::oggiUtente(), 'data_competenza' => $s->data_competenza->format('Y-m-d'), 'causale' => mb_substr('Storno ' . $s->numero_protocollo . ' — ' . $s->causale, 0, 255),
                'tipo_movimento' => TipoMovimentoContabile::RETTIFICA->value, 'stato' => 'registrata', 'scrittura_padre_id' => $s->id, 'chiusura_id' => $chiusura->id]);
            self::righe($storno, $s->righe->map(fn (RigaScrittura $r) => ['conto_contabile_id' => $r->conto_contabile_id, 'anagrafica_id' => $r->anagrafica_id,
                'immobile_id' => $r->immobile_id, 'riferimento_type' => $r->riferimento_type, 'riferimento_id' => $r->riferimento_id,
                'tipo_riga' => $r->tipo_riga === 'dare' ? 'avere' : 'dare', 'importo' => $r->importo, 'note' => $r->note])->all());
            DoubleEntryValidator::validateOrFail($storno->id);
        }
    }

    // --- Il giornale ------------------------------------------------------------------------------------------------------------------------

    /**
     * Una scrittura di chiusura. Ogni riga è [ruolo del conto, centesimi con il segno (positivo in DARE), persona e unità, nota]: le righe a zero si tolgono, e
     * senza righe la scrittura non nasce. Solo in un esercizio già approvato («Riporta il conguaglio») passa dall'uscita dichiarata della guardia.
     *
     * @param  list<array{0:string, 1:int, 2:array<string,?int>, 3:string}>  $righe
     */
    private static function scrivi(ChiusuraEsercizio $chiusura, Esercizio $esercizio, string $giorno, ?int $gestioneId, string $causale, array $righe, array $conti, ?int $padreId = null): void
    {
        $righe = array_values(array_filter($righe, fn (array $r) => $r[1] !== 0));
        if ($righe === []) {
            return;
        }
        foreach ($righe as [$ruolo]) {
            if (! isset($conti[$ruolo])) {
                throw new ChiusuraRifiutataException('conti', 'Manca un conto contabile del condominio (' . $ruolo . '): senza, la chiusura non si scrive nel giornale.');
            }
        }

        $registra = function () use ($chiusura, $esercizio, $giorno, $gestioneId, $causale, $righe, $conti, $padreId) {
            $scrittura = ScritturaContabile::create(['condominio_id' => $chiusura->condominio_id, 'esercizio_id' => $esercizio->id, 'gestione_id' => $gestioneId,
                'data_registrazione' => DateHelper::oggiUtente(), 'data_competenza' => $giorno, 'causale' => mb_substr($causale, 0, 255), 'tipo_movimento' => TipoMovimentoContabile::CHIUSURA->value,
                'stato' => 'registrata', 'scrittura_padre_id' => $padreId, 'chiusura_id' => $chiusura->id]);
            self::righe($scrittura, array_map(fn (array $r) => $r[2] + ['conto_contabile_id' => $conti[$r[0]], 'tipo_riga' => $r[1] > 0 ? 'dare' : 'avere', 'importo' => abs($r[1]),
                'note' => $r[3], 'anagrafica_id' => null, 'immobile_id' => null, 'riferimento_type' => null, 'riferimento_id' => null], $righe));
            DoubleEntryValidator::validateOrFail($scrittura->id);
        };
        $esercizio->scrivibile() ? $registra() : GuardiaDegliEsercizi::perLeScrittureDiChiusura($registra);
    }

    /**
     * Le righe di una scrittura appena creata, in blocco: una per persona vorrebbe dire centinaia di scritture sul database per un'emissione. La guardia
     * dell'esercizio chiuso ha già guardato la scrittura.
     *
     * @param  list<array<string,mixed>>  $righe  tutte con le stesse colonne
     */
    private static function righe(ScritturaContabile $scrittura, array $righe): void
    {
        $ora = now();
        foreach (array_chunk($righe, 200) as $blocco) {
            RigaScrittura::insert(array_map(fn (array $r) => $r + ['scrittura_id' => (int) $scrittura->id, 'created_at' => $ora, 'updated_at' => $ora], $blocco));
        }
    }

    /** Il giorno delle scritture nel nuovo esercizio: oggi, dentro il suo periodo. */
    private static function giornoNel(Esercizio $nuovo): string
    {
        return max($nuovo->data_inizio->format('Y-m-d'), min(DateHelper::oggiUtente(), $nuovo->data_fine->format('Y-m-d')));
    }

    /** @return array<string,int> ruolo => id del conto */
    private static function conti(int $condominioId): array
    {
        return ContoContabile::where('condominio_id', $condominioId)->whereIn('ruolo', [self::CREDITI, self::QUOTE, self::RIPORTI, self::ANTICIPI])->whereNull('deleted_at')->orderByDesc('id')
            ->pluck('id', 'ruolo')->map(fn ($id) => (int) $id)->all();
    }
}
