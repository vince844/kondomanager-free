<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Saldi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\Saldi\CreateSaldoRequest;
use App\Http\Requests\Gestionale\Saldi\UpdateSaldoRequest;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Subentro;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\AggancioDellaGestione;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use App\Services\Gestionale\SaldoEsercizioService;
use App\Services\Subentro\FermataDopoScrivi;
use App\Traits\HasCondomini;
use App\Traits\HasEsercizio;
use App\Traits\HandleFlashMessages;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SaldoInizialeController extends Controller
{
    use HasCondomini;
    use HasEsercizio;
    use HandleFlashMessages;

    public function __construct(
        private readonly SaldoEsercizioService $saldoService,
    ) {}

    public function index(Request $request, Condominio $condominio)
    {
        $inCorso = $this->getEsercizioCorrente($condominio);

        if (!$inCorso) {
            return back()->with($this->flashError('Nessun esercizio aperto trovato.'));
        }

        // Decisione 1105 (S02; 1.13.0-beta.2): la pagina mostra anche un esercizio terminato, scelto nell'indirizzo, in lettura e
        // correzione. Un saldo nuovo si scrive solo nell'in corso (`store`); approvato e bloccato non si scelgono (1096). Senza scelta, l'in corso.
        $terminati = $condominio->esercizi()->where('stato', Esercizio::TERMINATO)->orderByDesc('data_inizio')->get(['id', 'nome', 'stato', 'data_inizio']);
        $terminato = $terminati->firstWhere('id', (int) $request->query('esercizio'));
        $esercizioAttivo = $terminato ?? $inCorso;

        $immobili = $condominio->immobili()
            ->with([
                // Dei titolari la pagina legge id, nome e il legame con l'unità (Coda 408).
                'anagrafiche:id,nome',
                'saldi' => function ($q) use ($esercizioAttivo) {
                    $q->where('esercizio_id', $esercizioAttivo->id)
                      // pianoRate serve alla UI per dire QUALE piano tiene il lucchetto,
                      // invece di limitarsi a mostrare un'icona muta.
                      ->with(['gestione:id,nome,tipo', 'anagrafica:id,nome', 'pianoRate:id,nome', 'subentro:id,decorrenza,tipo_passaggio', 'esercizioOrigine:id,nome,data_inizio,data_fine,stato', 'esercizio:id,nome,stato,data_inizio,data_fine']);
                },
                'palazzina',
                'scala',
            ])
            ->get();

        $this->esponiLucchettoCalcolato($immobili);
        $this->esponiILegami($immobili, $condominio);
        $this->esponiGliAcconti($immobili, $condominio);

        $gestioni = Gestione::where('condominio_id', $condominio->id)
            // Nel terminato anche le gestioni dei suoi saldi, se nel frattempo non sono più attive: il saldo si legge e si corregge lo stesso.
            ->where(fn ($q) => $q->where('attiva', true)
                ->when($terminato, fn ($q) => $q->orWhereIn('id', Saldo::where('esercizio_id', $terminato->id)->select('gestione_id'))))
            // --- MODIFICA 1: Aggiunto 'saldo_applicato' al get() per farlo arrivare al frontend (serve per il lucchetto) ---
            ->get(['id', 'nome', 'tipo', 'saldo_applicato']);

        return Inertia::render('gestionale/saldi/SaldiList', [
            'condominio' => $condominio,
            // Popola il selettore di condominio nell'header: senza questa lista
            // PageHeaderGuide mostra il nome come testo fisso e la pagina resta
            // l'unica dello Struttura da cui non si può cambiare condominio.
            'condomini'  => $this->getCondomini(),
            'esercizio'  => $esercizioAttivo,
            'immobili'   => $immobili,
            'gestioni'   => $gestioni,
            // Per l'origine del pregresso (1.12.0-beta.4): gli esercizi del condominio, dal più recente, e la frase accanto al campo.
            'esercizi'   => $condominio->esercizi()->orderByDesc('data_inizio')->get(['id', 'nome', 'data_inizio', 'data_fine', 'stato']),
            'frase_origine' => \App\Services\Gestionale\Debiti\OriginePregresso::FRASE_PIU_ESERCIZI,
            // «Rendi incassabili questi saldi»: per gestione, i saldi non a zero che nessun piano tiene. Un saldo si incassa solo dentro una rata.
            // Nel terminato no: lì un piano nuovo non si crea, e i suoi saldi liberi li prende il piano dell'in corso se li spunta (1106).
            'saldi_incassabili' => $terminato ? [] : self::saldiIncassabili($condominio, $esercizioAttivo),
            // Coda 1045: per gestione, i saldi liberi divisi in debiti e crediti, perché la frase non dica «da incassare» una somma che li mescola.
            'saldi_incassabili_per_segno' => $terminato ? [] : self::saldiIncassabiliPerSegno($condominio, $esercizioAttivo),
            // I saldi col lucchetto che nessun piano rate tiene: nessuna rata li chiede, e la pagina li nomina con le unità da cui riaprirli.
            'saldi_col_lucchetto_senza_piano' => self::saldiColLucchettoSenzaPiano($condominio, $esercizioAttivo),
            // La scelta dell'esercizio, solo se c'è un terminato: l'in corso e i terminati, dal più recente.
            'esercizi_della_pagina' => $terminati->isEmpty() ? [] : collect([$inCorso])->concat($terminati)->map(fn (Esercizio $e) => [
                'id' => (int) $e->id, 'nome' => (string) $e->nome, 'stato' => Esercizio::statoInParole($e->stato), 'scelto' => (int) $e->id === (int) $esercizioAttivo->id,
            ])->values()->all(),
            'terminato' => $terminato !== null,
            'frase_del_terminato' => $terminato === null ? null : self::fraseDelTerminato($terminato, $inCorso),
        ]);
    }

    /**
     * La frase in cima alla pagina di un esercizio terminato (decisione 1105): che cosa si fa qui e che cosa nell'in corso.
     */
    public static function fraseDelTerminato(Esercizio $terminato, Esercizio $inCorso): string
    {
        return 'Saldi ' . AperturaDellEsercizio::nominato((string) $terminato->nome, 'del') . ', terminato: si correggono finché nessun piano li ha presi, e '
            . 'quelli presi da un piano si correggono dal piano. Un saldo nuovo si scrive ' . AperturaDellEsercizio::nominato((string) $inCorso->nome, 'nel')
            . ', in corso. Nella creazione di un suo piano rate i saldi liberi di qui sono a parte, e il piano li prende se restano spuntati.';
    }

    /**
     * Per gestione, i saldi iniziali dei condòmini non a zero, senza un piano rate che li tenga e senza lucchetto: quelli che un piano nuovo prende
     * alla generazione (`GenerateSaldiAction::execute`), in ogni esercizio. Quanti sono e quanto fanno, in centesimi. Quelli di un esercizio diverso
     * da quello dato la pagina non li mostra: stanno anche in `altri_esercizi`, per esercizio.
     *
     * Di un altro esercizio contano solo le gestioni di quello dato: il piano si crea su una gestione del suo esercizio (`CreatePianoRateRequest`).
     *
     * @return list<array{gestione_id: int, gestione: string, numero: int, totale: int, altri_esercizi?: list<array{esercizio: string, numero: int, totale: int}>}>
     */
    public static function saldiIncassabili(Condominio $condominio, \App\Models\Esercizio $esercizio, ?int $gestioneId = null): array
    {
        return Saldo::query()
            ->where('saldi.condominio_id', $condominio->id)
            ->where(fn ($q) => $q->where('saldi.esercizio_id', $esercizio->id)
                ->orWhereIn('saldi.gestione_id', fn ($s) => $s->select('gestione_id')->from('esercizio_gestione')->where('esercizio_id', $esercizio->id)))
            // Col lucchetto e senza piano un saldo non entra in nessuna generazione (`GenerateSaldiAction::execute`): non si conta fra quelli da rendere incassabili.
            ->whereNull('saldi.piano_rate_id')->whereNull('saldi.fornitore_id')->where('saldi.is_applicato', false)->where('saldi.saldo_iniziale', '!=', 0)
            ->when($gestioneId !== null, fn ($q) => $q->where('saldi.gestione_id', $gestioneId))
            ->join('gestioni', 'gestioni.id', '=', 'saldi.gestione_id')
            ->leftJoin('esercizi', 'esercizi.id', '=', 'saldi.esercizio_id')
            ->groupBy('saldi.gestione_id', 'gestioni.nome', 'saldi.esercizio_id', 'esercizi.nome', 'esercizi.data_inizio')
            ->orderBy('saldi.gestione_id')->orderBy('esercizi.data_inizio')
            ->selectRaw('saldi.gestione_id, gestioni.nome as gestione, saldi.esercizio_id, esercizi.nome as esercizio, COUNT(*) as numero, SUM(saldi.saldo_iniziale) as totale')
            ->toBase()->get()
            ->groupBy('gestione_id')
            ->map(function ($righe) use ($esercizio) {
                $riga = ['gestione_id' => (int) $righe->first()->gestione_id, 'gestione' => (string) $righe->first()->gestione,
                    'numero' => (int) $righe->sum('numero'), 'totale' => (int) $righe->sum('totale')];
                $altri = $righe->filter(fn ($r) => (int) $r->esercizio_id !== (int) $esercizio->id)
                    ->map(fn ($r) => ['esercizio' => (string) $r->esercizio, 'numero' => (int) $r->numero, 'totale' => (int) $r->totale])->values()->all();

                return $altri === [] ? $riga : $riga + ['altri_esercizi' => $altri];
            })
            ->values()->all();
    }

    /**
     * Gli stessi saldi di {@see saldiIncassabili()}, divisi per segno (Coda 1045): per gestione, quanti sono a debito e quanto fanno (da incassare), quanti a credito
     * e quanto fanno, in valore positivo (nessuna rata li chiede: li scala il piano della gestione che applica i saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti, Coda 1177). Un saldo a credito non è «da incassare», e una somma dei due non dice né l'uno né l'altro.
     *
     * @return list<array{gestione_id: int, numero_debiti: int, totale_debiti: int, numero_crediti: int, totale_crediti: int}>
     */
    public static function saldiIncassabiliPerSegno(Condominio $condominio, \App\Models\Esercizio $esercizio): array
    {
        return Saldo::query()
            ->where('saldi.condominio_id', $condominio->id)
            ->where(fn ($q) => $q->where('saldi.esercizio_id', $esercizio->id)
                ->orWhereIn('saldi.gestione_id', fn ($s) => $s->select('gestione_id')->from('esercizio_gestione')->where('esercizio_id', $esercizio->id)))
            ->whereNull('saldi.piano_rate_id')->whereNull('saldi.fornitore_id')->where('saldi.is_applicato', false)->where('saldi.saldo_iniziale', '!=', 0)
            ->groupBy('saldi.gestione_id')->orderBy('saldi.gestione_id')
            ->selectRaw('saldi.gestione_id, SUM(CASE WHEN saldi.saldo_iniziale > 0 THEN 1 ELSE 0 END) as numero_debiti, SUM(CASE WHEN saldi.saldo_iniziale > 0 THEN saldi.saldo_iniziale ELSE 0 END) as totale_debiti, '
                . 'SUM(CASE WHEN saldi.saldo_iniziale < 0 THEN 1 ELSE 0 END) as numero_crediti, SUM(CASE WHEN saldi.saldo_iniziale < 0 THEN -saldi.saldo_iniziale ELSE 0 END) as totale_crediti')
            ->toBase()->get()
            ->map(fn ($r) => ['gestione_id' => (int) $r->gestione_id, 'numero_debiti' => (int) $r->numero_debiti, 'totale_debiti' => (int) $r->totale_debiti,
                'numero_crediti' => (int) $r->numero_crediti, 'totale_crediti' => (int) $r->totale_crediti])
            ->values()->all();
    }

    /**
     * Per gestione, i saldi dei condòmini dell'esercizio con il lucchetto che nessun piano rate tiene: nessuna generazione li prende, e si riaprono
     * dall'unità (`sblocca`). Restano fuori i debiti verso fornitori e le righe di un passaggio, che `sblocca` rifiuta.
     *
     * @return list<array{gestione_id: int, gestione: string, numero: int, totale: int, unita: list<array{immobile_id: int, nome: string}>}>
     */
    public static function saldiColLucchettoSenzaPiano(Condominio $condominio, \App\Models\Esercizio $esercizio): array
    {
        return Saldo::query()
            ->where('condominio_id', $condominio->id)->where('esercizio_id', $esercizio->id)
            ->where('is_applicato', true)->whereNull('piano_rate_id')->whereNull('fornitore_id')->whereNull('subentro_id')->whereNull('chiusura_id')->where('saldo_iniziale', '!=', 0)
            ->with(['gestione:id,nome', 'immobile:id,nome'])
            ->orderBy('gestione_id')->orderBy('immobile_id')->get()
            ->groupBy('gestione_id')
            ->map(fn ($righe) => [
                'gestione_id' => (int) $righe->first()->gestione_id,
                'gestione' => (string) $righe->first()->gestione?->nome,
                'numero' => $righe->count(),
                'totale' => (int) $righe->sum('saldo_iniziale'),
                'unita' => $righe->unique('immobile_id')
                    ->map(fn (Saldo $s) => ['immobile_id' => (int) $s->immobile_id, 'nome' => (string) $s->immobile?->nome])->values()->all(),
            ])
            ->values()->all();
    }

    /**
     * Decisione 1311 (Coda 1042): accanto al debito di una persona, l'acconto che ha versato prima che la gestione avesse una rata («acconto di € 200,00 versato il
     * 20/04/2027»). Una volta per persona e gestione, sul saldo a debito più alto: chi ha due unità non legge l'acconto due volte.
     */
    private function esponiGliAcconti(Collection $immobili, Condominio $condominio): void
    {
        $servizio = app(\App\Services\Gestionale\AccontiDellePersone::class);
        $acconti = $servizio->saldi((int) $condominio->id);
        if ($acconti === []) {
            return;
        }
        $nonLeggiDue = [];
        $saldi = $immobili->pluck('saldi')->flatten()->filter(fn (Saldo $s) => $s->anagrafica_id !== null && (int) $s->saldo_iniziale > 0 && $s->fornitore_id === null)
            ->sortByDesc('saldo_iniziale');
        foreach ($saldi as $saldo) {
            $a = $acconti[(int) $saldo->anagrafica_id][(int) $saldo->gestione_id] ?? null;
            // La parte versata «per l'esercizio dopo» non è un acconto di questo debito.
            if ($a !== null) {
                $a['saldo'] -= (int) ($a['anno_dopo'] ?? 0);
                $a = $a['saldo'] > 0 ? $a : null;
            }
            $chiave = $saldo->anagrafica_id . '-' . $saldo->gestione_id;
            if ($a === null || isset($nonLeggiDue[$chiave])) {
                continue;
            }
            $nonLeggiDue[$chiave] = true;
            $saldo->acconto_cents = $a['saldo'];
            $saldo->frase_acconto = 'acconto di ' . \App\Helpers\MoneyHelper::format($a['saldo'])
                . ($a['data'] === null ? '' : ($a['quanti'] > 1 ? ' versato dal ' : ' versato il ') . \Carbon\CarbonImmutable::parse($a['data'])->format('d/m/Y'));
        }
    }

    /**
     * Porta al frontend il lucchetto **calcolato**, non il flag grezzo.
     *
     * `Saldo::eBloccato()` è l'autorità dalla beta.33: se il saldo ha un piano risponde
     * `PianoRate::eImmutabile()` — rate emesse o incassi registrati — e solo in assenza di
     * piano ripiega su `is_applicato`. Quel metodo però non arrivava mai a Vue: qui si
     * serializza il model grezzo e `Saldo` non ha `$appends`, quindi il pannello decideva sul
     * booleano nudo. Ma `is_applicato` viene acceso alla **generazione** del piano
     * (`SaldoEsercizioService`), non alla sua emissione: fra i due momenti il server accettava
     * la correzione e l'interfaccia mostrava il lucchetto.
     *
     * Non è solo un'icona di troppo. La modale consiglia «annulla le emissioni e il saldo torna
     * modificabile»: l'annullamento funziona davvero, ma nessuno rimette `is_applicato` a
     * false, quindi l'utente seguiva un'istruzione stampata nell'applicazione senza ottenere
     * niente — ed è il percorso della segnalazione per cui la beta.32 è nata.
     *
     * **Una volta per piano, non per saldo.** `eImmutabile()` fa due `whereHas`: chiamarlo su
     * ogni riga significherebbe due query per saldo su una pagina che ne mostra decine.
     */
    private function esponiLucchettoCalcolato(Collection $immobili): void
    {
        $saldi = $immobili->pluck('saldi')->flatten();

        $piani = PianoRate::whereIn('id', $saldi->pluck('piano_rate_id')->filter()->unique())->get()->keyBy('id');
        $immutabilita = $piani->map(fn (PianoRate $piano): bool => $piano->eImmutabile());
        // Rilievo V9 del giro di verifica della .42: la ragione vera del fermo e il suo rimedio, per i soli piani fermi. Il riquadro
        // diceva «già emesso o con incassi» e consigliava di annullare le emissioni anche a un piano fermo solo per un conguaglio.
        $fermi = $piani->filter(fn (PianoRate $p) => $immutabilita[$p->id])->map(fn (PianoRate $p) => ['perche' => $p->fraseDelFermo(), 'rimedi' => $p->rimediDelFermo(), 'ragioni' => $p->ragioniDelFermo()]);
        // Le righe dell'arretrato delle successioni, in una query: il passaggio caricato con il saldo non porta il registro, che alla
        // pagina non serve.
        $successioni = \App\Models\Gestionale\Subentro::whereIn('id', $saldi->pluck('subentro_id')->filter()->unique())->where('tipo_passaggio', 'successione')
            ->get(['id', 'tipo_passaggio', 'registro']);
        $dellArretrato = $successioni->flatMap(fn ($s) => $s->saldiDellArretrato())->flip();
        // Rilievo GC8 del giro sulle correzioni: le gambe della coppia di una successione con l'arretrato agli eredi non si tolgono con il
        // solo conguaglio, e la modale lo dice.
        $conArretrato = $successioni->filter(fn ($s) => $s->arretratoAgliEredi())->pluck('id')->flip();
        // Ultima revisione (UE7): le righe di passaggi precedenti fra le fonti dell'arretrato di una successione non si tolgono con il
        // loro conguaglio (`AnnullaConguaglioAction` lo rifiuta), e la modale lo dice.
        $fonti = \App\Models\Gestionale\Subentro::where('condominio_id', $immobili->first()?->condominio_id)->where('tipo_passaggio', 'successione')
            ->get(['id', 'tipo_passaggio', 'registro'])->filter(fn ($s) => $s->arretratoAgliEredi())->flatMap(fn ($s) => $s->fontiDellArretrato())->flip();
        // Coda 1115: l'esercizio approvato di ogni chiusura, per i saldi del riporto senza l'esercizio d'origine. Una query.
        $origini = \App\Services\Gestionale\Esercizi\DaDoveVieneIlRiporto::eserciziDelleChiusure($saldi->pluck('chiusura_id'));

        foreach ($saldi as $saldo) {
            // Un `piano_rate_id` che non risolve è un lucchetto orfano: si resta prudenti e
            // si tiene bloccato, esattamente come fa `eBloccato()` senza piano.
            $saldo->e_bloccato = $saldo->piano_rate_id !== null
                ? ($immutabilita[$saldo->piano_rate_id] ?? true)
                : (bool) $saldo->is_applicato;
            // B2 (S5, inv. 19): una gamba della coppia di conguaglio di un passaggio. Stato **a parte** da
            // `e_bloccato`: non è un lucchetto da riaprire né un piano da annullare, e resta vero anche
            // dopo che un piano l'ha assorbita (verifica S5, R4).
            $saldo->e_conguaglio = $saldo->subentro_id !== null;
            // 1.13.0-beta.3: la riga scritta dalla chiusura dell'esercizio (il conguaglio portato nel nuovo). Stato a parte: niente Modifica, Sblocca, Elimina.
            $saldo->e_riporto = $saldo->chiusura_id !== null;
            $saldo->riporto_anno = $saldo->chiusura_id !== null && $saldo->esercizioOrigine !== null ? AggancioDellaGestione::anni($saldo->esercizioOrigine) : null;
            $saldo->frase_del_riporto = $saldo->fraseDelRiporto();
            // Coda 1115: la scritta del riporto porta al conguaglio dell'anno prima, sulla riga della persona; senza persona o esercizio d'origine resta testo.
            $saldo->riporto_href = \App\Services\Gestionale\Esercizi\DaDoveVieneIlRiporto::perIlSaldo($saldo, $origini);
            // 1.11.0-beta.44: fra le righe di un passaggio, quelle dell'arretrato di una successione, che si tolgono solo con il passaggio.
            $saldo->e_arretrato = $dellArretrato->has((int) $saldo->id);
            $saldo->e_conguaglio_con_arretrato = ! $saldo->e_arretrato && $saldo->subentro_id !== null && $conArretrato->has((int) $saldo->subentro_id);
            $saldo->e_fonte_arretrato = $fonti->has((int) $saldo->id);
            $saldo->fermo_del_piano = $saldo->piano_rate_id !== null ? ($fermi[$saldo->piano_rate_id] ?? null) : null;
        }
    }

    /**
     * 1.11.0-beta.53 (Coda 244): il legame di ogni riga a un passaggio (`e_legata`, `passaggio_in_parole`) e, per ogni unità, i passaggi a cui
     * il modale può legare una riga (`passaggi_legabili`): i passaggi padre non annullati la cui famiglia comprende l'unità, con il registro
     * (quelli di prima della 1.11.0-beta.37 non si annullano dal programma, e una riga legata a loro non si toglierebbe), dal più recente
     * registrato. Per ognuno l'id, le parole, i nomi di chi esce e di chi entra, e se il registro ha una parte da regolare a mano su
     * quell'unità: un'informazione, non un filtro. Del passaggio non si manda altro, e il registro resta sul server.
     */
    private function esponiILegami(Collection $immobili, Condominio $condominio): void
    {
        $capi = Subentro::where('condominio_id', $condominio->id)->whereNull('subentro_padre_id')
            ->with(['uscente:id,nome', 'pertinenze:id,subentro_padre_id,immobile_id'])->orderByDesc('id')->get()
            ->filter(fn (Subentro $p) => is_array($p->registro))->values();
        $nomiEntranti = \App\Models\Anagrafica::whereIn('id', $capi->flatMap(fn (Subentro $p) => $p->entranti())->unique()->values()->all() ?: [0])->pluck('nome', 'id');
        $persone = fn (Subentro $p): array => array_values(array_filter(array_map('strval', [
            $p->uscente?->nome ?? ($p->registro['nomi']['uscente'] ?? null),
            ...($p->entranti() !== []
                ? array_map(fn (int $id) => $nomiEntranti[$id] ?? null, $p->entranti())
                : [$p->registro['nomi']['entrante'] ?? null]),
        ]), fn (string $n) => $n !== ''));
        // Una fermata che non vale più (il conguaglio su cui si era fermata è stato annullato) o che un inizio ha azzerato non lascia una parte
        // da regolare a mano: né nel registro dell'inizio, né in quello del passaggio che l'ha lasciata.
        // Coda 245 (1.11.0-beta.55): anche il resto della regola del piano di un passaggio con la regola del piano, quando la sua strada è il Wallet
        // (`wallet`: tutte le sue persone possono avere una riga in saldi). È la differenza del piano del passaggio (decisione 111.3): «Annulla il
        // conguaglio», della fine di prima o di questo passaggio, non lo toglie.
        $conParteAMano = fn (Subentro $p, int $immobileId): bool => collect(['fermata_dopo_scrivi', 'fermata_risale', 'fermata_ridotta', 'fermata_coinquilino', 'resto_del_piano'])
            ->contains(fn (string $chiave) => collect($p->registro[$chiave] ?? [])->contains(fn ($f) => is_array($f) && (int) ($f['immobile_id'] ?? 0) === $immobileId
                && ($chiave === 'resto_del_piano' ? ! empty($f['wallet'])
                    : ! FermataDopoScrivi::fineSenzaConguaglio($f) && ! FermataDopoScrivi::nienteDaRegolare($chiave, $f, $p, $capi))));

        $legati = Subentro::conAnnullati()->whereIn('id', $immobili->pluck('saldi')->flatten()->pluck('passaggio_id')->filter()->unique()->values()->all() ?: [0])->get()
            ->mapWithKeys(fn (Subentro $p) => [(int) $p->id => FermataDopoScrivi::passaggioInParole($p)]);

        foreach ($immobili as $immobile) {
            $id = (int) $immobile->id;
            $immobile->passaggi_legabili = $capi
                ->filter(fn (Subentro $p) => (int) $p->immobile_id === $id || $p->pertinenze->contains(fn (Subentro $f) => (int) $f->immobile_id === $id))
                ->map(fn (Subentro $p) => ['id' => (int) $p->id, 'parole' => FermataDopoScrivi::passaggioInParole($p), 'persone' => $persone($p), 'con_parte_a_mano' => $conParteAMano($p, $id)])
                ->values()->all();
            foreach ($immobile->saldi as $saldo) {
                $saldo->e_legata = $saldo->passaggio_id !== null;
                // Decisione 529: la coppia del versamento di un erede, che il Wallet non cambia (niente matita né cestino, la frase nel titolo).
                $saldo->e_versamento_erede = \App\Services\Gestionale\Accessori\VersamentoDegliEredi::rigaDellaCoppia($saldo);
                $saldo->passaggio_in_parole = $saldo->passaggio_id !== null ? ($legati[(int) $saldo->passaggio_id] ?? null) : null;
            }
        }
    }

    public function store(CreateSaldoRequest $request, Condominio $condominio)
    {
        $validated = $request->validated();

        $esercizioAttivo = $this->getEsercizioCorrente($condominio);

        abort_unless(
            $condominio->immobili()->where('id', $validated['immobile_id'])->exists(),
            403, 'Immobile non appartiene a questo condominio.'
        );
        abort_unless(
            $condominio->gestioni()->where('id', $validated['gestione_id'])->exists(),
            403, 'Gestione non appartiene a questo condominio.'
        );

        $riga = [
            'esercizio_id'   => $esercizioAttivo->id,
            'condominio_id'  => $condominio->id,
            'immobile_id'    => $validated['immobile_id'],
            'anagrafica_id'  => $validated['anagrafica_id'] ?? null,
            'gestione_id'    => $validated['gestione_id'],
            'saldo_iniziale' => $validated['saldo_iniziale'],
            'origine'        => 'manuale',
            'descrizione'    => trim((string) ($validated['descrizione'] ?? '')) ?: null,
        ];
        // L'origine del pregresso, se l'amministratore l'ha dichiarata nel modulo: con chi e quando.
        if (! empty($validated['origine_dichiarata'])) {
            $riga += [
                'origine_dichiarata'    => $validated['origine_dichiarata'],
                'esercizio_origine_id'  => $validated['origine_dichiarata'] === \App\Services\Gestionale\Debiti\OriginePregresso::ESERCIZIO ? (int) $validated['esercizio_origine_id'] : null,
                'origine_dichiarata_da' => $request->user()?->id,
                'origine_dichiarata_il' => now(),
            ];
        }

        if (! empty($validated['passaggio_id'])) {
            $this->scriviLegata($riga, (int) $validated['passaggio_id']);
        } else {
            $this->scriviManuale($riga);
        }

        return back()->with($this->dopoIlSaldo($condominio, (int) $esercizioAttivo->id, 'Saldo aggiunto.', 'Saldo aggiunto.',
            self::doveVaIlSaldo((int) $esercizioAttivo->id, (int) $validated['gestione_id'], (int) $validated['saldo_iniziale'])));
    }

    /**
     * Dove va un saldo scritto a mano quando la gestione ha, nell'esercizio, un piano con rate già emesse (Coda 1112, decisione 1577): quel piano non
     * si ricalcola e non lo prende, e il saldo resta fra i saldi liberi finché lo prende il prossimo piano della gestione che applica i saldi. Null se
     * nessun piano dell'esercizio ha rate emesse: lì il saldo entra nel piano come sempre, quando si crea o si ricalcola.
     *
     * Il caso: dopo «Blocca», Bianchi ha la rata 1 del «Preventivo 2027» già emessa, e si scrive un saldo di − € 50,00. Il messaggio dice che il piano
     * non lo prende e che il credito lo scala il prossimo piano della gestione che applica i saldi, nelle rate che sceglie per i crediti («Crediti
     * pregressi»: la rata 0, la prima, una a scelta, tutte o «A esaurimento», PR 86; o il «Metodo di distribuzione» del piano di «Rendi incassabili
     * questi saldi»: per questo il messaggio non nomina una rata e nemmeno un menu, Coda 1177); le rate restano € 900,00 e € 600,00. Un debito lo chiede quel piano,
     * o subito un piano suo, con «Rendi incassabili questi saldi». «Che applica i saldi», con le parole di `AvvisoSpeseNegative`, perché uno
     * straordinario li prende solo se generato subito (`GeneratePianoRateAction::saldiSiApplicano`). Un piano senza esercizio (quelli di prima della
     * Coda 75) conta se il suo esercizio, letto come lo legge il resto del programma (`CompetenzaDelPiano::esercizioDelPiano`), è quello del saldo.
     */
    public static function doveVaIlSaldo(int $esercizioId, int $gestioneId, int $importo): ?string
    {
        if ($importo === 0) {
            return null;
        }
        $competenza = app(\App\Services\Riparto\CompetenzaDelPiano::class);
        $piani = PianoRate::where('gestione_id', $gestioneId)
            ->where(fn ($q) => $q->where('esercizio_id', $esercizioId)->orWhereNull('esercizio_id'))
            ->whereHas('rate.rateQuote', fn ($q) => $q->whereNotNull('scrittura_contabile_id'))
            ->orderBy('id')->get()
            ->filter(fn (PianoRate $p) => $p->esercizio_id !== null || (int) $competenza->esercizioDelPiano($p)?->id === $esercizioId)
            ->map(fn (PianoRate $p) => '«' . $p->nome . '»')->values();
        if ($piani->isEmpty()) {
            return null;
        }
        $gestione = '«' . Gestione::whereKey($gestioneId)->value('nome') . '»';
        $quali = $piani->count() === 1
            ? 'Il piano ' . $piani->first() . ' ha già rate emesse e non lo prende'
            : 'I piani ' . $piani->slice(0, -1)->implode(', ') . ' e ' . $piani->last() . ' hanno già rate emesse e non lo prendono';
        $cifra = \App\Helpers\MoneyHelper::format(abs($importo));

        return $importo < 0
            ? $quali . ': il credito di ' . $cifra . ' resta fra i saldi liberi, e lo scala il prossimo piano della gestione ' . $gestione
                . ' che applica i saldi, nelle rate che sceglie per i crediti.'
            : $quali . ': il debito di ' . $cifra . ' resta fra i saldi liberi, e lo chiede il prossimo piano della gestione ' . $gestione
                . ' che applica i saldi; per chiederlo subito c\'è «Rendi incassabili questi saldi».';
    }

    /**
     * Coda 743: dopo un saldo scritto, modificato o eliminato, se un piano di ripianamento del debito ereditato mette ora a rate più dello scoperto (un
     * pregresso scritto dopo), il messaggio lo dice con i numeri, come avviso, e il compito del debito torna aperto (`RipianamentoDelDeficit::dopoUnSaldo`):
     * il piano non cambia, decide l'amministratore.
     *
     * @return array<string, mixed>
     */
    private function dopoIlSaldo(Condominio $condominio, ?int $esercizioId, string $fatto, string $fattoConAvviso, ?string $doveVa = null): array
    {
        $avviso = \App\Services\Gestionale\RipianamentoDelDeficit::dopoUnSaldo((int) $condominio->id, $esercizioId);
        // Coda 1112: dove va il saldo, quando il piano dell'esercizio non lo prende, si legge prima dell'avviso del ripianamento, e come avviso.
        $avvisi = array_values(array_filter([$doveVa, $avviso]));

        return $avvisi === [] ? $this->flashSuccess($fatto) : $this->flashWarning($fattoConAvviso . ' ' . implode(' ', $avvisi));
    }

    /**
     * Il saldo scritto a mano: come quello legato, dentro una transazione che blocca l'unità per prima e ripete il controllo del posto (Coda 323:
     * il controllo della richiesta e la scrittura non erano atomici, e due invii quasi insieme scrivevano due saldi).
     *
     * @param array<string, mixed> $riga
     */
    private function scriviManuale(array $riga): void
    {
        DB::transaction(function () use ($riga) {
            Immobile::bloccaPerScrivere([(int) $riga['immobile_id']]);
            $frase = CreateSaldoRequest::fraseDelPostoOccupato(
                (int) $riga['esercizio_id'], (int) $riga['gestione_id'], (int) $riga['immobile_id'], $riga['anagrafica_id'] === null ? null : (int) $riga['anagrafica_id']
            );
            if ($frase !== null) {
                throw ValidationException::withMessages(['anagrafica_id' => $frase]);
            }
            Saldo::create($riga);
        }, 3);
    }

    /**
     * 1.11.0-beta.53 (Coda 244): la riga legata a un passaggio, con il controllo del doppione nella transazione e i blocchi nell'ordine
     * dell'annullamento (`AnnullaPassaggioAction::execute`): prima le unità della famiglia, poi i passaggi, poi i saldi. La famiglia si legge
     * prima della transazione, come fa l'annullamento: le righe figlie nascono solo con il padre e le loro unità non cambiano più. Un passaggio
     * annullato nel frattempo si rifiuta; il doppione (passaggio, persona, gestione, unità ed esercizio) conta solo le righe legate che si
     * possono ancora modificare: una riga ferma in un piano con quote a giornale non impedisce quella che la corregge.
     *
     * @param array<string, mixed> $riga
     */
    private function scriviLegata(array $riga, int $passaggioId): void
    {
        $famiglia = Subentro::conAnnullati()->where(fn ($q) => $q->whereKey($passaggioId)->orWhere('subentro_padre_id', $passaggioId))->pluck('immobile_id', 'id');

        DB::transaction(function () use ($riga, $passaggioId, $famiglia) {
            Immobile::bloccaPerScrivere($famiglia->values());
            $bloccati = Subentro::conAnnullati()->whereIn('id', $famiglia->keys()->all())->lockForUpdate()->get();
            if ($bloccati->firstWhere('id', $passaggioId)?->annullato() ?? true) {
                throw ValidationException::withMessages(['passaggio_id' => CreateSaldoRequest::FRASE_PASSAGGIO_ALTRUI]);
            }
            $doppione = Saldo::where('passaggio_id', $passaggioId)->where('anagrafica_id', $riga['anagrafica_id'])->where('gestione_id', $riga['gestione_id'])
                ->where('immobile_id', $riga['immobile_id'])->where('esercizio_id', $riga['esercizio_id'])->lockForUpdate()->with('pianoRate')->get()
                ->reject(fn (Saldo $x) => $x->eBloccato());
            if ($doppione->isNotEmpty()) {
                throw ValidationException::withMessages(['anagrafica_id' => 'Questa persona ha già un saldo legato a questo passaggio su questa gestione e su questa unità: modifica quello.']);
            }
            Saldo::create($riga + ['passaggio_id' => $passaggioId]);
        }, 3);
    }

    public function update(UpdateSaldoRequest $request, Condominio $condominio, Saldo $saldo)
    {
        // Ownership, muro contabile e appartenenza gestione
        // sono già verificati in UpdateSaldoRequest::after()
        $saldo->update($request->validated());
        // Coda 1112: anche la modifica dice dove va il saldo, se resta libero e il piano dell'esercizio ha rate emesse (il caso: − € 50,00 portato a − € 80,00).
        // Un saldo già di un piano non emesso lo riprende quel piano al ricalcolo, e la gestione non cambia (`UpdateSaldoRequest`).
        $doveVa = ! $saldo->is_applicato && $saldo->piano_rate_id === null && $saldo->esercizio_id !== null
            ? self::doveVaIlSaldo((int) $saldo->esercizio_id, (int) $saldo->gestione_id, (int) $saldo->saldo_iniziale)
            : null;

        return back()->with($this->dopoIlSaldo($condominio, $saldo->esercizio_id === null ? null : (int) $saldo->esercizio_id, 'Saldo aggiornato.', 'Saldo aggiornato.', $doveVa));
    }

    /**
     * Riapre a mano un lucchetto che nessun piano rate rivendica.
     *
     * Serve ai due casi che il sistema non sa risolvere da solo: i saldi bloccati
     * prima della beta.32 (quando il lucchetto non aveva un titolare) e quelli che
     * la migrazione di riparazione lascia deliberatamente chiusi perché più piani
     * della stessa gestione contengono quote di saldo e attribuirli a caso
     * rischierebbe un doppio addebito.
     *
     * Non è una scorciatoia: se il saldo ha un titolare, la strada resta agire sul
     * piano che lo tiene.
     */
    public function sblocca(Condominio $condominio, Saldo $saldo)
    {
        abort_unless($saldo->condominio_id === $condominio->id, 403);
        // 1.13.0-beta.3: la riga scritta dalla chiusura si toglie solo annullando l'approvazione.
        if (($frase = $saldo->fraseDelRiporto()) !== null) {
            throw ValidationException::withMessages(['saldo' => $frase]);
        }
        // Decisione 1105: un saldo di un esercizio approvato o bloccato non cambia più, nemmeno il lucchetto.
        if (($frase = $saldo->fraseDellEsercizio('sblocca')) !== null) {
            throw ValidationException::withMessages(['saldo' => $frase]);
        }

        // I debiti verso fornitori vivono nella stessa tabella con is_applicato=true
        // proprio per restare fuori dai piani rate: non sono lucchetti da aprire.
        abort_if(
            $saldo->fornitore_id !== null,
            403,
            'Questo non è un saldo di un condòmino ma un debito verso un fornitore: non va sbloccato.'
        );

        abort_if(
            $saldo->piano_rate_id !== null,
            403,
            "Questo saldo è intestato al piano rate «{$saldo->pianoRate?->nome}»: per liberarlo agisci su quel piano, non a mano."
        );

        abort_if($saldo->subentro_id !== null, 403, $saldo->dellArretrato()
            ? 'Questa riga fa parte dell\'arretrato di una successione: il lucchetto lo mette e lo toglie il piano che la assorbe.'
            : 'Questa riga fa parte del conguaglio di un passaggio: il lucchetto lo mette e lo toglie il piano che la assorbe.');

        abort_unless($saldo->is_applicato, 400, 'Questo saldo è già libero.');

        $saldo->update(['is_applicato' => false]);

        Log::info('Sblocco manuale di un saldo senza titolare', [
            'saldo_id'       => $saldo->id,
            'gestione_id'    => $saldo->gestione_id,
            'saldo_iniziale' => $saldo->saldo_iniziale,
            'user_id'        => auth()->id(),
        ]);

        // Il flag di gestione è un derivato: va ricalcolato, o resta acceso
        // raccontando un blocco che non c'è più.
        if ($saldo->gestione) {
            $this->saldoService->allineaFlagGestione($saldo->gestione);
        }

        return back()->with($this->flashSuccess('Saldo sbloccato: nessun piano rate lo rivendicava.'));
    }

    public function destroy(Condominio $condominio, Saldo $saldo)
    {
        abort_unless($saldo->condominio_id === $condominio->id, 403);
        // 1.13.0-beta.3: la riga scritta dalla chiusura si toglie solo annullando l'approvazione.
        if (($frase = $saldo->fraseDelRiporto()) !== null) {
            throw ValidationException::withMessages(['saldo' => $frase]);
        }
        // Decisione 1105: l'esercizio del saldo prima delle altre regole (approvato o bloccato non cambia; nel terminato, preso da un piano, dal piano).
        if (($frase = $saldo->fraseDellEsercizio('elimina')) !== null) {
            throw ValidationException::withMessages(['saldo' => $frase]);
        }

        // Decisione 529 (1.12.0-beta.12): la coppia del versamento di un erede sul debito ereditato si toglie solo stornando l'incasso.
        if (\App\Services\Gestionale\Accessori\VersamentoDegliEredi::rigaDellaCoppia($saldo)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['saldo' => \App\Services\Gestionale\Accessori\VersamentoDegliEredi::FRASE_COPPIA_NEL_WALLET]);
        }
        // B2 (inv. 19): una gamba sola della coppia di conguaglio non si cancella — la somma non farebbe
        // più zero. 422 e non 403: è un errore di campo che il pannello sa mostrare, come per «Modifica».
        if ($saldo->dellArretrato()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['saldo' => Saldo::FRASE_ARRETRATO]);
        }
        // Decisione 67 (3): un saldo da cui una successione ha calcolato l'arretrato agli eredi.
        if (($frase = $saldo->fraseFonteDellArretrato()) !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['saldo' => $frase]);
        }
        // Coda 1227: il saldo che «Approva il …» ha contato come già questo conguaglio.
        if (($frase = $saldo->fraseContatoNelRiporto()) !== null) {
            throw ValidationException::withMessages(['saldo' => $frase]);
        }
        if ($saldo->subentro_id !== null && $saldo->subentro?->arretratoAgliEredi()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['saldo' => Saldo::FRASE_CONGUAGLIO_CON_ARRETRATO]);
        }
        if ($saldo->subentro_id !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'saldo' => 'Questa riga fa parte del conguaglio di un passaggio di titolarità (righe di segno opposto che sommano zero): non si cancella da sola. Se le parti hanno regolato diversamente, annulla il conguaglio dallo storico dell\'unità («Passaggi registrati»): toglie tutte le sue righe insieme, con la tua nota.',
            ]);
        }

        // La riga, non la gestione. Il flag `gestioni.saldo_applicato` è un
        // derivato dalla beta.32: usarlo qui come autorità significava vietare
        // di cancellare un saldo LIBERO solo perché un altro saldo della stessa
        // gestione era finito in un piano — cioè impedire la correzione in
        // corso di gestione, che è un bisogno legittimo e diverso.
        abort_if(
            $saldo->eBloccato(),
            403,
            $saldo->pianoRate
                ? "Non puoi eliminare questo saldo: è incluso nel piano rate «{$saldo->pianoRate->nome}», che " . ($saldo->pianoRate->fraseDelFermo() ?? 'non si riscrive più') . '.'
                    . (($rimedi = $saldo->pianoRate->rimediDelFermo()) !== [] ? ' Per eliminarlo: ' . implode('; ', $rimedi) . '.' : '')
                : 'Non puoi eliminare un saldo già applicato a un piano rate.'
        );

        $esercizioId = $saldo->esercizio_id === null ? null : (int) $saldo->esercizio_id;
        $saldo->delete();

        return back()->with($this->dopoIlSaldo($condominio, $esercizioId, 'Saldo rimosso.', 'Saldo rimosso.'));
    }
}