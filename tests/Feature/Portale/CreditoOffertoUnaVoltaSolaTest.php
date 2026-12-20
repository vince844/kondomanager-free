<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Nel portale lo stesso credito non si offre due volte (1.13.0-beta.3, Coda 1051, decisione 1315)
 *
 * Anna Bianchi ha € 300,00 a credito sulla Rata 0 e due rate da € 550,00: deve € 800,00. Il credito va prima sulle rate che scadono prima.
 *
 * - **Rata 1:** il credito è € 300,00, il nuovo totale € 250,00.
 * - **Rata 2:** gli arretrati sono € 250,00, già al netto del credito (`applyFinancialWaterfall`). Il credito non si offre una seconda volta: la parte che
 *   avanza dopo la rata 1 è zero. Da versare restano € 550,00; in tutto € 800,00. Prima il portale offriva ancora € 300,00 (`credito_rata_zero`, la stessa
 *   cifra su ogni rata), e chi seguiva la pagina versava € 500,00.
 *
 * La cifra la dà il server (`storico_crediti`, `credito_rata_zero`): la pagina non fa conti suoi. «Sì, salda la rata con il credito» manda al massimo la
 * parte offerta. La segnalazione accetta ancora il credito dichiarato su una rata più avanti (`SegnalazioneCreditoLimitatoTest`), ma mai due volte.
 *
 * **Due piani nello stesso palazzo**, di due gestioni o della stessa: il portale offre il credito solo sulle rate del piano che ha la Rata 0. Con € 400,00
 * di un altro piano ancora da pagare, la rata 1 offre lo stesso i suoi € 300,00, e quegli arretrati restano € 400,00 interi.
 *
 * **Una rata segnalata come pagata e ancora in verifica** toglie dal credito solo la parte che la persona ha chiesto di usare.
 *
 * Cosa NON copre: la grafica del portale.
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestione;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__ . '/../../Support/agendaDelPortale.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    // I promemoria delle rate arrivano al portale solo con le cifre del portale accese (tappa 13).
    cifreDelPortaleAccese();
});

/**
 * Anna con € 300,00 di credito sulla Rata 0 e due rate da € 550,00; un promemoria per ciascuna rata, con il credito della Rata 0 nel `meta` come lo scrive il listener.
 *
 * @return array{user: User, piano: PianoRate, rata1: Evento, rata2: Evento, quota0: RataQuote, quota1: RataQuote, quota2: RataQuote}
 */
function couAnna(int $credito = 30000, int $importoRata = 55000): array
{
    $condominio = Condominio::factory()->create();
    $staff = User::factory()->create(['email_verified_at' => now()]);
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    $anna = Anagrafica::factory()->create(['user_id' => $user->id, 'nome' => 'Anna Bianchi']);
    $anna->condomini()->attach($condominio->id);

    $gestione = Gestione::create(['condominio_id' => $condominio->id, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria', 'data_inizio' => '2026-01-01']);
    $piano = PianoRate::create(['condominio_id' => $condominio->id, 'gestione_id' => $gestione->id, 'nome' => 'Preventivo 2026', 'numero_rate' => 2]);
    $quote = [];
    $eventi = [];
    foreach ([0 => ['2026-01-01', -$credito], 1 => ['2026-03-01', $importoRata], 2 => ['2026-05-01', $importoRata]] as $numero => [$scadenza, $importo]) {
        $rata = Rata::create(['piano_rate_id' => $piano->id, 'numero_rata' => $numero, 'data_scadenza' => $scadenza, 'importo_totale' => $importo, 'stato' => 'emessa', 'descrizione' => "Rata {$numero}"]);
        $quote[$numero] = RataQuote::create(['rata_id' => $rata->id, 'anagrafica_id' => $anna->id, 'importo' => $importo, 'importo_pagato' => 0, 'stato' => 'da_pagare']);
        if ($numero === 0) {
            continue;
        }
        $evento = Evento::create([
            'title' => "Scadenza rata {$numero}", 'start_time' => now()->addDays(10 * $numero), 'end_time' => now()->addDays(10 * $numero)->endOfDay(),
            'created_by' => $staff->id, 'visibility' => VisibilityStatus::PRIVATE->value, 'is_approved' => true, 'tipo' => EventoTipo::SCADENZA_RATA_CONDOMINO,
            'meta' => [
                'type' => EventoTipo::SCADENZA_RATA_CONDOMINO->value, 'status' => 'pending', 'importo_originale' => $importoRata, 'importo_pagato' => 0, 'importo_restante' => $importoRata,
                'condominio_nome' => $condominio->nome, 'credito_rata_zero' => $credito, 'context' => ['piano_rate_id' => $piano->id, 'rata_id' => $rata->id],
            ],
        ]);
        $evento->anagrafiche()->attach($anna->id);
        $evento->condomini()->attach($condominio->id);
        $eventi[$numero] = $evento;
    }

    return ['user' => $user, 'piano' => $piano, 'rata1' => $eventi[1], 'rata2' => $eventi[2], 'quota0' => $quote[0], 'quota1' => $quote[1], 'quota2' => $quote[2]];
}

/**
 * Il `meta` di un promemoria come lo vede il condòmino: nel promemoria della rata dell'agenda del portale. Dalla 1.13.0-beta.5 (tappa 12) la Casa legge
 * le stesse date dell'agenda, con lo stesso calcolo, e della rata mostra l'importo e lo stato: con `dashboard` la prova guarda anche che la rata ci sia.
 */
function couMetaServito($test, array $s, Evento $evento, string $pagina = 'dashboard'): array
{
    if ($pagina === 'dashboard') {
        $casa = $test->actingAs($s['user'])->get(route('user.dashboard'))->assertOk()->viewData('page')['props']['agenda'];
        expect(collect($casa)->pluck('id')->all())->toContain('rata-' . $evento->id);
    }

    return promemoriaNellAgendaDelPortale($s['user'])[$evento->id]['meta'];
}

it('rata 1: il credito di € 300,00 si offre, e nessun arretrato', function () {
    $s = couAnna();

    $meta = couMetaServito($this, $s, $s['rata1']);

    expect((int) $meta['credito_rata_zero'])->toBe(30000)
        ->and((int) $meta['storico_crediti'])->toBe(30000)
        ->and((int) $meta['storico_arretrati'])->toBe(0);
});

it('rata 2: gli arretrati sono € 250,00 già al netto del credito, e il credito non si offre una seconda volta', function () {
    $s = couAnna();

    $meta = couMetaServito($this, $s, $s['rata2']);

    expect((int) $meta['storico_arretrati'])->toBe(25000)
        ->and((int) $meta['storico_crediti'])->toBe(0)
        // La pagina offre `credito_rata_zero`: dopo la rata 1 non avanza niente, e il «Salvadanaio» non compare.
        ->and((int) $meta['credito_rata_zero'])->toBe(0)
        // La pagina dice che il credito è già tolto, e di quanto.
        ->and((int) $meta['storico_credito_tolto'])->toBe(30000);
});

it('in tutto la pagina chiede € 800,00: € 250,00 sulla rata 1 con il credito, € 550,00 sulla rata 2', function () {
    $s = couAnna();

    $rata1 = couMetaServito($this, $s, $s['rata1']);
    $rata2 = couMetaServito($this, $s, $s['rata2']);

    $daVersare1 = 55000 - min((int) $rata1['credito_rata_zero'], 55000);
    $daVersare2 = 55000 - min((int) $rata2['credito_rata_zero'], 55000);

    expect($daVersare1)->toBe(25000)->and($daVersare2)->toBe(55000)->and($daVersare1 + $daVersare2)->toBe(80000);
});

it('la rata 1 pagata in contanti non toglie il credito alla rata 2: si offrono € 300,00 anche lì', function () {
    $s = couAnna(30000, 55000);
    $s['quota1']->update(['importo_pagato' => 55000, 'stato' => 'pagata']);

    $meta = couMetaServito($this, $s, $s['rata2']);

    expect((int) $meta['storico_arretrati'])->toBe(0)
        ->and((int) $meta['storico_crediti'])->toBe(30000)
        ->and((int) $meta['credito_rata_zero'])->toBe(30000)
        ->and($meta['storico_credito_tolto'] ?? 0)->toBe(0);
});

it('l\'agenda del portale dice le stesse cifre della dashboard', function () {
    $s = couAnna();

    $meta = couMetaServito($this, $s, $s['rata2'], 'agenda');

    expect((int) $meta['credito_rata_zero'])->toBe(0)->and((int) $meta['storico_arretrati'])->toBe(25000);
});

it('la segnalazione non fa dichiarare lo stesso credito due volte: chiesto sulla rata 1, la rata 2 si rifiuta con «già dichiarato»', function () {
    $s = couAnna();

    $this->actingAs($s['user'])->from('/agenda')->post(route('user.eventi.report_payment', $s['rata1']), ['intent_usa_credito' => true, 'credito_richiesto' => 30000])
        ->assertSessionHasNoErrors();
    $this->actingAs($s['user'])->from('/agenda')->post(route('user.eventi.report_payment', $s['rata2']), ['intent_usa_credito' => true, 'credito_richiesto' => 30000])
        ->assertSessionHasErrors(['evento' => "Il tuo credito è già dichiarato su un'altra rata. Ricarica la pagina."]);

    expect($s['rata2']->fresh()->meta['status'])->toBe('pending');
});

it('la rata 1 chiesta col credito offerto, € 300,00, passa; sopra il credito spendibile no', function () {
    $s = couAnna();

    $this->actingAs($s['user'])->from('/agenda')->post(route('user.eventi.report_payment', $s['rata1']), ['intent_usa_credito' => true, 'credito_richiesto' => 30001])
        ->assertSessionHasErrors(['evento' => 'Puoi usare al massimo € 300,00 di credito su questa rata. Ricarica la pagina.']);
    $this->actingAs($s['user'])->from('/agenda')->post(route('user.eventi.report_payment', $s['rata1']), ['intent_usa_credito' => true, 'credito_richiesto' => 30000])
        ->assertSessionHasNoErrors();

    expect($s['rata1']->fresh()->meta['status'])->toBe('reported');
});

/** Una rata di un altro piano dello stesso palazzo (del tetto, o della stessa gestione), da pagare prima della rata 1; con il suo promemoria. */
function couRataDelTetto(array $s, int $importo, string $scadenza, bool $stessaGestione = false): Evento
{
    $palazzo = $s['piano']->condominio_id;
    $anna = $s['quota1']->anagrafica_id;
    $gestione = $stessaGestione ? $s['piano']->gestione : Gestione::create(['condominio_id' => $palazzo, 'nome' => 'Tetto', 'tipo' => 'straordinaria', 'data_inizio' => '2026-01-01']);
    $piano = PianoRate::create(['condominio_id' => $palazzo, 'gestione_id' => $gestione->id, 'nome' => 'Rifacimento del tetto', 'numero_rate' => 1]);
    $rata = Rata::create(['piano_rate_id' => $piano->id, 'numero_rata' => 1, 'data_scadenza' => $scadenza, 'importo_totale' => $importo, 'stato' => 'emessa', 'descrizione' => 'Tetto']);
    RataQuote::create(['rata_id' => $rata->id, 'anagrafica_id' => $anna, 'importo' => $importo, 'importo_pagato' => 0, 'stato' => 'da_pagare']);

    $evento = $s['rata1']->replicate();
    $evento->title = 'Scadenza tetto';
    $evento->meta = array_merge($s['rata1']->meta, ['importo_originale' => $importo, 'importo_restante' => $importo, 'credito_rata_zero' => 0, 'context' => ['piano_rate_id' => $piano->id, 'rata_id' => $rata->id]]);
    $evento->save();
    $evento->anagrafiche()->attach($anna);
    $evento->condomini()->attach($palazzo);

    return $evento;
}

it('due gestioni: una rata del tetto non pagata non si prende il credito dell\'ordinaria, e i suoi arretrati restano interi', function () {
    $s = couAnna();
    couRataDelTetto($s, 40000, '2026-02-01');

    $rata1 = couMetaServito($this, $s, $s['rata1']);
    $rata2 = couMetaServito($this, $s, $s['rata2']);

    // Rata 1 dell'ordinaria: il suo credito si offre tutto; il tetto è un arretrato di € 400,00, e nessun credito l'ha ridotto.
    expect((int) $rata1['credito_rata_zero'])->toBe(30000)
        ->and((int) $rata1['storico_arretrati'])->toBe(40000)
        ->and($rata1['storico_credito_tolto'] ?? 0)->toBe(0)
        // Rata 2: € 400,00 del tetto più € 250,00 della rata 1, già tolto il credito; niente da offrire.
        ->and((int) $rata2['credito_rata_zero'])->toBe(0)
        ->and((int) $rata2['storico_arretrati'])->toBe(65000)
        ->and((int) $rata2['storico_credito_tolto'])->toBe(30000);
});

it('due gestioni: la rata del tetto non dice che il credito dell\'ordinaria si può usare lì', function () {
    $s = couAnna();
    $tetto = couRataDelTetto($s, 40000, '2026-02-01');

    $meta = couMetaServito($this, $s, $tetto);

    expect((int) $meta['storico_crediti'])->toBe(0)->and((int) $meta['credito_rata_zero'])->toBe(0);
});

it('la Rata 0 nello stesso giorno della rata 1 viene prima, anche se è scritta dopo', function () {
    $s = couAnna();
    Rata::whereKey($s['quota0']->rata_id)->update(['data_scadenza' => '2026-03-01']);
    // La quota a credito riscritta per ultima: senza un ordine dichiarato passerebbe dopo la rata 1.
    $vecchia = $s['quota0']->getAttributes();
    $s['quota0']->delete();
    unset($vecchia['id']);
    RataQuote::create($vecchia);

    expect((int) couMetaServito($this, $s, $s['rata1'])['credito_rata_zero'])->toBe(30000);
});

it('due piani della stessa gestione: in tutto la pagina chiede il dovuto, e il credito non si perde', function (int $altro) {
    $s = couAnna();
    $evento = couRataDelTetto($s, $altro, '2026-02-01', stessaGestione: true);

    $metaAltro = couMetaServito($this, $s, $evento);
    $rata1 = couMetaServito($this, $s, $s['rata1']);
    $rata2 = couMetaServito($this, $s, $s['rata2']);

    // Sulla rata dell'altro piano il credito non si offre, e non si dice che si può usare.
    expect((int) $metaAltro['credito_rata_zero'])->toBe(0)->and((int) $metaAltro['storico_crediti'])->toBe(0)
        ->and((int) $rata1['credito_rata_zero'])->toBe(30000)
        ->and((int) $rata1['storico_arretrati'])->toBe($altro)
        ->and((int) $rata2['credito_rata_zero'])->toBe(0);
    $chiesto = $altro + (55000 - (int) $rata1['credito_rata_zero']) + (55000 - (int) $rata2['credito_rata_zero']);
    expect($chiesto)->toBe($altro + 80000);
})->with(['€ 400,00' => 40000, '€ 100,00' => 10000]);

it('la rata 1 segnalata come pagata per intero, ancora in verifica, non si prende il credito: la rata 2 lo offre', function () {
    $s = couAnna();
    $this->actingAs($s['user'])->from('/agenda')->post(route('user.eventi.report_payment', $s['rata1']), ['intent_usa_credito' => false])->assertSessionHasNoErrors();
    expect($s['rata1']->fresh()->meta['status'])->toBe('reported');

    $meta = couMetaServito($this, $s, $s['rata2']);

    // € 550,00 dichiarati sulla rata 1 e € 250,00 sulla 2: € 800,00, il dovuto. La rata 1 resta fra gli arretrati, intera, finché non è registrata.
    expect((int) $meta['credito_rata_zero'])->toBe(30000)
        ->and((int) $meta['storico_arretrati'])->toBe(55000)
        ->and($meta['storico_credito_tolto'] ?? 0)->toBe(0);
});

it('la rata 1 segnalata con € 100,00 di credito: la rata 2 offre gli altri € 200,00', function () {
    $s = couAnna();
    $this->actingAs($s['user'])->from('/agenda')->post(route('user.eventi.report_payment', $s['rata1']), ['intent_usa_credito' => true, 'credito_richiesto' => 10000])->assertSessionHasNoErrors();

    $meta = couMetaServito($this, $s, $s['rata2']);

    expect((int) $meta['credito_rata_zero'])->toBe(20000)
        ->and((int) $meta['storico_arretrati'])->toBe(45000)
        ->and((int) $meta['storico_credito_tolto'])->toBe(10000);
});
