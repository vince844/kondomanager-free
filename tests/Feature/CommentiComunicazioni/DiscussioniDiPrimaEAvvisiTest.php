<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # I commenti dopo il cambio dei destinatari, l'avviso allo studio e le azioni di moderazione nel portale
 *
 * - i commenti scritti prima di cambiare i destinatari di una comunicazione restano allo studio, in sola lettura, sotto «Prima del
 *   cambio dei destinatari»; i condòmini non li vedono;
 * - l'email «nuovo commento» va a chi dello studio apre la scheda e ha acceso la voce, anche senza un'anagrafica nel palazzo;
 * - nel portale, sulle comunicazioni, «Approva», «Nascondi» e «Mostra di nuovo» non si offrono (non hanno una rotta lì); sulle segnalazioni restano.
 */

use App\Models\Commento;
use App\Notifications\Commenti\NuovoCommentoNotification;
use App\Models\NotificationPreference;
use App\Enums\NotificationType;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/CommentiScenario.php';

beforeEach(function () {
    ccmPrepara($this);
    $this->withoutVite();
});

/** Lo studio cambia i destinatari dal modulo della comunicazione, con le persone scelte (vuoto: solo i palazzi). */
function t6i_destinatari($test, $comunicazione, array $palazzi, array $persone): void
{
    $c = $comunicazione->fresh();
    $test->actingAs($test->admin)->put(route('admin.comunicazioni.update', $c), [
        'subject' => $c->subject, 'description' => $c->description, 'priority' => $c->priority,
        'can_comment' => true, 'is_featured' => false, 'is_published' => true,
        'condomini_ids' => array_map(fn ($k) => $k->id, $palazzi),
        'anagrafiche' => array_map(fn ($u) => $u->anagrafica->id, $persone),
        'avvisa_destinatari' => false,
    ])->assertSessionHasNoErrors()->assertRedirect();
}

/** Tutti i testi dei commenti che la scheda manda a chi guarda, di ogni discussione. */
function t6i_testi($test, $user, $comunicazione, string $porta = 'user'): array
{
    $props = ccmScheda($test, $user, $comunicazione, $porta) ?? ['discussioni' => []];

    return collect($props['discussioni'])->flatMap(fn ($d) => collect($d['commenti'])->pluck('corpo'))->sort()->values()->all();
}

test('i commenti della discussione unica restano allo studio, in sola lettura, dopo il cambio a persone; i condòmini non li vedono', function () {
    $c = ccmComunicazione([$this->aurora, $this->borea], $this->admin);
    ccmCommentoSalvato($c, $this->mario, 'Chi paga il ponteggio?', $this->aurora);
    ccmCommentoSalvato($c, $this->lucia, 'Anche a noi interessa', $this->borea);

    t6i_destinatari($this, $c, [$this->aurora, $this->borea], [$this->mario, $this->lucia]);

    $props = ccmScheda($this, $this->admin, $c, 'admin');
    $prima = ccmDiscussione($props, 'prima:tutti');
    expect($prima)->not->toBeNull('lo studio non vede più i commenti di prima')
        ->and($prima['titolo'])->toBe('Prima del cambio dei destinatari')
        ->and($prima['puo_scrivere'])->toBeFalse()
        ->and(collect($prima['commenti'])->pluck('corpo')->all())->toBe(['Chi paga il ponteggio?', 'Anche a noi interessa'])
        // In fondo, dopo le discussioni che ci sono.
        ->and(collect($props['discussioni'])->last()['chiave'])->toBe('prima:tutti');
    foreach ($prima['commenti'] as $commento) {
        expect($commento['azioni'])->toBe(['modifica' => false, 'elimina' => false, 'approva' => false, 'nascondi' => false, 'mostra' => false]);
    }

    // Nessun condòmino li vede: né chi li ha scritti, né gli altri destinatari.
    foreach ([$this->mario, $this->lucia, $this->paolo] as $condomino) {
        expect(t6i_testi($this, $condomino, $c))->toBe([], "{$condomino->name} vede i commenti di prima");
    }

    // Nessuno ci scrive.
    ccmScrivi($this, $this->admin, $c, 'prima:tutti', 'Rispondo qui', 'admin');
    expect(ccmCommenti($c)->count())->toBe(2);
});

test('le discussioni di una persona tolta dai destinatari restano allo studio con il suo nome, e solo allo studio', function () {
    $c = ccmComunicazione([$this->aurora], $this->admin, [], [$this->mario, $this->paolo]);
    ccmCommentoSalvato($c, $this->mario, 'Il mio balcone', $this->aurora, $this->mario);
    ccmCommentoSalvato($c, $this->paolo, 'Il mio box', $this->aurora, $this->paolo);

    t6i_destinatari($this, $c, [$this->aurora], [$this->paolo]);

    $props = ccmScheda($this, $this->admin, $c, 'admin');
    $prima = ccmDiscussione($props, 'prima:persona:' . $this->mario->id);
    expect($prima)->not->toBeNull()
        ->and($prima['titolo'])->toBe('Prima del cambio dei destinatari · Mario Rossi')
        ->and($prima['puo_scrivere'])->toBeFalse()
        ->and(collect($prima['commenti'])->pluck('corpo')->all())->toBe(['Il mio balcone'])
        // La discussione di Paolo resta quella di sempre.
        ->and(collect(ccmDiscussione($props, ccmChiavePersona($this->paolo))['commenti'])->pluck('corpo')->all())->toBe(['Il mio box'])
        ->and(t6i_testi($this, $this->paolo, $c))->toBe(['Il mio box']);

    // Mario non è più destinatario: la scheda non gli si apre, e il suo commento non lo legge da nessuna parte.
    expect(ccmScheda($this, $this->mario, $c))->toBeNull();
});

test('da persone a palazzi le discussioni private restano allo studio: nella discussione unica non entrano e i condòmini non le leggono', function () {
    $c = ccmComunicazione([$this->aurora], $this->admin, [], [$this->mario]);
    ccmCommentoSalvato($c, $this->mario, 'Il mio vicino non paga', $this->aurora, $this->mario);

    t6i_destinatari($this, $c, [$this->aurora], []);

    $props = ccmScheda($this, $this->admin, $c, 'admin');
    expect(collect($props['discussioni'])->pluck('chiave')->all())->toBe([ccmChiaveUnica(), 'prima:persona:' . $this->mario->id])
        ->and(collect(ccmDiscussione($props, ccmChiaveUnica())['commenti'])->pluck('corpo')->all())->toBe([])
        ->and(t6i_testi($this, $this->paolo, $c))->toBe([])
        ->and(t6i_testi($this, $this->mario, $c))->toBe([]);
});

test('i commenti di prima seguono le regole di chi legge: chi non modera non riceve gli in attesa e i nascosti degli altri', function () {
    $c = ccmComunicazione([$this->aurora], $this->admin);
    ccmCommentoSalvato($c, $this->mario, 'Pubblicato', $this->aurora);
    ccmCommentoSalvato($c, $this->mario, 'In attesa', $this->aurora, null, 'in_attesa');
    ccmCommentoSalvato($c, $this->mario, 'Nascosto', $this->aurora, null, 'nascosto');

    t6i_destinatari($this, $c, [$this->aurora], [$this->mario]);

    expect(t6i_testi($this, $this->admin, $c, 'admin'))->toBe(['In attesa', 'Nascosto', 'Pubblicato'])
        // La collaboratrice ha il pannello ma non «Approva».
        ->and(t6i_testi($this, $this->collaboratrice, $c, 'admin'))->toBe(['Pubblicato']);
});

test('senza «Visualizza commenti» lo studio non riceve neppure i commenti di prima', function () {
    $ruolo = ccmRuolo('Studio cieco', ['Accesso pannello amministratore', 'Visualizza comunicazioni']);
    $cieco = ccmStudioSenzaAnagrafica('Studio Cieco', $ruolo);
    $c = ccmComunicazione([$this->aurora], $this->admin);
    ccmCommentoSalvato($c, $this->mario, 'Chi paga il ponteggio?', $this->aurora);

    t6i_destinatari($this, $c, [$this->aurora], [$this->mario]);

    expect(ccmScheda($this, $cieco, $c, 'admin')['discussioni'])->toBe([]);
});

test('senza un cambio dei destinatari non compare nessun gruppo «di prima»', function () {
    $c = ccmComunicazione([$this->aurora, $this->borea], $this->admin);
    ccmCommentoSalvato($c, $this->mario, 'Chi paga il ponteggio?', $this->aurora);

    expect(ccmChiaviInScheda($this, $this->admin, $c, 'admin'))->toBe([ccmChiaveUnica()]);
});

// ---------------------------------------------------------------- l'email «nuovo commento» allo studio

test('il commento pubblicato avvisa chi dello studio apre la scheda e ha acceso la voce, anche senza un\'anagrafica nel palazzo', function () {
    $s = ccmSegnalazione($this->aurora, $this->paolo);
    $studio = ccmStudioSenzaAnagrafica('Studio Senza Anagrafica');
    $spento = ccmStudioSenzaAnagrafica('Studio Che Ha Spento');
    NotificationPreference::where('user_id', $spento->id)->where('type', NotificationType::NEW_COMMENT->value)->update(['enabled' => false]);
    // Un collaboratore di un ruolo senza «Visualizza segnalazioni» non apre la scheda.
    $ruolo = ccmRuolo('Solo il pannello', ['Accesso pannello amministratore', 'Visualizza commenti segnalazioni']);
    $senzaScheda = ccmStudioSenzaAnagrafica('Studio Senza Scheda', $ruolo);

    $this->actingAs($this->mario)->post(route('user.segnalazioni.commenti.store', $s), ['corpo' => 'Anche da me'])->assertSessionHasNoErrors();

    expect(t6i_commenti($s)->sole()->stato)->toBe('pubblicato')
        ->and(ccmDestinatari(NuovoCommentoNotification::class))->toContain($studio->id)
        ->and(ccmDestinatari(NuovoCommentoNotification::class))->not->toContain($spento->id)
        ->and(ccmDestinatari(NuovoCommentoNotification::class))->not->toContain($senzaScheda->id);

    // L'email porta alla scheda del pannello, all'ancora dei commenti.
    $notifica = Notification::sent($studio, NuovoCommentoNotification::class)->sole();
    expect($notifica->toMail($studio)->actionUrl)->toBe(route('admin.segnalazioni.show', $s) . '#commenti')
        ->and($notifica->shouldSend($studio, 'mail'))->toBeTrue();
});

test('sulla comunicazione ai palazzi l\'avviso va allo studio di qualunque palazzo che apre la scheda; chi non vede i commenti resta fuori', function () {
    $c = ccmComunicazione([$this->aurora], $this->admin);
    $studio = ccmStudioSenzaAnagrafica('Studio Senza Anagrafica');
    $ruolo = ccmRuolo('Senza vedere i commenti', ['Accesso pannello amministratore', 'Visualizza comunicazioni']);
    $cieco = ccmStudioSenzaAnagrafica('Studio Senza Commenti', $ruolo);

    ccmScrivi($this, $this->mario, $c, ccmChiaveUnica(), 'Si può spostare?')->assertSessionHasNoErrors();

    expect(ccmDestinatari(NuovoCommentoNotification::class))->toContain($studio->id)
        ->and(ccmDestinatari(NuovoCommentoNotification::class))->not->toContain($cieco->id)
        // L'autore non riceve mai il suo.
        ->and(ccmDestinatari(NuovoCommentoNotification::class))->not->toContain($this->mario->id);
});

// ---------------------------------------------------------------- le azioni di moderazione nel portale

test('nel portale «Approva», «Nascondi» e «Mostra di nuovo» non si offrono a chi modera, e nel pannello sì', function () {
    $c = ccmComunicazione([$this->aurora], $this->admin, ['commenti_moderati' => true]);
    $inAttesa = ccmCommentoSalvato($c, $this->mario, 'Da approvare', $this->aurora, null, 'in_attesa');
    $pubblicato = ccmCommentoSalvato($c, $this->mario, 'Pubblicato', $this->aurora);
    $nascosto = ccmCommentoSalvato($c, $this->mario, 'Nascosto', $this->aurora, null, 'nascosto');

    $azioni = function (string $porta) use ($c) {
        return collect(ccmDiscussione(ccmScheda($this, $this->admin, $c, $porta), ccmChiaveUnica())['commenti'])
            ->mapWithKeys(fn ($commento) => [$commento['id'] => $commento['azioni']]);
    };

    // Dalla 1.13.0-beta.5 il portale manda solo i commenti pubblicati e i propri in attesa (contratto `DiscussioneDellaComunicazione`): quello in
    // attesa e quello nascosto di Mario lo studio li modera dal pannello.
    expect($azioni('user')->keys()->all())->toBe([$pubblicato]);
    foreach ([$inAttesa, $pubblicato, $nascosto] as $id) {
        expect($azioni('user')[$id]['approva'] ?? false)->toBeFalse()
            ->and($azioni('user')[$id]['nascondi'] ?? false)->toBeFalse()
            ->and($azioni('user')[$id]['mostra'] ?? false)->toBeFalse();
    }
    expect($azioni('admin')[$inAttesa]['approva'])->toBeTrue()
        ->and($azioni('admin')[$pubblicato]['nascondi'])->toBeTrue()
        ->and($azioni('admin')[$nascosto]['mostra'])->toBeTrue();
});

test('nella scheda della segnalazione chi modera approva e nasconde dal pannello: il portale non ha i comandi della moderazione', function () {
    // Fino alla 1.13.0-beta.5 la scheda del portale dava a chi modera «Approva» e «Nascondi». La pagina nuova del portale (contratto
    // `CommentoDellaSegnalazione`) ha solo «Modifica» ed «Elimina» per i propri commenti: chi modera lo fa dalla scheda del pannello.
    // Per aprire la scheda del portale lo studio ha un'anagrafica nel palazzo (l'amministratore dello scenario).
    $s = ccmSegnalazione($this->aurora, $this->mario);
    $inAttesa = ccmCommentoSalvato($s, $this->admin, 'Il mio in attesa', $this->aurora, null, 'in_attesa');
    $pubblicato = ccmCommentoSalvato($s, $this->mario, 'Pubblicato', $this->aurora);

    $props = json_decode(json_encode(
        $this->actingAs($this->admin)->get(route('user.segnalazioni.show', $s))->assertOk()->viewData('page')['props']
    ), true);
    $righe = collect($props['segnalazione']['commenti']['elenco'])->keyBy('id');
    expect($righe->keys()->all())->toBe([$inAttesa, $pubblicato])
        ->and($righe[$inAttesa]['in_attesa'])->toBeTrue()
        ->and(array_keys($righe[$pubblicato]))->not->toContain('azioni');

    $pannello = json_decode(json_encode(
        $this->actingAs($this->admin)->get(route('admin.segnalazioni.show', $s))->assertOk()->viewData('page')['props']
    ), true);
    $righe = collect($pannello['segnalazione']['commenti'])->merge($pannello['segnalazione']['commentiInAttesa'] ?? [])->keyBy('id');

    expect($righe[$inAttesa]['azioni']['approva'])->toBeTrue()
        ->and($righe[$pubblicato]['azioni']['nascondi'])->toBeTrue();
});

/** I commenti di una segnalazione a database, in ordine. */
function t6i_commenti($segnalazione): \Illuminate\Support\Collection
{
    return Commento::query()
        ->where('commentable_type', $segnalazione->getMorphClass())
        ->where('commentable_id', $segnalazione->getKey())
        ->orderBy('id')
        ->get();
}
