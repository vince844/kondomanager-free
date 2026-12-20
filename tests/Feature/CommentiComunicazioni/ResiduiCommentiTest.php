<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # I residui dei commenti: rifiutare un commento in attesa, le email, la bozza, la scheda del pannello
 *
 * - chi ha «Approva» senza «Elimina» rifiuta un commento in attesa con «Nascondi», e l'autore sa che non è stato pubblicato;
 * - l'oggetto dell'email «da moderare» dice il titolo, nelle quattro lingue;
 * - in spagnolo le email dei commenti delle segnalazioni non restano in inglese;
 * - una bozza non lancia l'avviso della creazione, e chi è aggiunto dopo non riceve due volte;
 * - un'email di un commento non parte se la preferenza è stata spenta mentre aspettava in coda;
 * - nel pannello chi non modera ritrova nella scheda della segnalazione il suo commento in attesa.
 */

use App\Enums\NotificationType;
use App\Events\Comunicazioni\NotifyUserOfCreatedComunicazione;
use App\Listeners\Comunicazioni\SendNewComunicazioneNotificationToUser;
use App\Models\Commento;
use App\Models\Comunicazione;
use App\Models\Evento;
use App\Models\NotificationPreference;
use App\Notifications\Commenti\CommentoApprovatoNotification;
use App\Notifications\Commenti\CommentoEliminatoNotification;
use App\Notifications\Commenti\CommentoInAttesaNotification;
use App\Notifications\Commenti\CommentoModificatoInAttesaNotification;
use App\Notifications\Commenti\CommentoNascostoNotification;
use App\Notifications\Commenti\NuovoCommentoNotification;
use App\Notifications\Comunicazioni\NewComunicazioneNotification;
use App\Services\Gestionale\Inbox\CompitoDaModerare;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/CommentiScenario.php';

// Dalla 1.13.0-beta.5 (decisione 1477) gli avvisi della bacheca, delle segnalazioni e dei documenti partono all'account di chi ce l'ha, non
// alla sua anagrafica: le prove sul destinatario guardano l'account.
beforeEach(function () {
    ccmPrepara($this);
    $this->withoutVite();
    $this->segnalazione = ccmSegnalazione($this->aurora, $this->mario);
});

/** Un ruolo del pannello che legge e approva i commenti delle segnalazioni, senza «Elimina». */
function t6k_moderatore($test): \App\Models\User
{
    $ruolo = ccmRuolo('Moderatore senza elimina', [
        'Accesso pannello amministratore', 'Visualizza segnalazioni', 'Visualizza comunicazioni',
        CCM_PERMESSI_SEGNALAZIONI['visualizza'], CCM_PERMESSI_SEGNALAZIONI['approva'],
        CCM_PERMESSI['visualizza'], CCM_PERMESSI['approva'],
    ]);

    return ccmUtente([$test->aurora->id], 'Il Moderatore', $ruolo);
}

function t6k_compiti_aperti(): int
{
    return Evento::where('tipo', CompitoDaModerare::TIPO)->where('is_completed', false)->count();
}

test('chi ha «Approva» senza «Elimina» rifiuta un commento in attesa con «Nascondi», e l\'autore sa che non è stato pubblicato', function () {
    $moderatore = t6k_moderatore($this);
    $id = ccmCommentoSalvato($this->segnalazione, $this->mario, 'Il mio vicino non paga', $this->aurora, null, 'in_attesa');
    app(CompitoDaModerare::class)->sincronizza($this->segnalazione);
    expect(t6k_compiti_aperti())->toBe(1);

    $this->actingAs($moderatore)->post(route('admin.commenti.modera', $id))->assertRedirect();

    expect(Commento::find($id)->stato)->toBe('nascosto')
        ->and(Commento::find($id)->moderato_da)->toBe($moderatore->id)
        ->and(t6k_compiti_aperti())->toBe(0);

    Notification::assertSentTo($this->mario, CommentoNascostoNotification::class, function (CommentoNascostoNotification $n) {
        $mail = $n->toMail($this->mario);
        $testo = implode("\n", $mail->introLines);

        return $mail->subject === 'Un tuo commento non è stato pubblicato'
            && str_contains($testo, 'non è stato approvato dall\'amministratore del condominio e non è stato pubblicato')
            && ! str_contains($testo, 'gli altri non lo vedono più');
    });
});

test('sulla comunicazione, lo stesso: il commento in attesa si nasconde e la frase dice «non è stato pubblicato»', function () {
    $c = ccmComunicazione([$this->aurora], $this->admin);
    $id = ccmCommentoSalvato($c, $this->mario, 'Chi paga il ponteggio?', $this->aurora, null, 'in_attesa');

    $this->actingAs($this->admin)->post(route('admin.commenti.modera', $id))->assertRedirect();

    expect(Commento::find($id)->stato)->toBe('nascosto');
    $mail = Notification::sent($this->mario, CommentoNascostoNotification::class)->sole()->toMail($this->mario);
    expect($mail->subject)->toBe('Un tuo commento non è stato pubblicato')
        ->and($mail->introLines[0])->toContain('comunicazione "Lavori al tetto"')
        ->and($mail->introLines[0])->toContain('non è stato pubblicato');
});

test('un commento già pubblicato, nascosto, dice ancora che gli altri non lo vedono più', function () {
    $id = ccmCommentoSalvato($this->segnalazione, $this->mario, 'Pubblicato', $this->aurora);

    $this->actingAs($this->admin)->post(route('admin.commenti.modera', $id))->assertRedirect();

    $mail = Notification::sent($this->mario, CommentoNascostoNotification::class)->sole()->toMail($this->mario);
    expect($mail->subject)->toBe('Un tuo commento è stato nascosto')
        ->and($mail->introLines[0])->toContain('gli altri non lo vedono più');
});

test('la frase «non pubblicato» c\'è nelle quattro lingue, per le segnalazioni e le comunicazioni', function (string $lingua) {
    foreach (['hidden_ticket_comment', 'hidden_communication_comment'] as $blocco) {
        foreach (['subject_pending', 'line_1_pending'] as $chiave) {
            $nome = "notifications.{$blocco}.{$chiave}";
            expect(__($nome, [], $lingua))->not->toBe($nome, "Manca {$nome} in {$lingua}");
        }
    }
})->with(['it', 'en', 'es', 'pt']);

test('senza «Approva» non si nasconde un commento in attesa', function () {
    $id = ccmCommentoSalvato($this->segnalazione, $this->mario, 'In attesa', $this->aurora, null, 'in_attesa');

    $this->actingAs($this->collaboratrice)->post(route('admin.commenti.modera', $id))->assertForbidden();

    expect(Commento::find($id)->stato)->toBe('in_attesa');
});

test('nella scheda chi modera ha «Nascondi» anche sul commento in attesa; chi non modera no', function () {
    $c = ccmComunicazione([$this->aurora], $this->admin);
    $id = ccmCommentoSalvato($c, $this->mario, 'In attesa', $this->aurora, null, 'in_attesa');

    $azioni = fn (array $props) => collect($props['discussioni'])->flatMap(fn ($d) => $d['commenti'])->firstWhere('id', $id)['azioni'];

    expect($azioni(ccmScheda($this, t6k_moderatore($this), $c, 'admin'))['nascondi'])->toBeTrue()
        ->and($azioni(ccmScheda($this, $this->mario, $c))['nascondi'])->toBeFalse();
});

test('l\'oggetto dell\'email «da moderare» dice il titolo, nelle quattro lingue', function (string $lingua) {
    $c = ccmComunicazione([$this->aurora], $this->admin);
    $suSegnalazione = ccmCommentoSalvato($this->segnalazione, $this->mario, 'Uno', $this->aurora, null, 'in_attesa');
    $suComunicazione = ccmCommentoSalvato($c, $this->mario, 'Due', $this->aurora, null, 'in_attesa');

    app()->setLocale($lingua);
    foreach ([[$suSegnalazione, 'Il cancello non chiude'], [$suComunicazione, 'Lavori al tetto']] as [$id, $titolo]) {
        $oggetto = (new CommentoInAttesaNotification(Commento::find($id)))->toMail($this->admin)->subject;

        expect($oggetto)->toContain("«{$titolo}»")
            ->and($oggetto)->not->toContain('Segnalazione')
            ->and($oggetto)->not->toContain('Comunicazione')
            ->and($oggetto)->not->toContain(':title');
    }
})->with(['it', 'en', 'es', 'pt']);

test('in italiano l\'oggetto è «Nuovo commento da moderare su «titolo»»', function () {
    $id = ccmCommentoSalvato($this->segnalazione, $this->mario, 'Uno', $this->aurora, null, 'in_attesa');

    $mail = (new CommentoInAttesaNotification(Commento::find($id)))->toMail($this->admin);

    expect($mail->subject)->toBe('Nuovo commento da moderare su «Il cancello non chiude»');
});

test('in spagnolo le email dei commenti delle segnalazioni non sono in inglese', function () {
    foreach ([
        'new_ticket_comment' => ['subject', 'greeting', 'line_1', 'action', 'line_2'],
        'approved_ticket_comment' => ['subject', 'line_1', 'action'],
        'pending_ticket_comment' => ['subject', 'line_1', 'line_2', 'action'],
    ] as $blocco => $chiavi) {
        foreach ($chiavi as $chiave) {
            $nome = "notifications.{$blocco}.{$chiave}";
            expect(__($nome, [], 'es'))->not->toBe(__($nome, [], 'en'), "{$nome} in spagnolo è in inglese");
        }
    }
});

test('l\'email del commento approvato chiama la segnalazione con la parola della lingua', function () {
    $id = ccmCommentoSalvato($this->segnalazione, $this->mario, 'Approvato', $this->aurora);

    app()->setLocale('es');
    $mail = (new CommentoApprovatoNotification(Commento::find($id)))->toMail($this->mario);
    expect($mail->introLines[0])->toContain('la incidencia "Il cancello non chiude"')
        ->and($mail->introLines[0])->not->toContain('segnalazione');

    app()->setLocale('it');
    $mail = (new CommentoApprovatoNotification(Commento::find($id)))->toMail($this->mario);
    expect($mail->introLines[0])->toBe('Il tuo commento sulla segnalazione "Il cancello non chiude" è stato approvato e pubblicato.');
});

/* ------------------------------------------------------------------------------------------------
 | La bozza con la coda ferma
 ------------------------------------------------------------------------------------------------ */

/** I dati del modulo di creazione e di modifica di una comunicazione del pannello. */
function t6k_modulo($test, bool $pubblicata, array $persone = []): array
{
    return [
        'subject' => 'Assemblea del 15/12', 'description' => 'Convocazione.', 'priority' => 'media',
        'can_comment' => true, 'is_featured' => false, 'is_published' => $pubblicata,
        'condomini_ids' => [$test->aurora->id], 'anagrafiche' => $persone,
    ];
}

test('la creazione di una bozza non lancia l\'avviso; quella di una pubblicata sì', function () {
    Event::fake([NotifyUserOfCreatedComunicazione::class]);

    $this->actingAs($this->admin)->post(route('admin.comunicazioni.store'), t6k_modulo($this, false))->assertSessionHasNoErrors();
    Event::assertNotDispatched(NotifyUserOfCreatedComunicazione::class);

    $this->actingAs($this->admin)->post(route('admin.comunicazioni.store'), t6k_modulo($this, true))->assertSessionHasNoErrors();
    Event::assertDispatched(NotifyUserOfCreatedComunicazione::class, 1);
});

test('con la coda ferma, chi è aggiunto dopo la creazione riceve un avviso solo; chi c\'era riceve il suo', function () {
    // L'avviso della creazione resta in coda: si cattura l'evento e si esegue il suo ascoltatore dopo la modifica.
    $inCoda = null;
    Event::fake([NotifyUserOfCreatedComunicazione::class]);
    $this->actingAs($this->admin)->post(route('admin.comunicazioni.store'), t6k_modulo($this, true, [$this->mario->anagrafica->id]))
        ->assertSessionHasNoErrors();
    Event::assertDispatched(NotifyUserOfCreatedComunicazione::class, function ($e) use (&$inCoda) {
        $inCoda = serialize($e);

        return true;
    });

    $c = Comunicazione::query()->latest('id')->firstOrFail();
    $this->actingAs($this->admin)->put(
        route('admin.comunicazioni.update', $c),
        t6k_modulo($this, true, [$this->mario->anagrafica->id, $this->paolo->anagrafica->id])
    )->assertSessionHasNoErrors();
    Notification::assertSentToTimes($this->paolo, NewComunicazioneNotification::class, 1);

    app(SendNewComunicazioneNotificationToUser::class)->handle(unserialize($inCoda));

    Notification::assertSentToTimes($this->paolo, NewComunicazioneNotification::class, 1);
    Notification::assertSentToTimes($this->mario, NewComunicazioneNotification::class, 1);
});

test('con la coda ferma, chi è tolto prima che la coda riparta non riceve l\'avviso', function () {
    $inCoda = null;
    Event::fake([NotifyUserOfCreatedComunicazione::class]);
    $this->actingAs($this->admin)->post(route('admin.comunicazioni.store'), t6k_modulo($this, true, [$this->mario->anagrafica->id, $this->paolo->anagrafica->id]))
        ->assertSessionHasNoErrors();
    Event::assertDispatched(NotifyUserOfCreatedComunicazione::class, function ($e) use (&$inCoda) {
        $inCoda = serialize($e);

        return true;
    });
    Comunicazione::query()->latest('id')->firstOrFail()->anagrafiche()->sync([$this->mario->anagrafica->id]);

    app(SendNewComunicazioneNotificationToUser::class)->handle(unserialize($inCoda));

    Notification::assertSentToTimes($this->mario, NewComunicazioneNotification::class, 1);
    Notification::assertNotSentTo($this->paolo, NewComunicazioneNotification::class);
});

test('un avviso di creazione rimasto in coda da prima, senza le persone di allora, avvisa come faceva', function () {
    $c = ccmComunicazione([$this->aurora], $this->admin);
    $vecchio = new NotifyUserOfCreatedComunicazione([], $c);
    $vecchio->platea = null;

    app(SendNewComunicazioneNotificationToUser::class)->handle(unserialize(serialize($vecchio)));

    Notification::assertSentTo($this->mario, NewComunicazioneNotification::class);
});

/* ------------------------------------------------------------------------------------------------
 | La preferenza spenta mentre l'email è in coda
 ------------------------------------------------------------------------------------------------ */

test('l\'email di un commento non parte se la preferenza si è spenta mentre aspettava', function (string $classe, string $stato, string $chi, NotificationType $tipo) {
    $id = ccmCommentoSalvato($this->segnalazione, $this->mario, 'Un commento', $this->aurora, null, $stato);
    $destinatario = $chi === 'admin' ? $this->admin : $this->mario;
    $notifica = new $classe(Commento::find($id));

    expect($notifica->shouldSend($destinatario->fresh(), 'mail'))->toBeTrue();

    NotificationPreference::query()->where('user_id', $destinatario->id)->where('type', $tipo->value)->update(['enabled' => false]);

    expect($notifica->shouldSend($destinatario->fresh(), 'mail'))->toBeFalse();
})->with([
    'nuovo commento' => [NuovoCommentoNotification::class, 'pubblicato', 'admin', NotificationType::NEW_COMMENT],
    'in attesa' => [CommentoInAttesaNotification::class, 'in_attesa', 'admin', NotificationType::COMMENT_UNDER_MODERATION],
    'modificato in attesa' => [CommentoModificatoInAttesaNotification::class, 'in_attesa', 'admin', NotificationType::COMMENT_EDITED_UNDER_MODERATION],
    'approvato' => [CommentoApprovatoNotification::class, 'pubblicato', 'mario', NotificationType::COMMENT_APPROVED],
    'nascosto' => [CommentoNascostoNotification::class, 'nascosto', 'mario', NotificationType::COMMENT_HIDDEN],
    'eliminato' => [CommentoEliminatoNotification::class, 'pubblicato', 'mario', NotificationType::COMMENT_REMOVED],
]);

test('su una comunicazione vale la preferenza delle comunicazioni, non quella delle segnalazioni', function () {
    $c = ccmComunicazione([$this->aurora], $this->admin);
    $id = ccmCommentoSalvato($c, $this->mario, 'Un commento', $this->aurora);
    $notifica = new NuovoCommentoNotification(Commento::find($id));

    NotificationPreference::query()->where('user_id', $this->admin->id)->where('type', NotificationType::NEW_COMMENT->value)->update(['enabled' => false]);
    expect($notifica->shouldSend($this->admin->fresh(), 'mail'))->toBeTrue();

    NotificationPreference::query()->where('user_id', $this->admin->id)->where('type', NotificationType::NEW_COMMUNICATION_COMMENT->value)->update(['enabled' => false]);
    expect($notifica->shouldSend($this->admin->fresh(), 'mail'))->toBeFalse();
});

/* ------------------------------------------------------------------------------------------------
 | Il proprio commento in attesa nella scheda del pannello
 ------------------------------------------------------------------------------------------------ */

test('nel pannello chi non modera ritrova il suo commento in attesa, e non quello degli altri', function () {
    $ruolo = ccmRuolo('Portiere', [
        'Accesso pannello amministratore', 'Visualizza segnalazioni',
        CCM_PERMESSI_SEGNALAZIONI['visualizza'], CCM_PERMESSI_SEGNALAZIONI['commenta'],
    ]);
    $gino = ccmUtente([$this->aurora->id], 'Gino Portiere', $ruolo);

    $this->actingAs($gino)->post(route('admin.segnalazioni.commenti.store', $this->segnalazione), ['corpo' => 'Ho chiamato il fabbro'])
        ->assertSessionHasNoErrors();
    $suo = Commento::query()->where('user_id', $gino->id)->sole();
    expect($suo->stato)->toBe('in_attesa');
    $diMario = ccmCommentoSalvato($this->segnalazione, $this->mario, 'Di Mario in attesa', $this->aurora, null, 'in_attesa');
    $nascosto = ccmCommentoSalvato($this->segnalazione, $this->mario, 'Di Mario nascosto', $this->aurora, null, 'nascosto');

    $props = fn (\App\Models\User $chi, string $porta = 'admin') => json_decode(json_encode(
        $this->actingAs($chi)->get(route($porta . '.segnalazioni.show', $this->segnalazione))->assertOk()->viewData('page')['props']
    ), true);

    $diGino = $props($gino)['segnalazione'];
    expect(collect($diGino['commentiInAttesa'])->pluck('id')->all())->toBe([$suo->id])
        ->and($diGino['commentiNascosti'] ?? [])->toBe([])
        ->and(json_encode($diGino))->not->toContain('Di Mario in attesa')
        ->and(json_encode($diGino))->not->toContain('Di Mario nascosto');

    // Chi modera li riceve tutti, com'era.
    $dello = $props($this->admin)['segnalazione'];
    expect(collect($dello['commentiInAttesa'])->pluck('id')->all())->toBe([$suo->id, $diMario])
        ->and(collect($dello['commentiNascosti'])->pluck('id')->all())->toBe([$nascosto]);

    // Nel portale, com'era: ognuno solo i suoi in attesa, mai i nascosti, anche chi nel pannello modera. Dalla 1.13.0-beta.5 i commenti del
    // portale sono un elenco solo (`segnalazione.commenti.elenco`, contratto `CommentiDellaSegnalazione`): i propri in attesa hanno `in_attesa`.
    foreach ([$this->mario, $this->admin] as $chi) {
        $portale = collect($props($chi, 'user')['segnalazione']['commenti']['elenco'] ?? []);
        expect($portale->where('in_attesa', true)->pluck('id')->all())->toBe($chi->is($this->mario) ? [$diMario] : [])
            ->and($portale->pluck('id')->intersect([$nascosto])->values()->all())->toBe([])
            ->and($portale->pluck('id')->all())->not->toContain($suo->id);
    }
});
