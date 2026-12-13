<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\PDF;

use Mpdf\Mpdf;
use setasign\Fpdi\PdfReader\PageBoundaries;

/**
 * Il mPDF che importa le pagine di una carta intestata in PDF: il controllo del caricamento ({@see CartaIntestata::controllaPdf()}) e la stampa
 * rifatta sopra la carta ({@see MpdfConCarta}). Le pagine della carta si importano senza i loro collegamenti: mPDF di suo legge le annotazioni con un
 * indirizzo (`/URI`, anche `javascript:`) di ogni pagina importata e le riscrive come collegamenti veri, e un collegamento invisibile su tutta la
 * pagina della carta finirebbe in ogni lettera, ricevuta ed estratto conto. Le pagine importate in altro modo (quelle della stampa) tengono i loro.
 *
 * Da mPDF 8.3.2 i collegamenti li legge `importPage()` stesso, salvo il quarto argomento `$importExternalLinks` a `false`, e il metodo che qui si
 * spegneva (`getImportedExternalPageLinks`) è vuoto e deprecato (1.13.0-beta.3, tappa delle librerie, decisione 1259: la prova dei collegamenti della
 * carta era diventata rossa). Si passano tutti e due: con la 8.3.1 l'argomento in più non conta, con la 8.3.2 la sovrascrittura non conta.
 */
final class MpdfDellaCarta extends Mpdf
{
    private bool $senzaCollegamenti = false;

    /** Una pagina della carta, dal TrimBox, senza i suoi collegamenti. */
    public function importaPaginaDellaCarta(int $numero): string
    {
        $this->senzaCollegamenti = true;
        try {
            return $this->importPage($numero, PageBoundaries::TRIM_BOX, true, false);
        } finally {
            $this->senzaCollegamenti = false;
        }
    }

    public function getImportedExternalPageLinks($pageNumber)
    {
        return $this->senzaCollegamenti ? [] : parent::getImportedExternalPageLinks($pageNumber);
    }
}
