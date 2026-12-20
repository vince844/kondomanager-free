<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Approva» delle segnalazioni con il portale dei condòmini spento (decisione 1555 (1)), come le comunicazioni e i documenti (1438):
 * dalla card (`SegnalazioneApprovalController`) e in blocco (`SegnalazioniInBlocco::approva`) l'approvazione vale, ma la segnalazione
 * resta non pubblicata, non parte `NotifyUserOfApprovedSegnalazione` e il messaggio è giallo: dalla card la frase
 * `PortaleCondomini::SEGNALAZIONE_APPROVATA_NON_PUBBLICATA`, in blocco la stessa con il numero (`segnalazioni.in_blocco.approvate_portale_spento`).
 *
 * La frase non dice «nessun condòmino la vede»: chi l'ha scritta la sua segnalazione la vede sempre (`Segnalazione::scopeVisibiliNelPortale`),
 * e qui si prova che nel portale la vede lui e nessun altro condòmino del palazzo.
 *
 * Con il portale acceso tutto com'era: approvata, pubblicata, con l'evento (`SegnalazioniInBloccoTest`). L'elenco riceve lo stato del
 * portale (`portale`), per le finestre di «Approva» della card e del blocco (`SegnalazioniList.test.ts`).
 */

use App\Enums\Role;
use App\Events\Notifiche\DestinatariDaAvvisare;
use App\Events\Segnalazioni\NotifyUserOfApprovedSegnalazione;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Segnalazione;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Support\PortaleCondomini;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $this->admin = User::factory()->create(['name' => 'Laura Studio', 'email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->marta = sapsCondomino('Marta Acciaioli', $this->aurora);
    $this->luigi = sapsCondomino('Luigi Verdi', $this->aurora);

    $crea = fn (string $oggetto, array $campi = []) => Segnalazione::create(array_merge([
        'subject' => $oggetto, 'description' => 'Da vedere.', 'created_by' => $this->marta->id, 'condominio_id' => $this->aurora->id,
        'priority' => 'media', 'stato' => 'aperta', 'is_published' => false, 'is_approved' => false, 'is_private' => false, 'can_comment' => true,
    ], $campi));
    $this->portone = $crea('Portone rotto');
    $this->ascensore = $crea('Ascensore fermo');
    $this->luce = $crea('Luce scale', ['is_approved' => true, 'is_published' => true]);

    Event::fake([NotifyUserOfApprovedSegnalazione::class]);
});

function sapsCondomino(string $nome, Condominio $palazzo): User
{
    $user = User::factory()->create(['name' => $nome, 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    Anagrafica::create(['user_id' => $user->id, 'nome' => $nome, 'indirizzo' => 'Via Roma 12', 'email' => null])->condomini()->attach($palazzo->id);

    return $user->fresh();
}

function sapsPortale(bool $acceso): void
{
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = $acceso;
    $impostazioni->save();
}

/** @return array{0: bool, 1: bool} approvata, pubblicata */
function sapsStato(Segnalazione $s): array
{
    $s = $s->fresh();

    return [(bool) $s->is_approved, (bool) $s->is_published];
}

it('portale spento, in blocco: le approva e non le pubblica, nessun evento, il messaggio giallo con la frase del portale', function () {
    sapsPortale(false);

    $risposta = $this->actingAs($this->admin)->post(route('admin.segnalazioni.approva-in-blocco'), [
        'ids' => [$this->portone->id, $this->ascensore->id, $this->luce->id],
    ])->assertRedirect();

    expect(sapsStato($this->portone))->toBe([true, false])
        ->and(sapsStato($this->ascensore))->toBe([true, false])
        // Quella già approvata e pubblicata non si tocca, come con il portale acceso.
        ->and(sapsStato($this->luce))->toBe([true, true]);
    Event::assertNotDispatched(NotifyUserOfApprovedSegnalazione::class);
    expect($risposta->getSession()->get('message'))->toBe([
        'type' => 'warning',
        'message' => '2 segnalazioni approvate. Il portale dei condòmini è spento: non sono pubblicate, nel portale ognuna la vede solo chi l\'ha scritta e non parte nessuna email. 1 lo era già.',
    ]);
});

it('portale spento, in blocco con una sola: la frase al singolare, sempre gialla', function () {
    sapsPortale(false);

    $risposta = $this->actingAs($this->admin)->post(route('admin.segnalazioni.approva-in-blocco'), ['ids' => [$this->portone->id]]);

    expect($risposta->getSession()->get('message'))->toBe([
        'type' => 'warning',
        'message' => '1 segnalazione approvata. Il portale dei condòmini è spento: non è pubblicata, nel portale la vede solo chi l\'ha scritta e non parte nessuna email.',
    ]);
});

it('portale spento, dalla card: la approva e non la pubblica, nessun evento, il messaggio giallo con la stessa frase', function () {
    sapsPortale(false);

    $this->actingAs($this->admin)->from(route('admin.segnalazioni.index'))
        ->put(route('admin.segnalazioni.toggle-approval', $this->portone))
        ->assertRedirect(route('admin.segnalazioni.index'))
        ->assertSessionHas('message', ['type' => 'warning', 'message' => PortaleCondomini::SEGNALAZIONE_APPROVATA_NON_PUBBLICATA]);

    expect(sapsStato($this->portone))->toBe([true, false]);
    Event::assertNotDispatched(NotifyUserOfApprovedSegnalazione::class);
});

it('portale spento: la stessa segnalazione esce uguale dalla card e dal blocco', function () {
    sapsPortale(false);

    $this->actingAs($this->admin)->put(route('admin.segnalazioni.toggle-approval', $this->portone))->assertRedirect();
    $this->actingAs($this->admin)->post(route('admin.segnalazioni.approva-in-blocco'), ['ids' => [$this->ascensore->id]])->assertRedirect();

    expect(sapsStato($this->ascensore))->toBe(sapsStato($this->portone))
        ->and(sapsStato($this->ascensore))->toBe([true, false]);
});

it('portale spento: nel portale l\'approvata la vede chi l\'ha scritta, e nessun altro condòmino del palazzo', function () {
    sapsPortale(false);
    $this->actingAs($this->admin)->put(route('admin.segnalazioni.toggle-approval', $this->portone))->assertRedirect();

    expect(Segnalazione::visibiliNelPortale($this->marta)->whereKey($this->portone->id)->exists())->toBeTrue()
        ->and(Segnalazione::visibiliNelPortale($this->luigi)->whereKey($this->portone->id)->exists())->toBeFalse()
        // Quella approvata e pubblicata prima, il vicino la vede come sempre.
        ->and(Segnalazione::visibiliNelPortale($this->luigi)->whereKey($this->luce->id)->exists())->toBeTrue();
});

it('portale spento: «Togli approvazione» dalla card lavora come sempre, senza email', function () {
    sapsPortale(false);

    $this->actingAs($this->admin)->put(route('admin.segnalazioni.toggle-approval', $this->luce))
        ->assertSessionHas('message', ['type' => 'warning', 'message' => __('segnalazioni.success_unapprove_ticket')]);

    expect(sapsStato($this->luce))->toBe([false, false]);
    Event::assertNotDispatched(NotifyUserOfApprovedSegnalazione::class);
});

it('portale acceso, dalla card e in blocco: come prima, approvate e pubblicate con l\'evento, messaggio verde', function () {
    sapsPortale(true);

    $this->actingAs($this->admin)->put(route('admin.segnalazioni.toggle-approval', $this->portone))
        ->assertSessionHas('message', ['type' => 'success', 'message' => __('segnalazioni.success_approve_ticket')]);
    $risposta = $this->actingAs($this->admin)->post(route('admin.segnalazioni.approva-in-blocco'), ['ids' => [$this->ascensore->id]]);

    expect(sapsStato($this->portone))->toBe([true, true])
        ->and(sapsStato($this->ascensore))->toBe([true, true]);
    Event::assertDispatchedTimes(NotifyUserOfApprovedSegnalazione::class, 2);
    expect($risposta->getSession()->get('message'))->toBe([
        'type' => 'success',
        'message' => '1 segnalazione approvata e pubblicata. Gli avvisi partono come dalla scheda.',
    ]);
});

it('l\'elenco riceve lo stato del portale, per le finestre di «Approva»: spento con la riga, acceso senza', function () {
    sapsPortale(false);
    $this->actingAs($this->admin)->get(route('admin.segnalazioni.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('portale', [
            'acceso' => false,
            'riga' => PortaleCondomini::SEGNALAZIONE_NON_PUBBLICATA,
            'url_interruttore' => route('impostazioni.generali'),
        ]));

    sapsPortale(true);
    $this->actingAs($this->admin)->get(route('admin.segnalazioni.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('portale.acceso', true)->where('portale.riga', null));
});

// ── «Modifica» e la scheda (lo stesso giro della decisione 1555 (1), chiesto dopo dal coordinatore) ───────────────────────────────────────

/** Il modulo di «Modifica» com'è salvato dalla pagina: la tendina dell'approvazione e la visibilità «Pubblicata» o «Bozza». */
function sapsModulo(Segnalazione $s, bool $approvata, bool $pubblicata): array
{
    return [
        'subject' => $s->subject, 'description' => $s->description, 'priority' => $s->priority, 'stato' => $s->stato,
        'condominio_id' => $s->condominio_id, 'can_comment' => true, 'is_featured' => false,
        'is_published' => $pubblicata, 'is_approved' => $approvata, 'avvisa_destinatari' => false,
    ];
}

it('portale spento, da «Modifica»: approvata con «Pubblicata» resta non pubblicata, nessun evento, il messaggio giallo della card', function () {
    sapsPortale(false);

    $this->actingAs($this->admin)->put(route('admin.segnalazioni.update', $this->portone), sapsModulo($this->portone, true, true))
        ->assertRedirect(route('admin.segnalazioni.index'))
        ->assertSessionHas('message', ['type' => 'warning', 'message' => PortaleCondomini::SEGNALAZIONE_APPROVATA_NON_PUBBLICATA]);

    expect(sapsStato($this->portone))->toBe([true, false])
        ->and(Segnalazione::visibiliNelPortale($this->luigi)->whereKey($this->portone->id)->exists())->toBeFalse();
    Event::assertNotDispatched(NotifyUserOfApprovedSegnalazione::class);
});

it('portale spento, da «Modifica»: una approvata in bozza messa su «Pubblicata» resta in bozza, con la riga del portale', function () {
    sapsPortale(false);
    $this->portone->forceFill(['is_approved' => true, 'is_published' => false])->save();

    $this->actingAs($this->admin)->put(route('admin.segnalazioni.update', $this->portone), sapsModulo($this->portone, true, true))
        ->assertSessionHas('message', ['type' => 'warning', 'message' => PortaleCondomini::SEGNALAZIONE_NON_PUBBLICATA]);

    expect(sapsStato($this->portone))->toBe([true, false]);
    Event::assertNotDispatched(NotifyUserOfApprovedSegnalazione::class);
});

it('portale spento, da «Modifica»: una già pubblicata resta com\'è, e si salva con il messaggio di sempre', function () {
    sapsPortale(false);

    $this->actingAs($this->admin)->put(route('admin.segnalazioni.update', $this->luce), sapsModulo($this->luce, true, true))
        ->assertSessionHas('message', ['type' => 'success', 'message' => __('segnalazioni.success_update_ticket')]);

    expect(sapsStato($this->luce))->toBe([true, true]);
});

it('portale acceso, da «Modifica»: come prima, approvata e pubblicata con l\'evento', function () {
    sapsPortale(true);

    $this->actingAs($this->admin)->put(route('admin.segnalazioni.update', $this->portone), sapsModulo($this->portone, true, true))
        ->assertSessionHas('message', ['type' => 'success', 'message' => __('segnalazioni.success_update_ticket')]);

    expect(sapsStato($this->portone))->toBe([true, true]);
    Event::assertDispatchedTimes(NotifyUserOfApprovedSegnalazione::class, 1);
});

it('la scheda e «Modifica» ricevono lo stato del portale: spento con la riga, acceso senza', function () {
    sapsPortale(false);
    $spento = ['acceso' => false, 'riga' => PortaleCondomini::SEGNALAZIONE_NON_PUBBLICATA, 'url_interruttore' => route('impostazioni.generali')];
    $this->actingAs($this->admin)->get(route('admin.segnalazioni.show', $this->portone))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('portale', $spento));
    $this->actingAs($this->admin)->get(route('admin.segnalazioni.edit', $this->portone))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('portale', $spento));

    sapsPortale(true);
    $this->actingAs($this->admin)->get(route('admin.segnalazioni.show', $this->portone))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('portale.acceso', true)->where('portale.riga', null));
    $this->actingAs($this->admin)->get(route('admin.segnalazioni.edit', $this->portone))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('portale.acceso', true)->where('portale.riga', null));
});

// ── «Avvisa i destinatari» in «Modifica» a portale spento: come le comunicazioni, nessun avviso ───────────────────────────────────────────

/** Una segnalazione pubblicata, scritta dallo studio e indirizzata a Luigi; il modulo la indirizza anche a Marta e accende «Avvisa i destinatari». */
function sapsModificaConAvviso($test): array
{
    $citofono = Segnalazione::create([
        'subject' => 'Citofono muto', 'description' => 'Non suona.', 'created_by' => $test->admin->id, 'condominio_id' => $test->aurora->id,
        'priority' => 'media', 'stato' => 'aperta', 'is_published' => true, 'is_approved' => true, 'is_private' => false, 'can_comment' => true,
    ]);
    $citofono->anagrafiche()->attach($test->luigi->anagrafica->id);

    $modulo = array_merge(sapsModulo($citofono, true, true), [
        'anagrafiche' => [$test->luigi->anagrafica->id, $test->marta->anagrafica->id],
        'avvisa_destinatari' => true,
    ]);

    return [$citofono, $modulo];
}

it('portale acceso, da «Modifica» con «Avvisa i destinatari»: come prima, «nuovo» a chi si aggiunge e «aggiornato» a chi c\'era', function () {
    sapsPortale(true);
    Event::fake([NotifyUserOfApprovedSegnalazione::class, DestinatariDaAvvisare::class]);
    [$citofono, $modulo] = sapsModificaConAvviso($this);

    $this->actingAs($this->admin)->put(route('admin.segnalazioni.update', $citofono), $modulo)
        ->assertSessionHas('message', ['type' => 'success', 'message' => __('segnalazioni.success_update_ticket')]);

    Event::assertDispatched(DestinatariDaAvvisare::class, fn (DestinatariDaAvvisare $e) => $e->motivo === 'nuovo' && $e->anagraficaIds === [$this->marta->anagrafica->id]);
    Event::assertDispatched(DestinatariDaAvvisare::class, fn (DestinatariDaAvvisare $e) => $e->motivo === 'aggiornato' && $e->anagraficaIds === [$this->luigi->anagrafica->id]);
});

it('portale spento, da «Modifica» con «Avvisa i destinatari»: la modifica si salva e non parte nessun avviso, né a chi c\'era né a chi si aggiunge', function () {
    sapsPortale(false);
    Event::fake([NotifyUserOfApprovedSegnalazione::class, DestinatariDaAvvisare::class]);
    [$citofono, $modulo] = sapsModificaConAvviso($this);

    $this->actingAs($this->admin)->put(route('admin.segnalazioni.update', $citofono), $modulo)
        ->assertSessionHas('message', ['type' => 'success', 'message' => __('segnalazioni.success_update_ticket')]);

    expect($citofono->fresh()->anagrafiche()->pluck('anagrafiche.id')->sort()->values()->all())
        ->toBe(collect([$this->luigi->anagrafica->id, $this->marta->anagrafica->id])->sort()->values()->all());
    Event::assertNotDispatched(DestinatariDaAvvisare::class);
});
