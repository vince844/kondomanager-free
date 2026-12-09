<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'estratto conto per esercizi: un blocco per ogni esercizio scelto nel menu (`?esercizi=12,11`), il più recente in alto, dentro in ordine di data.
 * Un movimento è dell'esercizio della sua scrittura. Le cifre di un blocco sono quelle dell'esercizio letto da solo: l'apertura è il saldo iniziale
 * di quell'esercizio più i movimenti degli esercizi prima, la chiusura l'apertura più i suoi movimenti; quelli degli esercizi dopo non entrano.
 * Con il solo esercizio di oggi il saldo finale è quello di prima, al centesimo. La stampa segue il menu; il fascicolo per il legale non cambia.
 *
 * Lo scenario, cifre fatte a mano: Ugo proprietario dell'Interno 1 (100 %). Il 2025: la rata 1 di € 100,00 emessa il 05/01/2025, € 40,00 versati
 * il 20/03/2025: si chiude a € 60,00 di debito. Il 2026 aperto: la rata 1 di € 100,00 emessa il 05/01/2026, € 160,00 versati il 12/02/2026 (il
 * debito del 2025 e la rata): oggi Ugo è in pari. Il piano del 2026 non applica i saldi: il debito del 2025 passa nei movimenti, non in un saldo.
 */

use App\Actions\Gestionale\Movimenti\StoreIncassoRateAction;
use App\Actions\PianoRate\GeneratePianoRateAction;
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
use App\Models\Saldo;
use App\Models\Tabella;
use App\Models\User;
use App\Services\Gestionale\EstrattoContoDellaPersona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-03-15 10:00:00');
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

// ─── Aiuti (prefisso t4x_) ───────────────────────────────────────────────────────────────────────────────────────────────────

function t4x_condominio(): array
{
    static $seq = 0;
    $seq++;
    $c = Condominio::factory()->create();
    $unita = Immobile::create(['condominio_id' => $c->id, 'tipo' => 'appartamento', 'codice_immobile' => "T4X-{$seq}", 'nome' => 'Interno 1', 'interno' => '1']);
    $banca = ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.20', 'nome' => 'Crediti verso condomini', 'tipo' => 'attivo', 'ruolo' => 'crediti_condomini', 'categoria' => 'crediti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.10', 'nome' => 'Anticipi', 'tipo' => 'passivo', 'ruolo' => 'anticipi_condomini', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.20', 'nome' => 'Gestione rate', 'tipo' => 'passivo', 'ruolo' => 'gestione_rate', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '30.10', 'nome' => 'Passate gestioni', 'tipo' => 'passivo', 'ruolo' => 'passate_gestioni', 'categoria' => 'debiti']);
    $cassa = Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);
    $ugo = Anagrafica::forceCreate(['nome' => 'Ugo Uno', 'email' => "t4x-u{$seq}@test.it", 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'T4XUGOXXXXX' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT)]);
    $ugo->condomini()->syncWithoutDetaching([$c->id]);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $ugo->id, 'immobile_id' => $unita->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true, 'data_inizio' => '2019-01-01', 'created_at' => now(), 'updated_at' => now()]);

    return ['c' => $c, 'unita' => $unita, 'cassa' => $cassa, 'ugo' => $ugo, 'seq' => $seq];
}

/** L'esercizio `$anno` con la sua gestione ordinaria e un piano di € 1.200,00 in 12 rate dal 05/01, approvato, senza i saldi. */
function t4x_anno(array &$s, int $anno): void
{
    $e = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => "Esercizio {$anno}", 'data_inizio' => "{$anno}-01-01", 'data_fine' => "{$anno}-12-31", 'stato' => 'aperto']);
    $g = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => "Ordinaria {$anno}", 'tipo' => 'ordinaria', 'data_inizio' => "{$anno}-01-01", 'data_fine' => "{$anno}-12-31"]);
    legaAEsercizio($e, $g->id);
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $g->id, 'nome' => "PC {$anno}"]);
    $conto = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Spese generali', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 120000]);
    $t = Tabella::create(['condominio_id' => $s['c']->id, 'nome' => "Proprietà {$anno}", 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $conto->id, 'tabella_id' => $t->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('quote_tabella')->insert(['tabella_id' => $t->id, 'immobile_id' => $s['unita']->id, 'valore' => 1000.0, 'created_at' => now(), 'updated_at' => now()]);
    $piano = PianoRate::create([
        'gestione_id' => $g->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $e->id, 'nome' => "Preventivo {$anno}", 'stato' => 'approvato', 'tipo' => 'ordinario',
        'numero_rate' => 12, 'giorno_scadenza' => 5, 'data_prima_scadenza' => "{$anno}-01-05", 'metodo_distribuzione' => 'prima_rata', 'applica_saldi' => false,
    ]);
    app(GeneratePianoRateAction::class)->execute($piano, esercizio: $e);
    $s[$anno] = ['e' => $e, 'g' => $g, 'piano' => $piano];
}

function t4x_rata(array $s, int $anno, int $n): int
{
    return (int) DB::table('rate')->where('piano_rate_id', $s[$anno]['piano']->id)->where('numero_rata', $n)->value('id');
}

function t4x_emetti($test, array $s, int $anno, string $il): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s[$anno]['piano']]), [
        'rate_ids' => [t4x_rata($s, $anno, 1)], 'data_emissione' => $il, 'invia_notifiche' => false,
    ])->assertSessionHasNoErrors();
}

/** Un versamento di Ugo sulla rata 1 dell'anno `$anno`, registrato nell'esercizio `$nell` (di serie lo stesso anno). */
function t4x_incassa(array $s, int $anno, string $il, float $euro, ?int $nell = null): void
{
    $quota = (int) DB::table('rate_quote')->where('rata_id', t4x_rata($s, $anno, 1))->value('id');
    app(StoreIncassoRateAction::class)->execute([
        'pagante_id' => $s['ugo']->id, 'cassa_id' => $s['cassa']->id, 'gestione_id' => $s[$anno]['g']->id, 'data_pagamento' => $il, 'importo_totale' => $euro,
        'descrizione' => 'Bonifico di Ugo', 'dettaglio_pagamenti' => [['rata_id' => $quota, 'importo' => $euro]],
    ], $s['c'], $s[$nell ?? $anno]['e']);
}

/** Il 2025 chiuso a € 60,00 di debito, il 2026 aperto e in pari (vedi la testa del file). */
function t4x_dueAnni($test): array
{
    $s = t4x_condominio();
    t4x_anno($s, 2025);
    t4x_emetti($test, $s, 2025, '2025-01-05');
    t4x_incassa($s, 2025, '2025-03-20', 40.00);
    t4x_anno($s, 2026);
    DB::table('esercizi')->where('id', $s[2025]['e']->id)->update(['stato' => 'bloccato']);
    t4x_emetti($test, $s, 2026, '2026-01-05');
    // Il debito del 2025 si paga con la rata del 2026, € 160,00 in tutto: € 60,00 sulla rata del 2025 e € 100,00 su quella del 2026.
    t4x_incassa($s, 2025, '2026-02-12', 60.00, 2026);
    t4x_incassa($s, 2026, '2026-02-12', 100.00);

    return $s;
}

function t4x_pagina($test, array $s, ?string $esercizi = null)
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['ugo']]) . ($esercizi !== null ? "?esercizi={$esercizi}" : ''));
}

function t4x_stampa($test, array $s, ?string $esercizi = null)
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.anagrafiche.estratto-conto.print', [$s['c'], $s['ugo']]) . ($esercizi !== null ? "?esercizi={$esercizi}" : ''));
}

function t4x_testo(string $pdf): string
{
    $file = tempnam(sys_get_temp_dir(), 't4x') . '.pdf';
    file_put_contents($file, $pdf);
    $testo = (string) shell_exec('pdftotext -raw ' . escapeshellarg($file) . ' - 2>/dev/null');
    @unlink($file);

    return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $testo)));
}

/** Il saldo di prima di questa modifica: il calcolo per un esercizio solo, quello che il fascicolo per il legale usa ancora. */
function t4x_saldoDiPrima(array $s, Esercizio $e, Anagrafica $chi): int
{
    return (int) app(EstrattoContoDellaPersona::class)->ledger($s['c'], $e->fresh(), $chi->fresh())[1]['saldo_raw'];
}

// ─── Le prove ────────────────────────────────────────────────────────────────────────────────────────────────────────────────

it('di serie si legge il solo esercizio di oggi: il 2025 è nell\'apertura, con la riga che lo dice, e il saldo finale è quello di prima', function () {
    $s = t4x_dueAnni($this);

    $props = t4x_pagina($this, $s)->assertOk()->viewData('page')['props'];
    $blocco = $props['blocchi'][0];
    // A mano: apertura = saldo iniziale del 2026 (zero) + i movimenti del 2025 (100 − 40 = € 60,00); chiusura = 60 + 100 − 160 = zero.
    expect(collect($props['blocchi'])->pluck('esercizio.id')->all())->toBe([$s[2026]['e']->id])
        ->and($props['esercizi_scelti'])->toBe([$s[2026]['e']->id])
        ->and($blocco['apertura_raw'])->toBe(6000)
        ->and($blocco['dai_precedenti_raw'])->toBe(6000)
        ->and($blocco['precedente'])->toBe(['id' => $s[2025]['e']->id, 'anno' => '2025', 'mostrato' => false])
        ->and($blocco['chiusura_raw'])->toBe(0)
        ->and($blocco['etichetta_chiusura'])->toBe('Saldo a oggi')
        ->and(collect($blocco['righe'])->pluck('data')->all())->toBe(['05/01/2026', '12/02/2026', '12/02/2026'])
        ->and($props['stats']['saldo_iniziale_raw'])->toBe(6000)
        ->and($props['stats']['saldo_iniziale_precedenti'])->toBe('di cui € 60,00 dagli esercizi precedenti')
        ->and($props['stats']['saldo_raw'])->toBe(0)
        ->and($props['stats']['saldo_raw'])->toBe(t4x_saldoDiPrima($s, $s[2026]['e'], $s['ugo']))
        ->and($props['stats']['totale_addebiti'])->toBe('€ 100,00')
        ->and($props['stats']['totale_versamenti'])->toBe('€ 160,00')
        ->and($props['fascia_chiuso'])->toBeNull();
});

it('con il 2026 e il 2025 due blocchi, il più recente in alto: il 2025 chiude a € 60,00 e il 2026 apre a € 60,00, senza riga di differenza', function () {
    $s = t4x_dueAnni($this);

    $props = t4x_pagina($this, $s, "{$s[2025]['e']->id},{$s[2026]['e']->id}")->assertOk()->viewData('page')['props'];
    [$nuovo, $vecchio] = $props['blocchi'];
    expect($nuovo['esercizio']['id'])->toBe($s[2026]['e']->id)
        ->and($vecchio['esercizio']['id'])->toBe($s[2025]['e']->id)
        ->and($props['esercizi_scelti'])->toBe([$s[2026]['e']->id, $s[2025]['e']->id])
        ->and($vecchio['apertura_raw'])->toBe(0)
        ->and($vecchio['precedente'])->toBeNull()
        ->and(collect($vecchio['righe'])->pluck('saldo')->all())->toBe([10000, 6000])
        ->and($vecchio['chiusura_raw'])->toBe(6000)
        ->and($vecchio['etichetta_chiusura'])->toBe('Saldo al 31/12/2025, riportato nel 2026')
        ->and($nuovo['apertura_raw'])->toBe(6000)
        ->and($nuovo['precedente'])->toBe(['id' => $s[2025]['e']->id, 'anno' => '2025', 'mostrato' => true])
        ->and($nuovo['differenza'])->toBeNull()
        ->and($nuovo['chiusura_raw'])->toBe(0)
        ->and($props['stats']['saldo_iniziale_raw'])->toBe(0)
        ->and($props['stats']['saldo_iniziale_precedenti'])->toBeNull()
        ->and($props['stats']['totale_addebiti'])->toBe('€ 200,00')
        ->and($props['stats']['totale_versamenti'])->toBe('€ 200,00')
        ->and($props['stats']['saldo_raw'])->toBe(0);
});

it('il 2025 letto da solo si ferma al suo anno: € 60,00 al 31/12/2025, la fascia dice che oggi Ugo non deve niente, e niente rimborso', function () {
    $s = t4x_dueAnni($this);

    $props = t4x_pagina($this, $s, (string) $s[2025]['e']->id)->assertOk()->viewData('page')['props'];
    // Prima di questa modifica il 2025 contava anche i movimenti del 2026: zero.
    expect(t4x_saldoDiPrima($s, $s[2025]['e'], $s['ugo']))->toBe(0)
        ->and(collect($props['blocchi'])->pluck('esercizio.id')->all())->toBe([$s[2025]['e']->id])
        ->and($props['blocchi'][0]['chiusura_raw'])->toBe(6000)
        ->and(collect($props['blocchi'][0]['righe'])->pluck('data')->all())->toBe(['05/01/2025', '20/03/2025'])
        ->and($props['stats']['saldo_raw'])->toBe(6000)
        ->and($props['stats']['totale_addebiti'])->toBe('€ 100,00')
        ->and($props['stats']['totale_versamenti'])->toBe('€ 40,00')
        ->and($props['fascia_chiuso'])->toBe([
            'anno' => '2025', 'fine' => '31/12/2025', 'oggi_raw' => 0, 'oggi' => '€ 0,00',
            'frase_oggi' => 'Oggi Ugo Uno non deve niente.', 'di_oggi' => ['id' => $s[2026]['e']->id, 'anno' => '2026'], 'credito_al_raw' => 0, 'credito_al' => '€ 0,00',
        ])
        ->and($props['rimborso']['quote'])->toBe([])
        ->and($props['rimborso']['altro_esercizio'])->toBeTrue();
});

it('un movimento è dell\'esercizio della sua scrittura, non della sua data: un versamento del 10/01/2026 registrato nel 2025 sta nel 2025', function () {
    $s = t4x_condominio();
    t4x_anno($s, 2025);
    t4x_emetti($this, $s, 2025, '2025-01-05');
    t4x_anno($s, 2026);
    t4x_incassa($s, 2025, '2026-01-10', 100.00);
    // Come lo scriveva la versione di prima: dalla 1.13.0-beta.2 l'incasso va nell'esercizio della sua data (G07), il 2026. Qui si riporta nel 2025.
    DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->update(['esercizio_id' => $s[2025]['e']->id]);
    DB::table('esercizi')->where('id', $s[2025]['e']->id)->update(['stato' => 'bloccato']);

    $props = t4x_pagina($this, $s, (string) $s[2025]['e']->id)->assertOk()->viewData('page')['props'];
    expect(collect($props['blocchi'][0]['righe'])->pluck('data')->all())->toBe(['05/01/2025', '10/01/2026'])
        ->and($props['blocchi'][0]['chiusura_raw'])->toBe(0);
    $props = t4x_pagina($this, $s)->assertOk()->viewData('page')['props'];
    expect($props['blocchi'][0]['righe'])->toBe([])
        ->and($props['blocchi'][0]['apertura_raw'])->toBe(0)
        ->and($props['stats']['saldo_raw'])->toBe(t4x_saldoDiPrima($s, $s[2026]['e'], $s['ugo']));
});

it('un saldo iniziale scritto a mano nel 2026 non si nasconde: fra la chiusura del 2025 e l\'apertura del 2026 una riga dice la differenza', function () {
    $s = t4x_dueAnni($this);
    Saldo::create(['esercizio_id' => $s[2026]['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['ugo']->id, 'immobile_id' => $s['unita']->id,
        'gestione_id' => $s[2026]['g']->id, 'saldo_iniziale' => 2500, 'origine' => 'manuale', 'is_applicato' => false]);

    $props = t4x_pagina($this, $s, "{$s[2026]['e']->id},{$s[2025]['e']->id}")->assertOk()->viewData('page')['props'];
    [$nuovo, $vecchio] = $props['blocchi'];
    // A mano: il 2025 chiude a € 60,00; il 2026 apre a € 25,00 (il saldo scritto) + € 60,00 = € 85,00. La differenza: € 25,00.
    expect($vecchio['chiusura_raw'])->toBe(6000)
        ->and($nuovo['apertura_raw'])->toBe(8500)
        ->and($nuovo['differenza'])->toBe(['raw' => 2500, 'frase' => 'Fra il saldo al 31/12/2025 e il saldo iniziale del 2026: + € 25,00 (saldi iniziali registrati nel 2026, o saldi non riportati).'])
        ->and($nuovo['chiusura_raw'])->toBe(2500)
        ->and($props['stats']['saldo_raw'])->toBe(t4x_saldoDiPrima($s, $s[2026]['e'], $s['ugo']));
});

it('un esercizio di un altro condominio o un valore che non vale rispondono 404, in pagina e nella stampa', function () {
    $s = t4x_dueAnni($this);
    $altro = t4x_condominio();
    t4x_anno($altro, 2026);

    foreach ([(string) $altro[2026]['e']->id, "{$s[2026]['e']->id},{$altro[2026]['e']->id}", 'abc', '', "{$s[2026]['e']->id},", '1;2'] as $valore) {
        t4x_pagina($this, $s, $valore)->assertNotFound();
        t4x_stampa($this, $s, $valore)->assertNotFound();
    }
    $this->actingAs($this->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['ugo']]) . '?esercizi[]=1')->assertNotFound();
});

it('la stampa segue il menu: gli stessi esercizi, lo stesso ordine, le stesse righe di apertura e di chiusura, le stesse cifre', function () {
    if (trim((string) shell_exec('command -v pdftotext')) === '') {
        $this->markTestSkipped('pdftotext non c\'è su questa macchina.');
    }
    $s = t4x_dueAnni($this);

    $r = t4x_stampa($this, $s, "{$s[2026]['e']->id},{$s[2025]['e']->id}")->assertOk();
    expect($r->headers->get('Content-Disposition'))->toContain('2026-2025');
    $testo = t4x_testo((string) $r->getContent());
    expect($testo)->toContain('Esercizi: 2026 e 2025')
        ->and($testo)->toContain('MOVIMENTI CONTABILI ESERCIZI 2026 E 2025')
        ->and($testo)->toContain('Esercizio 2026 · aperto')
        // 1.13.0-beta.2: la stampa scrive lo stato com'è nel database; il «chiuso» di allora è «bloccato» (le etichette dei quattro momenti sono della tappa delle pagine).
        ->and(strpos($testo, 'Esercizio 2026 · aperto'))->toBeLessThan(strpos($testo, 'Esercizio 2025 · bloccato'))
        ->and($testo)->toContain('Saldo iniziale Riportato dall\'esercizio 2025, qui sotto')
        ->and($testo)->toContain('Saldo a oggi € 0,00')
        ->and($testo)->toContain('Saldo al 31/12/2025, riportato nel 2026 € 60,00')
        ->and($testo)->toContain('TOTALE ADDEBITI € 200,00 TOTALE VERSATO € 200,00 SALDO FINALE € 0,00');

    // Di serie il solo esercizio di oggi, con il 2025 nella riga di apertura.
    $testo = t4x_testo((string) t4x_stampa($this, $s)->assertOk()->getContent());
    expect($testo)->toContain('Esercizio: 2026')
        ->and($testo)->not->toContain('Esercizi:')
        ->and($testo)->toContain('MOVIMENTI CONTABILI ESERCIZIO 2026')
        ->and($testo)->toContain('Saldo iniziale Riportato dall\'esercizio 2025')
        ->and($testo)->not->toContain('20/03/2025')
        ->and($testo)->toContain('di cui € 60,00 dagli esercizi precedenti');

    // Il 2025 da solo: il suo anno e basta.
    $testo = t4x_testo((string) t4x_stampa($this, $s, (string) $s[2025]['e']->id)->assertOk()->getContent());
    expect($testo)->toContain('Esercizio: 2025')
        ->and($testo)->not->toContain('Esercizi:')
        ->and($testo)->toContain('MOVIMENTI CONTABILI ESERCIZIO 2025')
        ->and($testo)->not->toContain('12/02/2026')
        ->and($testo)->toContain('Saldo al 31/12/2025, riportato nel 2026 € 60,00');
});

it('il fascicolo per il legale legge ancora il calcolo di prima: il PDF del servizio per un esercizio non cambia', function () {
    if (trim((string) shell_exec('command -v pdftotext')) === '') {
        $this->markTestSkipped('pdftotext non c\'è su questa macchina.');
    }
    $s = t4x_dueAnni($this);

    $testo = t4x_testo(app(EstrattoContoDellaPersona::class)->pdf($s['c'], $s[2025]['e']->fresh(), $s['ugo']->fresh()));
    // Il calcolo di prima: il 2025 con tutti i movimenti della persona, anche quelli del 2026, e la riga di sempre.
    expect($testo)->toContain('Esercizio: Esercizio 2025')
        ->and($testo)->toContain('Saldo iniziale esercizio')
        ->and($testo)->toContain('12/02/2026')
        ->and($testo)->not->toContain('Saldo a oggi');
});

it('la stampa di un esercizio chiuso dice il saldo alla sua fine «A DEBITO», non «DA VERSARE», e quanto deve oggi', function () {
    if (trim((string) shell_exec('command -v pdftotext')) === '') {
        $this->markTestSkipped('pdftotext non c\'è su questa macchina.');
    }
    $s = t4x_dueAnni($this);

    $testo = t4x_testo((string) t4x_stampa($this, $s, (string) $s[2025]['e']->id)->assertOk()->getContent());
    // Il 2025 si è chiuso a € 60,00 di debito, e quei € 60,00 sono stati versati nel 2026: in testa e in fondo «Saldo al», mai «da versare».
    expect($testo)->toContain('Il 2025 com\'era il 31/12/2025. Oggi Ugo Uno non deve niente.')
        ->and(substr_count($testo, 'SALDO AL 31/12/2025 € 60,00 A DEBITO'))->toBe(2)
        ->and($testo)->not->toContain('DA VERSARE')
        ->and($testo)->not->toContain('SALDO FINALE');

    // Con il 2026 aperto in testa la stampa è quella di sempre.
    $testo = t4x_testo((string) t4x_stampa($this, $s, "{$s[2026]['e']->id},{$s[2025]['e']->id}")->assertOk()->getContent());
    expect($testo)->toContain('SALDO FINALE')
        ->and($testo)->not->toContain('com\'era il')
        ->and($testo)->not->toContain('SALDO AL 31/12/2025 €');

    // Senza un esercizio aperto si legge l'ultimo, chiuso: il saldo alla sua fine, senza un «oggi» di un altro esercizio.
    DB::table('esercizi')->where('id', $s[2026]['e']->id)->update(['stato' => 'bloccato']);
    $testo = t4x_testo((string) t4x_stampa($this, $s)->assertOk()->getContent());
    expect($testo)->toContain('Il 2026 com\'era il 31/12/2026.')
        ->and($testo)->toContain('SALDO AL 31/12/2026')
        ->and($testo)->not->toContain('Oggi Ugo Uno')
        ->and($testo)->not->toContain('SALDO FINALE');
});

it('la rata di un esercizio chiuso ha lo stato che aveva alla sua fine, in pagina e nella stampa; il fascicolo e l\'esercizio aperto no', function () {
    $s = t4x_dueAnni($this);
    $rata = fn (array $righe) => collect($righe)->first(fn (array $r) => $r['tipo_movimento'] === 'emissione_rata')['dettagli'][0]['status'];

    // Oggi la rata del 2025 è pagata (€ 40,00 nel 2025 e € 60,00 nel 2026); al 31/12/2025 era pagata in parte.
    $props = t4x_pagina($this, $s, (string) $s[2025]['e']->id)->assertOk()->viewData('page')['props'];
    expect($rata($props['blocchi'][0]['righe']))->toBe('parzialmente_pagata');
    $props = t4x_pagina($this, $s, "{$s[2026]['e']->id},{$s[2025]['e']->id}")->assertOk()->viewData('page')['props'];
    expect($rata($props['blocchi'][1]['righe']))->toBe('parzialmente_pagata')
        ->and($rata($props['blocchi'][0]['righe']))->toBe('pagata');
    // Il calcolo del fascicolo per il legale resta quello di prima.
    expect($rata(app(EstrattoContoDellaPersona::class)->ledger($s['c'], $s[2025]['e']->fresh(), $s['ugo']->fresh())[0]->all()))->toBe('pagata');

    if (trim((string) shell_exec('command -v pdftotext')) !== '') {
        $testo = t4x_testo((string) t4x_stampa($this, $s, (string) $s[2025]['e']->id)->assertOk()->getContent());
        expect($testo)->toContain('PARZIALE')->and($testo)->not->toContain('PAGATA');
    }
});

it('una rata dell\'anno chiuso non versata in quell\'anno è «non pagata» alla sua fine, anche se è stata versata dopo', function () {
    $s = t4x_condominio();
    t4x_anno($s, 2025);
    t4x_emetti($this, $s, 2025, '2025-01-05');
    t4x_anno($s, 2026);
    DB::table('esercizi')->where('id', $s[2025]['e']->id)->update(['stato' => 'bloccato']);
    t4x_incassa($s, 2025, '2026-02-12', 100.00, 2026);

    $props = t4x_pagina($this, $s, (string) $s[2025]['e']->id)->assertOk()->viewData('page')['props'];
    expect($props['blocchi'][0]['righe'][0]['dettagli'][0]['status'])->toBe('da_pagare')
        ->and($props['blocchi'][0]['chiusura_raw'])->toBe(10000);
});

it('di un esercizio chiuso «Addebiti personali» conta solo gli addebiti fino a quell\'esercizio', function () {
    $addebita = function ($test, array $s, int $anno, string $euro, string $il) {
        $test->actingAs($test->user)->postJson(route('admin.gestionale.addebiti.store', [$s['c']]), [
            'gestione_id' => $s[$anno]['g']->id, 'esercizio_id' => $s[$anno]['e']->id, 'data' => $il,
            'voci' => [['anagrafica_id' => $s['ugo']->id, 'immobile_id' => $s['unita']->id, 'importo' => $euro, 'causale' => "Contributo {$anno}", 'scadenza' => $il]],
        ])->assertCreated();
    };
    $s = t4x_condominio();
    t4x_anno($s, 2025);
    $addebita($this, $s, 2025, '50,00', '2025-06-01');
    t4x_anno($s, 2026);
    $addebita($this, $s, 2026, '20,00', '2026-03-01');
    DB::table('esercizi')->where('id', $s[2025]['e']->id)->update(['stato' => 'bloccato']);

    $props = t4x_pagina($this, $s, (string) $s[2025]['e']->id)->assertOk()->viewData('page')['props'];
    expect(array_column($props['addebiti'], 'causale'))->toBe(['Contributo 2025'])
        ->and(array_column($props['addebiti'], 'importo'))->toBe([5000]);
    // L'esercizio aperto in testa: tutti, come sempre.
    foreach ([null, "{$s[2026]['e']->id},{$s[2025]['e']->id}"] as $scelta) {
        $props = t4x_pagina($this, $s, $scelta)->assertOk()->viewData('page')['props'];
        expect(array_column($props['addebiti'], 'importo'))->toEqualCanonicalizing([5000, 2000]);
    }
});

it('se dopo l\'esercizio di oggi ci sono movimenti della persona, e non sono scelti nel menu, la pagina lo dice', function () {
    $s = t4x_dueAnni($this);
    expect(t4x_pagina($this, $s)->assertOk()->viewData('page')['props']['avviso_dopo'])->toBeNull();

    // Il 2027 aperto senza movimenti, poi chiuso con il 2026 di nuovo il solo aperto: niente riga.
    $this->travelTo('2027-02-01 10:00:00');
    t4x_anno($s, 2027);
    DB::table('esercizi')->where('id', $s[2027]['e']->id)->update(['stato' => 'bloccato']);
    expect(t4x_pagina($this, $s)->assertOk()->viewData('page')['props']['avviso_dopo'])->toBeNull();

    // La rata del 2027 emessa: il saldo di oggi non la conta, e la pagina lo dice.
    DB::table('esercizi')->where('id', $s[2027]['e']->id)->update(['stato' => 'aperto']);
    t4x_emetti($this, $s, 2027, '2027-01-05');
    DB::table('esercizi')->where('id', $s[2027]['e']->id)->update(['stato' => 'bloccato']);
    $props = t4x_pagina($this, $s)->assertOk()->viewData('page')['props'];
    expect($props['esercizio_di_oggi_id'])->toBe($s[2026]['e']->id)
        ->and($props['stats']['saldo_raw'])->toBe(0)
        ->and($props['avviso_dopo'])->toBe('Dopo il 2026 ci sono movimenti nel 2027: aggiungilo dal menu.')
        ->and(t4x_pagina($this, $s, (string) $s[2025]['e']->id)->viewData('page')['props']['avviso_dopo'])
        ->toBe('Dopo il 2026 ci sono movimenti nel 2027: aggiungilo dal menu.')
        // Scelto il 2027 dal menu, la riga non serve.
        ->and(t4x_pagina($this, $s, "{$s[2027]['e']->id},{$s[2026]['e']->id}")->viewData('page')['props']['avviso_dopo'])->toBeNull();
});

it('su un esercizio chiuso la stampa non porta il versato su rate non emesse né il credito di oggi, anche senza un esercizio aperto', function () {
    if (trim((string) shell_exec('command -v pdftotext')) === '') {
        $this->markTestSkipped('pdftotext non c\'è su questa macchina.');
    }
    $s = t4x_condominio();
    t4x_anno($s, 2025);
    t4x_emetti($this, $s, 2025, '2025-01-05');
    // La rata 2 è in bozza e ha un versamento: sul solo 2025 la riga «di cui … su una rata non ancora emessa» sarebbe di oggi.
    $quota2 = (int) DB::table('rate_quote')->where('rata_id', t4x_rata($s, 2025, 2))->value('id');
    app(StoreIncassoRateAction::class)->execute(['pagante_id' => $s['ugo']->id, 'cassa_id' => $s['cassa']->id, 'gestione_id' => $s[2025]['g']->id,
        'data_pagamento' => '2025-02-10', 'importo_totale' => 40.00, 'descrizione' => 'Bonifico di Ugo', 'dettaglio_pagamenti' => [['rata_id' => $quota2, 'importo' => 40.00]]],
        $s['c'], $s[2025]['e']);
    DB::table('esercizi')->where('id', $s[2025]['e']->id)->update(['stato' => 'bloccato']);

    $pagina = t4x_pagina($this, $s)->assertOk();
    $testo = t4x_testo(t4x_stampa($this, $s)->assertOk()->getContent());

    expect($testo)->not->toContain('non ancora emessa')
        ->and($testo)->not->toContain('Credito disponibile');
    $pagina->assertInertia(fn ($p) => $p->where('fascia_chiuso.anno', '2025'));
});
