<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Condominio;
use App\Models\ImportBatch;
use App\Models\ImportBatchItem;
use App\Models\Tabella;
use App\Services\Import\Controlli\CatalogoControlli;
use App\Services\Import\Controlli\ControlliPostImport;
use App\Services\Import\Controlli\StatoControllo;
use Illuminate\Support\Facades\DB;

/**
 * «Da controllare dopo l'importazione»: i consigli dell'esito, ritrovabili giorni dopo.
 *
 * Il punto di questi test non è che la lista esista — è che **non menta**. Una checklist che si
 * spunta solo a mano si spunta anche quando non si è fatto niente, e in tre settimane diventa un
 * elenco di cose già fatte che nessuno ripulisce.
 *
 * ## Cosa questi test NON coprono
 *
 * - **La resa a schermo**: si guarda con gli occhi, ed è stata guardata.
 * - **La concorrenza vera** fra due collaboratori che spuntano nello stesso istante: il
 *   `lockForUpdate` c'è, ma su SQLite in memoria non si può provocare la collisione.
 * - **Il cruscotto**: il richiamo dalla dashboard non è ancora costruito.
 */
function lottoConAvviso(array $avvisi, string $livello = 'tabelle'): ImportBatch
{
    $condominio = Condominio::factory()->create();

    return ImportBatch::create([
        'sorgente' => 'danea',
        'stato' => ImportBatch::STATO_COMPLETATO,
        'condominio_id' => $condominio->id,
        'completato_at' => now(),
        'rapporto' => [
            'livelli' => [[
                'livello' => $livello,
                'etichetta' => 'Tabelle millesimali',
                'creati' => 1, 'uniti' => 0, 'saltati' => 0,
                'riuscito' => true, 'gia_a_posto' => false,
                'prerequisiti_mancanti' => [], 'rilievi' => [],
                'avvisi' => $avvisi,
            ]],
            'generato_il' => now()->toIso8601String(),
        ],
    ]);
}

it('non chiede di spuntare a mano ciò che sa ricontrollare da solo', function () {
    // È il cuore della scelta: «le tabelle sono collegate a un capitolo?» è una query, non una
    // domanda da fare all'amministratore. Se gli si chiede la spunta, la spunta arriva anche
    // quando non ha fatto niente — e la lista da quel momento è un elenco di bugie.
    $lotto = lottoConAvviso([[
        'severita' => 'avviso',
        'codice' => 'tabelle.non_collegate_ai_capitoli',
        'messaggio' => '1 tabella è entrata senza collegamento a un capitolo di spesa.',
        'rimedio' => 'Il collegamento si fa dal piano dei conti.',
        'riga' => null, 'colonna' => null, 'chiave_decisione' => null,
    ]]);

    $tabella = Tabella::create([
        'condominio_id' => $lotto->condominio_id,
        'nome' => 'Scale', 'tipo' => 'scale', 'quota' => 'millesimi',
        'numero_decimali' => 2, 'attiva' => true,
    ]);

    ImportBatchItem::create([
        'import_batch_id' => $lotto->id,
        'livello' => 'tabelle',
        'azione' => ImportBatchItem::AZIONE_CREATO,
        'importabile_type' => Tabella::class,
        'importabile_id' => $tabella->id,
    ]);

    $voci = (new ControlliPostImport)->perLotto($lotto);

    expect($voci)->toHaveCount(1)
        ->and($voci[0]['verificabile'])->toBeTrue()
        ->and($voci[0]['stato'])->toBe(StatoControllo::Aperto->value)
        // La frase viva dice cosa manca adesso, non cosa diceva il file quel giorno.
        ->and($voci[0]['titolo'])->toContain('ancora senza capitolo')
        ->and($voci[0]['messaggio_originale'])->toContain('è entrata senza collegamento');
});

it('si chiude da sola quando il problema è stato sistemato davvero', function () {
    // Nessun cron, nessun rinfresco: lo stato non è mai scritto, si ricalcola leggendo.
    $lotto = lottoConAvviso([[
        'severita' => 'avviso',
        'codice' => 'tabelle.non_collegate_ai_capitoli',
        'messaggio' => '1 tabella è entrata senza collegamento a un capitolo di spesa.',
        'rimedio' => null, 'riga' => null, 'colonna' => null, 'chiave_decisione' => null,
    ]]);

    // Nessuna tabella creata da questo lotto: la domanda non ha più oggetto.
    $voci = (new ControlliPostImport)->perLotto($lotto);

    expect($voci[0]['stato'])->toBe(StatoControllo::Risolto->value);
});

it('rifiuta la spunta a mano su una voce che si verifica da sola', function () {
    // Sarebbe un verde falso destinato a sopravvivere al problema — e il rifiuto dice cosa fare
    // invece, altrimenti sarebbe una porta chiusa senza indicazione.
    $lotto = lottoConAvviso([[
        'severita' => 'avviso',
        'codice' => 'titolarita.unita_senza_titolare',
        'messaggio' => '4 unità sono rimaste senza nessun titolare.',
        'rimedio' => null, 'riga' => null, 'colonna' => null, 'chiave_decisione' => null,
    ]], 'titolarita');

    $utente = utenteGestionale();

    $this->actingAs($utente)
        // La rotta lega {batch} allo uuid (getRouteKeyName()), lo stesso valore che
        // ControlliPostImport::perLotto() manda al client nel campo 'lotto'. Passare
        // $lotto->id qui aggirerebbe esattamente il bug che questo test deve intercettare:
        // ogni pulsante della pagina passava l'uuid e il binding cercava un id intero.
        ->put(route('admin.gestionale.controlli-import.aggiorna', [$lotto->condominio_id, $lotto->uuid]), [
            'chiave' => 'titolarita:titolarita.unita_senza_titolare',
            'azione' => 'spunta',
        ])
        ->assertRedirect();

    expect($lotto->fresh()->rapporto['controlli'] ?? [])->toBe([]);
});

it('accetta «non mi riguarda» su qualunque voce, anche verificabile', function () {
    // La regola «una voce verificabile non è spuntabile» è giusta e irrita: senza una valvola,
    // la prima riga che si incastra diventa una richiesta al supporto. Una riga che non si può
    // chiudere è l'immagine speculare del pulsante che promette e non fa.
    $lotto = lottoConAvviso([[
        'severita' => 'avviso',
        'codice' => 'titolarita.unita_senza_titolare',
        'messaggio' => '4 unità sono rimaste senza nessun titolare.',
        'rimedio' => null, 'riga' => null, 'colonna' => null, 'chiave_decisione' => null,
    ]], 'titolarita');

    $this->actingAs(utenteGestionale())
        // La rotta lega {batch} allo uuid (getRouteKeyName()), lo stesso valore che
        // ControlliPostImport::perLotto() manda al client nel campo 'lotto'. Passare
        // $lotto->id qui aggirerebbe esattamente il bug che questo test deve intercettare:
        // ogni pulsante della pagina passava l'uuid e il binding cercava un id intero.
        ->put(route('admin.gestionale.controlli-import.aggiorna', [$lotto->condominio_id, $lotto->uuid]), [
            'chiave' => 'titolarita:titolarita.unita_senza_titolare',
            'azione' => 'metti_da_parte',
        ]);

    $voci = (new ControlliPostImport)->perLotto($lotto->fresh());

    expect($voci[0]['stato'])->toBe(StatoControllo::MessoDaParte->value);
});

it('la spunta non tocca mai la registrazione di cosa è successo', function () {
    // `rapporto['livelli']` è la ricevuta di come è andata quell'operazione: si scrive
    // una volta al commit e non si riscrive mai più.
    $lotto = lottoConAvviso([[
        'severita' => 'avviso',
        'codice' => 'tabella.parziale',
        'messaggio' => '«Scale» riguarda 6 unità su 11.',
        'rimedio' => null, 'riga' => null, 'colonna' => null, 'chiave_decisione' => null,
    ]]);

    $prima = $lotto->rapporto['livelli'];

    $lotto->segna('tabelle:tabella.parziale', StatoControllo::Spuntato->value, 1);

    expect($lotto->fresh()->rapporto['livelli'])->toBe($prima)
        ->and($lotto->fresh()->rapporto['controlli']['tabelle:tabella.parziale']['stato'])
        ->toBe(StatoControllo::Spuntato->value);
});

it('raggruppa gli avvisi che nascono per riga invece di elencarli tutti', function () {
    // Quaranta unità senza codice fiscale sono quaranta rilievi. Senza raggruppamento la lista
    // è inutilizzabile alla prima apertura, e il rumore fa saltare anche le voci che contano.
    $avvisi = [];

    foreach (range(1, 40) as $riga) {
        $avvisi[] = [
            'severita' => 'avviso',
            'codice' => 'unita.interno_dedotto',
            'messaggio' => 'Interno dedotto dal progressivo.',
            'rimedio' => null, 'riga' => $riga, 'colonna' => null, 'chiave_decisione' => null,
        ];
    }

    $voci = (new ControlliPostImport)->perLotto(lottoConAvviso($avvisi, 'unita'));

    expect($voci)->toHaveCount(1)
        ->and($voci[0]['quante'])->toBe(40)
        ->and($voci[0]['righe'])->toHaveCount(40);
});

it('un avviso che non chiede niente è una nota: si legge, ma non conta fra le cose da controllare', function () {
    // «La tabella riguarda solo una scala» dice com'è andata: contarla fra le cose da fare gonfia il numero e nasconde quelle vere.
    $lotto = lottoConAvviso([
        ['severita' => 'avviso', 'codice' => 'tabella.parziale', 'messaggio' => '«Scala A» riguarda 4 unità su 8.', 'rimedio' => null, 'riga' => null, 'colonna' => null, 'chiave_decisione' => null],
        ['severita' => 'avviso', 'codice' => 'tabella.parziale', 'messaggio' => '«Scala B» riguarda 4 unità su 8.', 'rimedio' => null, 'riga' => null, 'colonna' => null, 'chiave_decisione' => null],
        ['severita' => 'avviso', 'codice' => 'unita.interno_dedotto', 'messaggio' => 'La colonna «Interno» è vuota.', 'rimedio' => null, 'riga' => null, 'colonna' => null, 'chiave_decisione' => null],
    ]);

    $voci = collect((new ControlliPostImport)->perLotto($lotto))->keyBy('codice');

    expect($voci['tabella.parziale']['stato'])->toBe(StatoControllo::Nota->value)
        ->and($voci['tabella.parziale']['quante'])->toBe(2)
        ->and($voci['tabella.parziale']['messaggi'])->toBe(['«Scala A» riguarda 4 unità su 8.', '«Scala B» riguarda 4 unità su 8.'])
        ->and($voci['unita.interno_dedotto']['stato'])->toBe(StatoControllo::Aperto->value)
        ->and(app(App\Services\Dashboard\Widgets\ControlliPostImportWidget::class)->payload($lotto->condominio_id)['totale'])->toBe(1);

    $this->actingAs(utenteGestionale())
        ->get(route('admin.gestionale.controlli-import.index', $lotto->condominio_id))
        ->assertInertia(fn ($p) => $p->where('aperte', 1)->has('voci', 2));
});

it('l\'anno passato che nasce terminato è solo per saperlo; le cifre diverse e le voci nuove del piano dei conti restano da controllare', function () {
    // «Non c'è niente da rimettere a posto»: la voce dice dove sono finiti i saldi, non chiede una cifra. Le altre tre chiedono a chi conosce la
    // posizione quale importo è giusto, o quanto preventivare.
    $avviso = fn (string $codice, string $messaggio) => ['severita' => 'avviso', 'codice' => $codice, 'messaggio' => $messaggio, 'rimedio' => null, 'riga' => null, 'colonna' => null, 'chiave_decisione' => null];
    $lotto = lottoConAvviso([
        $avviso('esercizi.nasce_terminato', '«Esercizio 2025» nasce terminato: i saldi vanno in «Esercizio 2026».'),
        $avviso('saldi.posto_gia_occupato', 'Mario Rossi, Interno 4: in archivio c\'è già un saldo con una cifra diversa.'),
        $avviso('saldi.posto_occupato_nell_in_corso', 'Mario Rossi, Interno 5: nell\'esercizio in corso c\'è già un saldo.'),
        $avviso('capitoli.nell_anno_in_corso', 'La voce «Ascensore» è nuova nel piano dei conti dell\'esercizio in corso.'),
    ], 'esercizi');

    $voci = collect((new ControlliPostImport)->perLotto($lotto))->keyBy('codice');

    expect($voci['esercizi.nasce_terminato']['stato'])->toBe(StatoControllo::Nota->value)
        ->and($voci['saldi.posto_gia_occupato']['stato'])->toBe(StatoControllo::Aperto->value)
        ->and($voci['saldi.posto_occupato_nell_in_corso']['stato'])->toBe(StatoControllo::Aperto->value)
        ->and($voci['capitoli.nell_anno_in_corso']['stato'])->toBe(StatoControllo::Aperto->value)
        ->and(app(App\Services\Dashboard\Widgets\ControlliPostImportWidget::class)->payload($lotto->condominio_id)['totale'])->toBe(3);
});

it('«le persone no» dei millesimi si legge solo se le persone non le ha portate nessun file', function () {
    $avviso = ['severita' => 'avviso', 'codice' => 'soggetti.non_ricavabili_da_questo_report', 'messaggio' => 'Questo report non contiene le persone.', 'rimedio' => null, 'riga' => null, 'colonna' => null, 'chiave_decisione' => null];
    $lotto = lottoConAvviso([$avviso], 'unita');
    $con = fn (array $persone) => tap($lotto, fn ($l) => $l->update(['rapporto' => ['livelli' => [
        ...collect($l->rapporto['livelli'])->where('livello', '!=', 'soggetti')->values()->all(),
        ['livello' => 'soggetti', 'creati' => 0, 'uniti' => 0, 'saltati' => 0, 'avvisi' => [], ...$persone],
    ]]]));

    expect((new ControlliPostImport)->perLotto($con([])))->toHaveCount(1)
        ->and((new ControlliPostImport)->perLotto($con(['creati' => 9])))->toBe([])
        ->and((new ControlliPostImport)->perLotto($con(['saltati' => 9])))->toBe([]);
});

it('ogni pulsante porta alla pagina che nomina: piano dei conti e gestioni sono dell\'esercizio aperto', function () {
    $condominio = Condominio::factory()->create();
    $esercizio = App\Models\Esercizio::factory()->create(['condominio_id' => $condominio->id, 'stato' => 'aperto']);
    $attese = [
        'Vai al piano dei conti' => route('admin.gestionale.esercizi.piani-conti.index', [$condominio->id, $esercizio->id]),
        'Vai alle gestioni' => route('admin.gestionale.esercizi.gestioni.index', [$condominio->id, $esercizio->id]),
    ];
    $visti = [];

    foreach (array_keys(CatalogoControlli::voci()) as $codice) {
        $d = CatalogoControlli::destinazione($codice, $condominio->id);
        if ($d !== null && isset($attese[$d['etichetta']])) {
            expect($d['url'])->toBe($attese[$d['etichetta']], $codice);
            $visti[$d['etichetta']] = ($visti[$d['etichetta']] ?? 0) + 1;
        }
    }

    expect($visti)->toBe(['Vai alle gestioni' => 1, 'Vai al piano dei conti' => 5]);
});

it('«Vai al piano dei conti» porta al piano dei conti dell\'esercizio aperto, e senza esercizio il pulsante non c\'è', function () {
    $condominio = Condominio::factory()->create();

    expect(CatalogoControlli::destinazione('capitoli.senza_preventivo', $condominio->id))->toBeNull();

    $esercizio = App\Models\Esercizio::factory()->create(['condominio_id' => $condominio->id, 'stato' => 'aperto']);

    expect(CatalogoControlli::destinazione('capitoli.senza_preventivo', $condominio->id))->toBe([
        'etichetta' => 'Vai al piano dei conti',
        'url' => route('admin.gestionale.esercizi.piani-conti.index', [$condominio->id, $esercizio->id]),
    ]);
});

it('«Vai alle anagrafiche» porta all\'elenco delle persone, già filtrato sul condominio', function () {
    $condominio = Condominio::factory()->create(['nome' => 'Importato']);
    $altro = Condominio::factory()->create();
    $sua = App\Models\Anagrafica::factory()->create(['nome' => 'BERTANI PAOLO']);
    $sua->condomini()->attach($condominio);
    App\Models\Anagrafica::factory()->create(['nome' => 'DI UN ALTRO'])->condomini()->attach($altro);

    $chiLeVede = utenteGestionale();
    $chiLeVede->givePermissionTo(Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Visualizza anagrafiche', 'guard_name' => 'web']));
    $this->actingAs($chiLeVede);

    $destinazione = CatalogoControlli::destinazione('soggetto.cf_mancante', $condominio->id);

    expect($destinazione)->toBe([
        'etichetta' => 'Vai alle anagrafiche',
        'url' => route('admin.anagrafiche.index', ['condominio_id' => [$condominio->id]]),
    ]);

    $this->get($destinazione['url'])
        ->assertOk()
        ->assertInertia(fn ($p) => $p->has('anagrafiche', 1)->where('anagrafiche.0.nome', 'BERTANI PAOLO'));

    // Senza quel permesso l'elenco risponderebbe con un rifiuto: si passa dalle unità.
    $this->actingAs(utenteGestionale());
    expect(CatalogoControlli::destinazione('soggetto.cf_mancante', $condominio->id))->toBe([
        'etichetta' => 'Vai alle unità',
        'url' => route('admin.gestionale.immobili.index', $condominio->id),
    ]);
});

it('ogni codice del catalogo ha un verificatore oppure un perché scritto', function () {
    // È l'unica difesa contro il decadimento: senza, il prossimo livello aggiunge un avviso, il
    // ramo di default lo assorbe in silenzio e la lista ricomincia a mentire. Qui il codice
    // nuovo non sparisce — fa fallire questo test.
    foreach (CatalogoControlli::voci() as $codice => $voce) {
        expect($voce->verificatore !== null || $voce->perche !== null)
            ->toBeTrue("Il codice «{$codice}» non ha né un verificatore né un perché.");
    }
});

it('ogni codice di avviso che il motore produce è nel catalogo', function () {
    // Il catalogo è l'unico cancello: un codice che non ci passa esce dalla lista senza che se
    // ne accorga nessuno. Si cercano i codici veri nel sorgente, non in un elenco copiato a mano.
    $file = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(base_path('app/Services/Import')),
    );

    $sorgente = [];

    foreach ($file as $f) {
        if ($f->getExtension() !== 'php') {
            continue;
        }

        preg_match_all("/Rilievo::avviso\(\s*'([a-z_]+\.[a-z_]+)'/", (string) file_get_contents($f->getPathname()), $m);
        $sorgente = [...$sorgente, ...$m[1]];
    }

    // Senza questa riga il test passerebbe anche se la scansione non trovasse niente — cioè
    // proprio nel caso in cui ha smesso di controllare qualcosa.
    // 28 fino alla 1.11.0-beta.4. I sei in più sono gli avvisi del modello compilato a mano; gli
    // ultimi tre — «foglio non riconosciuto», «righe fuse su una posizione» e «tabelle omonime» —
    // vengono dalle due revisioni avversariali che hanno chiuso la beta.5. Il trentottesimo, della
    // 1.12.0-beta.4: l'esercizio d'origine scritto nel modello manuale che fra gli esercizi del
    // condominio non c'è. Il trentanovesimo, della 1.12.0-beta.14 (Coda 599): le quote scritte che fanno già 100 accanto a persone senza quota. I sei in più, della 1.12.0-beta.14 (Coda 769): i campi dell'anagrafica del modello Excel (recapito non valido o ripetuto, mezzo, data, documento, contatti diversi). I due della 1.12.0-beta.16: le unità con lo stesso interno nella stessa palazzina, e le colonne omonime del file dei millesimi di Danea. I due della 1.13.0-beta.2 (tappa 4a): l'anno passato che nasce terminato con i saldi nell'in corso, e le voci nuove nel piano dei conti dell'esercizio in corso, e il posto già occupato nell'in corso. Il cinquantunesimo, della 1.13.0-beta.3 (Coda 1040): il posto già occupato nell'anno importato, con una cifra diversa.
    expect(array_unique($sorgente))->toHaveCount(51);

    $catalogo = array_keys(CatalogoControlli::voci());
    $fuori = array_values(array_diff(array_unique($sorgente), $catalogo));

    expect($fuori)->toBe([], 'Codici di avviso fuori dal catalogo: '.implode(', ', $fuori));
});

function utenteGestionale(): App\Models\User
{
    foreach (['Accesso pannello amministratore'] as $nome) {
        Spatie\Permission\Models\Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']);
    }

    $u = App\Models\User::factory()->create();
    $u->givePermissionTo('Accesso pannello amministratore');

    return $u;
}

it('il cruscotto smette di chiamare in causa, ma non porta via la ricevuta', function () {
    // ⚠️ **Riscritto il 30/08/2026, dopo una domanda di un amministratore vero:** «ho chiuso la
    // pagina di esito senza scaricare il rapporto, come ci torno?».
    //
    // Prima il richiamo spariva del tutto all'ultima voce chiusa. La metà giusta di quella regola
    // resta — un condominio migrato mesi fa non deve portarsi in giro un allarme giallo — ma
    // spariva con essa l'unica strada verso il **rapporto**, che è il documento che si allega al
    // passaggio di consegne e che si cerca proprio mesi dopo, cioè quando i controlli sono chiusi.
    $lotto = lottoConAvviso([[
        'severita' => 'avviso',
        'codice' => 'unita.interno_dedotto',
        'messaggio' => 'La colonna «Interno» è vuota in tutte le righe del file.',
        'rimedio' => null, 'riga' => null, 'colonna' => null, 'chiave_decisione' => null,
    ]]);

    $widget = app(App\Services\Dashboard\Widgets\ControlliPostImportWidget::class);

    expect($widget->isVisible($lotto->condominio_id))->toBeTrue()
        ->and($widget->payload($lotto->condominio_id)['totale'])->toBe(1);

    $lotto->segna('tabelle:unita.interno_dedotto', StatoControllo::Spuntato->value, 1);

    // Istanza nuova: la memoizzazione è per richiesta, non un fatto del dominio.
    $dopo = app(App\Services\Dashboard\Widgets\ControlliPostImportWidget::class);

    expect($dopo->isVisible($lotto->condominio_id))->toBeTrue()
        // Zero voci aperte: il riquadro cambia faccia, da richiamo a ricevuta.
        ->and($dopo->payload($lotto->condominio_id)['totale'])->toBe(0)
        ->and($dopo->payload($lotto->condominio_id)['lotto']['uuid'])->toBe($lotto->uuid);
});

it('sul condominio mai importato il cruscotto non mostra niente', function () {
    // La guardia economica, e la ragione per cui il riquadro non è invadente: un condominio senza
    // importazioni — il caso normale — costa una query indicizzata e si esce.
    $condominio = Condominio::factory()->create();

    expect(app(App\Services\Dashboard\Widgets\ControlliPostImportWidget::class)
        ->isVisible($condominio->id))->toBeFalse();
});

it('un condominio mai importato non paga nessun verificatore', function () {
    // La guardia economica: una query indicizzata e si esce. Senza, ogni cruscotto di ogni
    // condominio pagherebbe sei query per una lista che non ha.
    $condominio = Condominio::factory()->create();
    $widget = app(App\Services\Dashboard\Widgets\ControlliPostImportWidget::class);

    DB::enableQueryLog();
    $visibile = $widget->isVisible($condominio->id);
    $query = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($visibile)->toBeFalse()->and($query)->toBe(1);
});

it('il rapporto si scarica in PDF, con lo stato dei controlli di oggi', function () {
    // Il rapporto viveva solo dentro la sua pagina: chi doveva darne conto al collega o
    // all'assemblea non aveva niente in mano. Ed è il deliverable del servizio di migrazione
    // assistita — senza un file, «l'abbiamo fatta noi» resta una parola.
    $lotto = lottoConAvviso([[
        'severita' => 'avviso',
        'codice' => 'tabella.parziale',
        'messaggio' => '«Scale» riguarda 6 unità su 11.',
        'rimedio' => 'Le unità senza valore non vi partecipano.',
        'riga' => null, 'colonna' => null, 'chiave_decisione' => null,
    ]]);

    $risposta = $this->actingAs(utenteRapporto())->get(route('import.rapporto', $lotto->uuid));

    $risposta->assertOk()->assertHeader('Content-Type', 'application/pdf');

    // Un PDF vero comincia con «%PDF-»: senza questo controllo passerebbe anche una risposta
    // vuota con l'intestazione giusta.
    expect($risposta->getContent())->toStartWith('%PDF-')
        ->and(strlen($risposta->getContent()))->toBeGreaterThan(1000);
});

it('non produce un PDF per un\'importazione che non è mai arrivata in fondo', function () {
    // Un file vuoto che sembra un rapporto è peggio di un 404: si allega e nessuno lo riapre.
    $lotto = ImportBatch::create(['sorgente' => 'danea', 'stato' => ImportBatch::STATO_IN_CORSO]);

    $this->actingAs(utenteRapporto())->get(route('import.rapporto', $lotto->uuid))->assertNotFound();
});

/**
 * Il rapporto sta dietro il permesso dell'import, non del gestionale: è il documento di quella
 * sessione, e chi non poteva importare non ha una sessione di cui rendere conto.
 */
function utenteRapporto(): App\Models\User
{
    foreach (['Crea condomini', 'Accesso pannello amministratore'] as $nome) {
        Spatie\Permission\Models\Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']);
    }

    $u = App\Models\User::factory()->create();
    // ⚠️ **Dal 30/08/2026 serve «Importa dati», non più «Crea condomini».** L'amministratore lo ha
    // per costruzione; qui si concede esplicitamente perché il caso non passa da un ruolo.
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Importa dati', 'guard_name' => 'web']);
    $u->givePermissionTo('Crea condomini');
    $u->givePermissionTo('Importa dati');
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $u;
}

it('non considera «a posto» un\'unità che ha solo un inquilino', function () {
    // Il difetto peggiore che questa lista possa avere: un verde falso su un problema che
    // ricompare più tardi, come eccezione, lontano dall'importazione che l'ha causato.
    //
    // Il conteggio guardava ogni riga di `anagrafica_immobile`, inquilino compreso. Ma per il
    // motore di riparto un'unità col solo conduttore è invisibile: `CalcoloQuoteService`
    // esaurisce la cascata e mette il peso fra gli scoperti (nessuno paga quella quota), e
    // `GenerateSaldiAction::risolviTitolari()` solleva SaldoSolidaleSenzaTitolareException,
    // bloccando l'emissione del piano rate.
    //
    // La regola («verso il condominio risponde chi ha un diritto reale, non il conduttore»)
    // esiste dalla beta.43 in RuoloAnagraficaImmobile::titolariDiDirittoReale(): il codice
    // dell'import semplicemente non la usava.
    $lotto = lottoConAvviso([[
        'severita' => 'avviso',
        'codice' => 'titolarita.unita_senza_titolare',
        'messaggio' => "1 unità è rimasta senza un titolare di diritto reale.",
        'rimedio' => null, 'riga' => null, 'colonna' => null, 'chiave_decisione' => null,
    ]], 'titolarita');

    $immobile = App\Models\Immobile::create([
        'condominio_id' => $lotto->condominio_id,
        'nome' => 'Unità solo affittata',
        'descrizione' => 'Unità solo affittata',
        'interno' => '1',
    ]);

    ImportBatchItem::create([
        'import_batch_id' => $lotto->id,
        'livello' => 'titolarita',
        'azione' => ImportBatchItem::AZIONE_CREATO,
        'importabile_type' => App\Models\Immobile::class,
        'importabile_id' => $immobile->id,
    ]);

    $inquilino = App\Models\Anagrafica::create(['nome' => 'CONDUTTORE', 'indirizzo' => 'Via Affitto 1']);

    DB::table('anagrafica_immobile')->insert([
        'immobile_id' => $immobile->id,
        'anagrafica_id' => $inquilino->id,
        'tipologia' => App\Enums\RuoloAnagraficaImmobile::INQUILINO->value,
        'quota' => 100.00,
        'data_inizio' => now()->toDateString(),
        'attivo' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $voci = (new ControlliPostImport)->perLotto($lotto);

    // Con il vecchio criterio questa voce risultava «risolto»: verde, e il problema restava.
    expect($voci[0]['stato'])->toBe(StatoControllo::Aperto->value)
        ->and($voci[0]['titolo'])->toContain('diritto reale');

    // Assegnare un proprietario la chiude — senza che nessuno debba spuntarla a mano.
    $proprietario = App\Models\Anagrafica::create(['nome' => 'PROPRIETARIO', 'indirizzo' => 'Via Proprieta 1']);

    DB::table('anagrafica_immobile')->insert([
        'immobile_id' => $immobile->id,
        'anagrafica_id' => $proprietario->id,
        'tipologia' => App\Enums\RuoloAnagraficaImmobile::PROPRIETARIO->value,
        'quota' => 100.00,
        'data_inizio' => now()->toDateString(),
        'attivo' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect((new ControlliPostImport)->perLotto($lotto->fresh())[0]['stato'])
        ->toBe(StatoControllo::Risolto->value);
});

it('il PDF distingue «non verificabile» da «non quadrano»', function () {
    // Il riquadro della quadratura aveva due soli rami, e `quadra` è falso sia quando lo
    // scarto non è zero sia quando **non è mai stato calcolato** — cioè quando il riparto non
    // portava la riga «TOTALE COMPLESSIVO», caso previsto e gestito dal parser con un avviso
    // non bloccante. Un file senza totale usciva quindi rosso, con «non quadrano» in
    // grassetto: un documento che accusa al posto di dichiarare un limite, su un foglio che
    // l'amministratore può allegare a un verbale.
    $lotto = lottoConAvviso([[
        'severita' => 'avviso',
        'codice' => 'riparto.totale_assente',
        'messaggio' => 'Il riparto non ha la riga «TOTALE COMPLESSIVO».',
        'rimedio' => null, 'riga' => null, 'colonna' => null, 'chiave_decisione' => null,
    ]], 'saldi');

    // Scarto null = non calcolabile; quadra false, ma per assenza di riferimento, non per errore.
    $rapporto = $lotto->rapporto;
    $rapporto['saldi'] = ['scarto' => null, 'quadra' => false];
    $lotto->update(['rapporto' => $rapporto]);

    $pdf = $this->actingAs(utenteRapporto())->get(route('import.rapporto', $lotto->uuid));

    $pdf->assertOk();

    // mpdf comprime il contenuto, quindi non si può cercare il testo nel PDF: si verifica
    // invece che la vista Blade renda il ramo giusto, che è dove viveva il difetto.
    $html = view('pdf.import.rapporto', [
        'condominio' => $lotto->condominio,
        'lotto' => $lotto,
        'livelli' => $lotto->rapporto['livelli'],
        'saldi' => $lotto->rapporto['saldi'],
        'creati' => 0,
        'controlli' => (new ControlliPostImport)->perLotto($lotto),
        'etichetteStato' => ['aperto' => 'da fare'],
        'virgolette' => fn (string $t) => $t,
    ])->render();

    expect($html)->toContain('non verificabile')
        ->and($html)->not->toContain('non quadrano');
});

// ════════════════════════════════════════════════════════════════════════════
// Il codice fiscale del condominio: due conseguenze, non una (Coda 114)
// ════════════════════════════════════════════════════════════════════════════

/**
 * ⚠️ **Questo verificatore non aveva nessun test, e il suo messaggio era incompleto.**
 *
 * Diceva soltanto «senza, non si emettono documenti fiscali»: vero, e la metà della storia da
 * quando esiste la lettura delle fatture XML. Senza codice fiscale salta anche la guardia di
 * `ImportaFatturaXmlController` che confronta il `CessionarioCommittente` del file con il
 * condominio aperto — cioè il controllo che intercetta «questa fattura non è di questo palazzo»,
 * che è l'errore più caro da scoprire dopo perché si porta dietro scritture e budget.
 *
 * Il caso capita quasi solo qui: a mano il campo è obbligatorio, quindi manca proprio a chi sta
 * caricando lo storico — e chi carica lo storico è anche chi importerà XML subito dopo.
 */
function esitoCodiceFiscale(?string $cf): App\Services\Import\Controlli\EsitoControllo
{
    $condominio = Condominio::factory()->create(['codice_fiscale' => $cf]);
    $lotto = ImportBatch::create([
        'sorgente' => 'danea',
        'stato' => ImportBatch::STATO_COMPLETATO,
        'condominio_id' => $condominio->id,
        'completato_at' => now(),
        'rapporto' => ['livelli' => [], 'generato_il' => now()->toIso8601String()],
    ]);

    return (new App\Services\Import\Controlli\Verificatori\CodiceFiscaleDelCondominio)->esegui($lotto, []);
}

it('senza codice fiscale nomina entrambe le conseguenze, non solo i documenti fiscali', function () {
    $esito = esitoCodiceFiscale(null);

    expect($esito->frase)
        ->toContain('documenti fiscali')
        ->toContain('XML');
});

it('con un codice fiscale malformato dice che il controllo sull\'intestatario non ha niente da confrontare', function () {
    // ⚠️ Il caso non è teorico: nel database di sviluppo esistono «VRMCDM123» e «CDM234TST»,
    // nati prima che qualcuno controllasse la forma del campo.
    $esito = esitoCodiceFiscale('VRMCDM123');

    expect($esito->frase)
        ->toContain('undici cifre')
        ->toContain('XML');
});

it('con un codice fiscale valido il controllo si chiude da solo', function () {
    // Il controesempio: un controllo che resta aperto sempre non è un controllo.
    $esito = esitoCodiceFiscale('97123456789');

    expect($esito->frase)->not->toContain('XML');
});
