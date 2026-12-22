<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Import;

use App\Enums\Role as RoleEnum;
use App\Helpers\DateHelper;
use App\Http\Controllers\Controller;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\ImportBatch;
use App\Models\ImportFile;
use App\Services\Import\AnnullamentoImportazione;
use App\Services\Import\AnteprimaImport;
use App\Services\Import\Canonical\CanonicalCondominio;
use App\Services\Import\Controlli\ControlliPostImport;
use App\Services\Import\EsitoVerifica;
use App\Services\Import\ImportContext;
use App\Services\Import\ImportRunner;
use App\Services\Import\ImportUploadService;
use App\Services\Import\ImportVerificaService;
use App\Services\Import\Livelli\LivelloCapitoli;
use App\Services\Import\Livelli\LivelloCondominio;
use App\Services\Import\Livelli\LivelloEsercizi;
use App\Services\Import\Livelli\LivelloSaldi;
use App\Services\Import\Livelli\LivelloSoggetti;
use App\Services\Import\EsitoCommit;
use App\Services\Import\PrerequisitoMancante;
use App\Services\Import\ModelloManualeWriter;
use App\Services\Import\RicercaEsistenti;
use App\Services\Import\Rilievo;
use App\Services\Import\SaltatiDelLotto;
use App\Services\Import\Severita;
use App\Services\Import\ReportType;
use App\Services\Import\SpreadsheetReader;
use App\Services\PDF\PdfService;
use App\Traits\HandleFlashMessages;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Inertia\Inertia;
use Inertia\Response;
use App\Support\LimiteCaricamento;
use App\Services\PDF\GruppoCarta;

/**
 * L'importazione dati — le schermate S1 e S2 del §14.1.
 *
 * ## Perché non sta sotto `/gestionale/{condominio}`
 *
 * Perché l'import **precede** il condominio: il primo file che si carica è spesso quello che lo
 * crea. Tutto il gruppo del gestionale ha in testa un condominio esistente e due middleware che
 * pretendono esercizio e piano dei conti — condizioni che qui, per definizione, non valgono
 * ancora. L'import vive a livello di studio, come l'elenco condomìni.
 */
class ImportController extends Controller
{
    use HandleFlashMessages;

    /**
     * Il tetto che l'importatore si dà, in megabyte.
     *
     * Vive accanto alla costante che lo definisce e non sparso nelle chiamate: la costante è in byte
     * perché serve anche a `SpreadsheetReader`, qui serve in megabyte perché è l'unità di
     * `LimiteCaricamento`.
     */
    private static function tettoImportMb(): float
    {
        return SpreadsheetReader::DIMENSIONE_MASSIMA_BYTE / 1048576;
    }

    public function __construct(
        private readonly ImportUploadService $upload,
        private readonly ImportVerificaService $verifica,
        private readonly AnteprimaImport $anteprima,
        private readonly ImportRunner $runner,
    ) {}

    /**
     * S1 — «Da dove arrivi?»
     *
     * Mostra anche il lotto interrotto, se c'è: è la prima cosa che l'amministratore deve
     * vedere, perché è l'unica che gli ricorda che ha del lavoro a metà.
     */
    public function index(): Response
    {
        $utente = request()->user();

        // ⚠️ **«L'ultimo lotto in corso» era l'ultimo di chiunque.** Questa riga è la ragione per
        // cui il buco sulla proprietà del lotto non richiedeva nemmeno di indovinare un uuid: la
        // schermata d'ingresso lo consegnava, insieme al nome del condominio altrui. Ora è il
        // proprio; l'amministratore continua a vederli tutti, che è il suo mestiere.
        // ⚠️ **Tutte quelle a metà, non l'ultima.** Fino alla 1.11.0-beta.5 qui c'era un
        // `first()`, e chi stava migrando tre condomìni — che è il caso normale di uno studio
        // all'inizio, non un caso limite — ne vedeva ricordata **una sola**. Le altre due
        // restavano in archivio con i loro file, invisibili: nessuna schermata le nominava e
        // nessuno le avrebbe più riprese.
        $interrotte = ImportBatch::query()
            ->with(['condominio', 'files'])
            ->whereIn('stato', [ImportBatch::STATO_IN_CORSO, ImportBatch::STATO_PARZIALE])
            ->when(
                $utente !== null && ! $utente->hasRole(RoleEnum::AMMINISTRATORE->value),
                fn ($q) => $q->where(fn ($w) => $w->where('user_id', $utente->id)->orWhereNull('user_id')),
            )
            ->withCount('files')
            ->latest()
            ->get();

        return Inertia::render('import/ImportHub', [
            'interrotte' => $interrotte->map(fn (ImportBatch $b) => [
                'uuid' => $b->uuid,
                'condominio' => $b->condominio?->nome,
                'livello_corrente' => $b->livello_corrente,
                // Formattata qui e non nel browser: una data ISO che il client deve
                // interpretare è un modo di sbagliare fuso orario per niente.
                'iniziata_il' => DateHelper::istanteUtente($b->created_at),
                'file' => $b->files_count,
                // ⚠️ **I nomi dei file, non solo quanti sono.** Con più importazioni a metà —
                // che è il caso normale di uno studio che sta migrando tre condomìni — le schede
                // erano distinguibili solo dall'ora di inizio: «Importazione ferma a metà, 4 file
                // caricati» ripetuto due volte non dice a chi appartiene nessuna delle due.
                //
                // Il nome del condominio c'è **solo se il lotto ha superato il primo livello**, e
                // un'importazione ferma a metà spesso non ci è arrivata: è precisamente il caso in
                // cui l'identità serve, e l'unica che esiste sono i file che l'amministratore ha
                // trascinato. Segnalato da Vincenzo il 30/08/2026 guardando la schermata: «qui non
                // mi dice per quale condominio, come faccio a saperlo?».
                'file_nomi' => $b->files->pluck('nome_originale')->all(),
                // Coda 1203: due lotti con gli stessi primi file si leggevano uguali. Il file dei saldi, che è quello che si ricarica più spesso, e le scelte
                // già fatte nella conferma li distinguono; e con delle scelte «Riprendi» torna alla conferma, dove sono state fatte.
                'file_dei_saldi' => $b->files->firstWhere('report_type', ReportType::RipartoConsuntivo->value)?->nome_originale,
                'con_scelte' => self::conScelte($b),
                'riprendi' => self::doveSiRiprende($b),
                'posizione' => $this->posizione($b->livello_corrente),
                'livelli_totali' => count(ImportRunner::livelli()),
                // Un lotto «parziale» ha già scritto qualcosa: scartarlo chiude la sessione,
                // non annulla l'import. Dirlo qui è l'unico modo perché «Scarta» non sembri
                // un pulsante che disfa.
                'ha_scritto' => $b->stato === ImportBatch::STATO_PARZIALE,
            ])->all(),
            'formati' => SpreadsheetReader::ESTENSIONI_AMMESSE,
            // Il limite si dichiara **prima** del caricamento, non si scopre dopo (§7) — e dalla
            // beta.60 è **quello vero del server**, non più solo il nostro tetto. Erano due numeri
            // diversi: la schermata annunciava 25 MB anche su uno spazio web che ne accetta 2, e
            // questa è la porta che la scheda ㊺ chiamava «la più esposta», perché l'importatore è
            // la voce di punta della 1.10.
            'dimensione_massima' => LimiteCaricamento::etichetta(self::tettoImportMb()),
        ]);
    }

    /**
     * Il modello vuoto da compilare a mano.
     *
     * ## Generato a ogni richiesta, non servito da `public/`
     *
     * Un file statico si sarebbe scritto in tre righe, e sarebbe stato il difetto peggiore
     * possibile per questa funzione: il modello e il parser che lo rilegge sono **due metà della
     * stessa promessa**, e un file fermo in una cartella si stacca dalla prima modifica al parser
     * senza che niente lo segnali. Chi lo scoprirebbe è l'amministratore, dopo aver compilato
     * quattro fogli, al momento del caricamento — cioè nel punto più costoso di tutto il
     * percorso. Generandolo qui, il file scaricato è per costruzione quello che sappiamo leggere.
     *
     * Il costo è una scrittura in cartella temporanea per download, su un file da 14 KB.
     */
    public function modello(ModelloManualeWriter $writer)
    {
        // ⚠️ **Si scrive sul file che `tempnam()` ha creato, senza aggiungergli `.xlsx`.**
        //
        // Concatenare l'estensione produceva un percorso **diverso** da quello creato: il writer
        // scriveva là, `deleteFileAfterSend()` cancellava là, e lo stub da 0 byte restava. Un file
        // orfano per ogni scaricamento, che nessuno avrebbe mai cancellato — sulla macchina di
        // sviluppo se n'erano già accumulati alcune centinaia.
        //
        // Il nome sul disco non lo vede nessuno: quello che l'amministratore scarica lo decide il
        // secondo argomento di `download()`. Così il file resta anche a 0600 e su un nome non
        // prevedibile, che è quello che `tempnam()` garantisce e la concatenazione toglieva.
        $percorso = tempnam(sys_get_temp_dir(), 'modello_');

        $writer->scriviSu($percorso);

        return response()->download(
            $percorso,
            'modello-import-kondomanager.xlsx',
        )->deleteFileAfterSend();
    }

    /**
     * Il rapporto in PDF — il documento che si allega, si archivia, si consegna.
     *
     * Finora il rapporto viveva **solo dentro la sua pagina**: chi doveva darne conto al collega,
     * allo studio o all'assemblea non aveva niente in mano. È anche il deliverable del servizio
     * di migrazione assistita (§20.5): senza un file, «l'abbiamo fatta noi» resta una parola.
     *
     * Porta anche i controlli con lo **stato di oggi**, non quello del giorno dell'import: un
     * rapporto stampato a fine lavori deve dire cosa resta davvero, non cosa restava allora.
     */
    public function rapportoPdf(string $uuid, PdfService $pdf, ControlliPostImport $controlli)
    {
        $batch = $this->lotto($uuid, ['condominio']);

        abort_if($batch->rapporto === null, 404, 'Questa importazione non ha ancora un rapporto.');

        $livelli = $batch->rapporto['livelli'] ?? [];

        $mpdf = $pdf->generate('pdf.import.rapporto', [
            'gruppo_carta' => GruppoCarta::REGISTRI_E_ELENCHI,
            'condominio' => $batch->condominio,
            'lotto' => $batch,
            'livelli' => $livelli,
            'saldi' => $batch->rapporto['saldi'] ?? null,
            'creati' => array_sum(array_column($livelli, 'creati')),
            // I saltati divisi come nella pagina dell'esito (Coda 1128): c'erano già, ripetuti nei file, non entrati.
            'saltati' => SaltatiDelLotto::perLivello($batch),
            'controlli' => $controlli->perLotto($batch),
            // Molti messaggi cominciano già con una guillemet, e incorniciarli sempre produce
            // un doppio paio che a stampa sembra un errore di composizione.
            'virgolette' => fn (string $t) => str_starts_with($t, '«')
                ? $t
                : '«'.$t.'»',
            'etichetteStato' => [
                'aperto' => 'da fare',
                'risolto' => 'sistemato',
                'superato' => 'non più modificabile',
                'spuntato' => 'controllato',
                'messo_da_parte' => 'non pertinente',
                'nota' => 'solo per saperlo',
            ],
        ]);

        // `'S'` e non `'I'`: con `'I'` mpdf **scrive da solo** nell'output e restituisce una
        // stringa vuota, quindi la risposta che Laravel costruisce è una scatola vuota con
        // l'intestazione giusta. Nel browser funziona per caso, in un test no — ed è il tipo di
        // differenza che si scopre il giorno in cui qualcuno mette il PDF dietro una coda.
        // Il nome dice di quale importazione è (Coda 153): il condominio (o «lotto»), il giorno e i primi caratteri del riferimento. Prima era
        // «rapporto-importazione.pdf» per tutte, e scaricandone due la seconda scriveva sopra la prima o prendeva un «(1)».
        $nomeFile = PdfService::nomeFile('rapporto-importazione', (string) ($batch->condominio?->nome ?? 'lotto'),
            DateHelper::istanteUtente($batch->completato_at ?? $batch->created_at, 'Y-m-d'), substr((string) $batch->uuid, 0, 8));

        return response($mpdf->Output($nomeFile, 'S'))
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="'.$nomeFile.'"');
    }

    /**
     * Il lotto di **chi lo sta guardando**, o 404.
     *
     * ⚠️ **Fino al 28/08/2026 questa guardia non c'era, su nessuna delle nove porte del lotto.**
     * Tutte facevano `$this->lotto($uuid)` e nient'altro: chiunque
     * potesse importare poteva aprire, dirottare e **scartare** l'importazione a metà di un
     * collega. Non era nemmeno un uuid da indovinare — la schermata d'ingresso mostrava a tutti
     * l'ultimo lotto in corso, quello di chiunque l'avesse lasciato aperto.
     *
     * Riprodotto eseguendo: con due collaboratori, il secondo riceveva l'uuid del primo nei dati
     * della hub, gli impostava una destinazione (302, decisioni scritte), ne apriva la verifica
     * (200) e lo portava a «annullato».
     *
     * **404 e non 403**: un lotto che non è tuo non esiste, per te. Un 403 confermerebbe che
     * quell'uuid è di qualcuno, che è metà dell'informazione che non deve uscire.
     *
     * L'amministratore li vede tutti — è il suo mestiere rimettere in piedi il lavoro altrui — e
     * i lotti **senza proprietario** restano aperti a chi può importare: sono quelli caricati
     * prima che `user_id` esistesse, e murarli vorrebbe dire cancellare del lavoro vero senza
     * dirlo a nessuno.
     */
    private function lotto(string $uuid, array $con = []): ImportBatch
    {
        $batch = ImportBatch::where('uuid', $uuid)->with($con)->firstOrFail();

        $utente = request()->user();

        abort_if(
            $batch->user_id !== null
                && $utente !== null
                && (int) $batch->user_id !== (int) $utente->id
                && ! $utente->hasRole(RoleEnum::AMMINISTRATORE->value),
            404,
        );

        return $batch;
    }

    /**
     * Nella conferma si è già scelto qualcosa? Il condominio scelto a mano non conta, perché si sceglie prima, nella verifica; e con lui non contano le due
     * decisioni che ne vengono da sole, sul condominio e sul suo esercizio, che sono sempre «salta» ({@see ImportVerificaService::decisioniImplicite()}):
     * un altro valore su quelle chiavi l'ha scelto l'amministratore. Quante, l'elenco non lo dice: nel lotto restano anche le scelte su cose che la
     * conferma non chiede più, e il numero non tornerebbe con il suo «12 decise su 13».
     */
    private static function conScelte(ImportBatch $batch): bool
    {
        $decisioni = $batch->decisioni ?? [];
        if (isset($decisioni[ImportVerificaService::DESTINAZIONE_CONDOMINIO])) {
            $implicite = [LivelloCondominio::CHIAVE.':', LivelloEsercizi::CHIAVE.':'];
            $decisioni = array_filter($decisioni, fn (mixed $v, string $k) => $k !== ImportVerificaService::DESTINAZIONE_CONDOMINIO
                && ! ($v === 'salta' && Str::startsWith($k, $implicite)), ARRAY_FILTER_USE_BOTH);
        }

        return $decisioni !== [];
    }

    /** La pagina di «Riprendi», dall'elenco delle importazioni ferme e dall'esito: la conferma se lì si era già scelto qualcosa, altrimenti dall'inizio. */
    private static function doveSiRiprende(ImportBatch $batch): string
    {
        return route(self::conScelte($batch) ? 'import.anteprima' : 'import.riconoscimento', $batch->uuid);
    }

    /**
     * A che punto era arrivata, in numero: «arrivata a Tabelle (5 su 7)».
     *
     * «Arrivata a Tabelle» da solo non dice se manca poco o molto, ed è la sola informazione
     * che serve per decidere se riprendere o ricominciare.
     */
    private function posizione(?string $livello): ?int
    {
        if ($livello === null) {
            return null;
        }

        foreach (ImportRunner::livelli() as $i => $l) {
            if ($l->chiave() === $livello) {
                return $i + 1;
            }
        }

        return null;
    }

    /**
     * Chiude un'importazione lasciata a metà.
     *
     * Senza questo, un lotto abbandonato resta sulla schermata d'ingresso **per sempre**: la
     * hub mostra sempre l'ultimo lotto in corso, e non c'era modo di dirle che quel lavoro non
     * si riprende. Ogni volta che si torna a importare, la prima cosa che si vede è un lavoro
     * che si è deciso di non finire.
     *
     * Scarta **la sessione**, non l'importazione: se il lotto era `parziale` qualcosa è già in
     * archivio e lì resta. Toglierlo sarebbe l'annullamento, che ha una condizione da valutare
     * e arriva con la 1.10.1 — e farlo passare per un pulsante «Scarta» sarebbe il tipo di
     * sorpresa che non si perdona.
     */
    public function scarta(string $uuid)
    {
        $batch = $this->lotto($uuid);

        abort_if($batch->stato === ImportBatch::STATO_COMPLETATO, 422,
            'Questa importazione è già arrivata in fondo: non si scarta, si annulla.');

        // I file prima dello stato: se la cancellazione fallisce, il lotto resta ripescabile
        // invece di diventare un record che punta a niente.
        $this->upload->eliminaFile($batch);

        $batch->update([
            'stato' => ImportBatch::STATO_ANNULLATO,
            'annullato_at' => now(),
        ]);

        return redirect()
            ->route('import.index')
            ->with($this->flashSuccess($batch->condominio_id === null
                ? 'Importazione scartata. I file caricati sono stati cancellati.'
                : 'Importazione scartata. Quello che era già entrato in archivio resta: '
                  .'non è stato annullato niente.'));
    }

    /**
     * Riceve i file — tutti insieme — e apre il lotto.
     *
     * La dropzone accetta l'intero insieme perché il driver lavora su un **bundle** (§6): è la
     * differenza più visibile dal concorrente, che fa scegliere il livello prima di caricare e
     * ripete il ciclo dodici volte.
     */
    public function store(Request $request)
    {
        // Coda 596 (1.12.0-beta.14): il formato lo dice il **nome**, il contenuto deve solo essere compatibile. `mimes` da solo guarda
        // il contenuto, e un CSV con il punto e virgola (il separatore di Excel in italiano) è testo semplice: veniva letto come `.txt`
        // e rifiutato con la frase dei formati. Il nome resta ristretto ai tre formati che il lettore apre; il contenuto può essere
        // anche testo, perché un CSV è testo. Il file non si serve mai al browser e il lettore apre il CSV come testo.
        $formati = implode(', ', SpreadsheetReader::ESTENSIONI_AMMESSE);
        $fraseDeiFormati = 'Accetto solo file '.$formati.'. Se il tuo gestionale esporta in un altro formato, aprilo in Excel e salvalo come .xls.';

        $validato = $request->validate([
            'file' => ['required', 'array', 'min:1', 'max:20'],
            'file.*' => [
                // Al primo rifiuto ci si ferma: due frasi uguali sotto lo stesso file non dicono niente di più.
                'bail',
                'file',
                'extensions:'.implode(',', SpreadsheetReader::ESTENSIONI_AMMESSE),
                'mimes:'.implode(',', [...SpreadsheetReader::ESTENSIONI_AMMESSE, 'txt']),
                // Il tetto dell'importatore resta **25 MB, il suo** — un export di più esercizi è
                // grosso per natura — ma non promette mai più di quanto il server accetti.
                'max:'.LimiteCaricamento::regolaMax(self::tettoImportMb()),
            ],
        ], [
            'file.*.extensions' => $fraseDeiFormati,
            'file.*.mimes' => $fraseDeiFormati,
            'file.*.max' => 'Un file supera il limite di '.LimiteCaricamento::etichetta(self::tettoImportMb())
                .'. Esporta un esercizio alla volta, oppure scrivici.',
        ]);

        $batch = $this->upload->creaLotto(
            files: $validato['file'],
            userId: $request->user()?->id,
        );

        return redirect()
            ->route('import.riconoscimento', $batch->uuid)
            ->with($this->flashSuccess('File caricati. Controlla che li abbia riconosciuti bene.'));
    }

    /**
     * S2 — Riconoscimento: cosa credo che sia ciascun file, e cosa ne ricavo.
     */
    public function riconoscimento(string $uuid): Response
    {
        $batch = $this->lotto($uuid, ['files']);

        return Inertia::render('import/ImportRiconoscimento', [
            'lotto' => [
                'uuid' => $batch->uuid,
                'stato' => $batch->stato,
            ],
            'file' => $batch->files->map(fn (ImportFile $f) => $this->descrivi($f))->all(),
            'tipi' => collect(ReportType::cases())
                ->map(fn (ReportType $t) => [
                    'valore' => $t->value,
                    'etichetta' => $t->etichettaUmana(),
                    'produce' => $t->cosaProduce(),
                    'importabile' => $t->importabile(),
                ])->all(),
            'mancanti' => $this->cosaManca($batch),
        ]);
    }

    /**
     * S3 — Verifica: i quattro contatori, i rilievi e le colonne (§10.2, §14.1).
     *
     * Legge e basta: è il «dry-run first» del §7. La schermata esiste perché fra il leggere e
     * lo scrivere ci sia un momento in cui l'amministratore può dire di no.
     */
    public function verificaFile(string $uuid): Response
    {
        $batch = $this->lotto($uuid, ['files']);

        $letto = $this->conIlPermesso($batch, $this->verifica->verifica($batch));

        return Inertia::render('import/ImportVerifica', [
            'lotto' => ['uuid' => $batch->uuid, 'stato' => $batch->stato],
            'livelli' => $this->descriviLivelli($letto['esiti']),
            'letture' => $letto['letture'],
            'confermabile' => collect($letto['esiti'])->every(fn (EsitoVerifica $e) => $e->confermabile()),
            // Gli **errori** si correggono nel file e si ricarica; le **decisioni** si prendono
            // nella schermata dopo. Bloccare il passaggio anche sulle decisioni creava un vicolo
            // cieco: si mostravano qui e si rispondevano là, e da qui non si passava — trovato
            // camminando dentro il flusso, non da un test.
            'senza_errori' => collect($letto['esiti'])->every(fn (EsitoVerifica $e) => $e->errori() === 0),
            'passi' => $this->passi($letto, $batch),
            'destinazione' => $this->destinazioneDaScegliere($batch, $letto),
        ]);
    }

    /**
     * Cosa mostrare nella tendina «in quale condominio vanno questi dati».
     *
     * Restituisce `null` quando la scelta non serve — cioè quando i file la dichiarano da soli.
     * Offrire comunque una tendina che poi verrebbe ignorata è peggio che non offrirla: chi la
     * usa crede di aver deciso qualcosa.
     *
     * L'elenco lo si costruisce **solo** in questo caso: sono due query in più su una schermata
     * che ne fa già molte, e nel caso normale — la stampa con la testata — non servono a niente.
     */
    private function destinazioneDaScegliere(ImportBatch $batch, array $letto): ?array
    {
        if ($letto['dichiaratoDaiFile']) {
            return null;
        }

        $decisioni = $batch->decisioni ?? [];

        // ⚠️ **Chi non può scrivere nei condomìni non deve nemmeno vederne l'elenco.**
        //
        // La tendina mandava a tutti nome e codice fiscale di **ogni** condominio dell'archivio,
        // anche a un ruolo a cui l'elenco condomìni è chiuso: bastava caricare un file qualsiasi
        // per avere l'anagrafe completa degli stabili gestiti. E chi la usava senza il permesso
        // di modifica sbatteva, dopo aver scelto, in un 403 a schermo pieno — un vicolo cieco
        // costruito da noi, perché è `destinazione()` a pretendere quel permesso.
        //
        // Meglio non offrirla e dire perché: una porta chiusa spiegata è più utile di una porta
        // che si apre su un muro.
        if (Gate::denies('update', Condominio::class)) {
            return [
                'condomini' => [],
                'esercizio_aperto' => [],
                'scelto_condominio' => null,
                'senza_permesso' => true,
            ];
        }

        $condomini = Condominio::query()
            ->orderBy('nome')
            ->get(['id', 'nome', 'codice_fiscale'])
            ->map(fn (Condominio $c) => [
                'id' => $c->id,
                'nome' => $c->nome,
                'codice_fiscale' => $c->codice_fiscale,
            ])
            ->all();

        // L'esercizio **aperto** di ciascun condominio, indicizzato per condominio: non è una
        // scelta ma un fatto, e la schermata lo dichiara appena si sceglie il condominio.
        // Tutti insieme e non uno per volta perché la prima tendina cambia nel browser, e
        // ricaricare la pagina a ogni cambio farebbe perdere la posizione in una schermata lunga.
        $aperti = Esercizio::query()
            ->whereIn('condominio_id', array_column($condomini, 'id'))
            ->where('stato', 'aperto')
            ->orderBy('data_inizio', 'desc')
            ->orderBy('id', 'desc')
            ->get(['id', 'condominio_id', 'nome', 'data_inizio', 'data_fine']);

        $esercizi = [];

        foreach ($aperti as $e) {
            // Il primo di quest'ordine, cioè il più recente: è la regola di `HasEsercizio::esercizioApertoPiuRecente()`, con lo stesso
            // ordine (Coda 646, decisione 707 (4)). Con due esercizi aperti la schermata annuncia **lo stesso** che userà il motore.
            // Tutti i condomìni in una lettura sola, non uno per volta: la tendina cambia nel browser.
            $esercizi[(string) $e->condominio_id] ??= [
                'nome' => $e->nome !== null && $e->nome !== '' ? $e->nome : 'senza nome',
                'periodo' => $e->data_inizio?->format('d/m/Y').' – '.$e->data_fine?->format('d/m/Y'),
            ];
        }

        return [
            'condomini' => $condomini,
            'esercizio_aperto' => $esercizi,
            'scelto_condominio' => $decisioni[ImportVerificaService::DESTINAZIONE_CONDOMINIO] ?? null,
            'senza_permesso' => false,
        ];
    }

    /**
     * Le sette tappe del §5, con lo stato di ciascuna.
     *
     * I livelli del motore sono sette, gli esiti di verifica quattro: la lettura non ha un
     * controllo separato per «unità» e «chi possiede cosa» perché nascono dalla stessa riga dello
     * stesso file. La mappa qui sotto è quel raccordo, ed è esplicita apposta — dedurla dai nomi
     * funzionerebbe finché qualcuno non aggiunge un livello.
     *
     * @param  array{esiti: array<string, EsitoVerifica>, canonici: array<string, mixed>}  $letto
     * @return list<array{chiave: string, etichetta: string, stato: string}>
     */
    private function passi(array $letto, ImportBatch $batch): array
    {
        // ⚠️ **Il passo dei capitoli sparisce quando nessuno lo ha mai chiesto.**
        //
        // Su un lotto fatto solo del modello compilato a mano, «Capitoli di spesa» compariva
        // grigio, con la sua pallina numerata, in mezzo a sette passi verdi. Ma il modello il
        // preventivo **non lo chiede**, ed è una scelta dichiarata: mostrare un passo mancante
        // per un dato che non abbiamo mai domandato fa cercare all'amministratore un foglio che
        // non esiste, e lo lascia col dubbio di aver saltato qualcosa. Nei file di Danea invece
        // resta, perché là la stampa del bilancio consuntivo esiste e non averla è un fatto.
        $soloModello = $batch->files->isNotEmpty() && $batch->files->every(
            fn (ImportFile $f) => $f->report_type === ReportType::ModelloManuale->value,
        );
        // La mappa è un **ripiego**, non la regola: nei file di Danea unità, persone e titolarità
        // viaggiano dentro un unico report, quindi il loro esito è uno solo e sta sotto
        // `soggetti`. Il modello compilato a mano ha invece un foglio per ciascuno.
        $copertura = [
            'condominio' => 'condominio',
            'esercizi' => 'condominio',
            'capitoli' => 'capitoli',
            'soggetti' => 'soggetti',
            'unita' => 'soggetti',
            'titolarita' => 'soggetti',
            'tabelle' => 'tabelle',
            'saldi' => 'saldi',
        ];

        $passi = [];

        foreach (ImportRunner::livelli() as $livello) {
            $chiave = $livello->chiave();

            if ($chiave === LivelloCapitoli::CHIAVE && $soloModello && ! isset($letto['canonici'][$chiave])) {
                continue;
            }

            // ⚠️ **L'esito del livello vince sul ripiego, quando esiste.** Senza questa riga il
            // passo «Unità immobiliari» veniva giudicato con l'esito delle **persone**: su un
            // modello con una riga di unità senza sigla — errore bloccante — lo stepper mostrava
            // «Unità immobiliari · pronto» sopra la scheda che diceva in rosso qual era il
            // problema, e il pulsante di conferma restava chiuso senza che i due si spiegassero a
            // vicenda. Nel caso opposto tingeva di rosso un passo per un problema che non era suo.
            // `capitoli` mancava del tutto dalla mappa, quindi quel passo era verde comunque.
            $esito = $letto['esiti'][$chiave]
                ?? $letto['esiti'][$copertura[$chiave] ?? '']
                ?? null;

            $passi[] = [
                'chiave' => $chiave,
                'etichetta' => $livello->etichetta(),
                'stato' => match (true) {
                    ! array_key_exists($chiave, $letto['canonici']) => 'assente',
                    $esito instanceof EsitoVerifica && $esito->errori() > 0 => 'errori',
                    default => 'pronto',
                },
            ];
        }

        return $passi;
    }

    /**
     * S4 — Anteprima e conferma: cosa sto per scrivere.
     *
     * L'ordine delle sezioni è quello del §14.1 e non è casuale: **chi possiede cosa viene
     * prima dei numeri**, perché è la cosa che rende una migrazione utile o inutile.
     */
    public function anteprima(string $uuid): Response
    {
        $batch = $this->lotto($uuid, ['files']);
        $letto = $this->conIlPermesso($batch, $this->verifica->verifica($batch));

        $confermabile = collect($letto['esiti'])->every(fn (EsitoVerifica $e) => $e->confermabile());
        $blocchi = $this->verifica->saldiCheNonEntrano($letto['canonici']);

        $anteprima = $this->anteprima->costruisci($letto['canonici']);
        // Un nome diviso nel file non c'è più: senza questa voce la schermata non lo mostrerebbe fra le cose decise, e non si potrebbe
        // tornare indietro.
        $anteprima['persone']['divisi'] = $letto['nomiDivisi'];
        $senzaPermesso = $this->condominioSenzaPermesso($batch, $letto['canonici']) !== null;
        $personeSenzaPermesso = $this->personeSenzaPermesso($batch, $letto['canonici']);
        // Il condominio che c'è già, senza il permesso di modificarlo: la schermata dice che cosa serve al posto di «Unisci» e «Lascia
        // com'è», che la conferma rifiuterebbe. La persona che c'è già, senza il permesso di modificare le anagrafiche: resta solo
        // «Lascia com'è», e la schermata dice che cosa serve per unire.
        $anteprima['collisioni']['voci'] = array_map(
            fn (array $v) => match (true) {
                $v['cosa'] === 'persona' && isset($personeSenzaPermesso[$v['chiave_decisione']]) => ['scelte' => ['salta'], 'senza_permesso' => true] + $v,
                default => $v + ['senza_permesso' => $senzaPermesso && $v['cosa'] === 'condominio'],
            },
            $anteprima['collisioni']['voci'],
        );

        return Inertia::render('import/ImportAnteprima', [
            'lotto' => ['uuid' => $batch->uuid, 'stato' => $batch->stato],
            'anteprima' => $anteprima,
            'decisioni' => $batch->decisioni ?? [],
            'confermabile' => $confermabile,
            // Coda 759 (1) e (2), decisione 707 (2): il pulsante principale spento con il motivo, e accanto «Importa senza i saldi»
            // con l'elenco di ciò che non entra. Si offre solo se i saldi sono l'unica cosa che ferma la conferma: un errore in un
            // altro livello non si scavalca. Le decisioni ancora aperte le conta la schermata, come per il pulsante principale.
            'senza_saldi' => [
                'possibile' => ! $confermabile && $blocchi !== [] && collect($letto['esiti'])
                    ->except(LivelloSaldi::CHIAVE)
                    ->every(fn (EsitoVerifica $e) => $e->errori() === 0),
                'motivi' => array_map(fn (array $b) => ['codice' => $b['codice'], 'motivo' => $b['motivo'], 'strada' => $b['strada']], $blocchi),
                'non_entra' => $blocchi === [] ? [] : $this->verifica->nonEntraSenzaISaldi($letto['canonici']),
            ],
            // Coda 646, decisione 707 (4): dopo la conferma resteranno aperti due esercizi, e la schermata lo dice prima.
            'esercizi_aperti' => $this->verifica->eserciziApertiDopo($letto['canonici']),
            // I saldi il cui numero corrisponde a più unità: l'amministratore sceglie l'unità di ognuno, con l'unità consigliata indicata.
            'saldi_da_assegnare' => $this->verifica->saldiDaAssegnarePerLaPagina($letto, $batch->decisioni ?? []),
        ]);
    }

    /**
     * Registra una decisione dell'utente sul lotto.
     *
     * Sul lotto e non in sessione: deve sopravvivere a un ricaricamento e alla ripresa dopo
     * un'interruzione. Un'importazione che perde le decisioni già prese le richiede tutte da
     * capo, e su quaranta unità è il momento in cui si chiude la scheda.
     */
    public function decidi(Request $request, string $uuid)
    {
        // La scelta dell'unità di un saldo ha la sua strada: la risposta è una chiave di unità, non una delle parole dell'elenco chiuso.
        $chiave = $request->input('chiave');
        if (is_string($chiave) && (str_starts_with($chiave, LivelloSaldi::SCELTA_UNITA) || $chiave === LivelloSaldi::USA_I_CONSIGLI)) {
            return $this->scegliUnitaDelSaldo($request, $this->lotto($uuid, ['files']));
        }
        if (in_array($chiave, [AnteprimaImport::UNISCI_STESSO_CODICE_FISCALE, AnteprimaImport::DIVIDI_I_NOMI_DOPPI], true)) {
            return $this->decidiInsieme($chiave, $this->lotto($uuid, ['files']));
        }

        $validato = $request->validate([
            'chiave' => ['required', 'string', 'max:190'],
            'scelta' => ['required', 'string', 'in:unisci,salta,crea_nuovo,dividi,lascia'],
        ]);

        $batch = $this->lotto($uuid);

        // «Unisci» o «Lascia com'è» sul condominio che c'è già: si scrive dentro quel condominio, e serve il permesso di modificarlo, come
        // per la destinazione scelta a mano (`destinazione()`). La conferma lo ricontrolla.
        if (str_starts_with($validato['chiave'], LivelloCondominio::CHIAVE.':')) {
            $senzaPermesso = $this->condominioSenzaPermesso($batch, $this->verifica->verifica($batch)['canonici']);

            if ($senzaPermesso !== null) {
                $this->rifiutaSenzaPermesso($senzaPermesso);
            }
        }

        // «Unisci» su una persona che c'è già riscrive i suoi dati, e serve «Modifica anagrafiche». «Lascia com'è» no: la persona resta
        // com'è, e le unità le vengono collegate. La conferma lo ricontrolla.
        if ($validato['scelta'] === 'unisci' && str_starts_with($validato['chiave'], LivelloSoggetti::CHIAVE.':')) {
            $persona = $this->personeSenzaPermesso($batch, $this->verifica->verifica($batch)['canonici'])[$validato['chiave']] ?? null;

            if ($persona !== null) {
                $this->rifiutaUnisciSenzaPermesso($persona);
            }
        }

        $batch->update([
            'decisioni' => [...($batch->decisioni ?? []), $validato['chiave'] => $validato['scelta']],
        ]);

        return back()->with($this->flashSuccess('Decisione registrata.'));
    }

    /**
     * Tante decisioni con un clic, fra quelle ancora da prendere: le sceglie il server, non un elenco mandato dalla pagina.
     *
     * - «Unisci i N con lo stesso codice fiscale»: solo le persone riconosciute dal codice fiscale. Chi ha soltanto lo stesso nome resta da
     *   decidere uno per uno, perché sul solo nome ci si sbaglia. Dove manca il permesso di modificare, «Unisci» non si prende. Il condominio
     *   no (decisione 1445 (3)): «Unisci» gli riscrive nome e indirizzo con quelli del file, e si decide sulla sua riga, da solo;
     * - «Dividili tutti»: i nomi doppi. Chi nasce dalla divisione può esistere già: la domanda in più arriva dopo, come dividendone uno.
     */
    private function decidiInsieme(string $chiave, ImportBatch $batch)
    {
        $canonici = $this->verifica->verifica($batch)['canonici'];
        $decisioni = $batch->decisioni ?? [];

        if ($chiave === AnteprimaImport::DIVIDI_I_NOMI_DOPPI) {
            $nuove = array_fill_keys(array_map(
                fn (array $d) => 'soggetto:'.$d['chiave'],
                $this->anteprima->costruisci($canonici)['persone']['da_dividere'],
            ), 'dividi');
        } else {
            $senzaPermesso = $this->personeSenzaPermesso($batch, $canonici);
            $nuove = array_fill_keys(array_column(array_filter(
                $this->anteprima->collisioni($canonici)['voci'],
                fn (array $v) => $v['cosa'] === 'persona'
                    && $v['motivo'] === RicercaEsistenti::PER_CODICE_FISCALE
                    && in_array('unisci', $v['scelte'], true)
                    && ! isset($senzaPermesso[$v['chiave_decisione']]),
            ), 'chiave_decisione'), 'unisci');
        }

        // Le decisioni già prese vincono: il pulsante riempie i vuoti, non cambia una scelta.
        $batch->update(['decisioni' => [...$nuove, ...$decisioni]]);

        return back()->with($this->flashSuccess('Decisioni registrate.'));
    }

    /**
     * L'unità di un saldo il cui numero corrisponde a più unità: la scelta deve essere una delle candidate di quel saldo, lette dalla
     * verifica come le legge la conferma; altrimenti si rifiuta. «Usa i consigli» (`LivelloSaldi::USA_I_CONSIGLI`) scrive in una volta la
     * consigliata dei saldi ancora senza unità.
     */
    private function scegliUnitaDelSaldo(Request $request, ImportBatch $batch)
    {
        $validato = $request->validate([
            'chiave' => ['required', 'string', 'max:190'],
            'scelta' => ['required', 'string', 'max:190'],
        ]);

        $daAssegnare = $this->verifica->verifica($batch)['saldiDaAssegnare'];
        $decisioni = $batch->decisioni ?? [];

        if ($validato['chiave'] === LivelloSaldi::USA_I_CONSIGLI) {
            foreach ($daAssegnare as $d) {
                if ($d['consigliata'] !== null && ! array_key_exists((string) ($decisioni[$d['chiave']] ?? ''), $d['candidate'])) {
                    $decisioni[$d['chiave']] = $d['consigliata'];
                }
            }

            $batch->update(['decisioni' => $decisioni]);

            return back()->with($this->flashSuccess('Ho scelto le unità consigliate.'));
        }

        $saldo = collect($daAssegnare)->firstWhere('chiave', $validato['chiave']);

        if ($saldo === null || ! array_key_exists($validato['scelta'], $saldo['candidate'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'scelta' => 'Questa unità non è fra quelle che hanno il numero del saldo: scegline una dal menu.',
            ]);
        }

        $batch->update(['decisioni' => [...$decisioni, $validato['chiave'] => $validato['scelta']]]);

        return back()->with($this->flashSuccess('Unità del saldo scelta.'));
    }

    /**
     * «Importa dentro **questo** condominio» — la destinazione scelta a mano.
     *
     * Non è una decisione come le altre e per questo non passa da `decidi()`: quelle sono
     * risposte a un elenco chiuso («unisci», «dividi»…), questa porta un **id**. E un id va
     * autorizzato: senza il controllo, chi può soltanto creare condomìni potrebbe scrivere le
     * unità di un condominio dentro un altro passando l'id nella richiesta — che è esattamente
     * il perimetro chiuso nella beta.66, riaperto da una porta nuova.
     *
     * **L'esercizio non è un parametro.** Lo risolve `ImportVerificaService`, prendendo quello
     * aperto del condominio scelto: è la regola di tutto il resto del prodotto, e la data di
     * inizio dell'esercizio finisce dentro ogni titolarità scritta. Lasciarlo scegliere voleva
     * dire offrire un modo di sbagliare che non dà nessun segnale.
     */
    public function destinazione(Request $request, string $uuid)
    {
        $validato = $request->validate([
            'condominio_id' => ['required', 'integer', 'exists:condomini,id'],
        ]);

        Gate::authorize('update', Condominio::findOrFail($validato['condominio_id']));

        $batch = $this->lotto($uuid);

        // ⚠️ **Le decisioni implicite della scelta precedente vanno via.**
        //
        // Cambiando destinazione restavano in archivio, e non erano inerti: `salta` su un
        // condominio scartato **zittisce** la domanda «in archivio esiste già, unisci o lascia
        // com'è?» se più avanti un file dichiara proprio quello. Misurato affiancando due lotti
        // identici: quello pulito poneva la domanda, quello con il residuo la saltava e scriveva
        // nel condominio sbagliato senza un solo rilievo.
        //
        // Si tolgono **solo** quelle dei due livelli che la destinazione decide da sé. Le altre
        // — i nomi doppi da dividere, i duplicati fra le persone — sono risposte sui **file**, e
        // cambiare il condominio di arrivo non le rende sbagliate.
        $superstiti = array_filter(
            $batch->decisioni ?? [],
            fn (string $chiave) => ! str_starts_with($chiave, LivelloCondominio::CHIAVE.':')
                && ! str_starts_with($chiave, LivelloEsercizi::CHIAVE.':'),
            ARRAY_FILTER_USE_KEY,
        );

        // Assegnato e non salvato: `decisioniImplicite()` legge le decisioni dal lotto, e le
        // servono quelle nuove — ma una scrittura sola è meglio di due.
        $batch->decisioni = [
            ...$superstiti,
            ImportVerificaService::DESTINAZIONE_CONDOMINIO => $validato['condominio_id'],
        ];

        $batch->update(['decisioni' => $this->verifica->decisioniImplicite($batch)]);

        return back()->with($this->flashSuccess('Destinazione impostata: i dati verranno importati in questo condominio.'));
    }

    /**
     * Il commit: da qui in poi qualcosa entra in archivio.
     *
     * ⚠️ **La conferma si ricontrolla qui, sul server** (Coda 759 (1) e (2), 1.12.0-beta.14). Il pulsante spento della schermata
     * non bastava: la conferma partiva lo stesso senza l'Elenco unità o con lo scarto sui saldi, scriveva condominio, unità e
     * tabelle e si fermava ai saldi, lasciando l'importazione a metà. Ora la regola è quella della schermata (`confermabile`), e
     * se non vale non si scrive niente.
     *
     * **«Importa senza i saldi»** (`senza_saldi`, decisione 707 (2)): la stessa regola senza il livello dei saldi, che non entra.
     * L'esito lo dice nella riga dei saldi («non li ho importati: hai scelto…», con il perché e chi li scrive).
     */
    public function conferma(Request $request, string $uuid)
    {
        $batch = $this->lotto($uuid, ['files']);

        // ⚠️ **Una conferma per lotto alla volta, e mai su un lotto già entrato** (1.12.0-beta.14). Il doppio clic su «Importa», o
        // «Indietro» del browser e di nuovo il pulsante, rifaceva la verifica su un lotto completato: il condominio appena scritto
        // risultava «c'è già» senza decisione, il primo livello si fermava, il lotto tornava «parziale» a «Condominio» e il rapporto si
        // riscriveva con quel solo livello, perdendo gli avvisi da controllare. Il blocco fa aspettare la seconda richiesta finché la
        // prima ha finito; poi lo stato, riletto dentro il blocco, la rimanda all'esito.
        try {
            return Cache::lock(self::chiaveDelBlocco($batch), self::DURATA_DEL_BLOCCO)
                ->block(self::ATTESA_DEL_BLOCCO, fn () => $this->confermaUnaVolta($request, $batch->fresh(['files'])));
        } catch (LockTimeoutException) {
            return redirect()->route('import.anteprima', $batch->uuid)->with($this->flashError(
                'Questa importazione sta già entrando in archivio, partita da un altro clic o da un\'altra scheda. Aspetta che finisca: '
                .'il suo esito lo trovi da «Importa dati».'
            ));
        }
    }

    /** Il blocco della conferma di un lotto: dura più dell'importazione più lunga, e si libera appena la conferma risponde. */
    public static function chiaveDelBlocco(ImportBatch $batch): string
    {
        return 'import:conferma:'.$batch->uuid;
    }

    /** Quanto tiene il blocco, in secondi, se il processo muore senza liberarlo. */
    private const DURATA_DEL_BLOCCO = 900;

    /** Quanto aspetta la seconda conferma che la prima finisca, in secondi, prima di dirlo. */
    private const ATTESA_DEL_BLOCCO = 60;

    /** La conferma vera, dentro il blocco del lotto: vedi `conferma()`. */
    private function confermaUnaVolta(Request $request, ImportBatch $batch)
    {
        if ($batch->stato === ImportBatch::STATO_COMPLETATO) {
            return redirect()->route('import.esito', $batch->uuid)
                ->with($this->flashInfo('Questa importazione è già entrata: la trovi qui.'));
        }

        if ($batch->stato === ImportBatch::STATO_ANNULLATO) {
            return redirect()->route('import.index')
                ->with($this->flashError('Questa importazione è stata annullata: per rifarla, carica di nuovo i file.'));
        }

        $senzaSaldi = $request->boolean('senza_saldi');

        // ⚠️ **Il permesso si ricontrolla qui, dove si scrive davvero.**
        //
        // `destinazione()` autorizza il momento in cui la scelta viene **registrata**; poi la
        // scelta resta scritta sul lotto, e la scrittura vera avviene qui, magari giorni dopo.
        // Fra i due momenti un permesso si può revocare — è la ragione per cui i permessi
        // esistono — e senza questo controllo l'importazione dentro un condominio esistente
        // partiva lo stesso, perché «era già stata decisa».
        $destinazione = ($batch->decisioni ?? [])[ImportVerificaService::DESTINAZIONE_CONDOMINIO] ?? null;

        if ($destinazione !== null) {
            Gate::authorize('update', Condominio::class);
        }
        $letto = $this->verifica->verifica($batch);

        // Lo stesso quando è il file a dichiarare un condominio che c'è già (1.12.0-beta.14): «Unisci» e «Lascia com'è» scrivono dentro
        // quel condominio come la destinazione scelta a mano, e chiedono lo stesso permesso. Prima questo controllo non c'era: chi aveva
        // solo «Importa dati» riscriveva l'indirizzo e aggiungeva le unità di un condominio che non poteva modificare.
        if (($senzaPermesso = $this->condominioSenzaPermesso($batch, $letto['canonici'])) !== null) {
            $this->rifiutaSenzaPermesso($senzaPermesso);
        }

        // E per «Unisci» su una persona che c'è già, che riscrive i suoi dati: «Modifica anagrafiche» (1.12.0-beta.14).
        foreach ($this->personeSenzaPermesso($batch, $letto['canonici']) as $chiave => $persona) {
            if ((($batch->decisioni ?? [])[$chiave] ?? null) === 'unisci') {
                $this->rifiutaUnisciSenzaPermesso($persona);
            }
        }

        if (($rifiuto = $this->rifiutoDellaConferma($letto, $senzaSaldi)) !== null) {
            return redirect()->route('import.anteprima', $batch->uuid)->with($this->flashError($rifiuto));
        }

        $blocchi = $this->verifica->saldiCheNonEntrano($letto['canonici']);
        $ctx = new ImportContext($batch);

        foreach ($letto['canonici'] as $livello => $dati) {
            // Senza i saldi il livello non riceve i suoi dati, e si salta come un file che non c'è: gli altri livelli non ne
            // dipendono (è l'ultimo), e l'importazione arriva in fondo.
            if ($senzaSaldi && $livello === LivelloSaldi::CHIAVE) {
                continue;
            }

            $ctx->conCanonico($livello, $dati);
        }

        $esiti = $this->runner->esegui($ctx, $batch->decisioni ?? []);

        // La riga dei saldi dice il vero: non «nessun file porta i saldi», ma che li ha lasciati fuori l'amministratore, perché, e
        // che li scrive lui. Solo se il livello si è saltato davvero: se si è fermato per un altro motivo (un esercizio senza
        // gestione), quel motivo resta.
        $perScelta = $senzaSaldi && ($esiti[LivelloSaldi::CHIAVE] ?? null)?->saltato() === true;

        if ($perScelta) {
            $esiti[LivelloSaldi::CHIAVE] = EsitoCommit::bloccatoDaPrerequisiti(new PrerequisitoMancante(
                'saldi.non_importati_per_scelta',
                trim('I saldi di apertura non li ho importati: hai scelto «Importa senza i saldi». '
                    .implode(' ', array_column($blocchi, 'esito'))),
                'I saldi li scrivi tu, dalla pagina «Saldi iniziali» del condominio, prima di emettere il primo piano rate: un saldo che '
                .'manca o è sbagliato si trascina in ogni riparto.',
                bloccante: false,
            ));
        }

        $batch->refresh();
        $batch->update(['rapporto' => $this->rapporto($esiti, $letto['esiti'], $letto['canonici'], $perScelta)]);

        return redirect()->route('import.esito', $batch->uuid);
    }

    /**
     * Perché la conferma non parte, o `null`: `confermabile` della schermata, cioè ogni livello senza errori e senza decisioni
     * sospese. Con «Importa senza i saldi» il livello dei saldi non conta.
     *
     * Dalla 1.12.0-beta.14 ci sono anche le cose che esistono già in archivio e non sono decise: la verifica le dà come decisioni da
     * prendere (`ImportVerificaService::CODICI_DELLE_COSE_CHE_ESISTONO`), e qui si dice quante restano.
     *
     * @param  array{canonici: array<string, mixed>, esiti: array<string, EsitoVerifica>}  $letto
     */
    private function rifiutoDellaConferma(array $letto, bool $senzaSaldi): ?string
    {
        $esiti = collect($letto['esiti']);

        $daDecidere = $esiti->flatMap(fn (EsitoVerifica $e) => $e->perSeverita(Severita::DaDecidere));
        $coseCheEsistono = $daDecidere->filter(fn (Rilievo $r) => in_array($r->codice, ImportVerificaService::CODICI_DELLE_COSE_CHE_ESISTONO, true))->count();
        $errori = $esiti->sum(fn (EsitoVerifica $e) => $e->errori());

        if ($coseCheEsistono > 0 && $errori === 0 && $coseCheEsistono === $daDecidere->count()) {
            return $coseCheEsistono === 1
                ? 'Non ho importato niente: resta da decidere 1 cosa che esiste già, nella schermata di conferma.'
                : sprintf('Non ho importato niente: restano da decidere %d cose che esistono già, nella schermata di conferma.', $coseCheEsistono);
        }

        if ($esiti->except(LivelloSaldi::CHIAVE)->contains(fn (EsitoVerifica $e) => ! $e->confermabile())) {
            return 'Non ho importato niente: restano errori da correggere o decisioni da prendere. Li trovi nella verifica dei file e '
                .'nella schermata di conferma.';
        }

        if ($senzaSaldi || ($esiti->get(LivelloSaldi::CHIAVE)?->confermabile() ?? true)) {
            return null;
        }

        $blocchi = $this->verifica->saldiCheNonEntrano($letto['canonici']);

        if ($blocchi === []) {
            return 'Non ho importato niente: i saldi di apertura hanno errori da correggere. Li trovi nella verifica dei file.';
        }

        // Se l'unica cosa che manca è la scelta dell'unità di qualche saldo, non c'è un file da correggere: si sceglie nella schermata.
        $soloDaScegliere = array_diff(array_column($blocchi, 'codice'), [ImportVerificaService::SALDI_UNITA_DA_SCEGLIERE]) === [];

        return 'Non ho importato niente. '.implode(' ', array_column($blocchi, 'motivo'))
            .($soloDaScegliere ? ' Oppure scegli «Importa senza i saldi».' : ' Correggi il file e ricaricalo, oppure scegli «Importa senza i saldi».');
    }

    /**
     * Il condominio che c'è già e in cui l'importazione scriverebbe, quando chi importa non ha il permesso di modificarlo; `null` se lo ha,
     * se il condominio è nuovo, o se è nato da questo stesso lotto (la ripresa di un'importazione fermata a metà: l'anteprima lo mostra fra
     * le cose che esistono già, ed è il suo).
     *
     * È la stessa regola della destinazione scelta a mano (`destinazione()`), per la strada in cui il condominio lo dichiara il file: per
     * nome o per codice fiscale, `RicercaEsistenti::condominio()`, la ricerca che usa anche il livello del condominio.
     *
     * @param  array<string, mixed>  $canonici
     */
    private function condominioSenzaPermesso(ImportBatch $batch, array $canonici): ?Condominio
    {
        $dati = $canonici[LivelloCondominio::CHIAVE] ?? null;

        if (! $dati instanceof CanonicalCondominio) {
            return null;
        }

        $esistente = (new RicercaEsistenti)->condominio($dati);

        if ($esistente === null) {
            return null;
        }

        $natoDaQuestoLotto = $batch->itemsCreati()
            ->where('livello', LivelloCondominio::CHIAVE)
            ->where('importabile_type', Condominio::class)
            ->where('importabile_id', $esistente->id)
            ->exists();

        return $natoDaQuestoLotto || $this->puoModificare($esistente) ? null : $esistente;
    }

    /** «Modifica condomini», come la chiede `destinazione()`; un permesso che l'installazione non ha non ce l'ha nessuno. */
    private function puoModificare(Condominio $condominio): bool
    {
        try {
            return Gate::allows('update', $condominio);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    /** Il rifiuto della decisione o della conferma dentro un condominio che non si può modificare: un 403, come la destinazione. */
    private function rifiutaSenzaPermesso(Condominio $condominio): never
    {
        abort(403, sprintf('Per importare dentro «%s» serve il permesso «Modifica condomini».', $condominio->nome));
    }

    /**
     * Le persone che ci sono già e che «Unisci» riscriverebbe, quando chi importa non ha «Modifica anagrafiche»: la chiave della decisione
     * e la persona in archivio. Vuoto se il permesso c'è. Non contano le persone nate da questo stesso lotto (la ripresa di
     * un'importazione fermata a metà: l'anteprima le mostra fra le cose che esistono già, e sono sue).
     *
     * È la regola del condominio che c'è già (`condominioSenzaPermesso()`) dal lato delle persone, con la ricerca dell'anteprima e del
     * livello (`RicercaEsistenti::soggetto()`). Solo «Unisci» la chiede: «Lascia com'è» non tocca la persona.
     *
     * @param  array<string, mixed>  $canonici
     * @return array<string, Anagrafica>
     */
    private function personeSenzaPermesso(ImportBatch $batch, array $canonici): array
    {
        $ricerca = new RicercaEsistenti;
        $nate = null;
        $persone = [];

        foreach ($canonici[LivelloSoggetti::CHIAVE] ?? [] as $chiave => $dati) {
            $esistente = $ricerca->soggetto($dati);

            if ($esistente === null || $this->puoModificareLaPersona($esistente)) {
                continue;
            }

            $nate ??= $batch->itemsCreati()
                ->where('livello', LivelloSoggetti::CHIAVE)
                ->where('importabile_type', Anagrafica::class)
                ->pluck('importabile_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if (! in_array($esistente->id, $nate, true)) {
                $persone[LivelloSoggetti::CHIAVE.':'.$chiave] = $esistente;
            }
        }

        return $persone;
    }

    /** «Modifica anagrafiche», come la chiede il modulo della persona; un permesso che l'installazione non ha non ce l'ha nessuno. */
    private function puoModificareLaPersona(Anagrafica $persona): bool
    {
        try {
            return Gate::allows('update', $persona);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    /** Il rifiuto di «Unisci», nella decisione o nella conferma, su una persona che non si può modificare: un 403. */
    private function rifiutaUnisciSenzaPermesso(Anagrafica $persona): never
    {
        abort(403, sprintf('Per aggiornare «%s» con i dati del file serve il permesso «Modifica anagrafiche».', $persona->nome));
    }

    /**
     * La verifica con, in più, il permesso che manca per il condominio che c'è già: un errore sul condominio, così la schermata di verifica
     * non lascia proseguire e quella di conferma resta chiusa, con il perché, invece di una pagina 403 dopo il clic. E per le persone che
     * ci sono già, senza «Modifica anagrafiche»: il rilievo `soggetto.senza_permesso` (vedi sotto).
     *
     * @param  array{canonici: array<string, mixed>, esiti: array<string, EsitoVerifica>}  $letto
     * @return array{canonici: array<string, mixed>, esiti: array<string, EsitoVerifica>}
     */
    private function conIlPermesso(ImportBatch $batch, array $letto): array
    {
        $senzaPermesso = $this->condominioSenzaPermesso($batch, $letto['canonici']);

        if ($senzaPermesso !== null) {
            $letto['esiti'][LivelloCondominio::CHIAVE] = ($letto['esiti'][LivelloCondominio::CHIAVE] ?? new EsitoVerifica(1))
                ->con(Rilievo::errore(
                    'condominio.senza_permesso',
                    sprintf('«%s» c\'è già in archivio, e per importarci dentro serve il permesso «Modifica condomini».', $senzaPermesso->nome),
                    'Chiedi a chi amministra lo studio di dartelo, oppure di fare lui l\'importazione. Se i file sono di un altro condominio, '
                    .'controlla il nome e il codice fiscale nella testata delle stampe.',
                ));
        }

        // Le persone che ci sono già, senza «Modifica anagrafiche»: non un errore, perché «Lascia com'è» resta e porta in fondo; un avviso
        // finché non si è deciso, e una decisione da prendere se sul lotto c'è già «Unisci» (una pagina vecchia, un permesso tolto dopo
        // la scelta), che la conferma rifiuterebbe.
        foreach ($this->personeSenzaPermesso($batch, $letto['canonici']) as $chiave => $persona) {
            $decisione = ($batch->decisioni ?? [])[$chiave] ?? null;

            if ($decisione === 'salta') {
                continue;
            }

            $messaggio = sprintf('«%s» c\'è già in archivio: per aggiornare la sua scheda con i dati del file («Unisci») serve il permesso «Modifica anagrafiche».', $persona->nome);
            $rimedio = 'Nella schermata di conferma scegli «Lascia com\'è»: la persona resta com\'è e le unità le vengono collegate lo stesso. '
                .'Per unire, chiedi il permesso a chi amministra lo studio.';

            $letto['esiti'][LivelloSoggetti::CHIAVE] = ($letto['esiti'][LivelloSoggetti::CHIAVE] ?? new EsitoVerifica(1))->con(
                $decisione === 'unisci'
                    ? Rilievo::daDecidere('soggetto.senza_permesso', $messaggio, $rimedio, chiaveDecisione: $chiave)
                    : Rilievo::avviso('soggetto.senza_permesso', $messaggio, $rimedio),
            );
        }

        return $letto;
    }

    /**
     * Disfa un'importazione completata.
     *
     * ⚠️ **Il permesso si ricontrolla qui come in `conferma()`**, e per la stessa ragione: fra il
     * momento in cui si importa e quello in cui ci si pente possono passare giorni, e un permesso
     * revocato in mezzo deve valere.
     *
     * ⛔ **La decisione non è di questo metodo.** Chiede a `AnnullamentoImportazione`, che risponde
     * con il *perché* attaccato — e se la risposta è no, quel perché arriva a schermo invece di un
     * errore generico. Un rifiuto che il server pronuncia e la schermata non mostra vale quanto un
     * rifiuto non pronunciato (beta.49).
     */
    public function annulla(string $uuid, AnnullamentoImportazione $annullamento)
    {
        $batch = $this->lotto($uuid);

        Gate::authorize('delete', Condominio::class);

        $verdetto = $annullamento->esegui($batch);

        if (! $verdetto->possibile) {
            return back()->with($this->flashError(
                $verdetto->motivo.' '.$verdetto->aiuto
            ));
        }

        return redirect()
            ->route('import.index')
            ->with($this->flashSuccess(sprintf(
                'Importazione annullata: «%s» è stato rimosso, con tutto quello che era entrato con lui.',
                $verdetto->condominio->nome,
            )));
    }

    /**
     * S5 — Esito: il rapporto, e se l'annullamento è possibile.
     */
    public function esito(string $uuid, AnnullamentoImportazione $annullamento, ControlliPostImport $controlli): Response
    {
        $batch = $this->lotto($uuid, ['condominio']);

        return Inertia::render('import/ImportEsito', [
            'lotto' => [
                'uuid' => $batch->uuid,
                'riprendi' => self::doveSiRiprende($batch),
                'stato' => $batch->stato,
                'condominio' => $batch->condominio?->nome,
                'condominio_id' => $batch->condominio_id,
                // L'indirizzo arriva dal server e non da `route()` nel browser: la rotta del
                // gestionale non è fra quelle che Ziggy espone al client, e il risultato è una
                // pagina che **non si disegna affatto** — un errore JavaScript al primo render
                // porta via tutto, non solo il pulsante. Costruirlo qui toglie la dipendenza.
                // L'indirizzo si costruisce con `route()` e non a mano: le rotte del gestionale
                // vivono dentro un gruppo con prefisso `admin`, e il percorso scritto a dita
                // («/gestionale/33») portava a un 404 — cioè l'unico ponte fra l'importatore e
                // il resto del prodotto era rotto proprio nella schermata che dice «fatto».
                'url_condominio' => $batch->condominio_id === null
                    ? null
                    : route('admin.gestionale.index', $batch->condominio_id),
                // ⚠️ **Dove si va a creare il preventivo che l'importazione non ha portato.**
                //
                // Serve alla riga «Capitoli di spesa · non nei tuoi file», che senza una strada
                // lascia l'amministratore a chiedersi se ha saltato un foglio. Non ha saltato
                // niente: il modello compilabile a mano il preventivo non lo chiede apposta.
                //
                // L'indirizzo si costruisce **qui** e non nel browser, come quello del
                // condominio, e per la stessa ragione: la rotta vive sotto `{condominio}` **e**
                // `{esercizio}`, e Ziggy non la espone. Se l'esercizio aperto non c'è, resta
                // `null` e la schermata ripiega sul percorso scritto a parole.
                'url_piano_conti' => (function () use ($batch) {
                    if ($batch->condominio_id === null) {
                        return null;
                    }

                    $esercizio = ImportVerificaService::esercizioApertoDi($batch->condominio_id);

                    return $esercizio === null ? null : route(
                        'admin.gestionale.esercizi.piani-conti.index',
                        [$batch->condominio_id, $esercizio->id],
                    );
                })(),
                // I saldi lasciati fuori si scrivono a mano: la riga che lo dice porta alla pagina.
                'url_saldi' => $batch->condominio_id === null
                    ? null
                    : route('admin.gestionale.saldi.index', $batch->condominio_id),
                // Dove questi stessi consigli si ritrovano fra tre giorni, quando l'uuid del
                // lotto non ce l'ha più nessuno. Senza, la card «cosa conviene controllare»
                // esiste per la durata di una schermata e poi non è più raggiungibile.
                'url_controlli' => $batch->condominio_id === null
                    ? null
                    : route('admin.gestionale.controlli-import.index', $batch->condominio_id),
                'completato_at' => DateHelper::istanteUtente($batch->completato_at),
                // Il riferimento del lotto si vede: è quello che si cita scrivendo a noi, e
                // finora arrivava nei props senza essere reso da nessuna parte.
                'riferimento' => strtoupper(substr($batch->uuid, 0, 8)),
                'url_rapporto' => $batch->rapporto === null
                    ? null
                    : route('import.rapporto', $batch->uuid),
            ],
            'rapporto' => $batch->rapporto ?? [],
            // Perché una riga non ha creato niente: c'era già, era ripetuta nei file, non è entrata.
            'saltati' => SaltatiDelLotto::perLivello($batch),
            // Le stesse voci di «Da controllare», con lo stato di oggi: il pulsante conta le cose da fare come le conta la pagina dove porta.
            // Prima qui si contavano gli avvisi riga per riga: il pulsante diceva 21, la pagina 12.
            // Se il condominio non c'è più (annullata, o tolto a mano) non resta niente da controllare.
            'controlli' => $batch->condominio_id === null ? [] : array_map(fn (array $v) => [
                'chiave' => $v['chiave'], 'livello' => $v['livello'], 'codice' => $v['codice'],
                'titolo' => $v['titolo'], 'messaggi' => $v['messaggi'], 'rimedio' => $v['rimedio'],
                'quante' => $v['quante'], 'rimaste' => $v['rimaste'], 'stato' => $v['stato'], 'destinazione' => $v['destinazione'],
            ], $controlli->perLotto($batch)),
            // ⚠️ **Il verdetto si calcola qui e si mostra prima del clic**, non dopo. È lo stesso
            // principio della verifica riga per riga che l'importatore applica in ingresso: si
            // dice cosa succederà, poi si chiede conferma. Un pulsante che si scopre inerte solo
            // premendolo è la cosa da cui la card di questa pagina mette in guardia.
            'annullamento' => $annullamento->verdetto($batch)->perLaSchermata(),
        ]);
    }

    /**
     * @param  array<string, \App\Services\Import\EsitoCommit>  $esiti
     * @return array<string, mixed>
     */
    /**
     * Il rapporto — e **tutti** gli avvisi, non solo metà.
     *
     * Gli avvisi nascono in due momenti: leggendo il file (i parser: «questo CF è malformato»,
     * «l'interno l'ho dedotto», «la quota sta solo nelle note») e scrivendo in archivio (i
     * livelli: «queste tabelle sono entrate scollegate»). Il rapporto prendeva solo i secondi,
     * quindi **undici codici su venti** si vedevano nella verifica e sparivano al commit — e
     * sono proprio quelli i cui rimedi dicono a parole «poi però sistema».
     *
     * Un avviso che compare prima di premere il pulsante e non dopo è un avviso che nessuno
     * rileggerà mai: nel momento in cui lo si vedeva, non c'era ancora niente da sistemare.
     *
     * @param  array<string, EsitoCommit>  $esiti  cosa è successo scrivendo
     * @param  array<string, EsitoVerifica>  $esitiLettura  cosa era emerso leggendo
     * @param  bool  $saldiPerScelta  i saldi lasciati fuori con «Importa senza i saldi»: la loro riga porta `per_scelta`
     */
    private function rapporto(array $esiti, array $esitiLettura = [], array $canonici = [], bool $saldiPerScelta = false): array
    {
        $righe = [];

        // «Importa senza i saldi»: gli avvisi letti nel riparto parlano di righe che non sono entrate, e la quadratura di saldi che
        // non sono in archivio. La riga dei saldi dice da sola che cosa è successo.
        if ($saldiPerScelta) {
            unset($esitiLettura[LivelloSaldi::CHIAVE], $canonici[LivelloSaldi::CHIAVE]);
        }

        // Una nota detta dalla lettura e ripetuta uguale dalla scrittura si legge una volta sola (decisione 1445 (2)). «L'esercizio «2024/2025»
        // nasce terminato…» la dice la verifica sul condominio, prima di scrivere, e la ripete la scrittura sugli esercizi: l'esito, «Da
        // controllare» e il PDF, che leggono tutti questo rapporto, la scrivevano due volte. Resta quella della scrittura, dove è successo.
        $scritti = [];
        foreach ($esiti as $esito) {
            foreach ($esito->avvisi as $avviso) {
                $scritti[$avviso->codice."\n".$avviso->messaggio] = true;
            }
        }

        foreach ($esiti as $livello => $esito) {
            $riga = [
                'livello' => $livello,
                'etichetta' => collect(ImportRunner::livelli())
                    ->firstWhere(fn ($l) => $l->chiave() === $livello)?->etichetta() ?? $livello,
                ...$esito->toArray(),
            ];

            if ($saldiPerScelta && $livello === LivelloSaldi::CHIAVE) {
                $riga['per_scelta'] = true;
            }

            // L'origine resta scritta: «l'ho letto nel tuo file» e «l'ho scoperto scrivendo»
            // sono due cose diverse, e il rimedio cambia di conseguenza.
            $riga['avvisi'] = array_map(
                fn (array $a) => $a + ['origine' => 'scrittura'],
                $riga['avvisi'],
            );

            $lettura = $esitiLettura[$livello] ?? null;

            if ($lettura instanceof EsitoVerifica) {
                foreach ($lettura->perSeverita(Severita::Avviso) as $avviso) {
                    if (isset($scritti[$avviso->codice."\n".$avviso->messaggio])) {
                        continue;
                    }

                    $riga['avvisi'][] = $avviso->toArray() + ['origine' => 'lettura'];
                }
            }

            $righe[] = $riga;
        }

        // La quadratura torna anche **dopo** la scrittura, e non solo prima: è il numero che in
        // anteprima ha tolto la paura, e ritrovarlo a cose fatte è la prova che è andata davvero
        // così. Si ricostruisce qui perché dopo il commit i canonici non esistono più.
        $saldi = $this->anteprima->costruisci($canonici)['saldi'] ?? null;

        return [
            'livelli' => $righe,
            'saldi' => $saldi === null ? null : [
                'scarto' => $saldi['scarto'],
                'quadra' => $saldi['quadra'],
            ],
            'generato_il' => now()->toIso8601String(),
        ];
    }

    /**
     * I quattro contatori per livello, con i rilievi divisi per severità.
     *
     * @param  array<string, EsitoVerifica>  $esiti
     * @return list<array<string, mixed>>
     */
    private function descriviLivelli(array $esiti): array
    {
        $etichette = [
            'condominio' => 'Condominio ed esercizio',
            'capitoli' => 'Capitoli di spesa',
            'soggetti' => 'Persone, unità e chi possiede cosa',
            'tabelle' => 'Tabelle millesimali',
            'saldi' => 'Saldi di apertura',
            // ⚠️ **`unita` è comparso qui con il modello compilato a mano**, e senza questa riga
            // il ripiego `?? $chiave` intitolava una scheda «unita» — minuscolo, senza accento,
            // il nome interno di una costante. Nei file di Danea le unità arrivano dentro
            // l'elenco unità, quindi il loro esito viaggia sotto `soggetti` e questa chiave non
            // si era mai vista. Il modello invece ha un foglio suo, e le due voci restano
            // distinte perché sono due fogli che l'amministratore compila separatamente: unirle
            // gli impedirebbe di capire quale dei due ha un problema.
            'unita' => 'Unità immobiliari',
        ];

        // Quando le unità hanno una scheda loro, la scheda delle persone non le può rivendicare:
        // l'amministratore che legge «Persone, unità e chi possiede cosa» sopra un contatore e
        // «Unità immobiliari» sopra un altro non sa più quale dei due parla delle sue unità.
        if (isset($esiti['unita'])) {
            $etichette['soggetti'] = 'Persone e chi possiede cosa';
        }

        $descritti = [];

        foreach ($esiti as $chiave => $esito) {
            $descritti[] = [
                'chiave' => $chiave,
                'etichetta' => $etichette[$chiave] ?? $chiave,
                'contatori' => [
                    'totali' => $esito->righeTotali,
                    'valide' => $esito->valide(),
                    'da_decidere' => $esito->daDecidere(),
                    'errori' => $esito->errori(),
                ],
                'confermabile' => $esito->confermabile(),
                'errori' => $this->rilievi($esito, Severita::Errore),
                'da_decidere' => $this->rilievi($esito, Severita::DaDecidere),
                'avvisi' => $this->rilievi($esito, Severita::Avviso),
            ];
        }

        return $descritti;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rilievi(EsitoVerifica $esito, Severita $severita): array
    {
        return array_map(fn (Rilievo $r) => $r->toArray(), $esito->perSeverita($severita));
    }

    /**
     * L'utente smentisce il riconoscimento: il punteggio è un suggerimento, non un verdetto.
     */
    /**
     * ⚠️ **La guardia sulla proprietà del lotto passa da qui come da tutte le altre rotte.**
     *
     * Trovato il 30/08/2026: questa rotta e `escludiFile()` erano le **uniche due** a non chiamare
     * `lotto()`, e non per una decisione — per la firma. Hanno un `ImportFile` risolto dal binding
     * invece del solo uuid, quindi la riga che altrove recupera il lotto *e* ne verifica la
     * proprietà qui non c'era mai stata scritta.
     *
     * Misurato prima della correzione: un utente con il solo permesso di importare **cambiava il
     * tipo** di un file del lotto di un collega e **glielo cancellava**, con due `302`. Nessun 403,
     * nessuna traccia. La beta.3 aveva chiuso questa falla dichiarando «tutte e nove le rotte del
     * lotto»: le rotte con un uuid sono dodici, e queste due stavano nelle altre tre.
     *
     * È la lezione della beta.61 — *la classe si chiude nel file in cui la si è vista e resta
     * aperta in tutti gli altri* — applicata alla **firma** invece che al file.
     */
    public function forzaTipo(Request $request, string $uuid, ImportFile $file)
    {
        $validato = $request->validate([
            'report_type' => ['required', 'string', 'in:'.implode(',', array_column(ReportType::cases(), 'value'))],
        ]);

        $this->lotto($uuid);

        abort_unless($file->batch->uuid === $uuid, 404);

        $file->update([
            'report_type' => $validato['report_type'],
            'tipo_forzato' => true,
        ]);

        return back()->with($this->flashSuccess('Tipo aggiornato.'));
    }

    /** Come `forzaTipo()`: la proprietà del lotto si verifica anche qui — vedi il docblock là sopra. */
    public function escludiFile(string $uuid, ImportFile $file)
    {
        $this->lotto($uuid);

        abort_unless($file->batch->uuid === $uuid, 404);

        $file->delete();

        return back()->with($this->flashSuccess('File escluso dall\'importazione.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function descrivi(ImportFile $file): array
    {
        $tipo = $file->report_type === null ? null : ReportType::tryFrom($file->report_type);

        return [
            'id' => $file->id,
            'nome' => $file->nome_originale,
            'dimensione_kb' => (int) round($file->dimensione / 1024),
            'tipo' => $tipo?->value,
            'tipo_etichetta' => $tipo?->etichettaUmana(),
            'produce' => $tipo?->cosaProduce(),
            'importabile' => $tipo?->importabile() ?? false,
            'confidenza' => $file->confidenza,
            'fiducia' => match (true) {
                $file->confidenza === null => 'nessuna',
                $file->confidenza >= 85 => 'alta',
                $file->confidenza >= 45 => 'media',
                default => 'nessuna',
            },
            'forzato' => (bool) $file->tipo_forzato,
            'foglio' => $file->colonne['foglio'] ?? null,
            'colonne_riconosciute' => $file->colonneRiconosciute(),
            'colonne_ignorate' => $file->colonneIgnorate(),
            'errore' => $file->colonne['errore'] ?? null,
        ];
    }

    /**
     * Cosa manca per proseguire — e viene **prima** di cosa c'è.
     *
     * Chi migra ha paura di perdere pezzi, non di averne troppi (§14.1). Dire «ti mancano i
     * fornitori, puoi proseguire lo stesso» è più utile di elencare i tre file che ha caricato.
     *
     * @return list<array{cosa: string, serve_per: string, bloccante: bool}>
     */
    private function cosaManca(ImportBatch $batch): array
    {
        $presenti = $batch->files->pluck('report_type')->filter()->all();

        // ⚠️ **Il modello compilato a mano non ha stampe mancanti: le sostituisce tutte e tre.**
        //
        // Visto a video alla prima prova, e non era un dettaglio: sopra un modello riconosciuto
        // al 100% con «Condominio · Unità · Persone · Tabelle · Saldi» comparivano tre righe che
        // dicevano che mancavano l'elenco unità, il riparto e l'anagrafica millesimi — e la
        // prima con un cartello rosso che la diceva indispensabile. Cioè: al primo file dell'unica
        // strada pensata per chi da Danea non può esportare niente, la schermata rispondeva
        // chiedendo tre export di Danea.
        //
        // Non è un elenco da correggere caso per caso: è che l'elenco parla di **stampe**, e chi
        // arriva di qui non ne ha nessuna per definizione.
        if (in_array(ReportType::ModelloManuale->value, $presenti, true)) {
            return [];
        }

        $attesi = [
            ReportType::ElencoUnita->value => [
                'cosa' => 'l\'Elenco unità',
                'serve_per' => 'persone, unità e chi possiede cosa',
                // ⚠️ **Il cartello rosso quando è vero** (Coda 759 (1), 1.12.0-beta.14). Diceva «senza, non si prosegue» sempre, e la
                // conferma passava sempre. Adesso dice «senza, persone e saldi non entrano», e c'è quando ci sono i saldi del riparto, intestati
                // a persone che arrivano da questo file (`ImportVerificaService::saldiCheNonEntrano()`): la conferma piena si chiude, e si
                // prosegue con «Importa senza i saldi».
                // Senza il riparto non c'è niente da fermare — chi importa le sole tabelle in un condominio che ha già le persone
                // arriva in fondo —, e il file va fra quelli da aggiungere quando si vuole.
                'bloccante' => in_array(ReportType::RipartoConsuntivo->value, $presenti, true),
            ],
            // ⚠️ **Non bloccante, ma per poco.**
            //
            // È l'unica stampa fra quelle attese che porta la testata, e dalla testata arrivano
            // il condominio e l'esercizio. Per mezza giornata questa riga ha detto «bloccante»,
            // che era il modo sbagliato di descrivere un problema vero: chi in Danea non ha
            // consuntivi — perché quel condominio lo prende in gestione adesso — non poteva
            // esportarlo nemmeno volendo, e si trovava davanti a un cartello che lo diceva
            // indispensabile, su un file che non esiste. Adesso la destinazione si può
            // indicare a mano nella schermata di verifica, e questa stampa torna a essere ciò
            // che è: la sola sorgente dei **saldi di apertura**, che non stanno da nessun'altra parte.
            ReportType::RipartoConsuntivo->value => [
                'cosa' => 'il Riparto consuntivo',
                // ⚠️ Non «te li chiediamo»: dell'esercizio non si chiede niente, si usa quello
                // aperto del condominio scelto. E senza testata il condominio deve **esistere
                // già**, perché da questi file non si ricavano né il nome né le date.
                'serve_per' => 'i saldi di apertura — e per creare da sé il condominio e il suo esercizio, '
                    .'che stanno nella sua testata; senza, dovrai indicare nella schermata dopo un '
                    .'condominio già in archivio, con un esercizio aperto',
                'bloccante' => false,
            ],
            ReportType::AnagraficaMillesimi->value => [
                'cosa' => 'l\'Anagrafica con i millesimi',
                'serve_per' => 'le tabelle millesimali',
                'bloccante' => false,
            ],
        ];

        $mancanti = [];

        foreach ($attesi as $tipo => $descrizione) {
            if (! in_array($tipo, $presenti, true)) {
                $mancanti[] = $descrizione;
            }
        }

        return $mancanti;
    }
}
