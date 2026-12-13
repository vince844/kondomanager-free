<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Riparto;

use App\Enums\NaturaGestione;
use App\Models\Esercizio;
use App\Models\Gestione;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use App\Services\Gestionale\MillesimiDellEsercizio;

/**
 * La fine di un'opera non cambia ciò che un rendiconto approvato ha detto (1.13.0-beta.3, Coda 1038, decisione 1299). Un anno approvato ha già deciso che
 * cosa fa dell'opera: l'ha conguagliata, o l'ha detta in corso. Spostare la fine dopo farebbe rifare il conguaglio un'altra volta, o mai:
 *
 * - già conguagliata: la fine resta quella, e le spese e le rate che arrivano dopo si conguagliano nel loro anno;
 * - in corso: la fine può andare solo dopo quell'anno. Un'opera finita a dicembre 2026, con il 2026 approvato, si chiude dal 01/01/2027, e il giorno vero
 *   sta nelle note;
 * - finita prima: resta prima di quell'anno.
 *
 * La stagione ha la sua regola ({@see DateDellaStagione}).
 */
final class DateDellOpera
{
    /** Perché la fine o il tipo nuovi non si possono scrivere, con la strada; null se si può. */
    public static function rifiuto(Gestione $gestione, ?string $fine, ?string $tipo = null): ?string
    {
        $approvati = self::approvati($gestione);
        if ($approvati === []) {
            return null;
        }
        $opera = NaturaGestione::daStringa($gestione->tipo) === NaturaGestione::Straordinaria;
        if ($tipo !== null && (NaturaGestione::daStringa($tipo) === NaturaGestione::Straordinaria) !== $opera) {
            return 'Il rendiconto ' . self::anno($approvati[0]) . ' è approvato con «' . $gestione->nome . '» come gestione ' . ($opera ? 'straordinaria' : 'ordinaria')
                . ': il tipo non si cambia più. Se serve un\'altra gestione, creane una nuova.';
        }
        $oggi = self::giorno($gestione->data_fine);
        $nuova = self::giorno($fine);
        if (! $opera || $nuova === $oggi) {
            return null;
        }
        foreach ($approvati as $e) {
            $prima = self::stato($oggi, $e);
            if ($prima === 'finita' || $prima !== self::stato($nuova, $e)) {
                return self::frase($gestione, $e, $prima);
            }
        }

        return null;
    }

    /**
     * Che cosa dice la pagina della gestione accanto alla fine: ferma, o solo dopo un giorno. Null se la fine è libera.
     *
     * @return array{ferma: bool, frase: string}|null
     */
    public static function perLaPagina(Gestione $gestione): ?array
    {
        if (NaturaGestione::daStringa($gestione->tipo) !== NaturaGestione::Straordinaria) {
            return null;
        }
        $oggi = self::giorno($gestione->data_fine);
        $inCorso = null;
        foreach (self::approvati($gestione) as $e) {
            if (self::stato($oggi, $e) === 'finita') {
                return ['ferma' => true, 'frase' => self::frase($gestione, $e, 'finita')];
            }
            $inCorso = self::stato($oggi, $e) === 'in_corso' ? $e : $inCorso;
        }

        return $inCorso === null ? null : ['ferma' => false, 'frase' => 'Il rendiconto ' . self::anno($inCorso) . ' è approvato con i lavori in corso: la fine va dopo il '
            . self::data($inCorso->data_fine) . '.'];
    }

    private static function frase(Gestione $gestione, Esercizio $e, string $stato): string
    {
        return match ($stato) {
            'finita' => '«' . $gestione->nome . '» è già conguagliata nel rendiconto ' . self::anno($e) . ', che è approvato: la fine resta il ' . self::data($gestione->data_fine)
                . '. Le spese scritte dopo la fine si conguagliano nel loro anno.',
            'in_corso' => 'Il rendiconto ' . self::anno($e) . ' è approvato con «' . $gestione->nome . '» in corso: la fine va dopo il ' . self::data($e->data_fine)
                . ', e il conguaglio si fa in quell\'anno. Il giorno vero scrivilo nelle note.',
            default => 'Il rendiconto ' . self::anno($e) . ' è approvato con «' . $gestione->nome . '» già finita: la fine resta prima del ' . self::data($e->data_inizio) . '.',
        };
    }

    /** La regola di `ConsuntivoPerPersona::opera()`, sulla sola data. */
    private static function stato(?string $fine, Esercizio $e): string
    {
        return match (true) {
            $fine === null || $fine > self::giorno($e->data_fine) => 'in_corso',
            $fine < self::giorno($e->data_inizio) => 'finita_prima',
            default => 'finita',
        };
    }

    /** @return list<Esercizio> gli esercizi approvati della gestione, dal più vecchio */
    private static function approvati(Gestione $gestione): array
    {
        return Esercizio::join('esercizio_gestione as eg', 'eg.esercizio_id', '=', 'esercizi.id')->where('eg.gestione_id', $gestione->id)->orderBy('esercizi.data_inizio')
            ->get(['esercizi.*'])->filter(fn (Esercizio $e) => MillesimiDellEsercizio::approvato($e))->values()->all();
    }

    private static function anno(Esercizio $e): string
    {
        return AperturaDellEsercizio::anno($e);
    }

    private static function giorno(mixed $data): ?string
    {
        return $data === null || $data === '' ? null : substr($data instanceof \DateTimeInterface ? $data->format('Y-m-d') : (string) $data, 0, 10);
    }

    private static function data(mixed $data): string
    {
        return implode('/', array_reverse(explode('-', (string) self::giorno($data))));
    }
}
