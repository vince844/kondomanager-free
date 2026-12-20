<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/*
 * La pagina «Commenti» dello studio con la grafica nuova (decisione 940): la ricerca, le card «In attesa», «Nascosti» e
 * «Questo mese», il menu «Filtri» con i suoi numeri, «Nascosti» solo a chi modera, i collegamenti dell'Action inbox.
 */

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/CommentiPaginaScenario.php';

beforeEach(function () {
    Carbon::setTestNow('2026-12-03 10:00:00');
    ccmPrepara($this);
    $this->withoutVite();
    $this->scenario = cpScenario($this);
    $this->id = $this->scenario['id'];

    // Una risposta dello studio nella segnalazione, un commento modificato, uno del mese scorso.
    $this->id['studio'] = ccmCommentoSalvato($this->scenario['s'], $this->admin, 'Passa il fabbro giovedì', $this->aurora);
    DB::table('commenti')->where('id', $this->id['c_bor'])->update(['modificato_at' => now()]);
    DB::table('commenti')->where('id', $this->id['s_pub'])->update(['created_at' => '2026-11-20 09:00:00']);
});

afterEach(function () {
    Carbon::setTestNow();
});

function cpnIds($test, array $query = [], $chi = null): array
{
    $ids = cpIds($test, $chi ?? $test->admin, $query);
    sort($ids);

    return $ids;
}

function cpnAttesi($test, array $chiavi): array
{
    $ids = array_map(fn ($k) => $test->id[$k], $chiavi);
    sort($ids);

    return $ids;
}

test('le linguette, le card e i numeri del menu «Filtri» contano tutto ciò che chi guarda vede, senza i filtri', function () {
    $props = cpProps($this, $this->admin, ['stato' => 'nascosto', 'card' => 'questo_mese', 'filtri' => ['studio'], 'cerca' => 'fabbro']);

    // «Pubblicati» è una linguetta (decisione 971): esce dal menu e ha il suo numero accanto agli altri stati.
    expect($props['conteggi_card'])->toBe(['tutti' => 10, 'pubblicati' => 5, 'in_attesa' => 4, 'nascosti' => 1, 'questo_mese' => 9])
        ->and($props['conteggi_filtri'])->toBe([
            'segnalazioni' => 4, 'comunicazioni' => 6,
            'discussioni' => 2,
            'studio' => 1, 'portale' => 9,
            'modificati' => 1,
        ])
        ->and($props['puo_moderare'])->toBeTrue()
        // Le due comunicazioni vanno a due condomini: i loro commenti contano in tutti e due.
        ->and($props['commenti_per_condominio'])->toBe([$this->aurora->id => 10, $this->borea->id => 6]);
});

test('chi non modera non ha la card «Nascosti» e non ne conta', function () {
    $props = cpProps($this, $this->collaboratrice);

    expect($props['puo_moderare'])->toBeFalse()
        ->and($props['conteggi_card']['nascosti'])->toBe(0);
});

test('una linguetta alla volta, che vale con la card e il menu; le voci di un gruppo si sommano, i gruppi diversi valgono insieme', function () {
    expect(cpnIds($this, ['stato' => 'in_attesa']))->toBe(cpnAttesi($this, ['s_att', 'c_aur_att', 'c_bor_att', 'p_lucia']))
        ->and(cpnIds($this, ['stato' => 'nascosto']))->toBe(cpnAttesi($this, ['s_nas']))
        ->and(cpnIds($this, ['stato' => 'in_attesa', 'filtri' => ['discussioni']]))->toBe(cpnAttesi($this, ['p_lucia']))
        ->and(cpnIds($this, ['stato' => 'pubblicato', 'filtri' => ['segnalazioni']]))->toBe(cpnAttesi($this, ['s_pub', 'studio']))
        ->and(cpnIds($this, ['filtri' => ['studio', 'modificati']]))->toBe([])
        ->and(cpnIds($this, ['filtri' => ['studio']]))->toBe(cpnAttesi($this, ['studio']))
        ->and(cpnIds($this, ['filtri' => ['modificati']]))->toBe(cpnAttesi($this, ['c_bor']))
        ->and(cpnIds($this, ['filtri' => ['segnalazioni', 'pubblicati']]))->toBe(cpnAttesi($this, ['s_pub', 'studio']));

    expect(cpnIds($this, ['card' => 'questo_mese']))->not->toContain($this->id['s_pub']);
});

test('la ricerca trova il testo, l\'oggetto dell\'elemento e chi l\'ha scritto', function () {
    expect(cpnIds($this, ['cerca' => 'fabbro']))->toBe(cpnAttesi($this, ['studio']))
        ->and(cpnIds($this, ['cerca' => 'Avviso personale']))->toBe(cpnAttesi($this, ['p_mario', 'p_lucia']))
        ->and(cpnIds($this, ['cerca' => 'Lucia']))->toBe(cpnAttesi($this, ['c_bor', 'c_bor_att', 'p_lucia']))
        ->and(cpnIds($this, ['cerca' => '%']))->toBe([]);
});

test('il collegamento dell\'Action inbox apre la linguetta «In attesa» sull\'elemento; i segnalibri di prima diventano la linguetta', function () {
    $props = cpProps($this, $this->admin, ['stato' => 'in_attesa', 'tipo' => 'comunicazioni', 'elemento' => $this->scenario['c']->id]);

    expect($props['filtri'])->toMatchArray([
        'stato' => 'in_attesa',
        'card' => '',
        'filtri' => [],
        'tipo' => 'comunicazioni',
        'elemento' => $this->scenario['c']->id,
        'elemento_nome' => 'Lavori al tetto',
    ]);
    $ids = array_column($props['commenti']['data'], 'id');
    sort($ids);
    expect($ids)->toBe(cpnAttesi($this, ['c_aur_att', 'c_bor_att']));

    expect(cpProps($this, $this->admin, ['stato' => 'nascosto'])['filtri'])->toMatchArray(['stato' => 'nascosto', 'card' => '']);

    // La pagina di prima (decisione 940): le card «In attesa» e «Nascosti» e la voce «Pubblicati» diventano la linguetta.
    expect(cpProps($this, $this->admin, ['card' => 'in_attesa'])['filtri'])->toMatchArray(['stato' => 'in_attesa', 'card' => ''])
        ->and(cpProps($this, $this->admin, ['card' => 'nascosti'])['filtri'])->toMatchArray(['stato' => 'nascosto', 'card' => ''])
        ->and(cpProps($this, $this->admin, ['filtri' => ['pubblicati', 'segnalazioni']])['filtri'])->toMatchArray(['stato' => 'pubblicato', 'filtri' => ['segnalazioni']])
        ->and(cpnIds($this, ['filtri' => ['segnalazioni', 'pubblicati']]))->toBe(cpnAttesi($this, ['s_pub', 'studio']));
});

test('i valori fuori dalle regole tornano all\'inizio', function () {
    $this->actingAs($this->admin)->get(route('admin.commenti.index', ['card' => 'tutti_i_nascosti']))
        ->assertRedirect(route('admin.commenti.index'))->assertSessionHasErrors('card');
    $this->actingAs($this->admin)->get(route('admin.commenti.index', ['filtri' => ['pesanti']]))
        ->assertRedirect(route('admin.commenti.index'))->assertSessionHasErrors('filtri.0');
});

test('il numero accanto a «Commenti» nel menu è quello della linguetta «In attesa», solo per chi modera', function () {
    $menu = fn ($u) => $this->actingAs($u)->get(route('admin.dashboard'))->assertOk()->viewData('page')['props']['commenti_in_attesa'] ?? null;

    expect($menu($this->admin))->toBe(cpProps($this, $this->admin)['conteggi_card']['in_attesa'])->toBe(4)
        ->and($menu($this->collaboratrice))->toBe(0);
    // Chi modera un tipo solo conta solo quello.
    $soloSegnalazioni = cpStudioConRuolo('Nino', ['Accesso pannello amministratore', 'Visualizza segnalazioni', 'Visualizza commenti segnalazioni', 'Approva commenti segnalazioni', 'Visualizza commenti comunicazioni']);
    expect($menu($soloSegnalazioni))->toBe(1);
});
