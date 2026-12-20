<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le letture delle esportazioni degli elenchi (decisione 1466), per le prove di condomini, anagrafiche e fornitori: il CSV come lo legge un
 * foglio di calcolo, l'Excel riletto con PhpSpreadsheet, il PDF letto con `pdftotext` e `pdfinfo`, e l'elenco della pagina su tutte le pagine.
 */

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Le righe del CSV senza il BOM. @return list<list<string>> */
function esportazioneCsv(string $csv): array
{
    expect($csv)->toStartWith("\xEF\xBB\xBF");
    $f = fopen('php://memory', 'r+');
    fwrite($f, substr($csv, 3));
    rewind($f);
    $righe = [];
    while (($riga = fgetcsv($f, null, ';', '"', '')) !== false) {
        $righe[] = $riga;
    }
    fclose($f);

    return $righe;
}

/** Il foglio di un `.xlsx` scaricato, riletto con PhpSpreadsheet. */
function esportazioneFoglio(string $contenuto): Worksheet
{
    $base = tempnam(sys_get_temp_dir(), 'esporta');
    $file = $base . '.xlsx';
    file_put_contents($file, $contenuto);
    try {
        return IOFactory::createReader('Xlsx')->load($file)->getActiveSheet();
    } finally {
        @unlink($file);
        @unlink($base);
    }
}

/** I valori del foglio, riga per riga, come testo. @return list<list<string>> */
function esportazioneRigheDelFoglio(Worksheet $foglio): array
{
    return array_map(fn (array $riga) => array_map(fn ($v) => (string) ($v ?? ''), $riga), $foglio->toArray(null, false, false, false));
}

/** Vero se `pdftotext` e `pdfinfo` ci sono su questo computer. */
function esportazioneStrumentiPdf(): bool
{
    return trim((string) shell_exec('command -v pdftotext')) !== '' && trim((string) shell_exec('command -v pdfinfo')) !== '';
}

/** Il testo del PDF, con le colonne al loro posto (`pdftotext -layout`). Le legature del carattere («ﬁ») tornano due lettere (NFKC). */
function esportazioneTestoPdf(string $pdf): string
{
    $base = tempnam(sys_get_temp_dir(), 'esporta');
    $file = $base . '.pdf';
    file_put_contents($file, $pdf);
    try {
        return (string) \Normalizer::normalize((string) shell_exec('pdftotext -layout ' . escapeshellarg($file) . ' - 2>/dev/null'), \Normalizer::FORM_KC);
    } finally {
        @unlink($file);
        @unlink($base);
    }
}

/** La misura della prima pagina come la dice `pdfinfo`: «841.89 x 595.28 pts (A4)». */
function esportazioneMisuraPdf(string $pdf): string
{
    $base = tempnam(sys_get_temp_dir(), 'esporta');
    $file = $base . '.pdf';
    file_put_contents($file, $pdf);
    try {
        preg_match('/^Page size:\s+(.+)$/m', (string) shell_exec('pdfinfo ' . escapeshellarg($file) . ' 2>/dev/null'), $m);

        return trim($m[1] ?? '');
    } finally {
        @unlink($file);
        @unlink($base);
    }
}

/**
 * I valori di una colonna dell'elenco della pagina, pagina dopo pagina con 10 righe, e il totale che la pagina dichiara.
 *
 * @param  array<string, mixed>  $filtri
 * @return array{0: list<string>, 1: int}
 */
function esportazioneElencoDellaPagina($test, $utente, string $rotta, string $prop, string $campo, array $filtri): array
{
    $valori = [];
    $pagina = 1;
    do {
        $props = $test->actingAs($utente)->get(route($rotta, [...$filtri, 'per_page' => 10, 'page' => $pagina]))->assertOk()->viewData('page')['props'];
        foreach ($props[$prop] as $riga) {
            $valori[] = (string) $riga[$campo];
        }
        $pagina++;
    } while ($pagina <= $props['meta']['last_page']);

    return [$valori, (int) $props['meta']['total']];
}
