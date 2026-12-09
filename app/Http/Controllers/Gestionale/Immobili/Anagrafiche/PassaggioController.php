<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Immobili\Anagrafiche;

use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Helpers\DateHelper;
use App\Actions\Subentro\AnnullaConguaglioAction;
use App\Actions\Subentro\AnnullaPassaggioAction;
use App\Actions\Subentro\RegistraPassaggiInsiemeAction;
use App\Actions\Subentro\RegistraSubentroAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\Immobile\Anagrafica\CreaAnagraficaNelPassaggioRequest;
use App\Http\Requests\Gestionale\Immobile\Anagrafica\AnteprimaPassaggioRequest;
use App\Http\Resources\Gestionale\Immobili\ImmobileResource;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Subentro;
use App\Models\Immobile;
use App\Models\TitolaritaImmobile;
use App\Services\Subentro\AnteprimaDelGruppo;
use App\Services\Subentro\AnteprimaPassaggio;
use App\Services\Subentro\ProvaASecco;
use App\Traits\HandleFlashMessages;
use App\Traits\HasEsercizio;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Registra passaggio»: la vendita o donazione, l'inizio e la fine di una locazione, l'usufrutto.
 *
 * È il verbo che **conserva** la storia dell'unità, in contrapposizione a «Modifica associazione»
 * che corregge un dato e a «Dissocia» che cancella una riga senza storia (§6.3 di
 * `docs/pertinenze_vendita_locazione.md`, decisione 13 del progetto sul subentro). Chiude il periodo di
 * chi esce al giorno prima, apre quello di chi entra dalla decorrenza, e — se ci sono rate già emesse
 * — propone la coppia di conguaglio a somma zero (D9) **mostrando gli importi prima di scrivere**.
 *
 * Tre ingressi:
 * - `create`: la pagina, con i titolari in corso e le persone del condominio;
 * - `anteprima`: il pannello «Cosa cambierà», calcolato dal server a ogni modifica del modulo
 *   ({@see AnteprimaPassaggio}) — mai lato client;
 * - `store`: la scrittura (`RegistraSubentroAction`, S5): ricalcola il pannello dentro la transazione e
 *   scrive quei numeri; poi torna all'elenco dei titolari con l'avviso verde e le due azioni del §6.4.
 */
class PassaggioController extends Controller
{
    use HandleFlashMessages, HasEsercizio;

    public function create(Request $request, Condominio $condominio, Immobile $immobile): Response
    {
        $this->assicuraUnitaDelCondominio($condominio, $immobile);
        $tipo = (string) $request->query('tipo', 'vendita');
        abort_unless(in_array($tipo, Subentro::TIPI_PASSAGGIO, true), 404);

        $immobile->loadMissing(['palazzina', 'scala', 'tipologiaImmobile', 'pertinenzaDi'])->loadCount('pertinenze');
        $esercizio = $this->getEsercizioCorrente($condominio);
        $oggi = DateHelper::oggiUtenteImmutable();

        $titolari = $immobile->titolarita()->with('anagrafica')->orderBy('data_inizio')->get()
            ->filter(fn (TitolaritaImmobile $t) => $t->inCorsoIl($oggi))
            ->values();

        // Le pertinenze collegate, con chi ne è titolare oggi: la card «Applica lo stesso passaggio
        // anche a» le propone con le caselle **non spuntate** (D5 di pertinenze).
        $pertinenze = $immobile->pertinenze()->with('titolarita.anagrafica')->get()
            ->map(fn (Immobile $p) => [
                'id' => $p->id,
                'nome' => $p->nome,
                'etichetta' => $p->etichetta_estesa,
                'titolari' => $p->titolarita->filter(fn ($t) => $t->inCorsoIl($oggi))
                    ->map(fn ($t) => ['nome' => $t->anagrafica?->nome, 'tipologia' => $t->tipologia])->values(),
            ])->values();

        // Dal menu di una riga si arriva con `?riga=<id>`: quella riga è già selezionata in «Chi esce», se è
        // fra i candidati del tipo. Un id che non è di questa unità si ignora e basta.
        $rigaPreselezionata = (int) $request->query('riga', 0);
        if ($rigaPreselezionata > 0 && ! $titolari->contains(fn (TitolaritaImmobile $t) => $t->id === $rigaPreselezionata)) {
            $rigaPreselezionata = 0;
        }

        return Inertia::render('gestionale/immobili/anagrafiche/PassaggioNew', [
            'condominio' => $condominio,
            'esercizio' => $esercizio,
            'immobile' => new ImmobileResource($immobile),
            'tipo' => $tipo,
            'rigaPreselezionata' => $rigaPreselezionata ?: null,
            'titolari' => $this->titolariPerIlModulo($titolari),
            // Rilievo HT8: il giorno di oggi dell'utente, per la scheda dell'estinzione prima che la data sia scritta.
            'oggi' => $oggi->toDateString(),
            // Rilievo G6 del giro sulle correzioni della .43: all'estinzione la scheda «Chi torna proprietario pieno» guarda le righe in
            // corso il giorno dell'estinzione, come il server, non quelle di oggi (un'estinzione si registra spesso in ritardo).
            'righeDellEstinzione' => $tipo === 'usufrutto'
                ? $this->titolariPerIlModulo($immobile->titolarita()->with('anagrafica')->whereIn('tipologia', ['nuda_proprietario', 'usufruttuario'])
                    ->orderBy('data_inizio')->get()->filter(fn (TitolaritaImmobile $t) => (bool) $t->attivo)->values(), conCodiceFiscale: false)
                : [],
            // R16 della Fase 1-bis della .50: alla fine di una locazione, anche le righe d'inquilino chiuse, perché la casella «Nessuno» le
            // guardi il giorno scritto, come il pannello (una fine retrodatata con la coinquilina uscita prima di oggi).
            'righeDellaLocazione' => $tipo === 'fine_locazione'
                ? $this->titolariPerIlModulo($immobile->titolarita()->with('anagrafica')->where('tipologia', 'inquilino')
                    ->orderBy('data_inizio')->get()->filter(fn (TitolaritaImmobile $t) => (bool) $t->attivo)->values(), conCodiceFiscale: false)
                : [],
            'anagrafiche' => $condominio->anagrafiche()->orderBy('nome')->get(['anagrafiche.id', 'anagrafiche.nome', 'anagrafiche.codice_fiscale', 'anagrafiche.indirizzo'])
                ->map(fn ($a) => ['id' => $a->id, 'nome' => $a->nome, 'codice_fiscale' => $a->codice_fiscale, 'indirizzo' => $a->indirizzo])->values(),
            'pertinenze' => $pertinenze,
            // Le rate emesse dell'unità sono un fatto che il pannello mostra anche prima di compilare.
            'rateEmesseCount' => $this->rateEmesseCount($immobile),
            // Nella vendita, con almeno un fondo, il pannello dice che i fondi restano al condominio.
            'haFondi' => Cassa::where('condominio_id', $condominio->id)->where('tipo', 'fondo')->exists(),
        ]);
    }

    public function anteprima(AnteprimaPassaggioRequest $request, Condominio $condominio, Immobile $immobile, AnteprimaPassaggio $anteprima): JsonResponse
    {
        $this->assicuraUnitaDelCondominio($condominio, $immobile);
        $dati = $request->datiPassaggio();

        // Decisione 705: più persone che escono insieme, il pannello dalla prova a secco (`AnteprimaDelGruppo`). Anche nella vendita, nella successione e
        // all'estinzione dell'usufrutto di una persona sola: così il pannello rifiuta come la registrazione (le quote di un ruolo oltre 100). Negli altri
        // passaggi le guardie stanno già nella richiesta.
        $pannello = match (true) {
            isset($dati['membri']) => app(AnteprimaDelGruppo::class)->calcola($condominio, $immobile, $dati, $request->user()),
            in_array($dati['tipo'], ['vendita', 'successione'], true) || ($dati['tipo'] === 'usufrutto' && $dati['sottotipo'] === 'estinzione')
                => ProvaASecco::delPassaggio($condominio, $immobile, $dati, $request->user()),
            default => $anteprima->calcola($condominio, $immobile, $dati),
        };
        // Chi esce e che cosa gli resta nel condominio: la scelta «Togli … dal condominio» del modulo. E gli avvisi sui decessi che la richiesta legge
        // senza fermare il passaggio (l'erede con un'estinzione dell'usufrutto prima della successione).
        $pannello['esce_dal_condominio'] = $request->chiEsceDalPassaggio();
        if (isset($pannello['cancello']) && is_array($pannello['cancello'])) {
            $pannello['cancello']['avvisi'] = [...($pannello['cancello']['avvisi'] ?? []), ...$request->avvisiDeiDecessi()];
        }

        return response()->json($pannello);
    }

    /**
     * La scrittura del passaggio (`RegistraSubentroAction`, S5).
     *
     * Gli errori di dominio dell'action sono `ValidationException` sui campi del modulo (riga già chiusa,
     * quota che sfora in un giorno, pertinenza senza chi esce, cancello (1) senza nota): Inertia li mostra
     * sotto il campo, come quelli della Request. Il resto passa dal catch e torna con un errore leggibile.
     *
     * Dopo: l'elenco dei titolari con l'avviso verde e due azioni — «Estratto conto di chi entra» (la pagina
     * esiste e legge `saldi`: mostra il conguaglio appena scritto) e «Scheda di chi entra» (fino alla 1.11.0-beta.46
     * «Aggiorna l'anagrafe»: il registro dell'art. 1130 n. 6 c.c. chiede i dati della persona) — **non** «Scarica
     * l'attestazione» (stampa della v1.16) e **non** la «situazione debitoria dell'unità» del §6.4, che oggi è
     * un endpoint JSON per l'incasso e non una pagina (verifica S5, R14).
     */
    public function store(AnteprimaPassaggioRequest $request, Condominio $condominio, Immobile $immobile, RegistraSubentroAction $action): RedirectResponse
    {
        $this->assicuraUnitaDelCondominio($condominio, $immobile);
        $dati = $request->datiPassaggio();
        // Decisione 705: più persone che escono con lo stesso atto, un passaggio per persona, tutti o nessuno.
        if (isset($dati['membri'])) {
            return $this->registraLInsieme($request, $condominio, $immobile, $dati);
        }

        // Chi esce si toglie dal condominio nella stessa transazione del passaggio: se non riesce, non resta niente a metà.
        try {
            [$esito, $tolti] = DB::transaction(function () use ($action, $condominio, $immobile, $dati, $request) {
                $esito = $action->execute($condominio, $immobile, $dati, $request->user());

                return [$esito, $this->togliDalCondominio($request, $condominio, [$esito['subentro']])];
            });
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\App\Exceptions\Gestionale\RifiutoDellEsercizioDellaData $e) {
            // Il rifiuto della data (1095, 1121 (e)) torna alla pagina sotto il suo codice, con i dati del pulsante «Apri il 2027» (1125), non sotto
            // «passaggio»; niente è stato scritto.
            throw $e->perLaPagina();
        } catch (\Throwable $e) {
            \App\Support\ErroriDiagnosticabili::registra($e, 'Registra passaggio', ['condominio_id' => $condominio->id, 'immobile_id' => $immobile->id]);

            return back()->withErrors(['passaggio' => 'La registrazione non è riuscita e niente è stato scritto. ' . \App\Support\Errori\MessaggioPerLaPagina::di($e, 'PassaggioController@store')]);
        }

        $subentro = $esito['subentro'];
        $anteprima = $esito['anteprima'];
        // Il nuovo titolare che non ha ricevuto la convocazione di un'assemblea già convocata, se all'assemblea vota lui: un compito nell'Action inbox.
        // Dopo il passaggio scritto: se il compito non nasce, il passaggio resta.
        try {
            app(\App\Services\Assemblee\Convocazione\NuovoTitolareNonConvocato::class)->dopoIlPassaggio($subentro);
        } catch (\Throwable $e) {
            \App\Support\ErroriDiagnosticabili::registra($e, 'Nuovo titolare non convocato', ['subentro_id' => $subentro->id]);
        }
        $entranteId = $subentro->anagrafica_entrante_id;
        // La frase del pannello è al futuro («risulterà»): dopo la scrittura si dice il fatto — con la stessa frase
        // per tipo del pannello, portata al presente, non con una frase generica che per l'usufrutto e la
        // fine locazione diceva una cosa falsa (Fase 1-bis, S8-31). 1.11.0-beta.44: «risulta», non «è stato» (un participio
        // con il genere), e anche il plurale dei nudi e degli eredi, che restava al futuro.
        $frase = str_replace(['risulteranno', 'risulterà'], ['risultano', 'risulta'], (string) $anteprima['riferimento']['frase']);
        // La successione nomina come chi entra un erede solo (decisione 65): il messaggio li porta tutti, ognuno con il suo estratto conto.
        $eredi = $subentro->successione()
            ? \App\Models\Anagrafica::whereIn('id', $subentro->entranti())->get(['id', 'nome'])->sortBy(fn ($a) => array_search((int) $a->id, $subentro->entranti(), true))
                ->map(fn ($a) => ['nome' => $a->nome, 'estratto_conto' => route('admin.gestionale.anagrafiche.estratto-conto', ['condominio' => $condominio->id, 'anagrafica' => $a->id])])->values()->all()
            : [];
        // Rilievo L2 della Fase 1-bis della .44: con più eredi, o con l'arretrato, le righe scritte non sono «coppie a debito di chi entra»: per
        // ogni erede il netto di conguaglio e arretrato, dalle righe in saldi del passaggio e delle sue pertinenze.
        // Rilievi GB5 e GB6 del giro sulle correzioni: anche chi è in pari (il defunto in regola: coppia e arretrato si compensano), e la testa
        // secondo ciò che c'è davvero in saldi; per id, non per posizione.
        $perErede = [];
        $perEredeTesta = null;
        if ($subentro->successione() && (count($subentro->eredi()) > 1 || $subentro->arretratoAgliEredi())) {
            $ids = $subentro->pertinenze()->pluck('id')->push($subentro->id)->all();
            $righe = \App\Models\Saldo::whereIn('subentro_id', $ids)->get(['anagrafica_id', 'saldo_iniziale']);
            if ($righe->isNotEmpty()) {
                $netti = $righe->groupBy('anagrafica_id')->map(fn ($g) => (int) $g->sum('saldo_iniziale'));
                $nomi = \App\Models\Anagrafica::whereIn('id', $subentro->entranti())->pluck('nome', 'id');
                foreach ($subentro->entranti() as $id) {
                    $c = (int) ($netti[(int) $id] ?? 0);
                    $nome = $nomi[(int) $id] ?? '?';
                    $perErede[] = $c === 0 ? sprintf('%s in pari', $nome) : sprintf($c < 0 ? '%s a credito di %s' : '%s a debito di %s', \App\Helpers\MoneyHelper::format(abs($c)), $nome);
                }
                $perEredeTesta = match (true) {
                    $subentro->arretratoAgliEredi() => 'Scritto in saldi, per erede, con il conguaglio e l\'arretrato insieme',
                    $subentro->legato() => 'Conguaglio scritto in saldi, per chi riceve l\'unità',
                    default => 'Conguaglio scritto in saldi, per erede',
                };
            }
        }

        // R11 della Fase 1-bis della .50: alla fine di una locazione senza un nuovo inquilino nessuno entra. La coppia è di chi paga al posto
        // dell'inquilino: il riquadro lo nomina, con la sua cifra e il suo estratto conto.
        $alPosto = [];
        if ($subentro->tipo_passaggio === 'fine_locazione' && $entranteId === null && $esito['coppie'] > 0) {
            $righe = \App\Models\Saldo::whereIn('subentro_id', $subentro->pertinenze()->pluck('id')->push($subentro->id)->all())
                ->where('anagrafica_id', '!=', (int) $subentro->anagrafica_uscente_id)->get(['anagrafica_id', 'saldo_iniziale'])
                ->groupBy('anagrafica_id')->map(fn ($g) => (int) $g->sum('saldo_iniziale'))->filter();
            $nomi = \App\Models\Anagrafica::whereIn('id', $righe->keys()->all())->pluck('nome', 'id');
            foreach ($righe as $id => $c) {
                $alPosto[] = ['nome' => (string) ($nomi[$id] ?? '?'), 'frase' => sprintf('%s %s %s', \App\Helpers\MoneyHelper::format(abs($c)), $c < 0 ? 'a credito di' : 'a debito di', $nomi[$id] ?? '?'),
                    'estratto_conto' => route('admin.gestionale.anagrafiche.estratto-conto', ['condominio' => $condominio->id, 'anagrafica' => (int) $id])];
            }
        }

        return to_route('admin.gestionale.immobili.anagrafiche.index', ['condominio' => $condominio->id, 'immobile' => $immobile->id])
            ->with($this->flashSuccess('Passaggio registrato. ' . $frase . $tolti))
            ->with('passaggio_registrato', [
                'subentro_id' => $subentro->id,
                'frase'       => $frase,
                'coppie'      => $esito['coppie'],
                'conguaglio'  => $esito['coppie'] > 0 ? ($anteprima['rate']['conguaglio']['totale_entrante_assoluto_formattato'] ?? null) : null,
                // Decisione 25: con le bozze che passano la coppia può rovesciarsi, e allora il credito è di chi entra.
                'conguaglio_rovesciato' => $esito['coppie'] > 0 && (int) ($anteprima['rate']['conguaglio']['totale_entrante'] ?? 0) < 0,
                'riassegnate' => $esito['riassegnate'] ?? 0,
                'riassegnate_frase' => $this->fraseRiassegnate($anteprima['rate']['conguaglio']['riassegnazione'] ?? [], $subentro->entrante?->nome),
                'rinuncia'    => $subentro->conguaglioRinunciato(),
                // Decisione 72 (1.11.0-beta.48): il conguaglio della successione non scritto, senza un accordo dichiarato.
                'non_scritto' => $subentro->conguaglioNonScritto(),
                'documento'   => $esito['documento']?->name,
                'promemoria'  => $esito['promemoria']?->start_time?->toDateString(),
                'avvisi'      => $esito['avvisi'],
                'entrante'    => $subentro->entrante?->nome,
                'eredi'       => $eredi,
                'per_erede'   => $perErede,
                'per_erede_testa' => $perEredeTesta,
                'al_posto'    => $alPosto,
                // Decisione 705: le persone dei passaggi registrati insieme; qui un passaggio solo.
                'insieme'     => null,
                'azioni'      => [
                    'estratto_conto' => $entranteId ? route('admin.gestionale.anagrafiche.estratto-conto', ['condominio' => $condominio->id, 'anagrafica' => $entranteId]) : null,
                    // Il collegamento apre il modulo di modifica dell'anagrafica, che chiede «Modifica anagrafiche» (decisioni
                    // 137 e 138.1): a chi non lo ha non si manda, e la pagina non mostra né il pulsante né la frase che lo accompagna.
                    'anagrafe'       => $entranteId && $request->user()->can('update', $subentro->entrante)
                        ? route('admin.anagrafiche.edit', ['anagrafica' => $entranteId]) : null,
                ],
            ]);
    }

    /**
     * Dopo il passaggio scritto: chi esce (chi vende, il defunto, il conduttore, l'usufruttuario) e l'amministratore ha scelto di togliere dal
     * condominio (la casella «Togli … dal condominio» del modulo, `AnteprimaPassaggioRequest::chiEsceDalPassaggio`) non è più fra le persone del condominio. Le righe di titolarità e le rate restano: il debito
     * rimasto si incassa lo stesso (`Anagrafica::delCondominio`), e il registro delle modifiche tiene il legame tolto. Chi è stato tolto si scrive anche
     * nel registro del passaggio di chi esce (`tolti_dal_condominio`): l'annullamento del passaggio lo rimette (`AnnullaPassaggioAction::rimetti`). La
     * frase per il messaggio, vuota se nessuno.
     *
     * @param list<Subentro> $passaggi i passaggi appena scritti (uno, o quelli registrati insieme)
     */
    private function togliDalCondominio(AnteprimaPassaggioRequest $request, Condominio $condominio, array $passaggi): string
    {
        $ids = array_values(array_unique(array_map('intval', (array) ($request->validated()['togli_dal_condominio'] ?? []))));
        if ($ids === []) {
            return '';
        }
        $persone = Anagrafica::whereIn('id', $ids)->orderBy('nome')->get();
        $tabella = (new Subentro())->getTable();
        foreach ($persone as $persona) {
            $prima = $persona->condomini()->whereKey($condominio->id)->exists();
            // Il passaggio di chi esce; con un passaggio solo, quello. Il suo registro tiene chi è stato tolto, nello stesso lavoro del legame.
            $suo = collect($passaggi)->first(fn (Subentro $p) => (int) $p->anagrafica_uscente_id === (int) $persona->id) ?? $passaggi[0];
            RegistroModifiche::legame($persona, 'condomini', 'Condomini', function () use ($persona, $condominio, $prima, $suo, $tabella) {
                $persona->condomini()->detach($condominio->id);
                if ($prima) {
                    $registro = json_decode((string) DB::table($tabella)->where('id', $suo->id)->value('registro'), true) ?: [];
                    $registro['tolti_dal_condominio'] = array_values(array_unique([...(array) ($registro['tolti_dal_condominio'] ?? []), (int) $persona->id]));
                    DB::table($tabella)->where('id', $suo->id)->update(['registro' => json_encode($registro)]);
                }
            });
        }
        $nomi = $persone->pluck('nome')->map(fn ($n) => (string) $n)->all();
        $ultimo = array_pop($nomi);
        $chi = $nomi === [] ? $ultimo : implode(', ', $nomi) . ' e ' . $ultimo;

        return $persone->count() > 1
            ? sprintf(' %s non sono più fra le persone del condominio: le loro rate rimaste si incassano lo stesso.', $chi)
            : sprintf(' %s non è più fra le persone del condominio: le sue rate rimaste si incassano lo stesso.', $chi);
    }

    /**
     * Decisione 705: la scrittura dei passaggi registrati insieme (`RegistraPassaggiInsiemeAction`), poi l'elenco dei titolari con il riquadro verde
     * dell'insieme: la frase per tutte, la coppia di ciascuna di chi esce con il suo estratto conto, il totale di chi entra. Il compito del nuovo titolare
     * non convocato nasce una volta, con l'ultimo passaggio.
     *
     * @param array<string, mixed> $dati
     */
    private function registraLInsieme(AnteprimaPassaggioRequest $request, Condominio $condominio, Immobile $immobile, array $dati): RedirectResponse
    {
        // Come per un passaggio solo: chi vende si toglie dal condominio nella stessa transazione dei passaggi.
        try {
            [$esito, $tolti] = DB::transaction(function () use ($condominio, $immobile, $dati, $request) {
                $esito = app(RegistraPassaggiInsiemeAction::class)->execute($condominio, $immobile, $dati, $request->user());

                return [$esito, $this->togliDalCondominio($request, $condominio, $esito['passaggi'])];
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (\App\Exceptions\Gestionale\RifiutoDellEsercizioDellaData $e) {
            // Come per un passaggio solo: il rifiuto della data sotto il suo codice (1125).
            throw $e->perLaPagina();
        } catch (\Throwable $e) {
            \App\Support\ErroriDiagnosticabili::registra($e, 'Registra passaggi insieme', ['condominio_id' => $condominio->id, 'immobile_id' => $immobile->id]);

            return back()->withErrors(['passaggio' => 'La registrazione non è riuscita e niente è stato scritto. ' . \App\Support\Errori\MessaggioPerLaPagina::di($e, 'PassaggioController@registraLInsieme')]);
        }

        try {
            app(\App\Services\Assemblee\Convocazione\NuovoTitolareNonConvocato::class)->dopoIlPassaggio($esito['ultimo']);
        } catch (\Throwable $e) {
            \App\Support\ErroriDiagnosticabili::registra($e, 'Nuovo titolare non convocato', ['subentro_id' => $esito['ultimo']->id]);
        }

        /** @var list<Subentro> $passaggi */
        $passaggi = $esito['passaggi'];
        $primo = $esito['subentro'];
        $pannelli = array_map(fn (array $e) => $e['anteprima'], $esito['esiti']);
        $gruppo = app(AnteprimaDelGruppo::class)->componi($condominio, $immobile, $dati, $pannelli);
        $frase = str_replace(['risulteranno', 'risulterà'], ['risultano', 'risulta'], (string) $gruppo['riferimento']['frase']);
        $entranteId = $primo->anagrafica_entrante_id;
        $entrante = $primo->entrante?->nome;

        // Le righe scritte in saldi da ciascun passaggio e dalle sue pertinenze: la coppia di chi esce, per persona, e il totale di chi entra.
        $perPassaggio = collect($passaggi)->mapWithKeys(fn (Subentro $p) => [(int) $p->id => $p->pertinenze()->pluck('id')->push($p->id)->map(fn ($id) => (int) $id)->all()]);
        $righe = \App\Models\Saldo::whereIn('subentro_id', $perPassaggio->flatten()->all())->get(['subentro_id', 'anagrafica_id', 'saldo_iniziale']);
        $coppie = (int) array_sum(array_map(fn (array $e) => (int) $e['coppie'], $esito['esiti']));
        $totaleEntrante = (int) $righe->where('anagrafica_id', $entranteId)->sum('saldo_iniziale');
        $insieme = [];
        foreach ($passaggi as $i => $p) {
            $nome = (string) ($p->uscente?->nome ?? ($p->registro['nomi']['uscente'] ?? '?'));
            $c = (int) $righe->whereIn('subentro_id', $perPassaggio[(int) $p->id])->where('anagrafica_id', (int) $p->anagrafica_uscente_id)->sum('saldo_iniziale');
            $insieme[] = [
                'nome' => $nome,
                'quota' => round((float) ($dati['membri'][$i]['quota'] ?? 0), 2),
                'frase_conguaglio' => $c === 0 ? null : sprintf('%s %s %s', \App\Helpers\MoneyHelper::format(abs($c)), $c < 0 ? 'a credito di' : 'a debito di', $nome),
                'estratto_conto' => $p->anagrafica_uscente_id ? route('admin.gestionale.anagrafiche.estratto-conto', ['condominio' => $condominio->id, 'anagrafica' => (int) $p->anagrafica_uscente_id]) : null,
            ];
        }

        return to_route('admin.gestionale.immobili.anagrafiche.index', ['condominio' => $condominio->id, 'immobile' => $immobile->id])
            ->with($this->flashSuccess(sprintf('%d passaggi registrati insieme. %s', count($passaggi), $frase) . $tolti))
            ->with('passaggio_registrato', [
                'subentro_id' => $primo->id,
                'frase'       => $frase,
                'coppie'      => $coppie,
                'conguaglio'  => $coppie > 0 ? \App\Helpers\MoneyHelper::format(abs($totaleEntrante)) : null,
                'conguaglio_rovesciato' => $coppie > 0 && $totaleEntrante < 0,
                'riassegnate' => (int) array_sum(array_map(fn (array $e) => (int) ($e['riassegnate'] ?? 0), $esito['esiti'])),
                'riassegnate_frase' => $this->fraseRiassegnateDellInsieme($pannelli, $entrante),
                'rinuncia'    => $primo->conguaglioRinunciato(),
                'non_scritto' => false,
                'documento'   => $esito['documento']?->name,
                'promemoria'  => null,
                'avvisi'      => $esito['avvisi'],
                'entrante'    => $entrante,
                'eredi'       => [],
                'per_erede'   => [],
                'per_erede_testa' => null,
                'al_posto'    => [],
                'insieme'     => $insieme,
                'azioni'      => [
                    'estratto_conto' => $entranteId ? route('admin.gestionale.anagrafiche.estratto-conto', ['condominio' => $condominio->id, 'anagrafica' => $entranteId]) : null,
                    'anagrafe'       => $entranteId && $request->user()->can('update', $primo->entrante)
                        ? route('admin.anagrafiche.edit', ['anagrafica' => $entranteId]) : null,
                ],
            ]);
    }

    /**
     * Decisione 705: «Le 2 quote in bozza della rata del 5 dicembre 2026 del piano «Preventivo 2026» sono passate a Luca Toscani»: le bozze passate da tutti
     * i passaggi dell'insieme, piano per piano, dette al passato.
     *
     * @param list<array<string, mixed>> $pannelli
     */
    private function fraseRiassegnateDellInsieme(array $pannelli, ?string $entrante): ?string
    {
        $bozze = collect($pannelli)->flatMap(fn (array $p) => (array) ($p['rate']['conguaglio']['bozze_riassegnate'] ?? []));
        if ($bozze->isEmpty()) {
            return null;
        }
        $parti = $bozze->groupBy('piano_rate_id')->map(function ($g) {
            $quote = $g->count();
            $rate = $g->pluck('rata_id')->unique()->count();
            $piano = (string) $g->first()['piano'];
            $giorno = CarbonImmutable::parse((string) $g->min('scadenza'))->locale('it')->translatedFormat('j F Y');

            return match (true) {
                $quote === 1 => sprintf('la quota in bozza della rata del %s del piano «%s» è passata', $giorno, $piano),
                $rate === 1 => sprintf('le %d quote in bozza della rata del %s del piano «%s» sono passate', $quote, $giorno, $piano),
                default => sprintf('le %d quote in bozza di %d rate del piano «%s» sono passate', $quote, $rate, $piano),
            };
        })->values()->all();

        return ucfirst(implode('; ', $parti)) . sprintf(' %s: è cambiato l\'intestatario, non l\'importo.', \App\Services\Subentro\FrasiObbligati::a($entrante ?? 'chi entra'));
    }

    /**
     * «Le 8 rate in bozza del piano «Preventivo 2026» sono passate a Bianchi Anna»: la stessa cosa che il pannello
     * diceva al futuro, detta al passato dopo la scrittura (decisione 25). «ad» davanti a un nome che comincia per A, in ogni passaggio.
     *
     * @param list<array{piano: string, n: int}> $riassegnazione
     */
    private function fraseRiassegnate(array $riassegnazione, ?string $entrante): ?string
    {
        if ($riassegnazione === []) {
            return null;
        }
        $parti = array_map(fn ($r) => $r['n'] === 1
            ? sprintf('la rata in bozza del piano «%s» è passata', $r['piano'])
            : sprintf('le %d rate in bozza del piano «%s» sono passate', $r['n'], $r['piano']), $riassegnazione);

        return ucfirst(implode('; ', $parti)) . sprintf(' %s: è cambiato l\'intestatario, non l\'importo.', \App\Services\Subentro\FrasiObbligati::a($entrante ?? 'chi entra'));
    }

    /**
     * La copia autentica del titolo, registrata **dopo** il passaggio (S6, voce 7). Da quel giorno chi ha
     * venduto è liberato per i contributi successivi (art. 63 co. 5 disp. att. c.c.), e la frase «finché non
     * la ricevi» del vademecum si spegne da sola: il testo si ricalcola dai fatti, non si riscrive. Nella vendita con
     * riserva d'usufrutto chi vende non è liberato (decisione 28.3): resta usufruttuario.
     */
    public function copiaAutentica(Request $request, Condominio $condominio, Immobile $immobile, Subentro $subentro): RedirectResponse
    {
        abort_unless((int) $subentro->immobile_id === (int) $immobile->id && (int) $subentro->condominio_id === (int) $condominio->id, 404);
        // Solo dal passaggio padre: la data si propaga alle pertinenze, e da un figlio non deve poter divergere (verifica S6, R12).
        abort_unless($subentro->subentro_padre_id === null, 404);
        // Il binding trova anche un passaggio annullato (beta.37): una seconda scheda rimasta aperta riceve il rifiuto nel
        // messaggio della pagina, prima della validazione, perché lo storico ricaricato non mostra più il campo della data.
        if ($subentro->annullato()) {
            return back()->with($this->flashError('Questo passaggio è stato annullato: la copia autentica non si registra più.'));
        }

        $dati = $request->validate([
            // «Oggi» nel fuso dell'utente, non del server (verifica S6, R10): fra mezzanotte e le due il giorno è già cambiato solo a Roma.
            'copia_autentica_il' => ['required', 'date', 'before_or_equal:' . \App\Helpers\DateHelper::oggiUtente()],
        ], [
            'copia_autentica_il.required' => 'Indica il giorno in cui il condominio ha ricevuto la copia autentica.',
            'copia_autentica_il.before_or_equal' => 'La copia autentica non può essere stata ricevuta in un giorno futuro.',
        ]);

        if ($subentro->tipo_passaggio !== 'vendita') {
            return back()->with($this->flashError('La copia autentica del titolo riguarda una vendita o donazione: questo passaggio non la prevede.'));
        }

        // Una data sola per il passaggio e le sue pertinenze: le righe `subentri` figlie la ricevono insieme (verifica S6, R12). Decisione 705: la copia
        // autentica dell'atto è una sola anche per i passaggi registrati insieme, e vale per tutti (la pagina la chiede sul primo).
        $giorno = CarbonImmutable::parse($dati['copia_autentica_il'])->toDateString();
        $membri = $subentro->membriDellInsieme();
        RegistroModifiche::durante(
            Gesto::su('condominio', 'passaggio', (int) $membri->first()->id, 'Passaggio dell\'unità ' . $immobile->etichetta)->nelCondominio($condominio)
                ->scheda('immobile', (int) $immobile->id)
                ->riepilogo('Copia autentica del titolo registrata, del ' . CarbonImmutable::parse($giorno)->format('d/m/Y')
                    . ($membri->count() > 1 ? sprintf(', per i %d passaggi registrati insieme', $membri->count()) : ''))
                ->rimando('passaggio', (int) $membri->first()->id, 'Passaggio dell\'unità ' . $immobile->etichetta),
            function () use ($membri, $giorno) {
                foreach ($membri as $membro) {
                    $membro->update(['copia_autentica_il' => $giorno]);
                    $membro->pertinenze()->update(['copia_autentica_il' => $giorno]);
                }
            });
        if ($membri->count() > 1) {
            $nomi = $membri->map(fn (Subentro $m) => (string) ($m->uscente?->nome ?? 'chi ha venduto'))->values()->all();
            $elenco = count($nomi) === 1 ? $nomi[0] : implode(', ', array_slice($nomi, 0, -1)) . ' e ' . end($nomi);
            $il = CarbonImmutable::parse($giorno)->locale('it')->translatedFormat('j F Y');

            return back()->with($this->flashSuccess($subentro->riservaUsufrutto()
                ? sprintf('Copia autentica registrata per i %d passaggi registrati insieme, ricevuta il %s: per i contributi successivi la liberazione non vale per %s, perché conservano l\'usufrutto e rispondono in solido con il nudo proprietario (art. 67 ult. co. disp. att. c.c.).', $membri->count(), $il, $elenco)
                : sprintf('Copia autentica registrata per i %d passaggi registrati insieme: dal %s la liberazione verso il condominio per i contributi successivi vale per %s (art. 63 co. 5 disp. att. c.c.).', $membri->count(), $il, $elenco)));
        }

        // Vendita con riserva d'usufrutto (decisione 28.3, testi T1 della Fase 1-bis della beta.38): la copia si registra
        // come per ogni vendita, ma non libera chi vende, che resta usufruttuario: lo dice come il vademecum (`FrasiObbligati`).
        if ($subentro->riservaUsufrutto()) {
            return back()->with($this->flashSuccess(sprintf(
                'Copia autentica registrata, ricevuta il %s: per i contributi successivi %s non è liberato, perché resta usufruttuario e risponde in solido con il nudo proprietario (art. 67 ult. co. disp. att. c.c.).',
                CarbonImmutable::parse($giorno)->locale('it')->translatedFormat('j F Y'),
                $subentro->uscente?->nome ?? 'chi ha venduto',
            )));
        }

        return back()->with($this->flashSuccess(sprintf(
            'Copia autentica registrata: dal %s %s è liberato verso il condominio per i contributi successivi (art. 63 co. 5 disp. att. c.c.).',
            CarbonImmutable::parse($dati['copia_autentica_il'])->locale('it')->translatedFormat('j F Y'),
            $subentro->uscente?->nome ?? 'chi ha venduto',
        )));
    }

    /**
     * Annulla un passaggio registrato (1.11.0-beta.37, decisione 27): l'ultimo dell'unità, a rate intatte, rileggendo il
     * suo registro al contrario. Le regole e i motivi del rifiuto stanno nell'action; qui si traducono in un 422 sulla
     * chiave `passaggio`, che lo storico mostra, e nel messaggio finale con ciò che resta da fare.
     */
    public function annulla(Request $request, Condominio $condominio, Immobile $immobile, Subentro $subentro, AnnullaPassaggioAction $action): RedirectResponse
    {
        abort_unless((int) $subentro->immobile_id === (int) $immobile->id && (int) $subentro->condominio_id === (int) $condominio->id, 404);
        // Una seconda scheda rimasta aperta: lo storico ricaricato mostra l'annullato senza modulo, quindi il rifiuto va nel
        // messaggio della pagina e non sotto un campo che non c'è più.
        if ($subentro->annullato()) {
            return back()->with($this->flashError('Questo passaggio è già stato annullato.'));
        }

        $dati = $request->validate([
            'nota_annullamento' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'nota_annullamento.required' => 'Scrivi perché annulli il passaggio: la nota resta nello storico.',
            'nota_annullamento.min' => 'La nota deve avere almeno dieci caratteri.',
        ]);

        try {
            $esito = $action->execute($subentro, $dati['nota_annullamento'], $request->user());
        } catch (ValidationException $e) {
            // Due conferme quasi insieme (due schede, due utenti): la seconda ha passato il controllo qui sopra, ha aspettato
            // la prima sotto lock e l'ha trovata annullata. Stesso messaggio della richiesta in sequenza: lo storico
            // ricaricato non ha più il modulo sotto cui mostrare l'errore (giro di verifica, C-R8).
            if ($subentro->fresh()?->annullato()) {
                return back()->with($this->flashError('Questo passaggio è già stato annullato.'));
            }
            throw $e;
        }

        // Il compito del nuovo titolare non convocato, se c'era, si chiude: il passaggio non c'è più. Decisione 705: con l'insieme, i compiti di tutti i
        // passaggi annullati (il compito nasce con l'ultimo, e si può annullare dall'id di uno qualsiasi).
        foreach ($subentro->membriDellInsieme(conAnnullati: true) as $membro) {
            app(\App\Services\Assemblee\Convocazione\NuovoTitolareNonConvocato::class)->dopoLAnnullamento($membro);
        }

        // Solo ciò che il passaggio aveva davvero toccato: una locazione non sposta rate, una rinuncia non scrive conguaglio. Decisione 705 (rilievo 2 dello
        // scettico della tappa 7): per l'insieme le frasi dell'esito di tutti (`insieme.frasi`), una rata per persona e le righe del conguaglio contate; le
        // somme dell'esito direbbero «Le quote di 2 rate» per una rata con due quote, e «il passaggio» per due.
        $effetti = implode(' ', ($esito['insieme']['frasi'] ?? null) !== null
            ? (array) $esito['insieme']['frasi']
            : AnnullaPassaggioAction::frasiEffetti($esito, $esito['uscente'], $esito['entrante'], true, (bool) ($esito['successione'] ?? false)));
        // Decisione 705: quanti passaggi ha annullato l'azione (più di uno con i passaggi registrati insieme, annullati tutti insieme).
        $quanti = (int) ($esito['passaggi_annullati'] ?? 1);
        [$testa, $coda] = $quanti > 1
            ? [sprintf('%d passaggi annullati insieme. ', $quanti), ' Restano nello storico, con la tua nota.']
            : ['Passaggio annullato. ', ' Resta nello storico, con la tua nota.'];
        if ($esito['avvisi'] === []) {
            return back()->with($this->flashSuccess($testa . $effetti . $coda));
        }

        // Un avviso è una cosa ancora da fare: va in testa, in un messaggio che non si chiude da solo. Un successo si chiude
        // dopo sei secondi, e la scheda dello storico resta aperta sopra la pagina (giro di verifica, L-R1).
        return back()->with($this->flashWarning($testa . implode(' ', $esito['avvisi']) . ' ' . $effetti . $coda));
    }

    /**
     * Annulla il conguaglio di un passaggio (S6, voce 8): toglie insieme le righe di `saldi` del passaggio e
     * delle sue pertinenze, con una nota che resta. Le regole — solo righe libere, somma zero — stanno
     * nell'action; qui si traducono in un 422 sulla chiave `conguaglio`, che lo storico mostra.
     */
    public function annullaConguaglio(Request $request, Condominio $condominio, Immobile $immobile, Subentro $subentro, AnnullaConguaglioAction $action): RedirectResponse
    {
        abort_unless((int) $subentro->immobile_id === (int) $immobile->id && (int) $subentro->condominio_id === (int) $condominio->id, 404);
        if ($subentro->annullato()) {
            return back()->with($this->flashError('Questo passaggio è stato annullato, e il suo conguaglio con lui: non c\'è più niente da annullare.'));
        }

        $dati = $request->validate([
            'nota_annullamento_conguaglio' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'nota_annullamento_conguaglio.required' => 'Scrivi come le parti hanno regolato il conguaglio: la nota resta sul passaggio.',
            'nota_annullamento_conguaglio.min' => 'La nota deve avere almeno dieci caratteri.',
        ]);

        // Decisione 83.2 (1.11.0-beta.50): le fermate dei passaggi registrati dopo su questa coppia non valgono più, e il saldo manuale dal
        // Wallet scritto per loro va rivisto. Lette prima, dette dopo: un avviso, non un rifiuto.
        $fermate = \App\Services\Subentro\FermataDopoScrivi::avvisiDelConguaglio($subentro);
        $tolte = $action->execute($subentro, $dati['nota_annullamento_conguaglio']);
        // Giro stretto della .50 (G8): con le fermate in coda il messaggio dice una cosa ancora da fare (il saldo manuale da rivedere), e
        // va in un avviso che non si chiude da solo, come l'annullamento del passaggio (L-R1).
        $messaggio = $fermate === [] ? 'flashSuccess' : 'flashWarning';

        return back()->with($this->{$messaggio}(sprintf(
            // Decisione 43 (1.11.0-beta.42): annullare il conguaglio vuol dire che le parti hanno regolato fra loro; i piani presi dal
            // passaggio non si riaprono (si riaprono solo annullando il passaggio).
            // Rilievo T1 del giro sulle correzioni: la strada intera della 43 (annullare, registrare di nuovo, ricalcolare); decisione
            // 46: con la cifra che le parti hanno appena dichiarato di aver regolato fra loro.
            // Rilievo T1 del quarto giro: per un passaggio registrato prima della .42 l'ordine è l'altro (decisione 49). Revisione
            // della Fase 2: i movimenti per primi e registrati di nuovo per ultimi; e l'eccezione del piano preso solo per rate
            // «emesse» senza scritture, che senza le righe del conguaglio non è più fermo (`presoSoloInParteDa`).
            'Conguaglio annullato: %d righe tolte dai saldi della gestione. La nota resta sul passaggio. Le quote non cambiano, e i piani che il passaggio ha preso restano com\'erano. %s Allora il condominio addebita %s, e l\'accordo fra le parti%s va rifatto.%s',
            $tolte,
            \App\Models\Gestionale\PianoRate::haIPianiPresi($subentro->fresh())
                ? 'Se uno va ricalcolato: si tolgono prima le sue quote a giornale e i movimenti, se ne ha; poi si annulla il passaggio dallo storico dell\'unità (dall\'ultimo), lo si registra di nuovo e si ricalcola il piano; i movimenti tolti si registrano di nuovo dopo.'
                : 'Se uno va ricalcolato: si annullano prima i movimenti sulle sue quote, se ne ha; poi le emissioni venute dopo il passaggio, se ce ne sono; poi il passaggio, dallo storico dell\'unità (dall\'ultimo); poi le altre emissioni; infine si registra di nuovo il passaggio, si ricalcola il piano e si registrano di nuovo i movimenti. Fa eccezione un piano che questo passaggio aveva preso solo per rate segnate «emesse» senza scritture: senza le righe del conguaglio non è più fermo, e va ricalcolato (senza annullare il passaggio) prima di emettere o di registrare un incasso.',
            $subentro->aChiVannoIGiorni(),
            ($cifra = $subentro->fresh()->regolatoFuoriInParole()) !== null ? ' (' . $cifra . ')' : '',
            $fermate === [] ? '' : ' ' . implode(' ', $fermate),
        )));
    }

    /**
     * «Crea nuova anagrafica» dal dialogo inline di «Registra passaggio», senza lasciare la pagina.
     *
     * Stesse regole di validazione di `AnagraficaController::store()` — sono una volta sola, la richiesta le eredita
     * (`CreaAnagraficaNelPassaggioRequest`) — ma risposta JSON e persona **già associata al condominio**: è la ragione per cui esiste
     * (`anagrafica_condominio` è dove il gestionale legge chi appartiene allo stabile, vedi la nota in
     * `ImmobileAnagraficaController::store()`).
     */
    public function creaAnagrafica(CreaAnagraficaNelPassaggioRequest $request, Condominio $condominio, Immobile $immobile): JsonResponse
    {
        $this->assicuraUnitaDelCondominio($condominio, $immobile);
        $dati = collect($request->validated())->except('condomini')->all();

        // In una transazione: la persona e il suo condominio sono una riga sola «Creata», nel registro del condominio (decisione 554). Senza, la
        // «Creata» si scriverebbe alla fine del salvataggio, senza condomini, e il legame in una riga sua.
        $anagrafica = DB::transaction(function () use ($dati, $condominio) {
            $anagrafica = Anagrafica::create($dati);
            RegistroModifiche::legame($anagrafica, 'condomini', 'Condomini', fn () => $anagrafica->condomini()->syncWithoutDetaching([$condominio->id]));

            return $anagrafica;
        });

        return response()->json([
            'id' => $anagrafica->id,
            'nome' => $anagrafica->nome,
            'codice_fiscale' => $anagrafica->codice_fiscale,
            'indirizzo' => $anagrafica->indirizzo,
        ], 201);
    }

    /**
     * L'unità dell'indirizzo appartiene al condominio dell'indirizzo. Lo garantisce già lo
     * `scopeBindings()` del gruppo; qui si ripete perché il controller fa cose **dopo** il binding — legge
     * un `riga_uscente_id` dal corpo, associa una persona al condominio — e la difesa in profondità è
     * l'unica che resta accesa il giorno che una rotta esce dal vincolo (`RotteAnnidateSenzaGuardiaTest`).
     */
    private function assicuraUnitaDelCondominio(Condominio $condominio, Immobile $immobile): void
    {
        abort_unless((int) $immobile->condominio_id === (int) $condominio->id, 404);
    }

    /**
     * Le righe per il modulo. Giro stretto della .50 (G9): le righe della locazione e dell'estinzione comprendono anche chi è uscito anni
     * prima, e la pagina ne legge solo la persona, il ruolo, la quota e le date: il codice fiscale va solo con i titolari di oggi, che la
     * pagina mostra sotto il nome di chi esce.
     *
     * @return list<array<string, mixed>>
     */
    private function titolariPerIlModulo(Collection $titolari, bool $conCodiceFiscale = true): array
    {
        return $titolari->map(fn (TitolaritaImmobile $t) => [
            'id' => $t->id,
            'anagrafica' => ['id' => $t->anagrafica?->id, 'nome' => $t->anagrafica?->nome]
                + ($conCodiceFiscale ? ['codice_fiscale' => $t->anagrafica?->codice_fiscale] : []),
            'tipologia' => $t->tipologia,
            'quota' => $t->quota,
            'data_inizio' => $t->data_inizio?->toDateString(),
            'data_fine' => $t->data_fine?->toDateString(),
        ])->values()->all();
    }

    private function rateEmesseCount(Immobile $immobile): int
    {
        return \DB::table('rate_quote')
            ->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
            ->where('rate_quote.immobile_id', $immobile->id)
            ->whereExists(\App\Models\Gestionale\Rata::aGiornale())
            ->count();
    }
}
