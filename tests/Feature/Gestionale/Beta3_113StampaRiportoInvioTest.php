<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Anagrafica;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\RegistroInvio;
use App\Notifications\Gestionale\StampaDelRiportoNotification;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use App\Services\Gestionale\Esercizi\StampaDelRiporto;
use App\Services\Gestionale\Esercizi\StradaDellaChiusura;
use App\Services\Gestionale\InvioDellaStampaDelRiporto;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

/**
 * L'invio della stampa del riporto per email (1.13.0-beta.3): la finestra, l'anteprima di chi riceve, l'invio (la pagina di ogni persona, il PDF conservato, il
 * registro, il tetto), il PDF da scaricare e l'elenco di chi l'ha già ricevuta. Le cifre vengono solo dalla chiusura scritta, mai dal conguaglio di oggi.
 *
 * Il caso è quello della chiusura: Bianchi e Rossi, conguaglio € 100,00 ciascuno, Bianchi con la quarta rata non pagata (€ 200,00). Con «Vanno nel saldo»
 * Bianchi passa € 300,00 e Rossi € 100,00. Nessuna email vera: la coda è finta, o il trasporto è `array`.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    config(['mail.default' => 'array']);
    $this->user = be52Utente();
    $this->withoutVite();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

function sriRotta(array $s, string $nome, array $altro = []): string
{
    return route('admin.gestionale.esercizi.stampa-riporto.' . $nome, ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id] + $altro);
}

/** Le scelte della finestra: chi ha qualcosa che passa, la primaria e la secondaria, l'oggetto e il testo del programma. */
function sriScelte(array $altro = []): array
{
    return array_merge(['chi' => 'con_riporto', 'indirizzi' => ['email', 'email_secondaria'], 'oggetto' => InvioDellaStampaDelRiporto::OGGETTO_DI_SERIE,
        'testo' => InvioDellaStampaDelRiporto::TESTO_DI_SERIE], $altro);
}

/** Il caso approvato con il riporto, e il giorno di oggi dopo il clic. */
function sriApprovato($test, array $caso = [], array $scelte = []): array
{
    $s = chiCaso($test, $caso);
    chiApprova($test, $s, $scelte);
    $test->travelTo('2027-02-12 10:00:00');

    return $s;
}

function sriRighe(array $s, ?string $chi = null): \Illuminate\Support\Collection
{
    return RegistroInvio::where('condominio_id', $s['c']->id)->where('tipo', RegistroInvio::TIPO_STAMPA_RIPORTO)
        ->when($chi !== null, fn ($q) => $q->where('anagrafica_id', $s['persone'][$chi]->id))->orderBy('id')->get();
}

/** Le pagine di un PDF, contate con FPDI (la libreria che mPDF porta con sé). */
function sriPagine(string $pdf): int
{
    return (new \Mpdf\Mpdf(['tempDir' => storage_path('framework/cache/mpdf')]))->setSourceFile(\setasign\Fpdi\PdfParser\StreamReader::createByString($pdf));
}

function sriTesto(\Symfony\Component\Mime\Email $email): string
{
    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $email->getHtmlBody()), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

it('la finestra sa quante persone ha ogni scelta, i saldi non ancora in un piano, e parte dall\'oggetto e dal testo del programma', function () {
    $s = sriApprovato($this);
    $o = $this->actingAs($this->user)->getJson(sriRotta($s, 'opzioni'))->assertOk()->json();

    expect($o['oggetto'])->toBe(InvioDellaStampaDelRiporto::OGGETTO_DI_SERIE)->and($o['testo_di_serie'])->toBe(InvioDellaStampaDelRiporto::TESTO_DI_SERIE)
        ->and($o['indirizzi'])->toBe(['email', 'email_secondaria'])
        ->and($o['conteggi'])->toBe(['con_riporto' => 2, 'tutte' => 2, 'a_debito' => 2, 'a_credito' => 0, 'con_email' => 2])
        // I due saldi del riporto non sono in un piano: il foglio dirà «con le rate del 2027».
        ->and($o['saldi_senza_piano'])->toBe(2)->and($o['quando_senza_piano'])->toBe('con le rate del 2027')->and($o['senza_server_posta'])->toBeFalse()
        ->and($o['tetto_fogli'])->toBe(200)->and($o['campi'])->toHaveKeys(['[nome]', '[condominio]', '[esercizio]']);
});

it('con le rate che restano sul loro piano, la scelta di partenza e «a debito» contano anche ciò che resta da pagare', function () {
    $s = sriApprovato($this, [], ['rate_non_pagate' => ChiusuraEsercizio::RESTANO]);
    $o = $this->actingAs($this->user)->getJson(sriRotta($s, 'opzioni'))->assertOk()->json();

    expect($o['conteggi'])->toMatchArray(['con_riporto' => 2, 'tutte' => 2, 'a_debito' => 2]);
});

it('l\'anteprima dice chi riceve la stampa e a quali indirizzi, chi non ne ha uno, e mostra il messaggio della prima persona con i campi riempiti', function () {
    $s = sriApprovato($this);
    $s['persone']['bianchi']->forceFill(['email_secondaria' => 'bianchi.casa@prova.it'])->save();
    $s['persone']['rossi']->forceFill(['email' => null, 'pec' => 'rossi@pec.prova.it'])->save();

    $a = $this->actingAs($this->user)->postJson(sriRotta($s, 'anteprima'), sriScelte())->assertOk()->json();

    expect(array_column($a['persone'], 'nome'))->toBe(['Bianchi', 'Rossi'])
        ->and(array_column($a['persone'][0]['indirizzi'], 'indirizzo'))->toBe([$s['persone']['bianchi']->email, 'bianchi.casa@prova.it'])
        ->and($a['persone'][1])->toMatchArray(['senza_email' => true, 'solo_pec' => true, 'indirizzi' => []])
        ->and($a['messaggi'])->toBe(2)->and($a['senza_indirizzo'])->toBe(['Rossi'])->and($a['partono'])->toBe(['persone' => 1, 'messaggi' => 2])
        ->and($a['conteggi']['con_email'])->toBe(2)
        ->and($a['esempio']['persona'])->toBe('Bianchi')->and($a['esempio']['oggetto'])->toBe($s['c']->nome . ': che cosa passa dal 2026 al nuovo esercizio')
        ->and($a['esempio']['saluto'])->toBe('Gentile Bianchi,')
        ->and($a['esempio']['righe'][0])->toContain('che cosa passa dal 2026 al nuovo esercizio')->not->toContain('[esercizio]')
        ->and(end($a['esempio']['righe']))->toBe(StampaDelRiportoNotification::rigaDelFoglio('12/02/2027 alle 11:00'));
});

it('l\'invio: una pagina per persona, il PDF conservato e allegato a ogni suo indirizzo e mai a un altro; il registro con le cifre della chiusura scritta', function () {
    Queue::fake();
    $s = sriApprovato($this);
    $s['persone']['bianchi']->forceFill(['email_secondaria' => 'bianchi.casa@prova.it'])->save();

    $r = $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte())->assertOk()->json();
    expect($r)->toMatchArray(['persone' => 2, 'messaggi' => 3, 'in_coda' => 3, 'non_partite' => 0, 'senza_indirizzo' => [], 'restanti' => null, 'aggiunte' => 0, 'uscite' => 0]);

    $righe = sriRighe($s);
    expect($righe->pluck('destinatario')->all())->toBe([$s['persone']['bianchi']->email, 'bianchi.casa@prova.it', $s['persone']['rossi']->email])
        ->and($righe->pluck('stato')->unique()->all())->toBe(['in_coda']);
    $bianchi = sriRighe($s, 'bianchi');
    $documento = DB::table('documenti')->where('id', $bianchi[0]->dati['documento_id'])->first();
    $conservato = Storage::disk('local')->get($documento->path);
    // Una pagina sola, la sua; le due righe di Bianchi tengono un solo documento e un'impronta sola.
    expect(sriPagine($conservato))->toBe(1)
        ->and($bianchi->pluck('dati.documento_id')->unique())->toHaveCount(1)->and($bianchi->pluck('dati.stampa')->unique())->toHaveCount(1)
        ->and($bianchi->pluck('impronta')->unique()->all())->toBe([hash('sha256', $conservato)])
        ->and($documento->documentable_type)->toBe(RegistroInvio::class)->and($documento->path)->toContain('/riporto/')
        ->and(DB::table('documenti')->where('documentable_type', RegistroInvio::class)->count())->toBe(2);

    // La riga del registro: l'esercizio approvato, il testo usato, le cifre scritte dal riporto, il giorno e l'ora della preparazione.
    $dati = $bianchi[0]->dati;
    $voci = array_column(StampaDelRiporto::dati(ChiusuraEsercizio::dellEsercizio($s['e26']->id), StampaDelRiporto::persone(ChiusuraEsercizio::dellEsercizio($s['e26']->id), 'tutte')), null, 'nome');
    expect($bianchi[0]->documentabile_type)->toBe(\App\Models\Esercizio::class)->and($bianchi[0]->documentabile_id)->toBe($s['e26']->id)
        ->and($dati['esercizio_id'])->toBe($s['e26']->id)->and($dati['preparata_il'])->toBe('12/02/2027 alle 11:00')
        ->and($dati['testo_modello'])->toBe(InvioDellaStampaDelRiporto::TESTO_DI_SERIE)->and($dati['testo'])->toContain('dal 2026')->not->toContain('[esercizio]')
        ->and($dati['cifre'])->toBe(['passa' => 30000, 'conguaglio' => 10000, 'restano' => 0])
        ->and($dati['cifre']['passa'])->toBe($voci['Bianchi']['passa'])
        ->and(sriRighe($s, 'rossi')[0]->dati['cifre'])->toBe(['passa' => 10000, 'conguaglio' => 10000, 'restano' => 0]);

    // I messaggi partono dopo: l'allegato è la pagina conservata, uno per indirizzo, ognuno con la pagina della sua persona.
    foreach (Queue::pushed(SendQueuedNotifications::class) as $lavoro) {
        $lavoro->handle(app(ChannelManager::class));
    }
    $messaggi = collect(app('mailer')->getSymfonyTransport()->messages())->map->getOriginalMessage();
    $a = fn (string $indirizzo) => $messaggi->first(fn ($m) => $m->getTo()[0]->getAddress() === $indirizzo);
    $perBianchi = $a('bianchi.casa@prova.it');
    expect($messaggi)->toHaveCount(3)->and($messaggi->map(fn ($m) => count($m->getTo()))->unique()->all())->toBe([1])
        ->and(hash('sha256', $perBianchi->getAttachments()[0]->getBody()))->toBe(hash('sha256', $conservato))
        ->and(hash('sha256', $a($s['persone']['rossi']->email)->getAttachments()[0]->getBody()))->toBe(sriRighe($s, 'rossi')->sole()->impronta)
        ->and($perBianchi->getAttachments()[0]->getFilename())->toBe(\App\Services\PDF\PdfService::nomeFile('riporto', $s['c']->nome, '2026', 'bianchi'))
        ->and($perBianchi->getSubject())->toBe($s['c']->nome . ': che cosa passa dal 2026 al nuovo esercizio')
        ->and(sriTesto($perBianchi))->toContain('Gentile Bianchi,')->toContain('Il foglio in allegato è stato preparato il 12/02/2027 alle 11:00')
        ->and(sriRighe($s)->pluck('stato')->unique()->all())->toBe(['inviata']);
});

it('le persone dell\'invio sono quelle della scelta, nell\'ordine dei nomi; chi è «viste» e rimasta riceve, chi entra dopo l\'anteprima no', function () {
    Queue::fake();
    // Rossi non ha niente da passare e nessuna rata aperta: solo Bianchi ha una pagina nella scelta di partenza.
    $s = sriApprovato($this, ['pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 10000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]], 'spesa' => 240000]);
    $chiusura = ChiusuraEsercizio::dellEsercizio($s['e26']->id);
    $partenza = StampaDelRiporto::persone($chiusura, 'con_riporto');
    $tutte = StampaDelRiporto::persone($chiusura, 'tutte');

    $a = $this->actingAs($this->user)->postJson(sriRotta($s, 'anteprima'), sriScelte(['chi' => 'tutte']))->assertOk()->json();
    expect(array_column($a['persone'], 'id'))->toBe($tutte);

    // «Tutte»: le viste sono quelle dell'anteprima.
    $r = $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte(['chi' => 'tutte', 'viste' => $tutte, 'in_anteprima' => $tutte]))->assertOk()->json();
    expect($r['persone'])->toBe(count($tutte));

    // Una persona tolta nell'anteprima non riceve niente; una entrata dopo (non fra quelle in anteprima) non riceve niente e la risposta lo dice.
    RegistroInvio::query()->delete();
    $r = $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte(['chi' => 'tutte', 'viste' => [$tutte[0]], 'in_anteprima' => [$tutte[0]]]))->assertOk()->json();
    expect($r['persone'])->toBe(1)->and($r['aggiunte'])->toBe(count($tutte) - 1)->and(sriRighe($s)->pluck('anagrafica_id')->unique()->all())->toBe([$tutte[0]])
        ->and(count($partenza))->toBeLessThanOrEqual(count($tutte));
});

it('la scelta «con un indirizzo» lascia fuori chi non ne ha, e «a credito» è vuota se nessuno è a credito', function () {
    $s = sriApprovato($this);
    $s['persone']['rossi']->forceFill(['email' => null, 'email_secondaria' => null, 'pec' => null])->save();

    $a = $this->actingAs($this->user)->postJson(sriRotta($s, 'anteprima'), sriScelte(['chi' => 'con_email']))->assertOk()->json();
    expect(array_column($a['persone'], 'nome'))->toBe(['Bianchi'])->and($a['conteggi'])->toMatchArray(['con_email' => 1, 'tutte' => 2]);
    $a = $this->actingAs($this->user)->postJson(sriRotta($s, 'anteprima'), sriScelte(['chi' => 'a_credito']))->assertOk()->json();
    expect($a['persone'])->toBe([])->and($a['esempio'])->toBeNull();
    // Una scelta che non esiste riparte da quella di partenza.
    $a = $this->actingAs($this->user)->postJson(sriRotta($s, 'anteprima'), sriScelte(['chi' => 'nessuna']))->assertOk()->json();
    expect(array_column($a['persone'], 'nome'))->toBe(['Bianchi', 'Rossi']);
});

// La lente «decide l'amministratore» della chiusura della beta (R2): una richiesta senza `chi` o senza `indirizzi`, o con un `chi` che non c'è, partiva
// lo stesso con quelli di partenza (chi ha qualcosa che passa, la primaria e la secondaria). La finestra li manda sempre: senza, non parte niente.
it('senza chi riceve o senza gli indirizzi non parte niente, e un chi che non c\'è non vale quello di partenza', function () {
    Queue::fake();
    $s = sriApprovato($this);
    $senza = fn (string $campo) => array_diff_key(sriScelte(), [$campo => true]);

    $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), $senza('chi'))->assertStatus(422)->assertJson(['message' => InvioDellaStampaDelRiporto::SCEGLI_CHI_E_DOVE]);
    $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte(['chi' => 'boh']))->assertStatus(422)->assertJson(['message' => InvioDellaStampaDelRiporto::SCEGLI_CHI_E_DOVE]);
    $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), $senza('indirizzi'))->assertStatus(422)->assertJson(['message' => InvioDellaStampaDelRiporto::SCEGLI_CHI_E_DOVE]);
    $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte(['indirizzi' => 'email']))->assertStatus(422)->assertJson(['message' => InvioDellaStampaDelRiporto::SCEGLI_CHI_E_DOVE]);

    expect(sriRighe($s))->toHaveCount(0)->and(Queue::pushed(SendQueuedNotifications::class))->toHaveCount(0);
});

it('il testo: i campi che l\'email non ha si rifiutano, l\'oggetto e il testo servono, senza indirizzi o senza server di posta non parte niente', function () {
    Queue::fake();
    $s = sriApprovato($this);

    $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte(['testo' => 'Il totale è [totale].']))->assertStatus(422)
        ->assertJson(['message' => InvioDellaStampaDelRiporto::CAMPI_CHE_NON_CI_SONO]);
    $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte(['oggetto' => '  ']))->assertStatus(422)->assertJson(['message' => InvioDellaStampaDelRiporto::SERVE_L_OGGETTO]);
    $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte(['testo' => '']))->assertStatus(422)->assertJson(['message' => InvioDellaStampaDelRiporto::SERVE_IL_TESTO]);
    $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte(['indirizzi' => []]))->assertStatus(422)->assertJson(['message' => InvioDellaStampaDelRiporto::SCEGLI_GLI_INDIRIZZI]);
    $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte(['indirizzi' => ['pec']]))->assertStatus(422)->assertJson(['message' => InvioDellaStampaDelRiporto::NESSUNA_PERSONA]);
    config(['mail.default' => 'log']);
    $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte())->assertStatus(422)->assertJson(['message' => InvioDellaStampaDelRiporto::SENZA_SERVER_POSTA]);

    expect(sriRighe($s))->toHaveCount(0)->and(Queue::pushed(SendQueuedNotifications::class))->toHaveCount(0)->and(DB::table('documenti')->where('documentable_type', RegistroInvio::class)->count())->toBe(0);
});

it('senza una chiusura approvata o con il riporto rinviato non si manda niente: lo dice la risposta', function () {
    Queue::fake();
    $s = chiCaso($this);
    chiTermina($this, $s);
    $this->actingAs($this->user)->getJson(sriRotta($s, 'opzioni'))->assertStatus(422)->assertJson(['message' => InvioDellaStampaDelRiporto::NON_RIPORTATO]);
    $this->actingAs($this->user)->postJson(sriRotta($s, 'anteprima'), sriScelte())->assertStatus(422);
    $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte())->assertStatus(422);
    $this->actingAs($this->user)->get(sriRotta($s, 'pdf'))->assertNotFound();

    // Con il riparto non detto dal verbale e «aspetta» il riporto è rinviato: la strada non offre il pulsante e il servizio non manda.
    DB::table('rendiconto_versioni')->where('esercizio_id', $s['e26']->id)->where('stato', 'approvata')->update(['riparto_approvato' => null]);
    ChiusuraDellEsercizio::approva($s['c'], $s['e26']->fresh(), chiScelte(['riparto' => ChiusuraDellEsercizio::ASPETTA]), $this->user);
    expect(ChiusuraEsercizio::dellEsercizio($s['e26']->id)->stato)->toBe(ChiusuraEsercizio::RIPORTO_RINVIATO)
        ->and(array_column(StradaDellaChiusura::per($s['c'])['secondarie'], 'chiave'))->not->toContain('stampa_riporto')
        ->and(StradaDellaChiusura::per($s['c'])['indirizzi']['stampa_riporto'])->toBeNull();
    $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte())->assertStatus(422)->assertJson(['message' => InvioDellaStampaDelRiporto::NON_RIPORTATO]);
    expect(sriRighe($s))->toHaveCount(0);
});

it('un esercizio di un altro condominio, una persona che non è fra i condòmini della chiusura e un PDF di un estraneo fanno 404 e non scrivono niente', function () {
    Queue::fake();
    $s = sriApprovato($this);
    $altro = \App\Models\Condominio::factory()->create();
    $estranea = Anagrafica::forceCreate(['nome' => 'Estranea', 'email' => 'estranea@prova.it', 'indirizzo' => 'Via Lontana 1', 'codice_fiscale' => 'ESTRNA0000000001']);
    $url = fn (string $nome) => route('admin.gestionale.esercizi.stampa-riporto.' . $nome, ['condominio' => $altro->id, 'esercizio' => $s['e26']->id]);

    $this->actingAs($this->user)->getJson($url('opzioni'))->assertNotFound();
    $this->actingAs($this->user)->postJson($url('anteprima'), sriScelte())->assertNotFound();
    $this->actingAs($this->user)->postJson($url('invia'), sriScelte())->assertNotFound();
    $this->actingAs($this->user)->get($url('pdf'))->assertNotFound();
    $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte(['viste' => [$s['persone']['bianchi']->id, $estranea->id]]))->assertNotFound();
    $this->actingAs($this->user)->get(sriRotta($s, 'pdf', ['persone' => [$estranea->id]]))->assertNotFound();

    expect(sriRighe($s))->toHaveCount(0)->and(Queue::pushed(SendQueuedNotifications::class))->toHaveCount(0);
});

it('chi non entra nel pannello non apre e non scrive niente, su tutte e quattro le rotte: un condòmino 403, un ospite 401', function () {
    Queue::fake();
    $s = sriApprovato($this);
    $condomino = \App\Models\User::factory()->create();
    $rotte = [['get', 'opzioni'], ['post', 'anteprima'], ['post', 'invia'], ['get', 'pdf']];
    foreach ($rotte as [$metodo, $nome]) {
        $risposta = $metodo === 'get' ? $this->actingAs($condomino)->getJson(sriRotta($s, $nome)) : $this->actingAs($condomino)->postJson(sriRotta($s, $nome), sriScelte());
        expect($risposta->status())->toBe(403, $nome . ', un condòmino');
    }
    $this->app['auth']->forgetGuards();
    foreach ($rotte as [$metodo, $nome]) {
        $risposta = $metodo === 'get' ? $this->getJson(sriRotta($s, $nome)) : $this->postJson(sriRotta($s, $nome), sriScelte());
        expect($risposta->status())->toBe(401, $nome . ', un ospite');
    }
    expect(sriRighe($s))->toHaveCount(0)->and(Queue::pushed(SendQueuedNotifications::class))->toHaveCount(0);
});

it('il PDF da scaricare: una pagina per persona della scelta, o la pagina di una persona sola, e 404 se la scelta è vuota', function () {
    $s = sriApprovato($this);

    $tutte = $this->actingAs($this->user)->get(sriRotta($s, 'pdf', ['chi' => 'tutte']))->assertOk();
    expect($tutte->headers->get('Content-Type'))->toBe('application/pdf')->and(sriPagine($tutte->getContent()))->toBe(2);
    $una = $this->actingAs($this->user)->get(sriRotta($s, 'pdf', ['persone' => [$s['persone']['rossi']->id]]))->assertOk();
    expect(sriPagine($una->getContent()))->toBe(1)->and($una->headers->get('Content-Disposition'))->toContain(\App\Services\PDF\PdfService::nomeFile('riporto', $s['c']->nome, '2026', 'rossi'));
    $this->actingAs($this->user)->get(sriRotta($s, 'pdf', ['chi' => 'a_credito']))->assertNotFound();
    // Scaricare non scrive niente.
    expect(sriRighe($s))->toHaveCount(0);
});

it('senza il servizio della coda partono al massimo cinquanta messaggi per volta, a persone intere: l\'anteprima lo dice, la risposta dice quante restano e «Invia le altre» le manda', function () {
    Queue::fake();
    config(['queue.default' => 'sync']);
    // 54 unità da 18 millesimi e una da 28: 55 persone, una email ciascuna, tutte con il conguaglio che passa.
    $unita = [];
    for ($i = 1; $i <= 54; $i++) {
        $unita[(string) $i] = ['p' . $i, 18];
    }
    $unita['55'] = ['p55', 28];
    $s = sriApprovato($this, ['unita' => $unita, 'emesse' => [1], 'pagate' => []]);
    $tutte = StampaDelRiporto::persone(ChiusuraEsercizio::dellEsercizio($s['e26']->id), 'tutte');

    $a = $this->actingAs($this->user)->postJson(sriRotta($s, 'anteprima'), sriScelte(['chi' => 'tutte', 'indirizzi' => ['email']]))->assertOk()->json();
    expect(count($tutte))->toBe(55)->and($a['messaggi'])->toBe(55)->and($a['partono'])->toBe(['persone' => 50, 'messaggi' => 50])->and($a['tetto_messaggi'])->toBe(50);

    $r = $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte(['chi' => 'tutte', 'indirizzi' => ['email'], 'viste' => array_column($a['persone'], 'id')]))->assertOk()->json();
    expect(Queue::pushed(SendQueuedNotifications::class))->toHaveCount(50)->and($r['messaggi'])->toBe(50)->and($r['restanti']['persone'])->toBe(array_slice($tutte, 50))->and($r['restanti']['messaggi'])->toBe(5);

    $poi = $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte(['chi' => 'tutte', 'indirizzi' => ['email'], 'viste' => $r['restanti']['persone']]))->assertOk()->json();
    expect(Queue::pushed(SendQueuedNotifications::class))->toHaveCount(55)->and($poi['restanti'])->toBeNull()
        ->and(RegistroInvio::where('tipo', RegistroInvio::TIPO_STAMPA_RIPORTO)->distinct()->count('anagrafica_id'))->toBe(55);
});

it('l\'anteprima dice l\'ultimo invio di ogni persona, e «Annulla l\'approvazione» elenca chi l\'ha già ricevuta, senza ritirarla', function () {
    Queue::fake();
    $s = sriApprovato($this);
    expect(StradaDellaChiusura::per($s['c'])['stampa_riporto_partita'])->toBe(['partita' => [], 'in_coda' => []]);

    $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte(['viste' => [$s['persone']['bianchi']->id]]))->assertOk();
    $a = $this->actingAs($this->user)->postJson(sriRotta($s, 'anteprima'), sriScelte())->assertOk()->json();
    expect($a['persone'][0]['ultimo'])->toMatchArray(['stato' => 'in_coda'])->and($a['persone'][0]['ultimo']['righe'])->toHaveCount(1)->and($a['persone'][1]['ultimo'])->toBeNull()
        ->and(StradaDellaChiusura::per($s['c'])['stampa_riporto_partita'])->toBe(['partita' => [], 'in_coda' => ['Bianchi']]);

    // Il server accetta il messaggio: la riga è «inviata», e la strada dice «partita».
    foreach (Queue::pushed(SendQueuedNotifications::class) as $lavoro) {
        $lavoro->handle(app(ChannelManager::class));
    }
    expect(StradaDellaChiusura::per($s['c'])['stampa_riporto_partita'])->toBe(['partita' => ['Bianchi'], 'in_coda' => []]);

    // L'annullamento non ritira niente: le righe e il PDF restano come prova di ciò che è partito.
    ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), ChiusuraEsercizio::ERRORE_MATERIALE, null, $this->user);
    expect(sriRighe($s))->toHaveCount(1)->and(DB::table('documenti')->where('documentable_type', RegistroInvio::class)->count())->toBe(1);

    // Una versione nuova, approvata di nuovo, con un'altra chiusura: l'invio di prima aveva le cifre di quella annullata, e non è «già partito» per questa.
    cdpVersione($s['e26']->fresh());
    chiApprova($this, $s);
    $a = $this->actingAs($this->user)->postJson(sriRotta($s, 'anteprima'), sriScelte())->assertOk()->json();
    expect(StradaDellaChiusura::per($s['c'])['stampa_riporto_partita'])->toBe(['partita' => [], 'in_coda' => []])
        ->and(array_column($a['persone'], 'ultimo'))->toBe([null, null]);
});

it('un errore del programma mentre il messaggio si accoda: la riga è «non partita», con la frase del programma, e il PDF resta conservato', function () {
    $s = sriApprovato($this);
    // Una coda che non si apre: il messaggio non si accoda nemmeno.
    config(['queue.connections.chiusa' => ['driver' => 'chiusa'], 'queue.default' => 'chiusa']);

    $r = $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte(['indirizzi' => ['email']]))->assertOk()->json();
    $riga = sriRighe($s, 'bianchi')->sole();

    expect($r['non_partite'])->toBe(2)->and($riga->stato)->toBe('non_partita')->and($riga->errore)->toStartWith('Errore del programma: ')
        ->and($r['errori'])->toBe([\App\Services\Gestionale\Ricevute\ErroreDiPosta::FRASE_DEL_PROGRAMMA])
        // La prova di ciò che si è provato a mandare resta, e l'ultimo invio accanto alla persona lo dice.
        ->and(DB::table('documenti')->where('documentable_type', RegistroInvio::class)->count())->toBe(2)
        ->and($r['ultimi'][$s['persone']['bianchi']->id]['stato'])->toBe('non_partito');
});

it('le cifre sono solo quelle scritte dal riporto: una spesa registrata dopo l\'approvazione non cambia ciò che parte, e coincide con i saldi scritti', function () {
    Queue::fake();
    $s = sriApprovato($this);
    // Una spesa nuova nell'esercizio approvato: la lettura di oggi del conguaglio cambierebbe, la chiusura scritta no.
    bstSpesa($s, $s['e26'], 80000, '2027-02-11');

    $this->actingAs($this->user)->postJson(sriRotta($s, 'invia'), sriScelte())->assertOk();
    foreach (['bianchi', 'rossi'] as $chi) {
        $saldi = (int) \App\Models\Saldo::where('chiusura_id', ChiusuraEsercizio::dellEsercizio($s['e26']->id)->id)->where('anagrafica_id', $s['persone'][$chi]->id)->sum('saldo_iniziale');
        $cifre = sriRighe($s, $chi)->first()->dati['cifre'];
        expect($cifre['passa'])->toBe($saldi)->and($cifre['conguaglio'])->toBe(10000);
    }
});
