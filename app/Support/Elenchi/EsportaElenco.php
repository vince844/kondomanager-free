<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Elenchi;

use App\Helpers\DateHelper;
use App\Services\PDF\GruppoCarta;
use App\Services\PDF\PdfService;
use App\Support\InBlocco\FileCsv;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Mpdf\Output\Destination;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/**
 * L'Excel, il CSV e la stampa di un elenco dello studio (decisione 1466), per tutto l'elenco con i filtri della pagina e per le righe scelte.
 *
 * - **Excel:** ogni cella è testo (`TYPE_STRING`), così una partita IVA che comincia con 0 resta intera e una cella che comincia con `=`, `+`, `-` o `@`
 *   non diventa una formula; l'intestazione in grassetto su fondo `EEF2F7`, la prima riga ferma, il filtro automatico, le colonne larghe quanto serve.
 * - **CSV:** quello di «Esporta CSV» ({@see FileCsv}), con le stesse colonne. Per le righe scelte il nome del file è quello di prima.
 * - **Stampa:** il PDF con lo studio in testa (carta dei registri e degli elenchi), il titolo, il numero delle righe e i filtri usati; solo le colonne
 *   scelte, il nome sempre; il foglio verticale o orizzontale. Le righe vanno a blocchi, come nel registro delle modifiche.
 */
final class EsportaElenco
{
    /** @var list<string> */
    public const FORMATI = ['xlsx', 'csv', 'pdf'];

    /** Il foglio della stampa e l'orientamento di mPDF. */
    public const FOGLI = ['verticale' => 'P', 'orizzontale' => 'L'];

    /** Le righe di ogni tabella della stampa: una tabella sola con migliaia di righe rallenta mPDF più di molte tabelle corte. */
    private const RIGHE_PER_BLOCCO = 100;

    public function __construct(private PdfService $pdf)
    {
    }

    /**
     * Le regole di `formato`, `colonne` e `foglio`. `colonne[]` è un elenco chiuso: una chiave che l'elenco non ha è un errore (422).
     *
     * @return array<string, array<int, mixed>>
     */
    public static function regole(ColonneElenco $colonne, bool $formatoFacoltativo = false): array
    {
        return [
            'formato' => [$formatoFacoltativo ? 'sometimes' : 'required', 'string', Rule::in(self::FORMATI)],
            'colonne' => ['sometimes', 'array', 'max:' . count($colonne->chiavi())],
            'colonne.*' => ['string', 'distinct', Rule::in($colonne->chiavi())],
            'foglio' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(self::FOGLI))],
        ];
    }

    /**
     * Le colonne della stampa, nell'ordine dell'elenco: quelle scelte e il nome, che c'è sempre. Senza una scelta, tutte.
     *
     * @param  list<string>|null  $scelte
     * @return list<string>
     */
    public static function colonneDellaStampa(ColonneElenco $colonne, ?array $scelte): array
    {
        if ($scelte === null || $scelte === []) {
            return $colonne->chiavi();
        }

        return array_values(array_filter($colonne->chiavi(), fn (string $c) => $c === $colonne->nome() || in_array($c, $scelte, true)));
    }

    /** Il foglio che si sceglie da solo, finché l'amministratore non lo cambia: più di quattro colonne vanno in orizzontale. */
    public static function foglioDaSolo(int $colonne): string
    {
        return $colonne > 4 ? 'orizzontale' : 'verticale';
    }

    /**
     * Il file nel formato chiesto.
     *
     * @param  iterable<Model>  $modelli  nell'ordine dell'elenco
     * @param  array<string, mixed>  $scelta  `formato`, `colonne` e `foglio`, validati
     * @param  bool  $scelte  vero per le righe scelte nella barra, falso per tutto l'elenco
     * @param  array<string, string>  $filtri  i filtri della pagina in parole, per la stampa
     */
    public function risposta(ColonneElenco $colonne, iterable $modelli, array $scelta, bool $scelte, array $filtri = []): Response
    {
        $righe = [];
        foreach ($modelli as $modello) {
            $righe[] = $colonne->riga($modello);
        }
        $giorno = DateHelper::oggiUtente();

        return match ($scelta['formato'] ?? 'csv') {
            'xlsx' => $this->excel($colonne, $righe, $colonne->nomeFile('xlsx', $giorno)),
            'pdf' => $this->stampa($colonne, $righe, $scelta, $colonne->quante(count($righe), $scelte), $scelte ? [] : $filtri, $colonne->nomeFile('pdf', $giorno), $scelte),
            default => FileCsv::risposta(
                $scelte ? $colonne->nomeCsvDelleScelte() : $colonne->nomeFile('csv', $giorno),
                [array_values($colonne->etichette()), ...array_map('array_values', $righe)],
            ),
        };
    }

    /** @param  list<array<string, string|int|null>>  $righe */
    private function excel(ColonneElenco $colonne, array $righe, string $nomeFile): Response
    {
        $libro = new Spreadsheet();
        $foglio = $libro->getActiveSheet();
        $foglio->setTitle(mb_substr(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $colonne->titolo()), 0, 31));

        $etichette = array_values($colonne->etichette());
        foreach ($etichette as $c => $etichetta) {
            $foglio->setCellValueExplicit([$c + 1, 1], $etichetta, DataType::TYPE_STRING);
        }
        foreach ($righe as $r => $riga) {
            foreach (array_values($riga) as $c => $valore) {
                $testo = (string) ($valore ?? '');
                if ($testo === '') {
                    continue;
                }
                $foglio->setCellValueExplicit([$c + 1, $r + 2], $testo, DataType::TYPE_STRING);
                // L'apostrofo nascosto di Excel: anche se la cella si modifica, resta testo.
                if (preg_match('/^[=+\-@]/', $testo) === 1) {
                    $foglio->getStyle([$c + 1, $r + 2])->setQuotePrefix(true);
                }
            }
        }

        $ultima = Coordinate::stringFromColumnIndex(count($etichette));
        $testa = "A1:{$ultima}1";
        $foglio->getStyle($testa)->getFont()->setBold(true);
        $foglio->getStyle($testa)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EEF2F7');
        $foglio->freezePane('A2');
        $foglio->setAutoFilter("A1:{$ultima}" . (count($righe) + 1));
        for ($c = 1; $c <= count($etichette); $c++) {
            $foglio->getColumnDimensionByColumn($c)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
            $libro->disconnectWorksheets();
        }, $nomeFile, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * @param  list<array<string, string|int|null>>  $righe
     * @param  array<string, mixed>  $scelta
     * @param  array<string, string>  $filtri
     */
    private function stampa(ColonneElenco $colonne, array $righe, array $scelta, string $quante, array $filtri, string $nomeFile, bool $scelte): Response
    {
        PdfService::alzaIlLimiteDiTempo();

        $chiavi = self::colonneDellaStampa($colonne, isset($scelta['colonne']) ? array_values((array) $scelta['colonne']) : null);
        $foglio = $scelta['foglio'] ?? null;
        $foglio = is_string($foglio) && isset(self::FOGLI[$foglio]) ? $foglio : self::foglioDaSolo(count($chiavi));

        $etichette = $colonne->etichette();
        $pesi = array_intersect_key($colonne->pesi(), array_flip($chiavi));
        $somma = max(1, array_sum($pesi));
        $intestazioni = array_map(fn (string $c) => [
            'etichetta' => $etichette[$c],
            'larghezza' => round(($pesi[$c] ?? 1) / $somma * 100, 1),
        ], $chiavi);
        $celle = array_map(fn (array $riga) => array_map(fn (string $c) => (string) ($riga[$c] ?? ''), $chiavi), $righe);

        $mpdf = $this->pdf->generate('pdf.elenchi.stampa', [
            'gruppo_carta' => GruppoCarta::REGISTRI_E_ELENCHI,
            'condominio' => null,
            'titolo' => $colonne->titolo(),
            'titolo_stampa' => $colonne->titolo(),
            'senza_firma' => true,
            'quante' => $quante,
            'filtri' => $filtri,
            'intestazioni' => $intestazioni,
            'blocchi' => $celle === [] ? [[]] : array_chunk($celle, self::RIGHE_PER_BLOCCO),
            'nessuna_riga' => $celle === [],
            'testo_nessuna_riga' => __($scelte ? 'esporta.nessuna_riga_scelte' : 'esporta.nessuna_riga'),
        ], ['orientation' => self::FOGLI[$foglio]]);

        return response($mpdf->Output($nomeFile, Destination::STRING_RETURN))
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="' . $nomeFile . '"');
    }
}
