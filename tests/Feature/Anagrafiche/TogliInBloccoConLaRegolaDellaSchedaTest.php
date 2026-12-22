<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Togli da un condominio» in blocco segue la regola della scheda della persona (1.12.0-beta.15, `DatiDellaPersonaNeiCondomini`).
 *
 * La scheda rifiuta di togliere un condominio a chi lì ha ancora una quota da pagare o un credito da usare, una titolarità non chiusa o un
 * saldo che nessun piano ha assorbito. Il blocco guardava solo le unità in corso: Anna, che ha venduto l'Interno 4 e ha ancora una quota da
 * pagare, dalla scheda restava e dal blocco usciva, con il messaggio verde. Ora la scheda e il blocco dicono lo stesso «no», ognuno con la
 * sua frase; chi non ha niente in quel condominio esce come prima.
 *
 * La scheda si prova in un punto di ripristino del database (`DB::beginTransaction` e `rollBack`): quando la scheda dice sì, il blocco trova
 * la persona com'era prima.
 *
 * La finestra della pagina (`FinestraCondominioInBlocco.vue`) faceva i conti prima con le sole unità in corso: per Anna diceva «Esce 1», e
 * poi il server diceva «no». Dalla Coda 1125 riceve anche le coppie persona–condominio con quote o saldi (prop `quote_o_saldi`, calcolata
 * da `DatiDellaPersonaNeiCondomini::condominiConDati`, la stessa condizione della frase che rifiuta) e per Anna dice «Resta 1: ha ancora
 * quote o saldi in questo condominio». L'ultima prova chiede la prop come la chiede la finestra e poi toglie: i due dicono lo stesso.
 * I conti della finestra su quella prop sono provati in `resources/js/lib/anagrafiche/azioniInBlocco.test.ts`.
 */

use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\RegistroModifica;
use App\Models\Saldo;
use App\Models\User;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

require_once __DIR__ . '/../Gestionale/LetturaDebitiProva.php';

beforeEach(function () {
    ContestoDelRegistro::azzera();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->user = User::factory()->create(['email_verified_at' => now()]);
    $this->user->assignRole(Role::AMMINISTRATORE->value);
    $this->user = $this->user->fresh();
});

/** Anna, Interno 4 del «Condominio Aurora»: dodici rate da € 100,00, ha venduto (titolarità chiusa il 4 gennaio, oggi è il 6) e ha pagato tutto. */
function tbgAnnaHaVenduto($test): array
{
    $test->travelTo('2026-01-02 10:00:00');
    $s = lcdScenario(['4' => ['anna', 1000]], 12, 'prima_rata', [], 120000);
    $s['c']->update(['nome' => 'Condominio Aurora']);
    lcdEmetti($test, $s, [1], '2026-01-02');
    $test->travelTo('2026-01-06 10:00:00');
    lcdIncassa($test, $s, 'anna', [lcdQuota($s, 'anna', 1) => 10000], '2026-01-05');
    $anna = $s['persone']['anna'];
    DB::table('anagrafica_immobile')->where('anagrafica_id', $anna->id)->update(['data_fine' => '2026-01-04']);
    DB::table('rate_quote')->where('anagrafica_id', $anna->id)->update(['importo_pagato' => DB::raw('importo'), 'stato' => 'pagata']);

    return $s;
}

/**
 * «Modifica» della scheda con il campo «Condomini» vuoto, in un punto di ripristino: il messaggio, e quanti condomini aveva la persona dopo.
 * Il database torna com'era.
 *
 * @return array{tipo: ?string, messaggio: string, condomini_dopo: int}
 */
function tbgScheda($test, User $user, Anagrafica $a): array
{
    DB::beginTransaction();
    $test->actingAs($user)->from(route('admin.anagrafiche.edit', $a))->put(route('admin.anagrafiche.update', $a), [
        'nome' => $a->nome, 'indirizzo' => $a->indirizzo, 'codice_fiscale' => $a->codice_fiscale, 'email' => $a->email, 'condomini' => [],
    ]);
    $esito = ['tipo' => session('message')['type'] ?? null, 'messaggio' => (string) (session('message')['message'] ?? ''), 'condomini_dopo' => $a->condomini()->count()];
    DB::rollBack();

    return $esito;
}

/**
 * «Togli da un condominio» in blocco: il messaggio.
 *
 * @param  list<int>  $ids
 * @return array{tipo: ?string, messaggio: string}
 */
function tbgBlocco($test, User $user, array $ids, int $condominioId): array
{
    $test->actingAs($user)->from('/admin/anagrafiche')
        ->post(route('admin.anagrafiche.togli-condominio-in-blocco'), ['ids' => $ids, 'condominio_id' => $condominioId])
        ->assertRedirect('/admin/anagrafiche');

    return ['tipo' => session('message')['type'] ?? null, 'messaggio' => (string) (session('message')['message'] ?? '')];
}

/**
 * La prop `quote_o_saldi` come la chiede la finestra quando si apre (ricarica parziale dell'elenco).
 *
 * @return list<array{anagrafica_id: int, condominio_id: int}>
 */
function tbgFinestra($test, User $user): array
{
    $coppie = null;
    $test->actingAs($user)->get(route('admin.anagrafiche.index'))
        // Una funzione con `use (&…)`, non una freccia: la freccia copierebbe `$coppie` e la prop non uscirebbe di qui.
        ->assertInertia(function (AssertableInertia $p) use (&$coppie) {
            $p->missing('quote_o_saldi')->reloadOnly(['unita_in_corso', 'quote_o_saldi'], function (AssertableInertia $r) use (&$coppie) {
                $coppie = $r->toArray()['props']['quote_o_saldi'];
            });
        });

    return $coppie;
}

const TBG_PER_ANNA_NO = 'Per Anna no: in questo condominio ha ancora quote da pagare, crediti da usare o saldi non ancora in un piano.';

test('ha venduto e ha ancora una quota da pagare: la scheda e il blocco dicono «no», e Anna resta nel condominio con le sue quote', function () {
    $s = tbgAnnaHaVenduto($this);
    $anna = $s['persone']['anna'];
    DB::table('rate_quote')->where('id', lcdQuota($s, 'anna', 2))->update(['importo_pagato' => 0, 'stato' => 'da_pagare']);
    $righePrima = RegistroModifica::query()->count();

    $scheda = tbgScheda($this, $this->user, $anna);
    $blocco = tbgBlocco($this, $this->user, [$anna->id], $s['c']->id);

    expect($scheda['tipo'])->toBe('error')
        ->and($scheda['messaggio'])->toContain('Anna ha 12 quote nelle rate di «Condominio Aurora» (Interno 4), di cui 1 da pagare: non si può togliere quel condominio dalla sua scheda.')
        ->and($scheda['condomini_dopo'])->toBe(1)
        ->and($blocco)->toBe(['tipo' => 'error', 'messaggio' => 'Nessuna persona tolta da «Condominio Aurora». ' . TBG_PER_ANNA_NO])
        ->and($anna->condomini()->pluck('condomini.id')->all())->toBe([$s['c']->id])
        ->and(DB::table('rate_quote')->where('anagrafica_id', $anna->id)->whereColumn('importo_pagato', '<', 'importo')->count())->toBe(1)
        // Niente è cambiato: la «Storia» non ha righe nuove.
        ->and(RegistroModifica::query()->count())->toBe($righePrima);
});

test('ha venduto, ha pagato tutto e ha un saldo non ancora in un piano: lo stesso «no» dalla scheda e dal blocco', function () {
    $s = tbgAnnaHaVenduto($this);
    $anna = $s['persone']['anna'];
    Saldo::create(['esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $anna->id, 'immobile_id' => $s['immobili']['4']->id,
        'gestione_id' => $s['g']->id, 'saldo_iniziale' => 7000, 'origine' => 'manuale', 'is_applicato' => false]);

    $scheda = tbgScheda($this, $this->user, $anna);
    $blocco = tbgBlocco($this, $this->user, [$anna->id], $s['c']->id);

    expect($scheda['tipo'])->toBe('error')
        ->and($scheda['messaggio'])->toContain('Anna ha un saldo non ancora in un piano in «Condominio Aurora» (Interno 4)')
        ->and($blocco)->toBe(['tipo' => 'error', 'messaggio' => 'Nessuna persona tolta da «Condominio Aurora». ' . TBG_PER_ANNA_NO])
        ->and($anna->condomini()->count())->toBe(1);
});

test('chi non ha niente in quel condominio esce come prima: ha venduto e ha pagato tutto, la scheda e il blocco la tolgono', function () {
    $s = tbgAnnaHaVenduto($this);
    $anna = $s['persone']['anna'];

    $scheda = tbgScheda($this, $this->user, $anna);
    // Il punto di ripristino ha rimesso Anna nel condominio: il blocco la trova com'era.
    expect($anna->condomini()->count())->toBe(1);
    $blocco = tbgBlocco($this, $this->user, [$anna->id], $s['c']->id);

    expect($scheda)->toBe(['tipo' => 'success', 'messaggio' => __('anagrafiche.success_update_anagrafica'), 'condomini_dopo' => 0])
        ->and($blocco)->toBe(['tipo' => 'success', 'messaggio' => '1 persona tolta da «Condominio Aurora»: Anna.'])
        ->and($anna->condomini()->count())->toBe(0);
});

test('con altre persone: chi ha dati resta e la sua frase lo dice, chi non ne ha esce, e il messaggio è giallo', function () {
    $s = tbgAnnaHaVenduto($this);
    $anna = $s['persone']['anna'];
    DB::table('rate_quote')->where('id', lcdQuota($s, 'anna', 2))->update(['importo_pagato' => 0, 'stato' => 'da_pagare']);
    $bice = Anagrafica::query()->create(['nome' => 'Bice', 'indirizzo' => 'Via Po 3']);
    $bice->condomini()->attach($s['c']->id);

    $blocco = tbgBlocco($this, $this->user, [$anna->id, $bice->id], $s['c']->id);

    expect($blocco)->toBe(['tipo' => 'warning', 'messaggio' => '1 persona tolta da «Condominio Aurora»: Bice. ' . TBG_PER_ANNA_NO])
        ->and($anna->condomini()->count())->toBe(1)
        ->and($bice->condomini()->count())->toBe(0);
});

/*
 * Coda 1125: la finestra e il server dicono lo stesso. Per ognuno dei tre casi di Anna (ha ancora una quota da pagare, ha un saldo non ancora
 * in un piano, ha pagato tutto) la prop della finestra la nomina in «Condominio Aurora» se e solo se il server poi rifiuta di toglierla.
 */
test('la finestra mette Anna fra chi resta solo quando il server dirà «no»', function (string $caso, bool $resta) {
    $s = tbgAnnaHaVenduto($this);
    $anna = $s['persone']['anna'];
    if ($caso === 'quota') {
        DB::table('rate_quote')->where('id', lcdQuota($s, 'anna', 2))->update(['importo_pagato' => 0, 'stato' => 'da_pagare']);
    }
    if ($caso === 'saldo') {
        Saldo::create(['esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $anna->id, 'immobile_id' => $s['immobili']['4']->id,
            'gestione_id' => $s['g']->id, 'saldo_iniziale' => 7000, 'origine' => 'manuale', 'is_applicato' => false]);
    }

    $finestra = tbgFinestra($this, $this->user);
    $blocco = tbgBlocco($this, $this->user, [$anna->id], $s['c']->id);

    expect(in_array(['anagrafica_id' => $anna->id, 'condominio_id' => $s['c']->id], $finestra, true))->toBe($resta)
        ->and($blocco['tipo'])->toBe($resta ? 'error' : 'success')
        ->and(str_contains($blocco['messaggio'], TBG_PER_ANNA_NO))->toBe($resta)
        ->and($anna->condomini()->count())->toBe($resta ? 1 : 0);
})->with([
    'ha ancora una quota da pagare' => ['quota', true],
    'ha un saldo non ancora in un piano' => ['saldo', true],
    'ha pagato tutto' => ['niente', false],
]);
