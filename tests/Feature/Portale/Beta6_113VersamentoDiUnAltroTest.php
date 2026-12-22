<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Che cosa legge chi ha segnalato un bonifico quando lo studio registra il versamento (1.13.0-beta.6).
 *
 * 1. Lo studio apre «Registra l'incasso» dal compito di Sala, cambia la persona in Moro e registra un versamento di Moro: il compito di Sala resta aperto, e
 *    la cifra di Moro non arriva a Sala, né nel portale né per email. Lo studio legge che il compito resta; se invece il versamento paga una rata di chi ha
 *    segnalato, a nome dell'erede, il compito si chiude.
 * 2. Il versamento di Sala è andato su una rata emessa e non ancora pubblicata: la frase non la nomina (Coda 1218).
 * 3. L'incasso si storna: la frase di dove era andato non c'è più.
 *
 * La pagina «Registra incasso», che cambiando persona lascia il compito, è in `IncassoRateNewBonificoSegnalato.test.ts`.
 */

use App\Enums\EventoTipo;
use App\Models\Evento;
use App\Models\Gestionale\Subentro;
use App\Notifications\Portale\BonificoRivistoNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/../../Support/palazzoDiSala.php';
require_once __DIR__ . '/../Gestionale/Beta6_113PassaggiEPortale.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
});

/** Tutto ciò che Sala legge nel portale: «La mia posizione», l'agenda e la Casa. */
function vdaNelPortaleDiSala(PalazzoDiSala $x): string
{
    return json_encode([$x->posizione('sala'), $x->pagina('user.eventi.index', 'sala', ['condominio' => $x->s->c->id, 'filtro' => 'rate']), $x->pagina('user.dashboard')],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** Le righe delle email «Bonifico rivisto» arrivate a Sala. */
function vdaEmailASala(PalazzoDiSala $x): string
{
    $sala = $x->utente('sala');

    return Notification::sent($sala, BonificoRivistoNotification::class)->map(fn ($n) => implode(' ', $n->toMail($sala)->introLines))->implode(' ');
}

it('un acconto di Moro registrato dal compito di Sala lascia aperto il compito, e Sala non legge la cifra di Moro', function () {
    $x = new PalazzoDiSala($this);
    $x->s->gestione('Lavori');
    $x->il('2026-03-01')->emette([1, 2]);
    $c = $x->il('2026-10-10')->segnala([2]);
    $x->utente('sala');
    Notification::fake();
    app()->forgetScopedInstances();
    $this->actingAs($x->s->admin)->post(route('admin.gestionale.movimenti-rate.store', [$x->s->c]), ['related_task_id' => $c->id, 'pagante_id' => $x->id('moro'),
        'cassa_id' => $x->s->cassa()->id, 'acconto' => true, 'data_pagamento' => '2026-10-08', 'importo_totale' => '913.77', 'descrizione' => 'Acconto', 'eccedenza' => '0',
        'gestione_id' => $x->s->gestioni['Lavori']['g']->id, 'dettaglio_pagamenti' => []])->assertSessionHasNoErrors();
    expect(json_encode(session('message') ?? session('success'), JSON_UNESCAPED_UNICODE))->toContain('resta in «Da fare»: questo versamento è di un\'altra persona.');
    session()->flush();

    expect($c->fresh()->is_completed)->toBeFalse()
        ->and($x->promemoria(2)->meta['status'])->toBe('reported')
        ->and(vdaNelPortaleDiSala($x))->not->toContain('913,77')
        ->and(vdaEmailASala($x))->toBe('');
});

/** Registra un incasso di Moro come lo manda la pagina aperta dal compito di Sala, con la persona cambiata; rende la frase per lo studio. */
function vdaIncassoDiMoro(PalazzoDiSala $x, $t, array $altro): string
{
    app()->forgetScopedInstances();
    $t->actingAs($x->s->admin)->post(route('admin.gestionale.movimenti-rate.store', [$x->s->c]), $altro + ['related_task_id' => null, 'altro_versamento_di' => [], 'pagante_id' => $x->id('moro'),
        'cassa_id' => $x->s->cassa()->id, 'acconto' => true, 'data_pagamento' => '2026-10-10', 'importo_totale' => '100.00', 'descrizione' => 'Acconto', 'eccedenza' => '0',
        'gestione_id' => $x->s->gestioni['Lavori']['g']->id, 'dettaglio_pagamenti' => []])->assertSessionHasNoErrors();
    $frase = (string) json_encode(session('message') ?? session('success'), JSON_UNESCAPED_UNICODE);
    session()->flush();

    return $frase;
}

it('cambiata la persona, la pagina dice lo stesso da quale compito viene: quello di Sala resta in «Da fare», e lo studio lo legge', function () {
    $x = new PalazzoDiSala($this);
    $x->s->gestione('Lavori');
    $x->il('2026-03-01')->emette([1, 2]);
    $diSala = $x->il('2026-10-10')->segnala([2]);
    $frase = 'Il bonifico segnalato da ' . $x->s->persona('sala')->nome . ' resta in «Da fare»: questo versamento è di un\'altra persona.';

    expect(vdaIncassoDiMoro($x, $this, ['dal_compito_id' => $diSala->id]))->toContain($frase)->and($diSala->fresh()->is_completed)->toBeFalse();

    // Moro ha segnalato un bonifico suo, e «Sì, è questo»: si chiude quello, e quello di Sala resta.
    $diMoro = $x->segnala([1], chi: 'moro');
    expect(vdaIncassoDiMoro($x, $this, ['related_task_id' => $diMoro->id, 'dal_compito_id' => $diSala->id]))->toContain($frase)
        ->and([$diMoro->fresh()->is_completed, $diSala->fresh()->is_completed])->toBe([true, false]);
});

/*
 * Sarti segnala la rata 1 del 2026 (€ 168,83) e muore il 12/02/2026: l'arretrato passa a Dolci, € 77,71 fino a quel giorno. Il bonifico arriva, e dal compito di
 * Sarti lo studio cambia la persona in Dolci e lo registra sul debito ereditato: ha pagato la rata di Sarti, e il compito si chiude.
 */
it('il bonifico di chi è morto, registrato all\'erede sul debito ereditato, chiude il suo compito', function () {
    $x = PassaggiNelConguaglio::apre($this);
    $l = new PassaggiEPortale($this, $x);
    $p = $x->piano(2026, 'Rate 2026', '2026-02-10');
    $x->emette($p, null, true);
    $x->il('2026-02-11');
    $rate = collect(collect($l->posizione('sarti')['posizione']['bonifici'])->firstWhere('chiave', 'palazzo')['rate'])->where('nome', 'Rata 1');
    app()->forgetScopedInstances();
    $l->riesce($this->actingAs($l->utente('sarti'))->post(route('user.posizione.bonifico'), ['condominio' => $x->s->c->id, 'promemoria' => $rate->pluck('chiave')->all(),
        'importo' => (int) $rate->sum('da_versare')]), 'segnala');
    $c = Evento::where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->latest('id')->firstOrFail();
    $s = $x->il('2026-02-20')->successione('2026-02-12', Subentro::ARRETRATO_AGLI_EREDI);
    $deve = $x->devono(['dolci'])['dolci'];
    $l->riesce($l->studio()->post(route('admin.gestionale.movimenti-rate.store', [$x->s->c]), ['pagante_id' => $x->id('dolci'), 'cassa_id' => $x->s->cassa()->id, 'data_pagamento' => '2026-02-11',
        'importo_totale' => '77.71', 'descrizione' => 'Bonifico', 'eccedenza' => '0.00', 'gestione_id' => $x->g(), 'dettaglio_pagamenti' => [], 'related_task_id' => null, 'altro_versamento_di' => [],
        'dal_compito_id' => $c->id, 'debito_ereditato' => [['subentro_id' => $s->id, 'importo' => '77.71']]]), 'incasso');

    expect($c->fresh()->is_completed)->toBeTrue()->and($deve - $x->devono(['dolci'])['dolci'])->toBe(7771);
});

it('un incasso di Moro sulle sue rate, dal compito di Sala, lascia aperto il compito di Sala; quello di Sala lo chiude', function () {
    $x = new PalazzoDiSala($this);
    $x->il('2026-03-01')->emette([1, 2]);
    $c = $x->il('2026-10-10')->segnala([2]);
    $x->utente('sala');
    Notification::fake();
    $x->incassa([1 => 10000], '2026-10-10', ['related_task_id' => $c->id], chi: 'moro');
    expect($c->fresh()->is_completed)->toBeFalse()->and(vdaEmailASala($x))->toBe('');

    $x->incassa([2 => 42725], '2026-10-10', ['related_task_id' => $c->id]);
    expect($c->fresh()->is_completed)->toBeTrue()->and(vdaEmailASala($x))->not->toBe('');
});

it('la rata di Sala «Versato da» Moro, dal compito di Sala, lo chiude: il versamento è registrato a nome di Sala', function () {
    $x = new PalazzoDiSala($this);
    $x->il('2026-03-01')->emette([1, 2]);
    $c = $x->il('2026-10-10')->segnala([2]);
    $x->incassa([2 => 42725], '2026-10-10', ['related_task_id' => $c->id, 'versato_da_id' => $x->id('moro')]);
    expect($c->fresh()->is_completed)->toBeTrue()->and($x->promemoria(2)->meta['status'])->toBe('paid');
});

it('il versamento andato su una rata non ancora pubblicata non la nomina, dal compito e dalla pagina degli incassi', function (bool $dalCompito) {
    $x = new PalazzoDiSala($this);
    $x->il('2026-03-01')->emette([1]);
    $x->emette([2], visibili: false);
    $c = $x->il('2026-10-10')->segnala([1]);
    $x->utente('sala');
    Notification::fake();
    $x->incassa([2 => 42725], '2026-10-10', $dalCompito ? ['related_task_id' => $c->id] : []);

    expect(vdaNelPortaleDiSala($x))->not->toContain('rata 2 di «')->toContain('è andato su altre rate: una rata non ancora emessa, € 427,25.')
        ->and(vdaEmailASala($x))->not->toContain('rata 2 di «');
})->with(['dal compito' => [true], 'dalla pagina degli incassi' => [false]]);

it('dopo lo storno la rata segnalata non dice più dove è andato il versamento', function (bool $scrittaPrima) {
    $x = new PalazzoDiSala($this);
    $x->il('2026-03-01')->emette([1, 2, 3]);
    $c = $x->il('2026-10-10')->segnala([2]);
    $x->il('2026-10-13')->incassa([1 => 42725], '2026-10-10', ['related_task_id' => $c->id]);
    expect((string) ($x->promemoria(2)->meta['esito_segnalazione'] ?? ''))->toContain('è andato su altre rate');
    if ($scrittaPrima) {
        // Una frase scritta da una versione di prima (la 1.12.0, o una beta della 1.13): né la rata né il compito hanno il numero dell'incasso.
        $rata = $x->promemoria(2);
        $rata->forceFill(['meta' => array_diff_key($rata->meta, ['esito_incasso_id' => true])])->saveQuietly();
        $c->refresh()->forceFill(['meta' => array_diff_key($c->meta, ['incassi' => true])])->saveQuietly();
    }
    $x->il('2026-10-15')->storna();

    expect($x->promemoria(2)->meta)->not->toHaveKey('esito_segnalazione')->not->toHaveKey('esito_incasso_id')
        ->and($x->promemoria(2)->meta['status'])->toBe('pending');
})->with(['scritta adesso' => false, 'scritta da una versione di prima' => true]);
