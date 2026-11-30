<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Un capitolo di spesa con una voce di entrata sotto. Il caso: capitolo «Servizi» (spesa) con le voci «Spese generali» (spesa) e «Affitto antenna»
 * (entrata, € 300,00 incassati da terzi). Il riepilogo per competenza teneva delle somme delle voci solo le colonne del capitolo: l'incassato della
 * voce di entrata spariva, e il controllo dei costi non tornava. Le voci già create si leggono in una riga loro fra le entrate («Servizi — entrate»);
 * le nuove il modulo le rifiuta.
 */

use App\Models\Gestionale\Conto;
use App\Services\Gestionale\BloccoDellaVoce;
use App\Services\Gestionale\RiepilogoPerCompetenza;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/RendicontoViaRomaScenario.php';
require_once __DIR__.'/Beta52VoceEntrataScenari.php';

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-07 10:00', 'Europe/Rome'));
});

/** Il capitolo «Servizi» con sotto la spesa e l'entrata dello scenario, come lo lasciavano le versioni di prima; l'incasso dell'antenna dalla rotta. */
function b15cmScenario($test): array
{
    $s = be52Scenario($test);
    app(\App\Actions\Cassa\RegistraAperturaCassaAction::class)->execute($s['cassa']->fresh());
    $s['servizi'] = Conto::create(['piano_conto_id' => $s['pc']->id, 'nome' => 'Servizi', 'tipo' => 'spesa', 'importo' => 0, 'is_capitolo' => true]);
    DB::table('conti')->whereIn('id', [$s['spesa']->id, $s['entrata']->id])->update(['parent_id' => $s['servizi']->id]);
    $test->actingAs($test->user)->post(route('admin.gestionale.incassi-da-terzi.store', [$s['c']]), [
        'esercizio_id' => $s['e']->id, 'conto_id' => $s['entrata']->id, 'cassa_id' => $s['cassa']->id, 'data_operazione' => '2026-02-15',
        'importo' => 300.00, 'anagrafica_id' => null, 'causale' => 'Rimborso dell\'assicurazione',
    ])->assertSessionHasNoErrors()->assertRedirect();

    return $s;
}

it('l\'incasso di € 300,00 della voce di entrata sotto un capitolo di spesa sta fra le entrate, nella riga «Servizi — entrate», e il controllo dei costi torna', function () {
    $s = b15cmScenario($this);
    $r = app(RiepilogoPerCompetenza::class)->perEsercizio($s['c'], $s['e']);
    $b = $r['blocchi'][0];

    $misto = collect($b['entrate'])->firstWhere('nome', 'Servizi — entrate');
    expect($misto)->not->toBeNull()
        ->and($misto['tipo'])->toBe('entrata')
        ->and($misto['incassato'])->toBe(30000)
        ->and(collect($misto['voci'])->pluck('nome')->all())->toBe(['Affitto antenna'])
        ->and($b['totale_entrate']['incassato'])->toBe(30000);

    // Il capitolo di spesa tiene le sue voci di spesa, senza l'entrata.
    $capitolo = collect($b['spese'])->firstWhere('voce_id', $s['servizi']->id);
    expect(collect($capitolo['voci'])->pluck('nome')->all())->toBe(['Spese generali'])
        ->and($r['riconciliazione']['differenza'])->toBe(0);

    // La stampa dice la riga e la cifra.
    $html = view('pdf.gestionale.rendiconto_riepilogo', ['condominio' => $s['c'], 'esercizio' => $s['e'], 'riepilogo' => $r, 'dettaglio' => false])->render();
    expect(vrmTesto($html))->toContain('Servizi — entrate')->toContain('€ 300,00');
});

it('la voce di entrata nuova sotto un capitolo di spesa è rifiutata dal modulo; sotto un capitolo di entrata passa', function () {
    $s = be52Scenario($this);
    $servizi = Conto::create(['piano_conto_id' => $s['pc']->id, 'nome' => 'Servizi', 'tipo' => 'spesa', 'importo' => 0, 'is_capitolo' => true]);
    $proventi = Conto::create(['piano_conto_id' => $s['pc']->id, 'nome' => 'Proventi', 'tipo' => 'entrata', 'importo' => 0, 'is_capitolo' => true]);
    $dati = fn (int $padre, string $tipo, string $nome) => [
        'nome' => $nome, 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => $tipo, 'importo' => '0,00', 'descrizione' => '', 'note' => '',
        'parent_id' => $padre, 'tabella_millesimale_id' => $s['tabella']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0,
        'isCapitolo' => false, 'isSottoConto' => true, 'richiedeGiaVersato' => false,
    ];
    $rotta = route('admin.gestionale.esercizi.piani-conti.conti.store', [$s['c'], $s['e'], $s['pc']]);

    $this->actingAs($this->user)->post($rotta, $dati($servizi->id, 'entrata', 'Rimborso assicurazione'))
        ->assertSessionHasErrors(['tipo' => BloccoDellaVoce::rifiutoDelTipoSottoIlCapitolo('entrata', 'Servizi', true)]);
    expect(BloccoDellaVoce::rifiutoDelTipoSottoIlCapitolo('entrata', 'Servizi', true))
        ->toBe('Una voce di entrata va sotto un capitolo di entrata, e «Servizi» è un capitolo di spesa: cambia il tipo del capitolo in «Entrata» con «Modifica» dalla sua scheda, o crea la voce fuori dal capitolo.')
        ->and(Conto::where('nome', 'Rimborso assicurazione')->exists())->toBeFalse();

    $this->actingAs($this->user)->post($rotta, $dati($proventi->id, 'entrata', 'Rimborso assicurazione'))->assertSessionHasNoErrors();
    // «Proventi» ha ora una voce di entrata: cambiarne il tipo la lascerebbe sotto un capitolo di spesa, e la frase dice solo la strada che passa.
    $this->actingAs($this->user)->post($rotta, $dati($proventi->id, 'spesa', 'Spese della pratica'))
        ->assertSessionHasErrors(['tipo' => 'Una voce di spesa va sotto un capitolo di spesa, e «Proventi» è un capitolo di entrata: crea la voce fuori dal capitolo.']);
});

/** Il capitolo dalla sua scheda: «Modifica», il tipo dato, il resto com'è. */
function b15cmTipoDelCapitolo($test, array $s, Conto $capitolo, string $tipo)
{
    return $test->actingAs($test->user)->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$s['c'], $s['e'], $s['pc'], $capitolo]), [
        'nome' => $capitolo->nome, 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => $tipo, 'importo' => null, 'descrizione' => '', 'note' => '',
        'parent_id' => null, 'tabella_millesimale_id' => null, 'percentuale_proprietario' => null, 'percentuale_inquilino' => null, 'percentuale_usufruttuario' => null,
        'isCapitolo' => true, 'isSottoConto' => false, 'richiedeGiaVersato' => false,
    ]);
}

it('le strade che la frase nomina passano: il capitolo vuoto nato «Spesa» si porta a «Entrata» anche con un piano approvato che non lo tiene, e la voce fuori dal capitolo si crea', function () {
    $s = be52Scenario($this);
    $piano = be52PianoDallaRotta($this, $s);
    DB::table('piani_rate')->where('id', $piano->id)->update(['stato' => 'approvato']);
    // Nato dopo il piano, come un capitolo importato tutto «Spesa»: il piano non lo tiene.
    $proventi = Conto::create(['piano_conto_id' => $s['pc']->id, 'nome' => 'Proventi', 'tipo' => 'spesa', 'importo' => 0, 'is_capitolo' => true]);
    $dati = fn (?int $padre, string $nome) => [
        'nome' => $nome, 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'entrata', 'importo' => '0,00', 'descrizione' => '', 'note' => '',
        'parent_id' => $padre, 'tabella_millesimale_id' => $s['tabella']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0,
        'isCapitolo' => false, 'isSottoConto' => $padre !== null, 'richiedeGiaVersato' => false,
    ];
    $rotta = route('admin.gestionale.esercizi.piani-conti.conti.store', [$s['c'], $s['e'], $s['pc']]);

    $this->actingAs($this->user)->post($rotta, $dati($proventi->id, 'Canone del ripetitore'))
        ->assertSessionHasErrors(['tipo' => BloccoDellaVoce::rifiutoDelTipoSottoIlCapitolo('entrata', 'Proventi', true)]);

    // La seconda strada: la voce fuori dal capitolo.
    $this->actingAs($this->user)->post($rotta, $dati(null, 'Contributo comunale'))->assertSessionHasNoErrors();
    expect(Conto::where('piano_conto_id', $s['pc']->id)->where('nome', 'Contributo comunale')->value('parent_id'))->toBeNull();

    // La prima: il tipo del capitolo, poi la voce sotto di lui.
    b15cmTipoDelCapitolo($this, $s, $proventi, 'entrata')->assertSessionHasNoErrors()->assertRedirect();
    expect($proventi->fresh()->tipo)->toBe('entrata');
    $this->actingAs($this->user)->post($rotta, $dati($proventi->id, 'Canone del ripetitore'))->assertSessionHasNoErrors();
    expect(Conto::where('piano_conto_id', $s['pc']->id)->where('nome', 'Canone del ripetitore')->value('parent_id'))->toBe($proventi->id);
});

it('la frase non nomina il tipo del capitolo quando non si cambia: un piano approvato tiene il capitolo, o il capitolo ha voci del suo tipo', function () {
    $s = be52Scenario($this);
    $dati = fn (int $padre) => [
        'nome' => 'Affitto antenna', 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'entrata', 'importo' => '0,00', 'descrizione' => '', 'note' => '',
        'parent_id' => $padre, 'tabella_millesimale_id' => $s['tabella']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0,
        'isCapitolo' => false, 'isSottoConto' => true, 'richiedeGiaVersato' => false,
    ];
    $rotta = route('admin.gestionale.esercizi.piani-conti.conti.store', [$s['c'], $s['e'], $s['pc']]);
    $soloFuori = 'Una voce di entrata va sotto un capitolo di entrata, e «Proventi» è un capitolo di spesa: crea la voce fuori dal capitolo.';

    // Con una voce di spesa sotto (come le voci che l'importazione scrive tutte «Spesa»): il cambio la lascerebbe sotto un capitolo di entrata.
    $proventi = Conto::create(['piano_conto_id' => $s['pc']->id, 'nome' => 'Proventi', 'tipo' => 'spesa', 'importo' => 0, 'is_capitolo' => true]);
    DB::table('conti')->where('id', $s['spesa']->id)->update(['parent_id' => $proventi->id]);
    $this->actingAs($this->user)->post($rotta, $dati($proventi->id))->assertSessionHasErrors(['tipo' => $soloFuori]);

    // Tenuto da un piano approvato: il tipo non si cambia (lo dice il rifiuto della modifica), e il capitolo non prende voci nuove (lo dice `parent_id`).
    DB::table('conti')->where('id', $s['spesa']->id)->update(['parent_id' => null]);
    $piano = be52PianoDallaRotta($this, $s);
    DB::table('piani_rate')->where('id', $piano->id)->update(['stato' => 'approvato']);
    expect(Conto::pianiCheBloccanoLaVoce([(int) $proventi->id])[(int) $proventi->id] ?? [])->not->toBe([]);
    $this->actingAs($this->user)->post($rotta, $dati($proventi->id))->assertSessionHasErrors(['tipo' => $soloFuori, 'parent_id']);
    b15cmTipoDelCapitolo($this, $s, $proventi, 'entrata')->assertSessionHasErrors();
    expect($proventi->fresh()->tipo)->toBe('spesa');
});

it('la modifica resta com\'era: una voce di entrata portata sotto un capitolo di spesa passa, e il riepilogo la legge fra le entrate', function () {
    // Il cambio del tipo e il padre sono la strada delle spese scritte con il meno (le prove delle spese negative la percorrono): la modifica
    // non si rifiuta, e la cifra non sparisce più perché il riepilogo legge la voce nella riga «Servizi — entrate».
    $s = b15cmScenario($this);
    DB::table('conti')->where('id', $s['entrata']->id)->update(['parent_id' => null]);
    $this->actingAs($this->user)->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$s['c'], $s['e'], $s['pc'], $s['entrata']]), [
        'nome' => 'Affitto antenna', 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'entrata', 'importo' => '240,00', 'descrizione' => '', 'note' => '',
        'parent_id' => $s['servizi']->id, 'tabella_millesimale_id' => $s['tabella']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0,
        'isCapitolo' => false, 'isSottoConto' => true, 'richiedeGiaVersato' => false,
    ])->assertSessionHasNoErrors();

    $r = app(RiepilogoPerCompetenza::class)->perEsercizio($s['c'], $s['e']);
    expect(collect($r['blocchi'][0]['entrate'])->firstWhere('nome', 'Servizi — entrate')['incassato'] ?? null)->toBe(30000);
});

/** Un capitolo con le voci date sotto (nome => tipo), nel piano dei conti dello scenario. */
function t4v_capitolo(array $s, string $nome, string $tipo, array $voci): Conto
{
    $capitolo = Conto::create(['piano_conto_id' => $s['pc']->id, 'nome' => $nome, 'tipo' => $tipo, 'importo' => 0, 'is_capitolo' => true]);
    foreach ($voci as $voce => $delTipo) {
        Conto::create(['piano_conto_id' => $s['pc']->id, 'parent_id' => $capitolo->id, 'nome' => $voce, 'tipo' => $delTipo, 'importo' => 60000, 'is_capitolo' => false]);
    }

    return $capitolo;
}

it('il capitolo di spesa con voci di spesa sotto non si porta a «Entrata»: la frase nomina le voci e il capitolo resta di spesa', function () {
    $s = be52Scenario($this);
    $manutenzione = t4v_capitolo($s, 'Manutenzione', 'spesa', ['Ascensore' => 'spesa', 'Caldaia' => 'spesa']);

    b15cmTipoDelCapitolo($this, $s, $manutenzione, 'entrata')->assertSessionHasErrors(['tipo' => '«Manutenzione» non può diventare «Entrata»: sotto ci sono voci di spesa (Ascensore, Caldaia). '
        .'Spostale prima fuori dal capitolo, poi cambia il tipo.']);

    expect($manutenzione->fresh()->tipo)->toBe('spesa')
        ->and(Conto::where('parent_id', $manutenzione->id)->pluck('tipo')->all())->toBe(['spesa', 'spesa']);
});

it('un capitolo con una sola voce del suo tipo lo dice al singolare; vale anche per il capitolo di entrata con voci di entrata', function () {
    $s = be52Scenario($this);
    $proventi = t4v_capitolo($s, 'Proventi', 'entrata', ['Affitto locale' => 'entrata']);

    b15cmTipoDelCapitolo($this, $s, $proventi, 'spesa')->assertSessionHasErrors(['tipo' => '«Proventi» non può diventare «Spesa (uscita)»: sotto c\'è una voce di entrata (Affitto locale). '
        .'Spostala prima fuori dal capitolo, poi cambia il tipo.']);

    expect($proventi->fresh()->tipo)->toBe('entrata');
});

it('il capitolo senza voci del suo tipo si porta all\'altro: vuoto, o con voci già dell\'altro tipo (quello al contrario si riporta a «Spesa»)', function () {
    $s = be52Scenario($this);
    $alContrario = t4v_capitolo($s, 'Manutenzione', 'entrata', ['Ascensore' => 'spesa', 'Caldaia' => 'spesa']);
    $soloEntrate = t4v_capitolo($s, 'Servizi', 'spesa', ['Antenna' => 'entrata']);

    b15cmTipoDelCapitolo($this, $s, $alContrario, 'spesa')->assertSessionHasNoErrors()->assertRedirect();
    b15cmTipoDelCapitolo($this, $s, $soloEntrate, 'entrata')->assertSessionHasNoErrors()->assertRedirect();

    expect($alContrario->fresh()->tipo)->toBe('spesa')->and($soloEntrate->fresh()->tipo)->toBe('entrata');
});

it('il capitolo di entrata con voci dei due tipi non si porta a «Spesa» finché ha le voci di entrata; spostate quelle, passa', function () {
    $s = be52Scenario($this);
    $misto = t4v_capitolo($s, 'Manutenzione', 'entrata', ['Ascensore' => 'spesa', 'Antenna' => 'entrata']);

    b15cmTipoDelCapitolo($this, $s, $misto, 'spesa')->assertSessionHasErrors(['tipo']);
    expect($misto->fresh()->tipo)->toBe('entrata');

    // La strada che la frase dice: la voce di entrata fuori dal capitolo, poi il tipo.
    DB::table('conti')->where('parent_id', $misto->id)->where('tipo', 'entrata')->update(['parent_id' => null]);
    b15cmTipoDelCapitolo($this, $s, $misto, 'spesa')->assertSessionHasNoErrors();
    expect($misto->fresh()->tipo)->toBe('spesa');
});

it('il capitolo che un piano approvato tiene dice la bozza, come prima, non le voci da spostare', function () {
    $s = be52Scenario($this);
    // Il piano nasce prima del capitolo, che poi riceve la riga a mano: le voci senza tabella fermerebbero la generazione.
    $piano = be52PianoDallaRotta($this, $s);
    DB::table('piani_rate')->where('id', $piano->id)->update(['stato' => 'approvato']);
    $manutenzione = t4v_capitolo($s, 'Manutenzione', 'spesa', ['Ascensore' => 'spesa']);
    DB::table('piano_rate_capitoli')->updateOrInsert(['piano_rate_id' => $piano->id, 'conto_id' => $manutenzione->id], ['importo' => null, 'created_at' => now(), 'updated_at' => now()]);

    b15cmTipoDelCapitolo($this, $s, $manutenzione, 'entrata')->assertSessionHasErrors(['tipo']);

    $frase = session('errors')->getBag('default')->first('tipo');
    expect($frase)->toContain('bozza')->not->toContain('Spostale prima')->and($manutenzione->fresh()->tipo)->toBe('spesa');
});

it('il messaggio di riuscita dice «capitolo» o «voce», non «voce di spesa» per un\'entrata', function () {
    $s = be52Scenario($this);
    $vuoto = Conto::create(['piano_conto_id' => $s['pc']->id, 'nome' => 'Proventi', 'tipo' => 'spesa', 'importo' => 0, 'is_capitolo' => true]);

    b15cmTipoDelCapitolo($this, $s, $vuoto, 'entrata')->assertSessionHasNoErrors();
    expect(session('message')['message'] ?? null)->toBe('Il capitolo è stato aggiornato con successo.');

    $this->actingAs($this->user)->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$s['c'], $s['e'], $s['pc'], $s['entrata']]), [
        'nome' => 'Affitto antenna', 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'entrata', 'importo' => '240,00', 'descrizione' => '', 'note' => '',
        'parent_id' => null, 'tabella_millesimale_id' => $s['tabella']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0,
        'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false,
    ])->assertSessionHasNoErrors();
    expect(session('message')['message'] ?? null)->toBe('La voce è stata aggiornata con successo.');
});

it('la pagina del piano dei conti porta il capitolo di entrata con le sue voci di spesa e il loro tipo', function () {
    $s = be52Scenario($this);
    $alContrario = t4v_capitolo($s, 'Manutenzione', 'entrata', ['Ascensore' => 'spesa']);

    $conti = collect($this->actingAs($this->user)->get(route('admin.gestionale.esercizi.piani-conti.show', [$s['c'], $s['e'], $s['pc']]))
        ->assertOk()->viewData('page')['props']['conti']);

    $capitolo = collect(is_array($conti->first()) && array_key_exists('data', $conti->toArray()) ? $conti['data'] : $conti->all())->firstWhere('id', $alContrario->id);
    expect($capitolo['tipo'])->toBe('entrata')->and(collect($capitolo['sottoconti'])->pluck('tipo')->all())->toBe(['spesa']);
});
