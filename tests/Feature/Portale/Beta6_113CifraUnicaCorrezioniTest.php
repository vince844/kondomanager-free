<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le correzioni della cifra unica (1.13.0-beta.6, Coda 1054, decisione 1611), con i casi che le hanno chieste.
 *
 * - **Lo stesso credito non si chiede due volte.** Anna Rossi ha € 50,00 di credito sul preventivo; la rata A1 degli addebiti (stessa gestione) è la più
 *   vecchia, e la cifra unica le toglie i € 50,00. Segnalata la A1, la rotta di prima non accetta più il credito sulla rata 1: il credito lo calcola solo
 *   il server, e la risposta dice dove si trova. Contato per gestione, anche l'incasso della A1 col credito non libera una richiesta di prima ancora aperta
 *   sulla rata 1, e la rata 2 non riceve di nuovo quel credito.
 * - **Una rata passata a un'altra segnalazione non è più della prima.** Anna segnala € 200,00 per la rata 1 dell'ordinaria e la rata 1 dei lavori (A); lo
 *   studio registra € 50,00 sull'ordinaria dalla pagina degli incassi, e Anna segnala i € 50,00 che restano (B). «Non serve» o «Registra l'incasso» su A
 *   non toccano la rata dell'ordinaria, che resta in verifica per B, e l'avviso di A nomina solo i lavori.
 * - **La rotta di prima scrive la sua segnalazione**: rifatta la rata 1 da € 100,00 dopo un «Non serve», la pagina dice € 100,00 in verifica, non € 200,00.
 * - **Il conto di una gestione a parte è di una cassa bancaria attiva con l'IBAN**: disattivata la cassa della BCC, il portale torna al conto del palazzo,
 *   il menu delle impostazioni non la offre e il salvataggio la rifiuta (la lettera: `Beta6_113CifraUnicaLetteraTest`).
 * - **Nella cifra di serie solo ciò che si segnala**: la rata dei lavori senza il suo promemoria resta in elenco, ma non entra nella cifra.
 * - **Una segnalazione si dice una volta**: segnati i lavori «a parte» dopo la segnalazione di € 200,00, il bonifico del palazzo dice € 200,00 con 2 rate, e
 *   quello dei lavori non lo ripete.
 * - **Una rata che dal portale non si segnala è comunque da pagare** (Coda 1211): la Casa dice la sua cifra, già meno il credito, e di chiedere allo studio.
 *   Con le segnalazioni spente non si segnala nessuna rata, e allora entra nella cifra.
 *
 * Cifre in centesimi. Prefisso `cuc`.
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Http\Controllers\Gestionale\Struttura\ImpostazioniCondominioController;
use App\Models\ContoCorrente;
use App\Models\Evento;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoRate;
use App\Models\ImpostazioniCondominio;
use App\Models\User;
use App\Notifications\Portale\BonificoRivistoNotification;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/../../Support/portaleCreditoPerGestione.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-17 10:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Notification::fake();
    adbAdmin($this);
});

afterEach(function () {
    Carbon::setTestNow();
});

/** Anna Rossi con `$credito` centesimi di credito sulla rata 0 del «Preventivo 2026» (rate da € 100,00 dal 05/01/2027), le rate 0, 1 e 2 emesse. */
function cucAnnaColCredito($test, int $credito): array
{
    $s = ruScenario('rata_zero', -$credito, primaScadenza: '2027-01-05', numeroRate: 12);
    $s['v']->forceFill(['nome' => 'Anna Rossi'])->save();
    $s['cassa'] = pcgContiECassa($s['c']);
    $u = User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole(Role::UTENTE->value);
    $s['v']->forceFill(['user_id' => $u->id])->save();
    $s['condomino'] = $u;
    pcgEmetti($test, $s, [0, 1, 2]);

    return $s;
}

/** Il piano «Addebiti» nella stessa gestione del preventivo, con la rata A1 di Anna da `$importo` al giorno dato, emessa dalla rotta vera. */
function cucAddebiti($test, array $s, string $scadenza, int $importo): PianoRate
{
    $piano = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'nome' => 'Addebiti', 'stato' => 'approvato',
        'tipo' => 'ordinario', 'numero_rate' => 1, 'giorno_scadenza' => 10, 'data_prima_scadenza' => $scadenza, 'metodo_distribuzione' => 'rata_zero', 'applica_saldi' => false]);
    $rata = DB::table('rate')->insertGetId(['piano_rate_id' => $piano->id, 'numero_rata' => 1, 'data_scadenza' => $scadenza, 'importo_totale' => $importo, 'stato' => 'bozza',
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('rate_quote')->insert(['rata_id' => $rata, 'anagrafica_id' => $s['v']->id, 'immobile_id' => $s['unita']->id, 'importo' => $importo, 'importo_pagato' => 0,
        'stato' => 'da_pagare', 'tipo' => 'ordinaria', 'created_at' => now(), 'updated_at' => now()]);
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $piano]), [
        'rate_ids' => [$rata], 'data_emissione' => '2026-01-02', 'invia_notifiche' => true,
    ])->assertSessionHasNoErrors();

    return $piano;
}

/** Anna, con le rate 1 e 2 dell'ordinaria e dei lavori (05/01 e 05/02/2027, € 100,00 ciascuna), emesse; i promemoria delle due rate del 05/01. */
function cucAnnaDelleCorrezioni($test): array
{
    $s = pcgAnna('2027-01-05', 12);
    pcgEmetti($test, $s, [1, 2]);
    $s['lavori'] = pcgLavori($test, $s, ['2027-01-05', '2027-02-05']);
    $s['ordinaria1'] = pcgPromemoria($s['piano'], 1);
    $s['lavori1'] = pcgPromemoria($s['lavori']['piano'], 1);

    return $s;
}

/** «Ho fatto il bonifico» dalla cifra unica; rende il compito nuovo. */
function cucSegnala($test, array $s, array $promemoria, int $importo): Evento
{
    $prima = (int) Evento::query()->where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->max('id');
    $test->actingAs($s['condomino'])->from(route('user.posizione', ['condominio' => $s['c']->id]))->post(route('user.posizione.bonifico'), [
        'condominio' => $s['c']->id, 'promemoria' => array_map(fn (Evento $e) => $e->id, $promemoria), 'importo' => $importo,
    ])->assertSessionHasNoErrors();

    return Evento::query()->where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->where('id', '>', $prima)->sole();
}

/** «Non serve» dello studio dall'Action inbox. */
function cucNonServe($test, Evento $compito, string $motivo): void
{
    $studio = User::factory()->create(['email_verified_at' => now()]);
    $studio->assignRole(Role::AMMINISTRATORE->value);
    $test->actingAs($studio->fresh())->from(route('admin.inbox'))->post(route('admin.inbox.risposta', $compito), ['tipo' => 'non_serve', 'motivo' => $motivo])
        ->assertRedirect()->assertSessionHasNoErrors();
}

function cucPosizione($test, array $s): array
{
    return $test->actingAs($s['condomino'])->get(route('user.posizione', ['condominio' => $s['c']->id]))->assertOk()->viewData('page')['props']['posizione'];
}

/** La rata del bonifico con il promemoria dato. */
function cucRata(array $bonifico, Evento $promemoria): array
{
    return collect($bonifico['rate'])->firstWhere('chiave', $promemoria->id);
}

/** Il credito chiesto in tutto dai promemoria di Anna ancora in verifica. */
function cucCreditoChiesto(array $s): int
{
    return (int) Evento::query()->where('tipo', EventoTipo::SCADENZA_RATA_CONDOMINO->value)->get()
        ->filter(fn (Evento $e) => $e->anagrafiche->contains('id', $s['v']->id) && ($e->meta['status'] ?? null) === 'reported' && ! empty($e->meta['intent_usa_credito']))
        ->sum(fn (Evento $e) => (int) ($e->meta['credito_richiesto'] ?? 0));
}

test('R1: segnalata la A1 col credito dalla cifra unica, la rotta di prima rifiuta lo stesso credito sulla rata 1, e dice dove si trova', function () {
    $s = cucAnnaColCredito($this, 5000);
    $addebiti = cucAddebiti($this, $s, '2026-12-10', 6000);
    $a1 = pcgPromemoria($addebiti, 1);
    $rata1 = pcgPromemoria($s['piano'], 1);

    // La cifra unica toglie i € 50,00 dalla A1, la più vecchia: € 10,00 + € 100,00.
    $palazzo = cucPosizione($this, $s)['bonifici'][0];
    expect([cucRata($palazzo, $a1)['dal_credito_ora'], cucRata($palazzo, $a1)['da_versare'], cucRata($palazzo, $rata1)['da_versare'], $palazzo['cifra']])
        ->toBe([5000, 1000, 10000, 11000]);
    cucSegnala($this, $s, [$a1], 1000);
    expect($a1->fresh()->meta['credito_richiesto'])->toBe(5000);

    // Dalla finestra della rata, con «salda con il credito»: rifiutata prima di scrivere, nessun compito nuovo.
    $this->actingAs($s['condomino'])->from('/user/agenda')->post(route('user.eventi.report_payment', $rata1), ['intent_usa_credito' => true, 'credito_richiesto' => 5000])
        ->assertRedirect('/user/agenda')
        ->assertSessionHasErrors(['evento' => 'Il tuo credito è già tolto dalla cifra di «La mia posizione»: segnala il bonifico da lì.']);
    // Anche con la sola cifra scritta a mano.
    $this->actingAs($s['condomino'])->from('/user/agenda')->post(route('user.eventi.report_payment', $rata1), ['credito_richiesto' => 5000])
        ->assertSessionHasErrors('evento');

    expect($rata1->fresh()->meta['status'] ?? 'pending')->toBe('pending')
        ->and($rata1->fresh()->meta)->not->toHaveKey('credito_richiesto')
        ->and(pcgCompiti())->toBe(1)
        ->and(cucCreditoChiesto($s))->toBe(5000);

    // Senza credito la rotta di prima segnala come sempre: la rata intera.
    $this->actingAs($s['condomino'])->from('/user/agenda')->post(route('user.eventi.report_payment', $rata1), ['intent_usa_credito' => false])->assertSessionHasNoErrors();
    expect($rata1->fresh()->meta['status'])->toBe('reported')
        ->and(Evento::query()->where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->latest('id')->first()->meta['importo_dichiarato'])->toBe(10000)
        ->and(cucCreditoChiesto($s))->toBe(5000);
});

test('R1: per gestione, l\'incasso della A1 col credito del preventivo non libera la richiesta di prima ancora aperta sulla rata 1', function () {
    $s = cucAnnaColCredito($this, 8000);
    $addebiti = cucAddebiti($this, $s, '2026-12-10', 6000);
    $a1 = pcgPromemoria($addebiti, 1);
    $rata1 = pcgPromemoria($s['piano'], 1);
    $rata2 = pcgPromemoria($s['piano'], 2);

    // Una richiesta di prima della cifra unica, ancora aperta: la rata 1 con € 20,00 del credito, come la scriveva la rotta di prima.
    Carbon::setTestNow('2026-12-17 10:05:00');
    $rata1->forceFill(['meta' => array_merge($rata1->fresh()->meta, ['status' => 'reported', 'reported_at' => now()->toIso8601String(), 'intent_usa_credito' => true,
        'credito_richiesto' => 2000])])->save();

    // La cifra unica: € 80,00 meno i € 20,00 chiesti; i € 60,00 vanno sulla A1, e la A1 si segnala senza bonifico.
    Carbon::setTestNow('2026-12-17 10:10:00');
    expect(cucRata(cucPosizione($this, $s)['bonifici'][0], $a1)['dal_credito_ora'])->toBe(6000);
    $compito = cucSegnala($this, $s, [$a1], 0);

    // Lo studio registra la A1 col credito del preventivo, da «Registra l'incasso».
    Carbon::setTestNow('2026-12-17 10:15:00');
    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['v']->id, 'data_pagamento' => '2026-12-17', 'importo_totale' => '0', 'descrizione' => 'Compensazione', 'eccedenza' => '0.00',
        'gestione_id' => $s['g']->id, 'related_task_id' => $compito->id,
        'dettaglio_pagamenti' => [['rata_id' => pcgQuota($s['piano'], 0, $s['v']->id), 'importo' => '-60.00'], ['rata_id' => pcgQuota($addebiti, 1, $s['v']->id), 'importo' => '60.00']],
    ])->assertSessionHasNoErrors();
    expect($a1->fresh()->meta['status'])->toBe('paid')
        ->and($rata1->fresh()->meta['status'])->toBe('reported');

    // Restano € 20,00 di credito, tutti chiesti dalla rata 1: la rata 2 non li riceve di nuovo.
    $palazzo = cucPosizione($this, $s)['bonifici'][0];
    expect(cucRata($palazzo, $rata2)['dal_credito_ora'])->toBe(0)
        ->and(cucRata($palazzo, $rata2)['da_versare'])->toBe(10000);
});

test('R2: «Non serve» su A non riscrive la rata che ora è della segnalazione B', function () {
    $s = cucAnnaDelleCorrezioni($this);
    $a = cucSegnala($this, $s, [$s['ordinaria1'], $s['lavori1']], 20000);
    // € 50,00 sull'ordinaria e € 50,00 sulla rata 2, dalla pagina degli incassi e senza passare dal compito: l'ordinaria torna «parziale», i lavori restano in
    // verifica. Dei € 200,00 di A ne restano in viaggio € 100,00, quelli dei lavori: i € 50,00 dell'ordinaria sono di un altro bonifico (Coda 1219).
    pcgIncassa($this, $s, $s['v']->id, [1 => 5000, 2 => 5000]);
    expect($s['ordinaria1']->fresh()->meta['status'])->toBe('partial');
    $b = cucSegnala($this, $s, [$s['ordinaria1']], 5000);

    cucNonServe($this, $a, 'Il bonifico dei lavori non c\'è');

    $ordinaria = $s['ordinaria1']->fresh();
    expect($ordinaria->meta['status'])->toBe('reported')
        ->and($ordinaria->meta['segnalazione_id'])->toBe($b->id)
        ->and($ordinaria->meta)->not->toHaveKey('rejection_reason')
        ->and($s['lavori1']->fresh()->meta['status'])->toBe('rejected')
        ->and($b->fresh()->is_completed)->toBeFalse()
        ->and(Notification::sent($s['condomino'], BonificoRivistoNotification::class)->map(fn ($n) => [$n->esito, $n->rata])->values()->all())
        ->toBe([[BonificoRivistoNotification::RIFIUTATO, $s['lavori1']->title]]);
    // La riga di A nell'Action inbox non conta la rata di B: nessuna delle sue rate è in verifica, e «Fatto» non è spento.
    expect(\App\Services\Gestionale\RispostePromemoria::perLeRighe(new \Illuminate\Database\Eloquent\Collection([$a->fresh()]))[$a->id]['fatto_spento'])->toBeNull()
        ->and(\App\Services\Gestionale\SegnalazioneDelBonifico::rateSegnalate($a->fresh())->pluck('id')->all())->toBe([$s['lavori1']->id]);
});

test('Coda 1219: registrati € 50,00 dei € 200,00 segnalati, i € 50,00 che restano sull\'ordinaria sono ancora di A e non si segnalano di nuovo', function () {
    $s = cucAnnaDelleCorrezioni($this);
    $a = cucSegnala($this, $s, [$s['ordinaria1'], $s['lavori1']], 20000);
    pcgIncassa($this, $s, $s['v']->id, [1 => 5000]);

    $palazzo = cucPosizione($this, $s)['bonifici'][0];
    expect(cucRata($palazzo, $s['ordinaria1'])['segnalazione'])->toBe('in_verifica')
        ->and(cucRata($palazzo, $s['lavori1'])['segnalazione'])->toBe('in_verifica');
    $this->actingAs($s['condomino'])->from(route('user.posizione', ['condominio' => $s['c']->id]))->post(route('user.posizione.bonifico'), [
        'condominio' => $s['c']->id, 'promemoria' => [$s['ordinaria1']->id], 'importo' => 5000,
    ])->assertSessionHasErrors(['bonifico' => \App\Http\Controllers\Portale\BonificoDelPortaleController::GIA_SEGNALATA]);
    expect(Evento::query()->where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->pluck('id')->all())->toBe([$a->id]);
});

test('R2: «Registra l\'incasso» da A tocca solo le sue rate: l\'ordinaria resta in verifica per B, e l\'avviso nomina solo i lavori', function () {
    $s = cucAnnaDelleCorrezioni($this);
    $a = cucSegnala($this, $s, [$s['ordinaria1'], $s['lavori1']], 20000);
    pcgIncassa($this, $s, $s['v']->id, [1 => 5000, 2 => 5000]);
    $b = cucSegnala($this, $s, [$s['ordinaria1']], 5000);

    // € 100,00 sui lavori dal collegamento del compito A.
    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['v']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-12-17', 'importo_totale' => '100.00', 'descrizione' => 'Saldo rate condominiali',
        'eccedenza' => '0.00', 'related_task_id' => $a->id,
        'dettaglio_pagamenti' => [['rata_id' => pcgQuota($s['lavori']['piano'], 1, $s['v']->id), 'importo' => '100.00']],
    ])->assertSessionHasNoErrors();

    expect($s['lavori1']->fresh()->meta['status'])->toBe('paid')
        ->and($s['ordinaria1']->fresh()->meta['status'])->toBe('reported')
        ->and($s['ordinaria1']->fresh()->meta['segnalazione_id'])->toBe($b->id)
        ->and($a->fresh()->is_completed)->toBeTrue()
        ->and($b->fresh()->is_completed)->toBeFalse()
        ->and(Notification::sent($s['condomino'], BonificoRivistoNotification::class)->map(fn ($n) => [$n->esito, $n->rata])->values()->all())
        ->toBe([[BonificoRivistoNotification::REGISTRATO, $s['lavori1']->title]]);
});

test('R3: rifatta dalla rotta di prima dopo «Non serve», la rata porta la segnalazione nuova e la sua cifra', function () {
    $s = cucAnnaDelleCorrezioni($this);
    $a = cucSegnala($this, $s, [$s['ordinaria1'], $s['lavori1']], 20000);
    cucNonServe($this, $a, 'Il bonifico non c\'è sull\'estratto conto');

    $this->actingAs($s['condomino'])->from('/user/agenda')->post(route('user.eventi.report_payment', $s['ordinaria1']))->assertSessionHasNoErrors();
    $nuovo = Evento::query()->where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->latest('id')->first();

    $meta = $s['ordinaria1']->fresh()->meta;
    expect($nuovo->id)->not->toBe($a->id)
        ->and([$meta['status'], $meta['segnalazione_id'], $meta['importo_segnalato']])->toBe(['reported', $nuovo->id, 10000])
        ->and(cucPosizione($this, $s)['bonifici'][0]['in_verifica'])->toHaveCount(1)
        ->and(cucPosizione($this, $s)['bonifici'][0]['in_verifica'][0])->toMatchArray(['importo' => 10000, 'numero_rate' => 1]);
});

/** Un conto corrente su una cassa bancaria nuova del condominio. */
function cucConto(int $condominioId, string $iban, string $banca): ContoCorrente
{
    // Il codice cresce a ogni conto: due conti dello stesso condominio non hanno mai lo stesso codice (con un numero a caso si ripeteva, una volta su sette).
    static $numero = 30;
    $cc = ContoContabile::create(['condominio_id' => $condominioId, 'codice' => '10.' . $numero++, 'nome' => $banca, 'tipo' => 'attivo', 'ruolo' => 'banca',
        'categoria' => 'liquidita']);
    $cassa = Cassa::create(['condominio_id' => $condominioId, 'conto_contabile_id' => $cc->id, 'nome' => $banca, 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);

    return ContoCorrente::forceCreate(['contable_type' => $cassa->getMorphClass(), 'contable_id' => $cassa->id, 'intestatario' => 'Condominio Via Roma', 'iban' => $iban,
        'istituto' => $banca]);
}

function cucSalva($test, array $s, array $gestioni)
{
    return $test->actingAs($test->user)->from(route('admin.gestionale.impostazioni.index', $s['c']))->patch(route('admin.gestionale.impostazioni.portale', $s['c']), [
        'portale_mostra_situazione' => true, 'portale_conto_corrente_id' => $s['conto_palazzo']->id, 'gestioni' => $gestioni,
    ]);
}

test('R5: la cassa della BCC disattivata dopo averla scelta: il portale torna al conto del palazzo, il menu non la offre, il salvataggio la rifiuta', function () {
    $s = cucAnnaDelleCorrezioni($this);
    $s['conto_palazzo'] = cucConto($s['c']->id, 'IT60X0542811101000000123456', 'Banca del palazzo');
    $bcc = cucConto($s['c']->id, 'IT02A0300203280000400162854', 'BCC');
    \App\Models\ImpostazioniCondominio::query()->where('condominio_id', $s['c']->id)->update(['portale_conto_corrente_id' => $s['conto_palazzo']->id]);
    $lavori = $s['lavori']['g'];
    cucSalva($this, $s, [['id' => $lavori->id, 'a_parte' => true, 'conto_corrente_id' => $bcc->id]])->assertSessionHasNoErrors();
    expect(cucPosizione($this, $s)['bonifici'][1]['conto']['iban'])->toBe('IT02 A030 0203 2800 0040 0162 854');

    // A marzo lo studio chiude il conto e disattiva la cassa.
    Cassa::query()->whereKey($bcc->contable_id)->update(['attiva' => false]);

    expect(cucPosizione($this, $s)['bonifici'][1]['conto']['iban'])->toBe('IT60 X054 2811 1010 0000 0123 456');
    $portale = $this->actingAs($this->user)->get(route('admin.gestionale.impostazioni.index', $s['c']))->assertOk()->viewData('page')['props']['portale'];
    expect(array_column($portale['conti_a_parte'], 'value'))->toBe([(string) $s['conto_palazzo']->id])
        // Il menu del conto del palazzo resta quello di prima.
        ->and(array_column($portale['conti'], 'value'))->toContain((string) $bcc->id)
        ->and(collect($portale['gestioni'])->firstWhere('id', $lavori->id)['conto_corrente_id'])->toBeNull();
    cucSalva($this, $s, [['id' => $lavori->id, 'a_parte' => true, 'conto_corrente_id' => $bcc->id]])
        ->assertSessionHasErrors(['gestioni.0.conto_corrente_id' => ImpostazioniCondominioController::FRASE_CONTO]);

    // Una cassa che non è bancaria non va bene nemmeno lei.
    Cassa::query()->whereKey($bcc->contable_id)->update(['attiva' => true, 'tipo' => 'contanti']);
    expect(cucPosizione($this, $s)['bonifici'][1]['conto']['iban'])->toBe('IT60 X054 2811 1010 0000 0123 456');
});

test('R6: la rata dei lavori senza il suo promemoria resta in elenco ma non entra nella cifra, e la segnalazione dell\'ordinaria passa con la cifra della Casa', function () {
    $s = cucAnnaDelleCorrezioni($this);
    $rataLavori = (int) $s['lavori1']->meta['context']['rata_id'];
    $s['lavori1']->delete();

    $palazzo = cucPosizione($this, $s)['bonifici'][0];
    $lavori = collect($palazzo['rate'])->firstWhere('rata_id', $rataLavori);
    expect([$lavori['chiave'], $lavori['nella_finestra'], $lavori['segnalabile'], $lavori['di_serie']])->toBe([null, true, false, false])
        ->and([$palazzo['cifra'], $palazzo['numero_rate']])->toBe([10000, 1])
        ->and(collect(pcgCasa($this, $s)['da_fare'])->firstWhere('bonifico', 'palazzo')['importo'])->toBe(10000);

    cucSegnala($this, $s, [$s['ordinaria1']], $palazzo['cifra']);
    expect($s['ordinaria1']->fresh()->meta['status'])->toBe('reported');
});

test('R7: segnati i lavori «a parte» dopo la segnalazione di € 200,00, il palazzo la dice una volta con le 2 rate, e i lavori non la ripetono', function () {
    $s = cucAnnaDelleCorrezioni($this);
    cucSegnala($this, $s, [$s['ordinaria1'], $s['lavori1']], 20000);
    $s['lavori']['g']->forceFill(['portale_a_parte' => true])->save();

    $bonifici = cucPosizione($this, $s)['bonifici'];
    expect(array_column($bonifici, 'chiave'))->toBe(['palazzo', 'gestione-' . $s['lavori']['g']->id])
        ->and($bonifici[0]['in_verifica'])->toHaveCount(1)
        ->and($bonifici[0]['in_verifica'][0])->toMatchArray(['importo' => 20000, 'numero_rate' => 2])
        ->and($bonifici[1]['in_verifica'])->toBe([])
        // Nella sua riga la rata dei lavori resta «in verifica».
        ->and(cucRata($bonifici[1], $s['lavori1'])['segnalazione'])->toBe('in_verifica');
});

// --- Le rate che dal portale non si segnalano, dalla pagina alla Casa (Coda 1211 e seconda lettura della tappa 5) ---

/** Il promemoria della rata tolto: la rata resta da pagare, ma dal portale non si segnala. */
function cucSenzaPromemoria(Evento ...$promemoria): void
{
    foreach ($promemoria as $e) {
        $e->delete();
    }
}

function cucVoce($test, array $s): ?array
{
    return collect(pcgCasa($test, $s)['da_fare'])->firstWhere('bonifico', 'palazzo');
}

test('solo rate senza promemoria: la Casa dice la loro cifra e di chiedere allo studio, con il solo «Come pagare»; prima diceva «Niente da fare adesso»', function () {
    $s = cucAnnaDelleCorrezioni($this);
    cucSenzaPromemoria($s['ordinaria1'], $s['lavori1']);

    $palazzo = cucPosizione($this, $s)['bonifici'][0];
    $sigle = collect($palazzo['rate'])->where('nella_finestra', true)->pluck('sigla')->all();
    $voce = cucVoce($this, $s);

    expect([$palazzo['cifra'], $palazzo['numero_rate']])->toBe([0, 0])
        ->and($voce)->toMatchArray(['titolo' => 'Da versare entro il 05/01', 'importo' => 20000, 'stato' => 'da_pagare', 'giorno' => '2027-01-05',
            'testo' => 'Rate ' . implode(' e ', $sigle) . ': per pagarle chiedi allo studio.'])
        ->and(array_column($voce['azioni'], 'etichetta'))->toBe(['portale.casa.azioni.come_pagare']);

    // Il 20/01 sono scadute, e la cifra è quella delle rate del 05/02, che si segnalano: la voce dice «Scaduta» con il giorno della più vecchia.
    Carbon::setTestNow('2027-01-20 10:00:00');
    $dopo = cucVoce($this, $s);
    expect($dopo)->toMatchArray(['stato' => 'scaduta', 'giorno' => '2027-01-05', 'importo' => 20000])
        ->and($dopo['testo'])->toEndWith("€\u{00A0}200,00, non sono nella cifra: per pagarle chiedi allo studio.");
});

test('una rata senza promemoria accanto a una che si segnala: la voce della Casa tiene la cifra del bonifico e dice quella che manca', function () {
    $s = cucAnnaDelleCorrezioni($this);
    cucSenzaPromemoria($s['lavori1']);
    $titolo = collect(cucPosizione($this, $s)['bonifici'][0]['rate'])->firstWhere('chiave', null)['titolo'];

    $voce = cucVoce($this, $s);
    expect($voce['importo'])->toBe(10000)
        ->and($voce['testo'])->toEndWith($titolo . ", €\u{00A0}100,00, non è nella cifra: per pagarla chiedi allo studio.")
        ->and(array_column($voce['azioni'], 'etichetta'))->toBe(['portale.casa.azioni.come_pagare', 'portale.rate.segnala']);
});

test('il credito si toglie anche dalla rata senza promemoria: € 30,00 di credito sui lavori, e la Casa dice € 70,00', function () {
    $s = cucAnnaDelleCorrezioni($this);
    pcgConguaglio($s, $s['lavori']['g']->id, -3000);
    cucSenzaPromemoria($s['ordinaria1'], $s['lavori1']);

    expect(cucVoce($this, $s)['importo'])->toBe(17000);
});

test('il credito paga la rata 1 e quella dei lavori non si segnala: la Casa non dice «Non devi versare niente»', function () {
    $s = cucAnnaDelleCorrezioni($this);
    pcgConguaglio($s, $s['g']->id, -15000);
    cucSenzaPromemoria($s['lavori1']);

    $voce = cucVoce($this, $s);
    expect(cucPosizione($this, $s)['bonifici'][0]['paga_il_credito'])->toBe(['1'])
        ->and([$voce['titolo'], $voce['importo']])->toBe(['Niente bonifico', null])
        ->and($voce['testo'])->toStartWith('Il tuo credito paga la rata 1. ')->toEndWith(", €\u{00A0}100,00, non è nella cifra: per pagarla chiedi allo studio.")
        ->and($voce['testo'])->not->toContain('Non devi versare niente');
});

test('segnalazioni spente: nessuna rata si segnala, e quella senza promemoria entra nella cifra, nella causale e nella Casa', function () {
    $s = cucAnnaDelleCorrezioni($this);
    cucSenzaPromemoria($s['lavori1']);
    ImpostazioniCondominio::updateOrCreate(['condominio_id' => $s['c']->id], ['portale_segnalazioni' => false]);

    $palazzo = cucPosizione($this, $s)['bonifici'][0];
    $voce = cucVoce($this, $s);
    expect([$palazzo['cifra'], $palazzo['numero_rate']])->toBe([20000, 2])
        ->and($palazzo['causale']['sigle_di_serie'])->toHaveCount(2)
        ->and($voce['importo'])->toBe(20000)
        ->and($voce['testo'])->not->toContain('chiedi allo studio')
        ->and(array_column($voce['azioni'], 'etichetta'))->toBe(['portale.casa.azioni.come_pagare']);
});

test('la segnalazione in verifica dice anche il credito chiesto insieme al bonifico', function () {
    $s = cucAnnaDelleCorrezioni($this);
    pcgConguaglio($s, $s['g']->id, -3000);
    cucSegnala($this, $s, [$s['ordinaria1'], $s['lavori1']], 17000);

    expect(cucPosizione($this, $s)['bonifici'][0]['in_verifica'][0])->toMatchArray(['importo' => 17000, 'numero_rate' => 2, 'credito' => false, 'dal_credito' => 3000]);
});
