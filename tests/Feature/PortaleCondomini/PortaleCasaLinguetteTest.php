<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # I numeri delle linguette della Casa (1.13.0-beta.5, tappa 14; decisione 1521, Casa G; scelte D2, D3, D5; decisione 1493)
 *
 * Oggi è il 20 novembre 2026. Marta e Gino abitano nel Condominio Via Roma 12, Luigi in Via Roma e in Via dei Pini 3.
 * - La Casa ha una scheda con «Bacheca · Segnalazioni · Agenda · Documenti»; `linguette` porta il numero di ognuna. Le righe arrivano troncate (cinque
 *   comunicazioni, cinque segnalazioni, quattro date, quattro documenti), quindi i numeri li conta il server, senza il tetto delle righe.
 * - **Bacheca**: le comunicazioni da leggere e da confermare, ognuna una volta; con le aperture registrate, una aperta e non da confermare è letta.
 * - **Segnalazioni**: «Le tue» aperte o in lavorazione; le risolte non sono né nel numero né nelle righe (D3).
 * - **Agenda**: tutte le date da oggi, non le quattro che si vedono (D5).
 * - **Documenti**: i documenti nuovi, come il numero del menu.
 * - Una linguetta è `null` solo senza il permesso del suo riquadro (1493); i numeri sono del palazzo scelto, mai di un altro.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Models\Anagrafica;
use App\Models\CategoriaDocumento;
use App\Models\Comunicazione;
use App\Models\ComunicazioneLettura;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Evento;
use App\Models\Segnalazione;
use App\Models\User;
use App\Settings\GeneralSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role as RuoloSpatie;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();
    Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00'));

    $this->roma = Condominio::factory()->create(['nome' => 'Condominio Via Roma 12']);
    $this->pini = Condominio::factory()->create(['nome' => 'Condominio Via dei Pini 3']);
    $this->marta = pclCondomino('marta@example.com', 'Marta Acciaioli', [$this->roma]);
    $this->gino = pclCondomino('gino@example.com', 'Gino Rossi', [$this->roma]);
    $this->luigi = pclCondomino('luigi@example.com', 'Luigi Verdi', [$this->roma, $this->pini]);
    $this->admin = User::factory()->create(['name' => 'Laura Studio', 'email' => 'laura@example.com', 'email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
});

afterEach(fn () => Carbon::setTestNow());

function pclCondomino(string $email, string $nome, array $palazzi, ?string $ruolo = null): User
{
    $user = User::factory()->create(['name' => $nome, 'email' => $email, 'email_verified_at' => now()]);
    $user->assignRole($ruolo ?? Role::UTENTE->value);
    Anagrafica::create(['user_id' => $user->id, 'nome' => $nome, 'indirizzo' => 'Via Roma 12', 'email' => null])
        ->condomini()->attach(array_map(fn (Condominio $c) => $c->id, $palazzi));

    return $user->fresh();
}

function pclComunicazione(User $autore, array $palazzi, string $oggetto, string $uscita, array $campi = [], array $persone = []): Comunicazione
{
    $c = Comunicazione::create($campi + [
        'subject' => $oggetto, 'description' => '<p>Martedì dalle 9 alle 12.</p>', 'priority' => 'media', 'created_by' => $autore->id,
        'is_private' => false, 'is_published' => true, 'is_approved' => true, 'is_featured' => false, 'can_comment' => true,
        'commenti_moderati' => false, 'chiedi_presa_visione' => false,
    ]);
    $c->condomini()->attach(array_map(fn (Condominio $p) => $p->id, $palazzi));
    if ($persone !== []) {
        $c->anagrafiche()->attach(array_map(fn (User $u) => $u->anagrafica->id, $persone));
    }
    $c->forceFill(['pubblicata_il' => $uscita, 'created_at' => $uscita])->saveQuietly();

    return $c->fresh();
}

function pclSegnalazione(User $autore, Condominio $palazzo, string $oggetto, string $giorno, array $campi = [], array $persone = []): Segnalazione
{
    $s = Segnalazione::create($campi + [
        'subject' => $oggetto, 'description' => 'Resta accostato anche dopo la spinta.', 'priority' => 'media', 'stato' => 'aperta',
        'condominio_id' => $palazzo->id, 'created_by' => $autore->id, 'is_private' => false, 'is_published' => true, 'is_approved' => true,
        'is_featured' => false, 'can_comment' => true, 'commenti_moderati' => false,
    ]);
    $s->anagrafiche()->attach(array_map(fn (User $u) => $u->anagrafica->id, $persone));
    $s->forceFill(array_intersect_key($campi, array_flip(['presa_in_carico_il', 'chiusa_il'])) + ['created_at' => $giorno, 'updated_at' => $giorno])->saveQuietly();

    return $s->fresh();
}

/** Una data del palazzo, pubblica e approvata. */
function pclData(User $autore, Condominio $palazzo, string $titolo, string $inizio): Evento
{
    $e = Evento::create([
        'title' => $titolo, 'description' => null, 'start_time' => $inizio, 'end_time' => Carbon::parse($inizio)->addHour(),
        'created_by' => $autore->id, 'visibility' => VisibilityStatus::PUBLIC->value, 'is_approved' => true,
    ]);
    $e->condomini()->attach($palazzo->id);

    return $e->fresh();
}

function pclCasa($test, User $user, array $query = []): array
{
    $pagina = $test->actingAs($user)->get(route('user.dashboard', $query))->assertOk()->viewData('page');
    expect($pagina['component'])->toBe('portale/Casa');

    return $pagina['props'];
}

test('la bacheca conta le da leggere e le da confermare oltre le cinque righe, ognuna una volta; né le lette né le proprie né quelle di un altro palazzo', function () {
    // Sette da leggere, una da confermare, una già confermata, una di Marta, una solo per Gino, una dei Pini.
    collect(range(1, 7))->each(fn (int $n) => pclComunicazione($this->admin, [$this->roma], "Avviso {$n}", "2026-11-0{$n} 09:00:00"));
    pclComunicazione($this->admin, [$this->roma], 'Convocazione assemblea', '2026-11-12 09:00:00', ['chiedi_presa_visione' => true]);
    $confermata = pclComunicazione($this->admin, [$this->roma], 'Pulizia delle scale', '2026-11-11 09:00:00', ['chiedi_presa_visione' => true]);
    ComunicazioneLettura::create(['comunicazione_id' => $confermata->id, 'user_id' => $this->marta->id, 'aperta_il' => now(), 'presa_visione_il' => now()]);
    pclComunicazione($this->marta, [$this->roma], 'La bici in cortile', '2026-11-08 09:00:00');
    pclComunicazione($this->admin, [$this->roma], 'Il tuo sollecito', '2026-11-19 09:00:00', [], [$this->gino]);
    pclComunicazione($this->admin, [$this->pini], 'Solo ai Pini', '2026-11-18 09:00:00');

    $casa = pclCasa($this, $this->marta);

    // Le cinque righe ne mostrano tre da leggere o da confermare; il numero è quello vero: 7 da leggere + 1 da confermare.
    expect(collect($casa['bacheca'])->pluck('stato')->all())->toBe(['da_confermare', 'letta', 'letta', 'da_leggere', 'da_leggere'])
        ->and($casa['linguette']['bacheca'])->toBe(8);
});

test('con le aperture registrate una comunicazione aperta è letta, tranne quella che chiede la conferma: il numero segue la riga', function () {
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->comunicazioni_registra_aperture = true;
    $impostazioni->save();
    $aperta = pclComunicazione($this->admin, [$this->roma], 'Orari dello studio', '2026-11-10 09:00:00');
    $daConfermare = pclComunicazione($this->admin, [$this->roma], 'Convocazione assemblea', '2026-11-12 09:00:00', ['chiedi_presa_visione' => true]);
    pclComunicazione($this->admin, [$this->roma], 'Chiusura del cortile', '2026-11-13 09:00:00');
    ComunicazioneLettura::create(['comunicazione_id' => $aperta->id, 'user_id' => $this->marta->id, 'aperta_il' => now()]);
    ComunicazioneLettura::create(['comunicazione_id' => $daConfermare->id, 'user_id' => $this->marta->id, 'aperta_il' => now()]);

    $casa = pclCasa($this, $this->marta);

    expect(collect($casa['bacheca'])->pluck('stato', 'titolo')->all())->toBe([
        'Chiusura del cortile' => 'da_leggere', 'Convocazione assemblea' => 'da_confermare', 'Orari dello studio' => 'letta',
    ])->and($casa['linguette']['bacheca'])->toBe(2);

    // Con le aperture spente la stessa aperta torna «da leggere», nella riga e nel numero.
    $impostazioni->comunicazioni_registra_aperture = false;
    $impostazioni->save();
    $casa = pclCasa($this, $this->marta);
    expect(collect($casa['bacheca'])->pluck('stato', 'titolo')->get('Orari dello studio'))->toBe('da_leggere')
        ->and($casa['linguette']['bacheca'])->toBe(3);
});

test('le segnalazioni: righe e numero sono «Le tue» aperte o in lavorazione; la risolta resta in «Vedi tutte» (D3)', function () {
    $aperta = pclSegnalazione($this->marta, $this->roma, 'Il portone non chiude', '2026-11-10 09:00:00');
    $presa = pclSegnalazione($this->marta, $this->roma, 'Luce delle scale', '2026-11-12 09:00:00', ['stato' => 'in lavorazione', 'presa_in_carico_il' => '2026-11-13 09:00:00']);
    pclSegnalazione($this->marta, $this->roma, 'Perdita in cantina', '2026-11-02 09:00:00', ['stato' => 'chiusa', 'chiusa_il' => '2026-11-18 09:00:00']);
    $aMarta = pclSegnalazione($this->gino, $this->roma, 'Il citofono di Marta', '2026-11-14 09:00:00', [], [$this->marta]);
    pclSegnalazione($this->gino, $this->roma, 'Il cancello del box', '2026-11-15 09:00:00');
    foreach (range(1, 4) as $n) {
        pclSegnalazione($this->marta, $this->roma, "Lampadina {$n}", "2026-11-0{$n} 09:00:00");
    }

    $casa = pclCasa($this, $this->marta);
    $tutte = $this->actingAs($this->marta)->get(route('user.segnalazioni.index', ['scheda' => 'tue', 'stato' => 'tutte']))->assertOk()
        ->viewData('page')['props']['segnalazioni'];

    // Sette non risolte fra «Le tue» dell'elenco: il numero è sette, le righe le prime cinque dalla più recente, come l'elenco.
    expect(collect($tutte)->where('stato', '!=', 'chiusa')->count())->toBe(7)
        ->and($casa['linguette']['segnalazioni'])->toBe(7)
        ->and(collect($casa['segnalazioni'])->pluck('titolo')->all())
        ->toBe(['Il citofono di Marta', 'Luce delle scale', 'Il portone non chiude', 'Lampadina 4', 'Lampadina 3'])
        ->and(collect($casa['segnalazioni'])->pluck('stato')->unique()->sort()->values()->all())->toBe(['aperta', 'in_lavorazione'])
        ->and(collect($casa['segnalazioni'])->pluck('titolo')->all())->not->toContain('Perdita in cantina')
        ->and(collect($casa['segnalazioni'])->pluck('id')->all())->toContain($aperta->id, $presa->id, $aMarta->id)
        // La riga «presa in carico dallo studio» resta (D4).
        ->and(collect($casa['segnalazioni'])->firstWhere('id', $presa->id)['dettaglio'])->toBe('Dal 12/11 · presa in carico dallo studio');
});

test('l\'agenda conta tutte le date da oggi, non solo le quattro della Casa (D5); i documenti come il menu', function () {
    foreach (['2026-11-21 09:00:00', '2026-11-25 09:00:00', '2026-12-02 18:30:00', '2026-12-10 09:00:00', '2027-01-14 09:00:00', '2027-02-03 09:00:00'] as $n => $inizio) {
        pclData($this->admin, $this->roma, 'Data ' . ($n + 1), $inizio);
    }
    pclData($this->admin, $this->roma, 'Già passata', '2026-11-18 09:00:00');
    pclData($this->admin, $this->pini, 'Solo ai Pini', '2026-11-22 09:00:00');
    $verbali = CategoriaDocumento::where('name', 'Verbali')->firstOrFail();
    foreach (range(1, 5) as $n) {
        $d = Documento::create(['name' => "Verbale {$n}", 'description' => null, 'path' => "documenti/v{$n}.pdf", 'mime_type' => 'application/pdf',
            'file_size' => 10, 'created_by' => $this->admin->id, 'is_published' => true, 'is_approved' => true]);
        $d->categorie()->attach($verbali->id);
        $d->condomini()->attach($this->roma->id);
    }

    $casa = pclCasa($this, $this->marta);

    expect(collect($casa['agenda'])->pluck('titolo')->all())->toBe(['Data 1', 'Data 2', 'Data 3', 'Data 4'])
        ->and($casa['linguette']['agenda'])->toBe(6)
        ->and($casa['documenti'])->toHaveCount(4)
        ->and($casa['linguette']['documenti'])->toBe(5)
        ->and($casa['linguette']['documenti'])->toBe($casa['conteggi']['documenti']);

    // Le righe come nelle «Attività recenti» dello studio (decisione 1528): la data intera nel badge dell'agenda; il tipo, il peso, la
    // cartella e il giorno del documento.
    expect($casa['agenda'][0])->toMatchArray(['data' => '2026-11-21', 'tipo' => 'condominio', 'titolo' => 'Data 1'])
        ->and($casa['documenti'][0])->toMatchArray(['tipo' => 'pdf', 'peso' => 10, 'cartella' => 'Verbali'])
        ->and($casa['documenti'][0]['caricato_il'])->toMatch('/^\d{4}-\d{2}-\d{2}$/');
});

test('i numeri sono del palazzo scelto: Luigi in Via Roma non conta i Pini, e con i Pini scelti sì', function () {
    pclComunicazione($this->admin, [$this->roma], 'Orari dello studio', '2026-11-10 09:00:00');
    pclComunicazione($this->admin, [$this->pini], 'Chiusura del cortile', '2026-11-11 09:00:00');
    pclComunicazione($this->admin, [$this->pini], 'Potatura', '2026-11-12 09:00:00');
    pclSegnalazione($this->luigi, $this->pini, 'Il cancello', '2026-11-12 09:00:00');
    pclData($this->admin, $this->pini, 'Pulizia del cortile', '2026-11-25 09:00:00');

    expect(pclCasa($this, $this->luigi)['linguette'])->toBe(['bacheca' => 1, 'segnalazioni' => 0, 'agenda' => 0, 'documenti' => 0])
        ->and(pclCasa($this, $this->luigi, ['condominio' => $this->pini->id])['linguette'])
        ->toBe(['bacheca' => 2, 'segnalazioni' => 1, 'agenda' => 1, 'documenti' => 0]);
});

test('una linguetta è null solo senza il permesso del suo riquadro (1493); con tutto a zero i numeri sono zero, non null', function () {
    RuoloSpatie::findOrCreate('Solo agenda', 'web')->syncPermissions([Permission::VIEW_EVENTS->value]);
    RuoloSpatie::findOrCreate('Niente', 'web')->syncPermissions([]);

    $nuova = pclCasa($this, $this->marta);
    $soloAgenda = pclCasa($this, pclCondomino('a@example.com', 'Ada', [$this->roma], 'Solo agenda'));
    $niente = pclCasa($this, pclCondomino('n@example.com', 'Nino', [$this->roma], 'Niente'));

    expect($nuova['linguette'])->toBe(['bacheca' => 0, 'segnalazioni' => 0, 'agenda' => 0, 'documenti' => 0])
        ->and($soloAgenda['linguette'])->toBe(['bacheca' => null, 'segnalazioni' => null, 'agenda' => 0, 'documenti' => null])
        ->and($niente['linguette'])->toBe(['bacheca' => null, 'segnalazioni' => null, 'agenda' => null, 'documenti' => null]);
    foreach (['bacheca', 'segnalazioni', 'agenda', 'documenti'] as $riquadro) {
        expect($soloAgenda['linguette'][$riquadro] === null)->toBe($soloAgenda[$riquadro] === null, $riquadro);
    }
});
