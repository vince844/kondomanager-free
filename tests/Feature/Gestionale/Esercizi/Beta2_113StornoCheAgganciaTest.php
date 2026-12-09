<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le Code 981 e 982 della 1.13.0-beta.2 (decisione 1190).
 *
 * - **981:** la fattura del 01/03/2026 di € 1.220,00 sta sull'«Ascensore», agganciato solo al 2026. Con il 2026 bloccato e il 2027 in corso, lo storno del
 *   10/02/2027 manda la nota nel 2027 al 01/01/2027 (1096). Prima la scriveva su una gestione che il 2027 non ha; ora la conferma lo dice prima, e lo storno
 *   aggancia la gestione al 2027 come «Aggancia al …» (1161). La regola «la gestione non è dell'esercizio» sta anche nel servizio: chiamato direttamente,
 *   rifiuta.
 * - **982:** il rifiuto di una fattura o di una regolazione immediata su una gestione dell'anno prima dice «Aggancia al 2026» e l'esercizio da cui si fa,
 *   con una frase sola per le due pagine; dopo l'aggancio la fattura entra.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestione;
use App\Services\Gestionale\Esercizi\AggancioDelloStorno;
use App\Services\Gestionale\FatturaPassivaService;
use App\Services\Gestionale\VoceDellaGestione;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../GestionaleTestHelpers.php';
require_once __DIR__.'/../RendicontoViaRomaScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    // La scadenza della fattura va nel calendario, nella sua categoria (negli altri scenari la crea il piano rate).
    \App\Models\CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'Auto']);
});

/** Il condominio con l'«Ascensore» (straordinaria dal 01/01/2026 al 30/06/2026), agganciato solo al 2026, e la sua voce. */
function scaAscensore($test): array
{
    vrmGiorno($test, '2026-01-02');
    $s = be52Condominio();
    be52Unita($s, 'A', 'ugo', $s['tabella'], 500.0);
    be52Unita($s, 'C', 'bice', $s['tabella'], 500.0);
    $s['asc'] = Gestione::create(['condominio_id' => $s['c']->id, 'nome' => 'Ascensore', 'tipo' => 'straordinaria', 'attiva' => true,
        'data_inizio' => '2026-01-01', 'data_fine' => '2026-06-30']);
    legaAEsercizio($s['e'], $s['asc']->id);
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $s['asc']->id, 'nome' => 'Piano dell\'ascensore']);
    $s['cabina'] = be52Voce($test, $s, $pc, 'Cabina', 'spesa', '1.220,00');
    $s['fornitore'] = be52Fornitore();

    return $s;
}

/** Il 2026 nello stato dato e il 2027 in corso, con la sola ordinaria agganciata. */
function scaApri2027(array $s, string $stato2026): Esercizio
{
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => $stato2026]);
    $e = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31',
        'stato' => 'aperto']);
    legaAEsercizio($e, $s['g']->id);

    return $e;
}

it('981: lo storno del 10/02/2027 di una fattura del 2026 bloccato lo dice prima, aggancia l\'«Ascensore» al 2027 e scrive la nota di € 1.220,00 al 01/01/2027', function () {
    $s = scaAscensore($this);
    vrmGiorno($this, '2026-03-01');
    $fattura = vrmFattura($this, $s, $s['fornitore'], 'FT-ASC', [[$s['cabina']->id, 1000.00, 22]], '2026-03-01', ['gestione_id' => $s['asc']->id]);
    expect($fattura->totale_documento)->toBe(122000);
    $e27 = scaApri2027($s, 'bloccato');
    vrmGiorno($this, '2027-02-10');

    // Prima di confermare: la frase sulla riga dell'elenco, per la finestra dello storno.
    $frase = 'La gestione «Ascensore» non è del 2027: lo storno la aggancia al 2027.';
    expect(AggancioDelloStorno::frase($fattura->fresh()))->toBe($frase);
    $this->actingAs($this->user)->get(route('admin.gestionale.fatture.index', [$s['c'], 'search' => 'FT-ASC']))
        ->assertInertia(fn ($p) => $p->where('fatture.data.0.numero_documento', 'FT-ASC')->where('fatture.data.0.aggancio_storno', $frase));

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.storno', [$s['c'], $fattura]))->assertSessionHasNoErrors();

    // La nota nel 2027, al suo primo giorno, sull'«Ascensore», che ora è anche del 2027 (senza un periodo: è finita il 30/06/2026, decisione 1172).
    $nota = FatturaPassiva::where('condominio_id', $s['c']->id)->where('tipo_documento', 'nota_credito')->sole();
    $scrittura = DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'storno_fattura')->sole();
    $aggancio = DB::table('esercizio_gestione')->where('esercizio_id', $e27->id)->where('gestione_id', $s['asc']->id)->first();
    expect((int) $nota->esercizio_id)->toBe((int) $e27->id)
        ->and(abs((int) $nota->totale_documento))->toBe(122000)
        ->and((int) $nota->gestione_id)->toBe((int) $s['asc']->id)
        ->and([(int) $scrittura->esercizio_id, (int) $scrittura->gestione_id, substr((string) $scrittura->data_competenza, 0, 10)])
        ->toBe([(int) $e27->id, (int) $s['asc']->id, '2027-01-01'])
        ->and($aggancio)->not->toBeNull()
        ->and((bool) $aggancio->attiva)->toBeTrue()
        ->and([$aggancio->data_inizio, $aggancio->data_fine])->toBe([null, null])
        ->and(session('message.message'))
        ->toBe('Storno eseguito! Nota di Credito n. NC-2027-0001 generata. «Ascensore» ora è anche nel 2027, senza un periodo: è finita il 30/06/2026.');
    // Dopo lo storno la fattura è stornata, e la gestione è già nel 2027: la frase non c'è più.
    expect(DB::table('fatture_passive')->where('id', $fattura->id)->value('stato_pagamento'))->toBe('stornata')
        ->and(AggancioDelloStorno::frase($fattura->fresh()))->toBeNull();
});

it('lo storno del 10/02/2027 di una fattura sul riscaldamento, ordinaria dal 01/10/2026 al 30/09/2027, lo aggancia al 2027 con i suoi giorni dentro il 2027', function () {
    vrmGiorno($this, '2026-10-02');
    $s = be52Condominio();
    be52Unita($s, 'A', 'ugo', $s['tabella'], 500.0);
    be52Unita($s, 'C', 'bice', $s['tabella'], 500.0);
    $risc = Gestione::create(['condominio_id' => $s['c']->id, 'nome' => 'Riscaldamento', 'tipo' => 'ordinaria', 'attiva' => true,
        'data_inizio' => '2026-10-01', 'data_fine' => '2027-09-30']);
    legaAEsercizio($s['e'], $risc->id);
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $risc->id, 'nome' => 'Piano del riscaldamento']);
    $gasolio = be52Voce($this, $s, $pc, 'Gasolio', 'spesa', '1.220,00');
    vrmGiorno($this, '2026-11-15');
    $fattura = vrmFattura($this, $s, be52Fornitore(), 'FT-RISC', [[$gasolio->id, 1000.00, 22]], '2026-11-15', ['gestione_id' => $risc->id]);
    $e27 = scaApri2027($s, 'bloccato');
    vrmGiorno($this, '2027-02-10');

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.storno', [$s['c'], $fattura]))->assertSessionHasNoErrors();

    $scrittura = DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'storno_fattura')->sole();
    $aggancio = DB::table('esercizio_gestione')->where('esercizio_id', $e27->id)->where('gestione_id', $risc->id)->first();
    expect([(int) $scrittura->esercizio_id, (int) $scrittura->gestione_id, substr((string) $scrittura->data_competenza, 0, 10)])
        ->toBe([(int) $e27->id, (int) $risc->id, '2027-01-01'])
        ->and([substr((string) $aggancio->data_inizio, 0, 10), substr((string) $aggancio->data_fine, 0, 10)])->toBe(['2027-01-01', '2027-09-30'])
        ->and(str_starts_with((string) session('message.message'),
            'Storno eseguito! Nota di Credito n. NC-2027-0001 generata. «Riscaldamento» ora è anche nel 2027, dal 01/01/2027 al 30/09/2027.'))->toBeTrue();
});

it('981: con il 2026 terminato la nota resta nel 2026, sull\'«Ascensore» che c\'è già, e la conferma non dice niente in più — il controesempio', function () {
    $s = scaAscensore($this);
    vrmGiorno($this, '2026-03-01');
    $fattura = vrmFattura($this, $s, $s['fornitore'], 'FT-ASC', [[$s['cabina']->id, 1000.00, 22]], '2026-03-01', ['gestione_id' => $s['asc']->id]);
    $e27 = scaApri2027($s, 'terminato');
    vrmGiorno($this, '2027-02-10');

    expect(AggancioDelloStorno::frase($fattura->fresh()))->toBeNull();
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.storno', [$s['c'], $fattura]))->assertSessionHasNoErrors();

    $scrittura = DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'storno_fattura')->sole();
    expect([(int) $scrittura->esercizio_id, substr((string) $scrittura->data_competenza, 0, 10)])->toBe([(int) $s['e']->id, '2026-03-01'])
        ->and(DB::table('esercizio_gestione')->where('esercizio_id', $e27->id)->where('gestione_id', $s['asc']->id)->exists())->toBeFalse();
});

it('981: nel 2026 terminato lo storno resta lo specchio della fattura anche se il 2026 non ha più l\'«Ascensore» (i dati di prima): la nota passa', function () {
    $s = scaAscensore($this);
    vrmGiorno($this, '2026-03-01');
    $fattura = vrmFattura($this, $s, $s['fornitore'], 'FT-ASC', [[$s['cabina']->id, 1000.00, 22]], '2026-03-01', ['gestione_id' => $s['asc']->id]);
    $e27 = scaApri2027($s, 'terminato');
    // Come nei dati di prima della regola: l'«Ascensore» sta nel 2027, non più nel 2026 dove la fattura è scritta.
    DB::table('esercizio_gestione')->where('esercizio_id', $s['e']->id)->where('gestione_id', $s['asc']->id)->delete();
    legaAEsercizio($e27, $s['asc']->id);
    vrmGiorno($this, '2027-02-10');

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.storno', [$s['c'], $fattura]))->assertSessionHasNoErrors();

    $scrittura = DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'storno_fattura')->sole();
    expect([(int) $scrittura->esercizio_id, (int) $scrittura->gestione_id, substr((string) $scrittura->data_competenza, 0, 10)])
        ->toBe([(int) $s['e']->id, (int) $s['asc']->id, '2026-03-01']);
});

it('981: la gestione di ripiego dei dati di prima, per una fattura che non ricorda la sua, è dell\'esercizio della nota, e non si aggancia mai', function () {
    $s = scaAscensore($this);
    $e27 = scaApri2027($s, 'bloccato');
    // Una fattura che non ricorda la gestione: né la colonna, né una scrittura, né le voci.
    $senza = new FatturaPassiva(['condominio_id' => $s['c']->id]);
    $senza->id = 999999;

    expect(AggancioDelloStorno::gestione($senza, $e27))->toBe((int) $s['g']->id)
        ->and(AggancioDelloStorno::daAgganciare($senza, $e27))->toBeNull();
});

it('981: il servizio della fattura, chiamato direttamente, non scrive sull\'«Ascensore» nel 2027, e dice la strada', function () {
    $s = scaAscensore($this);
    $e27 = scaApri2027($s, 'bloccato');
    vrmGiorno($this, '2027-02-10');

    $dati = be52PayloadFattura($s, $s['fornitore'], $s['cabina']->id, 1000.00, ['esercizio_id' => $e27->id, 'gestione_id' => $s['asc']->id,
        'data_documento' => '2027-02-10', 'data_scadenza' => '2027-03-10'], 'FT-DIRETTA');
    $prima = DB::table('scritture_contabili')->count();

    expect(fn () => app(FatturaPassivaService::class)->registraFattura($dati, $s['c']->id))
        ->toThrow(ValidationException::class, 'La gestione «Ascensore» non è dell\'esercizio «Esercizio 2027»: agganciala con «Aggancia al 2027» dalle gestioni '
            . 'dell\'esercizio «Esercizio 2026», oppure scegline una di questo esercizio.');
    expect(DB::table('scritture_contabili')->count())->toBe($prima)
        ->and(FatturaPassiva::where('numero_documento', 'FT-DIRETTA')->exists())->toBeFalse();
});

it('982: la nota di credito del 10/02/2026 di € 120,00 sull\'ascensore finito nel 2025 dice «Aggancia al 2026» dalle gestioni del 2025; dopo l\'aggancio entra', function () {
    vrmGiorno($this, '2026-01-02');
    $s = be52Condominio();
    be52Unita($s, 'A', 'ugo', $s['tabella'], 500.0);
    $e25 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31',
        'stato' => 'terminato']);
    $asc = Gestione::create(['condominio_id' => $s['c']->id, 'nome' => 'Sostituzione ascensore', 'tipo' => 'straordinaria', 'attiva' => true,
        'data_inizio' => '2025-03-01', 'data_fine' => '2025-11-30']);
    legaAEsercizio($e25, $asc->id);
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $asc->id, 'nome' => 'Piano dell\'ascensore']);
    $voce = DB::table('conti')->insertGetId(['piano_conto_id' => $pc->id, 'nome' => 'Lavori', 'tipo' => 'spesa', 'importo' => 1000000, 'is_tecnico' => false,
        'created_at' => now(), 'updated_at' => now()]);
    $fornitore = be52Fornitore();
    vrmGiorno($this, '2026-02-10');

    $frase = 'La gestione «Sostituzione ascensore» non è dell\'esercizio «Esercizio 2026»: agganciala con «Aggancia al 2026» dalle gestioni dell\'esercizio '
        . '«Esercizio 2025», oppure scegline una di questo esercizio.';
    expect(VoceDellaGestione::rifiutoPerLaFattura($asc->id, $s['e']->id))->toBe($frase)
        // Una frase sola per le due pagine: la regolazione immediata dice lo stesso.
        ->and(VoceDellaGestione::rifiutoPerLEsercizio($asc->id, $s['e']->id))->toBe($frase);

    $nota = be52PayloadFattura($s, $fornitore, $voce, 120.00, ['gestione_id' => $asc->id, 'tipo_documento' => 'nota_credito',
        'data_documento' => '2026-02-10', 'data_scadenza' => '2026-02-10'], 'NC-ASC');
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), $nota)->assertSessionHasErrors(['gestione_id' => $frase]);
    expect(FatturaPassiva::where('numero_documento', 'NC-ASC')->exists())->toBeFalse();

    // «Aggancia al 2026» dalle gestioni dell'«Esercizio 2025», come dice la frase; poi la nota entra.
    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.gestioni.aggancio', [$s['c'], $e25, $asc]))->assertSessionHasNoErrors();
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), $nota)->assertSessionHasNoErrors();
    expect(FatturaPassiva::where('numero_documento', 'NC-ASC')->sole()->esercizio_id)->toBe($s['e']->id);
});

it('982: una gestione che sta solo in un esercizio dopo non ha la strada dell\'aggancio, e la frase dice solo di sceglierne una — il controesempio', function () {
    vrmGiorno($this, '2026-01-02');
    $s = be52Condominio();
    $e27 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31',
        'stato' => 'terminato']);
    $g27 = Gestione::create(['condominio_id' => $s['c']->id, 'nome' => 'Facciata 2027', 'tipo' => 'straordinaria', 'attiva' => true,
        'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);
    legaAEsercizio($e27, $g27->id);

    expect(VoceDellaGestione::rifiutoPerLaFattura($g27->id, $s['e']->id))
        ->toBe('La gestione «Facciata 2027» non è dell\'esercizio «Esercizio 2026»: scegline una di questo esercizio.');
});
