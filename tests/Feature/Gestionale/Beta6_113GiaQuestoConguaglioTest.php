<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.6, Coda 1227 (decisioni 1678 e 1706): il conguaglio già scritto a mano nei saldi del nuovo anno, prima di «Approva il …».
 *
 * È la strada che la 1.12.0 insegnava: il conguaglio nei saldi iniziali, poi il piano che lo prende. Alla domanda della 1.13.0 «Tieni» lo raddoppiava (Ada
 * € 345,53 diventavano € 443,56), «Sostituiscilo» non si può con il saldo già in un piano. «È già questo conguaglio» porta solo la differenza.
 *
 * Il caso: Ada 412.50, Bruno 287.25, Carla 300.25; preventivo € 1.200,00 e scale € 600,00 (solo Bruno e Carla), speso € 1.437,65 e € 401,10. Conguagli:
 * Ada € 98,03, Bruno − € 31,18, Carla − € 28,10. Ada e Bruno hanno pagato le due rate, Carla la prima (€ 330,15 da pagare).
 */

use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Saldo;
use App\Services\Gestionale\StatoPatrimonialeService;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta6_113PassaggiScenario.php';
require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

const B6GC_CONGUAGLI = ['ada' => 9803, 'bruno' => -3118, 'carla' => -2810];

/**
 * Il 2026 finito e votato, il 2027 aperto, il conguaglio scritto a mano nei saldi del 2027.
 *
 * @param  array<string, int>  $aMano  persona => centesimi
 * @param  string  $piano  'nessuno'; 'bozza', il piano del 2027 che ha preso i saldi; 'emesso', con la rata 1 emessa
 */
function b6gcCaso($test, array $aMano = B6GC_CONGUAGLI, string $piano = 'emesso'): PassaggiNelConguaglio
{
    $x = new PassaggiNelConguaglio($test);
    $x->il('2026-01-07');
    $s = $x->s = Beta51Scenario::nuovo($test);
    $x->e[2026] = $s->e;
    $s->admin->givePermissionTo(\Spatie\Permission\Models\Permission::where('guard_name', 'web')->get());
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->tabella('Proprietà', ['1' => 412.50, '2' => 287.25, '3' => 300.25])->tabella('Scale', ['2' => 500, '3' => 500])
        ->titolare('1', 'ada')->titolare('2', 'bruno')->titolare('3', 'carla')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Servizi', 120000, ['Proprietà' => 100])->voce('Ordinaria', 'Pulizia scale', 60000, ['Scale' => 100]);
    $p = $x->piano(2026, 'Rate 2026', '2026-02-10', 2);
    $x->emette($p);
    $x->il('2026-06-12');
    $x->incassa('ada', $p);
    $x->incassa('bruno', $p);
    $x->incassa('carla', $p, [1]);
    $x->fattura(2026, 143765, '2026-06-12');
    $x->fattura(2026, 40110, '2026-06-12', 'Pulizia scale');
    $x->il('2027-01-15');
    $x->apri(2027);
    $x->il('2027-02-20');
    $x->ferma(2026);
    foreach ($aMano as $chi => $centesimi) {
        b6gcScrivi($test, $x, $chi, $centesimi);
    }
    if ($piano !== 'nessuno') {
        $nuovo = $piano === 'emesso' ? $x->piano(2027, 'Rate 2027', '2027-03-10', 2) : b6gcInBozza($test, $x);
        if ($piano === 'emesso') {
            $x->emette($nuovo, [1]);
        }
    }

    return $x;
}

function b6gcUnita(string $chi): string
{
    return ['ada' => '1', 'bruno' => '2', 'carla' => '3'][$chi];
}

/** «Saldi iniziali», «Aggiungi»: il conguaglio come lo scriveva la guida della 1.12.0. */
function b6gcScrivi($test, PassaggiNelConguaglio $x, string $chi, int $centesimi): void
{
    $test->actingAs($x->s->admin)->post(route('admin.gestionale.saldi.store', [$x->s->c]), ['anagrafica_id' => $x->id($chi), 'immobile_id' => $x->s->unita[b6gcUnita($chi)]->id, 'gestione_id' => $x->g(),
        'saldo_iniziale' => $centesimi, 'descrizione' => 'Conguaglio 2026'])->assertSessionHasNoErrors();
    session()->flush();
}

/** Il piano del 2027 solo generato: ha già preso i saldi, e non è approvato. */
function b6gcInBozza($test, PassaggiNelConguaglio $x): PianoRate
{
    $test->actingAs($x->s->admin)->post(route('admin.gestionale.esercizi.piani-rate.store', [$x->s->c, $x->anno(2027)]), ['tipo' => 'ordinario', 'gestione_id' => $x->g(), 'nome' => 'Rate 2027',
        'metodo_distribuzione' => 'prima_rata', 'numero_rate' => 2, 'giorno_scadenza' => 10, 'data_prima_scadenza' => '2027-03-10', 'genera_subito' => 1])->assertSessionHasNoErrors();
    session()->flush();

    return PianoRate::where('condominio_id', $x->s->c->id)->where('nome', 'Rate 2027')->sole();
}

/** @return array<int, string> ogni saldo scritto a mano con la stessa scelta */
function b6gcScelta(PassaggiNelConguaglio $x, string $scelta): array
{
    return Saldo::where('condominio_id', $x->s->c->id)->whereNull('chiusura_id')->where('saldo_iniziale', '!=', 0)->pluck('id')->mapWithKeys(fn ($id) => [(int) $id => $scelta])->all();
}

/** La pagina «Approva il 2026» con le scelte date. */
function b6gcPagina($test, PassaggiNelConguaglio $x, array $scelte): array
{
    app()->forgetScopedInstances();
    $r = $test->actingAs($x->s->admin)->get(route('admin.gestionale.esercizi.approvazione', [$x->s->c, $x->anno(2026)]) . '?' . http_build_query(['scelte' => json_encode($scelte)]))->assertOk();

    return $r->viewData('page')['props'];
}

/** Quanto deve ognuno in tutto: i saldi liberi e il non pagato di ogni rata. */
function b6gcDevono(PassaggiNelConguaglio $x): array
{
    return collect(['ada', 'bruno', 'carla'])->mapWithKeys(fn (string $chi) => [$chi => $x->deve($chi, b6gcUnita($chi))])->all();
}

/** Il saldo del conto «Riporti da esercizi precedenti», e quello dei «Crediti verso condomini» di ognuno, nel giornale. */
function b6gcGiornale(PassaggiNelConguaglio $x): array
{
    $righe = fn () => DB::table('righe_scritture as r')->join('scritture_contabili as sc', 'sc.id', '=', 'r.scrittura_id')->join('conti_contabili as cc', 'cc.id', '=', 'r.conto_contabile_id')
        ->whereNull('sc.deleted_at')->where('sc.condominio_id', $x->s->c->id);
    $somma = DB::raw("CASE WHEN r.tipo_riga = 'dare' THEN r.importo ELSE -r.importo END");
    $di = fn (string $chi) => (int) $righe()->whereIn('cc.ruolo', ['crediti_condomini', 'passate_gestioni'])->where('r.anagrafica_id', $x->id($chi))->sum($somma);

    return ['riporti' => (int) $righe()->where('cc.ruolo', 'passate_gestioni')->sum($somma), 'ada' => $di('ada'), 'bruno' => $di('bruno'), 'carla' => $di('carla')];
}

/** Lo sbilancio della situazione patrimoniale dei due anni: € 10.000,00 è il fondo cassa che lo scenario crea senza una contropartita. */
function b6gcSbilancio(PassaggiNelConguaglio $x): array
{
    app()->forgetScopedInstances();

    return array_map(fn (int $anno) => app(StatoPatrimonialeService::class)->calcola($x->s->c, $x->anno($anno))['sbilancio'], [2026, 2027]);
}

it('il caso: i conguagli del 2026 sono quelli scritti a mano', function () {
    $x = b6gcCaso($this, piano: 'nessuno');
    foreach (B6GC_CONGUAGLI as $chi => $c) {
        expect($x->daConguagliare(2026, $chi, b6gcUnita($chi)))->toBe($c);
    }
});

it('con la rata 1 del 2027 già emessa ognuno deve la stessa cifra prima e dopo «Approva il 2026»', function () {
    $x = b6gcCaso($this);
    $prima = b6gcDevono($x);
    // La rata 1 di Ada: € 247,50 e i € 98,03 del conguaglio.
    expect((int) DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->where('r.numero_rata', 1)->where('q.anagrafica_id', $x->id('ada'))->orderByDesc('q.id')->value('q.importo'))->toBe(24750 + 9803);
    $giornale = b6gcGiornale($x);
    expect(b6gcSbilancio($x))->toBe([1000000, 1000000]);

    $x->premeApprova(2026, ['rate_non_pagate' => 'restano', 'saldi' => b6gcScelta($x, 'gia')]);

    expect(b6gcDevono($x))->toBe($prima)
        ->and(Saldo::where('condominio_id', $x->s->c->id)->whereNotNull('chiusura_id')->count())->toBe(0)
        // Nel giornale: le persone restano com'erano, e il conto dei riporti, che l'emissione aveva mosso senza una persona, torna a zero.
        ->and(array_diff_key(b6gcGiornale($x), ['riporti' => 0]))->toBe(array_diff_key($giornale, ['riporti' => 0]))
        ->and($giornale['riporti'])->toBe(-(9803 - 3118 - 2810))->and(b6gcGiornale($x)['riporti'])->toBe(0)
        ->and(b6gcSbilancio($x))->toBe([1000000, 1000000]);
});

it('il saldo a mano da € 100,00 lascia una differenza di − € 1,97', function () {
    $x = b6gcCaso($this, ['ada' => 10000, 'bruno' => -3118]);
    $prima = b6gcDevono($x);
    $x->premeApprova(2026, ['rate_non_pagate' => 'restano', 'saldi' => b6gcScelta($x, 'gia')]);

    expect($x->riportati(2026, 'ada', '1'))->toBe(-197)->and($x->riportati(2026, 'bruno', '2'))->toBe(0)->and($x->riportati(2026, 'carla', '3'))->toBe(-2810)
        ->and(b6gcDevono($x))->toBe(['ada' => $prima['ada'] - 197, 'bruno' => $prima['bruno'], 'carla' => $prima['carla'] - 2810])
        ->and(Saldo::where('chiusura_id', '!=', null)->where('anagrafica_id', $x->id('ada'))->value('descrizione'))->toBe('Dal 2026: conguaglio € 98,03, già scritto a mano nel 2027 − € 100,00')
        ->and(b6gcSbilancio($x))->toBe([1000000, 1000000]);
});

it('con «Vanno nel saldo» la rata non pagata di Carla passa, e il suo conguaglio non si conta due volte', function () {
    $x = b6gcCaso($this);
    $prima = b6gcDevono($x);
    $x->premeApprova(2026, ['rate_non_pagate' => 'nel_saldo', 'saldi' => b6gcScelta($x, 'gia')]);

    expect($x->riportati(2026, 'carla', '3'))->toBe(33015)->and($x->riportati(2026, 'ada', '1'))->toBe(0)->and(b6gcDevono($x))->toBe($prima);
});

it('vale anche con il piano del 2027 solo generato, e con nessun piano', function (string $piano) {
    $x = b6gcCaso($this, piano: $piano);
    $prima = b6gcDevono($x);
    $x->premeApprova(2026, ['rate_non_pagate' => 'restano', 'saldi' => b6gcScelta($x, 'gia')]);
    expect(b6gcDevono($x))->toBe($prima)->and(Saldo::whereNotNull('chiusura_id')->count())->toBe(0);

    // La prima rata del 2027 si emette dopo: il conto dei riporti si chiude lì.
    $nuovo = PianoRate::where('condominio_id', $x->s->c->id)->where('nome', 'Rate 2027')->first() ?? $x->piano(2027, 'Rate 2027', '2027-03-10', 2);
    if ($nuovo->stato !== \App\Enums\StatoPianoRate::APPROVATO) {
        $this->actingAs($x->s->admin)->put(route('admin.gestionale.piani-rate.update-stato', [$x->s->c, $x->anno(2027), $nuovo]), ['approvato' => true, 'data_delibera_assemblea' => now()->toDateString()])->assertSessionHasNoErrors();
        session()->flush();
    }
    $x->emette($nuovo->fresh(), [1]);
    expect(b6gcGiornale($x)['riporti'])->toBe(0);
})->with(['bozza', 'nessuno']);

it('«Annulla l\'approvazione» rimette tutto com\'era', function () {
    $x = b6gcCaso($this, ['ada' => 10000, 'bruno' => -3118]);
    $prima = [b6gcDevono($x), b6gcGiornale($x), Saldo::orderBy('id')->pluck('saldo_iniziale', 'id')->all()];
    $x->premeApprova(2026, ['rate_non_pagate' => 'restano', 'saldi' => b6gcScelta($x, 'gia')]);
    $x->annullaApprovazione(2026);
    expect([b6gcDevono($x), b6gcGiornale($x), Saldo::orderBy('id')->pluck('saldo_iniziale', 'id')->all()])->toBe($prima);
});

it('la carta dice le tre scelte con le cifre, e perché non si sostituisce', function () {
    $x = b6gcCaso($this, ['ada' => 10000, 'bruno' => -3118]);
    $carte = collect(b6gcPagina($this, $x, ['rate_non_pagate' => 'restano'])['decidere']['carte'])->where('chiave', 'saldo')->keyBy('nome');
    expect($carte['Ada'])->toMatchArray(['conguaglio' => 9803, 'differenza' => -197, 'si_sostituisce' => false, 'perche' => 'è già in un piano rate che non si modifica più'])
        ->and($carte['Ada']['caso'])->toBe('Sul 2027 c\'è già un saldo scritto a mano per Int. 1, € 100,00 («Conguaglio 2026»). Il conguaglio del 2026 è € 98,03: è lo stesso, o un\'altra cosa?')
        ->and($carte['Bruno'])->toMatchArray(['conguaglio' => -3118, 'differenza' => 0]);
});

it('con le rate non pagate nel saldo la carta confronta lo stesso il solo conguaglio', function () {
    $x = b6gcCaso($this);
    $carta = collect(b6gcPagina($this, $x, ['rate_non_pagate' => 'nel_saldo'])['decidere']['carte'])->where('chiave', 'saldo')->firstWhere('nome', 'Carla');
    expect($carta)->toMatchArray(['importo' => -2810, 'conguaglio' => -2810, 'differenza' => 0]);
});

it('la conferma dice che cosa fa il clic, e la composizione torna', function () {
    $x = b6gcCaso($this, ['ada' => 10000, 'bruno' => -3118]);
    $c = b6gcPagina($this, $x, ['rate_non_pagate' => 'restano', 'saldi' => b6gcScelta($x, 'gia')])['conferma'];
    expect($c['mancano'])->toBe([])->and($c['accordi_e_saldi'])->toBe([
        ['chi' => 'Ada, Int. 1', 'frase' => 'Il saldo scritto a mano, € 100,00 («Conguaglio 2026»), è già questo conguaglio: resta, e del conguaglio si aggiunge solo la differenza, − € 1,97.'],
        ['chi' => 'Bruno, Int. 2', 'frase' => 'Il saldo scritto a mano, − € 31,18 («Conguaglio 2026»), è già questo conguaglio: resta, e del conguaglio non si aggiunge niente.'],
    ])->and($c['riporto']['totale'])->toBe(-197 - 2810)
        // Bruno ha già tutto nel saldo scritto: il clic porta qualcosa ad Ada e a Carla.
        ->and($c['riporto']['persone'])->toBe(2)
        ->and($c['riporto']['per_gestione'][0])->toMatchArray(['conguaglio' => 9803 - 3118 - 2810, 'gia_scritto' => -(10000 - 3118), 'totale' => -197 - 2810]);
});

it('«Sostituiscilo» resta rifiutato con il saldo in un piano, e il motivo è scritto', function () {
    $x = b6gcCaso($this);
    $m = b6gcPagina($this, $x, ['rate_non_pagate' => 'restano', 'saldi' => b6gcScelta($x, 'sostituisci')])['conferma']['mancano'];
    expect(collect($m)->pluck('frase')->implode(' '))->toContain('scegli se è già questo conguaglio, se tenerlo insieme al riporto o sostituirlo')
        ->toContain('Ada (€ 98,03)');
});

it('il saldo contato nel riporto non si modifica e non si cancella finché l\'approvazione c\'è', function () {
    $x = b6gcCaso($this, ['ada' => 10000], 'nessuno');
    $saldo = Saldo::where('anagrafica_id', $x->id('ada'))->sole();
    $x->premeApprova(2026, ['rate_non_pagate' => 'restano', 'saldi' => [$saldo->id => 'gia']]);
    $frase = 'Questo saldo è già contato nel conguaglio del 2026: cambiarlo qui lascerebbe sbagliata la differenza che la chiusura ha portato. Si cambia dopo «Annulla l\'approvazione» o «Rifai le scelte» del 2026.';
    $this->actingAs($x->s->admin)->put(route('admin.gestionale.saldi.update', [$x->s->c, $saldo]), ['saldo_iniziale' => 5000, 'gestione_id' => $x->g()])->assertSessionHasErrors(['saldo' => $frase]);
    session()->flush();
    $this->actingAs($x->s->admin)->deleteJson(route('admin.gestionale.saldi.destroy', [$x->s->c, $saldo]))->assertStatus(422)->assertJsonValidationErrors(['saldo' => $frase]);
    expect((int) $saldo->fresh()->saldo_iniziale)->toBe(10000);

    session()->flush();
    $x->annullaApprovazione(2026);
    $this->actingAs($x->s->admin)->put(route('admin.gestionale.saldi.update', [$x->s->c, $saldo]), ['saldo_iniziale' => 9803, 'gestione_id' => $x->g()])->assertSessionHasNoErrors();
    expect((int) $saldo->fresh()->saldo_iniziale)->toBe(9803);
});

it('il riepilogo della chiusura ha la colonna del conguaglio già scritto, e ogni riga torna', function (bool $conIlSaldo) {
    $x = b6gcCaso($this, $conIlSaldo ? ['ada' => 10000, 'bruno' => -3118] : []);
    $spia = new class extends \App\Services\PDF\PdfService
    {
        /** @var list<array{0: string, 1: array<string,mixed>}> */
        public array $stampe = [];

        public function generate(string $view, array $data = [], array $config = []): \Mpdf\Mpdf
        {
            $this->stampe[] = [$view, $data];

            return parent::generate($view, $data, $config);
        }
    };
    app()->instance(\App\Services\PDF\PdfService::class, $spia);
    $x->premeApprova(2026, ['rate_non_pagate' => 'restano'] + ($conIlSaldo ? ['saldi' => b6gcScelta($x, 'gia')] : []));
    $dati = collect($spia->stampe)->firstWhere(0, 'pdf.gestionale.riepilogo_chiusura')[1];
    $testo = preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</td>', '</th>', '</p>'], ' ', view('pdf.gestionale.riepilogo_chiusura', $dati)->render())), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if (! $conIlSaldo) {
        expect($testo)->not->toContain('Già scritto a mano')->toContain('Passa nel 2027 Int. 1 Ada');

        return;
    }
    expect($testo)->toContain('Già scritto a mano Passa nel 2027')
        ->toMatch('/Ada[^€]*€ 98,03 +− € 100,00 +− € 1,97/u')
        ->toMatch('/Bruno[^€]*− € 31,18 +€ 31,18 +€ 0,00/u')
        ->toMatch('/Totale, origine 2026 +€ 38,75 +− € 68,82 +− € 30,07/u')
        ->toContain('resta com\'è, e passa solo la differenza')
        ->and($dati['r']['senza_niente'])->not->toContain('Bruno')
        ->and($dati['r']['passa'])->toMatchArray(['totale' => -3007, 'persone' => 2]);
})->with(['con i saldi a mano' => [true], 'senza' => [false]]);

it('la stampa del riporto e il prospetto dicono il saldo già scritto', function () {
    $x = b6gcCaso($this, ['ada' => 10000, 'bruno' => -3118]);
    $x->premeApprova(2026, ['rate_non_pagate' => 'restano', 'saldi' => b6gcScelta($x, 'gia')]);
    $chiusura = ChiusuraEsercizio::where('condominio_id', $x->s->c->id)->latest('id')->firstOrFail();
    $stampa = \App\Services\Gestionale\Esercizi\StampaDelRiporto::class;
    // Anche chi ha già tutto nel saldo a mano riceve la sua pagina.
    expect($stampa::persone($chiusura))->toContain($x->id('ada'), $x->id('bruno'), $x->id('carla'));
    $voci = collect($stampa::dati($chiusura, $stampa::persone($chiusura, 'tutte')))->keyBy('nome');
    expect(array_map(fn (array $r) => [$r['testo'], $r['importo']], $voci['Ada']['sezioni'][0]['righe']))->toContain(['= Conguaglio approvato', 9803], ['− Già scritto a mano nel 2027', 10000], ['= Passa nel 2027', -197])
        ->and($voci['Ada']['nel_nuovo']['parte_da'])->toBe(9803)
        ->and(collect($voci['Ada']['nel_nuovo']['righe'])->firstWhere('importo', 10000)['nota'])->toBe('è già il conguaglio del 2026, scritto a mano')
        ->and($voci['Bruno']['passa'])->toBe(0)->and($voci['Bruno']['nel_nuovo']['parte_da'])->toBe(-3118);

    // «Nel 2027» c'è il conguaglio approvato di ognuno, e la colonna torna.
    $c = \App\Services\Gestionale\Esercizi\ProspettoChiusuraApertura::per($x->anno(2026))['condomini'];
    expect(collect($c['righe'])->mapWithKeys(fn (array $r) => [$r['nome'] => [$r['approvato'], $r['portato'], $r['torna']]])->sortKeys()->all())
        ->toBe(['Ada' => [9803, 9803, true], 'Bruno' => [-3118, -3118, true], 'Carla' => [-2810, -2810, true]]);
});

it('il saldo scritto sull\'intera unità non ha la domanda: il riepilogo lo dice prima del clic, e non ferma', function () {
    $x = b6gcCaso($this, [], 'nessuno');
    $solidale = fn (string $chi, int $centesimi) => $this->actingAs($x->s->admin)->post(route('admin.gestionale.saldi.store', [$x->s->c]), ['anagrafica_id' => null,
        'immobile_id' => $x->s->unita[b6gcUnita($chi)]->id, 'gestione_id' => $x->g(), 'saldo_iniziale' => $centesimi, 'descrizione' => 'Conguaglio 2026'])->assertSessionHasNoErrors();
    expect(b6gcPagina($this, $x, ['rate_non_pagate' => 'restano'])['conferma']['dell_unita'])->toBe([]);

    $solidale('ada', 9803);
    $solidale('bruno', -3118);
    session()->flush();
    $conferma = b6gcPagina($this, $x, ['rate_non_pagate' => 'restano'])['conferma'];
    $frasi = array_map(fn (string $f) => str_replace("\u{00A0}", ' ', $f), array_column($conferma['dell_unita'], 'frase'));

    expect($frasi)->toHaveCount(2)
        ->and($frasi[0])->toStartWith('Nel 2027 c\'è già un saldo di € 98,03 scritto a mano per tutta l\'unità ')
        ->and($frasi[0])->toEndWith('se è già il conguaglio del 2026, la stessa cifra si conta due volte.')
        ->and($frasi[1])->toContain('un saldo di − € 31,18 ')
        ->and($conferma['dell_unita'][0]['href'])->toBe(route('admin.gestionale.saldi.index', ['condominio' => $x->s->c->id], false))
        ->and($conferma['si_puo'])->toBeTrue();
});
