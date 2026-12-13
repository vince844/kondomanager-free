<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, Coda 1014 (decisione 1264 (2)): lo sforo di una spesa ordinaria oltre il preventivo ha una strada sua, distinta dai lavori urgenti.
 *
 * Il caso: «Pulizia scale», preventivo € 2.400,00, la fattura porta la voce a € 2.520,00 (sforo € 120,00). Con la strada «si approva con il rendiconto» e
 * la nota «aumento ISTAT» la fattura resta `approvata` con `override_budget.strada = rendiconto`, nessun compito nello scadenzario (né la convocazione a 7
 * giorni né la ratifica a 30), si può pagare, non entra fra le proposte di ratifica dell'ordine del giorno, e il registro dice la strada. Lo stesso sforo come
 * lavori urgenti senza motivazione è rifiutato; con la motivazione nascono i due compiti, come prima. La motivazione dei lavori urgenti resta obbligatoria
 * anche senza `strada` (le chiamate di prima). La strada ordinaria è solo di una fattura corrente.
 *
 * Che cosa non copre: la finestra a video (`ModalOverrideBudgetStrade.test.ts`); le righe che informano prima di «Approva il …» (tappa 4).
 */

use App\Events\Gestionale\FatturaRegistrata;
use App\Listeners\Gestionale\SyncScadenziarioWithFattura;
use App\Models\CategoriaEvento;
use App\Models\Evento;
use App\Models\Gestionale\FatturaPassiva;
use App\Services\Assemblee\ProposteDellOrdineDelGiorno;
use App\Services\Assemblee\RatificaDelloSforo;
use App\Services\Gestionale\FatturaPassivaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    Event::fake([FatturaRegistrata::class]);
    CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'prova']);
});

/** Il condominio con la voce «Pulizia scale» a € 2.400,00 di preventivo. */
function c1014Scena($test): array
{
    $s = be52Condominio();
    be52Unita($s, 'A', 'ugo', $s['tabella'], 500.0);
    be52Unita($s, 'C', 'bice', $s['tabella'], 500.0);
    $s['pc'] = \App\Models\Gestionale\PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $s['g']->id, 'nome' => 'Piano dei conti']);
    $s['pulizia'] = be52Voce($test, $s, $s['pc'], 'Pulizia scale', 'spesa', '2.400,00');
    $s['fornitore'] = be52Fornitore();

    return $s;
}

/** La fattura che porta la voce a € 2.520,00: sforo di € 120,00 (12000 centesimi), con la giustificazione data. */
function c1014Registra($test, array $s, ?array $override, string $num = 'FT-1014')
{
    return $test->actingAs($test->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $s['fornitore'], $s['pulizia']->id, 2520.00, [
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => $override],
    ], $num));
}

const C1014_ORDINARIO = ['strada' => 'rendiconto', 'motivazione' => 'aumento ISTAT', 'importo_sforo' => 12000, 'budget_residuo_al_momento' => -12000,
    'timestamp' => '2026-03-10T10:00:00Z', 'strategia_rientro' => 'conguaglio_fine_anno'];

it('pulizia scale: la strada ordinaria con la nota resta approvata, senza compiti, si paga, non è una proposta di ratifica, il registro dice la strada', function () {
    $s = c1014Scena($this);

    c1014Registra($this, $s, C1014_ORDINARIO)->assertSessionHasNoErrors();

    $f = FatturaPassiva::where('condominio_id', $s['c']->id)->sole();
    expect($f->stato_approvazione)->toBe('approvata')
        ->and($f->totale_documento)->toBe(252000)
        ->and($f->dati_extra['override_budget']['strada'])->toBe('rendiconto')
        ->and($f->dati_extra['override_budget']['importo_sforo'])->toBe(12000)
        ->and($f->dati_extra['override_budget']['motivazione'])->toBe('aumento ISTAT')
        ->and($f->dati_extra['override_budget']['strategia_rientro'])->toBe('conguaglio_fine_anno')
        ->and($f->eSforoOrdinario())->toBeTrue();

    // Nessun compito: né la convocazione a 7 giorni né la ratifica a 30.
    (new SyncScadenziarioWithFattura())->handle(new FatturaRegistrata($f, $this->user->id));
    expect(Evento::where('meta->type', 'convocazione_urgenza')->count())->toBe(0)
        ->and(Evento::where('meta->type', 'ratifica_sforo')->count())->toBe(0);

    // Si paga come una spesa ordinaria: nell'elenco dei pagamenti è approvata, e nessuna ratifica la aspetta.
    expect(FatturaPassiva::where('stato_approvazione', 'approvata')->whereKey($f->id)->exists())->toBeTrue()
        ->and(RatificaDelloSforo::aspettaLaRatifica($f))->toBeFalse()
        ->and(RatificaDelloSforo::daRatificare($s['c']))->toHaveCount(0)
        ->and(\App\Http\Controllers\Assemblee\RatificaPerLePagine::perLaRiga($f, []))->toMatchArray(['aspetta_la_ratifica' => false, 'ratifica' => null, 'oltre_il_preventivo' => true]);

    // Il registro dice quale strada è stata scelta.
    $riga = DB::table('registro_modifiche')->where('oggetto_tipo', 'fattura_passiva')->where('oggetto_id', $f->id)->orderBy('id')->first();
    expect($riga->riepilogo)->toBe('Registrata, € 2.520,00, oltre il preventivo: spesa ordinaria, si approva con il rendiconto');

    // Il metodo di lettura per la tappa 4: gli sfori ordinari dell'esercizio.
    expect(FatturaPassiva::sforiOrdinariDellEsercizio($s['e']->id)->pluck('id')->all())->toBe([$f->id]);
});

it('la strada ordinaria senza nota è accettata, e la strategia è sempre l\'attesa del conguaglio, senza fondo', function () {
    $s = c1014Scena($this);

    c1014Registra($this, $s, ['strada' => 'rendiconto', 'importo_sforo' => 12000, 'strategia_rientro' => 'rata_integrativa', 'fondo_patrimoniale_id' => null, 'motivazione' => ''])
        ->assertSessionHasNoErrors();

    $f = FatturaPassiva::where('condominio_id', $s['c']->id)->sole();
    expect($f->stato_approvazione)->toBe('approvata')
        ->and($f->dati_extra['override_budget']['strategia_rientro'])->toBe('conguaglio_fine_anno')
        ->and($f->dati_extra['override_budget']['motivazione'])->toBe('');
});

it('lo stesso sforo come lavori urgenti, senza motivazione, è rifiutato', function () {
    $s = c1014Scena($this);

    c1014Registra($this, $s, ['importo_sforo' => 12000, 'strategia_rientro' => 'conguaglio_fine_anno', 'motivazione' => ''])
        ->assertSessionHasErrors('dati_extra.override_budget.motivazione');
    c1014Registra($this, $s, ['strada' => 'urgente', 'importo_sforo' => 12000, 'strategia_rientro' => 'conguaglio_fine_anno', 'motivazione' => 'corto'], 'FT-2')
        ->assertSessionHasErrors('dati_extra.override_budget.motivazione');

    expect(FatturaPassiva::where('condominio_id', $s['c']->id)->count())->toBe(0);
});

it('lavori urgenti con la motivazione: sforo motivato, i due compiti come oggi, in attesa di ratifica, nessuna chiave «strada»', function () {
    $s = c1014Scena($this);

    c1014Registra($this, $s, ['strada' => 'urgente', 'motivazione' => 'Rottura improvvisa della colonna di scarico', 'importo_sforo' => 12000,
        'strategia_rientro' => 'conguaglio_fine_anno'])->assertSessionHasNoErrors();

    $f = FatturaPassiva::where('condominio_id', $s['c']->id)->sole();
    expect($f->stato_approvazione)->toBe('sforo_motivato')
        ->and($f->eSforoOrdinario())->toBeFalse()
        ->and($f->dati_extra['override_budget'])->not->toHaveKey('strada');

    (new SyncScadenziarioWithFattura())->handle(new FatturaRegistrata($f, $this->user->id));
    expect(Evento::where('meta->type', 'convocazione_urgenza')->count())->toBe(1)
        ->and(Evento::where('meta->type', 'ratifica_sforo')->count())->toBe(1)
        ->and(RatificaDelloSforo::aspettaLaRatifica($f))->toBeTrue();

    $riga = DB::table('registro_modifiche')->where('oggetto_tipo', 'fattura_passiva')->where('oggetto_id', $f->id)->orderBy('id')->first();
    expect($riga->riepilogo)->toBe('Registrata, € 2.520,00, oltre il preventivo: lavori urgenti (art. 1135 c.c.)');
});

it('una chiamata di prima, senza «strada», resta dei lavori urgenti', function () {
    $s = c1014Scena($this);

    c1014Registra($this, $s, ['motivazione' => 'Intervento urgente non prorogabile', 'importo_sforo' => 12000, 'strategia_rientro' => 'conguaglio_fine_anno'])
        ->assertSessionHasNoErrors();

    expect(FatturaPassiva::where('condominio_id', $s['c']->id)->sole()->stato_approvazione)->toBe('sforo_motivato');
});

it('una strada che non esiste è rifiutata; la strada ordinaria non è di una pregressa né di una nota di credito', function () {
    $s = c1014Scena($this);

    c1014Registra($this, $s, ['strada' => 'altro', 'motivazione' => 'aumento ISTAT', 'importo_sforo' => 12000, 'strategia_rientro' => 'conguaglio_fine_anno'])
        ->assertSessionHasErrors('dati_extra.override_budget.strada');

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $s['fornitore'], $s['pulizia']->id, 2520.00, [
        'tipo_documento' => 'nota_credito', 'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => C1014_ORDINARIO],
    ], 'NC-1'))->assertSessionHasErrors('dati_extra.override_budget.strada');

    expect(FatturaPassiva::where('condominio_id', $s['c']->id)->count())->toBe(0);
});

it('lo sforo ordinario non entra nelle proposte dell\'ordine del giorno, e quello urgente sì', function () {
    $s = c1014Scena($this);
    c1014Registra($this, $s, C1014_ORDINARIO, 'FT-O')->assertSessionHasNoErrors();
    $ord = FatturaPassiva::where('numero_documento', 'FT-O')->sole();

    $punti = (new ReflectionMethod(ProposteDellOrdineDelGiorno::class, 'dalProgramma'))->invoke(null, $s['c']);
    expect(collect($punti)->pluck('oggetti')->flatten(1)->filter(fn ($o) => ($o['id'] ?? null) === $ord->id)->count())->toBe(0);

    c1014Registra($this, $s, ['motivazione' => 'Intervento urgente non prorogabile', 'importo_sforo' => 12000, 'strategia_rientro' => 'conguaglio_fine_anno'], 'FT-U')
        ->assertSessionHasNoErrors();
    $punti = (new ReflectionMethod(ProposteDellOrdineDelGiorno::class, 'dalProgramma'))->invoke(null, $s['c']);
    expect(count($punti))->toBe(1);
});

it('la fattura con lo sforo ordinario non si modifica: si storna, come quella con lo sforo urgente', function () {
    $s = c1014Scena($this);
    c1014Registra($this, $s, C1014_ORDINARIO)->assertSessionHasNoErrors();
    $f = FatturaPassiva::where('condominio_id', $s['c']->id)->sole();

    expect((new FatturaPassivaService())->motivoBloccoModifica($f->fresh()))->toContain('oltre il preventivo');
});

it('la copertura virtuale delle voci conta lo sforo ordinario, come quello motivato, e non una fattura senza sforo', function () {
    $s = c1014Scena($this);
    c1014Registra($this, $s, C1014_ORDINARIO, 'FT-O')->assertSessionHasNoErrors();
    c1014Registra($this, $s, null, 'FT-N')->assertSessionHasNoErrors();

    $ids = DB::table('righe_fattura')->join('fatture_passive', 'fatture_passive.id', '=', 'righe_fattura.fattura_passiva_id')
        ->where(FatturaPassiva::condizioneSforoPerLaCopertura())->pluck('fatture_passive.numero_documento')->all();

    expect($ids)->toBe(['FT-O']);
});

/*
 * Rilievo A1 dello scettico della tappa 2 (deciso da chi coordina: in tutti e due i rami, l'ordinario e l'urgente). Lo storno mette solo
 * `stato_pagamento = stornata`: le righe dell'originale restano con la voce e la fattura registrata di nuovo ne porta altre. Una stornata non è uno sforo.
 */

/** Una fattura di `$euro` sulla voce «Pulizia scale» con la giustificazione data. */
function c1014Fattura($test, array $s, float $euro, ?array $override, string $num)
{
    return $test->actingAs($test->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $s['fornitore'], $s['pulizia']->id, $euro, [
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => $override],
    ], $num));
}

it('A1: FT-12 da € 600,00 stornata e FT-12bis da € 650,00 — una sola fattura fra gli sfori, e il piano nuovo chiede € 1.200,00 (il resto del preventivo)', function (string $strada) {
    $s = c1014Scena($this);
    // Il primo piano del semestre: € 1.200,00 sulla voce.
    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id,
        'nome' => 'Primo semestre', 'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 1]);
    $piano->capitoli()->attach($s['pulizia']->id, ['importo' => 120000]);

    $giustifica = fn (int $sforo) => $strada === 'rendiconto'
        ? ['strada' => 'rendiconto', 'motivazione' => 'aumento ISTAT', 'importo_sforo' => $sforo, 'strategia_rientro' => 'conguaglio_fine_anno']
        : ['motivazione' => 'Perdita improvvisa dalla colonna', 'importo_sforo' => $sforo, 'strategia_rientro' => 'conguaglio_fine_anno'];

    c1014Fattura($this, $s, 1920.00, null, 'FT-0')->assertSessionHasNoErrors();
    c1014Fattura($this, $s, 600.00, $giustifica(12000), 'FT-12')->assertSessionHasNoErrors();
    $ft12 = FatturaPassiva::where('numero_documento', 'FT-12')->sole();
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.storno', [$s['c']->id, $ft12->id]))->assertSessionHasNoErrors();
    c1014Fattura($this, $s, 650.00, $giustifica(17000), 'FT-12bis')->assertSessionHasNoErrors();
    expect($ft12->fresh()->stato_pagamento->value)->toBe('stornata');

    // La copertura virtuale della voce conta la sola FT-12bis: la stornata non è uno sforo.
    $righeInSforo = DB::table('righe_fattura')->join('fatture_passive', 'fatture_passive.id', '=', 'righe_fattura.fattura_passiva_id')
        ->where('righe_fattura.conto_id', $s['pulizia']->id)->where(FatturaPassiva::condizioneSforoPerLaCopertura())->pluck('fatture_passive.numero_documento')->all();
    expect($righeInSforo)->toBe(['FT-12bis']);

    // Il piano nuovo chiede € 1.200,00: speso € 2.570,00, piano € 1.200,00, e la copertura virtuale conta solo la parte oltre il preventivo di € 2.400,00,
    // cioè € 170,00 (rilievo A3 dello scettico, deciso da chi coordina). Prima contava la riga intera (€ 650,00) e il piano chiedeva € 720,00: € 480,00 di
    // spesa preventivata restavano senza nessuno che li chiedesse. Con la stornata contata due volte sarebbe stato € 120,00.
    $voce = collect($this->actingAs($this->user)->getJson(route('admin.gestionale.fetch-capitoli-gestione', ['condominio' => $s['c']->id, 'gestione_id' => $s['g']->id,
        'esercizio_id' => $s['e']->id]))->assertOk()->json())->firstWhere('id', $s['pulizia']->id);
    expect($voce['speso_reale'])->toEqual(2570)->and($voce['residuo'])->toEqual(1200);

    // Per lo sforo ordinario, la lettura per la tappa 4 dà una fattura sola.
    if ($strada === 'rendiconto') {
        expect(FatturaPassiva::sforiOrdinariDellEsercizio($s['e']->id)->pluck('numero_documento')->all())->toBe(['FT-12bis']);
    }
})->with(['spesa ordinaria («rendiconto»)' => ['rendiconto'], 'lavori urgenti' => ['urgente']]);

it('A1: due fatture urgenti vive e una stornata — la copertura conta le due vive, mai la stornata (il ramo dell\'urgente, difetto che c\'era già)', function () {
    $s = c1014Scena($this);
    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id,
        'nome' => 'Primo semestre', 'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 1]);
    $piano->capitoli()->attach($s['pulizia']->id, ['importo' => 120000]);
    $urgente = fn (int $sforo) => ['motivazione' => 'Perdita improvvisa dalla colonna', 'importo_sforo' => $sforo, 'strategia_rientro' => 'conguaglio_fine_anno'];

    c1014Fattura($this, $s, 1920.00, null, 'FT-0')->assertSessionHasNoErrors();
    c1014Fattura($this, $s, 600.00, $urgente(12000), 'FT-U1')->assertSessionHasNoErrors();
    $u1 = FatturaPassiva::where('numero_documento', 'FT-U1')->sole();
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.storno', [$s['c']->id, $u1->id]))->assertSessionHasNoErrors();
    c1014Fattura($this, $s, 400.00, $urgente(0), 'FT-U2')->assertSessionHasNoErrors();
    c1014Fattura($this, $s, 250.00, $urgente(0), 'FT-U3')->assertSessionHasNoErrors();

    $numeri = DB::table('righe_fattura')->join('fatture_passive', 'fatture_passive.id', '=', 'righe_fattura.fattura_passiva_id')
        ->where(FatturaPassiva::condizioneSforoPerLaCopertura())->orderBy('fatture_passive.id')->pluck('fatture_passive.numero_documento')->all();
    expect($numeri)->toBe(['FT-U2', 'FT-U3']);

    // Speso € 1.920,00 + € 650,00 = € 2.570,00; piano € 1.200,00; copertura virtuale € 170,00 (la sola parte oltre il preventivo, rilievo A3): il piano
    // nuovo chiede € 1.200,00, il resto del preventivo (prima € 720,00).
    $voce = collect($this->actingAs($this->user)->getJson(route('admin.gestionale.fetch-capitoli-gestione', ['condominio' => $s['c']->id, 'gestione_id' => $s['g']->id,
        'esercizio_id' => $s['e']->id]))->assertOk()->json())->firstWhere('id', $s['pulizia']->id);
    expect($voce['residuo'])->toEqual(1200);
});

it('B5: lo stato scelto a mano «contestata» con la strada ordinaria non si scrive nel registro come «si approva con il rendiconto»', function () {
    $s = c1014Scena($this);

    c1014Registra($this, $s, C1014_ORDINARIO)->assertSessionHasNoErrors();
    $approvata = FatturaPassiva::where('condominio_id', $s['c']->id)->sole();
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $s['fornitore'], $s['pulizia']->id, 2520.00, [
        'stato_approvazione' => 'contestata', 'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => C1014_ORDINARIO],
    ], 'FT-C'))->assertSessionHasNoErrors();
    $contestata = FatturaPassiva::where('numero_documento', 'FT-C')->sole();

    $riepilogo = fn (FatturaPassiva $f) => DB::table('registro_modifiche')->where('oggetto_tipo', 'fattura_passiva')->where('oggetto_id', $f->id)->orderBy('id')->value('riepilogo');
    expect($riepilogo($approvata))->toContain('si approva con il rendiconto')
        ->and($riepilogo($contestata))->toBe('Registrata, € 2.520,00')
        // E non è uno sforo ordinario da leggere: le contestate non contano.
        ->and(FatturaPassiva::sforiOrdinariDellEsercizio($s['e']->id)->pluck('id')->all())->toBe([$approvata->id]);
});

/*
 * Rilievo M2 dello scettico delle correzioni (deciso da chi coordina): una fattura stornata non si ratifica. Lo storno mette solo `stato_pagamento = stornata`
 * e lascia `sforo_motivato`: FT-20 urgente stornata e FT-20bis registrata di nuovo facevano due punti proposti, due frasi nella nota, il badge «Da ratificare»
 * sulla stornata, due sfori nella card e quattro compiti aperti invece di due.
 */
it('M2: FT-20 urgente stornata e FT-20bis — un punto proposto, una frase in Q5, nessun badge sulla stornata, un solo sforo nella card, i compiti della stornata chiusi', function () {
    $s = c1014Scena($this);
    $urgente = ['motivazione' => 'Perdita improvvisa dalla colonna', 'importo_sforo' => 30000, 'strategia_rientro' => 'conguaglio_fine_anno'];
    c1014Fattura($this, $s, 1920.00, null, 'FT-0')->assertSessionHasNoErrors();

    // FT-20: speso € 1.920,00 + € 780,00 = € 2.700,00 (sforo € 300,00); i due compiti nascono alla registrazione.
    c1014Fattura($this, $s, 780.00, $urgente, 'FT-20')->assertSessionHasNoErrors();
    $ft20 = FatturaPassiva::where('numero_documento', 'FT-20')->sole();
    (new SyncScadenziarioWithFattura())->handle(new FatturaRegistrata($ft20, $this->user->id));
    expect(Evento::whereIn('meta->type', ['convocazione_urgenza', 'ratifica_sforo'])->where('is_completed', false)->count())->toBe(2);

    // Lo storno, e la fattura registrata di nuovo.
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.storno', [$s['c']->id, $ft20->id]))->assertSessionHasNoErrors();
    c1014Fattura($this, $s, 780.00, $urgente, 'FT-20bis')->assertSessionHasNoErrors();
    $bis = FatturaPassiva::where('numero_documento', 'FT-20bis')->sole();
    (new SyncScadenziarioWithFattura())->handle(new FatturaRegistrata($bis, $this->user->id));
    $ft20 = $ft20->fresh();
    expect($ft20->stato_pagamento->value)->toBe('stornata');

    // I compiti della stornata sono chiusi con la frase; restano i due della FT-20bis.
    $aperti = Evento::whereIn('meta->type', ['convocazione_urgenza', 'ratifica_sforo'])->where('is_completed', false)->get();
    expect($aperti)->toHaveCount(2)
        ->and($aperti->every(fn ($e) => (int) $e->meta['context']['fattura_id'] === (int) $bis->id))->toBeTrue();
    $chiusi = Evento::whereIn('meta->type', ['convocazione_urgenza', 'ratifica_sforo'])->where('is_completed', true)->get();
    expect($chiusi)->toHaveCount(2)
        ->and($chiusi->every(fn ($e) => (int) $e->meta['context']['fattura_id'] === (int) $ft20->id))->toBeTrue();
    expect(\App\Models\Gestionale\RispostaPromemoria::query()->whereIn('chiave', $chiusi->map(fn ($e) => \App\Services\Gestionale\RispostePromemoria::chiaveDelCompito($e->id))->all())
        ->pluck('nota')->unique()->all())->toBe(['Chiuso: la fattura è stata stornata.']);

    // Un punto proposto, della FT-20bis.
    $punti = (new ReflectionMethod(ProposteDellOrdineDelGiorno::class, 'dalProgramma'))->invoke(null, $s['c']);
    expect(collect($punti)->pluck('chiave_fonte')->all())->toBe(['fattura:'.$bis->id]);

    // Una frase in Q5, con la sola FT-20bis.
    $q5 = \App\Services\Gestionale\FattiDellaNota::q5($s['e']);
    expect(substr_count($q5['frase'], 'è da chiedere'))->toBe(1);

    // Nessun badge sulla stornata: non aspetta la ratifica e non è «Oltre il preventivo».
    expect(\App\Http\Controllers\Assemblee\RatificaPerLePagine::perLaRiga($ft20, []))->toMatchArray(['aspetta_la_ratifica' => false, 'ratifica' => null, 'oltre_il_preventivo' => false])
        ->and(RatificaDelloSforo::aspettaLaRatifica($ft20))->toBeFalse()
        ->and(RatificaDelloSforo::daRatificare($s['c'])->pluck('id')->all())->toBe([$bis->id]);

    // La card «Sfori» conta uno sforo, e il suo filtro mostra la sola FT-20bis.
    $pagina = $this->actingAs($this->user)->get(route('admin.gestionale.fatture.index', [$s['c'], 'stato_approvazione' => 'sforo_motivato']))->assertOk()->viewData('page')['props'];
    expect($pagina['stats']['totale_sfori'])->toBe(1)
        ->and(collect($pagina['fatture']['data'])->pluck('numero_documento')->all())->toBe(['FT-20bis']);
});

/*
 * Correzione M4 della tappa 2b: lo storno annullato (la nota di credito eliminata) riporta in vita la fattura, e con lei i compiti dello sforo che lo storno
 * aveva chiuso («Convocare Assemblea» e «Ratifica Assemblea»), se la fattura aspetta ancora la ratifica. Quelli chiusi da una persona restano suoi.
 */
it('M4: FT-20 urgente stornata e poi la nota di credito eliminata — i due compiti dello sforo tornano aperti, con la frase; quello chiuso da una persona no', function () {
    $s = c1014Scena($this);
    $urgente = ['motivazione' => 'Perdita improvvisa dalla colonna', 'importo_sforo' => 30000, 'strategia_rientro' => 'conguaglio_fine_anno'];
    c1014Fattura($this, $s, 1920.00, null, 'FT-0')->assertSessionHasNoErrors();
    c1014Fattura($this, $s, 780.00, $urgente, 'FT-20')->assertSessionHasNoErrors();
    $ft20 = FatturaPassiva::where('numero_documento', 'FT-20')->sole();
    (new SyncScadenziarioWithFattura())->handle(new FatturaRegistrata($ft20, $this->user->id));
    $tipi = ['convocazione_urgenza', 'ratifica_sforo'];
    $deiDue = fn () => Evento::whereIn('meta->type', $tipi)->where('meta->context->fattura_id', $ft20->id)->orderBy('id')->get();
    expect($deiDue()->where('is_completed', false))->toHaveCount(2);

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.storno', [$s['c']->id, $ft20->id]))->assertSessionHasNoErrors();
    $nota = FatturaPassiva::findOrFail($ft20->fresh()->dati_extra['stornata_da_id']);
    expect($deiDue()->where('is_completed', true))->toHaveCount(2);

    // Lo storno si annulla: la nota di credito si elimina e la fattura torna aperta, con la ratifica ancora da fare.
    $this->actingAs($this->user)->delete(route('admin.gestionale.fatture.destroy', [$s['c']->id, $nota->id]))->assertRedirect()->assertSessionHasNoErrors();
    expect(RatificaDelloSforo::aspettaLaRatifica($ft20->fresh()))->toBeTrue();

    $compiti = $deiDue();
    expect($compiti)->toHaveCount(2)->and($compiti->every(fn ($e) => ! $e->is_completed))->toBeTrue();
    foreach ($compiti as $compito) {
        $registro = (array) \App\Models\Gestionale\RispostaPromemoria::where('evento_id', $compito->id)->value('registro');
        expect(collect($registro)->last()['tipo'])->toBe('riapri')
            ->and(collect($registro)->last()['nota'])->toStartWith('Riaperto: lo storno è stato annullato il ')
            ->and(collect($registro)->last()['dati'])->toMatchArray(['dal_programma' => true]);
    }

    // Chiuso da una persona («Fatto»), poi lo storno e l'annullamento: il compito resta chiuso, è suo.
    $convocazione = $compiti->firstWhere('meta.type', 'convocazione_urgenza');
    app(\App\Services\Gestionale\RispostePromemoria::class)->fattoDelCompito($convocazione, 'Convocata a mano', $this->user);
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.storno', [$s['c']->id, $ft20->id]))->assertSessionHasNoErrors();
    $nota2 = FatturaPassiva::findOrFail($ft20->fresh()->dati_extra['stornata_da_id']);
    $this->actingAs($this->user)->delete(route('admin.gestionale.fatture.destroy', [$s['c']->id, $nota2->id]))->assertRedirect()->assertSessionHasNoErrors();

    expect(Evento::find($convocazione->id)->is_completed)->toBeTrue()
        ->and(Evento::find($compiti->firstWhere('meta.type', 'ratifica_sforo')->id)->is_completed)->toBeFalse();
});

it('B4: il badge «Oltre il preventivo» non compare sulla stornata, né sulla fattura contestata o da approvare scelta a mano; conta solo l\'approvata', function () {
    $s = c1014Scena($this);
    foreach (['approvata' => 'FT-A', 'da_approvare' => 'FT-D', 'contestata' => 'FT-C'] as $stato => $num) {
        $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $s['fornitore'], $s['pulizia']->id, 2520.00, [
            'stato_approvazione' => $stato, 'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => C1014_ORDINARIO],
        ], $num))->assertSessionHasNoErrors();
    }
    $badge = fn (string $num) => \App\Http\Controllers\Assemblee\RatificaPerLePagine::perLaRiga(FatturaPassiva::where('numero_documento', $num)->sole(), [])['oltre_il_preventivo'];
    $copertura = DB::table('righe_fattura')->join('fatture_passive', 'fatture_passive.id', '=', 'righe_fattura.fattura_passiva_id')
        ->where(FatturaPassiva::condizioneSforoPerLaCopertura())->orderBy('fatture_passive.id')->pluck('fatture_passive.numero_documento')->all();

    // La stessa regola per il badge, la copertura delle voci e lo scope degli sfori ordinari (e il registro, che dice «si approva con il rendiconto» solo per l'approvata).
    expect($badge('FT-A'))->toBeTrue()->and($badge('FT-D'))->toBeFalse()->and($badge('FT-C'))->toBeFalse()
        ->and($copertura)->toBe(['FT-A'])
        ->and(FatturaPassiva::sforiOrdinariDellEsercizio($s['e']->id)->pluck('numero_documento')->all())->toBe(['FT-A']);

    // Lo storno toglie il badge.
    $a = FatturaPassiva::where('numero_documento', 'FT-A')->sole();
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.storno', [$s['c']->id, $a->id]))->assertSessionHasNoErrors();
    expect($badge('FT-A'))->toBeFalse();
});
