<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La compensazione nel portale (1.13.0-beta.6, Coda 1147): la rata pagata con il credito si vede come tale, e l'avviso emesso si scarica.
 *
 * Anna Rossi ha € 450,00 di credito dagli anni prima (la rata 0 dell'ordinaria) e le rate da € 100,00 dal 05/11/2026. Il 01/12/2026 lo studio paga la
 * rata 1 con il credito, senza denaro: «Versamenti» ha «Compensazione · rata 1», € 100,00, che non entra in «Versato nel 2026» né nei mesi; la rata 1 è
 * «pagata col credito» nella linea. Il 10/12 Anna versa € 50,00 e lo studio aggiunge € 50,00 del credito sulla rata 2: «Bonifico · rata 2 · più € 50,00
 * dal tuo credito», € 50,00 versati.
 *
 * L'avviso di compensazione si scarica solo quando lo studio l'ha emesso (stampato, inviato o spedito), come la ricevuta (decisione 1499), a nome di
 * Anna e nel suo palazzo con le cifre accese. **Sicurezza**: un vicino dello stesso palazzo, una persona di un altro palazzo, le cifre spente: 404.
 *
 * Cifre in centesimi. Prefisso `cuk`.
 */

use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\ImpostazioniCondominio;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/../../Support/portaleCreditoPerGestione.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-17 10:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Notification::fake();
    adbAdmin($this);
});

afterEach(function () {
    Carbon::setTestNow();
});

/** Anna con € 450,00 di credito nella rata 0 e le rate da € 100,00 dal 05/11/2026, emesse fino alla 3; la compensazione del 01/12 e il bonifico misto del 10/12. */
function cukAnna($test): array
{
    $s = ruScenario('rata_zero', -45000, primaScadenza: '2026-11-05');
    $s['v']->forceFill(['nome' => 'Anna Rossi'])->save();
    $s['cassa'] = pcgContiECassa($s['c']);
    $s['condomino'] = User::factory()->create(['email_verified_at' => now()]);
    $s['condomino']->assignRole(Role::UTENTE->value);
    $s['v']->forceFill(['user_id' => $s['condomino']->id])->save();
    pcgEmetti($test, $s, [0, 1, 2, 3]);

    $s['compensazione'] = cukIncassa($test, $s, '2026-12-01', 0, [1 => 10000, 0 => -10000]);
    $s['misto'] = cukIncassa($test, $s, '2026-12-10', 5000, [2 => 10000, 0 => -5000]);

    return $s;
}

/** Un incasso dalla rotta vera: `$denaro` centesimi versati, [numero della rata => centesimi], il negativo è il credito della rata 0. */
function cukIncassa($test, array $s, string $giorno, int $denaro, array $righe): ScritturaContabile
{
    $test->actingAs($test->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['v']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => $giorno, 'importo_totale' => number_format($denaro / 100, 2, '.', ''),
        'descrizione' => $denaro === 0 ? 'Compensazione' : 'Bonifico', 'eccedenza' => '0.00',
        'dettaglio_pagamenti' => array_map(fn ($n, $c) => ['rata_id' => pcgQuota($s['piano'], $n, $s['v']->id), 'importo' => number_format($c / 100, 2, '.', '')],
            array_keys($righe), array_values($righe)),
    ])->assertSessionHasNoErrors();

    return ScritturaContabile::query()->where('tipo_movimento', 'incasso_rata')->where('condominio_id', $s['c']->id)->latest('id')->firstOrFail();
}

function cukPosizione($test, array $s): array
{
    return $test->actingAs($s['condomino'])->get(route('user.posizione', ['condominio' => $s['c']->id]))->assertOk()->viewData('page')['props']['posizione'];
}

/** Lo studio stampa l'avviso di compensazione dell'incasso per Anna. */
function cukStampaAvviso($test, array $s, ScritturaContabile $incasso): void
{
    $studio = User::factory()->create(['email_verified_at' => now()]);
    $studio->assignRole(Role::AMMINISTRATORE->value);
    $test->actingAs($studio->fresh())->post(route('admin.gestionale.ricevute.avvisi-compensazione.stampa', ['condominio' => $s['c']->id]), [
        'avvisi' => [$incasso->id . ':' . $s['v']->id], 'bollo' => 'non_dovuta',
    ])->assertOk()->assertHeader('Content-Type', 'application/pdf');
}

test('«Versamenti»: la compensazione si chiama così e non entra nel versato; il bonifico misto dice il credito usato', function () {
    $s = cukAnna($this);
    $p = cukPosizione($this, $s);

    expect(array_map(fn ($v) => [$v['giorno'], $v['importo'], $v['descrizione'], $v['tipo'], $v['dal_credito'], $v['ricevuta_url']], $p['versamenti']))->toBe([
        ['2026-12-10', 5000, 'Bonifico · rata 2 · più € 50,00 dal tuo credito', 'versamento', 5000, null],
        ['2026-12-01', 10000, 'Compensazione · rata 1', 'compensazione', 0, null],
    ])
        // «Versato nel 2026» e i mesi: solo il denaro.
        ->and($p['versato_anno'])->toBe(5000)
        ->and(collect($p['mesi'])->sum('importo'))->toBe(5000);

    // La linea: la rata 1 è pagata col credito, la rata 2 (in parte denaro) no.
    $punti = collect($p['rate_grafico'])->keyBy('giorno');
    expect([$punti['2026-11-05']['stato'], $punti['2026-11-05']['pagata_col_credito']])->toBe(['pagata', true])
        ->and([$punti['2026-12-05']['stato'], $punti['2026-12-05']['pagata_col_credito']])->toBe(['pagata', false]);
});

test('l\'avviso di compensazione: niente finché lo studio non l\'emette; poi il collegamento e il PDF', function () {
    $s = cukAnna($this);
    $rotta = route('user.avvisi-compensazione.show', ['incasso' => $s['compensazione']->id]);

    expect(collect(cukPosizione($this, $s)['versamenti'])->pluck('avviso_url')->filter()->all())->toBe([]);
    $this->actingAs($s['condomino'])->get($rotta)->assertNotFound();

    cukStampaAvviso($this, $s, $s['compensazione']);

    expect(collect(cukPosizione($this, $s)['versamenti'])->firstWhere('tipo', 'compensazione')['avviso_url'])->toBe($rotta);
    $this->actingAs($s['condomino'])->get($rotta)->assertOk()->assertHeader('Content-Type', 'application/pdf');

    // Un avviso in coda non è ancora partito: niente.
    DB::table('registro_invii')->where('documentabile_id', $s['compensazione']->id)->update(['stato' => 'in_coda']);
    $this->actingAs($s['condomino'])->get($rotta)->assertNotFound();
});

test('sicurezza: l\'avviso di Anna non si scarica da un vicino, da un altro palazzo, con le cifre spente o con un incasso che non è un numero', function () {
    $s = cukAnna($this);
    cukStampaAvviso($this, $s, $s['compensazione']);
    $rotta = route('user.avvisi-compensazione.show', ['incasso' => $s['compensazione']->id]);

    // Bruno, un vicino dello stesso palazzo con il suo accesso.
    $bruno = User::factory()->create(['email_verified_at' => now()]);
    $bruno->assignRole(Role::UTENTE->value);
    Anagrafica::forceCreate(['nome' => 'Bruno Neri', 'email' => 'bruno@example.com', 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'NRIBRN80A01H501Z', 'user_id' => $bruno->id])
        ->condomini()->syncWithoutDetaching([$s['c']->id]);
    $this->actingAs($bruno)->get($rotta)->assertNotFound();

    // Carla, di un altro palazzo.
    $altro = pcgAnna('2027-01-05', 12);
    $this->actingAs($altro['condomino'])->get($rotta)->assertNotFound();

    // Un incasso che non è un numero: la rotta non risponde.
    $this->actingAs($s['condomino'])->get('/user/avvisi-compensazione/abc')->assertNotFound();

    // Le cifre del palazzo spente.
    $this->actingAs($s['condomino'])->get($rotta)->assertOk();
    ImpostazioniCondominio::query()->where('condominio_id', $s['c']->id)->update(['portale_mostra_situazione' => false]);
    $this->actingAs($s['condomino'])->get($rotta)->assertNotFound();
});

test('le rate: la rata pagata col credito dice il giorno della compensazione (`pagata_col_credito_il`); quella pagata in denaro o ancora da pagare no', function () {
    $s = cukAnna($this);
    $rate = collect(cukPosizione($this, $s)['unita'])->flatMap(fn ($u) => $u['rate']);

    expect($rate->every(fn ($r) => array_key_exists('pagata_col_credito_il', $r)))->toBeTrue()
        ->and($rate->pluck('pagata_col_credito_il')->filter()->values()->all())->toBe(['2026-12-01']);
});
