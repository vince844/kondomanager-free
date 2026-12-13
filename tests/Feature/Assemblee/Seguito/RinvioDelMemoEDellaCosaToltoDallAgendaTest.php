<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Enums\Assemblee\TipoCosaDaFare;
use App\Models\Assemblee\CosaDaFareDellaDelibera;
use App\Models\Evento;
use App\Services\Assemblee\MemoriaDelCondominio;
use App\Services\Assemblee\Seguito\CoseDaFare;
use App\Services\Gestionale\RispostePromemoria;
use App\Services\RegistroModifiche\ContestoDelRegistro;

require_once __DIR__ . '/SeguitoDiViaRoma12.php';

/**
 * Coda 1027 (decisione 1279): il memo e la cosa da fare di una delibera sono compiti che «Ricordamelo» sposta insieme al loro giorno
 * (`MemoriaDelCondominio::dopoLaRispostaDelCompito`, `CoseDaFare::dopoLaRispostaDelCompito`). Eliminati dall'agenda tolgono il rinvio, come ogni compito
 * rimandato (`tests/Feature/Dashboard/RinvioDelCompitoToltoDallAgendaTest.php`), e il loro giorno torna con quello del compito: il memo «ricordamelo dal»
 * e la cosa «entro il» non restano al giorno del rinvio. Le prove passano dalla rotta vera dell'agenda.
 *
 * Che cosa non copre: i compiti che non sono rimandati su se stessi (hanno il promemoria a parte), nel file dell'agenda.
 */
beforeEach(function () {
    ContestoDelRegistro::azzera();
    ConvocazioneDiViaRoma12::oggi('2026-12-16 10:00');
    $this->withoutVite();
});
afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** L'amministratore di Via Roma 12 che può anche eliminare eventi dall'agenda (lo scenario delle assemblee gli dà solo i permessi delle assemblee). */
function rmPuoEliminare($s): void
{
    foreach ([\App\Enums\Permission::DELETE_EVENTS, \App\Enums\Permission::ACCESS_ADMIN_PANEL] as $p) {
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $p->value, 'guard_name' => 'web']);
        $s->admin->givePermissionTo($p->value);
    }
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
}

it('il memo rimandato dal compito e poi eliminato dall\'agenda: il compito e il memo tornano al giorno del primo rinvio', function () {
    $s = ViaRoma12::nuovo($this);
    rmPuoEliminare($s);
    $memo = MemoriaDelCondominio::salva($s->c, ['testo' => 'Il portone', 'ricordami_dal' => '2026-12-18', 'a_chi' => 'me'], $s->admin);
    $compito = Evento::query()->findOrFail($memo->evento_id);
    app(RispostePromemoria::class)->ricordameloDelCompito($compito, '2027-01-08', null, $s->admin);
    app(RispostePromemoria::class)->ricordameloDelCompito($compito->fresh(), '2027-01-15', null, $s->admin);
    expect($memo->fresh()->ricordami_dal->format('Y-m-d'))->toBe('2027-01-15');

    $this->actingAs($s->admin)->from(route('admin.eventi.index'))->delete(route('admin.eventi.destroy', $compito))
        ->assertSessionHas('message.message', 'Ho tolto il rinvio: il compito è tornato nell\'Action inbox, al 18/12/2026.');

    expect(Evento::query()->find($compito->id)->start_time->format('Y-m-d H:i'))->toBe('2026-12-18 09:00')
        ->and($memo->fresh()->ricordami_dal->format('Y-m-d'))->toBe('2026-12-18')
        ->and($memo->fresh()->stato->value)->toBe('in_attesa')
        ->and(MemoriaDelCondominio::delCompito($compito->fresh())->id)->toBe($memo->id);
});

it('la cosa da fare di una delibera: «entro il» torna al giorno di prima, e il compito resta', function () {
    $s = ViaRoma12::nuovo($this);
    rmPuoEliminare($s);
    $a = SeguitoDiViaRoma12::suCarta($s, [['testo' => 'Riscaldamento: orari', 'materia' => 'riscaldamento']], '2026-12-15');
    $d = SeguitoDiViaRoma12::delibera($a, 1);
    SeguitoDiViaRoma12::conferma($this, $s, $a, [], ['altre' => [['delibera_id' => $d->id, 'testo' => 'Avvisa il manutentore', 'entro_il' => '2026-12-20']]])->assertOk();
    $cosa = CosaDaFareDellaDelibera::query()->where('delibera_id', $d->id)->sole();
    $compito = Evento::query()->findOrFail($cosa->evento_id);
    app(RispostePromemoria::class)->ricordameloDelCompito($compito, '2027-01-08', null, $s->admin);
    expect($cosa->fresh()->entro_il->format('Y-m-d'))->toBe('2027-01-08');

    $this->actingAs($s->admin)->from(route('admin.eventi.index'))->delete(route('admin.eventi.destroy', $compito))
        ->assertSessionHas('message.message', 'Ho tolto il rinvio: il compito è tornato nell\'Action inbox, al 20/12/2026.');

    expect(Evento::query()->find($compito->id)->start_time->format('Y-m-d'))->toBe('2026-12-20')
        ->and($cosa->fresh()->entro_il->format('Y-m-d'))->toBe('2026-12-20')
        ->and($cosa->fresh()->evento_id)->toBe($compito->id);
});
