<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La parte della coppia che viene da spese di una sola unità, dopo la revisione: le cifre che il consuntivo per persona toglie dalle coppie.
 *
 * Il caso è quello di `SceltaNelPassaggioTest`: U2 di Gialli fino al 28/02/2026 e di Bianchi dal 01/03/2026; la fattura del citofono di € 300,00 sulla
 * sola U2; il piano da fatture «Spese Interno 5» (rata 1 emessa il 10/07, rata 2 in bozza al 15/09); il «Preventivo 2026» con quattro rate da
 * € 1.200,00 (U2 il 30 %, € 300,00 a rata, 15/01–15/04), la rata 1 emessa; la vendita di U2 a Rossi dal 01/10/2026.
 *
 * Le cifre, rifatte a mano:
 *
 * - l'ordinaria di Rossi sull'anno: € 1.200,00 × 92 / 365 = 30246,6 → € 302,47; con le rate 2 e 3 del preventivo spostate dopo il rogito le due bozze
 *   (€ 600,00) passano a lui, e la parte ordinaria della coppia è € 302,47 − € 600,00 = −€ 297,53;
 * - la parte personale (la fattura con il periodo 01/03–31/12 scritto, o «per giorni»): € 300,00 × 92 / 306 = 9019,6 → € 90,20;
 * - la coppia di Rossi: −€ 297,53 + € 90,20 = −€ 207,33, e il consuntivo deve togliere tutti i € 90,20: −€ 297,53;
 * - con la vendita dal 17/10 (76 giorni a Rossi) e la sola rata 2 spostata al 20/10, la parte di Rossi si legge sulla rata emessa e sulle bozze, ognuna
 *   arrotondata: € 300,00 × 76 / 365 = 6246,6 → € 62,47 e € 900,00 × 76 / 365 = 18739,7 → € 187,40, in tutto € 249,87, meno la bozza di € 300,00 che
 *   passa = −€ 50,13; a mano € 90,20 a Rossi; la coppia € 40,07, e il consuntivo toglie € 90,20 (non € 40,07): −€ 50,13. (Con 92 giorni: € 75,62 +
 *   € 226,85 = € 302,47, come sopra.)
 *
 * Presidia anche: la successione che conserva la parte personale di ogni erede; l'estinzione dell'usufrutto con le tre scelte; il passaggio
 * registrato prima che il registro conservasse la parte personale, che il consuntivo segna da controllare a mano; l'avviso dopo la modifica della
 * fattura che toglie una scelta già in una coppia.
 */

use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Subentro;
use App\Models\User;
use App\Services\Subentro\SpeseAssegnateNelPassaggio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__ . '/../Riparto/ConsuntivoPerPersonaPosizioneScenario.php';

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

/**
 * Il caso, con la rata 1 del piano da fatture emessa; con `$dichiarata` la fattura ha il periodo 01/03–31/12 scritto e nessuna scelta nel piano; con
 * `$preventivo` anche la rata 1 del «Preventivo 2026» emessa.
 */
function k3cScenario($test, bool $dichiarata = false, bool $preventivo = true): array
{
    $s = cpcViaVerdi($test);
    $gialli = \App\Models\Anagrafica::forceCreate(['nome' => 'Gialli', 'email' => 'gialli-k3c@test.it', 'indirizzo' => 'Via Verdi 1', 'codice_fiscale' => 'K3CGIALLI0000001']);
    $gialli->condomini()->syncWithoutDetaching([$s['c']->id]);
    DB::table('anagrafica_immobile')->where('id', $s['righe']['Bianchi'])->update(['data_inizio' => '2026-03-01']);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $gialli->id, 'immobile_id' => $s['unita']['U2']->id, 'tipologia' => 'proprietario', 'quota' => 100,
        'attivo' => true, 'data_inizio' => '2020-01-01', 'data_fine' => '2026-02-28', 'created_at' => now(), 'updated_at' => now()]);
    $s['persone']['Gialli'] = $gialli;
    $test->travelTo('2026-07-10 10:00:00');
    $s['riga'] = cpcSpesaPersonale($s, 'U2', 30000, '2025-11-15');
    $s['fattura'] = (int) DB::table('righe_fattura')->where('id', $s['riga'])->value('fattura_passiva_id');
    DB::table('fatture_passive')->where('id', $s['fattura'])->update(['is_pregresso' => false]
        + ($dichiarata ? ['data_documento' => '2026-03-15', 'competenza_dal' => '2026-03-01', 'competenza_al' => '2026-12-31'] : []));
    $test->actingAs($test->user)->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e']]), [
        'tipo' => 'straordinario', 'gestione_id' => $s['g']->id, 'nome' => 'Spese Interno 5', 'metodo_distribuzione' => 'prima_rata', 'numero_rate' => 2,
        'giorno_scadenza' => 15, 'data_prima_scadenza' => '2026-08-15', 'genera_subito' => 1,
        'fatture_config' => [['id' => $s['fattura'], 'importo' => '300,00']],
        'tipo_autorizzazione' => 'delibera', 'motivazione_autorizzazione' => 'Delibera di prova', 'data_delibera_assemblea' => '2026-07-08',
        'accetta_destinatari' => 1, 'nota_destinatari' => 'Il citofono di U2, letto il pannello',
        'scelte_spese' => $dichiarata ? [] : [['riga_fattura_id' => $s['riga'], 'scelta' => 'persona', 'anagrafica_id' => $s['persone']['Bianchi']->id]],
    ])->assertSessionHasNoErrors()->assertRedirect();
    $s['pianoF'] = PianoRate::where('nome', 'Spese Interno 5')->where('condominio_id', $s['c']->id)->firstOrFail();
    k3cEmetti($test, $s, $s['pianoF'], [1]);
    if ($preventivo) {
        k3cEmetti($test, $s, $s['piano'], [1]);
    }

    return $s;
}

function k3cEmetti($test, array $s, PianoRate $piano, array $numeri): void
{
    $ids = DB::table('rate')->where('piano_rate_id', $piano->id)->whereIn('numero_rata', $numeri)->pluck('id')->all();
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $piano]), [
        'rate_ids' => $ids, 'data_emissione' => '2026-07-10', 'invia_notifiche' => false,
    ])->assertSessionHas('message.type', 'success');
}

/** Sposta le rate del preventivo (numero => giorno): una rata in bozza che scade dopo il rogito passa a chi entra. */
function k3cSposta(array $s, array $date): void
{
    foreach ($date as $numero => $giorno) {
        DB::table('rate')->where('piano_rate_id', $s['piano']->id)->where('numero_rata', $numero)->update(['data_scadenza' => $giorno]);
    }
}

function k3cVendita(array $s, ?array $spesa = null, array $extra = []): array
{
    return array_merge([
        'tipo' => 'vendita', 'riga_uscente_id' => $s['righe']['Bianchi'], 'anagrafica_entrante_id' => $s['persone']['Rossi']->id, 'decorrenza' => '2026-10-01',
        'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => true, 'copia_autentica_il' => '2026-10-03',
        'estremi_titolo' => 'atto', 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Rogito, letto il pannello',
    ], $spesa === null ? [] : ['spese_assegnate' => [['riga_fattura_id' => $s['riga']] + $spesa]], $extra);
}

function k3cRegistra($test, array $s, array $dati, string $quando = '2026-10-05 10:00:00'): Subentro
{
    $test->travelTo($quando);
    $test->actingAs($test->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['unita']['U2']]), $dati)->assertSessionHasNoErrors()->assertRedirect();

    return Subentro::where('immobile_id', $s['unita']['U2']->id)->latest('id')->firstOrFail();
}

/** La coppia del passaggio: persona => saldo. */
function k3cCoppia(array $s, Subentro $sub): array
{
    $nomi = collect($s['persone'])->mapWithKeys(fn ($p, $n) => [$p->id => $n])->all();

    return DB::table('saldi')->where('subentro_id', $sub->id)->orderBy('id')->get(['anagrafica_id', 'saldo_iniziale'])
        ->groupBy('anagrafica_id')->mapWithKeys(fn ($g, $aid) => [$nomi[(int) $aid] => (int) $g->sum('saldo_iniziale')])->all();
}

/** La parte personale conservata nel registro: persona che entra => importo. */
function k3cPersonali(array $s, Subentro $sub): array
{
    $nomi = collect($s['persone'])->mapWithKeys(fn ($p, $n) => [$p->id => $n])->all();

    return collect($sub->fresh()->registro['coppie_personali'] ?? [])->mapWithKeys(fn ($p) => [$nomi[(int) $p['anagrafica_entrante_id']] => (int) $p['importo']])->all();
}

it('la parte personale resta intera quando la parte ordinaria della coppia ha il segno opposto', function (bool $dichiarata, ?array $spesa) {
    $s = k3cScenario($this, $dichiarata);
    k3cSposta($s, [2 => '2026-10-10', 3 => '2026-10-15']);
    $sub = k3cRegistra($this, $s, k3cVendita($s, $spesa));

    expect(k3cCoppia($s, $sub))->toBe(['Bianchi' => 20733, 'Rossi' => -20733])
        ->and(k3cPersonali($s, $sub))->toBe(['Rossi' => 9020]);
    $c = cpcLeggi($this, $s);
    // Le coppie nel consuntivo, senza la parte personale: la sola parte ordinaria, −€ 297,53 a Rossi.
    expect(cpcDi($c, $s, 'Rossi', 'U2')['b']['coppie'])->toBe(-29753)
        ->and(cpcDi($c, $s, 'Bianchi', 'U2')['b']['coppie'])->toBe(29753);
})->with([
    'la fattura con il periodo scritto' => [true, null],
    'la spesa data nel piano, per giorni' => [false, ['scelta' => 'giorni']],
]);

it('la parte personale resta intera quando la coppia ha il suo segno ma è più piccola', function () {
    $s = k3cScenario($this);
    k3cSposta($s, [2 => '2026-10-20']);
    $sub = k3cRegistra($this, $s, k3cVendita($s, ['scelta' => 'a_mano', 'importo_uscente' => '209,80', 'importo_entrante' => '90,20', 'nota' => 'Accordo nel rogito'],
        ['decorrenza' => '2026-10-17']), '2026-10-18 10:00:00');

    // −€ 50,13 di ordinaria più € 90,20 a mano: € 40,07 a debito di Rossi.
    expect(k3cCoppia($s, $sub))->toBe(['Bianchi' => -4007, 'Rossi' => 4007])
        ->and(k3cPersonali($s, $sub))->toBe(['Rossi' => 9020]);
    $c = cpcLeggi($this, $s);
    expect(cpcDi($c, $s, 'Rossi', 'U2')['b']['coppie'])->toBe(-5013)
        ->and(cpcDi($c, $s, 'Bianchi', 'U2')['b']['coppie'])->toBe(5013);
});

it('la successione conserva la parte personale di ogni erede', function () {
    $s = k3cScenario($this, dichiarata: true);
    $this->travelTo('2026-10-05 10:00:00');
    $dati = ['tipo' => 'successione', 'riga_uscente_id' => $s['righe']['Bianchi'], 'decorrenza' => '2026-10-01', 'quota' => 100, 'tipologia' => 'proprietario',
        'eredi' => [['anagrafica_id' => $s['persone']['Rossi']->id, 'quota' => 60], ['anagrafica_id' => $s['persone']['Verdi']->id, 'quota' => 40]],
        'arretrato' => Subentro::ARRETRATO_AL_DEFUNTO, 'erede_di_riferimento' => $s['persone']['Rossi']->id, 'conguaglio' => Subentro::SCRIVI_IL_CONGUAGLIO,
        'copia_autentica' => false, 'estremi_titolo' => 'dichiarazione di successione', 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Dichiarazione di successione letta'];
    $sub = k3cRegistra($this, $s, $dati, '2026-10-05 10:00:00');

    // € 90,20 di parte personale degli eredi, per quota: € 54,12 a Rossi (60 %), € 36,08 a Verdi (40 %).
    expect(k3cPersonali($s, $sub))->toBe(['Rossi' => 5412, 'Verdi' => 3608]);
    $coppia = k3cCoppia($s, $sub);
    $c = cpcLeggi($this, $s);
    expect(cpcDi($c, $s, 'Rossi', 'U2')['b']['coppie'])->toBe($coppia['Rossi'] - 5412)
        ->and(cpcDi($c, $s, 'Verdi', 'U2')['b']['coppie'])->toBe($coppia['Verdi'] - 3608);
});

it('l\'estinzione dell\'usufrutto segue la scelta sulla spesa data nel piano', function (string $scelta, array $coppia, array $perRiga, int $saldoRossi) {
    $s = k3cScenario($this, preventivo: false);
    k3cRegistra($this, $s, k3cVendita($s, ['scelta' => 'giorni'], ['tipo' => 'usufrutto', 'sottotipo' => 'costituzione', 'ordinaria_dopo_atto' => 'usufruttuario',
        'tipologia' => 'usufruttuario', 'copia_autentica' => false]), '2026-10-05 10:00:00');
    $rigaUsu = (int) DB::table('anagrafica_immobile')->where('immobile_id', $s['unita']['U2']->id)->where('anagrafica_id', $s['persone']['Rossi']->id)
        ->where('tipologia', 'usufruttuario')->value('id');
    $dati = ['tipo' => 'usufrutto', 'sottotipo' => 'estinzione', 'riga_uscente_id' => $rigaUsu, 'decorrenza' => '2026-12-01',
        'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => false, 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Estinzione letta'];

    // Il riquadro: esce l'usufruttuario (Rossi, € 90,20 dalla costituzione), torna pieno il nudo (Bianchi); 61 giorni di Rossi, 31 di Bianchi.
    $this->travelTo('2026-12-05 10:00:00');
    $b = $this->actingAs($this->user)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s['c'], $s['unita']['U2']]), $dati)->assertOk()->json('spese_assegnate.0');
    expect([$b['uscente'], $b['entrante'], $b['parte']])->toBe(['Rossi', 'Bianchi', 9020])
        ->and($b['scelte']['giorni'])->toMatchArray(['uscente' => 5981, 'entrante' => 3039, 'giorni_uscente' => 61, 'giorni_entrante' => 31]);

    $est = k3cRegistra($this, $s, $dati + ['spese_assegnate' => [['riga_fattura_id' => $s['riga'], 'scelta' => $scelta]]], '2026-12-05 10:00:00');
    $nomi = collect($s['persone'])->mapWithKeys(fn ($p, $n) => [$p->id => $n])->all();
    $c = cpcLeggi($this, $s);
    $rossi = cpcDi($c, $s, 'Rossi', 'U2');
    expect(k3cCoppia($s, $est))->toBe($coppia)
        ->and(collect(SpeseAssegnateNelPassaggio::perRiga($s['riga']))->mapWithKeys(fn ($v, $aid) => [$nomi[(int) $aid] => $v])->all())->toBe($perRiga)
        ->and([$rossi['saldo'], $rossi['conguaglio'], $rossi['b']['coppie']])->toBe([$saldoRossi, 0, 0]);
})->with([
    'resta a Rossi' => ['resta', [], ['Bianchi' => 20980, 'Rossi' => 9020], 9020],
    'per giorni' => ['giorni', ['Rossi' => -3039, 'Bianchi' => 3039], ['Bianchi' => 24019, 'Rossi' => 5981], 5981],
    'passa a Bianchi' => ['passa', ['Rossi' => -9020, 'Bianchi' => 9020], ['Bianchi' => 30000], 0],
]);

it('un passaggio registrato senza la parte personale nel registro si controlla a mano nel consuntivo', function () {
    $s = k3cScenario($this, dichiarata: true);
    $sub = k3cRegistra($this, $s, k3cVendita($s));
    expect(k3cPersonali($s, $sub))->toBe(['Rossi' => 9020]);
    // Com'era il registro prima: senza la parte personale.
    $registro = $sub->registro;
    unset($registro['coppie_personali']);
    DB::table('subentri')->where('id', $sub->id)->update(['registro' => json_encode($registro)]);

    $c = cpcLeggi($this, $s);
    foreach (['Rossi', 'Bianchi'] as $chi) {
        $riga = cpcDi($c, $s, $chi, 'U2');
        expect($riga['non_disponibile'])->toBe('La parte della coppia che viene da spese di una sola unità non è nel registro di questo passaggio, registrato prima che il programma la conservasse: il conguaglio di queste persone su questa unità si controlla a mano.');
    }
});

it('un passaggio di oggi senza spese di una sola unità ha il registro con la parte personale vuota, e il consuntivo lo calcola', function () {
    $s = k3cScenario($this, dichiarata: true);
    DB::table('righe_riparto')->where('piano_rate_id', $s['pianoF']->id)->delete();
    DB::table('rate_quote')->whereIn('rata_id', DB::table('rate')->where('piano_rate_id', $s['pianoF']->id)->pluck('id'))->delete();
    DB::table('rate')->where('piano_rate_id', $s['pianoF']->id)->delete();
    DB::table('piani_rate')->where('id', $s['pianoF']->id)->delete();
    $sub = k3cRegistra($this, $s, k3cVendita($s));

    expect($sub->fresh()->registro)->toHaveKey('coppie_personali')
        ->and($sub->fresh()->registro['coppie_personali'])->toBe([])
        ->and(cpcDi(cpcLeggi($this, $s), $s, 'Rossi', 'U2')['non_disponibile'])->toBeNull();
});

it('la modifica della fattura che toglie una scelta già nella coppia lo dice, con la data del passaggio e il conguaglio che resta', function () {
    $s = k3cScenario($this);
    k3cRegistra($this, $s, k3cVendita($s, ['scelta' => 'giorni']));
    // Le emissioni del piano annullate e il piano in bozza: la fattura si può modificare, la coppia del passaggio resta nei saldi.
    DB::table('rate_quote')->whereIn('rata_id', DB::table('rate')->where('piano_rate_id', $s['pianoF']->id)->pluck('id'))->update(['scrittura_contabile_id' => null]);
    DB::table('piani_rate')->where('id', $s['pianoF']->id)->update(['stato' => 'bozza']);
    $f = \App\Models\Gestionale\FatturaPassiva::findOrFail($s['fattura']);
    $servizio = app(\App\Services\Gestionale\FatturaPassivaService::class);
    $dati = fn (string $importo) => [
        'gestione_id' => $s['g']->id, 'numero_documento' => $f->numero_documento, 'data_documento' => '2025-11-15', 'data_scadenza' => '2025-11-15',
        'modalita_pagamento' => 'bonifico', 'applica_ritenuta' => false, 'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => null],
        'righe' => [['descrizione' => 'Citofono', 'importo_imponibile' => $importo, 'aliquota_iva' => 0, 'conto_id' => null, 'immobile_id' => $s['unita']['U2']->id, 'is_sopravvenienza' => false]],
    ];

    // La riga com'era: la scelta torna, niente da dire.
    $servizio->aggiornaFattura($f, $dati('300'));
    expect($servizio->scelteDelPassaggioTolte())->toBe([]);

    // L'importo cambiato: la scelta va via, e il conguaglio di € 90,20 resta nei saldi.
    $servizio->aggiornaFattura($f->fresh(), $dati('320'));
    expect($servizio->scelteDelPassaggioTolte())->toBe([
        'Con la modifica la riga «Citofono» della fattura è cambiata: la scelta fatta nel passaggio del 01/10/2026 si toglie, e il conguaglio di € 90,20 fra Bianchi e Rossi resta com\'è.',
    ]);
});

it('le frasi del pannello dicono la scelta solo dove c\'è stata, la cifra chiesta nel piano e il conguaglio per nome', function () {
    $s = k3cScenario($this, preventivo: false);
    $this->travelTo('2026-10-05 10:00:00');
    $anteprima = fn (array $dati) => json_encode($this->actingAs($this->user)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s['c'], $s['unita']['U2']]), $dati)
        ->assertOk()->json(), JSON_UNESCAPED_UNICODE);

    // La successione non ha il riquadro: la spesa resta a chi l'aveva, senza «come hai scelto».
    $successione = $anteprima(['tipo' => 'successione', 'riga_uscente_id' => $s['righe']['Bianchi'], 'decorrenza' => '2026-10-01', 'quota' => 100, 'tipologia' => 'proprietario',
        'eredi' => [['anagrafica_id' => $s['persone']['Rossi']->id, 'quota' => 100]], 'arretrato' => 'eredi', 'erede_di_riferimento' => $s['persone']['Rossi']->id,
        'copia_autentica' => false, 'estremi_titolo' => 'dichiarazione di successione', 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Dichiarazione di successione letta']);
    expect($successione)->not->toContain('come hai scelto')
        ->and($successione)->toContain('— resta a Bianchi: in questo passaggio la spesa data nel piano resta a chi l\'aveva.');

    // La vendita «per giorni»: € 300,00 chiesti a Bianchi nel piano (€ 150,00 emessi, € 150,00 in bozza), e il conguaglio di € 90,20 detto per nome.
    $vendita = $anteprima(k3cVendita($s, ['scelta' => 'giorni']));
    expect($vendita)->toContain('Sulla gestione Ordinaria 2026: € 300,00 chiesti a Bianchi nel piano — ')
        ->and($vendita)->not->toContain('€ 300,00 emessi a Bianchi')
        ->and($vendita)->toContain('Conguaglio di questa spesa: € 90,20 a debito di Rossi, a credito di Bianchi.');

    // Con «resta» nel riquadro, la frase dice la scelta.
    expect($anteprima(k3cVendita($s, ['scelta' => 'resta'])))->toContain('— resta a Bianchi, come hai scelto in questo passaggio.');
});
