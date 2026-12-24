<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\PianiConti\Conti;

use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Helpers\MoneyHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\PianoConto\Conto\CreateContoRequest;
use App\Http\Requests\Gestionale\PianoConto\Conto\UpdateContoRequest;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoConto;
use App\Models\Tabella;
use App\Services\Gestionale\BloccoDellaVoce;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException; 
use App\Services\Gestionale\ImportoDellaVoce;
use App\Services\Gestionale\LaVoceSale;
use App\Services\Gestionale\MillesimiConIlTerminato;
use App\Services\Gestionale\MillesimiDellEsercizio;

/**
 * Controller per la gestione delle voci di spesa/entrata (Conti) all'interno del piano dei conti.
 * Gestisce la creazione, l'aggiornamento e l'eliminazione dei conti, inclusa la logica
 * complessa per capitoli, sottoconti e blocchi contabili.
 */
class ContoController extends Controller
{
    use HandleFlashMessages;

    /**
     * Crea una nuova voce di spesa o capitolo nel piano dei conti.
     */
    public function store(CreateContoRequest $request, Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto): RedirectResponse
    {
        // Decisione 1140: dalla pagina dell'esercizio terminato una voce nuova nasce a € 0,00 (l'evento della voce la scrive a € 0,00 nella sua
        // fotografia); con un importo scriverebbe `conti.importo`, il preventivo dell'esercizio dopo. L'importo si scrive dalla pagina dell'in corso.
        if (ImportoDellaVoce::eFermo($esercizio) && ! ($request->validated()['isCapitolo'] ?? false) && MoneyHelper::toCents($request->validated()['importo'] ?? 0) !== 0) {
            throw ValidationException::withMessages(['importo' => ImportoDellaVoce::fraseDelFermo($esercizio)]);
        }

        try {
            DB::beginTransaction();
            $data = $request->validated();
            // L'importo da euro a centesimi una volta sola, qui al confine; la voce nasce dal servizio, la stessa strada di «Crea il piano straordinario».
            $data['importo'] = ($data['isCapitolo'] ?? false) ? 0 : MoneyHelper::toCents($data['importo'] ?? 0);
            \App\Services\Gestionale\CreazioneDellaVoce::crea($condominio, $pianoConto, $data);
            DB::commit();
            return to_route('admin.gestionale.esercizi.piani-conti.show', [$condominio->id, $esercizio->id, $pianoConto->id])
                ->with($this->flashSuccess(__('gestionale.success_create_conto')));
                
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withInput()->with($this->flashError(\App\Support\Errori\MessaggioPerLaPagina::di($e, 'ContoController@store')));
        }
    }

    /**
     * Aggiorna una voce di spesa esistente, applicando i controlli di sicurezza contabile (Accounting Core).
     */
    public function update(UpdateContoRequest $request, Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto, Conto $conto): RedirectResponse
    {
        try {
            DB::beginTransaction();
            // Gesto 7 del registro delle modifiche, voci e tabelle: le tabelle della voce prima, per il campo «Tabelle millesimali».
            $tabelleDellaVocePrima = GestiDelRegistro::tabelleDellaVoce((int) $conto->id);
            $data = $request->validated();
            
            // Estrazione sicura
            $isCapitolo = $data['isCapitolo'] ?? false;
            $isSottoConto = $data['isSottoConto'] ?? false;
            $richiedeGiaVersato = $data['richiedeGiaVersato'] ?? false;

            // FIX bug "voce a zero perde la tabella millesimale": lo stato
            // PERSISTITO prima di questo update è l'unica fonte di verità su
            // se questo conto era già un capitolo. Va letto ORA, prima che
            // $conto->update() più sotto lo sovrascriva.
            $eraGiaCapitolo = (bool) $conto->is_capitolo;

            // Un capitolo che resta capitolo non riscrive l'importo: la sua scheda non lo mostra, e azzerarlo (è un dato delle versioni fino alla 1.9.1)
            // cambierebbe ciò che il motore addebita. Una voce che diventa un capitolo lo porta a zero.
            $nuovoImporto = $isCapitolo ? ($eraGiaCapitolo ? (int) $conto->importo : 0) : MoneyHelper::toCents($data['importo'] ?? 0);

            // Decisione 1138 e Coda 964 (anche approvato e bloccato): dalla pagina dell'esercizio terminato l'importo della voce è quello del suo preventivo (la fotografia), e non si cambia.
            // Salvato uguale (il modale manda l'importo che mostra), `conti.importo` resta quello dell'esercizio in corso.
            if (! $isCapitolo && ImportoDellaVoce::eFermo($esercizio)) {
                if ($nuovoImporto !== ImportoDellaVoce::nellEsercizio($conto, $esercizio)) {
                    throw ValidationException::withMessages(['importo' => ImportoDellaVoce::fraseDelFermo($esercizio)]);
                }
                $nuovoImporto = (int) $conto->importo;
            }
            // Decisione 1140: una voce che diventa capitolo porta a € 0,00 `conti.importo`, cioè il preventivo dell'esercizio dopo; dalla pagina del
            // terminato si rifiuta con la stessa frase.
            if ($isCapitolo && ! $eraGiaCapitolo && ImportoDellaVoce::eFermo($esercizio)) {
                throw ValidationException::withMessages(['isCapitolo' => ImportoDellaVoce::fraseDelFermo($esercizio)]);
            }

            // Guard strutturale: un capitolo con sottoconti non può diventare una voce normale
            if ($isCapitolo === false && $conto->sottoconti()->exists()) {
                throw ValidationException::withMessages([
                    'isCapitolo' => 'Cannot convert to expense: this chapter has subaccounts attached. Please remove or reassign them first.'
                ]);
            }

            // 1. HARD LOCK: una voce che un piano approvato, emesso o chiuso tiene, con la sua riga o con quella di un capitolo sopra di lei, non
            // cambia importo, padre, tipo, tabella né percentuali, non torna voce se è un capitolo, e non si sposta sotto un capitolo che un piano così
            // tiene: il motore la raggiungerebbe in un altro modo, e il piano addebiterebbe un'altra cifra, o ad altre persone. La regola è una sola
            // (`Conto::pianiCheBloccanoLaVoce`): la scheda della voce e le frasi che propongono di correggere una voce la leggono da lì. Il rifiuto dice
            // la strada della bozza (`BloccoDellaVoce`), sotto il primo campo cambiato; se la sola ragione è il padre nuovo, sotto il padre.
            $nuovoPadre = $isSottoConto && ! empty($data['parent_id']) ? (int) $data['parent_id'] : null;
            $padreCambia = $nuovoPadre !== ($conto->parent_id === null ? null : (int) $conto->parent_id);
            $tipoCambia = Conto::segnoDelTipo((string) $data['tipo']) !== Conto::segnoDelTipo((string) $conto->tipo);
            // Una voce che diventa un capitolo porta l'importo a zero: anche quello è un cambio dell'importo.
            $importoCambia = $nuovoImporto != $conto->importo;
            $tornaVoce = $eraGiaCapitolo && ! $isCapitolo;

            /*
             * Quante tabelle millesimali sono collegate a questa voce, **prima** di toccarla.
             *
             * Serve al blocco qui sopra e al ramo più sotto: la scheda di modifica ne conosce una sola, quindi su una
             * voce che ne ha più d'una non è in grado di rappresentare ciò che c'è.
             */
            $tabelleCollegate = DB::table('conto_tabella_millesimale')
                ->where('conto_id', $conto->id)
                ->count();
            $campoDellaTabella = $this->campoDellaTabellaCheCambia($conto, $data, (bool) $isCapitolo, $eraGiaCapitolo, $tabelleCollegate);

            if ($importoCambia || $tipoCambia || $padreCambia || $tornaVoce || $campoDellaTabella !== null) {
                $tengonoLaVoce = Conto::pianiCheBloccanoLaVoce([(int) $conto->id])[(int) $conto->id] ?? [];
                // Decisione 1122: quando cambia solo l'importo, il blocco conta i piani dell'esercizio in corso. Un piano di un esercizio fotografato legge
                // il suo preventivo dalla fotografia, e l'importo nuovo (il preventivo dell'esercizio dopo) non lo tocca.
                // Coda 956 (scettico B1): per la tabella, il coefficiente e le percentuali lo stesso, con la fotografia dei millesimi della voce. Il tipo, il
                // padre e il capitolo che torna voce non sono fotografati, e il piano di ogni esercizio li tiene. Un piano è fuori dal blocco se lo è per ogni
                // cosa che il salvataggio cambia (l'importo e la tabella, insieme).
                if (! $tipoCambia && ! $padreCambia && ! $tornaVoce) {
                    $idDeiPiani = array_map(fn (array $p) => (int) $p['id'], $tengonoLaVoce);
                    $fuori = array_values(array_intersect(
                        $importoCambia ? ImportoDellaVoce::pianiFuoriDalBlocco($idDeiPiani) : $idDeiPiani,
                        $campoDellaTabella !== null ? MillesimiDellEsercizio::pianiFuoriDalBlocco((int) $conto->id, $idDeiPiani) : $idDeiPiani,
                    ));
                    $tengonoLaVoce = array_values(array_filter($tengonoLaVoce, fn (array $p) => ! in_array((int) $p['id'], $fuori, true)));
                }
                // Un padre nuovo che sta già sopra la voce è nella sua catena: i piani che lo tengono tengono già lei.
                $tengonoIlPadre = $padreCambia && $nuovoPadre !== null && ! in_array($nuovoPadre, Conto::catene([(int) $conto->id])[(int) $conto->id], true)
                    ? (Conto::pianiCheBloccanoLaVoce([$nuovoPadre])[$nuovoPadre] ?? [])
                    : [];

                // Coda 962 (decisione 1351, «La voce sale»): se cambia solo l'importo e ogni piano che tiene la voce la tiene con la sua riga e la sua
                // cifra, il preventivo si può alzare (e riportare giù fino a ciò che le rate chiedono): il piano non cambia, chiede la sua copia, e
                // nessuna quota si muove. Sotto quella cifra non si scende: lo ferma il blocco elastico qui sotto. Tutto il resto resta com'era.
                if ($tengonoLaVoce !== [] && $tengonoIlPadre === [] && $importoCambia && ! $tipoCambia && ! $padreCambia && ! $tornaVoce && $campoDellaTabella === null
                    && LaVoceSale::minimoDellaVoceCheSale((int) $conto->id) !== null) {
                    $tengonoLaVoce = [];
                }

                if ($tengonoLaVoce !== [] || $tengonoIlPadre !== []) {
                    // Un capitolo che torna voce si rifiuta sotto «isCapitolo» con la frase del capitolo, anche se la scheda gli scrive un importo: l'importo
                    // nuovo è una conseguenza del cambio, non la ragione del rifiuto.
                    $campo = $tengonoLaVoce === [] ? 'parent_id' : match (true) {
                        $tornaVoce => 'isCapitolo',
                        $importoCambia => 'importo',
                        $tipoCambia => 'tipo',
                        $padreCambia => 'parent_id',
                        default => $campoDellaTabella,
                    };

                    // Lanciamo un'eccezione di validazione così Inertia la mostra in rosso sotto il campo cambiato
                    throw ValidationException::withMessages([
                        $campo => BloccoDellaVoce::rifiutoDellaModifica(
                            $tengonoLaVoce,
                            $tengonoIlPadre === [] ? null : (string) Conto::query()->whereKey($nuovoPadre)->value('nome'),
                            $tengonoIlPadre,
                            $campo === 'isCapitolo',
                            // Coda 962: la voce che può salire lo dice nella frase, e l'importo non è fra le cose ferme.
                            $tengonoLaVoce !== [] && ! in_array($campo, ['importo', 'isCapitolo'], true) ? LaVoceSale::minimoDellaVoceCheSale((int) $conto->id) : null,
                        ),
                    ]);
                }
            }

            // CONTROLLI DI SICUREZZA: Scattano solo se l'utente tenta di modificare l'importo di una spesa
            if (! $isCapitolo && $importoCambia) {

                // 2. SOFT LOCK (Blocco Elastico): Impedisce di scendere sotto la soglia già impegnata.
                // Usiamo il pattern di Fallback: se l'importo in pivot è NULL, usiamo l'intero importo del conto.
                // Anche questo blocco conta solo i piani dell'esercizio in corso (decisione 1122).
                $righeImpegnate = DB::table('piano_rate_capitoli')->where('conto_id', $conto->id)->get();
                $fuori = ImportoDellaVoce::pianiFuoriDalBlocco($righeImpegnate->pluck('piano_rate_id')->map(fn ($id) => (int) $id)->unique()->values()->all());
                $impegnato = $righeImpegnate
                    ->reject(fn ($row) => in_array((int) $row->piano_rate_id, $fuori, true))
                    ->sum(function ($row) use ($conto) {
                        return $row->importo !== null ? (int) $row->importo : $conto->importo;
                    });

                if ($nuovoImporto < $impegnato) {
                    $giaPianificato = number_format($impegnato / 100, 2, ',', '.');
                    throw ValidationException::withMessages([
                        'importo' => "La voce non può scendere sotto € $giaPianificato: è quanto chiedono già le rate dei piani."
                    ]);
                }

            }

            // Coda 956 (decisioni 1281 e 1288): se la scheda cambia la tabella o le percentuali della voce, con un esercizio non in corso chiede da quando
            // valgono, come le altre tre strade (`MillesimiConIlTerminato`). Prima di scrivere la voce: i dati di prima si fotografano e si leggono qui.
            $terminato = $campoDellaTabella === null ? null
                : MillesimiConIlTerminato::apri((int) $condominio->id, $request->input(MillesimiConIlTerminato::CAMPO), voce: $conto);
            $terminato?->primaDelCambio();

            // Procediamo con l'aggiornamento dei dati
            $conto->update([
                'parent_id'             => $isSottoConto ? ($data['parent_id'] ?? null) : null,
                'is_capitolo'           => $isCapitolo,
                // Un capitolo non versa nulla direttamente (beta.22): non ha senso
                // per lui, resta sempre false a prescindere da cosa arriva dal form.
                'richiede_gia_versato'  => $isCapitolo ? false : $richiedeGiaVersato,
                'conto_contabile_id'    => $this->resolveContoContabileId($condominio->id, $data['tipo_spesa'] ?? 'standard', (string) $data['tipo'], $conto),
                'codice'                => $data['codice'] ?? null,
                'nome'                  => $data['nome'],
                'descrizione'           => $data['descrizione'] ?? null,
                'tipo'                  => $data['tipo'],
                'tipo_spesa'            => $data['tipo_spesa'] ?? 'standard',
                'importo'               => $nuovoImporto,
                'default_fornitore_id'  => $data['default_fornitore_id'] ?? null,
                'note'                  => $data['note'] ?? null,
            ]);

            // Coerenza dati contabili:
            // - Capitolo => nessuna tabella/ripartizione associata
            // - Voce spesa => almeno una tabella e relative ripartizioni
            //
            // FIX bug "voce a zero perde la tabella millesimale": il ramo
            // distruttivo scatta SOLO su una transizione vera (non era
            // capitolo, ora lo diventa) — mai su un resave a parità di stato,
            // che prima cancellava tabella/ripartizioni di una voce reale
            // solo perché isCapitolo veniva (ri)calcolato male a monte.
            if ($isCapitolo && ! $eraGiaCapitolo) {
                $contoTabellaIds = DB::table('conto_tabella_millesimale')
                    ->where('conto_id', $conto->id)
                    ->pluck('id');

                if ($contoTabellaIds->isNotEmpty()) {
                    // Difesa in profondità: c'è REALMENTE qualcosa da perdere.
                    // Non basta che qualcuno (un frontend, una chiamata diretta)
                    // dichiari isCapitolo=true — se questo elimina dati veri,
                    // serve una conferma esplicita e distinta dal solo booleano.
                    // Mai un'eliminazione silenziosa dedotta da una transizione.
                    if (empty($data['confermaConversioneCapitolo'])) {
                        throw ValidationException::withMessages([
                            'isCapitolo' => "Questa voce ha una tabella millesimale e delle ripartizioni collegate: trasformarla in capitolo le eliminerebbe. Conferma esplicitamente per procedere.",
                        ]);
                    }

                    DB::table('conto_tabella_ripartizioni')
                        ->whereIn('conto_tabella_millesimale_id', $contoTabellaIds)
                        ->delete();

                    DB::table('conto_tabella_millesimale')
                        ->where('conto_id', $conto->id)
                        ->delete();
                }
            } elseif (! $isCapitolo && $tabelleCollegate <= 1) {
                /*
                 * ⛔ **Una voce ripartita su PIÙ tabelle non si tocca da qui.** Corretto nella beta.68.
                 *
                 * `ModalModificaConto.vue` legge `tabelle_millesimali[0]` e manda quella: la scheda
                 * conosce **una tabella sola**. Fin qui è un limite. Il difetto era che il blocco
                 * qui sotto — «pulizia delle vecchie tabelle orfane» — cancellava **tutte** le
                 * altre associazioni e le loro ripartizioni: aprire la scheda per correggere un
                 * importo bastava a dimezzare la ripartizione, senza chiedere e senza dire niente.
                 *
                 * Il caso non è esotico, è quello di scuola: **art. 1126 c.c.**, lastrico solare
                 * diviso fra chi ne ha l'uso esclusivo (un terzo) e tutti gli altri (due terzi).
                 * Lo stesso vale per l'art. 1124 sulle scale e per l'ascensore.
                 *
                 * ⚠️ **È lo stesso principio della guardia qui sopra**, sul ramo gemello della
                 * conversione in capitolo: *«mai un'eliminazione silenziosa dedotta da una
                 * transizione»*. Là era già applicato, qui no.
                 *
                 * ⚠️ **La correzione è una rimozione, e si ferma qui di proposito.** Insegnare a
                 * questa scheda a gestire N tabelle è una schermata nuova, cioè una funzione: va
                 * nella 1.11. Quello che non poteva restare è che una schermata distruggesse un
                 * dato che non sa nemmeno mostrare. Nome, importo, note e gerarchia si salvano lo
                 * stesso — è solo la parte che la scheda non sa rappresentare a non venire toccata.
                 *
                 * Nel frattempo una voce su più tabelle si modifica dalla sezione delle tabelle
                 * collegate, che sa farlo da sempre — e la scheda lo dice.
                 *
                 * Il presidio è `tests/Feature/Gestionale/CapitoloSuPiuTabelleNonSiPerdeTest.php`.
                 */
                $tabella = Tabella::query()
                    ->where('id', $data['tabella_millesimale_id'])
                    ->where('condominio_id', $condominio->id)
                    ->first();

                if (!$tabella) {
                    throw ValidationException::withMessages([
                        'tabella_millesimale_id' => 'La tabella millesimale selezionata non è valida'
                    ]);
                }

                // --- INIZIO FIX: PULIZIA DELLE VECCHIE TABELLE ORFANE ---
                $vecchieAssociazioni = DB::table('conto_tabella_millesimale')
                    ->where('conto_id', $conto->id)
                    ->where('tabella_id', '!=', $tabella->id)
                    ->pluck('id');

                if ($vecchieAssociazioni->isNotEmpty()) {
                    // Elimina prima i figli (ripartizioni)
                    DB::table('conto_tabella_ripartizioni')
                        ->whereIn('conto_tabella_millesimale_id', $vecchieAssociazioni)
                        ->delete();
                    
                    // Poi elimina i padri orfani (l'associazione alla vecchia tabella)
                    DB::table('conto_tabella_millesimale')
                        ->whereIn('id', $vecchieAssociazioni)
                        ->delete();
                }
                // --- FINE FIX ---

                $contoTabellaId = DB::table('conto_tabella_millesimale')
                    ->where('conto_id', $conto->id)
                    ->where('tabella_id', $tabella->id)
                    ->value('id');

                if (!$contoTabellaId) {
                    $contoTabellaId = DB::table('conto_tabella_millesimale')->insertGetId([
                        'conto_id' => $conto->id,
                        'tabella_id' => $tabella->id,
                        'coefficiente' => 100.00,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                DB::table('conto_tabella_ripartizioni')
                    ->where('conto_tabella_millesimale_id', $contoTabellaId)
                    ->delete();

                $ripartizioni = [
                    ['soggetto' => 'proprietario', 'percentuale' => $data['percentuale_proprietario'] ?? 0],
                    ['soggetto' => 'inquilino', 'percentuale' => $data['percentuale_inquilino'] ?? 0],
                    ['soggetto' => 'usufruttuario', 'percentuale' => $data['percentuale_usufruttuario'] ?? 0],
                ];

                /*
                 * ⚠️ **Questo controllo mancava, ed era l'anello 3 della catena delle proporzioni.**
                 * Aggiunto nella beta.69.
                 *
                 * Le porte che scrivono `conto_tabella_ripartizioni` sono quattro: `store()` qui
                 * sopra (riga 94), `AssociaTabellaController`, `AggiornaTabellaController` e
                 * `FatturaPassivaService` — che usa una strategia diversa ma altrettanto chiusa,
                 * ripiegando su «proprietario 100» invece di rifiutare. **Solo `update()` scriveva
                 * senza guardare.**
                 *
                 * Cosa costava, misurato con una sonda il 22/08/2026: ripartizioni che dichiarano il
                 * 60% della quota di un'unità facevano addebitare il **100%**, perché la
                 * rinormalizzazione finale del motore assorbiva il resto. Il totale del piano
                 * restava perfettamente uguale al preventivo, quindi nessun controllo contabile
                 * aveva niente da segnalare.
                 *
                 * ⚠️ È la **quarta** volta che una guardia esiste in `store()` e non in `update()`
                 * su questo progetto — dopo il riparto manuale, la capienza del conto in modifica
                 * pagamento e le notifiche della beta.64. Il presidio strutturale è
                 * `tests/Feature/System/RipartizioniValidateSuOgniPortaTest.php`.
                 *
                 * Il motore è stato chiuso lo stesso (`CalcoloQuoteService`, anello 3): questa
                 * riga serve a fermare l'errore **dove lo si commette**, con un messaggio che dice
                 * cosa fare, invece di scoprirlo generando il piano.
                 */
                if (round((float) array_sum(array_column($ripartizioni, 'percentuale')), 2) !== 100.0) {
                    throw new \Exception("La somma delle percentuali deve essere 100%");
                }

                foreach ($ripartizioni as $rip) {
                    if ((float) $rip['percentuale'] > 0) {
                        DB::table('conto_tabella_ripartizioni')->insert([
                            'conto_tabella_millesimale_id' => $contoTabellaId,
                            'soggetto' => $rip['soggetto'],
                            'percentuale' => $rip['percentuale'],
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }

            GestiDelRegistro::scriviTabelleDellaVoce($conto, $tabelleDellaVocePrima, $terminato?->perIlRegistro());
            if ($terminato !== null && ($finestra = $terminato->dopoIlCambio()) !== null) {
                DB::rollBack();

                return MillesimiConIlTerminato::finestraPerLaPagina($finestra);
            }
            DB::commit();
            return to_route('admin.gestionale.esercizi.piani-conti.show', [$condominio->id, $esercizio->id, $pianoConto->id])
                ->with($this->flashSuccess($isCapitolo ? 'Il capitolo è stato aggiornato con successo.' : 'La voce è stata aggiornata con successo.'));
                
        } catch (ValidationException $e) {
            // Se è un errore di validazione (i nostri blocchi), facciamo il rollback e lo rilanciamo 
            // affinché Laravel/Inertia lo gestisca normalmente verso il frontend.
            DB::rollBack();
            throw $e;
            
        } catch (\Exception $e) {
            // Per errori generici o di database
            DB::rollBack();
            return back()->with($this->flashError(\App\Support\Errori\MessaggioPerLaPagina::di($e, 'ContoController@update')));
        }
    }

    /**
     * Elimina un conto, previo controllo dei vincoli strutturali.
     */
    public function destroy(Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto, Conto $conto): RedirectResponse
    {
        // Prevenzione 1: Non puoi eliminare un capitolo che ha dei sottoconti agganciati
        if ($conto->sottoconti()->exists()) {
            return back()->with($this->flashError(__('gestionale.error_conto_has_sottoconti')));
        }
        
        // Prevenzione 2: una voce con delle righe di fattura non si elimina, e riportare un piano in bozza non le toglie: la frase dice le righe,
        // prima di quella dei piani, che proporrebbe una bozza dopo la quale la voce resterebbe lì.
        $righeDiFattura = DB::table('righe_fattura')->where('conto_id', $conto->id)->count();

        if ($righeDiFattura > 0) {
            return back()->with($this->flashError(BloccoDellaVoce::rifiutoDelleRigheDiFattura($righeDiFattura)));
        }

        // Una voce con dei movimenti a giornale (le regolazioni immediate, gli incassi da terzi) non si elimina: la riga del giornale resterebbe
        // senza voce, e la spesa uscirebbe dal consuntivo per voce e dal riparto. Stornati i movimenti, la voce si elimina.
        $movimenti = BloccoDellaVoce::movimentiAGiornale([(int) $conto->id])['movimenti'];

        if ($movimenti > 0) {
            return back()->with($this->flashError(BloccoDellaVoce::rifiutoDeiMovimentiAGiornale($movimenti)));
        }

        // B6 della 1.13.0-beta.2 (M6, K84): `righe_scritture.voce_spesa_id` si mette a null con la voce. Le righe stornate o annullate qui sopra non
        // contano; in un esercizio approvato o bloccato non cambiano nemmeno loro.
        if (($chiuso = \App\Services\Gestionale\Esercizi\RigheNegliAnniChiusi::rifiuto('righe_scritture', 'voce_spesa_id', (int) $conto->id,
            'La voce «' . $conto->nome . '»', 'righe nel giornale', 'eliminata, quelle righe resterebbero senza la voce. Lasciala nel piano dei conti.')) !== null) {
            return back()->with($this->flashError($chiuso));
        }

        // Scettico della tappa 2, B2: la fotografia del preventivo se ne va con la voce (`fotografie_del_preventivo.conto_id`, a cascata). Un importo
        // nel preventivo fermato di un esercizio approvato o bloccato trattiene la voce, come le sue righe nel giornale.
        if (($fermato = \App\Services\Gestionale\ImportoDellaVoce::rifiutoDellEliminazione($conto)) !== null) {
            return back()->with($this->flashError($fermato));
        }

        // Coda 956: lo stesso per i millesimi. Una voce con le tabelle fotografate di un esercizio non in corso e le spese in quell'esercizio resta; senza
        // spese si elimina, e la sua fotografia se ne va (`togli`, più sotto).
        if (($fermato = \App\Services\Gestionale\MillesimiDellEsercizio::rifiutoDellEliminazioneDellaVoce($conto)) !== null) {
            return back()->with($this->flashError($fermato));
        }

        // Prevenzione 3: una voce che un piano approvato, emesso o chiuso tiene, con la sua riga o con quella di un capitolo sopra di lei, non si
        // elimina: il piano perderebbe ciò che addebita. È la regola della modifica (`Conto::pianiCheBloccanoLaVoce`); un piano in bozza non blocca.
        $tengonoLaVoce = Conto::pianiCheBloccanoLaVoce([(int) $conto->id])[(int) $conto->id] ?? [];

        if ($tengonoLaVoce !== []) {
            return back()->with($this->flashError(BloccoDellaVoce::rifiutoDellEliminazione($tengonoLaVoce)));
        }

        // Prevenzione 4, Coda 489 (decisione 685 (3)): la voce che è l'ultima riga di un piano, anche in bozza, non si elimina, come non la toglie il
        // cestino del piano. Eliminata, la chiave esterna toglieva la riga e il piano restava senza voci: al ricalcolo prendeva le voci libere senza
        // impegnarle, e un altro piano le chiedeva di nuovo.
        if (($piano = $this->pianoDiCuiELUltimaVoce($conto)) !== null) {
            return back()->with($this->flashError(BloccoDellaVoce::ultimaVoceDelPiano($conto->nome, $piano->nome,
                $piano->stato === \App\Enums\StatoPianoRate::APPROVATO, 'Eliminazione inibita', 'e poi togli questa dal piano ed eliminala')));
        }

        try {
            DB::beginTransaction();
            // Pulizia delle relazioni (tabella pivot) prima di eliminare il conto
            $conto->tabelle()->detach(); 
            // La fotografia dei millesimi della voce non ha una chiave esterna verso di lei (l'oggetto è la voce o la tabella): se ne va con la voce.
            \App\Services\Gestionale\MillesimiDellEsercizio::togli(\App\Services\Gestionale\MillesimiDellEsercizio::VOCE, (int) $conto->id);
            $conto->delete();
            
            DB::commit();
            return to_route('admin.gestionale.esercizi.piani-conti.show', [$condominio->id, $esercizio->id, $pianoConto->id])
                ->with($this->flashSuccess(__('gestionale.success_delete_conto')));
                
        } catch (\Exception $e) {
            DB::rollBack();
            // Il messaggio del database non è per l'amministratore: si scrive nel registro, e la pagina dice che l'eliminazione non è riuscita.
            Log::error('Errore durante l\'eliminazione della voce', ['conto_id' => $conto->id, 'piano_conto_id' => $pianoConto->id, 'message' => $e->getMessage()]);

            return back()->with($this->flashError(__('gestionale.error_delete_conto')));
        }
    }

    /**
     * Coda 489: il primo piano attivo, non straordinario, di cui la voce è l'unica riga delle voci; null se nessuno. Un piano straordinario non ha righe
     * delle voci, ma fatture.
     */
    private function pianoDiCuiELUltimaVoce(Conto $conto): ?\App\Models\Gestionale\PianoRate
    {
        $conLaVoce = DB::table('piano_rate_capitoli')->where('conto_id', $conto->id)->pluck('piano_rate_id')->all();

        return \App\Models\Gestionale\PianoRate::whereIn('id', $conLaVoce)->where('attivo', true)->orderBy('id')->get()
            ->first(fn (\App\Models\Gestionale\PianoRate $p) => $p->tipo !== 'straordinario'
                && ! DB::table('piano_rate_capitoli')->where('piano_rate_id', $p->id)->where('conto_id', '!=', $conto->id)->exists());
    }

    /**
     * Il campo della scheda sotto cui va il rifiuto, se il salvataggio cambierebbe la tabella o le percentuali della voce; nullo se le lascia com'è.
     *
     * Si confronta lo stato che il salvataggio lascia con quello che c'è: la scheda rimanda sempre la tabella e le percentuali, anche quando si cambia
     * solo il nome. Una voce che diventa un capitolo perde le sue tabelle; un capitolo che resta tale non le tocca; una voce su più tabelle non si
     * tocca da qui (vedi più sotto): la scheda ne conosce una sola.
     *
     * @param  array<string, mixed>  $data  la richiesta validata
     */
    private function campoDellaTabellaCheCambia(Conto $conto, array $data, bool $isCapitolo, bool $eraGiaCapitolo, int $tabelleCollegate): ?string
    {
        if ($isCapitolo) {
            return ! $eraGiaCapitolo && $tabelleCollegate > 0 ? 'tabella_millesimale_id' : null;
        }

        if ($tabelleCollegate > 1) {
            return null;
        }

        $legame = DB::table('conto_tabella_millesimale')->where('conto_id', $conto->id)->first();
        if ($legame === null || (int) $legame->tabella_id !== (int) ($data['tabella_millesimale_id'] ?? 0)) {
            return 'tabella_millesimale_id';
        }

        $oggi = DB::table('conto_tabella_ripartizioni')->where('conto_tabella_millesimale_id', $legame->id)->pluck('percentuale', 'soggetto');
        foreach (['proprietario', 'inquilino', 'usufruttuario'] as $soggetto) {
            if (round((float) ($oggi[$soggetto] ?? 0), 2) !== round((float) ($data["percentuale_{$soggetto}"] ?? 0), 2)) {
                return 'percentuale_proprietario';
            }
        }

        return null;
    }

    /**
     * Il mastro della voce. Coda 680 (decisione 493 (15)): una voce di entrata nel mastro delle entrate ({@see VociDiEntrataNelMastro::mastro()}), che nasce
     * alla prima richiesta; fino alla 1.12.0-beta.11 finiva in «Costi per Servizi». Una voce di entrata che c'era già, modificata, tiene il suo mastro: lo
     * corregge l'amministratore dal controllo del piano dei conti, mai il salvataggio della voce. Una voce di spesa come prima, dal tipo di spesa.
     */
    private function resolveContoContabileId(int $condominioId, string $tipoSpesa, ?string $tipo = null, ?Conto $esistente = null): ?int
    {
        return \App\Services\Gestionale\CreazioneDellaVoce::contoContabile($condominioId, $tipoSpesa, $tipo, $esistente);
    }
}
