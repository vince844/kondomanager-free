<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # L'agenda del portale (1.13.0-beta.5, tappa 12)
 *
 * Oggi è mercoledì 13 gennaio 2027, le 11:00 a Roma. Marta e Gino abitano nel Condominio Via Roma 12, Luigi in Via Roma e in Via dei Pini 3; Laura
 * dello studio ha il pannello e un'anagrafica in Via Roma.
 * - La pagina ha le prop di `PaginaAgenda`: gennaio e febbraio, marzo dietro «Mostra anche i mesi dopo» (1492); il dettaglio di una data è l'orario e
 *   l'inizio della descrizione, al massimo circa 60 caratteri con i puntini (1491).
 * - Le rate: la pagata resta fino alla sua scadenza e poi sparisce (P1); la prossima è la più vecchia ancora da pagare, anche scaduta, con i giorni
 *   negativi (P2); la non richiesta non è la prossima e non si segnala.
 * - **Ciò che non è suo non si vede**: la data privata di Gino, la sua rata, il compito dello studio, la data non approvata, quella dei Pini non sono
 *   nell'agenda di Marta, né nel suo `.ics`, né nella Casa; un palazzo non suo è un 404. Le voci legate alle segnalazioni non ci sono (1486).
 * - Il `.ics` è a giornata intera, con l'orario nella descrizione (P6), con le date che la persona vede nel palazzo scelto.
 * - Chi ha il pannello vede nel portale ciò che vede un condòmino (D3 della tappa 11).
 * - Tappa 14: le caselle «Questo mese · Prossimi · Le mie rate · Del palazzo» (si apre su «Prossimi», senza le rate scadute), la ricerca e l'ordine,
 *   i numeri contati dal server con la ricerca, quante voci aspettano dietro «Mostra anche i mesi dopo», e il `.ics` della sola voce con `?voce=`.
 * - Tappa 16: «Modifica» nella voce solo per chi il controller apre il modulo (l'autore con «Modifica proprie scadenze in agenda», il perimetro con
 *   «Modifica scadenza in agenda» senza pannello) e mai su una rata, anche per chi ha il pannello; la data che si ripete si apre sulla serie.
 */

use App\Enums\EventoTipo;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Models\RicorrenzaEvento;
use App\Models\Segnalazione;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/../../Support/agendaDelPortale.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();
    Carbon::setTestNow(Carbon::parse('2027-01-13 10:00:00'));
    // Le rate dell'agenda hanno gli importi solo con le cifre del portale accese (tappa 13).
    cifreDelPortaleAccese();

    $this->roma = Condominio::factory()->create(['nome' => 'Condominio Via Roma 12']);
    $this->pini = Condominio::factory()->create(['nome' => 'Condominio Via dei Pini 3']);
    $this->marta = pagCondomino('marta@example.com', 'Marta Acciaioli', [$this->roma]);
    $this->gino = pagCondomino('gino@example.com', 'Gino Rossi', [$this->roma]);
    $this->luigi = pagCondomino('luigi@example.com', 'Luigi Verdi', [$this->roma, $this->pini]);
    $this->admin = User::factory()->create(['name' => 'Laura Studio', 'email' => 'laura@example.com', 'email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);

    $gestione = Gestione::create(['condominio_id' => $this->roma->id, 'nome' => 'Gestione ordinaria 2026/2027', 'tipo' => 'ordinaria', 'data_inizio' => '2026-07-01']);
    $this->piano = PianoRate::create(['condominio_id' => $this->roma->id, 'gestione_id' => $gestione->id, 'nome' => 'Preventivo 2026/2027', 'numero_rate' => 4]);
    $this->interno = Immobile::create(['condominio_id' => $this->roma->id, 'nome' => 'Interno 3', 'descrizione' => 'Appartamento', 'interno' => '3']);
});

afterEach(fn () => Carbon::setTestNow());

function pagCondomino(string $email, string $nome, array $palazzi): User
{
    $user = User::factory()->create(['name' => $nome, 'email' => $email, 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    Anagrafica::create(['user_id' => $user->id, 'nome' => $nome, 'indirizzo' => 'Via Roma 12'])
        ->condomini()->attach(array_map(fn (Condominio $c) => $c->id, $palazzi));

    return $user->fresh();
}

/** Una data del palazzo, pubblica e approvata, con l'ora scritta come si legge a Roma. */
function pagData(string $titolo, string $inizio, string $fine, array $palazzi, array $campi = [], array $persone = []): Evento
{
    $e = Evento::create($campi + [
        'title' => $titolo, 'description' => null, 'start_time' => $inizio, 'end_time' => $fine,
        'created_by' => User::where('email', 'laura@example.com')->value('id'), 'visibility' => VisibilityStatus::PUBLIC->value, 'is_approved' => true,
    ]);
    $e->condomini()->attach(array_map(fn (Condominio $c) => $c->id, $palazzi));
    if ($persone !== []) {
        $e->anagrafiche()->attach(array_map(fn (User $u) => $u->anagrafica->id, $persone));
    }

    return $e->fresh();
}

/** Il promemoria della rata `$numero` della persona, nella forma di `EventiRataCondomino::crea()`, con la quota sull'Interno 3. */
function pagRata($test, User $persona, int $numero, string $scadenza, int $importo, array $meta = [], ?Condominio $palazzo = null): Evento
{
    $rata = Rata::create(['piano_rate_id' => $test->piano->id, 'numero_rata' => $numero, 'data_scadenza' => $scadenza, 'importo_totale' => $importo,
        'stato' => 'emessa', 'descrizione' => "Rata {$numero}"]);
    RataQuote::create(['rata_id' => $rata->id, 'anagrafica_id' => $persona->anagrafica->id, 'immobile_id' => $test->interno->id, 'importo' => $importo,
        'importo_pagato' => 0, 'stato' => 'da_pagare']);
    $palazzo ??= $test->roma;
    $e = Evento::create([
        'title' => "Scadenza rata {$numero} - Preventivo 2026/2027", 'start_time' => "{$scadenza} 00:00:00", 'end_time' => "{$scadenza} 23:59:00",
        'created_by' => $test->admin->id, 'visibility' => VisibilityStatus::PRIVATE->value, 'is_approved' => true, 'tipo' => EventoTipo::SCADENZA_RATA_CONDOMINO,
        'meta' => $meta + [
            'type' => EventoTipo::SCADENZA_RATA_CONDOMINO->value, 'status' => 'pending', 'is_emitted' => true, 'importo_originale' => $importo,
            'importo_pagato' => 0, 'importo_restante' => $importo, 'gestione' => 'Gestione ordinaria 2026/2027', 'condominio_nome' => $palazzo->nome,
            'numero_rata' => $numero, 'piano_nome' => 'Preventivo 2026/2027', 'context' => ['piano_rate_id' => $test->piano->id, 'rata_id' => $rata->id],
        ],
    ]);
    $e->anagrafiche()->attach($persona->anagrafica->id);
    $e->condomini()->attach($palazzo->id);

    return $e->fresh();
}

function pagAgenda($test, User $user, array $query = []): array
{
    $pagina = $test->actingAs($user)->get(route('user.eventi.index', $query))->assertOk()->viewData('page');
    expect($pagina['component'])->toBe('portale/agenda/Agenda');

    return $pagina['props'];
}

function pagIcs($test, User $user, array $query = []): string
{
    $risposta = $test->actingAs($user)->get(route('user.eventi.calendario', $query))->assertOk();
    expect($risposta->headers->get('Content-Type'))->toStartWith('text/calendar')
        ->and($risposta->headers->get('Content-Disposition'))->toBe('attachment; filename="agenda-condominio.ics"');

    return (string) $risposta->getContent();
}

test('la pagina ha le prop di PaginaAgenda: gennaio e febbraio, marzo dietro «Mostra anche i mesi dopo», il dettaglio con l\'orario e l\'inizio della descrizione', function () {
    $pulizia = pagData('Pulizia delle scale', '2027-01-14 09:00:00', '2027-01-14 12:00:00', [$this->roma],
        ['description' => '<p>Si puliscono le scale e il cortile: si prega di non lasciare le biciclette sui pianerottoli.</p>']);
    $disinfestazione = pagData('Disinfestazione', '2027-02-03 00:00:00', '2027-02-03 23:59:00', [$this->roma]);
    $riunione = pagData('Riunione dei consiglieri', '2027-03-20 18:30:00', '2027-03-20 18:30:00', [$this->roma], ['description' => 'Tutti invitati.']);
    $rata = pagRata($this, $this->marta, 1, '2027-01-31', 30000);

    $props = pagAgenda($this, $this->marta);

    expect($props)->toHaveKeys(['palazzi', 'scelto', 'palazzo', 'oggi', 'filtro', 'cerca', 'ordine', 'conteggi', 'voci', 'giorni_calendario', 'ha_mesi_dopo',
        'mesi_dopo', 'mostra_tutti_mesi', 'prossima_rata', 'calendario_url', 'nuova_href', 'conteggi_menu'])
        // L'altro palazzo nel vuoto non arriva più: la pagina non lo leggeva (decisione 1538 (8), tappa 16).
        ->and($props)->not->toHaveKey('altro_condominio')
        ->and($props['palazzo'])->toBe('Condominio Via Roma 12')
        ->and($props['oggi'])->toBe('2027-01-13')
        ->and($props['filtro'])->toBe('prossimi')
        ->and($props['cerca'])->toBe('')
        ->and($props['ordine'])->toBe('vicina')
        ->and($props['conteggi'])->toBe(['mese' => 2, 'prossimi' => 4, 'rate' => 1, 'palazzo' => 3])
        ->and(collect($props['voci'])->pluck('id')->all())->toBe(['ev-' . $pulizia->id, 'rata-' . $rata->id, 'ev-' . $disinfestazione->id])
        ->and($props['ha_mesi_dopo'])->toBeTrue()
        ->and($props['mesi_dopo'])->toBe(1)
        ->and($props['mostra_tutti_mesi'])->toBeFalse()
        ->and($props['giorni_calendario'])->toBe([
            ['giorno' => '2027-01-14', 'tipi' => ['condominio']], ['giorno' => '2027-01-31', 'tipi' => ['rata']],
            ['giorno' => '2027-02-03', 'tipi' => ['condominio']], ['giorno' => '2027-03-20', 'tipi' => ['condominio']],
        ])
        ->and($props['calendario_url'])->toBe(route('user.eventi.calendario', ['condominio' => $this->roma->id]))
        ->and($props['nuova_href'])->toBeNull()
        ->and($props['conteggi_menu'])->toBe(['assemblee' => 0, 'documenti' => 0]);

    expect($props['voci'][0])->toBe([
        'id' => 'ev-' . $pulizia->id, 'tipo' => 'condominio', 'giorno' => '2027-01-14', 'mese' => '2027-01', 'giorno_numero' => '14', 'mese_corto' => 'GEN',
        'settimana' => 'gio', 'titolo' => 'Pulizia delle scale', 'non_uscita' => null,
        'dettaglio' => 'dalle 9 alle 12 · Si puliscono le scale e il cortile: si prega di non lasciare…',
        // Tappa 5, rilievo V1: `richiesta_del_credito` (la segnalazione era la richiesta «Usa il credito»), falso per una data.
        'importo' => null, 'stato_rata' => null, 'richiesta_del_credito' => false, 'href' => null, 'azione' => null, 'promemoria' => null, 'segnalabile' => false,
        // Decisione 1538: `coperta` (la rata coperta dal credito) c'è in ogni voce della pagina, falso per una data.
        'coperta' => false,
        // Tappa 5, rilievo V3: `paga_il_credito` (il credito paga tutta la rata adesso), falso per una data.
        'paga_il_credito' => false,
        // Tappa 14: l'orario per il piede, la descrizione intera (la scheda la taglia), il `.ics` della sola voce.
        'orario' => 'dalle 9 alle 12',
        'descrizione' => 'Si puliscono le scale e il cortile: si prega di non lasciare le biciclette sui pianerottoli.',
        'unita' => '', 'posizione_href' => null,
        'calendario_url' => route('user.eventi.calendario', ['condominio' => $this->roma->id, 'voce' => 'ev-' . $pulizia->id]),
        // Tappa 16: Marta, condòmina con i permessi di serie, non cambia la data dello studio; «Tutta la serie» c'è solo per una data che si ripete.
        'modifica_href' => null,
        'modifica_serie_href' => null,
    ])
        ->and($props['voci'][1])->toMatchArray([
            'tipo' => 'rata', 'titolo' => 'Rata 1 · gestione ordinaria 2026/2027', 'dettaglio' => 'Interno 3', 'importo' => 30000, 'stato_rata' => 'da_pagare',
            'segnalabile' => true, 'settimana' => 'dom', 'orario' => '', 'descrizione' => '', 'unita' => 'Interno 3',
            'posizione_href' => route('user.posizione', ['condominio' => $this->roma->id]),
        ])
        ->and($props['voci'][1]['promemoria'])->toMatchArray(['id' => $rata->id, 'title' => 'Scadenza rata 1 - Preventivo 2026/2027'])
        ->and($props['voci'][2]['dettaglio'])->toBe('in giornata');

    // «Mostra anche i mesi dopo»: marzo, con l'orario e la descrizione breve senza il punto.
    $tutti = pagAgenda($this, $this->marta, ['mesi' => 'tutti']);
    expect(collect($tutti['voci'])->pluck('id')->all())->toBe(['ev-' . $pulizia->id, 'rata-' . $rata->id, 'ev-' . $disinfestazione->id, 'ev-' . $riunione->id])
        ->and($tutti['ha_mesi_dopo'])->toBeFalse()
        ->and($tutti['mesi_dopo'])->toBe(0)
        ->and($tutti['mostra_tutti_mesi'])->toBeTrue()
        ->and($tutti['voci'][3]['dettaglio'])->toBe('alle 18:30 · Tutti invitati');

    // Le caselle: le sole rate, le sole date del palazzo, questo mese; i numeri restano gli stessi.
    $rate = pagAgenda($this, $this->marta, ['filtro' => 'rate']);
    expect(collect($rate['voci'])->pluck('id')->all())->toBe(['rata-' . $rata->id])
        ->and($rate['ha_mesi_dopo'])->toBeFalse()
        ->and($rate['conteggi'])->toBe(['mese' => 2, 'prossimi' => 4, 'rate' => 1, 'palazzo' => 3])
        ->and(collect(pagAgenda($this, $this->marta, ['filtro' => 'palazzo', 'mesi' => 'tutti'])['voci'])->pluck('tipo')->unique()->all())->toBe(['condominio'])
        ->and(collect(pagAgenda($this, $this->marta, ['filtro' => 'mese'])['voci'])->pluck('id')->all())->toBe(['ev-' . $pulizia->id, 'rata-' . $rata->id])
        // Una casella sconosciuta (anche «tutto» di prima) torna a «Prossimi».
        ->and(pagAgenda($this, $this->marta, ['filtro' => 'tutto'])['filtro'])->toBe('prossimi');
});

test('le rate: la pagata resta fino alla scadenza (P1), la prossima è la più vecchia da pagare anche scaduta (P2), la non richiesta non si segnala', function () {
    $saldo = pagRata($this, $this->marta, 0, '2026-12-01', 5000, ['status' => 'paid', 'importo_pagato' => 5000, 'importo_restante' => 0]);
    $scaduta = pagRata($this, $this->marta, 1, '2026-12-31', 30000);
    $pagata = pagRata($this, $this->marta, 2, '2027-01-31', 30000, ['status' => 'paid', 'importo_pagato' => 30000, 'importo_restante' => 0]);
    $nonRichiesta = pagRata($this, $this->marta, 3, '2027-02-28', 30000, ['is_emitted' => false]);
    $segnalata = pagRata($this, $this->marta, 4, '2027-02-28', 30000, ['status' => 'reported']);

    $props = pagAgenda($this, $this->marta);
    // «Prossimi» è da oggi: la rata scaduta non c'è, sta in «Le mie rate» (scelta 8 della tappa 14).
    expect(collect($props['voci'])->pluck('id')->all())->toBe(['rata-' . $pagata->id, 'rata-' . $nonRichiesta->id, 'rata-' . $segnalata->id])
        ->and($props['conteggi'])->toBe(['mese' => 1, 'prossimi' => 3, 'rate' => 4, 'palazzo' => 0]);
    $voci = collect(pagAgenda($this, $this->marta, ['filtro' => 'rate'])['voci'])->keyBy('id');

    // La rata 0 pagata e scaduta non c'è più; la rata 2 pagata e non ancora scaduta sì.
    expect($voci->keys()->all())->toBe(['rata-' . $scaduta->id, 'rata-' . $pagata->id, 'rata-' . $nonRichiesta->id, 'rata-' . $segnalata->id])
        ->and($voci->has('rata-' . $saldo->id))->toBeFalse()
        ->and($voci['rata-' . $scaduta->id])->toMatchArray(['stato_rata' => 'scaduta', 'importo' => 30000, 'segnalabile' => true])
        ->and($voci['rata-' . $pagata->id])->toMatchArray(['stato_rata' => null, 'importo' => 30000, 'dettaglio' => 'Interno 3 · pagata', 'segnalabile' => false])
        ->and($voci['rata-' . $nonRichiesta->id])->toMatchArray(['stato_rata' => 'non_emessa', 'segnalabile' => false,
            'dettaglio' => 'Interno 3 · lo studio la chiederà più avanti'])
        ->and($voci['rata-' . $segnalata->id])->toMatchArray(['stato_rata' => 'in_verifica', 'segnalabile' => false]);

    // La prossima rata è la scaduta, con i giorni passati in negativo.
    expect(collect($props['prossima_rata'])->except('promemoria')->all())->toBe([
        'titolo' => 'Rata 1', 'descrizione' => 'Gestione ordinaria 2026/2027', 'importo' => 30000, 'scadenza' => '2026-12-31', 'giorni_mancanti' => -13,
        // «La mia posizione» del palazzo della rata (tappa 13).
        'stato' => 'scaduta', 'posizione_href' => route('user.posizione', ['condominio' => $this->roma->id]), 'segnalabile' => true,
    ])
        ->and($props['prossima_rata']['promemoria']['id'])->toBe($scaduta->id);

    // Pagata anche la scaduta, la prossima è la segnalata in verifica: la non richiesta non lo è mai.
    $scaduta->forceFill(['meta' => ['status' => 'paid', 'importo_restante' => 0] + $scaduta->meta])->saveQuietly();
    expect(pagAgenda($this, $this->marta)['prossima_rata'])->toMatchArray(['titolo' => 'Rata 4', 'stato' => 'in_verifica', 'giorni_mancanti' => 46]);

    // Nella Casa le date da oggi, con l'importo e lo stato della rata.
    expect(collect(pagCasa($this, $this->marta)['agenda'])->map(fn (array $d) => [$d['id'], $d['dettaglio']])->all())->toBe([
        ['rata-' . $pagata->id, '€ 300,00 · pagata'],
        ['rata-' . $nonRichiesta->id, 'non ancora richiesta'],
        ['rata-' . $segnalata->id, '€ 300,00 · bonifico in verifica'],
    ]);
});

test('ciò che non è di Marta non si vede: né nell\'agenda, né nel .ics, né nella Casa; il palazzo non suo è un 404', function () {
    pagData('Pulizia delle scale', '2027-01-14 09:00:00', '2027-01-14 12:00:00', [$this->roma]);
    pagData('Visita del perito per Gino', '2027-01-15 10:00:00', '2027-01-15 11:00:00', [$this->roma],
        ['visibility' => VisibilityStatus::PRIVATE->value], [$this->gino]);
    pagData('Lettura dei contatori per Gino', '2027-01-16 10:00:00', '2027-01-16 11:00:00', [$this->roma], [], [$this->gino]);
    pagData('Sopralluogo riservato', '2027-01-17 10:00:00', '2027-01-17 11:00:00', [$this->roma], ['visibility' => VisibilityStatus::HIDDEN->value]);
    pagData('Festa proposta dal vicino', '2027-01-18 18:00:00', '2027-01-18 20:00:00', [$this->roma], ['is_approved' => false]);
    pagData('Potatura ai Pini', '2027-01-19 08:00:00', '2027-01-19 12:00:00', [$this->pini]);
    $rataDiGino = pagRata($this, $this->gino, 1, '2027-01-31', 45000);
    $estranei = ['Visita del perito per Gino', 'Lettura dei contatori per Gino', 'Sopralluogo riservato', 'Festa proposta dal vicino', 'Potatura ai Pini',
        'Scadenza rata 1', 'Rata 1', '450,00'];

    $agenda = json_encode(pagAgenda($this, $this->marta, ['mesi' => 'tutti']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $ics = pagIcs($this, $this->marta);
    $casa = json_encode(pagCasa($this, $this->marta)['agenda'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    foreach (['agenda' => $agenda, 'ics' => $ics, 'casa' => $casa] as $dove => $testo) {
        expect($testo)->toContain('Pulizia delle scale');
        foreach ($estranei as $estraneo) {
            expect(str_contains($testo, $estraneo))->toBeFalse("{$dove}: c'è «{$estraneo}»");
        }
    }
    expect(substr_count($ics, 'BEGIN:VEVENT'))->toBe(1);

    // Gino trova la sua data privata, quella a lui e la sua rata, nell'agenda e nel suo calendario.
    $diGino = pagIcs($this, $this->gino);
    expect($diGino)->toContain('SUMMARY:Visita del perito per Gino')->toContain('SUMMARY:Lettura dei contatori per Gino')
        ->toContain('UID:rata-' . $rataDiGino->id . '@')
        ->and(substr_count($diGino, 'BEGIN:VEVENT'))->toBe(4);

    // Il palazzo dei Pini non è di Marta: 404 sull'agenda e sul calendario, e il palazzo scelto non cambia.
    $this->actingAs($this->marta)->get(route('user.eventi.index', ['condominio' => $this->pini->id]))->assertNotFound();
    $this->actingAs($this->marta)->get(route('user.eventi.calendario', ['condominio' => $this->pini->id]))->assertNotFound();
    expect(pagAgenda($this, $this->marta)['scelto'])->toBe($this->roma->id);
});

test('niente voci delle segnalazioni (1486): l\'intervento legato a una segnalazione non è nell\'agenda, nel .ics né nella Casa', function () {
    $segnalazione = Segnalazione::create([
        'subject' => 'Perdita in cantina', 'description' => 'Acqua sul pavimento', 'priority' => 'alta', 'stato' => 'aperta', 'condominio_id' => $this->roma->id,
        'created_by' => $this->marta->id, 'is_private' => false, 'is_published' => true, 'is_approved' => true, 'is_featured' => false, 'can_comment' => true,
    ]);
    pagData("Intervento dell'idraulico", '2027-01-20 09:00:00', '2027-01-20 10:00:00', [$this->roma],
        ['eventable_type' => $segnalazione->getMorphClass(), 'eventable_id' => $segnalazione->id], [$this->marta]);
    pagData('Pulizia delle scale', '2027-01-14 09:00:00', '2027-01-14 12:00:00', [$this->roma]);

    $agenda = pagAgenda($this, $this->marta);
    expect(collect($agenda['voci'])->pluck('titolo')->all())->toBe(['Pulizia delle scale'])
        ->and($agenda['conteggi']['prossimi'])->toBe(1)
        ->and(pagIcs($this, $this->marta))->not->toContain('idraulico')
        ->and(collect(pagCasa($this, $this->marta)['agenda'])->pluck('titolo')->all())->toBe(['Pulizia delle scale']);
});

test('la guida di «Nel mio calendario» dice ciò che il .ics porta: le date dell\'agenda, con le rate, anche quelle scadute e non pagate', function () {
    pagData('Pulizia delle scale', '2027-01-14 09:00:00', '2027-01-14 12:00:00', [$this->roma]);
    $scaduta = pagRata($this, $this->marta, 1, '2026-11-30', 30000);

    $ics = pagIcs($this, $this->marta);

    expect($ics)->toContain('UID:rata-' . $scaduta->id . '@')
        ->and($ics)->toContain('DTSTART;VALUE=DATE:20261130')
        ->and(substr_count($ics, 'BEGIN:VEVENT'))->toBe(2);

    $frase = fn (string $chiave, string $lingua): string => collect(\Illuminate\Support\Arr::dot(require lang_path("{$lingua}/portale.php")))
        ->filter(fn ($testo, string $dove) => str_ends_with($dove, $chiave))->sole();
    foreach (['it' => 'le date dell\'agenda, rate comprese', 'en' => 'instalments included', 'es' => 'cuotas incluidas', 'pt' => 'quotas incluídas'] as $lingua => $attesa) {
        expect($frase('agenda.calendario.testo', $lingua))->toContain($attesa);
        // La guida dei documenti nomina la casella dei nuovi come la chiama la pagina.
        expect($frase('documenti.guida.nuovi.testo', $lingua))->toContain('«' . $frase('documenti.nuovi_titolo', $lingua) . '»');
    }
});

test('il .ics è a giornata intera, con l\'orario nella descrizione (P6), righe piegate a 75 byte e gli a capo della norma', function () {
    pagData('Pulizia delle scale; cortile, androne', '2027-01-14 09:00:00', '2027-01-14 12:00:00', [$this->roma],
        ['description' => 'Si puliscono le scale e il cortile: si prega di non lasciare le biciclette sui pianerottoli.']);
    pagData('Riunione dei consiglieri', '2027-03-20 18:30:00', '2027-03-20 18:30:00', [$this->roma]);
    $rata = pagRata($this, $this->marta, 1, '2027-01-31', 30000);

    $ics = pagIcs($this, $this->marta);
    $righe = explode("\r\n", rtrim($ics, "\r\n"));

    expect($righe[0])->toBe('BEGIN:VCALENDAR')
        ->and(end($righe))->toBe('END:VCALENDAR')
        ->and($ics)->toContain("X-WR-CALNAME:Condominio Via Roma 12\r\n")
        // Tutti i mesi, non solo i due che la pagina mostra subito.
        ->and(substr_count($ics, 'BEGIN:VEVENT'))->toBe(3)
        ->and($ics)->toContain("DTSTART;VALUE=DATE:20270114\r\nDTEND;VALUE=DATE:20270115\r\n")
        ->and($ics)->toContain('SUMMARY:Pulizia delle scale\; cortile\, androne')
        ->and($ics)->toContain('UID:rata-' . $rata->id . '@')
        ->and($ics)->toContain('DESCRIPTION:€ 300\,00 · Interno 3')
        ->and(str_replace("\r\n ", '', $ics))->toContain('DESCRIPTION:dalle 9 alle 12 · Si puliscono le scale e il cortile: si prega di non lasciare…')
        ->and(str_replace("\r\n ", '', $ics))->toContain('DESCRIPTION:alle 18:30');
    foreach ($righe as $riga) {
        expect(strlen($riga))->toBeLessThanOrEqual(75)->and(mb_check_encoding($riga, 'UTF-8'))->toBeTrue();
    }

    // Senza sessione si va all'accesso; senza «Vede gli eventi» è negato.
    auth()->logout();
    $this->get(route('user.eventi.calendario'))->assertRedirect(route('login'));
    $senza = User::factory()->create(['email_verified_at' => now()]);
    Anagrafica::create(['user_id' => $senza->id, 'nome' => 'Senza Agenda', 'indirizzo' => 'Via Roma 12'])->condomini()->attach($this->roma->id);
    $this->actingAs($senza->fresh())->get(route('user.eventi.calendario'))->assertForbidden();
    $this->actingAs($senza->fresh())->get(route('user.eventi.index'))->assertForbidden();
});

test('con due palazzi l\'agenda è del palazzo scelto, la rata di un palazzo lasciato sta in tutti e due, il vuoto non propone l\'altro palazzo', function () {
    $pini = pagData('Potatura ai Pini', '2027-01-19 08:00:00', '2027-01-19 12:00:00', [$this->pini]);
    $altro = Condominio::factory()->create(['nome' => 'Condominio Corso Italia 3']);
    $lasciata = pagRata($this, $this->luigi, 1, '2027-01-31', 20000, [], $altro);

    $roma = pagAgenda($this, $this->luigi, ['condominio' => $this->roma->id]);
    $diPini = pagAgenda($this, $this->luigi, ['condominio' => $this->pini->id]);

    expect(collect($roma['voci'])->pluck('id')->all())->toBe(['rata-' . $lasciata->id])
        ->and(collect($diPini['voci'])->pluck('id')->all())->toBe(['ev-' . $pini->id, 'rata-' . $lasciata->id])
        ->and($roma)->not->toHaveKey('altro_condominio')
        ->and($diPini['palazzo'])->toBe('Condominio Via dei Pini 3')
        // Il palazzo lasciato non torna fra i palazzi; la rata è di Luigi, e il suo promemoria dice di quale palazzo è.
        ->and(collect($roma['palazzi'])->pluck('nome')->all())->toBe(['Condominio Via Roma 12', 'Condominio Via dei Pini 3'])
        ->and($roma['voci'][0]['promemoria']['meta']['condominio_nome'])->toBe('Condominio Corso Italia 3');

    // Senza la rata, Via Roma è vuota e non propone più i Pini (decisione 1538 (8)).
    $lasciata->delete();
    $vuota = pagAgenda($this, $this->luigi, ['condominio' => $this->roma->id]);
    expect($vuota['voci'])->toBe([])
        ->and($vuota)->not->toHaveKey('altro_condominio')
        ->and($vuota['calendario_url'])->toBeNull();
});

test('chi ha il pannello e un\'anagrafica vede nel portale solo ciò che vede un condòmino, e il pulsante della nuova data se la può scrivere', function () {
    Anagrafica::create(['user_id' => $this->admin->id, 'nome' => 'Laura Studio', 'indirizzo' => 'Via Roma 12'])->condomini()->attach($this->roma->id);
    pagData('Pulizia delle scale', '2027-01-14 09:00:00', '2027-01-14 12:00:00', [$this->roma]);
    pagData('Visita del perito per Gino', '2027-01-15 10:00:00', '2027-01-15 11:00:00', [$this->roma],
        ['visibility' => VisibilityStatus::PRIVATE->value], [$this->gino]);
    pagData('Sopralluogo riservato', '2027-01-17 10:00:00', '2027-01-17 11:00:00', [$this->roma], ['visibility' => VisibilityStatus::HIDDEN->value]);
    pagRata($this, $this->gino, 1, '2027-01-31', 45000);

    $props = pagAgenda($this, $this->admin->fresh(), ['mesi' => 'tutti']);

    expect(collect($props['voci'])->pluck('titolo')->all())->toBe(['Pulizia delle scale'])
        ->and($props['nuova_href'])->toBe(route('user.eventi.create'))
        ->and(substr_count(pagIcs($this, $this->admin->fresh()), 'BEGIN:VEVENT'))->toBe(1);

    // Il condòmino con il permesso di scrivere una data ha il pulsante.
    $this->marta->givePermissionTo(Permission::CREATE_EVENTS->value);
    expect(pagAgenda($this, $this->marta->fresh())['nuova_href'])->toBe(route('user.eventi.create'));
});

test('tappa 14: la ricerca conta anche le caselle, l\'ordine dalla più lontana, il .ics della sola voce; una voce non sua è un 404', function () {
    $pulizia = pagData('Pulizia delle scale', '2027-01-14 09:00:00', '2027-01-14 12:00:00', [$this->roma], ['description' => 'Ditta Lucente, androne compreso.']);
    $disinfestazione = pagData('Disinfestazione', '2027-02-03 00:00:00', '2027-02-03 23:59:00', [$this->roma]);
    $riunione = pagData('Riunione dei consiglieri', '2027-03-20 18:30:00', '2027-03-20 18:30:00', [$this->roma]);
    $rata = pagRata($this, $this->marta, 1, '2027-01-31', 30000);
    $diGino = pagData('Visita del perito per Gino', '2027-01-15 10:00:00', '2027-01-15 11:00:00', [$this->roma],
        ['visibility' => VisibilityStatus::PRIVATE->value], [$this->gino]);

    // La ricerca guarda anche la descrizione e le unità della rata, senza badare alle maiuscole; i numeri sono quelli della ricerca.
    $lucente = pagAgenda($this, $this->marta, ['cerca' => '  LUCENTE ']);
    expect($lucente['cerca'])->toBe('LUCENTE')
        ->and(collect($lucente['voci'])->pluck('id')->all())->toBe(['ev-' . $pulizia->id])
        ->and($lucente['conteggi'])->toBe(['mese' => 1, 'prossimi' => 1, 'rate' => 0, 'palazzo' => 1])
        ->and(collect(pagAgenda($this, $this->marta, ['cerca' => 'interno 3'])['voci'])->pluck('id')->all())->toBe(['rata-' . $rata->id]);

    // «Dalla più lontana» rovescia le voci che si vedono; con i mesi dopo, la riunione di marzo è la prima.
    expect(collect(pagAgenda($this, $this->marta, ['ordine' => 'lontana'])['voci'])->pluck('id')->all())
        ->toBe(['ev-' . $disinfestazione->id, 'rata-' . $rata->id, 'ev-' . $pulizia->id])
        ->and(pagAgenda($this, $this->marta, ['ordine' => 'lontana', 'mesi' => 'tutti'])['voci'][0]['id'])->toBe('ev-' . $riunione->id)
        ->and(pagAgenda($this, $this->marta, ['ordine' => 'boh'])['ordine'])->toBe('vicina');

    // «Aggiungi al calendario»: il .ics della sola voce, con il suo nome; quella di Gino, o una che non c'è, è un 404 per Marta.
    $una = $this->actingAs($this->marta)->get(route('user.eventi.calendario', ['condominio' => $this->roma->id, 'voce' => 'rata-' . $rata->id]))->assertOk();
    expect($una->headers->get('Content-Disposition'))->toBe('attachment; filename="appuntamento.ics"')
        ->and(substr_count((string) $una->getContent(), 'BEGIN:VEVENT'))->toBe(1)
        ->and((string) $una->getContent())->toContain('UID:rata-' . $rata->id . '@');
    $this->actingAs($this->marta)->get(route('user.eventi.calendario', ['condominio' => $this->roma->id, 'voce' => 'ev-' . $diGino->id]))->assertNotFound();
    $this->actingAs($this->marta)->get(route('user.eventi.calendario', ['condominio' => $this->roma->id, 'voce' => 'ev-0']))->assertNotFound();
    $this->actingAs($this->marta)->get(route('user.eventi.calendario', ['condominio' => $this->roma->id, 'voce' => ['x']]))->assertNotFound();
    // Senza `voce` il calendario è quello di sempre.
    expect(substr_count(pagIcs($this, $this->marta), 'BEGIN:VEVENT'))->toBe(4);
});

test('tappa 14: con «I condòmini vedono la loro posizione» spento la rata non ha «Come pagare», e la Casa ha le stesse date di prima', function () {
    $rata = pagRata($this, $this->marta, 1, '2027-01-31', 30000);
    \App\Models\ImpostazioniCondominio::query()->where('condominio_id', $this->roma->id)->update(['portale_mostra_situazione' => false]);

    $voce = pagAgenda($this, $this->marta)['voci'][0];
    expect($voce)->toMatchArray(['id' => 'rata-' . $rata->id, 'importo' => null, 'stato_rata' => null, 'posizione_href' => null, 'segnalabile' => false])
        ->and(collect(pagCasa($this, $this->marta)['agenda'])->pluck('id')->all())->toBe(['rata-' . $rata->id]);
});

/** Le props della Casa del portale. */
function pagCasa($test, User $user): array
{
    return $test->actingAs($user)->get(route('user.dashboard'))->assertOk()->viewData('page')['props'];
}

test('tappa 16: «Modifica» nella voce solo per chi il controller apre il modulo, mai su una rata; la data che si ripete chiede «Solo quella» o «Tutta la serie»', function () {
    $pulizia = pagData('Pulizia delle scale', '2027-01-14 09:00:00', '2027-01-14 12:00:00', [$this->roma]);
    $trasloco = pagData('Trasloco al terzo piano', '2027-01-20 08:00:00', '2027-01-20 12:00:00', [$this->roma], ['created_by' => $this->marta->id]);
    $rata = pagRata($this, $this->marta, 1, '2027-01-31', 30000);
    $modifiche = fn (User $u) => collect(pagAgenda($this, $u->fresh())['voci'])->pluck('modifica_href', 'id')->all();

    // Marta con i permessi di serie del condòmino: nessuna «Modifica», neanche sulla data che ha scritto lei.
    expect(array_filter($modifiche($this->marta)))->toBe([]);

    // «Modifica proprie scadenze in agenda»: solo la sua, e il modulo si apre; quella dello studio no, e il modulo risponde 403.
    $this->marta->givePermissionTo(Permission::EDIT_OWN_EVENTS->value);
    expect($modifiche($this->marta))->toBe([
        'ev-' . $pulizia->id => null, 'ev-' . $trasloco->id => route('user.eventi.edit', ['evento' => $trasloco->id]), 'rata-' . $rata->id => null,
    ]);
    $this->actingAs($this->marta->fresh())->get(route('user.eventi.edit', ['evento' => $trasloco->id]))->assertOk();
    $this->actingAs($this->marta->fresh())->get(route('user.eventi.edit', ['evento' => $pulizia->id]))->assertForbidden();

    // «Modifica scadenza in agenda» senza pannello vale nel perimetro: Gino, a Roma, cambia le date del palazzo, anche quella scritta da Marta;
    // la rata di Marta non la vede.
    $this->gino->givePermissionTo(Permission::EDIT_EVENTS->value);
    expect($modifiche($this->gino))->toBe([
        'ev-' . $pulizia->id => route('user.eventi.edit', ['evento' => $pulizia->id]), 'ev-' . $trasloco->id => route('user.eventi.edit', ['evento' => $trasloco->id]),
    ]);

    // Laura dello studio, con il pannello e un'anagrafica a Roma: la pulizia sì; la sua rata no, anche se la policy di modifica le direbbe di sì,
    // perché la scadenza viene dal piano rate e si cambia là.
    Anagrafica::create(['user_id' => $this->admin->id, 'nome' => 'Laura Studio', 'indirizzo' => 'Via Roma 12'])->condomini()->attach($this->roma->id);
    $laura = $this->admin->fresh();
    $rataDiLaura = pagRata($this, $laura, 2, '2027-01-25', 12000);
    expect(\Illuminate\Support\Facades\Gate::forUser($laura)->allows('update', $rataDiLaura))->toBeTrue()
        ->and($modifiche($laura))->toMatchArray([
            'ev-' . $pulizia->id => route('user.eventi.edit', ['evento' => $pulizia->id]), 'rata-' . $rataDiLaura->id => null,
        ]);

    // Una data sola non ha «Tutta la serie».
    $serieDi = fn (User $u) => collect(pagAgenda($this, $u->fresh())['voci'])->pluck('modifica_serie_href', 'id')->all();
    expect($serieDi($this->marta)['ev-' . $trasloco->id])->toBeNull();

    // Una data che si ripete (scelta di Vincenzo del 19/12/2026, come nello studio): ogni giorno della serie ha «Solo quella», con la sua data e ora
    // nella forma che manda lo studio, e «Tutta la serie». I due moduli si aprono; quello della data sola parte dal 22, non dal 15.
    $turni = pagData('Turno delle pulizie del cortile', '2027-01-15 08:00:00', '2027-01-15 09:00:00', [$this->roma], ['created_by' => $this->marta->id]);
    $regola = (new \Recurr\Rule())->setStartDate(new \DateTime('2027-01-15 08:00:00', new \DateTimeZone('UTC')))->setTimezone('UTC')
        ->setFreq('WEEKLY')->setInterval(1)->setCount(2);
    $turni->update(['recurrence_id' => RicorrenzaEvento::create(['frequency' => 'weekly', 'interval' => 1, 'type' => 'rrule', 'rrule' => $regola->getString(),
        'timezone' => 'UTC'])->id]);
    $soloQuella = fn (string $quando) => route('user.eventi.edit', ['evento' => $turni->id, 'mode' => 'only_this', 'occurrence_date' => $quando]);
    $tutta = route('user.eventi.edit', ['evento' => $turni->id, 'mode' => 'all']);
    $diTurni = fn (array $mappa) => collect($mappa)->filter(fn ($href, string $id) => str_starts_with($id, 'ev-' . $turni->id . '-'))->all();
    expect($diTurni($modifiche($this->marta)))->toBe([
        'ev-' . $turni->id . '-20270115' => $soloQuella('2027-01-15T08:00:00.000000Z'),
        'ev-' . $turni->id . '-20270122' => $soloQuella('2027-01-22T08:00:00.000000Z'),
    ])->and(array_values(array_unique($diTurni($serieDi($this->marta)))))->toBe([$tutta]);
    $this->actingAs($this->marta->fresh())->get($tutta)->assertOk();
    $modulo = $this->actingAs($this->marta->fresh())->get($soloQuella('2027-01-22T08:00:00.000000Z'))->assertOk()->viewData('page')['props'];
    expect($modulo['mode'])->toBe('only_this')->and($modulo['evento']['start_time'])->toBe('2027-01-22T08:00');

    // Salvato con «Solo quella», cambia il 22 e il 15 resta com'era.
    $categoria = \App\Models\CategoriaEvento::create(['name' => 'Pulizie', 'description' => 'Pulizie del palazzo']);
    $this->actingAs($this->marta->fresh())->put(route('user.eventi.update', $turni->id), [
        'title' => 'Turno del cortile spostato', 'description' => null, 'start_time' => '2027-01-22T10:00', 'end_time' => '2027-01-22T11:00',
        'category_id' => $categoria->id, 'condomini_ids' => [$this->roma->id], 'mode' => 'only_this', 'occurrence_date' => '2027-01-22T08:00:00.000000Z',
    ])->assertSessionHasNoErrors()->assertRedirect();
    $titoli = collect(pagAgenda($this, $this->marta->fresh())['voci'])->filter(fn (array $v) => in_array(substr((string) $v['giorno'], 0, 10), ['2027-01-15', '2027-01-22'], true))
        ->map(fn (array $v) => $v['giorno'] . ' ' . $v['titolo'])->values()->all();
    expect($titoli)->toBe(['2027-01-15 Turno delle pulizie del cortile', '2027-01-22 Turno del cortile spostato']);

    // La Casa non ha il pulsante.
    expect(collect(pagCasa($this, $this->marta->fresh())['agenda'])->contains(fn (array $v) => array_key_exists('modifica_href', $v)))->toBeFalse();
});
