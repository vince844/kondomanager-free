<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, Coda 983 (decisione 1189): il passaggio su un'ordinaria a cavallo di due esercizi conta la stagione intera.
 *
 * Il riscaldamento dal 01/10/2025 al 30/09/2026 ha il piano del 2025: 12 rate da € 500,00, Rossi (interno A) e Bianchi (interno B) a metà, € 3.000,00
 * a testa. La competenza del piano è tagliata all'esercizio, dal 01/10 al 31/12/2025, e il motore congela quel taglio sulle righe del riparto. Rossi vende a
 * Verdi dal 01/01/2026: prima la coppia era di € 2.250,00 (a Rossi tutta la quota, le nove bozze a Verdi). Ora la quota di Rossi è 92/365 di € 3.000,00,
 * € 756,16; ha avuto le rate 1–3, € 750,00, e la coppia è di € 6,16.
 *
 * Il condominio ha anche la sua gestione ordinaria dell'anno, la prima: è lei a restare annuale, il riscaldamento è la stagione (`StagioneDelPiano`).
 * Il consuntivo resta sul taglio: `CompetenzaDelPiano::perPiano` non cambia.
 */

use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Models\Tabella;
use App\Models\User;
use App\Services\Riparto\CompetenzaDelPiano;
use App\Services\Riparto\StagioneDelPiano;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/../GestionaleTestHelpers.php';
require_once __DIR__.'/../LetturaDebitiProva.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']));
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

/**
 * Il condominio con la sua ordinaria dell'anno e il riscaldamento, il piano del 2025 generato e le rate 1–3 emesse; poi il 2025 terminato e il 2026 in
 * corso, con il riscaldamento agganciato dal 01/01 al 30/09/2026.
 *
 * @param 'proprietario'|'usufrutto' $interno A: Rossi proprietario, oppure Rossi usufruttuario e Neri nudo proprietario
 */
function pnsCaso($test, string $interno = 'proprietario', ?string $dataFineStagione = '2026-09-30'): array
{
    $test->travelTo('2025-09-20 10:00:00');
    $c = Condominio::factory()->create();
    $e25 = Esercizio::factory()->create(['condominio_id' => $c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'aperto']);
    $ordinaria = Gestione::factory()->create(['condominio_id' => $c->id, 'nome' => 'Gestione ordinaria', 'tipo' => 'ordinaria', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31']);
    legaAEsercizio($e25, $ordinaria->id);
    $g = Gestione::factory()->create(['condominio_id' => $c->id, 'nome' => 'Riscaldamento 2025/2026', 'tipo' => 'ordinaria', 'data_inizio' => '2025-10-01', 'data_fine' => $dataFineStagione]);
    legaAEsercizio($e25, $g->id);
    DB::table('esercizio_gestione')->where('esercizio_id', $e25->id)->where('gestione_id', $g->id)->update(['data_inizio' => '2025-10-01', 'data_fine' => '2025-12-31']);
    $pc = PianoConto::create(['condominio_id' => $c->id, 'gestione_id' => $g->id, 'nome' => 'PC Riscaldamento']);
    $voce = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Gasolio', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 600000]);
    $tabella = Tabella::create(['condominio_id' => $c->id, 'nome' => 'Riscaldamento', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $voce->id, 'tabella_id' => $tabella->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => $interno === 'usufrutto' ? 'usufruttuario' : 'proprietario', 'percentuale' => 100,
        'created_at' => now(), 'updated_at' => now()]);
    $banca = ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.20', 'nome' => 'Crediti verso condomini', 'tipo' => 'attivo', 'ruolo' => 'crediti_condomini', 'categoria' => 'crediti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.10', 'nome' => 'Anticipi', 'tipo' => 'passivo', 'ruolo' => 'anticipi_condomini', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.20', 'nome' => 'Gestione rate', 'tipo' => 'passivo', 'ruolo' => 'gestione_rate', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '30.10', 'nome' => 'Passate gestioni', 'tipo' => 'passivo', 'ruolo' => 'passate_gestioni', 'categoria' => 'debiti']);
    $cassa = Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);

    $persone = [];
    $immobili = [];
    $righe = [];
    $titolari = $interno === 'usufrutto'
        ? [['A', 'rossi', 'usufruttuario'], ['A', 'neri', 'nuda_proprietario'], ['B', 'bianchi', 'proprietario']]
        : [['A', 'rossi', 'proprietario'], ['B', 'bianchi', 'proprietario']];
    foreach ($titolari as [$nome, $chi, $tipologia]) {
        if (! isset($immobili[$nome])) {
            $immobili[$nome] = Immobile::create(['condominio_id' => $c->id, 'tipo' => 'appartamento', 'codice_immobile' => "PNS-{$c->id}-{$nome}", 'nome' => "Interno {$nome}", 'interno' => $nome]);
            DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $immobili[$nome]->id, 'valore' => 500.0, 'created_at' => now(), 'updated_at' => now()]);
        }
        $persone[$chi] = tap(Anagrafica::forceCreate(['nome' => ucfirst($chi), 'email' => "pns-{$chi}{$c->id}@test.it", 'indirizzo' => 'Via Roma 1',
            'codice_fiscale' => strtoupper(str_pad($chi, 6, 'X')) . str_pad((string) $c->id, 10, '0', STR_PAD_LEFT)]), fn ($a) => $a->condomini()->syncWithoutDetaching([$c->id]));
        $righe[$chi] = DB::table('anagrafica_immobile')->insertGetId(['anagrafica_id' => $persone[$chi]->id, 'immobile_id' => $immobili[$nome]->id, 'tipologia' => $tipologia, 'quota' => 100,
            'attivo' => true, 'data_inizio' => '2019-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    }
    $piano = PianoRate::create([
        'gestione_id' => $g->id, 'condominio_id' => $c->id, 'esercizio_id' => $e25->id, 'nome' => 'Riscaldamento 2025/2026', 'stato' => 'approvato', 'tipo' => 'ordinario',
        'numero_rate' => 12, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2025-10-05', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false,
    ]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $e25);
    $s = compact('c', 'e25', 'ordinaria', 'g', 'voce', 'immobili', 'persone', 'piano', 'cassa', 'righe');

    $test->travelTo('2025-12-20 10:00:00');
    lcdEmetti($test, $s, [1, 2, 3], '2025-10-01');

    // L'apertura del 2026: il 2025 terminato, il 2026 in corso con la sua ordinaria, il riscaldamento agganciato dal 01/01 al 30/09/2026.
    $test->travelTo('2026-01-03 10:00:00');
    DB::table('esercizi')->where('id', $e25->id)->update(['stato' => 'terminato']);
    $e26 = Esercizio::factory()->create(['condominio_id' => $c->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'aperto']);
    legaAEsercizio($e26, $ordinaria->id);
    legaAEsercizio($e26, $g->id);
    DB::table('esercizio_gestione')->where('esercizio_id', $e26->id)->where('gestione_id', $g->id)->update(['data_inizio' => '2026-01-01', 'data_fine' => '2026-09-30']);
    $s['e26'] = $e26;

    return $s;
}

function pnsPersona(array &$s, string $chi): Anagrafica
{
    $p = Anagrafica::forceCreate(['nome' => ucfirst($chi), 'email' => "pns-{$chi}{$s['c']->id}@test.it", 'indirizzo' => 'Via Verdi 1',
        'codice_fiscale' => strtoupper(str_pad($chi, 6, 'X')) . str_pad((string) $s['c']->id, 10, '0', STR_PAD_LEFT)]);
    $p->condomini()->syncWithoutDetaching([$s['c']->id]);
    $s['persone'][$chi] = $p;

    return $p;
}

function pnsVendita(array $s, string $decorrenza): array
{
    return ['tipo' => 'vendita', 'riga_uscente_id' => $s['righe']['rossi'], 'anagrafica_entrante_id' => $s['persone']['verdi']->id, 'decorrenza' => $decorrenza,
        'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => true, 'copia_autentica_il' => $decorrenza,
        'estremi_titolo' => 'atto notaio Bruni, rep. 7', 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Rogito letto, il pannello pure'];
}

/** L'anteprima del passaggio: le coppie per persona (centesimi, con il segno della coppia) e il primo gruppo per gestione. */
function pnsAnteprima($test, array $s, array $dati): array
{
    $r = $test->actingAs($test->user)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s['c'], $s['immobili']['A']]), $dati);
    $r->assertOk();
    $j = $r->json();

    return ['coppie' => $j['rate']['conguaglio']['coppie'] ?? [], 'per_gestione' => $j['rate']['conguaglio']['per_gestione'] ?? [], 'tutto' => $j['rate'] ?? null];
}

/** Le righe di saldo scritte dal passaggio sul riscaldamento, per persona (centesimi, positivo = debito). */
function pnsSaldi(array $s): array
{
    $nomi = collect($s['persone'])->mapWithKeys(fn ($p, $chi) => [(int) $p->id => $chi]);

    return DB::table('saldi')->where('condominio_id', $s['c']->id)->whereNotNull('subentro_id')->where('gestione_id', $s['g']->id)->get(['anagrafica_id', 'saldo_iniziale'])
        ->mapWithKeys(fn ($r) => [$nomi[(int) $r->anagrafica_id] => (int) $r->saldo_iniziale])->sortKeys()->all();
}

it('Coda 983 — rogito del 31/12/2025, Rossi vende a Verdi dal 01/01/2026: la quota di Rossi è 92/365 di € 3.000,00, € 756,16, e la coppia è di € 6,16', function () {
    $s = pnsCaso($this);
    pnsPersona($s, 'verdi');
    $a = pnsAnteprima($this, $s, pnsVendita($s, '2026-01-01'));

    // Prima: € 2.250,00, le nove bozze a Verdi e i suoi giorni a zero (il piano diviso sui 92 giorni del taglio).
    expect(collect($a['coppie'])->where('gestione_id', $s['g']->id)->sum('importo'))->toBe(-616)
        ->and($a['per_gestione'])->toHaveCount(1)
        ->and($a['per_gestione'][0]['importo'])->toBe(-616)
        ->and([$a['per_gestione'][0]['giorni_uscente'], $a['per_gestione'][0]['giorni_entrante'], $a['per_gestione'][0]['giorni_periodo']])->toBe([92, 273, 365])
        ->and($a['per_gestione'][0]['periodo'])->toBe([['dal' => '2025-10-01', 'al' => '2026-09-30']]);
    expect(collect($a['tutto']['frasi'])->first(fn ($f) => str_contains($f, 'credito € 6,16 a Verdi')))->toContain('92 a Rossi, 273 a Verdi');

    $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['immobili']['A']]), pnsVendita($s, '2026-01-01'))
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(pnsSaldi($s))->toBe(['rossi' => 616, 'verdi' => -616]);
});

it('Coda 983 — vendita a metà stagione, dal 01/04/2026 con le rate 1–6 emesse: a Rossi 182 giorni, a Verdi 183, e Verdi deve € 4,11', function () {
    $s = pnsCaso($this);
    $this->travelTo('2026-03-20 10:00:00');
    lcdEmetti($this, $s, [4, 5, 6], '2026-01-05');
    $this->travelTo('2026-04-02 10:00:00');
    pnsPersona($s, 'verdi');
    $a = pnsAnteprima($this, $s, pnsVendita($s, '2026-04-01'));

    // La parte di Verdi: 183/365 di € 3.000,00 = € 1.504,11; le sei bozze a suo nome valgono € 1.500,00. Sul taglio (92 giorni) la vendita stava
    // fuori dal periodo del piano, e a Verdi andavano le bozze senza nessun giorno.
    expect($a['per_gestione'])->toHaveCount(1)
        ->and($a['per_gestione'][0]['importo'])->toBe(411)
        ->and([$a['per_gestione'][0]['giorni_uscente'], $a['per_gestione'][0]['giorni_entrante'], $a['per_gestione'][0]['giorni_periodo']])->toBe([182, 183, 365]);

    $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['immobili']['A']]), pnsVendita($s, '2026-04-01'))
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(pnsSaldi($s))->toBe(['rossi' => -411, 'verdi' => 411]);
});

it('Coda 983 — l\'usufrutto di Rossi finisce il 31/03/2026, Neri torna proprietario pieno dal 01/04: a Neri 183 giorni della stagione, € 1.504,11', function () {
    $s = pnsCaso($this, 'usufrutto');
    $this->travelTo('2026-03-20 10:00:00');
    lcdEmetti($this, $s, [4, 5, 6], '2026-01-05');
    $dati = ['tipo' => 'usufrutto', 'sottotipo' => 'estinzione', 'riga_uscente_id' => $s['righe']['rossi'], 'decorrenza' => '2026-04-01', 'quota' => 100,
        'tipologia' => 'proprietario', 'copia_autentica' => false, 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Certificato di morte letto'];
    $a = pnsAnteprima($this, $s, $dati);

    // Nella fine dell'usufrutto le sei quote non emesse restano a Rossi (il piano non si ricalcola), e la coppia è tutta la parte di Neri: 183/365 di
    // € 3.000,00, € 1.504,11. Sul taglio Neri non aveva giorni nel periodo del piano, e la coppia era zero: Rossi pagava la stagione intera.
    expect($a['per_gestione'])->toHaveCount(1)
        ->and($a['per_gestione'][0]['importo'])->toBe(150411)
        ->and([$a['per_gestione'][0]['giorni_uscente'], $a['per_gestione'][0]['giorni_entrante'], $a['per_gestione'][0]['giorni_periodo']])->toBe([182, 183, 365]);

    $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['immobili']['A']]), $dati)
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(pnsSaldi($s))->toBe(['neri' => 150411, 'rossi' => -150411]);
});

it('Coda 983, controesempi — il consuntivo resta sul taglio, e la prima ordinaria e una gestione dentro l\'esercizio restano annuali', function () {
    $s = pnsCaso($this);
    $competenza = new CompetenzaDelPiano();
    $piano = $s['piano']->fresh();

    // Il consuntivo e chi genera leggono `perPiano`: il taglio, dal 01/10 al 31/12/2025. Il passaggio legge la stagione.
    expect($competenza->perPiano($piano, $s['e25'])->periodi->toArray())->toBe([['dal' => '2025-10-01', 'al' => '2025-12-31']])
        ->and($competenza->perPassaggio($piano, $s['e25'])->periodi->toArray())->toBe([['dal' => '2025-10-01', 'al' => '2026-09-30']]);

    // La prima ordinaria del 2025, anche con le date oltre l'esercizio, resta annuale.
    $s['ordinaria']->update(['data_fine' => '2026-06-30']);
    $pianoOrdinaria = PianoRate::create(['gestione_id' => $s['ordinaria']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e25']->id, 'nome' => 'Ordinaria 2025',
        'stato' => 'bozza', 'tipo' => 'ordinario', 'numero_rate' => 4, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2025-01-05', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false]);
    expect(StagioneDelPiano::di($pianoOrdinaria->fresh(), $s['e25']))->toBeNull()
        ->and($competenza->perPassaggio($pianoOrdinaria->fresh(), $s['e25'])->periodi->toArray())->toBe([['dal' => '2025-01-01', 'al' => '2025-12-31']]);

    // Un riscaldamento che finisce dentro l'esercizio non è una stagione.
    $s['g']->update(['data_fine' => '2025-12-31']);
    expect(StagioneDelPiano::di($piano->fresh(), $s['e25']))->toBeNull();

    // Né uno più lungo di un anno: dal 01/10/2025 al 31/03/2027 il piano resta sul taglio.
    $s['g']->update(['data_fine' => '2027-03-31']);
    expect(StagioneDelPiano::di($piano->fresh(), $s['e25']))->toBeNull();
});

it('Coda 983, controesempio — la stagione divisa in due piani, uno del 2025 e uno del 2026: ognuno copre il suo taglio, e il passaggio non allarga', function () {
    $s = pnsCaso($this);
    expect(StagioneDelPiano::di($s['piano']->fresh(), $s['e25']))->not->toBeNull();

    PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e26']->id, 'nome' => 'Riscaldamento 2026',
        'stato' => 'bozza', 'tipo' => 'ordinario', 'numero_rate' => 9, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-01-05', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false]);
    expect(StagioneDelPiano::di($s['piano']->fresh(), $s['e25']))->toBeNull()
        ->and((new CompetenzaDelPiano())->perPassaggio($s['piano']->fresh(), $s['e25'])->periodi->toArray())->toBe([['dal' => '2025-10-01', 'al' => '2025-12-31']]);
});

it('Coda 983, il fermo — un cambio di intestatario dentro il taglio, prima della generazione: il conguaglio del riscaldamento si ferma e dice perché', function () {
    $s = pnsCaso($this);
    // Le righe congelate dell'interno A come le scrive la generazione dopo un passaggio del 16/11/2025: due tratti dentro il taglio.
    $riga = DB::table('righe_riparto')->where('piano_rate_id', $s['piano']->id)->where('immobile_id', $s['immobili']['A']->id)->where('tipo', 'riparto')->first();
    expect($riga)->not->toBeNull()
        ->and(StagioneDelPiano::cambioNelTaglio($s['piano']->fresh(), StagioneDelPiano::di($s['piano']->fresh(), $s['e25']), [$s['immobili']['A']->id]))->toBeFalse();
    DB::table('righe_riparto')->where('id', $riga->id)->update(['titolarita_dal' => '2025-11-16']);
    expect(StagioneDelPiano::cambioNelTaglio($s['piano']->fresh(), StagioneDelPiano::di($s['piano']->fresh(), $s['e25']), [$s['immobili']['A']->id]))->toBeTrue();

    pnsPersona($s, 'verdi');
    $a = pnsAnteprima($this, $s, pnsVendita($s, '2026-01-01'));
    expect(collect($a['tutto']['conguaglio']['non_risolte'] ?? [])->pluck('piano')->all())->toContain('Riscaldamento 2025/2026')
        ->and(collect($a['tutto']['conguaglio']['non_risolte'])->firstWhere('piano', 'Riscaldamento 2025/2026')['motivo'])->toContain('cambiato intestatario prima della generazione')
        ->and(collect($a['coppie'])->where('gestione_id', $s['g']->id)->sum('importo'))->toBe(0);
});
