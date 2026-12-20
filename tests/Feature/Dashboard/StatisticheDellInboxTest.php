<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il cassetto «Statistiche» dell'Action inbox (decisioni 975 e 976): le colonne del periodo e le loro etichette, gli arrivati e i chiusi nel giorno di
 * Roma, in tempo e in ritardo solo per i compiti con una scadenza, la mediana dei giorni per chiudere, l'arretrato, i condomini, e le regole della pagina
 * (il condominio scelto, le segnalazioni che chi legge apre). Gli aperti e gli scaduti sono gli stessi numeri delle linguette «Tutti» e «Scaduti».
 *
 * Oggi è mercoledì 20/05/2026, alle 10:00 di Roma: la settimana di oggi comincia lunedì 18/05.
 */

use App\Enums\Permission;
use App\Enums\VisibilityStatus;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\Segnalazione;
use App\Models\User;
use App\Services\Gestionale\Inbox\CompitoDaModerare;
use App\Services\Gestionale\Inbox\CompitoDellaSegnalazione;
use App\Services\Gestionale\Inbox\ElencoDellInbox;
use App\Services\Gestionale\Inbox\FasceDeiCompiti;
use App\Services\Gestionale\Inbox\StatisticheDellInbox;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role as RuoloSpatie;

require_once __DIR__.'/InboxCompitiScenario.php';

beforeEach(function () {
    $this->withoutVite();
    icsInizia($this);
});

/** Un'ora di Roma («Y-m-d H:i») come la scrive il database: in UTC. */
function sdiUtc(string $roma): string
{
    return Carbon::parse($roma, 'Europe/Rome')->utc()->format('Y-m-d H:i:s');
}

/**
 * Un compito del tipo dato, arrivato all'ora di Roma data, chiuso all'ora data (o aperto), con la scadenza nel giorno dato alle 09:00, come la scrive
 * l'agenda (di serie il giorno dell'arrivo), nei condomini dati (di serie quello dello scenario; una lista vuota è «Generale»).
 */
function sdiCompito($test, string $tipo, string $arrivo, ?string $chiuso = null, ?string $scadenza = null, ?array $condomini = null): Evento
{
    $e = icsCompito($test, $tipo, [], "{$tipo} {$arrivo}");
    $giorno = ($scadenza ?? substr($arrivo, 0, 10)) . ' 09:00:00';
    Evento::whereKey($e->id)->update(['created_at' => sdiUtc($arrivo), 'start_time' => $giorno, 'end_time' => $giorno,
        'is_completed' => $chiuso !== null, 'completed_at' => $chiuso === null ? null : sdiUtc($chiuso)]);
    if ($condomini !== null) {
        $e->condomini()->sync(array_map(fn (Condominio $c) => $c->id, $condomini));
    }

    return $e->fresh();
}

/** Le statistiche come le legge chi è dato (di serie l'amministratore, che vede tutto). */
function sdiLeggi($test, string $periodo = '3m', ?int $condominioId = null, ?User $chi = null): array
{
    $chi ??= $test->admin;

    return (new StatisticheDellInbox())->leggi($periodo, $condominioId, CompitoDellaSegnalazione::chiVede($chi), CompitoDaModerare::chiVede($chi));
}

/** La colonna con l'etichetta data. */
function sdiColonna(array $statistiche, string $etichetta): array
{
    return collect($statistiche['colonne'])->firstWhere('etichetta', $etichetta);
}

/** I numeri delle linguette della pagina («Tutti», «Scaduti», «In arrivo») per chi è dato, con il condominio dato. */
function sdiLinguette($test, ?int $condominioId = null, ?User $chi = null): array
{
    $filtri = ElencoDellInbox::filtri(['condominio_id' => $condominioId], $chi ?? $test->admin);

    return ElencoDellInbox::schede((new ElencoDellInbox(FasceDeiCompiti::oggi()))->perFascia($filtri));
}

/** Una persona dello studio con un ruolo fatto dei soli permessi dati. */
function sdiUtente(string $ruolo, array $permessi): User
{
    RuoloSpatie::findOrCreate($ruolo, 'web')->syncPermissions(array_map(fn (Permission $p) => $p->value, $permessi));
    $utente = User::factory()->create(['email_verified_at' => now()]);
    $utente->assignRole($ruolo);

    return $utente->fresh();
}

it('le colonne: 13 settimane da lunedì fino a quella di oggi, o 12 mesi fino a quello di oggi, con le etichette e le date', function () {
    $tre = sdiLeggi($this, '3m');
    expect($tre['periodo'])->toBe('3m')
        ->and($tre['oggi'])->toBe('20/05/2026')
        ->and(array_column($tre['colonne'], 'etichetta'))
        ->toBe(['23 feb', '2 mar', '9 mar', '16 mar', '23 mar', '30 mar', '6 apr', '13 apr', '20 apr', '27 apr', '4 mag', '11 mag', '18 mag'])
        ->and($tre['colonne'][0])->toMatchArray(['da' => '23/02/2026', 'a' => '01/03/2026'])
        // L'ultima colonna è la settimana di oggi, fino a oggi.
        ->and($tre['colonne'][12])->toMatchArray(['da' => '18/05/2026', 'a' => '20/05/2026'])
        ->and([$tre['da'], $tre['a']])->toBe(['23/02/2026', '20/05/2026']);

    $dodici = sdiLeggi($this, '12m');
    expect($dodici['periodo'])->toBe('12m')
        ->and(array_column($dodici['colonne'], 'etichetta'))->toBe(['giu 2025', 'lug', 'ago', 'set', 'ott', 'nov', 'dic', 'gen 2026', 'feb', 'mar', 'apr', 'mag'])
        ->and($dodici['colonne'][0])->toMatchArray(['da' => '01/06/2025', 'a' => '30/06/2025'])
        ->and($dodici['colonne'][8])->toMatchArray(['da' => '01/02/2026', 'a' => '28/02/2026'])
        ->and($dodici['colonne'][11])->toMatchArray(['da' => '01/05/2026', 'a' => '20/05/2026'])
        ->and([$dodici['da'], $dodici['a']])->toBe(['01/06/2025', '20/05/2026']);

    // Un periodo che non c'è vale «Ultimi 3 mesi».
    expect(sdiLeggi($this, 'tutto'))->toMatchArray(['periodo' => '3m', 'da' => '23/02/2026']);

    // A gennaio l'anno lo dicono la prima colonna e gennaio.
    $this->travelTo(Carbon::parse('2026-01-15 10:00', 'Europe/Rome')->utc());
    expect(array_column(sdiLeggi($this, '12m')['colonne'], 'etichetta'))->toBe(['feb 2025', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic', 'gen 2026']);

    // Il giorno è quello di Roma: alle 00:30 di lunedì 25/05, quando in UTC è ancora domenica, la settimana nuova è già cominciata.
    $this->travelTo(Carbon::parse('2026-05-25 00:30', 'Europe/Rome')->utc());
    expect(sdiLeggi($this)['colonne'][12])->toMatchArray(['etichetta' => '25 mag', 'da' => '25/05/2026', 'a' => '25/05/2026']);
});

it('gli arrivati contano per il giorno di creazione e i chiusi per il giorno di chiusura, nel giorno di Roma', function () {
    // Arrivato lunedì 11/05 e chiuso oggi.
    sdiCompito($this, 'controllo_incassi', '2026-05-11 08:00', '2026-05-20 09:00');
    // Arrivato alle 00:30 di lunedì 18/05 di Roma, quando in UTC è ancora domenica 17/05: è della settimana del 18.
    sdiCompito($this, 'scadenza', '2026-05-18 00:30');
    // Arrivato prima del periodo e chiuso alle 23:30 di domenica 15/03 di Roma: nella settimana del 9 marzo.
    sdiCompito($this, 'emissione_rata', '2026-01-10 10:00', '2026-03-15 23:30');
    // Chiuso senza il giorno della chiusura: è arrivato, ma non è fra i chiusi né nell'arretrato.
    $senzaGiorno = sdiCompito($this, 'scadenza', '2026-05-12 10:00');
    Evento::whereKey($senzaGiorno->id)->update(['is_completed' => true, 'completed_at' => null]);
    // Né un evento privato né uno che non chiede un'azione sono compiti.
    $privato = sdiCompito($this, 'scadenza', '2026-05-12 10:00', '2026-05-13 10:00');
    Evento::whereKey($privato->id)->update(['visibility' => VisibilityStatus::PRIVATE->value]);
    $nota = sdiCompito($this, 'scadenza', '2026-05-12 10:00', '2026-05-13 10:00');
    Evento::whereKey($nota->id)->update(['meta' => json_encode(['type' => 'scadenza', 'requires_action' => false])]);

    $s = sdiLeggi($this);
    expect(sdiColonna($s, '11 mag'))->toMatchArray(['arrivati' => 2, 'chiusi' => 0, 'arretrato' => 1])
        ->and(sdiColonna($s, '18 mag'))->toMatchArray(['arrivati' => 1, 'chiusi' => 1, 'arretrato' => 1])
        ->and(sdiColonna($s, '9 mar'))->toMatchArray(['arrivati' => 0, 'chiusi' => 1])
        ->and($s)->toMatchArray(['arrivati' => 3, 'chiusi' => 2])
        ->and(array_sum(array_column($s['colonne'], 'arrivati')))->toBe(3)
        ->and(array_sum(array_column($s['colonne'], 'chiusi')))->toBe(2);
});

it('i compiti che il programma chiude da solo togliendo «chiede un\'azione» contano fra gli arrivati e i chiusi; un promemoria no (la 983 del registro delle decisioni)', function () {
    $chiudi = function (Evento $e, array $meta, array $colonne) {
        Evento::whereKey($e->id)->update(['meta' => json_encode(array_merge($e->meta ?? [], $meta))] + $colonne);
    };
    // La fattura pagata: `requires_action` falso, chiuso nella colonna e in `meta`, con il giorno della chiusura.
    $fattura = sdiCompito($this, 'pagamento_fornitore', '2026-05-04 10:00');
    $chiudi($fattura, ['requires_action' => false, 'is_completed' => true], ['is_completed' => true, 'completed_at' => sdiUtc('2026-05-13 10:00')]);
    // Lo scoperto coperto da addebiti: chiuso nella colonna, con il giorno.
    $scoperto = sdiCompito($this, 'scoperto_documentato', '2026-05-04 11:00');
    $chiudi($scoperto, ['requires_action' => false, 'chiuso_da_addebiti' => true], ['is_completed' => true, 'completed_at' => sdiUtc('2026-05-14 10:00')]);
    // La sopravvenienza del piano rigenerato: chiusa solo in `meta`, senza il giorno; conta il giorno dell'ultimo aggiornamento.
    $sopravvenienza = sdiCompito($this, 'emissione_rata_sopravvenienza', '2026-05-05 10:00');
    $chiudi($sopravvenienza, ['requires_action' => false, 'is_completed' => true], ['updated_at' => sdiUtc('2026-05-15 10:00')]);
    // Un promemoria non ha mai chiesto un'azione: non è un compito, anche chiuso.
    $promemoria = sdiCompito($this, 'promemoria', '2026-05-05 10:00');
    $chiudi($promemoria, ['requires_action' => false], ['is_completed' => true, 'completed_at' => sdiUtc('2026-05-06 10:00')]);

    $s = sdiLeggi($this);
    expect(sdiColonna($s, '4 mag'))->toMatchArray(['arrivati' => 3, 'chiusi' => 0, 'arretrato' => 3])
        ->and(sdiColonna($s, '11 mag'))->toMatchArray(['arrivati' => 0, 'chiusi' => 3, 'arretrato' => 0])
        ->and($s)->toMatchArray(['arrivati' => 3, 'chiusi' => 3, 'aperti' => 0])
        ->and(collect($s['tipi'])->pluck('chiusi', 'tipo')->all())->toEqual(['pagamento_fornitore' => 1, 'scoperto_documentato' => 1, 'emissione_rata_sopravvenienza' => 1]);
});

it('in tempo se chiuso entro il giorno della scadenza, in ritardo dopo; un compito senza scadenza non conta in nessuno dei due', function () {
    // Scadenza martedì 12/05: chiuso alle 23:30 di Roma dello stesso giorno è in tempo...
    sdiCompito($this, 'controllo_incassi', '2026-05-04 10:00', '2026-05-12 23:30', '2026-05-12');
    // ...chiuso alle 00:30 del 13/05 di Roma, quando in UTC è ancora il 12, è in ritardo.
    sdiCompito($this, 'controllo_incassi', '2026-05-04 10:00', '2026-05-13 00:30', '2026-05-12');
    // Una segnalazione non ha una scadenza: è fra i chiusi, non fra quelli in tempo o in ritardo, anche se il suo giorno è passato da un pezzo.
    sdiCompito($this, 'segnalazione_guasto', '2026-04-01 10:00', '2026-05-14 10:00', '2026-04-01');

    $s = sdiLeggi($this);
    expect(sdiColonna($s, '11 mag'))->toMatchArray(['chiusi' => 3, 'inTempo' => 1, 'inRitardo' => 1])
        ->and($s)->toMatchArray(['chiusi' => 3, 'conScadenza' => 2, 'inTempo' => 1]);
});

it('per chiudere: la mediana dei giorni dalla creazione alla chiusura, in tutto, per tipo dal più lento e per condominio', function () {
    sdiCompito($this, 'controllo_incassi', '2026-05-01 10:00', '2026-05-11 10:00');
    sdiCompito($this, 'controllo_incassi', '2026-05-06 10:00', '2026-05-11 10:00');
    // In giornata: 0 giorni.
    sdiCompito($this, 'scadenza', '2026-05-11 08:00', '2026-05-11 18:00');
    sdiCompito($this, 'scadenza', '2026-05-09 10:00', '2026-05-11 10:00');
    // `f24` e `versamento_ritenuta` sono lo stesso tipo.
    sdiCompito($this, 'f24', '2026-05-10 10:00', '2026-05-11 10:00');
    sdiCompito($this, 'versamento_ritenuta', '2026-05-08 10:00', '2026-05-11 10:00');

    $s = sdiLeggi($this);
    // 0, 1, 2, 3, 5, 10: la metà fra 2 e 3.
    expect($s['mediana'])->toBe(2.5)
        ->and($s['tipi'])->toBe([
            ['tipo' => 'controllo_incassi', 'nome' => 'Verifica incassi', 'chiusi' => 2, 'mediana' => 7.5],
            ['tipo' => 'versamento_ritenuta', 'nome' => 'Ritenute da versare', 'chiusi' => 2, 'mediana' => 2],
            ['tipo' => 'scadenza', 'nome' => 'Scadenze', 'chiusi' => 2, 'mediana' => 1],
        ])
        ->and($s['condomini'])->toBe([['id' => $this->condominio->id, 'nome' => 'Condominio Aurora', 'aperti' => 0, 'scaduti' => 0, 'chiusi' => 6, 'mediana' => 2.5]]);

    // Con un compito di 40 giorni: 0, 1, 2, 3, 5, 10, 40. La media sarebbe 8,7; la mediana resta 3.
    sdiCompito($this, 'scadenza', '2026-04-01 10:00', '2026-05-11 10:00');
    expect(sdiLeggi($this)['mediana'])->toBe(3);

    // Nessun compito chiuso: nessuna mediana.
    Evento::query()->update(['is_completed' => false, 'completed_at' => null]);
    expect(sdiLeggi($this))->toMatchArray(['chiusi' => 0, 'mediana' => null, 'tipi' => []]);
});

it('l\'arretrato: i compiti arrivati prima della fine della colonna e non ancora chiusi; per la settimana di oggi, adesso', function () {
    // Arrivato il 01/05 e chiuso oggi: aperto alla fine delle settimane passate, non adesso.
    sdiCompito($this, 'scadenza', '2026-05-01 10:00', '2026-05-20 09:00');
    sdiCompito($this, 'scadenza', '2026-05-04 10:00', '2026-05-13 10:00');
    sdiCompito($this, 'scadenza', '2026-05-12 10:00');
    sdiCompito($this, 'scadenza', '2026-05-19 10:00');
    // Arrivato oggi: conta, perché la fine della settimana di oggi è domani a mezzanotte.
    sdiCompito($this, 'scadenza', '2026-05-20 08:00');

    $s = sdiLeggi($this);
    expect(array_column($s['colonne'], 'arretrato'))->toBe([0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 2, 2, 3])
        // L'ultimo punto sono i compiti aperti adesso.
        ->and($s['aperti'])->toBe(3);

    // Per mese: alla fine di aprile non era arrivato nessuno (il primo è del 01/05); per maggio, adesso, tre.
    expect(array_slice(array_column(sdiLeggi($this, '12m')['colonne'], 'arretrato'), -2))->toBe([0, 3]);
});

it('con un condominio scelto contano solo i suoi compiti; un compito con due condomini conta una volta, nel primo o in quello scelto', function () {
    $borea = Condominio::factory()->create(['nome' => 'Condominio Borea']);
    // Aurora: uno scaduto. Borea: uno chiuso e uno in arrivo. Uno di Aurora e di Borea, in arrivo. Uno senza condominio, in arrivo.
    sdiCompito($this, 'scadenza', '2026-05-12 10:00');
    sdiCompito($this, 'scadenza', '2026-05-12 10:00', '2026-05-13 10:00', null, [$borea]);
    sdiCompito($this, 'scadenza', '2026-05-12 10:00', null, '2026-05-30', [$borea]);
    sdiCompito($this, 'scadenza', '2026-05-12 10:00', null, '2026-05-30', [$borea, $this->condominio]);
    sdiCompito($this, 'scadenza', '2026-05-12 10:00', null, '2026-05-30', []);

    $tutti = sdiLeggi($this);
    expect($tutti)->toMatchArray(['aperti' => 4, 'scaduti' => 1, 'arrivati' => 5, 'chiusi' => 1])
        // Il compito dei due condomini conta in Aurora, che ha l'id più piccolo.
        ->and($tutti['condomini'])->toBe([
            ['id' => $this->condominio->id, 'nome' => 'Condominio Aurora', 'aperti' => 2, 'scaduti' => 1, 'chiusi' => 0, 'mediana' => null],
            ['id' => $borea->id, 'nome' => 'Condominio Borea', 'aperti' => 1, 'scaduti' => 0, 'chiusi' => 1, 'mediana' => 1],
            ['id' => null, 'nome' => 'Generale', 'aperti' => 1, 'scaduti' => 0, 'chiusi' => 0, 'mediana' => null],
        ]);

    // Con Borea scelto, il compito dei due condomini conta in Borea.
    $soloBorea = sdiLeggi($this, '3m', $borea->id);
    expect($soloBorea)->toMatchArray(['aperti' => 2, 'scaduti' => 0, 'arrivati' => 3, 'chiusi' => 1])
        ->and($soloBorea['condomini'])->toBe([['id' => $borea->id, 'nome' => 'Condominio Borea', 'aperti' => 2, 'scaduti' => 0, 'chiusi' => 1, 'mediana' => 1]])
        ->and(sdiColonna($soloBorea, '11 mag'))->toMatchArray(['arrivati' => 3, 'chiusi' => 1, 'arretrato' => 2]);

    $soloAurora = sdiLeggi($this, '3m', $this->condominio->id);
    expect($soloAurora)->toMatchArray(['aperti' => 2, 'scaduti' => 1, 'arrivati' => 2, 'chiusi' => 0])
        ->and(array_column($soloAurora['condomini'], 'nome'))->toBe(['Condominio Aurora']);
});

it('il compito di una segnalazione che chi legge non può aprire non conta, né aperto né chiuso', function () {
    // Due segnalazioni dell'amministratore, una aperta e una chiusa, e un compito delle scadenze.
    sdiCompito($this, 'segnalazione_guasto', '2026-05-12 10:00');
    sdiCompito($this, 'segnalazione_guasto', '2026-05-12 10:00', '2026-05-14 10:00');
    sdiCompito($this, 'scadenza', '2026-05-12 10:00');
    // Chi vede solo le proprie segnalazioni, con una sua.
    $proprie = sdiUtente('Solo le proprie segnalazioni', [Permission::ACCESS_ADMIN_PANEL, Permission::VIEW_EVENTS, Permission::VIEW_OWN_SEGNALAZIONI]);
    $sua = Segnalazione::create(['subject' => 'Luce delle scale', 'description' => 'Non si accende.', 'created_by' => $proprie->id, 'condominio_id' => $this->condominio->id,
        'priority' => 'media', 'stato' => 'aperta', 'is_published' => true, 'is_approved' => true, 'is_private' => false, 'can_comment' => true]);
    Evento::where('eventable_id', $sua->id)->where('tipo', CompitoDellaSegnalazione::TIPO)->update(['created_at' => sdiUtc('2026-05-13 10:00')]);

    expect(sdiLeggi($this))->toMatchArray(['aperti' => 3, 'arrivati' => 4, 'chiusi' => 1])
        ->and(sdiLeggi($this, '3m', null, $proprie))->toMatchArray(['aperti' => 2, 'arrivati' => 2, 'chiusi' => 0, 'tipi' => []])
        // Senza le segnalazioni, nessuna.
        ->and((new StatisticheDellInbox())->leggi('3m', null, CompitoDellaSegnalazione::NESSUNA, null))->toMatchArray(['aperti' => 1, 'arrivati' => 1, 'chiusi' => 0])
        // Gli stessi numeri della pagina, per l'uno e per l'altro.
        ->and(sdiLeggi($this, '3m', null, $proprie)['aperti'])->toBe(sdiLinguette($this, null, $proprie)['tutti'])
        ->and(sdiLeggi($this)['aperti'])->toBe(sdiLinguette($this)['tutti']);
});

it('aperti e scaduti sono i numeri delle linguette «Tutti» e «Scaduti» della pagina, sugli stessi compiti, con e senza un condominio', function () {
    $borea = Condominio::factory()->create(['nome' => 'Condominio Borea']);
    $oggi = Carbon::parse('2026-05-20');
    // I giorni ai bordi: scaduti da 120, 45 e 1 giorno, di oggi (non scaduto), fra 1, 10 e 40 giorni; metà in Aurora, metà in Borea.
    foreach ([-120, -45, -1, 0, 1, 10, 40] as $i => $d) {
        sdiCompito($this, 'controllo_incassi', '2026-01-05 10:00', null, $oggi->copy()->addDays($d)->format('Y-m-d'), $i % 2 ? [$borea] : null);
    }
    // Una segnalazione aperta di 40 giorni fa e un bonifico segnalato: a parte, mai scaduti.
    sdiCompito($this, 'segnalazione_guasto', '2026-04-10 10:00');
    icsBonifico($this);
    // Uno scaduto chiuso, e uno scaduto in attesa di «Ricordamelo», che la pagina non conta.
    sdiCompito($this, 'controllo_incassi', '2026-05-01 10:00', '2026-05-15 10:00', '2026-05-05');
    $ricordamelo = sdiCompito($this, 'scadenza', '2026-05-01 10:00', null, '2026-05-05');
    icsRispondi($this, $ricordamelo, ['tipo' => 'ricordamelo', 'giorno' => '2026-06-15'])->assertSessionHasNoErrors();

    foreach ([null, $this->condominio->id, $borea->id] as $condominioId) {
        $s = sdiLeggi($this, '3m', $condominioId);
        $linguette = sdiLinguette($this, $condominioId);
        expect([$s['aperti'], $s['scaduti']])->toBe([$linguette['tutti'], $linguette['scaduti']])
            ->and(array_sum(array_column($s['condomini'], 'aperti')))->toBe($s['aperti'])
            ->and(array_sum(array_column($s['condomini'], 'scaduti')))->toBe($s['scaduti']);
    }
    // I numeri, perché il confronto non passi con due zeri: sette compiti delle rate, la segnalazione e il bonifico; tre scaduti.
    expect(sdiLeggi($this))->toMatchArray(['aperti' => 9, 'scaduti' => 3]);
});

it('la pagina non le legge: arrivano solo quando il cassetto le chiede, per il periodo chiesto e con il condominio della pagina', function () {
    $altro = Condominio::factory()->create(['nome' => 'Condominio Borea']);
    sdiCompito($this, 'emissione_rata', '2026-05-11 10:00', '2026-05-12 10:00');
    sdiCompito($this, 'emissione_rata', '2026-05-11 11:00', '2026-05-13 10:00', null, [$altro]);

    // La pagina intera non porta le statistiche: sono una prop facoltativa.
    $this->actingAs($this->admin)->get(route('admin.inbox'))->assertOk()
        ->assertInertia(fn ($pagina) => $pagina->component('dashboard/ActionInbox')->missing('statistiche'));

    $versione = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $chiedi = fn (array $query) => $this->actingAs($this->admin)->get(route('admin.inbox', $query), [
        'X-Inertia' => 'true', 'X-Inertia-Version' => $versione, 'X-Inertia-Partial-Component' => 'dashboard/ActionInbox', 'X-Inertia-Partial-Data' => 'statistiche',
    ])->assertOk()->json('props');

    $tre = $chiedi(['periodo' => '3m']);
    expect(array_keys($tre))->toContain('statistiche')->not->toContain('tasks')
        ->and($tre['statistiche']['periodo'])->toBe('3m')
        ->and($tre['statistiche']['colonne'])->toHaveCount(13)
        ->and($tre['statistiche']['chiusi'])->toBe(2);

    $dodici = $chiedi(['periodo' => '12m', 'condominio_id' => $altro->id]);
    expect($dodici['statistiche']['periodo'])->toBe('12m')
        ->and($dodici['statistiche']['colonne'])->toHaveCount(12)
        ->and($dodici['statistiche']['chiusi'])->toBe(1);

    // Un periodo che non c'è vale il primo.
    expect($chiedi(['periodo' => 'sempre'])['statistiche']['periodo'])->toBe('3m');
});
