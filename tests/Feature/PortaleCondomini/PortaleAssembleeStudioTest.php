<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Assemblee\Assemblea;
use App\Models\Assemblee\VerbaleDellAssemblea;
use App\Models\RegistroModifica;
use App\Models\User;
use App\Services\Assemblee\Convocazione\StatoDellaConvocazione;
use App\Services\Assemblee\Verbale\LetturaDelVerbale;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

require_once __DIR__ . '/../Assemblee/Sala/SalaDiViaRoma12.php';
require_once __DIR__ . '/../Assemblee/Verbale/VerbaleDiViaRoma12.php';

/**
 * # I tre gesti dello studio sul portale dei condòmini (1.13.0-beta.5, tappa 15; decisione 684)
 *
 * «Mostra l'assemblea ai convocati» (di serie spento), «Deleghe dal portale» (di serie acceso) e «Pubblica nel portale» sul verbale registrato: ognuno è una
 * riga del registro, scritta una volta sola; spegnere o togliere chiede il motivo, che è il perché della riga; chi non gestisce le assemblee non cambia
 * niente; il passo «Convocazione» e il passo «Verbale» dicono «Adesso: …».
 */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    ContestoDelRegistro::azzera();
    ConvocazioneDiViaRoma12::oggi('2026-11-26 10:00');
    Storage::fake(app(ArchivioDocumenti::class)->nomeDisco());
    $this->withoutVite();
});
afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

function pasStudio(TestCase $t): array
{
    $s = SalaDiViaRoma12::nuovo($t);
    $a = SalaDiViaRoma12::convoca(SalaDiViaRoma12::ordinaria($s), $s);

    return [$s, $a->refresh()];
}

function pasPassoConvocazione(TestCase $t, $s, Assemblea $a): array
{
    $t->actingAs($s->admin);

    return app(StatoDellaConvocazione::class)->perLaPagina($a->refresh())['portale'];
}

function pasGesto(TestCase $t, $s, Assemblea $a, string $rotta, array $corpo)
{
    return $t->actingAs($s->admin)->patch(route('admin.gestionale.assemblee.convocazione.' . $rotta, [$s->c, $a]), $corpo);
}

it('«Mostra l\'assemblea ai convocati»: di serie spenta; accesa è una riga del registro; spegnerla vuole il motivo, che sta nel perché', function () {
    [$s, $a] = pasStudio($this);
    $portale = pasPassoConvocazione($this, $s, $a);
    expect($a->nel_portale_dal)->toBeNull()
        ->and($portale['mostra'])->toMatchArray(['acceso' => false, 'si_puo' => true, 'perche' => null,
            'rotta' => route('admin.gestionale.assemblee.convocazione.nel-portale', [$s->c, $a])])
        ->and($portale['mostra']['adesso'])->toStartWith('nel portale i convocati non la vedono');
    $riga = ViaRoma12::ultimaRiga();

    pasGesto($this, $s, $a, 'nel-portale', ['acceso' => true])->assertRedirect()->assertSessionHasNoErrors();
    $righe = ViaRoma12::righe($riga);
    expect($a->refresh()->nel_portale_dal)->not->toBeNull()->and($righe)->toHaveCount(1)
        ->and($righe[0]->riepilogo)->toBe('Assemblea ordinaria del 15/12/2026: mostrata ai convocati nel portale')
        ->and($righe[0]->perche)->toBeNull()
        ->and(pasPassoConvocazione($this, $s, $a)['mostra'])->toMatchArray(['acceso' => true])
        ->and(pasPassoConvocazione($this, $s, $a)['mostra']['adesso'])->toBe('i convocati la vedono nel portale dal 26/11/2026.');

    // Lo stesso valore due volte non scrive una seconda riga.
    $riga = ViaRoma12::ultimaRiga();
    pasGesto($this, $s, $a, 'nel-portale', ['acceso' => true])->assertSessionHasNoErrors();
    expect(ViaRoma12::righe($riga))->toHaveCount(0);

    // Toglierla vuole il motivo.
    pasGesto($this, $s, $a, 'nel-portale', ['acceso' => false])->assertSessionHasErrors(['motivo']);
    pasGesto($this, $s, $a, 'nel-portale', ['acceso' => false, 'motivo' => '   '])->assertSessionHasErrors(['motivo']);
    expect($a->refresh()->nel_portale_dal)->not->toBeNull();
    pasGesto($this, $s, $a, 'nel-portale', ['acceso' => false, 'motivo' => 'Va riconvocata con altre date.'])->assertSessionHasNoErrors();
    $righe = ViaRoma12::righe($riga);
    expect($a->refresh()->nel_portale_dal)->toBeNull()->and($righe)->toHaveCount(1)
        ->and($righe[0]->riepilogo)->toBe('Assemblea ordinaria del 15/12/2026: tolta dal portale dei condòmini')
        ->and($righe[0]->perche)->toBe('Va riconvocata con altre date.');
});

it('«Deleghe dal portale»: di serie accese; spegnerle vuole il motivo e una riga; riaccenderle no', function () {
    [$s, $a] = pasStudio($this);
    expect(pasPassoConvocazione($this, $s, $a)['deleghe'])->toMatchArray(['acceso' => true, 'si_puo' => true,
        'rotta' => route('admin.gestionale.assemblee.convocazione.deleghe-dal-portale', [$s->c, $a])]);
    $riga = ViaRoma12::ultimaRiga();

    pasGesto($this, $s, $a, 'deleghe-dal-portale', ['acceso' => false])->assertSessionHasErrors(['motivo']);
    expect($a->refresh()->deleghe_dal_portale)->toBeTrue();
    pasGesto($this, $s, $a, 'deleghe-dal-portale', ['acceso' => false, 'motivo' => 'Le deleghe si raccolgono solo su carta.'])->assertSessionHasNoErrors();
    expect($a->refresh()->deleghe_dal_portale)->toBeFalse()
        ->and(ViaRoma12::righe($riga)->pluck('riepilogo')->all())->toBe(['Assemblea ordinaria del 15/12/2026: deleghe dal portale spente'])
        ->and(ViaRoma12::righe($riga)[0]->perche)->toBe('Le deleghe si raccolgono solo su carta.')
        ->and(pasPassoConvocazione($this, $s, $a)['deleghe']['adesso'])->toStartWith('la delega si dà solo con il modulo di carta');

    $riga = ViaRoma12::ultimaRiga();
    pasGesto($this, $s, $a, 'deleghe-dal-portale', ['acceso' => true])->assertSessionHasNoErrors();
    expect($a->refresh()->deleghe_dal_portale)->toBeTrue()
        ->and(ViaRoma12::righe($riga)->pluck('riepilogo')->all())->toBe(['Assemblea ordinaria del 15/12/2026: deleghe dal portale accese']);
});

it('chi non gestisce le assemblee, o un\'assemblea di un altro condominio, non cambia niente', function () {
    [$s, $a] = pasStudio($this);
    $lettore = ViaRoma12::utente([\App\Enums\Permission::VIEW_ASSEMBLEE]);

    $this->actingAs($lettore)->patch(route('admin.gestionale.assemblee.convocazione.nel-portale', [$s->c, $a]), ['acceso' => true])->assertForbidden();
    expect($a->refresh()->nel_portale_dal)->toBeNull();

    $altro = \App\Models\Condominio::factory()->create();
    $this->actingAs($s->admin)->patch(route('admin.gestionale.assemblee.convocazione.nel-portale', [$altro, $a]), ['acceso' => true])->assertNotFound();
    expect($a->refresh()->nel_portale_dal)->toBeNull();

    // Chi legge soltanto vede il perché nel passo, con l'interruttore spento.
    $this->actingAs($lettore);
    $portale = app(StatoDellaConvocazione::class)->perLaPagina($a)['portale'];
    expect($portale['mostra'])->toMatchArray(['si_puo' => false, 'perche' => 'Serve «Gestisce le assemblee».']);
});

it('«Come si firmano» (decisione 1541): di serie con l\'accesso o a mano; «Solo a mano» è una riga del registro, una volta sola; chi non gestisce no', function () {
    [$s, $a] = pasStudio($this);
    expect(pasPassoConvocazione($this, $s, $a)['deleghe'])->toMatchArray(['solo_a_mano' => false,
        'firma_rotta' => route('admin.gestionale.assemblee.convocazione.firma-delle-deleghe', [$s->c, $a])])
        ->and(pasPassoConvocazione($this, $s, $a)['deleghe']['firma_adesso'])->toContain('firma elettronica semplice');
    $riga = ViaRoma12::ultimaRiga();

    pasGesto($this, $s, $a, 'firma-delle-deleghe', ['solo_a_mano' => true])->assertRedirect()->assertSessionHasNoErrors();
    expect($a->refresh()->deleghe_solo_a_mano)->toBeTrue()
        ->and(ViaRoma12::righe($riga)->pluck('riepilogo')->all())->toBe(['Assemblea ordinaria del 15/12/2026: deleghe dal portale solo firmate a mano'])
        ->and(ViaRoma12::righe($riga)[0]->perche)->toBeNull()
        ->and(pasPassoConvocazione($this, $s, $a)['deleghe'])->toMatchArray(['solo_a_mano' => true])
        ->and(pasPassoConvocazione($this, $s, $a)['deleghe']['firma_adesso'])->toStartWith('il condòmino scarica la delega intestata');

    // Lo stesso valore due volte non scrive una seconda riga; un valore che non è sì o no, l'errore.
    $riga = ViaRoma12::ultimaRiga();
    pasGesto($this, $s, $a, 'firma-delle-deleghe', ['solo_a_mano' => true])->assertSessionHasNoErrors();
    pasGesto($this, $s, $a, 'firma-delle-deleghe', ['solo_a_mano' => 'forse'])->assertSessionHasErrors(['solo_a_mano']);
    expect(ViaRoma12::righe($riga))->toHaveCount(0);

    pasGesto($this, $s, $a, 'firma-delle-deleghe', ['solo_a_mano' => false])->assertSessionHasNoErrors();
    expect($a->refresh()->deleghe_solo_a_mano)->toBeFalse()
        ->and(ViaRoma12::righe($riga)->pluck('riepilogo')->all())->toBe(['Assemblea ordinaria del 15/12/2026: deleghe dal portale firmate con l\'accesso o a mano']);

    $lettore = ViaRoma12::utente([\App\Enums\Permission::VIEW_ASSEMBLEE]);
    $this->actingAs($lettore)->patch(route('admin.gestionale.assemblee.convocazione.firma-delle-deleghe', [$s->c, $a]), ['solo_a_mano' => true])->assertForbidden();
    $altro = \App\Models\Condominio::factory()->create();
    $this->actingAs($s->admin)->patch(route('admin.gestionale.assemblee.convocazione.firma-delle-deleghe', [$altro, $a]), ['solo_a_mano' => true])->assertNotFound();
    expect($a->refresh()->deleghe_solo_a_mano)->toBeFalse();
});

it('«Annulla e riconvoca» porta con sé «Solo firmate a mano»', function () {
    [$s, $a] = pasStudio($this);
    pasGesto($this, $s, $a, 'firma-delle-deleghe', ['solo_a_mano' => true])->assertSessionHasNoErrors();
    $nuova = \App\Services\Assemblee\StatiDellAssemblea::annullaERiconvoca($a->refresh(), 'Riconvocata con altre date.',
        [['convocazione' => 'prima', 'numero' => 1, 'fissata_il' => '2026-12-21 08:00'], ['convocazione' => 'seconda', 'numero' => 1, 'fissata_il' => '2026-12-22 18:00']], $s->admin);
    expect((bool) $nuova->deleghe_solo_a_mano)->toBeTrue();
});

it('nella sala, la delega dal portale dice come è firmata e quando è arrivata; quella con l\'accesso si apre come PDF', function () {
    [$s, $a] = pasStudio($this);
    $a->forceFill(['nel_portale_dal' => now()])->saveQuietly();
    $rita = User::factory()->create(['email' => 'rita@example.com', 'email_verified_at' => now()]);
    $rita->assignRole(\App\Enums\Role::UTENTE->value);
    $s->persone['rita']->forceFill(['user_id' => $rita->id])->saveQuietly();
    $s->persone['rita']->condomini()->syncWithoutDetaching([$s->c->id]);
    \Illuminate\Support\Facades\Notification::fake();

    $this->actingAs($rita)->from(route('user.assemblee.show', $a->id))->post(route('user.assemblee.delega.store', $a->id),
        ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id, 'tutti_i_punti' => true, 'firma' => 'accesso'])->assertSessionHasNoErrors();
    $d = \App\Models\Assemblee\DelegaDellAssemblea::query()->firstOrFail();

    $riga = \App\Services\Assemblee\Sala\LetturaDellaSala::delega($d->refresh(), $s->c->id);
    expect($riga)->toMatchArray(['arrivata_come' => 'portale', 'firma' => 'accesso', 'mandata_il' => '2026-11-26 10:00',
        'scansione' => route('admin.gestionale.assemblee.deleghe.scansione', [$s->c->id, $a->id, $d->id])]);
    $pdf = $this->actingAs($s->admin)->get($riga['scansione'])->assertOk();
    expect(substr((string) ($pdf->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $pdf->streamedContent() : $pdf->getContent()), 0, 5))->toBe('%PDF-');

    // Una delega di carta: niente firma né ora del portale.
    $carta = \App\Services\Assemblee\Sala\LetturaDellaSala::delega($d->replicate()->forceFill(['arrivata_come' => \App\Enums\Assemblee\ArrivoDellaDelega::CARTA_PRIMA, 'dati' => [], 'documento_id' => null]), $s->c->id);
    expect($carta)->toMatchArray(['firma' => null, 'mandata_il' => null, 'scansione' => null]);
});

/** La sala chiusa e il verbale n. 42 registrato. @return array{0: Beta51Scenario, 1: Assemblea, 2: VerbaleDellAssemblea} */
function pasStudioConVerbale(TestCase $t): array
{
    [$s, $a] = VerbaleDiViaRoma12::salaChiusa($t);
    $verbale = VerbaleDiViaRoma12::genera($t, $s, $a);

    return [$s, $a, $verbale];
}

it('«Pubblica nel portale»: solo sul verbale registrato; una riga sul verbale; toglierlo vuole il motivo', function () {
    [$s, $a, $verbale] = pasStudioConVerbale($this);
    $rotta = route('admin.gestionale.assemblee.verbale.nel_portale', [$s->c, $a, $verbale]);

    // Una bozza non si pubblica, e il passo lo dice.
    $this->actingAs($s->admin)->patch($rotta, ['acceso' => true])->assertSessionHasErrors(['acceso']);
    expect($verbale->refresh()->nel_portale_dal)->toBeNull();
    $passo = app(LetturaDelVerbale::class)->perIlPasso($a->refresh());
    expect($passo['riunioni'][0]['verbale']['portale'])->toBeNull();

    VerbaleDiViaRoma12::registra($this, $s, $verbale)->assertSessionHasNoErrors();
    $passo = app(LetturaDelVerbale::class)->perIlPasso($a->refresh());
    expect($passo['riunioni'][0]['verbale']['portale'])->toMatchArray(['acceso' => false, 'si_puo' => true, 'perche' => null, 'rotta' => $rotta])
        ->and($passo['riunioni'][0]['verbale']['portale']['adesso'])->toStartWith('il verbale non è nel portale');
    $riga = ViaRoma12::ultimaRiga();

    $this->actingAs($s->admin)->patch($rotta, ['acceso' => true])->assertRedirect()->assertSessionHasNoErrors();
    $righe = ViaRoma12::righe($riga);
    expect($verbale->refresh()->nel_portale_dal)->not->toBeNull()->and($righe)->toHaveCount(1)
        ->and($righe[0]->oggetto_tipo)->toBe('verbale')
        ->and($righe[0]->riepilogo)->toContain('Verbale n. 42')->toContain('copia pubblicata nel portale dei condòmini');
    $passo = app(LetturaDelVerbale::class)->perIlPasso($a->refresh());
    expect($passo['riunioni'][0]['verbale']['portale']['acceso'])->toBeTrue()
        // L'assemblea non è mostrata ai convocati: il passo lo ricorda.
        ->and($passo['riunioni'][0]['verbale']['portale']['adesso'])->toContain('non è mostrata ai convocati');

    $this->actingAs($s->admin)->patch($rotta, ['acceso' => false])->assertSessionHasErrors(['motivo']);
    $riga = ViaRoma12::ultimaRiga();
    $this->actingAs($s->admin)->patch($rotta, ['acceso' => false, 'motivo' => 'C\'era un errore nei voti del punto 4.'])->assertSessionHasNoErrors();
    $righe = ViaRoma12::righe($riga);
    expect($verbale->refresh()->nel_portale_dal)->toBeNull()->and($righe)->toHaveCount(1)
        ->and($righe[0]->riepilogo)->toContain('copia tolta dal portale dei condòmini')
        ->and($righe[0]->perche)->toBe('C\'era un errore nei voti del punto 4.');

    // Il verbale con l'indirizzo di un'altra assemblea: 404, e non cambia niente.
    $altra = SalaDiViaRoma12::ordinaria($s);
    $this->actingAs($s->admin)->patch(route('admin.gestionale.assemblee.verbale.nel_portale', [$s->c, $altra, $verbale]), ['acceso' => true])->assertNotFound();
    expect($verbale->refresh()->nel_portale_dal)->toBeNull();
    // Chi non gestisce le assemblee: no.
    $lettore = ViaRoma12::utente([\App\Enums\Permission::VIEW_ASSEMBLEE]);
    $this->actingAs($lettore)->patch($rotta, ['acceso' => true])->assertForbidden();
});
