<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Una data che non è una data dà l'errore sul campo, non una pagina 500 (Coda 403, punto 2)
 *
 * Sei moduli riscrivevano la data in `Y-m-d` prima delle regole: con un testo («pippo») o un elenco, la riscrittura
 * lanciava un errore del server. Ora il valore che non si legge resta com'è e lo ferma la regola `date` del campo.
 *
 * Lo stesso vale per i testi che la richiesta mette in minuscolo, in maiuscolo o senza spazi prima delle regole (email,
 * PEC, codici, IBAN, dati catastali): mandati come elenco restano come sono, e l'errore sta sul campo.
 */

use App\Enums\Permission as Permesso;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Fornitore;
use App\Models\User;
use App\Services\Assemblee\DeliberaAMano;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Gestionale/Beta52TotaliScenari.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();

    $this->chi = User::factory()->create(['email_verified_at' => now()]);
    $this->chi->assignRole(Role::AMMINISTRATORE->value);
});

/** I sei moduli: ciascuno manda la propria richiesta con il campo della data al valore dato, e dice quale campo. */
function dataNonValidaModuli(): array
{
    return [
        'anagrafica nuova (data di nascita)' => [fn ($t, $v) => $t->post(route('admin.anagrafiche.store'), ['data_nascita' => $v]), 'data_nascita'],
        'anagrafica nuova (scadenza del documento)' => [fn ($t, $v) => $t->post(route('admin.anagrafiche.store'), ['scadenza_documento' => $v]), 'scadenza_documento'],
        'anagrafica in modifica (data di nascita)' => [fn ($t, $v) => $t->put(route('admin.anagrafiche.update', Anagrafica::factory()->create(['user_id' => null])), ['data_nascita' => $v]), 'data_nascita'],
        'anagrafica in modifica (scadenza del documento)' => [fn ($t, $v) => $t->put(route('admin.anagrafiche.update', Anagrafica::factory()->create(['user_id' => null])), ['scadenza_documento' => $v]), 'scadenza_documento'],
        'i propri dati dal portale' => [fn ($t, $v) => $t->actingAs(User::factory()->create(['email_verified_at' => now()]))->post(route('user.anagrafiche.store'), ['data_nascita' => $v]), 'data_nascita'],
        'titolarità di un\'unità (dal)' => [fn ($t, $v) => dataNonValidaTitolarita($t, ['data_inizio' => $v]), 'data_inizio'],
        'titolarità di un\'unità (al)' => [fn ($t, $v) => dataNonValidaTitolarita($t, ['data_inizio' => '2026-01-01', 'data_fine' => $v]), 'data_fine'],
        'associazione di un soggetto (dal)' => [fn ($t, $v) => dataNonValidaAssociazione($t, ['data_inizio' => $v]), 'data_inizio'],
        'fornitore nuovo' => [fn ($t, $v) => $t->post(route('admin.fornitori.store'), ['data_iscrizione_cciaa' => $v]), 'data_iscrizione_cciaa'],
        'fornitore in modifica' => [fn ($t, $v) => $t->put(route('admin.fornitori.update', Fornitore::create(['ragione_sociale' => 'Idraulica Rossi', 'stato' => 'attivo', 'giorni_scadenza' => 30,
            'modalita_pagamento_default' => 'bonifico', 'soggetto_ritenuta' => false, 'perc_imponibile_ritenuta' => 100])), ['data_iscrizione_cciaa' => $v]), 'data_iscrizione_cciaa'],
    ];
}

function dataNonValidaTitolarita($t, array $campi)
{
    $s = b52tCondominio();
    b52tUnita($s, 'A', 'ugo', $s['tabella'], 1000.0);
    $unita = $s['unita']['A'];
    $riga = DB::table('anagrafica_immobile')->where('immobile_id', $unita->id)->value('id');

    return $t->put(route('admin.gestionale.immobili.anagrafiche.update', [$s['c'], $unita, $riga]), ['anagrafica_id' => $s['persone']['ugo']->id,
        'tipologia' => 'proprietario', 'quota' => 100, ...$campi]);
}

function dataNonValidaAssociazione($t, array $campi)
{
    $s = b52tCondominio();
    b52tUnita($s, 'A', 'ugo', $s['tabella'], 1000.0);

    return $t->post(route('admin.gestionale.immobili.anagrafiche.store', [$s['c'], $s['unita']['A']]), ['anagrafica_id' => $s['persone']['ugo']->id,
        'tipologia' => 'inquilino', 'quota' => 100, ...$campi]);
}

dataset('moduli con una data', fn () => dataNonValidaModuli());

dataset('valori che non sono date', [
    'un testo' => ['pippo'],
    'un elenco' => [['x']],
]);

test('un valore che non è una data dà l\'errore sul campo', function (Closure $manda, string $campo, mixed $valore) {
    $this->actingAs($this->chi);
    $this->from('/prima');

    $manda($this, $valore)->assertRedirect('/prima')->assertSessionHasErrors([$campo]);
})->with('moduli con una data')->with('valori che non sono date');

test('una data scritta bene continua a essere riscritta in anno-mese-giorno', function () {
    $this->actingAs($this->chi)->from('/prima')
        ->post(route('admin.anagrafiche.store'), ['nome' => 'Mario Rossi', 'indirizzo' => 'Via Roma 1', 'condomini' => [], 'data_nascita' => '1980-05-07T10:00:00.000Z'])
        ->assertSessionHasNoErrors();

    expect(Anagrafica::where('nome', 'Mario Rossi')->value('data_nascita'))->toBe('1980-05-07');
});

// Il browser manda il giorno scelto sul calendario come istante in UTC: il giorno si legge nel fuso dello studio, non in UTC.

test('un istante con l\'orario si legge nel giorno dello studio; un giorno senza orario resta com\'è', function (string $mandato, string $giorno) {
    $this->actingAs($this->chi)->from('/prima')
        ->post(route('admin.anagrafiche.store'), ['nome' => 'Mario Rossi', 'indirizzo' => 'Via Roma 1', 'condomini' => [], 'data_nascita' => $mandato])
        ->assertSessionHasNoErrors();

    expect(Anagrafica::where('nome', 'Mario Rossi')->value('data_nascita'))->toBe($giorno);
})->with([
    'd\'estate, la mezzanotte di Roma è alle 22:00 UTC' => ['1980-05-06T22:00:00.000Z', '1980-05-07'],
    'd\'inverno, dopo mezzanotte a Roma' => ['1980-01-06T23:30:00.000Z', '1980-01-07'],
    'con il fuso scritto' => ['1980-05-07T00:30:00+02:00', '1980-05-07'],
    'con l\'orario senza fuso, è l\'ora di Roma' => ['1980-05-06T23:30:00', '1980-05-06'],
    'senza orario' => ['1980-05-07', '1980-05-07'],
]);

// Un elenco al posto di un testo: i moduli che riscrivono il testo prima delle regole.

/** Il modulo dei fornitori in modifica, di un fornitore nuovo di zecca. */
function elencoFornitore(): Fornitore
{
    return Fornitore::create(['ragione_sociale' => 'Idraulica Bianchi '.uniqid(), 'stato' => 'attivo', 'giorni_scadenza' => 30,
        'modalita_pagamento_default' => 'bonifico', 'soggetto_ritenuta' => false, 'perc_imponibile_ritenuta' => 100]);
}

/** L'unità nuova o in modifica. */
function elencoImmobile($t, string $campo, bool $modifica)
{
    $s = b52tCondominio();
    b52tUnita($s, 'A', 'ugo', $s['tabella'], 1000.0);

    return $modifica
        ? $t->put(route('admin.gestionale.immobili.update', [$s['c'], $s['unita']['A']]), [$campo => ['x']])
        : $t->post(route('admin.gestionale.immobili.store', $s['c']), [$campo => ['x']]);
}

function elencoModuli(): array
{
    $moduli = [];
    foreach (['email', 'email_secondaria', 'pec'] as $campo) {
        $moduli["anagrafica nuova ({$campo})"] = [fn ($t) => $t->post(route('admin.anagrafiche.store'), [$campo => ['a@b.it']]), $campo];
        $moduli["anagrafica in modifica ({$campo})"] = [fn ($t) => $t->put(route('admin.anagrafiche.update', Anagrafica::factory()->create(['user_id' => null])), [$campo => ['a@b.it']]), $campo];
        $moduli["i propri dati dal portale ({$campo})"] = [fn ($t) => $t->actingAs(User::factory()->create(['email_verified_at' => now()]))->post(route('user.anagrafiche.store'), [$campo => ['a@b.it']]), $campo];
    }
    $moduli['utente nuovo (email)'] = [fn ($t) => $t->post(route('utenti.store'), ['email' => ['a@b.it']]), 'email'];
    foreach (['email', 'pec', 'iban_principale', 'codice_tributo', 'partita_iva', 'codice_fiscale', 'provincia'] as $campo) {
        $moduli["fornitore nuovo ({$campo})"] = [fn ($t) => $t->post(route('admin.fornitori.store'), [$campo => ['x']]), $campo];
        $moduli["fornitore in modifica ({$campo})"] = [fn ($t) => $t->put(route('admin.fornitori.update', elencoFornitore()), [$campo => ['x']]), $campo];
    }
    foreach (['interno', 'codice_catasto', 'sezione_catasto', 'foglio_catasto', 'particella_catasto', 'subalterno_catasto'] as $campo) {
        $moduli["unità nuova ({$campo})"] = [fn ($t) => elencoImmobile($t, $campo, false), $campo];
        $moduli["unità in modifica ({$campo})"] = [fn ($t) => elencoImmobile($t, $campo, true), $campo];
    }
    $moduli['piano rate nuovo (delibera_id)'] = [function ($t) {
        $s = b52tCondominio();
        $e = \App\Models\Esercizio::factory()->create(['condominio_id' => $s['c']->id]);

        return $t->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $e]), ['delibera_id' => ['1']]);
    }, 'delibera_id'];
    $moduli['sblocco di un fondo (motivazione_override)'] = [function ($t) {
        foreach ([Permesso::VIEW_ASSEMBLEE, Permesso::MANAGE_ASSEMBLEE] as $p) {
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $p->value, 'guard_name' => 'web']);
            $t->chi->givePermissionTo($p->value);
        }
        $s = b52tCondominio();
        $d = DeliberaAMano::registra($s['c'], ['giorno' => '2026-01-10', 'testo' => 'Uso del fondo', 'esito' => 'approvata', 'numero_verbale' => '1'], null, $t->chi);

        return $t->post(route('admin.gestionale.casse.store', $s['c']), ['nome' => 'Fondo facciata', 'tipo' => 'fondo', 'sottotipo_fondo' => 'vincolato_lavori',
            'saldo_iniziale' => '0,00', 'is_override_assemblea' => true, 'motivazione_override' => ['x'], 'delibera_id' => $d->id]);
    }, 'motivazione_override'];

    return $moduli;
}

dataset('moduli con un testo riscritto', fn () => elencoModuli());

test('un elenco al posto di un testo dà l\'errore sul campo, non una pagina 500', function (Closure $manda, string $campo) {
    $this->actingAs($this->chi);
    $this->from('/prima');

    $manda($this)->assertRedirect('/prima')->assertSessionHasErrors([$campo]);
})->with('moduli con un testo riscritto');
