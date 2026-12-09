<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Esercizio;
use Illuminate\Support\Collection;

/**
 * Decisione 1116: il conguaglio di un esercizio terminato, non ancora approvato, si calcola con le tabelle di oggi. Cambiare i millesimi di una tabella,
 * o le tabelle di una voce, mentre c'è un terminato cambia anche il suo conguaglio: prima di salvare l'amministratore lo vede, con le cifre, e conferma.
 *
 * Come si calcolano le cifre: il conguaglio per persona e per unità di ogni esercizio terminato (`ConsuntivoPerPersona::perEsercizio`, le righe delle
 * gestioni e quelle da altre gestioni) si legge prima del cambio (`prima()`), e di nuovo dentro la transazione che ha già scritto il cambio e non è
 * ancora confermata (`frase()`). Se una cifra cambia, chi chiama annulla la transazione e chiede la conferma; con la conferma salva come prima.
 * Il confronto è per persona e per unità (decisione 1141 (c)): Rossi con l'Interno 4 e l'Interno 5, e 20 millesimi dal 4 al 5, ha lo stesso totale,
 * ma il rendiconto per unità del terminato cambia. La frase dice la persona quando cambia il suo totale, l'unità quando cambia solo quella.
 * Un esercizio approvato non entra: il riporto legge le cifre ferme della sua versione.
 */
final class MillesimiConIlTerminato
{
    /** Il campo della richiesta con la conferma, e la chiave dell'errore che la chiede. */
    public const CAMPO = 'conferma_terminato';

    /** @param Collection<int, Esercizio> $terminati @param array<int, array<int, array<int, int>>> $prima esercizio => [persona => [unità => centesimi]] */
    private function __construct(private readonly Collection $terminati, private readonly array $prima) {}

    /** Le cifre di prima; null se il condominio non ha un esercizio terminato. */
    public static function prima(int $condominioId): ?self
    {
        $terminati = Esercizio::query()->where('condominio_id', $condominioId)->where('stato', Esercizio::TERMINATO)->orderBy('data_inizio')->get();
        if ($terminati->isEmpty()) {
            return null;
        }

        return new self($terminati, $terminati->mapWithKeys(fn (Esercizio $e) => [(int) $e->id => self::perUnita($e)])->all());
    }

    /**
     * Dopo il cambio, dentro la transazione: la frase con chi cambia di più, o null se il conguaglio di nessun terminato cambia. Caso: «Il conguaglio
     * dell'esercizio «Esercizio 2026», terminato, non è ancora approvato e si calcola con le tabelle di oggi: cambiandole ora cambia anche il suo.
     * Chi cambia di più: il conguaglio di Rossi sale di € 200,00 (da € 1.000,00 a € 1.200,00).»
     */
    public function frase(): ?string
    {
        foreach ($this->terminati as $e) {
            $primaPerUnita = $this->prima[(int) $e->id] ?? [];
            $dopoPerUnita = self::perUnita($e->fresh() ?? $e);
            $prima = array_map('array_sum', $primaPerUnita);
            $dopo = array_map('array_sum', $dopoPerUnita);
            $differenze = [];
            foreach (array_unique([...array_keys($prima), ...array_keys($dopo)]) as $aid) {
                $d = ($dopo[$aid] ?? 0) - ($prima[$aid] ?? 0);
                if ($d !== 0) {
                    $differenze[$aid] = $d;
                }
            }
            if ($differenze === []) {
                $frase = self::fraseDellUnita($e, $primaPerUnita, $dopoPerUnita);
                if ($frase !== null) {
                    return $frase;
                }
                continue;
            }
            uksort($differenze, fn ($a, $b) => abs($differenze[$b]) <=> abs($differenze[$a]) ?: $a <=> $b);
            $chi = (int) array_key_first($differenze);
            $nome = (string) (Anagrafica::whereKey($chi)->value('nome') ?? 'una persona');
            $d = $differenze[$chi];
            $altri = count($differenze) - 1;

            return 'Il conguaglio dell\'esercizio ' . $e->nomeEStato() . ', non è ancora approvato e si calcola con le tabelle di oggi: cambiandole ora cambia anche il suo. '
                . 'Chi cambia di più: ' . self::comeCambia('di ' . $nome, (int) ($prima[$chi] ?? 0), (int) ($dopo[$chi] ?? 0))
                . ($altri > 0 ? '; cambia anche per ' . ($altri === 1 ? 'un\'altra persona' : $altri . ' altre persone') : '') . '.';
        }

        return null;
    }

    /**
     * Il totale di una persona non cambia, ma il conguaglio di una sua unità sì (decisione 1141 (c)): «Chi cambia di più: il conguaglio di Rossi per
     * l'unità «Interno 4» scende di € 200,00 (da € 1.000,00 a € 800,00), e il suo totale non cambia; cambia anche per un'altra unità.» Null se nessuna
     * unità cambia.
     *
     * @param array<int, array<int, int>> $prima @param array<int, array<int, int>> $dopo persona => [unità => centesimi]
     */
    private static function fraseDellUnita(Esercizio $e, array $prima, array $dopo): ?string
    {
        $differenze = [];
        foreach (array_unique([...array_keys($prima), ...array_keys($dopo)]) as $aid) {
            foreach (array_unique([...array_keys($prima[$aid] ?? []), ...array_keys($dopo[$aid] ?? [])]) as $uid) {
                $d = ($dopo[$aid][$uid] ?? 0) - ($prima[$aid][$uid] ?? 0);
                if ($d !== 0) {
                    $differenze[] = ['persona' => (int) $aid, 'unita' => (int) $uid, 'd' => $d];
                }
            }
        }
        if ($differenze === []) {
            return null;
        }
        usort($differenze, fn ($a, $b) => abs($b['d']) <=> abs($a['d']) ?: [$a['persona'], $a['unita']] <=> [$b['persona'], $b['unita']]);
        ['persona' => $aid, 'unita' => $uid, 'd' => $d] = $differenze[0];
        $nome = (string) (Anagrafica::whereKey($aid)->value('nome') ?? 'una persona');
        $unita = (string) (\App\Models\Immobile::whereKey($uid)->value('nome') ?? 'un\'unità');
        $altre = count($differenze) - 1;

        return 'Il conguaglio dell\'esercizio ' . $e->nomeEStato() . ', non è ancora approvato e si calcola con le tabelle di oggi: cambiandole ora cambia anche il suo. '
            . 'Chi cambia di più: ' . self::comeCambia('di ' . $nome . ' per l\'unità «' . $unita . '»', (int) ($prima[$aid][$uid] ?? 0), (int) ($dopo[$aid][$uid] ?? 0)) . ', e il suo totale non cambia'
            . ($altre > 0 ? '; cambia anche per ' . ($altre === 1 ? self::laSolaAltra($differenze[1], $aid) : $altre . ' altre unità') : '') . '.';
    }

    /**
     * L'altra unità quando è una sola, con il nome (la (p) della prova insieme della 1.13.0-beta.2): «l'unità «Interno 7»», e di chi se non è la stessa
     * persona. @param array{persona: int, unita: int, d: int} $altra
     */
    private static function laSolaAltra(array $altra, int $chiPrima): string
    {
        $unita = \App\Models\Immobile::whereKey($altra['unita'])->value('nome');
        if ($unita === null) {
            return 'un\'altra unità';
        }
        $di = $altra['persona'] === $chiPrima ? '' : ' di ' . (string) (Anagrafica::whereKey($altra['persona'])->value('nome') ?? 'un\'altra persona');

        return 'l\'unità «' . $unita . '»' . $di;
    }

    /** Il conguaglio per persona dell'esercizio, in centesimi (positivo = debito): le righe delle gestioni e quelle da altre gestioni. @return array<int, int> */
    public static function conguagli(Esercizio $esercizio): array
    {
        return array_map('array_sum', self::perUnita($esercizio));
    }

    /** Il conguaglio per persona e per unità dell'esercizio, in centesimi: le righe delle gestioni e quelle da altre gestioni. @return array<int, array<int, int>> */
    private static function perUnita(Esercizio $esercizio): array
    {
        $letto = app(ConsuntivoPerPersona::class)->perEsercizio($esercizio);
        $per = [];
        foreach ($letto['persone'] ?? [] as $perPersona) {
            foreach ($perPersona as $aid => $perUnita) {
                foreach ($perUnita as $uid => $riga) {
                    $per[(int) $aid][(int) $uid] = ($per[(int) $aid][(int) $uid] ?? 0) + (int) ($riga['conguaglio'] ?? 0);
                }
            }
        }
        foreach ($letto['da_altre_gestioni']['persone'] ?? [] as $aid => $perUnita) {
            foreach ($perUnita as $uid => $riga) {
                $per[(int) $aid][(int) $uid] = ($per[(int) $aid][(int) $uid] ?? 0) + (int) ($riga['conguaglio'] ?? 0);
            }
        }

        return $per;
    }

    /**
     * «il conguaglio di Rossi sale di € 200,00 (da € 1.000,00 a € 1.200,00)»; con le cifre a credito (tutte e due zero o sotto) la frase dice il credito,
     * senza segni meno (1.13.0-beta.2, la (i) della prova insieme): «il credito di Rossi sale di € 20,00 (da € 500,00 a € 520,00)».
     */
    private static function comeCambia(string $di, int $prima, int $dopo): string
    {
        if ($prima <= 0 && $dopo <= 0) {
            return 'il credito ' . $di . ' ' . ($dopo < $prima ? 'sale' : 'scende') . ' di ' . MoneyHelper::format(abs($dopo - $prima))
                . ' (da ' . MoneyHelper::format(abs($prima)) . ' a ' . MoneyHelper::format(abs($dopo)) . ')';
        }

        return 'il conguaglio ' . $di . ' ' . ($dopo > $prima ? 'sale' : 'scende') . ' di ' . MoneyHelper::format(abs($dopo - $prima))
            . ' (da ' . MoneyHelper::format($prima) . ' a ' . MoneyHelper::format($dopo) . ')';
    }
}
