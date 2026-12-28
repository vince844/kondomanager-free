<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Assemblee\OggettoDelPunto;
use App\Models\Documento;
use App\Services\Assemblee\Convocazione\DocumentiDeiPunti;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/ConvocazioneDiViaRoma12.php';
require_once __DIR__ . '/DocumentiDiViaRoma12.php';

/**
 * Un PDF con l'indice compresso nei documenti di un punto (Coda 1396). Molti scanner e programmi recenti scrivono i PDF così, e la libreria che unisce le
 * pagine non li legge. Il preventivo Bianchi per il portone, nell'assemblea di Via Roma 12:
 *
 * - caricato dalla finestra «Aggiungi un documento» non entra, e la finestra dice come rifarlo; niente resta nell'archivio;
 * - se è già in un punto (caricato con una versione di prima), «Componi il fascicolo», «Uno per persona» e «Manda le PEC» dicono quale documento è e di che
 *   punto, invece di un errore del programma; non parte nessuna PEC, neanche in parte;
 * - tolto quello, tutto riparte; le lettere si stampano sempre, perché i documenti dei punti non ci stanno.
 *
 * Che cosa non copre: la frase a video, che la finestra e le due schede mostrano com'è (`FinestraDocumentiDelPunto.test.ts`, `SchedaConvocazione.test.ts`).
 */
beforeEach(function () {
    ContestoDelRegistro::azzera();
    Storage::fake(app(ArchivioDocumenti::class)->nomeDisco());
    ConvocazioneDiViaRoma12::oggi();
});
afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

const COME_SI_RIFA_IL_PDF = 'non si può unire al fascicolo: aprilo, stampalo con «Salva come PDF» e carica il file nuovo.';

/** Un PDF di una pagina bianca con l'indice compresso (PDF 1.5, `/Type/XRef` con FlateDecode): si apre in ogni lettore. */
function pdfConLIndiceCompresso(): string
{
    $pdf = "%PDF-1.5\n";
    $posizioni = [];
    foreach (['<</Type/Catalog/Pages 2 0 R>>', '<</Type/Pages/Kids[3 0 R]/Count 1>>', '<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>'] as $i => $oggetto) {
        $posizioni[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $oggetto . "\nendobj\n";
    }
    $indice = strlen($pdf);
    $righe = pack('CnC', 0, 0, 255);
    foreach ([...$posizioni, $indice] as $dove) {
        $righe .= pack('CnC', 1, $dove, 0);
    }
    $compresso = (string) gzcompress($righe);

    return $pdf . '4 0 obj' . "\n<</Type/XRef/Size 5/W[1 2 1]/Root 1 0 R/Filter/FlateDecode/Length " . strlen($compresso) . ">>\nstream\n" . $compresso
        . "\nendstream\nendobj\nstartxref\n" . $indice . "\n%%EOF\n";
}

/** Il preventivo Bianchi già nel punto 4 dell'assemblea ordinaria, come l'ha lasciato una versione di prima. */
function preventivoGiaNelPunto($s, $a): Documento
{
    $contenuto = pdfConLIndiceCompresso();
    $d = Documento::create(['name' => 'preventivo Bianchi.pdf', 'description' => 'Preventivo Bianchi', 'path' => app(ArchivioDocumenti::class)
        ->salvaContenuto($contenuto, 'pdf', 'documenti/prova'), 'mime_type' => 'application/pdf', 'file_size' => strlen($contenuto), 'created_by' => $s->admin->id,
        'is_published' => false, 'is_approved' => true]);
    $d->condomini()->attach($s->c->id);
    OggettoDelPunto::create(['punto_id' => $a->punti()->where('numero', 4)->value('id'), 'oggetto_tipo' => 'documento', 'oggetto_id' => $d->id, 'ruolo' => 'documento']);

    return $d;
}

it('caricato dalla finestra non entra: la frase dice come rifarlo, e nell\'archivio non resta niente', function () {
    $s = ConvocazioneDiViaRoma12::nuovo($this);
    $a = ConvocazioneDiViaRoma12::ordinaria($s);
    $this->actingAs($s->admin);
    $prima = Documento::query()->count();

    $this->post(ddpRotta('documenti.store', $s, $a, 4), ['file' => UploadedFile::fake()->createWithContent('preventivo Bianchi.pdf', pdfConLIndiceCompresso())])
        ->assertSessionHasErrors(['file' => 'Questo PDF ' . COME_SI_RIFA_IL_PDF]);

    expect(Documento::query()->count())->toBe($prima)
        ->and(OggettoDelPunto::query()->where('oggetto_tipo', 'documento')->count())->toBe(0)
        ->and(Storage::disk(app(ArchivioDocumenti::class)->nomeDisco())->allFiles())->toBe([]);

    // Lo stesso documento ristampato, con l'indice semplice, entra.
    $this->post(ddpRotta('documenti.store', $s, $a, 4), ['file' => UploadedFile::fake()->createWithContent('preventivo Bianchi.pdf', ddpPdf(2, 'Preventivo Bianchi'))])
        ->assertSessionHasNoErrors();
    expect(DocumentiDeiPunti::delPunto($a->punti()->where('numero', 4)->firstOrFail()))->toHaveCount(1);
});

it('già in un punto: il fascicolo e le PEC dicono quale documento è, non parte niente; tolto quello, riparte tutto', function () {
    ConvocazioneDiViaRoma12::conLaCasella();
    $s = ConvocazioneDiViaRoma12::nuovo($this);
    $a = ConvocazioneDiViaRoma12::ordinaria($s);
    $d = preventivoGiaNelPunto($s, $a);
    $this->actingAs($s->admin);
    $rotta = fn (string $nome) => route('admin.gestionale.assemblee.' . $nome, [$s->c, $a]);
    $frase = '«preventivo Bianchi.pdf» del punto 4 ' . COME_SI_RIFA_IL_PDF;

    $this->postJson($rotta('fascicolo.componi'))->assertStatus(422)->assertJsonPath('message', $frase);
    $this->postJson($rotta('fascicolo.per-persona'))->assertStatus(422)->assertJsonPath('message', $frase);
    $this->post($rotta('convocazione.pec'))->assertSessionHasErrors(['fascicolo' => $frase]);
    expect(ConvocazioneDiViaRoma12::$pecMandate)->toBe([]);
    // Il passo «Documenti» si apre lo stesso, con la riga senza le pagine.
    expect(ddpRiga($a, 4)['documenti'])->toBe([['id' => $d->id, 'nome' => 'preventivo Bianchi.pdf', 'pagine' => null]]);

    $this->delete(ddpRotta('documenti.destroy', $s, $a, 4, ['documento' => $d->id]))->assertSessionHasNoErrors();
    $this->post($rotta('fascicolo.componi'))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->post($rotta('convocazione.pec'))->assertSessionHasNoErrors();
    expect(ConvocazioneDiViaRoma12::$pecMandate)->not->toBe([]);
});
