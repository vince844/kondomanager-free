<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Esercizio;
use App\Models\Gestione;
use App\Services\Gestionale\CreazioneDellaGestione;
use App\Services\RegistroModifiche\RegistroModifiche;
use Illuminate\Support\Facades\DB;

/**
 * «Aggancia al 2027» (decisione 1161) in un posto solo: lo chiamano il pulsante dell'elenco delle gestioni (`GestioneController::aggancio`) e lo storno di
 * una fattura di un anno bloccato, quando la nota va nell'in corso e la gestione della fattura lì non c'è (Coda 981, decisione 1190).
 *
 * La gestione entra anche nell'esercizio in corso: con il suo periodo dentro l'esercizio, con la fotografia delle sue voci negli anni che ce l'hanno, prima
 * che un importo dell'in corso possa cambiare (B5, `FotografiaDellAggancio`), e con le voci tecniche di un'ordinaria a € 0,00 (1148). Nient'altro della
 * gestione cambia: nome, date, le sue righe negli altri esercizi.
 *
 * Il periodo segue la regola del clic di «Apri il …» per le gestioni spuntate (Coda 978): i giorni della gestione dentro l'esercizio
 * (`CreazioneDellaGestione::periodoNellEsercizio`). Un riscaldamento dal 01/10/2026 al 30/09/2027 entra nel 2027 dal 01/01 al 30/09/2027, dalle due strade;
 * un'ordinaria finita con il vecchio esercizio entra senza un periodo, che per un'ordinaria vuol dire tutto l'anno (decisioni 1172 e 1174).
 */
final class AggancioDellaGestione
{
    /**
     * Aggancia la gestione all'esercizio in corso. Nella transazione di chi chiama, se c'è (lo storno); altrimenti in una sua.
     *
     * @return array{periodo: array{data_inizio: mixed, data_fine: mixed}, fermate: int, tecniche: array{azzerate: list<string>, senza: list<int>}}
     */
    public static function aggancia(Gestione $gestione, Esercizio $inCorso): array
    {
        $periodo = CreazioneDellaGestione::periodoNellEsercizio($gestione, $inCorso);
        [$fermate, $tecniche] = DB::transaction(function () use ($gestione, $inCorso, $periodo) {
            RegistroModifiche::legame($gestione, 'esercizi', 'Esercizi', fn () => $inCorso->gestioni()->syncWithoutDetaching([
                $gestione->id => ['attiva' => true] + $periodo,
            ]));
            $fermate = FotografiaDellAggancio::dopoLAggancio($gestione);

            return [$fermate, FotografiaDellAggancio::tecnicheAZero($gestione)];
        });

        return ['periodo' => $periodo, 'fermate' => $fermate, 'tecniche' => $tecniche];
    }

    /**
     * Il periodo detto dopo l'aggancio, con la virgola davanti: «, dal 01/01/2027 al 31/12/2027», o il periodo vuoto e perché (Coda 968, decisione 1172):
     * «, senza un periodo: è finita il 30/06/2026». Nessuna data si inventa, come al clic e nell'importatore. Un'ordinaria senza un periodo vale tutto
     * l'anno (1174): il messaggio dice le date dell'esercizio, come l'elenco delle gestioni.
     *
     * @param array{data_inizio: mixed, data_fine: mixed} $periodo
     */
    public static function quando(Gestione $gestione, Esercizio $inCorso, array $periodo): string
    {
        if ($periodo['data_inizio'] !== null && $periodo['data_fine'] !== null) {
            return ', dal ' . $periodo['data_inizio']->format('d/m/Y') . ' al ' . $periodo['data_fine']->format('d/m/Y');
        }
        if ($gestione->tipo === 'ordinaria') {
            return ', dal ' . $inCorso->data_inizio->format('d/m/Y') . ' al ' . $inCorso->data_fine->format('d/m/Y');
        }

        return ', senza un periodo: ' . ($gestione->data_fine !== null && $gestione->data_fine->lt($inCorso->data_inizio)
            ? 'è finita il ' . $gestione->data_fine->format('d/m/Y')
            : 'comincia il ' . $gestione->data_inizio->format('d/m/Y'));
    }

    /**
     * La frase delle voci tecniche dopo un aggancio nuovo di un'ordinaria (1148 con la 1161), con lo spazio davanti; vuota se non c'è niente da dire.
     * La dicono «Aggancia al …» e lo storno che aggancia (Coda 981).
     *
     * @param array{azzerate: list<string>, senza: list<int>} $tecniche
     */
    public static function fraseDelleTecniche(array $tecniche, Esercizio $inCorso): string
    {
        if ($tecniche['azzerate'] !== []) {
            return ' Nel ' . self::anni($inCorso) . ' le voci tecniche ripartono da € 0,00, come al clic: '
                . implode(', ', array_map(fn (string $nome) => '«' . $nome . '»', $tecniche['azzerate'])) . '.';
        }
        if ($tecniche['senza'] === []) {
            return '';
        }
        $anni = Esercizio::query()->whereIn('id', $tecniche['senza'])->orderBy('data_inizio')->get()->map(fn (Esercizio $e) => 'il ' . self::anni($e))->all();
        $ultimo = array_pop($anni);
        $chi = $anni === [] ? $ultimo : implode(', ', $anni) . ' e ' . $ultimo;
        $plurale = count($tecniche['senza']) > 1;

        return ' Le voci tecniche restano con l\'importo di oggi anche nel ' . self::anni($inCorso) . ': ' . $chi
            . ($plurale ? ' non hanno la fotografia del preventivo, e le leggerebbero cambiate.' : ' non ha la fotografia del preventivo, e le leggerebbe cambiate.');
    }

    /** «2027», o «2026/2027» per un esercizio a cavallo: come lo dicono il pulsante e il passo «Le gestioni» del wizard. */
    public static function anni(Esercizio $esercizio): string
    {
        return AperturaDellEsercizio::etichettaDelPeriodo($esercizio->data_inizio->toDateString(), $esercizio->data_fine->toDateString());
    }
}
