<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Le segnalazioni del portale (1.13.0-beta.5, tappa 12)
 *
 * Marta e Luigi nel Condominio Via Roma 12, Luigi anche in Via dei Pini 3; lo studio è «Studio Bianchi Amministrazioni».
 * - L'elenco ha «Le tue» (anche quelle indirizzate alla persona, B7) e «Del condominio», il filtro dello stato, la ricerca e i numeri.
 * - La segnalazione privata di un vicino non si vede mai: né nelle righe, né nei numeri, né con l'id nell'indirizzo. Il commento in attesa di un
 *   altro neanche. Il palazzo di un altro nell'indirizzo è un 404, anche per «Manda la segnalazione».
 * - «Com'è andata»: «Presa in carico» e «Chiusa» dalle colonne nuove (M4, decisione 1488), «Portata in assemblea» e «Deliberata» dal punto che ne
 *   parla, senza nota (1496). Sotto il commento di un condòmino nessuna scala (1487); il commento dello studio è «Lo studio».
 * - «Manda la segnalazione» scrive «Dove» (M1), l'urgenza (B4: sì è `urgente`, no è `media`) e chi la vede.
 * - Coda 1122 (decisione 1489): bloccata, il portale riceve i commenti chiusi, niente «Aggiungi foto» e niente «Modifica»; il server rifiuta anche le
 *   richieste scritte a mano. Lo studio può tutto.
 * - Chi ha il pannello e un'anagrafica vede nel portale solo ciò che vede un condòmino; a portale spento le pagine si aprono.
 */

use App\Enums\Assemblee\StatoAssemblea;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Assemblee\Assemblea;
use App\Models\Assemblee\Delibera;
use App\Models\Assemblee\OggettoDelPunto;
use App\Models\Assemblee\PuntoDellOrdineDelGiorno;
use App\Models\Commento;
use App\Models\Condominio;
use App\Models\Segnalazione;
use App\Models\User;
use App\Services\Documenti\ArchivioDocumenti;
use App\Settings\GeneralSettings;
use App\Settings\PrintSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/../Allegati/AllegatiScenario.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    Storage::fake(app(ArchivioDocumenti::class)->nomeDisco());
    $this->withoutVite();
    $stampe = app(PrintSettings::class);
    $stampe->studio_nome = 'Studio Bianchi Amministrazioni';
    $stampe->save();

    $this->roma = Condominio::factory()->create(['nome' => 'Condominio Via Roma 12']);
    $this->pini = Condominio::factory()->create(['nome' => 'Condominio Via dei Pini 3']);
    $this->marta = pseCondomino('marta@example.com', 'Marta Acciaioli', [$this->roma]);
    $this->luigi = pseCondomino('luigi@example.com', 'Luigi Verdi', [$this->roma, $this->pini]);
    $this->admin = User::factory()->create(['name' => 'Laura Studio', 'email' => 'laura@example.com', 'email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
});

function pseCondomino(string $email, string $nome, array $palazzi): User
{
    $user = User::factory()->create(['name' => $nome, 'email' => $email, 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    Anagrafica::create(['user_id' => $user->id, 'nome' => $nome, 'indirizzo' => 'Via Roma 12', 'email' => null])
        ->condomini()->attach(array_map(fn (Condominio $c) => $c->id, $palazzi));

    return $user->fresh();
}

function pseSegnalazione(User $autore, Condominio $palazzo, array $campi = []): Segnalazione
{
    $privata = (bool) ($campi['is_private'] ?? false);
    $s = Segnalazione::create($campi + [
        'subject' => 'Il portone non chiude', 'description' => 'Resta accostato anche dopo la spinta.', 'priority' => 'media', 'stato' => 'aperta',
        'condominio_id' => $palazzo->id, 'created_by' => $autore->id, 'is_private' => false, 'is_published' => true, 'is_approved' => true,
        'is_featured' => false, 'can_comment' => true, 'commenti_moderati' => false,
    ]);
    if ($privata && $autore->anagrafica !== null) {
        $s->anagrafiche()->attach($autore->anagrafica->id);
    }

    return $s->fresh();
}

/** Le prop dell'elenco; la pagina è `portale/segnalazioni/Elenco` (il file della pagina qui non si chiede). */
function pseElenco($test, User $user, array $query = []): array
{
    $pagina = $test->actingAs($user)->get(route('user.segnalazioni.index', $query))->assertOk()->viewData('page');
    expect($pagina['component'])->toBe('portale/segnalazioni/Elenco');

    return $pagina['props'];
}

/** Le prop della scheda, pagina `portale/segnalazioni/Segnalazione`. */
function pseScheda($test, User $user, Segnalazione $s): array
{
    $pagina = $test->actingAs($user)->get(route('user.segnalazioni.show', $s))->assertOk()->viewData('page');
    expect($pagina['component'])->toBe('portale/segnalazioni/Segnalazione');

    return $pagina['props'];
}

function pseCommento(Segnalazione $s, User $autore, string $corpo, string $stato = 'pubblicato'): Commento
{
    return Commento::create(['commentable_type' => $s->getMorphClass(), 'commentable_id' => $s->id, 'user_id' => $autore->id,
        'condominio_id' => $s->condominio_id, 'corpo' => $corpo, 'stato' => $stato]);
}

function pseManda(array $campi = []): array
{
    return $campi + ['titolo' => 'Luce delle scale spenta', 'descrizione' => 'Al secondo piano la luce non si accende da ieri sera.', 'dove' => 'scale',
        'urgente' => false, 'pubblica' => true];
}

test('l\'elenco: «Le tue» con quelle indirizzate alla persona (B7), «Del condominio», lo stato, la ricerca e i numeri', function () {
    pseSegnalazione($this->marta, $this->roma, ['subject' => 'Il portone non chiude', 'dove' => 'ingresso', 'priority' => 'alta']);
    pseSegnalazione($this->marta, $this->roma, ['subject' => 'Cancello rotto', 'stato' => 'chiusa']);
    $aMarta = pseSegnalazione($this->admin, $this->roma, ['subject' => 'La tua cantina', 'is_private' => true]);
    $aMarta->anagrafiche()->attach($this->marta->anagrafica->id);
    pseSegnalazione($this->luigi, $this->roma, ['subject' => 'Ascensore fermo', 'stato' => 'in lavorazione']);
    pseSegnalazione($this->luigi, $this->pini, ['subject' => 'Ai Pini']);

    $props = pseElenco($this, $this->marta);
    $righe = collect($props['segnalazioni']);

    // Tappa 14: la pagina si apre su «Tutte»; le caselle contano la linguetta scelta, con la ricerca.
    expect($props['filtri'])->toBe(['scheda' => 'tue', 'stato' => 'tutte', 'cerca' => '', 'ordine' => 'recenti'])
        ->and($props['palazzo'])->toBe('Condominio Via Roma 12')
        ->and($righe->pluck('titolo')->sort()->values()->all())->toBe(['Cancello rotto', 'Il portone non chiude', 'La tua cantina'])
        ->and($props['numeri'])->toBe(['tue' => 3, 'palazzo' => 1, 'tutte' => 3, 'aperte' => 2, 'in_lavorazione' => 0, 'risolte' => 1])
        ->and($righe->firstWhere('titolo', 'Il portone non chiude'))->toMatchArray(['stato' => 'aperta', 'priorita' => 'alta', 'dove' => 'ingresso',
            'autore' => null, 'mittente' => 'Marta Acciaioli', 'foto' => 0, 'commenti' => 0, 'intervento' => null])
        // Scritta dallo studio: il nome dello studio, mai chi ci lavora.
        ->and($righe->firstWhere('titolo', 'La tua cantina')['autore'])->toBe('Studio Bianchi Amministrazioni')
        ->and($props['nuova'])->toBe(['manda_url' => route('user.segnalazioni.store', ['condominio' => $this->roma->id]), 'palazzo' => 'Condominio Via Roma 12',
            'massimo_foto' => \App\Support\Allegati\RegoleAllegati::massimoPerElemento(), 'approvazione' => true])
        ->and($props['apri_la_nuova'])->toBeFalse()
        ->and($props['gia_scritta'])->toBeNull()
        ->and($props['conteggi'])->toBe(['assemblee' => 0, 'documenti' => 0]);

    $palazzo = pseElenco($this, $this->marta, ['scheda' => 'palazzo', 'stato' => 'tutte']);
    expect(collect($palazzo['segnalazioni'])->pluck('titolo')->all())->toBe(['Ascensore fermo'])
        ->and($palazzo['segnalazioni'][0])->toMatchArray(['stato' => 'in_lavorazione', 'autore' => 'Luigi Verdi', 'mittente' => 'Luigi Verdi'])
        ->and(collect(pseElenco($this, $this->marta, ['stato' => 'risolte'])['segnalazioni'])->pluck('titolo')->all())->toBe(['Cancello rotto'])
        ->and(pseElenco($this, $this->marta, ['stato' => 'tutte', 'cerca' => 'portone'])['numeri'])
        ->toBe(['tue' => 1, 'palazzo' => 0, 'tutte' => 1, 'aperte' => 1, 'in_lavorazione' => 0, 'risolte' => 0]);

    // «Nuova» della Casa: la stessa pagina, con la finestra già aperta.
    expect($this->actingAs($this->marta)->get(route('user.segnalazioni.create'))->assertOk()->viewData('page')['props']['apri_la_nuova'])->toBeTrue();
});

test('tappa 14: le caselle «Aperte», «In lavorazione», «Risolte»; «Più recenti» va per giorno della segnalazione, non dell\'ultima novità', function () {
    $this->travelTo(now()->setDate(2026, 11, 1)->setTime(9, 0));
    $prima = pseSegnalazione($this->marta, $this->roma, ['subject' => 'Prima: aperta']);
    $this->travelTo(now()->setDate(2026, 11, 5)->setTime(9, 0));
    $seconda = pseSegnalazione($this->marta, $this->roma, ['subject' => 'Seconda: in lavorazione']);
    $seconda->update(['stato' => 'in lavorazione']);
    $this->travelTo(now()->setDate(2026, 11, 10)->setTime(9, 0));
    $terza = pseSegnalazione($this->marta, $this->roma, ['subject' => 'Terza: risolta']);
    $terza->update(['stato' => 'chiusa']);
    // La prima si aggiorna per ultima: con «Più recenti» resta in fondo.
    $this->travelTo(now()->setDate(2026, 11, 20)->setTime(9, 0));
    $prima->update(['description' => 'Ancora accostato.']);
    $this->travelTo(now()->setDate(2026, 11, 25)->setTime(9, 0));

    $titoli = fn (array $query) => collect(pseElenco($this, $this->marta, $query)['segnalazioni'])->pluck('titolo')->all();
    expect($titoli([]))->toBe(['Terza: risolta', 'Seconda: in lavorazione', 'Prima: aperta'])
        ->and($titoli(['ordine' => 'vecchie']))->toBe(['Prima: aperta', 'Seconda: in lavorazione', 'Terza: risolta'])
        ->and($titoli(['stato' => 'aperte']))->toBe(['Prima: aperta'])
        ->and($titoli(['stato' => 'in_lavorazione']))->toBe(['Seconda: in lavorazione'])
        ->and($titoli(['stato' => 'risolte']))->toBe(['Terza: risolta'])
        ->and(pseElenco($this, $this->marta, ['stato' => 'in_lavorazione', 'ordine' => 'vecchie'])['filtri'])
        ->toBe(['scheda' => 'tue', 'stato' => 'in_lavorazione', 'cerca' => '', 'ordine' => 'vecchie'])
        // Uno stato o un ordine sconosciuti tornano a quelli di partenza.
        ->and(pseElenco($this, $this->marta, ['stato' => 'boh', 'ordine' => 'boh'])['filtri'])->toBe(['scheda' => 'tue', 'stato' => 'tutte', 'cerca' => '', 'ordine' => 'recenti']);
    $this->travelBack();
});

test('la segnalazione privata di Marta Luigi non la vede: né nelle righe, né nei numeri, né con l\'id nell\'indirizzo', function () {
    $privata = pseSegnalazione($this->marta, $this->roma, ['subject' => 'Muffa in bagno', 'is_private' => true]);
    pseSegnalazione($this->marta, $this->roma, ['subject' => 'Il portone non chiude']);

    foreach (['tue', 'palazzo'] as $scheda) {
        foreach (['tutte', 'aperte', 'in_lavorazione', 'risolte'] as $stato) {
            $props = pseElenco($this, $this->luigi, ['condominio' => $this->roma->id, 'scheda' => $scheda, 'stato' => $stato, 'cerca' => '']);
            expect(collect($props['segnalazioni'])->pluck('titolo')->contains('Muffa in bagno'))->toBeFalse("{$scheda} {$stato}")
                ->and($props['numeri']['tue'] + $props['numeri']['palazzo'])->toBe(1, "{$scheda} {$stato}");
        }
    }
    expect(pseElenco($this, $this->luigi, ['condominio' => $this->roma->id, 'scheda' => 'palazzo', 'cerca' => 'muffa'])['segnalazioni'])->toBe([]);
    $this->actingAs($this->luigi)->get(route('user.segnalazioni.show', $privata))->assertForbidden();

    // Marta la vede fra le sue, «solo lo studio».
    $marta = pseScheda($this, $this->marta, $privata);
    expect($marta['segnalazione'])->toMatchArray(['tua' => true, 'chi_la_vede' => 'studio'])
        ->and($marta['elenco_href'])->toBe(route('user.segnalazioni.index', ['condominio' => $this->roma->id]));
});

test('il commento in attesa di un vicino non si vede; il commento dello studio è «Lo studio»; nessuna scala sotto i commenti', function () {
    $s = pseSegnalazione($this->marta, $this->roma, ['subject' => 'Il portone non chiude', 'commenti_moderati' => true]);
    pseCommento($s, $this->admin, 'Abbiamo chiesto due preventivi.');
    pseCommento($s, $this->luigi, 'Confermo, anche ieri sera era aperto.');
    pseCommento($s, $this->luigi, 'Il mio numero è 333 1234567', 'in_attesa');

    $marta = pseScheda($this, $this->marta, $s)['segnalazione']['commenti'];
    $luigi = pseScheda($this, $this->luigi, $s)['segnalazione']['commenti'];

    expect(collect($marta['elenco'])->pluck('testo')->all())->toBe(['Abbiamo chiesto due preventivi.', 'Confermo, anche ieri sera era aperto.'])
        ->and($marta['elenco'][0])->toMatchArray(['dallo_studio' => true, 'autore' => null, 'scala' => null, 'tuo' => false])
        ->and($marta['elenco'][1])->toMatchArray(['dallo_studio' => false, 'autore' => 'Luigi Verdi', 'scala' => null, 'tuo' => false,
            'elimina_url' => null, 'modifica_url' => null])
        ->and($marta)->toMatchArray(['chiusi' => false, 'moderati' => true, 'manda_url' => route('user.segnalazioni.commenti.store', $s)])
        ->and(collect($luigi['elenco'])->pluck('testo')->all())->toBe(['Abbiamo chiesto due preventivi.', 'Confermo, anche ieri sera era aperto.', 'Il mio numero è 333 1234567'])
        ->and($luigi['elenco'][2])->toMatchArray(['tuo' => true, 'in_attesa' => true])
        ->and($luigi['elenco'][1]['elimina_url'])->toBe(route('user.commenti.destroy', $luigi['elenco'][1]['id']))
        ->and(pseElenco($this, $this->marta)['segnalazioni'][0]['commenti'])->toBe(2);
});

test('il palazzo di un altro nell\'indirizzo è un 404: l\'elenco, la nuova e «Manda la segnalazione»', function () {
    $this->actingAs($this->marta)->get(route('user.segnalazioni.index', ['condominio' => $this->pini->id]))->assertNotFound();
    $this->actingAs($this->marta)->get(route('user.segnalazioni.create', ['condominio' => $this->pini->id]))->assertNotFound();
    $this->actingAs($this->marta)->post(route('user.segnalazioni.store', ['condominio' => $this->pini->id]), pseManda())->assertNotFound();

    expect(Segnalazione::count())->toBe(0);
});

test('«Manda la segnalazione» scrive «Dove», l\'urgenza (B4) e chi la vede; la privata si collega alla persona', function () {
    $this->actingAs($this->luigi)->post(route('user.segnalazioni.store', ['condominio' => $this->pini->id]), pseManda([
        'urgente' => true, 'pubblica' => false, 'dove' => 'casa_mia', 'allegati' => [algFoto('macchia.jpg')],
    ]))->assertSessionHasNoErrors()->assertRedirect(route('user.segnalazioni.index', ['condominio' => $this->pini->id]));
    $this->actingAs($this->marta)->post(route('user.segnalazioni.store', ['condominio' => $this->roma->id]), pseManda(['titolo' => 'Citofono muto']))
        ->assertSessionHasNoErrors();

    $privata = Segnalazione::where('created_by', $this->luigi->id)->sole();
    $pubblica = Segnalazione::where('created_by', $this->marta->id)->sole();
    expect($privata)->toMatchArray(['subject' => 'Luce delle scale spenta', 'dove' => 'casa_mia', 'priority' => 'urgente', 'stato' => 'aperta',
        'condominio_id' => $this->pini->id, 'is_private' => 1, 'is_published' => 0, 'is_approved' => 0])
        ->and($privata->anagrafiche()->pluck('anagrafiche.id')->all())->toBe([$this->luigi->anagrafica->id])
        ->and($privata->allegati()->pluck('name')->all())->toBe(['macchia.jpg'])
        ->and($pubblica)->toMatchArray(['subject' => 'Citofono muto', 'dove' => 'scale', 'priority' => 'media', 'is_private' => 0])
        ->and($pubblica->anagrafiche()->count())->toBe(0);

    // In attesa dello studio Marta la vede fra le sue, «tutto il condominio dopo l'approvazione»; Luigi no.
    expect(pseScheda($this, $this->marta, $pubblica)['segnalazione']['chi_la_vede'])->toBe('palazzo_dopo')
        ->and(collect(pseElenco($this, $this->luigi, ['condominio' => $this->roma->id, 'scheda' => 'palazzo'])['segnalazioni']))->toBeEmpty();

    // «Dove» fuori dall'elenco, senza titolo o troppo lungo: rifiutata.
    $this->actingAs($this->marta)->post(route('user.segnalazioni.store', ['condominio' => $this->roma->id]), pseManda(['dove' => 'terrazzo']))
        ->assertSessionHasErrors('dove');
    $this->actingAs($this->marta)->post(route('user.segnalazioni.store', ['condominio' => $this->roma->id]), pseManda(['titolo' => '']))
        ->assertSessionHasErrors('titolo');
    $this->actingAs($this->marta)->post(route('user.segnalazioni.store', ['condominio' => $this->roma->id]), pseManda(['titolo' => str_repeat('a', 121)]))
        ->assertSessionHasErrors('titolo');
    expect(Segnalazione::count())->toBe(2);
});

test('«Com\'è andata»: segnalata, presa in carico e chiusa dalle colonne nuove (M4), portata in assemblea e deliberata dal punto', function () {
    $this->travelTo(now()->setDate(2026, 11, 3)->setTime(9, 0));
    $s = pseSegnalazione($this->marta, $this->roma, ['subject' => 'Il portone non chiude']);
    algAllegatoSalvato($s, $this->marta, 'portone.jpg');
    $this->travelTo(now()->setDate(2026, 11, 5)->setTime(9, 0));
    $s->update(['stato' => 'in lavorazione']);
    $this->travelTo(now()->setDate(2026, 11, 20)->setTime(9, 0));
    $assemblea = Assemblea::create(['condominio_id' => $this->roma->id, 'ambito' => 'condominio', 'tipo' => 'ordinaria', 'origine' => 'programma',
        'stato' => StatoAssemblea::CONVOCATA->value, 'data' => '2026-12-15', 'luogo' => 'Sala condominiale', 'modalita' => 'presenza']);
    $punto = PuntoDellOrdineDelGiorno::create(['assemblea_id' => $assemblea->id, 'numero' => 4, 'testo' => 'Riparazione del portone', 'materia' => 'lavori']);
    OggettoDelPunto::create(['punto_id' => $punto->id, 'oggetto_tipo' => 'segnalazione', 'oggetto_id' => $s->id, 'ruolo' => 'parla_di']);
    $this->travelTo(now()->setDate(2026, 11, 25)->setTime(9, 0));

    $props = pseScheda($this, $this->marta, $s);
    $strada = $props['segnalazione'];
    expect(collect($strada['tappe'])->map(fn ($t) => [$t['tipo'], $t['giorno'], $t['mese']])->all())->toBe([
        ['segnalata', '2026-11-03', 'nov'], ['presa_in_carico', '2026-11-05', 'nov'], ['portata_in_assemblea', '2026-11-20', 'nov'],
    ])
        ->and($strada['tappe'][0]['foto'])->toBe(1)
        ->and($strada['tappe'][2])->toMatchArray(['punto' => 4, 'assemblea' => null, 'esito' => null, 'nota' => null])
        ->and($strada['stato'])->toBe('in_lavorazione')
        ->and($strada['prossimo'])->toBe(['tipo' => 'assemblea', 'giorno' => '2026-12-15', 'ora' => null])
        ->and(pseElenco($this, $this->marta)['segnalazioni'][0])->toMatchArray(['aggiornata' => '2026-11-20', 'foto' => 1])
        ->and(pseElenco($this, $this->marta)['segnalazioni'][0]['ultima_tappa']['tipo'])->toBe('portata_in_assemblea')
        // Tappa 14: i passi del piede e «In assemblea, punto 4» vengono dalle stesse tappe.
        ->and(pseElenco($this, $this->marta)['segnalazioni'][0]['passi'])
        ->toBe(['presa_in_carico' => '2026-11-05', 'chiusa' => null, 'assemblea' => ['punto' => 4, 'esito' => null]]);

    // Deliberata e chiusa: la delibera senza nota (1496), «Chiusa» con il suo giorno; riaperta, i giorni si tolgono.
    $this->travelTo(now()->setDate(2026, 12, 16)->setTime(9, 0));
    $assemblea->update(['stato' => StatoAssemblea::CHIUSA->value]);
    Delibera::create(['condominio_id' => $this->roma->id, 'assemblea_id' => $assemblea->id, 'punto_id' => $punto->id, 'testo' => 'Riparazione approvata',
        'esito' => 'approvata', 'deliberata_il' => '2026-12-15']);
    $s->fresh()->update(['stato' => 'chiusa']);
    $chiusa = pseScheda($this, $this->marta, $s)['segnalazione'];
    expect(collect($chiusa['tappe'])->pluck('tipo')->all())->toBe(['segnalata', 'presa_in_carico', 'portata_in_assemblea', 'deliberata', 'chiusa'])
        ->and(collect($chiusa['tappe'])->firstWhere('tipo', 'deliberata'))->toMatchArray(['giorno' => '2026-12-15', 'punto' => 4, 'esito' => 'approvata', 'nota' => null])
        ->and(collect($chiusa['tappe'])->firstWhere('tipo', 'chiusa')['giorno'])->toBe('2026-12-16')
        ->and($chiusa['prossimo'])->toBeNull()
        ->and($s->fresh()->chiusa_il)->not->toBeNull()
        ->and(pseElenco($this, $this->marta)['segnalazioni'][0]['passi'])
        ->toBe(['presa_in_carico' => '2026-11-05', 'chiusa' => '2026-12-16', 'assemblea' => ['punto' => 4, 'esito' => 'approvata']]);

    $s->fresh()->update(['stato' => 'aperta']);
    expect($s->fresh()->only(['presa_in_carico_il', 'chiusa_il']))->toBe(['presa_in_carico_il' => null, 'chiusa_il' => null]);
    $this->travelBack();
});

test('decisione 1488: una segnalazione presa in carico o chiusa prima delle colonne nuove non ha quelle tappe', function () {
    $this->travelTo(now()->setDate(2026, 11, 3)->setTime(9, 0));
    $inLavorazione = pseSegnalazione($this->marta, $this->roma, ['subject' => 'Vecchia in lavorazione']);
    $chiusa = pseSegnalazione($this->marta, $this->roma, ['subject' => 'Vecchia chiusa']);
    $this->travelTo(now()->setDate(2026, 11, 10)->setTime(9, 0));
    // Come prima della migrazione: lo stato cambiato senza i giorni (il salvataggio diretto in tabella non passa dal modello).
    Segnalazione::query()->whereKey($inLavorazione->id)->update(['stato' => 'in lavorazione', 'updated_at' => now()]);
    Segnalazione::query()->whereKey($chiusa->id)->update(['stato' => 'chiusa', 'updated_at' => now()]);
    $this->travelTo(now()->setDate(2026, 11, 25)->setTime(9, 0));

    expect(collect(pseScheda($this, $this->marta, $inLavorazione)['segnalazione']['tappe'])->pluck('tipo')->all())->toBe(['segnalata'])
        ->and(pseScheda($this, $this->marta, $inLavorazione)['segnalazione']['stato'])->toBe('in_lavorazione')
        ->and(collect(pseScheda($this, $this->marta, $chiusa)['segnalazione']['tappe'])->pluck('tipo')->all())->toBe(['segnalata'])
        ->and(pseScheda($this, $this->marta, $chiusa)['segnalazione']['stato'])->toBe('chiusa')
        // Nell'elenco i passi sono fatti dallo stato, senza giorno.
        ->and(collect(pseElenco($this, $this->marta)['segnalazioni'])->pluck('passi')->all())
        ->toBe([['presa_in_carico' => null, 'chiusa' => null, 'assemblea' => null], ['presa_in_carico' => null, 'chiusa' => null, 'assemblea' => null]]);
    $this->travelBack();
});

test('un\'assemblea in preparazione o annullata non entra in «Com\'è andata»', function () {
    $s = pseSegnalazione($this->marta, $this->roma);
    foreach ([StatoAssemblea::IN_PREPARAZIONE, StatoAssemblea::ANNULLATA] as $n => $stato) {
        $a = Assemblea::create(['condominio_id' => $this->roma->id, 'ambito' => 'condominio', 'tipo' => 'ordinaria', 'origine' => 'programma',
            'stato' => $stato->value, 'data' => now()->addDays(20)->toDateString(), 'luogo' => 'Sala', 'modalita' => 'presenza']);
        $p = PuntoDellOrdineDelGiorno::create(['assemblea_id' => $a->id, 'numero' => $n + 1, 'testo' => 'Portone', 'materia' => 'lavori']);
        OggettoDelPunto::create(['punto_id' => $p->id, 'oggetto_tipo' => 'segnalazione', 'oggetto_id' => $s->id, 'ruolo' => 'parla_di']);
    }

    $strada = pseScheda($this, $this->marta, $s)['segnalazione'];
    expect(collect($strada['tappe'])->pluck('tipo')->all())->toBe(['segnalata'])->and($strada['prossimo'])->toBeNull();
});

test('Coda 1122: bloccata, il portale riceve i commenti chiusi, niente «Aggiungi foto» né «Modifica»; sbloccata tornano', function () {
    $this->marta->givePermissionTo(Permission::EDIT_OWN_SEGNALAZIONI->value);
    $s = pseSegnalazione($this->marta, $this->roma);
    $foto = algAllegatoSalvato($s, $this->marta, 'portone.jpg');
    pseCommento($s, $this->marta, 'È ancora aperto.');

    $aperta = pseScheda($this, $this->marta, $s)['segnalazione'];
    expect($aperta['commenti'])->toMatchArray(['chiusi' => false, 'manda_url' => route('user.segnalazioni.commenti.store', $s)])
        ->and($aperta['aggiungi_foto'])->toMatchArray(['carica_url' => route('user.segnalazioni.allegati.store', $s)])
        ->and($aperta['modifica_href'])->toBe(route('user.segnalazioni.edit', $s))
        ->and($aperta['foto'][0]['elimina_url'])->toBe(route('user.allegati.destroy', ['allegato' => $foto]));

    $s->forceFill(['is_locked' => true])->saveQuietly();
    $bloccata = pseScheda($this, $this->marta, $s)['segnalazione'];
    expect($bloccata['commenti'])->toMatchArray(['chiusi' => true, 'manda_url' => null])
        ->and($bloccata['commenti']['elenco'][0]['modifica_url'])->toBeNull()
        ->and($bloccata['aggiungi_foto'])->toBeNull()
        ->and($bloccata['modifica_href'])->toBeNull()
        ->and($bloccata['foto'][0]['elimina_url'])->toBeNull();

    $s->forceFill(['is_locked' => false])->saveQuietly();
    expect(pseScheda($this, $this->marta, $s)['segnalazione']['commenti']['chiusi'])->toBeFalse();
});

test('Coda 1122: le richieste scritte a mano su una bloccata si rifiutano; lo studio commenta e carica', function () {
    $this->marta->givePermissionTo(Permission::EDIT_OWN_SEGNALAZIONI->value);
    $s = pseSegnalazione($this->marta, $this->roma);
    $commento = pseCommento($s, $this->marta, 'È ancora aperto.');
    $foto = algAllegatoSalvato($s, $this->marta, 'portone.jpg');
    $s->forceFill(['is_locked' => true])->saveQuietly();

    $this->actingAs($this->marta)->post(route('user.segnalazioni.commenti.store', $s), ['corpo' => 'Novità?'])->assertForbidden();
    $this->actingAs($this->marta)->patch(route('user.commenti.update', $commento), ['corpo' => 'Cambiato'])->assertForbidden();
    $this->actingAs($this->marta)->post(route('user.segnalazioni.allegati.store', $s), ['allegati' => [algFoto()]])->assertForbidden();
    $this->actingAs($this->marta)->delete(route('user.allegati.destroy', ['allegato' => $foto]))->assertForbidden();
    $this->actingAs($this->marta)->put(route('user.segnalazioni.update', $s), ['subject' => 'Cambiato', 'description' => 'Testo', 'priority' => 'media',
        'stato' => 'aperta', 'condominio_id' => $this->roma->id])->assertForbidden();

    expect(Commento::where('commentable_id', $s->id)->pluck('corpo')->all())->toBe(['È ancora aperto.'])
        ->and($s->allegati()->count())->toBe(1)
        ->and($s->fresh()->subject)->toBe('Il portone non chiude');

    $this->actingAs($this->admin)->post(route('admin.segnalazioni.commenti.store', $s), ['corpo' => 'Passiamo domani.'])->assertSessionHasNoErrors();
    expect(Commento::where('commentable_id', $s->id)->count())->toBe(2);
});

test('chi ha il pannello e un\'anagrafica vede nel portale solo ciò che vede un condòmino; lo studio apre comunque la scheda', function () {
    Anagrafica::create(['user_id' => $this->admin->id, 'nome' => 'Laura Studio', 'indirizzo' => 'Via Roma 12'])->condomini()->attach($this->roma->id);
    $privata = pseSegnalazione($this->marta, $this->roma, ['subject' => 'Muffa in bagno', 'is_private' => true]);
    pseSegnalazione($this->marta, $this->roma, ['subject' => 'Il portone non chiude']);

    $props = pseElenco($this, $this->admin->fresh(), ['scheda' => 'palazzo', 'stato' => 'tutte']);

    expect(collect($props['segnalazioni'])->pluck('titolo')->all())->toBe(['Il portone non chiude'])
        ->and($props['numeri'])->toBe(['tue' => 0, 'palazzo' => 1, 'tutte' => 1, 'aperte' => 1, 'in_lavorazione' => 0, 'risolte' => 0]);
    // La scheda la apre la policy, che allo studio lascia tutto, come prima.
    $this->actingAs($this->admin)->get(route('user.segnalazioni.show', $privata))->assertOk();
});

test('a portale spento le segnalazioni si aprono e si mandano', function () {
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = false;
    $impostazioni->save();
    $s = pseSegnalazione($this->marta, $this->roma);

    pseElenco($this, $this->marta);
    pseScheda($this, $this->marta, $s);
    $this->actingAs($this->marta)->post(route('user.segnalazioni.store', ['condominio' => $this->roma->id]), pseManda())->assertSessionHasNoErrors();

    expect(Segnalazione::count())->toBe(2);
});

// ─── Le correzioni dello scettico della tappa 12 ──────────────────────────────────────────────────────────────────

test('D2 della tappa 12: «torna all\'elenco» di una segnalazione orfana porta all\'elenco del palazzo scelto, non a un 404', function () {
    // Luigi manda una privata in Via dei Pini, poi vende lì: la privata resta sua e sta fra «Le tue» di Via Roma.
    $orfana = pseSegnalazione($this->luigi, $this->pini, ['subject' => 'Muffa in cantina', 'is_private' => true]);
    $this->luigi->anagrafica->condomini()->detach($this->pini->id);
    $luigi = $this->luigi->fresh();
    expect(collect(pseElenco($this, $luigi, ['condominio' => $this->roma->id, 'scheda' => 'tue', 'stato' => 'tutte'])['segnalazioni'])->pluck('id')->all())
        ->toContain($orfana->id);

    $href = pseScheda($this, $luigi, $orfana)['elenco_href'];

    expect($href)->toBe(route('user.segnalazioni.index'));
    expect(pseElenco($this, $luigi, [])['palazzo'])->toBe('Condominio Via Roma 12');
    $this->actingAs($luigi)->get($href)->assertOk();

    // Una segnalazione di un palazzo della persona torna all'elenco del suo palazzo, come prima.
    $sua = pseSegnalazione($luigi, $this->roma, ['subject' => 'Citofono muto']);
    $vicina = pseSegnalazione($this->marta, $this->roma, ['subject' => 'Ascensore fermo']);
    expect(pseScheda($this, $luigi, $sua)['elenco_href'])->toBe(route('user.segnalazioni.index', ['condominio' => $this->roma->id]))
        ->and(pseScheda($this, $luigi, $vicina)['elenco_href'])->toBe(route('user.segnalazioni.index', ['condominio' => $this->roma->id, 'scheda' => 'palazzo']));
});

test('D4 della tappa 12: dopo «Manda la segnalazione» il messaggio dice chi la vede, con le parole della scheda', function () {
    $manda = fn (array $campi) => $this->actingAs($this->marta)->post(route('user.segnalazioni.store', ['condominio' => $this->roma->id]), pseManda($campi))
        ->assertSessionHasNoErrors();

    // La privata («Solo lo studio», il predefinito della finestra): non c'è niente da approvare perché altri la vedano.
    $manda(['pubblica' => false])->assertSessionHas('message.message', 'Segnalazione mandata: la vede solo lo studio.');
    // La pubblica di chi non ha «Pubblica segnalazioni», come il ruolo di serie: aspetta lo studio.
    $manda(['pubblica' => true])->assertSessionHas('message.message', 'Segnalazione mandata: la vedrà tutto il condominio quando lo studio l\'approva.');
    // Con «Pubblica segnalazioni» la vede subito il condominio; la privata resta dello studio.
    $this->marta->givePermissionTo(Permission::PUBLISH_SEGNALAZIONI->value);
    $manda(['pubblica' => true])->assertSessionHas('message.message', 'Segnalazione mandata: la vede tutto il condominio.');
    $manda(['pubblica' => false])->assertSessionHas('message.message', 'Segnalazione mandata: la vede solo lo studio.');

    expect(Segnalazione::where('created_by', $this->marta->id)->get()->map(fn (Segnalazione $s) => \App\Support\Portale\SegnalazioniDelPortale::chiLaVede($s))->all())
        ->toBe(['studio', 'palazzo_dopo', 'palazzo', 'studio']);
});

test('D6 della tappa 12 (1489): bloccata, il condòmino non elimina nemmeno i suoi commenti, né dalla scheda né a mano; lo studio sì', function () {
    $s = pseSegnalazione($this->marta, $this->roma);
    $commento = pseCommento($s, $this->marta, 'È ancora aperto.');
    expect(pseScheda($this, $this->marta, $s)['segnalazione']['commenti']['elenco'][0]['elimina_url'])->toBe(route('user.commenti.destroy', $commento->id));

    $s->forceFill(['is_locked' => true])->saveQuietly();

    expect(pseScheda($this, $this->marta, $s)['segnalazione']['commenti']['elenco'][0]['elimina_url'])->toBeNull();
    $this->actingAs($this->marta)->delete(route('user.commenti.destroy', $commento))
        ->assertForbidden()->assertSee('La segnalazione è bloccata dallo studio: i commenti già scritti non si possono eliminare.');
    expect(Commento::find($commento->id))->not->toBeNull();

    // Lo studio può tutto.
    $this->actingAs($this->admin)->delete(route('admin.commenti.destroy', $commento))->assertRedirect();
    expect(Commento::find($commento->id))->toBeNull();
});
