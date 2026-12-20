<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/*
 * # «Approva» ed «Elimina» in blocco degli allegati: al massimo 100, come le altre azioni in blocco (1.13.0-beta.5, tappa 4)
 *
 * Fino alla tappa 4a le due rotte leggevano `ids` senza regole (`(array) $request->input('ids', [])`). Ora passano da
 * `AllegatiInBloccoRequest`: una lista di 1–100 numeri interi da 1 in su, come `InBloccoRequest` e `CommentiInBloccoRequest`.
 * La regola della scheda resta allegato per allegato: se uno non si può toccare, nessuno cambia. Chi non apre la pagina è
 * rifiutato prima delle regole. In fondo, le stesse prove per le azioni in blocco dei commenti, che il tetto lo avevano già.
 */

use App\Enums\Permission;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/AllegatiScenario.php';

beforeEach(function () {
    Carbon::setTestNow('2026-12-16 10:00:00');
    algPrepara($this);
    $this->withoutVite();
    $this->mario = algUtente([$this->aurora->id], 'Mario Rossi');
    $this->collaboratore = algUtente([$this->aurora->id, $this->borea->id], 'Carla Neri', 'collaboratore');
    $this->segnalazione = algSegnalazione($this->aurora, $this->mario);
});

afterEach(function () {
    Carbon::setTestNow();
});

/** Allegati in attesa sulla segnalazione, senza passare dal disco: bastano le righe. */
function aitInAttesa(int $quanti, $segnalazione, $autore): array
{
    $ids = [];
    for ($i = 1; $i <= $quanti; $i++) {
        $ids[] = DB::table('documenti')->insertGetId([
            'name' => "foto-{$i}.jpg", 'path' => "documenti/allegati/segnalazioni/{$segnalazione->id}/foto-{$i}.jpg",
            'mime_type' => 'image/jpeg', 'file_size' => 10, 'created_by' => $autore->id, 'is_published' => true, 'is_approved' => false,
            'documentable_type' => $segnalazione->getMorphClass(), 'documentable_id' => $segnalazione->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    return $ids;
}

function aitApprovati(array $ids): int
{
    return DB::table('documenti')->whereIn('id', $ids)->where('is_approved', true)->count();
}

test('101 allegati sono troppi: nessuno cambia, né con «Approva» né con «Elimina»', function () {
    $ids = aitInAttesa(101, $this->segnalazione, $this->mario);

    foreach (['admin.allegati.approva-in-blocco', 'admin.allegati.elimina-in-blocco'] as $rotta) {
        $this->actingAs($this->admin)->post(route($rotta), ['ids' => $ids])->assertSessionHasErrors('ids');
    }

    expect(aitApprovati($ids))->toBe(0)
        ->and(DB::table('documenti')->whereIn('id', $ids)->count())->toBe(101);
});

test('un id che non è un numero intero, zero, nessun id o non una lista: rifiutati prima di toccare qualcosa', function (mixed $ids, string $errore) {
    [$uno] = aitInAttesa(1, $this->segnalazione, $this->mario);
    $valore = is_array($ids) ? array_map(fn ($v) => $v === 'ID' ? $uno : $v, $ids) : $ids;

    foreach (['admin.allegati.approva-in-blocco', 'admin.allegati.elimina-in-blocco'] as $rotta) {
        $this->actingAs($this->admin)->post(route($rotta), ['ids' => $valore])->assertSessionHasErrors($errore);
    }

    expect(aitApprovati([$uno]))->toBe(0)
        ->and(DB::table('documenti')->where('id', $uno)->exists())->toBeTrue();
})->with([
    'un testo' => [['ID', 'abc'], 'ids.1'],
    'un decimale' => [['ID', '1.5'], 'ids.1'],
    'zero' => [['ID', 0], 'ids.1'],
    'la lista vuota' => [[], 'ids'],
    'non una lista' => ['ID', 'ids'],
]);

test('100 allegati passano: «Approva» li pubblica tutti, «Elimina» li toglie tutti', function () {
    $daApprovare = aitInAttesa(100, $this->segnalazione, $this->mario);
    $this->actingAs($this->admin)->post(route('admin.allegati.approva-in-blocco'), ['ids' => $daApprovare])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(aitApprovati($daApprovare))->toBe(100);

    $daEliminare = aitInAttesa(100, $this->segnalazione, $this->mario);
    $this->actingAs($this->admin)->post(route('admin.allegati.elimina-in-blocco'), ['ids' => $daEliminare])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(DB::table('documenti')->whereIn('id', $daEliminare)->count())->toBe(0);
});

test('il permesso resta allegato per allegato: se uno non si può eliminare, nessuno sparisce', function () {
    $diMario = algAllegatoSalvato($this->segnalazione, $this->mario, 'di-mario.jpg');
    $delCollaboratore = algAllegatoSalvato($this->segnalazione, $this->collaboratore, 'suo.jpg');

    expect(algRifiutato($this->actingAs($this->collaboratore)->post(route('admin.allegati.elimina-in-blocco'), ['ids' => [$delCollaboratore, $diMario]])))->toBeTrue()
        ->and(DB::table('documenti')->whereIn('id', [$diMario, $delCollaboratore])->count())->toBe(2);

    $this->actingAs($this->collaboratore)->post(route('admin.allegati.elimina-in-blocco'), ['ids' => [$delCollaboratore]])->assertRedirect();
    expect(DB::table('documenti')->whereIn('id', [$diMario, $delCollaboratore])->pluck('id')->all())->toBe([$diMario]);
});

test('chi non apre la pagina è rifiutato prima delle regole, anche con 101 id', function () {
    $ids = aitInAttesa(101, $this->segnalazione, $this->mario);

    foreach (['admin.allegati.approva-in-blocco', 'admin.allegati.elimina-in-blocco'] as $rotta) {
        $this->actingAs($this->mario)->post(route($rotta), ['ids' => $ids])->assertForbidden();
        $this->actingAs($this->mario)->post(route($rotta), ['ids' => array_slice($ids, 0, 2)])->assertForbidden();
    }

    expect(aitApprovati($ids))->toBe(0);
});

test('i commenti in blocco hanno già lo stesso tetto: 101 id, un testo o zero sono rifiutati', function () {
    $this->admin->givePermissionTo(Permission::APPROVE_COMMENTS_SEGNALAZIONI->value);
    $ids = range(1, 101);

    foreach (['approva', 'nascondi', 'mostra', 'elimina'] as $azione) {
        $rotta = "admin.commenti.{$azione}-in-blocco";
        $this->actingAs($this->admin)->post(route($rotta), ['ids' => $ids])->assertSessionHasErrors('ids');
        $this->actingAs($this->admin)->post(route($rotta), ['ids' => [1, 'abc']])->assertSessionHasErrors('ids.1');
        $this->actingAs($this->admin)->post(route($rotta), ['ids' => [0]])->assertSessionHasErrors('ids.0');
    }
});
