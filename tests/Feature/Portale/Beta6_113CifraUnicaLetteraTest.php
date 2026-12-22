<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.6, Coda 1054, decisione 1611 (4): la lettera di sollecito divide le gestioni che «si pagano a parte».
 *
 * Lo scenario delle lettere ({@see lttScenario()}, {@see lttSecondaGestione()}): oggi 20/03/2026 Ugo ha le rate 1, 2 e 3 dell'ordinaria scadute
 * (€ 180,00) e la rata 1 di «Riscaldamento 2026» scaduta (€ 60,00); Bice le rate 2 e 3 (€ 80,00) e la rata 1 del riscaldamento (€ 40,00). Il conto del
 * palazzo è Intesa Sanpaolo (IT60…); il riscaldamento ha un conto suo alla BCC (IT12…). Come il caso di Mario Rossi: «€ 180,00 sull'IBAN IT60…
 * (Intesa Sanpaolo)» e «Riscaldamento 2026: € 60,00 sull'IBAN IT12… (BCC)».
 *
 * - Con la gestione a parte: le sue righe in un blocco loro, con il loro totale; il riquadro dice una riga per bonifico; il totale della lettera (e il
 *   segnaposto `[totale]`) resta quello di tutte le righe.
 * - Senza un conto suo, con un conto che non è di una cassa del condominio (lente sicurezza), o con la cassa disattivata dopo averla scelta: il blocco
 *   resta a sé, sull'IBAN scelto nella finestra.
 * - Il registro tiene i blocchi: la lettera si rifà uguale anche dopo che lo studio ha tolto «Si paga a parte»; la copia su carta di «PEC e carta» li ha.
 * - L'anteprima dello studio dice il blocco a parte, per persona e per gestione.
 * - Senza gestioni a parte niente cambia: nessuna chiave nuova nella riga del registro, il riquadro «Per il bonifico» di prima.
 */

use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\RegistroInvio;
use App\Models\User;
use App\Services\Gestionale\Lettere\EmissioneLettere;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/../Gestionale/LettereScenario.php';
require_once __DIR__.'/../Gestionale/LetterePecScenario.php';

uses(RefreshDatabase::class);

const B6L_IBAN_PALAZZO = 'IT60X0542811101000000123456';
const B6L_IBAN_BCC = 'IT12A0306909606100000012345';

beforeEach(function () {
    Storage::fake('local');
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create(['email' => 'studio@prova.it']);
    $this->user->assignRole($ruolo);
});

/**
 * Lo scenario con il riscaldamento: il conto del palazzo è di Intesa Sanpaolo, e la cassa «Conto riscaldamento» ha il conto BCC. Con `$aParte` il
 * riscaldamento si paga a parte, con il conto dato (`'bcc'`, `null` per nessun conto suo, o l'id di un altro conto).
 *
 * @return array<string, mixed>
 */
function b6lScenario($test, bool $aParte = true, string|int|null $conto = 'bcc'): array
{
    $s = lttScenario($test);
    $s['cassa']->contoCorrente()->update(['istituto' => 'Intesa Sanpaolo']);
    $s['g2'] = lttSecondaGestione($test, $s);
    $s['cassa_bcc'] = Cassa::create(['condominio_id' => $s['c']->id, 'conto_contabile_id' => $s['cassa']->conto_contabile_id, 'nome' => 'Conto riscaldamento',
        'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);
    $s['conto_bcc'] = $s['cassa_bcc']->contoCorrente()->create(['iban' => B6L_IBAN_BCC, 'intestatario' => 'Condominio di prova', 'istituto' => 'BCC']);
    if ($aParte) {
        $s['g2']->update(['portale_a_parte' => true, 'portale_conto_corrente_id' => $conto === 'bcc' ? $s['conto_bcc']->id : $conto]);
    }
    b6lDimentica($s);

    return $s;
}

/** La lettura delle gestioni a parte è una per richiesta: dopo un cambio scritto dalla prova, si rilegge. */
function b6lDimentica(array $s): void
{
    request()->attributes->remove('portale.gestioni_a_parte.' . $s['c']->id);
}

/** Il testo della lettera di una riga del registro, senza tag e con gli spazi ridotti a uno. */
function b6lTesto(array $s, RegistroInvio $riga): string
{
    $e = app(EmissioneLettere::class);
    $html = View::make('pdf.gestionale.lettera', $e->datiDellaVista($s['c'], [$e->voceDallaRiga($riga)]))->render();

    return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

it('il sollecito di Ugo con il riscaldamento a parte: il blocco del riscaldamento con il suo totale e il suo IBAN, le altre rate sull\'IBAN scelto, il totale di tutte le righe', function () {
    $s = b6lScenario($this);
    $this->actingAs($this->user)->post(lttRotta($s, 'stampa'), lttScelte($s, ['persone' => [$s['persone']['ugo']->id]]))->assertOk();

    $riga = lttRighe($s, 'ugo')->sole();
    $dati = $riga->dati;
    expect($dati['totale'])->toBe(24000)
        ->and($dati['totale_altre'])->toBe(18000)
        ->and($dati['banca'])->toBe('Intesa Sanpaolo')
        ->and($dati['a_parte'])->toBe([['gestione_id' => $s['g2']->id, 'nome' => 'Riscaldamento 2026', 'totale' => 6000, 'iban' => B6L_IBAN_BCC,
            'intestatario' => 'Condominio di prova', 'banca' => 'BCC']])
        // Solo la riga del riscaldamento ha la gestione a parte; le altre sono quelle di prima. Nel registro le righe restano in ordine di scadenza (la rata
        // del riscaldamento del 10/02 fra la 2 e la 3): i blocchi li fa la lettera.
        ->and(collect($dati['righe'])->map(fn ($r) => [$r['piano'], $r['a_parte'] ?? null])->all())->toBe([
            ['Preventivo 2026', null], ['Preventivo 2026', null], ['Riscaldamento 2026', $s['g2']->id], ['Preventivo 2026', null],
        ])
        // `[totale]` è il totale della lettera, tutte e due le parti: «risultano da versare € 240,00».
        ->and($dati['testo'])->toContain('risultano da versare € 240,00.');

    $testo = b6lTesto($s, $riga);
    expect($testo)->toContain('Da versare con un bonifico € 180,00')
        ->and($testo)->toContain('Riscaldamento 2026: si paga a parte, con un bonifico suo')
        ->and($testo)->toContain('Da versare con il bonifico a parte € 60,00')
        ->and($testo)->toContain('Totale € 240,00')
        ->and($testo)->toContain('Per i bonifici')
        ->and($testo)->toContain('€ 180,00 sull\'IBAN ' . B6L_IBAN_PALAZZO . ' (Intesa Sanpaolo), intestato a Condominio di prova')
        ->and($testo)->toContain('Riscaldamento 2026: € 60,00 sull\'IBAN ' . B6L_IBAN_BCC . ' (BCC), intestato a Condominio di prova')
        ->and($testo)->not->toContain('Per il bonifico ')
        // Le rate dell'ordinaria prima, poi il blocco del riscaldamento, anche se la sua rata scade fra la 2 e la 3.
        ->and(mb_strpos($testo, 'Rata 3'))->toBeLessThan(mb_strpos($testo, 'Riscaldamento 2026: si paga a parte'));
});

it('l\'anteprima dello studio dice il blocco a parte di ogni persona e il conto della gestione; senza gestioni a parte non dice niente', function () {
    $s = b6lScenario($this);
    $a = $this->actingAs($this->user)->postJson(lttRotta($s, 'anteprima'), lttScelte($s))->assertOk()->json();
    $persone = collect($a['persone'])->keyBy('nome');
    expect($persone['Ugo'])->toMatchArray(['totale' => 24000, 'a_parte' => [['nome' => 'Riscaldamento 2026', 'totale' => 6000]]])
        ->and($persone['Bice'])->toMatchArray(['totale' => 12000, 'a_parte' => [['nome' => 'Riscaldamento 2026', 'totale' => 4000]]])
        ->and($a['gestioni_a_parte'])->toBe([['nome' => 'Riscaldamento 2026', 'iban' => B6L_IBAN_BCC, 'banca' => 'BCC']]);

    $s['g2']->update(['portale_a_parte' => false]);
    $a = $this->actingAs($this->user)->postJson(lttRotta($s, 'anteprima'), lttScelte($s))->assertOk()->json();
    expect(collect($a['persone'])->pluck('a_parte', 'nome')->all())->toBe(['Bice' => [], 'Ugo' => []])
        ->and($a['gestioni_a_parte'])->toBe([]);
});

it('la lettera della sola gestione a parte (scelta nell\'elenco): un blocco solo, il totale una volta, il riquadro con il solo IBAN della gestione', function () {
    $s = b6lScenario($this);
    $this->actingAs($this->user)->post(lttRotta($s, 'stampa'), lttScelte($s, ['persone' => [$s['persone']['ugo']->id], 'gestione_id' => $s['g2']->id]))->assertOk();

    $riga = lttRighe($s, 'ugo')->sole();
    expect([$riga->dati['totale'], $riga->dati['totale_altre']])->toBe([6000, 0]);
    $testo = b6lTesto($s, $riga);
    expect($testo)->toContain('Riscaldamento 2026: si paga a parte, con un bonifico suo')
        ->and($testo)->not->toContain('Da versare con')
        ->and($testo)->toContain('Totale € 60,00')
        ->and($testo)->toContain('Per il bonifico Riscaldamento 2026: € 60,00 sull\'IBAN ' . B6L_IBAN_BCC . ' (BCC)')
        ->and($testo)->not->toContain(B6L_IBAN_PALAZZO);
});

it('la gestione a parte senza un conto suo resta un blocco a sé, con il suo totale, sull\'IBAN scelto nella finestra', function () {
    $s = b6lScenario($this, conto: null);
    $this->actingAs($this->user)->post(lttRotta($s, 'stampa'), lttScelte($s, ['persone' => [$s['persone']['ugo']->id]]))->assertOk();

    $riga = lttRighe($s, 'ugo')->sole();
    expect($riga->dati['a_parte'][0])->toMatchArray(['nome' => 'Riscaldamento 2026', 'totale' => 6000, 'iban' => null, 'banca' => null]);
    $testo = b6lTesto($s, $riga);
    expect($testo)->toContain('€ 180,00 sull\'IBAN ' . B6L_IBAN_PALAZZO . ' (Intesa Sanpaolo), intestato a Condominio di prova')
        ->and($testo)->toContain('Riscaldamento 2026: € 60,00 sull\'IBAN ' . B6L_IBAN_PALAZZO . ' (Intesa Sanpaolo), intestato a Condominio di prova, con un bonifico a parte')
        ->and($testo)->not->toContain(B6L_IBAN_BCC);
});

it('lente sicurezza: il conto di una cassa di un altro condominio scelto sulla gestione non finisce nella lettera; il blocco va sull\'IBAN scelto', function () {
    $altro = \App\Models\Condominio::factory()->create(['nome' => 'Via Po']);
    $bancaAltrui = \App\Models\Gestionale\ContoContabile::create(['condominio_id' => $altro->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo',
        'ruolo' => 'banca', 'categoria' => 'liquidita']);
    $cassaAltrui = Cassa::create(['condominio_id' => $altro->id, 'nome' => 'Banca di via Po', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0,
        'conto_contabile_id' => $bancaAltrui->id]);
    $contoAltrui = $cassaAltrui->contoCorrente()->create(['iban' => 'IT99Z0000000000000000099999', 'intestatario' => 'Condominio Via Po', 'istituto' => 'Banca di via Po']);
    $s = b6lScenario($this, conto: $contoAltrui->id);
    $this->actingAs($this->user)->post(lttRotta($s, 'stampa'), lttScelte($s, ['persone' => [$s['persone']['ugo']->id]]))->assertOk();

    $riga = lttRighe($s, 'ugo')->sole();
    expect($riga->dati['a_parte'][0]['iban'])->toBeNull();
    $testo = b6lTesto($s, $riga);
    expect($testo)->not->toContain('IT99Z0000000000000000099999')
        ->and($testo)->not->toContain('Banca di via Po')
        ->and($testo)->toContain('Riscaldamento 2026: € 60,00 sull\'IBAN ' . B6L_IBAN_PALAZZO);
});

it('la cassa della gestione a parte disattivata dopo averla scelta: il blocco resta a sé, sull\'IBAN scelto nella finestra, e la BCC non compare', function () {
    $s = b6lScenario($this);
    // Lo studio chiude il conto del riscaldamento e disattiva la cassa: la scelta sulla gestione resta, ma il conto non va più bene.
    $s['cassa_bcc']->update(['attiva' => false]);
    b6lDimentica($s);
    $this->actingAs($this->user)->post(lttRotta($s, 'stampa'), lttScelte($s, ['persone' => [$s['persone']['ugo']->id]]))->assertOk();

    $riga = lttRighe($s, 'ugo')->sole();
    expect($riga->dati['a_parte'][0])->toMatchArray(['nome' => 'Riscaldamento 2026', 'totale' => 6000, 'iban' => null, 'banca' => null]);
    $testo = b6lTesto($s, $riga);
    expect($testo)->toContain('Riscaldamento 2026: € 60,00 sull\'IBAN ' . B6L_IBAN_PALAZZO)
        ->and($testo)->not->toContain(B6L_IBAN_BCC);
});

it('il registro tiene i blocchi: tolto «Si paga a parte», la lettera di prima si rifà uguale dal registro; la lettera nuova è quella di sempre', function () {
    $s = b6lScenario($this);
    $this->actingAs($this->user)->post(lttRotta($s, 'stampa'), lttScelte($s, ['persone' => [$s['persone']['ugo']->id]]))->assertOk();
    $prima = lttRighe($s, 'ugo')->sole();
    $testoDiAllora = b6lTesto($s, $prima);

    $s['g2']->update(['portale_a_parte' => false, 'portale_conto_corrente_id' => null]);
    b6lDimentica($s);
    expect(b6lTesto($s, $prima->fresh()))->toBe($testoDiAllora);

    $this->travelTo('2026-03-21 10:00:00');
    $this->actingAs($this->user)->post(lttRotta($s, 'stampa'), lttScelte($s, ['persone' => [$s['persone']['ugo']->id]]))->assertOk();
    $nuova = lttRighe($s, 'ugo')->last();
    expect($nuova->dati)->not->toHaveKey('a_parte')
        ->and($nuova->dati)->not->toHaveKey('totale_altre')
        ->and($nuova->dati)->not->toHaveKey('banca')
        ->and(collect($nuova->dati['righe'])->every(fn ($r) => ! array_key_exists('a_parte', $r)))->toBeTrue();
    $testo = b6lTesto($s, $nuova);
    expect($testo)->toContain('Per il bonifico IBAN ' . B6L_IBAN_PALAZZO . ', intestato a Condominio di prova')
        ->and($testo)->not->toContain('si paga a parte')
        ->and($testo)->not->toContain('Per i bonifici');
});

it('«PEC e carta»: la copia su carta della PEC ha gli stessi blocchi a parte, lo stesso totale delle altre righe e la stessa banca', function () {
    \LetterePec::conLaCasella();
    // L'utente della PEC ha l'email dello studio delle prove: quello di serie la lascia.
    $this->user->update(['email' => 'altro@prova.it']);
    $this->user = \LetterePec::utente();
    $s = \LetterePec::scenario($this);
    $s['cassa']->contoCorrente()->update(['istituto' => 'Intesa Sanpaolo']);
    $g2 = lttSecondaGestione($this, $s);
    $cassaBcc = Cassa::create(['condominio_id' => $s['c']->id, 'conto_contabile_id' => $s['cassa']->conto_contabile_id, 'nome' => 'Conto riscaldamento',
        'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);
    $contoBcc = $cassaBcc->contoCorrente()->create(['iban' => B6L_IBAN_BCC, 'intestatario' => 'Condominio di prova', 'istituto' => 'BCC']);
    $g2->update(['portale_a_parte' => true, 'portale_conto_corrente_id' => $contoBcc->id]);
    b6lDimentica($s);
    $ugo = $s['persone']['ugo']->id;
    $scelte = lttScelte($s, ['tipo' => 'diffida', 'testo' => 'Il testo della diffida dello studio, [nome], [totale].', 'persone' => [$ugo],
        'canali' => [$ugo => 'pec_e_carta'], 'viste' => [$ugo]]);

    $this->actingAs($this->user)->postJson(lttRotta($s, 'pec'), $scelte)->assertOk()->assertJsonPath('partite', 1);
    $this->actingAs($this->user)->post(lttRotta($s, 'stampa'), $scelte)->assertOk();

    $righe = lttRighe($s, 'ugo');
    expect($righe->pluck('canale')->all())->toBe(['pec', 'stampa'])
        ->and($righe->pluck('dati.lettera')->unique())->toHaveCount(1)
        ->and($righe[1]->dati['a_parte'])->toBe($righe[0]->dati['a_parte'])
        ->and($righe[1]->dati['a_parte'][0]['iban'])->toBe(B6L_IBAN_BCC)
        ->and($righe[1]->dati['totale_altre'])->toBe(18000)
        ->and($righe[1]->dati['banca'])->toBe('Intesa Sanpaolo');
});
