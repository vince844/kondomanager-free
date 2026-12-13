<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, Coda 956 (decisioni 1281, 1287 e 1288): la finestra «Da quando valgono?» e le strade che scrivono.
 *
 * Il caso di base, il riscaldamento 2026 di Via Roma 12: € 10.000,00 di spesa, rate chieste € 9.500,00. Rossi (Interno 4) ha 100 millesimi su 1.000, Bianchi
 * (Interno 5) 200, Verdi (Interno 3) 700. Il 15/01/2027 Rossi passa a 120 e Bianchi a 180, con il 2026 terminato e non approvato. Il conguaglio 2026 di Rossi
 * passa da € 50,00 a € 250,00, quello di Bianchi da € 100,00 a un credito di € 100,00.
 *
 * La scelta è `dal` nella richiesta (`prossimo` o `anche_terminato`); senza, il cambio non si scrive e la risposta è la finestra, nel flash `da_quando`.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Services\Gestionale\ConsuntivoPerPersona;
use App\Services\Gestionale\MillesimiConIlTerminato;
use App\Services\Gestionale\MillesimiDellEsercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/ConguaglioMisuraScenario.php';
require_once __DIR__.'/Beta3_113StagioneScenario.php';

uses(RefreshDatabase::class);

/** Il consuntivo che conta le sue letture: la prova «nessuna lettura» del caso senza spese e con la scelta già fatta. */
class B3dqContatore extends ConsuntivoPerPersona
{
    public static int $letture = 0;

    public function perEsercizio(Esercizio $esercizio, array $righePer = [], ?string $alla = null, bool $perTabella = false): array
    {
        self::$letture++;

        return parent::perEsercizio($esercizio, $righePer, $alla, $perTabella);
    }
}

/** Il giornale di una prova: i due conti contabili per le spese. @return array{0: int, 1: int} */
function b3dqConti(Beta51Scenario $s): array
{
    static $n = 0;
    $n++;
    $adesso = now()->format('Y-m-d H:i:s');

    return [
        DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'ruolo' => null, 'codice' => "B3DQ-C{$n}", 'nome' => 'Costi', 'tipo' => 'costo', 'categoria' => 'costi', 'created_at' => $adesso, 'updated_at' => $adesso]),
        DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'ruolo' => null, 'codice' => "B3DQ-D{$n}", 'nome' => 'Debiti verso fornitori', 'tipo' => 'passivo', 'categoria' => 'debiti', 'created_at' => $adesso, 'updated_at' => $adesso]),
    ];
}

/**
 * Il riscaldamento 2026 con tre unità (Verdi 700, Rossi 100, Bianchi 200), il piano delle rate emesso per € 9.500,00 e € 10.000,00 di spesa; il 2026 nello
 * stato dato e il 2027 in corso. Con `$tipoQuota` la tabella è di consumi. Con `$conSpesa` falso la voce non ha spese.
 */
function b3dqScenario($test, string $stato2026 = 'terminato', string $tipoQuota = 'millesimi', bool $conSpesa = true, array $valori = ['3' => 700, '4' => 100, '5' => 200], int $preventivo = 950000, int $spesa = 1000000): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Riscaldamento', $valori)->titolare('3', 'verdi')->titolare('4', 'rossi')->titolare('5', 'bianchi')->gestione('Ordinaria');
    DB::table('tabelle')->where('id', $s->tabelle['Riscaldamento']->id)->update(['quota' => $tipoQuota]);
    $s->voce('Ordinaria', 'Riscaldamento', $preventivo, ['Riscaldamento' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05');
    PianoRate::where('nome', 'Preventivo 2026')->where('condominio_id', $s->c->id)->firstOrFail()->capitoli()->attach($s->voci['Riscaldamento']['conto']->id, ['importo' => null, 'note' => null]);
    $s->genera('Preventivo 2026');
    // Dalla Coda 714 i millesimi si cambiano con «Modifica condomini».
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Modifica condomini', 'guard_name' => 'web']);
    $s->admin->givePermissionTo('Modifica condomini');
    if ($conSpesa) {
        [$costi, $debiti] = b3dqConti($s);
        cgmSpesa($s->c, $s->e, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->voci['Riscaldamento']['conto']->id, $spesa, '2026-10-01', $costi, $debiti, null, now()->format('Y-m-d H:i:s'));
    }
    $test->travelTo('2026-12-10 10:00:00');
    $s->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();
    apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, $stato2026);
    $test->travelTo('2027-01-15 10:00:00');

    return $s;
}

/** «Salva quote» dalla pagina della tabella, con i millesimi dati per unità e, se c'è, la scelta. */
function b3dqSalva($test, Beta51Scenario $s, array $millesimi, ?string $dal = null)
{
    $tabella = $s->tabelle['Riscaldamento'];
    $quote = DB::table('quote_tabella')->where('tabella_id', $tabella->id)->get()->keyBy('immobile_id');
    $righe = [];
    foreach ($millesimi as $unita => $valore) {
        $righe[] = ['id' => (int) $quote[$s->unita[$unita]->id]->id, 'immobile' => ['id' => $s->unita[$unita]->id], 'valore' => $valore];
    }

    return $test->actingAs($s->admin)->from('/millesimi')->put(route('admin.gestionale.tabelle.quote.update', [$s->c, $tabella]),
        ['quote' => $righe, 'created_by' => $s->admin->id, 'updated_by' => $s->admin->id] + ($dal === null ? [] : ['dal' => $dal]));
}

function b3dqValori(Beta51Scenario $s): array
{
    return DB::table('quote_tabella')->where('tabella_id', $s->tabelle['Riscaldamento']->id)->orderBy('immobile_id')->pluck('valore', 'immobile_id')->map(fn ($v) => (float) $v)->values()->all();
}

function b3dqConguaglio(Beta51Scenario $s, string $chi): int
{
    return MillesimiConIlTerminato::conguagli($s->e->fresh())[$s->persona($chi)->id] ?? 0;
}

function b3dqFotografie(): int
{
    return DB::table('fotografie_dei_millesimi')->count();
}

/** La scelta della finestra con quel valore. */
function b3dqScelta(array $finestra, string $valore): array
{
    return collect($finestra['scelte'])->firstWhere('valore', $valore);
}

it('1281 — senza la scelta il cambio non si scrive e la risposta è la finestra: Rossi da € 50,00 a € 250,00, Bianchi da € 100,00 a un credito di € 100,00', function () {
    $s = b3dqScenario($this);
    expect(b3dqConguaglio($s, 'rossi'))->toBe(5000)->and(b3dqConguaglio($s, 'bianchi'))->toBe(10000);

    $r = b3dqSalva($this, $s, ['3' => 700, '4' => 120, '5' => 180]);
    $r->assertRedirect('/millesimi')->assertSessionHasNoErrors();
    $finestra = session(MillesimiConIlTerminato::FLASH);

    // Niente si è scritto: né i millesimi, né la fotografia.
    expect(b3dqValori($s))->toBe([700.0, 100.0, 200.0])->and(b3dqFotografie())->toBe(0)
        ->and(b3dqConguaglio($s, 'rossi'))->toBe(5000);

    expect($finestra['genere'])->toBe('millesimi')->and($finestra['titolo'])->toBe('Da quando valgono i nuovi millesimi?')
        ->and($finestra['sottotitolo'])->toBe('Tabella «Riscaldamento». Il 2026 è terminato e non è ancora approvato.')
        ->and($finestra['predefinita'])->toBe('prossimo')
        ->and($finestra['scelte'][0]['valore'])->toBe('prossimo')->and($finestra['scelte'][0]['consigliata'])->toBeTrue()
        ->and($finestra['scelte'][0]['titolo'])->toBe('Dal 2027')
        ->and($finestra['scelte'][1]['titolo'])->toBe('Anche per il 2026')->and($finestra['scelte'][1]['consigliata'])->toBeFalse()
        ->and($finestra['nota'])->toBe('Le rate già chieste non cambiano. Un anno approvato non cambia mai.');

    // «Dal 2027»: il 2026 si divide ancora con i millesimi di prima, e il conguaglio di Rossi resta € 50,00.
    expect(b3dqScelta($finestra, 'prossimo')['testo'])->toBe('Il 2026 si divide ancora con i millesimi di prima. Il conguaglio 2026 di Rossi resta € 50,00.')
;
    // «Anche per il 2026»: le cifre al centesimo, per persona.
    $anche = b3dqScelta($finestra, 'anche_terminato');
    expect($anche['testo'])->toBe('È la correzione di un errore.')
        // Bianchi passa da un debito a un credito: ogni cifra dice il suo verso.
        ->and($anche['cifre'])->toBe([['titolo' => 'Conguaglio 2026', 'righe' => [
            ['nome' => 'Rossi', 'prima' => 'da versare € 50,00', 'dopo' => 'da versare € 250,00'],
            ['nome' => 'Bianchi', 'prima' => 'da versare € 100,00', 'dopo' => 'a credito € 100,00'],
        ], 'altre' => null]])
        ->and(b3dqScelta($finestra, 'prossimo')['cifre'])->toBe([])
        ->and($anche)->not->toHaveKeys(['persone', 'altre']);
});

it('1281 — «Dal 2027»: i millesimi si scrivono, il 2026 resta com\'era (Rossi € 50,00, Bianchi € 100,00) e la fotografia c\'è; il registro dice «dal 2027»', function () {
    $s = b3dqScenario($this);

    b3dqSalva($this, $s, ['3' => 700, '4' => 120, '5' => 180], 'prossimo')->assertSessionHasNoErrors();

    expect(b3dqValori($s))->toBe([700.0, 120.0, 180.0])->and(session(MillesimiConIlTerminato::FLASH))->toBeNull()
        ->and(DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s->e->id)->where('tipo', 'tabella')->where('oggetto_id', $s->tabelle['Riscaldamento']->id)->where('origine', 'cambio')->count())->toBe(1)
        ->and(b3dqConguaglio($s, 'rossi'))->toBe(5000)->and(b3dqConguaglio($s, 'bianchi'))->toBe(10000);
    $riga = DB::table('registro_modifiche')->orderByDesc('id')->get()->first(fn ($r) => str_contains((string) $r->riepilogo, 'Millesimi della tabella'));
    expect($riga->riepilogo)->toContain('dal 2027')->not->toContain('anche per');
});

it('1281 — «Anche per il 2026»: i millesimi si scrivono e il 2026 si riscrive: Rossi € 250,00, Bianchi un credito di € 100,00; il registro dice «anche per il 2026»', function () {
    $s = b3dqScenario($this);

    b3dqSalva($this, $s, ['3' => 700, '4' => 120, '5' => 180], 'anche_terminato')->assertSessionHasNoErrors();

    expect(b3dqValori($s))->toBe([700.0, 120.0, 180.0])->and(b3dqConguaglio($s, 'rossi'))->toBe(25000)->and(b3dqConguaglio($s, 'bianchi'))->toBe(-10000)
        ->and(DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s->e->id)->where('tipo', 'tabella')->where('origine', 'anche_per')->count())->toBe(1);
    $riga = DB::table('registro_modifiche')->orderByDesc('id')->get()->first(fn ($r) => str_contains((string) $r->riepilogo, 'Millesimi della tabella'));
    expect($riga->riepilogo)->toContain('anche per il 2026');
});

it('1281 — una scelta che non è una delle due è come nessuna scelta: la finestra, e niente si scrive', function () {
    $s = b3dqScenario($this);

    b3dqSalva($this, $s, ['3' => 700, '4' => 120, '5' => 180], 'sempre')->assertSessionHasNoErrors();

    expect(session(MillesimiConIlTerminato::FLASH))->not->toBeNull()->and(b3dqValori($s))->toBe([700.0, 100.0, 200.0]);
});

it('1281 — un cambio che non cambia il conguaglio del 2026 si salva senza domande, e il 2026 resta con i suoi millesimi', function () {
    $s = b3dqScenario($this);

    // Si salva la tabella com'è: nessuna cifra del 2026 può cambiare.
    b3dqSalva($this, $s, ['3' => 700, '4' => 100, '5' => 200])->assertSessionHasNoErrors();

    expect(session(MillesimiConIlTerminato::FLASH))->toBeNull()->and(b3dqValori($s))->toBe([700.0, 100.0, 200.0])
        ->and(b3dqConguaglio($s, 'rossi'))->toBe(5000);
});

it('A9 — il numero di letture: nessuna senza spese sulle voci toccate, nessuna con la scelta già nella richiesta, una o più quando si deve decidere', function () {
    $senzaSpese = b3dqScenario($this, conSpesa: false);
    $this->app->bind(ConsuntivoPerPersona::class, fn () => new B3dqContatore());
    B3dqContatore::$letture = 0;
    b3dqSalva($this, $senzaSpese, ['3' => 700, '4' => 120, '5' => 180])->assertSessionHasNoErrors();
    expect(B3dqContatore::$letture)->toBe(0)->and(session(MillesimiConIlTerminato::FLASH))->toBeNull()
        ->and(b3dqValori($senzaSpese))->toBe([700.0, 120.0, 180.0]);

    $conScelta = b3dqScenario($this);
    B3dqContatore::$letture = 0;
    b3dqSalva($this, $conScelta, ['3' => 700, '4' => 120, '5' => 180], 'prossimo')->assertSessionHasNoErrors();
    expect(B3dqContatore::$letture)->toBe(0);

    $daDecidere = b3dqScenario($this);
    B3dqContatore::$letture = 0;
    b3dqSalva($this, $daDecidere, ['3' => 700, '4' => 120, '5' => 180])->assertSessionHasNoErrors();
    // Prima del cambio, poi «Dal 2027» e «Anche per il 2026» (in memoria): tre letture del conguaglio del 2026.
    expect(B3dqContatore::$letture)->toBe(3)->and(session(MillesimiConIlTerminato::FLASH))->not->toBeNull();
});

it('A3 — la voce senza spese, il cambio a gennaio e la fattura di dicembre dopo: il 2026 si divide con i millesimi di prima, Rossi € 1.000,00', function () {
    $s = b3dqScenario($this, conSpesa: false);

    b3dqSalva($this, $s, ['3' => 700, '4' => 120, '5' => 180])->assertSessionHasNoErrors();
    expect(b3dqFotografie())->toBeGreaterThan(0);

    [$costi, $debiti] = b3dqConti($s);
    cgmSpesa($s->c, $s->e, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->voci['Riscaldamento']['conto']->id, 1000000, '2026-12-20', $costi, $debiti, null, now()->format('Y-m-d H:i:s'));

    // Rossi 100 su 1.000 di € 10.000,00, meno le rate chieste (€ 950,00): € 50,00 di conguaglio e € 1.000,00 di spesa sua.
    $letto = app(ConsuntivoPerPersona::class)->perEsercizio($s->e->fresh());
    $spesa = 0;
    foreach ($letto['persone'] as $perPersona) {
        foreach ($perPersona[$s->persona('rossi')->id] ?? [] as $riga) {
            $spesa += (int) $riga['a'];
        }
    }
    expect($spesa)->toBe(100000);
});

it('A4 — il 2026 è terminato ma una sua versione del rendiconto è approvata: «Anche per il 2026» non c\'è, il cambio si salva e il 2026 resta com\'era', function () {
    $s = b3dqScenario($this);
    DB::table('rendiconto_versioni')->insert(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'numero' => 1, 'stato' => 'approvata', 'forma' => 1, 'cifre' => '{}',
        'calcolato_il' => now(), 'created_at' => now(), 'updated_at' => now()]);

    b3dqSalva($this, $s, ['3' => 700, '4' => 120, '5' => 180])->assertSessionHasNoErrors();

    expect(session(MillesimiConIlTerminato::FLASH))->toBeNull()->and(b3dqValori($s))->toBe([700.0, 120.0, 180.0])
        ->and(b3dqConguaglio($s, 'rossi'))->toBe(5000);
});

it('1287 — una tabella di consumi: «Anche per il 2026» è già segnata e viene prima; l\'acqua passa da 100/100 a 120/80, Rossi € 600,00 e € 100,00, Bianchi € 400,00 e un credito di € 100,00', function () {
    // L'acqua, € 1.000,00 di spesa e rate chieste per € 1.000,00: metà a testa, € 500,00 contro € 500,00.
    $s = b3dqScenario($this, tipoQuota: 'mtcubi', valori: ['4' => 100, '5' => 100], preventivo: 100000, spesa: 100000);
    expect(b3dqConguaglio($s, 'rossi'))->toBe(0)->and(b3dqConguaglio($s, 'bianchi'))->toBe(0);

    b3dqSalva($this, $s, ['4' => 120, '5' => 80])->assertSessionHasNoErrors();
    $finestra = session(MillesimiConIlTerminato::FLASH);

    expect($finestra['genere'])->toBe('consumi')->and($finestra['titolo'])->toBe('Da quando valgono i nuovi consumi?')
        ->and($finestra['predefinita'])->toBe('anche_terminato')
        ->and($finestra['scelte'][0]['valore'])->toBe('anche_terminato')->and($finestra['scelte'][0]['titolo'])->toBe('Anche per il 2026')->and($finestra['scelte'][0]['consigliata'])->toBeTrue()
        ->and($finestra['scelte'][1]['valore'])->toBe('prossimo')->and($finestra['scelte'][1]['titolo'])->toBe('Dal 2027')
        ->and($finestra['scelte'][1]['testo'])->toContain('Il 2026 si divide ancora con i consumi di prima.')
        ->and($finestra['scelte'][0]['testo'])->toBe('Sono i consumi del 2026.')
        ->and($finestra['scelte'][0]['cifre'][0]['titolo'])->toBe('Conguaglio 2026')
        ->and($finestra['scelte'][0]['cifre'][0]['righe'])->toBe([['nome' => 'Rossi', 'prima' => '€ 0,00', 'dopo' => 'da versare € 100,00'], ['nome' => 'Bianchi', 'prima' => '€ 0,00', 'dopo' => 'a credito € 100,00']]);

    b3dqSalva($this, $s, ['4' => 120, '5' => 80], 'anche_terminato')->assertSessionHasNoErrors();
    $a = 0;
    $b = 0;
    foreach (app(ConsuntivoPerPersona::class)->perEsercizio($s->e->fresh())['persone'] as $perPersona) {
        foreach ($perPersona[$s->persona('rossi')->id] ?? [] as $riga) {
            $a += (int) $riga['a'];
        }
        foreach ($perPersona[$s->persona('bianchi')->id] ?? [] as $riga) {
            $b += (int) $riga['a'];
        }
    }
    expect($a)->toBe(60000)->and($b)->toBe(40000)->and(b3dqConguaglio($s, 'rossi'))->toBe(10000)->and(b3dqConguaglio($s, 'bianchi'))->toBe(-10000);
});

it('1287 — con una tabella di consumi la finestra compare anche se nessuna cifra cambia: la voce che la usa è in un anno terminato, senza spese e senza letture', function () {
    $s = b3dqScenario($this, tipoQuota: 'mtcubi', conSpesa: false, valori: ['4' => 100, '5' => 100]);
    $this->app->bind(ConsuntivoPerPersona::class, fn () => new B3dqContatore());
    B3dqContatore::$letture = 0;

    b3dqSalva($this, $s, ['4' => 120, '5' => 80])->assertSessionHasNoErrors();
    $finestra = session(MillesimiConIlTerminato::FLASH);

    expect($finestra)->not->toBeNull()->and($finestra['predefinita'])->toBe('anche_terminato')
        ->and($finestra['scelte'][0]['testo'])->toBe('Sono i consumi del 2026.')->and(B3dqContatore::$letture)->toBe(0)
        ->and(b3dqValori($s))->toBe([100.0, 100.0]);
});

it('1287 — una tabella di millesimi con la voce senza spese non chiede niente (la regola dei consumi è dei soli consumi)', function () {
    $s = b3dqScenario($this, conSpesa: false);

    b3dqSalva($this, $s, ['3' => 700, '4' => 120, '5' => 180])->assertSessionHasNoErrors();

    expect(session(MillesimiConIlTerminato::FLASH))->toBeNull()->and(b3dqValori($s))->toBe([700.0, 120.0, 180.0]);
});

/**
 * La tabella «Proprietà» (Rossi 110, Verdi 890) e la tabella «Scale» (Rossi 20, Verdi 980), la voce «Ascensore» con un piano 2026 approvato e fotografato.
 * Il preventivo è € 324,32: la quota di Rossi è € 24,00 (60 % di 11 % più 40 % di 2 %: 7,4 %). La spesa vera è € 1.000,00: € 74,00 di spesa di Rossi.
 */
function b3dqAscensore($test): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 110, '5' => 890])->tabella('Scale', ['4' => 20, '5' => 980])
        ->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Ascensore', 32432, ['Proprietà' => 60, 'Scale' => 40]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 1, primaScadenza: '2026-02-05');
    PianoRate::where('nome', 'Preventivo 2026')->where('condominio_id', $s->c->id)->firstOrFail()->capitoli()->attach($s->voci['Ascensore']['conto']->id, ['importo' => null, 'note' => null]);
    $s->genera('Preventivo 2026');
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Modifica condomini', 'guard_name' => 'web']);
    $s->admin->givePermissionTo('Modifica condomini');
    [$costi, $debiti] = b3dqConti($s);
    cgmSpesa($s->c, $s->e, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->voci['Ascensore']['conto']->id, 100000, '2026-10-01', $costi, $debiti, null, now()->format('Y-m-d H:i:s'));
    $test->travelTo('2026-12-10 10:00:00');
    $s->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();
    apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');
    // La chiusura vera ha già fotografato millesimi e voci: il piano 2026 non blocca più la voce.
    MillesimiDellEsercizio::scatta($s->e->fresh(), MillesimiDellEsercizio::APERTURA);
    $test->travelTo('2027-01-15 10:00:00');

    return $s;
}

it('B1 — la voce passa da 60/40 a 50/50 con il piano 2026 approvato: «Dal 2027» € 50,00, «Anche per il 2026» € 41,00; il piano 2026 ricalcolato dà le quote di prima', function () {
    $s = b3dqAscensore($this);
    $voce = $s->voci['Ascensore']['conto'];
    $rossi = $s->persona('rossi')->id;
    expect(MillesimiConIlTerminato::conguagli($s->e->fresh())[$rossi])->toBe(5000);

    // Le due coefficienti cambiano insieme, come una sola modifica.
    $cambia = function () use ($s, $voce) {
        DB::table('conto_tabella_millesimale')->where('conto_id', $voce->id)->where('tabella_id', $s->tabelle['Proprietà']->id)->update(['coefficiente' => 50]);
        DB::table('conto_tabella_millesimale')->where('conto_id', $voce->id)->where('tabella_id', $s->tabelle['Scale']->id)->update(['coefficiente' => 50]);
    };
    $passo = MillesimiConIlTerminato::apri((int) $s->c->id, null, null, $voce);
    DB::beginTransaction();
    $passo->primaDelCambio();
    $cambia();
    $finestra = $passo->dopoIlCambio();
    DB::rollBack();

    expect($finestra['genere'])->toBe('voce')->and($finestra['titolo'])->toBe('Da quando vale la nuova divisione di «Ascensore»?')
        ->and($finestra['sottotitolo'])->toBe('Prima: «Proprietà» 60 %, «Scale» 40 %. Adesso: «Proprietà» 50 %, «Scale» 50 %. Il 2026 è terminato e non è ancora approvato.')
        ->and(b3dqScelta($finestra, 'prossimo')['testo'])->toBe('Il 2026 si divide ancora 60 e 40.')
        ->and(b3dqScelta($finestra, 'anche_terminato')['testo'])->toBe('La nuova divisione vale anche per il 2026.')
        // Le cifre vanno tutte dalla stessa parte: il verso sta nel titolo, una volta sola.
        ->and(b3dqScelta($finestra, 'anche_terminato')['cifre'])->toBe([['titolo' => 'Conguaglio 2026, da versare', 'righe' => [
            ['nome' => 'Rossi', 'prima' => '€ 50,00', 'dopo' => '€ 41,00'], ['nome' => 'Verdi', 'prima' => '€ 625,68', 'dopo' => '€ 634,68']], 'altre' => null]]);
    // Niente si è scritto.
    expect(DB::table('conto_tabella_millesimale')->where('conto_id', $voce->id)->pluck('coefficiente')->map(fn ($c) => (float) $c)->all())->toBe([60.0, 40.0]);

    // «Dal 2027» scritto davvero: il 2026 resta € 50,00 e il piano 2026, ricalcolato, dà la quota di prima (€ 24,00 a Rossi).
    $passo = MillesimiConIlTerminato::apri((int) $s->c->id, 'prossimo', null, $voce);
    DB::beginTransaction();
    $passo->primaDelCambio();
    $cambia();
    expect($passo->dopoIlCambio())->toBeNull();
    DB::commit();
    expect(MillesimiConIlTerminato::conguagli($s->e->fresh())[$rossi])->toBe(5000);
    $periodo = app(\App\Services\Riparto\CompetenzaDelPiano::class)->perPiano($s->piano('Preventivo 2026'), $s->e->fresh());
    $per = app(\App\Services\CalcoloQuoteService::class)->calcolaPerGestione($s->piano('Preventivo 2026')->gestione, $s->piano('Preventivo 2026'), soloLettura: true, periodo: $periodo);
    expect((int) array_sum($per[$rossi]))->toBe(2400);
});

it('B1 — con «Anche per il 2026» la divisione nuova vale anche per il 2026: Rossi € 41,00', function () {
    $s = b3dqAscensore($this);
    $voce = $s->voci['Ascensore']['conto'];

    $passo = MillesimiConIlTerminato::apri((int) $s->c->id, 'anche_terminato', null, $voce);
    DB::beginTransaction();
    $passo->primaDelCambio();
    DB::table('conto_tabella_millesimale')->where('conto_id', $voce->id)->where('tabella_id', $s->tabelle['Proprietà']->id)->update(['coefficiente' => 50]);
    DB::table('conto_tabella_millesimale')->where('conto_id', $voce->id)->where('tabella_id', $s->tabelle['Scale']->id)->update(['coefficiente' => 50]);
    $passo->dopoIlCambio();
    DB::commit();

    expect(MillesimiConIlTerminato::conguagli($s->e->fresh())[$s->persona('rossi')->id])->toBe(4100);
});

/** La fotografia rifatta con la voce com'è adesso (dopo che la prova ha tolto una tabella). */
function b3dqRifotografa(Beta51Scenario $s): void
{
    DB::table('fotografie_dei_valori')->delete();
    DB::table('fotografie_delle_divisioni')->delete();
    DB::table('fotografie_dei_millesimi')->delete();
    MillesimiDellEsercizio::scatta($s->e->fresh(), MillesimiDellEsercizio::APERTURA);
}

/** Le tre strade della voce: le due tabelle già associate (60/40), poi Aggiorna, Associa e Dissocia dalle loro rotte, con e senza la scelta. */
function b3dqRotteDellaVoce(Beta51Scenario $s, string $quale, ?string $dal): \Illuminate\Testing\TestResponse
{
    $voce = $s->voci['Ascensore']['conto'];
    $pc = $s->gestioni['Ordinaria']['pc'];
    $base = [$s->c, $s->e, $pc, $voce];
    $chiede = ['percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0] + ($dal === null ? [] : ['dal' => $dal]);

    return match ($quale) {
        'aggiorna' => test()->actingAs($s->admin)->from('/voci')->put(route('admin.gestionale.esercizi.piani-conti.conti.aggiorna-tabella', [...$base, $s->tabelle['Proprietà']]), ['coefficiente' => 50] + $chiede),
        'dissocia' => test()->actingAs($s->admin)->from('/voci')->delete(route('admin.gestionale.esercizi.piani-conti.conti.dissocia-tabella', [...$base, $s->tabelle['Scale']]), $dal === null ? [] : ['dal' => $dal]),
        'associa' => test()->actingAs($s->admin)->from('/voci')->post(route('admin.gestionale.esercizi.piani-conti.conti.associa-tabella', $base),
            ['tabella_millesimale_id' => $s->tabelle['Scale']->id, 'coefficiente' => 40] + $chiede),
    };
}

it('le quattro strade — Aggiorna, Dissocia e Associa: senza scelta chiedono e non scrivono; con «Dal 2027» scrivono e lasciano il 2026; con «Anche per il 2026» lo cambiano', function (string $quale) {
    $legami = fn ($s) => DB::table('conto_tabella_millesimale')->where('conto_id', $s->voci['Ascensore']['conto']->id)->orderBy('id')->pluck('coefficiente', 'tabella_id')->map(fn ($c) => (float) $c)->all();
    $rossi = fn ($s) => MillesimiConIlTerminato::conguagli($s->e->fresh())[$s->persona('rossi')->id];

    $s = b3dqAscensore($this);
    if ($quale === 'associa') {
        // Si parte dalla sola «Proprietà» al 60 %, e si associa «Scale» al 40 %.
        DB::table('conto_tabella_millesimale')->where('conto_id', $s->voci['Ascensore']['conto']->id)->where('tabella_id', $s->tabelle['Scale']->id)->delete();
        b3dqRifotografa($s);
    }
    $prima = $legami($s);
    $conguaglioPrima = $rossi($s);

    // Senza scelta: la finestra, e niente scritto.
    b3dqRotteDellaVoce($s, $quale, null)->assertSessionHasNoErrors();
    $finestra = session(MillesimiConIlTerminato::FLASH);
    expect($finestra)->not->toBeNull()->and($finestra['genere'])->toBe('voce')->and($legami($s))->toBe($prima)->and($rossi($s))->toBe($conguaglioPrima);

    // «Dal 2027».
    b3dqRotteDellaVoce($s, $quale, 'prossimo')->assertSessionHasNoErrors();
    expect($legami($s))->not->toBe($prima)->and($rossi($s))->toBe($conguaglioPrima);

    // «Anche per il 2026», su un'altra copia dello scenario.
    $t = b3dqAscensore($this);
    if ($quale === 'associa') {
        DB::table('conto_tabella_millesimale')->where('conto_id', $t->voci['Ascensore']['conto']->id)->where('tabella_id', $t->tabelle['Scale']->id)->delete();
        b3dqRifotografa($t);
    }
    $conguaglioT = $rossi($t);
    b3dqRotteDellaVoce($t, $quale, 'anche_terminato')->assertSessionHasNoErrors();
    expect($rossi($t))->not->toBe($conguaglioT);
})->with(['aggiorna', 'dissocia', 'associa']);

it('«Anche per il 2026» dalle strade della voce vuole il permesso di chi modifica il condominio: senza, 403 e niente scritto; «Dal 2027» resta com\'era', function (string $quale) {
    $s = b3dqAscensore($this);
    if ($quale === 'associa') {
        DB::table('conto_tabella_millesimale')->where('conto_id', $s->voci['Ascensore']['conto']->id)->where('tabella_id', $s->tabelle['Scale']->id)->delete();
        b3dqRifotografa($s);
    }
    $s->admin->revokePermissionTo('Modifica condomini');
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $s->admin = $s->admin->fresh();
    $legami = fn () => DB::table('conto_tabella_millesimale')->where('conto_id', $s->voci['Ascensore']['conto']->id)->orderBy('id')->pluck('coefficiente', 'tabella_id')->map(fn ($c) => (float) $c)->all();
    $rossi = fn () => MillesimiConIlTerminato::conguagli($s->e->fresh())[$s->persona('rossi')->id];
    [$prima, $conguaglio] = [$legami(), $rossi()];

    b3dqRotteDellaVoce($s, $quale, 'anche_terminato')->assertForbidden();
    expect($legami())->toBe($prima)->and($rossi())->toBe($conguaglio);

    // Senza la scelta nessuna finestra: ne resta una sola, e il cambio vale «Dal 2027».
    b3dqRotteDellaVoce($s, $quale, null)->assertSessionHasNoErrors();
    expect(session(MillesimiConIlTerminato::FLASH))->toBeNull()->and($legami())->not->toBe($prima)->and($rossi())->toBe($conguaglio);
})->with(['aggiorna', 'dissocia', 'associa']);

it('la quarta strada — la scheda della voce (ContoController::update) chiede da quando valgono la nuova tabella e le nuove percentuali, e non scrive senza la scelta', function () {
    $s = b3dqScenario($this);
    $voce = $s->voci['Riscaldamento']['conto'];
    $altra = \App\Models\Tabella::create(['condominio_id' => $s->c->id, 'nome' => 'Scale', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    foreach (['3' => 500, '4' => 250, '5' => 250] as $u => $v) {
        DB::table('quote_tabella')->insert(['tabella_id' => $altra->id, 'immobile_id' => $s->unita[$u]->id, 'valore' => (float) $v, 'created_at' => now(), 'updated_at' => now()]);
    }
    // La voce è nel piano 2026 approvato: la chiusura vera ha fotografato, così non è bloccata.
    MillesimiDellEsercizio::scatta($s->e->fresh(), MillesimiDellEsercizio::APERTURA);
    $manda = fn (?string $dal) => $this->actingAs($s->admin)->from('/voci')->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$s->c, $s->e, $s->gestioni['Ordinaria']['pc'], $voce]), [
        'nome' => 'Riscaldamento', 'tipo' => 'spesa', 'isCapitolo' => false, 'isSottoConto' => false, 'importo' => '9500,00', 'tabella_millesimale_id' => $altra->id,
        'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0] + ($dal === null ? [] : ['dal' => $dal]));
    $tabellaDellaVoce = fn () => DB::table('conto_tabella_millesimale')->where('conto_id', $voce->id)->pluck('tabella_id')->map(fn ($t) => (int) $t)->all();
    $rossi = fn () => MillesimiConIlTerminato::conguagli($s->e->fresh())[$s->persona('rossi')->id];
    $prima = $rossi();

    $manda(null)->assertSessionHasNoErrors();
    expect(session(MillesimiConIlTerminato::FLASH))->not->toBeNull()->and($tabellaDellaVoce())->toBe([$s->tabelle['Riscaldamento']->id]);

    $manda('prossimo')->assertSessionHasNoErrors();
    expect($tabellaDellaVoce())->toBe([$altra->id])->and($rossi())->toBe($prima);
});

it('una voce di una tabella che la scheda non cambia (solo il nome) non chiede niente', function () {
    $s = b3dqScenario($this);
    $voce = $s->voci['Riscaldamento']['conto'];
    MillesimiDellEsercizio::scatta($s->e->fresh(), MillesimiDellEsercizio::APERTURA);

    $this->actingAs($s->admin)->from('/voci')->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$s->c, $s->e, $s->gestioni['Ordinaria']['pc'], $voce]), [
        'nome' => 'Riscaldamento centrale', 'tipo' => 'spesa', 'isCapitolo' => false, 'isSottoConto' => false, 'importo' => '9500,00',
        'tabella_millesimale_id' => $s->tabelle['Riscaldamento']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0])
        ->assertSessionHasNoErrors();

    expect(session(MillesimiConIlTerminato::FLASH))->toBeNull()->and($voce->fresh()->nome)->toBe('Riscaldamento centrale');
});

it('più esercizi terminati: una scelta sola, «Anche per il 2025 e il 2026», e riscrive tutti e due', function () {
    $s = b3dqScenario($this);
    // Il 2025, terminato, con la stessa voce e la sua spesa di € 8.000,00.
    $e2025 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'terminato']);
    legaAEsercizio($e2025, (int) $s->gestioni['Ordinaria']['g']->id);
    [$costi, $debiti] = b3dqConti($s);
    cgmSpesa($s->c, $e2025, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->voci['Riscaldamento']['conto']->id, 800000, '2025-10-01', $costi, $debiti, null, now()->format('Y-m-d H:i:s'));

    b3dqSalva($this, $s, ['3' => 700, '4' => 120, '5' => 180])->assertSessionHasNoErrors();
    $finestra = session(MillesimiConIlTerminato::FLASH);

    expect($finestra['sottotitolo'])->toBe('Tabella «Riscaldamento». Il 2025 e il 2026 sono terminati e non sono ancora approvati.')
        ->and(b3dqScelta($finestra, 'anche_terminato')['titolo'])->toBe('Anche per il 2025 e il 2026')
        ->and(b3dqScelta($finestra, 'prossimo')['testo'])->toStartWith('Il 2025 e il 2026 si dividono ancora con i millesimi di prima.');

    b3dqSalva($this, $s, ['3' => 700, '4' => 120, '5' => 180], 'anche_terminato')->assertSessionHasNoErrors();
    expect(DB::table('fotografie_dei_millesimi')->where('tipo', 'tabella')->where('oggetto_id', $s->tabelle['Riscaldamento']->id)->where('origine', 'anche_per')->pluck('esercizio_id')->sort()->values()->all())
        ->toBe(collect([$s->e->id, $e2025->id])->sort()->values()->all());
});

// ─── La stagione con il 2026 approvato (1288) ─────────────────────────────────────────────────────────────────────────────────

/**
 * Il riscaldamento dal 15/10/2026 al 15/04/2027 con la tabella dei consumi 500/500: gasolio € 1.800,00 nel 2026 e € 4.200,00 nel 2027, rate di € 3.000,00 a
 * testa. Il 2026 è nello stato dato, fotografato com'era. In più la voce «Pulizie» sulla stessa tabella, nella gestione ordinaria del 2026, con € 1.000,00
 * di spesa: le altre spese del 2026 che usano la stessa tabella.
 */
function b3dqStagione($test, string $stato2026 = 'approvato', string $quota = 'mtcubi'): array
{
    $s = bstCaso($test);
    DB::table('tabelle')->where('id', $s['tabella']->id)->update(['quota' => $quota]);
    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => $stato2026]);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    bstSpesa($s, $s['e27'], 420000, '2027-03-15');
    // «Pulizie» nella gestione ordinaria, sulla stessa tabella.
    $pcOrd = \App\Models\Gestionale\PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $s['ordinaria']->id, 'nome' => 'PC ordinaria']);
    $pulizie = \App\Models\Gestionale\Conto::create(['piano_conto_id' => $pcOrd->id, 'nome' => 'Pulizie', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 100000]);
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $pulizie->id, 'tabella_id' => $s['tabella']->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
    $s['giornale2'] = $s['giornale'];
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'gestione_id' => $s['ordinaria']->id, 'esercizio_id' => $s['e26']->id, 'data_registrazione' => '2026-06-15',
        'data_competenza' => '2026-06-15', 'numero_protocollo' => 'B3DQ-PUL', 'causale' => 'fattura', 'tipo_movimento' => 'fattura_acquisto', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $sc, 'conto_contabile_id' => $s['giornale']['costi'], 'voce_spesa_id' => $pulizie->id, 'tipo_riga' => 'dare', 'importo' => 100000, 'created_at' => now(), 'updated_at' => now()],
        ['scrittura_id' => $sc, 'conto_contabile_id' => $s['giornale']['debiti'], 'voce_spesa_id' => null, 'tipo_riga' => 'avere', 'importo' => 100000, 'created_at' => now(), 'updated_at' => now()],
    ]);
    MillesimiDellEsercizio::scatta($s['e26']->fresh(), MillesimiDellEsercizio::APERTURA);
    $test->travelTo('2027-05-10 10:00:00');
    $s['pulizie'] = $pulizie;
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Modifica condomini', 'guard_name' => 'web']);
    $test->user->givePermissionTo('Modifica condomini');

    return $s;
}

/** I consumi 700/300 scritti a maggio, dalla pagina della tabella. */
function b3dqConsumi($test, array $s, ?string $dal, int $rossi = 700, int $bianchi = 300)
{
    $quote = DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->get()->keyBy('immobile_id');
    $righe = [['id' => (int) $quote[$s['immobili']['A']->id]->id, 'immobile' => ['id' => $s['immobili']['A']->id], 'valore' => $rossi],
        ['id' => (int) $quote[$s['immobili']['B']->id]->id, 'immobile' => ['id' => $s['immobili']['B']->id], 'valore' => $bianchi]];

    return $test->actingAs($test->user)->from('/millesimi')->put(route('admin.gestionale.tabelle.quote.update', [$s['c'], $s['tabella']]),
        ['quote' => $righe, 'created_by' => $test->user->id, 'updated_by' => $test->user->id] + ($dal === null ? [] : ['dal' => $dal]));
}

/** Quanto spetta a una persona, per gestione e tutte le unità, e il suo conguaglio, nel consuntivo di un esercizio. @return array{a: int, conguaglio: int} */
function b3dqPersona(array $s, \App\Models\Esercizio $e, int $gestioneId, string $chi): array
{
    $letto = (new ConsuntivoPerPersona())->perEsercizio($e->fresh());
    $r = ['a' => 0, 'conguaglio' => 0];
    foreach ($letto['persone'][$gestioneId][$s['persone'][$chi]->id] ?? [] as $riga) {
        $r['a'] += (int) $riga['a'];
        $r['conguaglio'] += (int) $riga['conguaglio'];
    }

    return $r;
}

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']));
    $this->user = \App\Models\User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

it('1288 — con il 2026 approvato la finestra compare per la stagione ancora aperta: «Per tutto il riscaldamento 2026/27» € 1.200,00 e «Solo dal 2027» € 840,00', function () {
    $s = b3dqStagione($this);

    b3dqConsumi($this, $s, null)->assertSessionHasNoErrors();
    $finestra = session(MillesimiConIlTerminato::FLASH);

    expect($finestra)->not->toBeNull()->and($finestra['genere'])->toBe('consumi')
        ->and($finestra['sottotitolo'])->toBe('Tabella «Riscaldamento», in metri cubi. Il 2026 è approvato, ma il riscaldamento 2026/27 si conguaglia nel 2027, e una parte della spesa è del 2026.')
        ->and($finestra['scelte'][0]['valore'])->toBe('anche_terminato')->and($finestra['scelte'][0]['titolo'])->toBe('Per tutto il riscaldamento 2026/27')
        ->and($finestra['scelte'][0]['consigliata'])->toBeTrue()
        ->and($finestra['scelte'][0]['testo'])->toBe('Anche per la parte spesa nel 2026.')
        ->and($finestra['scelte'][0]['cifre'])->toBe([['titolo' => 'Conguaglio del riscaldamento 2026/27, nel rendiconto 2027', 'righe' => [
            ['nome' => 'Rossi', 'prima' => '€ 0,00', 'dopo' => 'da versare € 1.200,00'], ['nome' => 'Bianchi', 'prima' => '€ 0,00', 'dopo' => 'a credito € 1.200,00']], 'altre' => null]])
        ->and($finestra['scelte'][1]['titolo'])->toBe('Solo dal 2027')
        ->and($finestra['scelte'][1]['testo'])->toBe('La parte del 2026 si divide ancora con i consumi di prima.')
        ->and($finestra['scelte'][1]['cifre'][0]['righe'])->toBe([
            ['nome' => 'Rossi', 'prima' => '€ 0,00', 'dopo' => 'da versare € 840,00'], ['nome' => 'Bianchi', 'prima' => '€ 0,00', 'dopo' => 'a credito € 840,00']])
        ->and($finestra['nota'])->toBe('Il rendiconto 2026 approvato non cambia: non aveva ancora diviso quella spesa.');
    // Niente scritto.
    expect(DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->orderBy('id')->pluck('valore')->map(fn ($v) => (float) $v)->all())->toBe([500.0, 500.0]);
});

it('1288 — «Per tutto il riscaldamento 2026/27»: Rossi € 4.200,00 sulla stagione, la fotografia della sola stagione per il 2026, e le altre spese del 2026 sulla stessa tabella ferme', function () {
    $s = b3dqStagione($this);
    $g = (int) $s['g']->id;
    $ordinariaPrima = b3dqPersona($s, $s['e26'], (int) $s['ordinaria']->id, 'rossi');
    expect($ordinariaPrima['a'])->toBe(50000);

    b3dqConsumi($this, $s, 'anche_terminato')->assertSessionHasNoErrors();

    $stagione = b3dqPersona($s, $s['e27'], $g, 'rossi');
    expect($stagione['a'])->toBe(420000)->and($stagione['conguaglio'])->toBe(120000)
        // La fotografia del 2026 per la stagione, con il suo giorno e la sua origine: quella di tutte non si tocca.
        ->and(DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s['e26']->id)->where('tipo', 'tabella')->where('oggetto_id', $s['tabella']->id)->where('gestione_id', $g)->value('origine'))->toBe('anche_per')
        ->and(DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s['e26']->id)->where('tipo', 'tabella')->where('oggetto_id', $s['tabella']->id)->where('gestione_id', 0)->count())->toBe(1)
        // Il rendiconto 2026 approvato e le altre spese sulla stessa tabella non cambiano.
        ->and(b3dqPersona($s, $s['e26'], (int) $s['ordinaria']->id, 'rossi'))->toBe($ordinariaPrima);
});

it('1288 — «Solo dal 2027»: il 2026 della stagione resta con i consumi di prima, Rossi € 900,00 + € 2.940,00 = € 3.840,00', function () {
    $s = b3dqStagione($this);

    b3dqConsumi($this, $s, 'prossimo')->assertSessionHasNoErrors();

    $stagione = b3dqPersona($s, $s['e27'], (int) $s['g']->id, 'rossi');
    expect($stagione['a'])->toBe(384000)->and($stagione['conguaglio'])->toBe(84000);
});

it('1288 — con il 2026 approvato e la stagione già conguagliata (il 2027 approvato) la finestra non c\'è, e «Anche per…» non scrive niente', function () {
    $s = b3dqStagione($this);
    DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => 'approvato']);
    $fotografie = b3dqFotografie();

    b3dqConsumi($this, $s, null)->assertSessionHasNoErrors();
    expect(session(MillesimiConIlTerminato::FLASH))->toBeNull();

    $s2 = b3dqStagione($this);
    DB::table('esercizi')->where('id', $s2['e27']->id)->update(['stato' => 'approvato']);
    b3dqConsumi($this, $s2, 'anche_terminato')->assertSessionHasNoErrors();
    expect(DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s2['e26']->id)->where('origine', 'anche_per')->count())->toBe(0);
});

it('1288 — con il 2026 terminato e non approvato la finestra è quella dell\'anno: «Anche per il 2026» riscrive la riga di tutte, e la stagione ha i consumi nuovi anche per il 2026', function () {
    $s = b3dqStagione($this, 'terminato');

    b3dqConsumi($this, $s, null)->assertSessionHasNoErrors();
    $finestra = session(MillesimiConIlTerminato::FLASH);
    expect($finestra['sottotitolo'])->toBe('Tabella «Riscaldamento», in metri cubi. Il 2026 è terminato e non è ancora approvato.')
        ->and(b3dqScelta($finestra, 'anche_terminato')['titolo'])->toBe('Anche per il 2026');

    b3dqConsumi($this, $s, 'anche_terminato')->assertSessionHasNoErrors();
    expect(DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s['e26']->id)->where('tipo', 'tabella')->where('oggetto_id', $s['tabella']->id)->pluck('gestione_id')->map(fn ($g) => (int) $g)->all())->toBe([0])
        ->and(b3dqPersona($s, $s['e27'], (int) $s['g']->id, 'rossi')['a'])->toBe(420000);
});

// ─── Lo spostamento sull'usufruttuario non tocca gli anni fatti ───────────────────────────────────────────────────────────────

it('lo spostamento delle voci sull\'«Usufruttuario» fotografa gli anni terminati prima di riscrivere: nella fotografia la voce resta sul «Proprietario» e il conguaglio 2026 non cambia', function () {
    $s = b3dqScenario($this);
    $legame = (int) DB::table('conto_tabella_millesimale')->where('conto_id', $s->voci['Riscaldamento']['conto']->id)->value('id');
    expect(b3dqFotografie())->toBe(0);

    app(\App\Services\Subentro\VociDaSpostare::class)->sposta([['id' => $legame, 'conto' => 'Riscaldamento', 'tabella' => 'Riscaldamento', 'gestione' => 'Ordinaria']]);

    expect(DB::table('conto_tabella_ripartizioni')->where('conto_tabella_millesimale_id', $legame)->pluck('soggetto')->all())->toBe(['usufruttuario']);
    $foto = DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s->e->id)->where('tipo', 'voce')->where('oggetto_id', $s->voci['Riscaldamento']['conto']->id)->first();
    expect($foto)->not->toBeNull()
        ->and(json_decode((string) DB::table('fotografie_delle_divisioni')->where('fotografia_id', $foto->id)->value('ripartizioni'), true)[0]['soggetto'])->toBe('proprietario')
        ->and(b3dqConguaglio($s, 'rossi'))->toBe(5000);
});

// ─── «Il 2026 ha i suoi millesimi» e «Usa questi anche per il 2026» ───────────────────────────────────────────────────────────

it('la pagina dei millesimi porta la riga: dopo «Dal 2027» il 2026 ha i suoi millesimi, con le due unità diverse', function () {
    $s = b3dqScenario($this);
    $pagina = fn () => $this->actingAs($s->admin)->get(route('admin.gestionale.tabelle.quote.index', [$s->c, $s->tabelle['Riscaldamento']]));

    $pagina()->assertInertia(fn ($p) => $p->where('daQuandoRiga', null));

    b3dqSalva($this, $s, ['3' => 700, '4' => 120, '5' => 180], 'prossimo')->assertSessionHasNoErrors();

    $pagina()->assertInertia(fn ($p) => $p->where('daQuandoRiga.genere', 'millesimi')->where('daQuandoRiga.righe.0.nome', '2026')->where('daQuandoRiga.righe.0.approvato', false)
        ->where('daQuandoRiga.righe.0.unita_diverse', 2)->where('daQuandoRiga.puo_usarli', true)->where('daQuandoRiga.prossimo', '2027')
        ->where('daQuandoRiga.righe.0.valori.'.$s->unita['4']->id, '100.00')->where('daQuandoRiga.righe.0.valori.'.$s->unita['3']->id, '700.00')
        ->where('daQuandoRiga.righe.0.diversi', [$s->unita['4']->id, $s->unita['5']->id]));
});

it('«Usa questi anche per il 2026»: al primo passo la finestra con le cifre (Rossi € 50,00 → € 250,00) e niente scritto; al secondo il 2026 si riscrive e la riga sparisce', function () {
    $s = b3dqScenario($this);
    b3dqSalva($this, $s, ['3' => 700, '4' => 120, '5' => 180], 'prossimo')->assertSessionHasNoErrors();
    $rotta = route('admin.gestionale.tabelle.quote.usa-anche', [$s->c, $s->tabelle['Riscaldamento']]);

    $this->actingAs($s->admin)->from('/millesimi')->post($rotta)->assertSessionHasNoErrors();
    $finestra = session(MillesimiConIlTerminato::FLASH);
    expect(b3dqScelta($finestra, 'anche_terminato')['cifre'][0]['righe'])->toBe([
        ['nome' => 'Rossi', 'prima' => 'da versare € 50,00', 'dopo' => 'da versare € 250,00'], ['nome' => 'Bianchi', 'prima' => 'da versare € 100,00', 'dopo' => 'a credito € 100,00']])
        ->and(b3dqConguaglio($s, 'rossi'))->toBe(5000);

    $this->actingAs($s->admin)->from('/millesimi')->post($rotta, ['dal' => 'anche_terminato'])->assertSessionHasNoErrors();
    expect(b3dqConguaglio($s, 'rossi'))->toBe(25000)->and(b3dqConguaglio($s, 'bianchi'))->toBe(-10000);
    $this->actingAs($s->admin)->get(route('admin.gestionale.tabelle.quote.index', [$s->c, $s->tabelle['Riscaldamento']]))->assertInertia(fn ($p) => $p->where('daQuandoRiga', null));
    $riga = DB::table('registro_modifiche')->orderByDesc('id')->first();
    expect($riga->riepilogo)->toContain('anche per il 2026');

    // Il doppio clic, o la finestra lasciata aperta: non c'è più niente da riscrivere, e il messaggio non dice «Fatto».
    $quante = DB::table('registro_modifiche')->count();
    $this->actingAs($s->admin)->from('/millesimi')->post($rotta, ['dal' => 'anche_terminato'])->assertSessionHasNoErrors();
    expect(session('message')['message'])->toBe('Non è cambiato niente: gli anni fatti hanno già questi dati, o sono approvati.')->and(DB::table('registro_modifiche')->count())->toBe($quante);
});

it('«Usa questi anche per il 2026» senza il permesso «Modifica condomini» è rifiutato', function () {
    $s = b3dqScenario($this);
    b3dqSalva($this, $s, ['3' => 700, '4' => 120, '5' => 180], 'prossimo')->assertSessionHasNoErrors();
    $s->admin->revokePermissionTo('Modifica condomini');
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

    $this->actingAs($s->admin->fresh())->post(route('admin.gestionale.tabelle.quote.usa-anche', [$s->c, $s->tabelle['Riscaldamento']]), ['dal' => 'anche_terminato'])->assertForbidden();
    expect(b3dqConguaglio($s, 'rossi'))->toBe(5000);
});

it('con il 2026 approvato la riga resta leggibile ma il gesto non c\'è, e la rotta non riscrive niente', function () {
    $s = b3dqScenario($this);
    b3dqSalva($this, $s, ['3' => 700, '4' => 120, '5' => 180], 'prossimo')->assertSessionHasNoErrors();
    DB::table('rendiconto_versioni')->insert(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'numero' => 1, 'stato' => 'approvata', 'forma' => 1, 'cifre' => '{}',
        'calcolato_il' => now(), 'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($s->admin)->get(route('admin.gestionale.tabelle.quote.index', [$s->c, $s->tabelle['Riscaldamento']]))
        ->assertInertia(fn ($p) => $p->where('daQuandoRiga.righe.0.approvato', true)->where('daQuandoRiga.puo_usarli', false));
    $this->actingAs($s->admin)->from('/millesimi')->post(route('admin.gestionale.tabelle.quote.usa-anche', [$s->c, $s->tabelle['Riscaldamento']]), ['dal' => 'anche_terminato']);
    expect(b3dqConguaglio($s, 'rossi'))->toBe(5000);
    expect(session('message')['message'])->toContain('o sono approvati')->not->toContain('Fatto');
});

it('1288 — con il 2026 approvato e la stagione ancora aperta il gesto c\'è: «Usa questi anche per…» dà Rossi € 4.200,00 sulla stagione', function () {
    $s = b3dqStagione($this);
    b3dqConsumi($this, $s, 'prossimo')->assertSessionHasNoErrors();
    $pagina = $this->actingAs($this->user)->get(route('admin.gestionale.tabelle.quote.index', [$s['c'], $s['tabella']]));
    $pagina->assertInertia(fn ($p) => $p->where('daQuandoRiga.righe.0.approvato', true)->where('daQuandoRiga.puo_usarli', true));

    $rotta = route('admin.gestionale.tabelle.quote.usa-anche', [$s['c'], $s['tabella']]);
    $this->actingAs($this->user)->from('/millesimi')->post($rotta)->assertSessionHasNoErrors();
    expect(session(MillesimiConIlTerminato::FLASH)['scelte'][0]['cifre'][0]['righe'][0]['dopo'])->toContain('€ 1.200,00');
    $this->actingAs($this->user)->from('/millesimi')->post($rotta, ['dal' => 'anche_terminato'])->assertSessionHasNoErrors();
    expect(b3dqPersona($s, $s['e27'], (int) $s['g']->id, 'rossi')['a'])->toBe(420000);
});

it('la riga della voce: la sua pagina la legge in JSON, e dopo «Dal 2027» dice la divisione di prima e quella di adesso', function () {
    $s = b3dqAscensore($this);
    $voce = $s->voci['Ascensore']['conto'];
    $rotta = route('admin.gestionale.esercizi.piani-conti.conti.da-quando', [$s->c, $s->e, $s->gestioni['Ordinaria']['pc'], $voce]);
    $this->actingAs($s->admin)->getJson($rotta)->assertOk()->assertJsonPath('riga', null);

    b3dqRotteDellaVoce($s, 'aggiorna', 'prossimo')->assertSessionHasNoErrors();
    $r = $this->actingAs($s->admin)->getJson($rotta)->assertOk();
    expect($r->json('riga.genere'))->toBe('voce')->and($r->json('riga.righe.0.prima'))->toContain('«Proprietà» 60 %')->and($r->json('riga.righe.0.adesso'))->toContain('«Proprietà» 50 %');
});

// ─── Le cifre della stagione non finita, l'esercizio della fine che non c'è, i nomi, la misura, il doppio salvataggio ──────────

/** Il riscaldamento dal 15/10/2026 al 15/04/2027 (rate € 6.000,00, Rossi e Bianchi 500/500), gasolio di dicembre € 1.800,00, il 15/01/2027 con il 2026 nello stato dato. */
function b3dqStagioneAperta($test, string $stato2026 = 'terminato', bool $conIlDuemilaventisette = true): array
{
    $s = bstCaso($test, $conIlDuemilaventisette ? [] : ['esercizi' => [['2026', '2026-01-01', '2026-12-31']]]);
    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => $stato2026]);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    $test->travelTo('2027-01-15 10:00:00');
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Modifica condomini', 'guard_name' => 'web']);
    $test->user->givePermissionTo('Modifica condomini');

    return $s;
}

it('1288 — una stagione non ancora finita: la finestra dice la parte di spesa già fatta, non un conguaglio del 2026 che non esiste (Rossi € 900,00 → € 1.080,00)', function () {
    $s = b3dqStagioneAperta($this);

    b3dqConsumi($this, $s, null, 600, 400)->assertSessionHasNoErrors();
    $finestra = session(MillesimiConIlTerminato::FLASH);

    expect($finestra)->not->toBeNull()
        ->and(b3dqScelta($finestra, 'anche_terminato')['testo'])->toBe('È la correzione di un errore.')
        // È una parte di spesa, non un conguaglio: il gruppo non dice né «da versare» né «a credito».
        ->and(b3dqScelta($finestra, 'anche_terminato')['cifre'])->toBe([['titolo' => 'Spese 2026 del riscaldamento 2026/27, che si conguaglia nel 2027', 'righe' => [
            ['nome' => 'Rossi', 'prima' => '€ 900,00', 'dopo' => '€ 1.080,00'], ['nome' => 'Bianchi', 'prima' => '€ 900,00', 'dopo' => '€ 720,00']], 'altre' => null]])
        ->and(b3dqScelta($finestra, 'prossimo')['testo'])->toBe('Il 2026 si divide ancora con i millesimi di prima. La parte di Rossi nelle spese del 2026 resta € 900,00.')
        ->and(DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->orderBy('id')->pluck('valore')->map(fn ($v) => (float) $v)->all())->toBe([500.0, 500.0]);
});

it('1288 — l\'esercizio della fine non c\'è ancora: il cambio non si salva in silenzio come «Dal 2027», chiede con le stesse cifre', function () {
    $s = b3dqStagioneAperta($this, 'terminato', false);

    b3dqConsumi($this, $s, null, 600, 400)->assertSessionHasNoErrors();
    $finestra = session(MillesimiConIlTerminato::FLASH);

    expect($finestra)->not->toBeNull()
        ->and(b3dqScelta($finestra, 'anche_terminato')['cifre'][0])->toMatchArray(['titolo' => 'Spese 2026 del riscaldamento 2026/27, che si conguaglia nel 2027'])
        ->and(b3dqScelta($finestra, 'anche_terminato')['cifre'][0]['righe'][0])->toBe(['nome' => 'Rossi', 'prima' => '€ 900,00', 'dopo' => '€ 1.080,00'])
        ->and(DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->orderBy('id')->pluck('valore')->map(fn ($v) => (float) $v)->all())->toBe([500.0, 500.0]);

    b3dqConsumi($this, $s, 'anche_terminato', 600, 400)->assertSessionHasNoErrors();
    expect(DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->orderBy('id')->pluck('valore')->map(fn ($v) => (float) $v)->all())->toBe([600.0, 400.0]);
});

it('1288 — la stagione già finita con il 2026 solo terminato: la frase dice di che conguaglio parla', function () {
    $s = b3dqStagioneAperta($this);
    bstSpesa($s, $s['e27'], 420000, '2027-03-15');
    $this->travelTo('2027-05-10 10:00:00');

    b3dqConsumi($this, $s, null, 600, 400)->assertSessionHasNoErrors();
    $finestra = session(MillesimiConIlTerminato::FLASH);

    $gruppo = collect(b3dqScelta($finestra, 'anche_terminato')['cifre'])->firstWhere('titolo', 'Conguaglio del riscaldamento 2026/27, nel rendiconto 2027');
    expect($gruppo['righe'])->toBe([['nome' => 'Rossi', 'prima' => '€ 0,00', 'dopo' => 'da versare € 600,00'], ['nome' => 'Bianchi', 'prima' => '€ 0,00', 'dopo' => 'a credito € 600,00']]);
});

it('3 — il nome della stagione: gli anni solo se il nome non li ha già, presi dalle date della gestione; il resto come «la gestione «X»»', function () {
    $nome = function (string $nome, string $dal, string $al) {
        $g = new \App\Models\Gestione(['nome' => $nome, 'data_inizio' => $dal, 'data_fine' => $al]);
        $m = new ReflectionMethod(MillesimiConIlTerminato::class, 'stagione');
        $m->setAccessible(true);

        return $m->invoke(null, $g);
    };

    expect($nome('Riscaldamento 2025/2026', '2025-10-15', '2026-04-15')['il'])->toBe('il riscaldamento 2025/2026');
    expect($nome('Riscaldamento', '2026-10-15', '2027-04-15'))->toBe(['il' => 'il riscaldamento 2026/27', 'del' => 'del riscaldamento 2026/27', 'per_tutto' => 'Per tutto il riscaldamento 2026/27']);
    expect($nome('Ordinaria scala B', '2026-10-15', '2027-04-15'))->toBe(['il' => 'la gestione «Ordinaria scala B»', 'del' => 'della gestione «Ordinaria scala B»', 'per_tutto' => 'Per tutta la gestione «Ordinaria scala B»']);
});

it('4 — il sottotitolo dei consumi dice la misura: metri cubi, kilowatt, persone', function (string $quota, string $misura) {
    $s = b3dqScenario($this, tipoQuota: $quota, valori: ['4' => 100, '5' => 100], preventivo: 100000, spesa: 100000);

    b3dqSalva($this, $s, ['4' => 120, '5' => 80])->assertSessionHasNoErrors();

    expect(session(MillesimiConIlTerminato::FLASH)['sottotitolo'])->toStartWith('Tabella «Riscaldamento», ' . $misura . '. Il 2026 è terminato');
})->with([['mtcubi', 'in metri cubi'], ['kwatt', 'in kilowatt'], ['persone', 'in persone']]);

it('5 — fra la finestra e «Salva» un altro approva il 2026: «Anche per il 2026» non riscrive la fotografia di un anno approvato', function () {
    $s = b3dqScenario($this);
    $passo = MillesimiConIlTerminato::apri((int) $s->c->id, 'anche_terminato', tabella: $s->tabelle['Riscaldamento']);
    // Dopo l'apertura della richiesta e prima della scrittura, l'altro amministratore approva il rendiconto 2026.
    DB::table('rendiconto_versioni')->insert(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'numero' => 1, 'stato' => 'approvata', 'forma' => 1, 'cifre' => '{}',
        'calcolato_il' => now(), 'created_at' => now(), 'updated_at' => now()]);

    DB::beginTransaction();
    $passo->primaDelCambio();
    DB::table('quote_tabella')->where('tabella_id', $s->tabelle['Riscaldamento']->id)->where('immobile_id', $s->unita['4']->id)->update(['valore' => 120]);
    $passo->dopoIlCambio();
    DB::commit();

    expect(DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s->e->id)->where('origine', 'anche_per')->count())->toBe(0)
        ->and(b3dqConguaglio($s, 'rossi'))->toBe(5000);
});
