<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La tabella del valore scelta dopo la convocazione (Coda 1241, prima metà). Un'assemblea convocata senza la tabella apriva la sala con tutti a 0,00
 * millesimi, e il comando per sceglierla c'era solo in preparazione. Ora si sceglie finché la sala non è aperta, e fino ad allora si corregge (decisione 1754);
 * la tabella scelta prima della convocazione non cambia.
 */

use App\Enums\Assemblee\StatoDelega;
use App\Models\Assemblee\Assemblea;
use App\Models\Assemblee\DelegaDellAssemblea;
use App\Services\Assemblee\OrdineDelGiorno;
use App\Services\Assemblee\PassiDellAssemblea;
use App\Services\Assemblee\PreparazioneDellAssemblea;
use App\Services\Assemblee\Sala\FotografiaDellaSeduta;
use App\Services\Assemblee\Sala\LetturaDellaSala;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use Inertia\Testing\AssertableInertia;

require_once __DIR__ . '/SalaDiViaRoma12.php';

beforeEach(function () {
    ContestoDelRegistro::azzera();
    ConvocazioneDiViaRoma12::oggi();
});
afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** L'assemblea ordinaria convocata con la tabella, e la stessa assemblea come se fosse partita senza. @return array{0: object, 1: Assemblea, 2: int} */
function tvcSenzaTabella($test): array
{
    $s = SalaDiViaRoma12::nuovo($test);
    $a = SalaDiViaRoma12::convoca(SalaDiViaRoma12::ordinaria($s), $s);
    $tabella = (int) $a->tabella_id;
    expect($tabella)->toBeGreaterThan(0);
    Assemblea::query()->whereKey($a->id)->update(['tabella_id' => null]);

    return [$s, $a->fresh(), $tabella];
}

function tvcTotale(Assemblea $a): int
{
    return (int) app(FotografiaDellaSeduta::class)->provvisoria($a->fresh())['costituzione']['totale_valore'];
}

it('convocata senza la tabella: la pagina la fa scegliere, la sala porta lì, e dopo la scelta i millesimi ci sono', function () {
    [$s, $a, $tabella] = tvcSenzaTabella($this);
    expect(tvcTotale($a))->toBe(0);

    $this->actingAs($s->admin)->get(route('admin.gestionale.assemblee.show', [$s->c, $a, 'scheda' => 'sala']))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('assemblea.in_preparazione', false)->where('assemblea.tabella_da_scegliere', true)
            ->reloadOnly('sala', fn (AssertableInertia $r) => $r->where('sala.fotografia.tabella', null)
                ->where('sala.rotte.tabella', route('admin.gestionale.assemblee.show', [$s->c, $a, 'scheda' => 'date']) . '#tabella-del-valore')));

    $this->actingAs($s->admin)->patch(route('admin.gestionale.assemblee.update', [$s->c, $a]), ['tabella_id' => $tabella])->assertSessionHasNoErrors();
    expect((int) $a->fresh()->tabella_id)->toBe($tabella)
        ->and(tvcTotale($a))->toBeGreaterThan(0);

    $this->actingAs($s->admin)->get(route('admin.gestionale.assemblee.show', [$s->c, $a, 'scheda' => 'sala']))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('assemblea.tabella_da_scegliere', false)
            ->reloadOnly('sala', fn (AssertableInertia $r) => $r->where('sala.rotte.tabella', null)));
});

/** Una copia di «Proprietà» con un altro nome e le quote dimezzate. */
function tvcAltraTabella(int $tabella, string $nome = 'Box'): \App\Models\Tabella
{
    $altra = \App\Models\Tabella::query()->findOrFail($tabella)->replicate();
    $altra->forceFill(['nome' => $nome])->save();
    foreach (\Illuminate\Support\Facades\DB::table('quote_tabella')->where('tabella_id', $tabella)->get() as $q) {
        \Illuminate\Support\Facades\DB::table('quote_tabella')->insert(['tabella_id' => $altra->id, 'valore' => $q->valore / 2] + array_diff_key((array) $q, ['id' => 0]));
    }

    return $altra;
}

it('la tabella scelta prima della convocazione non cambia, e con la scelta non passa nient\'altro', function () {
    [$s, $a, $tabella] = tvcSenzaTabella($this);
    $luogo = $a->luogo;

    // Insieme alla tabella, un altro campo dell'avviso già spedito: tutto rifiutato.
    $this->actingAs($s->admin)->patch(route('admin.gestionale.assemblee.update', [$s->c, $a]), ['tabella_id' => $tabella, 'luogo' => 'Altrove'])
        ->assertSessionHasErrors(['assemblea' => OrdineDelGiorno::FRASE_NON_SI_CAMBIA]);
    expect($a->fresh()->tabella_id)->toBeNull()->and($a->fresh()->luogo)->toBe($luogo);

    // Convocata con la tabella: ferma, e la pagina non offre «Cambia».
    Assemblea::query()->whereKey($a->id)->update(['tabella_id' => $tabella]);
    $this->actingAs($s->admin)->patch(route('admin.gestionale.assemblee.update', [$s->c, $a]), ['tabella_id' => tvcAltraTabella($tabella)->id, 'tabella_vista' => $tabella])
        ->assertSessionHasErrors(['assemblea' => 'La tabella del valore di questa assemblea è stata scelta prima della convocazione, e non si cambia più.']);
    expect((int) $a->fresh()->tabella_id)->toBe($tabella)
        ->and(PreparazioneDellAssemblea::tabellaDaCorreggere($a->fresh()))->toBeFalse();
});

it('la tabella scelta dopo la convocazione si corregge finché la sala è chiusa, e i millesimi seguono', function () {
    [$s, $a, $tabella] = tvcSenzaTabella($this);
    $altra = tvcAltraTabella($tabella);
    $scegli = fn (int $quale, ?int $vista) => $this->actingAs($s->admin)->patch(route('admin.gestionale.assemblee.update', [$s->c, $a]), ['tabella_id' => $quale, 'tabella_vista' => $vista]);

    $scegli((int) $altra->id, null)->assertSessionHasNoErrors();
    $sbagliata = tvcTotale($a);
    $this->actingAs($s->admin)->get(route('admin.gestionale.assemblee.show', [$s->c, $a, 'scheda' => 'date']))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('assemblea.tabella_da_scegliere', false)->where('assemblea.tabella_da_correggere', true));

    // Corretta due volte: la prima scelta resta dopo la convocazione.
    $scegli($tabella, (int) $altra->id)->assertSessionHasNoErrors();
    expect((int) $a->fresh()->tabella_id)->toBe($tabella)->and(tvcTotale($a))->toBe($sbagliata * 2)
        ->and(PreparazioneDellAssemblea::tabellaDaCorreggere($a->fresh()))->toBeTrue();
    $scegli((int) $altra->id, $tabella)->assertSessionHasNoErrors();
    // Il registro dice le tre scelte, ognuna con il prima e il dopo.
    $righe = \App\Models\RegistroModifica::query()->where('oggetto_tipo', 'assemblea')->where('oggetto_id', $a->id)->whereNotNull('campi')->orderBy('id')->get();
    expect($righe->map(fn ($r) => [$r->campi[0]['prima'], $r->campi[0]['dopo']])->all())->toBe([[null, 'Box'], ['Box', 'Proprietà'], ['Proprietà', 'Box']])
        ->and($righe->first()->riepilogo)->toEndWith(': la tabella del valore, scelta dopo la convocazione')
        ->and($righe->last()->riepilogo)->toEndWith(': la tabella del valore, cambiata dopo la convocazione');

    // Con la sala aperta resta quella.
    $a->fresh()->forceFill(['stato' => 'in_corso'])->save();
    expect(PreparazioneDellAssemblea::tabellaDaCorreggere($a->fresh()))->toBeFalse();
    $scegli($tabella, (int) $altra->id)->assertSessionHasErrors('assemblea');
    expect((int) $a->fresh()->tabella_id)->toBe((int) $altra->id);
});

it('due persone dello studio la scelgono insieme: resta la prima, e la seconda legge quale', function () {
    [$s, $a, $tabella] = tvcSenzaTabella($this);
    $altra = tvcAltraTabella($tabella);
    // Tutte e due hanno letto l'assemblea quando la tabella mancava.
    [$prima, $seconda] = [Assemblea::query()->find($a->id), Assemblea::query()->find($a->id)];

    PreparazioneDellAssemblea::aggiorna($prima, ['tabella_id' => $tabella], $s->admin);
    $nome = \App\Models\Tabella::query()->find($tabella)->nome;
    expect(fn () => PreparazioneDellAssemblea::aggiorna($seconda, ['tabella_id' => $altra->id], $s->admin))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'Intanto un\'altra persona dello studio ha scelto la tabella «' . $nome . '»');
    // Lo stesso dalla pagina rimasta aperta: diceva che la tabella mancava.
    $this->actingAs($s->admin)->patch(route('admin.gestionale.assemblee.update', [$s->c, $a]), ['tabella_id' => $altra->id, 'tabella_vista' => null])->assertSessionHasErrors('assemblea');
    expect((int) $a->fresh()->tabella_id)->toBe((int) $tabella);
});

it('con la sala aperta non si sceglie più: i millesimi sono quelli della fotografia', function () {
    [, $a] = tvcSenzaTabella($this);
    expect(PreparazioneDellAssemblea::tabellaDaScegliere($a))->toBeTrue();

    $a->forceFill(['stato' => 'in_corso'])->save();
    expect(PreparazioneDellAssemblea::tabellaDaScegliere($a->fresh()))->toBeFalse();
});

it('la tabella cambiata dopo la stampa del foglio della sala: il passo e la sala dicono di ristamparlo', function () {
    [$s, $a, $tabella] = tvcSenzaTabella($this);
    $altra = tvcAltraTabella($tabella);
    $scegli = fn (int $quale, ?int $vista) => $this->actingAs($s->admin)->patch(route('admin.gestionale.assemblee.update', [$s->c, $a]), ['tabella_id' => $quale, 'tabella_vista' => $vista])->assertSessionHasNoErrors();
    $foglio = fn () => LetturaDellaSala::foglio($a->fresh());
    $voce = fn () => collect(collect(app(PassiDellAssemblea::class)->per($a->fresh()))->firstWhere('chiave', 'sala')['manca'])->firstWhere('chiave', 'foglio');

    ConvocazioneDiViaRoma12::oggi('2026-12-10 09:00');
    $scegli((int) $altra->id, null);
    ConvocazioneDiViaRoma12::oggi('2026-12-10 10:01');
    $this->get(route('admin.gestionale.assemblee.sala.foglio', [$s->c, $a]))->assertOk();
    expect($foglio())->toBe(['stampato_il' => '2026-12-10T09:01:00Z', 'da_ristampare' => false]);

    ConvocazioneDiViaRoma12::oggi('2026-12-10 11:00');
    $scegli($tabella, (int) $altra->id);
    expect($foglio())->toBe(['stampato_il' => '2026-12-10T09:01:00Z', 'da_ristampare' => true, 'per_la_tabella' => true])
        ->and($voce()['dettaglio'])->toBe('la tabella del valore è cambiata dopo la stampa del 10/12 alle 10:01: ristampalo')
        ->and($voce()['collegamento']['testo'])->toBe('Ristampa il foglio');

    ConvocazioneDiViaRoma12::oggi('2026-12-10 11:30');
    $this->get(route('admin.gestionale.assemblee.sala.foglio', [$s->c, $a]))->assertOk();
    expect($foglio()['da_ristampare'])->toBeFalse();
});

it('una delega rifiutata per il quinto con la tabella sbagliata: cambiata la tabella, il messaggio dice di registrarla di nuovo', function () {
    [$s, $a, $tabella] = tvcSenzaTabella($this);
    // «Box»: quasi tutto il valore è di Rossi, e la sua delega supera il quinto.
    $altra = tvcAltraTabella($tabella);
    $sue = \Illuminate\Support\Facades\DB::table('anagrafica_immobile')->where('anagrafica_id', $s->persone['rossi']->id)->pluck('immobile_id');
    \Illuminate\Support\Facades\DB::table('quote_tabella')->where('tabella_id', $altra->id)->whereIn('immobile_id', $sue)->update(['valore' => 400]);
    $scegli = fn (int $quale, ?int $vista) => $this->actingAs($s->admin)->patch(route('admin.gestionale.assemblee.update', [$s->c, $a]), ['tabella_id' => $quale, 'tabella_vista' => $vista])->assertSessionHasNoErrors();
    $delega = fn (string $chi) => $this->post(route('admin.gestionale.assemblee.deleghe.store', [$s->c, $a]), ['delegante_anagrafica_id' => $s->persone['rossi']->id,
        'delegato' => ['anagrafica_id' => $s->persone[$chi]->id], 'ricevuta_il' => '2026-12-10']);
    // Il verde si chiude da solo: ciò che chiede qualcosa allo studio è giallo, e resta.
    $messaggio = fn ($r) => $r->getSession()->get('message')['type'] . ' · ' . $r->getSession()->get('message')['message'];
    ConvocazioneDiViaRoma12::oggi('2026-12-10 10:00');

    expect($messaggio($scegli((int) $altra->id, null)))->toBe('success · Salvato.');
    $delega('c30');
    expect(DelegaDellAssemblea::query()->where('assemblea_id', $a->id)->sole()->stato)->toBe(StatoDelega::RIFIUTATA);
    $rossi = $s->persone['rossi']->nome;
    $c30 = $s->persone['c30']->nome;
    expect($messaggio($scegli($tabella, (int) $altra->id)))
        ->toBe('warning · Salvato. La delega di ' . $rossi . ' a ' . $c30 . ' era stata rifiutata perché superava il quinto: con questa tabella ci sta. Se vale ancora, registrala di nuovo.')
        // Il programma non la riaccetta da solo.
        ->and(DelegaDellAssemblea::query()->where('assemblea_id', $a->id)->sole()->stato)->toBe(StatoDelega::RIFIUTATA);

    // Registrata di nuovo vale, e il messaggio non ne parla più; tornando a «Box» nemmeno, perché supera di nuovo il quinto.
    $delega('c30')->assertSessionHasNoErrors();
    expect($messaggio($scegli((int) $altra->id, $tabella)))->toBe('success · Salvato.');
});
