<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Services\Gestionale\Esercizi\AggancioDellaGestione;
use App\Services\Gestionale\Esercizi\CorrezioneDelRiporto;
use App\Services\Gestionale\Esercizi\ScrittureDiChiusura;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RataQuote;
use App\Models\Saldo;
use App\Services\PDF\GruppoCarta;
use App\Services\PDF\PdfService;
use App\Services\Riparto\CompetenzaDelPiano;
use Illuminate\Support\Facades\DB;

/**
 * L'estratto conto di una persona in un condominio, per un esercizio: il libro cronologico in dare e avere con il saldo progressivo al centesimo, le
 * statistiche, e la sua stampa. La pagina dell'estratto conto lo chiede per l'esercizio corrente ({@see \App\Http\Controllers\Gestionale\PianiRate\EstrattoContoAnagraficaController}),
 * il fascicolo per il legale per gli esercizi dei piani delle rate che contiene: per questo l'esercizio è un parametro. Il calcolo è quello che stava nel
 * controller, spostato senza cambiarlo: la stampa della pagina è la stessa (`tests/Feature/Gestionale/EstrattoContoStampaUgualeTest.php`).
 */
final class EstrattoContoDellaPersona
{
    /**
     * I mastri della posizione di condòmino (Code 288 e 317, decisione 153.2): l'estratto conto per persona conta solo le righe su questi
     * conti, una lista che entra. «Crediti verso condomini» porta emissioni, incassi, compensazioni, storni e rimborsi; «Anticipi» l'eccedenza
     * di un incasso senza una quota d'appoggio; «Passate gestioni» il rimborso e la compensazione di un credito riportato.
     *
     * Le altre righe con l'anagrafica della persona sono del ciclo passivo: la regolazione immediata, la fattura e il pagamento scrivono il
     * primo rappresentante del fornitore sul costo, sui debiti verso fornitori e verso l'Erario (`RegistraRegolazioneImmediataAction`,
     * `FatturaPassivaService`, `PagamentoFornitoreService`), e un condòmino che rappresenta un fornitore vedeva le fatture come versamenti e
     * le regolazioni e i pagamenti come addebiti. Le righe già scritte restano come sono: si leggono giuste alla lettura.
     */
    public const MASTRI_DELLA_PERSONA = ['crediti_condomini', 'anticipi_condomini', 'passate_gestioni'];

    /** I saldi della chiusura già in una rata emessa, letti una volta per esercizio e persona nella stessa richiesta ({@see saldiDellaChiusuraInUnaRata()}). */
    private array $nelleRate = [];

    /**
     * La stampa dell'estratto conto della persona nell'esercizio, con la carta «per la persona»: il contenuto del PDF.
     *
     * Con `$conLePartiDelloStudio` falso è la stampa che il condòmino scarica dal portale (decisione 1498): le sole righe a suo nome, senza la nota di
     * chi risponde in solido e senza i versamenti fatti per conto di altri, che portano i nomi di altre persone. Le lettere, il rimborso, le casse e gli
     * accordi di rientro stanno nella pagina dello studio, non in questa stampa. Fuori anche le rate emesse «senza avvisi» e non ancora pubblicate, che nel
     * portale non si vedono (Coda 1218, decisione 1665): contano come non ancora emesse, e un versamento già registrato su di loro resta, con la sua riga
     * «di cui € 427,25 versati su una rata non ancora emessa».
     */
    public function pdf(Condominio $condominio, Esercizio $esercizio, Anagrafica $anagrafica, bool $conLePartiDelloStudio = true): string
    {
        $anagrafica->load(['immobili' => function ($q) use ($condominio) {
            $q->where('condominio_id', $condominio->id);
        }]);

        $rateNascoste = $conLePartiDelloStudio ? [] : EventiRataCondomino::nascosteA((int) $anagrafica->id, (int) $condominio->id);
        [$timeline, $stats, $saldoInizialeCents] = $this->calcolo($condominio, $esercizio, $anagrafica, null, $rateNascoste);

        $data = [
            'condominio'         => $condominio,
            'esercizio'          => $esercizio,
            'anagrafica'         => $anagrafica,
            'timeline'           => $timeline,
            'stats'              => $stats,
            'saldoInizialeCents' => $saldoInizialeCents,
            'solidarieta'        => $conLePartiDelloStudio ? app(\App\Services\Subentro\NotaSolidarieta::class)->per($condominio, $anagrafica) : [],
            'versamentiPerAltri' => $conLePartiDelloStudio ? app(\App\Services\Gestionale\VersamentiPerContoDiAltri::class)->per($condominio, $anagrafica) : [],
        ];

        // La stampa si chiede al contenitore a ogni volta, come la chiedeva il controller (una prova può metterne un'altra al suo posto).
        $mpdf = app(PdfService::class)->generate('pdf.gestionale.estratto_conto_anagrafica', $data + ['gruppo_carta' => GruppoCarta::PER_LA_PERSONA], [
            'orientation' => 'P',
            // 32 come il prospetto degli oneri: con 30 la testata del condominio (il filetto a 30,95 mm) scende sotto il margine, e la prima
            // riga del corpo le finisce sopra.
            'margin_top'  => 32,
        ]);

        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    /**
     * Il giorno in cui l'amministratore ha inserito il movimento, nel suo calendario, come `d/m/Y` (Coda 317, D6).
     *
     * Le scritture nuove portano già `data_registrazione` nel giorno di Roma (`DateHelper::oggiUtente()`, Coda 494); le vecchie la scrivevano
     * con `now()`, in UTC (`config('app.timezone')`), e la colonna è una DATE: tiene il giorno di Greenwich, che fra la mezzanotte e le 01:00
     * o le 02:00 di Roma è ancora ieri, e l'ora non si ricava più. Per quelle vecchie l'ora esatta sta in
     * `created_at`, un timestamp: se il giorno della registrazione è quello di Greenwich dell'inserimento (la scrittura è stata registrata
     * con `now()`), il giorno vero è quello di `created_at` nel fuso dell'amministratore (`config('app.user_timezone')`, lo stesso con cui si
     * controlla la data del movimento: `DateHelper::oggiUtente()`). Una registrazione con un altro giorno (scritta da chi sceglie il giorno,
     * o già nel calendario di Roma) è un fatto della scrittura e si legge com'è.
     */
    private static function giornoDiRegistrazione(\App\Models\Gestionale\ScritturaContabile $scrittura): ?string
    {
        $registrazione = $scrittura->data_registrazione;
        if ($registrazione === null) {
            return null;
        }

        $inserita = $scrittura->created_at;
        if ($inserita !== null && $inserita->format('Y-m-d') === $registrazione->format('Y-m-d')) {
            return $inserita->copy()->setTimezone(config('app.user_timezone', 'Europe/Rome'))->format('d/m/Y');
        }

        return $registrazione->format('d/m/Y');
    }

    /** Il tipo della scrittura che la scrittura della riga storna (la madre della rettifica), come stringa, o null. */
    private static function tipoDelPadre($riga): ?string
    {
        $tipo = $riga->scrittura->padre?->tipo_movimento ?? null;

        return $tipo instanceof \BackedEnum ? $tipo->value : $tipo;
    }

    /** Il tipo della scrittura di una riga, come stringa (`tipo_movimento` è un Backed Enum dalla v1.9.1). */
    private static function tipoDi($riga): ?string
    {
        $tipo = $riga->scrittura->tipo_movimento ?? null;

        return $tipo instanceof \BackedEnum ? $tipo->value : $tipo;
    }

    /**
     * Il saldo iniziale della persona nell'esercizio (DC3, 1.11.0-beta.49, voce P5).
     *
     * Il pregresso che la persona paga sta nelle sue quote (`saldo_usato` del dettaglio del calcolo), anche la parte del saldo
     * dell'unità (art. 63, un saldo senza persona) che il generatore le ha ripartito e che dai suoi saldi non si vede: fino alla
     * beta.48 l'estratto sommava i soli saldi intestati a lei, e il pregresso dell'unità non entrava nell'estratto di chi lo paga.
     * I piani sono quelli dell'esercizio, anche quando l'esercizio si deduce (`esercizio_id` nullo, piani di prima della
     * migrazione 9). A questi si aggiungono i suoi saldi che nessun piano ha assorbito: i pregressi non applicati, le coppie di
     * conguaglio dei passaggi.
     *
     * Senza contare due volte i saldi della 1.7.x e della 1.8.x, che la migrazione del 01/03/2026 ha lasciato con `is_applicato`
     * falso anche se un piano li aveva assorbiti ({@see saldoGiaNelleQuote()}).
     *
     * I saldi di questo esercizio che ha assorbito il piano di un altro esercizio (rilievo K1 della Fase 1-bis): la gestione
     * ordinaria è una sola, riusata ogni anno, e il generatore prende ogni saldo libero della gestione, senza guardare l'esercizio.
     * Il riporto di quel piano sta nel saldo iniziale dell'esercizio dei saldi che ha assorbito, e le sue righe pesano la sola
     * spesa, come per i piani dell'esercizio ({@see pianiDellaPagina()}). Senza, il saldo spariva dall'estratto dell'esercizio di
     * partenza dopo la riapertura di un esercizio chiuso, o con due esercizi aperti come li crea l'importazione.
     */
    private function saldoIniziale(Condominio $condominio, Esercizio $esercizio, Anagrafica $anagrafica): int
    {
        $piani = $this->pianiDellaPagina($condominio, $esercizio, $anagrafica);
        $quote = $this->quoteDeiPiani($piani, $anagrafica);

        $riportoNelleQuote = (int) $quote->sum(function (RataQuote $q) {
            if (! $q->componenti()['dettaglio']) {
                return 0; // senza dettaglio il riporto è dentro l'importo delle righe dell'emissione, che pesano per intero
            }
            $regole = is_string($q->regole_calcolo) ? json_decode($q->regole_calcolo, true) : $q->regole_calcolo;
            $importi = (array) ($regole['importi'] ?? []);

            return (int) (array_key_exists('saldo_usato', $importi) ? $importi['saldo_usato'] : $q->componenti()['riporto']);
        });

        return (int) $this->liberiFra($condominio, $esercizio, $anagrafica, $piani, $quote)->sum('saldo_iniziale') + $riportoNelleQuote;
    }

    /**
     * I saldi della persona in un esercizio che nessun piano rate ha preso (Coda 903): i pregressi non applicati, il riporto di «Approva il …», i conguagli dei
     * passaggi. È la parte «libera» del saldo iniziale di quell'esercizio, senza quelli della 1.7.x e della 1.8.x che un piano ha preso senza scriverlo. La legge
     * anche la scheda del credito ({@see CreditoService::saldiNonInUnPiano()}), così la scheda e il saldo contano le stesse righe.
     *
     * @return \Illuminate\Support\Collection<int, Saldo>
     */
    public function saldiLiberi(Condominio $condominio, Esercizio $esercizio, Anagrafica $anagrafica): \Illuminate\Support\Collection
    {
        $piani = $this->pianiDellaPagina($condominio, $esercizio, $anagrafica);

        return $this->liberiFra($condominio, $esercizio, $anagrafica, $piani, $this->quoteDeiPiani($piani, $anagrafica));
    }

    /**
     * @param \Illuminate\Support\Collection<int, PianoRate> $piani
     * @return \Illuminate\Support\Collection<int, RataQuote>
     */
    private function quoteDeiPiani(\Illuminate\Support\Collection $piani, Anagrafica $anagrafica): \Illuminate\Support\Collection
    {
        return $piani->isEmpty() ? collect() : RataQuote::where('anagrafica_id', $anagrafica->id)
            ->whereHas('rata', fn ($r) => $r->whereIn('piano_rate_id', $piani->pluck('id')))
            ->with('rata:id,piano_rate_id,numero_rata')
            ->get();
    }

    /**
     * @param \Illuminate\Support\Collection<int, PianoRate> $piani
     * @param \Illuminate\Support\Collection<int, RataQuote> $quote
     * @return \Illuminate\Support\Collection<int, Saldo>
     */
    private function liberiFra(Condominio $condominio, Esercizio $esercizio, Anagrafica $anagrafica, \Illuminate\Support\Collection $piani, \Illuminate\Support\Collection $quote): \Illuminate\Support\Collection
    {
        $nate = $piani->isEmpty() ? collect() : \Illuminate\Support\Facades\DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
            ->whereIn('rate.piano_rate_id', $piani->pluck('id'))
            ->groupBy('rate.piano_rate_id')->selectRaw('rate.piano_rate_id, MIN(rate_quote.created_at) as nate')->pluck('nate', 'piano_rate_id');

        return $anagrafica->saldi()
            ->where('condominio_id', $condominio->id)
            ->where('esercizio_id', $esercizio->id)
            ->where('is_applicato', false)
            ->get()
            ->reject(fn (Saldo $saldo) => $this->saldoGiaNelleQuote($saldo, $piani, $nate, $quote, (int) $esercizio->id))
            ->values();
    }

    /**
     * I piani le cui quote, per questa persona, hanno il riporto nel saldo iniziale della pagina e pesano nelle righe la sola spesa:
     * i piani dell'esercizio, anche quando l'esercizio si deduce (`esercizio_id` nullo, piani di prima della migrazione 9), e i
     * piani di un altro esercizio che hanno assorbito saldi di questo esercizio, della persona o della sua unità (rilievo K1).
     * Le righe degli altri piani — quelli degli esercizi prima e dopo, i cui movimenti l'estratto elenca comunque — pesano
     * l'importo contabile intero, riporto compreso, perché il saldo iniziale della pagina quel riporto non lo contiene (rilievo K5).
     *
     * @return \Illuminate\Support\Collection<int, PianoRate>
     */
    private function pianiDellaPagina(Condominio $condominio, Esercizio $esercizio, Anagrafica $anagrafica): \Illuminate\Support\Collection
    {
        $competenza = app(CompetenzaDelPiano::class);
        $piani = PianoRate::where('condominio_id', $condominio->id)
            ->where(fn ($q) => $q->where('esercizio_id', $esercizio->id)->orWhereNull('esercizio_id'))
            ->get()
            ->filter(fn (PianoRate $p) => $p->esercizio_id !== null || (int) $competenza->esercizioDelPiano($p)?->id === (int) $esercizio->id)
            ->values();
        $assorbitori = Saldo::where('condominio_id', $condominio->id)
            ->where('esercizio_id', $esercizio->id)
            ->whereNotNull('piano_rate_id')
            ->whereNotIn('piano_rate_id', $piani->pluck('id')->all())
            ->where(fn ($w) => $w->where('anagrafica_id', $anagrafica->id)->orWhereNull('anagrafica_id'))
            ->distinct()
            ->pluck('piano_rate_id');

        return $assorbitori->isEmpty() ? $piani
            : $piani->merge(PianoRate::where('condominio_id', $condominio->id)->whereIn('id', $assorbitori)->get())->values();
    }

    /**
     * Un saldo con `is_applicato` falso che un piano dell'esercizio ha comunque assorbito (`PianoRate::saldoAssorbito`): i saldi
     * della 1.7.x e della 1.8.x dopo la migrazione del 01/03/2026. Con il dettaglio del calcolo il riporto è nelle quote della
     * persona su quell'unità (`saldo_usato`), e il saldo non si somma una seconda volta; se quelle quote non portano riporto il
     * piano non l'ha assorbito, e conta. Senza il dettaglio (1.7.x) il riporto è dentro l'importo della prima rata della persona
     * sull'unità (la rata zero, o la prima): finché quella rata non è a giornale il saldo conta, dopo pesa la riga dell'emissione.
     *
     * Limite dichiarato: con il metodo «tutte le rate» e i dati della 1.7.x il riporto è sparso su ogni rata, e una volta a
     * giornale la prima l'estratto conta il riporto delle sole rate emesse. Non si indovina la parte di ogni rata.
     *
     * @param \Illuminate\Support\Collection<int, PianoRate> $piani
     * @param \Illuminate\Support\Collection<int|string, string> $nate
     * @param \Illuminate\Support\Collection<int, RataQuote> $quote
     */
    private function saldoGiaNelleQuote(Saldo $saldo, \Illuminate\Support\Collection $piani, \Illuminate\Support\Collection $nate, \Illuminate\Support\Collection $quote, int $esercizioId): bool
    {
        foreach ($piani as $piano) {
            // Un piano prende i saldi della sua gestione (`GenerateSaldiAction`): il saldo di un'altra gestione dello stesso esercizio,
            // ancora libero, non è nelle sue quote anche se è nato prima.
            if (! PianoRate::saldoAssorbito($saldo, (int) $piano->id, $esercizioId, $nate[$piano->id] ?? null)
                || ($saldo->gestione_id !== null && (int) $saldo->gestione_id !== (int) $piano->gestione_id)) {
                continue;
            }
            // Le righe degli addebiti accessori (un sollecito, gli interessi) non portano mai un riporto: con la sola loro il saldo sembrava già nelle quote,
            // e a chi l'arretrato era passato a un erede restava un credito che non esiste (Coda 1262).
            $sue = $quote->filter(fn (RataQuote $q) => (int) $q->rata?->piano_rate_id === (int) $piano->id
                && $q->tipo !== RataQuote::TIPO_ACCESSORIO
                && ($saldo->immobile_id === null || (int) $q->immobile_id === (int) $saldo->immobile_id));
            if ($sue->isEmpty()) {
                continue;
            }
            if ($sue->contains(fn (RataQuote $q) => $q->componenti()['dettaglio'])) {
                if ($sue->sum(fn (RataQuote $q) => $q->componenti()['riporto']) !== 0) {
                    return true;
                }
                continue;
            }
            if ($sue->sortBy(fn (RataQuote $q) => (int) $q->rata?->numero_rata)->first()->scrittura_contabile_id !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * La parte in AVERE di una quota a giornale che l'estratto pesa nelle righe (rilievo K3): la spesa negativa delle entrate
     * dell'anno, quando la quota non ha una sua riga in DARE che la pesi già (`quotaPura`). Zero per ogni altra quota.
     */
    private static function entrateSenzaDare(RataQuote $q): int
    {
        if ((int) $q->importo > 0 || ! $q->componenti()['dettaglio']) {
            return 0;
        }
        ['spesa' => $spesa, 'riporto' => $riporto] = $q->componenti();

        return $spesa < 0 && $riporto <= 0 ? -$spesa : 0;
    }

    /**
     * Le rettifiche del riallineamento dei crediti e i loro storni, riconosciuti dalla struttura (rilievo S1): R è una rettifica
     * figlia di una compensazione (`storno_credito`) la cui causale comincia con il marcatore; il suo storno è una rettifica figlia
     * di una R. Le sole rettifiche figlie di una compensazione sono il suo storno («Storno: …») e la R del riallineamento.
     *
     * @return list<int>
     */
    private function rettificheDelRiallineamento(Condominio $condominio): array
    {
        $r = \App\Models\Gestionale\ScritturaContabile::where('condominio_id', $condominio->id)
            ->where('tipo_movimento', 'rettifica')
            ->where('causale', 'like', RiallineaCreditiService::MARCATORE . '%')
            ->whereHas('padre', fn ($p) => $p->where('tipo_movimento', 'storno_credito'))
            ->pluck('id');
        if ($r->isEmpty()) {
            return [];
        }

        return $r->merge(\App\Models\Gestionale\ScritturaContabile::where('tipo_movimento', 'rettifica')->whereIn('scrittura_padre_id', $r)->pluck('id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Le scritture «Agli eredi» delle successioni della persona, con l'arretrato agli eredi: gli interessi e le spese senza fattura che aveva aperti,
     * passati agli eredi per quota sulla stessa rata ({@see \App\Services\Subentro\AccessoriAgliEredi}). Si riconoscono dal registro del passaggio, e per
     * ognuna la frase dice la successione e a chi è andato quanto: «Passato agli eredi con la successione del 01/09/2026: € 0,59 ad Anna, € 0,59 a Bruno».
     *
     * @return array<int, string> scrittura => frase
     */
    private function scrittureAgliEredi(Condominio $condominio, Anagrafica $anagrafica): array
    {
        $esito = [];
        $successioni = \App\Models\Gestionale\Subentro::where('condominio_id', $condominio->id)->where('anagrafica_uscente_id', $anagrafica->id)
            ->where('tipo_passaggio', 'successione')->orderBy('id')->get();
        foreach ($successioni as $s) {
            $registro = (array) ($s->registro['arretrato']['accessori'] ?? []);
            if ($registro === []) {
                continue;
            }
            $nuove = RataQuote::whereIn('id', collect($registro)->flatMap(fn ($r) => $r['nuove'] ?? [])->all() ?: [0])->with('anagrafica:id,nome')->orderBy('id')->get()->groupBy('scrittura_contabile_id');
            foreach ($registro as $r) {
                $parti = ($nuove[(int) ($r['scrittura_id'] ?? 0)] ?? collect())
                    ->map(fn (RataQuote $q) => MoneyHelper::format((int) $q->importo) . ' ' . \App\Services\Subentro\FrasiObbligati::a($q->anagrafica?->nome ?? '?'))->all();
                $esito[(int) ($r['scrittura_id'] ?? 0)] = sprintf('Passato agli eredi con la successione del %s', $s->dataDellAtto()?->format('d/m/Y') ?? '?')
                    . ($parti !== [] ? ': ' . implode(', ', $parti) : '');
            }
        }

        return $esito;
    }

    /**
     * Costruisce la timeline (ledger) e le statistiche per una anagrafica, nell'esercizio dato.
     * Restituisce [$timeline, $stats, $saldoInizialeCents].
     */
    public function ledger(Condominio $condominio, Esercizio $esercizio, Anagrafica $anagrafica): array
    {
        return $this->calcolo($condominio, $esercizio, $anagrafica, null);
    }

    /**
     * Le righe delle scritture che stanno nel libro della persona: tutti i suoi movimenti nel condominio, escluse le righe di cassa. Fuori anche le
     * rettifiche del riallineamento dei crediti e i loro storni (1.11.0-beta.49, P9): spostano un credito già usato da «Crediti verso condomini» a
     * «Passate gestioni» a nome della persona, e sulla sua posizione pesano zero; lette come righe sarebbero uno storno mai avvenuto («Ripristino
     * credito nel salvadanaio»), con i totali gonfiati. Si riconoscono dalla struttura, come le riconosce lo storno
     * (`StornoIncassoRateAction::famiglia`), non cercando il marcatore dentro la causale (rilievo S1 della Fase 1-bis): la causale di un incasso è la
     * sua descrizione, quella di un rimborso contiene il nome dell'anagrafica, e lo storno la ricopia; con il marcatore nel testo libero spariva lo
     * storno vero. Solo le righe sui mastri della posizione di condòmino (Code 288 e 317): vedi MASTRI_DELLA_PERSONA. Fuori anche le scritture di chiusura
     * (1.13.0-beta.3, tappa 4b): il conguaglio è nel saldo del nuovo esercizio, e nel libro sarebbe una seconda volta.
     */
    private function movimentiDellaPersona(Condominio $condominio, Anagrafica $anagrafica): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $anagrafica->movimenti()
            ->whereHas('scrittura', fn ($q) => $q->where('condominio_id', $condominio->id))
            // Le scritture di chiusura non sono nel libro (il conguaglio è nel saldo del nuovo esercizio), tranne le righe sul conto degli anticipi (Coda 1078):
            // l'acconto che «Nel conguaglio» toglie dalla gestione che finisce, o che «Resta un acconto» porta nell'ordinaria nuova, ha le sue righe qui.
            ->where(fn ($q) => $q->whereHas('scrittura', fn ($s) => $s->whereNull('chiusura_id'))
                ->orWhereHas('contoContabile', fn ($c) => $c->where('ruolo', \App\Services\Gestionale\AccontiDellePersone::RUOLO)))
            ->whereHas('contoContabile', fn ($q) => $q->whereIn('ruolo', self::MASTRI_DELLA_PERSONA))
            ->whereNotIn('scrittura_id', $this->rettificheDelRiallineamento($condominio))
            ->whereNull('cassa_id');
    }

    /**
     * Il calcolo del libro. Senza `$dentro` è quello di sempre ({@see ledger()}): ogni movimento della persona, di qualunque esercizio. Con `$dentro`
     * (esercizio della scrittura => sua posizione) entrano solo i movimenti di quegli esercizi, con i pesi che hanno nel libro di sempre, e quelli
     * degli esercizi prima di `$esercizio` stanno in testa, prima dei suoi: il saldo dopo l'ultimo di loro è l'apertura del blocco ({@see perEsercizi()}).
     * Ogni riga porta allora il suo esercizio (`esercizio_id`), e le rate di un esercizio chiuso hanno lo stato della sua fine ({@see statiAllaFine()}).
     *
     * Con `$rateNascoste` è l'estratto del condòmino: le righe d'emissione di quelle rate non ci sono ({@see pdf()}).
     *
     * @param array<int, int>|null $dentro
     * @param array<int, true> $rateNascoste
     */
    private function calcolo(Condominio $condominio, Esercizio $esercizio, Anagrafica $anagrafica, ?array $dentro, array $rateNascoste = []): array
    {
        // Calcolo Saldo Iniziale (Crediti/Debiti portati dall'anno precedente): vedi saldoIniziale()
        $saldoInizialeCents = $this->saldoIniziale($condominio, $esercizio, $anagrafica);
        // Nell'estratto del condòmino il conguaglio di un passaggio che paga le rate nascoste esce con loro: altrimenti direbbe un credito che non c'è.
        $saldoInizialeCents += (int) array_sum(array_column(array_filter(app(CreditoService::class)->conguaglioSulleNascoste((int) $condominio->id, (int) $anagrafica->id, $rateNascoste),
            fn (array $x) => $x['esercizio_id'] === (int) $esercizio->id), 'importo'));

        // I piani le cui righe pesano la sola spesa, con il riporto nel saldo iniziale (rilievi K1 e K5): vedi pianiDellaPagina().
        $pianiPagina = $this->pianiDellaPagina($condominio, $esercizio, $anagrafica)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $movimenti = $this->movimentiDellaPersona($condominio, $anagrafica)
            ->with(['scrittura.gestione', 'scrittura.padre:id,tipo_movimento,stato,data_competenza', 'rata.pianoRate.gestione', 'immobile', 'contoContabile:id,ruolo'])
            ->orderBy('created_at', 'asc') 
            ->orderBy('id', 'asc')
            ->get()
            ->reject(fn ($riga) => isset($rateNascoste[(int) $riga->rata_id]) && self::tipoDi($riga) === 'emissione_rata')->values();

        // --- STEP 1: PRE-CARICAMENTO QUOTE (singola query per prevenire N+1) ---
        // Anche le righe in AVERE dell'emissione: il credito riportato di una quota a credito (decisione 71), che si riconosce
        // dalla sua quota (più sotto).
        $rataIds = $movimenti
            ->filter(fn($r) => $r->rata && ($r->tipo_riga === 'dare' || self::tipoDi($r) === 'emissione_rata'))
            ->pluck('rata.id')
            ->unique()
            ->values();

        // Più di una quota per (rata, unità) della stessa persona è possibile dalla 1.11.0-beta.34: chi compra da un
        // comproprietario ha la sua quota e quella passata con la vendita (decisione 25). Un `keyBy` ne teneva una sola e
        // la applicava a tutte e due le righe dell'emissione (Fase 1-bis, R3: € 40,00 in meno in un estratto conto).
        $quoteMap = RataQuote::whereIn('rata_id', $rataIds)
            ->where('anagrafica_id', $anagrafica->id)
            ->orderBy('id')
            ->get()
            ->groupBy(fn($q) => $q->rata_id . '_' . $q->immobile_id);
        $quoteUsate = [];

        // --- STEP 2: PRE-ELABORAZIONE QUOTE PURE E SALDI USATI ---
        // Solo per le righe dei piani della pagina (rilievo K5): una riga d'emissione di un altro esercizio pesa l'importo
        // contabile intero, perché il suo riporto non è nel saldo iniziale della pagina.
        $movimenti->each(function ($riga) use ($quoteMap, &$quoteUsate, $pianiPagina) {
            $riga->quotaPura       = $riga->importo;
            $riga->saldoUsato      = 0;
            $riga->totaleRichiesto = $riga->importo;
            $riga->quotaRecord     = null;
            $dellaPagina = $riga->rata && in_array((int) $riga->rata->piano_rate_id, $pianiPagina, true);

            if ($riga->rata && $riga->tipo_riga === 'dare') {
                $key    = $riga->rata->id . '_' . $riga->immobile_id;
                $gruppo = $quoteMap->get($key) ?? collect();
                $tipoMov = $riga->scrittura->tipo_movimento ?? null;
                $tipoMov = $tipoMov instanceof \BackedEnum ? $tipoMov->value : $tipoMov;
                if ($tipoMov === 'emissione_rata' && $gruppo->count() > 1) {
                    // Una riga di emissione in DARE per quota: si abbina la quota di quella scrittura che l'ha scritta, poi
                    // un'altra quota di quella scrittura, poi una qualsiasi non ancora usata, e se non ne restano la prima. Le
                    // altre righe (rettifiche, storni) pesano l'importo contabile e non consumano quote. L'importo della riga è
                    // quello che l'emissione scrive per la quota (`RataQuote::dareDiEmissione`): l'importo di una quota a
                    // debito, la sola spesa di una quota a credito (decisione 71). Abbinata all'importo della quota, la spesa di
                    // una quota a credito finiva sulla sua gemella del pregresso (decisione 25), e pesava zero.
                    $quota = $gruppo->first(fn ($q) => ! isset($quoteUsate[$q->id]) && (int) $q->scrittura_contabile_id === (int) $riga->scrittura_id && $q->dareDiEmissione() === (int) $riga->importo)
                        ?? $gruppo->first(fn ($q) => ! isset($quoteUsate[$q->id]) && (int) $q->scrittura_contabile_id === (int) $riga->scrittura_id)
                        ?? $gruppo->first(fn ($q) => ! isset($quoteUsate[$q->id]))
                        ?? $gruppo->first();
                    $quoteUsate[$quota->id] = true;
                } else {
                    $quota = $gruppo->first();
                }

                if ($quota) {
                    $riga->quotaRecord = $quota;
                }
                if ($quota && $dellaPagina) {
                    $regole = $quota->regole_calcolo;

                    // Decodifica JSON Snapshot per isolare quota reale dal saldo compensato
                    if (!empty($regole)) {
                        $data = (array) $regole;
                        $importi = $data['importi'] ?? [];
                        $riga->saldoUsato      = $importi['saldo_usato'] ?? 0;
                        $riga->quotaPura       = $importi['quota_pura_gestione'] ?? ($riga->importo - $riga->saldoUsato);
                        $riga->totaleRichiesto = $importi['totale_calcolato'] ?? $riga->importo;
                    }
                }
            }
        });

        // Le righe in AVERE dell'emissione (decisione 71): il credito riportato di una quota a credito, la spesa negativa di una quota
        // delle entrate dell'anno (una voce di tipo «entrata», rilievo K3 della Fase 1-bis), e quello che la figlia di un'emissione
        // riporta fra i crediti dopo uno storno (`StornoIncassoRateAction`). La regola: la spesa di una quota pesa una volta sola, il
        // riporto sta nel saldo iniziale.
        // - Il credito riportato di una quota dei piani della pagina è già nel saldo iniziale (`saldo_usato` della quota) e la riga in
        //   DARE della stessa quota lo dice («Scontata da credito pregresso»): la riga non pesa e non si mostra. Era la riga fantasma
        //   «A copertura Rata n.1». Così anche la figlia di uno storno.
        // - Se la quota ha una sua riga in DARE, quella pesa già la spesa (`quotaPura`, anche negativa): le righe in AVERE si scartano.
        //   Se non ce l'ha (spesa negativa e riporto non positivo), resta una sola riga in AVERE, la prima (`righeDiEmissione` scrive
        //   la spesa prima del riporto), e pesa la spesa negativa: è una quota delle entrate dell'anno, non un credito riportato.
        // - Una quota senza il dettaglio del calcolo tiene la sua riga: il riporto non è nel saldo iniziale.
        // - Le righe dei piani di un altro esercizio restano tutte e pesano l'importo contabile intero (rilievo K5): il saldo iniziale
        //   della pagina quel riporto non lo contiene.
        // - La riga in AVERE della scrittura «Agli eredi» di una successione (gli interessi e le spese senza fattura del defunto, divisi fra gli eredi sulla
        //   stessa rata) resta e pesa il suo importo: la quota del defunto non è di quella scrittura, ma il debito è uscito da lui ed è degli eredi.
        $primaAvere = [];
        $agliEredi = $this->scrittureAgliEredi($condominio, $anagrafica);
        $movimenti = $movimenti->reject(function ($riga) use ($quoteMap, $pianiPagina, &$primaAvere, $agliEredi) {
            if ($riga->tipo_riga !== 'avere' || self::tipoDi($riga) !== 'emissione_rata' || ! $riga->rata) {
                return false;
            }
            if (isset($agliEredi[(int) $riga->scrittura_id])) {
                $riga->agliEredi = $agliEredi[(int) $riga->scrittura_id];
                $riga->entrateDellAnno = false;

                return false;
            }
            $chiave = $riga->scrittura_id . '_' . $riga->rata->id . '_' . $riga->immobile_id;
            $prima = ! isset($primaAvere[$chiave]);
            $primaAvere[$chiave] = true;
            $quote = ($quoteMap->get($riga->rata->id . '_' . $riga->immobile_id) ?? collect())
                ->filter(fn ($q) => (int) $q->scrittura_contabile_id === (int) $riga->scrittura_id);
            $entrate = (int) $quote->sum(fn (RataQuote $q) => self::entrateSenzaDare($q));
            $riga->entrateDellAnno = $prima && $entrate > 0;

            if (! in_array((int) $riga->rata->piano_rate_id, $pianiPagina, true)) {
                return false;
            }
            if ($quote->isEmpty()) {
                return true;
            }
            if ($quote->contains(fn (RataQuote $q) => ! $q->componenti()['dettaglio'])) {
                return false;
            }
            if (! $riga->entrateDellAnno) {
                return true;
            }
            $riga->importoNelLedger = $entrate;

            return false;
        })->values();

        // Le quote che una chiusura dell'esercizio ha portato nel nuovo (1.13.0-beta.3): una riga il giorno del riporto, con la stessa correzione delle
        // letture dei debiti. Le scritture di chiusura non sono nel libro: senza la riga l'estratto sommerebbe la rata e il saldo.
        $movimenti = $movimenti->toBase()->concat($this->righeDelRiporto($condominio, $anagrafica));

        // Per esercizi: solo i movimenti degli esercizi chiesti, dopo i pesi (che restano quelli del libro di sempre). L'esercizio di una riga è quello
        // della sua scrittura, non la sua data.
        if ($dentro !== null) {
            $dellaRiga = $this->esercizioDellaRiga($condominio);
            $movimenti = $movimenti->each(fn ($riga) => $riga->esercizioDelLibro = $dellaRiga($riga))
                ->filter(fn ($riga) => $riga->esercizioDelLibro !== null && isset($dentro[$riga->esercizioDelLibro]))->values();
            if (Esercizio::statoChiusoAllaScrittura($esercizio->stato)) {
                $this->statiAllaFine($movimenti, array_keys($dentro));
            }
        }

        // --- STEP 3: L'ORDINE DEL LIBRO ---
        // Coda 317 (decisione 153.6): per data di competenza, la data del fatto, come il registro di contabilità (D6 di `registri_contabili.md`); un incasso
        // del 10/07 inserito il 18/10 sta al 10/07. Nello stesso giorno il dare prima dell'avere, anche fra scritture diverse: il saldo
        // progressivo non scende sotto il vero dentro il giorno. Poi la scrittura, e a parità di riga l'importo decrescente. Lo storno sta
        // alla sua data. Totali e saldo finale non dipendono dall'ordine. Fino alla 1.11.0-beta.58 l'ordine era per scrittura.
        //
        // Fa eccezione lo storno fatto lo stesso giorno della scrittura che annulla: la sua rettifica sta dopo di lei, perché prima di lei
        // annullerebbe un movimento che nell'elenco non c'è ancora (con il dare prima dell'avere, lo storno di un incasso del giorno usciva
        // prima dell'incasso). Si ancora in coda alle righe della scrittura madre (lato 1, la sua scrittura, fase 1); le altre righe hanno la
        // fase 0 e l'ordine di sempre. Tra la madre e la sua rettifica possono esserci le righe in avere del giorno delle scritture inserite
        // prima della madre (una madre con le sole righe in dare, come un rimborso, ha l'ancora al lato avere), mai quelle delle scritture
        // inserite dopo. Una rettifica di una scrittura di un altro giorno resta nel suo giorno, con il dare prima dell'avere.
        $movimenti = $movimenti->sortBy(function ($riga) use ($dentro, $esercizio) {
            // Per esercizi, i movimenti degli esercizi prima stanno in testa: sono l'apertura del blocco.
            $chiave = self::chiaveDelLibro($riga);

            return $dentro === null ? $chiave : [(int) $riga->esercizioDelLibro === (int) $esercizio->id ? 1 : 0, ...$chiave];
        })->values();

        // --- STEP 4: CREAZIONE TIMELINE & CALCOLO SALDI PROGRESSIVI ---
        $runningBalance = $saldoInizialeCents;
        $timeline = $this->righeDelLibro($movimenti, $runningBalance, $dentro !== null);

        return [$timeline, $this->statistiche($condominio, $anagrafica, $timeline, $runningBalance, $saldoInizialeCents, $pianiPagina, $rateNascoste), $saldoInizialeCents];
    }

    /**
     * L'altra gestione di ogni spostamento di acconto «resta acconto» (Coda 1078): per S_out la gestione di S_in, per S_in quella di S_out. Una query sola.
     *
     * @return array<int, string> scrittura => nome della gestione dall'altra parte
     */
    private function gestioniDegliSpostamenti(\Illuminate\Support\Collection $movimenti): array
    {
        $ids = $movimenti->filter(fn ($riga) => self::tipoDi($riga) === 'spostamento_acconto' && $riga->scrittura_id !== null)->pluck('scrittura_id')->unique()->values()->all();
        if ($ids === []) {
            return [];
        }
        $esito = [];
        // Solo S_in: la rettifica dello storno è figlia anche lei, e dava a S_out la sua stessa gestione («nella gestione Facciata dalla gestione Facciata»).
        $legami = DB::table('scritture_contabili as f')->join('gestioni as g', 'g.id', '=', 'f.gestione_id')->whereIn('f.scrittura_padre_id', $ids)->whereNull('f.deleted_at')
            ->where('f.tipo_movimento', 'spostamento_acconto')
            ->get(['f.id', 'f.scrittura_padre_id', 'g.nome']);
        foreach ($legami as $l) {
            $esito[(int) $l->scrittura_padre_id] = (string) $l->nome;
        }
        $figli = DB::table('scritture_contabili as f')->join('scritture_contabili as p', 'p.id', '=', 'f.scrittura_padre_id')->join('gestioni as g', 'g.id', '=', 'p.gestione_id')
            ->whereIn('f.id', $ids)->get(['f.id', 'g.nome']);
        foreach ($figli as $l) {
            $esito[(int) $l->id] = (string) $l->nome;
        }

        return $esito;
    }

    /**
     * Lo stato della rata di un esercizio chiuso è quello che aveva alla sua fine, come le sue cifre: dei versamenti sulla quota contano quelli scritti
     * negli esercizi fino a lui, con la regola di `RataQuote::ricalcolaStato()`. Una quota senza movimenti scritti dopo tiene lo stato di oggi.
     *
     * @param list<int> $finoA gli esercizi fino a quello letto
     */
    private function statiAllaFine(\Illuminate\Support\Collection $movimenti, array $finoA): void
    {
        $righe = $movimenti->filter(fn ($riga) => $riga->tipo_riga === 'dare' && $riga->quotaRecord !== null);
        if ($righe->isEmpty()) {
            return;
        }
        $versatiDopo = DB::table('quota_scrittura')
            ->join('scritture_contabili', 'scritture_contabili.id', '=', 'quota_scrittura.scrittura_contabile_id')
            ->whereIn('quota_scrittura.rate_quota_id', $righe->map(fn ($riga) => (int) $riga->quotaRecord->id)->unique()->values()->all())
            ->whereNull('scritture_contabili.deleted_at')
            ->whereNotIn('scritture_contabili.esercizio_id', $finoA)
            ->groupBy('quota_scrittura.rate_quota_id')
            ->selectRaw('quota_scrittura.rate_quota_id as quota, SUM(quota_scrittura.importo_pagato) as versato')
            ->pluck('versato', 'quota');

        foreach ($righe as $riga) {
            $quota = $riga->quotaRecord;
            $dopo = (int) ($versatiDopo[$quota->id] ?? 0);
            if ($dopo === 0 || $quota->stato === 'annullata') {
                continue;
            }
            // Il versato davvero: ciò che una chiusura dell'esercizio ha portato nel nuovo non è mai arrivato sulla quota (1.13.0-beta.3).
            $allora = $quota->versato() - $dopo;
            $riga->statoAllaFine = match (true) {
                // Una quota a credito non ancora toccata aveva il suo stato di nascita.
                $allora === 0 && (int) $quota->importo <= 0 => 'credito',
                $allora >= (int) $quota->importo => 'pagata',
                $allora > 0 => 'parzialmente_pagata',
                default => 'da_pagare',
            };
        }
    }

    /**
     * Le righe del riporto nel libro della persona (1.13.0-beta.3, decisione 1183): per ogni rata portata nel nuovo esercizio, il giorno del riporto, la
     * correzione di {@see CorrezioneDelRiporto} (− ciò che è passato nel saldo; + l'importo di una rata mai emessa, che compensa il suo acconto sul
     * giornale). Sono righe del libro come le altre, ma non vengono dal giornale: la riga ha la forma delle sue, e sta nell'esercizio nuovo.
     * Le scritture di chiusura non le sostituiscono: nel libro della persona non ci sono ({@see movimentiDellaPersona()}).
     *
     * @return list<object>
     */
    private function righeDelRiporto(Condominio $condominio, Anagrafica $anagrafica): array
    {
        $quote = (new CorrezioneDelRiporto)->quote((int) $condominio->id, DateHelper::oggiUtente(), [(int) $anagrafica->id]);
        if ($quote->isEmpty()) {
            return [];
        }
        $chiusure = ChiusuraEsercizio::whereIn('id', $quote->pluck('chiusura_id')->unique()->all())->with('nuovoEsercizio')->get()->keyBy('id');
        $rate = \App\Models\Gestionale\Rata::whereIn('id', $quote->pluck('rata_id')->unique()->all())->with('pianoRate.gestione')->get()->keyBy('id');
        $unita = \App\Models\Immobile::whereIn('id', $quote->pluck('immobile_id')->filter()->unique()->all())->get()->keyBy('id');

        $righe = [];
        foreach ($quote->groupBy(fn ($q) => $q->chiusura_id . '|' . $q->chiave . '|' . $q->riportata_il) as $gruppo) {
            $q = $gruppo->first();
            $centesimi = (int) $gruppo->sum('correzione');
            $rata = $rate->get($q->rata_id);
            $nuovo = $chiusure->get($q->chiusura_id)?->nuovoEsercizioDella((int) $q->quota_id);
            if ($centesimi === 0 || $rata === null || $nuovo === null) {
                continue;
            }
            $anno = AggancioDellaGestione::anni($nuovo);
            $causale = sprintf('Rata %s, riportata nel %s: %s%s', $rata->numero_rata ?? '', $anno, $centesimi < 0 ? '−' : '+', MoneyHelper::format(abs($centesimi)));
            $righe[] = (object) [
                'id' => 'riporto-' . $q->chiusura_id . '-' . $q->rata_id . '-' . ($q->immobile_id ?? 0),
                'tipo_riga' => $centesimi > 0 ? 'dare' : 'avere', 'importo' => abs($centesimi), 'rata' => $rata, 'immobile' => $q->immobile_id === null ? null : $unita->get($q->immobile_id),
                'scrittura_id' => null, 'note' => null, 'delRiporto' => true, 'esercizioDelRiporto' => $chiusure->get($q->chiusura_id)?->esercizio_id,
                'quotaPura' => abs($centesimi), 'saldoUsato' => 0, 'totaleRichiesto' => abs($centesimi), 'quotaRecord' => null, 'importoNelLedger' => null,
                'scrittura' => (object) [
                    'id' => null, 'tipo_movimento' => 'riporto_chiusura', 'stato' => 'registrata', 'causale' => $causale, 'numero_protocollo' => null, 'padre' => null,
                    'gestione' => $rata->pianoRate?->gestione, 'esercizio_id' => (int) $nuovo->id, 'data_registrazione' => null, 'created_at' => null,
                    'data_competenza' => \Carbon\Carbon::parse($q->riportata_il),
                ],
            ];
        }

        return $righe;
    }

    /** La chiave dell'ordine del libro di una riga (vedi «STEP 3» in {@see calcolo()}). */
    private static function chiaveDelLibro($riga): array
    {
            $ordineRiga = $riga->tipo_riga === 'dare' ? 0 : 1;
            $giorno = $riga->scrittura->data_competenza?->format('Y-m-d') ?? '';
            $tipo = self::tipoDi($riga);
            $padre = $tipo === 'rettifica' ? $riga->scrittura->padre : null;
            // L'importo con cui la riga entra nel saldo progressivo: la quota pura per l'emissione, l'importo della scrittura per lo storno
            // (la rettifica in dare di un incasso ha la quota pura della rata, uguale per tutte le righe, e non le ordinerebbe).
            $peso = $riga->tipo_riga === 'dare' && in_array($tipo, ['rettifica', 'storno_credito', 'rimborso_condomino', 'spostamento_acconto'], true) ? $riga->importo : $riga->quotaPura;

            if ($padre !== null && $padre->data_competenza?->format('Y-m-d') === $giorno) {
                return [$giorno, 1, (int) $padre->id, 1, $ordineRiga, (int) $riga->scrittura_id, -abs($peso)];
            }

            return [$giorno, $ordineRiga, (int) $riga->scrittura_id, 0, $ordineRiga, (int) $riga->scrittura_id, -abs($peso)];
    }

    /**
     * Le righe del libro con il saldo progressivo, da `$runningBalance` (che alla fine è il saldo dopo l'ultima riga). Con `$conEsercizio` ogni riga
     * porta il suo esercizio.
     */
    private function righeDelLibro(\Illuminate\Support\Collection $movimenti, int &$runningBalance, bool $conEsercizio): \Illuminate\Support\Collection
    {
        // Un addebito a una persona sola si chiama con la sua causale: «Rata n.1» si confonderebbe con la rata 1 del preventivo.
        $addebiti = \App\Models\Gestionale\PianoRate::causaliDegliAddebiti($movimenti->map(fn ($riga) => $riga->rata?->id));
        // B9 (1.13.0-beta.2): le scritture stornate, anche quelle che restano «registrata» in un anno approvato o bloccato (decisione 1081), per
        // l'etichetta e per «stornabile». I totali leggono ancora lo stato: in quell'anno l'originale conta, e la rettifica conta nell'in corso.
        $stornate = \App\Actions\Gestionale\Movimenti\StornoIncassoRateAction::stornateFra($movimenti->pluck('scrittura_id'));
        $altreGestioni = $this->gestioniDegliSpostamenti($movimenti);
        return $movimenti->map(function ($riga) use (&$runningBalance, $addebiti, $conEsercizio, $stornate, $altreGestioni) {
            
            $importoContabile = $riga->importoNelLedger ?? $riga->importo;
            $quotaPura        = $riga->quotaPura;
            $saldoUsato       = $riga->saldoUsato;
            $totaleRichiesto  = $riga->totaleRichiesto;
            $quota            = $riga->quotaRecord;
            
            $waterfallStart = $runningBalance;
            $tipoMovimento = $riga->scrittura->tipo_movimento ?? 'generico';
            // ⚠️ `tipo_movimento` è un Backed Enum dalla v1.9.1: confrontarlo con `=== 'rettifica'` era sempre
            // falso, e i rami «storno incasso» e «prelievo dal salvadanaio» qui sotto non si accendevano mai —
            // la rettifica in DARE pesava la quota pura invece dell'importo stornato, senza etichetta né icona.
            // Trovato costruendo il ramo del rimborso (1.11.0-beta.31, B2 S6): si confronta il valore.
            if ($tipoMovimento instanceof \BackedEnum) {
                $tipoMovimento = $tipoMovimento->value;
            }
            
            // CALCOLO DARE E AVERE PROGRESSIVI (Motore Partita Doppia)
            if ($riga->tipo_riga === 'dare') {
                
                // Le rettifiche (storni) e gli utilizzi credito (salvadanaio) in Dare 
                // re-incrementano fisicamente il debito globale.
                // Il rimborso del credito (B2, S6) pesa l'importo contabile, come la rettifica: con `quotaPura`
                // la quota a credito della rata zero vale 0, e il saldo resterebbe «a credito» dopo il bonifico.
                if ($tipoMovimento === 'rettifica' || $tipoMovimento === 'storno_credito' || $tipoMovimento === 'rimborso_condomino' || $tipoMovimento === 'spostamento_acconto') {
                    $importoDaSommare = $importoContabile;
                } else {
                    // Emissione standard (ignora i crediti figurativi)
                    $importoDaSommare = $quotaPura;
                }

                $runningBalance += $importoDaSommare;
                $dare  = $importoDaSommare; 
                $avere = 0;

            } else {
                // Gli incassi in contanti, compensazioni e i rimborsi abbattono il debito.
                $runningBalance -= $importoContabile;
                $dare  = 0; 
                $avere = $importoContabile;
            }
            
            $waterfallEnd = $runningBalance;

            // ASSEGNAZIONE ICONE VISIVE
            $icona = 'file'; 
            if ($tipoMovimento === 'emissione_rata') $icona = 'bill';
            if ($tipoMovimento === 'incasso_rata')   $icona = 'payment';
            if ($tipoMovimento === 'saldo_iniziale') $icona = 'landmark';
            // Lo storno (rettifica) e il prelievo dal salvadanaio (storno_credito) sono due fatti diversi: il primo
            // annulla, il secondo compensa. Fino alla beta.31 finivano nella stessa icona — e l'importo del prelievo
            // compariva barrato come fosse annullato (verifica S6, R18).
            if ($tipoMovimento === 'rettifica') $icona = 'rotate-ccw';
            if ($tipoMovimento === 'storno_credito') $icona = 'coins';
            if ($tipoMovimento === 'rimborso_condomino') $icona = 'banknote';
            if ($tipoMovimento === 'spostamento_acconto') $icona = 'coins';
            
            $dettagli  = [];
            $breakdown = null;

            // L'acconto (decisione 1311, Coda 1042): una riga sul conto «Anticipi da condomini» senza rata. L'incasso la scrive in AVERE, lo scalo sulla rata in DARE.
            // Dalla Coda 1078 la scrivono anche il rimborso dell'acconto (DARE), lo spostamento (DARE in A, AVERE in B), la chiusura dell'esercizio e i loro storni:
            // nessuna di queste è «Acconto scalato dalla rata».
            $sulGliAnticipi = ! $riga->rata && (($riga->contoContabile ?? null)?->ruolo === \App\Services\Gestionale\AccontiDellePersone::RUOLO);
            if ($sulGliAnticipi) {
                $icona = $riga->tipo_riga === 'avere' ? 'payment' : 'coins';
                $gestioneDelloAcconto = \App\Services\Subentro\FrasiObbligati::gestione($riga->scrittura->gestione?->nome);
                $nomeGestione = (string) $riga->scrittura->gestione?->nome;
                $padreTipo = $riga->scrittura->padre?->tipo_movimento instanceof \BackedEnum ? $riga->scrittura->padre->tipo_movimento->value : ($riga->scrittura->padre?->tipo_movimento ?? null);
                $stornata = isset($stornate[(int) $riga->scrittura_id]);
                if ($tipoMovimento === 'rimborso_condomino') {
                    $icona = 'banknote';
                    $dettagli[] = ['type' => 'info', 'text' => 'Rimborso dell\'acconto della ' . \App\Services\Subentro\FrasiObbligati::gestione($nomeGestione) . ($stornata ? ' (stornato)' : ''), 'status' => null];
                } elseif ($tipoMovimento === 'spostamento_acconto') {
                    $icona = 'coins';
                    $altra = $altreGestioni[(int) $riga->scrittura_id] ?? null;
                    $dettagli[] = $riga->scrittura->padre === null
                        ? ['type' => 'info', 'text' => $altra === null
                            ? 'Acconto spostato dalla ' . \App\Services\Subentro\FrasiObbligati::gestione($nomeGestione) . ' a pagare le rate di un\'altra gestione' . ($stornata ? ' (stornato)' : '')
                            : 'Acconto spostato nella ' . \App\Services\Subentro\FrasiObbligati::gestione($altra) . ' dalla ' . \App\Services\Subentro\FrasiObbligati::gestione($nomeGestione) . ($stornata ? ' (stornato)' : ''), 'status' => null]
                        : ['type' => 'info', 'text' => 'Acconto spostato dalla ' . ($altra === null ? 'altra gestione' : \App\Services\Subentro\FrasiObbligati::gestione($altra)) . ' nella ' . \App\Services\Subentro\FrasiObbligati::gestione($nomeGestione) . ($stornata ? ' (stornato)' : ''), 'status' => null];
                } elseif ($tipoMovimento === 'chiusura') {
                    $icona = 'landmark';
                    $dettagli[] = ['type' => 'info', 'text' => $riga->tipo_riga === 'avere' ? 'Acconto portato con la chiusura dell\'esercizio' : 'Acconto portato fuori dalla ' . $nomeGestione . ' con la chiusura dell\'esercizio', 'status' => null];
                } elseif ($tipoMovimento === 'rettifica' && $padreTipo === 'rimborso_condomino') {
                    $dettagli[] = ['type' => 'rata', 'text' => 'Storno del rimborso: l\'acconto torna disponibile', 'status' => 'stornata'];
                } elseif ($tipoMovimento === 'rettifica' && $padreTipo === 'spostamento_acconto') {
                    $dettagli[] = ['type' => 'rata', 'text' => $riga->tipo_riga === 'avere' ? 'Storno dello spostamento: l\'acconto torna nella ' . \App\Services\Subentro\FrasiObbligati::gestione($nomeGestione) : 'Storno dello spostamento: l\'acconto lascia la ' . \App\Services\Subentro\FrasiObbligati::gestione($nomeGestione), 'status' => 'stornata'];
                } else {
                    $dettagli[] = $riga->tipo_riga === 'avere'
                        ? ['type' => 'rata', 'text' => ($riga->anagrafica_id !== null && $riga->scrittura->gestione_id !== null
                                && app(\App\Services\Gestionale\AccontiDellePersone::class)->senzaQuote((int) $riga->scrittura->condominio_id, (int) $riga->anagrafica_id, (int) $riga->scrittura->gestione_id)
                                ? 'Acconto nella ' . $gestioneDelloAcconto . ', dove non ha quote'
                                : 'Acconto da scalare dalle rate della ' . $gestioneDelloAcconto),
                            'status' => $stornata ? 'stornata' : 'acconto']
                        : ['type' => 'info', 'text' => 'Acconto scalato dalla rata', 'status' => null];
                }
            } elseif ($riga->rata && $tipoMovimento === 'riporto_chiusura') {
                // La riga del riporto (1.13.0-beta.3): la causale dice già la rata, l'anno e la cifra. Non è un incasso: sta fuori dal «versato».
                $icona = 'landmark';
                $dettagli[] = ['type' => 'rata', 'text' => 'Parte della rata portata nel saldo del nuovo esercizio', 'status' => 'riportata'];
            } elseif ($riga->rata) {
    
                $labelBase = isset($addebiti[(int) $riga->rata->id]) ? \App\Models\Gestionale\PianoRate::nomeDellAddebito($addebiti[(int) $riga->rata->id])
                    : "Rata" . ($riga->rata->numero_rata ? " n.{$riga->rata->numero_rata}" : "");
                if ($riga->rata->data_scadenza) {
                    $labelBase .= " (Scad. " . $riga->rata->data_scadenza->format('d/m/Y') . ")";
                }

                // GESTIONE DESCRIZIONI E BREAKDOWN DELLE SINGOLE VOCI
                if ($riga->tipo_riga === 'dare') {
                    
                    // CASO A: È UNO STORNO O ANNULLAMENTO IN DARE (Ripristino Debito)
                    if ($tipoMovimento === 'rettifica') {
                        $dettagli[] = [
                            'type'   => 'rata',
                            // Lo storno dello spostamento di un acconto non storna un incasso (Coda 1078).
                            'text'   => (self::tipoDelPadre($riga) === 'spostamento_acconto' ? 'Storno dello spostamento su ' : 'Storno incasso su ') . $labelBase,
                            'status' => 'stornata' // Badge grigio visivo
                        ];
                        $breakdown = [
                            'type'             => 'storno',
                            'start'            => MoneyHelper::fromCents($waterfallStart),
                            'cost'             => MoneyHelper::fromCents($importoContabile), 
                            'end'              => MoneyHelper::fromCents($waterfallEnd),
                            'immobile'         => $riga->immobile ? $riga->immobile->interno : 'Generico'
                        ];
                    }
                    // CASO B-bis: RIMBORSO DEL CREDITO (B2, S6) — denaro uscito dalla cassa a chi aveva il credito
                    elseif ($tipoMovimento === 'rimborso_condomino') {
                        $dettagli[] = [
                            'type'   => 'info',
                            'text'   => 'Rimborso del credito' . (isset($stornate[(int) $riga->scrittura_id]) ? ' (stornato)' : '') . ' — ' . $labelBase,
                            'status' => null,
                        ];
                        $breakdown = [
                            'type'             => 'rimborso',
                            'start'            => MoneyHelper::fromCents($waterfallStart),
                            'cost'             => MoneyHelper::fromCents($importoContabile),
                            'end'              => MoneyHelper::fromCents($waterfallEnd),
                            'immobile'         => $riga->immobile ? $riga->immobile->interno : 'Generico'
                        ];
                    }
                    // CASO B: PRELIEVO DAL SALVADANAIO
                    elseif ($tipoMovimento === 'storno_credito') {
                        $dettagli[] = [
                            'type'   => 'info',
                            'text'   => "Prelievo da salvadanaio per compensazione",
                            'status' => null
                        ];
                        $breakdown = [
                            'type'             => 'compensazione', 
                            'start'            => MoneyHelper::fromCents($waterfallStart),
                            'cost'             => MoneyHelper::fromCents($importoContabile), 
                            'end'              => MoneyHelper::fromCents($waterfallEnd),
                            'immobile'         => 'Generico'
                        ];
                    }
                    // CASO C: EMISSIONE STANDARD
                    else {
                        $statoRata = $riga->statoAllaFine ?? ($quota ? $quota->stato : ($waterfallEnd <= 0 ? 'credito' : 'da_pagare'));
                        // Una quota portata nel nuovo esercizio non si dice «pagata»: il suo residuo è nel saldo del 2027 (1.13.0-beta.3).
                        if ($statoRata === 'pagata' && $quota && $quota->riportata()) {
                            $statoRata = 'riportata';
                        }
                        
                        if ($saldoUsato > 0) {
                            $labelBase .= " + Recupero debito";
                        } elseif ($saldoUsato < 0) {
                            $labelBase .= " (Sconto da credito)";
                        }

                        $dettagli[] = [
                            'type'   => 'rata',
                            'text'   => $labelBase,
                            'status' => $statoRata 
                        ];

                        if ($saldoUsato != 0) {
                            if ($saldoUsato > 0) {
                                $dettagli[] = ['type' => 'info', 'text' => "Include recupero debito pregresso: " . MoneyHelper::format($saldoUsato), 'status' => null];
                                $dettagli[] = ['type' => 'info', 'text' => "Totale richiesto per questa rata: " . MoneyHelper::format($totaleRichiesto), 'status' => null];
                            } else {
                                $dettagli[] = ['type' => 'info', 'text' => "Scontata da credito pregresso: " . MoneyHelper::format(abs($saldoUsato)), 'status' => null];
                                $dettagli[] = ['type' => 'info', 'text' => "Valore originale della spesa: " . MoneyHelper::format($quotaPura), 'status' => null];
                            }
                        }

                        $breakdown = [
                            'type'             => 'emissione',
                            'start'            => MoneyHelper::fromCents($waterfallStart),
                            'cost'             => MoneyHelper::fromCents($quotaPura),
                            'totale_richiesto' => MoneyHelper::fromCents($totaleRichiesto),
                            'saldo_usato'      => $saldoUsato != 0 ? MoneyHelper::fromCents($saldoUsato) : null,
                            'end'              => MoneyHelper::fromCents($waterfallEnd),
                            'immobile'         => $riga->immobile ? $riga->immobile->interno : 'Generico'
                        ];
                    }

                } else {
                    // CASO D: AVERE (Incassi, Compensazioni, e RESTITUZIONE CREDITI DA STORNI)
                    
                    if ($tipoMovimento === 'rettifica') {
                        // FIX CHIRURGICO: Identifica le scritture in AVERE generate da uno Storno.
                        // B2, S6: se lo storno è di un rimborso, lo si dice — il credito torna sulla quota.
                        $padreRimborso = ($riga->scrittura->padre?->tipo_movimento?->value ?? null) === 'rimborso_condomino';
                        $dettagli[] = [
                            'type'   => 'rata',
                            'text'   => $padreRimborso ? "Storno del rimborso: il credito torna disponibile" : "Ripristino credito nel salvadanaio",
                            'status' => 'stornata' 
                        ];
                    } elseif ($tipoMovimento === 'storno_credito') {
                        $dettagli[] = [
                            'type'   => 'rata',
                            // Lo scalo di un acconto non è figlio di un incasso: è la compensazione che l'emissione scrive per la persona (Coda 1042).
                            'text'   => ($riga->scrittura->padre === null ? "Acconto scalato su " : "Pagamento tramite credito su ") . $labelBase,
                            // Decisione 75.5 (1.11.0-beta.49): la compensazione stornata resta nell'elenco, con il bollino, ma non nei totali.
                            'status' => isset($stornate[(int) $riga->scrittura_id]) ? 'stornata' : null
                        ];
                    } elseif ($tipoMovimento === 'spostamento_acconto') {
                        // Il pagamento di una rata con l'acconto spostato da un'altra gestione (Coda 1078): non è un incasso né uno scalo dell'emissione.
                        $dettagli[] = [
                            'type'   => 'rata',
                            'text'   => 'Acconto spostato dalla ' . \App\Services\Subentro\FrasiObbligati::gestione((string) $riga->scrittura->gestione?->nome) . ' sulla rata n. ' . $riga->rata->numero_rata
                                . ($riga->rata->data_scadenza ? ' (Scad. ' . $riga->rata->data_scadenza->format('d/m/Y') . ')' : ''),
                            'status' => $stornate[(int) $riga->scrittura_id] ?? false ? 'stornata' : null,
                        ];
                    } elseif ($tipoMovimento === 'emissione_rata' && isset($riga->agliEredi)) {
                        // Il debito del defunto passato agli eredi con la successione: a chi è andato, e quanto.
                        $dettagli[] = [
                            'type'   => 'rata',
                            'text'   => $riga->agliEredi . ' — ' . $labelBase,
                            'status' => null
                        ];
                    } elseif ($tipoMovimento === 'emissione_rata') {
                        // Arriva qui la riga in AVERE di una quota delle entrate dell'anno (rilievo K3), il credito riportato di una
                        // quota senza il dettaglio del calcolo, o una riga di un piano di un altro esercizio (vedi sopra).
                        $dettagli[] = [
                            'type'   => 'rata',
                            'text'   => ($riga->entrateDellAnno ? "Quota delle entrate dell'anno su " : "Credito riportato da esercizi precedenti su ") . $labelBase,
                            'status' => null
                        ];
                    } else {
                        $dettagli[] = [
                            'type'   => 'rata',
                            'text'   => "A copertura " . $labelBase,
                            // Decisione 75.5 (1.11.0-beta.49): l'incasso stornato resta nell'elenco, con il bollino, ma non nei totali.
                            'status' => isset($stornate[(int) $riga->scrittura_id]) ? 'stornata' : null
                        ];
                    }

                    $breakdown = [
                        'type'     => 'incasso',
                        'start'    => MoneyHelper::fromCents($waterfallStart),
                        'cost'     => MoneyHelper::fromCents($importoContabile),
                        'end'      => MoneyHelper::fromCents($waterfallEnd),
                        'immobile' => $riga->immobile ? $riga->immobile->interno : 'Generico'
                    ];
                }
            }

            if ($riga->immobile) {
                $dettagli[] = [
                    'type'   => 'immobile',
                    'text'   => $riga->immobile->nome . ($riga->immobile->interno ? " (Int. {$riga->immobile->interno})" : ""),
                    'status' => null
                ];
            }

            // Coda 317: la data della riga è la data di competenza, in pagina e nel PDF. La data di registrazione (il giorno in cui il movimento
            // è stato inserito) va all'amministratore e solo quando è diversa (D6): la pagina la mostra, il PDF che si consegna alla persona no.
            $dataCompetenza = $riga->scrittura->data_competenza?->format('d/m/Y');
            $dataRegistrazione = ($riga->delRiporto ?? false) ? null : self::giornoDiRegistrazione($riga->scrittura);

            return ($conEsercizio ? ['esercizio_id' => (int) $riga->esercizioDelLibro] : []) + [
                'id'          => $riga->id,
                'data'        => $dataCompetenza ?? '-',
                'data_registrazione' => $dataRegistrazione !== null && $dataRegistrazione !== $dataCompetenza ? $dataRegistrazione : null,
                'protocollo'  => $riga->scrittura->numero_protocollo,
                'descrizione' => $riga->scrittura->causale ?: 'Movimento Contabile',
                // La gestione della rata della riga, poi l'intestazione della scrittura: un incasso su due gestioni è intestato a una, e le sue righe dicono
                // ognuna la propria.
                'gestione'    => $riga->rata?->pianoRate?->gestione?->nome ?? $riga->scrittura->gestione?->nome,
                'dettagli'    => $dettagli, 
                // L'incasso scrive «Incasso rata n.N» anche per un addebito: si rilegge con la causale, anche per gli incassi già scritti.
                'note'        => $riga->rata !== null && isset($addebiti[(int) $riga->rata->id]) && is_string($riga->note)
                    ? (string) preg_replace_callback('/^Incasso rata n\.\d*/u', fn () => 'Incasso: ' . $addebiti[(int) $riga->rata->id], $riga->note) : $riga->note,
                'tipo_icona'  => $icona, 
                'dare'        => $dare, 
                'avere'       => $avere,
                'saldo'       => $waterfallEnd, 
                'breakdown'   => $breakdown,
                // B2, S6: il rimborso si storna dalla sua riga (stessa strada degli incassi).
                'scrittura_id'    => $riga->scrittura_id,
                'tipo_movimento'  => $tipoMovimento,
                'stato_scrittura' => $riga->scrittura->stato,
                // Il rimborso e lo spostamento dell'acconto (Coda 1078) si stornano dalla loro riga: per lo spostamento da quella sul conto degli anticipi
                // in DARE, una sola per scrittura (S_out se sono due: S_in da sola non si storna).
                'stornabile'      => (($tipoMovimento === 'rimborso_condomino')
                        || ($tipoMovimento === 'spostamento_acconto' && $riga->scrittura->padre === null && $riga->tipo_riga === 'dare' && ! $riga->rata))
                    && ! isset($stornate[(int) $riga->scrittura_id]),
                // Che cosa storna il pulsante della riga, per l'etichetta e la conferma (Coda 1078): lo spostamento dell'acconto, il rimborso dell'acconto
                // (la riga sul conto degli anticipi) o il rimborso del credito. Con la gestione come la dice una frase.
                'storno_di'       => match (true) {
                    $tipoMovimento === 'spostamento_acconto' => 'spostamento',
                    $tipoMovimento === 'rimborso_condomino' && (($riga->contoContabile ?? null)?->ruolo === \App\Services\Gestionale\AccontiDellePersone::RUOLO) => 'rimborso_acconto',
                    $tipoMovimento === 'rimborso_condomino' => 'rimborso',
                    default => null,
                },
                'gestione_detta'  => \App\Services\Subentro\FrasiObbligati::gestione($riga->scrittura->gestione?->nome),
                // La rettifica di uno storno (la scrittura madre è annullata): fuori dai totali, come la madre (decisione 75.5).
                'storna_annullata' => $tipoMovimento === 'rettifica' && $riga->scrittura->padre?->stato === 'annullata',
            ]
            // Coda 1115: la riga del riporto dice l'esercizio approvato da cui viene (un numero, non un indirizzo): l'indirizzo lo aggiunge solo la pagina
            // dello studio (`DaDoveVieneIlRiporto::nelleRighe`), mai il portale né le stampe.
            + (($riga->delRiporto ?? false) && ($riga->esercizioDelRiporto ?? null) !== null ? ['riporto_esercizio_id' => (int) $riga->esercizioDelRiporto] : []);
        });
    }

    /**
     * Le statistiche del libro: i due totali sulle righe, il saldo finale e quello iniziale, e il credito della persona (che non è per esercizio).
     *
     * @param list<int> $pianiPagina
     */
    private function statistiche(Condominio $condominio, Anagrafica $anagrafica, \Illuminate\Support\Collection $timeline, int $runningBalance, int $saldoInizialeCents, array $pianiPagina,
        array $rateNascoste = []): array
    {
        // Credito disponibile (saldo iniziale a credito, entrate dell'anno, strapagamenti), non
        // riusa $quoteMap perché quella contiene solo le quote delle rate che hanno
        // righe nella timeline: qui serve la fotografia completa dell'anagrafica. Il riquadro dice
        // il netto della persona (`CreditoService::nettoDellaPersona`: rate emesse, rata 0 e il riporto
        // già nei conti delle altre rate in bozza): il credito se ne resta, altrimenti quanto ha da
        // versare; il lordo, che conta tutte le quote a credito, sta sotto in piccolo. Il netto è gestione per gestione, e lo spaccato
        // per gestione lo dice: il credito di una gestione non toglie dal debito di un'altra.
        //
        // Lo scarto di perimetro vale anche per il `compensabile` qui sotto, ed è più visibile
        // lì: la frase nomina una RATA, e quella rata può appartenere a un esercizio diverso da
        // quello della pagina, quindi non comparire nella timeline sopra. È voluto — la
        // posizione del condòmino non si interrompe al 31 dicembre — ma va saputo. Vale anche
        // per il PDF: `estratto_conto_anagrafica.blade.php` stampa `credito_disponibile` e
        // `compensabile_frase` (verificato l'11/10/2026; il 06/08 non le stampava ancora).
        $credito = app(CreditoService::class)->nettoDellaPersona($condominio->id, $anagrafica->id, $rateNascoste);
        [$versatoSuBozze, $rateInBozza] = $this->versatoSuRateNonEmesse($condominio, $anagrafica, $pianiPagina, $rateNascoste);

        // COMPILAZIONE STATISTICHE CENTESIMALI FINALI
        // Decisione 75.5 (1.11.0-beta.49): una scrittura stornata e la sua rettifica restano nell'elenco — spiegano il saldo riga
        // per riga — ma non nei due totali, dove si sommavano a vuoto: un incasso da € 100,00 stornato faceva «Totale versato»
        // € 100,00 e «Totale addebiti» € 100,00 in più. La coppia pesa zero sul saldo, quindi saldo iniziale + addebiti − versato
        // resta il saldo finale. Le righe d'emissione in AVERE che restano qui (la quota delle entrate dell'anno, il credito
        // riportato di una quota senza il dettaglio del calcolo o di un piano di un altro esercizio) non sono versamenti: riducono
        // gli addebiti della loro rata.
        [$addebitiCents, $versatoCents] = self::totali($timeline);
        $stats = [
            'totale_addebiti'         => MoneyHelper::format($addebitiCents),
            'totale_versamenti'       => MoneyHelper::format($versatoCents),
            'saldo_finale'            => MoneyHelper::format($runningBalance),
            'saldo_raw'               => $runningBalance,
            'saldo_iniziale'          => MoneyHelper::format($saldoInizialeCents),
            'saldo_iniziale_raw'      => $saldoInizialeCents,
            'credito_disponibile'     => MoneyHelper::format($credito['netto_cents']),
            'credito_disponibile_raw' => $credito['netto_cents'],
            'credito_da_versare'      => MoneyHelper::format($credito['da_versare_cents']),
            'credito_da_versare_raw'  => $credito['da_versare_cents'],
            'credito_lordo'           => MoneyHelper::format($credito['lordo_cents']),
            'credito_lordo_raw'       => $credito['lordo_cents'],
            'credito_scontato'        => MoneyHelper::format($credito['scontato_cents']),
            'credito_scontato_raw'    => $credito['scontato_cents'],
            'credito_per_gestione'    => $credito['netto_per_gestione'],
            // Non solo quanto credito c'è, ma quale rata copre e dove si va a usarlo.
            'compensabile'            => $credito['compensabile']['importo_formatted'],
            'compensabile_raw'        => $credito['compensabile']['importo_cents'],
            'compensabile_frase'      => $credito['compensabile']['frase'],
            'compensabile_rata_id'    => $credito['compensabile']['rate_coperte'][0]['rata_id'] ?? null,
            // Quante rate quel credito copre: «copre 3 rate» nella riga breve della scheda.
            'compensabile_rate'       => count($credito['compensabile']['rate_coperte']),
            // Quanto del netto viene dai saldi non ancora in un piano rate, con il segno dei saldi: il conguaglio di un passaggio («compreso il conguaglio del
            // passaggio: − € 90,14») e, dalla Coda 903, il riporto di «Approva il …» e i saldi scritti a mano. `dei_passaggi` è vero se sono tutti di passaggi:
            // le parole della scheda cambiano.
            'credito_conguaglio_raw'  => (int) $credito['conguaglio_cents'],
            'credito_conguaglio_origine' => $credito['conguaglio_origine'] ?? null,
            'credito_conguaglio_dei_passaggi' => (bool) $credito['conguaglio_dei_passaggi'],
            'credito_conguaglio'      => $credito['conguaglio_cents'] === 0 ? null : ($credito['conguaglio_cents'] < 0 ? '− ' : '+ ') . MoneyHelper::format(abs((int) $credito['conguaglio_cents'])),
            // Nell'estratto del condòmino, la parte del conguaglio che paga le rate non ancora pubblicate, già tolta dal credito e dal saldo.
            'credito_conguaglio_non_emesse' => $credito['conguaglio_sulle_nascoste_cents'] === 0 ? null : MoneyHelper::format($credito['conguaglio_sulle_nascoste_cents']),
            // Il versato su una rata ancora in bozza: il saldo lo conta, la rata no (una bozza non pesa finché non è emessa). Sotto il saldo
            // finale, in pagina e nel PDF, la riga che lo dice.
            'versato_su_bozze_raw'    => $versatoSuBozze,
            'versato_su_bozze_frase'  => $versatoSuBozze > 0
                ? 'di cui ' . MoneyHelper::format($versatoSuBozze) . ($rateInBozza > 1 ? ' versati su rate non ancora emesse' : ' versati su una rata non ancora emessa')
                : null,
        ] + self::righeSottoITotali(self::partiDeiTotali($timeline));

        return $stats;
    }

    /**
     * I due totali di un elenco di righe: gli addebiti (il dare, meno le righe d'emissione in avere, che riducono la loro rata) e il versato. Una
     * scrittura stornata e la sua rettifica restano nell'elenco ma non qui (vedi sopra).
     *
     * @return array{0: int, 1: int} [addebiti, versato] in centesimi
     */
    private static function totali(\Illuminate\Support\Collection $righe): array
    {
        $neiTotali = $righe->reject(fn (array $r) => $r['stato_scrittura'] === 'annullata' || $r['storna_annullata']);

        return [
            (int) ($neiTotali->sum('dare') - $neiTotali->whereIn('tipo_movimento', ['emissione_rata', 'riporto_chiusura'])->sum('avere')),
            (int) $neiTotali->whereNotIn('tipo_movimento', ['emissione_rata', 'riporto_chiusura'])->sum('avere'),
        ];
    }

    /**
     * Le parti dei due totali che non sono né rate né incassi (Coda 422), con la stessa esclusione dei totali: il credito usato per pagare una rata, i
     * rimborsi del credito e gli altri avere che non sono incassi (una rettifica). Di una compensazione il credito preso sta in DARE e la rata pagata in
     * AVERE: per una persona sola le due parti possono non esserci tutte e due (il credito di un comproprietario usato per la rata di un altro).
     *
     * @return array{compensazioni_addebiti: int, compensazioni: int, rimborsi: int, altro_versato: int} in centesimi
     */
    private static function partiDeiTotali(\Illuminate\Support\Collection $righe): array
    {
        $neiTotali = $righe->reject(fn (array $r) => $r['stato_scrittura'] === 'annullata' || $r['storna_annullata']);
        $credito = $neiTotali->where('tipo_movimento', 'storno_credito');

        return [
            'compensazioni_addebiti' => (int) $credito->sum('dare'),
            'compensazioni'          => (int) $credito->sum('avere'),
            'rimborsi'               => (int) $neiTotali->where('tipo_movimento', 'rimborso_condomino')->sum('dare'),
            // Il versato che non è un incasso, né una compensazione, né una riga d'emissione (quelle stanno fuori dal versato).
            'altro_versato'          => (int) $neiTotali->whereNotIn('tipo_movimento', ['emissione_rata', 'riporto_chiusura', 'incasso_rata', 'incasso_diverso', 'storno_credito'])->sum('avere'),
        ];
    }

    /**
     * Le righe sotto «Totale addebiti» e «Totale versato», le stesse per la pagina e per il PDF. Le cifre dei totali non cambiano: dicono che cosa c'è dentro.
     *
     * @param array{compensazioni_addebiti: int, compensazioni: int, rimborsi: int, altro_versato: int} $parti
     * @return array<string, int|string>
     */
    private static function righeSottoITotali(array $parti): array
    {
        // Lo spazio dopo «€» non va a capo.
        $euro = fn (int $centesimi) => str_replace(' ', "\u{00A0}", MoneyHelper::format($centesimi));

        return [
            'compensazioni_cents'          => $parti['compensazioni'],
            'compensazioni_addebiti_cents' => $parti['compensazioni_addebiti'],
            'rimborsi_cents'               => $parti['rimborsi'],
            'addebiti_frase'               => 'Rate emesse e addebiti'
                . ($parti['compensazioni_addebiti'] > 0 ? ', con ' . $euro($parti['compensazioni_addebiti']) . ' di compensazioni' : '')
                . ($parti['rimborsi'] > 0 ? ', con ' . $euro($parti['rimborsi']) . ' di rimborsi' : ''),
            'versato_frase'                => match (true) {
                $parti['compensazioni'] > 0 && $parti['altro_versato'] > 0 => 'Incassi, compensazioni (' . $euro($parti['compensazioni']) . ') e altre registrazioni',
                $parti['compensazioni'] > 0 => 'Incassi e compensazioni (' . $euro($parti['compensazioni']) . ')',
                $parti['altro_versato'] > 0 => 'Incassi e altre registrazioni',
                default => 'Incassi registrati',
            },
        ];
    }

    /**
     * L'estratto conto per esercizi, come lo leggono la pagina e la sua stampa: un blocco per ogni esercizio scelto, il più recente in alto, dentro
     * in ordine di data. Le cifre di un blocco sono quelle dell'esercizio letto da solo: l'apertura è il saldo iniziale che il libro calcola per
     * quell'esercizio più i movimenti degli esercizi prima (con i pesi di quell'esercizio, {@see pianiDellaPagina()}); la chiusura è l'apertura più
     * i suoi movimenti; quelli degli esercizi dopo non entrano. Con il solo esercizio di oggi, e nessun esercizio dopo, il saldo finale è quello del
     * libro di sempre ({@see ledger()}), al centesimo: le righe sono le stesse, divise per esercizio.
     *
     * Fra la chiusura di un blocco e l'apertura del blocco dopo può restare una differenza (i saldi di una chiusura, un saldo iniziale scritto a mano
     * nell'esercizio dopo, un saldo non riportato): il blocco dopo la porta con la sua frase ({@see fraseDellaDifferenza()}), e non si nasconde.
     *
     * @param \Illuminate\Support\Collection<int, Esercizio> $scelti gli esercizi del menu, almeno uno, tutti del condominio
     * @param Esercizio $diOggi l'esercizio che la pagina legge di serie (l'aperto più recente, altrimenti l'ultimo)
     * @param bool $conLeFrasi senza, la differenza ha la cifra e non la frase (null): per chi legge solo le chiusure, come i saldi della stampa
     * @return array{blocchi: list<array<string, mixed>>, stats: array<string, mixed>, timeline: list<array<string, mixed>>, esercizi_scelti: list<int>, fascia_chiuso: ?array<string, mixed>, avviso_dopo: ?string}
     */
    public function perEsercizi(Condominio $condominio, \Illuminate\Support\Collection $scelti, Esercizio $diOggi, Anagrafica $anagrafica, bool $conLeFrasi = true): array
    {
        $tutti = Esercizio::where('condominio_id', $condominio->id)->orderBy('data_inizio')->orderBy('id')->get()->values();
        $posizione = $tutti->mapWithKeys(fn (Esercizio $e, int $i) => [(int) $e->id => $i])->all();
        $scelti = $scelti->unique('id')->sortByDesc(fn (Esercizio $e) => $posizione[(int) $e->id] ?? -1)->values();
        $sceltiIds = $scelti->map(fn (Esercizio $e) => (int) $e->id)->all();

        $letti = $scelti->map(fn (Esercizio $e) => $this->bloccoDaSolo($condominio, $e, $anagrafica, $tutti, $posizione))->values();
        $blocchi = [];
        foreach ($scelti as $i => $e) {
            $letto = $letti[$i];
            $p = $posizione[(int) $e->id];
            $precedente = $p > 0 ? $tutti[$p - 1] : null;
            $successivo = $tutti[$p + 1] ?? null;
            $diOggiQuesto = (int) $e->id === (int) $diOggi->id;

            // La differenza con il blocco mostrato prima di questo (il successivo nell'elenco, più vecchio): i movimenti degli esercizi nascosti fra i
            // due stanno nell'apertura di questo, e non sono una differenza.
            $differenza = null;
            $vecchio = $scelti[$i + 1] ?? null;
            if ($vecchio !== null) {
                $pv = $posizione[(int) $vecchio->id];
                $nascostiFra = (int) $letto['prima']->filter(fn (array $r) => ($posizione[$r['esercizio_id']] ?? -1) > $pv)->sum(fn (array $r) => (int) $r['dare'] - (int) $r['avere']);
                $scarto = $letto['apertura'] - $letti[$i + 1]['chiusura'] - $nascostiFra;
                if ($scarto !== 0) {
                    $differenza = [
                        'raw'   => $scarto,
                        'frase' => $conLeFrasi ? self::fraseDellaDifferenza($vecchio, $e, $scarto, $this->saldiDellaChiusuraInUnaRata($e, $anagrafica)) : null,
                    ];
                }
            }
            [$addebiti, $versato] = self::totali($letto['righe']);

            $blocchi[] = [
                'esercizio'           => ['id' => (int) $e->id, 'nome' => $e->nome, 'anno' => self::anno($e), 'stato' => $e->stato,
                    'inizio' => $e->data_inizio?->format('d/m/Y'), 'fine' => $e->data_fine?->format('d/m/Y')],
                'di_oggi'             => $diOggiQuesto,
                'apertura_raw'        => $letto['apertura'],
                'apertura'            => MoneyHelper::format($letto['apertura']),
                'dai_precedenti_raw'  => $letto['apertura'] - $letto['saldo_iniziale'],
                // L'esercizio subito prima, se c'è, e se è anche lui nella pagina: la riga di apertura dice «qui sotto» o «Mostra i movimenti».
                'precedente'          => $precedente === null ? null
                    : ['id' => (int) $precedente->id, 'anno' => self::anno($precedente), 'mostrato' => in_array((int) $precedente->id, $sceltiIds, true)],
                'righe'               => $letto['righe']->all(),
                'chiusura_raw'        => $letto['chiusura'],
                'chiusura'            => MoneyHelper::format($letto['chiusura']),
                'etichetta_chiusura'  => $diOggiQuesto ? 'Saldo a oggi'
                    : 'Saldo al ' . $e->data_fine?->format('d/m/Y') . ($successivo !== null ? ', riportato nel ' . self::anno($successivo) : ''),
                'totale_addebiti_raw' => $addebiti,
                'totale_versamenti_raw' => $versato,
                'differenza'          => $differenza,
            ];
        }

        // Le schede: il saldo iniziale è l'apertura del blocco più vecchio, il saldo finale la chiusura del più recente, i totali sui blocchi mostrati.
        // Il credito della persona non è per esercizio: quello del libro del blocco più recente.
        $piuRecente = $blocchi[0];
        $piuVecchio = $blocchi[count($blocchi) - 1];
        $precedenti = $piuVecchio['precedente'] !== null ? $piuVecchio['dai_precedenti_raw'] : 0;
        $stats = array_merge($letti[0]['stats'], [
            'totale_addebiti'              => MoneyHelper::format(array_sum(array_column($blocchi, 'totale_addebiti_raw'))),
            'totale_versamenti'            => MoneyHelper::format(array_sum(array_column($blocchi, 'totale_versamenti_raw'))),
            'saldo_finale'                 => MoneyHelper::format($piuRecente['chiusura_raw']),
            'saldo_raw'                    => $piuRecente['chiusura_raw'],
            'saldo_iniziale'               => MoneyHelper::format($piuVecchio['apertura_raw']),
            'saldo_iniziale_raw'           => $piuVecchio['apertura_raw'],
            'saldo_iniziale_precedenti_raw' => $precedenti,
            'saldo_iniziale_precedenti'    => $precedenti !== 0 ? 'di cui ' . MoneyHelper::format($precedenti) . ' dagli esercizi precedenti' : null,
        ], self::righeSottoITotali(self::partiDeiTotali(collect($blocchi)->flatMap(fn (array $b) => $b['righe']))));

        // L'esercizio chiuso in testa: si legge com'era alla sua fine. La fascia dice anche la cifra di oggi, quando oggi si legge un altro esercizio.
        $fascia = null;
        $inTesta = $scelti[0];
        if (Esercizio::statoChiusoAllaScrittura($inTesta->stato)) {
            $altro = (int) $inTesta->id !== (int) $diOggi->id;
            $oggi = $altro ? $this->bloccoDaSolo($condominio, $diOggi, $anagrafica, $tutti, $posizione)['chiusura'] : $piuRecente['chiusura_raw'];
            $fascia = [
                'anno'           => self::anno($inTesta),
                'fine'           => $inTesta->data_fine?->format('d/m/Y'),
                'oggi_raw'       => $oggi,
                'oggi'           => MoneyHelper::format(abs($oggi)),
                'frase_oggi'     => match (true) {
                    $oggi > 0 => sprintf('Oggi %s deve %s.', $anagrafica->nome, MoneyHelper::format($oggi)),
                    $oggi < 0 => sprintf('Oggi %s ha %s di credito.', $anagrafica->nome, MoneyHelper::format(-$oggi)),
                    default   => sprintf('Oggi %s non deve niente.', $anagrafica->nome),
                },
                'di_oggi'        => $altro ? ['id' => (int) $diOggi->id, 'anno' => self::anno($diOggi)] : null,
                'credito_al_raw' => max(0, -$piuRecente['chiusura_raw']),
                'credito_al'     => MoneyHelper::format(max(0, -$piuRecente['chiusura_raw'])),
            ];
        }

        return [
            'blocchi'         => $blocchi,
            'stats'           => $stats,
            'timeline'        => array_merge(...array_map(fn (array $b) => $b['righe'], $blocchi)),
            'esercizi_scelti' => $sceltiIds,
            'fascia_chiuso'   => $fascia,
            'avviso_dopo'     => $this->avvisoDopo($condominio, $anagrafica, $diOggi, $sceltiIds, $tutti, $posizione),
        ];
    }

    /**
     * La riga sotto il menu quando, dopo l'esercizio di oggi, ci sono movimenti della persona in un esercizio che non è scelto: le cifre di oggi non
     * li contano. Null quando non ce ne sono.
     *
     * @param list<int> $sceltiIds
     * @param \Illuminate\Support\Collection<int, Esercizio> $tutti gli esercizi del condominio in ordine
     * @param array<int, int> $posizione esercizio => posizione in `$tutti`
     */
    private function avvisoDopo(Condominio $condominio, Anagrafica $anagrafica, Esercizio $diOggi, array $sceltiIds, \Illuminate\Support\Collection $tutti, array $posizione): ?string
    {
        $dopo = $tutti->filter(fn (Esercizio $e) => $posizione[(int) $e->id] > $posizione[(int) $diOggi->id] && ! in_array((int) $e->id, $sceltiIds, true));
        if ($dopo->isEmpty()) {
            return null;
        }
        $conMovimenti = $this->movimentiDellaPersona($condominio, $anagrafica)
            ->whereHas('scrittura', fn ($q) => $q->whereIn('esercizio_id', $dopo->pluck('id')->all()))
            ->with('scrittura:id,esercizio_id')
            ->get()
            ->map(fn ($riga) => (int) $riga->scrittura->esercizio_id)
            ->unique();
        $anni = $dopo->filter(fn (Esercizio $e) => $conMovimenti->contains((int) $e->id))->map(fn (Esercizio $e) => 'nel ' . self::anno($e))->values()->all();
        if ($anni === []) {
            return null;
        }
        $elenco = count($anni) > 1 ? implode(', ', array_slice($anni, 0, -1)) . ' e ' . end($anni) : $anni[0];

        return sprintf('Dopo il %s ci sono movimenti %s: %s dal menu.', self::anno($diOggi), $elenco, count($anni) > 1 ? 'aggiungili' : 'aggiungilo');
    }

    /**
     * Gli addebiti a una persona sola scritti negli esercizi fino a `$esercizio`, per un esercizio chiuso in testa: un addebito è dell'esercizio della
     * scrittura che l'ha emesso, come le righe del libro (senza scrittura, dell'esercizio del suo piano).
     *
     * @param list<array<string, mixed>> $addebiti quelli di `AddebitiIndividuali::dellaPersona()`
     * @return list<array<string, mixed>>
     */
    public function addebitiFinoA(Condominio $condominio, Anagrafica $anagrafica, Esercizio $esercizio, array $addebiti): array
    {
        $tutti = Esercizio::where('condominio_id', $condominio->id)->orderBy('data_inizio')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $finoA = array_slice($tutti, 0, (int) array_search((int) $esercizio->id, $tutti, true) + 1);
        $esercizioDellaRata = DB::table('rate_quote')
            ->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
            ->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
            ->leftJoin('scritture_contabili', 'scritture_contabili.id', '=', 'rate_quote.scrittura_contabile_id')
            ->where('rate_quote.anagrafica_id', $anagrafica->id)
            ->whereIn('rate_quote.rata_id', array_column($addebiti, 'rata_id'))
            ->selectRaw('rate_quote.rata_id as rata, COALESCE(scritture_contabili.esercizio_id, piani_rate.esercizio_id) as esercizio')
            ->pluck('esercizio', 'rata');

        return array_values(array_filter($addebiti, fn (array $a) => in_array((int) ($esercizioDellaRata[$a['rata_id']] ?? 0), $finoA, true)));
    }

    /**
     * La stampa per esercizi: gli stessi blocchi della pagina ({@see perEsercizi()}), nello stesso ordine, con le stesse righe di apertura e di chiusura.
     *
     * @param \Illuminate\Support\Collection<int, Esercizio> $scelti
     */
    public function pdfPerEsercizi(Condominio $condominio, \Illuminate\Support\Collection $scelti, Esercizio $diOggi, Anagrafica $anagrafica): string
    {
        $anagrafica->load(['immobili' => function ($q) use ($condominio) {
            $q->where('condominio_id', $condominio->id);
        }]);
        $letto = $this->perEsercizi($condominio, $scelti, $diOggi, $anagrafica);
        $anni = array_map(fn (array $b) => $b['esercizio']['anno'], $letto['blocchi']);
        $inTesta = $scelti->firstWhere('id', $letto['esercizi_scelti'][0]);

        $data = [
            'condominio'         => $condominio,
            'esercizio'          => $inTesta,
            'anagrafica'         => $anagrafica,
            'timeline'           => collect($letto['timeline']),
            'stats'              => $letto['stats'],
            'saldoInizialeCents' => $letto['stats']['saldo_iniziale_raw'],
            'blocchi'            => $letto['blocchi'],
            'titoloEsercizi'     => count($anni) > 1 ? implode(', ', array_slice($anni, 0, -1)) . ' e ' . end($anni) : $anni[0],
            // L'esercizio chiuso in testa, come a video: il saldo si chiama «Saldo al» e sotto l'intestazione c'è la cifra di oggi.
            'fasciaChiuso'       => $letto['fascia_chiuso'],
            // Un esercizio passato in testa si legge alla sua fine: il credito di oggi non è suo, e non si stampa.
            'creditoDiOggi'      => $letto['blocchi'][0]['di_oggi'],
            'solidarieta'        => app(\App\Services\Subentro\NotaSolidarieta::class)->per($condominio, $anagrafica),
            'versamentiPerAltri' => app(\App\Services\Gestionale\VersamentiPerContoDiAltri::class)->per($condominio, $anagrafica),
        ];

        $mpdf = app(PdfService::class)->generate('pdf.gestionale.estratto_conto_anagrafica', $data + ['gruppo_carta' => GruppoCarta::PER_LA_PERSONA], [
            'orientation' => 'P',
            'margin_top'  => 32,
        ]);

        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    /**
     * Un esercizio letto da solo: il libro con i suoi movimenti e quelli degli esercizi prima (in testa), mai quelli degli esercizi dopo.
     *
     * @param \Illuminate\Support\Collection<int, Esercizio> $tutti gli esercizi del condominio in ordine
     * @param array<int, int> $posizione esercizio => posizione in `$tutti`
     * @return array{righe: \Illuminate\Support\Collection, prima: \Illuminate\Support\Collection, stats: array<string, mixed>, saldo_iniziale: int, apertura: int, chiusura: int}
     */
    private function bloccoDaSolo(Condominio $condominio, Esercizio $esercizio, Anagrafica $anagrafica, \Illuminate\Support\Collection $tutti, array $posizione): array
    {
        $p = $posizione[(int) $esercizio->id];
        $dentro = $tutti->filter(fn (Esercizio $e) => $posizione[(int) $e->id] <= $p)->mapWithKeys(fn (Esercizio $e) => [(int) $e->id => $posizione[(int) $e->id]])->all();
        [$timeline, $stats, $saldoIniziale] = $this->calcolo($condominio, $esercizio, $anagrafica, $dentro);
        $prima = $timeline->filter(fn (array $r) => $r['esercizio_id'] !== (int) $esercizio->id)->values();
        $righe = $timeline->filter(fn (array $r) => $r['esercizio_id'] === (int) $esercizio->id)->values();
        $apertura = $prima->isEmpty() ? $saldoIniziale : (int) $prima->last()['saldo'];

        return [
            'righe'          => $righe,
            'prima'          => $prima,
            'stats'          => $stats,
            'saldo_iniziale' => $saldoIniziale,
            'apertura'       => $apertura,
            'chiusura'       => $righe->isEmpty() ? $apertura : (int) $righe->last()['saldo'],
        ];
    }

    /**
     * L'esercizio di una riga del libro: quello della sua scrittura. Una scrittura senza esercizio (non dovrebbe esserci) prende l'esercizio del
     * condominio che contiene la sua data; se nessuno la contiene, nessuno.
     *
     * @return \Closure(mixed): ?int
     */
    private function esercizioDellaRiga(Condominio $condominio): \Closure
    {
        $esercizi = Esercizio::where('condominio_id', $condominio->id)->get(['id', 'data_inizio', 'data_fine']);

        return function ($riga) use ($esercizi): ?int {
            if ($riga->scrittura->esercizio_id !== null) {
                return (int) $riga->scrittura->esercizio_id;
            }
            $giorno = $riga->scrittura->data_competenza?->format('Y-m-d');
            $e = $giorno === null ? null : $esercizi->first(fn (Esercizio $e) => $e->data_inizio?->format('Y-m-d') <= $giorno && $giorno <= $e->data_fine?->format('Y-m-d'));

            return $e === null ? null : (int) $e->id;
        };
    }

    /**
     * La frase della differenza fra la chiusura di un blocco e l'apertura del blocco dopo ({@see perEsercizi()}). I saldi di una chiusura sono nel saldo iniziale
     * del nuovo esercizio, e nella chiusura del vecchio no: le scritture della chiusura non sono nel libro della persona ({@see movimentiDellaPersona()}). Quando
     * sono già in una rata emessa (Coda 1119) la frase lo dice, con la rata; il resto ha la frase di sempre. Con le due parti, ognuna ha la sua cifra.
     *
     * La rata si chiama come nella pagina del piano: «rata 1», e la rata zero «Saldi Iniziali». Con le rate di più piani ognuna dice la sua gestione, come le
     * righe della pagina; se due piani hanno la stessa gestione, il nome del piano.
     *
     * @param  list<array{piano_id:int, piano:string, gestione:?string, numero:int, importo:int}>  $inRata  i saldi della chiusura nelle rate emesse
     *                                                                                                   ({@see saldiDellaChiusuraInUnaRata()})
     */
    private static function fraseDellaDifferenza(Esercizio $vecchio, Esercizio $nuovo, int $scarto, array $inRata): string
    {
        $cifra = fn (int $centesimi) => ($centesimi > 0 ? '+' : '−') . ' ' . MoneyHelper::format(abs($centesimi));
        $anno = self::anno($nuovo);
        $altro = "saldi iniziali registrati nel {$anno}, o saldi non riportati";
        $portati = (int) array_sum(array_column($inRata, 'importo'));
        $perPiano = [];
        foreach ($inRata as $r) {
            $perPiano[$r['piano_id']] ??= ['piano' => $r['piano'], 'gestione' => $r['gestione'], 'numeri' => []];
            $perPiano[$r['piano_id']]['numeri'][] = $r['numero'] === 0 ? '«Saldi iniziali»' : (string) $r['numero'];
        }
        $gestioni = array_map(fn (array $p) => (string) $p['gestione'], $perPiano);
        $perGestione = ! in_array('', $gestioni, true) && count(array_unique($gestioni)) === count($gestioni);
        $parti = array_map(fn (array $p) => (count($p['numeri']) === 1 ? 'nella rata ' . $p['numeri'][0] : 'nelle rate ' . self::conLaE($p['numeri']))
            . (count($perPiano) === 1 ? '' : ($perGestione ? ' della ' . \App\Services\Subentro\FrasiObbligati::gestione($p['gestione']) : ' del piano «' . $p['piano'] . '»')),
            array_values($perPiano));
        $nellaRata = 'saldi della chiusura portati ' . self::conLaE($parti);
        $perche = match (true) {
            $portati === 0 => $altro,
            $portati === $scarto => $nellaRata,
            default => $cifra($portati) . ' di ' . $nellaRata . '; ' . $cifra($scarto - $portati) . ' di ' . $altro,
        };

        return sprintf('Fra il saldo al %s e il saldo iniziale del %s: %s (%s).', $vecchio->data_fine?->format('d/m/Y'), $anno, $cifra($scarto), $perche);
    }

    /** @param  list<string>  $parti  «1», «2», «3» → «1, 2 e 3» */
    private static function conLaE(array $parti): string
    {
        return count($parti) === 1 ? $parti[0] : implode(', ', array_slice($parti, 0, -1)) . ' e ' . end($parti);
    }

    /**
     * I saldi delle chiusure che stanno nel saldo iniziale dell'esercizio e sono già in una rata emessa della persona (Coda 1119; l'emissione li passa alla rata,
     * Coda 1106), per piano e per rata. La parte di ogni rata è quella che il piano ci ha messo ({@see ScrittureDiChiusura::saldiDelleChiusureNelPiano()}), a
     * debito e a credito; la rata conta quando la quota della persona sulla stessa unità è a giornale. Una rata ancora in bozza non conta: i suoi saldi sono
     * saldi iniziali. Una lettura per piano, e una volta sola per esercizio e persona nella stessa richiesta.
     *
     * @return list<array{piano_id:int, piano:string, gestione:?string, numero:int, importo:int}> con il segno del saldo; senza le rate a zero
     */
    private function saldiDellaChiusuraInUnaRata(Esercizio $esercizio, Anagrafica $anagrafica): array
    {
        $chiave = (int) $esercizio->id . '|' . (int) $anagrafica->id;
        if (isset($this->nelleRate[$chiave])) {
            return $this->nelleRate[$chiave];
        }
        $piani = Saldo::where('esercizio_id', $esercizio->id)->where('anagrafica_id', $anagrafica->id)->whereNotNull('chiusura_id')->whereNotNull('piano_rate_id')
            ->where('saldo_iniziale', '!=', 0)->distinct()->pluck('piano_rate_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        if ($piani === []) {
            return $this->nelleRate[$chiave] = [];
        }
        $emesse = RataQuote::where('anagrafica_id', $anagrafica->id)->whereNotNull('scrittura_contabile_id')
            ->whereHas('rata', fn ($r) => $r->whereIn('piano_rate_id', $piani))->get(['rata_id', 'immobile_id'])
            ->mapWithKeys(fn (RataQuote $q) => [$q->rata_id . '|' . (int) $q->immobile_id => true])->all();
        if ($emesse === []) {
            return $this->nelleRate[$chiave] = [];
        }
        $nomi = PianoRate::with('gestione:id,nome')->whereIn('id', $piani)->get(['id', 'nome', 'gestione_id'])->keyBy('id');
        $somme = [];
        foreach ($piani as $pianoId) {
            foreach (ScrittureDiChiusura::saldiDelleChiusureNelPiano($pianoId, (int) $anagrafica->id) as $p) {
                if ($p['esercizio_id'] !== (int) $esercizio->id || ! isset($emesse[$p['rata_id'] . '|' . (int) $p['immobile_id']])) {
                    continue;
                }
                $somme[$pianoId . '|' . $p['numero_rata']] ??= ['piano_id' => $pianoId, 'piano' => (string) $nomi->get($pianoId)?->nome,
                    'gestione' => $nomi->get($pianoId)?->gestione?->nome, 'numero' => $p['numero_rata'], 'importo' => 0];
                $somme[$pianoId . '|' . $p['numero_rata']]['importo'] += $p['importo'];
            }
        }

        return $this->nelleRate[$chiave] = array_values(array_filter($somme, fn (array $r) => $r['importo'] !== 0));
    }

    /** L'anno di un esercizio, per le etichette: «2026», o «2025/2026» per un esercizio a cavallo di due anni. */
    public static function anno(Esercizio $esercizio): string
    {
        $da = $esercizio->data_inizio?->format('Y');
        $a = $esercizio->data_fine?->format('Y');

        return $a === null || $a === $da ? (string) $da : "{$da}/{$a}";
    }

    /**
     * Il versato della persona su rate ancora in bozza, che il saldo dell'estratto conta senza la rata (una bozza non pesa finché non è emessa),
     * e su quante rate. Di ogni quota a debito non ancora a giornale conta il pagato che va sulla spesa: per un piano della pagina il riporto a
     * debito della quota è già nel saldo iniziale, e il versamento lo copre prima; per un altro piano conta tutto, fino all'importo della quota.
     *
     * @param list<int> $pianiPagina
     * @param array<int, true> $rateNascoste nell'estratto del condòmino contano come non ancora emesse
     * @return array{0: int, 1: int} [centesimi, numero delle rate]
     */
    private function versatoSuRateNonEmesse(Condominio $condominio, Anagrafica $anagrafica, array $pianiPagina, array $rateNascoste = []): array
    {
        $perRata = [];
        RataQuote::where('anagrafica_id', $anagrafica->id)
            ->where(fn ($q) => $q->where(fn ($b) => $b->whereNull('scrittura_contabile_id')->whereHas('rata', fn ($r) => $r->where('stato', 'bozza')))
                ->orWhereIn('rata_id', array_keys($rateNascoste)))
            ->where('importo', '>', 0)
            ->where('importo_pagato', '>', 0)
            // Una quota portata nel nuovo esercizio non è «versata su una rata non emessa»: ciò che resta è nel saldo del nuovo (1.13.0-beta.3).
            ->whereNull('chiusura_id')
            ->whereHas('rata.pianoRate', fn ($p) => $p->where('condominio_id', $condominio->id))
            ->with('rata:id,piano_rate_id')
            ->get()
            ->each(function (RataQuote $q) use (&$perRata, $pianiPagina) {
                ['spesa' => $spesa, 'riporto' => $riporto] = $q->componenti();
                $dellaPagina = in_array((int) $q->rata?->piano_rate_id, $pianiPagina, true);
                $sullaSpesa = $dellaPagina
                    ? min(max(0, $spesa), max(0, $q->versato() - max(0, $riporto)))
                    : min((int) $q->importo, $q->versato());
                if ($sullaSpesa > 0) {
                    $perRata[(int) $q->rata_id] = ($perRata[(int) $q->rata_id] ?? 0) + $sullaSpesa;
                }
            });

        return [(int) array_sum($perRata), count($perRata)];
    }
}
