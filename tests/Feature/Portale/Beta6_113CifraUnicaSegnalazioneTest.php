<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Ho fatto il bonifico» di più rate (1.13.0-beta.6, Coda 1054, decisioni 1316, 1318 e 1611): un bonifico, una segnalazione, un compito.
 *
 * Anna Rossi, il 17/12/2026: la rata 1 dell'ordinaria e la rata 1 dei lavori della facciata, € 100,00 ciascuna, entro il 05/01/2027. Segnala € 200,00
 * dalla rotta nuova (`user.posizione.bonifico`): le due rate vanno in verifica con la stessa `segnalazione_id`, e lo studio riceve «Verifica incasso:
 * Anna Rossi, € 200,00 per 2 rate», con il collegamento all'incasso che porta le due rate. Con € 50,00 di credito sull'ordinaria la cifra è € 150,00 e
 * la rata dell'ordinaria chiede € 50,00 del credito.
 *
 * **Il server rifà tutto**: la cifra che la pagina ha mostrato non entra nei conti; se non è quella di adesso, niente è scritto. Si rifiutano la rata già
 * segnalata, quella non emessa, quella coperta dal credito. **Sicurezza**: la persona di un'altra unità dello stesso palazzo riceve 403 sulle rate di
 * Anna, quella di un altro palazzo 404; con le cifre del palazzo spente, 404.
 *
 * Cifre in centesimi. Prefisso `cus`.
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Http\Controllers\Portale\BonificoDelPortaleController;
use App\Models\Anagrafica;
use App\Models\Evento;
use App\Models\ImpostazioniCondominio;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

/** Anna, con le rate 1 e 2 dell'ordinaria e dei lavori (05/01 e 05/02/2027), emesse; i promemoria delle due rate del 05/01. */
function cusAnna($test): array
{
    $s = pcgAnna('2027-01-05', 12);
    pcgEmetti($test, $s, [1, 2]);
    $s['lavori'] = pcgLavori($test, $s, ['2027-01-05', '2027-02-05']);
    $s['ordinaria1'] = pcgPromemoria($s['piano'], 1);
    $s['lavori1'] = pcgPromemoria($s['lavori']['piano'], 1);

    return $s;
}

function cusSegnala($test, User $chi, int $condominio, array $promemoria, int $importo)
{
    return $test->actingAs($chi)->from(route('user.posizione', ['condominio' => $condominio]))
        ->post(route('user.posizione.bonifico'), ['condominio' => $condominio, 'promemoria' => array_map(fn ($e) => $e instanceof Evento ? $e->id : $e, $promemoria),
            'importo' => $importo]);
}

/** Il compito dello studio della segnalazione: ce n'è uno solo. */
function cusCompito(): Evento
{
    return Evento::query()->where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->sole();
}

test('due rate, un bonifico: le due vanno in verifica con la stessa segnalazione, e lo studio riceve un compito solo con l\'incasso già compilato', function () {
    $s = cusAnna($this);
    cusSegnala($this, $s['condomino'], $s['c']->id, [$s['lavori1'], $s['ordinaria1']], 20000)->assertSessionHasNoErrors()
        ->assertSessionHas('message', ['type' => 'success', 'message' => BonificoDelPortaleController::SPEDITA]);
    // La pagina legge solo `flash.message`: fino alla 1.13.0-beta.6 la conferma non ci arrivava.
    $this->actingAs($s['condomino'])->get(route('user.posizione', ['condominio' => $s['c']->id]))
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $p) => $p->where('flash.message.message', BonificoDelPortaleController::SPEDITA));

    $compito = cusCompito();
    $ordinaria = $s['ordinaria1']->fresh();
    $lavori = $s['lavori1']->fresh();
    expect([$ordinaria->meta['status'], $lavori->meta['status']])->toBe(['reported', 'reported'])
        ->and([$ordinaria->meta['segnalazione_id'], $lavori->meta['segnalazione_id']])->toBe([$compito->id, $compito->id])
        ->and([$ordinaria->meta['importo_segnalato'], $lavori->meta['importo_segnalato']])->toBe([20000, 20000])
        ->and($ordinaria->meta)->not->toHaveKey('credito_richiesto')
        ->and($compito->title)->toBe('Verifica incasso: Anna Rossi, € 200,00 per 2 rate')
        ->and($compito->description)->toBe("Anna Rossi ha segnalato dal portale un bonifico di € 200,00 per 2 rate:\n"
            . "· Rata 1 di «Ordinaria 2026», € 100,00\n· Rata L1 di «Lavori facciata · straordinaria», € 100,00\nVerifica l'estratto conto e registra l'incasso.")
        // Il contesto: la prima rata per chi legge una rata sola, poi tutte, nell'ordine della scadenza.
        ->and($compito->meta['context']['related_event_id'])->toBe($ordinaria->id)
        ->and($compito->meta['context']['related_event_ids'])->toBe([$ordinaria->id, $lavori->id])
        ->and(array_column($compito->meta['context']['rate'], 'da_versare'))->toBe([10000, 10000])
        ->and($compito->meta['importo_dichiarato'])->toBe(20000)
        ->and($compito->anagrafiche->pluck('id')->all())->toBe([$s['v']->id]);

    // Il collegamento all'incasso: le due rate, l'importo in euro, la persona e il compito.
    parse_str((string) parse_url($compito->meta['action_url'], PHP_URL_QUERY), $q);
    expect([$q['prefill_rate_ids'], $q['prefill_rata_id'], $q['prefill_importo'], $q['prefill_anagrafica_id'], $q['related_task_id']])
        ->toBe([$ordinaria->meta['context']['rata_id'] . ',' . $lavori->meta['context']['rata_id'], (string) $ordinaria->meta['context']['rata_id'], '200',
            (string) $s['v']->id, (string) $compito->id])
        ->and($q)->not->toHaveKey('intent_usa_credito');

    // La riga dell'Action inbox: la persona, la cifra e quante rate.
    expect(\App\Services\Gestionale\Inbox\TipiDeiCompiti::sottoDaiDati('verifica_pagamento', $compito, 'Anna Rossi'))->toBe('Anna Rossi · € 200,00 · 2 rate');
});

test('con € 50,00 di credito sull\'ordinaria: € 150,00, la rata dell\'ordinaria chiede il credito, e lo studio legge la frase della gestione', function () {
    $s = cusAnna($this);
    pcgConguaglio($s, $s['g']->id, -5000);
    cusSegnala($this, $s['condomino'], $s['c']->id, [$s['ordinaria1'], $s['lavori1']], 15000)->assertSessionHasNoErrors();

    $compito = cusCompito();
    $ordinaria = $s['ordinaria1']->fresh();
    expect([$ordinaria->meta['intent_usa_credito'], $ordinaria->meta['credito_richiesto']])->toBe([true, 5000])
        ->and($s['lavori1']->fresh()->meta)->not->toHaveKey('credito_richiesto')
        ->and($compito->title)->toBe('Verifica incasso: Anna Rossi, € 150,00 per 2 rate')
        ->and($compito->description)->toContain('Chiede di usare € 50,00 del suo credito sulla gestione «Ordinaria 2026».')
        ->and([$compito->meta['credito_richiesto'], $compito->meta['intent_usa_credito']])->toBe([5000, true]);
    parse_str((string) parse_url($compito->meta['action_url'], PHP_URL_QUERY), $q);
    expect([$q['prefill_importo'], $q['intent_usa_credito']])->toBe(['150', 'true']);

    // Il credito chiesto non si offre di nuovo: la rata 2 dell'ordinaria non ne ha più (Coda 1051).
    $b = $this->actingAs($s['condomino'])->get(route('user.posizione', ['condominio' => $s['c']->id]))->viewData('page')['props']['posizione']['bonifici'][0];
    expect(collect($b['rate'])->firstWhere('chiave', pcgPromemoria($s['piano'], 2)->id)['dal_credito_ora'])->toBe(0);
});

test('una rata sola passa dalla stessa rotta: «per 1 rata»', function () {
    $s = cusAnna($this);
    cusSegnala($this, $s['condomino'], $s['c']->id, [$s['lavori1']], 10000)->assertSessionHasNoErrors();

    expect(cusCompito()->title)->toBe('Verifica incasso: Anna Rossi, € 100,00 per 1 rata')
        ->and($s['ordinaria1']->fresh()->meta['status'] ?? 'pending')->toBe('pending');
});

test('la cifra mostrata non è quella di adesso: «Le cifre sono cambiate nel frattempo», e niente è scritto', function () {
    $s = cusAnna($this);
    cusSegnala($this, $s['condomino'], $s['c']->id, [$s['ordinaria1'], $s['lavori1']], 19900)
        ->assertSessionHasErrors(['bonifico' => BonificoDelPortaleController::CIFRE_CAMBIATE]);

    expect(pcgCompiti())->toBe(0)
        ->and($s['ordinaria1']->fresh()->meta['status'] ?? 'pending')->toBe('pending')
        ->and($s['lavori1']->fresh()->meta['status'] ?? 'pending')->toBe('pending');
});

test('i rifiuti: la rata già segnalata, quella non emessa, quella coperta dal credito; niente è scritto', function () {
    $s = cusAnna($this);
    // Già segnalata.
    cusSegnala($this, $s['condomino'], $s['c']->id, [$s['lavori1']], 10000)->assertSessionHasNoErrors();
    cusSegnala($this, $s['condomino'], $s['c']->id, [$s['ordinaria1'], $s['lavori1']], 20000)
        ->assertSessionHasErrors(['bonifico' => BonificoDelPortaleController::GIA_SEGNALATA]);
    expect(pcgCompiti())->toBe(1)->and($s['ordinaria1']->fresh()->meta['status'] ?? 'pending')->toBe('pending');

    // Non emessa: il promemoria della rata 3 dell'ordinaria, scritto a mano come non emesso.
    $ordinaria2 = pcgPromemoria($s['piano'], 2);
    $ordinaria2->forceFill(['meta' => ['is_emitted' => false] + $ordinaria2->meta])->save();
    cusSegnala($this, $s['condomino'], $s['c']->id, [$s['ordinaria1'], $ordinaria2], 20000)
        ->assertSessionHasErrors(['bonifico' => BonificoDelPortaleController::NON_EMESSA]);
    expect(pcgCompiti())->toBe(1);
});

test('la rata coperta dal credito della sua gestione si rifiuta: la compensa lo studio', function () {
    $s = cusAnna($this);
    // € 250,00 sull'ordinaria coprono le sue due rate.
    pcgConguaglio($s, $s['g']->id, -25000);
    cusSegnala($this, $s['condomino'], $s['c']->id, [$s['ordinaria1'], $s['lavori1']], 10000)
        ->assertSessionHasErrors(['bonifico' => BonificoDelPortaleController::COPERTA]);
    expect(pcgCompiti())->toBe(0);
});

test('sicurezza: un vicino dello stesso palazzo riceve 403 sulle rate di Anna, una persona di un altro palazzo 404, con le cifre spente 404', function () {
    $s = cusAnna($this);
    // Bruno, un'altra persona dello stesso palazzo, con il suo accesso.
    $bruno = User::factory()->create(['email_verified_at' => now()]);
    $bruno->assignRole(Role::UTENTE->value);
    $anagraficaBruno = Anagrafica::forceCreate(['nome' => 'Bruno Neri', 'email' => 'bruno@example.com', 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'NRIBRN80A01H501Z',
        'user_id' => $bruno->id]);
    $anagraficaBruno->condomini()->syncWithoutDetaching([$s['c']->id]);
    cusSegnala($this, $bruno, $s['c']->id, [$s['ordinaria1']], 10000)->assertForbidden();

    // Carla, di un altro palazzo: il palazzo di Anna non è suo (404); con il suo palazzo e le rate di Anna, 403.
    $altro = pcgAnna('2027-01-05', 12);
    cusSegnala($this, $altro['condomino'], $s['c']->id, [$s['ordinaria1']], 10000)->assertNotFound();
    cusSegnala($this, $altro['condomino'], $altro['c']->id, [$s['ordinaria1']], 10000)->assertForbidden();

    // Un promemoria che non esiste: 404, senza dire quale.
    cusSegnala($this, $s['condomino'], $s['c']->id, [$s['ordinaria1']->id, 999999], 10000)->assertNotFound();

    // Con «I condòmini vedono la loro posizione» spento: 404, come la ricevuta.
    ImpostazioniCondominio::query()->where('condominio_id', $s['c']->id)->update(['portale_mostra_situazione' => false]);
    cusSegnala($this, $s['condomino'], $s['c']->id, [$s['ordinaria1']], 10000)->assertNotFound();

    expect(pcgCompiti())->toBe(0)
        ->and($s['ordinaria1']->fresh()->meta['status'] ?? 'pending')->toBe('pending');
});
