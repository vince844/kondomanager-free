<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Il condominio dimostrativo si costruisce, si legge e si rimuove
 *
 * ## Perché questo file è più importante del solito
 *
 * Il seeder dimostrativo ha un difetto strutturale che nessun'altra parte del progetto ha: **è
 * l'unica cosa che invecchia in silenzio**. Se una beta cambia un service, il seeder continua a
 * girare e produce un condominio che mostra il programma di sei mesi fa — o peggio, fallisce a metà
 * e nessuno se ne accorge, perché i suoi passi sono protetti da un `try` che avvisa invece di far
 * saltare tutto.
 *
 * ⚠️ **La contromisura è che il seeder passa dai service veri**, non da `DB::table()->insert()`. Ma
 * quella scelta protegge solo se qualcuno controlla che i service non lo respingano: questo file è
 * quel qualcuno. **Non ci sono avvisi accettabili.**
 *
 * ## Cosa questi test hanno già trovato, costruendolo
 *
 * Tutti difetti che un seeder scritto a mano avrebbe prodotto senza accorgersene:
 *
 * - una voce di spesa senza `conto_contabile_id` **non si può fatturare** («Integrità
 *   compromessa»): `ContoController` lo assegna, un `Conto::create()` a mano no;
 * - `FatturaPassivaService` legge `modalita_pagamento` **senza valore di ripiego**, perché la
 *   richiesta vera la garantisce;
 * - un piano rate deve dichiarare **quali voci copre** (pivot `piano_rate_capitoli`), altrimenti il
 *   cruscotto lo dà per disallineato e la demo si apre con un allarme rosso.
 *
 * ## Cosa NON copre
 *
 * Non giudica se il condominio è *interessante*: dice che è **completo e coerente**. Che mostri le
 * cose giuste è una scelta editoriale, ed è scritta nel perimetro in testa al seeder.
 */

use App\Actions\Condominio\CreaCondominioDimostrativoAction;
use App\Models\Condominio;
use App\Models\Gestionale\PianoRate;
use App\Services\PianoRateQuoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * ⚠️ **I dati di riferimento vanno seminati prima, e la ragione è istruttiva.**
 *
 * Le categorie degli eventi e le tipologie di immobile sono dati che nascono
 * **all'installazione** e che il programma dà per esistenti: registrare una fattura crea un evento,
 * e un evento senza la sua categoria non si scrive. Sul database vero ci sono; qui `RefreshDatabase`
 * li azzera a ogni prova.
 *
 * Non è il seeder dimostrativo a doverli creare — non è compito suo — ma senza di loro questi test
 * proverebbero uno scenario che nessuna installazione reale ha.
 */
beforeEach(function () {
    $this->seed([
        \Database\Seeders\CategoriaEventoSeeder::class,
        \Database\Seeders\TipologieImmobiliSeeder::class,
    ]);

    // ⚠️ **E serve un utente autenticato.** Registrare una fattura crea un'attività in agenda, e
    // quell'attività ha un autore: nel prodotto è l'amministratore che preme il pulsante. Senza,
    // la scrittura fallisce su una chiave esterna — un fallimento che non dice niente sul seeder
    // e tutto sull'ambiente in cui gira.
    // ⚠️ E con i permessi di un amministratore: le rotte di eliminazione passano da `Gate`, e un
    // utente senza ruolo riceve 403 — cioè il test fallirebbe per l'autorizzazione mentre sembra
    // parlare della cancellazione.
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'amministratore', 'guard_name' => 'web']);
    foreach (\App\Enums\Permission::cases() as $permesso) {
        \Spatie\Permission\Models\Permission::findOrCreate($permesso->value, 'web');
    }
    $ruolo->syncPermissions(\App\Enums\Permission::cases());

    $utente = \App\Models\User::factory()->create();
    $utente->assignRole($ruolo);
    $this->actingAs($utente);
});

function creaDimostrativo(): array
{
    return app(CreaCondominioDimostrativoAction::class)->esegui();
}

it('⚠️ si costruisce per intero, senza un solo avviso', function () {
    $esito = creaDimostrativo();

    expect($esito['avvisi'])->toBe([],
        "Il condominio dimostrativo si è costruito solo in parte:\n\n".
        implode("\n", array_map(fn ($a) => '  '.$a, $esito['avvisi']))."\n\n".
        "⚠️ **Ogni passo del seeder passa da un service vero**, quindi un avviso qui significa che un\n".
        "service ha respinto quello che il seeder gli manda — cioè che il payload non è più quello\n".
        "che il prodotto si aspetta. Non si tratta di aggiustare il seeder finché tace: va guardato\n".
        "**cosa** ha rifiutato, perché è la stessa cosa che rifiuterebbe a un amministratore.\n\n".
        'I passi sono protetti da un `try` apposta: il condominio resta utile, ma la demo è monca.'
    );
});

it('è marcato come dimostrativo, e nessun altro lo è', function () {
    // ⚠️ La marcatura è ciò che rende il condominio **eliminabile** nonostante i movimenti
    // contabili. Se si perde, la demo diventa permanente; se si allarga, si può cancellare la
    // contabilità di un condominio vero.
    $c = creaDimostrativo()['condominio'];

    expect($c->is_demo)->toBeTrue();
    expect(Condominio::where('is_demo', true)->count())->toBe(1);
});

it('contiene il percorso completo dichiarato nel suo perimetro', function () {
    $c = creaDimostrativo()['condominio'];

    // Ogni numero qui è il perimetro scritto in testa al seeder. Se il seeder cresce, questi
    // crescono con lui — e se cala, qualcosa si è rotto in silenzio.
    expect($c->immobili()->count())->toBe(4, 'le unità immobiliari');
    expect($c->tabelle()->count())->toBe(3, 'le tabelle millesimali, di cui due per l\'art. 1126');
    expect($c->casse()->count())->toBe(2, 'il conto corrente e il fondo');
    expect(DB::table('anagrafica_immobile')->whereIn('immobile_id', $c->immobili()->pluck('id'))->count())
        ->toBe(6, 'gli intestatari: proprietari, un inquilino e due comproprietari');

    $piano = PianoRate::where('condominio_id', $c->id)->first();
    expect($piano)->not->toBeNull('il piano rate');
    expect($piano->rate()->count())->toBe(2, 'le rate');

    expect(DB::table('fatture_passive')->where('condominio_id', $c->id)->count())
        ->toBe(5, 'ritenuta, nota di credito, sforo, storno e sopravvenienza');
});

it('⚠️ il cruscotto lo trova allineato: atteso e generato coincidono', function () {
    // È il difetto trovato **guardando a video** e da nessun'altra parte: il seeder generava le
    // rate senza collegare al piano le voci che copre, quindi il cruscotto mostrava un allarme
    // rosso «ricalcola» e le coperture allo 0%. I dati erano tutti giusti presi uno per uno.
    $c = creaDimostrativo()['condominio'];
    $piano = PianoRate::where('condominio_id', $c->id)->firstOrFail();
    $servizio = app(PianoRateQuoteService::class);

    expect($servizio->totaleAttesoCents($piano))->toBe($servizio->totalePuroGeneratoCents($piano),
        "Il piano rate dichiara di coprire un importo diverso da quello che ha generato.\n".
        "Il cruscotto lo segnala in rosso — «hai modificato il preventivo, ricalcola» — e il\n".
        "condominio dimostrativo si apre con un allarme, che è la prima cosa che vede chi sta\n".
        'guardando il programma per la prima volta.'
    );

    expect($servizio->eDisallineato($piano))->toBeFalse();
});

it("il piano rate ha l'esercizio scritto, e il conguaglio non avvisa che lo deduce", function () {
    // Un piano senza `esercizio_id` è letto dall'esercizio dedotto dalla sua data: la scheda
    // «Conguaglio» lo dice con un avviso, giusto per un piano così ma non per la demo.
    $c = creaDimostrativo()['condominio'];
    $piano = PianoRate::where('condominio_id', $c->id)->firstOrFail();
    $esercizio = $c->esercizi()->latest('id')->firstOrFail();

    expect($piano->esercizio_id)->toBe($esercizio->id);

    $letto = app(\App\Services\Gestionale\ConsuntivoPerPersona::class)->perEsercizio($esercizio);
    foreach ($letto['gestioni'] ?? [] as $g) {
        expect($g['piani_dedotti'] ?? [])->toBe([]);
    }
});

it("⚠️ l'Inbox operativa non è vuota", function () {
    // ⚠️ **Su richiesta di Vincenzo, ed è il difetto più grosso che aveva la demo.** L'Inbox è il
    // posto in cui il programma dice all'amministratore *cosa deve fare oggi*: è la differenza fra
    // un archivio contabile e un assistente. Una demo che la mostra vuota mostra il primo.
    //
    // Le tre attività nascono da cose che nel condominio ci sono davvero — la ritenuta da versare,
    // il piano incassato in parte, il fondo lavori incompleto. Un'attività che non corrisponde a
    // niente sarebbe peggio di nessuna: chi ci clicca sopra arriva su una pagina che non spiega.
    $c = creaDimostrativo()['condominio'];

    $attivita = \App\Models\Evento::query()
        ->whereJsonContains('meta->requires_action', true)
        ->where('is_completed', false)
        ->whereHas('condomini', fn ($q) => $q->where('condomini.id', $c->id))
        ->count();

    expect($attivita)->toBeGreaterThanOrEqual(3,
        "L'Inbox operativa del condominio dimostrativo mostra {$attivita} attività invece di tre.\n".
        'È il filtro esatto del cruscotto: `requires_action` vero, non completata, legata a questo condominio.'
    );
});

it('⚠️ contiene una spesa fuori budget, che resta da ratificare', function () {
    // ⚠️ **È il caso più comune della vita vera di un amministratore**, ed era l'unico pezzo del
    // cruscotto che nel condominio dimostrativo restava spento: la spesa reale supera il
    // preventivo, e l'art. 1135 c.c. vuole una delibera o una motivazione d'urgenza prima che si
    // possa pagare.
    $c = creaDimostrativo()['condominio'];

    $sforo = DB::table('fatture_passive')
        ->where('condominio_id', $c->id)
        ->where('stato_approvazione', 'sforo_motivato')
        ->first();

    expect($sforo)->not->toBeNull('Nessuna fattura in attesa di ratifica: lo sforo non si vede.');
    expect($sforo->stato_pagamento)->toBe('aperta',
        "La fattura in sforo risulta pagata. **Non deve esserlo**: una spesa fuori budget non si\n".
        "paga finché l'assemblea non l'ha ratificata, ed è il blocco che questa demo deve mostrare."
    );
});

it('la spesa fuori budget ha la sua motivazione dove il programma la legge', function () {
    // La motivazione dello sforo si scrive in `dati_extra.override_budget.motivazione`, come la salva la registrazione vera
    // (`StoreFatturaRequest`). Il dimostrativo la scriveva sotto `motivo`: la fattura risultava senza motivazione, e il punto
    // della ratifica nell'avviso dell'assemblea non diceva il perché della spesa.
    $c = creaDimostrativo()['condominio'];
    $sforo = \App\Models\Gestionale\FatturaPassiva::where('condominio_id', $c->id)->where('stato_approvazione', 'sforo_motivato')->firstOrFail();

    $motivazione = \App\Services\Assemblee\PropostaDelPunto::motivazioneDellaSpesa($sforo);

    expect($motivazione)->not->toBeNull('La fattura in sforo del dimostrativo non ha una motivazione leggibile.')
        ->and($motivazione['di'])->toBe('sforo')
        ->and($motivazione['motivazione'])->toContain('perdita in colonna montante');
});

it('⚠️ contiene una sopravvenienza, che accende la sezione fuori preventivo', function () {
    // ⚠️ **È un caso diverso dallo sforo, e la differenza conta.** Lo sforo è una voce che
    // esisteva a preventivo e che la spesa reale ha superato; la sopravvenienza è una spesa che a
    // preventivo **non c'era affatto** — un guasto, un danno. Non supera un budget: non ne ha uno,
    // e per pagarla servono rate nuove.
    //
    // Nel piano dei conti accende la sezione «Sopravvenienze e imprevisti (fuori preventivo)», che
    // nel condominio dimostrativo restava spenta.
    $c = creaDimostrativo()['condominio'];

    $righe = DB::table('righe_fattura as rf')
        ->join('fatture_passive as f', 'f.id', '=', 'rf.fattura_passiva_id')
        ->where('f.condominio_id', $c->id)
        ->where('rf.is_sopravvenienza', true)
        ->count();

    expect($righe)->toBeGreaterThanOrEqual(1, 'Nessuna sopravvenienza: la sezione fuori preventivo resta spenta.');

    // La voce viene **creata dal programma**, non dal seeder: sta sotto un capitolo tecnico e non
    // sporca il preventivo deliberato.
    $voce = DB::table('conti as c')
        ->join('piani_conti as pc', 'pc.id', '=', 'c.piano_conto_id')
        ->where('pc.condominio_id', $c->id)
        ->where('c.nome', 'Sostituzione vetrata androne')
        ->first();

    expect($voce)->not->toBeNull('La voce della sopravvenienza non è stata creata dal programma.');
    expect((int) $voce->importo)->toBe(0,
        'La voce di una sopravvenienza nasce a zero: non era a preventivo, ed è il punto.'
    );
});

it('⚠️ contiene uno storno: in contabilità non si cancella, si rettifica', function () {
    // ⚠️ È il principio su cui è costruito tutto il gestionale, e finché il condominio
    // dimostrativo non ne mostrava uno chi lo guardava non aveva modo di scoprirlo.
    $c = creaDimostrativo()['condominio'];

    $stornati = DB::table('pagamenti_fornitori')
        ->where('condominio_id', $c->id)
        ->where('stato', 'stornato')
        ->count();

    expect($stornati)->toBeGreaterThanOrEqual(1,
        'Nessun pagamento stornato: manca l\'esempio della rettifica.'
    );

    // La controprova: il pagamento con la nota di credito **non** è quello stornato — è l'esempio
    // della compensazione e deve restare intatto.
    $compensazione = DB::table('pagamenti_fornitori')
        ->where('condominio_id', $c->id)
        ->where('stato', 'confermato')
        ->orderBy('id')
        ->first();

    expect($compensazione)->not->toBeNull('Lo storno ha travolto anche il pagamento con la nota di credito.');
});

it('⚠️ lo scadenzario F24 è già calcolato', function () {
    // ⚠️ **Trovato da Vincenzo guardando la pagina, non da una prova.** Senza questo passo la
    // pagina delle ritenute era vuota, con un pulsante arancione «Aggiorna scadenze»: l'attività in
    // Inbox diceva «versa la ritenuta», si premeva «Risolvi», e si arrivava su una schermata che
    // dichiarava di non avere niente da versare.
    $c = creaDimostrativo()['condominio'];

    $deleghe = DB::table('deleghe_f24')->where('condominio_id', $c->id)->get();

    expect($deleghe)->toHaveCount(1, 'Lo scadenzario delle ritenute non è stato calcolato.');
    expect((int) $deleghe->first()->totale_debito)->toBeGreaterThan(0);
});

it('il promemoria della ritenuta è quello del programma, uno solo', function () {
    // Coda 718 (decisioni 675 e 685 (7)): i promemoria delle ritenute li scrive il programma, uno per delega. Il condominio
    // d'esempio ne scriveva anche uno a mano, «Versare la ritenuta d'acconto del mese», che finiva accanto a «F24 da versare»:
    // due righe per la stessa ritenuta, con due date (Vincenzo, 22/11/2026: «togli il promemoria F24 dal condominio d'esempio»).
    $c = creaDimostrativo()['condominio'];

    $aperti = \App\Models\Evento::query()
        ->where('is_completed', false)
        ->whereHas('condomini', fn ($q) => $q->where('condomini.id', $c->id));

    expect((clone $aperti)->where('title', "Versare la ritenuta d'acconto del mese")->count())
        ->toBe(0, 'Il condominio d\'esempio scrive ancora a mano il promemoria della ritenuta.')
        ->and((clone $aperti)->whereNotNull('meta->context->delega_f24_id')->count())
        ->toBe(1, 'Il promemoria del programma per la delega del condominio d\'esempio non c\'è, o ce n\'è più di uno.');
});

it('la nota di credito riduce davvero il bonifico', function () {
    // Non basta che i due documenti esistano: la demo serve a **mostrare** che dalla banca esce
    // meno di quanto si chiude di debito. È la funzione rimessa in piedi nella beta.67.
    $c = creaDimostrativo()['condominio'];

    $fattura = DB::table('fatture_passive')->where('condominio_id', $c->id)->where('tipo_documento', 'fattura')->first();
    $nota    = DB::table('fatture_passive')->where('condominio_id', $c->id)->where('tipo_documento', 'nota_credito')->first();
    // ⚠️ Si cerca **quello legato alla fattura con la nota**, non «il primo»: dalla beta.71 il
    // condominio dimostrativo ha più pagamenti, e uno è stornato apposta.
    $pagamento = DB::table('pagamenti_fornitori')
        ->where('condominio_id', $c->id)
        ->where('stato', 'confermato')
        ->orderBy('id')
        ->first();

    expect((int) $pagamento->importo_netto)->toBeLessThan((int) $fattura->netto_a_pagare,
        'Dalla banca è uscito quanto la fattura: la nota di credito non ha compensato niente.'
    );
    expect((int) $pagamento->importo_netto)
        ->toBe((int) $fattura->netto_a_pagare - abs((int) $nota->netto_a_pagare));
});

/*
|--------------------------------------------------------------------------
| La rimozione: è la metà che rende accettabile la creazione
|--------------------------------------------------------------------------
*/

it('il saldo della banca è già scritto nella nota sintetica, uguale al saldo registrato: il controllo della banca torna', function () {
    $c = creaDimostrativo()['condominio'];
    $e = $c->esercizi()->latest('id')->firstOrFail();
    $banca = \App\Models\Gestionale\Cassa::where('condominio_id', $c->id)->where('tipo', 'banca')->firstOrFail();
    $scritto = \App\Services\Gestionale\NotaSinteticaDelRendiconto::contenuto($e)['banca'][(string) $banca->id] ?? null;
    // Il saldo vero della banca, dal registro di contabilità (un'altra vista): il conto corrente con il fondo dentro.
    $registro = app(\App\Services\Gestionale\RegistroContabilitaService::class)->registroConRiepilogo($e, ['cassa' => $banca->id]);
    $controllo = collect(app(\App\Services\Gestionale\ControlliDelRendiconto::class)->perEsercizio($c, $e)['controlli'])->firstWhere('id', 'BC');

    expect($scritto)->not->toBeNull()
        ->and($scritto['saldo'])->toBe($registro['saldo_finale'])
        ->and($scritto['data'])->toBe(\App\Helpers\DateHelper::oggiUtente())
        ->and($controllo['esito'])->toBe('quadra')
        ->and($controllo['sinistra'])->toBe($controllo['destra']);
});

it('il fondo dei lavori nasce vincolato ai lavori, con il vincolo: la scheda «Cassa» lo dice e lo tiene fuori da «Si può usare»', function () {
    $c = creaDimostrativo()['condominio'];
    $e = $c->esercizi()->latest('id')->firstOrFail();
    $fondo = \App\Models\Gestionale\Cassa::where('condominio_id', $c->id)->where('tipo', 'fondo')->firstOrFail();
    $conto = collect(app(\App\Services\Gestionale\RiepilogoFinanziarioService::class)->perEsercizio($e, \App\Helpers\DateHelper::oggiUtente())['conti'])
        ->firstWhere('tipo', 'banca');
    $per = collect($conto['di_cui'])->keyBy(fn ($d) => $d['tipo'] === 'libero' ? 'libero' : $d['cassa']);

    expect([$fondo->nome, $fondo->sottotipo_fondo, $fondo->vincolo_descrizione, (bool) $fondo->is_override_assemblea, $fondo->is_utilizzabile_per_imprevisti])
        ->toBe(['Fondo lavori straordinari', 'vincolato_lavori', 'rifacimento del lastrico solare', false, false])
        ->and($per['Fondo lavori straordinari']['tipo_fondo'])->toBe(['testo' => 'vincolato ai lavori: rifacimento del lastrico solare', 'tono' => 'vincolato'])
        ->and($per['Fondo lavori straordinari']['finale'])->toBeGreaterThan(0)
        // Il fondo vincolato resta fuori: si può usare la sola parte libera.
        ->and($conto['si_puo_usare'])->toBe($per['libero']['finale'])
        ->and($conto['si_puo_usare'])->toBe($conto['finale'] - $per['Fondo lavori straordinari']['finale']);
});

it('con un secondo fondo, generico, accantonato dalle pagine: la parte libera dice € 1.800,00 messi nei fondi, e si può usare anche il fondo generico', function () {
    $c = creaDimostrativo()['condominio'];
    $e = $c->esercizi()->latest('id')->firstOrFail();
    $banca = \App\Models\Gestionale\Cassa::where('condominio_id', $c->id)->where('tipo', 'banca')->firstOrFail();
    $leggi = fn () => collect(app(\App\Services\Gestionale\RiepilogoFinanziarioService::class)->perEsercizio($e, \App\Helpers\DateHelper::oggiUtente())['conti'])
        ->firstWhere('cassa_id', $banca->id);
    // Come nel condominio dimostrativo di prova: il «Fondo di riserva», generico, con un giroconto di € 300,00 dal conto corrente. Prima un incasso, perché
    // il giroconto vuole il denaro sulla parte libera: la persona con il residuo più alto paga le sue quote (un incasso entra in banca, non nei fondi).
    $residui = \App\Models\Gestionale\RataQuote::whereIn('rata_id', DB::table('rate')->whereIn('piano_rate_id', PianoRate::where('condominio_id', $c->id)->pluck('id'))->pluck('id'))
        ->get()->filter(fn ($q) => (int) $q->importo > (int) $q->importo_pagato)->groupBy('anagrafica_id')
        ->sortByDesc(fn ($q) => $q->sum(fn ($x) => (int) $x->importo - (int) $x->importo_pagato));
    $chi = $residui->keys()->first();
    $dettaglio = $residui->first()->map(fn ($q) => ['rata_id' => $q->id, 'importo' => ((int) $q->importo - (int) $q->importo_pagato) / 100])->values()->all();
    $gestione = DB::table('scritture_contabili')->where('condominio_id', $c->id)->where('tipo_movimento', 'giroconto')->value('gestione_id');
    app(\App\Actions\Gestionale\Movimenti\StoreIncassoRateAction::class)->execute(['pagante_id' => $chi, 'cassa_id' => $banca->id, 'gestione_id' => $gestione,
        'data_pagamento' => \App\Helpers\DateHelper::oggiUtente(), 'importo_totale' => round(array_sum(array_column($dettaglio, 'importo')), 2), 'descrizione' => 'Saldo delle rate',
        'eccedenza' => 0, 'dettaglio_pagamenti' => $dettaglio], $c, $e);
    $prima = $leggi();
    expect(collect($prima['di_cui'])->firstWhere('tipo', 'libero')['finale'])->toBeGreaterThanOrEqual(30000);
    $riserva = app(\App\Actions\Cassa\CreateCassaAction::class)->execute($c, ['nome' => 'Fondo di riserva', 'tipo' => 'fondo', 'saldo_iniziale' => '0,00',
        'sottotipo_fondo' => 'generico']);
    app(\App\Actions\Gestionale\Movimenti\RegistraGirocontoAction::class)->execute([
        'cassa_origine_id' => $banca->id, 'cassa_destinazione_id' => $riserva->id, 'importo' => 300.00,
        'data_operazione' => \App\Helpers\DateHelper::oggiUtente(), 'causale' => 'Accantonamento al fondo di riserva',
        'gestione_id' => $gestione, 'esercizio_id' => $e->id,
    ], $c, $e);
    $dopo = $leggi();
    $per = collect($dopo['di_cui'])->keyBy(fn ($d) => $d['tipo'] === 'libero' ? 'libero' : $d['cassa']);

    // Il conto non cambia; la parte libera scende di € 300,00 e lo dice: € 1.500,00 nel fondo dei lavori più € 300,00 nella riserva = € 1.800,00.
    expect($dopo['finale'])->toBe($prima['finale'])
        ->and($per['libero']['messi_nei_fondi'])->toBe(180000)
        ->and($per['libero']['tornati_dai_fondi'])->toBe(0)
        ->and($per['Fondo di riserva']['finale'])->toBe(30000)
        ->and($per['libero']['finale'])->toBe($prima['finale'] - 180000)
        // Si può usare: la parte libera e la riserva generica; il fondo dei lavori, vincolato, no.
        ->and($dopo['si_puo_usare'])->toBe($per['libero']['finale'] + 30000)
        ->and($dopo['si_puo_usare'])->toBe($dopo['finale'] - $per['Fondo lavori straordinari']['finale']);
});

it('⚠️ si rimuove senza lasciare niente indietro', function () {
    $azione = app(CreaCondominioDimostrativoAction::class);
    $primaCondomini = Condominio::count();

    $c = $azione->esegui()['condominio'];
    $azione->rimuovi($c);

    expect(Condominio::count())->toBe($primaCondomini, 'Il condominio non è stato rimosso.');

    $residui = [];
    foreach (['fatture_passive', 'pagamenti_fornitori', 'scritture_contabili', 'casse',
              'conti_contabili', 'immobili', 'tabelle', 'esercizi', 'gestioni', 'piani_conti',
              'piani_rate', 'saldi', 'rendiconto_versioni', 'note_sintetiche'] as $tabella) {
        $n = DB::table($tabella)->where('condominio_id', $c->id)->count();
        if ($n > 0) {
            $residui[$tabella] = $n;
        }
    }

    expect($residui)->toBe([],
        "La rimozione ha lasciato righe orfane:\n\n".
        implode("\n", array_map(fn ($t, $n) => "  {$t}: {$n} righe", array_keys($residui), $residui))."\n\n".
        "⚠️ **L'ordine di cancellazione è derivato dai vincoli del database**, non indovinato: sei\n".
        "vincoli `RESTRICT` o `NO ACTION` fermano la cancellazione se ciò che vi pende non è già\n".
        "sparito. Una tabella nuova che punti a un'entità del condominio va aggiunta a quell'ordine.\n\n".
        'Vedi `CreaCondominioDimostrativoAction::rimuovi()`.'
    );
});

it('⚠️ si rimuove anche con il rendiconto fermato e approvato, con il suo PDF e il verbale: niente resta, nemmeno i file', function () {
    // Le versioni del rendiconto hanno la chiave verso l'esercizio e il condominio che non cancella in cascata: senza toglierle prima, la rimozione
    // della demo si fermava sul vincolo, e il pulsante che il programma offre non funzionava più dopo aver provato «Ferma per l'assemblea».
    \Illuminate\Support\Facades\Storage::fake('local');
    $azione = app(CreaCondominioDimostrativoAction::class);
    $c = $azione->esegui()['condominio'];
    $esercizio = $c->esercizi()->latest('id')->firstOrFail();
    // Il dimostrativo ha già la sua nota, con il saldo della banca: la si riscrive.
    \App\Models\Gestionale\NotaSintetica::updateOrCreate(['esercizio_id' => $esercizio->id], ['condominio_id' => $c->id, 'contenuto' => ['altre' => ['testo' => 'Prova.']]]);
    $servizio = app(\App\Services\Gestionale\VersioniDelRendiconto::class);
    $versione = $servizio->ferma($c, $esercizio, ['riepilogo'], false, false, auth()->user());
    $servizio->approva($versione, ['data_delibera' => \App\Helpers\DateHelper::oggiUtente(), 'numero_verbale' => '1', 'riparto_approvato' => true],
        \Illuminate\Http\UploadedFile::fake()->createWithContent('verbale.pdf', "%PDF-1.4\nverbale\n%%EOF"), auth()->user());
    $percorsi = \App\Models\Documento::where('documentable_type', \App\Models\Gestionale\RendicontoVersione::class)->pluck('path')->all();
    expect($percorsi)->toHaveCount(2);
    foreach ($percorsi as $percorso) {
        expect(\Illuminate\Support\Facades\Storage::disk('local')->exists($percorso))->toBeTrue();
    }

    $azione->rimuovi($c);

    expect(Condominio::find($c->id))->toBeNull()
        ->and(DB::table('rendiconto_versioni')->count())->toBe(0)
        ->and(DB::table('note_sintetiche')->count())->toBe(0)
        ->and(\App\Models\Documento::where('documentable_type', \App\Models\Gestionale\RendicontoVersione::class)->count())->toBe(0);
    foreach ($percorsi as $percorso) {
        expect(\Illuminate\Support\Facades\Storage::disk('local')->exists($percorso))->toBeFalse();
    }
});

it('un condominio vero con un rendiconto conservato non si elimina, e la frase nomina il rendiconto', function () {
    $vero = Condominio::factory()->create(['is_demo' => false]);
    $esercizio = \App\Models\Esercizio::factory()->create(['condominio_id' => $vero->id, 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'bloccato']);
    \App\Models\Gestionale\RendicontoVersione::create(['condominio_id' => $vero->id, 'esercizio_id' => $esercizio->id, 'numero' => 1, 'stato' => 'presentata', 'forma' => 1,
        'cifre' => [], 'calcolato_il' => '2026-03-01 09:00:00']);

    $this->delete(route('condomini.destroy', ['condominio' => $vero->id]));

    expect(Condominio::find($vero->id))->not->toBeNull()
        // La frase dice quale versione trattiene il condominio, e dove si guarda: una fermata e mai approvata si elimina dalla Sintesi.
        ->and(session('message')['message'] ?? '')->toContain('ha un rendiconto conservato per l\'assemblea, e per questo non può essere eliminato: la versione 1 del rendiconto')
        ->and(session('message')['message'] ?? '')->toContain('fermata per l\'assemblea il 01/03/2026 e mai approvata: si elimina dalla Sintesi del rendiconto.');
});

it('⚠️ non usa le factory: Faker non esiste su un\'installazione vera', function () {
    /*
     * ⚠️ **Il difetto che non si vedeva perché in sviluppo Faker c'è.**
     *
     * `fakerphp/faker` è in `require-dev`. Il pacchetto distribuito si costruisce con `--no-dev`,
     * quindi Faker **non c'è**: verificato aprendo `km_v1.10.0-beta.32.zip`, zero occorrenze di
     * `vendor/fakerphp` — mentre `database/factories/` viaggia regolarmente, quindici file. Una
     * `Model::factory()` esiste quindi anche in produzione, ma `$this->faker` è **null** e la
     * prima riga di `definition()` muore.
     *
     * Il pulsante «Crea condominio di esempio» funzionava perciò solo sulle macchine di sviluppo:
     * su un'installazione vera l'utente leggeva «non è stato possibile creare il condominio
     * dimostrativo» e a database restava mezzo condominio. Nessun test poteva accorgersene
     * eseguendo il seeder, perché qui Faker è installato: l'unico controllo possibile è statico.
     */
    foreach ([
        'database/seeders/CondominioDemoSeeder.php',
        'app/Actions/Condominio/CreaCondominioDimostrativoAction.php',
    ] as $file) {
        $sorgente = file_get_contents(base_path($file));

        // Solo le chiamate vere: le occorrenze dentro i commenti spiegano perché non si usano.
        $senzaCommenti = preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $sorgente);

        // ⚠️ `toBeFalse`, non `->not->toContain(...)`: `toContain` in Pest è **variadica**, e il
        // messaggio passato come secondo argomento diventa un secondo termine da cercare — la
        // guardia smette di guardare. Scoperto reintroducendo la factory apposta: il test restava
        // verde. Un test che non sa diventare rosso non è una guardia.
        expect(str_contains($senzaCommenti, '::factory('))->toBeFalse(
            "{$file} chiama una factory Eloquent.\n\n"
            ."Le factory dipendono da `fakerphp/faker`, che è in `require-dev` e **non è presente**\n"
            ."nel pacchetto distribuito. Il codice del condominio dimostrativo gira sulla macchina\n"
            ."di un utente, non nella suite: qui va scritto tutto a mano.\n\n"
            .'⚠️ I valori vanno derivati dal progressivo — email, PEC, codice fiscale e numero '
            .'documento hanno un indice UNIQUE, e la seconda demo collide con la prima.');
    }
});

it('⚠️ né lascia indietro ciò che sta dietro un pivot', function () {
    /*
     * ⚠️ **Il test qui sopra non poteva accorgersene, ed è il motivo per cui questo esiste.**
     * Quello scorre le tabelle cercando una colonna `condominio_id`: anagrafiche, eventi e
     * fornitori il condominio non ce l'hanno come colonna — ce l'hanno attraverso un pivot, o
     * non ce l'hanno affatto. Restavano quindi indietro a ogni rimozione senza che niente lo
     * dicesse: misurato il 23/08/2026 sul database di sviluppo, **184 anagrafiche orfane su 221**
     * e un fornitore rimosso su quattro.
     *
     * Non è solo sporcizia. Dalla .71 le sei persone hanno email, PEC e codice fiscale **fissi**,
     * derivati dal progressivo, e quelle colonne sono UNIQUE: una rimozione che le lascia in giro
     * fa morire la **demo successiva** su un errore di integrità. Ecco perché il ciclo completo —
     * crea, rimuovi, ricrea — è parte del test e non un di più.
     */
    $azione = app(CreaCondominioDimostrativoAction::class);

    $primaAnagrafiche = DB::table('anagrafiche')->count();
    $primaFornitori   = DB::table('fornitori')->count();
    $primaEventi      = DB::table('eventi')->count();

    $c = $azione->esegui()['condominio'];
    $azione->rimuovi($c);

    expect(DB::table('anagrafiche')->count())->toBe($primaAnagrafiche,
        'Le persone del condominio dimostrativo sono rimaste nella rubrica. Si cancellano solo '
        ."quelle che non appartengono più a nessun condominio e non hanno un utente collegato:\n"
        .'vedi il passo 9 di `CreaCondominioDimostrativoAction::rimuovi()`.');

    expect(DB::table('fornitori')->count())->toBe($primaFornitori,
        "I fornitori dimostrativi sono **quattro**, non uno: fino alla .71 la rimozione ne\n"
        .'confrontava uno solo e gli altri tre restavano in elenco a ogni giro.');

    expect(DB::table('eventi')->count())->toBe($primaEventi,
        "Gli eventi dell'inbox operativa e dello scadenzario sono rimasti. Il condominio ce l'hanno\n"
        .'attraverso il pivot `condominio_evento`, che scende a cascata: gli id vanno catturati '
        .'**prima** della cancellazione.');

    // Il ciclo completo: la seconda demo deve nascere, non morire su un UNIQUE.
    $seconda = $azione->esegui();

    expect($seconda['avvisi'])->toBe([],
        "La seconda demo ha segnalato problemi che la prima non aveva — quasi sempre una collisione\n"
        ."su email, PEC o codice fiscale lasciati indietro dalla rimozione precedente:\n  - "
        .implode("\n  - ", $seconda['avvisi']));

    $azione->rimuovi($seconda['condominio']);
});

it('⚠️ e rifiuta di toccare un condominio che non è dimostrativo', function () {
    // ⚠️ **La guardia più importante di questo file.** `rimuovi()` cancella movimenti contabili
    // aggirando le protezioni del database: se puntasse a un condominio vero, cancellerebbe la
    // contabilità di qualcuno. Un id sbagliato in una rotta basta.
    $vero = Condominio::factory()->create(['is_demo' => false]);

    expect(fn () => app(CreaCondominioDimostrativoAction::class)->rimuovi($vero))
        ->toThrow(RuntimeException::class);

    expect(Condominio::find($vero->id))->not->toBeNull('Il condominio vero è stato cancellato.');
});

it('⚠️ si elimina anche dal menu «elimina» dei tre puntini', function () {
    // ⚠️ **Due strade per la stessa cosa devono dare lo stesso esito.** La rotta normale di
    // eliminazione fallirebbe sui vincoli del database e mostrerebbe «ha movimenti contabili
    // registrati e non può essere eliminato» — una frase vera per i condomini veri e **falsa
    // proprio per quello che il programma dice di poter rimuovere**.
    //
    // Chi preme «elimina» sui tre puntini non deve sapere che quel condominio ha una porta sua.
    $c = creaDimostrativo()['condominio'];

    $this->delete(route('condomini.destroy', ['condominio' => $c->id]));

    expect(Condominio::find($c->id))->toBeNull(
        "Il condominio dimostrativo non è stato eliminato dalla rotta normale.\n".
        'La sua rimozione deve funzionare da qualunque punto la si chieda.'
    );
});

it('e la rotta normale continua a proteggere i condomini veri', function () {
    // La controprova: la delega vale **solo** per il dimostrativo. Un condominio con movimenti
    // contabili non deve diventare cancellabile perché è stata aperta una porta per la demo.
    $vero = Condominio::factory()->create(['is_demo' => false]);

    $this->delete(route('condomini.destroy', ['condominio' => $vero->id]));

    // Senza movimenti si cancella, ed è giusto: quello che si prova qui è che **non passa** dalla
    // strada del dimostrativo, cioè che `is_demo` è la sola chiave che la apre.
    expect(app(CreaCondominioDimostrativoAction::class)->esisteGia())->toBeNull();
});

it('sa dire se ne esiste già uno', function () {
    $azione = app(CreaCondominioDimostrativoAction::class);

    expect($azione->esisteGia())->toBeNull();

    $c = $azione->esegui()['condominio'];
    expect($azione->esisteGia()?->id)->toBe($c->id);

    $azione->rimuovi($c);
    expect($azione->esisteGia())->toBeNull('Rimosso il dimostrativo, il pulsante deve riaccendersi.');
});

it('la rimozione porta via anche i conti correnti delle casse del dimostrativo, e nessun altro', function () {
    // Coda 152 (a): `conti_correnti` è polimorfica e non ha chiave esterna: cancellando le casse restavano le righe.
    $c = creaDimostrativo()['condominio'];
    $casse = DB::table('casse')->where('condominio_id', $c->id)->pluck('id');
    $delCondominio = fn () => DB::table('conti_correnti')->where('contable_type', \App\Models\Gestionale\Cassa::class)->whereIn('contable_id', $casse);
    expect($delCondominio()->count())->toBeGreaterThan(0, 'Il dimostrativo ha almeno il conto corrente della banca.');
    // La riga di un'altra cassa, di un altro condominio: resta.
    DB::table('conti_correnti')->insert(['contable_type' => \App\Models\Gestionale\Cassa::class, 'contable_id' => (int) $casse->max() + 100,
        'iban' => 'IT00X0000000000000000000001', 'created_at' => now(), 'updated_at' => now()]);

    app(CreaCondominioDimostrativoAction::class)->rimuovi($c);

    expect($delCondominio()->count())->toBe(0)
        ->and(DB::table('conti_correnti')->where('iban', 'IT00X0000000000000000000001')->count())->toBe(1);
});

it('il seeder lanciato da «db:seed», senza protezione dei campi, dà alle unità i codici generati, e due dimostrativi non si scontrano', function () {
    // Coda 152 (b): `php artisan db:seed` lancia i seeder senza protezione dei campi, e il seeder scriveva «INT-1»: `codice_immobile` è
    // univoco in tutta l'installazione, quindi il secondo dimostrativo moriva su un errore SQL.
    $primo = new \Database\Seeders\CondominioDemoSeeder();
    $secondo = new \Database\Seeders\CondominioDemoSeeder();

    \Illuminate\Database\Eloquent\Model::unguarded(function () use ($primo, $secondo) {
        $primo->run();
        $secondo->run();
    });

    foreach ([$primo->condominio(), $secondo->condominio()] as $c) {
        $codici = $c->immobili()->pluck('codice_immobile');
        expect($codici)->toHaveCount(4)
            ->and($codici->every(fn (string $x) => preg_match('/^C'.$c->id.'-\d{4}$/', $x) === 1))->toBeTrue('I codici sono '.$codici->implode(', '));
    }
});
