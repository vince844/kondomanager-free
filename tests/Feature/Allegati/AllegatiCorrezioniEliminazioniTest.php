<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Allegati, il giro di correzioni: ciò che sparisce con un utente, un condominio o un elemento (Coda 460)
 *
 * Le chiavi esterne di `segnalazioni`, `comunicazioni` e `documenti` verso `users` e `condomini` sono in cascata:
 * quando si elimina un utente o un condominio il database cancella le righe da sé, e l'evento `deleting` dei
 * model di segnalazioni e comunicazioni non parte. La regola resta quella del progetto: **una riga di allegato
 * non sopravvive al suo elemento, e un file non sopravvive alla sua riga**. Quindi:
 *
 * - si elimina un utente: **dalla 1.13.0-beta.3 (Coda 1005, decisione 1264 (3)) gli allegati restano tutti**, righe e
 *   file, come le sue segnalazioni e comunicazioni: quelli dei suoi elementi, anche caricati dallo studio, e quelli che
 *   aveva caricato sugli elementi degli altri, con autore vuoto («utente eliminato»). Prima sparivano, senza un avviso;
 * - si elimina un condominio: spariscono, righe e file, gli allegati delle sue segnalazioni; una comunicazione
 *   che vale anche per un altro palazzo resta, con i suoi allegati;
 * - si elimina una segnalazione con file in attesa: la sua voce «allegato» dell'Inbox non resta aperta.
 *
 * Cosa non copre: l'eliminazione del condominio dimostrativo (ha una strada sua), i documenti dell'archivio di un
 * utente eliminato (comportamento di prima, fuori da questo compito).
 */

use App\Models\Condominio;
use App\Models\User;
use App\Services\Documenti\ArchivioDocumenti;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/AllegatiScenario.php';

beforeEach(function () {
    algPrepara($this);
    $this->withoutVite();
    $this->mario = algUtente([$this->aurora->id], 'Mario Rossi');
    $this->carla = algUtente([$this->aurora->id], 'Carla Neri');
    $this->disco = app(ArchivioDocumenti::class)->disco();
});

/** Il percorso sul disco di ogni allegato dato, letto prima di eliminare. */
function algcPercorsi(array $ids): array
{
    return DB::table('documenti')->whereIn('id', $ids)->pluck('path', 'id')->all();
}

test('eliminare un utente lascia righe e file degli allegati dei suoi elementi e di quelli che aveva caricato altrove, con autore vuoto (Coda 1005)', function () {
    $diMario = algSegnalazione($this->aurora, $this->mario);
    $diCarla = algSegnalazione($this->aurora, $this->carla, ['subject' => 'Perdita in garage']);
    $comunicazioneDiMario = algComunicazione([$this->aurora], $this->mario, ['subject' => 'Assemblea del cortile']);

    $suaFoto = algAllegatoSalvato($diMario, $this->mario, 'cancello.jpg');
    $preventivoDelloStudio = algAllegatoSalvato($diMario, $this->admin, 'preventivo.pdf');
    $sullaSegnalazioneDiCarla = algAllegatoSalvato($diCarla, $this->mario, 'garage-visto-da-mario.jpg');
    $nellaComunicazione = algAllegatoSalvato($comunicazioneDiMario, $this->admin, 'convocazione.pdf');
    $diCarlaResta = algAllegatoSalvato($diCarla, $this->carla, 'garage.jpg');

    $restano = [$suaFoto, $preventivoDelloStudio, $sullaSegnalazioneDiCarla, $nellaComunicazione, $diCarlaResta];
    $percorsi = algcPercorsi($restano);

    $this->actingAs($this->admin)->delete(route('utenti.destroy', $this->mario));
    expect(User::find($this->mario->id))->toBeNull('L\'utente non è stato eliminato: lo scenario non prova niente');

    expect(DB::table('documenti')->whereIn('id', $restano)->count())->toBe(5, 'Un allegato è sparito con l\'utente');
    foreach ($restano as $id) {
        expect($this->disco->exists($percorsi[$id]))->toBeTrue("Il file dell'allegato {$id} è sparito dal disco");
    }
    // Ciò che aveva caricato Mario resta senza autore; ciò che avevano caricato lo studio e Carla tiene il suo.
    expect(DB::table('documenti')->whereIn('id', [$suaFoto, $sullaSegnalazioneDiCarla])->whereNotNull('created_by')->count())->toBe(0)
        ->and(DB::table('documenti')->where('id', $preventivoDelloStudio)->value('created_by'))->toBe($this->admin->id)
        ->and(DB::table('documenti')->where('id', $diCarlaResta)->value('created_by'))->toBe($this->carla->id);
    // Gli elementi restano, e gli allegati sono ancora loro.
    expect(DB::table('documenti')->where('id', $suaFoto)->value('documentable_id'))->toBe($diMario->id)
        ->and(DB::table('segnalazioni')->where('id', $diMario->id)->value('created_by'))->toBeNull();
});

test('eliminare un condominio porta via righe e file degli allegati delle sue segnalazioni; una comunicazione di due palazzi resta', function () {
    $s = algSegnalazione($this->aurora, $this->mario);
    $foto = algAllegatoSalvato($s, $this->mario, 'cancello.jpg');
    $preventivo = algAllegatoSalvato($s, $this->admin, 'preventivo.pdf');

    $paola = algUtente([$this->borea->id], 'Paola Bassi');
    $sBorea = algSegnalazione($this->borea, $paola, ['subject' => 'Perdita in garage']);
    $diBorea = algAllegatoSalvato($sBorea, $paola, 'garage.jpg');
    $c = algComunicazione([$this->aurora, $this->borea], $this->admin);
    $convocazione = algAllegatoSalvato($c, $this->admin, 'convocazione.pdf');

    $percorsi = algcPercorsi([$foto, $preventivo, $diBorea, $convocazione]);

    $this->actingAs($this->admin)->delete(route('condomini.destroy', $this->aurora));
    expect(Condominio::find($this->aurora->id))->toBeNull('Il condominio non è stato eliminato: lo scenario non prova niente');

    expect(DB::table('documenti')->whereIn('id', [$foto, $preventivo])->count())->toBe(0)
        ->and($this->disco->exists($percorsi[$foto]))->toBeFalse()
        ->and($this->disco->exists($percorsi[$preventivo]))->toBeFalse();

    expect(DB::table('documenti')->whereIn('id', [$diBorea, $convocazione])->count())->toBe(2)
        ->and($this->disco->exists($percorsi[$diBorea]))->toBeTrue()
        ->and($this->disco->exists($percorsi[$convocazione]))->toBeTrue();
});

test('eliminare una segnalazione con file in attesa chiude la sua voce nell\'Inbox', function () {
    $s = algSegnalazione($this->aurora, $this->mario);
    algCarica($this, $this->mario, $s, [algFoto()])->assertSessionHasNoErrors();

    $aperte = fn () => DB::table('eventi')
        ->where('tipo', 'da_moderare')
        ->where('eventable_type', $s->getMorphClass())
        ->where('eventable_id', $s->id)
        ->where('is_completed', false)
        ->count();
    expect($aperte())->toBe(1, 'Il caricamento in attesa doveva aprire la voce: lo scenario non prova niente');

    $this->actingAs($this->admin)->delete(route('admin.segnalazioni.destroy', $s));
    expect(DB::table('segnalazioni')->where('id', $s->id)->exists())->toBeFalse()
        ->and($aperte())->toBe(0);
});
