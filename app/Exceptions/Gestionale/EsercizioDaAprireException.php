<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

use App\Models\Esercizio;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Il rifiuto «apri il 2027» (decisioni 1095, 1123, 1125; la frase della data rifinita dalla 1151): una data dopo la fine dell'esercizio in corso non cade in nessun esercizio, e un esercizio dopo
 * quello in corso non nasce dalla funzione unica (`CreazioneDellEsercizio`; la pagina «Nuovo esercizio» non c'è più, decisione 1216). In tutti e due i
 * casi si apre il prossimo, con l'apertura guidata.
 *
 * La forma lato server (1125): il codice stabile `esercizio_da_aprire`, la frase, l'esercizio da aprire (`daAprire`, `dal`, `al`) e l'esercizio in corso.
 * Una pagina lo riceve come errore del modulo sotto la chiave del codice (`perLaPagina()`); il componente comune che lo mostra come il pulsante «Apri il
 * 2027» è della tappa 3, e legge l'etichetta da `dati()` o la ricalcola con `prossimoDopo()`.
 */
final class EsercizioDaAprireException extends RifiutoDellEsercizioDellaData
{
    public const CODICE = 'esercizio_da_aprire';

    public function __construct(
        string $messaggio,
        public readonly Esercizio $inCorso,
        /** L'etichetta dell'esercizio da aprire: «2027», o «2027/2028» per un anno che sta in due anni di calendario. */
        public readonly string $daAprire,
        /** Il suo primo giorno, Y-m-d: il giorno dopo la fine dell'esercizio in corso. */
        public readonly string $dal,
        /** Il suo ultimo giorno, Y-m-d: dodici mesi dopo. */
        public readonly string $al,
    ) {
        parent::__construct($messaggio);
    }

    /**
     * Decisione 1095, frase rifinita dalla 1151 (la frase della bozza approvata): «Il 04/01/2027 non cade in nessun esercizio: il 2026 è finito il
     * 31/12/2026. Apri il 2027 e registra di nuovo.» L'esercizio in corso si dice con l'etichetta delle sue date («2026», o «2026/2027» per un periodo
     * che tocca due anni), come il prossimo.
     */
    public static function perLaData(Esercizio $inCorso, string $giorno): self
    {
        $prossimo = self::prossimoDopo($inCorso);
        $etichetta = self::etichetta(CarbonImmutable::parse($inCorso->data_inizio->toDateString()), CarbonImmutable::parse($inCorso->data_fine->toDateString()));
        $messaggio = 'Il ' . CarbonImmutable::parse($giorno)->format('d/m/Y') . " non cade in nessun esercizio: il {$etichetta} è finito il "
            . $inCorso->data_fine->format('d/m/Y') . ". Apri il {$prossimo['etichetta']} e registra di nuovo.";

        return new self($messaggio, $inCorso, $prossimo['etichetta'], $prossimo['dal'], $prossimo['al']);
    }

    /** Decisione 1123: un esercizio dopo quello in corso nasce solo dall'apertura, non dalla funzione unica (l'importazione mostra questa frase). */
    public static function perIlNuovoEsercizio(Esercizio $inCorso): self
    {
        $prossimo = self::prossimoDopo($inCorso);
        $messaggio = "L'esercizio dopo quello in corso («{$inCorso->nome}») non si crea da qui: si apre con «Apri il {$prossimo['etichetta']}» "
            . "dall'elenco degli esercizi, dal " . CarbonImmutable::parse($prossimo['dal'])->format('d/m/Y') . '.';

        return new self($messaggio, $inCorso, $prossimo['etichetta'], $prossimo['dal'], $prossimo['al']);
    }

    /**
     * L'esercizio che viene dopo quello in corso: dal giorno dopo la sua fine, per dodici mesi (decisione 1091). L'etichetta è l'anno, o i due anni per un
     * periodo che ne tocca due.
     *
     * @return array{etichetta: string, dal: string, al: string}
     */
    public static function prossimoDopo(Esercizio $inCorso): array
    {
        $dal = CarbonImmutable::parse($inCorso->data_fine->toDateString())->addDay();
        $al = $dal->addYear()->subDay();

        return [
            'etichetta' => self::etichetta($dal, $al),
            'dal' => $dal->toDateString(),
            'al' => $al->toDateString(),
        ];
    }

    /** L'etichetta di un periodo: l'anno («2027»), o i due anni («2027/2028») per un periodo che ne tocca due. */
    private static function etichetta(CarbonImmutable $dal, CarbonImmutable $al): string
    {
        return $dal->year === $al->year ? (string) $dal->year : $dal->year . '/' . $al->year;
    }

    public function codice(): string
    {
        return self::CODICE;
    }

    /**
     * L'errore per il modulo della pagina: sotto la chiave del codice, la frase, una riga sola (decisione 1125). L'esercizio da aprire, il suo primo e il
     * suo ultimo giorno (B8 della tappa 2), per il componente della tappa 3 che mostra «Apri il 2027» con le date già scritte, stanno fuori dagli errori:
     * le pagine che mostrano tutti gli errori li mostrerebbero come tre righe («2027», «2027-01-01», «2027-12-31»; scettico della tappa 2, B7).
     * - una pagina (Inertia o un modulo): nel flash `esercizio_da_aprire`, che `HandleInertiaRequests` passa in `flash.esercizio_da_aprire`;
     * - una richiesta JSON: nella risposta, nella chiave `esercizio_da_aprire` accanto a `message` ed `errors`.
     */
    public function perLaPagina(): ValidationException
    {
        $errore = ValidationException::withMessages([self::CODICE => $this->getMessage()]);
        $richiesta = request();
        if ($richiesta->expectsJson()) {
            $errore->response = response()->json(['message' => $this->getMessage(), 'errors' => $errore->errors(), self::CODICE => $this->perIlPulsante()],
                $errore->status);
        } elseif (app()->bound('session')) {
            session()->flash(self::CODICE, $this->perIlPulsante());
        }

        return $errore;
    }

    /** @return array{da_aprire: string, dal: string, al: string} i dati del pulsante «Apri il 2027» (1125): l'etichetta, il primo e l'ultimo giorno */
    public function perIlPulsante(): array
    {
        return ['da_aprire' => $this->daAprire, 'dal' => $this->dal, 'al' => $this->al];
    }

    /** @return array{codice: string, messaggio: string, da_aprire: string, dal: string, al: string, esercizio_in_corso_id: int} */
    public function dati(): array
    {
        return ['codice' => self::CODICE, 'messaggio' => $this->getMessage(), 'da_aprire' => $this->daAprire, 'dal' => $this->dal, 'al' => $this->al,
            'esercizio_in_corso_id' => (int) $this->inCorso->id];
    }
}
