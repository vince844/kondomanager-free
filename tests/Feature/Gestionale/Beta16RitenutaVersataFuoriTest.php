<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La ritenuta versata fuori dal programma.
 *
 * Il caso: l'idraulico in appalto al 4 %, due fatture da € 7.500,00 + IVA, ritenuta € 300,00 l'una, pagate il 10/06/2026 e il 10/07/2026. Il
 * cumulo dei € 500,00 si raggiunge a luglio: una bozza sola da € 600,00. La ritenuta di giugno era già stata versata il 16/07/2026 con l'F24
 * della banca. Si segna «versata fuori dal programma»: nasce una delega versata da € 300,00 con la sola ritenuta di giugno, la bozza resta con
 * luglio. Con «Da registrare» il debito verso l'Erario scende e la banca scende; con «È già nel programma» nessuna scrittura, e la ritenuta conta
 * versata lo stesso (il pagato della fattura, lo scadenzario). «Annulla la segnatura» la rimette da versare.
 */

use App\Actions\Gestionale\Movimenti\GeneraDelegheF24Action;
use App\Enums\Fiscale\StatoDelegaF24;
use App\Enums\TipoAllocazioneFattura;
use App\Models\CategoriaEvento;
use App\Models\Condominio;
use App\Models\Gestionale\DelegaF24;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PagamentoFornitore;
use App\Models\User;
use App\Services\Gestionale\PagamentoFornitoreService;
use App\Services\Gestionale\PagatoAllaData;
use App\Services\Gestionale\StatoPatrimonialePaginaService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole('amministratore');
    CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'Promemoria tecnici per l\'amministratore']);
});

/** Il condominio, l'idraulico in appalto al 4 %, le due fatture pagate a giugno e a luglio, e la bozza da € 600,00. */
function vfScenario($test): array
{
    $ctx = setupPagamentiService();
    $ctx[3]->update(['soggetto_ritenuta' => true, 'perc_ritenuta' => 4, 'perc_imponibile_ritenuta' => 100, 'tipo_ritenuta' => 'appalto_4',
        'natura_percipiente' => 'persona_fisica_irpef']);
    $ctx[3]->refresh();
    $ctx[0]->update(['codice_fiscale' => '80012345678']);

    $giugno = vfFattura($ctx, 'FT-6', '2026-06-01');
    $luglio = vfFattura($ctx, 'FT-7', '2026-07-01');
    $pGiugno = vfPaga($ctx, $giugno, '2026-06-10');
    $pLuglio = vfPaga($ctx, $luglio, '2026-07-10');
    expect((int) $pGiugno->importo_ritenuta)->toBe(30000)->and((int) $pLuglio->importo_ritenuta)->toBe(30000);

    $test->actingAs($test->admin)->post(route('admin.gestionale.f24.genera', $ctx[0]->id))->assertRedirect()->assertSessionHasNoErrors();
    $bozza = DelegaF24::where('condominio_id', $ctx[0]->id)->aperte()->sole();
    expect((int) $bozza->totale_debito)->toBe(60000);

    return [$ctx, $bozza, $giugno, $luglio, $pGiugno, $pLuglio];
}

function vfFattura(array $ctx, string $numero, string $data): FatturaPassiva
{
    return registraFatturaServiceTest($ctx, ['applica_ritenuta' => true, 'numero_documento' => $numero, 'data_documento' => $data, 'data_scadenza' => $data,
        'righe' => [['descrizione' => 'Riparazione', 'importo_imponibile' => 7500.00, 'aliquota_iva' => 22, 'conto_id' => $ctx[5]->id, 'is_sopravvenienza' => false]]]);
}

function vfPaga(array $ctx, FatturaPassiva $fattura, string $data): PagamentoFornitore
{
    return (new PagamentoFornitoreService)->registraPagamento(datiPagamento($ctx, $fattura->fresh(), [
        'data_pagamento' => $data,
        'esercizio_id' => $ctx[1]->id,
        'allocazioni' => [['fattura_id' => $fattura->id, 'tipo' => TipoAllocazioneFattura::PAGAMENTO->value, 'importo_allocato_cents' => (int) $fattura->fresh()->netto_a_pagare]],
    ]));
}

/** La richiesta della finestra «Versata fuori dal programma». */
function vfSegna($test, array $ctx, DelegaF24 $delega, array $pagamenti, array $extra = [])
{
    return $test->actingAs($test->admin)
        ->from(route('admin.gestionale.f24.show', [$ctx[0]->id, $delega->id]))
        ->post(route('admin.gestionale.f24.versata-fuori', [$ctx[0]->id, $delega->id]), array_merge([
            'pagamenti' => array_map(fn (PagamentoFornitore $p) => $p->id, $pagamenti),
            'data_versamento' => '2026-07-16',
            'protocollo' => null,
            'uscita' => 'da_registrare',
            'conto_corrente_id' => $ctx[4],
            'idempotency_key' => (string) Str::uuid(),
        ], $extra));
}

/** I debiti verso l'Erario per le ritenute (avere − dare del conto 2202), in centesimi. */
function vfErario(int $condominioId): int
{
    $conto = DB::table('conti_contabili')->where('condominio_id', $condominioId)->where('ruolo', 'debiti_erario_ritenute')->value('id');

    return (int) DB::table('righe_scritture')->where('conto_contabile_id', $conto)
        ->selectRaw("COALESCE(SUM(CASE WHEN tipo_riga='avere' THEN importo ELSE -importo END), 0) as s")->value('s');
}

/** Il saldo della banca (dare − avere), in centesimi. */
function vfBanca(int $contoId): int
{
    return (int) DB::table('righe_scritture')->where('conto_contabile_id', $contoId)
        ->selectRaw("COALESCE(SUM(CASE WHEN tipo_riga='dare' THEN importo ELSE -importo END), 0) as s")->value('s');
}

function vfFuori(array $ctx): DelegaF24
{
    return DelegaF24::where('condominio_id', $ctx[0]->id)->where('origine', DelegaF24::ORIGINE_FUORI)->sole();
}

it('con l\'uscita da registrare: una delega versata da € 300,00 con la sola ritenuta di giugno, il debito verso l\'Erario e la banca scendono, la bozza resta con luglio', function () {
    [$ctx, $bozza, $giugno, , $pGiugno, $pLuglio] = vfScenario($this);
    $erarioPrima = vfErario($ctx[0]->id);
    $bancaPrima = vfBanca($ctx[4]);

    vfSegna($this, $ctx, $bozza, [$pGiugno], ['protocollo' => 'PROT-0716'])->assertRedirect()->assertSessionHasNoErrors()
        ->assertSessionHas('message', [
            'type' => 'success',
            'message' => '€ 300,00 segnati come versati il 16/07/2026 fuori dal programma, con l\'uscita dal conto. Nella delega restano € 300,00 da versare.',
        ]);

    $fuori = vfFuori($ctx);
    expect($fuori->stato)->toBe(StatoDelegaF24::VERSATA)
        ->and((int) $fuori->totale_debito)->toBe(30000)
        ->and($fuori->data_versamento->toDateString())->toBe('2026-07-16')
        ->and($fuori->protocollo)->toBe('PROT-0716')
        ->and($fuori->scrittura_contabile_id)->not->toBeNull()
        ->and($fuori->righe()->with('pagamenti')->get()->flatMap->pagamenti->pluck('id')->all())->toBe([$pGiugno->id]);
    expect($fuori->scrittura->data_competenza->toDateString())->toBe('2026-07-16');

    // La bozza resta, con la sola ritenuta di luglio.
    $bozza->refresh();
    expect((int) $bozza->totale_debito)->toBe(30000)->and($bozza->stato)->toBe(StatoDelegaF24::BOZZA)
        ->and($bozza->righe()->with('pagamenti')->get()->flatMap->pagamenti->pluck('id')->all())->toBe([$pLuglio->id])
        ->and((int) $bozza->righe()->sum('importo_debito'))->toBe(30000);

    expect(vfErario($ctx[0]->id))->toBe($erarioPrima - 30000)
        ->and(vfBanca($ctx[4]))->toBe($bancaPrima - 30000);

    // L'Inbox segue la bozza: il suo «F24 da versare» dice € 300,00.
    $compito = \App\Models\Evento::where('meta->type', \App\Services\Gestionale\F24\PromemoriaDelleRitenute::TIPO)->where('is_completed', false)->sole();
    expect($compito->meta['context']['delega_f24_id'])->toBe($bozza->id)->and((int) $compito->meta['importo'])->toBe(30000);

    // «Aggiorna scadenze» rifà una delega sola da € 300,00: giugno non torna.
    $this->actingAs($this->admin)->post(route('admin.gestionale.f24.genera', $ctx[0]->id))->assertRedirect()->assertSessionHasNoErrors();
    $aperte = DelegaF24::where('condominio_id', $ctx[0]->id)->aperte()->get();
    expect($aperte)->toHaveCount(1)->and((int) $aperte->first()->totale_debito)->toBe(30000)
        ->and((int) app(GeneraDelegheF24Action::class)->ritenuteDaVersare($ctx[0])->sum('importo'))->toBe(0);

    // Lo scadenzario e la scheda dicono l'origine; il modello F24 non si stampa per lei.
    $indice = $this->actingAs($this->admin)->get(route('admin.gestionale.f24.index', $ctx[0]->id))->assertOk()->viewData('page')['props'];
    expect(collect($indice['deleghe']['data'])->firstWhere('id', $fuori->id)['origine'])->toBe('fuori');
    $scheda = $this->actingAs($this->admin)->get(route('admin.gestionale.f24.show', [$ctx[0]->id, $fuori->id]))->assertOk()->viewData('page')['props'];
    expect($scheda['delega']['origine'])->toBe('fuori');
    $this->actingAs($this->admin)->get(route('admin.gestionale.f24.modello', [$ctx[0]->id, $fuori->id]))->assertNotFound();

    // La ritenuta di giugno è versata alla data, per il pagato della fattura.
    expect(app(PagatoAllaData::class)->perFatture($ctx[0]->id, '2026-07-31')[$giugno->id]['ritenute_da_versare'])->toBe(0);
});

it('senza l\'uscita: nessuna scrittura, la ritenuta conta versata dal giorno del versamento, la situazione patrimoniale nomina la cifra rimasta sul conto', function () {
    [$ctx, $bozza, $giugno, $luglio, $pGiugno] = vfScenario($this);
    $erarioPrima = vfErario($ctx[0]->id);
    $bancaPrima = vfBanca($ctx[4]);
    $scrittureprima = DB::table('scritture_contabili')->count();

    vfSegna($this, $ctx, $bozza, [$pGiugno], ['uscita' => 'gia_nel_programma', 'conto_corrente_id' => null])->assertRedirect()->assertSessionHasNoErrors()
        ->assertSessionHas('message', [
            'type' => 'success',
            'message' => '€ 300,00 segnati come versati il 16/07/2026 fuori dal programma, senza registrazioni. Nella delega restano € 300,00 da versare.',
        ]);

    $fuori = vfFuori($ctx);
    expect($fuori->stato)->toBe(StatoDelegaF24::VERSATA)->and($fuori->scrittura_contabile_id)->toBeNull()
        ->and(DB::table('scritture_contabili')->count())->toBe($scrittureprima)
        ->and(vfErario($ctx[0]->id))->toBe($erarioPrima)->and(vfBanca($ctx[4]))->toBe($bancaPrima);

    // Fuori dal cumulo e dai ricalcoli.
    expect(app(GeneraDelegheF24Action::class)->ritenuteDaVersare($ctx[0])->pluck('pagamento.id')->all())->toBe([]);
    $this->actingAs($this->admin)->post(route('admin.gestionale.f24.genera', $ctx[0]->id))->assertRedirect();
    expect((int) DelegaF24::where('condominio_id', $ctx[0]->id)->aperte()->sum('totale_debito'))->toBe(30000);

    // Il pagato della fattura di giugno: la ritenuta è da versare prima del 16/07, versata dal 16/07.
    $pagato = app(PagatoAllaData::class);
    expect($pagato->perFatture($ctx[0]->id, '2026-07-15')[$giugno->id]['ritenute_da_versare'])->toBe(30000)
        ->and($pagato->perFatture($ctx[0]->id, '2026-07-16')[$giugno->id]['ritenute_da_versare'])->toBe(0)
        ->and($pagato->perFatture($ctx[0]->id, '2026-07-16')[$luglio->id]['ritenute_da_versare'])->toBe(30000);

    // La situazione patrimoniale: i debiti verso l'Erario restano sul conto, e la cifra versata fuori senza scrittura si nomina.
    $debiti = app(StatoPatrimonialePaginaService::class)->costruisci($ctx[0], $ctx[1])['debiti'];
    expect($erarioPrima)->toBe(60000)->and($debiti['saldo_erario'])->toBe($erarioPrima)
        ->and($debiti['erario_versate_fuori'])->toBe([[
            'delega_id' => $fuori->id, 'importo' => 30000, 'data_versamento' => '2026-07-16',
            'frase' => '€ 300,00 versati fuori dal programma il 16/07/2026 senza registrazioni: restano sui debiti verso l\'Erario finché non li chiude la registrazione già fatta',
            'frase_per_la_stampa' => '€ 300,00 di ritenute risultano versati il 16/07/2026 con un altro F24; il versamento non è ancora registrato nei conti, per questo restano fra i debiti verso l\'Erario.',
        ]]);

    // La nota sintetica: le ritenute da versare non contano quella versata fuori, e la dice a parte.
    $r4 = \App\Services\Gestionale\FattiDellaNota::r4($debiti);
    expect(str_replace(\App\Services\Gestionale\FattiDellaNota::SPAZIO, ' ', $r4['frase']))->toBe('Le ritenute da versare all\'Erario sono € 300,00.'
        .' Sui debiti verso l\'Erario restano anche € 300,00 di ritenute già versate con un altro F24, in attesa che i conti registrino il versamento.');
});

/** La registrazione che l'amministratore aveva fatto da sé per l'F24 versato con la banca: DARE 2202 / AVERE banca. */
function vfRegistrazioneGiaFatta(array $ctx, int $importo, string $data): void
{
    $conto = DB::table('conti_contabili')->where('condominio_id', $ctx[0]->id)->where('ruolo', 'debiti_erario_ritenute')->value('id');
    $s = \App\Models\Gestionale\ScritturaContabile::create(['condominio_id' => $ctx[0]->id, 'esercizio_id' => $ctx[1]->id, 'data_registrazione' => $data,
        'data_competenza' => $data, 'causale' => 'F24 versato con la banca', 'tipo_movimento' => 'rettifica', 'stato' => 'registrata', 'idempotency_key' => (string) Str::uuid()]);
    $s->righe()->create(['conto_contabile_id' => $conto, 'tipo_riga' => 'dare', 'importo' => $importo]);
    $s->righe()->create(['conto_contabile_id' => $ctx[4], 'tipo_riga' => 'avere', 'importo' => $importo]);
}

it('«È già nel programma» con la registrazione già fatta sui debiti verso l\'Erario: le ritenute da versare sono quelle di luglio, e nessuna frase dice versate fuori', function () {
    [$ctx, $bozza, , , $pGiugno] = vfScenario($this);
    vfSegna($this, $ctx, $bozza, [$pGiugno], ['uscita' => 'gia_nel_programma', 'conto_corrente_id' => null])->assertSessionHasNoErrors();
    vfRegistrazioneGiaFatta($ctx, 30000, '2026-07-16');

    $debiti = app(StatoPatrimonialePaginaService::class)->costruisci($ctx[0], $ctx[1])['debiti'];
    expect($debiti['saldo_erario'])->toBe(30000)
        // La pagina e la stampa leggono la stessa lista: vuota, il conto non porta niente in più.
        ->and($debiti['erario_versate_fuori'])->toBe([]);

    $r4 = \App\Services\Gestionale\FattiDellaNota::r4($debiti);
    expect(str_replace(\App\Services\Gestionale\FattiDellaNota::SPAZIO, ' ', $r4['frase']))->toBe('Le ritenute da versare all\'Erario sono € 300,00.');
});

it('sul conto delle ritenute ci sono anche cifre scritte a mano: la registrazione già fatta conta lo stesso, e le ritenute da versare sono tutte quelle sul conto', function () {
    [$ctx, $bozza, , , $pGiugno] = vfScenario($this);
    vfSegna($this, $ctx, $bozza, [$pGiugno], ['uscita' => 'gia_nel_programma', 'conto_corrente_id' => null])->assertSessionHasNoErrors();
    vfRegistrazioneGiaFatta($ctx, 30000, '2026-07-16');
    // Le ritenute del programma di prima, scritte a mano in avere: ancora da versare.
    $conto = DB::table('conti_contabili')->where('condominio_id', $ctx[0]->id)->where('ruolo', 'debiti_erario_ritenute')->value('id');
    $s = \App\Models\Gestionale\ScritturaContabile::create(['condominio_id' => $ctx[0]->id, 'esercizio_id' => $ctx[1]->id, 'data_registrazione' => '2026-01-05',
        'data_competenza' => '2026-01-05', 'causale' => 'Ritenute di prima', 'tipo_movimento' => 'rettifica', 'stato' => 'registrata', 'idempotency_key' => (string) Str::uuid()]);
    $s->righe()->create(['conto_contabile_id' => $ctx[4], 'tipo_riga' => 'dare', 'importo' => 50000]);
    $s->righe()->create(['conto_contabile_id' => $conto, 'tipo_riga' => 'avere', 'importo' => 50000]);

    $debiti = app(StatoPatrimonialePaginaService::class)->costruisci($ctx[0], $ctx[1])['debiti'];
    $r4 = \App\Services\Gestionale\FattiDellaNota::r4($debiti);

    expect($debiti['saldo_erario'])->toBe(80000)->and($debiti['erario_versate_fuori'])->toBe([])
        ->and(str_replace(\App\Services\Gestionale\FattiDellaNota::SPAZIO, ' ', $r4['frase']))->toBe('Le ritenute da versare all\'Erario sono € 800,00.');
});

it('due ritenute segnate fuori, e la registrazione già fatta solo per una: la frase «versate fuori» resta per la parte che il conto porta in più', function () {
    [$ctx, $bozza, , , $pGiugno, $pLuglio] = vfScenario($this);
    vfSegna($this, $ctx, $bozza, [$pGiugno], ['uscita' => 'gia_nel_programma', 'conto_corrente_id' => null])->assertSessionHasNoErrors();
    vfSegna($this, $ctx, $bozza->fresh(), [$pLuglio], ['uscita' => 'gia_nel_programma', 'conto_corrente_id' => null, 'data_versamento' => '2026-07-20'])
        ->assertSessionHasNoErrors();
    vfRegistrazioneGiaFatta($ctx, 30000, '2026-07-16');

    $debiti = app(StatoPatrimonialePaginaService::class)->costruisci($ctx[0], $ctx[1])['debiti'];
    expect($debiti['saldo_erario'])->toBe(30000)
        ->and(array_column($debiti['erario_versate_fuori'], 'importo'))->toBe([30000])
        ->and(array_column($debiti['erario_versate_fuori'], 'data_versamento'))->toBe(['2026-07-20']);

    $r4 = \App\Services\Gestionale\FattiDellaNota::r4($debiti);
    expect(str_replace(\App\Services\Gestionale\FattiDellaNota::SPAZIO, ' ', $r4['frase']))->toBe('Non ci sono ritenute da versare all\'Erario.'
        .' Sui debiti verso l\'Erario restano anche € 300,00 di ritenute già versate con un altro F24, in attesa che i conti registrino il versamento.');
});

it('«Annulla la segnatura»: senza la scrittura la delega va stornata senza scritture, con la scrittura si storna il versamento; le ritenute tornano da versare', function (string $uscita) {
    [$ctx, $bozza, , , $pGiugno] = vfScenario($this);
    $erarioPrima = vfErario($ctx[0]->id);
    vfSegna($this, $ctx, $bozza, [$pGiugno], $uscita === 'gia_nel_programma' ? ['uscita' => $uscita, 'conto_corrente_id' => null] : [])
        ->assertRedirect()->assertSessionHasNoErrors();
    $fuori = vfFuori($ctx);
    $scrittureDopo = DB::table('scritture_contabili')->count();

    $this->actingAs($this->admin)->from(route('admin.gestionale.f24.show', [$ctx[0]->id, $fuori->id]))
        ->post(route('admin.gestionale.f24.storna', [$ctx[0]->id, $fuori->id]), ['motivo' => 'Segnata per sbaglio'])
        ->assertRedirect()->assertSessionHasNoErrors()
        ->assertSessionHas('message', [
            'type' => 'success',
            'message' => $uscita === 'gia_nel_programma'
                ? 'Segnatura annullata: le ritenute tornano da versare e rientrano nel prossimo calcolo.'
                : 'Segnatura annullata e versamento stornato: le ritenute tornano da versare e rientrano nel prossimo calcolo.',
        ]);

    $fuori->refresh();
    expect($fuori->stato)->toBe(StatoDelegaF24::STORNATA)->and($fuori->motivo_annullamento)->toBe('Segnata per sbaglio')
        ->and(DB::table('scritture_contabili')->count())->toBe($scrittureDopo + ($uscita === 'gia_nel_programma' ? 0 : 1))
        ->and(vfErario($ctx[0]->id))->toBe($erarioPrima);

    $this->actingAs($this->admin)->post(route('admin.gestionale.f24.genera', $ctx[0]->id))->assertRedirect()->assertSessionHasNoErrors();
    $aperte = DelegaF24::where('condominio_id', $ctx[0]->id)->aperte()->get();
    expect($aperte)->toHaveCount(1)->and((int) $aperte->first()->totale_debito)->toBe(60000);
})->with(['da_registrare', 'gia_nel_programma']);

/** L'avviso che la scheda della delega mostra prima di «Annulla la segnatura». */
function vfAvvisoDellAnnullamento($test, array $ctx, DelegaF24 $delega): ?string
{
    return $test->actingAs($test->admin)->get(route('admin.gestionale.f24.show', [$ctx[0]->id, $delega->id]))->assertOk()
        ->viewData('page')['props']['avviso_annulla_segnatura'];
}

it('«Annulla la segnatura» senza scrittura: con la data in un esercizio chiuso o col rendiconto approvato la scheda lo dice prima; con la scrittura no', function () {
    [$ctx, $bozza, , , $pGiugno, $pLuglio] = vfScenario($this);
    $this->withoutVite();
    vfSegna($this, $ctx, $bozza, [$pGiugno], ['uscita' => 'gia_nel_programma', 'conto_corrente_id' => null])->assertSessionHasNoErrors();
    $senza = vfFuori($ctx);
    expect(vfAvvisoDellAnnullamento($this, $ctx, $senza))->toBeNull();

    \App\Models\Gestionale\RendicontoVersione::create(['condominio_id' => $ctx[0]->id, 'esercizio_id' => $ctx[1]->id, 'numero' => 1,
        'stato' => \App\Models\Gestionale\RendicontoVersione::APPROVATA, 'forma' => \App\Models\Gestionale\RendicontoVersione::FORMA,
        'cifre' => ['forma' => \App\Models\Gestionale\RendicontoVersione::FORMA], 'calcolato_il' => now(), 'data_delibera' => '2027-03-15',
        'riparto_approvato' => true, 'pdf' => ['parti' => [], 'documenti' => []]]);
    expect(vfAvvisoDellAnnullamento($this, $ctx, $senza))->toBe('Il 16/07/2026 è nell\'esercizio «Esercizio 2026», con il rendiconto approvato il 15/03/2027:'
        .' le stampe di quell\'esercizio rifatte da ora mostreranno la ritenuta da versare.');

    DB::table('esercizi')->where('id', $ctx[1]->id)->update(['stato' => 'bloccato']);
    // Dalla 1.13.0-beta.2 l'avviso dice lo stato vero (gruppo D della tabella stato × azione), non «chiuso».
    expect(vfAvvisoDellAnnullamento($this, $ctx, $senza))->toBe('Il 16/07/2026 è nell\'esercizio «Esercizio 2026», che è bloccato, con il rendiconto approvato il'
        .' 15/03/2027: le stampe di quell\'esercizio rifatte da ora mostreranno la ritenuta da versare.');
    DB::table('rendiconto_versioni')->delete();
    expect(vfAvvisoDellAnnullamento($this, $ctx, $senza))->toBe('Il 16/07/2026 è nell\'esercizio «Esercizio 2026», che è bloccato:'
        .' le stampe di quell\'esercizio rifatte da ora mostreranno la ritenuta da versare.');

    // Con la scrittura lo storno ha la sua data, e il passato non cambia: nessun avviso.
    DB::table('esercizi')->where('id', $ctx[1]->id)->update(['stato' => 'aperto']);
    vfSegna($this, $ctx, $bozza->fresh(), [$pLuglio], ['data_versamento' => '2026-07-20'])->assertSessionHasNoErrors();
    $con = DelegaF24::where('origine', DelegaF24::ORIGINE_FUORI)->whereNotNull('scrittura_contabile_id')->sole();
    DB::table('esercizi')->where('id', $ctx[1]->id)->update(['stato' => 'bloccato']);
    expect(vfAvvisoDellAnnullamento($this, $ctx, $con))->toBeNull();
});

it('la segnatura senza scrittura e il suo annullamento sono nel registro delle modifiche: chi, la delega, la cifra e il motivo', function () {
    [$ctx, $bozza, , , $pGiugno] = vfScenario($this);
    $prima = \App\Models\RegistroModifica::query()->max('id') ?? 0;
    vfSegna($this, $ctx, $bozza, [$pGiugno], ['uscita' => 'gia_nel_programma', 'conto_corrente_id' => null, 'protocollo' => 'PROT-77'])->assertSessionHasNoErrors();
    $fuori = vfFuori($ctx);
    $this->actingAs($this->admin)->post(route('admin.gestionale.f24.storna', [$ctx[0]->id, $fuori->id]), ['motivo' => 'Segnata per sbaglio'])->assertSessionHasNoErrors();

    $righe = \App\Models\RegistroModifica::query()->where('id', '>', $prima)->where('oggetto_tipo', 'delega_f24')->orderBy('id')->get();
    expect($righe)->toHaveCount(2)
        ->and($righe->pluck('oggetto_id')->all())->toBe([$fuori->id, $fuori->id])
        ->and($righe[0]->area)->toBe('contabilita')
        ->and($righe[0]->oggetto_nome)->toBe('Delega F24 PROT-77')
        ->and($righe[0]->riepilogo)->toBe('€ 300,00 di ritenute segnati come versati il 16/07/2026 con un altro F24, senza registrazioni')
        ->and($righe[1]->riepilogo)->toBe('Segnatura annullata: € 300,00 di ritenute tornano da versare')
        ->and($righe[1]->perche)->toBe('Segnata per sbaglio')
        ->and($righe[0]->autore_id)->toBe($this->admin->id)
        ->and(array_keys($righe[0]->condomini()))->toBe([$ctx[0]->id]);
});

it('scelte tutte le ritenute, la bozza non resta vuota', function () {
    [$ctx, $bozza, , , $pGiugno, $pLuglio] = vfScenario($this);

    vfSegna($this, $ctx, $bozza, [$pGiugno, $pLuglio], ['uscita' => 'gia_nel_programma', 'conto_corrente_id' => null])->assertRedirect()->assertSessionHasNoErrors()
        ->assertSessionHas('message', ['type' => 'success', 'message' => '€ 600,00 segnati come versati il 16/07/2026 fuori dal programma, senza registrazioni.']);

    expect(DelegaF24::find($bozza->id))->toBeNull()
        ->and(DB::table('righe_f24')->where('delega_f24_id', $bozza->id)->count())->toBe(0)
        ->and((int) vfFuori($ctx)->totale_debito)->toBe(60000)
        ->and(DelegaF24::where('condominio_id', $ctx[0]->id)->aperte()->count())->toBe(0);

    // L'Inbox: nessun «F24 da versare» resta aperto, e nessun «Prepara le deleghe F24» nasce.
    expect(\App\Models\Evento::where('meta->type', \App\Services\Gestionale\F24\PromemoriaDelleRitenute::TIPO)->where('is_completed', false)
        ->count())->toBe(0);
});

it('il doppio invio scrive una volta; una delega confermata o versata, una ritenuta di un\'altra delega, un riferimento già usato e una data in un esercizio chiuso con l\'uscita si rifiutano', function () {
    [$ctx, $bozza, , , $pGiugno, $pLuglio] = vfScenario($this);
    $chiave = (string) Str::uuid();

    vfSegna($this, $ctx, $bozza, [$pGiugno], ['idempotency_key' => $chiave])->assertRedirect()->assertSessionHasNoErrors();
    $scritture = DB::table('scritture_contabili')->count();
    vfSegna($this, $ctx, $bozza, [$pGiugno], ['idempotency_key' => $chiave])->assertRedirect()->assertSessionHasNoErrors();
    expect(DelegaF24::where('origine', DelegaF24::ORIGINE_FUORI)->count())->toBe(1)->and(DB::table('scritture_contabili')->count())->toBe($scritture);

    // La ritenuta già segnata non sta più nella bozza: un secondo invio con un'altra chiave si rifiuta.
    vfSegna($this, $ctx, $bozza, [$pGiugno])->assertSessionHasErrors(['pagamenti' => 'Una delle ritenute scelte non è più in questa delega: ricarica la pagina.']);

    // Il riferimento è unico.
    $fuori = vfFuori($ctx);
    $fuori->update(['protocollo' => 'PROT-1']);
    vfSegna($this, $ctx, $bozza, [$pLuglio], ['protocollo' => 'PROT-1'])->assertSessionHasErrors(['protocollo' => 'Questo riferimento è già su un\'altra delega F24.']);

    // Una delega confermata non si segna da qui; nemmeno una versata.
    $bozza->update(['stato' => StatoDelegaF24::CONFERMATA]);
    vfSegna($this, $ctx, $bozza, [$pLuglio])->assertSessionHasErrors(['stato_delega' => 'Solo le ritenute di una delega in bozza si segnano versate fuori dal programma.']);
    vfSegna($this, $ctx, $fuori, [$pGiugno])->assertSessionHasErrors(['stato_delega' => 'Solo le ritenute di una delega in bozza si segnano versate fuori dal programma.']);
    $bozza->update(['stato' => StatoDelegaF24::BOZZA]);

    // La ritenuta di un'altra delega viva: rifiutata.
    vfSegna($this, $ctx, $bozza, [$pGiugno, $pLuglio])->assertSessionHasErrors(['pagamenti']);

    // Una data in un esercizio chiuso (dopo il pagamento: prima non si accetta): con l'uscita no, «È già nel programma» sì.
    DB::table('esercizi')->where('id', $ctx[1]->id)->update(['stato' => 'bloccato']);
    vfSegna($this, $ctx, $bozza, [$pLuglio], ['data_versamento' => '2026-07-16'])
        // F02 (1.13.0-beta.2): la frase dice lo stato vero.
        ->assertSessionHasErrors(['uscita' => 'Il 16/07/2026 è nell\'esercizio «Esercizio 2026», bloccato: l\'uscita dalla banca non si registra più. Scegli «È già nel programma».']);
    vfSegna($this, $ctx, $bozza, [$pLuglio], ['data_versamento' => '2026-07-16', 'uscita' => 'gia_nel_programma', 'conto_corrente_id' => null])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(DelegaF24::where('origine', DelegaF24::ORIGINE_FUORI)->count())->toBe(2);
});

it('la data del versamento: non dopo oggi, nel giorno di chi lavora, e non prima del pagamento più vecchio fra quelli scelti', function () {
    [$ctx, $bozza, , , $pGiugno, $pLuglio] = vfScenario($this);

    // Prima del pagamento di giugno (10/06/2026): la ritenuta non c'era ancora.
    vfSegna($this, $ctx, $bozza, [$pLuglio, $pGiugno], ['data_versamento' => '2026-06-09', 'uscita' => 'gia_nel_programma', 'conto_corrente_id' => null])
        ->assertSessionHasErrors(['data_versamento' => 'Il versamento non può essere prima del pagamento: la ritenuta più vecchia che hai scelto è del 10/06/2026.']);

    // Alle 23:30 del 16/07/2026 in UTC a Roma è già il 17: il 17 si accetta, il 18 no.
    \Illuminate\Support\Carbon::setTestNow('2026-07-16 23:30:00');
    vfSegna($this, $ctx, $bozza, [$pLuglio], ['data_versamento' => '2026-07-18', 'uscita' => 'gia_nel_programma', 'conto_corrente_id' => null])
        ->assertSessionHasErrors(['data_versamento' => 'La data del versamento non può essere dopo oggi.']);
    expect(DelegaF24::where('origine', DelegaF24::ORIGINE_FUORI)->count())->toBe(0);

    vfSegna($this, $ctx, $bozza, [$pGiugno], ['data_versamento' => '2026-06-10', 'uscita' => 'gia_nel_programma', 'conto_corrente_id' => null])
        ->assertSessionHasNoErrors();
    vfSegna($this, $ctx, $bozza->fresh(), [$pLuglio], ['data_versamento' => '2026-07-17', 'uscita' => 'gia_nel_programma', 'conto_corrente_id' => null])
        ->assertSessionHasNoErrors();
    expect(DelegaF24::where('origine', DelegaF24::ORIGINE_FUORI)->count())->toBe(2);
    \Illuminate\Support\Carbon::setTestNow();
});

it('scelte tutte le ritenute, il secondo invio della stessa finestra porta alla delega già nata, non a una pagina d\'errore', function () {
    [$ctx, $bozza, , , $pGiugno, $pLuglio] = vfScenario($this);
    $chiave = (string) Str::uuid();
    $dati = ['idempotency_key' => $chiave, 'uscita' => 'gia_nel_programma', 'conto_corrente_id' => null];

    vfSegna($this, $ctx, $bozza, [$pGiugno, $pLuglio], $dati)->assertRedirect()->assertSessionHasNoErrors();
    $fuori = vfFuori($ctx);
    expect(DelegaF24::find($bozza->id))->toBeNull();

    vfSegna($this, $ctx, $bozza, [$pGiugno, $pLuglio], $dati)
        ->assertRedirect(route('admin.gestionale.f24.show', [$ctx[0]->id, $fuori->id]))->assertSessionHasNoErrors()
        ->assertSessionHas('message', ['type' => 'success', 'message' => '€ 600,00 segnati come versati il 16/07/2026 fuori dal programma, senza registrazioni.']);
    expect(DelegaF24::where('origine', DelegaF24::ORIGINE_FUORI)->count())->toBe(1);

    // Una bozza che non c'è, con una chiave nuova: resta il 404.
    vfSegna($this, $ctx, $bozza, [$pGiugno])->assertNotFound();
});

it('una ritenuta o una delega di un altro condominio: 404', function () {
    [$ctx, $bozza, , , $pGiugno] = vfScenario($this);
    $altro = Condominio::factory()->create();
    $pagamentoAltrui = PagamentoFornitore::query()->whereKey($pGiugno->id)->first()->replicate();
    $pagamentoAltrui->condominio_id = $altro->id;
    $pagamentoAltrui->uuid = (string) Str::uuid();
    $pagamentoAltrui->idempotency_key = (string) Str::uuid();
    $pagamentoAltrui->scrittura_contabile_id = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $altro->id, 'esercizio_id' => $ctx[1]->id, 'numero_protocollo' => 'ALTRO-1', 'data_registrazione' => '2026-06-10',
        'data_competenza' => '2026-06-10', 'causale' => 'Pagamento', 'tipo_movimento' => 'pagamento_fornitore', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
    $pagamentoAltrui->save();

    vfSegna($this, $ctx, $bozza, [$pagamentoAltrui])->assertNotFound();
    expect(DelegaF24::where('origine', DelegaF24::ORIGINE_FUORI)->count())->toBe(0);

    $risposta = $this->actingAs($this->admin)->post(route('admin.gestionale.f24.versata-fuori', [$altro->id, $bozza->id]), [
        'pagamenti' => [$pGiugno->id], 'data_versamento' => '2026-07-16', 'uscita' => 'gia_nel_programma', 'idempotency_key' => (string) Str::uuid(),
    ]);
    expect($risposta->status())->toBeIn([403, 404]);
    expect(DelegaF24::where('origine', DelegaF24::ORIGINE_FUORI)->count())->toBe(0);
});
