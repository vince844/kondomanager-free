<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\PDF;

use Mpdf\Mpdf;

/**
 * La larghezza di un testo nel PDF, in millimetri, misurata da mPDF con il carattere di serie dei PDF (DejaVu Sans, con i caratteri di
 * {@see PdfService::configurazioneFont()}). Serve dove l'impaginazione sceglie prima di scrivere: il nome del condominio sotto «Amministratore
 * del» solo quando non ci sta sulla stessa riga ({@see Carta::nomeACapo()}, decisione 1627). Un mPDF solo per processo, senza pagine: misura,
 * non scrive (si crea in circa 50 ms).
 */
final class MisuraDelTesto
{
    private static ?Mpdf $mpdf = null;

    public static function larghezza(string $testo, float $punti, bool $grassetto = false): float
    {
        self::$mpdf ??= new Mpdf(['mode' => 'utf-8', 'format' => 'A4', 'default_font' => 'dejavusans'] + PdfService::configurazioneFont());
        self::$mpdf->SetFont('dejavusans', $grassetto ? 'B' : '', $punti);

        return (float) self::$mpdf->GetStringWidth($testo);
    }
}
