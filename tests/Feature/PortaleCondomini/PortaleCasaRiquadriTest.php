<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # I riquadri della Casa del portale (1.13.0-beta.5, tappa 12; decisioni 1490, 1493, 1494, 1495, scelta B13)
 *
 * Oggi è il 20 novembre 2026. Marta e Gino abitano nel Condominio Via Roma 12, Luigi in Via Roma e in Via dei Pini 3; Laura dello studio ha il
 * pannello e un'anagrafica in Via Roma.
 * - «Da fare per te» (1495): le comunicazioni da confermare, di tutti i palazzi della persona, dalla più vecchia; con il nome del palazzo se ne ha
 *   più d'uno; restano finché la persona non conferma o lo studio non toglie la richiesta.
 * - Un riquadro è `null` solo senza il permesso di quella parte (1493; l'agenda con «Vede gli eventi»); con il permesso è un elenco, anche vuoto.
 * - La bacheca e le segnalazioni della Casa vengono dalle stesse domande delle loro pagine: le segnalazioni sono «Le tue» aperte o in lavorazione,
 *   nell'ordine del loro elenco (B13; dalla tappa 14 le risolte restano in «Vedi tutte», scelta D3); il mittente è quello della bacheca (1490).
 * - **Ciò che non è suo non si vede**: la comunicazione «solo per te» di Gino, la sua segnalazione privata, il suo commento in attesa non sono nella
 *   Casa di Marta; un palazzo non suo è un 404.
 * - Chi ha il pannello vede nella Casa ciò che vede un condòmino (D3 della tappa 11).
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\CategoriaDocumento;
use App\Models\Commento;
use App\Models\Comunicazione;
use App\Models\ComunicazioneLettura;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Segnalazione;
use App\Models\User;
use App\Settings\PrintSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role as RuoloSpatie;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();
    Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00'));
    $stampe = app(PrintSettings::class);
    $stampe->studio_nome = 'Studio Bianchi Amministrazioni';
    $stampe->save();

    $this->roma = Condominio::factory()->create(['nome' => 'Condominio Via Roma 12']);
    $this->pini = Condominio::factory()->create(['nome' => 'Condominio Via dei Pini 3']);
    $this->marta = pcrCondomino('marta@example.com', 'Marta Acciaioli', [$this->roma]);
    $this->gino = pcrCondomino('gino@example.com', 'Gino Rossi', [$this->roma]);
    $this->luigi = pcrCondomino('luigi@example.com', 'Luigi Verdi', [$this->roma, $this->pini]);
    $this->admin = User::factory()->create(['name' => 'Laura Studio', 'email' => 'laura@example.com', 'email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
});

afterEach(fn () => Carbon::setTestNow());

function pcrCondomino(string $email, string $nome, array $palazzi, ?string $ruolo = null): User
{
    $user = User::factory()->create(['name' => $nome, 'email' => $email, 'email_verified_at' => now()]);
    $user->assignRole($ruolo ?? Role::UTENTE->value);
    Anagrafica::create(['user_id' => $user->id, 'nome' => $nome, 'indirizzo' => 'Via Roma 12', 'email' => null])
        ->condomini()->attach(array_map(fn (Condominio $c) => $c->id, $palazzi));

    return $user->fresh();
}

/** Una comunicazione pubblicata ai palazzi dati, o alle persone date, uscita il giorno dato. */
function pcrComunicazione(User $autore, array $palazzi, string $oggetto, string $uscita, array $campi = [], array $persone = []): Comunicazione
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

function pcrSegnalazione(User $autore, Condominio $palazzo, string $oggetto, string $giorno, array $campi = [], array $persone = []): Segnalazione
{
    $s = Segnalazione::create($campi + [
        'subject' => $oggetto, 'description' => 'Resta accostato anche dopo la spinta.', 'priority' => 'media', 'stato' => 'aperta',
        'condominio_id' => $palazzo->id, 'created_by' => $autore->id, 'is_private' => false, 'is_published' => true, 'is_approved' => true,
        'is_featured' => false, 'can_comment' => true, 'commenti_moderati' => false,
    ]);
    $s->anagrafiche()->attach(array_map(fn (User $u) => $u->anagrafica->id, $persone));
    // I giorni dello stato li scrive il modello con l'ora di adesso: qui si rimettono quelli del caso.
    $s->forceFill(array_intersect_key($campi, array_flip(['presa_in_carico_il', 'chiusa_il'])) + ['created_at' => $giorno, 'updated_at' => $giorno])->saveQuietly();

    return $s->fresh();
}

function pcrCasa($test, User $user, array $query = []): array
{
    $pagina = $test->actingAs($user)->get(route('user.dashboard', $query))->assertOk()->viewData('page');
    expect($pagina['component'])->toBe('portale/Casa');

    return $pagina['props'];
}

test('«Da fare per te» (1495): le conferme di tutti i palazzi, dalla più vecchia, finché la persona conferma o lo studio toglie la richiesta', function () {
    $roma = pcrComunicazione($this->admin, [$this->roma], 'Convocazione assemblea', '2026-11-10 09:00:00', ['chiedi_presa_visione' => true]);
    $pini = pcrComunicazione($this->admin, [$this->pini], 'Chiusura del cortile', '2026-11-05 09:00:00', ['chiedi_presa_visione' => true]);
    pcrComunicazione($this->admin, [$this->roma], 'Orari dello studio', '2026-11-01 09:00:00');
    $soloGino = pcrComunicazione($this->admin, [$this->roma], 'Il tuo sollecito', '2026-11-02 09:00:00', ['chiedi_presa_visione' => true], [$this->gino]);
    $diLuigi = pcrComunicazione($this->luigi, [$this->roma], 'Scritta da Luigi', '2026-11-03 09:00:00', ['chiedi_presa_visione' => true]);
    pcrComunicazione($this->admin, [$this->roma], 'Non ancora approvata', '2026-11-04 09:00:00', ['chiedi_presa_visione' => true, 'is_approved' => false]);

    $luigi = pcrCasa($this, $this->luigi);

    // Anche con Via Roma scelta, la conferma dei Pini c'è, ed è la prima; il nome del palazzo perché Luigi ne ha due.
    expect($luigi['scelto'])->toBe($this->roma->id)
        ->and($luigi['da_fare'])->toBe([
            ['id' => 'conferma-' . $pini->id, 'tipo' => 'conferma', 'palazzo' => 'Condominio Via dei Pini 3', 'titolo' => 'Chiusura del cortile',
                'testo' => 'Lo studio chiede di confermare che l\'hai letta.', 'importo' => null, 'stato' => 'da_confermare', 'giorno' => null,
                'azioni' => [['etichetta' => 'portale.casa.azioni.leggi_e_conferma', 'principale' => true,
                    'href' => route('user.comunicazioni.show', $pini->id), 'promemoria' => null]]],
            ['id' => 'conferma-' . $roma->id, 'tipo' => 'conferma', 'palazzo' => 'Condominio Via Roma 12', 'titolo' => 'Convocazione assemblea',
                'testo' => 'Lo studio chiede di confermare che l\'hai letta.', 'importo' => null, 'stato' => 'da_confermare', 'giorno' => null,
                'azioni' => [['etichetta' => 'portale.casa.azioni.leggi_e_conferma', 'principale' => true,
                    'href' => route('user.comunicazioni.show', $roma->id), 'promemoria' => null]]],
        ]);
    // Quella scritta da Luigi la confermano gli altri, non lui. Marta ha un palazzo solo: il nome non serve. La comunicazione solo per Gino non è sua.
    expect(collect(pcrCasa($this, $this->marta)['da_fare'])->map(fn (array $c) => [$c['id'], $c['palazzo']])->all())
        ->toBe([['conferma-' . $diLuigi->id, null], ['conferma-' . $roma->id, null]])
        ->and(collect(pcrCasa($this, $this->gino)['da_fare'])->pluck('id')->all())
        ->toBe(['conferma-' . $soloGino->id, 'conferma-' . $diLuigi->id, 'conferma-' . $roma->id]);

    // Luigi conferma quella dei Pini: resta Via Roma. Lo studio toglie la richiesta: non resta niente.
    ComunicazioneLettura::create(['comunicazione_id' => $pini->id, 'user_id' => $this->luigi->id, 'aperta_il' => now(), 'presa_visione_il' => now()]);
    expect(collect(pcrCasa($this, $this->luigi)['da_fare'])->pluck('id')->all())->toBe(['conferma-' . $roma->id]);
    $roma->forceFill(['chiedi_presa_visione' => false])->saveQuietly();
    expect(pcrCasa($this, $this->luigi)['da_fare'])->toBe([]);
});

test('un riquadro è null solo senza il permesso di quella parte (1493); con il permesso è un elenco, anche vuoto', function () {
    RuoloSpatie::findOrCreate('Solo agenda', 'web')->syncPermissions([Permission::VIEW_EVENTS->value]);
    RuoloSpatie::findOrCreate('Solo documenti', 'web')->syncPermissions([Permission::VIEW_ARCHIVE_DOCUMENTS->value]);
    RuoloSpatie::findOrCreate('Niente', 'web')->syncPermissions([]);
    pcrComunicazione($this->admin, [$this->roma], 'Convocazione assemblea', '2026-11-10 09:00:00', ['chiedi_presa_visione' => true]);
    $casi = [
        'utente di serie' => [$this->marta, ['bacheca' => true, 'segnalazioni' => true, 'agenda' => true, 'documenti' => true], 1],
        'solo agenda' => [pcrCondomino('a@example.com', 'Ada', [$this->roma], 'Solo agenda'),
            ['bacheca' => false, 'segnalazioni' => false, 'agenda' => true, 'documenti' => false], 0],
        'solo documenti' => [pcrCondomino('d@example.com', 'Dario', [$this->roma], 'Solo documenti'),
            ['bacheca' => false, 'segnalazioni' => false, 'agenda' => false, 'documenti' => true], 0],
        'niente' => [pcrCondomino('n@example.com', 'Nino', [$this->roma], 'Niente'),
            ['bacheca' => false, 'segnalazioni' => false, 'agenda' => false, 'documenti' => false], 0],
    ];

    foreach ($casi as $caso => [$user, $permessi, $daFare]) {
        $props = pcrCasa($this, $user);
        foreach ($permessi as $riquadro => $conIlPermesso) {
            expect($props[$riquadro])->{$conIlPermesso ? 'toBeArray' : 'toBeNull'}("{$caso}: {$riquadro}");
        }
        // Senza il permesso della bacheca, niente conferme da fare.
        expect($props['da_fare'])->toHaveCount($daFare, $caso);
    }
});

test('la bacheca della Casa: le prime cinque della bacheca del palazzo scelto, con lo stato, il mittente (1490) e il dettaglio', function () {
    $vecchie = collect(range(1, 4))->map(fn (int $n) => pcrComunicazione($this->admin, [$this->roma], "Avviso {$n}", "2026-11-0{$n} 09:00:00"));
    $daConfermare = pcrComunicazione($this->admin, [$this->roma], 'Convocazione assemblea', '2026-11-12 09:00:00', ['chiedi_presa_visione' => true]);
    $letta = pcrComunicazione($this->admin, [$this->roma], 'Pulizia delle scale', '2026-11-11 09:00:00', ['chiedi_presa_visione' => true]);
    ComunicazioneLettura::create(['comunicazione_id' => $letta->id, 'user_id' => $this->marta->id, 'aperta_il' => now(), 'presa_visione_il' => now()]);
    $soloGino = pcrComunicazione($this->admin, [$this->roma], 'Il tuo sollecito', '2026-11-19 09:00:00', [], [$this->gino]);
    pcrComunicazione($this->admin, [$this->pini], 'Solo ai Pini', '2026-11-18 09:00:00');
    $diMarta = pcrComunicazione($this->marta, [$this->roma], 'La bici in cortile', '2026-11-08 09:00:00');

    $bacheca = pcrCasa($this, $this->marta)['bacheca'];

    // L'ordine della bacheca, cinque righe: quella solo per Gino e quella dei Pini no.
    expect(collect($bacheca)->pluck('id')->all())->toBe([$daConfermare->id, $letta->id, $diMarta->id, $vecchie[3]->id, $vecchie[2]->id])
        ->and($bacheca[0])->toBe([
            'id' => $daConfermare->id, 'titolo' => 'Convocazione assemblea', 'incipit' => 'Martedì dalle 9 alle 12.',
            'mittente' => 'Studio Bianchi Amministrazioni', 'giorno' => '2026-11-12', 'data' => '12/11', 'allegati' => 0, 'dettaglio' => '12/11',
            'stato' => 'da_confermare', 'non_uscita' => null, 'href' => route('user.comunicazioni.show', $daConfermare->id),
        ])
        ->and(collect($bacheca)->pluck('stato', 'id')->all())->toBe([
            $daConfermare->id => 'da_confermare', $letta->id => 'letta', $diMarta->id => 'letta', $vecchie[3]->id => 'da_leggere', $vecchie[2]->id => 'da_leggere',
        ])
        ->and($bacheca[2]['mittente'])->toBe('Marta Acciaioli')
        ->and(collect(pcrCasa($this, $this->gino)['bacheca'])->pluck('id')->first())->toBe($soloGino->id);
});

test('le segnalazioni della Casa sono «Le tue» aperte o in lavorazione, dalla più recente come l\'elenco (B13, D3); né la privata né il commento in attesa del vicino', function () {
    $aperta = pcrSegnalazione($this->marta, $this->roma, 'Il portone non chiude', '2026-11-10 09:00:00');
    $presa = pcrSegnalazione($this->marta, $this->roma, 'Luce delle scale', '2026-11-12 09:00:00', ['stato' => 'in lavorazione', 'presa_in_carico_il' => '2026-11-13 09:00:00']);
    $chiusa = pcrSegnalazione($this->marta, $this->roma, 'Perdita in cantina', '2026-11-02 09:00:00', ['stato' => 'chiusa', 'chiusa_il' => '2026-11-18 09:00:00']);
    $aMarta = pcrSegnalazione($this->gino, $this->roma, 'Il citofono di Marta', '2026-11-14 09:00:00', [], [$this->marta]);
    $diGino = pcrSegnalazione($this->gino, $this->roma, 'Il cancello del box', '2026-11-15 09:00:00');
    $privataDiGino = pcrSegnalazione($this->gino, $this->roma, 'Rumori dal piano di sopra', '2026-11-16 09:00:00', ['is_private' => true], [$this->gino]);
    Commento::create(['commentable_type' => $chiusa->getMorphClass(), 'commentable_id' => $chiusa->id, 'user_id' => $this->admin->id,
        'condominio_id' => $this->roma->id, 'corpo' => 'Riparata.', 'stato' => 'pubblicato']);
    Commento::create(['commentable_type' => $chiusa->getMorphClass(), 'commentable_id' => $chiusa->id, 'user_id' => $this->gino->id,
        'condominio_id' => $this->roma->id, 'corpo' => 'Anche da me', 'stato' => 'in_attesa']);

    $casa = pcrCasa($this, $this->marta);
    $tutte = $this->actingAs($this->marta)->get(route('user.segnalazioni.index', ['scheda' => 'tue', 'stato' => 'tutte']))->assertOk()
        ->viewData('page')['props']['segnalazioni'];

    // Le righe sono quelle dell'elenco «Le tue» che non sono risolte, nel suo ordine: dal giorno della segnalazione più recente (tappa 16).
    expect(collect($casa['segnalazioni'])->pluck('id')->sort()->values()->all())
        ->toBe(collect($tutte)->where('stato', '!=', 'chiusa')->pluck('id')->sort()->values()->all())
        ->and(collect($casa['segnalazioni'])->pluck('id')->all())->toBe([$aMarta->id, $presa->id, $aperta->id])
        ->and(collect($casa['segnalazioni'])->keyBy('id')->map(fn (array $s) => [$s['stato'], $s['dettaglio'], $s['mittente']])->sortKeys()->all())->toBe([
            $aperta->id => ['aperta', 'Dal 10/11 · inviata allo studio', 'Marta Acciaioli'],
            $presa->id => ['in_lavorazione', 'Dal 12/11 · presa in carico dallo studio', 'Marta Acciaioli'],
            $aMarta->id => ['aperta', 'Dal 14/11 · inviata allo studio', 'Gino Rossi'],
        ]);
    // La risolta non è nella Casa (D3): resta nell'elenco con «Tutte» e «Risolte», con il suo commento pubblicato e senza quello in attesa di Gino.
    expect(collect($tutte)->pluck('id')->all())->toContain($chiusa->id)
        ->and(collect($tutte)->firstWhere('id', $chiusa->id)['commenti'])->toBe(1);
    $testo = json_encode($casa, JSON_UNESCAPED_UNICODE);
    foreach (['Il cancello del box', 'Rumori dal piano di sopra', 'Anche da me', 'Perdita in cantina'] as $estraneo) {
        expect(str_contains($testo, $estraneo))->toBeFalse("c'è «{$estraneo}»");
    }
    expect(collect(pcrCasa($this, $this->gino)['segnalazioni'])->pluck('id')->sort()->values()->all())
        ->toBe([$aMarta->id, $diGino->id, $privataDiGino->id]);
});

test('tappa 16: le segnalazioni della Casa hanno l\'ordine di «Più recenti» dell\'elenco (B13, El. 6), il giorno della segnalazione e non l\'ultimo aggiornamento', function () {
    // Il caso della prova remota: «Infiltrazione dal tetto» è più vecchia ma aggiornata dopo (qui la presa in carico); «Il citofono gracchia» è più nuova.
    $infiltrazione = pcrSegnalazione($this->marta, $this->roma, 'Infiltrazione dal tetto', '2026-11-05 09:00:00',
        ['stato' => 'in lavorazione', 'presa_in_carico_il' => '2026-11-19 09:00:00']);
    $citofono = pcrSegnalazione($this->marta, $this->roma, 'Il citofono gracchia', '2026-11-12 09:00:00');
    // Due nello stesso giorno: la più nuova prima, come nell'elenco.
    $primaDelGiorno = pcrSegnalazione($this->marta, $this->roma, 'Luce del box', '2026-11-08 09:00:00');
    $dopoNelGiorno = pcrSegnalazione($this->marta, $this->roma, 'Luce della cantina', '2026-11-08 09:00:00', ['stato' => 'in lavorazione', 'presa_in_carico_il' => '2026-11-18 09:00:00']);

    $elenco = $this->actingAs($this->marta)->get(route('user.segnalazioni.index', ['scheda' => 'tue', 'stato' => 'tutte']))->assertOk()
        ->viewData('page')['props']['segnalazioni'];
    $casa = pcrCasa($this, $this->marta);

    expect(collect($elenco)->pluck('id')->all())->toBe([$citofono->id, $dopoNelGiorno->id, $primaDelGiorno->id, $infiltrazione->id])
        ->and(collect($casa['segnalazioni'])->pluck('id')->all())->toBe(collect($elenco)->pluck('id')->all());
});

test('i numeri del menu contano il palazzo scelto (1494); chi ha il pannello vede nella Casa ciò che vede un condòmino; un palazzo non suo è un 404', function () {
    $verbali = CategoriaDocumento::where('name', 'Verbali')->firstOrFail();
    foreach ([[$this->roma, 'Verbale di Via Roma', []], [$this->pini, 'Verbale dei Pini', []], [$this->pini, 'Preventivo dei Pini', []],
        [$this->roma, 'Lettera per Gino', [$this->gino]]] as [$palazzo, $nome, $persone]) {
        $d = Documento::create(['name' => $nome, 'description' => null, 'path' => 'documenti/' . md5($nome) . '.pdf', 'mime_type' => 'application/pdf',
            'file_size' => 10, 'created_by' => $this->admin->id, 'is_published' => true, 'is_approved' => true]);
        $d->categorie()->attach($verbali->id);
        $d->condomini()->attach($palazzo->id);
        $d->anagrafiche()->attach(array_map(fn (User $u) => $u->anagrafica->id, $persone));
    }

    expect(pcrCasa($this, $this->luigi)['conteggi'])->toBe(['assemblee' => 0, 'documenti' => 1])
        ->and(collect(pcrCasa($this, $this->luigi)['documenti'])->pluck('nome')->all())->toBe(['Verbale di Via Roma'])
        ->and(pcrCasa($this, $this->luigi, ['condominio' => $this->pini->id])['conteggi'])->toBe(['assemblee' => 0, 'documenti' => 2])
        ->and(collect(pcrCasa($this, $this->luigi, ['condominio' => $this->pini->id])['documenti'])->pluck('dettaglio')->all())
        ->toBe(['Verbali · 20/11', 'Verbali · 20/11']);
    $this->actingAs($this->marta)->get(route('user.dashboard', ['condominio' => $this->pini->id]))->assertNotFound();

    // Laura ha il pannello e un'anagrafica in Via Roma: nella Casa né la lettera per Gino, né la comunicazione che Paola dello studio ha mandato a lui,
    // né la sua segnalazione privata.
    Anagrafica::create(['user_id' => $this->admin->id, 'nome' => 'Laura Studio', 'indirizzo' => 'Via Roma 12'])->condomini()->attach($this->roma->id);
    $paola = User::factory()->create(['name' => 'Paola Studio', 'email' => 'paola@example.com', 'email_verified_at' => now()]);
    $paola->assignRole(Role::AMMINISTRATORE->value);
    pcrComunicazione($paola, [$this->roma], 'Il tuo sollecito', '2026-11-19 09:00:00', ['chiedi_presa_visione' => true], [$this->gino]);
    pcrSegnalazione($this->gino, $this->roma, 'Rumori dal piano di sopra', '2026-11-16 09:00:00', ['is_private' => true], [$this->gino]);
    $props = pcrCasa($this, $this->admin->fresh());

    expect(collect($props['documenti'])->pluck('nome')->all())->toBe(['Verbale di Via Roma'])
        ->and($props['conteggi']['documenti'])->toBe(1)
        ->and($props['bacheca'])->toBe([])
        ->and($props['segnalazioni'])->toBe([])
        ->and($props['da_fare'])->toBe([]);
});
