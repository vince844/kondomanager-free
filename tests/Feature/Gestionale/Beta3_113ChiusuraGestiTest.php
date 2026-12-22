<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Exceptions\Gestionale\ChiusuraRifiutataException;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';
require_once __DIR__ . '/../../Support/agendaDelPortale.php';

/**
 * I gesti della chiusura (1.13.0-beta.3, tappa 4a): ciò che «Approva», «Annulla l'approvazione», «Rifai le scelte» e «Blocca» rifiutano, con la frase e senza
 * scrivere niente; i due clic insieme; il riporto preso da un piano del nuovo esercizio; i giorni di «Blocca»; un condominio grande.
 *
 * Le cifre del riporto le provano `Beta3_113ChiusuraCifreTest` e `Beta3_113ChiusuraCasiTest`.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // Le cifre del portale accese: con l'interruttore spento la segnalazione del bonifico è un 404 (1505).
    cifreDelPortaleAccese();
    $this->withoutVite();
    $this->user = be52Utente();
});

// Dopo ogni prova il giornale torna con i saldi e con le letture per persona (tappa 4b).
afterEach(fn () => gdcControllaTutto());
afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Il gesto si ferma con quella ragione e quella frase, e sul database non cambia niente. */
function chgRifiuta(array $s, \Closure $gesto, string $ragione, string $frase): ChiusuraRifiutataException
{
    $prima = [chiFoto($s), DB::table('chiusure_degli_esercizi')->orderBy('id')->get()->all(), DB::table((new RendicontoVersione)->getTable())->orderBy('id')->get(['id', 'stato', 'updated_at'])->all(),
        DB::table((new \App\Models\RegistroModifica)->getTable())->count()];
    $presa = null;
    try {
        $gesto();
    } catch (ChiusuraRifiutataException $e) {
        $presa = $e;
    }
    expect($presa)->not->toBeNull('il gesto non si è fermato')->and([$presa->motivo, $presa->getMessage()])->toBe([$ragione, $frase])
        ->and([chiFoto($s), DB::table('chiusure_degli_esercizi')->orderBy('id')->get()->all(), DB::table((new RendicontoVersione)->getTable())->orderBy('id')->get(['id', 'stato', 'updated_at'])->all(),
            DB::table((new \App\Models\RegistroModifica)->getTable())->count()])->toEqual($prima);

    return $presa;
}

function chgEsercizio(array $s, int $anno, string $stato): Esercizio
{
    return Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio ' . $anno, 'data_inizio' => $anno . '-01-01', 'data_fine' => $anno . '-12-31', 'stato' => $stato]);
}

// --- «Approva» ------------------------------------------------------------------------------------------------------------------------------

it('«Approva» si rifiuta quando l\'esercizio non è terminato, e due clic insieme scrivono una volta sola', function () {
    $s = chiCaso($this);
    $aperto = $s['e26']->fresh();
    DB::table('esercizi')->where('id', $aperto->id)->update(['stato' => Esercizio::IN_CORSO]);
    chgRifiuta($s, fn () => chiApprova($this, $s), 'non_terminato', 'Il 2026 è in corso: si approva dopo averlo terminato, con «Apri il …».');
    DB::table('esercizi')->where('id', $aperto->id)->update(['stato' => Esercizio::TERMINATO]);

    // I due clic hanno in mano lo stesso esercizio, terminato: il secondo rilegge sotto il lucchetto, e trova ciò che ha scritto il primo.
    $letto = $s['e26']->fresh();
    ChiusuraDellEsercizio::approva($s['c'], $letto, chiScelte(), $this->user);
    expect($letto->stato)->toBe(Esercizio::TERMINATO);
    chgRifiuta($s, fn () => ChiusuraDellEsercizio::approva($s['c'], $letto, chiScelte(), $this->user), 'non_terminato', 'Il 2026 è approvato: non è cambiato niente.');
    expect(ChiusuraEsercizio::where('esercizio_id', $letto->id)->count())->toBe(1)->and(Saldo::whereNotNull('chiusura_id')->count())->toBe(2);
});

it('«Approva» si rifiuta senza un esercizio in corso dopo, con un anno prima ancora terminato, e senza una versione approvata', function () {
    $s = chiCaso($this);
    DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => Esercizio::TERMINATO]);
    chgRifiuta($s, fn () => chiApprova($this, $s), 'senza_nuovo', 'Non c\'è un esercizio in corso dopo il 2026: aprilo prima, perché il conguaglio va lì.');
    DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => Esercizio::IN_CORSO]);

    $e25 = chgEsercizio($s, 2025, Esercizio::TERMINATO);
    chgRifiuta($s, fn () => chiApprova($this, $s), 'anno_prima', 'Il 2025 è ancora terminato: gli esercizi si approvano in ordine, prima il 2025.');
    $e25->delete();

    // Coda 1091: la frase dice la causa vera. Fermata e non approvata: il numero e il giorno in cui è stata fermata.
    $s['versione']->update(['stato' => RendicontoVersione::PRESENTATA, 'calcolato_il' => '2027-03-10 09:00:00']);
    chgRifiuta($s, fn () => chiApprova($this, $s), 'senza_versione', 'La versione ' . $s['versione']->numero . ' del rendiconto del 2026 è fermata dal 10/03/2027, ma la sua '
        . 'approvazione non è registrata. Registrala nella Sintesi del rendiconto, con «Registra l\'approvazione» sulla versione ' . $s['versione']->numero . '.');
    // Nessuna versione fermata.
    $s['versione']->delete();
    chgRifiuta($s, fn () => chiApprova($this, $s), 'senza_versione', 'Il rendiconto del 2026 non è ancora fermato per l\'assemblea. Fermalo nella Sintesi del rendiconto con '
        . '«Ferma per l\'assemblea»; dopo l\'assemblea, registra l\'approvazione con «Registra l\'approvazione».');
});

it('«Approva» si rifiuta con i fondi da riallineare, anche con il riparto «no»', function (bool $riparto) {
    $s = chiCaso($this, ['versione' => false]);
    $s['versione'] = cdpVersione($s['e26']->fresh(), ['riparto_approvato' => $riparto]);
    $conto = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'codice' => '10.99', 'nome' => 'Fondo di riserva', 'tipo' => 'attivo', 'categoria' => 'liquidita', 'created_at' => now(), 'updated_at' => now()]);
    \App\Models\Gestionale\Cassa::create(['condominio_id' => $s['c']->id, 'nome' => 'Fondo di riserva', 'tipo' => 'fondo', 'conto_contabile_id' => $conto, 'saldo_iniziale' => 100000, 'attiva' => true, 'sottotipo_fondo' => 'generico']);
    $scrittura = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e26']->id, 'gestione_id' => $s['g']->id, 'data_registrazione' => '2026-06-10', 'data_competenza' => '2026-06-10',
        'causale' => 'Dal fondo', 'tipo_movimento' => 'fattura_acquisto', 'numero_protocollo' => 'FONDO-1', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
    foreach ([[$conto, 'dare'], [$s['giornale']['costi'], 'avere']] as [$id, $lato]) {
        DB::table('righe_scritture')->insert(['scrittura_id' => $scrittura, 'conto_contabile_id' => $id, 'tipo_riga' => $lato, 'importo' => 30000, 'created_at' => now(), 'updated_at' => now()]);
    }
    $no = chgRifiuta($s, fn () => chiApprova($this, $s), 'fondi', 'Ci sono fondi da riallineare: 1 registrazione. Riallineali da «Giroconti», perché dopo non si scrive più nel 2026.');
    expect($no->dettagli)->toBe([$scrittura]);
})->with(['riparto approvato' => [true], 'riparto no' => [false]]);

it('senza le scelte «Approva» si ferma e le dice tutte insieme', function () {
    $s = chiCaso($this, ['emesse' => [1, 2, 3], 'pagate' => ['bianchi' => [1 => 30000, 2 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000]],
        'prima_di_terminare' => fn ($s) => null]);
    $prima = chiFoto($s);
    try {
        ChiusuraDellEsercizio::approva($s['c'], $s['e26']->fresh(), [], $this->user);
        $this->fail('il clic non si è fermato');
    } catch (ChiusuraRifiutataException $e) {
        expect($e->motivo)->toBe('scelte')->and(count($e->dettagli))->toBe(2)->and($e->getMessage())->toContain('€ 300,00')->toContain('€ 600,00');
    }
    expect(chiFoto($s))->toEqual($prima)->and(ChiusuraEsercizio::count())->toBe(0);
});

// --- «Annulla l'approvazione» e «Rifai le scelte» --------------------------------------------------------------------------------------------

it('«Annulla» vuole uno dei tre motivi, un esercizio approvato e nessun anno dopo già approvato; da bloccato non si annulla più', function () {
    $s = chiCaso($this);
    $annulla = fn (string $motivo = ChiusuraEsercizio::ERRORE_MATERIALE) => fn () => ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), $motivo, null, $this->user);
    $rifai = fn () => ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);
    chgRifiuta($s, $annulla(), 'non_approvato', 'Il 2026 è terminato: non c\'è un\'approvazione da annullare.');
    chiApprova($this, $s);
    foreach (['', 'ci ho ripensato', ChiusuraEsercizio::SCELTE_RIFATTE] as $motivo) {
        chgRifiuta($s, $annulla($motivo), 'motivo', 'Scegli perché l\'approvazione si annulla: un errore materiale, la delibera impugnata o annullata, un fatto sopravvenuto.');
    }

    // Un anno dopo già approvato: il suo rendiconto parte da questo riporto.
    $e28 = chgEsercizio($s, 2028, Esercizio::IN_CORSO);
    foreach ([Esercizio::APPROVATO, Esercizio::BLOCCATO] as $stato) {
        DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => $stato]);
        foreach ([$annulla(), $rifai] as $gesto) {
            // Con il 2027 bloccato la sua approvazione non si annulla più: la frase dice la strada che resta (Coda 1096).
            chgRifiuta($s, $gesto, 'anno_dopo', $stato === Esercizio::BLOCCATO
                ? 'Il 2027 è già bloccato: il suo rendiconto parte da questo riporto, e la sua approvazione non si annulla più. Una correzione si registra nell\'esercizio in corso.'
                : 'Il 2027 è già approvato: il suo rendiconto parte da questo riporto. Annulla prima l\'approvazione del 2027.');
        }
    }
    $e28->delete();
    DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => Esercizio::IN_CORSO]);

    ChiusuraDellEsercizio::blocca($s['c'], $s['e26']->fresh(), $this->user);
    foreach ([$annulla(), $rifai] as $gesto) {
        chgRifiuta($s, $gesto, 'bloccato', 'Il 2026 è bloccato: l\'approvazione non si annulla più. Una correzione si registra nell\'esercizio in corso.');
    }
});

it('«Annulla» scrive il motivo e la nota sulla chiusura e sulla versione; «Rifai le scelte» lascia approvata la versione', function () {
    $s = chiCaso($this);
    chiApprova($this, $s);
    $esito = ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);
    expect(array_column($esito['persone'], 'nome'))->toBe(['Bianchi', 'Rossi'])->and($esito['avvisi'])->toBe([])->and($s['versione']->fresh()->stato)->toBe(RendicontoVersione::APPROVATA)
        ->and(ChiusuraEsercizio::sole()->motivo)->toBe(ChiusuraEsercizio::SCELTE_RIFATTE);

    chiApprova($this, $s);
    ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), ChiusuraEsercizio::FATTO_SOPRAVVENUTO, '  La fattura dell\'acqua era doppia  ', $this->user);
    $chiusura = ChiusuraEsercizio::orderByDesc('id')->first();
    $versione = $s['versione']->fresh();
    expect([$chiusura->stato, $chiusura->motivo, $chiusura->nota, (int) $chiusura->annullata_da])->toBe([ChiusuraEsercizio::ANNULLATA, ChiusuraEsercizio::FATTO_SOPRAVVENUTO, 'La fattura dell\'acqua era doppia', (int) $this->user->id])
        ->and([$versione->stato, $versione->motivo_annullamento, $versione->nota_annullamento])->toBe([RendicontoVersione::ANNULLATA, ChiusuraEsercizio::FATTO_SOPRAVVENUTO, 'La fattura dell\'acqua era doppia'])
        ->and($s['e26']->fresh()->stato)->toBe(Esercizio::TERMINATO);

    // Senza una versione approvata non si riapprova: serve la versione nuova, e la frase dice che l'approvazione è annullata (Coda 1091).
    $versione->update(['annullata_il' => '2027-04-20 08:00:00']);
    chgRifiuta($s, fn () => chiApprova($this, $s), 'senza_versione', 'L\'approvazione del rendiconto del 2026 è stata annullata il 20/04/2027. Ferma una versione nuova nella '
        . 'Sintesi del rendiconto, con «Ferma per l\'assemblea», e registra la sua approvazione.');
    cdpVersione($s['e26']->fresh());
    expect((int) chiApprova($this, $s)->versione_id)->not->toBe((int) $versione->id)->and(chiSaldi($s, 'bianchi'))->toBe([30000]);
});

it('con il riporto rinviato e una versione nuova approvata dopo, «Annulla» annulla quella', function () {
    $s = chiCaso($this, ['versione' => false]);
    $prima = cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    chiApprova($this, $s);
    $prima->update(['stato' => RendicontoVersione::SOSTITUITA]);
    $nuova = cdpVersione($s['e26']->fresh());
    ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), ChiusuraEsercizio::ERRORE_MATERIALE, null, $this->user);
    expect([$prima->fresh()->stato, $nuova->fresh()->stato])->toBe([RendicontoVersione::SOSTITUITA, RendicontoVersione::ANNULLATA])->and($s['e26']->fresh()->stato)->toBe(Esercizio::TERMINATO);
});

it('dal riporto alla rata: il piano del 2027 lo chiede, e finché lo tiene «Annulla» e «Rifai» si rifiutano con i nomi e la strada', function () {
    $s = chiCaso($this);
    chiApprova($this, $s);
    DB::table('conti')->where('id', $s['voce']->id)->update(['importo' => 240000]);
    $gesti = [fn () => ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), ChiusuraEsercizio::ERRORE_MATERIALE, null, $this->user),
        fn () => ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user)];
    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e27']]), ['gestione_id' => $s['g']->id, 'nome' => 'Ordinaria 2027', 'tipo' => 'ordinario', 'numero_rate' => 4, 'giorno_scadenza' => 5,
        'data_prima_scadenza' => '2027-03-05', 'metodo_distribuzione' => 'prima_rata', 'applica_saldi' => true, 'genera_subito' => true, 'accetta_destinatari' => true, 'nota_destinatari' => 'Letto nella prova'])->assertSessionHasNoErrors();
    $piano = \App\Models\Gestionale\PianoRate::where('nome', 'Ordinaria 2027')->firstOrFail();
    $somma = fn (string $chi) => (int) RataQuote::whereHas('rata', fn ($q) => $q->where('piano_rate_id', $piano->id))->where('anagrafica_id', $s['persone'][$chi]->id)->sum('importo');
    // € 1.200,00 del preventivo e il riporto: Bianchi € 300,00, Rossi € 100,00.
    expect([$somma('bianchi'), $somma('rossi')])->toBe([150000, 130000]);
    foreach ($gesti as $gesto) {
        $no = chgRifiuta($s, $gesto, 'piano', 'Il piano «Ordinaria 2027» ha già preso il riporto di Bianchi e Rossi: riporta in bozza ed elimina il piano «Ordinaria 2027», poi riprova.');
        expect($no->dettagli)->toBe([['piano_rate_id' => (int) $piano->id, 'piano' => 'Ordinaria 2027', 'persone' => ['Bianchi', 'Rossi']]]);
    }

    // Eliminato il piano il riporto è di nuovo libero, e si annulla.
    DB::table('piani_rate')->where('id', $piano->id)->update(['stato' => 'bozza']);
    $this->actingAs($this->user)->delete(route('admin.gestionale.esercizi.piani-rate.destroy', [$s['c'], $s['e27'], $piano]))->assertSessionHasNoErrors();
    expect(Saldo::whereNotNull('chiusura_id')->where('is_applicato', true)->count())->toBe(0);
    $gesti[0]();
    expect(Saldo::whereNotNull('chiusura_id')->count())->toBe(0)->and(chiResta($s, 'bianchi', 4))->toBe(20000);
});

it('«Annulla» sgancia la gestione che il clic aveva agganciato, anche con un incasso del 2027 di prima; resta agganciata per ciò che è nato dopo', function (bool $dopo) {
    $s = chiCaso($this, ['agganciata' => false]);
    $this->travelTo('2027-01-20 10:00:00');
    lcdIncassa($this, $s, 'bianchi', [lcdQuota($s, 'bianchi', 4) => 5000], '2027-01-20');
    expect(DB::table('scritture_contabili')->where('esercizio_id', $s['e27']->id)->where('gestione_id', $s['g']->id)->count())->toBeGreaterThan(0);
    $this->travelTo('2027-02-10 10:00:00');
    $prima = chiFoto($s);
    chiApprova($this, $s, ['rate_non_pagate' => 'restano', 'gestioni' => [$s['g']->id => 'sua']]);
    if ($dopo) {
        lcdIncassa($this, $s, 'bianchi', [lcdQuota($s, 'bianchi', 4) => 1000], '2027-02-10');
    }
    $esito = ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), ChiusuraEsercizio::ERRORE_MATERIALE, null, $this->user);
    $agganciata = DB::table('esercizio_gestione')->where('esercizio_id', $s['e27']->id)->where('gestione_id', $s['g']->id)->exists();
    expect($agganciata)->toBe($dopo)->and($esito['avvisi'])->toBe($dopo
        ? ['La gestione «' . $s['g']->nome . '» resta anche nel 2027: lì c\'è ciò che è nato dopo l\'approvazione (delle registrazioni).'] : []);
    if (! $dopo) {
        expect(chiFoto($s))->toEqual($prima);
    }
})->with(['niente dopo' => [false], 'un incasso dopo' => [true]]);

// --- «Blocca» --------------------------------------------------------------------------------------------------------------------------------

it('il condòmino che prova a segnalare il pagamento di una rata riportata legge dov\'è andata, e non «Già pagata»', function () {
    $s = chiCaso($this, ['visibili' => true]);
    $utente = \App\Models\User::factory()->create(['email_verified_at' => now()]);
    $utente->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate(\App\Enums\Permission::VIEW_EVENTS->value));
    $s['persone']['bianchi']->update(['user_id' => $utente->id]);
    (new \App\Listeners\Gestionale\SyncScadenziarioWithPianoRate)->handle(new \App\Events\Gestionale\PianoRateStatusUpdated($s['c'], $s['e26'], $s['piano']->fresh(), $this->user,
        \App\Enums\StatoPianoRate::BOZZA, \App\Enums\StatoPianoRate::APPROVATO));
    $promemoria = fn (int $n) => \App\Models\Evento::where('meta->context->rata_id', lcdRata($s, $n))->where('tipo', \App\Enums\EventoTipo::SCADENZA_RATA_CONDOMINO->value)
        ->whereHas('anagrafiche', fn ($q) => $q->whereKey($s['persone']['bianchi']->id))->sole();
    chiApprova($this, $s);
    expect($promemoria(4)->meta)->toMatchArray(['status' => 'paid', 'importo_versato' => 10000, 'importo_riportato' => 20000, 'riportata_nel' => '2027'])
        ->and($promemoria(1)->meta)->toMatchArray(['status' => 'paid'])->not->toHaveKey('importo_riportato');

    $this->actingAs($utente)->post(route('user.eventi.report_payment', $promemoria(4)))
        ->assertRedirect()->assertSessionHas('error', 'Questa rata è stata riportata nel 2027: qui non c\'è niente da versare.');
    $this->actingAs($utente)->post(route('user.eventi.report_payment', $promemoria(1)))->assertRedirect()->assertSessionHas('error', 'Già pagata.');
});

it('«Blocca» vuole un esercizio approvato, con il conguaglio riportato', function () {
    $s = chiCaso($this, ['versione' => false]);
    $blocca = fn (bool $lostesso = false) => fn () => ChiusuraDellEsercizio::blocca($s['c'], $s['e26']->fresh(), $this->user, $lostesso);
    chgRifiuta($s, $blocca(), 'non_approvato', 'Il 2026 è terminato: si blocca un esercizio approvato.');
    $versione = cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    chiApprova($this, $s);
    foreach ([false, true] as $lostesso) {
        chgRifiuta($s, $blocca($lostesso), 'riporto_rinviato', 'Il conguaglio del 2026 non è ancora riportato, e da bloccato non si potrebbe più: registra prima l\'approvazione del riparto e riportalo.');
    }
    ChiusuraDellEsercizio::approvaIlRiparto($s['c'], $s['e26']->fresh(), ['data_delibera' => '2027-02-10', 'numero_verbale' => '12'], $this->user);
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(), $this->user);
    expect($blocca()()->stato)->toBe(Esercizio::BLOCCATO)->and(ChiusuraEsercizio::sole()->bloccata_il)->not->toBeNull()->and($versione->fresh()->stato)->toBe(RendicontoVersione::APPROVATA);
    chgRifiuta($s, $blocca(), 'non_approvato', 'Il 2026 è bloccato: non è cambiato niente.');
});

it('«Blocca» con una riga rimasta fuori si ferma con il nome e la cifra, e prosegue con la conferma', function () {
    $s = chiCaso($this);
    $chiusura = chiApprova($this, $s);
    $chiusura->update(['righe' => ['fuori' => [['gestione_id' => $s['g']->id, 'anagrafica_id' => $s['persone']['rossi']->id, 'immobile_id' => $s['immobili']['2']->id, 'nome' => 'Rossi', 'unita' => 'Interno 2',
        'spesa' => 64000, 'perche' => 'non_disponibile']]] + $chiusura->righe]);
    chgRifiuta($s, fn () => ChiusuraDellEsercizio::blocca($s['c'], $s['e26']->fresh(), $this->user), 'righe_fuori',
        'Restano fuori dal riporto: Rossi, Interno 2, spesa € 640,00. Da bloccato non si potranno più riportare: conferma se vuoi bloccare lo stesso.');
    expect(ChiusuraDellEsercizio::quandoSiBlocca($s['e26']->fresh()))->toBe(['dal' => null, 'perche' => 'righe_fuori'])
        ->and(ChiusuraDellEsercizio::blocca($s['c'], $s['e26']->fresh(), $this->user, true)->stato)->toBe(Esercizio::BLOCCATO);
});

it('un esercizio approvato con i dati di prima, senza una chiusura, si blocca; «Annulla» non ha niente da annullare', function () {
    $s = chiCaso($this);
    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => Esercizio::APPROVATO]);
    chgRifiuta($s, fn () => ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), ChiusuraEsercizio::ERRORE_MATERIALE, null, $this->user), 'non_approvato',
        'Il 2026 è approvato: non c\'è un\'approvazione da annullare.');
    expect(ChiusuraDellEsercizio::blocca($s['c'], $s['e26']->fresh(), $this->user)->stato)->toBe(Esercizio::BLOCCATO);
});

it('gli altri rifiuti di «Riporta il conguaglio» e del riparto approvato dopo', function () {
    $s = chiCaso($this, ['versione' => false]);
    $riporta = fn () => ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(), $this->user);
    $riparto = fn (string $giorno) => fn () => ChiusuraDellEsercizio::approvaIlRiparto($s['c'], $s['e26']->fresh(), ['data_delibera' => $giorno], $this->user);
    chgRifiuta($s, $riparto('2027-02-10'), 'senza_versione', 'Il rendiconto del 2026 non è ancora fermato per l\'assemblea. Fermalo nella Sintesi del rendiconto con '
        . '«Ferma per l\'assemblea»; dopo l\'assemblea, registra l\'approvazione con «Registra l\'approvazione».');
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    chgRifiuta($s, $riporta, 'non_approvato', 'Il 2026 è terminato: il conguaglio si riporta con l\'esercizio approvato.');
    chiApprova($this, $s);
    chgRifiuta($s, $riporta, 'riparto', 'L\'assemblea non ha ancora approvato il riparto del 2026: registra prima la sua approvazione.');
    foreach (['2027-02-09', '2027-02-11'] as $giorno) {
        chgRifiuta($s, $riparto($giorno), 'data', 'La data della delibera del riparto è fra il 10/02/2027, quando l\'assemblea ha approvato il consuntivo, e oggi.');
    }
    $riparto('2027-02-10')();
    chgRifiuta($s, $riparto('2027-02-10'), 'riparto_approvato', 'Il riparto della versione 1 è già approvato.');
    $riporta();
    chgRifiuta($s, $riporta, 'niente', 'Il conguaglio del 2026 è già tutto nel 2027.');
});

// --- Un condominio grande --------------------------------------------------------------------------------------------------------------------

it('con 200 unità il clic e l\'annullamento ci mettono pochi secondi', function () {
    $unita = [];
    foreach (range(1, 200) as $n) {
        $unita[(string) $n] = ['p' . $n, 5];
    }
    $s = chiCaso($this, ['unita' => $unita, 'pagate' => ['p1' => [1 => 3000, 2 => 3000, 3 => 3000, 4 => 3000]], 'preventivo' => 2400000, 'spesa' => 2600000]);
    $prima = chiFoto($s);
    $via = microtime(true);
    $chiusura = chiApprova($this, $s);
    $clic = microtime(true) - $via;
    ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), ChiusuraEsercizio::ERRORE_MATERIALE, null, $this->user);
    $tutto = microtime(true) - $via;
    expect(count($chiusura->righe['persone']))->toBe(200)->and($clic)->toBeLessThan(20.0)->and($tutto)->toBeLessThan(40.0)->and(chiFoto($s))->toEqual($prima);
});
