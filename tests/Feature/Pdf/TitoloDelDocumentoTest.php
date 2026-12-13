<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Services\PDF\GruppoCarta;
use App\Services\PDF\PdfService;
use Illuminate\Support\Facades\View;

/**
 * Il titolo delle stampe nella scheda del visualizzatore: Blade scrive l'apostrofo come `&#039;`, e mPDF prendeva il titolo da `<title>` così com'era
 * («Riepilogo dell&#039;apertura – Esercizio 2026», Coda 999).
 */
it('il titolo di una stampa si legge com\'è scritto, apostrofi ed «e» commerciale compresi', function () {
    $cartella = sys_get_temp_dir().'/titolo-stampe-'.uniqid();
    mkdir($cartella);
    file_put_contents($cartella.'/prova.blade.php', '<html><head><title>{{ $titoloStampa }} – {{ $nome }}</title></head><body><p>{{ $titoloStampa }}</p></body></html>');
    View::addNamespace('titolostampe', $cartella);

    $pdf = app(PdfService::class)->generate('titolostampe::prova', [
        'gruppo_carta' => GruppoCarta::NESSUNO, 'titoloStampa' => "Riepilogo dell'apertura", 'nome' => 'Esercizio «Rossi & Figli» <2026>',
    ]);

    expect($pdf->title)->toBe("Riepilogo dell'apertura – Esercizio «Rossi & Figli» <2026>")
        ->and($pdf->Output('', 'S'))->toStartWith('%PDF');

    unlink($cartella.'/prova.blade.php');
    rmdir($cartella);
});
