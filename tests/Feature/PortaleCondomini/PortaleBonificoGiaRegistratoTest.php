<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le rate «in verifica» non valgono più del bonifico che le paga (1.13.0-beta.6, Coda 1244, decisione 1719). Due casi in cui il portale chiedeva a Sala meno
 * del dovuto:
 *
 *  - il bonifico segnalato per la rata 2 è già nei conti, registrato dalla pagina degli incassi sulla rata 1: il compito dello studio è ancora aperto, e la
 *    rata 2 restava «in verifica» per un denaro che non arriva più;
 *  - un bonifico di € 727,45 segnalato per due rate da € 427,25, perché € 127,05 erano già di un altro bonifico; lo studio rifiuta l'altro, e le due rate
 *    restavano in verifica tutte intere.
 *
 * La regola è la simmetrica della Coda 1219 (`PortaleBonificoInVerificaTest`): ciò che le rate in verifica hanno oltre il bonifico torna da versare. E in
 * «Registra incasso» lo studio dice se l'incasso è il bonifico segnalato. Il blocco della pagina lo prova `IncassoRateNewBonificoSegnalato.test.ts`.
 */

use App\Models\Evento;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Models\ImpostazioniCondominio;
use App\Services\Gestionale\Incassi\BonificiSegnalati;
use App\Services\Gestionale\SegnalazioneDelBonifico;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../../Support/palazzoDiSala.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
});

/** Emesse le rate 1 e 2 (€ 427,25 l'una); il 10/10 Sala segnala la sola 2. */
function bgrSegnalaLaSeconda($test): array
{
    $x = new PalazzoDiSala($test);
    $x->il('2026-03-01')->emette([1, 2]);
    $compito = $x->il('2026-10-10')->segnala([2]);
    expect($x->cifre())->toBe([85450, 42725, 42725]);

    return [$x, $compito];
}

/** Emesse le rate 1, 2 e 3: segnalata la 3 (A, € 427,25), poi un versamento vecchio di € 127,05 sulla 3, e segnalato il resto chiesto (B, € 727,45). */
function bgrDueSegnalazioni($test): array
{
    $x = new PalazzoDiSala($test);
    $x->il('2026-03-01')->emette([1, 2, 3]);
    $a = $x->il('2026-10-10')->segnala([3]);
    $x->il('2026-10-12')->incassa([3 => 12705], '2026-08-01');
    expect($x->cifre())->toBe([115470, 72745, 42725]);
    $b = $x->segnala();
    expect($b->meta['importo_dichiarato'])->toBe(72745)->and($x->cifre())->toBe([115470, 0, 115470]);

    return [$x, $a, $b];
}

/** La gestione «Lavori», che si paga a parte, con le stesse cifre dell'ordinaria e il suo piano di quattro rate. */
function bgrLavoriAParte(PalazzoDiSala $x, $test): PianoRate
{
    $x->s->gestione('Lavori')->voce('Lavori', 'Facciata', 234567, ['Proprietà' => 100]);
    $g = $x->s->gestioni['Lavori']['g'];
    Gestione::whereKey($g->id)->update(['portale_a_parte' => true]);
    app()->forgetScopedInstances();
    $test->actingAs($x->s->admin)->post(route('admin.gestionale.esercizi.piani-rate.store', [$x->s->c, $x->s->e]), ['tipo' => 'ordinario', 'gestione_id' => $g->id, 'nome' => 'Facciata 2026',
        'metodo_distribuzione' => 'prima_rata', 'numero_rate' => 4, 'giorno_scadenza' => 31, 'data_prima_scadenza' => '2026-03-31', 'genera_subito' => 1])->assertSessionHasNoErrors();
    $piano = PianoRate::where('condominio_id', $x->s->c->id)->where('nome', 'Facciata 2026')->sole();
    $test->actingAs($x->s->admin)->put(route('admin.gestionale.piani-rate.update-stato', [$x->s->c, $x->s->e, $piano]), ['approvato' => true, 'data_delibera_assemblea' => now()->toDateString()])->assertSessionHasNoErrors();
    session()->flush();

    return $piano->fresh();
}

/** Il palazzo di Sala con il piano e la gestione dei lavori al posto dell'ordinaria, per il tempo di una mossa. */
function bgrNeiLavori(PalazzoDiSala $x, PianoRate $piano, Closure $mossa): mixed
{
    $prima = [$x->p, $x->s->gestioni['Ordinaria']];
    [$x->p, $x->s->gestioni['Ordinaria']] = [$piano, $x->s->gestioni['Lavori']];
    try {
        return $mossa();
    } finally {
        [$x->p, $x->s->gestioni['Ordinaria']] = $prima;
    }
}

/** Il bonifico della pagina con quella chiave («palazzo», «gestione-7»). */
function bgrBonifico(PalazzoDiSala $x, string $chiave): array
{
    return collect($x->posizione()['posizione']['bonifici'])->firstWhere('chiave', $chiave) ?? ['cifra' => 0, 'rate' => []];
}

function bgrSegnala(PalazzoDiSala $x, $test, string $chiave, string $rata): Evento
{
    $r = collect(bgrBonifico($x, $chiave)['rate'])->firstWhere('nome', $rata);
    app()->forgetScopedInstances();
    $test->actingAs($x->utente())->post(route('user.posizione.bonifico'), ['condominio' => $x->s->c->id, 'promemoria' => [$r['chiave']], 'importo' => $r['da_versare']])->assertSessionHasNoErrors();
    session()->flush();

    return Evento::where('tipo', 'verifica_pagamento')->latest('id')->firstOrFail();
}

/** La cassa contanti del condominio. */
function bgrContanti(PalazzoDiSala $x): int
{
    $k = $x->s->cassa()->replicate();
    $conto = DB::table('conti_contabili')->insertGetId(['condominio_id' => $x->s->c->id, 'ruolo' => 'cassa_contanti', 'codice' => '1011.B51', 'nome' => 'Contanti', 'tipo' => 'attivo',
        'categoria' => 'liquidita', 'created_at' => now(), 'updated_at' => now()]);
    $k->fill(['nome' => 'Contanti', 'tipo' => 'contanti', 'conto_contabile_id' => $conto])->save();

    return (int) $k->id;
}

/** Un acconto di € 427,25 di Sala sulla gestione «Lavori», dove non ha rate. */
function bgrAcconto(PalazzoDiSala $x, $test, array $risposta): void
{
    app()->forgetScopedInstances();
    $test->actingAs($x->s->admin)->post(route('admin.gestionale.movimenti-rate.store', [$x->s->c]), $risposta + ['pagante_id' => $x->id('sala'), 'cassa_id' => $x->s->cassa()->id, 'acconto' => true,
        'data_pagamento' => '2026-10-08', 'importo_totale' => '427.25', 'descrizione' => 'Acconto', 'eccedenza' => '0', 'gestione_id' => $x->s->gestioni['Lavori']['g']->id,
        'dettaglio_pagamenti' => []])->assertSessionHasNoErrors();
    session()->flush();
}

// --- Il bonifico già nei conti, senza la risposta dello studio ----------------------------------------------------------------------------------------

it('1244 — il bonifico segnalato per la rata 2 è registrato a mano sulla 1: la rata 2 torna da versare, e niente è in verifica', function () {
    [$x, $compito] = bgrSegnalaLaSeconda($this);
    $x->il('2026-10-13')->incassa([1 => 42725], '2026-10-10');

    expect($compito->fresh()->is_completed)->toBeFalse()
        ->and($x->cifre())->toBe([42725, 42725, 0])
        ->and($x->rate())->toBe(['Rata 2' => [42725, null, 0, 42725]])
        ->and($x->casa())->toBe([['Da versare', 42725]]);
});

it('1244 — la rata tornata da versare lo dice in «Tutte le rate», nella sua finestra e nell\'agenda, con dove è andato il versamento', function () {
    [$x] = bgrSegnalaLaSeconda($this);
    $x->il('2026-10-13')->incassa([1 => 42725], '2026-10-10');

    $riga = collect($x->posizione()['posizione']['unita'])->flatMap(fn ($u) => $u['rate'])->first(fn ($r) => str_starts_with($r['titolo'], 'Rata 2'));
    $frase = 'Il tuo versamento del 10/10/2026, € 427,25, è andato su altre rate: rata 1 di «Preventivo 2026», € 427,25. Questa rata resta da versare: quando l\'hai pagata, puoi segnalarlo di nuovo.';
    expect($riga['segnalazione'])->toBeNull()->and($riga['segnalabile'])->toBeTrue()
        ->and($riga['promemoria']['meta']['status'])->toBe('pending')->and($riga['promemoria']['meta']['esito_segnalazione'])->toBe($frase);

    $voce = collect($x->pagina('user.eventi.index', 'sala', ['condominio' => $x->s->c->id, 'filtro' => 'rate'])['voci'])->first(fn ($v) => str_starts_with($v['titolo'], 'Rata 2'));
    expect($voce['stato_rata'])->toBe('scaduta')->and($voce['segnalabile'])->toBeTrue()
        ->and($voce['promemoria']['meta']['status'])->toBe('pending')->and($voce['promemoria']['meta']['esito_segnalazione'])->toBe($frase);
    // Si legge soltanto: il promemoria salvato lo cambia lo studio, quando chiude il compito.
    expect($x->promemoria(2)->meta['status'])->toBe('reported');
});

it('1244 — Sala paga la rata 2 e la segnala di nuovo: il server la accetta, e chiudere il compito di prima non la tocca', function () {
    [$x, $compito] = bgrSegnalaLaSeconda($this);
    $x->il('2026-10-13')->incassa([1 => 42725], '2026-10-10');
    $nuovo = $x->il('2026-10-20')->segnala([2]);

    expect($nuovo->id)->not->toBe($compito->id)->and($nuovo->meta['importo_dichiarato'])->toBe(42725)
        ->and($x->cifre())->toBe([42725, 0, 42725]);

    $x->risponde($compito->fresh(), 'fatto');
    expect($x->cifre())->toBe([42725, 0, 42725])->and($x->promemoria(2)->meta['segnalazione_id'])->toBe($nuovo->id);
});

it('1244 — la rata ancora in verifica non si segnala due volte: il server la rifiuta come prima', function () {
    [$x] = bgrSegnalaLaSeconda($this);
    app()->forgetScopedInstances();
    $this->actingAs($x->utente())->post(route('user.posizione.bonifico'), ['condominio' => $x->s->c->id, 'promemoria' => [$x->promemoria(2)->id], 'importo' => 42725])
        ->assertSessionHasErrors(['bonifico' => \App\Http\Controllers\Portale\BonificoDelPortaleController::GIA_SEGNALATA]);
});

it('1244 — lo studio storna l\'incasso: il bonifico è di nuovo in viaggio e la rata 2 di nuovo in verifica', function () {
    [$x] = bgrSegnalaLaSeconda($this);
    $x->il('2026-10-13')->incassa([1 => 42725], '2026-10-10');
    $x->storna();

    expect($x->cifre())->toBe([85450, 42725, 42725]);
});

it('1244 — un incasso con un\'altra cifra può essere un altro denaro: la rata segnalata resta in verifica', function () {
    [$x] = bgrSegnalaLaSeconda($this);
    // Sala ha versato anche € 100,00 in contanti: restano da versare € 327,25 della rata 1.
    $x->il('2026-10-13')->incassa([1 => 10000], '2026-10-12');

    expect($x->cifre())->toBe([75450, 32725, 42725])
        ->and($x->rate())->toBe(['Rata 1' => [32725, null, 0, 32725], 'Rata 2' => [42725, 'in_verifica', 0, 42725]]);
});

// --- Due bonifici, e lo studio rifiuta il primo -------------------------------------------------------------------------------------------------------

it('1244 — rifiutato il primo bonifico, le rate del secondo sono in verifica per la sua cifra, e il resto si chiede', function () {
    [$x, $a] = bgrDueSegnalazioni($this);
    $x->risponde($a, 'non_serve', 'Il bonifico non risulta.');

    // Sala deve € 1.154,70 e in viaggio ci sono € 727,45: da versare € 427,25, cioè € 127,05 della rata 2 e € 300,20 della 3.
    expect($x->cifre())->toBe([115470, 42725, 72745])
        ->and($x->rate())->toBe(['Rata 1' => [42725, 'in_verifica', 0, 42725], 'Rata 2' => [42725, null, 30020, 12705], 'Rata 3' => [30020, 'rifiutata', 0, 30020]]);
});

it('1244 — il resto si segnala, e i due bonifici fanno il dovuto; rifiutato il secondo, resta in verifica solo il terzo', function () {
    [$x, $a, $b] = bgrDueSegnalazioni($this);
    $x->risponde($a, 'non_serve', 'Il bonifico non risulta.');
    $c = $x->il('2026-10-20')->segnala();
    expect($c->meta['importo_dichiarato'])->toBe(42725)->and($x->cifre())->toBe([115470, 0, 115470]);

    $x->risponde($b, 'non_serve', 'Nemmeno questo.');
    expect($x->cifre())->toBe([115470, 72745, 42725]);
});

// --- «È questo?» in «Registra incasso» ----------------------------------------------------------------------------------------------------------------

it('1244 — la pagina dell\'incasso riceve i bonifici ancora da registrare: chi, quanto, quando e per quali rate; non le richieste del credito né i chiusi', function () {
    [$x, $compito] = bgrSegnalaLaSeconda($this);
    $props = fn () => json_decode(json_encode($this->actingAs($x->s->admin)->get(route('admin.gestionale.movimenti-rate.create', [$x->s->c]))->assertOk()->viewData('page')['props']['bonifici_segnalati']), true);
    expect($props())->toBe([$x->id('sala') => [['compito' => $compito->id, 'importo' => 42725, 'giorno' => '2026-10-10', 'non_prima_del' => '2026-09-26', 'rate' => 'la rata 2 di «Preventivo 2026»',
        'gestione' => 0, 'gia_arrivato' => null]]]);

    $meta = $compito->fresh()->meta;
    $compito->fresh()->update(['meta' => ['importo_dichiarato' => 0] + $meta]);
    expect($props())->toBe([]);
    $compito->fresh()->update(['meta' => $meta, 'is_completed' => true]);
    expect($props())->toBe([]);
});

it('1244 — «Sì, è questo»: il compito si chiude, la rata 2 è da versare e il promemoria dice dove è andato il versamento', function () {
    [$x, $compito] = bgrSegnalaLaSeconda($this);
    $x->il('2026-10-13')->incassa([1 => 42725], '2026-10-10', ['related_task_id' => $compito->id]);

    expect($compito->fresh()->is_completed)->toBeTrue()->and($x->cifre())->toBe([42725, 42725, 0])
        ->and($x->promemoria(2)->meta['status'])->toBe('pending')->and($x->promemoria(2)->meta['esito_segnalazione'])->toContain('è andato su altre rate: rata 1');
});

it('1244 — «No, è un altro versamento»: il compito resta aperto, la rata 2 in verifica, e «Fatto» aspetta il bonifico giusto', function () {
    [$x, $compito] = bgrSegnalaLaSeconda($this);
    // Sala ha fatto due bonifici uguali: questo è di settembre, per la rata 1.
    $x->il('2026-10-13')->incassa([1 => 42725], '2026-10-01', ['altro_versamento_di' => [$compito->id]]);

    expect($compito->fresh()->is_completed)->toBeFalse()->and($x->cifre())->toBe([42725, 0, 42725])
        ->and(app(\App\Services\Gestionale\SegnalazioneDelBonifico::class)->fattoSpento($compito->fresh()))->toBeTrue();

    $x->il('2026-10-14')->incassa([2 => 42725], '2026-10-10', ['related_task_id' => $compito->id]);
    expect($x->cifre())->toBe([0, 0, 0])->and($compito->fresh()->is_completed)->toBeTrue();
});

it('1244 — «No» vale anche dopo «Rimetti in ordine», che registra di nuovo l\'incasso', function () {
    $x = new PalazzoDiSala($this);
    $x->il('2026-03-01')->emette([1, 2, 3, 4]);
    $x->il('2026-10-05')->incassa([1 => 42725], '2026-10-05');
    $compito = $x->il('2026-10-10')->segnala([3]);
    $x->il('2026-10-12')->incassa([4 => 42724], '2026-10-04', ['altro_versamento_di' => [$compito->id]]);
    $prima = $x->cifre();
    expect($prima[2])->toBe(42725);
    $x->rimetteInOrdine();

    expect($x->cifre())->toBe($prima)->and(app(\App\Services\Gestionale\SegnalazioneDelBonifico::class)->fattoSpento($compito->fresh()))->toBeTrue();
});

it('1244 — il «No» tocca solo i bonifici di chi paga, in questo condominio', function () {
    [$x, $compito] = bgrSegnalaLaSeconda($this);
    $x->incassa([1 => 1000], '2026-10-10', ['altro_versamento_di' => [$compito->id]], chi: 'moro');
    expect($compito->fresh()->meta)->not->toHaveKey('altri_versamenti');

    $compito->condomini()->sync([\App\Models\Condominio::factory()->create()->id]);
    $x->incassa([1 => 1000], '2026-10-10', ['altro_versamento_di' => [$compito->id]]);
    expect($compito->fresh()->meta)->not->toHaveKey('altri_versamenti');
});

// --- La rotta di prima e il credito -------------------------------------------------------------------------------------------------------------------

it('1244 — dalla finestra della rata, con la rotta di prima: accettata una volta sola', function () {
    [$x] = bgrSegnalaLaSeconda($this);
    $manda = function () use ($x) {
        app()->forgetScopedInstances();

        return $this->actingAs($x->utente())->post(route('user.eventi.report_payment', $x->promemoria(2)));
    };
    $manda();
    expect(Evento::where('tipo', 'verifica_pagamento')->count())->toBe(1);

    $x->il('2026-10-13')->incassa([1 => 42725], '2026-10-10');
    $manda();
    $manda();
    expect(Evento::where('tipo', 'verifica_pagamento')->count())->toBe(2)->and($x->cifre())->toBe([42725, 0, 42725]);
});

it('1244 — la rata segnalata con una parte del credito torna da versare con la stessa parte dal credito', function () {
    $x = new PalazzoDiSala($this);
    \App\Models\ImpostazioniCondominio::where('condominio_id', $x->s->c->id)->update(['portale_usa_credito' => true]);
    $x->il('2026-03-01')->emette([1, 2, 3]);
    // La rata 1 pagata con € 50,00 in più: Sala segnala la 2, € 377,25 con il bonifico e € 50,00 dal credito.
    $x->il('2026-10-01')->incassa([1 => 42725], '2026-04-01', inPiu: 5000);
    $x->il('2026-10-10')->segnala([2]);
    expect($x->rate())->toBe(['Rata 2' => [42725, 'in_verifica', 0, 42725], 'Rata 3' => [42725, null, 0, 42725]])->and($x->cifre())->toBe([80450, 42725, 37725]);
    // Il bonifico di € 377,25 va a mano sulla rata 3.
    $x->il('2026-10-13')->incassa([3 => 37725], '2026-10-10');

    // Deve € 477,25 e ha € 50,00 di credito: da versare € 427,25, cioè € 377,25 della rata 2 e € 50,00 della 3.
    expect($x->cifre())->toBe([42725, 42725, 0])
        ->and($x->rate())->toBe(['Rata 2' => [42725, null, 0, 37725], 'Rata 3' => [5000, null, 0, 5000]]);
});

// --- Quale incasso può essere il bonifico (rilievi del controllo indipendente) ------------------------------------------------------------------------

it('1244 — la gestione che si paga a parte: l\'incasso dei lavori è il bonifico dei lavori, anche con la stessa cifra di quello del palazzo', function () {
    $x = new PalazzoDiSala($this);
    $lavori = bgrLavoriAParte($x, $this);
    $suo = 'gestione-' . $x->s->gestioni['Lavori']['g']->id;
    $x->il('2026-03-01')->emette([1, 2]);
    bgrNeiLavori($x, $lavori, fn () => $x->emette([1, 2]));
    $x->il('2026-10-09');
    $a = bgrSegnala($x, $this, 'palazzo', 'Rata 2');
    $x->il('2026-10-10');
    $b = bgrSegnala($x, $this, $suo, 'Rata 1');
    bgrNeiLavori($x, $lavori, fn () => $x->il('2026-10-13')->incassa([1 => 42725], '2026-10-10'));

    // Il bonifico del palazzo per la rata 2 è ancora in viaggio: restano la rata 1 del palazzo e la 2 dei lavori.
    expect(bgrBonifico($x, 'palazzo')['cifra'])->toBe(42725)->and(bgrBonifico($x, $suo)['cifra'])->toBe(42725);
    // La pagina dell'incasso sa di quale gestione è ognuno, e che quello dei lavori è già arrivato.
    expect(array_map(fn (array $v) => [$v['compito'], $v['gestione'], $v['gia_arrivato']], app(BonificiSegnalati::class)->perLaPagina($x->s->c)[$x->id('sala')]))
        ->toBe([[$a->id, 0, null], [$b->id, (int) $x->s->gestioni['Lavori']['g']->id, '2026-10-10']]);
});

it('1244 — € 427,25 in contanti non sono il bonifico in viaggio: la rata segnalata resta in verifica', function () {
    [$x] = bgrSegnalaLaSeconda($this);
    $x->il('2026-10-12')->incassa([1 => 42725], '2026-10-12', ['cassa_id' => bgrContanti($x)]);

    expect($x->rate()['Rata 2'])->toBe([42725, 'in_verifica', 0, 42725])->and($x->cifre())->toBe([42725, 0, 42725]);
});

it('1244 — un bonifico registrato in due incassi dello stesso giorno è arrivato: la rata che avanza torna da versare', function () {
    $x = new PalazzoDiSala($this);
    $x->il('2026-03-01')->emette([1, 2, 3]);
    $x->il('2026-10-10')->segnala([2, 3]);
    $x->il('2026-10-12')->incassa([1 => 42725], '2026-10-10');
    expect($x->cifre())->toBe([85450, 0, 85450]);
    $x->incassa([2 => 42725], '2026-10-10');

    expect($x->cifre())->toBe([42725, 42725, 0]);
});

it('1244 — il bonifico già arrivato lo dice alla pagina, e la risposta va a quello che manca: la rata emessa dopo si chiede', function () {
    [$x, $a] = bgrSegnalaLaSeconda($this);
    // Il caso di chi aggiorna: A è già registrato a mano sulla rata 1, e il suo compito è ancora aperto. Sala paga di nuovo e segnala B.
    $x->il('2026-10-12')->incassa([1 => 42725], '2026-10-10');
    $b = $x->il('2026-10-20')->segnala([2]);
    expect(array_map(fn (array $v) => [$v['compito'], $v['gia_arrivato']], app(BonificiSegnalati::class)->perLaPagina($x->s->c)[$x->id('sala')]))->toBe([[$a->id, '2026-10-10'], [$b->id, null]]);
    $x->il('2026-10-22')->incassa([2 => 42725], '2026-10-20', ['related_task_id' => $b->id]);
    $x->il('2026-10-25')->emette([3]);

    expect($x->cifre())->toBe([42725, 42725, 0]);
});

it('1244 — l\'acconto ricorda «No, è un altro versamento»', function () {
    $x = new PalazzoDiSala($this);
    $x->s->gestione('Lavori');
    $x->il('2026-03-01')->emette([1, 2]);
    $c = $x->il('2026-10-10')->segnala([2]);
    bgrAcconto($x, $this, ['altro_versamento_di' => [$c->id]]);

    expect($c->fresh()->is_completed)->toBeFalse()->and($x->rate()['Rata 2'][1])->toBe('in_verifica')->and($x->cifre()[1])->toBe(42725);
});

it('1244 — l\'acconto con «Sì, è questo» chiude il compito, e il portale dice dove è andato il versamento', function () {
    $x = new PalazzoDiSala($this);
    $x->s->gestione('Lavori');
    $x->il('2026-03-01')->emette([1, 2]);
    $c = $x->il('2026-10-10')->segnala([2]);
    bgrAcconto($x, $this, ['related_task_id' => $c->id]);

    expect($c->fresh()->is_completed)->toBeTrue()->and($x->promemoria(2)->meta['status'])->toBe('pending')
        ->and($x->promemoria(2)->meta['esito_segnalazione'])->toBe('Il tuo versamento del 08/10/2026, € 427,25, è un acconto sulla gestione «Lavori». Questa rata resta da versare: quando l\'hai pagata, puoi segnalarlo di nuovo.');
});

it('1244 — la rata segnalata che la persona non vede più conta senza il credito chiesto insieme', function () {
    $x = new PalazzoDiSala($this);
    ImpostazioniCondominio::where('condominio_id', $x->s->c->id)->update(['portale_usa_credito' => true]);
    $x->il('2026-03-01')->emette([1, 2, 3]);
    $x->il('2026-10-01')->incassa([1 => 42725], '2026-04-01', inPiu: 5000);
    $c = $x->il('2026-10-10')->segnala([2, 3]);
    expect($c->meta['importo_dichiarato'])->toBe(80450);
    $x->annullaLEmissione([2]);
    $x->emette([2], false);

    expect($x->rate()['Rata 3'])->toBe([42725, 'in_verifica', 0, 42725]);
});

it('1244 — il credito di una segnalazione rifiutata non conta per quella nuova', function () {
    $x = new PalazzoDiSala($this);
    ImpostazioniCondominio::where('condominio_id', $x->s->c->id)->update(['portale_usa_credito' => true]);
    $x->il('2026-03-01')->emette([1, 2, 3]);
    $x->il('2026-10-01')->incassa([1 => 42725], '2026-04-01', inPiu: 5000);
    $x->risponde($x->il('2026-10-10')->segnala([2]), 'non_serve', 'Non risulta.');
    ImpostazioniCondominio::where('condominio_id', $x->s->c->id)->update(['portale_usa_credito' => false]);
    $nuovo = $x->il('2026-10-12')->segnala([2]);

    expect($nuovo->meta['importo_dichiarato'])->toBe(42725)->and($x->rate()['Rata 3'])->toBe([42725, null, 0, 42725]);
});

it('1244 — «Fatto» sul secondo bonifico aspetta il suo incasso; se un incasso solo li contiene tutti e due, si può chiudere', function () {
    $x = new PalazzoDiSala($this);
    $x->il('2026-03-01')->emette([1, 2, 3]);
    $a = $x->il('2026-10-05')->segnala([2]);
    $b = $x->il('2026-10-06')->segnala([3]);
    $spento = fn () => app(SegnalazioneDelBonifico::class)->fattoSpento($b->fresh());
    $x->il('2026-10-12')->incassa([1 => 42725], '2026-10-04', ['related_task_id' => $a->id]);
    expect($spento())->toBeTrue();
    $x->storna();

    // Sala ha fatto un bonifico solo di € 854,50 per le due rate, e lo studio lo registra dal primo compito.
    $x->il('2026-10-14')->incassa([2 => 42725, 3 => 42725], '2026-10-05', ['related_task_id' => $a->id]);
    expect($spento())->toBeFalse();
});

it('1244 — la rata con una parte già segnalata: l\'agenda dice la stessa cifra di «La mia posizione»', function () {
    [$x, $a] = bgrDueSegnalazioni($this);
    $x->risponde($a, 'non_serve', 'Il bonifico non risulta.');
    expect($x->rate()['Rata 2'])->toBe([42725, null, 30020, 12705]);
    $voce = collect($x->pagina('user.eventi.index', 'sala', ['condominio' => $x->s->c->id, 'filtro' => 'rate'])['voci'])->first(fn ($v) => str_starts_with($v['titolo'], 'Rata 2'));

    expect($voce['importo'])->toBe(12705)->and(str_replace("\u{a0}", ' ', $voce['dettaglio']))->toContain('€ 300,20 già segnalati');
});

it('1244 — i contanti sulla rata segnalata non consumano il bonifico in viaggio: la rata emessa dopo è coperta da quello', function () {
    $x = new PalazzoDiSala($this);
    $x->il('2026-03-01')->emette([1]);
    $x->il('2026-10-10')->segnala([1]);
    $x->il('2026-10-12')->incassa([1 => 42725], '2026-10-12', ['cassa_id' => bgrContanti($x)]);
    $x->il('2026-10-13')->emette([2]);

    expect($x->cifre())->toBe([42725, 0, 42725]);
});

it('1244 — un versamento sulla gestione a parte non consuma il bonifico del palazzo, nemmeno con un\'altra cifra', function () {
    $x = new PalazzoDiSala($this);
    $lavori = bgrLavoriAParte($x, $this);
    $x->il('2026-03-01')->emette([1]);
    bgrNeiLavori($x, $lavori, fn () => $x->emette([1]));
    $x->il('2026-10-10');
    $a = bgrSegnala($x, $this, 'palazzo', 'Rata 1');
    // Un altro versamento paga la rata 1 («No»), poi si emette la 2: il bonifico in viaggio copre quella.
    $x->il('2026-10-12')->incassa([1 => 42725], '2026-10-09', ['altro_versamento_di' => [$a->id]]);
    $x->emette([2]);
    expect(bgrBonifico($x, 'palazzo')['cifra'])->toBe(0);
    bgrNeiLavori($x, $lavori, fn () => $x->il('2026-10-13')->incassa([1 => 11655], '2026-10-10'));

    expect(bgrBonifico($x, 'palazzo')['cifra'])->toBe(0);
});

it('1244 — un incasso solo per due segnalazioni, con «Sì» alla prima: anche la seconda è arrivata, e la rata emessa dopo si chiede', function () {
    $x = new PalazzoDiSala($this);
    $x->il('2026-03-01')->emette([1, 2]);
    $a = $x->il('2026-10-10')->segnala([1]);
    $b = $x->segnala([2]);
    $x->il('2026-10-12')->incassa([1 => 42725, 2 => 42725], '2026-10-10', ['related_task_id' => $a->id]);
    $x->il('2026-10-13')->emette([3]);

    expect($b->fresh()->is_completed)->toBeFalse()->and($x->cifre())->toBe([42725, 42725, 0]);
});

it('1244 — l\'incasso che chiude una segnalazione ed è più grande non consuma l\'altro bonifico in viaggio', function () {
    $x = new PalazzoDiSala($this);
    $x->il('2026-03-01')->emette([1, 2, 3]);
    $a = $x->il('2026-10-10')->segnala([1]);
    $x->segnala([2]);
    // € 100,00 in più del primo bonifico, sulla rata 3: il secondo è ancora tutto in viaggio.
    $x->il('2026-10-12')->incassa([1 => 42725, 3 => 10000], '2026-10-10', ['related_task_id' => $a->id]);

    expect($x->cifre())->toBe([75450, 32725, 42725]);
});
