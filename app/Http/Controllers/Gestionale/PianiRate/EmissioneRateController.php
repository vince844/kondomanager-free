<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\PianiRate;

use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Models\Gestionale\RigaRiparto;
use App\Enums\NaturaGestione;
use App\Helpers\MoneyHelper;
use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Gestionale\Subentro;
use App\Services\Gestionale\DoubleEntryValidator;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\RigaScrittura;
use App\Enums\StatoPianoRate;
use App\Enums\VisibilityStatus;
use App\Events\Gestionale\RataEmessa;
use App\Enums\EventoTipo;
use App\Models\Evento;
use App\Services\Gestionale\CreditoService;
use App\Services\Gestionale\EventiRataCondomino;
use App\Services\Gestionale\InboxService;
use App\Services\Gestionale\VerificaDegliIncassi;
use App\Services\Subentro\FrasiObbligati;
use App\Support\Portale\PosizioneDelPortale;
use App\Traits\HandleFlashMessages;
use App\Traits\HasEsercizio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Controller responsabile per l'emissione e l'annullamento delle rate condominiali.
 * Gestisce la creazione delle scritture contabili in Prima Nota (Ciclo Attivo)
 * e la visibilità/notifica degli eventi nello scadenziario dei condòmini.
 */
class EmissioneRateController extends Controller
{
    use HandleFlashMessages, HasEsercizio;

    /**
     * Che cosa vedono i condòmini di una rata emessa o pubblicata con «I condòmini vedono la loro posizione» spento, com'è di serie (Coda 1302): in agenda
     * il nome e la data, senza importo (decisioni 1505 e 1510). Prima il messaggio diceva «le vedono», e lo studio credeva di aver chiesto i soldi.
     */
    private const SOLO_LA_SCADENZA = 'Nel portale i condòmini vedono la scadenza, non l\'importo: «I condòmini vedono la loro posizione» è spento nelle impostazioni del condominio.';

    /**
     * Marcatore dell'unica eccezione di dominio che questo controller solleva da sé.
     * Serve perché il `catch (\Throwable)` in coda riduce tutto a «errore tecnico»: senza
     * un marcatore, a chi emette una rata con un riporto in un condominio a cui manca il
     * Fondo Passate Gestioni resterebbe un messaggio che non dice cosa fare.
     */
    private const ERRORE_PASSATE_GESTIONI = \App\Services\Gestionale\ScritturaDiEmissione::ERRORE_PASSATE_GESTIONI;

    /**
     * Da dove parte l'emissione quando non parte dalla pagina del piano: la finestra «Emetti le rate» della tesoreria, nella dashboard del condominio. La
     * richiesta lo dice con `da=dashboard`, e ogni risposta torna lì; con ogni altro valore, o senza, si torna alla pagina di prima, come sempre.
     */
    private const DALLA_DASHBOARD = 'dashboard';

    /**
     * Le frasi degli errori della richiesta, nelle parole dell'amministratore: le leggono la finestra «Emetti le rate» e la pagina del piano. Una rata di un
     * altro piano arriva da una pagina rimasta aperta mentre il piano cambiava, o da una richiesta scritta a mano.
     */
    private const FRASI_DELLA_RICHIESTA = [
        'rate_ids.required' => 'Scegli almeno una rata da emettere.',
        'rate_ids.array' => 'Scegli almeno una rata da emettere.',
        'rate_ids.min' => 'Scegli almeno una rata da emettere.',
        'rate_ids.*.integer' => 'Una delle rate scelte non è di questo piano: scegli di nuovo le rate.',
        'rate_ids.*.exists' => 'Una delle rate scelte non è di questo piano: scegli di nuovo le rate.',
        'data_emissione.required' => 'Scrivi la data di emissione.',
        'data_emissione.date' => 'La data di emissione non è una data.',
        'descrizione_personalizzata.string' => 'La descrizione è un testo.',
        'descrizione_personalizzata.max' => 'La descrizione può avere al massimo 255 caratteri.',
        'invia_notifiche.boolean' => 'Scegli se rendere visibili le rate ai condòmini.',
    ];

    /**
     * Emette una o più rate di un piano approvato.
     * Genera le scritture contabili e gestisce l'emissione "Silenziosa" 
     * per evitare l'invio prematuro di notifiche (Finestra di Vulnerabilità).
     *
     * @param Request $request
     * @param Condominio $condominio
     * @param PianoRate $pianoRate
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request, Condominio $condominio, PianoRate $pianoRate)
    {
        Log::info("--- START EMISSIONE RATE ---", [
            'condominio_id' => $condominio->id,
            'rate_ids' => $request->rate_ids,
            'invia_notifiche' => $request->invia_notifiche
        ]);
  
        // Il piano degli addebiti emette ogni addebito quando lo registra, e lo annulla cancellandolo: l'emissione delle rate non lo tocca.
        if (($rifiuto = $pianoRate->rifiutoDegliAddebiti()) !== null) {
            return $this->ritorno($request, $condominio)->with($this->flashError($rifiuto));
        }

        if ($pianoRate->stato !== StatoPianoRate::APPROVATO) {
            return $this->ritorno($request, $condominio)->with($this->flashError('Devi approvare il piano rate prima di poter emettere le rate.'));
        }

        // S8-22: qui la quota diventa denaro. Se le righe congelate dello straordinario portano una delibera diversa
        // da quella registrata sul piano (data corretta dopo la generazione), le quote sono stantie: si ricalcola
        // prima — ed è ancora possibile, perché nessuna rata è emessa.
        if (NaturaGestione::daStringa($pianoRate->gestione?->tipo) === NaturaGestione::Straordinaria && $pianoRate->data_delibera_assemblea !== null) {
            $stantia = RigaRiparto::where('piano_rate_id', $pianoRate->id)->where('gradino_competenza', 'delibera')
                ->whereDate('competenza_dal', '!=', $pianoRate->data_delibera_assemblea->toDateString())->value('competenza_dal');
            if ($stantia !== null) {
                $formato = fn ($d) => \Carbon\CarbonImmutable::parse($d)->locale('it')->translatedFormat('j F Y');

                return $this->ritorno($request, $condominio)->with($this->flashError(sprintf(
                    'Le quote di questo piano sono state calcolate con la delibera del %s, ma il piano registra una delibera del %s: ricalcola il piano prima di emettere.',
                    $formato($stantia), $formato($pianoRate->data_delibera_assemblea)
                )));
            }
        }

        // Decisioni 35 e 41 (1.11.0-beta.42, difetto U1): i passaggi registrati dopo la generazione che hanno lasciato il piano al
        // ricalcolo (non lo hanno conguagliato, decisione 21), e dalla beta.51 quelli annullati dopo un ricalcolo che li comprendeva. Emesse
        // così, quelle quote resterebbero a chi esce, o andrebbero a giornale a chi non è più titolare. Si guarda lo stato del piano all'ora
        // di ogni passaggio, non quello di adesso: un incasso arrivato dopo il passaggio non lo ha conguagliato.
        if (($passaggi = $pianoRate->passaggiDaSeguire()) !== []) {
            return $this->ritorno($request, $condominio)->with($this->flashError(self::fraseDaRicalcolare($pianoRate, $passaggi)));
        }

        try {
            $request->validate([
                'rate_ids' => 'required|array|min:1',
                // Solo le rate di questo piano (D-3, 1.11.0-beta.42): fino alla beta.41 bastava che la rata esistesse, e la riga
                // che segna «emessa» in fondo la marcava anche se era di un altro piano, o di un altro condominio.
                'rate_ids.*' => ['integer', \Illuminate\Validation\Rule::exists('rate', 'id')->where('piano_rate_id', $pianoRate->id)],
                'data_emissione' => 'required|date',
                'descrizione_personalizzata' => 'nullable|string|max:255',
                'invia_notifiche' => 'boolean', // Validazione del nuovo interruttore
                // Decisione 1311: le persone di cui si scala l'acconto dalle rate (la casella spuntata nella finestra); senza, l'acconto resta com'è.
                'acconti_da_scalare' => 'nullable|array',
                'acconti_da_scalare.*' => 'integer',
            ], self::FRASI_DELLA_RICHIESTA);
        } catch (ValidationException $e) {
            // Gli errori tornano dove tornano i rifiuti: dalla finestra della tesoreria alla dashboard, dalla pagina del piano alla pagina di prima.
            throw $this->dallaDashboard($request) ? $e->redirectTo($this->indirizzoDellaDashboard($condominio)) : $e;
        }

        // Coda 646 (1.12.0-beta.14): le rate vanno nell'esercizio **del piano**, non nel primo aperto. Con il 2025 ancora aperto e il
        // 2026 importato (l'esercizio importato nasce aperto) la scrittura andava nel 2025, e il registro e lo stato patrimoniale del
        // 2026 non la vedevano.
        // ⚠️ **Con l'esercizio del piano chiuso, la rata va nell'esercizio aperto, come prima.** È un caso voluto, non un ripiego: la
        // rata 11 del piano 2026 emessa a gennaio, dopo la chiusura, sta nel 2027, e il riepilogo per competenza la dice nella riga
        // che lega le quote («emesse altrove», `RiepilogoPerCompetenza`). Fermarla qui avrebbe tolto una strada che il rendiconto
        // conosce. Lo stesso ripiego per il piano che non sa dire il suo esercizio.
        // 1.13.0-beta.2 (G29, decisione 1100): la scrittura dell'emissione sta nell'esercizio in corso, con una data del suo periodo; una data
        // fuori si rifiuta con la frase che lo dice. Così la situazione al 31/12 dell'anno terminato non conta un credito che il suo registro non
        // ha. Senza in corso, o con la data oltre la sua fine, i rifiuti del servizio (1121 (e), 1095).
        try {
            $esito = \App\Services\Gestionale\Esercizi\EsercizioDellaData::per((int) $condominio->id, (string) $request->input('data_emissione'));
        } catch (\App\Exceptions\Gestionale\RifiutoDellEsercizioDellaData $e) {
            $e = $e->perLaPagina();
            throw $this->dallaDashboard($request) ? $e->redirectTo($this->indirizzoDellaDashboard($condominio)) : $e;
        }
        if (! $esito->esercizio->inCorso() || $esito->spostata()) {
            $inCorso = Esercizio::query()->where('condominio_id', $condominio->id)->where('stato', Esercizio::IN_CORSO)->first();
            $giorno = \Illuminate\Support\Carbon::parse($esito->dataDelDocumento)->format('d/m/Y');
            $dove = $esito->esercizioDellaData !== null
                ? "è nell'esercizio «{$esito->esercizioDellaData->nome}», {$esito->esercizioDellaData->stato}"
                : 'non è in nessun esercizio';

            return $this->ritorno($request, $condominio)->with($this->flashError("Il {$giorno} {$dove}: l'emissione sta nell'esercizio in corso"
                . ($inCorso !== null ? " «{$inCorso->nome}», con una data dal {$inCorso->data_inizio->format('d/m/Y')} al {$inCorso->data_fine->format('d/m/Y')}." : '.')));
        }
        $esercizio = $esito->esercizio;

        $inviaNotifiche = $request->boolean('invia_notifiche', true); // Default a true se non passato
        
        $contoCrediti = ContoContabile::where('condominio_id', $condominio->id)
            ->where('ruolo', 'crediti_condomini')
            ->first();
        $contoGestione = ContoContabile::where('condominio_id', $condominio->id)
            ->where('ruolo', 'gestione_rate')
            ->first();

        // Contropartita del riporto da esercizi precedenti. NON è obbligatoria qui: serve solo
        // alle rate che portano un pregresso, e pretenderla sempre bloccherebbe l'emissione
        // ordinaria dei condomìni che non ce l'hanno. Il controllo è dentro il ciclo, dove si
        // sa se serve davvero.
        $contoPassateGestioni = ContoContabile::where('condominio_id', $condominio->id)
            ->where('ruolo', 'passate_gestioni')
            ->whereNull('deleted_at')
            ->first();

        if (!$contoCrediti || !$contoGestione) {
            return $this->ritorno($request, $condominio)->with($this->flashError('Mancano i conti contabili (Crediti o Gestione Rate).'));
        }

        // Coda 313 (decisione 160): la chiusura dell'anticipazione toglierebbe dall'unità una spesa ad personam che lo storno della fattura o
        // una nota di credito ha già tolto (dati delle versioni di prima, o una nota senza fattura registrata prima delle emissioni). Prima di
        // scrivere: il rifiuto dice la strada, e nessuna rata della richiesta va a giornale.
        $rateRichieste = Rata::with('rateQuote')->where('piano_rate_id', $pianoRate->id)->whereIn('id', (array) $request->rate_ids)->orderBy('numero_rata')->get();
        if ($motivoAdPersonam = RataQuote::motivoBloccoEmissioneAdPersonam($pianoRate, $rateRichieste, $contoPassateGestioni?->id)) {
            return $this->ritorno($request, $condominio)->with($this->flashError($motivoAdPersonam));
        }

        // Coda 1106 (1.13.0-beta.4, decisione 1411): una rata con i saldi di una chiusura non si emette con una data prima del giorno del riporto, quando
        // quei soldi stavano ancora nell'anno chiuso: fino a quel giorno la stessa cifra conterebbe due volte. È un errore della data: nelle finestre della
        // dashboard sta sotto la data, nella pagina del piano arriva come gli altri errori della richiesta e le rate scelte restano spuntate.
        if (($riporto = \App\Services\Gestionale\Esercizi\EmissioneDopoIlRiporto::rifiuto($rateRichieste, (string) $request->input('data_emissione'), $esercizio)) !== null) {
            $e = ValidationException::withMessages(['data_emissione' => $riporto]);
            throw $this->dallaDashboard($request) ? $e->redirectTo($this->indirizzoDellaDashboard($condominio)) : $e;
        }

        // Decisione 34 (1.11.0-beta.42): «emessa» vuol dire a giornale. Le rate che vanno a giornale qui, e quelle che restano
        // fuori, ognuna con il numero per il messaggio: senza niente da portare a giornale (vuote, o con il credito già usato o
        // rimborsato per intero: rilievo LDA-3 della Fase 1-bis), già emesse, segnate «emesse» senza scritture e prese così da un
        // passaggio (75.2). E le quote ferme perché a credito, o a zero, senza il dettaglio del calcolo (76.3, ritoccata
        // l'11/10/2026 sul rilievo LDA-2: si ferma la sola quota, non la rata), con la persona e la rata.
        $aGiornale = [];
        $senzaQuote = [];
        $creditoUsato = [];
        $giaEmesse = [];
        $quoteFerme = [];
        $rateFerme = [];
        $restanoEmesse = [];
        $presiPrima = [];
        $quoteRiportate = [];
        $rateRiportate = [];

        try {
            // Gesto 2 del registro delle modifiche: l'emissione è una riga sola, con le scritture contate nel lotto.
            RegistroModifiche::durante(GestiDelRegistro::emissione($pianoRate), function () use ($request, $condominio, $pianoRate, $esercizio, $contoCrediti, $contoGestione, $contoPassateGestioni, $inviaNotifiche, &$aGiornale, &$senzaQuote, &$creditoUsato, &$giaEmesse, &$quoteFerme, &$rateFerme, &$restanoEmesse, &$presiPrima, &$quoteRiportate, &$rateRiportate) {
                
                // Le quote delle rate si bloccano come PRIMA istruzione: la scrittura va intestata al titolare di adesso, e
                // i promemoria del portale riscritti più sotto con gli importi di adesso. Un passaggio che riassegna le bozze,
                // o il suo annullamento (1.11.0-beta.37), può cambiare nome e importo delle quote mentre l'emissione è in
                // volo; su MySQL l'istantanea delle letture nasce alla prima SELECT senza lock, quindi il lock va prima di
                // tutto (giro di verifica della Fase 1-bis, C-R2). Non si bloccano prima le righe di `rate`: la
                // registrazione blocca quota e rata insieme, e l'ordine inverso incrocerebbe le due operazioni.
                DB::table('rate_quote')->whereIn('rata_id', (array) $request->rate_ids)->lockForUpdate()->pluck('id');

                // Nell'ordine del numero: lo scalo dell'acconto prende le rate scelte insieme dalla più bassa, come dice «Solo quanto resta» (Coda 1126).
                $rateSelezionate = Rata::with(['rateQuote.anagrafica:id,nome', 'rateQuote.chiusura.nuovoEsercizio'])
                    ->where('piano_rate_id', $pianoRate->id)
                    ->whereIn('id', $request->rate_ids)
                    ->orderBy('numero_rata')
                    ->get();

                // Decisione 75.2 (W1): sui dati della .41 un passaggio registrato allora può aver preso nel conguaglio una rata segnata
                // «emessa» senza scritture (`PianoRate::presoSoloInParteDa`). Con la decisione 71 quella rata andrebbe a giornale: il
                // piano non risulterebbe più preso da quel passaggio, l'annullamento dell'emissione tornerebbe possibile e il
                // ricalcolo farebbe pagare due volte a chi è entrato i suoi giorni. La sua emissione si rifiuta, e l'esito dice perché.
                $presiPrima = collect($pianoRate->passaggiCheLoHannoConguagliato())->filter(fn ($s) => $pianoRate->presoSoloInParteDa($s))->values()->all();

                $promemoria = null;
                foreach ($rateSelezionate as $rata) {
                    if ($rata->rateQuote->whereNotNull('scrittura_contabile_id')->isNotEmpty()) {
                        // Già a giornale: un doppio invio, o la pagina aperta in due schede. Il messaggio la nomina (rilievo S2/D7).
                        $giaEmesse[(int) $rata->id] = (int) $rata->numero_rata;
                        continue;
                    }
                    if ($presiPrima !== [] && $rata->stato === 'emessa') {
                        $restanoEmesse[(int) $rata->id] = (int) $rata->numero_rata;
                        continue;
                    }
                    // Decisione 76.3, ritoccata l'11/10/2026 (rilievo LDA-2): una quota a credito senza il dettaglio del calcolo (piani
                    // generati con la 1.7.x) non dice quanta parte è spesa dell'anno e quanta credito riportato, e il programma non lo
                    // indovina. Si ferma la sola quota, come il conguaglio di un passaggio salta per chiave le stesse quote: le altre
                    // quote della rata vanno a giornale, e la quota ferma resta fuori con il suo credito, dove `ruoloDelCredito` lo
                    // cerca. Fermare la rata intera lasciava fuori dal giornale anche i debiti degli altri condòmini. Anche una quota
                    // a zero (rilievo K6): la 1.7.0 non ne creava di vuote, quindi è un credito pari alla spesa, che non si separa.
                    $ferme = $rata->rateQuote->filter(fn (RataQuote $q) => $q->fermaSenzaDettaglio());
                    foreach ($ferme as $q) {
                        $quoteFerme[] = ['nome' => $q->anagrafica?->nome ?? 'un condòmino', 'rata' => (int) $rata->numero_rata, 'zero' => (int) $q->importo === 0];
                    }
                    // 1.13.0-beta.3: una quota che la chiusura dell'esercizio ha portato nel nuovo non va a giornale, come una ferma: il suo DARE c'è già, o
                    // il conguaglio la conta come chiesta. Si salta nello stesso punto e l'esito lo dice.
                    $riportate = $rata->rateQuote->filter(fn (RataQuote $q) => $q->riportata());
                    foreach ($riportate as $q) {
                        $quoteRiportate[] = ['nome' => $q->anagrafica?->nome ?? 'un condòmino', 'rata' => (int) $rata->numero_rata, 'dove' => $q->riportataNel()];
                    }
                    $daEmettere = $rata->rateQuote->reject(fn (RataQuote $q) => $ferme->contains('id', $q->id) || $q->riportata())->values();
                    if ($riportate->isNotEmpty() && $daEmettere->isEmpty()) {
                        // Nella rata non resta niente da portare a giornale: si rifiuta con la sua frase, e la rata resta com'è.
                        $rateRiportate[(int) $rata->id] = (int) $rata->numero_rata;
                        continue;
                    }

                    // La scrittura dell'emissione: la testata, le righe a nome di ogni persona, le contropartite su «Gestione rate» e «Passate
                    // gestioni» e la chiusura delle anticipazioni della spesa di una sola unità, quadrata (`ScritturaDiEmissione`, la stessa che
                    // scrive l'addebito a una persona). Null quando nessuna quota ha niente da portare a giornale: la testata non resta, perché una
                    // scrittura senza righe brucerebbe un protocollo e nessuna quota la ricorderebbe, e il controllo della doppia emissione non
                    // scatterebbe.
                    $scrittura = app(\App\Services\Gestionale\ScritturaDiEmissione::class)->scrivi((int) $condominio->id, (int) $esercizio->id, $pianoRate->gestione_id,
                        $rata, $daEmettere, (string) $request->data_emissione, $request->descrizione_personalizzata ?: "Emissione " . $rata->descrizione,
                        $contoCrediti, $contoGestione, $contoPassateGestioni);

                    if ($scrittura === null) {
                        // Ogni caso con la sua frase: «non ha quote da pagare» solo per le rate davvero vuote.
                        if ($ferme->isNotEmpty()) {
                            $rateFerme[(int) $rata->id] = (int) $rata->numero_rata;
                        } elseif ($daEmettere->contains(fn (RataQuote $q) => (int) $q->importo < 0)) {
                            $creditoUsato[(int) $rata->id] = (int) $rata->numero_rata;
                        } else {
                            $senzaQuote[(int) $rata->id] = (int) $rata->numero_rata;
                        }
                        // Il conguaglio a debito di un esercizio chiuso che quel credito ha compensato è chiesto in questa rata, anche se resta in bozza (1.13.0-beta.3).
                        \App\Services\Gestionale\Esercizi\ScrittureDiChiusura::allaRataInBozza($rata, $daEmettere, $esercizio, (string) $request->data_emissione);
                        continue;
                    }
                    $aGiornale[] = (int) $rata->id;

                    // Il conguaglio di un esercizio chiuso che sta in questa rata (1.13.0-beta.3): nel giornale passa dalla chiusura alla rata, per le quote emesse.
                    \App\Services\Gestionale\Esercizi\ScrittureDiChiusura::allEmissione($scrittura, $rata, $daEmettere);

                    // Decisione 1311: l'acconto di chi ha spuntato la casella si scala dalla rata appena emessa, con una compensazione datata come l'emissione.
                    app(\App\Services\Gestionale\ScaloDegliAcconti::class)->scala($pianoRate, $rata, $daEmettere, array_map('intval', (array) $request->input('acconti_da_scalare', [])),
                        (int) $esercizio->id, (string) $request->data_emissione, $contoCrediti, $request->user()?->id);

                    // 4. I promemoria dei condòmini della rata, letti una volta per emissione (sotto, `promemoriaDelleRate`)
                    $rataId = (int) $rata->id;
                    $promemoria ??= $this->promemoriaDelleRate($rateSelezionate->pluck('id')->map(fn ($id) => (int) $id)->all());

                    // La rata emessa prima che la coda dell'approvazione sia passata non li ha ancora: si creano qui, dove si sa se renderli visibili (Coda 873).
                    $suoi = $promemoria->get($rataId, collect());
                    $suoi = $suoi->concat(app(EventiRataCondomino::class)->creaQuelliCheMancano($pianoRate, $rata, $condominio, (int) $request->user()->id, $suoi));

                    foreach ($suoi as $evt) {
                        $meta = $evt->meta;
                        $meta['is_emitted'] = true;
                        $meta['is_published'] = $inviaNotifiche; 
                        
                        $evt->update([
                            'meta' => $meta,
                            'visibility' => $inviaNotifiche ? VisibilityStatus::PRIVATE->value : VisibilityStatus::HIDDEN->value
                        ]);
                    }

                    // 5. L'evento della rata emessa: chiude il compito dello studio, non manda notifiche né email
                    if ($inviaNotifiche) {
                        RataEmessa::dispatch($rata);
                    }

                }

                // 6. Il compito dello studio delle rate andate a giornale, tolto con una cancellazione sola
                if ($aGiornale !== []) {
                    Evento::where('tipo', EventoTipo::EMISSIONE_RATA->value)
                        ->where(fn ($q) => $q->whereIn('meta->context->rata_id', $aGiornale)
                            ->orWhereIn('meta->context->rata_id', array_map('strval', $aGiornale)))
                        ->delete();

                    // 7. La «Verifica incassi» di ogni rata andata a giornale: nasce qui, una sola per rata (non all'approvazione del piano).
                    VerificaDegliIncassi::perLeRate($rateSelezionate->whereIn('id', $aGiornale), $pianoRate, $condominio, (int) $request->user()->id, riapriLeChiuse: true);
                }

                // «Emessa» solo la rata che è andata a giornale (decisione 34): una rata che non ha prodotto scritture resta in
                // bozza — anche se una versione prima della beta.42 l'aveva già segnata «emessa» (la pagina del piano la mostrava già
                // in bozza: guarda le scritture). Non quella che un passaggio della .41 ha preso così (75.2, sopra): riportarla in
                // bozza toglierebbe al piano l'unica traccia di quel conguaglio. Una rata con una quota ferma e le altre a giornale è
                // «emessa» (76.3 ritoccata): la quota ferma resta fuori, e la card del riallineamento la elenca.
                Rata::whereIn('id', $aGiornale)->update(['stato' => 'emessa']);
                Rata::whereIn('id', array_keys($senzaQuote + $creditoUsato + $rateFerme))->where('stato', 'emessa')->update(['stato' => 'bozza']);
            });

            InboxService::clearAdminCache();

            $esito = $this->esitoEmissione(count($aGiornale), $senzaQuote, $giaEmesse, $restanoEmesse, $presiPrima, $quoteFerme, $rateFerme, $creditoUsato, $quoteRiportate, $rateRiportate);

            // Coda 1302: la finestra dopo l'emissione mostra l'esito, non il messaggio. Le rate visibili senza le cifre si dicono in tutti e due.
            $soloLaScadenza = $aGiornale !== [] && $inviaNotifiche && ! PosizioneDelPortale::accesa((int) $condominio->id);
            if ($soloLaScadenza) {
                $esito['testo'] .= ' '.self::SOLO_LA_SCADENZA;
            }

            $msg = $aGiornale === [] ? $esito['testo'] : ($inviaNotifiche
                ? ($soloLaScadenza ? 'Rate emesse. '.self::SOLO_LA_SCADENZA : 'Rate emesse: i condòmini le vedono nel portale.')
                : 'Rate emesse in modalità silenziosa. I condòmini non vedranno gli importi finché non li pubblicherai.');

            // Proposta compensazione: se qualche intestatario delle rate appena
            // emesse ha un credito disponibile (saldo a credito o strapagamento),
            // lo segnaliamo così l'amministratore può compensare subito.
            $suggerimentoCrediti = $this->buildSuggerimentoCrediti($condominio, $request->rate_ids);

            // L'esito in una chiave sua, per la stessa ragione del suggerimento qui sotto: lo legge il modale dell'emissione.
            $risposta = $this->ritorno($request, $condominio)->with($aGiornale === [] ? $this->flashWarning($msg) : $this->flashSuccess($msg))->with('esito_emissione', $esito);

            // In una chiave propria, non accodato a $msg: il banner di `flash.message` viene
            // dipinto e poi cancellato dal modale di conferma dell'emissione, quindi un
            // suggerimento scritto lì non fa in tempo a essere letto. Da qui lo raccoglie il
            // modale, che resta finché non lo si chiude ed è dove l'amministratore guarda.
            return $suggerimentoCrediti
                ? $risposta->with('suggerimento_crediti', $suggerimentoCrediti)
                : $risposta;

        } catch (\Throwable $e) {
            Log::error("Errore emissione rate: " . $e->getMessage());

            if (str_contains($e->getMessage(), self::ERRORE_PASSATE_GESTIONI)) {
                // Dalla 1.11.0-beta.49 anche una quota a credito porta un riporto (il credito riportato, decisione 71): senza il
                // conto non va a giornale, e l'errore ferma tutta la richiesta, nella stessa transazione.
                // Giro stretto sulle correzioni della Fase 1-bis (LT-2): non «ricrealo dal piano dei conti», che nel programma è il
                // preventivo; il conto di sistema dalle pagine non si ricrea (`ContoPassateGestioniMancanteException`).
                return $this->ritorno($request, $condominio)->with($this->flashError(
                    'Questa rata porta un riporto da esercizi precedenti (un debito o un credito riportato), ma a questo '
                    .'condominio manca il conto di sistema «Fondo Passate Gestioni» (2301): senza, il riporto finirebbe fra le '
                    .'entrate dell\'anno, o un credito riportato resterebbe fuori dal giornale. Dalle pagine del programma non si '
                    .'ricrea: va ripristinato da chi gestisce l\'installazione. Nessuna rata di questa richiesta è stata emessa.'
                ));
            }

            if (str_contains($e->getMessage(), 'Duplicate entry') && str_contains($e->getMessage(), 'numero_protocollo_unique')) {
                return $this->ritorno($request, $condominio)->with($this->flashError(
                    'Errore di numerazione: Il sistema ha tentato di usare un numero di protocollo già esistente.'
                ));
            }

            return $this->ritorno($request, $condominio)->with($this->flashError('Si è verificato un errore tecnico durante l\'emissione.'));
        }
}

    /**
     * Dove torna la risposta dell'emissione, con ogni suo messaggio: alla dashboard del condominio se la richiesta parte dalla finestra della tesoreria, altrimenti
     * alla pagina di prima, come è sempre stato per la pagina del piano.
     */
    /**
     * L'esercizio in cui vanno le rate del piano: il suo (`CompetenzaDelPiano::esercizioDelPiano()`: quello con cui è stato generato, o
     * dedotto per i piani di prima) se è aperto; altrimenti l'esercizio aperto del condominio (`getEsercizioCorrente()`), cioè le rate
     * emesse dopo la chiusura, o il piano che non sa dire il suo. `null` senza nessun esercizio aperto.
     */
    private function esercizioDelPiano(Condominio $condominio, PianoRate $pianoRate): ?Esercizio
    {
        $delPiano = app(\App\Services\Riparto\CompetenzaDelPiano::class)->esercizioDelPiano($pianoRate);

        return $delPiano !== null && $delPiano->stato === 'aperto' ? $delPiano : $this->getEsercizioCorrente($condominio);
    }

    private function ritorno(Request $request, Condominio $condominio): RedirectResponse
    {
        return $this->dallaDashboard($request) ? redirect()->to($this->indirizzoDellaDashboard($condominio)) : back();
    }

    private function dallaDashboard(Request $request): bool
    {
        return $request->input('da') === self::DALLA_DASHBOARD;
    }

    /**
     * La dashboard del condominio: la pagina di prima se era proprio lei, con la scheda dell'Inbox scelta nell'indirizzo, altrimenti la dashboard senza scelte.
     * L'indirizzo lo fa il programma, mai la richiesta.
     */
    private function indirizzoDellaDashboard(Condominio $condominio): string
    {
        $dashboard = route('admin.gestionale.index', $condominio);
        $prima = url()->previous();

        return Str::before($prima, '?') === $dashboard ? $prima : $dashboard;
    }

    /**
     * Decisioni 35, 41 e i rilievi R6 e R7 della Fase 1-bis della .42: il rifiuto dell'emissione dice il fatto e cosa fare, senza
     * promettere che il ricalcolo cambi le cifre (con le voci sul «Proprietario» di un usufrutto «come dice ogni voce», o una
     * straordinaria deliberata prima, le cifre restano quelle). Se il ricalcolo è fermo per un movimento, dice di annullarlo
     * prima; dopo una riserva con la legge, dice come lasciare l'ordinaria a chi resta usufruttuario.
     *
     * Verifica a video della .42: in capoversi, con i passaggi in elenco e i passi numerati (`elencoPuntato`, `passiNumerati`);
     * in una riga sola il testo era giusto ma non si leggeva.
     *
     * @param list<Subentro> $passaggi
     */
    public static function fraseDaRicalcolare(PianoRate $piano, array $passaggi): string
    {
        // Beta.51 (§6.3): fra i passaggi da seguire ci sono anche quelli annullati dopo il ricalcolo del piano. Hanno il loro paragrafo,
        // con le loro parole; il fermo del ricalcolo vale per tutti, le riserve d'usufrutto solo per i passaggi attivi.
        [$attivi, $annullati] = PianoRate::divisiPerStato($passaggi);
        $capoversi = [];
        if ($attivi !== []) {
            $voci = PianoRate::vociDeiPassaggi(PianoRate::senzaPertinenze($attivi));
            $uno = count($voci) === 1;
            $nomi = collect($attivi)->map(fn (Subentro $p) => $p->uscente?->nome)->filter()->unique()->values();
            $capoversi[] = ($uno ? 'Le quote di questo piano sono state calcolate prima di questo passaggio:' : 'Le quote di questo piano sono state calcolate prima di questi passaggi:')
                . "\n" . self::elencoPuntato($voci);
            $capoversi[] = sprintf('Ricalcola il piano prima di emettere, perché tenga conto %s. Se le voci o la data della delibera lasciano quelle quote %s, il ricalcolo dà le stesse cifre.',
                $uno ? 'del passaggio' : 'dei passaggi', FrasiObbligati::a($nomi->isEmpty() ? 'chi le aveva' : self::nomiInFila($nomi)));
        }
        if ($annullati !== []) {
            // Le quote nate dopo un passaggio poi annullato hanno la titolarità del passaggio: emesse così andrebbero a giornale a chi
            // non è più titolare. Il ricalcolo le riporta alla titolarità di prima.
            $voci = PianoRate::vociDeiPassaggi(PianoRate::senzaPertinenze($annullati));
            $uno = count($voci) === 1;
            $chi = $piano->nomiDiChiEntravaNegliAnnullati($annullati);
            $capoversi[] = ($uno ? 'Le quote di questo piano sono state calcolate con questo passaggio, che poi è stato annullato:' : 'Le quote di questo piano sono state calcolate con questi passaggi, che poi sono stati annullati:')
                . "\n" . self::elencoPuntato($voci);
            $capoversi[] = sprintf('Ricalcola il piano prima di emettere, perché torni alla titolarità di prima: emesse così, le quote di %s andrebbero a giornale per %s.',
                $chi === [] ? 'chi era entrato' : self::nomiInFila(collect($chi)), $uno ? 'un passaggio che non c\'è più' : 'passaggi che non ci sono più');
        }
        // Punto 8 della ripresa e rilievo V9: la ragione vera per cui oggi il ricalcolo si rifiuta, e il rimedio di quella ragione.
        // Le ragioni in una frase, e i passaggi del conguaglio (sempre l'ultima ragione) in elenco subito dopo; i passi arrivano
        // fino al ricalcolo, e un movimento annullato si registra di nuovo nell'ultimo.
        $fermo = $piano->conIPassaggiCalcolati(fn (PianoRate $p) => ($frase = $p->fraseDelFermo(passaggiAParte: true)) === null ? null
            : "Oggi il ricalcolo si rifiuta perché il piano {$frase}"
                . (in_array('conguaglio', $p->ragioniDelFermo(), true)
                    ? ":\n" . self::elencoPuntato(PianoRate::vociDeiPassaggi($p->passaggiDaAnnullare())) . "\nPer procedere:"
                    : '. Per procedere:')
                . "\n" . self::passiNumerati($p->rimediDelFermo(inElenco: true, finoAlRicalcolo: true)));
        if ($fermo !== null) {
            $capoversi[] = $fermo;
        }
        // Coda 438, decisione 192.1: il piano senza l'esercizio salvato, o con la riga delle voci vuota,
        // sulla gestione usata in più esercizi non si ricalcola, si rifà, e il piano nuovo nasce dopo il passaggio. Il capoverso dice che il ricalcolo si
        // rifiuta, perché e la strada, come quello del fermo; con un fermo vengono prima i suoi passi, e il rifiuto della forma arriva al ricalcolo.
        if ($fermo === null && ($daRifare = $piano->fraseDaRifare('Oggi il ricalcolo si rifiuta')) !== null) {
            $capoversi[] = $daRifare;
        }
        $riserve = PianoRate::senzaPertinenze(collect($attivi)->filter(fn (Subentro $p) => $p->riservaUsufrutto() && ($p->registro['ordinaria_dopo_atto'] ?? null) === Subentro::ORDINARIA_ALL_USUFRUTTUARIO));
        if ($riserve !== []) {
            // Non «metti le voci su Usufruttuario dalla loro pagina» (rilievo T-B2 della .41): fuori dal passaggio lo spostamento
            // non va nel registro, l'annullamento non lo nomina e non si vedono le altre unità che la voce tocca (31.5, 31.7).
            // Revisione della verifica a video: «a chi si riserva l'usufrutto», senza accordare la frase alla persona; il primo passo
            // dice dove si annulla, come tutti gli altri.
            $una = count($riserve) === 1;
            $chi = collect($riserve)->map(fn (Subentro $p) => $p->uscente?->nome)->filter()->unique()->values();
            $capoversi[] = sprintf('Se l\'ordinaria deve restare a chi si riserva l\'usufrutto%s, come scelto nel passaggio:', $chi->isEmpty() ? '' : ' (' . self::nomiInFila($chi) . ')')
                . "\n" . self::passiNumerati([
                    $una ? 'annulla il passaggio dallo storico della sua unità («Passaggi registrati», dall\'ultimo)'
                        : 'annulla tutti quei passaggi, ognuno dallo storico della sua unità («Passaggi registrati», dall\'ultimo)',
                    'riporta il piano in bozza',
                    $una ? 'registra di nuovo il passaggio, che sposterà le voci sul «Proprietario» su «Usufruttuario»'
                        : 'registrali di nuovo, quando sono annullati tutti: sposteranno le voci sul «Proprietario» su «Usufruttuario»',
                    'riapprova il piano e ricalcolalo',
                ]);
        }

        return implode("\n\n", $capoversi);
    }

    /** «Marco Bassi, Ugo Ferri ed Elena Fabbri»: «ed» davanti a un nome che comincia per «e». */
    private static function nomiInFila(\Illuminate\Support\Collection $nomi): string
    {
        return $nomi->join(', ', preg_match('/^[eE]/u', (string) $nomi->last()) ? ' ed ' : ' e ');
    }

    /**
     * Le righe «• …» che la modale della pagina del piano mostra come elenco puntato (`blocchiMessaggio.ts`).
     *
     * @param list<string> $voci
     */
    private static function elencoPuntato(array $voci): string
    {
        return implode("\n", array_map(fn (string $v) => '• ' . $v, $voci));
    }

    /**
     * Le righe «1. …» che la modale mostra come passi numerati: ogni passo comincia con la maiuscola e chiude con il punto.
     *
     * @param list<string> $passi
     */
    private static function passiNumerati(array $passi): string
    {
        return implode("\n", array_map(fn (string $p, int $i) => sprintf('%d. %s%s', $i + 1, mb_strtoupper(mb_substr($p, 0, 1)) . mb_substr($p, 1),
            str_ends_with($p, '.') ? '' : '.'), array_values($passi), array_keys(array_values($passi))));
    }

    /**
     * Che cosa ha fatto l'emissione, contato sulle rate andate a giornale e non su quelle chieste (decisione 34). Ogni rata rimasta
     * fuori ha la sua frase: vuota (la frase «non ha quote da pagare» è solo per queste rate, dalla decisione 71), con il credito già
     * usato o rimborsato per intero (rilievo LDA-3 della Fase 1-bis), già emessa, presa da un passaggio della .41 così com'era
     * (75.2). Le quote ferme perché senza il dettaglio del calcolo (76.3, ritoccata l'11/10/2026 sul rilievo LDA-2) hanno una frase
     * loro, che nomina la persona e la rata e dice la strada; la rata fatta solo di quelle resta in bozza, e lo si dice.
     *
     * Le rate rimaste fuori «restano in bozza», non «tornano»: la pagina del piano le mostrava già in bozza anche quando una
     * versione di prima le aveva segnate «emesse» (guarda le scritture), e la frase dice quello che l'amministratore vede.
     *
     * @param array<int, int> $senzaQuote id della rata => numero della rata
     * @param array<int, int> $giaEmesse id della rata => numero della rata, per le rate che erano già a giornale
     * @param array<int, int> $restanoEmesse le rate «emesse» senza scritture prese da un passaggio della .41
     * @param list<Subentro> $presiPrima quei passaggi
     * @param list<array{nome: string, rata: int, zero: bool}> $quoteFerme le quote a credito, o a zero, senza il dettaglio del calcolo
     * @param array<int, int> $rateFerme le rate fatte solo di quote ferme, rimaste in bozza
     * @param array<int, int> $creditoUsato le rate senza niente da portare perché il loro credito è già uscito tutto
     * @param list<array{nome: string, rata: int, dove: ?string}> $quoteRiportate le quote che la chiusura dell'esercizio ha portato nel nuovo (1.13.0-beta.3)
     * @param array<int, int> $rateRiportate le rate fatte solo di quote riportate: non si emettono
     * @return array{titolo: string, testo: string}
     */
    private function esitoEmissione(int $emesse, array $senzaQuote, array $giaEmesse = [], array $restanoEmesse = [], array $presiPrima = [], array $quoteFerme = [], array $rateFerme = [], array $creditoUsato = [], array $quoteRiportate = [], array $rateRiportate = []): array
    {
        $frasi = [];
        if ($emesse > 0) {
            $frasi[] = $emesse === 1 ? 'È stata emessa 1 rata.' : "Sono state emesse {$emesse} rate.";
        }
        if ($giaEmesse !== []) {
            $numeri = collect($giaEmesse)->sort()->values();
            $frasi[] = $numeri->count() === 1 ? "La rata {$numeri[0]} era già emessa." : 'Le rate ' . $numeri->join(', ', ' e ') . ' erano già emesse.';
        }
        if ($senzaQuote !== []) {
            $numeri = collect($senzaQuote)->sort()->values();
            $frasi[] = $numeri->count() === 1
                ? "La rata {$numeri[0]} non è stata emessa: non ha quote da pagare, e a giornale non c'è niente da portare. Resta in bozza."
                : 'Le rate ' . $numeri->join(', ', ' e ') . " non sono state emesse: non hanno quote da pagare, e a giornale non c'è niente da portare. Restano in bozza.";
        }
        if ($creditoUsato !== []) {
            $numeri = collect($creditoUsato)->sort()->values();
            $frasi[] = $numeri->count() === 1
                ? "La rata {$numeri[0]} non è stata emessa: il suo credito è già stato usato o rimborsato per intero, e a giornale non c'è niente da portare. Resta in bozza."
                : 'Le rate ' . $numeri->join(', ', ' e ') . " non sono state emesse: il loro credito è già stato usato o rimborsato per intero, e a giornale non c'è niente da portare. Restano in bozza.";
        }
        if ($quoteFerme !== []) {
            $frasi[] = self::fraseQuoteFerme($quoteFerme);
            if ($rateFerme !== []) {
                $numeri = collect($rateFerme)->sort()->values();
                // «quella quota» o «quelle quote» si conta sulle quote ferme di quelle rate, non sulle rate (giro stretto sulle
                // correzioni della Fase 1-bis, LT-8): due quote ferme sulla stessa rata sono «quelle quote».
                $quante = collect($quoteFerme)->whereIn('rata', $numeri->all())->count();
                $frasi[] = $numeri->count() === 1
                    ? "La rata {$numeri[0]} resta in bozza: " . ($quante === 1 ? 'senza quella quota' : 'senza quelle quote') . ' non ha niente da portare a giornale.'
                    : 'Le rate ' . $numeri->join(', ', ' e ') . ' restano in bozza: senza quelle quote non hanno niente da portare a giornale.';
            }
        }

        if ($quoteRiportate !== []) {
            $frasi[] = self::fraseQuoteRiportate($quoteRiportate, $rateRiportate);
        }

        if ($restanoEmesse !== []) {
            $numeri = collect($restanoEmesse)->sort()->values();
            $una = $numeri->count() === 1;
            // Rilievo LDA-5: la strada con le parole della pagina del piano, dove il pulsante «Ricalcola» dice il motivo del blocco e,
            // sotto «Per riaprirlo», i passi; non con i nomi del codice.
            $frasi[] = sprintf('%s: %s senza scritture, e il conguaglio %s, registrato con una versione di prima, %s così. %s a giornale adesso, il piano non risulterebbe più preso da quel conguaglio, e un ricalcolo farebbe pagare due volte a chi è entrato i suoi giorni. Per %s, segui i passi sul pulsante «Ricalcola» della pagina del piano, sotto «Per riaprirlo».',
                $una ? "La rata {$numeri[0]} non è stata emessa" : 'Le rate ' . $numeri->join(', ', ' e ') . ' non sono state emesse',
                $una ? 'è segnata come emessa' : 'sono segnate come emesse',
                PianoRate::descriviPassaggi($presiPrima),
                $una ? 'l\'ha presa' : 'le ha prese',
                $una ? 'Portata' : 'Portate',
                $una ? 'emetterla' : 'emetterle');
        }

        // Coda 1228, l'altro verso: ogni rata trovata ha la sua frase, quindi senza frasi le rate scelte non c'erano più. Le ha tolte chi ha ricalcolato il
        // piano mentre questa emissione aspettava, e al loro posto ce ne sono di nuove.
        if ($frasi === []) {
            $frasi[] = 'Il piano è appena stato ricalcolato da un\'altra parte, e le rate scelte non ci sono più. Ricarica la pagina, guarda le cifre nuove ed emetti da lì.';
        }

        $fuori = $senzaQuote === [] && $creditoUsato === [] && $rateFerme === [] && $restanoEmesse === [] && $rateRiportate === [];

        return ['titolo' => match (true) { $emesse > 0 => 'Emissione completata', $fuori && $giaEmesse !== [] => 'Rate già emesse', default => 'Nessuna rata emessa' }, 'testo' => implode(' ', $frasi)];
    }

    /**
     * La frase delle quote riportate dalla chiusura dell'esercizio (1.13.0-beta.3): chi, su quale rata e dove sono andate, e che cosa se ne fa. Una rata
     * fatta solo di quote riportate non si emette e resta com'è.
     *
     * @param list<array{nome: string, rata: int, dove: ?string}> $quoteRiportate
     * @param array<int, int> $rateRiportate
     */
    private static function fraseQuoteRiportate(array $quoteRiportate, array $rateRiportate): string
    {
        $tutte = collect($quoteRiportate);
        $una = $tutte->count() === 1;
        $dove = $tutte->pluck('dove')->filter()->unique()->values();
        $nel = $dove->count() === 1 ? 'nel ' . $dove[0] : 'nel nuovo esercizio';
        $chi = $tutte->groupBy('nome')->map(function ($sue, $nome) {
            $numeri = $sue->pluck('rata')->unique()->sort()->values();

            return 'di ' . $nome . ($numeri->count() === 1 ? " sulla rata {$numeri[0]}" : ' sulle rate ' . $numeri->join(', ', ' e '));
        })->values()->join(' e ');
        $frase = sprintf('%s %s %s stat%s riportat%s %s dalla chiusura dell\'esercizio: non va%s a giornale, perché il suo importo è già nel conguaglio o nel saldo.',
            $una ? 'La quota' : 'Le quote', $chi, $una ? 'è' : 'sono', $una ? 'a' : 'e', $una ? 'a' : 'e', $nel, $una ? '' : 'nno');
        if ($rateRiportate !== []) {
            $numeri = collect($rateRiportate)->sort()->values();
            $frase .= $numeri->count() === 1
                ? " La rata {$numeri[0]} non è stata emessa: non le resta niente da portare a giornale."
                : ' Le rate ' . $numeri->join(', ', ' e ') . ' non sono state emesse: non resta loro niente da portare a giornale.';
        }

        return $frase;
    }

    /**
     * La frase delle quote ferme (76.3 ritoccata, rilievi LDA-2 e K6): chi e su quale rata, perché, che cosa succede al credito e
     * la strada. La strada non è il solo ricalcolo: il ricalcolo chiede di stornare prima gli incassi, le compensazioni e i
     * rimborsi e di annullare le emissioni del piano, e rilegge il saldo pregresso con il segno di oggi, mentre le versioni di prima
     * della 1.8.0 lo sottraevano (misurato su LDA-2: un credito di −7500 a rata diventava un debito di +17500). Va
     * controllato prima.
     *
     * Che cosa succede al credito lo si dice per tipo di quota (giro stretto sulle correzioni della Fase 1-bis, LT-3 e G3): una quota
     * a credito lascia un credito da usare o rimborsare; una quota a zero no, perché il credito riportato paga per intero la spesa
     * della rata, e restano fuori tutti e due. «Il credito resta a …» nomina solo chi ha una quota a credito.
     *
     * @param list<array{nome: string, rata: int, zero: bool}> $quoteFerme
     */
    private static function fraseQuoteFerme(array $quoteFerme): string
    {
        $pezzi = fn (\Illuminate\Support\Collection $quote) => $quote->groupBy('nome')->map(function ($sue, $nome) {
            $numeri = $sue->pluck('rata')->unique()->sort()->values();

            return 'di ' . $nome . ($numeri->count() === 1 ? " sulla rata {$numeri[0]}" : ' sulle rate ' . $numeri->join(', ', ' e '));
        })->values()->join(' e ');
        $tutte = collect($quoteFerme);
        $crediti = $tutte->reject(fn ($q) => $q['zero'])->values();
        $zeri = $tutte->filter(fn ($q) => $q['zero'])->values();
        $una = $tutte->count() === 1;
        $chi = self::nomiInFila($tutte->pluck('nome')->unique()->values());
        $tipo = $crediti->isEmpty()
            ? ($una ? 'è a zero' : 'sono a zero')
            : ($zeri->isNotEmpty() ? 'sono a credito o a zero' : ($una ? 'è a credito' : 'sono a credito'));

        $frasi = [sprintf('%s %s non %s andat%s a giornale: %s senza il dettaglio del calcolo (piano generato con una versione di prima della 1.8.0), che non dice quanta parte è spesa dell\'anno e quanta credito riportato, e il programma non lo indovina.',
            $una ? 'La quota' : 'Le quote',
            $pezzi($tutte),
            $una ? 'è' : 'sono',
            $una ? 'a' : 'e',
            $tipo)];
        if ($crediti->isNotEmpty()) {
            $frasi[] = sprintf('Il credito resta %s, da usare o rimborsare.', FrasiObbligati::a(self::nomiInFila($crediti->pluck('nome')->unique()->values())));
        }
        if ($zeri->isNotEmpty()) {
            $unoZero = $zeri->count() === 1;
            $frasi[] = sprintf('%s la spesa %s e il credito riportato che la paga si pareggiano, e restano fuori dal giornale tutti e due: non c\'è un credito da usare né da rimborsare, anche se l\'estratto conto può mostrare a credito il saldo pregresso.',
                $crediti->isEmpty()
                    ? 'Per ' . self::nomiInFila($zeri->pluck('nome')->unique()->values())
                    : ($unoZero ? 'Per la quota a zero ' : 'Per le quote a zero ') . $pezzi($zeri),
                $unoZero ? 'della rata' : 'di ogni rata');
        }
        $frasi[] = sprintf('Per portare %s a giornale si ricalcola il piano, dopo aver stornato gli incassi, le compensazioni e i rimborsi e annullato le emissioni; prima controlla il saldo pregresso di %s: le versioni di prima della 1.8.0 lo sottraevano invece di sommarlo.',
            $una ? 'la quota' : 'quelle quote',
            $chi);

        return implode(' ', $frasi);
    }

    /**
     * I promemoria dei condòmini delle rate date, raggruppati per rata: una lettura sola per emissione. Il legame con la rata sta nel JSON
     * dell'evento, senza indice, e una lettura per rata in un condominio con dodici rate le ripeteva tutte.
     *
     * @param list<int> $rateIds
     * @return \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, Evento>>
     */
    private function promemoriaDelleRate(array $rateIds): \Illuminate\Support\Collection
    {
        if ($rateIds === []) {
            return collect();
        }

        return EventiRataCondomino::delleRate($rateIds)->with('anagrafiche:id')->get()
            ->groupBy(fn (Evento $e) => (int) ($e->meta['context']['rata_id'] ?? 0));
    }

    /**
     * Verifica se gli intestatari delle rate appena emesse hanno crediti
     * disponibili (saldi a credito non consumati o quote strapagate) e
     * costruisce il testo del suggerimento di compensazione da accodare
     * al messaggio flash. Ritorna null se nessuno ha credito.
     */
    private function buildSuggerimentoCrediti(Condominio $condominio, array $rateIds): ?string
    {
        $anagraficheIds = RataQuote::whereIn('rata_id', $rateIds)
            ->whereNotNull('anagrafica_id')
            ->pluck('anagrafica_id')
            ->unique();

        if ($anagraficheIds->isEmpty()) {
            return null;
        }

        $crediti = app(CreditoService::class)->perCondominio($condominio->id, $anagraficheIds->all());

        if ($crediti->isEmpty()) {
            return null;
        }

        // Contano solo quelli il cui credito copre DAVVERO qualcosa: segnalare un credito
        // che non ha niente da compensare manda l'amministratore su una pagina dove non c'è
        // nulla da fare, che è il difetto che questa versione sta chiudendo.
        $compensabili = $crediti->filter(fn($c) => $c['compensabile']['importo_cents'] > 0)->values();

        if ($compensabili->isEmpty()) {
            return null;
        }

        // Con un solo condòmino si può essere precisi: si dice quale rata copre.
        if ($compensabili->count() === 1) {
            $c = $compensabili->first();

            return 'Nota: ' . $c['nome'] . ' ha ' . MoneyHelper::format($c['compensabile']['importo_cents'])
                . ' di credito spendibile subito. ' . $c['compensabile']['frase']
                . ' Lo compensi da "Nuovo incasso".';
        }

        $elenco = $compensabili->take(3)
            ->map(fn($c) => $c['nome'] . ' (' . MoneyHelper::format($c['compensabile']['importo_cents']) . ')')
            ->join(', ');

        if ($compensabili->count() > 3) {
            $elenco .= ' e altri ' . ($compensabili->count() - 3);
        }

        return 'Nota: ' . $compensabili->count() . ' condòmini hanno un credito che copre rate già aperte — '
            . $elenco . '. Li compensi da "Nuovo incasso".';
    }

    /**
     * Le persone con un acconto nella gestione del piano, per le rate scelte (`rate_ids`): una riga per persona, con l'acconto, la data del versamento, quanto
     * chiedono le sue rate e quanto resta dopo lo scalo. La finestra dell'emissione le mostra con la casella già spuntata (decisione 1311).
     */
    public function accontiDaScalare(Request $request, Condominio $condominio, PianoRate $pianoRate)
    {
        abort_unless((int) $pianoRate->condominio_id === (int) $condominio->id, 404);
        $rateIds = array_values(array_filter(array_map('intval', (array) $request->input('rate_ids', []))));

        return response()->json(['persone' => $rateIds === [] ? [] : app(\App\Services\Gestionale\ScaloDegliAcconti::class)->proposte($pianoRate, $rateIds)]);
    }

    /**
     * Annulla l'emissione di una singola rata.
     * Rimuove la scrittura contabile e ripristina lo stato dell'evento utente in "Bozza".
     *
     * @param Request $request
     * @param Condominio $condominio
     * @param PianoRate $pianoRate
     * @param Rata $rata
     * @return \Illuminate\Http\RedirectResponse
     */

    public function destroy(Request $request, Condominio $condominio, PianoRate $pianoRate, Rata $rata)
    {
        // Annullata qui, la rata di un addebito tornerebbe in bozza: e una bozza entra nell'ordine dei versamenti e nei passaggi di proprietà.
        // L'addebito si annulla dall'estratto conto della persona, che lo cancella.
        if (($rifiuto = $pianoRate->rifiutoDegliAddebiti()) !== null) {
            return back()->with($this->flashError($rifiuto));
        }

        // Coda 283: senza un esercizio aperto l'emissione non si annulla, come non si emette. Si dice per primo, prima degli altri motivi
        // (che chiederebbero passi inutili). L'esercizio serve anche al promemoria, che rimanda al piano dentro il **suo** (Coda 646).
        $esercizio = $this->esercizioDelPiano($condominio, $pianoRate);

        if ($esercizio === null) {
            return back()->with($this->flashError('Il condominio non ha un esercizio in corso: l\'emissione non si annulla.'));
        }

        // X01 (1.13.0-beta.2): l'emissione scritta in un anno approvato o bloccato non si annulla; nel terminato sì, fino all'approvazione. Chiuso è ogni
        // stato che non si scrive, anche un `chiuso` rimasto (scettico della tappa 2, B1): prima passava di qui e finiva in «Si è verificato un errore».
        $chiusoAllaScrittura = Esercizio::query()
            ->whereIn('id', ScritturaContabile::query()->whereIn('id', $rata->rateQuote()->whereNotNull('scrittura_contabile_id')->select('scrittura_contabile_id'))
                ->select('esercizio_id'))
            ->whereNotIn('stato', Esercizio::SCRIVIBILI)
            ->first();
        if ($chiusoAllaScrittura !== null) {
            return back()->with($this->flashError("L'emissione è nell'esercizio {$chiusoAllaScrittura->nomeEStato()}: non si annulla."));
        }

        // 1.13.0-beta.3: una rata con una quota che la chiusura dell'esercizio ha portato nel nuovo non si annulla: le sue quote non tornano da
        // emettere. La frase dice che cosa è successo, non «incassi» (`importo_pagato` comprende il riportato).
        $riportata = RataQuote::where('rata_id', $rata->id)->whereNotNull('chiusura_id')->with('chiusura.nuovoEsercizio')->first();
        if ($riportata !== null) {
            return back()->with($this->flashError('Impossibile annullare: una quota di questa rata è stata ' . $riportata->paroleDelRiporto() . ' dalla chiusura dell\'esercizio. '
                . 'Per annullare l\'emissione si annulla prima l\'approvazione dell\'esercizio.'));
        }

        // Decisione 1311: l'acconto scalato dalla rata non è un incasso. Se è l'unica cosa che c'è sulla rata, l'annullamento lo toglie (più sotto, nella
        // transazione) e l'acconto torna alla persona.
        $scaloDegliAcconti = app(\App\Services\Gestionale\ScaloDegliAcconti::class);
        $soloScali = $scaloDegliAcconti->scaliDellaRata($rata) > 0 && $scaloDegliAcconti->soloScali($rata);

        // `≠ 0` e non `> 0`: una quota a credito compensata o rimborsata ha `importo_pagato` negativo (B2, S6).
        $haPagamenti = ! $soloScali && DB::table('rate_quote')
            ->where('rata_id', $rata->id)
            ->where('importo_pagato', '!=', 0)
            ->exists();

        if ($haPagamenti) {
            return back()->with($this->flashError('Impossibile annullare: ci sono già incassi registrati, o crediti già usati o rimborsati su questa rata.'));
        }

        // B2 (S5, D9): se un passaggio di titolarità ha già conguagliato le quote emesse di questo piano
        // (coppia in `saldi` con `subentro_id` sulla stessa gestione, **registrato dopo la generazione**
        // della rata — `rate.data_emissione` è scritta alla generazione, e la decorrenza può essere
        // anteriore: un rogito di dicembre registrato a febbraio conguaglia tutto l'anno), riportare la
        // rata in bozza e rigenerarla farebbe pagare due volte a chi entra — il pro rata del motore E il
        // conguaglio. Si rifiuta e si dice dove guardare (verifica S5, R1).
        // Al grano della coppia (S8-19): dalla R9 ogni gamba porta l'esercizio del piano che l'ha prodotta, quindi
        // con `esercizio_id` noto si guarda solo quello — una gestione riusata su due esercizi non blocca il piano
        // dell'anno prima. Piani senza `esercizio_id` (prima della migrazione 9): come prima, conservativo.
        // Rilievo V7 del giro di verifica della .42 e decisione 42: al grano del piano, non della gestione. Prima una coppia di un
        // altro piano della stessa gestione bloccava l'annullamento anche qui, e una coppia annullata lo sbloccava anche se il
        // passaggio aveva preso questo piano. Contano i passaggi che hanno preso il piano, registrati dopo la generazione della rata.
        // Rilievo V1 del giro, nella prova della strada: l'ora vera dell'emissione è quella della sua scrittura, non un campo della
        // rata (`data_emissione` è l'ora della generazione, `GenerateRateQuotesAction`, e non dice se il passaggio è venuto prima o
        // dopo l'emissione): una rata emessa a chi è entrato dopo il passaggio sembrava emessa prima, e l'annullamento del passaggio, che chiede
        // di annullare quell'emissione, finiva in un giro chiuso. Senza scrittura (dati di prima), la data come prima.
        // Decisione 49 (rilievo T3 del giro sulle correzioni): contano solo i passaggi senza `piani_presi`, registrati prima della
        // .42, per i quali il piano risulta preso proprio grazie a una scrittura entro l'ora del passaggio. Un passaggio della .42
        // tiene fermo il piano finché c'è (decisioni 42 e 43): annullare l'emissione e rifarla dà le stesse quote.
        $aGiornaleDal = DB::table('rate_quote')->join('scritture_contabili', 'scritture_contabili.id', '=', 'rate_quote.scrittura_contabile_id')
            ->where('rate_quote.rata_id', $rata->id)->min('scritture_contabili.created_at');
        $emessaIl = $aGiornaleDal !== null ? \Illuminate\Support\Carbon::parse($aGiornaleDal) : ($rata->data_emissione ?? $rata->created_at);
        $passaggiConguagliati = collect($pianoRate->passaggiCheLoHannoConguagliato())
            ->filter(fn ($s) => ! PianoRate::haIPianiPresi($s) && $s->created_at !== null && $s->created_at->greaterThanOrEqualTo($emessaIl))
            ->values();
        if ($passaggiConguagliati->isNotEmpty()) {
            // Rilievi T4 e W9 del giro sulle correzioni: lo stesso elenco delle altre frasi, con l'unità e senza doppioni delle
            // pertinenze; e l'ordine giusto — annullati i passaggi, prima si annulla l'emissione, poi si registrano di nuovo
            // (registrati prima, riprenderebbero il piano grazie alla scrittura ancora lì).
            $passaggi = PianoRate::senzaPertinenze($passaggiConguagliati);
            $uno = count($passaggi) === 1;

            // Tre capoversi, con i passaggi in elenco e i passi numerati (verifica a video della .42): la modale della pagina del
            // piano li mostra così (`blocchiMessaggio.ts`), e letti in fila erano un blocco.
            return back()->with($this->flashError(
                ($uno ? 'Un passaggio di titolarità registrato dopo l\'emissione ha preso questo piano nel conguaglio:' : 'Più passaggi di titolarità registrati dopo l\'emissione hanno preso questo piano nel conguaglio:')
                . "\n" . self::elencoPuntato(PianoRate::vociDeiPassaggi($passaggi))
                // Rilievo T-A del terzo giro: la ragione vera — una scrittura entro l'ora del passaggio, oppure (dati della .41) la
                // rata segnata «emessa» senza scritture che quel conguaglio ha preso così.
                // Rilievo T1: dopo una rinuncia o un conguaglio annullato, quella parte l'hanno regolata le parti, non il conguaglio.
                . sprintf("\n\n%s da una versione più vecchia: il piano risulta preso grazie %s. Annullare l'emissione lo riaprirebbe al ricalcolo, che rifarebbe per giorni ciò che %s.",
                    $uno ? 'È un passaggio registrato' : 'Sono passaggi registrati',
                    collect($passaggi)->contains(fn ($p) => $pianoRate->presoSoloInParteDa($p))
                        ? ($uno ? 'a una rata segnata «emessa», senza scritture, che quel conguaglio ha preso così' : 'a una rata segnata «emessa», senza scritture, che quei conguagli hanno preso così')
                        : 'alle quote già a giornale',
                    // Revisione della verifica a video: al plurale con più passaggi, e nel caso misto (uno con le parti che hanno
                    // regolato fra loro, uno no) tutti e due.
                    match (true) {
                        ($fuori = collect($passaggi)->filter(fn ($p) => $p->conguaglioRinunciato() || $p->conguaglioAnnullato())->count()) === 0 => $uno ? 'il conguaglio ha già regolato' : 'quei conguagli hanno già regolato',
                        $fuori === count($passaggi) => 'le parti hanno già regolato fra loro',
                        default => 'quei conguagli, o le parti fra loro, hanno già regolato',
                    })
                // Decisioni 43 e 49: solo l'annullamento del passaggio riapre il piano; «annulla il conguaglio» vuol dire che le parti
                // hanno regolato fra loro, e il piano resta fermo. Rilievi T4 e W9: la nuova registrazione dopo l'annullamento
                // dell'emissione, perché registrato prima il passaggio riprenderebbe il piano grazie alla scrittura ancora lì.
                . "\n\nPer annullare l'emissione:\n" . self::passiNumerati($uno ? [
                    'annulla quel passaggio dallo storico della sua unità («Passaggi registrati», dall\'ultimo). Se dopo il passaggio sono state emesse altre rate, l\'annullamento chiede di annullare prima quelle',
                    'annulla l\'emissione',
                    'solo a questo punto registra di nuovo il passaggio',
                ] : [
                    'annulla tutti quei passaggi, ognuno dallo storico della sua unità («Passaggi registrati», dall\'ultimo). Se dopo un passaggio sono state emesse altre rate, l\'annullamento chiede di annullare prima quelle',
                    'annulla l\'emissione',
                    'solo a questo punto registrali di nuovo',
                ])
            ));
        }

        try {
            // Gesto 2 all'indietro: le scritture tolte per sempre (righe 5–6 del contesto) sono nel lotto, mai una riga per riga di giornale.
            RegistroModifiche::durante(GestiDelRegistro::emissioneAnnullata($pianoRate, $rata), function () use ($rata, $condominio, $pianoRate, $request, $esercizio, $soloScali, $scaloDegliAcconti) { 
                
                if ($soloScali) {
                    $scaloDegliAcconti->toglieDallaRata($rata);
                }

                // 1. Sgancio e rimozione Scritture
                $scrittureIds = $rata->rateQuote()->pluck('scrittura_contabile_id')->filter()->unique();
                $rata->rateQuote()->update(['scrittura_contabile_id' => null]);

                if ($scrittureIds->isNotEmpty()) {
                    // Con l'emissione se ne vanno le sue figlie di tipo emissione (1.11.0-beta.49, decisione 76.3): lo storno di un
                    // credito usato prima che la rata andasse a giornale riporta fra i crediti verso condomini la parte restituita
                    // con una scrittura figlia dell'emissione (`StornoIncassoRateAction`), che senza l'emissione non ha ragione
                    // d'essere. Lasciata lì (la chiave `scrittura_padre_id` si azzera da sola), il credito resterebbe a giornale
                    // con la rata di nuovo in bozza. E le figlie che hanno spostato sulla rata il conguaglio di un esercizio chiuso
                    // (1.13.0-beta.3): senza la rata, torna fra i crediti della chiusura.
                    $scrittureIds = $scrittureIds->merge(ScritturaContabile::whereIn('scrittura_padre_id', $scrittureIds)
                        ->whereIn('tipo_movimento', ['emissione_rata', 'chiusura'])->pluck('id'))->unique()->values();
                    ScritturaContabile::whereIn('id', $scrittureIds)->whereNotNull('scrittura_padre_id')->update(['scrittura_padre_id' => null]);
                    // Le cancellazioni in blocco non passano dagli eventi del modello: la guardia si chiede qui (A4).
                    \App\Services\Gestionale\Esercizi\GuardiaDegliEsercizi::controlla(ScritturaContabile::whereIn('id', $scrittureIds)->pluck('esercizio_id'),
                        "l'annullamento dell'emissione");
                    RigaScrittura::whereIn('scrittura_id', $scrittureIds)->delete();
                    ScritturaContabile::whereIn('id', $scrittureIds)->forceDelete();
                }

                // Riportiamo la rata in stato di bozza
                $rata->update(['stato' => 'bozza']);

                $rataId = (int) $rata->id; // Cast sicuro

                // 2. Ripristino Eventi Utente (Query Robusta Applicata)
                $userEvents = Evento::where('tipo', EventoTipo::SCADENZA_RATA_CONDOMINO->value)
                    ->where(function($q) use ($rataId) {
                        $q->where('meta->context->rata_id', $rataId)
                          ->orWhere('meta->context->rata_id', (string) $rataId);
                    })
                    ->get();

                foreach ($userEvents as $evt) {
                    $meta = $evt->meta;
                    $meta['is_emitted'] = false; 
                    $meta['is_published'] = false; 
                    
                    $evt->update([
                        'meta' => $meta,
                        'visibility' => VisibilityStatus::PRIVATE->value 
                    ]);
                }
                
                // La «Verifica incassi» aperta della rata se ne va: la rata non è più chiesta ai condòmini.
                VerificaDegliIncassi::togliQuellaAperta($rataId);

                // 3. Rigenerazione Task Admin tramite Builder
                $dataPromemoria = $rata->data_scadenza->copy()->subDays(7)->setTime(9, 0);
                
                $eventoAdmin = InboxService::createTask(
                    tipo: EventoTipo::EMISSIONE_RATA,
                    title: "Emettere rata {$rata->numero_rata} - {$condominio->nome}",
                    description: "Ricordati di emettere le ricevute per questa rata entro la scadenza. (Riemissione dopo annullamento)",
                    scadenza: $dataPromemoria,
                    createdByUserId: $request->user()->id,
                    condominioId: $condominio->id,
                    context: [
                        'piano_rate_id' => $pianoRate->id,
                        'rata_id'       => $rataId 
                    ],
                    actionUrl: route('admin.gestionale.esercizi.piani-rate.show', [
                        'condominio' => $condominio->id,
                        'esercizio'  => $esercizio->id, 
                        'pianoRate'  => $pianoRate->id
                    ]),
                    extraMeta: [
                        'gestione'          => $pianoRate->gestione->nome ?? 'Gestione',
                        'condominio_nome'   => $condominio->nome,
                        'totale_rata'       => $rata->importo_totale,
                        'anagrafiche_count' => $rata->rateQuote->unique('anagrafica_id')->count(),
                        'scadenza_reale'    => $rata->data_scadenza->toDateString(),
                        'numero_rata'       => $rata->numero_rata,
                        'piano_nome'        => $pianoRate->nome,
                    ]
                );
                
                $eventoAdmin->condomini()->syncWithoutDetaching([$condominio->id]);
                if ($request->user()->anagrafica_id) {
                    $eventoAdmin->anagrafiche()->syncWithoutDetaching([$request->user()->anagrafica_id]);
                }
            });

            InboxService::clearAdminCache();

            return back()->with($this->flashSuccess('Emissione annullata. La rata è tornata in bozza e il promemoria è stato ripristinato.'));

        } catch (\Throwable $e) {
            Log::error("Errore annullamento: " . $e->getMessage());
            return back()->with($this->flashError('Si è verificato un errore durante l\'annullamento.'));
        }
    }

    /**
     * Sblocca la visibilità delle rate emesse in modalità "Silenziosa".
     * Le rende visibili nel portale dei condòmini. Non manda notifiche né email: l'evento della rata ha un solo ascoltatore, che chiude il
     * compito dell'emissione dello studio.
     */
   /*
    * `Esercizio $esercizio` tipizzato (rilievo S1 della Fase 1-bis della 1.11.0-beta.42): senza tipo il genitore del piano
    * nell'indirizzo restava una stringa, e il piano si risolveva senza vincolo — il piano di un altro condominio, sotto il
    * proprio, si pubblicava ai suoi condòmini. Il vincolo è la coppia esercizio > piano.
    */
   public function publishSilent(Request $request, Condominio $condominio, Esercizio $esercizio, PianoRate $pianoRate)
    {
        try {
            $idPiano = (int) $pianoRate->id;

            // 1. Trova gli eventi usando la ricerca robusta per ID Piano
            $hiddenEvents = Evento::where('tipo', EventoTipo::SCADENZA_RATA_CONDOMINO->value)
                ->where(function($q) use ($idPiano) {
                    $q->where('meta->context->piano_rate_id', $idPiano)
                      ->orWhere('meta->context->piano_rate_id', (string) $idPiano);
                })
                ->where('visibility', VisibilityStatus::HIDDEN->value)
                ->get();

            if ($hiddenEvents->isEmpty()) {
                return back()->with($this->flashWarning('Nessuna rata nascosta trovata.'));
            }

            DB::transaction(function () use ($hiddenEvents) {
                $rataIds = [];

                foreach ($hiddenEvents as $evt) {
                    $meta = $evt->meta;
                    $meta['is_published'] = true; 
                    $meta['is_emitted'] = true; // Assicuriamoci che ci sia!
                    
                    // RETE DI SICUREZZA: Controlliamo se nel frattempo l'admin l'ha incassata
                    if (isset($meta['context']['rata_id'])) {
                        $rataId = $meta['context']['rata_id'];
                        $rataIds[] = $rataId;
                        
                        // FIX: Recuperiamo l'ID di Marta (o del condomino a cui appartiene l'evento)
                        $pagante = $evt->anagrafiche->first();

                        if ($pagante) {
                            // Lo stato si calcola come per ogni altro scrittore del promemoria: dalle quote **di questa
                            // persona** su questa rata, con il segno. Un credito puro resta un credito, non si azzera.
                            $eventiRata = app(EventiRataCondomino::class);
                            $quotePersona = RataQuote::with('immobile')->where('rata_id', $rataId)->where('anagrafica_id', $pagante->id)->get();
                            $evt->meta = $meta;
                            // Il bonifico già segnalato dal condòmino resta in verifica (Coda 1158): prima «Pubblica» lo riportava a «da pagare», e il
                            // portale chiedeva di nuovo i € 1.281,75 che lo studio non aveva ancora registrato.
                            $eventiRata->applica($evt, $eventiRata->stato($quotePersona), $pagante, Rata::findOrFail($rataId), preservaSegnalazione: true);
                            $meta = $evt->meta;
                        }
                    }

                    $evt->update([
                        'meta' => $meta,
                        'visibility' => VisibilityStatus::PRIVATE->value 
                    ]);
                }

                // 2. L'evento della rata emessa (una sola volta per rata id): chiude il compito dello studio, non avvisa nessuno
                foreach (array_unique($rataIds) as $rId) {
                    $rata = Rata::find($rId);
                    if ($rata) RataEmessa::dispatch($rata);
                }
            });

            return back()->with($this->flashSuccess(PosizioneDelPortale::accesa((int) $condominio->id)
                ? 'Rate pubblicate! I condòmini ora le vedono.'
                : 'Rate pubblicate! '.self::SOLO_LA_SCADENZA));

        } catch (\Throwable $e) {
            Log::error("Errore sblocco rate: " . $e->getMessage());
            return back()->with($this->flashError('Errore durante la pubblicazione.'));
        }
    }
}