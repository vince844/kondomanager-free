<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1027 (decisione 1279): un compito rimandato con «Ricordamelo» che si elimina dall'agenda non si perde. Per i tipi senza il promemoria a parte
 * («Emetti la rata», «Verifica incassi», …) il compito spostato è l'evento che l'agenda mostra con «Elimina»: eliminarlo toglie solo il rinvio, e il compito
 * torna nell'Action inbox al giorno che aveva prima del primo rinvio, aperto, con la frase del promemoria tolto. Le prove passano dalla rotta vera
 * (`admin.eventi.destroy`), come la pagina dell'agenda.
 *
 * Che cosa non copre: il memo e le cose da fare di una delibera (`tests/Feature/Assemblee/Seguito/RinvioDelMemoEDellaCosaToltoDallAgendaTest.php`); la
 * finestra di conferma a video (è di `DataTableRowActions.vue`, e la frase la prova vitest).
 */

use App\Enums\Role;
use App\Models\Evento;
use App\Models\Gestionale\RispostaPromemoria;
use App\Models\RegistroModifica;
use App\Models\User;
use App\Services\Gestionale\RispostePromemoria;

require_once __DIR__.'/InboxCompitiScenario.php';

beforeEach(function () {
    $this->withoutVite();
    icsInizia($this);
});

function rtElimina($test, Evento $evento, array $dati = [], ?User $chi = null)
{
    return $test->actingAs($chi ?? $test->admin)->from(route('admin.eventi.index'))->delete(route('admin.eventi.destroy', $evento), $dati);
}

function rtRisposta(Evento $e): RispostaPromemoria
{
    return RispostaPromemoria::where('evento_id', $e->id)->where('argomento', 'compito')->firstOrFail();
}

it('rimandato una volta: «Elimina» dall\'agenda toglie il rinvio, il compito torna al suo giorno, aperto, con la frase e il messaggio', function () {
    $e = icsCompito($this, 'emissione_rata', [], 'Emetti la rata n. 3');
    $durata = $e->start_time->diffInSeconds($e->end_time);
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();
    expect(icsCasella($this))->toBe([])->and($e->fresh()->start_time->format('Y-m-d H:i'))->toBe('2026-06-20 09:00');
    $prima = RegistroModifica::query()->max('id') ?? 0;

    rtElimina($this, $e)->assertSessionHasNoErrors()
        ->assertSessionHas('message.message', 'Ho tolto il rinvio: il compito è tornato nell\'Action inbox, al 19/05/2026.');

    $e = Evento::find($e->id);
    expect($e)->not->toBeNull()
        ->and($e->start_time->format('Y-m-d H:i'))->toBe('2026-05-19 08:00')
        ->and($e->start_time->diffInSeconds($e->end_time))->toBe($durata)
        ->and((bool) $e->is_completed)->toBeFalse()
        ->and(icsCasella($this))->toBe(['Emetti la rata n. 3'])
        ->and(icsBarra($this))->toBe(1);
    $r = rtRisposta($e);
    expect($r->promemoria_evento_id)->toBeNull()->and($r->stato)->toBe('ricordamelo')
        ->and(collect($r->registro)->last()['tipo'])->toBe('rinvio_tolto');
    $righe = RegistroModifica::query()->where('id', '>', $prima)->where('area', 'agenda')->get();
    expect($righe)->toHaveCount(1)->and($righe[0]->riepilogo)->toBe('Rinvio tolto: il compito torna al 19/05/2026')
        ->and($righe[0]->oggetto_nome)->toBe('Compito «Emetti la rata n. 3»');
});

it('la riga della risposta del compito dice «Il promemoria nell\'agenda è stato tolto: il compito è tornato.»', function () {
    $e = icsCompito($this, 'emissione_rata', [], 'Emetti la rata n. 3');
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();
    rtElimina($this, $e)->assertSessionHasNoErrors();

    $props = $this->actingAs($this->admin)->get(route('admin.inbox'))->assertOk()->viewData('page')['props'];
    $compito = collect($props['tasks']['data'] ?? $props['tasks'])->firstWhere('title', 'Emetti la rata n. 3');
    expect($compito['risposta']['tornato'])->toBe(RispostePromemoria::FRASE_PROMEMORIA_TOLTO)
        ->and($compito['risposta']['tornato'])->toBe('Il promemoria nell\'agenda è stato tolto: il compito è tornato.');
});

it('rimandato due volte (20/06, poi 30/06): torna al giorno di prima del primo rinvio, non al 20/06', function () {
    $e = icsCompito($this, 'controllo_incassi', [], 'Verifica incassi - Rata 3');
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-30'])->assertSessionHasNoErrors();

    rtElimina($this, $e)->assertSessionHas('message.message', 'Ho tolto il rinvio: il compito è tornato nell\'Action inbox, al 19/05/2026.');

    expect(Evento::find($e->id)->start_time->format('Y-m-d'))->toBe('2026-05-19')->and(icsCasella($this))->toBe(['Verifica incassi - Rata 3']);
});

it('rimandato, tolto, rimandato di nuovo e tolto: il «prima» riparte dal giorno in cui il compito era tornato', function () {
    $e = icsCompito($this, 'emissione_rata', [], 'Emetti la rata n. 3');
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();
    rtElimina($this, $e)->assertSessionHasNoErrors();
    // Il compito è tornato al 19/05; lo si porta in avanti di un giorno a mano (l'agenda lo permette con «Modifica») e lo si rimanda ancora.
    $e->refresh()->update(['start_time' => '2026-05-20 08:00:00', 'end_time' => '2026-05-20 09:00:00']);
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-07-01'])->assertSessionHasNoErrors();

    rtElimina($this, $e)->assertSessionHas('message.message', 'Ho tolto il rinvio: il compito è tornato nell\'Action inbox, al 20/05/2026.');

    expect(Evento::find($e->id)->start_time->format('Y-m-d'))->toBe('2026-05-20');
});

it('un compito rimandato senza essere mai stato aperto dall\'agenda è lo stesso: la riga del registro della risposta tiene il «prima» di ogni rinvio', function () {
    $e = icsCompito($this, 'emissione_rata', [], 'Emetti la rata n. 3');
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-30'])->assertSessionHasNoErrors();

    $prima = collect(rtRisposta($e)->registro)->map(fn ($r) => $r['dati']['prima'] ?? null)->all();
    expect($prima)->toBe(['2026-05-19 08:00', '2026-06-20 09:00']);
});

it('un evento normale dell\'agenda si elimina come prima: «Cancellato»', function () {
    $evento = Evento::create(['title' => 'Sopralluogo al tetto', 'start_time' => '2026-06-03 10:00:00', 'end_time' => '2026-06-03 11:00:00', 'created_by' => $this->admin->id,
        'visibility' => 'public', 'is_approved' => true]);
    $prima = RegistroModifica::query()->max('id') ?? 0;

    rtElimina($this, $evento)->assertSessionHas('message.message', 'L\'evento in agenda è stato eliminato con successo.');

    expect(Evento::find($evento->id))->toBeNull()
        ->and(RegistroModifica::query()->where('id', '>', $prima)->where('area', 'agenda')->pluck('riepilogo')->all())->toBe(['Cancellato']);
});

it('il promemoria a parte si elimina come prima, e il compito torna al suo giorno (la chiave esterna)', function () {
    $f = icsCompito($this, 'pagamento_fornitore', [], 'Pagare la ditta Rossi');
    $f->update(['start_time' => now()->addDays(10), 'end_time' => now()->addDays(10)->addHour()]);
    icsRispondi($this, $f, ['tipo' => 'ricordamelo', 'giorno' => '2026-05-25'])->assertSessionHasNoErrors();
    $promemoria = Evento::find(rtRisposta($f)->promemoria_evento_id);
    expect($promemoria->id)->not->toBe($f->id)->and(icsCasella($this))->toBe([]);

    rtElimina($this, $promemoria)->assertSessionHas('message.message', 'L\'evento in agenda è stato eliminato con successo.');

    expect(Evento::find($promemoria->id))->toBeNull()->and(Evento::find($f->id))->not->toBeNull()
        ->and(icsCasella($this))->toBe(['Pagare la ditta Rossi']);
});

it('chi non può eliminare eventi non può togliere il rinvio: il compito resta dov\'è', function () {
    $e = icsCompito($this, 'emissione_rata', [], 'Emetti la rata n. 3');
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();
    $senza = User::factory()->create(['email_verified_at' => now()]);
    $senza->assignRole(Role::UTENTE->value);

    rtElimina($this, $e, [], $senza->fresh())->assertForbidden();

    expect(Evento::find($e->id)->start_time->format('Y-m-d'))->toBe('2026-06-20')
        ->and(rtRisposta($e)->promemoria_evento_id)->toBe($e->id)
        ->and(icsCasella($this))->toBe([]);
});

it('un compito rimandato e poi chiuso con «Fatto» non ha più un rinvio da togliere: si elimina come un evento', function () {
    $e = icsCompito($this, 'emissione_rata', [], 'Emetti la rata n. 3');
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();
    icsRispondi($this, $e, ['tipo' => 'fatto'])->assertSessionHasNoErrors();

    rtElimina($this, $e)->assertSessionHas('message.message', 'L\'evento in agenda è stato eliminato con successo.');

    expect(Evento::find($e->id))->toBeNull();
});

it('la pagina dell\'agenda dice di quale eventi è un rinvio e il giorno a cui tornerebbe (per la finestra di conferma)', function () {
    $e = icsCompito($this, 'emissione_rata', [], 'Emetti la rata n. 3');
    $normale = Evento::create(['title' => 'Assemblea ordinaria', 'start_time' => now()->addDays(3), 'end_time' => now()->addDays(3)->addHour(), 'created_by' => $this->admin->id,
        'visibility' => 'public', 'is_approved' => true]);
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();

    $eventi = collect($this->actingAs($this->admin)->get(route('admin.eventi.index', ['date_to' => '2026-07-30']))->assertOk()->viewData('page')['props']['eventi'])
        ->map(fn ($x) => json_decode(json_encode($x), true))->keyBy('id');

    expect($eventi[$e->id]['rinvio_del_compito'])->toBe(['torna_il' => '19/05/2026', 'cambiato' => false])
        ->and($eventi[$normale->id]['rinvio_del_compito'])->toBeNull();
});

it('ogni «mode» della rotta di cancellazione toglie solo il rinvio: il compito non ha una serie da cancellare', function (string $mode) {
    $e = icsCompito($this, 'emissione_rata', [], 'Emetti la rata n. 3');
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();

    rtElimina($this, $e, ['mode' => $mode, 'occurrence_date' => '2026-06-20 09:00:00'])
        ->assertSessionHas('message.message', 'Ho tolto il rinvio: il compito è tornato nell\'Action inbox, al 19/05/2026.');

    expect(Evento::find($e->id)->start_time->format('Y-m-d'))->toBe('2026-05-19');
})->with(['only_this', 'this_and_future', 'all']);

it('la seconda rotta di cancellazione (l\'elenco personale, `user.eventi.destroy`) ha la stessa regola', function () {
    $e = icsCompito($this, 'emissione_rata', [], 'Emetti la rata n. 3');
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();

    // La rotta sta dietro `CheckHasAnagrafica`: l'amministratore che è anche condòmino (o che ha una sua anagrafica) la raggiunge.
    \App\Models\Anagrafica::create(['user_id' => $this->admin->id, 'nome' => 'Vincenzo Studio', 'indirizzo' => 'Via Roma 1']);
    $this->actingAs($this->admin->fresh())->from(route('admin.eventi.index'))->delete(route('user.eventi.destroy', $e))
        ->assertSessionHas('message.message', 'Ho tolto il rinvio: il compito è tornato nell\'Action inbox, al 19/05/2026.');

    expect(Evento::find($e->id)->start_time->format('Y-m-d'))->toBe('2026-05-19')->and(icsCasella($this))->toBe(['Emetti la rata n. 3']);
});

it('un compito rimandato prima di questa correzione, senza «prima» nel registro, torna comunque al giorno di `dati.ricordamelo.prima`', function () {
    $e = icsCompito($this, 'emissione_rata', [], 'Emetti la rata n. 3');
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();
    $r = rtRisposta($e);
    $r->registro = [['tipo' => 'ricordamelo', 'il' => now()->toIso8601String(), 'utente_id' => null, 'utente' => '', 'nota' => '', 'dati' => ['giorno' => '2026-06-20']]];
    $r->save();

    rtElimina($this, $e)->assertSessionHas('message.message', 'Ho tolto il rinvio: il compito è tornato nell\'Action inbox, al 19/05/2026.');
});

it('una risposta senza nessun «prima» (scritta a mano) non perde il compito: resta al giorno che ha, senza il rinvio', function () {
    $e = icsCompito($this, 'emissione_rata', [], 'Emetti la rata n. 3');
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();
    $r = rtRisposta($e);
    $r->registro = [];
    $r->dati = ['ricordamelo' => ['giorno' => '2026-06-20']];
    $r->save();

    rtElimina($this, $e)->assertSessionHas('message.message', 'Ho tolto il rinvio: il compito è tornato nell\'Action inbox, al 20/06/2026.');

    expect(Evento::find($e->id))->not->toBeNull()->and(rtRisposta($e)->promemoria_evento_id)->toBeNull()->and(icsCasella($this))->toBe(['Emetti la rata n. 3']);
});

/*
 * Correzioni della tappa 2b: B2 (il giorno cambiato dopo il rinvio resta) e B3 (la finestra manda `solo_rinvio`: se il rinvio non c'è più, il compito non si elimina).
 */

it('B2: cosa da fare al 19/05, «Ricordamelo» al 20/06, poi il giorno cambiato a mano al 15/07: «Togli il rinvio» lascia il 15/07 e dice che l\'hai cambiato tu', function () {
    $e = icsCompito($this, 'emissione_rata', [], 'Emetti la rata n. 3');
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();
    // Dopo il rinvio, il giorno del compito lo sposta l'amministratore (per esempio dal passo 6 di un'assemblea).
    $e->refresh()->update(['start_time' => '2026-07-15 09:00:00', 'end_time' => '2026-07-15 10:00:00']);
    $prima = RegistroModifica::query()->max('id') ?? 0;

    // La finestra dell'agenda lo sa prima di chiedere.
    $eventi = collect($this->actingAs($this->admin)->get(route('admin.eventi.index', ['date_to' => '2026-08-30']))->assertOk()->viewData('page')['props']['eventi'])
        ->map(fn ($x) => json_decode(json_encode($x), true))->keyBy('id');
    expect($eventi[$e->id]['rinvio_del_compito'])->toBe(['torna_il' => '15/07/2026', 'cambiato' => true]);

    rtElimina($this, $e, ['solo_rinvio' => 1])->assertSessionHasNoErrors()
        ->assertSessionHas('message.message', 'Ho tolto il rinvio. Il giorno del compito l\'avevi cambiato dopo: resta il 15/07/2026.');

    $e = Evento::find($e->id);
    expect($e->start_time->format('Y-m-d H:i'))->toBe('2026-07-15 09:00')->and($e->end_time->format('Y-m-d H:i'))->toBe('2026-07-15 10:00')
        ->and((bool) $e->is_completed)->toBeFalse()
        ->and(rtRisposta($e)->promemoria_evento_id)->toBeNull()
        ->and(collect(rtRisposta($e)->registro)->last()['tipo'])->toBe('rinvio_tolto');
    $righe = RegistroModifica::query()->where('id', '>', $prima)->where('area', 'agenda')->get();
    expect($righe)->toHaveCount(1)->and($righe[0]->riepilogo)->toBe('Rinvio tolto: il compito resta al 15/07/2026');
});

it('B2: il giorno non cambiato dopo il rinvio torna come prima, anche con il «solo_rinvio» della finestra', function () {
    $e = icsCompito($this, 'emissione_rata', [], 'Emetti la rata n. 3');
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();

    rtElimina($this, $e, ['solo_rinvio' => 1])->assertSessionHas('message.message', 'Ho tolto il rinvio: il compito è tornato nell\'Action inbox, al 19/05/2026.');

    expect(Evento::find($e->id)->start_time->format('Y-m-d'))->toBe('2026-05-19');
});

it('B3: il rinvio è già stato tolto da un\'altra pagina e la finestra manda `solo_rinvio`: il compito non si elimina, e il messaggio lo dice', function () {
    $e = icsCompito($this, 'emissione_rata', [], 'Emetti la rata n. 3');
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();
    rtElimina($this, $e)->assertSessionHasNoErrors();
    expect(rtRisposta($e)->promemoria_evento_id)->toBeNull();
    $prima = RegistroModifica::query()->max('id') ?? 0;

    // La pagina vecchia manda di nuovo «Togli il rinvio».
    rtElimina($this, $e, ['solo_rinvio' => 1])->assertSessionHas('message.message', 'Il rinvio non c\'è più: il compito non è stato eliminato. Ricarica la pagina.');

    expect(Evento::find($e->id))->not->toBeNull()->and(icsCasella($this))->toBe(['Emetti la rata n. 3'])
        ->and(RegistroModifica::query()->where('id', '>', $prima)->count())->toBe(0);
});

it('B3: la stessa regola nella seconda rotta (l\'elenco personale, `user.eventi.destroy`)', function () {
    $e = icsCompito($this, 'emissione_rata', [], 'Emetti la rata n. 3');
    icsRispondi($this, $e, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-20'])->assertSessionHasNoErrors();
    rtElimina($this, $e)->assertSessionHasNoErrors();
    \App\Models\Anagrafica::create(['user_id' => $this->admin->id, 'nome' => 'Vincenzo Studio', 'indirizzo' => 'Via Roma 1']);

    $this->actingAs($this->admin->fresh())->from(route('admin.eventi.index'))->delete(route('user.eventi.destroy', $e), ['solo_rinvio' => 1])
        ->assertSessionHas('message.message', 'Il rinvio non c\'è più: il compito non è stato eliminato. Ricarica la pagina.');

    expect(Evento::find($e->id))->not->toBeNull();
});
