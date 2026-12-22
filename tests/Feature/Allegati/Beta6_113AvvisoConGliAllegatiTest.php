<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'email di una comunicazione creata con dei file (1.13.0-beta.6, Coda 1252). Lo studio crea «Interruzione dell'acqua», allega il PDF dell'avviso e salva: la
 * comunicazione e il file c'erano, ma la pagina diceva in giallo «si è verificato un errore nell'invio della notifica» e a nessuno partiva l'email. L'evento
 * portava con sé i file caricati, e un file non si può mettere in coda. Lo stesso dal portale, per un condòmino che può allegare: lo studio non sapeva della
 * comunicazione da approvare.
 *
 * Qui l'evento non è finto e la coda è quella delle prove (`sync`), che lo mette in fila come una coda vera. Non copre l'invio vero (`Notification::fake()`).
 */

use App\Enums\Permission;
use App\Events\Comunicazioni\NotifyAdminOfCreatedComunicazione;
use App\Events\Comunicazioni\NotifyUserOfCreatedComunicazione;
use App\Models\Comunicazione;
use App\Notifications\Comunicazioni\ApproveComunicazioneNotification;
use App\Notifications\Comunicazioni\ComunicazioneDaConfermareNotification;
use App\Notifications\Comunicazioni\NewComunicazioneNotification;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/AllegatiScenario.php';

beforeEach(function () {
    algPrepara($this);
    $this->withoutVite();
    $this->mario = algUtente([$this->aurora->id], 'Mario Rossi');
    // Il modulo «Nuova comunicazione» dello studio, con ciò che cambia.
    $this->crea = fn (array $cambia = []) => $this->actingAs($this->admin)->post(route('admin.comunicazioni.store'), $cambia + [
        'subject' => 'Interruzione dell\'acqua', 'description' => 'Martedì dalle 9 alle 12.', 'priority' => 'alta', 'can_comment' => false, 'is_featured' => false,
        'is_published' => true, 'condomini_ids' => [$this->aurora->id],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->daPortale = fn ($chi, array $cambia = []) => $this->actingAs($chi)->post(route('user.comunicazioni.store'), $cambia + [
        'subject' => 'Festa del cortile', 'description' => 'Sabato alle 18.', 'priority' => 'bassa', 'is_featured' => false, 'is_private' => false,
        'condomini_ids' => [$this->aurora->id],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->tipo = fn () => session('message')['type'] ?? null;
});

it('1252 — con un PDF e una foto l\'email «Nuova comunicazione» parte, e la pagina non dice che c\'è stato un errore', function () {
    ($this->crea)(['allegati' => [algPdf('avviso.pdf'), algFoto('contatore.jpg')]]);

    expect(($this->tipo)())->toBe('success')->and(algRighe(Comunicazione::sole())->pluck('name')->all())->toBe(['avviso.pdf', 'contatore.jpg']);
    Notification::assertSentToTimes($this->mario, NewComunicazioneNotification::class, 1);
    Notification::assertCount(1);
});

it('1252 — con «Chiedi la presa visione» parte «Comunicazione da confermare»', function () {
    ($this->crea)(['chiedi_presa_visione' => true, 'allegati' => [algPdf('avviso.pdf')]]);

    expect(($this->tipo)())->toBe('success');
    Notification::assertSentToTimes($this->mario, ComunicazioneDaConfermareNotification::class, 1);
    Notification::assertCount(1);
});

it('1252 — senza file resta come prima', function () {
    ($this->crea)();

    expect(($this->tipo)())->toBe('success');
    Notification::assertSentToTimes($this->mario, NewComunicazioneNotification::class, 1);
});

it('1252 — dal portale con un file: lo studio riceve «da approvare», e chi la pubblica da sé avvisa il palazzo', function () {
    $sara = algUtente([$this->aurora->id], 'Sara Neri', algRuolo('allega', ['Crea comunicazioni', 'Visualizza comunicazioni', ALG_PERMESSI['comunicazioni']['carica']]));
    ($this->daPortale)($sara, ['allegati' => [algFoto('volantino.png')]]);
    expect(($this->tipo)())->toBe('info');
    Notification::assertSentToTimes($this->admin, ApproveComunicazioneNotification::class, 1);

    $elena = algUtente([$this->aurora->id], 'Elena Verdi', algRuolo('allega e pubblica', ['Crea comunicazioni', 'Visualizza comunicazioni', Permission::PUBLISH_COMUNICAZIONI->value,
        ALG_PERMESSI['comunicazioni']['carica']]));
    ($this->daPortale)($elena, ['subject' => 'Bici in cortile', 'allegati' => [algPdf('regole.pdf')]]);
    expect(($this->tipo)())->toBe('success');
    Notification::assertSentToTimes($this->mario, NewComunicazioneNotification::class, 1);
    Notification::assertNotSentTo($elena, NewComunicazioneNotification::class);
});

it('1252 — chiunque lo chiami, l\'evento non porta i file con sé: si mette in coda', function (string $evento) {
    $c = algComunicazione([$this->aurora], $this->admin);
    $e = new $evento(['subject' => 'Lavori', 'created_by' => $this->admin->id, 'allegati' => [algPdf('avviso.pdf')]], $c);

    expect(unserialize(serialize($e))->validated)->toBe(['subject' => 'Lavori', 'created_by' => $this->admin->id]);
})->with([NotifyUserOfCreatedComunicazione::class, NotifyAdminOfCreatedComunicazione::class]);
