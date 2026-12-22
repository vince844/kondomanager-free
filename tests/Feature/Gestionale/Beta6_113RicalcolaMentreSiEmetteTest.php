<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\ScritturaContabile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta6_113PassaggiScenario.php';

uses(RefreshDatabase::class);

/*
 * 1.13.0-beta.6, Coda 1228 (difetto R3 della rilettura, decisione 1679): «Ricalcola» controllava che nessuna rata fosse emessa prima di aprire la
 * transazione. Un altro collaboratore che emetteva in quel momento si vedeva togliere le rate appena emesse: i crediti restavano a giornale, la rata
 * tornava in bozza e, emessa di nuovo, il debito era doppio, senza una strada nel programma per toglierlo.
 *
 * Qui l'altro collaboratore fa la sua richiesta nel punto esatto in cui la corsa si perde: dopo i controlli e prima che la transazione si apra. Le due
 * richieste vere, insieme, si sono provate su MySQL (verbale della beta).
 */

beforeEach(function () {
    $this->withoutVite();
    \Illuminate\Support\Facades\Storage::fake('local');
});

/** La richiesta dell'altro, una volta sola, un attimo prima che chi preme apra la sua transazione. */
function b6rcIntanto(callable $altro): void
{
    $fatto = false;
    DB::connection()->beforeStartingTransaction(function () use (&$fatto, $altro) {
        if (! $fatto) {
            $fatto = true;
            $altro();
        }
    });
}

/** I crediti verso i condòmini che il giornale ha in mano, e quelli delle rate emesse: devono essere la stessa cifra. */
function b6rcCrediti(PassaggiNelConguaglio $x, PianoRate $p): array
{
    $conto = DB::table('conti_contabili')->where('condominio_id', $x->s->c->id)->where('ruolo', 'crediti_condomini')->value('id');
    $righe = DB::table('righe_scritture')->where('conto_contabile_id', $conto);

    return [(int) (clone $righe)->where('tipo_riga', 'dare')->sum('importo') - (int) (clone $righe)->where('tipo_riga', 'avere')->sum('importo'),
        (int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $p->id)->whereNotNull('rate_quote.scrittura_contabile_id')->sum('rate_quote.importo')];
}

function b6rcMessaggio($risposta): string
{
    $m = $risposta->baseResponse->getSession()->get('message');

    return ($m['type'] ?? '') . ': ' . ($m['message'] ?? '');
}

it('la rata emessa da un altro mentre si preme «Ricalcola» resta emessa, e il ricalcolo dice che cosa è successo', function () {
    $x = PassaggiNelConguaglio::apre($this);
    $p = $x->piano(2026, 'Rate 2026', '2026-01-31', 2);
    b6rcIntanto(fn () => $x->emette($p, [1]));

    $r = $this->actingAs($x->s->admin)->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$x->s->c, $x->anno(2026), $p]));

    expect(b6rcMessaggio($r))->toBe('error: Il piano non è stato ricalcolato: la rata 1 è appena stata emessa da un\'altra parte. Ricarica la pagina; per ricalcolare, annulla prima l\'emissione.')
        ->and(b6rcCrediti($x, $p))->toBe([60000, 60000])
        ->and(DB::table('rate')->where('piano_rate_id', $p->id)->orderBy('numero_rata')->pluck('stato')->all())->toBe(['emessa', 'bozza']);

    // Emetterla di nuovo non raddoppia niente: è già a giornale.
    $this->actingAs($x->s->admin)->post(route('admin.gestionale.piani-rate.emetti', [$x->s->c, $p]), ['rate_ids' => DB::table('rate')->where('piano_rate_id', $p->id)->where('numero_rata', 1)->pluck('id')->all(),
        'data_emissione' => now()->toDateString(), 'invia_notifiche' => false]);
    expect(b6rcCrediti($x, $p))->toBe([60000, 60000])
        ->and((int) DB::table('righe_scritture')->where('anagrafica_id', $x->id('sarti'))->where('tipo_riga', 'dare')->sum('importo'))->toBe(33765);
});

it('lo stesso con «Togli una voce»: la voce resta nel piano', function () {
    $x = PassaggiNelConguaglio::apre($this);
    $x->s->voce('Ordinaria', 'Ascensorino', 30000, ['Proprietà' => 100]);
    $voci = [$x->s->voci['Servizi']['conto']->id, $x->s->voci['Ascensorino']['conto']->id];
    $p = $x->piano(2026, 'Rate 2026', '2026-01-31', 2, ['capitoli_ids' => $voci]);
    $prima = DB::table('piano_rate_capitoli')->where('piano_rate_id', $p->id)->count();
    expect($prima)->toBe(2);
    b6rcIntanto(fn () => $x->emette($p, [1]));

    $r = $this->actingAs($x->s->admin)->delete(route('admin.gestionale.piani-rate.capitoli.detach', [$x->s->c, $x->anno(2026), $p, $voci[1]]));

    expect(b6rcMessaggio($r))->toBe('error: Il piano non è stato ricalcolato: la rata 1 è appena stata emessa da un\'altra parte. Ricarica la pagina; per ricalcolare, annulla prima l\'emissione.')
        ->and(DB::table('piano_rate_capitoli')->where('piano_rate_id', $p->id)->count())->toBe(2)
        ->and(b6rcCrediti($x, $p))->toBe([75001, 75001]);
});

it('chi emette mentre un altro ha appena ricalcolato non porta niente a giornale, e sa perché', function () {
    $x = PassaggiNelConguaglio::apre($this);
    $p = $x->piano(2026, 'Rate 2026', '2026-01-31', 2);
    $scelte = DB::table('rate')->where('piano_rate_id', $p->id)->pluck('id')->all();
    b6rcIntanto(fn () => $this->actingAs($x->s->admin)->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$x->s->c, $x->anno(2026), $p])));

    $r = $this->actingAs($x->s->admin)->post(route('admin.gestionale.piani-rate.emetti', [$x->s->c, $p]), ['rate_ids' => $scelte, 'data_emissione' => now()->toDateString(), 'invia_notifiche' => false]);

    expect($r->baseResponse->getSession()->get('esito_emissione'))->toBe(['titolo' => 'Nessuna rata emessa',
        'testo' => 'Il piano è appena stato ricalcolato da un\'altra parte, e le rate scelte non ci sono più. Ricarica la pagina, guarda le cifre nuove ed emetti da lì.'])
        ->and(ScritturaContabile::where('condominio_id', $x->s->c->id)->where('tipo_movimento', 'emissione_rata')->count())->toBe(0)
        ->and(b6rcCrediti($x, $p))->toBe([0, 0]);
});

it('se MySQL ferma il ricalcolo perché le due richieste si sono incrociate, la pagina non parla di un guasto', function () {
    $x = PassaggiNelConguaglio::apre($this);
    $p = $x->piano(2026, 'Rate 2026', '2026-01-31', 2);
    $prima = DB::table('rate')->where('piano_rate_id', $p->id)->pluck('id')->all();
    // SQLite non ha i blocchi di riga: l'errore di MySQL si solleva dove arriva davvero, quando il ricalcolo aspetta le quote.
    DB::connection()->beforeExecuting(function (string $sql) {
        if (str_contains($sql, 'from "rate_quote"') && str_contains($sql, '"importo_pagato", "scrittura_contabile_id"')) {
            throw new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction', 40001);
        }
    });

    $r = $this->actingAs($x->s->admin)->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$x->s->c, $x->anno(2026), $p]));

    expect(b6rcMessaggio($r))->toBe('error: Il piano non è stato ricalcolato: in quel momento qualcun altro stava emettendo una rata o scrivendo sulle stesse unità. Non è cambiato niente: ricarica la pagina e riprova.')
        ->and(DB::table('rate')->where('piano_rate_id', $p->id)->pluck('id')->all())->toBe($prima);
});

it('controllo: senza nessuno in mezzo «Ricalcola» e l\'emissione fanno come sempre', function () {
    $x = PassaggiNelConguaglio::apre($this);
    $p = $x->piano(2026, 'Rate 2026', '2026-01-31', 2);
    $r = $this->actingAs($x->s->admin)->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$x->s->c, $x->anno(2026), $p]));
    expect(b6rcMessaggio($r))->toBe('success: Piano rate ricalcolato con successo!');
    $x->emette($p, [1]);
    expect(b6rcCrediti($x, $p))->toBe([60000, 60000]);
});
