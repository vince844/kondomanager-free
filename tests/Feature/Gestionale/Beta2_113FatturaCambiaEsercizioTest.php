<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: la modifica della fattura cambia l'esercizio (decisione 1097); una fattura con pagamenti o in un piano rate non lo cambia.
 *
 * Il caso: l'«Esercizio 2025/2026» (01/11/2025–31/10/2026) è terminato, l'«Esercizio 2026/2027» (01/11/2026–31/10/2027) è in corso. La fattura delle
 * pulizie del 20/10/2026, € 450,00, è stata registrata per errore nel 2026/2027: la sua scrittura sta lì, al 01/11/2026 (il primo giorno, decisione 1096).
 * La modifica la riporta nel 2025/2026: la scrittura del 2026/2027 si toglie e si rifà nel 2025/2026 alla sua data, il 20/10/2026
 * (`FatturaPassivaService::giornoNelGiornale`), con lo stesso protocollo.
 *
 * Si sposta solo una fattura senza pagamenti registrati e non messa in un piano rate; altrimenti la frase dice che cosa fare prima. Un esercizio
 * bloccato non si sceglie.
 */

use App\Enums\NaturaStorno;
use App\Models\Esercizio;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Services\Gestionale\PagamentoFornitoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/RendicontoViaRomaScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
});

/** Il 2025/2026 terminato con la voce «Pulizie», il 2026/2027 in corso sulla stessa gestione ordinaria; oggi è il 20/11/2026. */
function fceScenario($test): array
{
    vrmGiorno($test, '2026-01-02');
    // Il «Pagare» della fattura nasce nella categoria delle scadenze dell'amministratore.
    \App\Models\CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'Promemoria tecnici per l\'amministratore']);
    $s = be52Condominio();
    DB::table('esercizi')->where('id', $s['e']->id)->update(['nome' => 'Esercizio 2025/2026', 'data_inizio' => '2025-11-01', 'data_fine' => '2026-10-31']);
    $s['e'] = $s['e']->fresh();
    be52Unita($s, 'A', 'ugo', $s['tabella'], 1000.0);
    $s['pc'] = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $s['g']->id, 'nome' => 'Piano dei conti']);
    $s['pulizie'] = be52Voce($test, $s, $s['pc'], 'Pulizie', 'spesa', '3.000,00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    $s['e27'] = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2026/2027', 'data_inizio' => '2026-11-01',
        'data_fine' => '2027-10-31', 'stato' => 'aperto']);
    legaAEsercizio($s['e27'], $s['g']->id);
    $s['fornitore'] = be52Fornitore();
    vrmGiorno($test, '2026-11-20');

    return $s;
}

/** La fattura del 20/10/2026 messa per errore nel 2026/2027. */
function fceFatturaNelPostoSbagliato($test, array $s): FatturaPassiva
{
    return vrmFattura($test, $s, $s['fornitore'], 'FT-OTT', [[$s['pulizie']->id, 450.00]], '2026-10-20', ['esercizio_id' => $s['e27']->id]);
}

/** Le scritture della fattura (la competenza, non i pagamenti): esercizio, giorno, protocollo e importo del debito. @return list<array{0:int,1:string,2:string,3:int}> */
function fceScritture(FatturaPassiva $ft): array
{
    return DB::table('fattura_scrittura')->join('scritture_contabili', 'scritture_contabili.id', '=', 'fattura_scrittura.scrittura_contabile_id')
        ->where('fattura_scrittura.fattura_passiva_id', $ft->id)->where('fattura_scrittura.tipo', 'competenza')->whereNull('scritture_contabili.deleted_at')->orderBy('scritture_contabili.id')
        ->get(['scritture_contabili.id', 'scritture_contabili.esercizio_id', 'scritture_contabili.data_competenza', 'scritture_contabili.numero_protocollo'])
        ->map(fn ($r) => [(int) $r->esercizio_id, substr((string) $r->data_competenza, 0, 10), (string) $r->numero_protocollo,
            (int) DB::table('righe_scritture')->where('scrittura_id', $r->id)->where('tipo_riga', 'avere')->sum('importo')])
        ->all();
}

/** Il corpo della modifica come lo manda la pagina, con l'esercizio scelto. */
function fceModifica(FatturaPassiva $ft, array $s, int $esercizioId): array
{
    return be52PayloadModifica($ft, $s, [be52Riga($s['pulizie']->id, 450.00)], ['esercizio_id' => $esercizioId]);
}

it('1097: la fattura del 20/10/2026 messa nel 2026/2027 si riporta nel 2025/2026 terminato; la scrittura si toglie dal 2026/2027 e si rifà alla sua data', function () {
    $s = fceScenario($this);
    $ft = fceFatturaNelPostoSbagliato($this, $s);

    // Prima: nel 2026/2027, al suo primo giorno (la data del 20/10/2026 è prima del suo inizio).
    $protocollo = (string) $ft->numero_protocollo;
    expect((int) $ft->esercizio_id)->toBe((int) $s['e27']->id)
        ->and(fceScritture($ft))->toBe([[(int) $s['e27']->id, '2026-11-01', $protocollo, 45000]]);

    $this->actingAs($this->user)->put(route('admin.gestionale.fatture.update', [$s['c'], $ft]), fceModifica($ft, $s, (int) $s['e']->id))
        ->assertSessionHasNoErrors();

    // Dopo: nel 2025/2026, alla sua data; nel 2026/2027 non resta niente della fattura.
    $ft = $ft->fresh();
    expect((int) $ft->esercizio_id)->toBe((int) $s['e']->id)
        ->and($ft->data_documento->format('Y-m-d'))->toBe('2026-10-20')
        ->and((int) $ft->totale_documento)->toBe(45000)
        ->and(fceScritture($ft))->toBe([[(int) $s['e']->id, '2026-10-20', $protocollo, 45000]])
        ->and(DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('esercizio_id', $s['e27']->id)
            ->where('tipo_movimento', 'fattura_acquisto')->whereNull('deleted_at')->count())->toBe(0);
});

it('1097: senza l\'esercizio nel corpo la modifica tiene quello della fattura, come prima', function () {
    $s = fceScenario($this);
    $ft = fceFatturaNelPostoSbagliato($this, $s);

    $this->actingAs($this->user)->put(route('admin.gestionale.fatture.update', [$s['c'], $ft]),
        be52PayloadModifica($ft, $s, [be52Riga($s['pulizie']->id, 500.00)]))->assertSessionHasNoErrors();

    expect((int) $ft->fresh()->esercizio_id)->toBe((int) $s['e27']->id)
        ->and(fceScritture($ft->fresh()))->toBe([[(int) $s['e27']->id, '2026-11-01', (string) $ft->numero_protocollo, 50000]]);
});

it('1097: con un pagamento registrato la fattura non si sposta, e la frase dice di stornarlo; stornato, si sposta', function () {
    $s = fceScenario($this);
    $ft = fceFatturaNelPostoSbagliato($this, $s);
    $p = vrmPaga($this, $s, $s['fornitore'], [[$ft, 'pagamento', 45000]], '2026-11-20', extra: ['esercizio_id' => $s['e27']->id]);

    $this->actingAs($this->user)->put(route('admin.gestionale.fatture.update', [$s['c'], $ft]), fceModifica($ft->fresh(), $s, (int) $s['e']->id));
    expect(be52Errori()['esercizio_id'][0] ?? null)->toBe('La fattura ha già pagamenti: stornali, poi spostala.')
        ->and((int) $ft->fresh()->esercizio_id)->toBe((int) $s['e27']->id)
        ->and(fceScritture($ft->fresh()))->toBe([[(int) $s['e27']->id, '2026-11-01', (string) $ft->numero_protocollo, 45000]]);

    app(PagamentoFornitoreService::class)->stornaPagamento($p->fresh(), 'Pagamento della fattura sbagliata', NaturaStorno::ERRORE_REGISTRAZIONE);
    $this->actingAs($this->user)->put(route('admin.gestionale.fatture.update', [$s['c'], $ft]), fceModifica($ft->fresh(), $s, (int) $s['e']->id))
        ->assertSessionHasNoErrors();
    expect((int) $ft->fresh()->esercizio_id)->toBe((int) $s['e']->id)
        ->and(fceScritture($ft->fresh()))->toBe([[(int) $s['e']->id, '2026-10-20', (string) $ft->numero_protocollo, 45000]]);
});

it('1097: una fattura messa in un piano rate non si sposta, anche se il piano è in bozza', function () {
    $s = fceScenario($this);
    $ft = fceFatturaNelPostoSbagliato($this, $s);
    $piano = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Pulizie straordinarie',
        'stato' => 'bozza', 'tipo' => 'straordinario', 'numero_rate' => 1, 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false]);
    DB::table('piano_rate_fatture')->insert(['piano_rate_id' => $piano->id, 'fattura_passiva_id' => $ft->id, 'importo_collegato' => 45000,
        'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($this->user)->put(route('admin.gestionale.fatture.update', [$s['c'], $ft]), fceModifica($ft, $s, (int) $s['e']->id));

    expect(be52Errori()['esercizio_id'][0] ?? null)->toBe('La fattura è nel piano rate «Pulizie straordinarie»: toglila dal piano, poi spostala.')
        ->and((int) $ft->fresh()->esercizio_id)->toBe((int) $s['e27']->id);
});

it('1097: un esercizio bloccato non si sceglie, e la fattura resta dov\'era', function () {
    $s = fceScenario($this);
    $ft = fceFatturaNelPostoSbagliato($this, $s);
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'bloccato']);

    $this->actingAs($this->user)->put(route('admin.gestionale.fatture.update', [$s['c'], $ft]), fceModifica($ft, $s, (int) $s['e']->id))
        ->assertSessionHasErrors('esercizio_id');

    expect((int) $ft->fresh()->esercizio_id)->toBe((int) $s['e27']->id)
        ->and(fceScritture($ft->fresh()))->toBe([[(int) $s['e27']->id, '2026-11-01', (string) $ft->numero_protocollo, 45000]]);
});

it('1097: la pagina di modifica sa se la fattura si sposta e, se no, perché', function () {
    $s = fceScenario($this);
    $ft = fceFatturaNelPostoSbagliato($this, $s);

    $this->actingAs($this->user)->get(route('admin.gestionale.fatture.edit', [$s['c'], $ft]))
        ->assertInertia(fn ($page) => $page->where('spostamento.possibile', true)->where('spostamento.motivo', null));

    $piano = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Pulizie straordinarie',
        'stato' => 'bozza', 'tipo' => 'straordinario', 'numero_rate' => 1, 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false]);
    DB::table('piano_rate_fatture')->insert(['piano_rate_id' => $piano->id, 'fattura_passiva_id' => $ft->id, 'importo_collegato' => 45000,
        'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($this->user)->get(route('admin.gestionale.fatture.edit', [$s['c'], $ft]))
        ->assertInertia(fn ($page) => $page->where('spostamento.possibile', false)
            ->where('spostamento.motivo', 'La fattura è nel piano rate «Pulizie straordinarie»: toglila dal piano, poi spostala.'));
});
