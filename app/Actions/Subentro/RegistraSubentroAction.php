<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\Subentro;

use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Enums\EventoTipo;
use App\Services\Documenti\ArchivioDocumenti;
use App\Enums\RuoloAnagraficaImmobile;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Evento;
use App\Models\Gestionale\Subentro;
use App\Models\Immobile;
use App\Models\Saldo;
use App\Models\TitolaritaImmobile;
use App\Services\Subentro\NudiDellEstinzione;
use App\Models\User;
use App\Services\Gestionale\EventiRataCondomino;
use App\Services\Gestionale\InboxService;
use App\Services\Subentro\AnteprimaPassaggio;
use App\Services\Subentro\ChiPagaAlPostoDellInquilino;
use App\Services\Subentro\FermataDopoScrivi;
use App\Services\Subentro\VociDaSpostare;
use App\Services\Subentro\GuardieTitolarita;
use App\Services\Subentro\SpeseAssegnateNelPassaggio;
use App\Traits\HasEsercizio;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Services\Subentro\GiorniDellAnnoChiuso;
use App\Services\Subentro\SuccessioneTardiva;
use App\Services\Subentro\TitolaritaNellAnnoChiuso;

/**
 * «Registra passaggio»: la scrittura (B2, 1.11.0-beta.31, S5). Chiude il periodo di chi esce a
 * decorrenza − 1, apre quello di chi entra, scrive `subentri` e — se il pannello ha proposto un
 * conguaglio e l'amministratore non vi ha rinunciato — la coppia in `saldi` a somma zero (D9).
 *
 * **Anteprima = scrittura.** L'action ricalcola `AnteprimaPassaggio::calcola()` **dentro la transazione**,
 * dopo il lock sulla riga di chi esce, e scrive esattamente quei numeri: un solo calcolo
 * (`ConguaglioPassaggio` → `ProRataTemporis`), nessuna seconda aritmetica. Nella stessa lettura ricalcola
 * il cancello (1) sul server: se scatta, `ho_letto` e una nota di almeno dieci caratteri sono
 * obbligatori qui, non solo nel browser (decisione 14).
 *
 * Che cosa tocca, per tipo (§6 di `docs/pertinenze_vendita_locazione.md`, decisioni A e B del 19/09):
 * - **vendita**: chiude il proprietario uscente; apre l'entrante con la quota del modulo. Se l'entrante è
 *   **già** titolare con lo stesso ruolo (il comproprietario che compra l'altra metà), la sua riga si
 *   chiude e se ne apre una alla quota somma — una riga per persona e ruolo in ogni giorno (inv. 12).
 * - **inizio locazione**: nessun uscente; apre l'inquilino. La scadenza del contratto **non** va in
 *   `data_fine` (per il motore chiuderebbe, D7): resta in `subentri.data_fine_locazione` e nel promemoria.
 * - **fine locazione**: chiude l'inquilino; se c'è un nuovo inquilino lo apre.
 * - **usufrutto, costituzione**: chiude il proprietario, lo riapre come nudo proprietario alla stessa
 *   quota, apre l'usufruttuario. **Estinzione**: chiude l'usufruttuario e riapre come proprietari pieni
 *   **tutti** i nudi proprietari in corso, ciascuno alla sua quota.
 * - **pertinenze spuntate**: la stessa operazione su ogni pertinenza, con la quota che chi esce ha lì;
 *   una riga `subentri` per pertinenza, legata alla principale (`subentro_padre_id`). Se chi esce non è
 *   titolare della pertinenza alla decorrenza, l'action si ferma e lo dice: non si tira a indovinare.
 *
 * Ogni riga nuova attraversa `GuardieTitolarita` (inv. 11 e 12) sullo stato **dopo** le chiusure, e
 * `attivo` non si tocca mai (D10). Due registrazioni concorrenti sulla stessa riga: `lockForUpdate` e
 * il rifiuto se la riga risulta già chiusa da un passaggio.
 *
 * Il PDF del titolo è un `Documento` dell'unità **solo dell'amministratore** (decisione B: nessun aggancio
 * al condominio né alle anagrafiche; `is_published` falso), salvato prima del commit e cancellato dal
 * disco se la transazione fallisce. Il promemoria in agenda (`InboxService`, opt-in) si crea **dopo** il
 * commit e non annulla mai il passaggio se fallisce.
 */
final class RegistraSubentroAction
{
    use HasEsercizio;

    public function __construct(private readonly AnteprimaPassaggio $anteprima = new AnteprimaPassaggio())
    {
    }

    /**
     * Decisione 705: i passaggi registrati insieme passano da qui uno per volta (`RegistraPassaggiInsiemeAction`), con tre chiavi facoltative in `$dati`:
     * `insieme_id` (il primo dell'insieme, dal secondo in poi), `documento_id` (il titolo allegato al primo) e `nomi_uscenti` (tutte le persone che escono,
     * per il nome del documento e la frase della solidarietà). E il pannello dell'insieme li registra **in prova** (`prova`, la prova a secco di
     * `AnteprimaDelGruppo`, dentro una transazione che poi torna indietro): si saltano solo le scelte che l'amministratore non ha ancora fatto — la spunta e
     * la nota del cancello, l'impronta dell'ordinaria, il fermo del piano da ricalcolare, che il pannello dice come oggi —, e niente documento né promemoria.
     * Gli errori veri (la quota che sfora, la riga già chiusa) si fermano come oggi.
     *
     * @param array<string,mixed> $dati `AnteprimaPassaggioRequest::datiPassaggio()`
     * @return array{subentro: Subentro, anteprima: array<string,mixed>, coppie: int, documento: ?Documento, promemoria: ?Evento, avvisi: list<string>}
     */
    public function execute(Condominio $condominio, Immobile $immobile, array $dati, User $utente, bool $prova = false): array
    {
        $path = null;
        $avvisi = [];

        try {
            // Gesto 4 del registro delle modifiche: il passaggio è una riga sola, con il rimando; le titolarità, le rate e i saldi toccati si contano nel
            // lotto (il «prima e dopo» resta in `subentri.registro`).
            $esito = RegistroModifiche::durante(GestiDelRegistro::passaggioRegistrato($condominio, $immobile), function () use ($condominio, $immobile, $dati, $utente, $prova, &$path, &$avvisi) {
                $decorrenza = $dati['decorrenza'];
                // Lente «decide l'amministratore» della chiusura della 1.13.0-beta.4, R2: il giorno da cui il passaggio vale nei conti si ricalcola qui dallo
                // stato degli esercizi. Se non è quello che il pannello ha mostrato (un esercizio approvato, bloccato o riaperto nel frattempo), niente si
                // scrive e il modulo ricalcola il pannello.
                $vista = $dati['decorrenza_vista'] ?? null;
                if (! $prova && $vista !== null && $vista !== $decorrenza->toDateString()) {
                    throw ValidationException::withMessages(['decorrenza_vista' => sprintf(
                        'Nel frattempo è cambiato lo stato di un esercizio: nei conti il passaggio ora vale dal %s, non dal %s che il pannello mostrava. Il pannello è stato ricalcolato: ricontrollalo e conferma di nuovo.',
                        $decorrenza->format('d/m/Y'), CarbonImmutable::parse($vista)->format('d/m/Y'))]);
                }
                $giornoPrima = $decorrenza->subDay();
                $tipo = (string) $dati['tipo'];
                $sottotipo = $dati['sottotipo'] ?? null;

                // 0. L'unità e le pertinenze spuntate, bloccate prima di ogni lettura: `AnnullaPassaggioAction` blocca le
                //    stesse righe, e un passaggio registrato mentre un altro si annulla non deve sfuggire ai suoi controlli
                //    (Fase 1-bis della beta.37, A2: su MySQL l'istantanea nasce alla prima lettura senza lock).
                Immobile::bloccaPerScrivere(collect([$immobile->id])->merge($dati['pertinenze'] ?? []));

                // 1. La riga di chi esce, bloccata e riletta: due clic non chiudono due volte.
                $uscente = null;
                if (! empty($dati['riga_uscente'])) {
                    $uscente = TitolaritaImmobile::whereKey($dati['riga_uscente']->id)->lockForUpdate()->with('anagrafica')->first();
                    if ($uscente === null || (int) $uscente->immobile_id !== (int) $immobile->id) {
                        throw ValidationException::withMessages(['riga_uscente_id' => 'Il periodo di chi esce non esiste più: ricarica la pagina.']);
                    }
                    // Giro sulle correzioni della Fase 1-bis della .44 (G25): anche una riga che un passaggio ha chiuso sommandola nella riga di
                    // chi riceve, non solo come chi esce.
                    if ($uscente->passaggioCheLaChiude() !== null) {
                        throw ValidationException::withMessages(['riga_uscente_id' => 'Questo periodo è già stato chiuso da un passaggio registrato: lo trovi nello storico. Se questo passaggio viene prima, annulla dallo storico dell\'unità i passaggi successivi, l\'ultimo per primo, registra questo e poi di nuovo quei passaggi.']);
                    }
                    if ($uscente->data_fine !== null && $uscente->data_fine->lt($giornoPrima)) {
                        throw ValidationException::withMessages(['decorrenza' => sprintf('Questo periodo si è chiuso il %s: la decorrenza non può essere successiva di più di un giorno.', $uscente->data_fine->locale('it')->translatedFormat('j F Y'))]);
                    }
                    $dati['riga_uscente'] = $uscente;
                }
                // La rete (rilievo 1 dello scettico della tappa 7): i passaggi che la richiesta vuole con chi esce non si scrivono senza. Una richiesta scritta a
                // mano che sfugge ai controlli di chi esce registrava una vendita in cui nessuno esce: chi entra aperto, chi c'era ancora in corso.
                if ($uscente === null && in_array($tipo, ['vendita', 'fine_locazione', 'usufrutto', 'successione'], true)) {
                    throw ValidationException::withMessages(['riga_uscente_id' => 'Manca chi esce: scegli la riga in «Chi esce» e ricalcola il pannello.']);
                }

                // 2. Il pannello, ricalcolato qui: è ciò che si scrive. E il cancello (1) sul server.
                $anteprima = $this->anteprima->calcola($condominio, $immobile, $dati);
                // Il conguaglio che si scrive prenderebbe un piano da ricalcolare prima (§6.3): l'anteprima lo dice e lascia scegliere «Non scriverlo»,
                // la registrazione si ferma prima di ogni scrittura.
                if (! $prova && ! empty($anteprima['rate']['piano_da_ricalcolare'])) {
                    throw ValidationException::withMessages(['passaggio' => $anteprima['rate']['piano_da_ricalcolare']]);
                }
                if (! $prova && $anteprima['cancello']['richiesto'] && (! $dati['ho_letto'] || mb_strlen(trim((string) ($dati['nota_cancello'] ?? ''))) < 10)) {
                    throw ValidationException::withMessages(['nota_cancello' => 'Questo passaggio tocca rate già emesse o cambia un destinatario: spunta «Ho letto cosa cambierà» e scrivi perché lo registri così (almeno dieci caratteri).']);
                }

                // La rinuncia al conguaglio vale solo se il pannello ha proposto una coppia (verifica S5, R13).
                $coppieProposte = ! empty($anteprima['rate']['conguaglio']['coppie']);
                // Decisioni 72 e 73 (1.11.0-beta.48): nella successione e nel legato, con l'arretrato a nome del defunto, il conguaglio
                // si sceglie, senza preselezione, e «Non scriverlo» non chiede una nota. Se servono le coppie lo dice solo l'anteprima:
                // la scelta si pretende qui. Con l'arretrato agli eredi coppia e arretrato fanno un conto solo, e la scelta non c'è.
                // Decisione 77 (1.11.0-beta.50): le stesse due voci alla fine di una locazione, con un nuovo inquilino o senza, quando
                // l'anteprima propone coppie (un piano che non si riscrive più).
                $sceltaDelConguaglio = $coppieProposte && (($tipo === 'successione' && ($anteprima['rate']['arretrato']['scelta'] ?? null) === Subentro::ARRETRATO_AL_DEFUNTO)
                    || $tipo === 'fine_locazione');
                // In prova la scelta che manca non è un rifiuto: la chiede il pannello.
                if (! $prova && $sceltaDelConguaglio && ($dati['conguaglio'] ?? null) === null) {
                    throw ValidationException::withMessages(['conguaglio' => 'Scegli se scrivere il conguaglio: il programma non lo sceglie al posto tuo.']);
                }
                $rinuncia = $coppieProposte && ($sceltaDelConguaglio
                    ? $dati['conguaglio'] === Subentro::NON_SCRIVERE_IL_CONGUAGLIO
                    : $tipo !== 'successione' && ! empty($dati['rinuncia_conguaglio']));

                // Giro stretto della .50 (G4): la fine con la scelta si legge com'era quando è stata registrata (R6). La traccia è scritta nel
                // registro, unità per unità, anche vuota: chi restava inquilino, letto prima di toccare le righe. Né l'ordine degli id (un id
                // ripreso dopo un annullamento) né la data di creazione (una riga corretta dopo con «Modifica associazione») la reggono.
                $coinquiliniLetti = $tipo === 'fine_locazione' && $sceltaDelConguaglio && $uscente !== null
                    ? array_map(fn (int $id) => ['immobile_id' => $id, 'restano' => ChiPagaAlPostoDellInquilino::coinquiliniCheRestano($id, (int) $uscente->anagrafica_id, $decorrenza)
                        ->map(fn (TitolaritaImmobile $t) => (string) ($t->anagrafica?->nome ?? 'un coinquilino'))->unique()->values()->all()],
                        array_values(array_unique([(int) $immobile->id, ...array_map('intval', $dati['pertinenze'] ?? [])])))
                    : [];

                // 3. Le righe della pivot, unità principale.
                $entrante = $dati['entrante'] ?? null;
                // Decisione 77: la fine senza un nuovo inquilino con la scelta ha un conguaglio, e prende i piani come la successione.
                $this->conLaScelta = $tipo === 'fine_locazione' && $sceltaDelConguaglio;
                $this->registroRighe = [];
                $this->nudiDelPassaggio = null;
                $this->eredi = $tipo === 'successione' ? array_values($dati['eredi'] ?? []) : [];
                $this->erediDelPassaggio = null;
                $this->accrescimento = (bool) ($dati['accrescimento'] ?? false);
                $this->accrescimentoDelPassaggio = null;
                $esitoRighe = $this->applicaRighe($immobile, $tipo, $sottotipo, $uscente, $entrante, (float) $dati['quota'], (string) $dati['tipologia'], $decorrenza, $giornoPrima, 'quota', $dati['nudi_che_tornano'] ?? null, (bool) ($dati['nudi_per_quota'] ?? false));

                // 3-bis. Decisioni 31.5 e 31.7: la scelta sull'ordinaria e, con la legge, le voci spostate all'«Usufruttuario».
                //        Nel registro con i coefficienti di prima e di dopo: l'annullamento le nomina, non le disfa.
                $ordinaria = $anteprima['ordinaria'] ?? ['applicabile' => false];
                // Rilievo S1: con la legge si spostano le voci di adesso, non quelle che il pannello ha mostrato. Se l'elenco
                // è cambiato fra l'anteprima e il clic, ci si ferma e il modulo ricalcola il pannello. Con «come la voce» le
                // voci non si toccano, e senza l'impronta (chiamate senza pannello) vale l'elenco di adesso.
                if (! $prova && $ordinaria['applicabile'] && $ordinaria['scelta'] === Subentro::ORDINARIA_ALL_USUFRUTTUARIO
                    && ($dati['ordinaria_impronta'] ?? null) !== null && $dati['ordinaria_impronta'] !== $ordinaria['impronta']) {
                    throw ValidationException::withMessages(['ordinaria_impronta' => 'Le voci da spostare sono cambiate da quando il pannello le ha mostrate: il pannello è stato ricalcolato, ricontrolla l\'elenco e conferma.']);
                }
                $registroOrdinaria = [];
                if ($ordinaria['applicabile']) {
                    $spostate = array_values(array_filter($ordinaria['voci'], fn ($v) => $v['spostata']));
                    $registroOrdinaria = [
                        'ordinaria_dopo_atto' => $ordinaria['scelta'],
                        'voci_spostate' => $spostate === [] ? [] : app(VociDaSpostare::class)->sposta($spostate),
                    ];
                    // Le voci che con la legge l'amministratore ha tenuto sul «Proprietario» togliendo la spunta (non quelle bloccate da un
                    // piano): la pagina del piano non gli chiede poi di spostarle, dice che è la scelta del passaggio.
                    if ($ordinaria['scelta'] === Subentro::ORDINARIA_ALL_USUFRUTTUARIO) {
                        $registroOrdinaria['voci_tenute'] = array_values(array_map(fn ($v) => (int) $v['id'],
                            array_filter($ordinaria['voci'], fn ($v) => ! $v['spostata'] && ! $v['bloccata'])));
                    }
                } elseif (($ordinaria['ereditata'] ?? null) !== null) {
                    // Rilievo D4: l'estinzione di un usufrutto nato «come la voce» chiude quella scelta, e i passaggi dopo
                    // devono saperlo (`ConguaglioPassaggio::predecessori()`): la si scrive con il passaggio da cui viene.
                    $registroOrdinaria = ['ordinaria_dopo_atto' => $ordinaria['ereditata']['scelta'], 'ordinaria_ereditata_da' => $ordinaria['ereditata']['subentro_id']];
                }

                // 4. Il passaggio.
                $periodiDellaCoppia = $sceltaDelConguaglio ? self::periodiDellaCoppia($anteprima['rate']['conguaglio']['coppie']) : [];
                // Coda 245 (1.11.0-beta.55): la regola del piano, gruppo per gruppo, dove la locazione continua con un coinquilino; anche senza una coppia (e
                // quindi senza la scelta), quando la prima fine ha solo il resto: la fine è l'anello dei passaggi dopo, e il prospetto la legge.
                $delPiano = self::delPiano($anteprima['rate']['conguaglio']['per_gestione'] ?? [], $coinquiliniLetti, $sceltaDelConguaglio);
                $subentro = Subentro::create([
                    'condominio_id'          => $condominio->id,
                    'immobile_id'            => $immobile->id,
                    // Decisione 705: nei passaggi registrati insieme, dal secondo in poi, il primo dell'insieme (`RegistraPassaggiInsiemeAction`).
                    'insieme_id'             => $dati['insieme_id'] ?? null,
                    'anagrafica_uscente_id'  => $uscente?->anagrafica_id,
                    'anagrafica_entrante_id' => $esitoRighe['anagrafica_entrante_id'] ?? $entrante?->id,
                    'riga_uscente_id'        => $uscente?->id,
                    'riga_entrante_id'       => $esitoRighe['riga_entrante_id'],
                    'tipologia'              => (string) $dati['tipologia'],
                    'tipo_passaggio'         => $tipo,
                    'decorrenza'             => $decorrenza->toDateString(),
                    // Decisione 1113: l'atto di un anno approvato o bloccato vale dal primo giorno del primo esercizio dopo che non lo è (1407); la sua data resta qui.
                    'data_atto'              => isset($dati['data_atto']) ? $dati['data_atto']->toDateString() : null,
                    'data_fine_locazione'    => $dati['data_fine_locazione']?->toDateString(),
                    'regime_contratto'       => $dati['regime_contratto'] ?? null,
                    'estremi_titolo'         => $dati['estremi_titolo'] ?? null,
                    'copia_autentica_il'     => $dati['copia_autentica'] ? $dati['copia_autentica_il']?->toDateString() : null,
                    // Decisione 705: il titolo è uno per tutti i passaggi dell'insieme, allegato al primo.
                    'documento_id'           => $dati['documento_id'] ?? null,
                    'nota'                   => $dati['nota'] ?? null,
                    'nota_cancello'          => $anteprima['cancello']['richiesto'] ? trim((string) $dati['nota_cancello']) : null,
                    'nota_conguaglio'        => $rinuncia ? ($dati['nota_conguaglio'] ?? null) : null,
                    'utente_id'              => $utente->id,
                    // Decisione 483: nella successione, gli interessi del defunto dopo il decesso, come li dice l'anteprima (di serie quelli della strada).
                    'interessi_del_defunto'  => $tipo === 'successione' ? ($anteprima['rate']['arretrato']['interessi_del_defunto'] ?? null) : null,
                    // Decisioni 493 (14) e 494 (2): le scelte sugli interessi degli eredi cambiate per questa successione; null: le regole del condominio.
                    'interessi_eredi'        => $tipo === 'successione' ? ($anteprima['rate']['arretrato']['interessi_eredi_propri'] ?? null) : null,
                    'registro'               => $this->registro($tipo, $uscente, $entrante, $sottotipo, (int) $immobile->id) + $registroOrdinaria
                        // Decisione 72: la scelta della successione e del legato; dalla .50 anche della locazione (decisione 77), con i
                        // periodi della coppia della fine senza un nuovo inquilino.
                        + ($sceltaDelConguaglio ? ['conguaglio' => ['scelta' => $rinuncia ? Subentro::CONGUAGLIO_NON_SCRITTO : Subentro::CONGUAGLIO_SCRITTO]
                            + ($periodiDellaCoppia !== [] ? ['periodi' => $periodiDellaCoppia] : [])
                            + ($delPiano !== [] ? ['piano' => $delPiano] : [])] : ($delPiano !== [] ? ['conguaglio' => ['piano' => $delPiano]] : []))
                        // Decisione 46: con la rinuncia, ciò che le parti hanno regolato fra loro, per gestione (e, dalla .48, per persona;
                        // dalla .50, nella locazione, anche chi esce, con il segno dei saldi).
                        + ($rinuncia ? ['regolato_fuori' => Subentro::regolatoFuoriDalleCoppie($anteprima['rate']['conguaglio']['coppie'],
                            $tipo === 'fine_locazione' && $uscente !== null ? ['anagrafica_id' => (int) $uscente->anagrafica_id, 'nome' => (string) $uscente->anagrafica?->nome] : null,
                            $tipo === 'fine_locazione' && $uscente !== null && $entrante !== null),
                            // Coda 1217: le stesse coppie esercizio per esercizio, come le righe che i saldi avrebbero avuto.
                            'regolato_per_esercizio' => $this->regolatoPerEsercizio($condominio, $anteprima['rate']['conguaglio'])] : [])
                        // Decisioni 77 (3) e 79 (2): le fermate, perché lo storico le dica e il supporto completo, dopo la 1.11, le ritrovi; e
                        // all'inizio di una locazione quanto resta da regolare di una fermata di prima (`fermata_ridotta`).
                        + (($anteprima['rate']['fermate_dopo_scrivi'] ?? []) !== [] ? ['fermata_dopo_scrivi' => array_map([FermataDopoScrivi::class, 'perIlRegistro'], $anteprima['rate']['fermate_dopo_scrivi'])] : [])
                        + (($anteprima['rate']['fermate_ridotte'] ?? []) !== [] ? ['fermata_ridotta' => array_map([FermataDopoScrivi::class, 'perIlRegistro'], $anteprima['rate']['fermate_ridotte'])] : [])
                        // Coda 254 (1.11.0-beta.51): la parte che risale alla fine di un conduttore, e (decisione 85.4) la cifra dei giorni del conduttore
                        // all'inizio di una locazione: il registro le conserva perché lo storico e il laboratorio le ritrovino.
                        + (($anteprima['rate']['fermate_risalgono'] ?? []) !== [] ? ['fermata_risale' => array_map([FermataDopoScrivi::class, 'perIlRegistro'], $anteprima['rate']['fermate_risalgono'])] : [])
                        + (($anteprima['rate']['giorni_del_conduttore'] ?? []) !== [] ? ['giorni_del_conduttore' => $anteprima['rate']['giorni_del_conduttore']] : [])
                        // Coda 245 (decisione 95.6 b): ciò che la regola del piano cambierebbe e la coppia di un passaggio dopo non scrive.
                        + (($anteprima['rate']['resto_del_piano'] ?? []) !== [] ? ['resto_del_piano' => $anteprima['rate']['resto_del_piano']] : [])
                        + ($coinquiliniLetti !== [] ? ['coinquilini_letti' => $coinquiliniLetti] : [])
                        + (($anteprima['rate']['rinnovo_dopo_scrivi'] ?? []) !== [] ? ['rinnovo_dopo_scrivi' => $anteprima['rate']['rinnovo_dopo_scrivi']] : [])
                        // Come va la spesa che l'amministratore ha dato nel piano a chi esce, con la nota del perché: lo storico e il registro delle modifiche la
                        // leggono da qui, e la tabella delle scelte la ha per i conti.
                        + (($anteprima['spese_assegnate'] ?? []) !== [] ? ['spese_assegnate' => SpeseAssegnateNelPassaggio::perIlRegistro($anteprima['spese_assegnate'],
                            $anteprima['rate']['conguaglio'] !== null && ! $rinuncia)] : [])
                        // La parte di ogni coppia che viene da spese di una sola unità: il consuntivo per persona la toglie dalle coppie (e dalla cifra
                        // regolata fra le parti), perché quella spesa non è nelle quote. Con il conguaglio la chiave c'è sempre, anche vuota: un passaggio
                        // senza la chiave è stato registrato prima che il registro la conservasse, e il consuntivo lo sa.
                        + (($anteprima['rate']['conguaglio'] ?? null) !== null ? ['coppie_personali' => self::coppiePersonali($anteprima['rate']['conguaglio'], $uscente?->anagrafica_id)] : [])
                        // Decisione 1146: nella successione tardiva, la scelta sulle spese dell'anno chiuso dopo il decesso, con la cifra e il periodo; gli
                        // id delle righe, con «Passano agli eredi», li aggiunge il passo 6-quater.
                        + (($anteprima['rate']['spese_dopo_il_decesso'] ?? null) !== null ? ['spese_dopo_il_decesso' => collect($anteprima['rate']['spese_dopo_il_decesso'])
                            ->only(['scelta', 'importo', 'dal', 'al', 'esercizi', 'per_erede'])->all()] : [])
                        // Coda 1008: nella vendita con l'atto in un anno chiuso, la scelta sui giorni di quell'anno, con la cifra, le spese approvate e la nota del perché; gli
                        // id delle righe, con «Pareggia», li aggiunge il passo 6-quinquies.
                        + (($anteprima['rate']['giorni_dell_anno_chiuso'] ?? null) !== null ? ['giorni_dell_anno_chiuso' => collect($anteprima['rate']['giorni_dell_anno_chiuso'])
                            ->only(['scelta', 'importo', 'spese', 'atto', 'esercizi', 'origine', 'nota', 'alla_data'])->all()] : []),
                ]);

                // 5. Le pertinenze spuntate: la stessa operazione, una riga `subentri` ciascuna.
                foreach ($dati['pertinenze'] ?? [] as $pertinenzaId) {
                    $this->applicaAllaPertinenza($condominio, $immobile, (int) $pertinenzaId, $subentro, $tipo, $sottotipo, $uscente, $entrante, $decorrenza, $giornoPrima, $utente);
                }

                // 6. La coppia in saldi (D9), salvo rinuncia motivata.
                $coppie = 0;
                $conguaglio = $anteprima['rate']['conguaglio'];
                if ($conguaglio !== null && ! $rinuncia) {
                    $coppie = $this->scriviCoppie($condominio, $subentro, $conguaglio, $decorrenza, $avvisi);
                }

                // 6-bis. Le bozze che passano a chi entra (decisione 25, B3a): cambia il nome, non l'importo. Anche con la
                // rinuncia: le parti hanno regolato fra loro la coppia, non chi paga le rate che devono ancora scadere.
                $riassegnate = 0;
                if ($conguaglio !== null && ! empty($conguaglio['bozze_riassegnate'])) {
                    $riassegnate = $this->riassegnaBozze($subentro, $conguaglio, $decorrenza, $utente);
                }

                // 6-bis-bis. Le scelte sulle spese date nel piano a chi esce: una riga per spesa, con le cifre del riquadro.
                if (($anteprima['spese_assegnate'] ?? []) !== []) {
                    app(SpeseAssegnateNelPassaggio::class)->scrivi($subentro, $anteprima['spese_assegnate'], $conguaglio['spese_assegnate'] ?? [], (int) $utente->id);
                }

                // 6-ter. Decisione 65 (2): l'arretrato del defunto, agli eredi per quota (righe di saldo a somma zero) o a suo nome.
                if ($tipo === 'successione' && ($anteprima['rate']['arretrato'] ?? null) !== null) {
                    $this->scriviArretrato($condominio, $subentro, $anteprima['rate']['arretrato'], $uscente, $decorrenza, $rinuncia, $avvisi, $utente);
                }

                // 6-quater. Decisione 1146: nella successione tardiva con «Passano agli eredi», le spese dell'anno chiuso dopo il decesso in un conguaglio
                // nei saldi dell'in corso, con quell'anno come origine. Fuori dalla scelta «Scrivi» / «Non scriverlo»: è una scelta sua.
                if ($tipo === 'successione' && ($anteprima['rate']['spese_dopo_il_decesso']['scelta'] ?? null) === SuccessioneTardiva::AGLI_EREDI) {
                    $this->scriviSpeseDopoIlDecesso($condominio, $subentro, $anteprima['rate']['spese_dopo_il_decesso_coppie'] ?? [], (int) $uscente?->anagrafica_id,
                        CarbonImmutable::instance($dati['data_atto']));
                }

                // 6-quinquies. Coda 1008: nella vendita con l'atto in un anno chiuso e «Pareggia i giorni», la coppia dei giorni dopo l'atto nei saldi dell'in corso,
                // con quell'anno come origine. Anche qui è una scelta sua, fuori dal conguaglio: si toglie con il passaggio.
                if ($tipo === 'vendita' && ($anteprima['rate']['giorni_dell_anno_chiuso']['scelta'] ?? null) === GiorniDellAnnoChiuso::PAREGGIA) {
                    $this->scriviGiorniDellAnnoChiuso($condominio, $subentro, $anteprima['rate']['giorni_dell_anno_chiuso_coppie'] ?? [], (int) $uscente?->anagrafica_id,
                        $dati['data_atto'] instanceof \DateTimeInterface ? CarbonImmutable::instance($dati['data_atto']) : CarbonImmutable::parse((string) $dati['data_atto']));
                }

                // 7. Il PDF del titolo: documento dell'unità, dell'amministratore. Il file si scrive qui, così
                //    `$path` è noto al catch anche se `create()` fallisce subito dopo (verifica S5, R5).
                $documento = null;
                if (! $prova && ($dati['allegato_titolo'] ?? null) instanceof UploadedFile) {
                    $path = app(ArchivioDocumenti::class)->salva($dati['allegato_titolo']);
                    // Decisione 705: nei passaggi registrati insieme il nome del documento dice tutte le persone che escono.
                    $nomiUscenti = array_values(array_filter((array) ($dati['nomi_uscenti'] ?? [])));
                    $documento = $this->salvaDocumento($immobile, $dati['allegato_titolo'], $path, $tipo, $decorrenza,
                        $nomiUscenti !== [] ? implode(', ', $nomiUscenti) : $uscente?->anagrafica?->nome, $entrante?->nome, $utente);
                    $subentro->update(['documento_id' => $documento->id]);
                }

                return ['subentro' => $subentro->fresh(), 'anteprima' => $anteprima, 'coppie' => $coppie, 'riassegnate' => $riassegnate, 'documento' => $documento];
            });
        } catch (\Throwable $e) {
            if ($path !== null && app(ArchivioDocumenti::class)->esiste($path)) {
                app(ArchivioDocumenti::class)->elimina($path);
            }
            throw $e;
        }

        // 8. Il promemoria in agenda, opt-in, dopo il commit: se fallisce non annulla il passaggio. In prova, niente.
        $esito['promemoria'] = $prova ? null : $this->creaPromemoria($condominio, $immobile, $esito['subentro'], $dati, $utente, $avvisi);
        $esito['avvisi'] = $avvisi;

        return $esito;
    }

    /**
     * Il registro delle righe toccate dall'unità in corso (1.11.0-beta.37, decisione 27 punto 8): ogni chiusura,
     * apertura o modifica annota i valori di prima e di dopo, e l'annullamento li rilegge al contrario. Si azzera prima
     * di ogni `applicaRighe()`: l'unità principale e ogni pertinenza hanno il loro, sulla loro riga di `subentri`.
     *
     * @var list<array<string, mixed>>
     */
    private array $registroRighe = [];

    /**
     * Decisione 77 (1.11.0-beta.50): la fine di una locazione con la scelta sul conguaglio. Senza un nuovo inquilino è il registro, non il
     * tipo, a dire che il passaggio ha un conguaglio (`Subentro::haUnConguaglio`), e il passaggio prende i piani (decisione 47, come la
     * successione della .48 con le due voci): sull'unità e sulle pertinenze spuntate.
     */
    private bool $conLaScelta = false;

    /**
     * Decisione 77: i periodi della coppia della fine senza un nuovo inquilino, per gestione, unità ed esercizio — i giorni dopo l'uscita
     * su cui la coppia è stata divisa fra chi paga al posto dell'inquilino, pezzo per pezzo, con l'importo di ciascuno. Servono perché la
     * fermata dopo «Scrivi» possa ridividere la coppia con la titolarità di un passaggio dopo. Vuoto per gli altri passaggi.
     *
     * @param list<array<string, mixed>> $coppie
     * @return list<array{gestione_id: int, immobile_id: int, esercizio_id: ?int, importo: int, periodi: list<array{tratti: list<array{dal: string, al: string}>, importo: int}>, scoperti?: list<array{dal: string, al: string}>}>
     */
    private static function periodiDellaCoppia(array $coppie): array
    {
        return collect($coppie)->filter(fn (array $c) => ! empty($c['giorni_dopo']))
            ->groupBy(fn (array $c) => $c['gestione_id'] . '|' . $c['immobile_id'] . '|' . ($c['esercizio_id'] ?? ''))
            ->map(fn ($g) => ['gestione_id' => (int) $g->first()['gestione_id'], 'immobile_id' => (int) $g->first()['immobile_id'],
                'esercizio_id' => $g->first()['esercizio_id'] !== null ? (int) $g->first()['esercizio_id'] : null,
                // Coda 245 (1.11.0-beta.55): con la regola del piano i periodi sono solo quelli del ripiego (i giorni che nessun conduttore copre),
                // e l'importo è la sua parte, non la somma della coppia: le righe dei conduttori non sono giorni dopo l'uscita.
                'importo' => ($g->first()['regola'] ?? null) === 'piano' ? (int) array_sum(array_column($g->first()['giorni_dopo'], 'importo')) : (int) $g->sum('importo'),
                'periodi' => $g->first()['giorni_dopo']]
                // Fase 1-bis della .50 (R2): i giorni dopo l'uscita che nessuno copriva, la cui parte è rimasta nelle rate di chi esce. Il
                // prospetto degli oneri accessori li legge da qui.
                + (! empty($g->first()['scoperti']) ? ['scoperti' => $g->first()['scoperti']] : []))
            ->values()->all();
    }

    /**
     * Coda 245 (1.11.0-beta.55): la regola del piano nel registro (`conguaglio.piano`), un gruppo per gestione, unità ed esercizio dove la
     * locazione continua con un coinquilino: chi esce, i coinquilini letti alla registrazione, le righe scritte con il segno (`parti`), il resto
     * che la regola lascia fra le parti, chi è del ripiego, i giorni che non copre nessuno, e voce per voce la parte di prima e di dopo di
     * ognuno (la fotografia che il prospetto mette voce per voce). `segue_fine_id` è la fine con la regola del piano che questo passaggio
     * segue: nessuna, per la fine stessa; per un passaggio dopo sullo stesso anello (decisione 95.6 b: la fine di chi restava, il cambio
     * d'inquilino) quella fine, con chi era già uscito (`gia_usciti`) e chi entra nel cambio (`entra`). Chi lo legge: lo storico, il pannello
     * dei passaggi dopo (`RegolaDelPiano::sullAnello`), le fermate dalla parte del proprietario, «Annulla il conguaglio», il prospetto, il laboratorio.
     *
     * Senza la scelta (nessuna coppia) solo la prima fine con il resto: senza `conguaglio.piano` i passaggi dopo tornerebbero alla regola dei giorni,
     * mentre la frase della fine indica una strada (il Wallet, o il prospetto) che porta al piano. Un passaggio dopo senza coppia è già sull'anello della
     * sua fine, e il resto lo conserva `resto_del_piano`. Dopo una fine delle beta con la fermata del coinquilino sull'unità e la gestione il resto si
     * dice e basta (`dopo_la_fermata_del_coinquilino`).
     *
     * @param list<array<string, mixed>> $perGestione
     * @param list<array{immobile_id: int, restano: list<string>}> $coinquiliniLetti
     * @return list<array<string, mixed>>
     */
    private static function delPiano(array $perGestione, array $coinquiliniLetti, bool $conLaScelta): array
    {
        $restano = collect($coinquiliniLetti)->mapWithKeys(fn (array $c) => [(int) $c['immobile_id'] => $c['restano']])->all();

        return array_values(array_map(fn (array $g) => [
            'gestione_id' => (int) $g['gestione_id'], 'immobile_id' => (int) $g['immobile_id'],
            'esercizio_id' => $g['esercizio_id'] !== null ? (int) $g['esercizio_id'] : null,
            'uscente_id' => (int) $g['piano']['uscente_id'], 'coinquilini' => $restano[(int) $g['immobile_id']] ?? [],
            'segue_fine_id' => isset($g['piano']['segue_fine_id']) ? (int) $g['piano']['segue_fine_id'] : null,
        ] + array_intersect_key($g['piano'], array_flip(['parti', 'resto', 'ripiego', 'periodi', 'nessuno', 'scoperti', 'giorni', 'nomi', 'voci', 'gia_usciti', 'entra'])),
            array_filter($perGestione, fn (array $g) => ($g['regola'] ?? null) === 'piano' && ($g['piano'] ?? null) !== null
                && (($g['piano']['parti'] ?? []) !== [] || ($g['piano']['resto'] ?? []) !== [])
                && ($conLaScelta || (! isset($g['piano']['segue_fine_id']) && empty($g['piano']['dopo_la_fermata_del_coinquilino']))))));
    }

    /**
     * Rilievo T11 della Fase 1-bis della .43: all'estinzione, quali nudi sono tornati pieni e da dove viene la scelta (decisione 57:
     * tutti, il registro, l'amministratore, il consolidamento, ciascuno per la sua quota). Resta scritto nel registro dell'unità.
     *
     * @var array{da: string, righe: list<int>, consolida: array<int, float>}|null
     */
    private ?array $nudiDelPassaggio = null;

    /**
     * Decisione 65 (1.11.0-beta.44): gli eredi del modulo (persona e quota ereditata) e, dopo `applicaRighe()`, quelli scritti
     * sull'unità in corso con la quota arrivata e la riga aperta: il registro li tiene, perché la quota di una riga sommata non è la
     * parte ereditata (lezione della decisione 36).
     *
     * @var list<array{anagrafica: Anagrafica, quota: float}>
     */
    private array $eredi = [];

    /** @var list<array{anagrafica_id: int, quota: float, riga_id: int}>|null */
    private ?array $erediDelPassaggio = null;

    /** All'estinzione, la casella dell'accrescimento (1.11.0-beta.44). */
    private bool $accrescimento = false;

    /**
     * Gli usufruttuari che hanno ricevuto l'accrescimento sull'unità in corso, con la quota ricevuta (non la somma della riga) e la riga
     * aperta: nel registro come gli eredi.
     *
     * @var list<array{anagrafica_id: int, quota: float, riga_id: int}>|null
     */
    private ?array $accrescimentoDelPassaggio = null;

    /** @return array<string, mixed> il registro di un'unità, nella forma che legge `AnnullaPassaggioAction` */
    private function registro(string $tipo, ?TitolaritaImmobile $uscente, ?Anagrafica $entrante, ?string $sottotipo = null, ?int $immobileId = null): array
    {
        return [
            // Decisione 39 (1.11.0-beta.42): 2 dalla .42, quando il conguaglio prende un piano fermo anche per un movimento o un
            // conguaglio (34.1, 38); fino alla .41, 1, e il conguaglio prendeva un piano solo se aveva una scrittura. Fino alla .42 il
            // numero non lo leggeva nessuno: il fermo dei dati vecchi (`ConguaglioPassaggio::maiPassate`) e i passaggi da seguire
            // (`PianoRate::presoNelConguaglioDa`) riconoscono un passaggio di prima dalla chiave `piani_presi` che manca, e allora
            // applicano la regola della .41 (decisione 49). Decisione 60 (1.11.0-beta.43): 3 dalla .43, che sulle catene non si
            // ferma più, e la genealogia della quota (`GenealogiaDellaQuota`) legge questo numero: un passaggio con 1 o 2 che ha preso
            // il piano senza scrivere una coppia sull'unità può essersi fermato, e la quota che lo attraversa non si segue.
            'versione' => 3,
            // Decisione 42 (1.11.0-beta.42): i piani dell'unità che in questo momento non si riscrivono più, e che il conguaglio
            // di questo passaggio prende — anche con la rinuncia. È il fatto che il conguaglio e i passaggi dopo leggono: annullare un
            // conguaglio o un passaggio di prima non lo cambia (rilievo V1), e non serve più ricostruirlo dalle ore (V6). La riga del
            // passaggio non esiste ancora, e il calcolo non la conta.
            // Decisione 47: solo un passaggio con un conguaglio prende piani. Dalla .50 anche la fine senza un nuovo inquilino con la
            // scelta (decisione 77), con «Scrivi» e con «Non scriverlo».
            'piani_presi' => $immobileId !== null && (Subentro::tipoHaUnConguaglio($tipo, $entrante !== null) || $this->conLaScelta)
                ? \App\Models\Gestionale\PianoRate::pianiPresiSullUnita($immobileId) : [],
            // La forma del passaggio quando il tipo non basta: costituzione o estinzione dell'usufrutto, e la vendita con
            // riserva d'usufrutto (beta.38), che si legge da qui con `Subentro::riservaUsufrutto()`.
            'sottotipo' => $sottotipo,
            'righe'    => $this->registroRighe,
            'quote'    => [],
        ] + ($this->nudiDelPassaggio !== null ? ['nudi' => $this->nudiDelPassaggio] : [])
            + ($this->erediDelPassaggio !== null ? ['eredi' => $this->erediDelPassaggio] : [])
            + ($this->accrescimentoDelPassaggio !== null ? ['accrescimento' => $this->accrescimentoDelPassaggio] : []) + [
            // I nomi restano anche se la persona sparisce: la chiave esterna è `nullOnDelete`, e un passaggio annullato
            // non impedisce di cancellare l'anagrafica creata per sbaglio (è spesso la ragione dell'annullamento).
            'nomi'     => ['uscente' => $uscente?->anagrafica?->nome, 'entrante' => $entrante?->nome]
                + ($this->erediDelPassaggio !== null ? ['eredi' => collect($this->eredi)->mapWithKeys(fn ($e) => [(int) $e['anagrafica']->id => $e['anagrafica']->nome])->all()] : []),
            // L'ultima quota esistente al passaggio: le quote con un id più alto sono nate dopo (un piano ricalcolato con
            // la titolarità nuova). Per id e non per ora: un piano generato e un passaggio nello stesso secondo non si
            // distinguono dal `created_at`.
            'quota_max_id' => (int) DB::table('rate_quote')->max('id'),
            // Lo stesso per le righe di titolarità: una riga con un id più alto è stata associata dopo il passaggio, e se
            // blocca l'annullamento la via è diversa da quella di una riga che c'era già (giro di verifica, G-3).
            'riga_max_id' => (int) DB::table('anagrafica_immobile')->max('id'),
        ];
    }

    // --- Le righe ---------------------------------------------------------------------------------

    /**
     * Chiude e apre le righe di **un'unità** secondo il tipo. `$quotaEntrante` è la quota del modulo per
     * l'unità principale; per una pertinenza è la quota che chi esce ha lì (`$fonteQuota = 'uscente'`).
     *
     * @return array{riga_entrante_id: ?int, anagrafica_entrante_id: ?int}
     */
    private function applicaRighe(Immobile $unita, string $tipo, ?string $sottotipo, ?TitolaritaImmobile $uscente, ?Anagrafica $entrante, float $quotaEntrante, string $tipologiaEntrante, CarbonImmutable $decorrenza, CarbonImmutable $giornoPrima, string $fonteQuota, ?array $nudiCheTornano = null, bool $nudiPerQuota = false): array
    {
        // Decisione 1130 (righe :630, :793, :859 della tabella): ogni riga che si chiude, si apre o si riscrive cambia la titolarità dalla decorrenza.
        // La richiesta la sposta già al primo giorno del primo esercizio non chiuso dopo l'atto (1113, 1407), dalla 1.13.0-beta.2 anche nella successione (1143, il decesso in `data_atto`);
        // qui la rete per chi chiama senza la richiesta, o senza un esercizio in corso.
        TitolaritaNellAnnoChiuso::controlla((int) $unita->condominio_id, 'decorrenza', $decorrenza, $decorrenza);

        $rigaEntranteId = null;
        $anagraficaEntranteId = $entrante?->id;

        if ($fonteQuota === 'uscente' && $uscente !== null) {
            $quotaEntrante = (float) $uscente->quota;
        }

        switch ($tipo) {
            case 'vendita':
                if ($sottotipo === Subentro::RISERVA_USUFRUTTO) {
                    // Riserva d'usufrutto (decisione 28): lo specchio della costituzione. Chi vende resta, sulla stessa
                    // quota, come usufruttuario; chi compra entra nudo proprietario. Da `chiudi()`/`apriSommando()`, che
                    // scrivono il registro: l'annullamento la disfa come ogni altro passaggio. Si somma come nella vendita
                    // (decisione 28.6, rilievo B5 della Fase 1-bis): i due genitori che donano al figlio, ciascuno, la
                    // nuda proprietà della sua metà, e chi vende che è già usufruttuario dell'altra metà.
                    $this->chiudi($uscente, $giornoPrima);
                    $this->apriSommando($unita, $uscente->anagrafica, 'usufruttuario', (float) $uscente->quota, $decorrenza, $giornoPrima);
                    $rigaEntranteId = $this->apriSommando($unita, $entrante, 'nuda_proprietario', $quotaEntrante, $decorrenza, $giornoPrima);
                    break;
                }
                $this->chiudi($uscente, $giornoPrima);
                $rigaEntranteId = $this->apriSommando($unita, $entrante, $tipologiaEntrante, $quotaEntrante, $decorrenza, $giornoPrima);
                break;

            case 'inizio_locazione':
                $rigaEntranteId = $this->apri($unita, $entrante, 'inquilino', $quotaEntrante, $decorrenza);
                break;

            case 'successione':
                // Decisione 65: il defunto fino al giorno prima del decesso, gli eredi dal giorno del decesso nello stesso ruolo, ciascuno per
                // la sua quota; l'erede che era già titolare con lo stesso ruolo somma (decisione A). Sulla pertinenza la quota che il
                // defunto aveva lì si divide in proporzione. Il passaggio nomina chi entra l'erede di riferimento, o l'unico, o il primo.
                $this->chiudi($uscente, $giornoPrima);
                $this->erediDelPassaggio = [];
                foreach ($this->quoteDegliEredi((float) $uscente->quota) as $i => $quotaErede) {
                    if ($quotaErede <= 0) {
                        continue;
                    }
                    $erede = $this->eredi[$i]['anagrafica'];
                    $id = $this->apriSommando($unita, $erede, (string) $uscente->tipologia, $quotaErede, $decorrenza, $giornoPrima);
                    $this->erediDelPassaggio[] = ['anagrafica_id' => (int) $erede->id, 'quota' => $quotaErede, 'riga_id' => $id];
                    if ($rigaEntranteId === null || (int) $erede->id === (int) $entrante?->id) {
                        $rigaEntranteId = $id;
                        $anagraficaEntranteId = (int) $erede->id;
                    }
                }
                break;

            case 'fine_locazione':
                $this->chiudi($uscente, $giornoPrima);
                if ($entrante !== null) {
                    $rigaEntranteId = $this->apri($unita, $entrante, 'inquilino', $quotaEntrante, $decorrenza);
                }
                break;

            case 'usufrutto':
                if ($sottotipo === 'estinzione' && $this->accrescimento) {
                    // 1.11.0-beta.44: l'usufrutto di chi muore va agli usufruttuari che restano, in proporzione alla loro quota (in centesimi
                    // di punto, con i resti maggiori); ognuno somma la sua parte alla riga che ha (decisione 36). La nuda resta nuda.
                    $usufruttuari = \App\Services\Subentro\AnteprimaPassaggio::usufruttuariCheRestano($uscente, $decorrenza);
                    if ($usufruttuari->isEmpty()) {
                        throw ValidationException::withMessages(['accrescimento' => $unita->nome . ' — nessun altro usufruttuario risulta in corso: l\'usufrutto non si accresce.']);
                    }
                    // Decisione 67 (2): con la nuda di più nudi proprietari l'accrescimento non si registra da qui (la richiesta lo dice prima).
                    if (\App\Services\Subentro\AnteprimaPassaggio::nudiDistintiIl($uscente, $decorrenza)->count() > 1) {
                        throw ValidationException::withMessages(['accrescimento' => $unita->nome . ' — la nuda proprietà è di più nudi proprietari: l\'accrescimento non si registra da qui. Togli la spunta, o correggi le righe a mano da «Modifica associazione».']);
                    }
                    $this->chiudi($uscente, $giornoPrima);
                    $parti = \App\Helpers\MoneyHelper::ripartisciPerQuote((int) round((float) $uscente->quota * 100), $usufruttuari->mapWithKeys(fn (TitolaritaImmobile $t) => [(int) $t->id => (float) $t->quota])->all());
                    $this->accrescimentoDelPassaggio = [];
                    foreach ($usufruttuari as $t) {
                        $parte = round(((int) $parti[(int) $t->id]) / 100, 2);
                        $id = $this->apriSommando($unita, $t->anagrafica, 'usufruttuario', $parte, $decorrenza, $giornoPrima);
                        $this->accrescimentoDelPassaggio[] = ['anagrafica_id' => (int) $t->anagrafica_id, 'quota' => $parte, 'riga_id' => $id];
                        if ($rigaEntranteId === null) {
                            $rigaEntranteId = $id;
                            $anagraficaEntranteId = (int) $t->anagrafica_id;
                        }
                    }
                } elseif ($sottotipo === 'estinzione') {
                    $this->chiudi($uscente, $giornoPrima);
                    // Tutti i nudi proprietari **in corso alla decorrenza** tornano proprietari pieni, ciascuno alla
                    // sua quota. Un nudo chiuso il giorno prima (uscito con un altro passaggio) non torna: era il
                    // difetto R6 della verifica S5. Un nudo nato lo stesso giorno (nuda venduta e usufrutto estinto
                    // nello stesso atto) non si chiude a decorrenza − 1: la sua riga diventa «proprietario».
                    // Decisione 57 (1.11.0-beta.43, D2): non più tutti i nudi in corso, ma quelli dell'usufrutto che finisce — con un
                    // altro usufrutto in corso, non chi esce; senza, anche chi esce —, con la stessa regola dell'anteprima e della
                    // richiesta (`NudiDellEstinzione`).
                    $scelta = app(NudiDellEstinzione::class)->per($uscente, $decorrenza, $nudiCheTornano, $nudiPerQuota);
                    if ($scelta['errore'] !== null) {
                        // La richiesta lo rifiuta già; qui per chi chiama l'action da un'altra strada (una pertinenza, un test).
                        throw ValidationException::withMessages([($scelta['fermo'] ? 'estinzione' : 'nudi_che_tornano') => $unita->nome . ' — ' . $scelta['errore']]);
                    }
                    $nudi = $scelta['nudi'];
                    $this->nudiDelPassaggio = ['da' => $scelta['da'], 'righe' => $nudi->map(fn (TitolaritaImmobile $t) => (int) $t->id)->values()->all(), 'consolida' => $scelta['consolida']];
                    foreach ($nudi as $nudo) {
                        // Consolidamento di legge (scelta di Vincenzo del 04/10/2026): una nuda sola sotto più usufrutti torna
                        // piena solo per la quota dell'usufrutto che finisce, e resta nuda per il resto. Lo stesso per ogni nudo con
                        // «tutti, ciascuno per la sua quota» (decisione 62) e per la nuda sommata che il registro conosce in parte.
                        $quotaPiena = $scelta['consolida'][(int) $nudo->id] ?? null;
                        // Rilievo G4: una parte che vale tutta la riga è un ritorno pieno intero; una parte zero non tocca la nuda.
                        if ($quotaPiena !== null && round((float) $quotaPiena, 2) >= round((float) $nudo->quota, 2)) {
                            $quotaPiena = null;
                        }
                        if ($quotaPiena !== null && round((float) $quotaPiena, 2) <= 0) {
                            continue;
                        }
                        if ($quotaPiena !== null && $nudo->data_inizio !== null && $nudo->data_inizio->equalTo($decorrenza)) {
                            // Rilievo A6: la richiesta lo rifiuta già, con la stessa frase; prima consigliava una data diversa dall'atto.
                            throw ValidationException::withMessages(['decorrenza' => $unita->nome . ' — ' . mb_lcfirst(NudiDellEstinzione::fraseNudaNataLoStessoGiorno($nudo->anagrafica?->nome))]);
                        }
                        if ($quotaPiena !== null) {
                            $this->chiudi($nudo, $giornoPrima);
                            $id = $this->apriSommando($unita, $nudo->anagrafica, 'proprietario', (float) $quotaPiena, $decorrenza, $giornoPrima);
                            $this->apri($unita, $nudo->anagrafica, 'nuda_proprietario', round((float) $nudo->quota - (float) $quotaPiena, 2), $decorrenza);
                            if ($rigaEntranteId === null) {
                                $rigaEntranteId = $id;
                                $anagraficaEntranteId = $nudo->anagrafica_id;
                            }
                            continue;
                        }
                        if ($nudo->data_inizio !== null && $nudo->data_inizio->equalTo($decorrenza)) {
                            // Decisione 36, rilievo R9 della Fase 1-bis della .42: il nudo nato lo stesso giorno che è anche già
                            // proprietario pieno di un'altra parte. Quella riga si chiude il giorno prima e la sua quota si somma
                            // sulla riga cambiata sul posto, con le stesse guardie di `apriSommando()`; il registro dice le due
                            // cose, e l'annullamento le disfa. Una riga piena nata anch'essa oggi non si chiude (sarebbe
                            // rovesciata) e si rifiuta già nella richiesta: la nuda prima dell'estinzione, la piena dopo (rilievo V8).
                            $piena = $unita->titolarita()->where('anagrafica_id', $nudo->anagrafica_id)->where('tipologia', 'proprietario')->get()
                                ->first(fn (TitolaritaImmobile $t) => $t->inCorsoIl($decorrenza) && $t->data_inizio !== null && $t->data_inizio->lte($giornoPrima));
                            $quota = round((float) $nudo->quota + (float) ($piena?->quota ?? 0), 2);
                            if ($piena !== null) {
                                // Giro sulle correzioni (G2): la piena con una data di fine non si richiude al giorno prima.
                                $this->fermaSeHaUnaFine($unita, $nudo->anagrafica, 'proprietario', $piena);
                                $nuova = ['anagrafica_id' => (int) $nudo->anagrafica_id, 'tipologia' => 'proprietario', 'quota' => $quota, 'data_inizio' => $decorrenza->toDateString(), 'data_fine' => null];
                                $this->chiudi($piena, $giornoPrima);
                                if ($sforo = GuardieTitolarita::sforoQuotePerGiorno($unita->titolarita()->get(), $nuova, (int) $nudo->id)) {
                                    throw ValidationException::withMessages(['quota' => $unita->nome . ' — ' . mb_lcfirst(GuardieTitolarita::messaggioSforo('proprietario', $sforo))]);
                                }
                            }
                            $this->registroRighe[] = ['operazione' => 'modificata', 'id' => (int) $nudo->id,
                                'prima' => ['tipologia' => 'nuda_proprietario'] + ($piena !== null ? ['quota' => round((float) $nudo->quota, 2)] : []),
                                'dopo' => ['tipologia' => 'proprietario'] + ($piena !== null ? ['quota' => $quota] : [])];
                            DB::table('anagrafica_immobile')->where('id', $nudo->id)->update(['tipologia' => 'proprietario', 'quota' => $quota, 'updated_at' => now()]);
                            $id = (int) $nudo->id;
                        } else {
                            $this->chiudi($nudo, $giornoPrima);
                            // Decisione 36 (1.11.0-beta.42, D4): il nudo che è già proprietario pieno di un'altra parte
                            // somma, come nella vendita. Prima l'anteprima accettava e la registrazione rifiutava.
                            $id = $this->apriSommando($unita, $nudo->anagrafica, 'proprietario', (float) $nudo->quota, $decorrenza, $giornoPrima);
                        }
                        // Il passaggio nomina chi torna pieno: un altro nudo prima di chi esce, che torna pieno della sua parte.
                        $chiEsce = fn ($anagraficaId) => (int) $anagraficaId === (int) $uscente->anagrafica_id;
                        if ($rigaEntranteId === null || ($chiEsce($anagraficaEntranteId) && ! $chiEsce($nudo->anagrafica_id))) {
                            $rigaEntranteId = $id;
                            $anagraficaEntranteId = $nudo->anagrafica_id;
                        }
                    }
                } else {
                    // Costituzione: il proprietario resta come nudo proprietario, alla stessa quota; entra l'usufruttuario.
                    // Decisione 36 (D4): chi è già nudo proprietario di un'altra parte somma, come nella riserva. Chi entra
                    // non può essere già titolare dell'unità (`AnteprimaPassaggioRequest`), e lì non c'è niente da sommare.
                    $this->chiudi($uscente, $giornoPrima);
                    $this->apriSommando($unita, $uscente->anagrafica, 'nuda_proprietario', (float) $uscente->quota, $decorrenza, $giornoPrima);
                    $rigaEntranteId = $this->apri($unita, $entrante, 'usufruttuario', $quotaEntrante, $decorrenza);
                }
                break;

            default:
                throw ValidationException::withMessages(['tipo' => 'Tipo di passaggio sconosciuto.']);
        }

        return ['riga_entrante_id' => $rigaEntranteId, 'anagrafica_entrante_id' => $anagraficaEntranteId];
    }

    /**
     * La quota di ciascun erede su un'unità, quando il defunto vi aveva `$quotaDefunto`: in proporzione alle quote ereditate, in
     * centesimi di punto interi con i resti maggiori (come la scelta dei nudi, decisione 62). Sull'unità principale le quote del
     * modulo sommano già a quella del defunto, e restano le stesse.
     *
     * @return list<float>
     */
    private function quoteDegliEredi(float $quotaDefunto): array
    {
        $pesi = array_map(fn ($e) => (float) $e['quota'], $this->eredi);
        if ($pesi === [] || array_sum($pesi) <= 0) {
            return [];
        }

        return array_map(fn ($c) => round(((int) $c) / 100, 2), array_values(\App\Helpers\MoneyHelper::ripartisciPerQuote((int) round($quotaDefunto * 100), $pesi)));
    }

    /**
     * Decisione 65 (2): l'arretrato del defunto. Agli eredi: per gestione, unità ed esercizio una riga a credito del defunto e una a
     * debito di ciascun erede, con lo stesso `subentro_id` della coppia (l'annullamento del passaggio le toglie insieme), e i loro id
     * nel registro (`arretrato.saldi`), perché l'annullamento del solo conguaglio e il «regolato fuori» le riconoscano e le lascino
     * stare. A nome del defunto: nessuna riga, e il registro dice la scelta e la cifra — con la rinuncia al conguaglio la coppia non
     * si scrive, e la cifra è tutta la posizione del defunto (rilievo X8 della Fase 1-bis). Le righe che non trovano un esercizio su cui
     * scriversi restano a nome del defunto: il registro ne tiene la somma (`non_scritto`), perché lo storico non dica «in pari» (X9).
     *
     * La parte di ogni erede che viene dagli addebiti a una persona sola del defunto (un contributo, una spesa con la fattura dello studio) ha le sue
     * righe, «Addebiti agli eredi»: il registro ne tiene gli id e le rate degli addebiti (`arretrato.addebiti`), perché il conguaglio le tenga fuori da B
     * (l'addebito non è una quota) e l'addebito non si annulli sotto le righe degli eredi. Sono anche fra `arretrato.saldi`.
     *
     * @param array<string,mixed> $arretrato `AnteprimaPassaggio::calcola()['rate']['arretrato']`
     */
    private function scriviArretrato(Condominio $condominio, Subentro $subentro, array $arretrato, ?TitolaritaImmobile $uscente, CarbonImmutable $decorrenza, bool $rinuncia, array &$avvisi, User $utente): void
    {
        $ids = [];
        // Le righe della parte che viene dagli addebiti del defunto, e le rate di quegli addebiti: il conguaglio le tiene fuori da B, e l'addebito non
        // si annulla finché il passaggio c'è.
        $idsAddebiti = [];
        $rateAddebiti = [];
        $nonScritto = 0;
        $defuntoId = (int) $uscente?->anagrafica_id;
        if ($arretrato['scelta'] === Subentro::ARRETRATO_AGLI_EREDI && $defuntoId > 0) {
            $nomi = Anagrafica::whereKey([$defuntoId, ...collect($arretrato['righe'])->flatMap(fn ($r) => [...array_keys($r['per_erede']), ...array_keys($r['di_cui_addebiti'] ?? [])])->unique()->all()])->pluck('nome', 'id');
            // Il giorno della successione è quello del decesso, che nella successione tardiva è la data dell'atto (decisione 1143).
            $giorno = CarbonImmutable::instance($subentro->dataDellAtto() ?? $decorrenza)->locale('it')->translatedFormat('j F Y');
            $testa = sprintf('Arretrato agli eredi, successione del %s', $giorno);
            $testaAddebiti = sprintf('Addebiti agli eredi, successione del %s', $giorno);
            foreach ($arretrato['righe'] as $riga) {
                [$esercizioId, $origine] = $this->esercizioDeiSaldi($condominio, $riga['esercizio_id'] ?? null);
                if ($esercizioId === null) {
                    $avvisi[] = sprintf('Nessun esercizio su cui scrivere l\'arretrato della gestione «%s»: le righe non sono state scritte.', $riga['gestione'] ?? '?');
                    $nonScritto += (int) array_sum($riga['per_erede']);
                    continue;
                }
                // Per ogni erede la sua parte dell'arretrato in due righe: quella delle quote, e quella degli addebiti (dentro il suo totale).
                $diCuiAddebiti = array_map('intval', (array) ($riga['di_cui_addebiti'] ?? []));
                foreach (array_unique([...array_keys($riga['per_erede']), ...array_keys($diCuiAddebiti)]) as $eredeId) {
                    $importo = (int) ($riga['per_erede'][$eredeId] ?? 0);
                    $addebiti = $diCuiAddebiti[$eredeId] ?? 0;
                    foreach ([[$importo - $addebiti, $testa, false], [$addebiti, $testaAddebiti, true]] as [$parte, $testaRiga, $degliAddebiti]) {
                        if ($parte === 0) {
                            continue;
                        }
                        $descrizione = $this->testaConParti($testaRiga, ($nomi[$defuntoId] ?? '?') . ' → ' . ($nomi[(int) $eredeId] ?? '?'));
                        foreach ([[$defuntoId, -$parte], [(int) $eredeId, $parte]] as [$anagraficaId, $cents]) {
                            $id = (int) Saldo::create([
                                'esercizio_id' => $esercizioId, 'condominio_id' => $condominio->id, 'gestione_id' => $riga['gestione_id'], 'immobile_id' => $riga['immobile_id'],
                                'anagrafica_id' => $anagraficaId, 'saldo_iniziale' => $cents, 'origine' => 'automatico', 'is_applicato' => false,
                                'subentro_id' => $subentro->id, 'descrizione' => $descrizione,
                            ] + $origine)->id;
                            $ids[] = $id;
                            if ($degliAddebiti) {
                                $idsAddebiti[] = $id;
                            }
                        }
                    }
                }
                if ($diCuiAddebiti !== []) {
                    $rateAddebiti = [...$rateAddebiti, ...array_map('intval', (array) ($riga['rate_degli_addebiti'] ?? []))];
                }
            }
        }
        // Gli interessi e le spese senza fattura del defunto: agli eredi come interessi e spese, non con le righe di saldo.
        $accessori = $arretrato['scelta'] === Subentro::ARRETRATO_AGLI_EREDI && $defuntoId > 0 && ($arretrato['accessori'] ?? []) !== []
            ? app(\App\Services\Subentro\AccessoriAgliEredi::class)->scrivi($subentro, $arretrato['accessori'], $defuntoId, $decorrenza, $avvisi, $utente) : [];
        // L'accordo di rientro del defunto si chiude per la successione: il debito che copre passa agli eredi con l'arretrato.
        $accordi = $arretrato['scelta'] === Subentro::ARRETRATO_AGLI_EREDI && $defuntoId > 0
            ? app(\App\Services\Subentro\AccordiDellaSuccessione::class)->chiudi((int) $condominio->id, $defuntoId,
                array_values(array_unique(array_filter([(int) $subentro->immobile_id, ...array_map(fn ($r) => (int) ($r['immobile_id'] ?? 0), $arretrato['righe'] ?? [])]))),
                // Decisione 454: per gli interessi del defunto l'accordo resta in regola fino al decesso (di serie) o vale come una decadenza. Il decesso è
                // la data dell'atto nella successione tardiva (decisione 1143).
                CarbonImmutable::instance($subentro->dataDellAtto() ?? $decorrenza), auth()->id(), (string) ($arretrato['accordo_del_defunto'] ?? \App\Models\Gestionale\AccordoRientro::SUCCESSIONE_IN_REGOLA))
            : [];
        // Decisione 448: gli accessori con un pagamento segnalato rimasti al defunto, perché fra un anno si sappia perché sono ancora suoi.
        $restati = $arretrato['scelta'] === Subentro::ARRETRATO_AGLI_EREDI && $defuntoId > 0
            ? array_values(array_map(fn (array $a) => ['quota_id' => (int) $a['quota_id'], 'causale' => (string) $a['causale'], 'aperto' => (int) $a['aperto']],
                array_filter((array) ($arretrato['accessori_segnalati'] ?? []), fn (array $a) => ! ($a['passa'] ?? false))))
            : [];
        $registro = $subentro->registro ?? [];
        $resta = $rinuncia && $arretrato['scelta'] === Subentro::ARRETRATO_AL_DEFUNTO ? (int) ($arretrato['resta_senza_conguaglio'] ?? 0) : (int) ($arretrato['resta'] ?? 0);
        $registro['arretrato'] = ['scelta' => $arretrato['scelta'], 'totale' => (int) ($arretrato['totale'] ?? 0), 'resta' => $resta, 'saldi' => $ids]
            + ($idsAddebiti !== [] ? ['addebiti' => ['saldi' => $idsAddebiti, 'rate' => array_values(array_unique($rateAddebiti))]] : [])
            + ($accessori !== [] ? ['accessori' => $accessori] : [])
            + ($restati !== [] ? ['restati_al_defunto' => $restati] : [])
            + ($accordi !== [] ? ['accordi' => $accordi] : [])
            // Decisione 483: gli interessi del defunto dopo il decesso, la scelta che sta anche nella colonna del passaggio.
            + (isset($arretrato['interessi_del_defunto']) ? ['interessi_del_defunto' => (string) $arretrato['interessi_del_defunto']] : [])
            // Decisioni 493 (14) e 494 (2): le scelte sugli interessi degli eredi cambiate per questa successione, che stanno anche nella colonna.
            + (is_array($arretrato['interessi_eredi_propri'] ?? null) ? ['interessi_eredi' => $arretrato['interessi_eredi_propri']] : [])
            + ($nonScritto !== 0 ? ['non_scritto' => $nonScritto] : [])
            // Decisione 67 (3): i saldi del defunto da cui l'arretrato è stato calcolato, solo se ne sono nate righe degli eredi.
            + ($ids !== [] ? ['fonti' => array_values(array_map('intval', $arretrato['fonti'] ?? []))] : []);
        $subentro->forceFill(['registro' => $registro])->save();
    }

    /** La rete del rilievo X1: una riga con una data di fine non si richiude al giorno prima per sommare senza fine. */
    private function fermaSeHaUnaFine(Immobile $unita, ?Anagrafica $persona, string $tipologia, TitolaritaImmobile $riga): void
    {
        if ($riga->data_fine === null) {
            return;
        }
        throw ValidationException::withMessages(['decorrenza' => sprintf('%s: %s è già %s di questa unità, e quella riga ha una data di fine, il %s: il passaggio non la riapre senza fine. Annulla prima dallo storico dell\'unità i passaggi successivi, l\'ultimo per primo, oppure correggi le righe a mano da «Modifica associazione».',
            $unita->nome, $persona?->nome ?? 'Questa persona', mb_strtolower(\App\Enums\RuoloAnagraficaImmobile::tryFrom($tipologia)?->label() ?? $tipologia),
            CarbonImmutable::parse($riga->data_fine)->locale('it')->translatedFormat('j F Y'))]);
    }

    private function chiudi(?TitolaritaImmobile $riga, CarbonImmutable $giornoPrima): void
    {
        if ($riga === null) {
            return;
        }
        // Mai `attivo` (D10): una riga chiusa resta attiva con la sua `data_fine`. Per id, non per persona.
        $this->registroRighe[] = ['operazione' => 'chiusa', 'id' => (int) $riga->id,
            'prima' => ['data_fine' => $riga->data_fine?->toDateString()], 'dopo' => ['data_fine' => $giornoPrima->toDateString()]];
        DB::table('anagrafica_immobile')->where('id', $riga->id)->update(['data_fine' => $giornoPrima->toDateString(), 'updated_at' => now()]);
        $riga->data_fine = $giornoPrima;
    }

    /** Apre una riga dopo le guardie (inv. 11 e 12) sullo stato attuale dell'unità. Restituisce l'id. */
    private function apri(Immobile $unita, ?Anagrafica $persona, string $tipologia, float $quota, CarbonImmutable $decorrenza): int
    {
        if ($persona === null) {
            throw ValidationException::withMessages(['anagrafica_entrante_id' => 'Manca chi entra.']);
        }
        $righe = $unita->titolarita()->get();
        $nuova = ['anagrafica_id' => (int) $persona->id, 'tipologia' => $tipologia, 'quota' => $quota, 'data_inizio' => $decorrenza->toDateString(), 'data_fine' => null];

        if ($sovrapposta = GuardieTitolarita::sovrapposizioneStessaPersona($righe, $nuova)) {
            throw ValidationException::withMessages(['anagrafica_entrante_id' => $unita->nome . ' — ' . mb_lcfirst(GuardieTitolarita::messaggioSovrapposizione($sovrapposta))]);
        }
        if ($sforo = GuardieTitolarita::sforoQuotePerGiorno($righe, $nuova)) {
            throw ValidationException::withMessages(['quota' => $unita->nome . ' — ' . mb_lcfirst(GuardieTitolarita::messaggioSforo($tipologia, $sforo))]);
        }

        $riga = $unita->titolarita()->create([
            'anagrafica_id' => $persona->id, 'tipologia' => $tipologia, 'quota' => $quota,
            'data_inizio' => $decorrenza->toDateString(), 'data_fine' => null, 'attivo' => true,
        ]);
        $this->registroRighe[] = ['operazione' => 'aperta', 'id' => (int) $riga->id,
            'dopo' => ['anagrafica_id' => (int) $persona->id, 'tipologia' => $tipologia, 'quota' => round($quota, 2), 'data_inizio' => $decorrenza->toDateString(), 'data_fine' => null]];
        // La persona è del condominio (già così per «Associa»).
        $persona->condomini()->syncWithoutDetaching([$unita->condominio_id]);

        return (int) $riga->id;
    }

    /**
     * Decisione A: se chi entra è già titolare con lo stesso ruolo alla decorrenza (il comproprietario che
     * compra l'altra metà), la sua riga si chiude a decorrenza − 1 e se ne apre una alla quota somma.
     *
     * Se la sua riga è nata **lo stesso giorno** — due comproprietari che vendono insieme allo stesso
     * acquirente, registrati come due passaggi con la stessa decorrenza — non c'è niente da chiudere
     * (una riga 01/05 → 30/04 sarebbe rovesciata): la quota si **somma su quella riga**, dopo le stesse
     * guardie (verifica indipendente S5, R2).
     */
    private function apriSommando(Immobile $unita, ?Anagrafica $entrante, string $tipologia, float $quota, CarbonImmutable $decorrenza, CarbonImmutable $giornoPrima): int
    {
        if ($entrante === null) {
            throw ValidationException::withMessages(['anagrafica_entrante_id' => 'Manca chi entra.']);
        }
        $righeEntrante = $unita->titolarita()->where('anagrafica_id', $entrante->id)->where('tipologia', $tipologia)->get()
            ->filter(fn (TitolaritaImmobile $t) => $t->inCorsoIl($decorrenza) && $t->data_inizio !== null);
        // Rilievo X1 della Fase 1-bis della .44: una riga con una data di fine — scritta da un passaggio registrato dopo, o a mano — non si
        // chiude al giorno prima per riaprire la somma senza fine, sopra ciò che è successo dopo. La richiesta lo dice prima, con la
        // strada, per ogni ramo che somma (vendita, riserva, costituzione, successione, accrescimento, nudi che tornano pieni: giro sulle
        // correzioni, G1); questa è la rete, anche per il nudo nato il giorno dell'estinzione (G2).
        if (($chiusa = $righeEntrante->first(fn (TitolaritaImmobile $t) => $t->data_fine !== null)) !== null) {
            $this->fermaSeHaUnaFine($unita, $entrante, $tipologia, $chiusa);
        }

        $stessoGiorno = $righeEntrante->first(fn (TitolaritaImmobile $t) => $t->data_inizio->equalTo($decorrenza));
        if ($stessoGiorno !== null) {
            $nuovaQuota = round((float) $stessoGiorno->quota + $quota, 2);
            $righe = $unita->titolarita()->get();
            $nuova = ['anagrafica_id' => (int) $entrante->id, 'tipologia' => $tipologia, 'quota' => $nuovaQuota, 'data_inizio' => $decorrenza->toDateString(), 'data_fine' => null];
            if ($sforo = GuardieTitolarita::sforoQuotePerGiorno($righe, $nuova, (int) $stessoGiorno->id)) {
                throw ValidationException::withMessages(['quota' => $unita->nome . ' — ' . mb_lcfirst(GuardieTitolarita::messaggioSforo($tipologia, $sforo))]);
            }
            $this->registroRighe[] = ['operazione' => 'modificata', 'id' => (int) $stessoGiorno->id,
                'prima' => ['quota' => round((float) $stessoGiorno->quota, 2)], 'dopo' => ['quota' => $nuovaQuota]];
            DB::table('anagrafica_immobile')->where('id', $stessoGiorno->id)->update(['quota' => $nuovaQuota, 'updated_at' => now()]);

            return (int) $stessoGiorno->id;
        }

        $giaTitolare = $righeEntrante->first(fn (TitolaritaImmobile $t) => $t->data_inizio->lte($giornoPrima));
        if ($giaTitolare !== null) {
            $quota = round((float) $giaTitolare->quota + $quota, 2);
            $this->chiudi($giaTitolare, $giornoPrima);
        }

        return $this->apri($unita, $entrante, $tipologia, $quota, $decorrenza);
    }

    private function applicaAllaPertinenza(Condominio $condominio, Immobile $principale, int $pertinenzaId, Subentro $padre, string $tipo, ?string $sottotipo, ?TitolaritaImmobile $uscente, ?Anagrafica $entrante, CarbonImmutable $decorrenza, CarbonImmutable $giornoPrima, User $utente): void
    {
        $pertinenza = $principale->pertinenze()->whereKey($pertinenzaId)->first();
        if ($pertinenza === null) {
            throw ValidationException::withMessages(['pertinenze' => 'Una delle pertinenze spuntate non appartiene a questa unità.']);
        }

        $uscenteLi = null;
        if ($uscente !== null) {
            $uscenteLi = TitolaritaImmobile::rigaCheEsceDallaPertinenza($pertinenza, (int) $uscente->anagrafica_id, (string) $uscente->tipologia, $giornoPrima, blocca: true);
            if ($uscenteLi === null) {
                $ruolo = RuoloAnagraficaImmobile::tryFrom((string) $uscente->tipologia)?->label() ?? $uscente->tipologia;
                throw ValidationException::withMessages(['pertinenze' => sprintf('%s: %s non risulta %s alla data del passaggio. Togli la spunta, o registra il passaggio dalla pertinenza.', $pertinenza->nome, $uscente->anagrafica?->nome, mb_strtolower($ruolo))]);
            }
        }

        $this->registroRighe = [];
        $this->nudiDelPassaggio = null;
        $this->erediDelPassaggio = null;
        $this->accrescimentoDelPassaggio = null;
        $esito = $this->applicaRighe($pertinenza, $tipo, $sottotipo, $uscenteLi, $entrante, 100.0, (string) $padre->tipologia, $decorrenza, $giornoPrima, 'uscente');

        Subentro::create([
            'condominio_id'          => $condominio->id,
            'immobile_id'            => $pertinenza->id,
            'subentro_padre_id'      => $padre->id,
            'anagrafica_uscente_id'  => $uscenteLi?->anagrafica_id,
            'anagrafica_entrante_id' => $esito['anagrafica_entrante_id'],
            'riga_uscente_id'        => $uscenteLi?->id,
            'riga_entrante_id'       => $esito['riga_entrante_id'],
            'tipologia'              => $padre->tipologia,
            'tipo_passaggio'         => $tipo,
            'decorrenza'             => $decorrenza->toDateString(),
            'data_atto'              => $padre->data_atto?->toDateString(),
            // Giro stretto della .50 (G7): il box spuntato nella locazione sta nello stesso contratto dell'unità, con il suo regime e la sua
            // scadenza (il prospetto del box legge il regime dal passaggio sulla sua riga, il figlio).
            'data_fine_locazione'    => $padre->data_fine_locazione?->toDateString(),
            'regime_contratto'       => $padre->regime_contratto,
            'estremi_titolo'         => $padre->estremi_titolo,
            'copia_autentica_il'     => $padre->copia_autentica_il?->toDateString(),
            'nota'                   => $padre->nota,
            'nota_cancello'          => $padre->nota_cancello,
            'utente_id'              => $utente->id,
            // Decisione 483: la scelta sugli interessi del defunto vale anche sulle rate della pertinenza.
            'interessi_del_defunto'  => $padre->interessi_del_defunto,
            // Rilievo D7 della Fase 1-bis della beta.41: la scelta sull'ordinaria vale anche per la pertinenza, come il
            // sottotipo della riserva. I passaggi dopo (`ConguaglioPassaggio`) la leggono unità per unità. Non le voci
            // spostate: lo spostamento è uno per tutta la tabella, e l'annullamento lo legge dal padre.
            'registro'               => $this->registro($tipo, $uscenteLi, $entrante, $sottotipo, (int) $pertinenza->id)
                + array_intersect_key($padre->registro ?? [], ['ordinaria_dopo_atto' => true, 'ordinaria_ereditata_da' => true]),
        ]);
    }

    // --- La coppia in saldi (D9) --------------------------------------------------------------------

    /**
     * La parte di ogni coppia che viene da spese di una sola unità, per il registro: gestione, unità, esercizio, chi esce, chi entra e la cifra (positiva
     * a debito di chi entra), che può avere un verso diverso da quello della coppia netta. Il consuntivo per persona la toglie dalle coppie e dalla cifra regolata fra le parti, perché quella spesa non è nelle quote.
     *
     * @return list<array{gestione_id: int, immobile_id: int, esercizio_id: ?int, anagrafica_uscente_id: int, anagrafica_entrante_id: int, importo: int}>
     */
    private static function coppiePersonali(?array $conguaglio, mixed $uscenteId): array
    {
        if ($conguaglio === null || $uscenteId === null) {
            return [];
        }
        $esito = [];
        foreach ($conguaglio['coppie'] ?? [] as $c) {
            // Solo la parte personale nulla si salta: la coppia netta può avere il verso opposto, o essere più piccola, per la parte ordinaria.
            if ((int) ($c['personale'] ?? 0) === 0) {
                continue;
            }
            $esito[] = ['gestione_id' => (int) $c['gestione_id'], 'immobile_id' => (int) $c['immobile_id'], 'esercizio_id' => $c['esercizio_id'] === null ? null : (int) $c['esercizio_id'],
                'anagrafica_uscente_id' => (int) $uscenteId, 'anagrafica_entrante_id' => (int) ($c['anagrafica_entrante_id'] ?? $conguaglio['anagrafica_entrante_id']),
                'importo' => (int) $c['personale']];
        }

        return $esito;
    }

    /**
     * Le righe che la coppia avrebbe avuto nei saldi, quando le parti la regolano fra loro (Coda 1217): una a credito di chi esce e una a debito di chi entra,
     * con l'esercizio dove sarebbero state scritte e quello d'origine, come `scriviCoppie`. Con le rate di due anni nello stesso passaggio la cifra della gestione
     * è una sola, e il conguaglio di ogni anno deve contarne la sua parte.
     *
     * @return list<array{gestione_id: int, immobile_id: int, esercizio_id: ?int, esercizio_origine_id: ?int, anagrafica_id: int, importo: int}>
     */
    private function regolatoPerEsercizio(Condominio $condominio, array $conguaglio): array
    {
        $righe = [];
        foreach ($conguaglio['coppie'] as $c) {
            if ((int) $c['importo'] === 0) {
                continue;
            }
            [$esercizioId, $origine] = $this->esercizioDeiSaldi($condominio, $c['esercizio_id'] ?? null);
            foreach ([[(int) $conguaglio['anagrafica_uscente_id'], -(int) $c['importo']], [(int) ($c['anagrafica_entrante_id'] ?? $conguaglio['anagrafica_entrante_id']), (int) $c['importo']]] as [$anagraficaId, $importo]) {
                $righe[] = Subentro::rigaRegolata((int) $c['gestione_id'], (int) $c['immobile_id'], $esercizioId ?? $c['esercizio_id'] ?? null, $origine['esercizio_origine_id'] ?? null, $anagraficaId, $importo);
            }
        }

        return $righe;
    }

    /**
     * L'esercizio dei saldi di un passaggio, l'arretrato agli eredi e le coppie del conguaglio (tabella stato × azione, righe S04 e S05): l'in corso, con
     * l'esercizio della riga (del suo piano) come origine dichiarata quando è un altro, terminato, approvato o bloccato (decisioni 1081, 1113; colonna b
     * dalla 1.13.0-beta.2, tappa 2: laboratorio K87). La regola è una sola, `Saldo::doveScriveIlPassaggio`, con il versamento degli eredi (S06). Senza
     * l'in corso, nessuno: chi chiama lo dice in un avviso.
     *
     * @return array{0: ?int, 1: array<string, mixed>} l'esercizio dove si scrive, e le colonne dell'origine
     */
    private function esercizioDeiSaldi(Condominio $condominio, int|string|null $esercizioDellaRiga): array
    {
        return Saldo::doveScriveIlPassaggio((int) $condominio->id, $esercizioDellaRiga);
    }

    /** @param array<string,mixed> $conguaglio `AnteprimaPassaggio::calcola()['rate']['conguaglio']` */
    private function scriviCoppie(Condominio $condominio, Subentro $subentro, array $conguaglio, CarbonImmutable $decorrenza, array &$avvisi): int
    {
        $uscenteId = (int) $conguaglio['anagrafica_uscente_id'];
        // Chi entra sta dentro la coppia (S8-30: con più nudi proprietari all'estinzione dell'usufrutto ogni
        // coppia ha il suo); il campo del conguaglio resta il ripiego.
        $entrantiIds = array_values(array_unique(array_map(fn ($c) => (int) ($c['anagrafica_entrante_id'] ?? $conguaglio['anagrafica_entrante_id']), $conguaglio['coppie'])));
        $nomi = Anagrafica::whereKey([$uscenteId, ...$entrantiIds])->pluck('nome', 'id');
        $testa = sprintf('Conguaglio passaggio del %s', $decorrenza->locale('it')->translatedFormat('j F Y'));
        $scritte = 0;

        foreach ($conguaglio['coppie'] as $c) {
            if ((int) $c['importo'] === 0) {
                continue;
            }
            $entranteId = (int) ($c['anagrafica_entrante_id'] ?? $conguaglio['anagrafica_entrante_id']);
            // `saldi.descrizione` è varchar(255): due nomi lunghi non devono far fallire la registrazione (S8-29).
            $descrizione = $this->testaConParti($testa, ($nomi[$uscenteId] ?? '?') . ' → ' . ($nomi[$entranteId] ?? '?'));
            [$esercizioId, $origine] = $this->esercizioDeiSaldi($condominio, $c['esercizio_id'] ?? null);
            if ($esercizioId === null) {
                $avvisi[] = sprintf('Nessun esercizio su cui scrivere il conguaglio della gestione «%s»: la coppia non è stata scritta.', $c['gestione'] ?? '?');
                continue;
            }
            foreach ([[$uscenteId, -(int) $c['importo']], [$entranteId, (int) $c['importo']]] as [$anagraficaId, $importo]) {
                Saldo::create([
                    'esercizio_id'   => $esercizioId,
                    'condominio_id'  => $condominio->id,
                    'gestione_id'    => $c['gestione_id'],
                    'immobile_id'    => $c['immobile_id'],
                    'anagrafica_id'  => $anagraficaId,
                    'saldo_iniziale' => $importo,
                    'origine'        => 'automatico',
                    'is_applicato'   => false,
                    'subentro_id'    => $subentro->id,
                    'descrizione'    => $descrizione,
                ] + $origine);
            }
            $scritte++;
        }

        return $scritte;
    }

    /**
     * Decisione 1146: le spese dell'anno chiuso dopo il decesso che passano agli eredi. Per ogni coppia del riquadro (gestione, unità, esercizio chiuso, erede)
     * una riga a credito del defunto e una a debito dell'erede, che sommano zero, nei saldi dell'in corso con l'esercizio chiuso come origine
     * (`Saldo::doveScriveIlPassaggio`), con il `subentro_id` del passaggio: l'annullamento le toglie con le altre. Gli id vanno nel registro.
     *
     * Ogni riga passa da `Saldo::create`, quindi dalla guardia sui modelli (`SottoLaGuardiaDegliEsercizi`): un esercizio approvato o bloccato la
     * rifiuta con la frase, e la transazione toglie tutto. Senza l'in corso non si scrive in un altro esercizio e non si va avanti con un avviso: la
     * scelta è dell'amministratore, e la successione si rifiuta con la frase che dice che cosa fare.
     *
     * @param list<array{gestione_id: int, gestione: ?string, immobile_id: int, esercizio_id: int, anagrafica_entrante_id: int, importo: int}> $coppie
     */
    private function scriviSpeseDopoIlDecesso(Condominio $condominio, Subentro $subentro, array $coppie, int $defuntoId, CarbonImmutable $decesso): void
    {
        if ($coppie === [] || $defuntoId === 0) {
            return;
        }
        $nomi = Anagrafica::whereKey([$defuntoId, ...array_map(fn (array $c) => (int) $c['anagrafica_entrante_id'], $coppie)])->pluck('nome', 'id');
        $esercizi = \App\Models\Esercizio::whereIn('id', array_map(fn (array $c) => (int) $c['esercizio_id'], $coppie))->get()->keyBy('id');
        $ids = [];
        foreach ($coppie as $c) {
            if ((int) $c['importo'] === 0) {
                continue;
            }
            [$esercizioId, $origine] = $this->esercizioDeiSaldi($condominio, (int) $c['esercizio_id']);
            $esercizio = $esercizi->get((int) $c['esercizio_id']);
            if ($esercizioId === null) {
                throw ValidationException::withMessages(['spese_dopo_il_decesso' => sprintf(
                    'Non c\'è un esercizio in corso su cui scrivere le spese %s dopo il decesso: la successione non è stata registrata. Apri il nuovo esercizio, o scegli «Restano %s».',
                    $esercizio !== null ? SuccessioneTardiva::detto($esercizio, 'del') : 'dell\'anno chiuso', isset($nomi[$defuntoId]) ? \App\Services\Subentro\FrasiObbligati::a((string) $nomi[$defuntoId]) : 'al defunto')]);
            }
            $testa = sprintf('Spese %s dopo il decesso del %s', $esercizio !== null ? SuccessioneTardiva::detto($esercizio, 'del') : 'dell\'anno chiuso',
                $decesso->locale('it')->translatedFormat('j F Y'));
            $descrizione = $this->testaConParti($testa, ($nomi[$defuntoId] ?? '?') . ' → ' . ($nomi[(int) $c['anagrafica_entrante_id']] ?? '?'));
            foreach ([[$defuntoId, -(int) $c['importo']], [(int) $c['anagrafica_entrante_id'], (int) $c['importo']]] as [$anagraficaId, $importo]) {
                $ids[] = (int) Saldo::create([
                    'esercizio_id' => $esercizioId, 'condominio_id' => $condominio->id, 'gestione_id' => $c['gestione_id'], 'immobile_id' => $c['immobile_id'],
                    'anagrafica_id' => $anagraficaId, 'saldo_iniziale' => $importo, 'origine' => 'automatico', 'is_applicato' => false,
                    'subentro_id' => $subentro->id, 'descrizione' => $descrizione,
                ] + $origine)->id;
            }
        }
        $registro = $subentro->fresh()->registro ?? [];
        $registro['spese_dopo_il_decesso'] = ($registro['spese_dopo_il_decesso'] ?? []) + ['saldi' => $ids];
        $subentro->forceFill(['registro' => $registro])->save();
    }

    /**
     * Coda 1008: i giorni dopo l'atto dell'anno chiuso che passano a chi compra. Per ogni coppia del riquadro (gestione, unità, esercizio chiuso) una riga a
     * credito di chi vende e una a debito di chi compra, che sommano zero, nei saldi dell'in corso con l'esercizio chiuso come origine
     * (`Saldo::doveScriveIlPassaggio`), con il `subentro_id` del passaggio: l'annullamento le toglie con le altre. Gli id vanno nel registro.
     *
     * Ogni riga passa da `Saldo::create`, quindi dalla guardia sui modelli (`SottoLaGuardiaDegliEsercizi`). Senza l'in corso la registrazione si rifiuta con la
     * frase: la scelta è dell'amministratore, e non si scrive in un altro esercizio.
     *
     * @param list<array{gestione_id: int, gestione: ?string, immobile_id: int, esercizio_id: int, anagrafica_entrante_id: int, importo: int}> $coppie
     */
    private function scriviGiorniDellAnnoChiuso(Condominio $condominio, Subentro $subentro, array $coppie, int $uscenteId, CarbonImmutable $atto): void
    {
        if ($coppie === [] || $uscenteId === 0) {
            return;
        }
        $nomi = Anagrafica::whereKey([$uscenteId, ...array_map(fn (array $c) => (int) $c['anagrafica_entrante_id'], $coppie)])->pluck('nome', 'id');
        $esercizi = \App\Models\Esercizio::whereIn('id', array_map(fn (array $c) => (int) $c['esercizio_id'], $coppie))->get()->keyBy('id');
        $ids = [];
        foreach ($coppie as $c) {
            if ((int) $c['importo'] === 0) {
                continue;
            }
            [$esercizioId, $origine] = $this->esercizioDeiSaldi($condominio, (int) $c['esercizio_id']);
            $esercizio = $esercizi->get((int) $c['esercizio_id']);
            $deiGiorni = $esercizio !== null ? SuccessioneTardiva::detto($esercizio, 'del') : 'dell\'anno chiuso';
            if ($esercizioId === null) {
                throw ValidationException::withMessages(['giorni_dell_anno_chiuso' => sprintf(
                    'Non c\'è un esercizio in corso su cui scrivere i giorni %s: il passaggio non è stato registrato. Apri il nuovo esercizio, o scegli «Restano %s».',
                    $deiGiorni, isset($nomi[$uscenteId]) ? \App\Services\Subentro\FrasiObbligati::a((string) $nomi[$uscenteId]) : 'a chi vende')]);
            }
            $testa = sprintf('Giorni %s, vendita del %s', $deiGiorni, $atto->format('d/m/Y'));
            $descrizione = $this->testaConParti($testa, ($nomi[$uscenteId] ?? '?') . ' → ' . ($nomi[(int) $c['anagrafica_entrante_id']] ?? '?'));
            foreach ([[$uscenteId, -(int) $c['importo']], [(int) $c['anagrafica_entrante_id'], (int) $c['importo']]] as [$anagraficaId, $importo]) {
                $ids[] = (int) Saldo::create([
                    'esercizio_id' => $esercizioId, 'condominio_id' => $condominio->id, 'gestione_id' => $c['gestione_id'], 'immobile_id' => $c['immobile_id'],
                    'anagrafica_id' => $anagraficaId, 'saldo_iniziale' => $importo, 'origine' => 'automatico', 'is_applicato' => false,
                    'subentro_id' => $subentro->id, 'descrizione' => $descrizione,
                ] + $origine)->id;
            }
        }
        $registro = $subentro->fresh()->registro ?? [];
        $registro['giorni_dell_anno_chiuso'] = ($registro['giorni_dell_anno_chiuso'] ?? []) + ['saldi' => $ids];
        $subentro->forceFill(['registro' => $registro])->save();
    }

    // --- Le bozze che passano (decisione 25, B3a) ----------------------------------------------------

    /**
     * Cambia l'intestatario delle bozze che il pannello ha detto che passano, **quota per quota** e con gli stessi
     * numeri (anteprima = scrittura): l'importo della rata non cambia, il riparto non si rifà.
     *
     * - Ogni quota si rilegge con il lock e con le stesse condizioni del calcolo — ancora di chi esce, rata in bozza,
     *   non emessa a giornale, non pagata: se nel frattempo una è stata emessa o incassata, non si scrive niente e si
     *   chiede di ricaricare, invece di spostare una quota che non è più una bozza.
     * - Il **saldo pregresso** dentro la quota (metodo «spalmati», o «prima rata» quando la prima è ancora in bozza)
     *   non passa: la quota di chi entra porta il solo preventivo, e a chi esce resta una quota sua sulla stessa rata
     *   con il pregresso, nella forma che il generatore dà alle quote di soli saldi (`tipo = saldo_iniziale`,
     *   `quota_pura_gestione = 0`) — l'emissione la chiude sul Fondo passate gestioni come la rata 0: a debito in AVERE, a
     *   credito in DARE, con il credito riportato in AVERE su «Crediti verso condomini» a nome di chi esce (decisione 71,
     *   1.11.0-beta.49). Finché la sua rata è in bozza il credito esce da «Passate gestioni» con il rimborso o la
     *   compensazione; dopo l'emissione, da «Crediti verso condomini» (`RataQuote::ruoloDelCredito`).
     * - `regole_calcolo.riassegnazione` ricorda da chi viene la quota, con quale passaggio e di chi è il riparto
     *   (`righe_di`): le `righe_riparto` restano del soggetto per cui il piano è stato generato, e un passaggio
     *   successivo le rilegge da lì.
     * - I promemoria delle scadenze nel portale seguono le quote ({@see EventiRataCondomino}).
     *
     * @param array<string,mixed> $conguaglio `AnteprimaPassaggio::calcola()['rate']['conguaglio']`
     */
    private function riassegnaBozze(Subentro $subentro, array $conguaglio, CarbonImmutable $decorrenza, User $utente): int
    {
        $uscenteId = (int) $conguaglio['anagrafica_uscente_id'];
        $entranteId = (int) $conguaglio['anagrafica_entrante_id'];
        $adesso = now();
        $rateToccate = [];
        $registroQuote = [];

        foreach ($conguaglio['bozze_riassegnate'] as $b) {
            $quota = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
                ->where('rate_quote.id', $b['rata_quote_id'])
                ->where('rate_quote.anagrafica_id', $uscenteId)
                ->where('rate.stato', 'bozza')
                ->whereNull('rate_quote.scrittura_contabile_id')
                ->where('rate_quote.importo_pagato', 0)
                ->lockForUpdate()
                ->first(['rate_quote.*']);
            if ($quota === null) {
                throw ValidationException::withMessages(['passaggio' => sprintf('La rata %d del piano «%s» non è più una bozza da passare a chi entra (è stata emessa o incassata mentre registravi): ricarica il pannello e riprova.', $b['rata'], $b['piano'])]);
            }

            $regole = is_string($quota->regole_calcolo) ? (json_decode($quota->regole_calcolo, true) ?: []) : [];
            $quotaPura = (int) $b['quota_pura'];
            $pregresso = (int) $quota->importo - $quotaPura;
            $traccia = [
                'da_anagrafica_id' => $uscenteId,
                'subentro_id'      => $subentro->id,
                'decorrenza'       => $decorrenza->toDateString(),
                // Di chi è il riparto: di chi aveva la quota, o di chi l'aveva prima di lui (catena di passaggi).
                'righe_di'         => (int) ($regole['riassegnazione']['righe_di'] ?? $uscenteId),
                'il'               => $adesso->toIso8601String(),
                'da'               => 'user_' . $utente->id,
            ];

            $regoleEntrante = $regole;
            $regoleEntrante['riassegnazione'] = $traccia;
            if ($pregresso !== 0) {
                $regoleEntrante['importi'] = ['quota_pura_gestione' => $quotaPura, 'saldo_usato' => 0, 'totale_calcolato' => $quotaPura];
                // Coda 313: la parte ad personam è della spesa dell'anno, e segue la quota a chi entra. Senza la chiave (una quota generata
                // prima che ci fosse) la ricava il registro del riparto di `righe_di` (`RataQuote::partiAdPersonam`).
                if (array_key_exists('addebito_diretto', (array) ($regole['importi'] ?? []))) {
                    $regoleEntrante['importi']['addebito_diretto'] = (int) $regole['importi']['addebito_diretto'];
                }
                unset($regoleEntrante['dettagli_saldo'], $regoleEntrante['note_saldo']);
            }
            $voce = ['id' => (int) $quota->id, 'rata_id' => (int) $quota->rata_id,
                'prima' => ['anagrafica_id' => $uscenteId, 'importo' => (int) $quota->importo, 'stato' => $quota->stato, 'regole_calcolo' => $quota->regole_calcolo],
                'dopo' => ['anagrafica_id' => $entranteId, 'importo' => $quotaPura, 'stato' => $quotaPura <= 0 ? 'credito' : 'da_pagare'],
                'gemella_id' => null];
            DB::table('rate_quote')->where('id', $quota->id)->update([
                'anagrafica_id'  => $entranteId,
                'importo'        => $quotaPura,
                'stato'          => $quotaPura <= 0 ? 'credito' : 'da_pagare',
                'regole_calcolo' => json_encode($regoleEntrante),
                'updated_at'     => $adesso,
            ]);

            if ($pregresso !== 0) {
                // A chi esce resta il suo pregresso, nella forma delle quote di soli saldi del generatore.
                $diChiEsce = (array) $quota;
                unset($diChiEsce['id']);
                $voce['gemella_id'] = (int) DB::table('rate_quote')->insertGetId(array_replace($diChiEsce, [
                    'anagrafica_id'  => $uscenteId,
                    'importo'        => $pregresso,
                    'importo_pagato' => 0,
                    'stato'          => $pregresso <= 0 ? 'credito' : 'da_pagare',
                    'tipo'           => 'saldo_iniziale',
                    'regole_calcolo' => json_encode(array_filter([
                        'origine'        => $regole['origine'] ?? null,
                        // Coda 313: la quota del solo pregresso non ha spesa dell'anno, quindi nemmeno una parte ad personam da chiudere.
                        'importi'        => ['quota_pura_gestione' => 0, 'saldo_usato' => $pregresso, 'totale_calcolato' => $pregresso, 'addebito_diretto' => 0],
                        'parametri'      => $regole['parametri'] ?? null,
                        'dettagli_saldo' => $regole['dettagli_saldo'] ?? null,
                        'note_saldo'     => $regole['note_saldo'] ?? null,
                        'divisa_da'      => ['rata_quote_id' => (int) $quota->id, 'subentro_id' => $subentro->id, 'decorrenza' => $decorrenza->toDateString()],
                        'audit'          => $regole['audit'] ?? null,
                    ], fn ($v) => $v !== null)),
                    'created_at'     => $adesso,
                    'updated_at'     => $adesso,
                ]));
            }
            $rateToccate[(int) $quota->rata_id] = true;
            $registroQuote[] = $voce;
        }

        $registro = $subentro->registro ?? [];
        $registro['quote'] = $registroQuote;
        $subentro->forceFill(['registro' => $registro])->save();

        app(EventiRataCondomino::class)->seguonoLeQuote(array_keys($rateToccate), [$uscenteId, $entranteId], $utente);

        return count($conguaglio['bozze_riassegnate']);
    }

    // --- Documento e promemoria --------------------------------------------------------------------

    /** «Testa (parti)» dentro i 255 caratteri di un varchar: si troncano le parti con «…», la testa resta intera. */
    private function testaConParti(string $testa, string $parti): string
    {
        $spazio = 255 - mb_strlen($testa) - 3; // « (» e «)»
        if (mb_strlen($parti) > $spazio) {
            $parti = mb_substr($parti, 0, max(0, $spazio - 1)) . '…';
        }

        return "{$testa} ({$parti})";
    }

    /** Il record del documento per un file già su disco (`$path`); `documenti.name` è varchar(255): le parti si troncano. */
    private function salvaDocumento(Immobile $immobile, UploadedFile $file, string $path, string $tipo, CarbonImmutable $decorrenza, ?string $uscente, ?string $entrante, User $utente): Documento
    {
        $cosa = in_array($tipo, ['inizio_locazione', 'fine_locazione'], true) ? 'Contratto di locazione' : 'Titolo di provenienza';
        $testa = sprintf('%s — passaggio del %s', $cosa, $decorrenza->locale('it')->translatedFormat('j F Y'));
        $parti = implode(' → ', array_filter([$uscente, $entrante]));
        $nome = $parti !== '' ? $this->testaConParti($testa, $parti) : $testa;

        // Passa dalla relazione: `Documento::create()` scarterebbe `documentable_*` (non sono nel fillable).
        // Nessun `condomini()->attach()`, nessuna anagrafica: solo l'amministratore (decisione B).
        $documento = $immobile->documenti()->create([
            'name'         => $nome,
            'description'  => 'Allegato a «Registra passaggio». Riservato all\'amministratore.',
            'path'         => $path,
            'mime_type'    => $file->getClientMimeType(),
            'file_size'    => $file->getSize(),
            'created_by'   => $utente->id,
            'is_published' => false,
            'is_approved'  => true,
        ]);

        return $documento;
    }

    private function creaPromemoria(Condominio $condominio, Immobile $immobile, Subentro $subentro, array $dati, User $utente, array &$avvisi): ?Evento
    {
        if (empty($dati['promemoria_scadenza']) || empty($dati['data_fine_locazione']) || empty($dati['promemoria_giorni'])) {
            return null;
        }
        $inquilino = $subentro->entrante?->nome ?? $dati['entrante']?->nome ?? 'l\'inquilino';
        $scadenza = $dati['data_fine_locazione'];
        $giorni = (int) $dati['promemoria_giorni'];

        try {
            return InboxService::createTask(
                tipo: EventoTipo::SCADENZA,
                title: sprintf('Scade la locazione di %s — %s', $inquilino, $immobile->nome),
                description: sprintf('Il contratto di locazione di %s su %s scade il %s. Il promemoria è stato chiesto con %d giorni di anticipo registrando il passaggio.', $inquilino, $immobile->nome, $scadenza->locale('it')->translatedFormat('j F Y'), $giorni),
                // `Carbon`, non `CarbonImmutable`: la firma di `createTask` lo pretende.
                scadenza: Carbon::instance($scadenza)->subDays($giorni)->setTime(9, 0),
                createdByUserId: $utente->id,
                condominioId: $condominio->id,
                context: ['subentro_id' => $subentro->id, 'immobile_id' => $immobile->id, 'scadenza_contratto' => $scadenza->toDateString()],
                actionUrl: route('admin.gestionale.immobili.anagrafiche.index', ['condominio' => $condominio->id, 'immobile' => $immobile->id]),
                eventableType: Subentro::class,
                eventableId: $subentro->id,
            );
        } catch (\Throwable $e) {
            report($e);
            $avvisi[] = 'Il promemoria in agenda non è stato creato: il passaggio è registrato, il promemoria puoi aggiungerlo dall\'agenda.';

            return null;
        }
    }
}
