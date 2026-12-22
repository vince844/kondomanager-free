<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # La richiesta «Usa il credito» non è un bonifico, e la rata che il credito paga tutta lo dice (1.13.0-beta.6, tappa 5, rilievi V1 e V3)
 *
 * Il caso di tutte le prove: Anna Rossi, l'ordinaria con le rate 1, 2 e 3 da € 100,00 (05/01, 05/02 e 05/03/2027) emesse, e € 150,00 di credito
 * sull'ordinaria. Il 17/12/2026 il credito paga tutta la rata 1, e la metà della rata 2.
 *
 * - **V1.** Anna chiede allo studio di usare il credito per la rata 1 (importo a zero). Il server scrive sulla rata il segno della richiesta
 *   (`meta.richiesta`, {@see \App\Support\Portale\BonificoSegnalabile::conLaRichiesta()}), e da lì: la pagina non dice «Il bonifico di € 0,00 del 17/12 è
 *   in verifica» ma le sigle della richiesta, con `credito`; la riga, la finestra della rata e l'agenda hanno `richiesta_del_credito`; la Casa, dopo il
 *   «Non serve» dello studio, dice «Niente da versare» con il motivo, senza cifra, e la richiesta si rifà; le email di chiusura e di rifiuto non parlano
 *   di un bonifico. Una segnalazione con un bonifico (anche con una parte di credito) toglie il segno, da tutte e due le rotte.
 * - **V3.** La rata 1, che il credito paga tutta, ha `paga_il_credito` nella riga di «Tutte le rate», nel suo promemoria e nella voce dell'agenda: la
 *   pagina scrive «Chiedi allo studio di usare il credito». La rata 2 no. Con il credito spento nessuna.
 *
 * Cosa NON copre: le parole delle pagine (le prove di vitest).
 */

use App\Enums\EventoTipo;
use App\Models\Evento;
use App\Models\ImpostazioniCondominio;
use App\Notifications\Portale\BonificoRivistoNotification;
use App\Services\Gestionale\RispostePromemoria;
use App\Services\Gestionale\SegnalazioneDelBonifico;
use App\Support\Portale\BonificoSegnalabile;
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

/** Anna: ordinaria con le rate 1, 2 e 3 emesse e € 150,00 di credito sull'ordinaria. */
function cg3Anna($test): array
{
    $s = pcgAnna('2027-01-05', 12);
    pcgEmetti($test, $s, [1, 2, 3]);
    pcgConguaglio($s, $s['g']->id, -15000);

    return $s;
}

function cg3Posizione($test, array $s): array
{
    return $test->actingAs($s['condomino'])->get(route('user.posizione', ['condominio' => $s['c']->id]))->assertOk()->viewData('page')['props']['posizione'];
}

/** La segnalazione dalla rotta nuova; restituisce gli errori della sessione. */
function cg3Segnala($test, array $s, array $numeri, int $importo): array
{
    $test->actingAs($s['condomino'])->from(route('user.posizione', ['condominio' => $s['c']->id]))->post(route('user.posizione.bonifico'), [
        'condominio' => $s['c']->id, 'promemoria' => array_map(fn ($n) => pcgPromemoria($s['piano'], $n)->id, $numeri), 'importo' => $importo,
    ]);

    return session('errors')?->getBag('default')->all() ?? [];
}

function cg3Compito(): Evento
{
    return Evento::query()->where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->latest('id')->firstOrFail();
}

/** La riga di «Tutte le rate» della rata `$numero`. */
function cg3Riga(array $p, int $numero): array
{
    return collect($p['unita'])->flatMap(fn ($u) => $u['rate'])->first(fn ($r) => (int) $r['numero'] === $numero && ($r['pregresso'] ?? false) === false);
}

function cg3VoceDellaCasa($test, array $s): ?array
{
    return collect($test->actingAs($s['condomino'])->get(route('user.dashboard'))->assertOk()->viewData('page')['props']['da_fare'])
        ->first(fn ($v) => str_starts_with((string) $v['id'], 'bonifico-' . $s['c']->id . '-'));
}

/** Lo studio risponde «Non serve» al compito, con il motivo (la strada di «Non serve» dell'Action inbox). */
function cg3NonServe(Evento $compito, string $motivo): void
{
    app(RispostePromemoria::class)->nonServeDelCompito($compito->fresh(), $motivo, null);
}

/** Le email «Bonifico rivisto» ad Anna, con l'oggetto e le righe come le scrive l'email. */
function cg3Email(array $s): array
{
    return Notification::sent($s['condomino'], BonificoRivistoNotification::class)->map(function (BonificoRivistoNotification $n) use ($s) {
        $mail = $n->toMail($s['condomino']);

        return ['esito' => $n->esito, 'credito' => $n->delCredito ?? false, 'oggetto' => $mail->subject, 'righe' => $mail->introLines];
    })->values()->all();
}

// --- V1. La richiesta «Usa il credito», una volta mandata ---

test('V1, la pagina: dopo la richiesta del credito la segnalazione in verifica è «credito», con la sigla della rata, non un bonifico di € 0,00', function () {
    $s = cg3Anna($this);
    expect(cg3Segnala($this, $s, [1], 0))->toBe([])
        ->and(pcgPromemoria($s['piano'], 1)->fresh()->meta[BonificoSegnalabile::RICHIESTA] ?? null)->toBe(BonificoSegnalabile::RICHIESTA_DEL_CREDITO);

    $p = cg3Posizione($this, $s);
    $attesa = [['importo' => 0, 'giorno' => '2026-12-17', 'numero_rate' => 1, 'credito' => true, 'dal_credito' => 10000, 'rate' => ['1']]];
    $riga = cg3Riga($p, 1);

    expect($p['bonifici'][0]['in_verifica'])->toBe($attesa)
        ->and($p['da_pagare_adesso']['in_verifica'])->toBe($attesa)
        // La riga di «Tutte le rate» e il suo promemoria (la finestra della rata): in verifica, ed è la richiesta del credito.
        ->and([$riga['segnalazione'], $riga['richiesta_del_credito'], $riga['promemoria']['richiesta_del_credito']])->toBe(['in_verifica', true, true])
        // Le altre rate no.
        ->and(cg3Riga($p, 2)['richiesta_del_credito'])->toBeFalse();
});

test('V1, l\'agenda e la Casa: la voce della rata 1 dice che è la richiesta del credito, e il dettaglio nella Casa non dice «bonifico in verifica»', function () {
    $s = cg3Anna($this);
    cg3Segnala($this, $s, [1], 0);
    $id = 'rata-' . pcgPromemoria($s['piano'], 1)->id;

    $voce = collect(pcgAgenda($this, $s))->firstWhere('id', $id);
    $nellaCasa = collect(pcgCasa($this, $s)['agenda'])->firstWhere('id', $id);

    expect([$voce['stato_rata'], $voce['richiesta_del_credito'], $voce['promemoria']['richiesta_del_credito']])->toBe(['in_verifica', true, true])
        ->and($nellaCasa['dettaglio'])->toBe('€ 100,00 · richiesta del credito in verifica');
});

test('V1, un bonifico con una parte di credito resta un bonifico: niente segno, e la frase è quella del bonifico', function () {
    $s = cg3Anna($this);
    // La rata 1 (pagata dal credito) e la rata 2 (€ 50,00 dal credito, € 50,00 da versare): € 50,00 in banca.
    expect(cg3Segnala($this, $s, [1, 2], 5000))->toBe([]);

    $p = cg3Posizione($this, $s);

    expect(array_key_exists(BonificoSegnalabile::RICHIESTA, pcgPromemoria($s['piano'], 1)->fresh()->meta))->toBeFalse()
        ->and($p['bonifici'][0]['in_verifica'])->toBe([['importo' => 5000, 'giorno' => '2026-12-17', 'numero_rate' => 2, 'credito' => false, 'dal_credito' => 15000, 'rate' => []]])
        ->and(cg3Riga($p, 1)['richiesta_del_credito'])->toBeFalse();
});

test('V1, la Casa dopo «Non serve»: «Niente da versare», il motivo dello studio, nessuna cifra, e la richiesta si rifà', function () {
    $s = cg3Anna($this);
    cg3Segnala($this, $s, [1], 0);
    cg3NonServe(cg3Compito(), 'Il credito lo usiamo per il conguaglio');

    $voce = cg3VoceDellaCasa($this, $s);

    expect([$voce['titolo'], $voce['testo'], $voce['importo'], $voce['stato']])->toBe([
        'Niente da versare', 'Lo studio non ha usato il tuo credito per la rata 1: «Il credito lo usiamo per il conguaglio».', null, 'da_rivedere',
    ])
        ->and(array_column($voce['azioni'], 'etichetta'))->toBe(['portale.bonifico.chiedi_il_credito'])
        ->and($voce['azioni'][0]['href'])->toBe(route('user.posizione', ['condominio' => $s['c']->id, 'bonifico' => 'palazzo']));

    // La riga della rata e la finestra la dicono ancora richiesta del credito, rifiutata; e la richiesta parte di nuovo.
    $riga = cg3Riga(cg3Posizione($this, $s), 1);
    expect([$riga['segnalazione'], $riga['richiesta_del_credito'], $riga['segnalabile'], $riga['paga_il_credito']])->toBe(['rifiutata', true, true, true])
        ->and(cg3Segnala($this, $s, [1], 0))->toBe([])
        ->and(cg3Compito()->title)->toBe('Usa il credito: Anna Rossi, rata 1')
        ->and(pcgPromemoria($s['piano'], 1)->fresh()->meta['status'])->toBe('reported');
});

test('V1, la Casa dopo «Non serve» senza il motivo: la frase senza i due punti', function () {
    $s = cg3Anna($this);
    cg3Segnala($this, $s, [1], 0);
    cg3NonServe(cg3Compito(), '');

    expect(cg3VoceDellaCasa($this, $s)['testo'])->toBe('Lo studio non ha usato il tuo credito per la rata 1.');
});

test('V1, l\'email della chiusura: «Lo studio ha usato il tuo credito», senza la parola «bonifico»', function () {
    $s = cg3Anna($this);
    cg3Segnala($this, $s, [1], 0);
    // La rata chiusa (come la lascia l'incasso con il credito), poi la chiusura del compito.
    $e = pcgPromemoria($s['piano'], 1)->fresh();
    $e->update(['meta' => ['status' => 'paid'] + $e->meta]);
    app(SegnalazioneDelBonifico::class)->chiusa(cg3Compito()->fresh());

    expect(cg3Email($s))->toBe([[
        'esito' => BonificoRivistoNotification::REGISTRATO, 'credito' => true, 'oggetto' => 'Lo studio ha usato il tuo credito',
        'righe' => ['Lo studio ha usato il tuo credito per «' . pcgPromemoria($s['piano'], 1)->title . '».'],
    ]]);
});

test('V1, l\'email del rifiuto: «Lo studio non ha usato il tuo credito», il motivo, e niente «Quando hai fatto il bonifico…»', function () {
    $s = cg3Anna($this);
    cg3Segnala($this, $s, [1], 0);
    cg3NonServe(cg3Compito(), 'Il credito lo usiamo per il conguaglio');
    $email = cg3Email($s);

    expect(array_map(fn ($m) => [$m['esito'], $m['credito'], $m['oggetto']], $email))->toBe([[BonificoRivistoNotification::RIFIUTATO, true, 'Lo studio non ha usato il tuo credito']])
        ->and($email[0]['righe'])->toBe([
            'Lo studio non ha usato il tuo credito per «' . pcgPromemoria($s['piano'], 1)->title . '».',
            '**Motivo:** Il credito lo usiamo per il conguaglio',
            'Puoi chiederlo di nuovo da «La mia posizione» del portale.',
        ])
        ->and(collect($email[0]['righe'])->filter(fn ($r) => str_contains(mb_strtolower($r), 'bonifico'))->all())->toBe([]);
});

test('V1, il bonifico resta com\'era: «Il tuo bonifico è stato registrato»', function () {
    $s = cg3Anna($this);
    cg3Segnala($this, $s, [1, 2], 5000);
    foreach ([1, 2] as $n) {
        $e = pcgPromemoria($s['piano'], $n)->fresh();
        $e->update(['meta' => ['status' => 'paid'] + $e->meta]);
    }
    app(SegnalazioneDelBonifico::class)->chiusa(cg3Compito()->fresh());

    expect(array_map(fn ($m) => [$m['credito'], $m['oggetto']], cg3Email($s)))->toBe([[false, 'Il tuo bonifico è stato registrato']]);
});

test('V1, il segno va via con un bonifico dopo il rifiuto, dalla rotta nuova', function () {
    $s = cg3Anna($this);
    cg3Segnala($this, $s, [1], 0);
    cg3NonServe(cg3Compito(), 'Il credito lo usiamo per il conguaglio');
    expect(pcgPromemoria($s['piano'], 1)->fresh()->meta[BonificoSegnalabile::RICHIESTA] ?? null)->toBe(BonificoSegnalabile::RICHIESTA_DEL_CREDITO);
    // Lo studio spegne il credito: la rata 1 chiede € 100,00, e Anna fa il bonifico.
    ImpostazioniCondominio::updateOrCreate(['condominio_id' => $s['c']->id], ['portale_usa_credito' => false]);
    expect(cg3Segnala($this, $s, [1], 10000))->toBe([]);

    $meta = pcgPromemoria($s['piano'], 1)->fresh()->meta;
    expect([$meta['status'], array_key_exists(BonificoSegnalabile::RICHIESTA, $meta)])->toBe(['reported', false])
        ->and(cg3Posizione($this, $s)['bonifici'][0]['in_verifica'][0]['credito'])->toBeFalse();
});

test('V1, il segno va via con un bonifico dopo il rifiuto, dalla rotta di prima', function () {
    $s = cg3Anna($this);
    cg3Segnala($this, $s, [1], 0);
    cg3NonServe(cg3Compito(), 'No');
    $rata = pcgPromemoria($s['piano'], 1);
    // Il segno c'è, come lo lascia il rifiuto della richiesta del credito.
    expect($rata->fresh()->meta[BonificoSegnalabile::RICHIESTA] ?? null)->toBe(BonificoSegnalabile::RICHIESTA_DEL_CREDITO);
    $this->actingAs($s['condomino'])->from('/user/eventi')->post(route('user.eventi.report_payment', $rata->id))->assertSessionHasNoErrors();

    $meta = $rata->fresh()->meta;
    expect([$meta['status'], array_key_exists(BonificoSegnalabile::RICHIESTA, $meta)])->toBe(['reported', false]);
});

// --- V3. La rata che il credito paga tutta ---

test('V3: la rata 1, che il credito paga tutta, ha `paga_il_credito` nella riga, nel promemoria e nella voce dell\'agenda; la rata 2 no', function () {
    $s = cg3Anna($this);

    $p = cg3Posizione($this, $s);
    // Tutti i mesi: la rata 2 (05/02) è dietro «Mostra anche i mesi dopo».
    $agenda = collect($this->actingAs($s['condomino'])->get(route('user.eventi.index', ['condominio' => $s['c']->id, 'filtro' => 'rate', 'mesi' => 'tutti']))
        ->assertOk()->viewData('page')['props']['voci']);
    $voce = fn (int $n) => $agenda->firstWhere('id', 'rata-' . pcgPromemoria($s['piano'], $n)->id);

    expect([cg3Riga($p, 1)['paga_il_credito'], cg3Riga($p, 1)['segnalabile'], cg3Riga($p, 1)['promemoria']['paga_il_credito'] ?? null])->toBe([true, true, true])
        ->and([cg3Riga($p, 2)['paga_il_credito'], array_key_exists('paga_il_credito', cg3Riga($p, 2)['promemoria'])])->toBe([false, false])
        ->and([$voce(1)['paga_il_credito'], $voce(1)['promemoria']['paga_il_credito'] ?? null])->toBe([true, true])
        ->and($voce(2)['paga_il_credito'])->toBeFalse();
});

test('V3: con il credito spento nessuna rata lo è; con le segnalazioni spente la riga non si segnala (nessun pulsante)', function () {
    $s = cg3Anna($this);
    ImpostazioniCondominio::updateOrCreate(['condominio_id' => $s['c']->id], ['portale_usa_credito' => false]);

    $p = cg3Posizione($this, $s);
    expect(collect($p['unita'])->flatMap(fn ($u) => $u['rate'])->pluck('paga_il_credito')->unique()->values()->all())->toBe([false])
        ->and(collect(pcgAgenda($this, $s))->pluck('paga_il_credito')->unique()->values()->all())->toBe([false]);

    ImpostazioniCondominio::updateOrCreate(['condominio_id' => $s['c']->id], ['portale_usa_credito' => true, 'portale_segnalazioni' => false]);
    $riga = cg3Riga(cg3Posizione($this, $s), 1);
    $voce = collect(pcgAgenda($this, $s))->firstWhere('id', 'rata-' . pcgPromemoria($s['piano'], 1)->id);

    expect([$riga['paga_il_credito'], $riga['segnalabile']])->toBe([true, false])
        ->and($voce['segnalabile'])->toBeFalse();
});

// --- V4. Due testi senza uso ---

test('V4: «portale.bonifico.copiata» e «non_copiata» non ci sono più in nessuna lingua, e nessun sorgente li chiede', function (string $lingua) {
    $bonifico = (require lang_path("{$lingua}/portale.php"))['bonifico'];
    $sorgenti = collect(\Illuminate\Support\Facades\File::allFiles(resource_path('js')))
        ->filter(fn ($f) => in_array($f->getExtension(), ['vue', 'ts'], true))
        ->filter(fn ($f) => str_contains($f->getContents(), 'portale.bonifico.copiata') || str_contains($f->getContents(), 'portale.bonifico.non_copiata'))
        ->map(fn ($f) => $f->getFilename())->values()->all();

    expect(array_intersect(['copiata', 'non_copiata'], array_keys($bonifico)))->toBe([])
        ->and($sorgenti)->toBe([])
        // Le frasi della copia di adesso restano, un testo per campo (rilievo U7).
        ->and(array_keys(array_intersect_key($bonifico, array_flip(['importo_copiato', 'causale_copiata', 'importo_non_copiato', 'causale_non_copiata']))))
        ->toBe(['importo_copiato', 'causale_copiata', 'importo_non_copiato', 'causale_non_copiata']);
})->with(['it', 'en', 'es', 'pt']);
