<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'inquilino senza rate a suo nome: la sua parte a consuntivo non si chiede due volte.
 *
 * Via Verdi (lo scenario del consuntivo per persona): U2 di Bianchi (300 millesimi su 1000), Pulizie e Manutenzioni con il 30 % all'inquilino. Il piano
 * «Preventivo 2026» è generato senza inquilino (€ 3.000,00 + € 1.000,00: Bianchi € 1.200,00); poi l'inizio di una locazione registrato dal passaggio,
 * Nora dal 01/07/2026 (184 giorni). A consuntivo Pulizie € 3.300,00 e Manutenzioni € 900,00: la parte dell'inquilino di U2 è
 * (330.000 + 90.000) × 300/1000 × 30 % = 37.800 centesimi, e quella di Nora, sui suoi 184 giorni, 19.055 (le voci divise dal motore: 29.700 × 184/365 e
 * 8.100 × 184/365, ai resti maggiori). Prima il conguaglio chiedeva € 190,55 a Nora e dava € 130,55 di credito a Bianchi, e il prospetto (sul
 * preventivo) faceva rimborsare a Nora € 181,48 a Bianchi: la stessa parte due volte.
 *
 * L'amministratore sceglie riga per riga: «Rimborsa» (la parte la chiede il condominio a Bianchi, Nora gliela rimborsa), «Al condominio» (la chiede a
 * Nora), «Non rimborsa» (a Bianchi, senza rimborso), «Due importi» (a Nora l'importo scritto, il resto a Bianchi). Senza una scelta salvata parte l'ultima
 * salvata nel condominio per un esercizio uguale o precedente; «Due importi» non si propone; la prima volta «Rimborsa».
 *
 * Fonte dell'atteso: i conti a mano accanto a ogni test. Che cosa non copre: MySQL; l'inquilino con le rate per una parte dei giorni.
 */

use App\Models\Gestionale\SceltaInquilinoSenzaRate;
use App\Models\User;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use App\Services\Gestionale\FogliDelConguaglio;
use App\Services\Riparto\ProspettoOneriAccessori;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__ . '/../Riparto/ConsuntivoPerPersonaPosizioneScenario.php';
require_once __DIR__ . '/RendicontoViaRomaScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    foreach (['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche', 'Modifica anagrafiche', 'Elimina anagrafiche'] as $nome) {
        $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']));
    }
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

/** Via Verdi con il 30 % all'inquilino, il piano generato senza inquilino, Nora dal 01/07/2026 dal passaggio e le spese del consuntivo. */
function t5m_nora($test, bool $spese = true): array
{
    $s = cpcViaVerdi($test, ['saldo_verdi' => 0, 'inquilino' => ['U2', 'Nora', 30, '2026-07-01', null]]);
    // Il piano senza inquilino: la riga di Nora fuori, il piano rigenerato, e Nora entra dopo, dal passaggio.
    DB::table('anagrafica_immobile')->where('anagrafica_id', $s['persone']['Nora']->id)->delete();
    DB::table('rate')->where('piano_rate_id', $s['piano']->id)->delete();
    DB::table('righe_riparto')->where('piano_rate_id', $s['piano']->id)->delete();
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($s['piano']->fresh(), accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e']);
    $test->travelTo('2026-07-05 10:00:00');
    $test->actingAs($test->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['unita']['U2']]), [
        'tipo' => 'inizio_locazione', 'anagrafica_entrante_id' => $s['persone']['Nora']->id, 'decorrenza' => '2026-07-01', 'quota' => 100, 'tipologia' => 'inquilino',
        'copia_autentica' => false, 'data_fine_locazione' => '2030-06-30', 'regime_contratto' => 'abitativo', 'pertinenze' => [],
        'ho_letto' => true, 'nota_cancello' => 'Contratto registrato dopo il preventivo',
    ])->assertSessionHasNoErrors();
    if ($spese) {
        cpcSpese($s);
    }

    return $s;
}

/** Il conguaglio di U2 per persona: [nome => centesimi], solo chi ha la riga. */
function t5m_conguagli($test, array $s): array
{
    $c = cpcLeggi($test, $s);
    $esito = [];
    foreach (['Bianchi', 'Nora'] as $chi) {
        $r = cpcDi($c, $s, $chi, 'U2');
        if ($r !== null) {
            $esito[$chi] = $r['conguaglio'];
        }
    }

    return $esito;
}

function t5m_salva(array $s, string $scelta, ?int $importo = null, string $nota = 'come da contratto di affitto'): void
{
    SceltaInquilinoSenzaRate::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'gestione_id' => $s['g']->id, 'immobile_id' => $s['unita']['U2']->id,
        'anagrafica_id' => $s['persone']['Nora']->id, 'scelta' => $scelta, 'importo_inquilino' => $importo, 'nota' => $nota]);
}

it('senza una scelta: la parte di Nora la chiede il condominio a Bianchi, € 60,00 a debito; Nora non ha una riga; prima Nora € 190,55 e Bianchi −€ 130,55', function () {
    $s = t5m_nora($this);

    // A mano: Bianchi spese 106.945 + la parte di Nora 19.055 = 126.000, meno le quote 120.000: 6.000.
    expect(t5m_conguagli($this, $s))->toBe(['Bianchi' => 6000]);
    $c = cpcLeggi($this, $s);
    $nora = $c['gestioni'][$s['g']->id]['conduttori_senza_rate'][$s['unita']['U2']->id][$s['persone']['Nora']->id];
    expect($nora['parte'])->toBe(19055)->and($nora['giorni'])->toBe(184)->and($nora['scelta'])->toBe(SceltaInquilinoSenzaRate::RIMBORSA)
        ->and($nora['salvata'])->toBeFalse()->and($nora['a_chi'])->toBe([$s['persone']['Bianchi']->id => 19055]);
});

it('«Al condominio»: il conguaglio di oggi, Nora € 190,55 e Bianchi −€ 130,55', function () {
    $s = t5m_nora($this);
    t5m_salva($s, SceltaInquilinoSenzaRate::AL_CONDOMINIO);

    expect(t5m_conguagli($this, $s))->toBe(['Bianchi' => -13055, 'Nora' => 19055]);
});

it('«Non rimborsa» chiede come «Rimborsa»: Bianchi € 60,00', function () {
    $s = t5m_nora($this);
    t5m_salva($s, SceltaInquilinoSenzaRate::FRA_LORO);

    expect(t5m_conguagli($this, $s))->toBe(['Bianchi' => 6000]);
});

it('«Due importi»: a Nora € 100,00, il resto (€ 90,55) a Bianchi: −€ 30,55; l\'importo non va oltre la sua parte', function () {
    $s = t5m_nora($this);
    t5m_salva($s, SceltaInquilinoSenzaRate::DUE_IMPORTI, 10000);

    // A mano: Bianchi 106.945 + 9.055 − 120.000 = −4.000; Nora 10.000.
    expect(t5m_conguagli($this, $s))->toBe(['Bianchi' => -4000, 'Nora' => 10000]);

    SceltaInquilinoSenzaRate::query()->update(['importo_inquilino' => 50000]);
    expect(t5m_conguagli($this, $s))->toBe(['Bianchi' => -13055, 'Nora' => 19055]);
});

it('la proposta: l\'ultima scelta salvata nel condominio per un esercizio uguale o precedente; «Due importi» non si propone', function () {
    $s = t5m_nora($this);
    $e2025 = \App\Models\Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'bloccato']);
    $e2027 = \App\Models\Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    expect(SceltaInquilinoSenzaRate::proposta($s['e']))->toBe(SceltaInquilinoSenzaRate::RIMBORSA);

    t5m_salva($s, SceltaInquilinoSenzaRate::FRA_LORO);
    expect(SceltaInquilinoSenzaRate::proposta($e2027))->toBe(SceltaInquilinoSenzaRate::FRA_LORO)
        ->and(SceltaInquilinoSenzaRate::proposta($s['e']))->toBe(SceltaInquilinoSenzaRate::FRA_LORO)
        ->and(SceltaInquilinoSenzaRate::proposta($e2025))->toBe(SceltaInquilinoSenzaRate::RIMBORSA);

    SceltaInquilinoSenzaRate::query()->update(['scelta' => SceltaInquilinoSenzaRate::DUE_IMPORTI, 'importo_inquilino' => 100]);
    expect(SceltaInquilinoSenzaRate::proposta($e2027))->toBe(SceltaInquilinoSenzaRate::RIMBORSA);
});

it('la catena fino al foglio: senza scelta Nora non ha un foglio, quello di Bianchi dice € 60,00', function () {
    $s = t5m_nora($this);
    $this->travelTo('2027-01-10 10:00:00');
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e'], [], true);
    $righe = collect(app(ConguaglioDelRendiconto::class)->righe($s['c'], $s['e'], $letto)['gestioni'][0]['righe']);

    expect($righe->where('anagrafica_id', $s['persone']['Nora']->id)->count())->toBe(0)
        ->and($righe->firstWhere('anagrafica_id', $s['persone']['Bianchi']->id)['conguaglio'])->toBe(6000)
        ->and($righe->firstWhere('anagrafica_id', $s['persone']['Bianchi']->id)['senza_rate'][0]['frase'])->toBe('Di cui € 190,55 di Nora (senza rate): li rimborsa a Bianchi (proposta).');

    $foglio = vrmTesto(view('pdf.gestionale.foglio_conguaglio', ['condominio' => $s['c'], 'esercizio' => $s['e'],
        'foglio' => app(FogliDelConguaglio::class)->datiDelFoglio($s['c'], $s['e'], $letto, $s['persone']['Bianchi']->id)])->render());
    expect($foglio)->toContain('€ 60,00');
});

it('la finestra salva la scelta con il perché, e il registro ne ha una riga; «Due importi» oltre la sua parte e l\'esercizio chiuso non si salvano', function () {
    $s = t5m_nora($this);
    $this->travelTo('2026-12-31 12:00:00');
    $rotta = route('admin.gestionale.esercizi.rendiconto.conguaglio.inquilino-senza-rate', [$s['c'], $s['e']]);
    $dati = ['gestione_id' => $s['g']->id, 'immobile_id' => $s['unita']['U2']->id, 'anagrafica_id' => $s['persone']['Nora']->id];

    $this->actingAs($this->user)->post($rotta, $dati + ['scelta' => 'due_importi', 'importo_inquilino' => '190,56'])->assertSessionHasErrors('importo_inquilino');
    $this->actingAs($this->user)->post($rotta, $dati + ['scelta' => 'due_importi', 'importo_inquilino' => '100,00', 'nota' => 'come da contratto di affitto'])
        ->assertRedirect()->assertSessionHasNoErrors();

    $salvata = SceltaInquilinoSenzaRate::sole();
    expect($salvata->scelta)->toBe('due_importi')->and($salvata->importo_inquilino)->toBe(10000)->and($salvata->nota)->toBe('come da contratto di affitto')
        ->and(t5m_conguagli($this, $s))->toBe(['Bianchi' => -4000, 'Nora' => 10000]);
    $riga = DB::table('registro_modifiche')->where('oggetto_tipo', 'scelta_inquilino_senza_rate')->latest('id')->first();
    expect($riga)->not->toBeNull()->and($riga->riepilogo)->toContain('Nora')->toContain('€ 190,55')->toContain('due importi, € 100,00 al condominio')
        ->toContain('senza rate nell\'esercizio «Esercizio 2026»')
        ->and($riga->perche)->toBe('come da contratto di affitto');

    // Un inquilino che la lettura non dice senza rate: 404.
    $this->actingAs($this->user)->post($rotta, ['anagrafica_id' => $s['persone']['Bianchi']->id, 'scelta' => 'inquilino'] + $dati)->assertNotFound();

    // Decisione 1139: la frase dice l'esercizio e il suo stato; la stessa la mostra la finestra della riga.
    $s['e']->update(['stato' => 'bloccato']);
    $frase = 'L\'esercizio «Esercizio 2026», bloccato, non cambia più: la scelta per l\'inquilino senza rate si legge e non si cambia.';
    $this->actingAs($this->user)->post($rotta, $dati + ['scelta' => 'inquilino'])->assertSessionHasErrors(['scelta' => $frase]);
    expect(SceltaInquilinoSenzaRate::sole()->scelta)->toBe('due_importi');
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e']->fresh(), [], true);
    $riga = collect(app(ConguaglioDelRendiconto::class)->righe($s['c'], $s['e']->fresh(), $letto)['gestioni'][0]['righe'])
        ->firstWhere('anagrafica_id', $s['persone']['Bianchi']->id)['senza_rate'][0];
    expect($riga['chiuso'])->toBeTrue()->and($riga['frase_chiusa'])->toBe($frase);
});

/** Il prospetto di U2 dalla rotta della stampa: i dati passati alla vista. */
function t5m_prospetto($test, array $s, ?string $base = null): array
{
    $test->travelTo('2026-12-31 12:00:00');

    return app(ProspettoOneriAccessori::class)->calcola($s['unita']['U2']->fresh(), $s['e']->fresh(), $base ?? 'consuntivo');
}

it('il prospetto sul consuntivo: Nora rimborsa a Bianchi € 190,55, i giorni senza conduttore € 187,45; prima, sul preventivo, € 181,48', function () {
    $s = t5m_nora($this);
    $p = t5m_prospetto($this, $s);
    $nora = collect($p['conduttori'])->firstWhere('nome', 'Nora');

    // A mano: la parte dell'inquilino di U2 è 37.800; Nora 19.055 sui suoi 184 giorni; senza conduttore 37.800 − 19.055 = 18.745.
    expect($p['base'])->toBe('consuntivo')
        ->and($nora['totale'])->toBe(19055)->and($nora['da_rimborsare'])->toBe(19055)
        ->and(collect($nora['voci'])->pluck('pagato_da')->unique()->values()->all())->toBe(['Bianchi'])
        ->and(collect($nora['voci'])->pluck('giorni')->unique()->values()->all())->toBe([184])
        ->and($p['senza_conduttore']['totale'])->toBe(18745)
        ->and($p['totale_inquilino'])->toBe(37800)
        ->and(implode(' ', $p['intestazione']))->toContain('Gli importi sono quelli del consuntivo, dalla spesa registrata dell\'esercizio');

    // Il preventivo resta: € 181,48 (36.000 × 184/365), con la frase del preventivo.
    $prev = t5m_prospetto($this, $s, 'preventivo');
    expect(collect($prev['conduttori'])->firstWhere('nome', 'Nora')['da_rimborsare'])->toBe(18148)
        ->and(implode(' ', $prev['intestazione']))->toContain('Gli importi sono quelli del preventivo');
});

it('il prospetto sul consuntivo segue la scelta: «Al condominio» niente da rimborsare, «Non rimborsa» fra loro, «Due importi» € 90,55; sul preventivo una frase', function () {
    $s = t5m_nora($this);
    t5m_salva($s, SceltaInquilinoSenzaRate::AL_CONDOMINIO);
    $nora = fn () => collect(t5m_prospetto($this, $s)['conduttori'])->firstWhere('nome', 'Nora');
    expect($nora()['da_rimborsare'])->toBe(0)->and($nora()['nel_suo_conguaglio'])->toBe(19055)
        ->and(implode(' ', t5m_prospetto($this, $s, 'preventivo')['intestazione']))->toContain('Nora: nel conguaglio del rendiconto «Al condominio». Non chiedere due volte');

    SceltaInquilinoSenzaRate::query()->update(['scelta' => SceltaInquilinoSenzaRate::FRA_LORO]);
    expect($nora()['da_rimborsare'])->toBe(0)->and($nora()['senza_rimborso'])->toBe(19055);

    SceltaInquilinoSenzaRate::query()->update(['scelta' => SceltaInquilinoSenzaRate::DUE_IMPORTI, 'importo_inquilino' => 10000]);
    expect($nora()['da_rimborsare'])->toBe(9055)->and($nora()['nel_suo_conguaglio'])->toBe(10000);
});

it('la stampa sul consuntivo, dalla rotta con base: la frase e la parte da rimborsare; base sbagliata non passa', function () {
    $s = t5m_nora($this);
    $this->travelTo('2026-12-31 12:00:00');
    $r = $this->actingAs($this->user)->get(route('admin.gestionale.immobili.prospetto-oneri', [$s['c'], $s['unita']['U2'], 'esercizio' => $s['e']->id, 'base' => 'consuntivo']));
    $r->assertOk();
    expect($r->headers->get('Content-Type'))->toBe('application/pdf');
    $this->actingAs($this->user)->get(route('admin.gestionale.immobili.prospetto-oneri', [$s['c'], $s['unita']['U2'], 'esercizio' => $s['e']->id, 'base' => 'altro']))->assertSessionHasErrors('base');

    $html = view('pdf.gestionale.prospetto_oneri_accessori', ['condominio' => $s['c'], 'esercizio' => $s['e'], 'immobile' => $s['unita']['U2'],
        'prospetto' => t5m_prospetto($this, $s), 'nota_legale_stampe' => '', 'firma_stampe_absolute_path' => null])->render();
    $testo = preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    expect($testo)->toContain('Gli importi sono quelli del consuntivo')->toContain('pagata da Bianchi')->toContain('€ 190,55');
});

/** Luca, nuovo, inquilino dell'unità dal 01/07/2026, dal passaggio: dopo il piano, quindi senza rate. */
function t5f_lucaEntra($test, array &$s, string $unita): void
{
    $luca = \App\Models\Anagrafica::forceCreate(['nome' => 'Luca', 'email' => 'luca-t5m' . $unita . '@test.it', 'indirizzo' => 'Via Verdi 1', 'codice_fiscale' => 'T5MLCU00A01H501Z']);
    $luca->condomini()->syncWithoutDetaching([$s['c']->id]);
    $s['persone']['Luca'] = $luca;
    $test->travelTo('2026-07-05 10:00:00');
    $test->actingAs($test->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['unita'][$unita]]), [
        'tipo' => 'inizio_locazione', 'anagrafica_entrante_id' => $luca->id, 'decorrenza' => '2026-07-01', 'quota' => 100, 'tipologia' => 'inquilino',
        'copia_autentica' => false, 'data_fine_locazione' => '2030-06-30', 'regime_contratto' => 'abitativo', 'pertinenze' => [],
        'ho_letto' => true, 'nota_cancello' => 'Contratto registrato dopo il preventivo',
    ])->assertSessionHasNoErrors();
}

/** U2 con Ines, con le rate fino al 30/06, e Luca dal 01/07 senza rate; le spese del consuntivo. */
function t5f_inesELuca($test): array
{
    $s = cpcViaVerdi($test, ['saldo_verdi' => 0, 'inquilino' => ['U2', 'Ines', 30, '2020-01-01', '2026-06-30']]);
    t5f_lucaEntra($test, $s, 'U2');
    cpcSpese($s);

    return $s;
}

it('il cambio d\'inquilino nell\'anno: Ines, con le rate fino al 30/06, resta nel conguaglio; Luca, dal 01/07 senza rate, rimborsa € 190,55 a Bianchi', function () {
    $s = t5f_inesELuca($this);
    $luca = $s['persone']['Luca'];
    $c = cpcLeggi($this, $s);
    $u2 = $s['unita']['U2']->id;

    // A mano: Ines, sui suoi 181 giorni, 37.800 × 181/365 = 18.745 (la parte che il motore le dà, come oggi); Luca 37.800 − 18.745 = 19.055 sui suoi 184.
    expect(cpcDi($c, $s, 'Ines', 'U2'))->not->toBeNull()
        ->and(cpcDi($c, $s, 'Ines', 'U2')['a'])->toBe(18745)
        ->and(cpcDi($c, $s, 'Luca', 'U2'))->toBeNull()
        ->and($c['gestioni'][$s['g']->id]['conduttori_senza_rate'][$u2][$luca->id]['parte'])->toBe(19055)
        ->and($c['gestioni'][$s['g']->id]['conduttori_senza_rate'][$u2])->not->toHaveKey($s['persone']['Ines']->id);

    $p = t5m_prospetto($this, $s);
    expect(collect($p['conduttori'])->firstWhere('nome', 'Luca')['da_rimborsare'])->toBe(19055)
        ->and(collect($p['conduttori'])->firstWhere('nome', 'Ines')['nelle_sue_rate'])->toBe(18745);
});

it('il menu del prospetto sa quali esercizi hanno spese: senza, mette per primo il preventivo', function () {
    $s = t5m_nora($this);
    $vuoto = $s['c']->esercizi()->create(['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);

    $this->actingAs($this->user)->get(route('admin.gestionale.immobili.anagrafiche.index', [$s['c'], $s['unita']['U2']]))
        ->assertInertia(function (\Inertia\Testing\AssertableInertia $p) use ($s, $vuoto) {
            $esercizi = collect($p->toArray()['props']['prospettoOneri']['esercizi'])->pluck('con_spesa', 'id')->all();
            expect($esercizi[$s['e']->id])->toBeTrue()->and($esercizi[$vuoto->id])->toBeFalse();
        });
});

/** Il 2025, chiuso, con la scelta salvata per l'inquilino di U2: è la proposta del 2026. */
function t5f_salvataNel2025(array $s, int $anagraficaId, string $scelta): void
{
    $e2025 = \App\Models\Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'bloccato']);
    SceltaInquilinoSenzaRate::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $e2025->id, 'gestione_id' => $s['g']->id, 'immobile_id' => $s['unita']['U2']->id,
        'anagrafica_id' => $anagraficaId, 'scelta' => $scelta]);
}

/** La testa del prospetto sul preventivo di U2. */
function t5f_testaDelPreventivo($test, array $s): string
{
    return implode(' ', t5m_prospetto($test, $s, 'preventivo')['intestazione']);
}

it('sul preventivo la frase anche con la scelta solo proposta: «Al condominio» salvata nel 2025, nel 2026 niente di salvato', function () {
    $s = t5m_nora($this);
    t5f_salvataNel2025($s, $s['persone']['Nora']->id, SceltaInquilinoSenzaRate::AL_CONDOMINIO);

    expect(t5m_conguagli($this, $s))->toBe(['Bianchi' => -13055, 'Nora' => 19055])
        ->and(t5f_testaDelPreventivo($this, $s))->toContain('Nora: nel conguaglio del rendiconto «Al condominio». Non chiedere due volte');
});

it('sul preventivo la frase della proposta c\'è anche prima di registrare le spese; con la proposta «Rimborsa» no', function () {
    $s = t5m_nora($this, spese: false);
    expect(t5f_testaDelPreventivo($this, $s))->not->toContain('Non chiedere due volte');

    t5f_salvataNel2025($s, $s['persone']['Nora']->id, SceltaInquilinoSenzaRate::FRA_LORO);
    expect(t5f_testaDelPreventivo($this, $s))->toContain('Nora: nel conguaglio del rendiconto «Non rimborsa». Non chiedere due volte');
});

it('sul preventivo la frase della proposta è solo per chi è senza rate: Luca sì, Ines, che le rate le ha, no', function () {
    $s = t5f_inesELuca($this);
    t5f_salvataNel2025($s, $s['persone']['Ines']->id, SceltaInquilinoSenzaRate::AL_CONDOMINIO);

    expect(t5f_testaDelPreventivo($this, $s))->toContain('Luca: nel conguaglio del rendiconto «Al condominio». Non chiedere due volte')
        ->not->toContain('Ines: nel conguaglio');
});

/** Le righe «(senza rate)» della scheda, per nome dell'inquilino. */
function t5f_righeSenzaRate($test, array $s): \Illuminate\Support\Collection
{
    $test->travelTo('2026-12-31 12:00:00');
    $servizio = app(ConguaglioDelRendiconto::class);

    return collect($servizio->righe($s['c'], $s['e'], $servizio->leggi($s['e']))['gestioni'][0]['righe'])
        ->flatMap(fn (array $r) => $r['senza_rate'] ?? [])->keyBy('inquilino');
}

it('la finestra sa quali altre righe non salvate cambiano proposta; salvata una, l\'altra la segue', function () {
    $s = t5m_nora($this);
    t5f_lucaEntra($this, $s, 'U1');

    $righe = t5f_righeSenzaRate($this, $s);
    expect($righe['Nora']['altre_non_salvate'])->toBe([['nome' => 'Luca', 'scelta' => 'proprietario_rimborsa']])
        ->and($righe['Luca']['altre_non_salvate'])->toBe([['nome' => 'Nora', 'scelta' => 'proprietario_rimborsa']])
        ->and($righe['Nora']['importo_salvato'])->toBeNull();

    t5m_salva($s, SceltaInquilinoSenzaRate::AL_CONDOMINIO);
    $righe = t5f_righeSenzaRate($this, $s);
    expect($righe['Luca']['scelta'])->toBe('inquilino')->and($righe['Luca']['salvata'])->toBeFalse()
        ->and($righe['Luca']['altre_non_salvate'])->toBe([])
        ->and($righe['Nora']['altre_non_salvate'])->toBe([['nome' => 'Luca', 'scelta' => 'inquilino']]);
});

it('salvare una riga com\'è, anche da un\'altra persona, non cambia l\'ultima scelta salvata', function () {
    $s = t5m_nora($this);
    t5f_lucaEntra($this, $s, 'U1');
    $rotta = route('admin.gestionale.esercizi.rendiconto.conguaglio.inquilino-senza-rate', [$s['c'], $s['e']]);
    $nora = ['gestione_id' => $s['g']->id, 'immobile_id' => $s['unita']['U2']->id, 'anagrafica_id' => $s['persone']['Nora']->id, 'scelta' => 'inquilino', 'nota' => 'contratto'];
    $luca = ['gestione_id' => $s['g']->id, 'immobile_id' => $s['unita']['U1']->id, 'anagrafica_id' => $s['persone']['Luca']->id, 'scelta' => 'fra_loro'];
    $this->travelTo('2026-12-01 10:00:00');
    $this->actingAs($this->user)->post($rotta, $nora)->assertRedirect()->assertSessionHasNoErrors();
    $this->travelTo('2026-12-02 10:00:00');
    $this->actingAs($this->user)->post($rotta, $luca)->assertRedirect()->assertSessionHasNoErrors();

    $altra = User::factory()->create();
    $altra->assignRole('admin');
    $this->travelTo('2026-12-03 10:00:00');
    $this->actingAs($altra)->post($rotta, $nora)->assertRedirect()->assertSessionHasNoErrors();

    expect(SceltaInquilinoSenzaRate::proposta($s['e']))->toBe('fra_loro')
        ->and(SceltaInquilinoSenzaRate::where('anagrafica_id', $s['persone']['Nora']->id)->value('user_id'))->toBe($this->user->id);
});

it('«Due importi» con la parte a credito: l\'importo ha il segno della parte e non va oltre; a debito il meno non passa', function () {
    $s = t5m_nora($this, spese: false);
    // Entrate al posto delle spese: la parte di Nora è a credito, la stessa cifra con il meno.
    cpcSpese($s, -330000, -90000);
    $this->travelTo('2026-12-31 12:00:00');
    $rotta = route('admin.gestionale.esercizi.rendiconto.conguaglio.inquilino-senza-rate', [$s['c'], $s['e']]);
    $dati = ['gestione_id' => $s['g']->id, 'immobile_id' => $s['unita']['U2']->id, 'anagrafica_id' => $s['persone']['Nora']->id, 'scelta' => 'due_importi'];
    $parte = fn () => cpcLeggi($this, $s)['gestioni'][$s['g']->id]['conduttori_senza_rate'][$s['unita']['U2']->id][$s['persone']['Nora']->id];
    expect($parte()['parte'])->toBe(-19055);

    $this->travelTo('2026-12-31 12:00:00');
    $this->actingAs($this->user)->post($rotta, $dati + ['importo_inquilino' => '-190,56'])->assertSessionHasErrors('importo_inquilino');
    foreach (['-100,00', '100,00'] as $scritto) {
        $this->actingAs($this->user)->post($rotta, $dati + ['importo_inquilino' => $scritto])->assertRedirect()->assertSessionHasNoErrors();
        expect(SceltaInquilinoSenzaRate::sole()->importo_inquilino)->toBe(-10000)
            ->and($parte()['importo_inquilino'])->toBe(-10000)->and(array_sum($parte()['a_chi']))->toBe(-9055);
    }
    $this->travelTo('2026-12-31 12:00:00');
    $this->actingAs($this->user)->post($rotta, $dati + ['importo_inquilino' => '0,00'])->assertRedirect()->assertSessionHasNoErrors();
    expect(SceltaInquilinoSenzaRate::sole()->importo_inquilino)->toBe(0);

    // Con la parte a debito il meno non ha senso.
    $debito = t5m_nora($this);
    $this->travelTo('2026-12-31 12:00:00');
    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.rendiconto.conguaglio.inquilino-senza-rate', [$debito['c'], $debito['e']]),
        ['gestione_id' => $debito['g']->id, 'immobile_id' => $debito['unita']['U2']->id, 'anagrafica_id' => $debito['persone']['Nora']->id, 'scelta' => 'due_importi',
            'importo_inquilino' => '-10,00'])->assertSessionHasErrors('importo_inquilino');
});

it('la scheda sa se ci sono esercizi dopo aperti, dove la proposta cambierebbe', function () {
    $s = t5m_nora($this);
    $this->travelTo('2027-01-10 10:00:00');
    $anni = function () use ($s) {
        $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e']->fresh(), [], true);
        $righe = collect(app(ConguaglioDelRendiconto::class)->righe($s['c'], $s['e']->fresh(), $letto)['gestioni'][0]['righe']);

        return $righe->firstWhere('anagrafica_id', $s['persone']['Bianchi']->id)['senza_rate'][0]['anni_dopo'];
    };
    expect($anni())->toBeFalse();
    $s['c']->esercizi()->create(['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    expect($anni())->toBeTrue();
});

/** Le righe del foglio del conguaglio di una persona sull'unità, per nome della voce. */
function t5m_vociDelFoglio($test, array $s, string $chi): \Illuminate\Support\Collection
{
    $test->travelTo('2027-01-10 10:00:00');
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e']->fresh(), [], true);
    $foglio = app(FogliDelConguaglio::class)->datiDelFoglio($s['c'], $s['e'], $letto, $s['persone'][$chi]->id);

    return collect($foglio['gestioni'])->flatMap(fn (array $g) => collect($g['unita'])->flatMap(fn (array $u) => $u['voci']))->keyBy('voce');
}

/** I millesimi di una riga del prospetto, scritti come li scrive il foglio. */
function t5m_millesimiScritti(?array $m): ?string
{
    return $m === null ? null : number_format($m['valore'], 2, ',', '.') . ' su ' . number_format($m['somma'], 2, ',', '.');
}

it('Coda 869: il prospetto sul consuntivo ha la tabella, i millesimi e la competenza, gli stessi del foglio del conguaglio; nella stampa', function () {
    $s = t5m_nora($this);
    $foglio = t5m_vociDelFoglio($this, $s, 'Bianchi');
    $p = t5m_prospetto($this, $s);
    $voci = collect($p['conduttori'])->firstWhere('nome', 'Nora')['voci'];
    $righe = [...$voci, ...$p['senza_conduttore']['voci']];

    // A mano: U2 ha 300 millesimi su 1.000 della tabella «Generali»; la competenza è il periodo dell'esercizio.
    expect($foglio['Pulizie']['tabella'])->toBe('Generali')->and($foglio['Pulizie']['millesimi'])->toBe('300,00 su 1.000,00')
        ->and($righe)->not->toBeEmpty();
    foreach ($righe as $v) {
        expect($v['tabella'])->toBe($foglio[$v['conto']]['tabella'])
            ->and(t5m_millesimiScritti($v['millesimi']))->toBe($foglio[$v['conto']]['millesimi'])
            ->and($v['competenza'])->toBe([['dal' => '2026-01-01', 'al' => '2026-12-31']]);
    }

    $html = view('pdf.gestionale.prospetto_oneri_accessori', ['condominio' => $s['c'], 'esercizio' => $s['e'], 'immobile' => $s['unita']['U2'],
        'prospetto' => $p, 'nota_legale_stampe' => '', 'firma_stampe_absolute_path' => null])->render();
    $testo = preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    expect($testo)->toContain('Generali')->toContain('300 su 1.000 millesimi')->toContain('01/01/2026–31/12/2026');
});

it('Coda 869: una voce divisa su due tabelle ha i due nomi e niente millesimi, come il foglio', function () {
    $s = t5m_nora($this);
    $scale = cpmTabella($s, 'Scale', ['U1' => 400, 'U2' => 400, 'U3' => 200]);
    DB::table('conto_tabella_millesimale')->where('conto_id', $s['pulizie']->id)->update(['coefficiente' => 50]);
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $s['pulizie']->id, 'tabella_id' => $scale->id, 'coefficiente' => 50, 'created_at' => now(), 'updated_at' => now()]);
    foreach (['proprietario' => 70, 'inquilino' => 30] as $soggetto => $percentuale) {
        DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => $soggetto, 'percentuale' => $percentuale, 'created_at' => now(), 'updated_at' => now()]);
    }
    $foglio = t5m_vociDelFoglio($this, $s, 'Bianchi');
    $p = t5m_prospetto($this, $s);
    $pulizie = collect(collect($p['conduttori'])->firstWhere('nome', 'Nora')['voci'])->firstWhere('conto', 'Pulizie');

    expect($foglio['Pulizie']['tabella'])->toBe('Generali, Scale')->and($foglio['Pulizie']['millesimi'])->toBeNull()
        ->and($pulizie['tabella'])->toBe('Generali, Scale')->and($pulizie['millesimi'])->toBeNull();

    $html = view('pdf.gestionale.prospetto_oneri_accessori', ['condominio' => $s['c'], 'esercizio' => $s['e'], 'immobile' => $s['unita']['U2'],
        'prospetto' => $p, 'nota_legale_stampe' => '', 'firma_stampe_absolute_path' => null])->render();
    expect(preg_replace('/\s+/u', ' ', strip_tags($html)))->toContain('Generali, Scale');
});
