<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\PianoRate;

use App\Models\Gestionale\PianoRate;
use Closure;
use Illuminate\Validation\ValidationException;
use LogicException;

final class RipartizionePregresso
{
    /** La rata scelta deve avere una scadenza anche quando la ricorrenza si ferma prima del previsto. */
    public static function convalida(array $regole, int $numeroRate): void
    {
        foreach ($regole as $segno => $regola) {
            if ($regola['modo'] === 'rata' && $regola['rata'] > $numeroRate) {
                throw ValidationException::withMessages([
                    "pregresso.$segno.rata" => 'Scegli una rata con una scadenza nel calendario del piano.',
                ]);
            }
        }
    }

    /** @param Closure(int, int): int $quotaOrdinaria Riceve il totale della gestione e il numero della rata. */
    public static function rate(PianoRate $piano, array $saldi, array $totali, int $numeroRate, Closure $quotaOrdinaria): array
    {
        $debiti = $piano->regolaPregresso('debiti');
        $crediti = $piano->regolaPregresso('crediti');
        self::convalida(compact('debiti', 'crediti'), $numeroRate);

        $rate = [];
        foreach ($saldi as $persona => $immobili) {
            foreach ($immobili as $unita => $dati) {
                $fonti = $dati['meta_storico'];
                $addebiti = array_values(array_filter($fonti, fn (array $meta) => $meta['importo_assegnato'] > 0));
                $accrediti = array_values(array_filter($fonti, fn (array $meta) => $meta['importo_assegnato'] < 0));
                $debito = array_sum(array_column($addebiti, 'importo_assegnato'));
                $credito = array_sum(array_column($accrediti, 'importo_assegnato'));

                if ($numeroRate === 0 && (($debito && $debiti['modo'] !== 'rata_zero') || ($credito && $crediti['modo'] !== 'rata_zero'))) {
                    throw ValidationException::withMessages(['pregresso' => 'Il calendario deve produrre almeno una scadenza per distribuire i saldi pregressi.']);
                }
                $residuo = -$credito;
                $totale = (int) ($totali[$persona][$unita] ?? 0);
                $partiDebito = $partiCredito = [];
                for ($rata = 0; $rata <= $numeroRate; $rata++) {
                    $partiDebito[$rata] = self::quotaFissa($debiti, $debito, $numeroRate, $rata);
                    if ($crediti['modo'] === 'esaurimento') {
                        $capienza = $rata > 0 ? max(0, $quotaOrdinaria($totale, $rata) + $partiDebito[$rata]) : 0;
                        $scalato = $rata === $numeroRate && $rata > 0 ? $residuo : min($residuo, $capienza);
                        $partiCredito[$rata] = -$scalato;
                        $residuo -= $scalato;
                    } else {
                        $partiCredito[$rata] = self::quotaFissa($crediti, $credito, $numeroRate, $rata);
                    }
                }

                $storicoDebiti = self::storicoPerRata($addebiti, $partiDebito);
                $storicoCrediti = self::storicoPerRata($accrediti, $partiCredito);
                foreach ($partiDebito as $rata => $parte) {
                    if ($parte === 0 && $partiCredito[$rata] === 0) {
                        continue;
                    }
                    $rate[$rata][$persona][$unita] = [
                        'importo' => $parte + $partiCredito[$rata],
                        'meta_storico' => [...($storicoDebiti[$rata] ?? []), ...($storicoCrediti[$rata] ?? [])],
                    ];
                }
            }
        }

        return $rate;
    }

    public static function quotaFissa(array $regola, int $importo, int $numeroRate, int $rata): int
    {
        return match ($regola['modo']) {
            'rata_zero' => $rata === 0 ? $importo : 0,
            'prima_rata' => $rata === 1 ? $importo : 0,
            'rata' => $rata === (int) $regola['rata'] ? $importo : 0,
            'tutte_rate' => $rata > 0 ? GenerateRateQuotesAction::fettina($importo, $numeroRate, $rata) : 0,
        };
    }

    /**
     * Le quote sono già ripartite per segno. Si attribuiscono ai saldi di origine nell'ordine
     * ricevuto, così anche una quota con debito e credito insieme spiega entrambi gli importi.
     */
    private static function storicoPerRata(array $fonti, array $quote): array
    {
        $storico = [];
        $indice = 0;
        foreach ($quote as $rata => $quota) {
            $resto = abs($quota);
            while ($resto > 0) {
                if (! isset($fonti[$indice])) {
                    throw new LogicException('La quota di pregresso supera i saldi di origine.');
                }
                $fonte = &$fonti[$indice];
                $disponibile = $fonte['residuo'] ?? abs($fonte['importo_assegnato']);
                $parte = min($resto, $disponibile);
                $storico[$rata][] = array_diff_key($fonte, ['residuo' => true]) + [
                    'quota_nella_rata' => $quota < 0 ? -$parte : $parte,
                ];
                $resto -= $parte;
                $fonte['residuo'] = $disponibile - $parte;
                if ($fonte['residuo'] === 0) {
                    $indice++;
                }
                unset($fonte);
            }
        }

        return $storico;
    }
}
