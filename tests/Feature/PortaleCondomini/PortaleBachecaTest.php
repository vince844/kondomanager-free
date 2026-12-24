<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # La bacheca del portale (1.13.0-beta.5, tappa 12)
 *
 * Marta e Luigi nel Condominio Via Roma 12, Luigi anche in Via dei Pini 3; lo studio è «Studio Bianchi Amministrazioni».
 * - L'elenco ha le prop di `PaginaBacheca`: il mittente è il nome dello studio (decisione 1490), «Importante» è la priorità alta, le «In evidenza»
 *   vanno in testa, «Da confermare» conta solo ciò che la persona deve ancora confermare, «Nuova» c'è solo se lo studio registra le aperture (B10).
 * - «Mostra le precedenti» chiede dieci righe in più; il palazzo di un altro nell'indirizzo è un 404.
 * - «Solo per te» (B11): la comunicazione mandata a Marta e a Luigi ha due conversazioni con lo studio, e ognuno legge solo la sua; quella mandata
 *   alla sola Marta Luigi non la vede, né nell'elenco né nei numeri né con l'id nell'indirizzo.
 * - Un commento in attesa lo legge solo chi l'ha scritto; il commento dello studio è «Lo studio», mai il nome di chi ci lavora.
 * - Chi ha il pannello e un'anagrafica vede nel portale solo ciò che vede un condòmino (D3 della tappa 11).
 * - «Per email · mandata il …» è il giorno in cui l'email è partita per quella persona (M3).
 * - A portale spento la pagina si apre; la comunicazione resta bozza e non si vede.
 * - Tappa 16: «Modifica» nella comunicazione aperta solo a chi il controller apre il modulo, con l'autore per «Modifica proprie comunicazioni» e il
 *   perimetro per «Modifica comunicazioni» senza pannello; mai un indirizzo che porta a un 403.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Commento;
use App\Models\Comunicazione;
use App\Models\ComunicazioneLettura;
use App\Models\Condominio;
use App\Models\User;
use App\Notifications\Comunicazioni\NewComunicazioneNotification;
use App\Settings\GeneralSettings;
use App\Settings\PrintSettings;
use App\Support\Portale\CollegamentiDelPortale;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();
    $stampe = app(PrintSettings::class);
    $stampe->studio_nome = 'Studio Bianchi Amministrazioni';
    $stampe->save();

    $this->roma = Condominio::factory()->create(['nome' => 'Condominio Via Roma 12']);
    $this->pini = Condominio::factory()->create(['nome' => 'Condominio Via dei Pini 3']);
    $this->marta = pbaCondomino('marta@example.com', 'Marta Acciaioli', [$this->roma]);
    $this->luigi = pbaCondomino('luigi@example.com', 'Luigi Verdi', [$this->roma, $this->pini]);
    $this->admin = User::factory()->create(['name' => 'Laura Studio', 'email' => 'laura@example.com', 'email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
});

function pbaCondomino(string $email, string $nome, array $palazzi): User
{
    $user = User::factory()->create(['name' => $nome, 'email' => $email, 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    Anagrafica::create(['user_id' => $user->id, 'nome' => $nome, 'indirizzo' => 'Via Roma 12', 'email' => null])
        ->condomini()->attach(array_map(fn (Condominio $c) => $c->id, $palazzi));

    return $user->fresh();
}

/** Una comunicazione pubblicata dallo studio ai palazzi dati, o alle persone date (con il loro palazzo). */
function pbaComunicazione(User $autore, array $palazzi, array $campi = [], array $persone = [], ?string $pubblicataIl = null): Comunicazione
{
    $c = Comunicazione::create($campi + [
        'subject' => 'Lavori alla rete del gas', 'description' => '<p>Martedì dalle 9 alle 12.</p><p>Il gas resta chiuso.</p>', 'priority' => 'media',
        'created_by' => $autore->id, 'is_private' => false, 'is_published' => true, 'is_approved' => true, 'is_featured' => false, 'can_comment' => true,
        'commenti_moderati' => false, 'chiedi_presa_visione' => false,
    ]);
    $c->condomini()->attach(array_map(fn (Condominio $p) => $p->id, $palazzi));
    if ($persone !== []) {
        $c->anagrafiche()->attach(array_map(fn (User $u) => $u->anagrafica->id, $persone));
    }
    $c->forceFill(['pubblicata_il' => $pubblicataIl ?? now()])->saveQuietly();

    return $c->fresh();
}

/** Le prop della bacheca; la pagina è `portale/bacheca/Bacheca` (il file della pagina qui non si chiede). */
function pbaElenco($test, User $user, array $query = []): array
{
    $pagina = $test->actingAs($user)->get(route('user.comunicazioni.index', $query))->assertOk()->viewData('page');
    expect($pagina['component'])->toBe('portale/bacheca/Bacheca');

    return $pagina['props'];
}

/** Le prop della comunicazione aperta, pagina `portale/bacheca/Comunicazione`. */
function pbaScheda($test, User $user, Comunicazione $c): array
{
    $pagina = $test->actingAs($user)->get(route('user.comunicazioni.show', $c))->assertOk()->viewData('page');
    expect($pagina['component'])->toBe('portale/bacheca/Comunicazione');

    return $pagina['props'];
}

function pbaCommento(Comunicazione $c, User $autore, string $corpo, string $stato = 'pubblicato', ?User $discussione = null): Commento
{
    return Commento::create(['commentable_type' => $c->getMorphClass(), 'commentable_id' => $c->id, 'user_id' => $autore->id, 'condominio_id' => null,
        'discussione_user_id' => $discussione?->id, 'corpo' => $corpo, 'stato' => $stato]);
}

test('l\'elenco ha le prop della bacheca: mittente, priorità, in evidenza in testa, da confermare, i palazzi della persona', function () {
    pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Pulizia scale', 'priority' => 'bassa'], pubblicataIl: '2026-11-02 10:00:00');
    pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Convocazione assemblea', 'priority' => 'alta', 'chiedi_presa_visione' => true],
        pubblicataIl: '2026-11-20 10:00:00');
    pbaComunicazione($this->admin, [$this->roma, $this->pini], ['subject' => 'Orari dello studio', 'is_featured' => true, 'priority' => 'urgente'],
        pubblicataIl: '2026-10-01 10:00:00');
    pbaComunicazione($this->admin, [$this->pini], ['subject' => 'Solo ai Pini']);

    $props = pbaElenco($this, $this->marta);
    $righe = collect($props['comunicazioni']);

    expect($righe->pluck('titolo')->all())->toBe(['Orari dello studio', 'Convocazione assemblea', 'Pulizia scale'])
        ->and($righe->pluck('priorita')->all())->toBe(['urgente', 'importante', null])
        ->and($righe->pluck('mittente')->unique()->all())->toBe(['Studio Bianchi Amministrazioni'])
        ->and($righe->firstWhere('titolo', 'Convocazione assemblea'))->toMatchArray(['da_confermare' => true, 'nuova' => null, 'solo_per_te' => false,
            'giorno' => '2026-11-20', 'mese' => '2026-11', 'incipit' => 'Martedì dalle 9 alle 12. Il gas resta chiuso.', 'palazzi' => ['Condominio Via Roma 12']])
        // Marta non sta ai Pini: la riga dice solo il suo palazzo.
        ->and($righe->firstWhere('titolo', 'Orari dello studio')['palazzi'])->toBe(['Condominio Via Roma 12'])
        ->and($props['conteggi'])->toBe(['tutte' => 3, 'da_confermare' => 1, 'nuove' => null, 'urgenti' => 1])
        ->and($props['registra_aperture'])->toBeFalse()
        ->and($props['filtro'])->toBe('tutte')
        ->and($props['priorita'])->toBeNull()
        ->and($props['ordine'])->toBe('recenti')
        ->and($props['precedenti_url'])->toBeNull()
        ->and($props)->not->toHaveKey('altro_palazzo')
        ->and($props['nuova_href'])->toBeNull()
        ->and($props['avvisi_href'])->toBe(route('user.profilo.avvisi'))
        ->and($props['conteggi_menu'])->toBe(['assemblee' => 0, 'documenti' => 0]);

    // Con le aperture spente il filtro «Nuove» non c'è: chiederlo dà «Tutte».
    expect(pbaElenco($this, $this->marta, ['filtro' => 'nuove'])['filtro'])->toBe('tutte')
        ->and(collect(pbaElenco($this, $this->marta, ['filtro' => 'da_confermare'])['comunicazioni'])->pluck('titolo')->all())->toBe(['Convocazione assemblea'])
        ->and(collect(pbaElenco($this, $this->marta, ['cerca' => 'pulizia'])['comunicazioni'])->pluck('titolo')->all())->toBe(['Pulizia scale']);
});

test('tappa 14: le caselle contate dal server con la ricerca, «Urgenti» è la priorità urgente, «Importanti» la alta, «Meno recenti» con le in evidenza in testa', function () {
    pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Acqua chiusa martedì', 'priority' => 'urgente'], pubblicataIl: '2026-11-10 10:00:00');
    pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Ascensore fermo', 'priority' => 'urgente', 'chiedi_presa_visione' => true],
        pubblicataIl: '2026-11-12 10:00:00');
    pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Assemblea di dicembre', 'priority' => 'alta'], pubblicataIl: '2026-11-14 10:00:00');
    pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Orari dello studio', 'is_featured' => true], pubblicataIl: '2026-11-01 10:00:00');
    pbaComunicazione($this->admin, [$this->pini], ['subject' => 'Acqua ai Pini', 'priority' => 'urgente']);

    $tutte = pbaElenco($this, $this->marta);
    expect($tutte['conteggi'])->toBe(['tutte' => 4, 'da_confermare' => 1, 'nuove' => null, 'urgenti' => 2])
        ->and(collect($tutte['comunicazioni'])->pluck('titolo')->all())->toBe(['Orari dello studio', 'Assemblea di dicembre', 'Ascensore fermo', 'Acqua chiusa martedì']);

    // «Urgenti»: le due urgenti; i numeri delle caselle non cambiano con la scelta.
    $urgenti = pbaElenco($this, $this->marta, ['priorita' => 'urgente']);
    expect($urgenti['priorita'])->toBe('urgente')
        ->and(collect($urgenti['comunicazioni'])->pluck('titolo')->all())->toBe(['Ascensore fermo', 'Acqua chiusa martedì'])
        ->and($urgenti['conteggi'])->toBe($tutte['conteggi'])
        ->and(collect(pbaElenco($this, $this->marta, ['priorita' => 'importante'])['comunicazioni'])->pluck('titolo')->all())->toBe(['Assemblea di dicembre'])
        // La casella vale insieme al filtro: urgenti e da confermare.
        ->and(collect(pbaElenco($this, $this->marta, ['priorita' => 'urgente', 'filtro' => 'da_confermare'])['comunicazioni'])->pluck('titolo')->all())
        ->toBe(['Ascensore fermo'])
        // Una priorità scritta a mano non vale.
        ->and(pbaElenco($this, $this->marta, ['priorita' => 'bassa'])['priorita'])->toBeNull();

    // La ricerca conta anche le caselle.
    expect(pbaElenco($this, $this->marta, ['cerca' => 'acqua'])['conteggi'])->toBe(['tutte' => 1, 'da_confermare' => 0, 'nuove' => null, 'urgenti' => 1]);

    // «Meno recenti»: dalla più vecchia, ma quelle in evidenza restano in testa (scelta 1).
    $vecchie = pbaElenco($this, $this->marta, ['ordine' => 'vecchie']);
    expect($vecchie['ordine'])->toBe('vecchie')
        ->and(collect($vecchie['comunicazioni'])->pluck('titolo')->all())->toBe(['Orari dello studio', 'Acqua chiusa martedì', 'Ascensore fermo', 'Assemblea di dicembre']);
});

test('tappa 14: «Mostra le precedenti» porta con sé la priorità e l\'ordine scelti', function () {
    foreach (range(1, 12) as $n) {
        pbaComunicazione($this->admin, [$this->roma], ['subject' => "Avviso {$n}", 'priority' => 'urgente'], pubblicataIl: sprintf('2026-11-%02d 10:00:00', $n));
    }

    $prima = pbaElenco($this, $this->marta, ['priorita' => 'urgente', 'ordine' => 'vecchie']);
    expect($prima['comunicazioni'][0]['titolo'])->toBe('Avviso 1')
        ->and($prima['precedenti_url'])->toBe(route('user.comunicazioni.index', ['condominio' => $this->roma->id, 'filtro' => 'tutte', 'priorita' => 'urgente',
            'ordine' => 'vecchie', 'mostra' => 20]));
    $tutte = $this->actingAs($this->marta)->get($prima['precedenti_url'])->assertOk()->viewData('page')['props'];
    expect($tutte['comunicazioni'])->toHaveCount(12)->and($tutte['comunicazioni'][11]['titolo'])->toBe('Avviso 12');
});

test('senza il nome dello studio il mittente è null; con le aperture registrate «Nuova» si spegne all\'apertura e «Da confermare» alla conferma', function () {
    $stampe = app(PrintSettings::class);
    $stampe->studio_nome = null;
    $stampe->save();
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->comunicazioni_registra_aperture = true;
    $impostazioni->save();
    $c = pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Convocazione assemblea', 'chiedi_presa_visione' => true]);

    $prima = pbaElenco($this, $this->marta);
    expect($prima['comunicazioni'][0])->toMatchArray(['mittente' => null, 'nuova' => true, 'da_confermare' => true])
        ->and($prima['conteggi'])->toBe(['tutte' => 1, 'da_confermare' => 1, 'nuove' => 1, 'urgenti' => 0]);

    $scheda = pbaScheda($this, $this->marta, $c);
    expect($scheda['lettura']['apertura'])->not->toBeNull()
        ->and($scheda['lettura']['puo_confermare'])->toBeTrue()
        ->and($scheda['presa_visione_url'])->toBe(route('user.comunicazioni.presa-visione', $c))
        ->and(pbaElenco($this, $this->marta)['conteggi'])->toBe(['tutte' => 1, 'da_confermare' => 1, 'nuove' => 0, 'urgenti' => 0]);

    $this->actingAs($this->marta)->post(route('user.comunicazioni.presa-visione', $c))->assertSessionHasNoErrors();
    expect(pbaElenco($this, $this->marta)['conteggi'])->toBe(['tutte' => 1, 'da_confermare' => 0, 'nuove' => 0, 'urgenti' => 0])
        ->and(pbaScheda($this, $this->marta, $c)['presa_visione_url'])->toBeNull()
        // Luigi non l'ha ancora aperta: per lui è ancora nuova.
        ->and(pbaElenco($this, $this->luigi)['conteggi'])->toBe(['tutte' => 1, 'da_confermare' => 1, 'nuove' => 1, 'urgenti' => 0]);
});

test('«Mostra le precedenti» chiede dieci righe in più; il palazzo di un altro nell\'indirizzo è un 404', function () {
    foreach (range(1, 12) as $n) {
        pbaComunicazione($this->admin, [$this->roma], ['subject' => "Avviso {$n}"], pubblicataIl: sprintf('2026-11-%02d 10:00:00', $n));
    }

    $prima = pbaElenco($this, $this->marta);
    expect($prima['comunicazioni'])->toHaveCount(10)
        ->and($prima['comunicazioni'][0]['titolo'])->toBe('Avviso 12')
        ->and($prima['precedenti_url'])->toBe(route('user.comunicazioni.index', ['condominio' => $this->roma->id, 'filtro' => 'tutte', 'mostra' => 20]));

    $tutte = $this->actingAs($this->marta)->get($prima['precedenti_url'])->assertOk()->viewData('page')['props'];
    expect($tutte['comunicazioni'])->toHaveCount(12)->and($tutte['precedenti_url'])->toBeNull();

    $this->actingAs($this->marta)->get(route('user.comunicazioni.index', ['condominio' => $this->pini->id]))->assertNotFound();
});

test('il vuoto del palazzo scelto non propone più l\'altro palazzo della persona che ha comunicazioni (decisione 1538 (8))', function () {
    pbaComunicazione($this->admin, [$this->pini], ['subject' => 'Solo ai Pini']);

    $props = pbaElenco($this, $this->luigi, ['condominio' => $this->roma->id]);

    expect($props['comunicazioni'])->toBe([])
        ->and($props)->not->toHaveKey('altro_palazzo');
});

test('la Guida non promette «solo a te»: la stessa scritta compare con due destinatari (Coda 1281)', function (string $lingua, string $persone, string $conversazione) {
    $testo = trans('portale.guida.bacheca.solo_per_te.testo', [], $lingua);

    expect($testo)->toContain($persone)->toContain($conversazione);
})->with([
    'it' => ['it', 'a persone scelte, non a tutto il condominio', 'tra te e lo studio'],
    'en' => ['en', 'to selected people, not to the whole building', 'between you and the office'],
    'es' => ['es', 'a personas elegidas, no a toda la comunidad', 'entre tú y la administración'],
    'pt' => ['pt', 'a pessoas escolhidas, não a todo o condomínio', 'entre si e a administração'],
]);

test('«Solo per te» (B11): mandata a Marta e a Luigi, ognuno legge solo la sua conversazione con lo studio', function () {
    $c = pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Il tuo conguaglio'], [$this->marta, $this->luigi]);
    pbaCommento($c, $this->admin, 'Marta, il conguaglio è di € 40,00.', discussione: $this->marta);
    pbaCommento($c, $this->marta, 'Grazie, pago entro venerdì.', discussione: $this->marta);
    pbaCommento($c, $this->admin, 'Luigi, il conguaglio è di € 12,00.', discussione: $this->luigi);

    $marta = pbaScheda($this, $this->marta, $c);
    $luigi = pbaScheda($this, $this->luigi, $c);

    expect($marta['comunicazione']['solo_per_te'])->toBeTrue()
        ->and($marta['destinatari']['tipo'])->toBe('solo_a_te')
        ->and($marta['discussione']['tipo'])->toBe('con_lo_studio')
        ->and(collect($marta['discussione']['commenti'])->pluck('testo')->all())->toBe(['Marta, il conguaglio è di € 40,00.', 'Grazie, pago entro venerdì.'])
        ->and($marta['discussione']['commenti'][0])->toMatchArray(['autore' => 'Lo studio', 'sigla' => 'St', 'dello_studio' => true, 'tuo' => false])
        ->and($marta['discussione']['commenti'][1])->toMatchArray(['autore' => 'Marta Acciaioli', 'sigla' => 'MA', 'dello_studio' => false, 'tuo' => true])
        ->and($marta['discussione']['manda_url'])->toBe(route('user.comunicazioni.commenti.store', ['comunicazione' => $c->id, 'discussione' => 'persona:' . $this->marta->id]))
        ->and(collect($luigi['discussione']['commenti'])->pluck('testo')->all())->toBe(['Luigi, il conguaglio è di € 12,00.'])
        // Nella riga dell'elenco ognuno conta i suoi.
        ->and(pbaElenco($this, $this->marta)['comunicazioni'][0]['commenti'])->toBe(2)
        ->and(pbaElenco($this, $this->luigi)['comunicazioni'][0]['commenti'])->toBe(1);

    // Luigi che scrive a mano nella conversazione di Marta: rifiutato, e niente di nuovo.
    $this->actingAs($this->luigi)->post(route('user.comunicazioni.commenti.store', ['comunicazione' => $c->id, 'discussione' => 'persona:' . $this->marta->id]),
        ['corpo' => 'Anche io'])->assertStatus(403);
    expect(Commento::where('commentable_id', $c->id)->count())->toBe(3);
});

test('la comunicazione mandata alla sola Marta Luigi non la vede: né nell\'elenco, né nei numeri, né con l\'id nell\'indirizzo', function () {
    $c = pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Il tuo conguaglio', 'chiedi_presa_visione' => true], [$this->marta]);
    pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Lavori alla rete del gas']);

    $luigi = pbaElenco($this, $this->luigi, ['condominio' => $this->roma->id]);

    expect(collect($luigi['comunicazioni'])->pluck('titolo')->all())->toBe(['Lavori alla rete del gas'])
        ->and($luigi['conteggi'])->toBe(['tutte' => 1, 'da_confermare' => 0, 'nuove' => null, 'urgenti' => 0])
        ->and(collect(pbaElenco($this, $this->luigi, ['condominio' => $this->roma->id, 'cerca' => 'conguaglio'])['comunicazioni']))->toBeEmpty()
        ->and(collect(pbaElenco($this, $this->marta)['comunicazioni'])->pluck('titolo')->all())->toBe(['Lavori alla rete del gas', 'Il tuo conguaglio']);
    $this->actingAs($this->luigi)->get(route('user.comunicazioni.show', $c))->assertForbidden();
});

test('un commento in attesa lo legge solo chi l\'ha scritto: non il vicino, né nella scheda né nel numero della riga', function () {
    $c = pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Lavori alla rete del gas', 'commenti_moderati' => true]);
    pbaCommento($c, $this->marta, 'Si può spostare a mercoledì?');
    pbaCommento($c, $this->luigi, 'Il mio numero è 333 1234567', 'in_attesa');

    $marta = pbaScheda($this, $this->marta, $c);
    $luigi = pbaScheda($this, $this->luigi, $c);

    expect(collect($marta['discussione']['commenti'])->pluck('testo')->all())->toBe(['Si può spostare a mercoledì?'])
        ->and($marta['discussione'])->toMatchArray(['tipo' => 'tutti', 'aperta' => true, 'moderata' => true])
        ->and(collect($luigi['discussione']['commenti'])->pluck('testo')->all())->toBe(['Si può spostare a mercoledì?', 'Il mio numero è 333 1234567'])
        ->and($luigi['discussione']['commenti'][1])->toMatchArray(['tuo' => true, 'in_attesa' => true])
        ->and(pbaElenco($this, $this->marta)['comunicazioni'][0]['commenti'])->toBe(1)
        ->and(pbaElenco($this, $this->luigi, ['condominio' => $this->roma->id])['comunicazioni'][0]['commenti'])->toBe(2);
});

test('chi ha il pannello e un\'anagrafica vede nel portale solo ciò che vede un condòmino; il commento di chi ha il pannello è «Lo studio»', function () {
    Anagrafica::create(['user_id' => $this->admin->id, 'nome' => 'Laura Studio', 'indirizzo' => 'Via Roma 12'])->condomini()->attach($this->roma->id);
    $this->admin->refresh();
    $paolo = User::factory()->create(['name' => 'Paolo Studio', 'email' => 'paolo@example.com', 'email_verified_at' => now()]);
    $paolo->assignRole(Role::AMMINISTRATORE->value);
    pbaComunicazione($paolo, [$this->roma], ['subject' => 'Il conguaglio di Marta'], [$this->marta]);
    pbaComunicazione($paolo, [$this->roma], ['subject' => 'Bozza di Paolo', 'is_published' => false]);
    pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Bozza di Laura', 'is_published' => false]);
    $pubblica = pbaComunicazione($paolo, [$this->roma], ['subject' => 'Lavori alla rete del gas']);
    pbaCommento($pubblica, $this->admin, 'Confermo l\'orario.');

    $props = pbaElenco($this, $this->admin);

    // La sua bozza la vede, come il condòmino vede le sue; la bozza di un collega e la comunicazione alla sola Marta no.
    expect(collect($props['comunicazioni'])->pluck('titolo')->sort()->values()->all())->toBe(['Bozza di Laura', 'Lavori alla rete del gas'])
        ->and($props['conteggi']['tutte'])->toBe(2)
        ->and(collect(pbaScheda($this, $this->marta, $pubblica)['discussione']['commenti'])->first())
        ->toMatchArray(['autore' => 'Lo studio', 'sigla' => 'St', 'dello_studio' => true]);
});

test('M3: «Per email · mandata il …» è il giorno in cui l\'email è partita per quella persona; senza email resta vuoto', function () {
    $c = pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Lavori alla rete del gas']);
    $this->travelTo(now()->setDate(2026, 11, 20)->setTime(9, 30));
    event(new NotificationSent($this->marta, new NewComunicazioneNotification($c), 'mail'));
    // Un canale che non è l'email non scrive niente.
    event(new NotificationSent($this->luigi, new NewComunicazioneNotification($c), 'database'));
    $this->travelBack();

    expect(pbaScheda($this, $this->marta, $c)['destinatari'])->toBe(['tipo' => 'palazzi', 'palazzi' => ['Condominio Via Roma 12'], 'email_il' => '2026-11-20'])
        ->and(pbaScheda($this, $this->luigi, $c)['destinatari']['email_il'])->toBeNull()
        // La riga con il solo giorno dell'email non è un'apertura.
        ->and(ComunicazioneLettura::where('user_id', $this->marta->id)->first())->aperta_il->toBeNull();
});

test('la scheda ha il testo in paragrafi, il giorno e l\'ora, gli allegati che la persona vede e l\'indirizzo della bacheca', function () {
    $c = pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Lavori alla rete del gas', 'is_featured' => true, 'priority' => 'alta'],
        pubblicataIl: '2026-11-20 09:15:00');

    $props = pbaScheda($this, $this->marta, $c);

    expect($props['comunicazione'])->toMatchArray(['id' => $c->id, 'titolo' => 'Lavori alla rete del gas', 'testo' => "Martedì dalle 9 alle 12.\n\nIl gas resta chiuso.",
        'giorno' => '2026-11-20', 'ora' => '10:15', 'palazzo' => 'Condominio Via Roma 12', 'in_evidenza' => true, 'priorita' => 'importante', 'solo_per_te' => false])
        ->and($props['allegati'])->toBe([])
        ->and($props['chiedi_presa_visione'])->toBeFalse()
        ->and($props['bacheca_href'])->toBe(route('user.comunicazioni.index', ['condominio' => $this->roma->id]))
        ->and($props['conteggi_menu'])->toBe(['assemblee' => 0, 'documenti' => 0]);
});

test('tappa 16: la comunicazione aperta ha il mittente della riga della bacheca (1490): il nome dello studio, l\'autore condòmino, null senza il nome', function () {
    $delloStudio = pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Lavori alla rete del gas']);
    $diMarta = pbaComunicazione($this->marta, [$this->roma], ['subject' => 'Chiavi trovate nel cortile']);
    $mittenteNellaBacheca = fn (User $u, Comunicazione $c) => collect(pbaElenco($this, $u)['comunicazioni'])->firstWhere('id', $c->id)['mittente'];

    // Come nella bacheca e nella Casa: «Inviata da Marta Acciaioli», non «Dallo studio»; quella dello studio ha il nome delle stampe, mai Laura.
    expect(pbaScheda($this, $this->luigi, $diMarta)['comunicazione']['mittente'])->toBe('Marta Acciaioli')
        ->and(pbaScheda($this, $this->marta, $diMarta)['comunicazione']['mittente'])->toBe($mittenteNellaBacheca($this->marta, $diMarta))
        ->and(pbaScheda($this, $this->marta, $delloStudio)['comunicazione']['mittente'])->toBe('Studio Bianchi Amministrazioni')
        ->and(pbaScheda($this, $this->marta, $delloStudio)['comunicazione']['mittente'])->toBe($mittenteNellaBacheca($this->marta, $delloStudio));

    $stampe = app(PrintSettings::class);
    $stampe->studio_nome = null;
    $stampe->save();

    expect(pbaScheda($this, $this->marta, $delloStudio)['comunicazione']['mittente'])->toBeNull()
        ->and(pbaScheda($this, $this->luigi, $diMarta)['comunicazione']['mittente'])->toBe('Marta Acciaioli');

    // Le due frasi della pagina, nelle quattro lingue, come la riga della bacheca: «Inviata da …», «Inviata dallo studio …».
    foreach (['it', 'en', 'es', 'pt'] as $lingua) {
        foreach (['inviata_da', 'dallo_studio'] as $chiave) {
            $frase = __("portale.bacheca.scheda.{$chiave}", ['nome' => 'Marta Acciaioli', 'giorno' => '15/12/2026', 'ora' => '18:05'], $lingua);
            expect($frase)->not->toBe("portale.bacheca.scheda.{$chiave}")->and($frase)->toContain('15/12/2026')->and($frase)->toContain('18:05')
                ->and(preg_match('/:[a-z]/', $frase))->toBe(0);
        }
    }
    expect(__('portale.bacheca.scheda.inviata_da', ['nome' => 'Marta Acciaioli', 'giorno' => '15/12/2026', 'ora' => '18:05'], 'it'))
        ->toBe('Inviata da Marta Acciaioli il 15/12/2026 alle 18:05');
});

test('a portale spento la bacheca si apre: la comunicazione dello studio resta bozza e non si vede', function () {
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = false;
    $impostazioni->save();

    $this->actingAs($this->admin)->post(route('admin.comunicazioni.store'), [
        'subject' => 'Lavori alla rete del gas', 'description' => 'Martedì dalle 9', 'priority' => 'media', 'condomini_ids' => [$this->roma->id],
        'is_private' => false, 'is_published' => true, 'can_comment' => false, 'is_featured' => false, 'chiedi_presa_visione' => true,
    ])->assertSessionHasNoErrors();

    $props = pbaElenco($this, $this->marta);
    expect(Comunicazione::where('subject', 'Lavori alla rete del gas')->value('is_published'))->toBeFalsy()
        ->and($props['comunicazioni'])->toBe([])
        ->and($props['conteggi'])->toBe(['tutte' => 0, 'da_confermare' => 0, 'nuove' => null, 'urgenti' => 0]);
    Notification::assertNothingSent();
});

// ─── Le correzioni dello scettico della tappa 12 ──────────────────────────────────────────────────────────────────

test('D3 della tappa 12: le email dei commenti portano il condòmino alla scheda del portale senza un\'ancora che la scheda non ha; lo studio ai commenti della sua', function () {
    $comunicazione = pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Prova commenti']);
    $segnalazione = \App\Models\Segnalazione::create([
        'subject' => 'Il portone non chiude', 'description' => 'Resta accostato.', 'priority' => 'media', 'stato' => 'aperta', 'condominio_id' => $this->roma->id,
        'created_by' => $this->luigi->id, 'is_private' => false, 'is_published' => true, 'is_approved' => true, 'is_featured' => false, 'can_comment' => true,
        'commenti_moderati' => false,
    ]);
    $avvisi = [
        \App\Notifications\Commenti\NuovoCommentoNotification::class,
        \App\Notifications\Commenti\CommentoApprovatoNotification::class,
        \App\Notifications\Commenti\CommentoInAttesaNotification::class,
        \App\Notifications\Commenti\CommentoEliminatoNotification::class,
        \App\Notifications\Commenti\CommentoNascostoNotification::class,
    ];

    foreach ([[$comunicazione, 'comunicazioni', 'portale/bacheca/Comunicazione'], [$segnalazione, 'segnalazioni', 'portale/segnalazioni/Segnalazione']] as [$elemento, $rotta, $pagina]) {
        $commento = Commento::create(['commentable_type' => $elemento->getMorphClass(), 'commentable_id' => $elemento->id, 'user_id' => $this->marta->id,
            'condominio_id' => $this->roma->id, 'corpo' => 'Grazie, lo segno.', 'stato' => 'pubblicato']);
        $indirizzi = collect($avvisi)->mapWithKeys(fn (string $classe) => [class_basename($classe) => [
            (new $classe($commento))->toMail($this->marta)->actionUrl,
            (new $classe($commento))->toMail($this->admin)->actionUrl,
        ]])->all();

        expect($indirizzi)->toBe(array_fill_keys(array_map('class_basename', $avvisi), [route("user.{$rotta}.show", $elemento), route("admin.{$rotta}.show", $elemento) . '#commenti']));
        // L'indirizzo dell'email è la scheda di F: si apre, e i commenti ci sono.
        $aperta = $this->actingAs($this->marta)->get($indirizzi['NuovoCommentoNotification'][0])->assertOk()->viewData('page');
        expect($aperta['component'])->toBe($pagina);
    }
});

test('D5 della tappa 12: per chi non ha palazzo i vuoti della bacheca, dell\'agenda e dei documenti non scrivono «per il ,», in nessuna lingua', function () {
    $chiavi = ['portale.bacheca.vuoti.nessuna_testo', 'portale.agenda.vuoti.tutto_testo', 'portale.documenti.vuoti.nessuno_testo'];
    $testi = [];
    foreach (['it', 'en', 'es', 'pt'] as $lingua) {
        foreach ($chiavi as $chiave) {
            // Le pagine di F passano `palazzo: nomePalazzoScelto ?? ''`.
            $testi["{$lingua} {$chiave}"] = __($chiave, ['palazzo' => ''], $lingua);
        }
    }

    expect(array_filter($testi, fn (string $t, string $k) => $t === substr($k, 3) || str_contains($t, ' ,') || str_contains($t, ':palazzo'), ARRAY_FILTER_USE_BOTH))->toBe([])
        ->and($testi['it portale.bacheca.vuoti.nessuna_testo'])->toBe('Quando lo studio pubblica un avviso per il tuo condominio, lo trovi qui. Se ti chiede di confermare la lettura, ti arriva anche un\'email.');
});

test('tappa 16: «Modifica» nella comunicazione aperta solo a chi il controller apre il modulo: l\'autore, il perimetro, l\'anagrafica', function () {
    $delloStudio = pbaComunicazione($this->admin, [$this->roma], ['subject' => 'Lavori alla rete del gas']);
    $diMarta = pbaComunicazione($this->marta, [$this->roma], ['subject' => 'Biciclette in cortile']);
    $dueiPalazzi = pbaComunicazione($this->admin, [$this->roma, $this->pini], ['subject' => 'Orari dello studio']);

    // Marta con i permessi di serie del condòmino: nessuna «Modifica», neanche sulla comunicazione che ha scritto lei.
    expect(pbaScheda($this, $this->marta, $delloStudio)['modifica_href'])->toBeNull()
        ->and(pbaScheda($this, $this->marta, $diMarta)['modifica_href'])->toBeNull();

    // «Modifica proprie comunicazioni»: solo la sua, e il modulo si apre; quella dello studio no, e il modulo risponde 403.
    $this->marta->givePermissionTo(Permission::EDIT_OWN_COMUNICAZIONI->value);
    $marta = $this->marta->fresh();
    expect(pbaScheda($this, $marta, $diMarta)['modifica_href'])->toBe(route('user.comunicazioni.edit', $diMarta->id))
        ->and(pbaScheda($this, $marta, $delloStudio)['modifica_href'])->toBeNull();
    $this->actingAs($marta)->get(route('user.comunicazioni.edit', $diMarta->id))->assertOk();
    $this->actingAs($marta)->get(route('user.comunicazioni.edit', $delloStudio->id))->assertForbidden();

    // «Modifica comunicazioni» senza pannello vale nel perimetro: Luigi sta a Roma e ai Pini, e cambia quella dei due palazzi; Marta, solo a Roma, no.
    $this->luigi->givePermissionTo(Permission::EDIT_COMUNICAZIONI->value);
    $marta->givePermissionTo(Permission::EDIT_COMUNICAZIONI->value);
    $luigi = $this->luigi->fresh();
    $marta = $marta->fresh();
    expect(pbaScheda($this, $luigi, $dueiPalazzi)['modifica_href'])->toBe(route('user.comunicazioni.edit', $dueiPalazzi->id))
        ->and(pbaScheda($this, $marta, $dueiPalazzi)['modifica_href'])->toBeNull()
        ->and(pbaScheda($this, $marta, $delloStudio)['modifica_href'])->toBe(route('user.comunicazioni.edit', $delloStudio->id));
    $this->actingAs($luigi)->get(route('user.comunicazioni.edit', $dueiPalazzi->id))->assertOk();
    $this->actingAs($marta)->get(route('user.comunicazioni.edit', $dueiPalazzi->id))->assertForbidden();

    // Laura dello studio senza anagrafica non arriva alle pagine del condòmino (le mandano altrove), e il modulo, che legge i palazzi
    // dall'anagrafica, le risponderebbe 403: l'indirizzo per lei non c'è. Con l'anagrafica a Roma sì, e il modulo si apre.
    expect(CollegamentiDelPortale::modificaComunicazione($this->admin, $delloStudio))->toBeNull();
    $this->actingAs($this->admin)->get(route('user.comunicazioni.edit', $delloStudio->id))->assertRedirect();
    Anagrafica::create(['user_id' => $this->admin->id, 'nome' => 'Laura Studio', 'indirizzo' => 'Via Roma 12'])->condomini()->attach($this->roma->id);
    expect(pbaScheda($this, $this->admin->fresh(), $delloStudio)['modifica_href'])->toBe(route('user.comunicazioni.edit', $delloStudio->id));
    $this->actingAs($this->admin->fresh())->get(route('user.comunicazioni.edit', $delloStudio->id))->assertOk();
});
