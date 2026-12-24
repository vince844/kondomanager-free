<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

use App\Helpers\MoneyHelper;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;

/**
 * Su una riga dell'incasso l'amministratore ha messo più di quanto il pagante deve su quella rata (Coda 754 (7)).
 *
 * Cercando per unità la riga raccoglie le quote di tutti quelli che hanno l'unità: Paolo, compratore, deve € 100,00 sulla rata 1, Giulia, venditrice,
 * € 300,00, e la riga porta € 400,00. Il motore salda solo le quote del pagante (`StoreIncassoRateAction::execute`, il ciclo delle righe): la parte che
 * restava non aveva dove andare e si perdeva, la scrittura usciva con dare € 400,00 e avere € 100,00, e il controllo della partita doppia la fermava con
 * un'eccezione semplice, cioè una pagina 500 che buttava via la distribuzione fatta a mano. La guardia vicina (`DebitoNonDelPaganteException`) scatta
 * solo se il pagante non ha nessuna quota sulla rata.
 *
 * Sale dentro la transazione, al posto della parte che si perdeva: niente resta scritto, e il controller la mostra nella fascia «Incasso non registrato»
 * come le altre guardie della famiglia. La frase dice quanto deve il pagante, di chi è il resto e come registrarlo.
 */
class IncassoOltreLaQuotaException extends IncassoNonRegistrabileException
{
    /** Coda 1120: il modulo non ha proposto «Rimetti in ordine» per questa richiesta ({@see eIlModuloNonLoPropone()}). */
    private bool $nonProposto = false;

    /**
     * @param  string  $pagante  il nome del pagante
     * @param  int|string  $numeroRata  il numero della rata della riga
     * @param  int  $deveCents  quanto il pagante doveva su quella rata prima dell'incasso
     * @param  int  $inseritoCents  l'importo della riga
     * @param  list<string>  $altri  chi altro ha una quota ancora da pagare sulla stessa rata e sulla stessa unità
     * @param  int  $altriDevonoCents  quanto devono ancora, insieme
     * @param  ?string  $chiHaVersato  chi ha versato per il pagante («Versato da»), se è un'altra persona
     * @param  ?string  $riportataNel  dove la chiusura dell'esercizio ha portato la rata del pagante («2027»; vuoto se non si legge): senza il campo la rata non è riportata
     * @param  list<array{data:string, importo:int, esercizio:string, stato:string}>  $inUnAnnoChiuso  i versamenti con una data dopo quella dell'incasso che hanno
     *                                                                                             pagato la rata e stanno in un esercizio approvato o bloccato (Coda
     *                                                                                             1120): la data «25/02/2026», quanto hanno messo sulla rata in
     *                                                                                             centesimi, il nome dell'esercizio e il suo stato
     * @param  ?string  $unita  l'unità con cui si è cercato («Int. 1»), se la ricerca era per unità: le cifre sono quelle del pagante su quell'unità
     */
    public function __construct(
        protected string $pagante,
        protected int|string $numeroRata,
        protected int $deveCents,
        protected int $inseritoCents,
        protected array $altri = [],
        protected int $altriDevonoCents = 0,
        protected ?string $chiHaVersato = null,
        protected ?string $riportataNel = null,
        protected array $inUnAnnoChiuso = [],
        protected ?string $unita = null,
    ) {
        parent::__construct($this->frase());
    }

    /**
     * Coda 1120: il modulo, con la sua regola ({@see \App\Services\Gestionale\Incassi\OrdineDelleDate::propostaDelModulo()}), non ha proposto «Rimetti in
     * ordine» per questa richiesta. Se un versamento di un anno approvato o bloccato ha pagato la rata, la frase aggiunge che per questo qui non c'è. Lo dice
     * il controller del modulo, che ha appena applicato la regola: l'azione non sa se la richiesta arriva da lì o da «Rimetti in ordine».
     */
    public function eIlModuloNonLoPropone(): static
    {
        $this->nonProposto = true;
        $this->message = $this->frase();

        return $this;
    }

    private function frase(): string
    {
        // 1.13.0-beta.3: la rata del pagante è stata portata nel nuovo esercizio dalla chiusura: non «non deve più niente», ma dove va il versamento.
        if ($this->riportataNel !== null && $this->deveCents === 0) {
            $nel = $this->riportataNel !== '' ? 'nel ' . $this->riportataNel : 'nel nuovo esercizio';
            $del = $this->riportataNel !== '' ? 'del ' . $this->riportataNel : 'del nuovo esercizio';

            return "La rata {$this->numeroRata} è stata riportata {$nel}: registra il versamento su una rata {$del}.";
        }

        $versante = $this->chiHaVersato ?? $this->pagante;
        $inPiuCents = max(0, $this->inseritoCents - $this->deveCents);
        $deve = MoneyHelper::format($this->deveCents);
        $inPiu = MoneyHelper::format($inPiuCents);
        $sullaRata = "sulla rata n. {$this->numeroRata}" . ($this->unita !== null && $this->unita !== '' ? " per l'unità {$this->unita}" : '');
        $apertura = ($this->deveCents > 0
                ? "{$this->pagante} deve ancora {$deve} {$sullaRata}"
                : "{$this->pagante} non deve più niente {$sullaRata}")
            . ' e hai inserito ' . MoneyHelper::format($this->inseritoCents) . '.';

        $fermi = $this->restanoFermi();

        if (count($this->altri) === 1 && $inPiuCents <= $this->altriDevonoCents) {
            $altro = $this->altri[0];

            return "{$apertura} I {$inPiu} in più sono di {$altro}, che ha una quota su questa rata: registra {$deve} a nome di "
                . "{$this->pagante} e {$inPiu} a nome di {$altro}, con «Versato da» {$versante} se il versamento è suo.{$fermi}";
        }

        if ($this->altri !== []) {
            return "{$apertura} I {$inPiu} in più non sono suoi: su questa rata hanno una quota anche " . implode(', ', $this->altri)
                . ', che devono ancora ' . MoneyHelper::format($this->altriDevonoCents) . ". Registra {$deve} a nome di {$this->pagante} e il resto a nome "
                . "di ciascuno di loro, con «Versato da» {$versante} se il versamento è suo.{$fermi}";
        }

        return $apertura . ($this->deveCents > 0 ? " Sulla riga scrivi {$deve}" : ' Togli l\'importo dalla riga')
            . ": con lo stesso importo versato, i {$inPiu} in più diventano la parte in più (eccedenza), un credito di {$versante}.{$fermi}";
    }

    /**
     * Coda 1120: i versamenti con una data dopo che hanno pagato la rata e stanno in un esercizio approvato o bloccato. Restano dove sono anche con «Rimetti in
     * ordine» (1380 (2)): la riga dice quanto hanno pagato della rata, dove stanno e perché restano; «qui non c'è» solo se il modulo non l'ha proposto. Un gruppo
     * per esercizio, nell'ordine delle date, ogni data una volta sola. Con uno spazio davanti; vuota se non c'è un versamento così.
     */
    private function restanoFermi(): string
    {
        if ($this->inUnAnnoChiuso === []) {
            return '';
        }
        $gruppi = [];
        foreach ($this->inUnAnnoChiuso as $v) {
            $g = &$gruppi[$v['esercizio'] . '|' . $v['stato']];
            $g ??= ['esercizio' => $v['esercizio'], 'stato' => $v['stato'], 'date' => [], 'quanti' => 0, 'importo' => 0];
            $g['date'][$v['data']] = 'del ' . $v['data'];
            $g['quanti']++;
            $g['importo'] += (int) $v['importo'];
            unset($g);
        }
        $frasi = array_map(fn (array $g) => ($g['quanti'] === 1 ? 'Il versamento ' . self::elenco($g['date']) . ' ha pagato '
                : 'I versamenti ' . self::elenco($g['date']) . ' hanno pagato ') . MoneyHelper::format($g['importo']) . " della rata n. {$this->numeroRata}, "
            . AperturaDellEsercizio::nominato($g['esercizio'], 'nel') . ", {$g['stato']}", array_values($gruppi));
        $stati = array_values(array_unique(array_column($this->inUnAnnoChiuso, 'stato')));
        sort($stati);
        $regola = 'un esercizio ' . implode(' o ', $stati) . ' non si rimette in ordine';
        $restano = match (true) {
            count($frasi) > 1 => 'questi versamenti restano dove sono',
            count($this->inUnAnnoChiuso) > 1 => 'i versamenti restano dove sono',
            default => 'il versamento resta dov\'è',
        };
        $frase = count($frasi) === 1
            ? "{$frasi[0]}: {$regola}, e {$restano} anche con «Rimetti in ordine»."
            : implode('. ', $frasi) . '. ' . ucfirst($regola) . ", e {$restano} anche con «Rimetti in ordine».";

        return ' ' . $frase . ($this->nonProposto ? ' Per questo «Rimetti in ordine» qui non c\'è.' : '');
    }

    /** @param  array<array-key, string>  $parti  «del 25/02/2026», «del 10/03/2026» → «del 25/02/2026 e del 10/03/2026» */
    private static function elenco(array $parti): string
    {
        $parti = array_values($parti);

        return count($parti) === 1 ? $parti[0] : implode(', ', array_slice($parti, 0, -1)) . ' e ' . end($parti);
    }

    public function campo(): string
    {
        return 'importo_totale';
    }
}
