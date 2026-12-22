<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Subentro;

use App\Helpers\DateHelper;
use App\Enums\NaturaGestione;
use App\Enums\RuoloAnagraficaImmobile;
use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\Subentro;
use App\Models\Immobile;
use App\Models\TitolaritaImmobile;
use App\Services\Assemblee\Sala\TesteDelCondominio;
use App\Services\Assemblee\Sala\TesteDellaSala;
use App\Support\ImportoInParole;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Il pannello «Cosa cambierà» di «Registra passaggio»: quattro blocchi al futuro, calcolati qui e
 * mai lato client (§6.4 di `docs/pertinenze_vendita_locazione.md`).
 *
 * 1. **Anagrafica** — chi risulterà titolare fino a quando, chi da quando, con che ruolo e quota.
 * 2. **Rate già emesse** — le rate dell'unità già emesse, la morosità di chi esce, e il conguaglio.
 * 3. **Chi resta obbligato** — la solidarietà dell'art. 63 co. 4 disp. att. c.c., la copia autentica
 *    del titolo (co. 5), o — per la locazione — chi risponde verso il condominio.
 * 4. **Cosa non cambia** — millesimi, tabelle, teste, pertinenze: sempre quattro righe.
 *
 * Più il **cancello (1)** della decisione 14: spunta e nota se il passaggio tocca rate già emesse
 * **oppure** cambia un destinatario di un piano già generato, anche in bozza.
 *
 * Il blocco 2 porta il conguaglio **calcolato** da `ConguaglioPassaggio` (S5, S6): `stato` è `calcolato`
 * quando ci sono quote da conguagliare e `nessuno` altrimenti — mai uno zero al posto di un numero che non
 * c'è, perché si leggerebbe come «niente da conguagliare». Lo stesso calcolo produce la coppia che
 * `RegistraSubentroAction` scrive («anteprima = scrittura»), e l'amministratore può rinunciarvi con una nota.
 *
 * I testi sono quelli definitivi del §6: maiuscole solo a inizio frase, `€` prima dell'importo,
 * date a parole. Ogni sentenza citata è stata verificata su fonte il 17–18/09/2026.
 */
class AnteprimaPassaggio
{
    /**
     * Coda 455 (6a): come si divide la quota ordinaria quando il netto del conguaglio è un'entrata. L'art. 1004 c.c. riguarda le spese; un'entrata che è un
     * frutto civile (un affitto, un canone) segue l'art. 984 c.c. Le due parti si dicono tutte e due: un netto di entrata non vuol dire che non passino spese.
     */
    private const SPESE_E_ENTRATE = 'le spese per l\'art. 1004 c.c., le entrate, se sono frutti civili, per l\'art. 984 c.c.';

    /**
     * @param array{
     *   tipo: string, sottotipo?: ?string, riga_uscente?: ?TitolaritaImmobile, entrante?: ?Anagrafica,
     *   decorrenza: CarbonImmutable, quota: float, tipologia: string, copia_autentica: bool,
     *   copia_autentica_il?: ?CarbonImmutable, pertinenze?: list<int>, data_fine_locazione?: ?CarbonImmutable
     * } $dati
     */
    /** I nudi proprietari in corso alla decorrenza dell'ultimo `calcola()` (S8-30): all'estinzione, quelli che tornano pieni (decisione 57). */
    private Collection $nudi;

    /** Decisione 57: da dove viene la scelta dei nudi che tornano pieni (`NudiDellEstinzione::DA_*`), solo all'estinzione. */
    private ?string $nudiDa = null;

    /** Consolidamento di legge: riga del nudo → quota che torna piena, quando la nuda vale più dell'usufrutto che finisce. */
    private array $consolida = [];

    /** La persona che esce, all'estinzione: se è anche fra i nudi che tornano pieni, non è la controparte di nessuno (T1). */
    private ?int $chiEsce = null;

    /** La riga di chi esce (per le frasi di «Chi resta obbligato» all'estinzione). */
    private ?int $rigaChiEsce = null;

    /**
     * Coda 786 (decisione 705): nei passaggi registrati insieme, le anagrafiche delle **altre** persone che escono con lo stesso atto
     * (`con_chi_esce`) e gli id dei passaggi gemelli già scritti nella prova a secco (`passaggi_gemelli`). Dati vuoti in un passaggio da solo.
     *
     * @var list<int>
     */
    private array $conChiEsce = [];

    /** @var list<int> */
    private array $passaggiGemelli = [];

    /** All'estinzione, sull'unità c'è un altro usufrutto in corso (rilievo GT6: la nota sull'accrescimento). */
    private bool $altroUsufrutto = false;

    /**
     * Gli eredi della successione dell'ultimo `calcola()` (decisione 65), nell'ordine del modulo: persona e quota ereditata.
     *
     * @var list<array{anagrafica: Anagrafica, quota: float}>
     */
    private array $eredi = [];

    /**
     * All'estinzione con l'accrescimento (1.11.0-beta.44), gli usufruttuari che restano sull'unità: ricevono l'usufrutto di chi muore in
     * proporzione alla loro quota. Vuoto senza la casella.
     *
     * @var Collection<int, TitolaritaImmobile>
     */
    private Collection $usufruttuari;

    /**
     * I titolari di oggi con un diritto reale, usufruttuari compresi: li legge la frase di chi resta quando comincia una locazione (Coda 1248).
     *
     * @var Collection<int, TitolaritaImmobile>
     */
    private Collection $titolari;

    /** DL2: alla fine della locazione, chi paga le voci dell'inquilino quando l'inquilino non c'è (`FrasiObbligati::alPostoDellInquilino`). */
    private Collection $alPosto;

    /** DL3: i piani con quote sull'unità che si ricalcolano ancora (decisione 34.1: niente a giornale, nessun movimento). */
    private array $pianiRicalcolabiliQui = [];

    /**
     * DL3: i piani con la parte dell'inquilino che non si ricalcolano più, e di chi è quella parte dal giorno dell'inizio
     * (`comeRestanoIPianiFermi`), per dirli piano per piano.
     *
     * @var array<int, array{senza_riparto: bool, unita: array<int, array<string, mixed>>}>
     */
    private array $pianiFermi = [];

    /** @var array<int, string> */
    private array $nomiDeiPianiQui = [];

    /** DL3: l'unità del passaggio, per sapere quando una frase sui piani fermi va detta con il nome dell'unità. */
    private int $unitaPrincipale = 0;

    /** DS1, Fase 1-bis della .47: la nuda dei nudi che tornano pieni viene da una nuda sola, con la successione (e le vendite dopo). */
    private ?string $nudaEreditata = null;

    /**
     * DL2, Fase 1-bis della .47: i piani che non si ricalcolano più con quote di chi esce non ancora emesse.
     *
     * @var list<array{nome: string, quote: int}>
     */
    private array $bozzeFermeDiChiEsce = [];

    /**
     * Coda 245 (1.11.0-beta.55): alla fine di una locazione con un coinquilino che resta, la frase della regola del piano, gruppo per gruppo
     * (`conguaglioDellaFine`, `RegolaDelPiano::frasePannello`), per il blocco «Rate».
     *
     * @var list<string>
     */
    private array $frasiDelPiano = [];

    /**
     * Coda 245 (decisione 95.6 b): in un passaggio dopo una fine con la regola del piano sullo stesso anello, ciò che la regola del piano
     * cambierebbe e la coppia non scrive (`RegolaDelPiano::restoPerIlRegistro`), gruppo per gruppo: si dice con la persona e la cifra, e con la
     * strada del Wallet è un motivo del cancello.
     *
     * @var list<array<string, mixed>>
     */
    private array $restoDelPiano = [];

    /**
     * Coda 245: nel cambio d'inquilino sull'anello di una fine con la regola del piano, la frase della coppia, gruppo per gruppo (`conguaglio`).
     *
     * @var list<string>
     */
    private array $frasiDelCambio = [];

    /**
     * Coda 245 (decisione 45): all'inizio di un conduttore sull'anello di una fine con la regola del piano, la regola del piano con il nuovo
     * conduttore, gruppo per gruppo (`regolaDelPianoAllInizio`): la frase per il piano fermo e i giorni del conduttore per il registro.
     *
     * @var list<array{immobile_id: int, gestione_id: int, piani: list<int>, esercizio_id: ?int, piano: array<string, mixed>, fine: Subentro}>
     */
    private array $inizioDelPiano = [];

    /**
     * Decisione 115.1: all'inizio di un conduttore, i gruppi della regola del piano su un piano senza il riparto registrato dove la regola del piano non si
     * ricalcola più (la parte dell'inquilino non si separa: un inquilino ha preso dopo la fine un altro ruolo sull'unità). Il prospetto degli oneri accessori
     * li lascia fuori, e la frase del piano fermo lo dice, con il perché e le cifre della fine che apre l'anello.
     *
     * @var list<array{immobile_id: int, piani: list<int>, frase: string, breve: string}>
     */
    private array $inizioFermo = [];

    /** La quota del nuovo conduttore all'inizio della locazione, per la frase della regola del piano. */
    private float $quotaDellInizio = 0.0;

    /**
     * Decisione 77, punto 4 della lista della .50: alla fine di una locazione, i gruppi (gestione, unità, esercizio) in cui nessuno sta al
     * posto dell'inquilino nei giorni dopo l'uscita: niente coppia, e la parte resta nelle rate di chi esce (`conguaglioDellaFine`).
     *
     * @var list<array<string, mixed>>
     */
    private array $senzaNessuno = [];

    /** @var array<int, string> Coda 245: le unità della fine dove la locazione continua con un coinquilino, per nome (le frasi delle bozze ferme). */
    private array $unitaConCoinquilino = [];

    /**
     * Punto 5 della lista della .50 (rilievo 4): alla fine di una locazione senza un nuovo inquilino, chi altro è inquilino dell'unità il
     * giorno del passaggio, con la quota. Con loro l'unità non resta sfitta, anche quando non sono coinquilini che restano (chi entra quel
     * giorno con un inizio già registrato: il cambio d'inquilino in due passi).
     *
     * @var list<array{nome: string, quota: float}>
     */
    private array $altriInquilini = [];

    /** Decisione 77 (1.11.0-beta.50): il conguaglio di questo passaggio si sceglie (`sceltaDelConguaglio`), per le frasi del cancello. */
    private bool $sceltaQui = false;

    /**
     * Decisione 77 (1.11.0-beta.50), con la 45: all'inizio di una locazione di chi è uscito con una fine «Scrivi» sulla stessa unità, i
     * giorni della coppia dal giorno dell'inizio che chi entra rimborsa con il prospetto (`FermataDopoScrivi::rientro`).
     *
     * @var list<array<string, mixed>>
     */
    private array $rientroDopoScrivi = [];

    /**
     * Ultimo giro della .50 (punto 2): all'inizio di una locazione dopo una fine «Scrivi» di un altro inquilino, la parte del nuovo conduttore
     * nella coppia, con il segno (`FermataDopoScrivi::partiDiChiEntra`): il blocco «Rate» ne dice il verso.
     *
     * @var list<array{fine_id: int, immobile_id: int, gestione_id: int, cifra: int}>
     */
    private array $partiDopoScrivi = [];

    /**
     * Decisione 705: le teste in assemblea del pannello, con i numeri (`invarianti.teste`), perché il pannello dei passaggi registrati insieme le legga
     * senza tornare alle parole ({@see AnteprimaDelGruppo}: le conta una volta, prima e dopo tutti i passaggi). Nulla se il numero non si sa ancora (manca chi
     * esce o chi entra) o nelle locazioni.
     *
     * @var array{scelta: string, prima: int, dopo: int}|null
     */
    private ?array $teste = null;

    /**
     * Le spese che l'amministratore ha dato nel piano alla persona che esce («chi indico io»), per il riquadro della scelta
     * (`SpeseAssegnateNelPassaggio::elenco`), e le scelte del modulo risolte in centesimi, per il conguaglio e la scrittura.
     *
     * @var list<array<string, mixed>>
     */
    private array $speseElenco = [];

    /** @var array<int, array<string, mixed>> */
    private array $speseScelte = [];

    public function __construct(
        private readonly ConguaglioPassaggio $conguaglioPassaggio = new ConguaglioPassaggio(),
        private readonly FrasiObbligati $frasiObbligati = new FrasiObbligati(),
        private readonly VociDaSpostare $vociDaSpostare = new VociDaSpostare(),
    ) {
    }

    public function calcola(Condominio $condominio, Immobile $immobile, array $dati): array
    {
        $tipo = $dati['tipo'];
        $decorrenza = $dati['decorrenza'];
        $giornoPrima = $decorrenza->subDay();
        $uscente = $dati['riga_uscente'] ?? null;
        $entrante = $dati['entrante'] ?? null;
        $oggi = DateHelper::oggiUtenteImmutable();

        $attuali = $immobile->titolarita()->with('anagrafica')->get()
            ->filter(fn (TitolaritaImmobile $t) => $t->inCorsoIl($oggi))
            ->values();
        $proprietari = $attuali->filter(fn ($t) => in_array($t->tipologia, ['proprietario', 'nuda_proprietario'], true));
        $this->titolari = $attuali->filter(fn ($t) => in_array($t->tipologia, ['proprietario', 'nuda_proprietario', 'usufruttuario'], true));
        // Con le pertinenze le frasi del conguaglio dicono di quale unità sono, anche quando l'unica con le rate non è questa (Coda 1248).
        $this->conguaglioPassaggio->unitaDelPassaggio = (int) $immobile->id;
        // I nudi proprietari **in corso alla decorrenza** (stesso filtro di `RegistraSubentroAction::applicaRighe`,
        // S8-30): all'estinzione tornano tutti proprietari pieni, ciascuno alla sua quota, e il conguaglio si
        // divide fra loro per quota. `$nudoProprietario` resta il primo, per la controparte del calcolo.
        $this->nudi = $immobile->titolarita()->with('anagrafica')->where('tipologia', 'nuda_proprietario')->get()
            ->filter(fn (TitolaritaImmobile $t) => $t->inCorsoIl($decorrenza))->values();
        $this->teste = null;
        // Decisione 57 (1.11.0-beta.43, D2): all'estinzione tornano pieni solo i nudi dell'usufrutto che finisce — con un altro usufrutto
        // in corso non chi esce; senza, anche chi esce, e la sua parte resta a suo nome.
        $this->nudiDa = null;
        $this->consolida = [];
        $this->chiEsce = $uscente?->anagrafica_id !== null ? (int) $uscente->anagrafica_id : null;
        $this->rigaChiEsce = $uscente?->id !== null ? (int) $uscente->id : null;
        $this->conChiEsce = array_values(array_map('intval', (array) ($dati['con_chi_esce'] ?? [])));
        $this->passaggiGemelli = array_values(array_map('intval', (array) ($dati['passaggi_gemelli'] ?? [])));
        $this->altroUsufrutto = false;
        $this->nudaEreditata = null;
        $this->eredi = $tipo === 'successione' ? array_values($dati['eredi'] ?? []) : [];
        $this->usufruttuari = collect();
        if ($tipo === 'usufrutto' && ($dati['sottotipo'] ?? null) === 'estinzione' && $uscente !== null && ! empty($dati['accrescimento'])) {
            // Con l'accrescimento nessuna nuda torna piena: le regole dei nudi (`NudiDellEstinzione`) non c'entrano.
            $this->usufruttuari = self::usufruttuariCheRestano($uscente, $decorrenza);
        } elseif ($tipo === 'usufrutto' && ($dati['sottotipo'] ?? null) === 'estinzione' && $uscente !== null) {
            $scelta = app(NudiDellEstinzione::class)->per($uscente, $decorrenza, $dati['nudi_che_tornano'] ?? null, (bool) ($dati['nudi_per_quota'] ?? false));
            $this->nudi = $scelta['nudi'];
            $this->nudiDa = $scelta['da'];
            $this->consolida = $scelta['consolida'];
            $this->altroUsufrutto = (bool) ($scelta['altro_usufrutto'] ?? false);
            $this->nudaEreditata = $scelta['ereditata'] ?? null;
        }
        $nudoProprietario = $this->nudi->first() ?? $attuali->first(fn ($t) => $t->tipologia === 'nuda_proprietario');

        $nomeUscente = $uscente?->anagrafica?->nome;
        $nomeEntrante = $entrante?->nome;
        $ruolo = $this->ruolo($dati['tipologia']);
        $quota = $this->quota($dati['quota']);

        // Le unità del passaggio: la principale e le pertinenze spuntate (una quota emessa sul box conta).
        $immobileIds = array_values(array_unique([(int) $immobile->id, ...array_map('intval', $dati['pertinenze'] ?? [])]));
        $tutteLeEmesse = $this->rateEmesse($immobileIds);
        // Il blocco 2 elenca le quote emesse **a chi esce**: sono quelle che il conguaglio riguarda. Le
        // altre — comproprietari, inquilino — restano a chi le ha ricevute e si contano in una riga sola,
        // altrimenti su un'unità con tre proprietari e due piani la tabella ha 28 righe e non dice niente.
        // S8-3: con lo stesso insieme del conguaglio — chi esce **e i suoi predecessori** nella catena dei
        // passaggi (chi ha comprato a maggio e rivende a settembre non ha quote a suo nome: passano quelle
        // del venditore di maggio).
        $intestatari = $uscente
            ? $this->conguaglioPassaggio->intestatariConguagliabili((int) $uscente->anagrafica_id, $immobileIds)
            : [];
        // DV4 (decisione 59, 1.11.0-beta.43): un predecessore conta solo sulle unità dove ha ceduto qualcosa a chi esce.
        $conta = $uscente ? $this->conguaglioPassaggio->filtroConguagliabili((int) $uscente->anagrafica_id, $immobileIds) : null;
        $rateEmesse = $conta
            ? $tutteLeEmesse->filter(fn ($r) => $conta($r['anagrafica_id'], $r['immobile_id']))->values()
            : collect();
        $altreEmesse = $conta
            ? $tutteLeEmesse->reject(fn ($r) => $conta($r['anagrafica_id'], $r['immobile_id']))->values()
            : $tutteLeEmesse;
        $morosita = $uscente ? $this->morosita($immobile, $uscente->anagrafica_id, $immobileIds) : null;

        // DL2: chi riceve le voci dell'inquilino alla fine della locazione è chi le riceve nel riparto, non «i proprietari».
        $this->alPosto = $tipo === 'fine_locazione' ? $this->frasiObbligati->alPostoDellInquilino($immobile, $decorrenza) : collect();
        // Punto 5 della lista della .50 (rilievo 4): «l'unità resta sfitta» solo se nessun altro è inquilino il giorno del passaggio.
        $this->altriInquilini = $tipo === 'fine_locazione' && $entrante === null && $uscente !== null
            ? $immobile->titolarita()->with('anagrafica')->where('tipologia', 'inquilino')->orderBy('id')->get()
                ->filter(fn (TitolaritaImmobile $t) => (int) $t->id !== (int) $uscente->id && (int) $t->anagrafica_id !== (int) $uscente->anagrafica_id
                    && (float) $t->quota > 0 && $t->inCorsoIl($decorrenza))
                ->groupBy('anagrafica_id')->map(fn (Collection $g) => ['nome' => (string) ($g->first()->anagrafica?->nome ?? '?'), 'quota' => (float) $g->sum('quota'),
                    // Rilievo della ripresa: chi entra il giorno stesso (l'inizio registrato prima) non «resta» inquilino.
                    'entra' => ! $g->contains(fn (TitolaritaImmobile $t) => $t->inCorsoIl($giornoPrima))])->values()->all()
            : [];
        // DL3: un piano che non si ricalcola più non intesterà niente al nuovo inquilino.
        $pianiQui = $tipo === 'inizio_locazione' ? $this->pianiConLInquilino($condominio, $immobileIds, $decorrenza) : [];
        $fermi = \App\Models\Gestionale\PianoRate::immutabiliFra($pianiQui);
        $this->pianiRicalcolabiliQui = array_values(array_diff($pianiQui, $fermi));
        // Fase 1-bis e giro sulle correzioni della .47: sul piano fermo i giorni dal giorno dell'inizio possono stare nelle rate di un
        // inquilino di prima (il cambio in due passi), di un coinquilino che resta, di chi entra (il rinnovo), o in righe di ripiego. Il
        // prospetto c'entra solo per queste.
        $this->unitaPrincipale = (int) $immobile->id;
        $this->rientroDopoScrivi = $tipo === 'inizio_locazione' ? app(FermataDopoScrivi::class)->rientro($entrante, (float) ($dati['quota'] ?? 0), $immobileIds, $decorrenza) : [];
        $this->partiDopoScrivi = $tipo === 'inizio_locazione' ? app(FermataDopoScrivi::class)->partiDiChiEntra($entrante, (float) ($dati['quota'] ?? 0), $immobileIds, $decorrenza) : [];
        // Coda 245: sull'anello di una fine con la regola del piano l'inizio è un'informazione con le cifre della regola del piano, sui piani fermi.
        $this->inizioDelPiano = $tipo === 'inizio_locazione' ? $this->regolaDelPianoAllInizio($entrante, (float) ($dati['quota'] ?? 0), $immobileIds, $decorrenza) : [];
        $this->pianiFermi = $tipo === 'inizio_locazione' ? $this->comeRestanoIPianiFermi(array_values(array_intersect($pianiQui, $fermi)), $immobileIds, $decorrenza, $entrante) : [];
        $this->nomiDeiPianiQui = $pianiQui === [] ? [] : \App\Models\Gestionale\PianoRate::whereIn('id', $pianiQui)->pluck('nome', 'id')->map(fn ($n) => (string) $n)->all();
        // DL2 (Fase 1-bis della .47): alla fine della locazione senza un nuovo inquilino, le quote di chi esce non ancora emesse sui
        // piani che non si ricalcolano più restano sue; chi paga i giorni dopo l'uscita lo decide l'amministratore (decisione 32).
        $this->bozzeFermeDiChiEsce = $tipo === 'fine_locazione' && $entrante === null && $uscente !== null
            ? $this->bozzeFermeDi((int) $uscente->anagrafica_id, $immobileIds) : [];

        // La spesa che l'amministratore ha dato nel piano alla persona che esce: come va dopo l'atto lo sceglie lui, nel riquadro del modulo (la
        // vendita, la donazione e l'usufrutto; non la successione né la locazione). Le cifre le legge il conguaglio qui sotto.
        $this->speseElenco = [];
        $this->speseScelte = [];
        $chiRiceveLaSpesa = $this->chiRiceveLaSpesa($tipo, $dati, $uscente, $entrante);
        if ($uscente !== null && $chiRiceveLaSpesa !== null) {
            $this->speseElenco = app(SpeseAssegnateNelPassaggio::class)->elenco((int) $uscente->anagrafica_id, $immobileIds, $decorrenza, $tipo, $dati['sottotipo'] ?? null,
                (int) $chiRiceveLaSpesa->id, (string) $chiRiceveLaSpesa->nome, $nomeUscente);
            // Nei passaggi registrati insieme ognuno prende le spese date a lui: le righe degli altri non contano.
            $this->speseScelte = SpeseAssegnateNelPassaggio::risolvi($this->speseElenco, (array) ($dati['spese_assegnate'] ?? []));
        }

        // Decisioni 1143 e 1146: la successione con il decesso in un esercizio che non cambia più. Le spese di quell'anno dopo il decesso sono
        // la cifra del conguaglio della stessa successione registrata in tempo, sugli esercizi finiti prima della decorrenza nei conti: il riquadro la dice
        // con le due scelte. Si calcola prima del conguaglio vero, che azzera lo stato del calcolo.
        $speseDopoIlDecesso = $tipo === 'successione' && $uscente !== null && ($dati['data_atto'] ?? null) !== null
            ? $this->speseDopoIlDecesso($condominio, $immobile, $dati, $uscente, $entrante, $nudoProprietario, $immobileIds, $decorrenza) : null;

        // Coda 1008 (decisioni 1231 (1) e 1352 (3)): la vendita con l'atto in un esercizio che non cambia più. I giorni dopo l'atto dell'anno chiuso, sulle spese
        // approvate dell'unità, con le due scelte; si calcola qui perché non dipende dal conguaglio vero, che non lo tocca.
        $giorniDellAnnoChiuso = $tipo === 'vendita' && $uscente !== null && $entrante !== null && ($dati['sottotipo'] ?? null) === null && ($dati['data_atto'] ?? null) !== null
            ? $this->giorniDellAnnoChiuso($condominio, $dati, $uscente, $entrante, $immobileIds, $decorrenza) : null;

        // S5: il conguaglio vero (D9), un solo calcolo per il pannello e per la registrazione.
        $conguaglio = $this->conguaglio($tipo, $dati, $uscente, $entrante, $nudoProprietario, $immobileIds, $decorrenza);

        // Decisione 65 (2): l'arretrato del defunto, agli eredi per quota o a suo nome. Solo nella successione. Con «Passano agli eredi» le coppie delle
        // spese dopo il decesso contano come quelle del conguaglio (decisione 1146 (2)): con l'arretrato agli eredi ciascuno ha la stessa cifra delle due strade.
        $arretrato = $tipo === 'successione' && $uscente !== null ? $this->arretrato($conguaglio, $uscente, $immobileIds, $dati,
            ($speseDopoIlDecesso['scelta'] ?? null) === SuccessioneTardiva::AGLI_EREDI ? $speseDopoIlDecesso['coppie'] : []) : null;
        // Gli interessi e gli accordi del defunto leggono il giorno del decesso, che nella successione tardiva è la data dell'atto (decisione 1143).
        $decesso = $tipo === 'successione' && ($dati['data_atto'] ?? null) !== null ? CarbonImmutable::instance($dati['data_atto']) : CarbonImmutable::instance($decorrenza);

        // Decisioni 31.5 e 31.6: alla costituzione e alla riserva d'usufrutto, chi paga l'ordinaria dal giorno dell'atto.
        $ordinaria = $this->bloccoOrdinaria($tipo, $dati, $condominio, $immobileIds, $uscente, $nomeUscente, $nomeEntrante, $decorrenza);
        $sceltaDelConguaglio = $this->sceltaDelConguaglio($tipo, $dati, $conguaglio);
        $this->sceltaQui = $sceltaDelConguaglio;
        $pianoDaRicalcolare = $this->pianoDaRicalcolare($tipo, $dati, $conguaglio, $sceltaDelConguaglio, $immobileIds);

        $anteprima = [
            // Decisione 57 (1.11.0-beta.43, D2): all'estinzione, i nudi che tornano pieni e da dove viene la scelta — tutti, dal
            // registro del passaggio da cui è nato l'usufrutto, o dall'amministratore. Il modulo mostra le caselle solo per la scelta.
            'nudi' => $this->nudiDa !== null ? ['da' => $this->nudiDa, 'righe' => $this->nudi->map(fn (TitolaritaImmobile $t) => (int) $t->id)->values()->all(), 'consolida' => (object) $this->consolida] : null,
            'riferimento' => [
                'uscente_fino_al' => $uscente ? $giornoPrima->toDateString() : null,
                'entrante_dal' => $decorrenza->toDateString(),
                'frase' => $this->fraseRiferimento($tipo, $dati, $nomeUscente, $nomeEntrante, $giornoPrima, $decorrenza, $proprietari, $nudoProprietario),
                // Decisione 1113: l'atto datato in un esercizio approvato o bloccato vale nei conti dal primo giorno del primo esercizio dopo che non lo è, in corso o terminato (1407); la sua data resta.
                'data_atto' => ($dati['data_atto'] ?? null)?->toDateString(),
                'frase_atto' => TitolaritaNellAnnoChiuso::fraseDellAtto((int) $condominio->id, $dati['data_atto'] ?? null, $decorrenza, $tipo,
                    $tipo === 'successione' ? $this->elenco(array_map(fn ($e) => (string) $e['anagrafica']->nome, $this->eredi)) : null),
                // Lo stato dell'esercizio dell'atto, per il badge accanto alla frase (la bozza approvata: «Approvato»).
                'stato_atto' => ($dati['data_atto'] ?? null) !== null ? \App\Models\Esercizio::chiusoAllaData((int) $condominio->id, $dati['data_atto'])?->stato : null,
            ],
            'anagrafica' => [
                'frasi' => $this->blocco1($tipo, $dati, $immobile, $nomeUscente, $nomeEntrante, $ruolo, $quota, $giornoPrima, $decorrenza, $proprietari, $nudoProprietario),
                'pertinenze' => $this->nomiPertinenze($immobile, $dati['pertinenze'] ?? []),
            ],
            'rate' => [
                'stato' => $conguaglio['stato'],
                // Coda 1248: con una pertinenza la stessa rata compare una volta per unità, e la riga dice quale; se le rate sono tutte di quest'unità resta nulla.
                'emesse' => $rateEmesse->map(fn ($r) => ['unita' => $rateEmesse->contains(fn ($x) => (int) $x['immobile_id'] !== (int) $immobile->id) ? $r['unita'] : null]
                    + collect($r)->except(['anagrafica_id', 'immobile_id'])->all())->values()->all(),
                'piani_distinti' => $rateEmesse->pluck('piano')->unique()->count(),
                'totale_emesso' => $rateEmesse->sum('importo'),
                'totale_emesso_formattato' => MoneyHelper::format((int) $rateEmesse->sum('importo')),
                'altre' => [
                    'quote' => $altreEmesse->count(),
                    'intestatari' => $altreEmesse->pluck('intestatario')->unique()->values()->all(),
                ],
                'morosita' => $morosita,
                'conguaglio' => $conguaglio['stato'] === 'calcolato' ? $conguaglio : null,
                // Il conguaglio che si scrive prenderebbe un piano da ricalcolare prima: la registrazione lo rifiuta, e il pannello lo dice sopra
                // il conguaglio, che resta visibile con la sua via d'uscita (la casella della rinuncia, o «Non scriverlo»).
                'piano_da_ricalcolare' => $pianoDaRicalcolare,
                'arretrato' => $arretrato,
                // Decisione 1146: il riquadro «Le spese del 2026 dopo il decesso», con la scelta; null fuori dalla successione tardiva o senza spese.
                'spese_dopo_il_decesso' => $speseDopoIlDecesso === null ? null : collect($speseDopoIlDecesso)->except('coppie')->all(),
                // Coda 1008: il riquadro «Il 2025 dell'ordinaria resta a …», con la scelta; null fuori dalla vendita con l'atto in un anno chiuso o senza spese approvate.
                'giorni_dell_anno_chiuso' => $giorniDellAnnoChiuso === null ? null : collect($giorniDellAnnoChiuso)->except('coppie')->all(),
                'frasi' => $this->blocco2($tipo, $dati, $tutteLeEmesse, $rateEmesse, $altreEmesse, $morosita, $nomeUscente, $nomeEntrante, $decorrenza, $nudoProprietario, $conguaglio),
                // Rilievo R2 della Fase 1-bis della .48: quando il conguaglio della successione si sceglie, le frasi del calcolo stanno qui e
                // non fra i fatti: il pannello le mostra prima della scelta e con «Scrivi», e le nasconde con «Non scriverlo».
                'frasi_del_conguaglio' => $sceltaDelConguaglio ? self::dividiLeFrasiDelConguaglio(array_slice($conguaglio['frasi'], 1))[1] : [],
                // Decisione 77 (1.11.0-beta.50): la scelta sul conguaglio si chiede (successione e legato, fine della locazione), la stessa
                // regola che la registrazione pretende; il modulo la legge da qui.
                'scelta_del_conguaglio' => $sceltaDelConguaglio,
                // R10 della Fase 1-bis della .50: nel cambio d'inquilino, i piani che il prospetto degli oneri accessori lascerà fuori (generati
                // da una versione precedente, senza riparto registrato): con «Non scriverlo» lì il rimborso si regola fra le parti.
                'prospetto_esclude' => $tipo === 'fine_locazione' && $entrante !== null && $conguaglio['stato'] === 'calcolato' ? self::pianiSenzaRiparto($conguaglio) : [],
                // Coda 245: gli stessi piani, unità per unità. Con un box spuntato sull'anello di una fine con la regola del piano il prospetto legge il piano per
                // l'appartamento e lo lascia fuori per il box: la voce «Non scriverlo» dice dove.
                'prospetto_esclude_dove' => $tipo === 'fine_locazione' && $entrante !== null && $conguaglio['stato'] === 'calcolato' ? self::pianiSenzaRipartoDove($conguaglio) : [],
                // Giro stretto della .50 (G5): nel cambio d'inquilino, i piani su cui il cambio che ha fatto entrare chi esce le parti lo hanno
                // regolato fra loro: senza una fine «Scrivi» dopo il prospetto non segue la catena (decisione 83.3), e con «Non scriverlo» il
                // rimborso di chi entra a chi esce si regola fra le parti.
                'prospetto_regolato' => $tipo === 'fine_locazione' && $entrante !== null && $conguaglio['stato'] === 'calcolato' && $this->cambioRegolatoDiChiEsce($dati) !== null
                    ? self::pianiDopoUnRegolato($conguaglio) : [],
            ],
            'obbligati' => [
                // Decisione 28.8 a: le unità del passaggio, per la frase sui saldi intestati all'unità. Decisione 705: nella vendita registrata insieme da
                // più persone la solidarietà le nomina tutte (`nomi_uscenti`), non solo quella di questo passaggio.
                'frasi' => $this->blocco3($tipo, ['immobili' => $immobileIds, 'arretrato_senza_righe' => $arretrato !== null && ($arretrato['righe'] ?? []) === []] + $dati, $condominio, $immobile,
                    $tipo === 'vendita' && count(array_filter((array) ($dati['nomi_uscenti'] ?? []))) > 1 ? $this->elenco((array) $dati['nomi_uscenti']) : $nomeUscente,
                    $nomeEntrante, $decorrenza, $tipo === 'fine_locazione' ? $this->alPosto : $proprietari, $nudoProprietario),
                'copia_autentica_mancante' => $tipo === 'vendita' && ! $dati['copia_autentica'],
            ],
            'invarianti' => [
                'frasi' => $this->blocco4($tipo, $dati, $condominio, $immobile, $uscente, $entrante),
                // Decisione 705: i numeri della frase delle teste, scritti da `fraseTeste()` nella riga sopra.
                'teste' => $this->teste,
            ],
            'ordinaria' => $ordinaria,
            // Le spese date nel piano a chi esce: il riquadro della scelta, con le cifre di ogni strada e, per quella scelta, le frasi di «Cosa cambierà».
            'spese_assegnate' => $this->riquadroDelleSpese($conguaglio),
            'cancello' => $this->cancello($tipo, $condominio, $immobileIds, $uscente, $tutteLeEmesse->filter(fn ($r) => $conta === null || $conta($r['anagrafica_id'], $r['immobile_id']))->values(), $intestatari, $conguaglio['riassegnazione'] ?? [], $nomeEntrante, $conguaglio['quote'] ?? [], $this->riserva($tipo, $dati) ? $decorrenza : null, array_column(array_filter($ordinaria['voci'], fn ($v) => $v['spostata']), 'conto_id'),
                $ordinaria['scelta'] === Subentro::ORDINARIA_COME_LA_VOCE ? true : array_column(array_filter($ordinaria['voci'], fn ($v) => ! $v['spostata'] && ! $v['bloccata']), 'conto_id'), $conta, $arretrato, $decorrenza),
        ];
        $anteprima['cancello']['avvisi'] = [...self::avvisiSulleDate($tipo, $dati, $decorrenza), ...$anteprima['cancello']['avvisi'],
            ...$this->avvisiDelPianoCheSiFerma($tipo, $entrante, $condominio, $immobileIds, $decorrenza)];

        // Gli addebiti a una persona sola di chi esce sulle unità del passaggio, ancora da versare: restano suoi; nella successione con l'arretrato agli
        // eredi passano agli eredi con l'arretrato, come gli altri debiti del defunto.
        if ($uscente !== null && ($addebiti = $this->addebitiAperti((int) $uscente->anagrafica_id, $immobileIds, $tipo === 'successione' && $this->arretratoAgliEredi($dati))) !== null) {
            $anteprima['rate']['frasi'][] = $addebiti;
        }
        if (($fraseAccessori = $anteprima['rate']['arretrato']['frase_accessori'] ?? null) !== null) {
            $anteprima['rate']['frasi'][] = $fraseAccessori;
        }
        foreach ($anteprima['rate']['arretrato']['frasi_segnalati'] ?? [] as $frase) {
            $anteprima['rate']['frasi'][] = $frase;
        }
        // Un accordo di rientro in corso di chi esce, con rate coperte sulle unità del passaggio: l'accordo è suo e il passaggio non lo tocca.
        if ($uscente !== null && ($accordo = $this->accordoAperto($condominio, (int) $uscente->anagrafica_id, $immobileIds,
            $tipo === 'successione' && $this->arretratoAgliEredi($dati), $decesso)) !== null) {
            $anteprima['rate']['frasi'][] = $accordo;
        }
        // Decisione 454: con l'arretrato agli eredi, l'accordo del defunto che la successione chiude, per gli interessi: la scelta e la sua frase.
        if ($uscente !== null && $tipo === 'successione' && $this->arretratoAgliEredi($dati) && is_array($anteprima['rate']['arretrato'] ?? null)) {
            $anteprima['rate']['arretrato'] += $this->accordiDelDefunto($condominio, (int) $uscente->anagrafica_id, $immobileIds, $decesso, $dati);
        }
        // Decisione 483: gli interessi del defunto dopo il decesso, con tutte e due le strade dell'arretrato: la scelta (di serie quella della strada) e la
        // sua frase. La registrazione la legge da qui.
        if ($uscente !== null && $tipo === 'successione' && is_array($anteprima['rate']['arretrato'] ?? null)) {
            $anteprima['rate']['arretrato'] += $this->interessiDelDefunto($condominio, (int) $uscente->anagrafica_id, $anteprima['rate']['arretrato'], $immobileIds,
                $decesso, $dati);
        }
        // La registrazione legge le coppie del riquadro da qui; il pannello «Cosa cambierà» ne dice la scelta.
        if ($giorniDellAnnoChiuso !== null) {
            $anteprima['rate']['giorni_dell_anno_chiuso_coppie'] = $giorniDellAnnoChiuso['coppie'];
        }
        if ($speseDopoIlDecesso !== null) {
            $anteprima['rate']['spese_dopo_il_decesso_coppie'] = $speseDopoIlDecesso['coppie'];
            $anteprima['rate']['frasi'][] = $speseDopoIlDecesso['frase_cosa_cambia'];
        }

        if ($sceltaDelConguaglio) {
            // Rilievo R2: le quote che restano a chi esce sono «comprese nel conguaglio» solo se il conguaglio si scrive.
            $anteprima['cancello']['motivi'] = array_map(fn (string $m) => preg_replace('/(compres[ae] nel conguaglio)(?!, se lo scrivi)/u', '$1, se lo scrivi', $m), $anteprima['cancello']['motivi']);
        }

        // Punto 4 della lista della .50: dove nessuno sta al posto dell'inquilino nei giorni dopo l'uscita la coppia non c'è, e si dice.
        foreach ($this->senzaNessuno as $g) {
            $anteprima['rate']['frasi'][] = $this->fraseSenzaNessuno($g, count($immobileIds) > 1);
        }

        // Decisione 77 (3), allargata dalla 79 (1.11.0-beta.50): la fermata dopo «Scrivi il conguaglio». Il passaggio abbassa il peso di chi
        // esce fra chi sta al posto dell'inquilino, e la coppia di una fine «Scrivi» non lo segue: il programma lo dice, con la persona e la
        // cifra, ed è un motivo del cancello, con la spunta. Nella successione con l'arretrato al defunto e «Non scriverlo» la posizione del
        // defunto resta com'è, e niente si ferma; finché la scelta non c'è, la fermata si dice per «Scrivi».
        $anteprima['rate']['fermate_dopo_scrivi'] = [];
        $anteprima['rate']['rinnovo_dopo_scrivi'] = [];
        $anteprima['rate']['fermate_ridotte'] = [];
        // Fase 1-bis della .50 (R15): «Non scriverlo» conta solo dove la scelta c'è (`scelta_del_conguaglio`). Senza coppie la scelta non si
        // chiede, e un valore mandato a mano (o la casella di un modulo di prima) non toglie la fermata.
        if ($uscente !== null && ! in_array($tipo, ['inizio_locazione', 'fine_locazione'], true)
            && ! ($tipo === 'successione' && ! $this->arretratoAgliEredi($dati) && $sceltaDelConguaglio && ($dati['conguaglio'] ?? null) === Subentro::NON_SCRIVERE_IL_CONGUAGLIO)) {
            $seScrivi = $tipo === 'successione' && $sceltaDelConguaglio && ($dati['conguaglio'] ?? null) === null;
            $fermate = app(FermataDopoScrivi::class)->per($tipo, $dati['sottotipo'] ?? null, $uscente, $entrante, $this->eredi, $immobileIds, $decorrenza,
                $arretrato['fonti'] ?? [], $this->nudi, ! empty($dati['accrescimento']), $ridotte, $senzaRiga);
            $anteprima['rate']['fermate_dopo_scrivi'] = $fermate;
            foreach ($fermate as $f) {
                $anteprima['rate']['frasi'][] = FermataDopoScrivi::frasePannello($f, $seScrivi);
                $anteprima['cancello']['motivi'][] = FermataDopoScrivi::motivoCancello($f, $seScrivi);
            }
            // Coda 353 (1.11.0-beta.55): dove chi compra ha una riga della coppia e il programma non sa in quale riga stavano i giorni di chi esce, non c'è una fermata da dire; l'avviso prende il
            // posto del silenzio, come informazione (non è un motivo del cancello).
            $anteprima['rate']['senza_riga'] = $senzaRiga;
            foreach ($senzaRiga as $a) {
                $anteprima['rate']['frasi'][] = FermataDopoScrivi::fraseSenzaRiga($a);
            }
            // Coda 351 (1.11.0-beta.55): il passaggio che riporta i giorni all'unica persona a carico (chi ricompra la sua stessa parte) non ha una fermata, ma riduce
            // quella di prima: si dice come all'inizio di una locazione, ed è un motivo del cancello, tranne quando non ne resta niente (decisione 86.2).
            $anteprima['rate']['fermate_ridotte'] = $ridotte;
            foreach ($ridotte as $f) {
                // Coda 356: nella successione con l'arretrato a nome di chi muore, finché la scelta manca, la riduzione si dice per «Scrivi», come le fermate.
                $anteprima['rate']['frasi'][] = FermataDopoScrivi::fraseRidotta($f, $seScrivi);
                if (! FermataDopoScrivi::azzerata($f)) {
                    $anteprima['cancello']['motivi'][] = FermataDopoScrivi::motivoRidotta($f, $seScrivi);
                }
            }
        }
        // Coda 254 (DL7 e INT, 1.11.0-beta.51): la fine della locazione di un conduttore, dopo la fine «Scrivi» di chi era uscito prima. I giorni
        // che lui copriva tornano a chi paga al posto dell'inquilino; se non è più chi ha preso la coppia, la parte non si sposta da sola: una
        // fermata come le altre, con la spunta. E se una fermata di prima conteneva già quei giorni, si dice da quanto a quanto sale.
        if ($tipo === 'fine_locazione' && $uscente !== null) {
            $fineDelConduttore = app(FermataDopoScrivi::class)->perLaFineDelConduttore($uscente, $entrante, (float) ($dati['quota'] ?? 0), $immobileIds, $decorrenza);
            $anteprima['rate']['fermate_dopo_scrivi'] = $fineDelConduttore['nuove'];
            foreach ($fineDelConduttore['nuove'] as $f) {
                $anteprima['rate']['frasi'][] = FermataDopoScrivi::frasePannello($f);
                $anteprima['cancello']['motivi'][] = FermataDopoScrivi::motivoCancello($f);
            }
            if ($fineDelConduttore['risale'] !== []) {
                $anteprima['rate']['fermate_risalgono'] = $fineDelConduttore['risale'];
                foreach ($fineDelConduttore['risale'] as $f) {
                    $anteprima['rate']['frasi'][] = FermataDopoScrivi::fraseRisale($f);
                    $anteprima['cancello']['motivi'][] = FermataDopoScrivi::motivoRisale($f);
                }
            }
        }
        // Coda 245 (decisione 45): la fine di un conduttore senza quote del piano sull'anello di una fine con la regola del piano non ha una coppia: è
        // un'informazione, con le cifre del piano e il prospetto degli oneri accessori.
        if ($tipo === 'fine_locazione' && $entrante === null && $uscente !== null && $conguaglio['stato'] !== 'calcolato') {
            foreach ($this->fineSenzaQuoteSullAnello($uscente, $immobileIds, $decorrenza) as [$frase, $resto]) {
                $anteprima['rate']['frasi'][] = $frase;
                $this->restoDelPiano[] = $resto;
            }
        }
        // Coda 245 (decisione 95.6 b): il resto della regola del piano di un passaggio dopo una fine con la regola del piano. Con «Non scriverlo» nei
        // saldi non si scrive niente, e il prospetto dice chi rimborsa chi: il resto non c'è. Con la strada del Wallet è un motivo del cancello, con
        // la spunta («se scrivi il conguaglio» finché la scelta manca); quando una persona del resto non ha quote del piano è un'informazione.
        $anteprima['rate']['resto_del_piano'] = ($dati['conguaglio'] ?? null) === Subentro::NON_SCRIVERE_IL_CONGUAGLIO && $sceltaDelConguaglio ? [] : $this->restoDelPiano;
        foreach ($anteprima['rate']['resto_del_piano'] as $r) {
            // Decisione 115.2: dopo una fine delle beta con la fermata del coinquilino la strada non è il Wallet, e la spunta resta, come presa d'atto.
            if (! empty($r['wallet']) || ! empty($r['fini_delle_beta'])) {
                $anteprima['cancello']['motivi'][] = RegolaDelPiano::motivoDelResto($r, $sceltaDelConguaglio && ($dati['conguaglio'] ?? null) === null);
            }
        }
        // Decisione 85.4: chi entra con la fine dell'altro (il cambio d'inquilino in un passo) è un inizio di locazione: anche il registro del cambio
        // conserva la cifra dei suoi giorni, con la locazione di chi esce chiusa il giorno prima.
        if ($tipo === 'fine_locazione' && $uscente !== null && $entrante !== null && (float) ($dati['quota'] ?? 0) > 0.0) {
            $anteprima['rate']['giorni_del_conduttore'] = app(FermataDopoScrivi::class)->giorniDelConduttoreAllInizio($entrante, (float) $dati['quota'], $immobileIds, $decorrenza, $uscente);
        }
        if ($tipo === 'inizio_locazione') {
            // Decisione 85.4: la cifra dei giorni del conduttore, per il registro dell'inizio (le stesse letture del rientro e della parte di chi entra).
            $anteprima['rate']['giorni_del_conduttore'] = $entrante !== null && (float) ($dati['quota'] ?? 0) > 0.0
                ? [...FermataDopoScrivi::unisciIGiorni($entrante, $decorrenza, $this->rientroDopoScrivi, $this->partiDopoScrivi),
                    // Coda 245: sull'anello di una fine con la regola del piano, le parti della regola del piano con il nuovo conduttore, per persona.
                    ...array_map(fn (array $x) => $this->giorniDelPiano($x, $entrante, $decorrenza), $this->inizioDelPiano)] : [];
            // Decisione 45: il rientro dopo una fine «Scrivi» è un'informazione, non una fermata; la frase sui piani fermi dice chi ha preso
            // quei giorni (`comeRestanoIPianiFermi`), questa la cifra e, nel rinnovo, l'alternativa.
            $anteprima['rate']['rinnovo_dopo_scrivi'] = $this->rientroDopoScrivi;
            foreach ($this->rientroDopoScrivi as $f) {
                $anteprima['rate']['frasi'][] = FermataDopoScrivi::fraseRientro($f);
            }
            // Dopo una fermata, l'inizio dice quanto ne resta da regolare: un motivo del cancello, come la fermata.
            $ridotte = app(FermataDopoScrivi::class)->fermateRidotte($entrante, (float) ($dati['quota'] ?? 0), $immobileIds, $decorrenza);
            $anteprima['rate']['fermate_ridotte'] = $ridotte;
            foreach ($ridotte as $f) {
                $anteprima['rate']['frasi'][] = FermataDopoScrivi::fraseRidotta($f);
                // Decisione 86.2: se l'inizio azzera la fermata (la fine e l'inizio lo stesso giorno) non c'è più niente da decidere: lo dice la
                // frase, e il cancello non chiede una seconda spunta per «€ 0,00».
                if (! FermataDopoScrivi::azzerata($f)) {
                    $anteprima['cancello']['motivi'][] = FermataDopoScrivi::motivoRidotta($f);
                }
            }
        }
        $anteprima['cancello']['richiesto'] = $anteprima['cancello']['motivi'] !== [];

        return $anteprima;
    }

    /**
     * Punto 4 della lista della .50: la frase del gruppo in cui nessuno sta al posto dell'inquilino nei giorni dopo l'uscita. La coppia non
     * si scrive (la generazione lascerebbe quei giorni scoperti), e la parte resta nelle rate di chi esce, anche con «Scrivi il conguaglio».
     */
    private function fraseSenzaNessuno(array $g, bool $conLUnita): string
    {
        return sprintf('%s nessuno sta al posto dell\'inquilino nei giorni dopo l\'uscita di %s: la parte di quei giorni, %s sulla %s, resta nelle rate di %s%s, e il programma non la propone a nessuno.',
            $conLUnita ? sprintf('Nell\'unità «%s»', $g['unita']) : 'Sull\'unità', $g['persona'], MoneyHelper::format((int) $g['importo']), FrasiObbligati::gestione($g['gestione'] ?? '?'), $g['persona'],
            $this->sceltaQui ? ' anche se scrivi il conguaglio' : '');
    }

    /** Punto 4 della lista della .50, nel cancello: «nell'unità «Box 12» nessuno sta al posto dell'inquilino nei giorni dopo l'uscita». */
    private function nessunoAlPosto(bool $conLUnita): string
    {
        $unita = array_values(array_unique(array_column($this->senzaNessuno, 'unita')));

        return ($conLUnita && $unita !== [] ? sprintf('%s %s ', count($unita) === 1 ? 'nell\'unità' : 'nelle unità', $this->elenco(array_map(fn ($u) => '«' . $u . '»', $unita))) : '')
            . 'nessuno sta al posto dell\'inquilino nei giorni dopo l\'uscita';
    }

    /**
     * Chi esce e chi entra **nel conguaglio**, che non sono sempre chi esce e chi entra nel modulo:
     * nell'estinzione dell'usufrutto nessuno entra, è il nudo proprietario che torna pieno; nella
     * costituzione chi esce resta come nudo proprietario e le straordinarie restano sue (art. 1005 c.c.).
     * Inizio locazione: nessun uscente, niente da conguagliare. Fine locazione senza nuovo inquilino: dalla 1.11.0-beta.50
     * (decisione 77) chi paga al posto dell'inquilino prende i giorni dopo l'uscita, se l'amministratore scrive il conguaglio
     * (`conguaglioDellaFine`).
     */
    public function conguaglio(string $tipo, array $dati, ?TitolaritaImmobile $uscente, ?Anagrafica $entrante, ?TitolaritaImmobile $nudo, array $immobileIds, CarbonImmutable $decorrenza): array
    {
        $nessuno = ['stato' => 'nessuno', 'anagrafica_uscente_id' => null, 'anagrafica_entrante_id' => null, 'quote' => [], 'per_gestione' => [], 'coppie' => [], 'totale_entrante' => 0, 'totale_entrante_formattato' => MoneyHelper::format(0), 'pregressi' => 0, 'non_risolte' => [], 'frasi' => [], 'bozze_riassegnate' => [], 'riassegnazione' => []];
        $this->frasiDelPiano = [];
        $this->restoDelPiano = [];
        $this->frasiDelCambio = [];
        $this->senzaNessuno = [];
        $this->unitaConCoinquilino = [];
        if ($tipo === 'inizio_locazione') {
            return $nessuno; // la Request rifiuta già una riga uscente qui (S8-20); la promessa del docblock vale per ogni chiamante
        }
        if ($uscente?->anagrafica === null) {
            return $nessuno;
        }
        $estinzione = $tipo === 'usufrutto' && ($dati['sottotipo'] ?? 'costituzione') === 'estinzione';
        // Decisione 65 (1.11.0-beta.44): la successione è una vendita per il conguaglio — chi entra sono gli eredi, e la controparte del
        // calcolo è l'erede di riferimento (o l'erede unico, o il primo), che riceve le bozze; il debito si divide dopo, per quota.
        $successione = $tipo === 'successione';
        // Decisione 77 (1.11.0-beta.50): alla fine di una locazione senza un nuovo inquilino la controparte del calcolo è chi paga al
        // posto dell'inquilino il giorno del passaggio; le parti per persona e per giorno vengono dopo (`conguaglioDellaFine`).
        $fineSenza = $tipo === 'fine_locazione' && $entrante === null;
        // Decisione 57: chi esce che torna pieno della sua parte (nessun altro usufrutto) non è una controparte, la sua parte resta a
        // lui. All'estinzione la controparte è il primo degli altri nudi, sull'unità o, se lì non ce ne sono, su una pertinenza.
        $altro = fn (?TitolaritaImmobile $t) => $t !== null && (int) $t->anagrafica_id !== (int) $uscente->anagrafica_id;
        $controparte = match (true) {
            $estinzione => ($altro($nudo) ? $nudo : $this->nudi->first($altro))?->anagrafica,
            $fineSenza => $this->alPosto->first()?->anagrafica,
            default => $entrante,
        };
        if ($controparte === null && ! $estinzione) {
            return $nessuno;
        }

        // Decisione 25 (B3a): nella vendita le bozze di chi esce, dalla decorrenza in poi, passano a chi entra.
        // R4 (Fase 1-bis, decisione del 26/09/2026): nella vendita della nuda proprietà le ordinarie di un piano generato
        // prima dell'usufrutto restano fuori — sono dell'usufruttuario (art. 1004 c.c.).
        // Riserva d'usufrutto (decisione 28): una vendita per le straordinarie, ma l'ordinaria resta fuori — la deve la stessa
        // persona prima e dopo, ora come usufruttuario (art. 1004 c.c.).
        // Rilievo D4 della Fase 1-bis della beta.41: l'estinzione di un usufrutto nato «come la voce» fa passare solo le voci
        // che l'usufruttuario aveva davvero — non quelle sul «Proprietario», già passate al nudo proprietario con la riserva
        // o rimaste sue con la costituzione. Senza, l'estinzione le faceva passare una seconda volta.
        $origine = $estinzione ? $this->usufruttoNatoComeLaVoce($uscente) : null;
        // U4 (decisione 59, 1.11.0-beta.43): nell'estinzione chi entra, unità per unità, è il nudo proprietario di quell'unità
        // alla decorrenza. Il box può avere un nudo suo, diverso da quello dell'appartamento: prima la coppia del box andava al
        // nudo dell'appartamento, che sul box non ha niente.
        $nudiPerUnita = [];
        $entrantiPerUnita = [];
        // Decisione 56 (1.11.0-beta.43): la genealogia della quota parte dalla riga di chi esce su ogni unità — sull'unità quella del
        // modulo, su una pertinenza quella che il passaggio chiuderà (la stessa ricerca di `RegistraSubentroAction`) — e, all'estinzione,
        // arriva ai nudi che tornano pieni, con la quota che torna piena.
        $consolidaPerUnita = [(int) $immobileIds[0] => $this->consolida];
        $righeUscenti = [(int) $immobileIds[0] => (int) $uscente->id];
        foreach (array_slice($immobileIds, 1) as $u) {
            $pertinenza = Immobile::find($u);
            $riga = $pertinenza === null ? null
                : TitolaritaImmobile::rigaCheEsceDallaPertinenza($pertinenza, (int) $uscente->anagrafica_id, (string) $uscente->tipologia, $decorrenza->subDay());
            if ($riga !== null) {
                $righeUscenti[(int) $u] = (int) $riga->id;
            }
        }
        if ($fineSenza) {
            return $this->conguaglioDellaFine($uscente, $controparte, $immobileIds, $decorrenza, $righeUscenti, $tipo, $dati, $nessuno);
        }
        if ($estinzione && ! empty($dati['accrescimento'])) {
            return $this->conguaglioDellAccrescimento($uscente, $immobileIds, $decorrenza, $righeUscenti, $origine !== null, $tipo, $dati, $nessuno);
        }
        if ($estinzione) {
            foreach ($immobileIds as $u) {
                // Su una pertinenza la stessa regola dell'unità (decisione 57), sulla riga d'usufrutto di chi esce su quella
                // pertinenza: prima si prendevano tutti i nudi in corso, e chi esce poteva tornare nudo di sé stesso sul box.
                $usufruttoQui = (int) $u === (int) $immobileIds[0] ? null
                    : TitolaritaImmobile::with('anagrafica')->where('immobile_id', $u)->where('anagrafica_id', $uscente->anagrafica_id)->where('tipologia', 'usufruttuario')->get()
                        ->first(fn (TitolaritaImmobile $t) => $t->inCorsoIl($decorrenza->subDay()));
                $sceltaQui = $usufruttoQui !== null ? app(NudiDellEstinzione::class)->per($usufruttoQui, $decorrenza) : null;
                if ($sceltaQui !== null) {
                    $consolidaPerUnita[(int) $u] = $sceltaQui['consolida'];
                }
                $nudiPerUnita[(int) $u] = (int) $u === (int) $immobileIds[0] ? $this->nudi
                    : ($sceltaQui !== null ? $sceltaQui['nudi']
                        : TitolaritaImmobile::with('anagrafica')->where('immobile_id', $u)->where('tipologia', 'nuda_proprietario')->get()
                            ->filter(fn (TitolaritaImmobile $t) => $t->inCorsoIl($decorrenza))->values());
                $nomi = $nudiPerUnita[(int) $u]->filter($altro)->map(fn (TitolaritaImmobile $t) => $t->anagrafica?->nome)->filter()->values()->all();
                $controparte ??= $nudiPerUnita[(int) $u]->first($altro)?->anagrafica;
                if ($nomi !== [] && $nomi !== [$controparte?->nome]) {
                    $entrantiPerUnita[(int) $u] = $this->elenco($nomi);
                }
            }
        }
        if ($controparte === null) {
            // Il solo nudo è chi esce: torna pieno, e le quote dalla decorrenza restano a lui. Non passa niente.
            return $nessuno;
        }
        // Decisione 57: un'unità del passaggio dove il solo nudo è chi esce resta fuori dal conguaglio — torna pieno, e le sue
        // quote dalla decorrenza restano a lui —, e la frase lo dice. Dentro, il calcolo vedrebbe una coppia con sé stesso.
        $restaAChiEsce = $estinzione ? array_values(array_filter($immobileIds, fn ($u) => ($nudiPerUnita[(int) $u] ?? collect())->isNotEmpty()
            && $nudiPerUnita[(int) $u]->every(fn (TitolaritaImmobile $t) => ! $altro($t)))) : [];
        $immobileIds = array_values(array_diff($immobileIds, $restaAChiEsce));
        $nudiOra = array_map(fn (Collection $nudi) => $nudi->map(fn (TitolaritaImmobile $t) => ['id' => (int) $t->id, 'anagrafica_id' => (int) $t->anagrafica_id,
            'quota' => (float) ($consolidaPerUnita[(int) $t->immobile_id][(int) $t->id] ?? $t->quota)])->values()->all(), $nudiPerUnita);
        $passaggio = match (true) {
            $estinzione => GenealogiaDellaQuota::ESTINZIONE,
            $tipo === 'usufrutto' => GenealogiaDellaQuota::COSTITUZIONE,
            $this->riserva($tipo, $dati) => GenealogiaDellaQuota::RISERVA,
            // Per il passaggio di adesso la successione sposta la quota come la vendita (della piena o della nuda); la divisione fra
            // gli eredi viene dopo, per quota.
            ($tipo === 'vendita' || $successione) && $uscente->tipologia === 'nuda_proprietario' => GenealogiaDellaQuota::NUDA,
            $tipo === 'vendita' || $successione => GenealogiaDellaQuota::VENDITA,
            default => GenealogiaDellaQuota::FINE_LOCAZIONE,
        };
        if ($successione) {
            // Le frasi del conguaglio nominano gli eredi, su ogni unità del passaggio.
            $elencoEredi = $this->elenco(array_map(fn ($e) => $e['anagrafica']->nome, $this->eredi));
            foreach ($immobileIds as $u) {
                $entrantiPerUnita[(int) $u] = $elencoEredi;
            }
        }
        $comeLaVoce = ($this->sceltaSullOrdinaria($tipo, $dati) && $this->sceltaOrdinaria($dati) === Subentro::ORDINARIA_COME_LA_VOCE)
            || $origine !== null;
        // Coda 245 (decisione 95.6 b): il cambio d'inquilino in un passo sull'anello di una fine con la regola del piano. Chi entra riceve la
        // differenza del piano di chi esce, con la locazione di chi esce chiusa il giorno prima e chi entra con la sua quota (decisione 37).
        $regolaDelCambio = null;
        if ($tipo === 'fine_locazione' && $entrante !== null) {
            $chiPaga = new ChiPagaAlPostoDellInquilino();
            $regola = new RegolaDelPiano($chiPaga);
            $quotaDelCambio = (float) ($dati['quota'] ?? 0);
            $regolaDelCambio = function (int $immobileId, int $gestioneId, array $pianoIds) use ($regola, $chiPaga, $uscente, $entrante, $decorrenza, $quotaDelCambio): ?array {
                $anello = RegolaDelPiano::sullAnello($immobileId, $gestioneId, $pianoIds);

                return $anello === null ? null : $regola->dopoUnaFine($anello, (int) $uscente->anagrafica_id, (int) $entrante->id, $immobileId, $pianoIds, $gestioneId, $decorrenza,
                    app(FermataDopoScrivi::class)->righeConIlConduttore($chiPaga->righe($immobileId), $immobileId, (int) $entrante->id, $quotaDelCambio, $decorrenza, $uscente));
            };
        }
        $esito = $this->conguaglioPassaggio->calcola($uscente->anagrafica, $controparte, $immobileIds, $decorrenza, soloOrdinario: $tipo === 'usufrutto', riassegnaBozze: $tipo === 'vendita' || $successione, nudaProprieta: ($tipo === 'vendita' || $successione) && $uscente->tipologia === 'nuda_proprietario', soloStraordinario: $this->riserva($tipo, $dati),
            ordinariaComeLaVoce: $comeLaVoce, ruoliCheRestano: $this->ruoliCheRestano($tipo, $dati, $uscente, $immobileIds, $decorrenza),
            piuNudi: $estinzione && $this->nudi->count() > 1, entrantiPerUnita: $entrantiPerUnita, passaggio: $passaggio, righeUscenti: $righeUscenti, nudiOra: $nudiOra,
            // Decisione 65 (3): con l'arretrato agli eredi passano al riferimento tutte le bozze non pagate del defunto; con il legatario e
            // con l'arretrato a nome del defunto valgono le regole della vendita.
            tutteLeBozze: $successione && $this->arretratoAgliEredi($dati), eredi: $successione ? count($this->eredi) : 0, regolaDelPiano: $regolaDelCambio,
            speseAssegnate: $this->speseScelte);
        if ($esito['stato'] === 'nessuna_rata') {
            return $nessuno;
        }
        if ($regolaDelCambio !== null) {
            // La frase del cambio con la regola del piano, gruppo per gruppo, e il resto, se la regola del piano cambierebbe chi era già uscito.
            $nomiUnita = Immobile::whereIn('id', $immobileIds)->get()->mapWithKeys(fn (Immobile $i) => [(int) $i->id => self::nomeDellUnita($i)])->all();
            foreach ($esito['per_gestione'] as $g) {
                if (($g['regola'] ?? null) !== 'piano' || ! isset($g['piano']['segue_fine_id']) || (($g['piano']['parti'] ?? []) === [] && ($g['piano']['resto'] ?? []) === [])) {
                    continue;
                }
                $frase = RegolaDelPiano::fraseDelCambio($g['piano'], FrasiObbligati::gestione($g['gestione'] ?? null), (string) $uscente->anagrafica->nome, (string) $entrante->nome);
                $this->frasiDelCambio[] = count($immobileIds) > 1 ? sprintf('Nell\'unità «%s» %s', $nomiUnita[(int) $g['immobile_id']] ?? '', lcfirst($frase)) : $frase;
                if (($g['piano']['resto'] ?? []) !== []) {
                    $this->restoDelPiano[] = RegolaDelPiano::restoPerIlRegistro($g['piano'], (string) ($g['gestione'] ?? '?'), (string) ($nomiUnita[(int) $g['immobile_id']] ?? ''),
                        $g['esercizio_id'] !== null ? (int) $g['esercizio_id'] : null, (string) $uscente->anagrafica->nome, $decorrenza);
                }
            }
        }
        if ($successione) {
            return $this->conguaglioDegliEredi($esito, $dati, $uscente);
        }
        // La frase di testa dell'estinzione dice la scelta del passaggio da cui l'usufrutto è nato (Fase 1-bis della beta.41).
        $esito['ordinaria_per_voce_dal'] = $origine !== null ? substr((string) $origine->decorrenza, 0, 10) : null;

        // S8-30: con più nudi proprietari il debito di ogni coppia si divide fra loro per quota registrata (la
        // stessa chiave che il motore usa per i comproprietari), una coppia per nudo; `anagrafica_entrante_id`
        // sta dentro la coppia anche con un nudo solo, per uniformità (RegistraSubentroAction la legge da lì).
        if ($estinzione) {
            $coppie = [];
            $righe = [];
            foreach ($esito['coppie'] as $c) {
                // U4: i nudi dell'unità della coppia; se l'unità non ne ha, quelli dell'unità principale, come prima.
                $nudi = $nudiPerUnita[(int) ($c['immobile_id'] ?? 0)] ?? collect();
                $nudi = $nudi->isNotEmpty() ? $nudi : $this->nudi;
                if ($nudi->count() <= 1) {
                    $nudo = $nudi->first();
                    if ($nudo !== null && ! $altro($nudo)) {
                        continue; // mai una coppia con sé stesso (un'unità senza nudi ripiega su quelli della principale)
                    }
                    $coppie[] = $c + ['anagrafica_entrante_id' => $nudo !== null ? (int) $nudo->anagrafica_id : $esito['anagrafica_entrante_id'], 'entrante_nome' => $nudo?->anagrafica?->nome ?? $controparte->nome];
                    continue;
                }
                $pesi = $nudi->mapWithKeys(fn (TitolaritaImmobile $t) => [(int) $t->anagrafica_id => (float) ($consolidaPerUnita[(int) $t->immobile_id][(int) $t->id] ?? $t->quota)])->all();
                $nomi = $nudi->mapWithKeys(fn (TitolaritaImmobile $t) => [(int) $t->anagrafica_id => $t->anagrafica?->nome])->all();
                $perQuota = MoneyHelper::ripartisciPerQuote((int) $c['importo'], $pesi);
                // Decisione 56 (1.11.0-beta.43): dove la genealogia sa a quale nudo torna ogni parte dell'usufrutto (la riserva che lega
                // una parte alla sua nuda), la coppia si divide così; il resto, se c'è, per quota come prima.
                $genealogia = array_intersect_key(array_map('intval', (array) ($c['per_nudo'] ?? [])), $pesi);
                $resto = (int) $c['importo'] - (int) array_sum($genealogia);
                $parti = $genealogia === [] ? $perQuota : $genealogia;
                if ($genealogia !== [] && $resto !== 0) {
                    foreach (MoneyHelper::ripartisciPerQuote($resto, $pesi) as $anagraficaId => $cents) {
                        $parti[$anagraficaId] = ($parti[$anagraficaId] ?? 0) + (int) $cents;
                    }
                }
                foreach ($parti as $anagraficaId => $cents) {
                    // La parte di chi esce, nudo che torna pieno, resta a lui: non è una coppia.
                    if ((int) $cents === 0 || (int) $anagraficaId === (int) $uscente->anagrafica_id) {
                        continue;
                    }
                    $coppie[] = array_replace($c, ['anagrafica_entrante_id' => (int) $anagraficaId, 'entrante_nome' => $nomi[$anagraficaId] ?? '?', 'importo' => (int) $cents, 'importo_formattato' => MoneyHelper::format((int) $cents), 'personale' => self::personaleDellaParte($c, (int) $cents)]);
                }
                if ($genealogia !== [] && count(array_filter($parti, fn ($cents) => (int) $cents !== 0)) <= 1) {
                    continue;
                }
                // La parte di chi esce resta a suo nome: la frase dice di quanto scende il suo credito.
                $resta = (int) ($parti[(int) $uscente->anagrafica_id] ?? 0);
                $coda = $resta !== 0 ? sprintf('; il credito di %s scende quindi a %s', $uscente->anagrafica?->nome ?? 'chi esce', MoneyHelper::format((int) $c['importo'] - $resta)) : '';
                $righe[] = $genealogia === [] || array_filter($perQuota, fn ($cents) => (int) $cents !== 0) == array_filter($parti, fn ($cents) => (int) $cents !== 0)
                    ? sprintf('Sulla %s il debito di %s si divide per quota: %s%s.', FrasiObbligati::gestione($c['gestione'] ?? null), MoneyHelper::format((int) $c['importo']), implode(', ', array_map(fn ($id) => sprintf((int) $id === (int) $uscente->anagrafica_id ? '%s restano %s (%s %%)' : '%s %s (%s %%)', MoneyHelper::format((int) $parti[$id]), FrasiObbligati::a($nomi[$id] ?? '?'), rtrim(rtrim(number_format($pesi[$id], 2, ',', '.'), '0'), ',')), array_keys($parti))), $coda)
                    : sprintf('Sulla %s il debito di %s si divide secondo la parte dell\'usufrutto che torna a ciascun nudo proprietario: %s%s.', FrasiObbligati::gestione($c['gestione'] ?? null), MoneyHelper::format((int) $c['importo']), implode(', ', array_map(fn ($id) => sprintf((int) $id === (int) $uscente->anagrafica_id ? '%s restano %s' : '%s %s', MoneyHelper::format((int) $parti[$id]), FrasiObbligati::a($nomi[$id] ?? '?')), array_keys($parti))), $coda);
            }
            $esito['coppie'] = $coppie;
            foreach ($restaAChiEsce as $u) {
                $righe[] = sprintf('Per %s il nudo proprietario è %s: torna proprietario pieno, e le sue quote dal %s restano a suo nome, senza conguaglio.',
                    Immobile::find($u)?->nome ?? 'l\'unità', $uscente->anagrafica?->nome ?? 'chi esce', $this->data($decorrenza));
            }
            array_push($esito['frasi'], ...$righe);
        } else {
            // Coda 245: nel cambio con la regola del piano la coppia è fra chi esce e chi entra, che prende la quota di chi esce dal giorno del cambio
            // (decisione 37): chi era già uscito e chi sta al posto dell'inquilino non ricevono i giorni di chi esce, e la coppia resta una.
            $esito['coppie'] = array_map(fn ($c) => $c + ['anagrafica_entrante_id' => $esito['anagrafica_entrante_id'], 'entrante_nome' => $controparte->nome], $esito['coppie']);
            // Anche nel cambio la regola delle coppie dice alle voci della scelta se la coppia è della regola del piano (la differenza del piano) o dei giorni.
            $esito['regola'] = self::regolaDelleCoppie($esito['coppie'], $esito['per_gestione']);
        }

        return $esito;
    }

    /**
     * Chi riceve la spesa data a chi esce, se la scelta ha una coppia sensata: chi entra nella vendita, nella donazione e nella costituzione
     * dell'usufrutto; all'estinzione il nudo proprietario che torna pieno (con l'accrescimento, l'usufruttuario che resta), solo se è uno. Nella
     * successione e nella locazione nessuno: lì la spesa resta a chi l'aveva.
     */
    private function chiRiceveLaSpesa(string $tipo, array $dati, ?TitolaritaImmobile $uscente, ?Anagrafica $entrante): ?Anagrafica
    {
        if ($uscente === null || ! in_array($tipo, ['vendita', 'usufrutto'], true)) {
            return null;
        }
        if ($tipo === 'usufrutto' && ($dati['sottotipo'] ?? null) === 'estinzione') {
            $altri = (! empty($dati['accrescimento']) ? $this->usufruttuari : $this->nudi)->map(fn (TitolaritaImmobile $t) => $t->anagrafica)->filter()
                ->reject(fn (Anagrafica $a) => (int) $a->id === (int) $uscente->anagrafica_id)->unique('id')->values();

            return $altri->count() === 1 ? $altri->first() : null;
        }

        return $entrante !== null && (int) $entrante->id !== (int) $uscente->anagrafica_id ? $entrante : null;
    }

    /**
     * Il riquadro delle spese date a chi esce: ogni spesa con le cifre delle quattro strade, la scelta di adesso (o «resta», già scelta), la nota, e le
     * frasi di «Cosa cambierà» con la cifra della coppia che il conguaglio ha calcolato per quella spesa.
     *
     * @return list<array<string, mixed>>
     */
    private function riquadroDelleSpese(array $conguaglio): array
    {
        $coppie = $conguaglio['spese_assegnate'] ?? [];
        $ricalcolabili = [];
        foreach ($this->speseElenco as $b) {
            $ricalcolabili[(int) $b['piano_rate_id']] ??= \App\Models\Gestionale\PianoRate::immutabiliFra([(int) $b['piano_rate_id']]) === [];
        }

        return array_map(function (array $b) use ($coppie, $ricalcolabili) {
            $s = $this->speseScelte[(int) $b['riga_fattura_id']];
            $dellaRiga = array_values(array_filter($coppie, fn (array $c) => (int) $c['riga_fattura_id'] === (int) $b['riga_fattura_id']));
            $coppia = (int) array_sum(array_column($dellaRiga, 'importo'));
            $nellaBozza = (int) array_sum(array_column($dellaRiga, 'nella_bozza'));

            return $b + [
                'scelta' => $s['scelta'],
                'nota' => $s['nota'],
                'importo_uscente' => (int) $s['uscente'],
                'importo_entrante' => (int) $s['entrante'],
                'nella_coppia' => $coppia - $nellaBozza,
                'nella_coppia_formattato' => MoneyHelper::format($coppia - $nellaBozza),
                'frasi' => SpeseAssegnateNelPassaggio::frasi($b, $s, $coppia, $nellaBozza, $ricalcolabili[(int) $b['piano_rate_id']] ?? false),
            ];
        }, $this->speseElenco);
    }

    /** La parte personale di un pezzo di coppia, nella stessa proporzione della coppia intera. */
    private static function personaleDellaParte(array $c, int $parte): int
    {
        $tot = (int) ($c['importo'] ?? 0);
        $p = (int) ($c['personale'] ?? 0);

        return $tot === 0 || $p === 0 ? 0 : (int) round($p * $parte / $tot);
    }

    /**
     * Coda 245: la regola delle coppie di una fine di locazione, per le voci della scelta nel pannello: `piano` (tutte della regola del piano), `giorni` (nessuna),
     * `misto` (l'unità e il box con regole diverse). Decisione 95.6 (b), e il conduttore senza quote (decisione 45): con la regola del piano la coppia può lasciare fuori
     * una parte (il resto, o i giorni che non copre nessuno, che restano a chi esce), e allora le righe non portano ognuno alla sua parte: `piano_coppia`, e
     * `misto_coppia` dove l'unità e il box hanno regole diverse.
     *
     * @param list<array<string, mixed>> $coppie
     * @param list<array<string, mixed>> $perGestione
     */
    private static function regolaDelleCoppie(array $coppie, array $perGestione): string
    {
        $delPiano = count(array_filter($coppie, fn (array $c) => ($c['regola'] ?? null) === 'piano'));
        $regola = $delPiano === 0 ? 'giorni' : ($delPiano === count($coppie) ? 'piano' : 'misto');
        if (in_array($regola, ['piano', 'misto'], true) && collect($perGestione)->contains(fn ($g) => ($g['regola'] ?? null) === 'piano'
            && (($g['piano']['resto'] ?? []) !== [] || (int) ($g['piano']['nessuno'] ?? 0) !== 0))) {
            $regola .= '_coppia';
        }

        return $regola;
    }

    /**
     * L'estinzione con l'accrescimento (1.11.0-beta.44): per il conguaglio l'usufrutto passa dall'usufruttuario che muore a quelli che
     * restano, come in una vendita dell'usufrutto — l'ordinaria per giorni (art. 1004 c.c.), la straordinaria resta al nudo proprietario
     * (art. 1005 c.c.) —, e il debito di chi riceve si divide per la quota d'usufrutto di ciascuno, unità per unità.
     *
     * @param array<int, int> $righeUscenti
     */
    private function conguaglioDellAccrescimento(TitolaritaImmobile $uscente, array $immobileIds, CarbonImmutable $decorrenza, array $righeUscenti, bool $comeLaVoce, string $tipo, array $dati, array $nessuno): array
    {
        $perUnita = [];
        $entrantiPerUnita = [];
        foreach ($immobileIds as $u) {
            $usufruttoQui = (int) $u === (int) $immobileIds[0] ? $uscente
                : TitolaritaImmobile::where('immobile_id', $u)->where('anagrafica_id', $uscente->anagrafica_id)->where('tipologia', 'usufruttuario')->get()
                    ->first(fn (TitolaritaImmobile $t) => $t->inCorsoIl($decorrenza->subDay()));
            $perUnita[(int) $u] = $usufruttoQui === null ? collect() : self::usufruttuariCheRestano($usufruttoQui, $decorrenza);
            $entrantiPerUnita[(int) $u] = $this->elenco($perUnita[(int) $u]->map(fn (TitolaritaImmobile $t) => $t->anagrafica?->nome)->filter()->all());
        }
        $controparte = $this->usufruttuari->first()?->anagrafica;
        if ($controparte === null) {
            return $nessuno;
        }
        $esito = $this->conguaglioPassaggio->calcola($uscente->anagrafica, $controparte, $immobileIds, $decorrenza, soloOrdinario: true, ordinariaComeLaVoce: $comeLaVoce,
            ruoliCheRestano: $this->ruoliCheRestano($tipo, $dati, $uscente, $immobileIds, $decorrenza), entrantiPerUnita: $entrantiPerUnita,
            passaggio: GenealogiaDellaQuota::VENDITA, righeUscenti: $righeUscenti, speseAssegnate: $this->speseScelte);
        if ($esito['stato'] === 'nessuna_rata') {
            return $nessuno;
        }
        $coppie = [];
        foreach ($esito['coppie'] as $c) {
            $usufruttuari = $perUnita[(int) ($c['immobile_id'] ?? 0)] ?? collect();
            $usufruttuari = $usufruttuari->isNotEmpty() ? $usufruttuari : $this->usufruttuari;
            $pesi = $usufruttuari->mapWithKeys(fn (TitolaritaImmobile $t) => [(int) $t->anagrafica_id => (float) $t->quota])->all();
            $nomi = $usufruttuari->mapWithKeys(fn (TitolaritaImmobile $t) => [(int) $t->anagrafica_id => $t->anagrafica?->nome])->all();
            $parti = MoneyHelper::ripartisciPerQuote((int) $c['importo'], $pesi);
            foreach ($parti as $anagraficaId => $cents) {
                if ((int) $cents !== 0) {
                    $coppie[] = array_replace($c, ['anagrafica_entrante_id' => (int) $anagraficaId, 'entrante_nome' => $nomi[$anagraficaId] ?? '?', 'importo' => (int) $cents, 'importo_formattato' => MoneyHelper::format((int) $cents), 'personale' => self::personaleDellaParte($c, (int) $cents)]);
                }
            }
            if (count($pesi) > 1) {
                $esito['frasi'][] = sprintf('Sulla %s il debito di %s si divide per la quota d\'usufrutto: %s.', FrasiObbligati::gestione($c['gestione'] ?? null), MoneyHelper::format((int) $c['importo']),
                    implode(', ', array_map(fn ($id) => sprintf('%s %s (%s %%)', MoneyHelper::format((int) $parti[$id]), FrasiObbligati::a($nomi[$id] ?? '?'), $this->quota($pesi[$id])), array_keys($parti))));
            }
        }
        $esito['coppie'] = $coppie;

        return $esito;
    }

    /**
     * Decisione 77 (1.11.0-beta.50), con le decisioni 21 e 32: la fine di una locazione senza un nuovo inquilino. Il calcolo è quello del
     * cambio d'inquilino — la parte di chi esce dei giorni dopo l'uscita, sui piani che non si riscrivono più —, e quella parte va a chi
     * paga al posto dell'inquilino, per persona e per giorno su tutto il periodo dopo l'uscita, unità per unità
     * (`ChiPagaAlPostoDellInquilino`): una coppia per persona, gestione e unità. Si scrive solo con «Scrivi il conguaglio».
     *
     * Coda 245 (1.11.0-beta.55): sull'unità dove la locazione continua con un coinquilino la coppia è della regola del piano
     * (`RegolaDelPiano`): la parte dell'inquilino che il piano ha congelato si ridivide per quota e per giorni fra chi è stato conduttore, e
     * le righe portano ognuno alla sua parte. Le coppie delle due regole si uniscono, e la scelta resta una sola per l'unità e le pertinenze
     * spuntate (decisione 77). La frase della regola del piano (`frasiDelPiano`) va nel blocco «Rate».
     *
     * @param array<int, int> $righeUscenti
     */
    private function conguaglioDellaFine(TitolaritaImmobile $uscente, Anagrafica $controparte, array $immobileIds, CarbonImmutable $decorrenza, array $righeUscenti, string $tipo, array $dati, array $nessuno): array
    {
        $chiPaga = new ChiPagaAlPostoDellInquilino();
        $coinquilini = [];
        foreach ($immobileIds as $u) {
            $restano = ChiPagaAlPostoDellInquilino::coinquiliniCheRestano((int) $u, (int) $uscente->anagrafica_id, $decorrenza);
            if ($restano->isNotEmpty()) {
                $coinquilini[(int) $u] = $restano->map(fn (TitolaritaImmobile $t) => (string) ($t->anagrafica?->nome ?? ''))->filter()->unique()->values()->all();
            }
        }
        $this->unitaConCoinquilino = $coinquilini === [] ? [] : Immobile::whereIn('id', array_keys($coinquilini))->get()->mapWithKeys(fn (Immobile $i) => [(int) $i->id => self::nomeDellUnita($i)])->all();
        $regola = new RegolaDelPiano($chiPaga);
        // Decisione 95.6 (b): sull'anello di una fine con la regola del piano (la fine di chi restava, lo stesso giorno o dopo) la coppia è la
        // differenza del piano di questo passaggio; altrimenti, con un coinquilino che resta, la regola del piano della prima fine.
        $regolaDelPiano = function (int $immobileId, int $gestioneId, array $pianoIds) use ($regola, $chiPaga, $uscente, $decorrenza, $coinquilini): ?array {
            $anello = RegolaDelPiano::sullAnello($immobileId, $gestioneId, $pianoIds);
            if ($anello !== null) {
                return $regola->dopoUnaFine($anello, (int) $uscente->anagrafica_id, null, $immobileId, $pianoIds, $gestioneId, $decorrenza,
                    app(FermataDopoScrivi::class)->righeDopoLaFine($chiPaga->righe($immobileId), $immobileId, $uscente, $decorrenza));
            }

            return isset($coinquilini[$immobileId]) ? $regola->dellaFine($uscente, $immobileId, $pianoIds, $gestioneId, $decorrenza) : null;
        };

        $righe = [];
        $chiRiceve = function (int $immobileId, array $perPeriodo, int $importo) use ($chiPaga, $decorrenza, &$righe): array {
            $pezzi = [];
            foreach ($perPeriodo as $p) {
                // Punto 1 della lista della .50: con i capitoli il periodo del gruppo è quello del piano, e ogni voce ha la sua competenza
                // (`per_capitolo`): un pezzo per voce, con la sua parte dei giorni dopo l'uscita, come il piano generato dopo. Le «Pulizie»
                // che finiscono il 30/9 non si dividono sui giorni di ottobre.
                $voci = array_values(array_filter((array) ($p['per_capitolo'] ?? []), fn ($v) => (int) ($v['entrante'] ?? 0) !== 0 && ! empty($v['periodo'])));
                foreach ($voci !== [] ? $voci : [$p] as $v) {
                    $giorni = (int) ($v['entrante'] ?? 0) !== 0 ? ChiPagaAlPostoDellInquilino::giorniDopo((array) ($v['periodo'] ?? []), $decorrenza) : null;
                    if ($giorni !== null) {
                        $pezzi[] = ['tratti' => $giorni, 'importo' => (int) $v['entrante']];
                    }
                }
            }
            $divisa = $pezzi === [] ? null : $chiPaga->dividiLaCoppia($importo, $righe[$immobileId] ??= $chiPaga->righe($immobileId), $pezzi);
            $parti = $divisa['parti'] ?? [];

            // Parti vuote: nessuno sta al posto dell'inquilino nei giorni dopo l'uscita, e il gruppo esce dal calcolo (`senza_nessuno`).
            // Fase 1-bis della .50 (R2): se nessuno copre solo una parte di quei giorni, la loro parte (`scoperta`) resta nelle rate di chi
            // esce, e il registro conserva solo i tratti coperti.
            return [
                'parti' => $parti,
                'nomi' => $parti === [] ? [] : Anagrafica::whereIn('id', array_keys($parti))->pluck('nome', 'id')->all(),
                'periodi' => $parti === [] ? array_map(fn (array $p) => ['tratti' => $p['tratti']->toArray(), 'importo' => $p['importo']], $pezzi)
                    : array_map(fn (array $p) => ['tratti' => $p['tratti']->toArray(), 'importo' => $p['importo']], $divisa['pezzi']),
                'scoperta' => $parti === [] ? 0 : (int) $divisa['scoperta'],
                'scoperti' => $parti === [] ? null : $divisa['scoperti']?->toArray(),
                'giorni_coperti' => $parti === [] ? null : $divisa['coperti']?->giorni(),
            ];
        };
        $esito = $this->conguaglioPassaggio->calcola($uscente->anagrafica, $controparte, $immobileIds, $decorrenza,
            ruoliCheRestano: $this->ruoliCheRestano($tipo, $dati, $uscente, $immobileIds, $decorrenza), passaggio: GenealogiaDellaQuota::FINE_LOCAZIONE,
            righeUscenti: $righeUscenti, chiRiceve: $chiRiceve, regolaDelPiano: $regolaDelPiano);
        if ($esito['stato'] === 'nessuna_rata') {
            return $nessuno;
        }
        // Coda 245: la frase della regola del piano, gruppo per gruppo, per il blocco «Rate». In un passaggio dopo una fine con la regola del piano
        // (decisione 95.6 b) la frase dice la fine di prima e il passaggio, e il resto si conserva per il registro e per il cancello.
        $nomiUnita = Immobile::whereIn('id', $immobileIds)->get()->mapWithKeys(fn (Immobile $i) => [(int) $i->id => self::nomeDellUnita($i)])->all();
        foreach ($esito['per_gestione'] as $g) {
            if (($g['regola'] ?? null) === 'piano' && ($g['piano'] ?? null) !== null && (($g['piano']['parti'] ?? []) !== [] || ($g['piano']['resto'] ?? []) !== [])) {
                $unita = count($immobileIds) > 1 ? ($nomiUnita[(int) $g['immobile_id']] ?? null) : null;
                if (isset($g['piano']['segue_fine_id'])) {
                    $this->frasiDelPiano[] = RegolaDelPiano::frasePannelloDopo($g['piano'], FrasiObbligati::gestione($g['gestione'] ?? null), (string) $uscente->anagrafica->nome, $unita);
                    if (($g['piano']['resto'] ?? []) !== []) {
                        $this->restoDelPiano[] = RegolaDelPiano::restoPerIlRegistro($g['piano'], (string) ($g['gestione'] ?? '?'), (string) ($nomiUnita[(int) $g['immobile_id']] ?? ''),
                            $g['esercizio_id'] !== null ? (int) $g['esercizio_id'] : null, (string) $uscente->anagrafica->nome, $decorrenza);
                    }
                    continue;
                }
                $this->frasiDelPiano[] = RegolaDelPiano::frasePannello($g['piano'], FrasiObbligati::gestione($g['gestione'] ?? null), $coinquilini[(int) $g['immobile_id']] ?? [], $unita);
                // Anche nella prima fine il resto (la parte di chi era già uscito, o di un coinquilino senza quote del piano) si conserva per il registro,
                // e con la strada del Wallet chiede la spunta, come nei passaggi dopo.
                if (($g['piano']['resto'] ?? []) !== []) {
                    $this->restoDelPiano[] = RegolaDelPiano::restoPerIlRegistro($g['piano'], (string) ($g['gestione'] ?? '?'), (string) ($nomiUnita[(int) $g['immobile_id']] ?? ''),
                        $g['esercizio_id'] !== null ? (int) $g['esercizio_id'] : null, (string) $uscente->anagrafica->nome, $decorrenza);
                }
            }
        }
        // Punto 4 della lista della .50: dove nessuno sta al posto dell'inquilino nei giorni dopo l'uscita la coppia non si scrive, e la parte
        // resta nelle rate di chi esce. Il pannello lo dice, unità per unità, con la cifra, e il cancello conta a parte le sue quote.
        $nomiUnita = Immobile::whereIn('id', array_column($esito['senza_nessuno'] ?? [], 'immobile_id'))->get()->mapWithKeys(fn (Immobile $i) => [(int) $i->id => self::nomeDellUnita($i)])->all();
        $this->senzaNessuno = array_map(fn (array $g) => $g + ['unita' => $nomiUnita[(int) $g['immobile_id']] ?? 'l\'unità', 'persona' => (string) $uscente->anagrafica->nome,
            // I piani con quote in bozza di chi esce in questo gruppo, per la frase di «Chi resta obbligato».
            'piani_in_bozza' => collect($esito['quote'] ?? [])->filter(fn ($q) => ! empty($q['senza_nessuno']) && ! empty($q['in_bozza']) && (int) $q['immobile_id'] === (int) $g['immobile_id']
                && (int) $q['gestione_id'] === (int) $g['gestione_id'])->pluck('piano_rate_id')->map(fn ($id) => (int) $id)->unique()->values()->all()],
            $esito['senza_nessuno'] ?? []);

        $coppie = [];
        foreach ($esito['coppie'] as $c) {
            // Le coppie che restano hanno chi sta al posto dell'inquilino: una per persona.
            $parti = $c['per_persona'] ?? [];
            $nomi = Anagrafica::whereIn('id', array_keys($parti))->pluck('nome', 'id')->all();
            foreach ($parti as $anagraficaId => $cents) {
                // Coda 245: con la regola del piano una riga di chi riceve può essere a credito (la coinquilina con la fine vicina, un'entrata): si
                // dice «a credito», non con il meno (la colonna del pannello lo manda a capo).
                $formattato = ($c['regola'] ?? null) === 'piano' && (int) $cents < 0 ? MoneyHelper::format(-(int) $cents) . ' a credito' : MoneyHelper::format((int) $cents);
                $coppie[] = array_diff_key(array_replace($c, ['anagrafica_entrante_id' => (int) $anagraficaId, 'entrante_nome' => $nomi[$anagraficaId] ?? '?', 'importo' => (int) $cents, 'importo_formattato' => $formattato]), ['per_persona' => true]);
            }
            if (count($parti) > 1 && ($c['regola'] ?? null) !== 'piano') {
                $esito['frasi'][] = sprintf('Sulla %s il debito di %s si divide fra chi paga al posto dell\'inquilino nei giorni dopo l\'uscita, per quota e per giorni: %s.', FrasiObbligati::gestione($c['gestione'] ?? null), MoneyHelper::format((int) $c['importo']),
                    implode(', ', array_map(fn ($id) => sprintf('%s %s', MoneyHelper::format((int) $parti[$id]), FrasiObbligati::a($nomi[$id] ?? '?')), array_keys($parti))));
            }
        }
        $esito['coppie'] = $coppie;
        // Coda 245: la regola delle coppie, per le voci della scelta nel pannello: `piano` (tutte della regola del piano), `giorni` (nessuna),
        // `misto` (l'unità e il box con regole diverse).
        $esito['regola'] = self::regolaDelleCoppie($coppie, $esito['per_gestione']);
        $totale = (int) array_sum(array_column($coppie, 'importo'));
        $esito['totale_entrante'] = $totale;
        $esito['totale_entrante_formattato'] = MoneyHelper::format($totale);
        $esito['totale_entrante_assoluto_formattato'] = MoneyHelper::format(abs($totale));

        return $esito;
    }

    /**
     * R9: chi sta al posto dell'inquilino su un'unità nei giorni dopo l'uscita, come [anagrafica, nome], nell'ordine dei pesi: la regola
     * della frase «tornano a …» (`ChiPagaAlPostoDellInquilino`).
     *
     * @return list<array{0: int, 1: string}>
     */
    private function alPostoDopoLUscita(ChiPagaAlPostoDellInquilino $chiPaga, int $immobileId, CarbonImmutable $decorrenza): array
    {
        $condominioId = (int) Immobile::whereKey($immobileId)->value('condominio_id');
        $pesi = $chiPaga->pesi($chiPaga->righe($immobileId), ChiPagaAlPostoDellInquilino::giorniDellaFrase($condominioId, $decorrenza));
        arsort($pesi);
        $nomi = Anagrafica::whereIn('id', array_keys($pesi))->pluck('nome', 'id');

        return array_values(array_map(fn ($id) => [(int) $id, (string) ($nomi[$id] ?? '')], array_keys($pesi)));
    }

    /**
     * Decisione 77: chi riceve le coppie della fine senza un nuovo inquilino, in parole: «Ugo», «Ugo e Rita», o unità per unità quando
     * le persone cambiano da un'unità all'altra («Ugo nell'unità «Interno 1» e Rita nell'unità «Box 12»»).
     *
     * @param list<array<string, mixed>> $coppie
     */
    private static function chiRiceveInParole(array $coppie): string
    {
        $perUnita = collect($coppie)->groupBy(fn ($c) => (int) $c['immobile_id'])
            ->map(fn (Collection $g) => $g->pluck('entrante_nome')->filter()->unique()->values()->all());
        $elenco = function (array $voci): string {
            $ultimo = array_pop($voci);

            return $voci === [] ? (string) $ultimo : implode(', ', $voci) . ' e ' . $ultimo;
        };
        if ($perUnita->map(fn (array $nomi) => json_encode($nomi))->unique()->count() <= 1) {
            return $elenco($perUnita->first() ?? ['chi paga al posto dell\'inquilino']);
        }
        $nomiUnita = Immobile::whereIn('id', $perUnita->keys()->all())->get()->mapWithKeys(fn (Immobile $i) => [(int) $i->id => self::nomeDellUnita($i)])->all();

        return $elenco($perUnita->map(fn (array $nomi, int $u) => sprintf('%s nell\'unità «%s»', $elenco($nomi), $nomiUnita[$u] ?? 'l\'unità'))->values()->all());
    }

    /** Il nome di un'unità nelle frasi della locazione: il nome, o l'etichetta quando il nome manca. */
    private static function nomeDellUnita(Immobile $unita): string
    {
        return trim((string) $unita->nome) !== '' ? (string) $unita->nome : (string) $unita->etichetta;
    }

    /**
     * DL3 (Fase 1-bis e giro sulle correzioni della .47): i piani con quote sull'unità che hanno una parte a carico dell'inquilino con
     * giorni dal giorno dell'inizio in poi. Lo dicono le righe del riparto registrato: ruolo richiesto «inquilino», anche di ripiego, e
     * la competenza che arriva a quel giorno (`competenza_al`, l'estremo finale dei tratti: l'esercizio dell'ordinaria anche sulla gestione
     * riusata da un anno all'altro, il giorno della delibera della straordinaria). Una riga senza competenza (il calcolo senza esercizio)
     * e un piano della 1.10 senza riparto registrato guardano la data del piano: l'esercizio come lo prende il motore
     * (`CompetenzaDelPiano::esercizioDelPiano`: salvato, poi dedotto dalla data di creazione), poi la gestione; il piano della 1.10 conta
     * se il condominio ha voci a carico dell'inquilino, com'era prima. Il limite è quello del motore: un piano della 1.10 creato a
     * cavallo d'anno si attribuisce all'esercizio della sua data di creazione.
     *
     * @return list<int>
     */
    private function pianiConLInquilino(Condominio $condominio, array $immobileIds, CarbonImmutable $decorrenza): array
    {
        $giorno = $decorrenza->toDateString();
        $conQuote = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->whereIn('rate_quote.immobile_id', $immobileIds)
            ->distinct()->pluck('rate.piano_rate_id')->map(fn ($id) => (int) $id)->all();
        if ($conQuote === []) {
            return [];
        }
        // L'esercizio come lo prende il motore (salvato, poi dedotto dalla data di creazione: un piano della 1.10 sulla gestione riusata da
        // un anno all'altro non ha `esercizio_id`), poi la gestione (secondo giro sulle correzioni della .47).
        // Terzo giro: i piani con l'esercizio salvato con una join sola; `esercizioDelPiano` solo per gli altri (la deduzione del motore).
        $arriva = fn ($fine) => $fine === null || substr((string) $fine, 0, 10) >= $giorno;
        $conEsercizio = DB::table('piani_rate')->join('esercizi', 'esercizi.id', '=', 'piani_rate.esercizio_id')->leftJoin('gestioni', 'gestioni.id', '=', 'piani_rate.gestione_id')
            ->whereIn('piani_rate.id', $conQuote)->get(['piani_rate.id', 'esercizi.data_fine as fine_esercizio', 'gestioni.data_fine as fine_gestione']);
        $cheArrivano = $conEsercizio->filter(fn ($r) => $arriva($r->fine_esercizio ?? $r->fine_gestione))->pluck('id')->map(fn ($id) => (int) $id)->all();
        $senzaEsercizio = array_values(array_diff($conQuote, $conEsercizio->pluck('id')->map(fn ($id) => (int) $id)->all()));
        if ($senzaEsercizio !== []) {
            $competenzaDelPiano = new \App\Services\Riparto\CompetenzaDelPiano();
            $cheArrivano = [...$cheArrivano, ...\App\Models\Gestionale\PianoRate::with('gestione')->whereIn('id', $senzaEsercizio)->get()
                ->filter(fn ($p) => $arriva($competenzaDelPiano->esercizioDelPiano($p)?->data_fine ?? $p->gestione?->data_fine))
                ->pluck('id')->map(fn ($id) => (int) $id)->all()];
        }
        $conRiparto = DB::table('righe_riparto')->whereIn('piano_rate_id', $conQuote)->distinct()->pluck('piano_rate_id')->map(fn ($id) => (int) $id)->all();
        $conLInquilino = DB::table('righe_riparto')->whereIn('piano_rate_id', $conRiparto)->whereIn('immobile_id', $immobileIds)->where('tipo', 'riparto')
            ->where('ruolo_richiesto', 'inquilino')->where('importo', '!=', 0)
            ->where(fn ($q) => $q->whereDate('competenza_al', '>=', $giorno)->orWhere(fn ($n) => $n->whereNull('competenza_al')->whereIn('piano_rate_id', $cheArrivano === [] ? [0] : $cheArrivano)))
            ->distinct()->pluck('piano_rate_id')->map(fn ($id) => (int) $id)->all();
        $senzaRiparto = array_values(array_intersect(array_diff($conQuote, $conRiparto), $cheArrivano));
        if ($senzaRiparto !== [] && $this->vociACaricoDellInquilino($condominio)->isNotEmpty()) {
            $conLInquilino = [...$conLInquilino, ...$senzaRiparto];
        }
        sort($conLInquilino);

        return array_values(array_unique($conLInquilino));
    }

    /**
     * DL3, giri sulle correzioni della .47: di chi è, su un piano che non si ricalcola più, la parte a carico dell'inquilino dal giorno
     * dell'inizio, unità per unità (l'unità e le pertinenze spuntate). Dalle righe del riparto registrato, per i giorni che hanno davvero dal
     * giorno dell'inizio in poi (la loro competenza, a tratti per il capitolo, ∩ il loro tratto di titolarità):
     * - righe di ripiego, pagate da chi c'era quando non c'era un inquilino: le rimborsa chi entra, con il prospetto degli oneri accessori;
     * - righe di chi entra (il rinnovo): sono già nelle sue rate, fino alla fine delle sue righe;
     * - righe di un inquilino che quel giorno non c'è più su quell'unità (il cambio in due passi): restano nelle sue rate, fino alla fine
     *   delle sue righe, e chi paga i giorni dopo la sua uscita lo dice la sua fine locazione (decisioni 32 e 77, `comeSonoUsciti`);
     * - righe di un inquilino che su quell'unità c'è ancora (il coinquilino): restano nelle sue rate.
     * Un piano senza riparto registrato (versione precedente) il prospetto non lo legge, e si dice; sull'anello di una fine con la regola del piano lo legge
     * con la regola del piano (decisione 115.1), e la frase è quella della regola del piano (`conLaRegolaDelPiano`).
     *
     * @return array<int, array{senza_riparto: bool, unita: array<int, array{ripiego: bool, propri: bool, propri_fino: ?string, usciti: list<string>, usciti_fino: ?string, presenti: list<string>}>}>
     */
    private function comeRestanoIPianiFermi(array $ids, array $immobileIds, CarbonImmutable $decorrenza, ?Anagrafica $entrante): array
    {
        $giorno = $decorrenza->toDateString();
        $esito = [];
        $nomeDi = [];
        $ancoraDi = [];
        $gestioneDi = $ids === [] ? [] : \App\Models\Gestionale\PianoRate::whereIn('id', $ids)->pluck('gestione_id', 'id')->map(fn ($g) => (int) $g)->all();
        foreach ($ids as $pianoId) {
            if (! DB::table('righe_riparto')->where('piano_rate_id', $pianoId)->exists()) {
                // Terzo giro: un piano della 1.10 non ha il riparto, ma le quote dicono di chi è la parte dell'inquilino. Generato con un
                // inquilino, le quote sono sue (il rinnovo, il cambio in due passi, il coinquilino); senza, sono di chi possiede.
                $perUnita = [];
                foreach ($immobileIds as $u) {
                    $conQuote = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $pianoId)->where('rate_quote.immobile_id', $u)
                        ->where(fn ($q) => $q->whereNull('rate_quote.tipo')->orWhere('rate_quote.tipo', '!=', 'saldo_iniziale'))->distinct()->pluck('rate_quote.anagrafica_id')->map(fn ($id) => (int) $id)->all();
                    if ($conQuote === []) {
                        continue;
                    }
                    $inquilini = DB::table('anagrafica_immobile')->where('immobile_id', $u)->where('tipologia', 'inquilino')->whereIn('anagrafica_id', $conQuote)
                        ->distinct()->pluck('anagrafica_id')->map(fn ($id) => (int) $id)->all();
                    $p = ['ripiego' => $inquilini === [], 'propri' => false, 'propri_dal' => null, 'propri_fino' => null, 'usciti' => [], 'usciti_dal' => null, 'usciti_fino' => null, 'presenti' => [], 'ripiego_dal' => null];
                    $usciti = [];
                    foreach ($inquilini as $id) {
                        if ($id === (int) ($entrante?->id ?? 0)) {
                            $p['propri'] = true;
                            continue;
                        }
                        $nome = $nomeDi[$id] ??= (string) Anagrafica::whereKey($id)->value('nome');
                        $ancora = $ancoraDi[$u . '|' . $id] ??= $this->inquilinoIl($u, $id, $giorno);
                        if ($ancora) {
                            $p['presenti'][] = $nome;
                        } else {
                            $p['usciti'][] = $nome;
                            $usciti[] = $id;
                        }
                    }
                    sort($p['usciti']);
                    sort($p['presenti']);
                    $perUnita[$u] = $p + ($usciti !== [] ? $this->comeSonoUsciti((int) $u, $usciti, $giorno, (int) $pianoId) : [])
                        + ($p['propri'] ? $this->rientroSullUnita((int) $u, $gestioneDi[$pianoId] ?? 0) : []);
                }
                // Coda 245, decisione 115.1: anche sul piano della 1.10 l'anello di una fine con la regola del piano dice le cifre della regola del piano.
                $perUnita = $this->conLaRegolaDelPiano($perUnita, (int) $pianoId, $entrante, $decorrenza);
                ksort($perUnita);
                // Coda 252.5: il piano ha un capitolo di entrata? Senza riparto il verso della parte di chi entra non si sa.
                $conEntrate = \App\Models\Gestionale\PianoRate::find($pianoId)?->capitoli()->where((new \App\Models\Gestionale\Conto())->getTable() . '.tipo', 'entrata')->exists() ?? false;
                $esito[$pianoId] = ['senza_riparto' => true, 'unita' => $perUnita, 'con_entrate' => $conEntrate];
                continue;
            }
            $trattiConto = \App\Services\Riparto\PeriodoDellaRiga::trattiPerConto((int) $pianoId);
            $righe = DB::table('righe_riparto')->where('piano_rate_id', $pianoId)->whereIn('immobile_id', $immobileIds)->where('tipo', 'riparto')
                ->where('ruolo_richiesto', 'inquilino')->where('importo', '!=', 0)
                ->where(fn ($q) => $q->whereNull('titolarita_al')->orWhereDate('titolarita_al', '>=', $giorno))
                ->where(fn ($q) => $q->whereNull('competenza_al')->orWhereDate('competenza_al', '>=', $giorno))
                ->get(['immobile_id', 'anagrafica_id', 'ruolo_risolto', 'conto_id', 'conto_radice_id', 'gradino_competenza', 'competenza_dal', 'competenza_al', 'titolarita_dal', 'titolarita_al', 'importo']);
            $perUnita = [];
            foreach ($righe as $r) {
                // I giorni veri della riga dal giorno dell'inizio: senza, la riga non c'entra (un tratto di capitolo finito prima).
                $competenza = ($r->gradino_competenza ?? null) === 'capitolo'
                    ? ($trattiConto[(int) $r->conto_id] ?? $trattiConto[(int) $r->conto_radice_id] ?? null)
                    : ($r->competenza_dal !== null && $r->competenza_al !== null
                        ? \App\Support\InsiemePeriodi::uno(new \App\Support\PeriodoCompetenza(substr((string) $r->competenza_dal, 0, 10), substr((string) $r->competenza_al, 0, 10)))
                        : \App\Support\InsiemePeriodi::uno(new \App\Support\PeriodoCompetenza($giorno, $r->titolarita_al !== null ? substr((string) $r->titolarita_al, 0, 10) : $decorrenza->endOfYear()->toDateString())));
                $fine = $r->titolarita_al !== null ? substr((string) $r->titolarita_al, 0, 10) : $competenza?->al()->toDateString();
                $giorni = $competenza !== null && $fine !== null && $fine >= $giorno ? $competenza->intersezione(new \App\Support\PeriodoCompetenza($giorno, $fine)) : null;
                if ($giorni === null) {
                    continue;
                }
                // Fin dove arriva: l'ultimo giorno, quando viene prima della fine della competenza. E da dove: il primo giorno vero, che
                // con i tratti per capitolo può venire dopo il giorno dell'inizio (terzo giro: «dal 15 al 31 ottobre»).
                $fino = $giorni->al()->toDateString() < $competenza->al()->toDateString() ? $giorni->al()->toDateString() : null;
                $primo = $giorni->dal()->toDateString();
                $u = (int) $r->immobile_id;
                $perUnita[$u] ??= ['ripiego' => false, 'ripiego_dal' => [], 'propri' => false, 'propri_dal' => [], 'propri_fino' => [], 'usciti' => [], 'usciti_dal' => [], 'usciti_fino' => [], 'presenti' => []];
                if ($r->ruolo_risolto !== 'inquilino') {
                    $perUnita[$u]['ripiego'] = true;
                    $perUnita[$u]['ripiego_dal'][] = $primo;
                    continue;
                }
                // I giorni della riga, come li legge il prospetto (la competenza dentro la titolarità): la catena parte da lì.
                $periodo = $r->titolarita_dal !== null && $r->titolarita_al !== null
                    ? $competenza->intersezione(new \App\Support\PeriodoCompetenza(substr((string) $r->titolarita_dal, 0, 10), substr((string) $r->titolarita_al, 0, 10))) : $competenza;
                if ((int) $r->anagrafica_id === (int) ($entrante?->id ?? 0)) {
                    $perUnita[$u]['propri'] = true;
                    $perUnita[$u]['propri_dal'][] = $primo;
                    $perUnita[$u]['propri_fino'][] = $fino;
                    // Coda 364: il rientro dopo un cambio d'inquilino con il conguaglio scritto (`rientroDopoUnCambio`).
                    if ($periodo !== null) {
                        $perUnita[$u]['propri_periodo'] = isset($perUnita[$u]['propri_periodo']) ? $perUnita[$u]['propri_periodo']->unione($periodo) : $periodo;
                        $perUnita[$u]['propri_righe'][] = ['periodo' => $periodo, 'importo' => (int) $r->importo];
                    }
                    continue;
                }
                $nome = $nomeDi[(int) $r->anagrafica_id] ??= (string) Anagrafica::whereKey($r->anagrafica_id)->value('nome');
                // «C'è ancora» su questa unità, non sulle altre del passaggio (secondo giro: il box e l'appartamento hanno storie loro).
                $ancora = $ancoraDi[$u . '|' . (int) $r->anagrafica_id] ??= $this->inquilinoIl($u, (int) $r->anagrafica_id, $giorno);
                if ($ancora) {
                    $perUnita[$u]['presenti'][] = $nome;
                    continue;
                }
                $perUnita[$u]['usciti'][] = $nome;
                $perUnita[$u]['usciti_id'][] = (int) $r->anagrafica_id;
                if ($periodo !== null) {
                    $prima = $perUnita[$u]['usciti_periodi'][(int) $r->anagrafica_id] ?? null;
                    $perUnita[$u]['usciti_periodi'][(int) $r->anagrafica_id] = $prima === null ? $periodo : $prima->unione($periodo);
                    // Chiusura della .50: anche l'importo, per il verso della parte di chi entra (`ProspettoOneriAccessori::partiDopo`).
                    $perUnita[$u]['usciti_righe'][(int) $r->anagrafica_id][] = ['periodo' => $periodo, 'importo' => (int) $r->importo];
                }
                $perUnita[$u]['usciti_dal'][] = $primo;
                $perUnita[$u]['usciti_fino'][] = $fino;
            }
            $finoDi = fn (array $fini) => $fini !== [] && ! in_array(null, $fini, true) ? max($fini) : null;
            $dalDi = fn (array $primi) => $primi !== [] && min($primi) > $giorno ? min($primi) : null;
            foreach ($perUnita as $u => $p) {
                $perUnita[$u] = ['ripiego' => $p['ripiego'], 'ripiego_dal' => $dalDi($p['ripiego_dal']), 'propri' => $p['propri'], 'propri_dal' => $dalDi($p['propri_dal']), 'propri_fino' => $finoDi($p['propri_fino']),
                    'usciti' => collect($p['usciti'])->unique()->sort()->values()->all(), 'usciti_dal' => $dalDi($p['usciti_dal']), 'usciti_fino' => $finoDi($p['usciti_fino']),
                    'presenti' => collect($p['presenti'])->unique()->sort()->values()->all()]
                    + (! empty($p['usciti_id']) ? $this->comeSonoUsciti((int) $u, $p['usciti_id'], $giorno, (int) $pianoId, $p['usciti_periodi'] ?? [], $p['usciti_righe'] ?? []) : [])
                    + ($p['propri'] ? ($this->rientroSullUnita((int) $u, $gestioneDi[$pianoId] ?? 0)
                        ?: (isset($p['propri_periodo']) ? $this->rientroDopoUnCambio((int) $u, (int) $entrante?->id, $giorno, (int) $pianoId, $p['propri_periodo'], $p['propri_righe']) : [])) : []);
            }
            $perUnita = $this->conLaRegolaDelPiano($perUnita, (int) $pianoId, $entrante, $decorrenza);
            if ($perUnita !== []) {
                ksort($perUnita);
                $esito[$pianoId] = ['senza_riparto' => false, 'unita' => $perUnita];
            }
        }

        return $esito;
    }

    /**
     * Coda 245: sull'anello di una fine con la regola del piano la frase dell'unità è quella della regola del piano, con le cifre di tutti i piani
     * dell'anello: i piani si dicono insieme (`gruppiDeiPianiFermi` li unisce per storia), e della storia di ognuno resta solo chi c'è ancora. Anche sul piano
     * senza il riparto registrato (decisione 115.1), e lì, se la regola del piano non si ricalcola più, la frase lo dice con il perché e le cifre.
     *
     * @param array<int, array<string, mixed>> $perUnita
     * @return array<int, array<string, mixed>>
     */
    private function conLaRegolaDelPiano(array $perUnita, int $pianoId, ?Anagrafica $entrante, CarbonImmutable $decorrenza): array
    {
        foreach ($this->inizioDelPiano as $x) {
            if (isset($perUnita[$x['immobile_id']]) && in_array($pianoId, $x['piani'], true)) {
                $perUnita[$x['immobile_id']] = [
                    'piano' => RegolaDelPiano::fraseDellInizio($x['piano'], (string) $entrante?->nome, $this->data($decorrenza), $this->quota($this->quotaDellInizio)),
                    'piano_breve' => RegolaDelPiano::fraseDellInizio($x['piano'], (string) $entrante?->nome, $this->data($decorrenza), $this->quota($this->quotaDellInizio), breve: true),
                    'ripiego' => false, 'propri' => false, 'usciti' => [], 'presenti' => $perUnita[$x['immobile_id']]['presenti'],
                ];
            }
        }
        foreach ($this->inizioFermo as $x) {
            if (isset($perUnita[$x['immobile_id']]) && in_array($pianoId, $x['piani'], true)) {
                $perUnita[$x['immobile_id']] = ['piano' => $x['frase'], 'piano_breve' => $x['breve'], 'ripiego' => false, 'propri' => false, 'usciti' => [],
                    'presenti' => $perUnita[$x['immobile_id']]['presenti']];
            }
        }

        return $perUnita;
    }

    /**
     * Coda 245 (decisione 45): l'inizio di un conduttore sull'anello di una fine con la regola del piano (`RegolaDelPiano::gruppiDellUnita`): la
     * regola del piano con il nuovo conduttore dal giorno dell'inizio (`RegolaDelPiano::dopoUnaFine`, senza chi esce). I piani della fine sono presi
     * da lei, con «Scrivi» e con «Non scriverlo», e non si ricalcolano più. Il programma non scrive niente; il pannello dice le cifre, il registro le
     * conserva come giorni del conduttore.
     *
     * @return list<array{immobile_id: int, gestione_id: int, piani: list<int>, esercizio_id: ?int, piano: array<string, mixed>, fine: Subentro}>
     */
    private function regolaDelPianoAllInizio(?Anagrafica $entrante, float $quota, array $immobileIds, CarbonImmutable $decorrenza): array
    {
        $this->quotaDellInizio = $quota;
        $this->inizioFermo = [];
        if ($entrante === null || $quota <= 0.0) {
            return [];
        }
        $chiPaga = new ChiPagaAlPostoDellInquilino();
        $regola = new RegolaDelPiano($chiPaga);
        $out = [];
        foreach ($immobileIds as $u) {
            foreach (RegolaDelPiano::gruppiDellUnita((int) $u) as $gr) {
                $piani = $gr['piani'];
                $piano = $regola->dopoUnaFine($gr['anello'], null, (int) $entrante->id, (int) $u, $piani, $gr['gestione_id'], $decorrenza,
                    app(FermataDopoScrivi::class)->righeConIlConduttore($chiPaga->righe((int) $u), (int) $u, (int) $entrante->id, $quota, $decorrenza));
                if (isset($piano['ferma'])) {
                    // Decisione 115.1: il piano senza riparto registrato su cui la regola del piano non si ricalcola più (`RegolaDelPiano::anelli` si ferma).
                    $senzaRiparto = \App\Models\Gestionale\PianoRate::whereIn('id', $piani)->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('righe_riparto')
                        ->whereColumn('righe_riparto.piano_rate_id', 'piani_rate.id'))->orderBy('id')->pluck('nome')->map(fn ($n) => '«' . $n . '»')->all();
                    $fermo = RegolaDelPiano::pianoFermo((string) $piano['perche'],
                        (new \App\Services\Riparto\ProspettoRegolaDelPiano())->passaggi($gr['anello']['fine'], (int) $u, $gr['gestione_id'], $piani), fn (CarbonImmutable $d) => $this->data($d));
                    $chi = sprintf('la parte di %s dal %s la regolano le parti', (string) $entrante->nome, $this->data($decorrenza));
                    $this->inizioFermo[] = ['immobile_id' => (int) $u, 'piani' => $piani,
                        'frase' => sprintf('%s generat%s da una versione precedente senza riparto registrato, e %s. Il prospetto degli oneri accessori %s lascia fuori, e %s.',
                            count($senzaRiparto) > 1 ? 'I piani ' . $this->elenco($senzaRiparto) . ' sono stati' : 'Il piano ' . $senzaRiparto[0] . ' è stato',
                            count($senzaRiparto) > 1 ? 'i' : 'o', $fermo, count($senzaRiparto) > 1 ? 'li' : 'lo', $chi),
                        'breve' => sprintf('la regola del piano non si ricalcola (%s), il prospetto degli oneri accessori %s lascia fuori, e %s', (string) $piano['perche'],
                            count($senzaRiparto) > 1 ? 'li' : 'lo', $chi)];
                    continue;
                }
                if (($piano['resto'] ?? []) === []) {
                    continue;
                }
                $esercizio = $gr['anello']['voce']['esercizio_id'] ?? null;
                $out[] = ['immobile_id' => (int) $u, 'gestione_id' => $gr['gestione_id'], 'piani' => $piani, 'esercizio_id' => $esercizio !== null ? (int) $esercizio : null,
                    'piano' => $piano, 'fine' => $gr['anello']['fine']];
            }
        }

        return $out;
    }

    /**
     * La voce dei giorni del conduttore per il registro dell'inizio (decisione 85.4) con la regola del piano: la parte del nuovo conduttore (`cifra`),
     * chi pagherebbe di meno (`pagato_da`), e le parti di tutti con il segno (`parti`).
     *
     * @param array{immobile_id: int, gestione_id: int, piani: list<int>, esercizio_id: ?int, piano: array<string, mixed>, fine: Subentro} $x
     * @return array<string, mixed>
     */
    private function giorniDelPiano(array $x, Anagrafica $entrante, CarbonImmutable $decorrenza): array
    {
        $resto = $x['piano']['resto'];
        $nomi = $x['piano']['nomi'];
        $unita = Immobile::find($x['immobile_id']);
        $ordine = array_values(array_unique([(int) $entrante->id, ...array_map('intval', (array) ($x['piano']['restano'] ?? [])), ...array_map('intval', array_keys($resto))]));

        return [
            'fine_id' => (int) $x['fine']->id, 'fine_il' => $x['fine']->decorrenza->toDateString(), 'immobile_id' => $x['immobile_id'], 'unita' => $unita === null ? '' : self::nomeDellUnita($unita),
            'gestione_id' => $x['gestione_id'], 'gestione' => (string) (DB::table('gestioni')->where('id', $x['gestione_id'])->value('nome') ?? ''), 'esercizio_id' => $x['esercizio_id'],
            'conduttore' => (string) $entrante->nome, 'conduttore_id' => (int) $entrante->id, 'dal' => $decorrenza->toDateString(), 'cifra' => (int) ($resto[(int) $entrante->id] ?? 0),
            'pagato_da' => array_values(array_map(fn ($id) => (string) ($nomi[$id] ?? '?'), array_filter($ordine, fn ($id) => (int) ($resto[$id] ?? 0) < 0))),
            'regola' => 'piano',
            'parti' => array_values(array_map(fn ($id) => ['anagrafica_id' => $id, 'nome' => (string) ($nomi[$id] ?? '?'), 'cifra' => (int) $resto[$id]], array_filter($ordine, fn ($id) => (int) ($resto[$id] ?? 0) !== 0))),
        ];
    }

    /**
     * Coda 245 (decisione 45): la fine di un conduttore senza quote del piano (entrato su un piano che non si ricalcolava più) sull'anello di una fine con la
     * regola del piano: nessuna coppia, e la regola del piano si dice come informazione, con il resto per il registro (`wallet` falso: la strada è il
     * prospetto degli oneri accessori). Le frasi e le voci, gruppo per gruppo.
     *
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function fineSenzaQuoteSullAnello(TitolaritaImmobile $uscente, array $immobileIds, CarbonImmutable $decorrenza): array
    {
        $chiPaga = new ChiPagaAlPostoDellInquilino();
        $regola = new RegolaDelPiano($chiPaga);
        $nomiUnita = Immobile::whereIn('id', $immobileIds)->get()->mapWithKeys(fn (Immobile $i) => [(int) $i->id => self::nomeDellUnita($i)])->all();
        $out = [];
        foreach ($immobileIds as $u) {
            foreach (RegolaDelPiano::gruppiDellUnita((int) $u) as $gr) {
                $piano = $regola->dopoUnaFine($gr['anello'], (int) $uscente->anagrafica_id, null, (int) $u, $gr['piani'], $gr['gestione_id'], $decorrenza,
                    app(FermataDopoScrivi::class)->righeDopoLaFine($chiPaga->righe((int) $u), (int) $u, $uscente, $decorrenza));
                // Chi esce non ha quote del piano: con le quote il conguaglio c'è (`calcolato`), e questa strada non si prende.
                if (isset($piano['ferma']) || ($piano['resto'] ?? []) === []) {
                    continue;
                }
                $gestione = (string) (DB::table('gestioni')->where('id', $gr['gestione_id'])->value('nome') ?? '?');
                $esercizio = $gr['anello']['voce']['esercizio_id'] ?? null;
                $out[] = [
                    RegolaDelPiano::frasePannelloDopo($piano, FrasiObbligati::gestione($gestione), (string) $uscente->anagrafica?->nome, count($immobileIds) > 1 ? ($nomiUnita[(int) $u] ?? null) : null),
                    RegolaDelPiano::restoPerIlRegistro($piano, $gestione, (string) ($nomiUnita[(int) $u] ?? ''), $esercizio !== null ? (int) $esercizio : null, (string) $uscente->anagrafica?->nome, $decorrenza),
                ];
            }
        }

        return $out;
    }

    /**
     * Decisione 77 (1.11.0-beta.50), nel cambio d'inquilino in due passi: chi ha pagato i giorni dopo l'uscita dell'inquilino di prima.
     * Con «Non scriverlo», o senza la scelta (una fine di prima della .50: la strada A′ del prospetto), sono nelle rate di chi è uscito, e
     * chi entra glieli rimborsa con il prospetto; con «Scrivi» li ha presi con il conguaglio chi paga al posto dell'inquilino, e chi entra
     * rimborsa lui; con il conguaglio annullato, o la rinuncia della casella di prima, le parti hanno regolato fra loro (decisioni 43 e 46);
     * con un coinquilino che restava lo decidono le parti (decisione 79). Una riga chiusa a mano, senza un passaggio, non dice niente: chi
     * paga lo decide l'amministratore, come prima.
     *
     * Fase 1-bis della .50 (R7, R8): sul piano con il riparto registrato la fonte è una sola, il prospetto degli oneri accessori, piano per
     * piano (`ProspettoOneriAccessori::chiHaPagatoDopo`): la sua catena dei conduttori fino all'ultimo, la prima fine del periodo, il piano
     * che la coppia ha preso, le righe della coppia sulla gestione e sull'unità, il cambio regolato seguito da una fine scritta (decisione
     * 83.3). Prima il pannello faceva una sua lettura, e poteva nominare una persona diversa da quella del prospetto. Il piano della 1.10,
     * che il prospetto non legge, guarda la fine sull'unità, con il piano preso e le righe della sua gestione.
     *
     * Giro stretto della .50 (G18): con il riparto, anche chi ha pagato per modo (`usciti_per_modo`) e le fini di altri che hanno scritto la
     * coppia di quei giorni (`usciti_fini`: il giorno), perché la frase segua la catena come il prospetto.
     *
     * Chiusura della .50: con il riparto, chi ha preso con la coppia tutti i giorni dopo l'uscita (`usciti_presi_da`, punto 4), anche quelli
     * prima di chi entra, e il verso della parte di chi entra per come hanno pagato (`usciti_versi`, punti 2 e 3: `scritto` e `non_scritto`,
     * dal prospetto, `ProspettoOneriAccessori::partiDopo`): 1 la rimborsa, −1 è un suo credito, 0 niente. Solo il segno, non la cifra: due
     * unità con la stessa storia (l'appartamento e il box) restano una frase sola (`partiPerUnita`). La parte nella coppia di tutta la
     * gestione resta `usciti_parte`.
     *
     * Coda 413: `usciti_regolati_da`, chi ha con il conguaglio scritto di un cambio i giorni che le parti hanno regolato alla sua uscita (`ProspettoOneriAccessori::chiHaPagatoDopo`), per la
     * frase «regolato» (`dopoLUscitaDiPrima`); vuoto se anche un solo «regolato» è dell'uscita di chi ha le righe.
     *
     * @param list<int> $anagraficaIds
     * @param array<int, \App\Support\InsiemePeriodi> $periodi i giorni delle righe di ciascuno, per il piano con il riparto
     * @param array<int, list<array{periodo: \App\Support\InsiemePeriodi, importo: int}>> $righe le righe di ciascuno, con l'importo
     * @return array{usciti_come: string, usciti_pagato_da: list<string>, usciti_presi_da: list<string>, usciti_per_modo: array<string, list<string>>, usciti_fini: list<string>, usciti_parte: int, usciti_versi: array{scritto: int, non_scritto: int}, usciti_versi_per_nome: array<string, int>, usciti_regolati_da: list<string>, usciti_non_preso: list<string>}
     */
    private function comeSonoUsciti(int $immobileId, array $anagraficaIds, string $giorno, ?int $pianoId = null, array $periodi = [], array $righe = []): array
    {
        $modi = [];
        $pagatoDa = [];
        $presi = [];
        $perModo = [];
        $fini = [];
        $parti = ['scritto' => 0.0, 'non_scritto' => 0.0];
        $versiPerNome = [];
        // Il passaggio con cui qualcuno è uscito e che non ha preso questo piano, detto con il tipo e il giorno.
        $nonPreso = [];
        // Coda 413: chi ha con il conguaglio i giorni che le parti hanno regolato all'uscita sua (`ProspettoOneriAccessori::chiHaPagatoDopo`); null se un «regolato» non lo dice.
        $regolatiDa = [];
        $piano = $pianoId !== null ? \App\Models\Gestionale\PianoRate::find($pianoId) : null;
        $prospetto = app(\App\Services\Riparto\ProspettoOneriAccessori::class);
        foreach (array_values(array_unique($anagraficaIds)) as $id) {
            if ($piano !== null && isset($periodi[$id])) {
                $esito = $prospetto->chiHaPagatoDopo($piano, $id, $immobileId, $periodi[$id], CarbonImmutable::parse($giorno));
                $uscita = $esito['come'] === 'a_mano' ? $this->uscitaCheNonHaPreso($piano, $immobileId, $id, $giorno) : null;
                if ($uscita !== null) {
                    $nonPreso[] = sprintf('%s del %s', $uscita->anagrafica_entrante_id !== null ? 'il cambio d\'inquilino' : 'la fine locazione',
                        $this->data(CarbonImmutable::parse($uscita->decorrenza->toDateString())));
                }
                $modi[] = $uscita !== null ? 'non_preso' : $esito['come'];
                if ($esito['come'] === 'regolato') {
                    $regolatiDa = $regolatiDa === null || ($esito['regolato_con_il_conguaglio'] ?? []) === [] ? null : [...$regolatiDa, ...$esito['regolato_con_il_conguaglio']];
                }
                $pagatoDa = [...$pagatoDa, ...$esito['pagato_da']];
                $presi = [...$presi, ...$esito['presi_da']];
                foreach ($esito['per_modo'] as $modo => $nomi) {
                    $perModo[$modo] = [...($perModo[$modo] ?? []), ...$nomi];
                }
                $nome = (string) Anagrafica::whereKey($id)->value('nome');
                $fini = [...$fini, ...array_column(array_filter($esito['fini_scritte'], fn (array $f) => (string) ($f['chi_esce'] ?? '') !== $nome), 'del')];
                foreach ($prospetto->partiDopo($piano, $id, $immobileId, $righe[$id] ?? [], CarbonImmutable::parse($giorno)) as $modo => $quanto) {
                    $parti[$modo] += $quanto;
                }
                // Coda 252.3: la stessa parte per pagatore, con il segno (la fonte è una, il prospetto).
                foreach ($prospetto->partiPerPagatore($piano, $id, $immobileId, $righe[$id] ?? [], CarbonImmutable::parse($giorno)) as $nomePagatore => $quanto) {
                    $versiPerNome[$nomePagatore] = ($versiPerNome[$nomePagatore] ?? 0.0) + $quanto;
                }
                continue;
            }
            $fine = Subentro::where('immobile_id', $immobileId)->where('tipo_passaggio', 'fine_locazione')->where('anagrafica_uscente_id', $id)
                ->whereDate('decorrenza', '<=', $giorno)->orderByDesc('decorrenza')->orderByDesc('id')->first();
            if ($fine === null) {
                $modi[] = 'a_mano';
                continue;
            }
            $capo = $fine->capo();
            $scelta = $capo->registro['conguaglio']['scelta'] ?? null;
            // Giro stretto della .50 (G2): chi ha preso la coppia sono le persone con una riga, a debito o a credito, tranne chi è uscito.
            $chiHaLaCoppia = DB::table('saldi')->join('anagrafiche', 'anagrafiche.id', '=', 'saldi.anagrafica_id')->where('saldi.subentro_id', $capo->id)
                ->where('saldi.immobile_id', $immobileId)->where('saldi.saldo_iniziale', '!=', 0)->where('saldi.anagrafica_id', '!=', $id)
                ->when($piano !== null, fn ($q) => $q->where('saldi.gestione_id', $piano->gestione_id))->pluck('anagrafiche.nome')->map(fn ($n) => (string) $n)->all();
            $preso = $piano === null || $piano->presoNelConguaglioDa($fine);
            $modo = match (true) {
                $capo->conguaglioAnnullato() || ($scelta === null && $capo->conguaglioRinunciato()) => 'regolato',
                $fine->anagrafica_entrante_id !== null => $preso && ($scelta === Subentro::CONGUAGLIO_SCRITTO || ($scelta === null && $chiHaLaCoppia !== [])) ? 'scritto' : 'non_scritto',
                // Coda 245 (1.11.0-beta.55): la fine con un coinquilino che resta registrata con la regola del piano.
                ChiPagaAlPostoDellInquilino::fineDelPiano($capo, $immobileId) !== null => $scelta === Subentro::CONGUAGLIO_SCRITTO ? 'piano_scritto' : 'piano_non_scritto',
                ChiPagaAlPostoDellInquilino::coinquiliniDelPassaggio($capo, $immobileId, $id, CarbonImmutable::parse($fine->decorrenza->toDateString())) !== [] => 'coinquilino',
                $scelta === Subentro::CONGUAGLIO_SCRITTO && $preso && $chiHaLaCoppia !== [] => 'scritto',
                default => 'non_scritto',
            };
            $modi[] = $modo;
            if ($modo === 'regolato') {
                $regolatiDa = null;
            }
            if ($modo === 'scritto') {
                $pagatoDa = [...$pagatoDa, ...$chiHaLaCoppia];
                $presi = [...$presi, ...$chiHaLaCoppia];
            } elseif ($modo === 'non_scritto') {
                $pagatoDa[] = (string) Anagrafica::whereKey($id)->value('nome');
            }
        }
        $modi = array_values(array_unique($modi));
        // Ultimo giro della .50 (punto 2): la parte di chi entra nella coppia di questa unità e gestione, con il segno, per il verso della frase.
        $parte = $piano === null ? 0 : (int) array_sum(array_column(array_filter($this->partiDopoScrivi,
            fn (array $x) => (int) $x['immobile_id'] === $immobileId && (int) $x['gestione_id'] === (int) $piano->gestione_id), 'cifra'));

        return ['usciti_come' => count($modi) === 1 ? $modi[0] : 'misto', 'usciti_pagato_da' => array_values(array_unique(array_filter($pagatoDa))),
            'usciti_presi_da' => array_values(array_unique(array_filter($presi))),
            'usciti_per_modo' => array_map(fn (array $n) => array_values(array_unique(array_filter($n))), $perModo), 'usciti_fini' => array_values(array_unique($fini)),
            'usciti_parte' => $parte, 'usciti_versi' => array_map(fn (float $c) => (int) round($c) <=> 0, $parti),
            'usciti_versi_per_nome' => array_filter(array_map(fn (float $c) => (int) round($c), $versiPerNome), fn (int $c) => $c !== 0),
            'usciti_regolati_da' => array_values(array_unique($regolatiDa ?? [])),
            'usciti_non_preso' => array_values(array_unique($nonPreso))];
    }

    /**
     * Il passaggio con cui la persona è uscita dall'unità e che, pur con un conguaglio, non ha preso il piano (quel giorno si ricalcolava ancora): per le
     * sue rate non c'era niente da regolare. Null se l'uscita ha preso il piano, o non c'è.
     */
    private function uscitaCheNonHaPreso(\App\Models\Gestionale\PianoRate $piano, int $immobileId, int $anagraficaId, string $giorno): ?Subentro
    {
        $uscita = Subentro::where('immobile_id', $immobileId)->where('tipo_passaggio', 'fine_locazione')->where('anagrafica_uscente_id', $anagraficaId)
            ->whereDate('decorrenza', '<=', $giorno)->orderByDesc('decorrenza')->orderByDesc('id')->first();

        return $uscita !== null && $uscita->haUnConguaglio() && ! $piano->presoNelConguaglioDa($uscita) ? $uscita : null;
    }

    /**
     * Decisione 77 (1.11.0-beta.50), con la 45: nel rientro dopo una fine «Scrivi» (il rinnovo con la stessa persona) la parte a carico
     * dell'inquilino dal giorno dell'inizio è nelle quote di chi entra, ma i giorni dopo la sua uscita li ha presi con la coppia chi pagava
     * al posto suo: «è già nelle rate di …» sarebbe falso. Chi li ha presi e con quale fine, per la frase del piano fermo.
     *
     * @return array{propri_scritto?: array{pagato_da: list<string>, fine_il: string, cifra: int}}
     */
    private function rientroSullUnita(int $immobileId, int $gestioneId): array
    {
        $voci = array_values(array_filter($this->rientroDopoScrivi, fn (array $f) => (int) $f['immobile_id'] === $immobileId && (int) $f['gestione_id'] === $gestioneId));

        return $voci === [] ? [] : ['propri_scritto' => ['pagato_da' => array_values(array_unique(array_merge(...array_column($voci, 'pagato_da')))), 'fine_il' => (string) $voci[0]['fine_il'],
            'cifra' => (int) array_sum(array_column($voci, 'cifra'))]];
    }

    /**
     * Coda 364 (1.11.0-beta.55): il rientro di chi era uscito con un cambio d'inquilino con il conguaglio scritto. I giorni dopo la sua uscita li ha presi con il
     * conguaglio chi è entrato con il cambio, e le sue righe sono ancora nel piano: «è già nelle rate di …» sarebbe falso, come nel rientro dopo una fine
     * «Scrivi» (decisione 77). Chi li ha presi e il giorno del cambio dalla catena del prospetto (`ProspettoOneriAccessori::chiHaPagatoDopo`), e il verso
     * della parte di chi rientra (`partiDopo`): il prospetto gliela fa rimborsare a chi l'ha presa.
     *
     * @param list<array{periodo: \App\Support\InsiemePeriodi, importo: int}> $righe le righe di chi rientra, con l'importo
     * Con due cambi in fila (Ines → Sara, poi Sara → Pia) i giorni del rientro li ha presi Pia, con il cambio di Sara: la frase dice quel cambio (`chi_esce`).
     *
     * Coda 377: anche dopo la catena della decisione 83.3 (il cambio regolato fra le parti, poi la fine «Scrivi» di chi era entrato): i giorni del rientro li ha presi con la coppia
     * di quella fine chi paga al posto dell'inquilino (`fini_scritte`), e chi rientra glieli rimborsa con il prospetto, come dopo una sua fine «Scrivi» (decisione 45, nota del 12/10).
     * Prima la frase guardava solo i cambi con il conguaglio scritto, e diceva «è già nelle rate di …».
     *
     * @return array{propri_scritto?: array{pagato_da: list<string>, fine_il: string, chi_esce: string, cifra: int}}
     */
    private function rientroDopoUnCambio(int $immobileId, int $anagraficaId, string $giorno, int $pianoId, \App\Support\InsiemePeriodi $periodo, array $righe): array
    {
        $piano = \App\Models\Gestionale\PianoRate::findOrFail($pianoId);
        $prospetto = app(\App\Services\Riparto\ProspettoOneriAccessori::class);
        $esito = $prospetto->chiHaPagatoDopo($piano, $anagraficaId, $immobileId, $periodo, CarbonImmutable::parse($giorno));
        $da = $esito['cambi_scritti'][0] ?? $esito['fini_scritte'][0] ?? null;
        if ($da === null || ($esito['per_modo']['scritto'] ?? []) === []) {
            return [];
        }

        return ['propri_scritto' => ['pagato_da' => $esito['per_modo']['scritto'], 'fine_il' => (string) $da['del']] + (($da['chi_esce'] ?? null) !== null ? ['chi_esce' => (string) $da['chi_esce']] : [])
            + ['cifra' => (int) round($prospetto->partiDopo($piano, $anagraficaId, $immobileId, $righe, CarbonImmutable::parse($giorno))['scritto'])]];
    }

    /**
     * Decisione 77: «la parte … l'ha presa Ugo con il conguaglio scritto alla fine locazione di Ines del …, e Ines gliela rimborsa …». Giro
     * stretto della .50 (G1): quando nei giorni di chi rientra l'entrata supera la spesa la parte è un credito, ed è chi l'ha presa che la
     * restituisce.
     */
    private function presaConLaFine(array $p, string $dalAl, string $chi, bool $conIlProspetto): string
    {
        // Coda 364: dopo due cambi in fila la fine che ha dato quei giorni a chi li ha presi è di chi è uscito con il secondo (`rientroDopoUnCambio`).
        $diChi = (string) ($p['propri_scritto']['chi_esce'] ?? $chi);
        $piu = count($p['propri_scritto']['pagato_da']) > 1;
        $chiLHaPresa = $this->elenco($p['propri_scritto']['pagato_da']) ?: 'chi pagava al posto dell\'inquilino';
        $fine = $this->data(CarbonImmutable::parse($p['propri_scritto']['fine_il']));

        return (int) ($p['propri_scritto']['cifra'] ?? 0) < 0
            ? sprintf('la parte a carico dell\'inquilino %s %s %s con il conguaglio scritto alla fine locazione di %s del %s, e in quei giorni l\'entrata supera la spesa: %s %s la differenza %s',
                $dalAl, $piu ? 'l\'hanno presa' : 'l\'ha presa', $chiLHaPresa, $diChi, $fine, $chiLHaPresa, $piu ? 'restituiscono' : 'restituisce', $this->frasiObbligati->a($chi))
            : sprintf('la parte a carico dell\'inquilino %s %s %s con il conguaglio scritto alla fine locazione di %s del %s, e %s %s rimborsa %s',
                $dalAl, $piu ? 'l\'hanno presa' : 'l\'ha presa', $chiLHaPresa, $diChi, $fine, $chi, $piu ? 'la' : 'gliela', $conIlProspetto ? 'con il prospetto degli oneri accessori' : 'fra le parti');
    }

    /**
     * DL3, decisione 77: la parte dei giorni dopo l'uscita dell'inquilino di prima, nel cambio d'inquilino in due passi, dopo «resta nelle
     * rate di …». Senza il prospetto (il piano della 1.10, che il prospetto lascia fuori) il rimborso si regola fra le parti.
     *
     * Chiusura della .50: ogni parte con il suo verso. Con «Non scriverlo» (la strada A′) la parte di chi entra può essere un suo credito, se
     * nei suoi giorni un'entrata supera la spesa: chi l'ha nelle rate gli restituisce la differenza (punto 2, `usciti_versi`). Nel ramo
     * «misto» la parte presa con la coppia e quella rimasta a chi è uscito hanno ciascuna il suo verso (punto 3, `mistoConIlVerso`). E «i
     * giorni dopo la sua uscita li hanno presi con il conguaglio …» nomina tutti quelli che li hanno presi, mentre chi entra rimborsa solo chi
     * ha pagato i suoi giorni (punto 4, `usciti_presi_da`).
     */
    private function dopoLUscitaDiPrima(array $p, string $chi, bool $conIlProspetto, bool $versoNoto = true): string
    {
        $usciti = $this->elenco($p['usciti']);
        $uscita = count($p['usciti']) === 1 ? 'la sua uscita' : 'la loro uscita';
        $prospetto = $conIlProspetto ? ', con il prospetto degli oneri accessori' : ', fra le parti';
        $pagatoDa = $this->elenco($p['usciti_pagato_da'] ?? []);
        // Chiusura della .50 (punto 4): chi ha preso con la coppia i giorni dopo l'uscita, tutti, anche quelli prima del giorno dell'inizio.
        $presiDa = ($p['usciti_presi_da'] ?? []) ?: ($p['usciti_pagato_da'] ?? []);
        $presi = $this->elenco($presiDa);
        $liHaPresi = count($presiDa) > 1 ? 'li hanno presi' : 'li ha presi';

        $perModo = $p['usciti_per_modo'] ?? [];
        $fini = $p['usciti_fini'] ?? [];
        // Coda 364 (1.11.0-beta.55): dopo un cambio d'inquilino con il conguaglio scritto la coppia non è di una fine «Scrivi», e `usciti_parte` non c'è: il verso
        // è quello del prospetto (`usciti_versi`), che fa restituire la differenza a chi entra quando nei suoi giorni l'entrata supera la spesa.
        $credito = (int) ($p['usciti_parte'] ?? 0) !== 0 ? (int) $p['usciti_parte'] < 0 : (int) ($p['usciti_versi']['scritto'] ?? 0) < 0;
        $piu = count($p['usciti_pagato_da'] ?? []) > 1;
        // Chiusura della .50 (punto 2): con «Non scriverlo» la parte rimasta nelle rate di chi è uscito, con il suo segno, dal prospetto.
        $nonScrittoACredito = (int) ($p['usciti_versi']['non_scritto'] ?? 0) < 0;
        $unaUscitaInDueModi = count($p['usciti']) === 1 && ($perModo['scritto'] ?? []) !== [] && ($perModo['non_scritto'] ?? []) !== []
            && array_diff(array_keys($perModo), ['scritto', 'non_scritto']) === [];

        // Coda 252.5 (1.11.0-beta.51): un piano della 1.10, senza il riparto registrato, con un capitolo di entrata: il dato del verso non c'è
        // (né nel riparto né nei periodi della coppia), e il programma non lo indovina. La parte si regola fra le parti, nel verso delle voci.
        if (! $versoNoto && in_array($p['usciti_come'] ?? 'a_mano', ['scritto', 'non_scritto', 'misto'], true)) {
            return sprintf('i giorni dopo %s si regolano fra le parti, nel verso delle voci: il piano è di una versione precedente, senza riparto registrato, e non dice se in quei giorni le entrate superano le spese', $uscita);
        }
        // Coda 252.3: pagatori di segno diverso (Ugo ha una spesa da rimborsare, Elsa un'entrata che supera la spesa): ognuno con il suo verso.
        $perPagatore = $this->versoPerPagatore($p, $chi);

        return match ($p['usciti_come'] ?? 'a_mano') {
            // Fase 1-bis della .50 (R8): a chi li ha pagati, come il prospetto, che può essere l'ultimo della catena e non chi ha le righe.
            'non_scritto' => $nonScrittoACredito
                ? sprintf('in quei giorni l\'entrata supera la spesa, e %s%s', $this->restituisceLaDifferenza($pagatoDa !== '' ? $pagatoDa : $usciti,
                    count(($p['usciti_pagato_da'] ?? []) ?: $p['usciti']) > 1, $chi), $prospetto)
                : sprintf('i giorni dopo %s li rimborsa %s %s%s', $uscita, $chi, $this->frasiObbligati->a($pagatoDa !== '' ? $pagatoDa : $usciti), $prospetto),
            // Giro stretto della .50 (G18): la coppia l'ha scritta una fine venuta dopo (la decisione 83.3, dopo un cambio regolato fra le parti),
            // non l'uscita di chi ha le rate: la frase dice quella fine, come la stampa.
            // Ultimo giro della .50 (punto 2): con la parte di chi entra a credito (un'entrata che nei suoi giorni supera la spesa) è chi ha preso
            // la coppia che gli restituisce la differenza, come nel rientro (`presaConLaFine`).
            'scritto' => match (true) {
                $perPagatore !== null => sprintf('i giorni dopo %s %s con il conguaglio %s; %s%s', $uscita, $liHaPresi, $presi !== '' ? $presi : $pagatoDa, $perPagatore, $prospetto),
                $credito && $pagatoDa !== '' && count($fini) === 1 => sprintf('quei giorni li ha presi %s con il conguaglio della fine locazione del %s; in quei giorni l\'entrata supera la spesa, e %s%s',
                    $pagatoDa, $this->data(CarbonImmutable::parse($fini[0])), $this->restituisceLaDifferenza($pagatoDa, $piu, $chi), $prospetto),
                $credito && $pagatoDa !== '' => sprintf('i giorni dopo %s %s con il conguaglio %s; dal giorno dell\'inizio l\'entrata supera la spesa, e %s%s',
                    $uscita, $liHaPresi, $presi, $this->restituisceLaDifferenza($pagatoDa, $piu, $chi), $prospetto),
                $credito => sprintf('i giorni dopo %s li ha presi con il conguaglio chi paga al posto dell\'inquilino; dal giorno dell\'inizio l\'entrata supera la spesa, e la differenza la riceve %s%s',
                    $uscita, $chi, $prospetto),
                $pagatoDa !== '' && count($fini) === 1 => sprintf('quei giorni li ha presi %s con il conguaglio della fine locazione del %s, e li rimborsa %s %s%s', $pagatoDa,
                    $this->data(CarbonImmutable::parse($fini[0])), $chi, $this->frasiObbligati->a($pagatoDa), $prospetto),
                // Chiusura della .50 (punto 4): una coppia presa da più persone in giorni diversi (Ugo fino al 31/8, Elsa dal 1/9), e i giorni di
                // chi entra pagati solo da una parte di loro.
                $pagatoDa !== '' && $presi !== $pagatoDa => sprintf('i giorni dopo %s %s con il conguaglio %s, e quelli dal giorno dell\'inizio li rimborsa %s %s%s',
                    $uscita, $liHaPresi, $presi, $chi, $this->frasiObbligati->a($pagatoDa), $prospetto),
                $pagatoDa !== '' => sprintf('i giorni dopo %s %s con il conguaglio %s, e li rimborsa %s %s%s', $uscita, $liHaPresi, $pagatoDa, $chi, $this->frasiObbligati->a($pagatoDa), $prospetto),
                default => sprintf('i giorni dopo %s li ha presi con il conguaglio chi paga al posto dell\'inquilino, e %s glieli rimborsa%s', $uscita, $chi, $prospetto),
            },
            // Coda 413: se quei giorni li ha con il conguaglio scritto di un cambio chi è entrato (Sara, dopo Ines → Sara «Scrivi»), le parti hanno regolato la sua uscita, non quella di chi
            // ha le righe: la frase dice chi ha i giorni e di chi è l'uscita regolata. Prima diceva «dopo la sua uscita» di chi ha le righe, il cui conguaglio è scritto.
            // Se chi li ha presi è la stessa persona che ha le righe (Ines che rientra con il conguaglio e poi esce con l'accordo), nominarla due volte non dice altro: resta la frase di prima.
            'regolato' => array_diff($p['usciti_regolati_da'] ?? [], $p['usciti']) !== []
                ? sprintf('quei giorni %s con il conguaglio %s, e il conguaglio dei giorni dopo %s le parti lo hanno regolato fra loro',
                    count($p['usciti_regolati_da']) > 1 ? 'li hanno presi' : 'li ha presi', $this->elenco($p['usciti_regolati_da']),
                    count($p['usciti_regolati_da']) > 1 ? 'la loro uscita' : 'l\'uscita di ' . $p['usciti_regolati_da'][0])
                : sprintf('il conguaglio dei giorni dopo %s le parti lo hanno regolato fra loro', $uscita),
            'coinquilino' => sprintf('chi paga i giorni dopo %s lo decidono le parti', $uscita),
            // Il passaggio d'uscita non ha preso il piano: le sue quote restano a chi le ha, e non c'è un conguaglio di quel piano da ricostruire.
            'non_preso' => sprintf('%s %s preso questo piano', $this->elenco($p['usciti_non_preso']), count($p['usciti_non_preso']) === 1 ? 'non ha' : 'non hanno'),
            // Coda 245 (1.11.0-beta.55): la fine con il coinquilino che resta ha diviso quella parte con la regola del piano.
            'piano_scritto' => sprintf('la parte dopo %s l\'ha divisa con la regola del piano il conguaglio della fine locazione, fra chi era conduttore nell\'anno, e %s la rimborsa a chi l\'ha pagata%s', $uscita, $chi, $prospetto),
            'piano_non_scritto' => sprintf('alla fine locazione la parte dopo %s si divideva con la regola del piano, e il conguaglio non è stato scritto: chi l\'ha pagata e chi la rimborsa lo regolano le parti', $uscita),
            // G18: con un'uscita sola i modi sono della stessa fine (con «Scrivi», i giorni che nessuno copriva sono rimasti a chi è uscito):
            // la frase nomina chi li ha pagati, come il prospetto. Con più uscite vale la scelta della fine di ciascuno.
            'misto' => match (true) {
                $unaUscitaInDueModi => $this->mistoConIlVerso($p, $chi, $uscita, $prospetto),
                count($p['usciti']) === 1 && $conIlProspetto => sprintf('per i giorni dopo %s il prospetto degli oneri accessori dice chi rimborsa chi', $uscita),
                default => sprintf('per i giorni dopo %s vale la scelta sul conguaglio della fine di ciascuno%s', $uscita, $conIlProspetto ? ', e il prospetto degli oneri accessori dice chi rimborsa chi' : ''),
            },
            default => sprintf('chi paga i giorni dopo %s lo decide l\'amministratore', $uscita),
        };
    }

    /**
     * Coda 252.3: i versi per pagatore, quando non sono tutti uguali. «Luca rimborsa € 87,36 a Elsa, mentre Ugo gli restituisce € 3,49»: chi ha
     * pagato una spesa si rimborsa, chi ha avuto un'entrata che supera la spesa in quei giorni restituisce la differenza. Con i versi tutti
     * uguali (la frase di sempre) o senza il dato, null.
     *
     * @param array<string, mixed> $p
     */
    private function versoPerPagatore(array $p, string $chi): ?string
    {
        $versi = array_filter((array) ($p['usciti_versi_per_nome'] ?? []), fn ($c) => (int) $c !== 0);
        $rimborsati = array_filter($versi, fn ($c) => (int) $c > 0);
        $restituiscono = array_filter($versi, fn ($c) => (int) $c < 0);
        if ($rimborsati === [] || $restituiscono === []) {
            return null;
        }
        $rimborsa = $this->elenco(array_map(fn (string $nome, int $c) => sprintf('%s %s', MoneyHelper::format($c), $this->frasiObbligati->a($nome)), array_keys($rimborsati), array_values($rimborsati)));
        $restituisce = $this->elenco(array_map(fn (string $nome, int $c) => sprintf('%s gli %s %s', $nome, 'restituisce', MoneyHelper::format(-$c)), array_keys($restituiscono), array_values($restituiscono)));

        return sprintf('%s rimborsa %s, mentre %s', $chi, $rimborsa, $restituisce);
    }

    /**
     * G18, il ramo «misto» con un'uscita sola: dei giorni dopo l'uscita, quelli presi con la coppia da chi stava al posto dell'inquilino e
     * quelli in cui nessuno ci stava, rimasti nelle rate di chi è uscito. Chiusura della .50 (punto 3): ogni parte con il suo verso
     * (`usciti_versi`, dal prospetto). A debito chi entra la rimborsa; a credito (un'entrata che in quei giorni supera la spesa) chi l'ha
     * pagata gli restituisce la differenza. Con le due parti a debito la frase è quella di prima.
     */
    private function mistoConIlVerso(array $p, string $chi, string $uscita, string $prospetto): string
    {
        $conLaCoppia = $p['usciti_per_modo']['scritto'];
        $rimasti = $p['usciti_per_modo']['non_scritto'];
        $a = $this->elenco($conLaCoppia);
        $b = $this->elenco($rimasti);
        $presaACredito = (int) ($p['usciti_versi']['scritto'] ?? 0) < 0;
        $rimastaACredito = (int) ($p['usciti_versi']['non_scritto'] ?? 0) < 0;
        if (! $presaACredito && ! $rimastaACredito) {
            return sprintf('i giorni dopo %s li rimborsa %s %s, che li %s con il conguaglio, e %s per quelli in cui nessuno stava al posto dell\'inquilino%s',
                $uscita, $chi, $this->frasiObbligati->a($a), count($conLaCoppia) > 1 ? 'hanno presi' : 'ha presi', $this->frasiObbligati->a($b), $prospetto);
        }
        $presi = count($conLaCoppia) > 1 ? 'hanno preso' : 'ha preso';

        return sprintf('dei giorni dopo %s, %s; %s%s', $uscita,
            $presaACredito
                ? sprintf('in quelli che %s %s con il conguaglio l\'entrata supera la spesa, e %s', $a, $presi, $this->restituisceLaDifferenza($a, count($conLaCoppia) > 1, $chi))
                : sprintf('quelli che %s %s con il conguaglio li rimborsa %s %s', $a, $presi, $chi, $this->frasiObbligati->a($a)),
            $rimastaACredito
                ? sprintf('in quelli in cui nessuno stava al posto dell\'inquilino l\'entrata supera la spesa, e %s', $this->restituisceLaDifferenza($b, count($rimasti) > 1, $chi))
                : sprintf('quelli in cui nessuno stava al posto dell\'inquilino li rimborsa %s %s', $chi, $this->frasiObbligati->a($b)),
            $prospetto);
    }

    /** «Ugo restituisce la differenza a Luca»: il verso di una parte a credito di chi entra. */
    private function restituisceLaDifferenza(string $chiHaPagato, bool $piu, string $chi): string
    {
        return sprintf('%s %s la differenza %s', $chiHaPagato, $piu ? 'restituiscono' : 'restituisce', $this->frasiObbligati->a($chi));
    }

    /**
     * R10 della Fase 1-bis della .50: nel cambio d'inquilino con «Non scriverlo» chi entra rimborsa i giorni dopo l'uscita con il prospetto
     * degli oneri accessori; ma un piano della 1.10, senza riparto registrato, il prospetto lo lascia fuori dopo un passaggio con chi entra
     * (le persone del riparto ricostruito non sono quelle delle rate): per quel piano il rimborso si regola fra le parti, e si dice.
     */
    private function rimborsoSenzaScrivere(array $conguaglio, string $uscente, string $entrante): string
    {
        $piani = collect($conguaglio['quote'] ?? [])->filter(fn ($q) => (int) ($q['entrante'] ?? 0) !== 0)->pluck('piano', 'piano_rate_id')->all();
        $senzaRiparto = self::pianiSenzaRiparto($conguaglio);
        $nomi = implode('», «', $senzaRiparto);
        $uno = count($senzaRiparto) === 1;
        // Coda 252.4: la parte di chi entra è un credito (un'entrata che nei suoi giorni supera la spesa): è chi ha le rate, chi esce, a restituire
        // la differenza a chi entra, non chi entra a rimborsare.
        $credito = (int) ($conguaglio['totale_entrante'] ?? 0) < 0;
        $rimborso = $credito ? sprintf('%s restituisce %s la differenza', $uscente, $this->frasiObbligati->a($entrante)) : sprintf('%s glieli rimborsa', $entrante);
        $fraLeParti = $credito ? sprintf('la restituzione della differenza di %s %s', $uscente, $this->frasiObbligati->a($entrante)) : sprintf('il rimborso di %s %s', $entrante, $this->frasiObbligati->a($uscente));
        // Coda 245 (decisione 115.1): il prospetto lascia fuori un piano della 1.10 unità per unità. Sull'anello di una fine con la regola del piano lo legge per
        // l'appartamento e, con il box spuntato, lo lascia fuori per il box: allora si dice per quale unità.
        $dove = self::pianiSenzaRipartoDove($conguaglio);
        $unitaDelPiano = collect($conguaglio['quote'] ?? [])->filter(fn ($q) => (int) ($q['entrante'] ?? 0) !== 0)->groupBy(fn ($q) => (string) $q['piano'])
            ->map(fn ($g) => $g->pluck('immobile_id')->unique()->count());
        $soloInParte = collect($dove)->groupBy('piano')->contains(fn ($g, $piano) => $g->count() < (int) ($unitaDelPiano[$piano] ?? 0));

        return match (true) {
            $senzaRiparto === [] => sprintf('e %s con il prospetto degli oneri accessori.', $rimborso),
            $soloInParte => sprintf('e %s con il prospetto degli oneri accessori; %s: lì %s si regola fra le parti.', $rimborso,
                collect($dove)->groupBy('unita')->map(fn ($g, $unita) => sprintf('per «%s» il prospetto lascia fuori %s «%s», generat%s da una versione precedente senza riparto registrato', $unita,
                    $g->count() === 1 ? 'il piano' : 'i piani', $g->pluck('piano')->join('», «'), $g->count() === 1 ? 'o' : 'i'))->values()->join('; '), $fraLeParti),
            count($senzaRiparto) === count($piani) => sprintf('e %s si regola fra le parti: %s «%s» %s generat%s da una versione precedente, senza riparto registrato, e dopo questo passaggio il prospetto degli oneri accessori %s lascia fuori.',
                $fraLeParti, $uno ? 'il piano' : 'i piani', $nomi, $uno ? 'è stato' : 'sono stati', $uno ? 'o' : 'i', $uno ? 'lo' : 'li'),
            default => sprintf('e %s con il prospetto degli oneri accessori; per %s «%s», generat%s da una versione precedente senza riparto registrato, che il prospetto lascia fuori dopo questo passaggio, %s si regola fra le parti.',
                $rimborso, $uno ? 'il piano' : 'i piani', $nomi, $uno ? 'o' : 'i', $credito ? 'la restituzione' : 'il rimborso'),
        };
    }

    /**
     * Coda 1248: due date che si possono scrivere e che di solito sono un errore di battitura. Non fermano: un atto si registra anche prima del giorno in cui
     * vale, e la copia può essere arrivata prima del giorno da cui il passaggio decorre. Si confronta la data dell'atto, non il giorno in cui vale nei conti
     * (decisione 1113). L'inizio e la fine di una locazione si registrano di solito in anticipo, e il decesso futuro è già rifiutato: niente avviso.
     *
     * @param array<string, mixed> $dati
     * @return list<string>
     */
    private static function avvisiSulleDate(string $tipo, array $dati, CarbonImmutable $decorrenza): array
    {
        $atto = ($dati['data_atto'] ?? null) instanceof CarbonImmutable ? $dati['data_atto'] : $decorrenza;
        $avvisi = [];
        if (in_array($tipo, ['vendita', 'usufrutto'], true) && $atto->toDateString() > \App\Helpers\DateHelper::oggiUtente()) {
            $avvisi[] = sprintf('La data dell\'atto, %s, deve ancora arrivare: fino al giorno prima restano i titolari di oggi.', $atto->locale('it')->translatedFormat('j F Y'));
        }
        $copia = ($dati['copia_autentica'] ?? false) ? ($dati['copia_autentica_il'] ?? null) : null;
        if ($tipo === 'vendita' && $copia instanceof CarbonImmutable && $copia->toDateString() < $atto->toDateString()) {
            $avvisi[] = sprintf('La copia autentica risulta ricevuta %s, prima dell\'atto %s: se è un errore, correggi una delle due date.', \App\Helpers\DateHelper::giornoDetto($copia), \App\Helpers\DateHelper::giornoDetto($atto, 'del'));
        }

        return $avvisi;
    }

    /**
     * Coda 245 (decisione 115.1): un piano generato dalla 1.10 (senza riparto registrato) sull'anello di una fine con la regola del piano, che oggi il prospetto degli oneri accessori legge, smette di
     * leggersi quando un inquilino dell'unità prende anche un altro ruolo (`RegolaDelPiano::anelli`). La vendita a chi è già inquilino lo fa: lo dice il cancello, con il perché e le cifre della fine, e se
     * la fine non ha scritto il conguaglio anche ciò che le parti si regolano fra loro (lo storico di quella fine lo dice già). Solo la vendita: la successione e l'usufrutto hanno lo stesso effetto e
     * non lo dicono ancora.
     *
     * @return list<string>
     */
    private function avvisiDelPianoCheSiFerma(string $tipo, ?Anagrafica $entrante, Condominio $condominio, array $immobileIds, CarbonImmutable $decorrenza): array
    {
        if ($tipo !== 'vendita' || $entrante === null) {
            return [];
        }
        $avvisi = [];
        foreach ($immobileIds as $immobileId) {
            $righe = (new ChiPagaAlPostoDellInquilino())->righe($immobileId);
            $inquilini = $righe->where('tipologia', 'inquilino')->pluck('anagrafica_id')->map(fn ($id) => (int) $id)->unique()->all();
            // Chi compra è già inquilino dell'unità, e nessun inquilino ha già un altro ruolo (allora il prospetto lascia già fuori il piano, e la vendita non cambia niente).
            if (! in_array((int) $entrante->id, $inquilini, true) || $righe->contains(fn ($r) => in_array((int) $r->anagrafica_id, $inquilini, true) && $r->tipologia !== 'inquilino')) {
                continue;
            }
            $perFine = [];
            foreach (\App\Models\Gestionale\PianoRate::whereIn('id', $this->pianiConLInquilino($condominio, [$immobileId], $decorrenza))->orderBy('id')->get() as $piano) {
                $anello = DB::table('righe_riparto')->where('piano_rate_id', $piano->id)->exists() ? null : RegolaDelPiano::sullAnello($immobileId, (int) $piano->gestione_id, [(int) $piano->id]);
                if ($anello !== null) {
                    $perFine[(int) $anello['fine']->id] = ['anello' => $anello, 'piani' => [...($perFine[(int) $anello['fine']->id]['piani'] ?? []), (string) $piano->nome]];
                }
            }
            foreach ($perFine as ['anello' => $anello, 'piani' => $piani]) {
                $uno = count($piani) === 1;
                $lasciato = $anello['fine']->lasciatoFraLeParti();
                $avvisi[] = sprintf('Dopo questo passaggio il prospetto degli oneri accessori lascia fuori %s «%s»: %s generat%s da una versione precedente senza riparto registrato, e su %s %s avrà anche un altro ruolo, quindi la parte dell\'inquilino non si separa dalle sue altre quote e la regola del piano non si ricalcola. Con la fine della locazione del %s la regola del piano dava %s.%s',
                    $uno ? 'il piano' : 'i piani', implode('» e «', $piani), $uno ? 'è stato' : 'sono stati', $uno ? 'o' : 'i', self::nomeDellUnita(Immobile::findOrFail($immobileId)), $entrante->nome,
                    $this->data(CarbonImmutable::parse($anello['fine']->decorrenza->toDateString())), RegolaDelPiano::partiDellaFine($anello['voce']),
                    $lasciato === null ? '' : ' La fine non ha scritto il conguaglio: ' . lcfirst($lasciato));
            }
        }

        return $avvisi;
    }

    /**
     * Coda 245: la frase dei giorni del cambio d'inquilino che ha la regola del piano in alcune unità e i giorni nelle altre (il box spuntato): le sole unità dei giorni, con la loro
     * cifra e il loro rimborso (`rimborsoSenzaScrivere`, calcolato sulle sole quote di quelle unità: dove il prospetto lascia fuori un piano della 1.10, lì si regola fra le parti).
     *
     * @param list<array<string, mixed>> $deiGiorni le coppie senza la regola del piano
     */
    private function fraseDeiGiorniDelCambio(array $conguaglio, array $deiGiorni, string $uscente, string $entrante): string
    {
        $unita = array_values(array_unique(array_map(fn (array $c) => (int) $c['immobile_id'], $deiGiorni)));
        $dellUnita = fn (array $x) => in_array((int) ($x['immobile_id'] ?? 0), $unita, true);
        $solo = array_replace($conguaglio, [
            'quote' => array_values(array_filter($conguaglio['quote'] ?? [], $dellUnita)),
            'totale_entrante' => (int) array_sum(array_column($deiGiorni, 'importo')),
        ]);
        $nomi = Immobile::whereIn('id', $unita)->get()->map(fn (Immobile $i) => '«' . self::nomeDellUnita($i) . '»')->all();

        // Come nella frase del cambio di sotto (Coda 252.4): un'entrata che nei giorni di chi entra supera la spesa è un credito.
        $credito = (int) $solo['totale_entrante'] < 0;

        return sprintf('Per %s le righe del conguaglio, se lo scrivi, entrano nei saldi e sommano a zero, con la quota divisa in proporzione ai giorni: %s dei giorni dopo l\'uscita %s %s. Se non lo scrivi, nei saldi non si scrive niente: i giorni dopo l\'uscita restano nelle rate di %s, %s',
            $this->elenco($nomi), ($credito ? 'un credito di ' : '') . MoneyHelper::format(abs((int) $solo['totale_entrante'])), $credito ? 'passa' : 'passano', $this->frasiObbligati->a($entrante), $uscente,
            $this->rimborsoSenzaScrivere($solo, $uscente, $entrante));
    }

    /**
     * Giro stretto della .50 (G5): il cambio d'inquilino che ha fatto entrare chi esce, se le parti lo hanno regolato fra loro (la casella di
     * prima della .50, o il conguaglio scritto e poi annullato: decisioni 43 e 46). Dopo un cambio così, senza una fine «Scrivi» di chi era
     * entrato, il prospetto degli oneri accessori resta alla lettura della 43 e della 46 (decisione 83.3): la parte dell'inquilino è tutta
     * nelle rate di chi era uscito con quel cambio, e il prospetto non va oltre.
     */
    private function cambioRegolatoDiChiEsce(array $dati): ?Subentro
    {
        $riga = $dati['riga_uscente'] ?? null;
        if (! $riga instanceof TitolaritaImmobile) {
            return null;
        }
        $cambio = Subentro::where('tipo_passaggio', 'fine_locazione')->where('riga_entrante_id', (int) $riga->id)->whereNotNull('anagrafica_entrante_id')
            ->orderByDesc('id')->first()?->capo();

        return $cambio !== null && ! $cambio->conguaglioNonScritto() && ($cambio->conguaglioAnnullato() || $cambio->conguaglioRinunciato()) ? $cambio : null;
    }

    /**
     * G5: i piani delle coppie con le quote di chi era uscito prima (`ereditata_da`), per nome, senza quelli della 1.10 (`pianiSenzaRiparto`,
     * che il prospetto lascia fuori comunque). Dopo un cambio regolato fra le parti il prospetto non fa rimborsare nessuno per i giorni di quell'accordo.
     *
     * @return list<string>
     */
    private static function pianiDopoUnRegolato(array $conguaglio): array
    {
        $piani = collect($conguaglio['quote'] ?? [])->filter(fn ($q) => (int) ($q['entrante'] ?? 0) !== 0 && ! empty($q['ereditata_da']))
            ->pluck('piano')->map(fn ($p) => (string) $p)->unique()->values()->all();

        return array_values(array_diff($piani, self::pianiSenzaRiparto($conguaglio)));
    }

    /**
     * G5: la coda della voce «Non scriverlo» dopo un cambio regolato fra le parti. Il rimborso di chi entra a chi esce non lo fa il
     * prospetto: si regola fra le parti, come l'accordo di prima. Con altri piani accanto, per quelli vale `rimborsoSenzaScrivere`.
     *
     * @param list<string> $regolati
     */
    private function rimborsoDopoUnRegolato(array $conguaglio, string $uscente, string $entrante, array $regolati, Subentro $cambio): string
    {
        $tutti = collect($conguaglio['quote'] ?? [])->filter(fn ($q) => (int) ($q['entrante'] ?? 0) !== 0)->pluck('piano')->unique()->count();
        $accordo = sprintf('il conguaglio del cambio d\'inquilino del %s %s e %s lo hanno regolato fra loro, e per i giorni di quell\'accordo il prospetto degli oneri accessori non fa rimborsare nessuno',
            $this->data(CarbonImmutable::parse($cambio->decorrenza->toDateString())), (string) ($cambio->registro['nomi']['uscente'] ?? $cambio->uscente?->nome ?? 'chi era uscito'), $uscente);
        $uno = count($regolati) === 1;

        return count($regolati) === $tutti
            ? sprintf('e %s si regola fra le parti: %s.', (int) ($conguaglio['totale_entrante'] ?? 0) < 0
                ? sprintf('la restituzione della differenza di %s %s', $uscente, $this->frasiObbligati->a($entrante))
                : sprintf('il rimborso di %s %s', $entrante, $this->frasiObbligati->a($uscente)), $accordo)
            : rtrim($this->rimborsoSenzaScrivere($conguaglio, $uscente, $entrante), '.') . sprintf('; per %s «%s» il rimborso si regola fra le parti: %s.',
                $uno ? 'il piano' : 'i piani', implode('», «', $regolati), $accordo);
    }

    /**
     * R10: i piani delle coppie senza riparto registrato (la 1.10), per nome: dopo un passaggio con chi entra il prospetto degli oneri
     * accessori li lascia fuori, salvo sull'anello di una fine con la regola del piano (decisione 115.1).
     *
     * @return list<string>
     */
    private static function pianiSenzaRiparto(array $conguaglio): array
    {
        return array_values(array_unique(array_column(self::pianiSenzaRipartoDove($conguaglio), 'piano')));
    }

    /**
     * Gli stessi piani di `pianiSenzaRiparto`, unità per unità: il piano e l'unità delle coppie che il prospetto lascia fuori.
     *
     * @return list<array{piano: string, unita: string}>
     */
    private static function pianiSenzaRipartoDove(array $conguaglio): array
    {
        // Coda 245 (decisione 115.1): sull'anello di una fine con la regola del piano (il gruppo con la regola del piano di quell'unità) il prospetto legge anche il
        // piano senza riparto registrato, con l'anello delle quote pure: lì il cambio non lo lascia fuori.
        $delPiano = [];
        foreach ($conguaglio['per_gestione'] ?? [] as $g) {
            foreach (($g['regola'] ?? null) === 'piano' ? (array) ($g['piano']['voci'] ?? []) : [] as $v) {
                $delPiano[(int) ($g['immobile_id'] ?? 0) . '|' . (int) ($v['piano_rate_id'] ?? 0)] = true;
            }
        }
        $fuori = collect($conguaglio['quote'] ?? [])->filter(fn ($q) => (int) ($q['entrante'] ?? 0) !== 0 && ! isset($delPiano[(int) ($q['immobile_id'] ?? 0) . '|' . (int) ($q['piano_rate_id'] ?? 0)]))
            ->unique(fn ($q) => (int) ($q['immobile_id'] ?? 0) . '|' . (int) ($q['piano_rate_id'] ?? 0))->values();
        $conRiparto = DB::table('righe_riparto')->whereIn('piano_rate_id', $fuori->pluck('piano_rate_id')->unique()->all())->distinct()->pluck('piano_rate_id')->map(fn ($id) => (int) $id)->all();
        $nomi = Immobile::whereIn('id', $fuori->pluck('immobile_id')->unique()->all())->get()->mapWithKeys(fn (Immobile $i) => [(int) $i->id => self::nomeDellUnita($i)])->all();

        return $fuori->reject(fn ($q) => in_array((int) $q['piano_rate_id'], $conRiparto, true))
            ->map(fn ($q) => ['piano' => (string) $q['piano'], 'unita' => (string) ($nomi[(int) $q['immobile_id']] ?? '')])->values()->all();
    }

    /** DL3: la persona è inquilino dell'unità quel giorno (una riga attiva, con quota, in corso). */
    private function inquilinoIl(int $immobileId, int $anagraficaId, string $giorno): bool
    {
        return DB::table('anagrafica_immobile')->where('immobile_id', $immobileId)->where('anagrafica_id', $anagraficaId)
            ->where('tipologia', 'inquilino')->where('attivo', true)->where('quota', '>', 0)
            ->where(fn ($q) => $q->whereNull('data_inizio')->orWhereDate('data_inizio', '<=', $giorno))
            ->where(fn ($q) => $q->whereNull('data_fine')->orWhereDate('data_fine', '>=', $giorno))->exists();
    }

    /**
     * DL3: i piani fermi raggruppati per come resta la parte dell'inquilino, per dirli insieme quando la storia è la stessa.
     *
     * @return list<array{ids: list<int>, parti: array<string, mixed>}>
     */
    private function gruppiDeiPianiFermi(): array
    {
        $gruppi = [];
        foreach ($this->pianiFermi as $id => $parti) {
            $k = json_encode($parti);
            $gruppi[$k] ??= ['ids' => [], 'parti' => $parti];
            $gruppi[$k]['ids'][] = (int) $id;
        }

        return array_values($gruppi);
    }

    /** DL3: «dal 1 luglio 2026», o «dal 1 luglio al 30 settembre 2026» quando le righe dell'inquilino di prima finiscono prima. */
    private function dalAl(CarbonImmutable $dal, ?string $al, ?string $primo = null): string
    {
        // Il primo giorno vero, se viene dopo il giorno dell'inizio (i tratti per capitolo: il riscaldamento riprende il 15/10).
        $dal = $primo !== null && $primo > $dal->toDateString() ? CarbonImmutable::parse($primo) : $dal;
        if ($al === null) {
            return 'dal ' . $this->data($dal);
        }
        $fine = CarbonImmutable::parse($al);

        return match (true) {
            $fine->year === $dal->year && $fine->month === $dal->month => sprintf('dal %d al %s', $dal->day, $this->data($fine)),
            $fine->year === $dal->year => sprintf('dal %s al %s', $dal->locale('it')->translatedFormat('j F'), $this->data($fine)),
            default => sprintf('dal %s al %s', $this->data($dal), $this->data($fine)),
        };
    }

    /**
     * DL3: le parti di un piano fermo, unità per unità. Se le unità hanno la stessa storia (o è una sola) si dice una volta; altrimenti
     * una frase per unità, con il suo nome, perché il prospetto degli oneri accessori si stampa per unità (secondo giro sulle correzioni).
     *
     * @return list<array{unita: ?string, parti: array<string, mixed>}>
     */
    private function partiPerUnita(array $unita): array
    {
        if ($unita === []) {
            return [];
        }
        // Coda 252.6 (1.11.0-beta.51): si confrontano le frasi, non i dati. `usciti_parte` e `propri_scritto.cifra` sono cifre della coppia di quell'unità
        // (diverse fra l'appartamento e il box con la stessa storia), e la frase ne usa solo il segno: si normalizzano al segno prima del confronto.
        $alSegno = function (array $p): array {
            if (isset($p['usciti_parte'])) {
                $p['usciti_parte'] = (int) $p['usciti_parte'] <=> 0;
            }
            if (isset($p['propri_scritto']['cifra'])) {
                $p['propri_scritto']['cifra'] = (int) $p['propri_scritto']['cifra'] <=> 0;
            }
            if (isset($p['usciti_versi_per_nome'])) {
                $p['usciti_versi_per_nome'] = array_map(fn ($c) => (int) $c <=> 0, (array) $p['usciti_versi_per_nome']);
            }

            return $p;
        };
        $storie = collect($unita)->map(fn ($p) => json_encode($alSegno($p)))->unique();
        // Senza il nome solo quando l'unità del passaggio è fra quelle con le righe e le storie sono una: un piano che ha le voci solo sul
        // box si dice con il nome del box, perché il prospetto è quello del box (terzo giro sulle correzioni).
        if ($storie->count() <= 1 && array_key_exists($this->unitaPrincipale, $unita)) {
            return [['unita' => null, 'parti' => reset($unita)]];
        }
        $nomi = Immobile::whereIn('id', array_keys($unita))->get()->mapWithKeys(fn (Immobile $i) => [(int) $i->id => $i->etichetta_estesa])->all();

        return array_map(fn ($u) => ['unita' => $nomi[$u] ?? ('Unità #' . $u), 'parti' => $unita[$u]], array_keys($unita));
    }

    /**
     * DL3, terzo giro sulle correzioni: un piano della 1.10 (senza riparto) dice che il prospetto lo lascia fuori dopo il passaggio, salvo
     * nel rinnovo (le quote sono di chi entra, e il prospetto lo legge); se le quote sono di chi possiede, il rimborso si regola fra le parti.
     *
     * Coda 245 (decisione 115.1): sull'anello di una fine con la regola del piano il prospetto lo legge con la regola del piano, e la frase della regola del
     * piano lo dice (`del_piano`, tutte le unità), anche quando non si ricalcola più.
     *
     * @return array{solo_ripiego: bool, solo_propri: bool, del_piano: bool}
     */
    private function comeIlPianoSenzaRiparto(array $piano): array
    {
        $parti = collect($piano['unita']);

        return [
            'solo_ripiego' => $parti->every(fn ($p) => $p['ripiego'] && ! $p['propri'] && $p['usciti'] === [] && $p['presenti'] === []),
            'solo_propri' => $parti->isNotEmpty() && $parti->every(fn ($p) => $p['propri'] && ! $p['ripiego'] && $p['usciti'] === [] && $p['presenti'] === []),
            'del_piano' => $parti->isNotEmpty() && $parti->every(fn ($p) => isset($p['piano'])),
        ];
    }

    /** DL3: le frasi del blocco «Rate» sui piani che non si ricalcolano più, a gruppi con la stessa storia. */
    private function frasiDeiPianiFermi(CarbonImmutable $dal, string $chi): array
    {
        $frasi = [];
        foreach ($this->gruppiDeiPianiFermi() as ['ids' => $ids, 'parti' => $piano]) {
            $f = [$this->ilPianoNonSiRicalcola($ids) . ': anche le rate ancora da emettere restano a chi le ha.'];
            $presenti = [];
            $vecchio = $piano['senza_riparto'] ? $this->comeIlPianoSenzaRiparto($piano) : null;
            if ($vecchio !== null && $vecchio['solo_ripiego']) {
                $f[] = sprintf('È stato generato da una versione precedente, senza riparto registrato: dopo il passaggio il prospetto degli oneri accessori lo lascia fuori, e la parte a carico dell\'inquilino dal %s non si divide; il rimborso di %s a chi le paga si regola fra le parti.',
                    $this->data($dal), $chi);
            } else {
                if ($vecchio !== null && ! $vecchio['solo_propri'] && ! $vecchio['del_piano']) {
                    $f[] = 'È stato generato da una versione precedente, senza riparto registrato: dopo il passaggio il prospetto degli oneri accessori lo lascia fuori.';
                }
                foreach ($this->partiPerUnita($piano['unita']) as ['unita' => $unita, 'parti' => $p]) {
                    // Coda 245: sull'anello di una fine con la regola del piano le cifre della regola del piano, al posto di chi ha le rate.
                    if (isset($p['piano'])) {
                        $f[] = $unita !== null ? sprintf('Nell\'unità «%s» %s', $unita, lcfirst($p['piano'])) : $p['piano'];
                        $presenti = [...$presenti, ...$p['presenti']];
                        continue;
                    }
                    $suoi = [];
                    $altre = $p['propri'] || $p['usciti'] !== [] || $p['presenti'] !== [];
                    if ($p['propri']) {
                        // Decisione 77 (1.11.0-beta.50): dopo una fine «Scrivi» quei giorni li ha presi chi pagava al posto dell'inquilino.
                        $suoi[] = isset($p['propri_scritto'])
                            ? ucfirst($this->presaConLaFine($p, $this->dalAl($dal, $p['propri_fino'], $p['propri_dal'] ?? null), $chi, $vecchio === null || $vecchio['solo_propri'])) . '.'
                            : sprintf('La parte a carico dell\'inquilino %s è già nelle rate di %s.', $this->dalAl($dal, $p['propri_fino'], $p['propri_dal'] ?? null), $chi);
                    }
                    if ($p['usciti'] !== []) {
                        // Decisione 77 (1.11.0-beta.50): chi paga i giorni dopo l'uscita lo dice la fine dell'inquilino di prima.
                        $suoi[] = sprintf('La parte a carico dell\'inquilino %s resta nelle rate di %s: %s.',
                            $this->dalAl($dal, $p['usciti_fino'], $p['usciti_dal'] ?? null), $this->elenco($p['usciti']),
                            $this->dopoLUscitaDiPrima($p, $chi, $vecchio === null, ! ($vecchio !== null && ! empty($piano['con_entrate']))));
                    }
                    if ($p['presenti'] !== []) {
                        $suoi[] = sprintf('La parte a carico dell\'inquilino resta nelle rate di %s, che %s.', $this->elenco($p['presenti']), count($p['presenti']) === 1 ? 'resta inquilino' : 'restano inquilini');
                        $presenti = [...$presenti, ...$p['presenti']];
                    }
                    if ($p['ripiego']) {
                        $suoi[] = match (true) {
                            $vecchio !== null => sprintf('%s il rimborso di %s a chi le paga si regola fra le parti.', $altre ? 'Per gli altri giorni' : 'Per la parte a carico dell\'inquilino', $chi),
                            $altre => sprintf('Per gli altri giorni la rimborsa %s a chi le paga, con il prospetto degli oneri accessori%s.', $chi, $unita !== null ? ' di quell\'unità' : ''),
                            default => sprintf('La parte a carico dell\'inquilino %s la rimborsa %s a chi le paga, con il prospetto degli oneri accessori%s.',
                                $this->dalAl($dal, null, $p['ripiego_dal'] ?? null), $chi, $unita !== null ? ' di quell\'unità' : ''),
                        };
                    }
                    if ($unita !== null && $suoi !== []) {
                        $suoi[0] = sprintf('Nell\'unità «%s» %s', $unita, lcfirst($suoi[0]));
                    }
                    $f = [...$f, ...$suoi];
                }
            }
            $presenti = array_values(array_unique($presenti));
            $f[] = $presenti !== []
                ? sprintf('Un piano generato dopo dividerà quelle voci fra %s, per quote e giorni.', $this->elenco([...$presenti, $chi]))
                : sprintf('Un piano generato dopo intesterà quelle voci %s.', $this->frasiObbligati->a($chi));
            $frasi[] = implode(' ', $f);
        }

        return $frasi;
    }

    /** DL2 (Fase 1-bis della .47): le quote non ancora emesse di chi esce sui piani che non si ricalcolano più, piano per piano. */
    private function bozzeFermeDi(int $anagraficaId, array $immobileIds): array
    {
        $bozze = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
            ->where('rate_quote.anagrafica_id', $anagraficaId)->whereIn('rate_quote.immobile_id', $immobileIds)
            ->whereNotExists(\App\Models\Gestionale\Rata::aGiornale())
            ->groupBy('rate.piano_rate_id', 'piani_rate.nome', 'rate_quote.immobile_id')->orderBy('rate.piano_rate_id')
            ->get(['rate.piano_rate_id', 'piani_rate.nome', 'rate_quote.immobile_id', DB::raw('COUNT(*) as n')]);
        $fermi = \App\Models\Gestionale\PianoRate::immutabiliFra($bozze->pluck('piano_rate_id')->unique()->values()->all());

        // R14 della Fase 1-bis della .50: anche quante per unità, perché dove la locazione continua con un coinquilino non c'è la scelta.
        return $bozze->filter(fn ($b) => in_array((int) $b->piano_rate_id, $fermi, true))->groupBy('piano_rate_id')
            ->map(fn (Collection $g) => ['piano_rate_id' => (int) $g->first()->piano_rate_id, 'nome' => (string) $g->first()->nome, 'quote' => (int) $g->sum('n'),
                'per_unita' => $g->mapWithKeys(fn ($b) => [(int) $b->immobile_id => (int) $b->n])->all()])->values()->all();
    }

    /** Coda 245: le bozze ferme di chi esce sono, in questo piano, tutte in unità dove la locazione continua con un coinquilino (lì la scelta ridivide con la regola del piano). */
    private function tuttaConLaRegolaDelPiano(int $pianoId): bool
    {
        $perUnita = (array) (collect($this->bozzeFermeDiChiEsce)->firstWhere('piano_rate_id', $pianoId)['per_unita'] ?? []);

        return $perUnita !== [] && array_diff_key($perUnita, $this->unitaConCoinquilino) === [];
    }

    /** DL3: «Il piano «Preventivo 2026» non si ricalcola più», oppure «I piani … non si ricalcolano più». */
    private function ilPianoNonSiRicalcola(array $ids): string
    {
        return count($ids) === 1 ? sprintf('Il piano %s non si ricalcola più', $this->nomiDeiPiani($ids)) : sprintf('I piani %s non si ricalcolano più', $this->nomiDeiPiani($ids));
    }

    /** DL3: «Preventivo 2026», oppure «Preventivo 2026» e «Rate del riscaldamento 2026». */
    private function nomiDeiPiani(array $ids): string
    {
        return $this->elenco(array_map(fn (int $id) => '«' . ($this->nomiDeiPianiQui[$id] ?? 'piano ' . $id) . '»', $ids));
    }

    /** «Rossi Mario (60 %) e Neri Paolo (40 %)» con più nudi; il nome solo con uno; il ripiego senza nessuno. */
    private function elencoNudi(?TitolaritaImmobile $nudo, string $ripiego = 'il nudo proprietario'): string
    {
        if ($this->nudi->count() > 1 && $this->consolida !== []) {
            // Decisione 62: con il consolidamento di più nudi la parte di ciascuno la dice `tornaPieno()`.
            return $this->elenco($this->nudi->map(fn (TitolaritaImmobile $t) => $t->anagrafica?->nome ?? '?')->all());
        }
        if ($this->nudi->count() > 1) {
            return $this->elenco($this->nudi->map(fn (TitolaritaImmobile $t) => sprintf('%s (%s %%)', $t->anagrafica?->nome ?? '?', rtrim(rtrim(number_format((float) $t->quota, 2, ',', '.'), '0'), ',')))->all());
        }

        return $nudo?->anagrafica?->nome ?? $ripiego;
    }

    /** Il verbo al numero giusto: «torna proprietario pieno» / «tornano proprietari pieni». */
    private function tornaPieno(string $verbo = 'torna'): string
    {
        $risultera = $verbo === 'risulterà';
        // Consolidamento di legge: pieno solo per la parte dell'usufrutto che finisce, nudo per il resto.
        if ($this->nudi->count() === 1 && ($quota = $this->consolida[(int) $this->nudi->first()->id] ?? null) !== null) {
            $resto = $this->numeroQuota(round((float) $this->nudi->first()->quota - (float) $quota, 2));
            return $risultera
                ? sprintf('risulterà proprietario pieno per %s e resterà nudo proprietario dell\'altro %s %%', NudiDellEstinzione::percentuale((float) $quota), $resto)
                : sprintf('torna proprietario pieno per %s, e resta nudo proprietario dell\'altro %s %%', NudiDellEstinzione::percentuale((float) $quota), $resto);
        }
        // Decisione 62: più nudi, ciascuno pieno per la sua parte dell'usufrutto che finisce. Rilievo G4: chi riceve tutta la sua
        // quota torna pieno per intero e non ha un resto; solo gli altri restano nudi del resto.
        if ($this->nudi->count() > 1 && $this->consolida !== []) {
            $inParte = $this->nudi->filter(fn (TitolaritaImmobile $t) => isset($this->consolida[(int) $t->id]))->values();
            $parti = $this->elenco($this->nudi->map(fn (TitolaritaImmobile $t) => isset($this->consolida[(int) $t->id])
                ? sprintf('%s per %s', $t->anagrafica?->nome ?? '?', NudiDellEstinzione::percentuale((float) $this->consolida[(int) $t->id]))
                : sprintf('%s per tutta la sua quota (%s %%)', $t->anagrafica?->nome ?? '?', $this->numeroQuota((float) $t->quota)))->all());
            $resto = match (true) {
                $inParte->count() === $this->nudi->count() => $risultera ? 'e resteranno nudi proprietari del resto' : 'e restano nudi proprietari del resto',
                $inParte->count() === 1 => sprintf($risultera ? 'e %s resterà nudo proprietario del resto' : 'e %s resta nudo proprietario del resto', $inParte->first()->anagrafica?->nome ?? '?'),
                default => sprintf($risultera ? 'e %s resteranno nudi proprietari del resto' : 'e %s restano nudi proprietari del resto', $this->elenco($inParte->map(fn (TitolaritaImmobile $t) => $t->anagrafica?->nome ?? '?')->all())),
            };

            return sprintf($risultera ? 'risulteranno proprietari pieni, ciascuno per la sua parte dell\'usufrutto che finisce (%s), %s' : 'tornano proprietari pieni, ciascuno per la sua parte dell\'usufrutto che finisce (%s), %s', $parti, $resto);
        }

        return $this->nudi->count() > 1 ? ($risultera ? 'risulteranno proprietari pieni' : 'tornano proprietari pieni') : ($risultera ? 'risulterà proprietario pieno' : 'torna proprietario pieno');
    }

    private function numeroQuota(float $quota): string
    {
        return rtrim(rtrim(number_format($quota, 2, ',', '.'), '0'), ',');
    }

    /** La vendita con riserva d'usufrutto (decisione 28), dal modulo: la dichiara l'amministratore. */
    private function riserva(string $tipo, array $dati): bool
    {
        return $tipo === 'vendita' && ($dati['sottotipo'] ?? null) === Subentro::RISERVA_USUFRUTTO;
    }

    /**
     * Fase 1-ter della beta.41 (03/10/2026), le righe di un'altra quota: i ruoli che chi esce **tiene accanto** alla
     * quota che esce, per unità — le sue altre righe in vigore il giorno dell'atto con un'altra tipologia (Ugo proprietario
     * pieno di metà e usufruttuario dell'altra). Le righe di riparto di quei ruoli sono di un'altra quota, e il conguaglio non
     * le fa passare. Prima passavano: chi entrava pagava i giorni dell'unità intera. Non la quota che il passaggio stesso
     * lascia a chi esce (la nuda proprietà della costituzione): le righe congelate di quel ruolo vengono da quando l'aveva
     * già, e sono la quota che esce — Ugo nudo proprietario torna pieno quando si estingue l'usufrutto di Rita e poi
     * costituisce l'usufrutto a Carlo: con la legge l'ordinaria delle sue righe da nudo passa a Carlo per i giorni.
     *
     * E i ruoli che chi esce **ha già ceduto** con un passaggio precedente sulla stessa unità: Ugo
     * proprietario pieno di metà e usufruttuario dell'altra, il suo usufrutto si estingue il 10/3 e a giugno vende la metà
     * piena. Il piano, con rate già emesse, non si ricalcola: le righe del suo usufrutto restano congelate sull'anno intero,
     * ma quella parte l'ha già regolata il conguaglio dell'estinzione, a favore della nuda proprietaria. Il ruolo ceduto è
     * quello di chi entra nella costituzione e nella riserva (chi esce resta nudo proprietario o usufruttuario), la riga di
     * chi esce negli altri passaggi; non conta se è la tipologia che esce adesso (Ugo vende metà a marzo e l'altra metà a
     * settembre). Un ruolo che chi esce non ha ceduto, ma che è cambiato sotto di lui (la nuda proprietà che diventa piena
     * quando si estingue l'usufrutto di un altro), passa: è la stessa quota.
     *
     * @param list<int> $immobileIds
     * @return array<int, list<string>>
     */
    /** Decisione 65 (2): l'arretrato del defunto passa agli eredi per quota (mai con il legatario, che la richiesta rifiuta già). */
    private function arretratoAgliEredi(array $dati): bool
    {
        return ($dati['arretrato'] ?? null) === Subentro::ARRETRATO_AGLI_EREDI && empty($dati['legato']);
    }

    /**
     * Gli usufruttuari che ricevono l'accrescimento dell'usufrutto `$usufrutto` che finisce: le altre righe d'usufrutto in corso sull'unità
     * il giorno prima dell'atto e il giorno dell'atto, di persone diverse da chi esce. La stessa ricerca della richiesta e della
     * registrazione.
     *
     * @return Collection<int, TitolaritaImmobile>
     */
    public static function usufruttuariCheRestano(TitolaritaImmobile $usufrutto, CarbonImmutable $decorrenza): Collection
    {
        return TitolaritaImmobile::with('anagrafica')->where('immobile_id', $usufrutto->immobile_id)->where('tipologia', 'usufruttuario')->orderBy('id')->get()
            ->filter(fn (TitolaritaImmobile $t) => (int) $t->id !== (int) $usufrutto->id && (int) $t->anagrafica_id !== (int) $usufrutto->anagrafica_id
                && $t->inCorsoIl($decorrenza) && $t->inCorsoIl($decorrenza->subDay()))->values();
    }

    /**
     * Decisione 67 (2), rilievo X4 della Fase 1-bis: i nudi proprietari distinti dell'unità il giorno dell'atto. Con più di uno il
     * programma non sa quale usufrutto stia sopra quale nuda, e l'accrescimento si rifiuta: andrebbe anche a chi sta sopra un'altra
     * nuda. Con uno solo (l'usufrutto congiunto) vale la regola della decisione 65.
     *
     * @return Collection<int, string> i nomi, uno per persona
     */
    public static function nudiDistintiIl(TitolaritaImmobile $usufrutto, CarbonImmutable $decorrenza): Collection
    {
        return TitolaritaImmobile::with('anagrafica')->where('immobile_id', $usufrutto->immobile_id)->where('tipologia', 'nuda_proprietario')->orderBy('id')->get()
            ->filter(fn (TitolaritaImmobile $t) => $t->inCorsoIl($decorrenza))->unique('anagrafica_id')
            ->map(fn (TitolaritaImmobile $t) => $t->anagrafica?->nome ?? '?')->values();
    }

    /** Gli usufruttuari dell'accrescimento in parole: il nome se è uno solo, altrimenti ogni nome con la sua quota. */
    private function elencoUsufruttuari(): string
    {
        if ($this->usufruttuari->count() <= 1) {
            return $this->usufruttuari->first()?->anagrafica?->nome ?? 'l\'altro usufruttuario';
        }

        return $this->elenco($this->usufruttuari->map(fn (TitolaritaImmobile $t) => sprintf('%s (%s %%)', $t->anagrafica?->nome ?? '?', $this->quota($t->quota)))->all());
    }

    /** Gli eredi in parole: il nome se è uno solo, altrimenti ogni nome con la sua quota («Anna (60 %) e Bruno (40 %)»). */
    private function elencoEredi(): string
    {
        if (count($this->eredi) <= 1) {
            return $this->eredi[0]['anagrafica']->nome ?? 'Chi entra';
        }

        return $this->elenco(array_map(fn ($e) => sprintf('%s (%s %%)', $e['anagrafica']->nome, $this->quota($e['quota'])), $this->eredi));
    }

    /** I pesi della divisione fra gli eredi: persona → quota ereditata, nell'ordine del modulo (il centesimo di resto al primo). */
    private function pesiDegliEredi(): array
    {
        $pesi = [];
        foreach ($this->eredi as $e) {
            $pesi[(int) $e['anagrafica']->id] = (float) $e['quota'];
        }

        return $pesi;
    }

    /**
     * Decisione 65 (4): il conguaglio della successione, per erede. Il calcolo è quello della vendita con l'erede di riferimento come chi
     * entra (riceve le bozze); qui la parte dei giorni dopo il decesso — il **lordo** di ogni gestione — si divide fra gli eredi per
     * quota, e le bozze passate si tolgono al solo riferimento, la cui coppia può rovesciarsi come nella vendita (decisione 25).
     * Dividere il netto (lordo meno bozze) farebbe pagare al riferimento la parte degli altri eredi sulle bozze: con il 60/40 e otto
     * bozze da € 800,00, il primo erede pagherebbe € 803,29 invece dei suoi € 483,29.
     *
     * Con più eredi e bozze da passare su un piano fermo l'erede di riferimento si sceglie: il programma non lo sceglie al posto
     * dell'amministratore, e la richiesta torna con l'errore sul campo, come la scelta dei nudi (decisione 57).
     */
    private function conguaglioDegliEredi(array $esito, array $dati, TitolaritaImmobile $uscente): array
    {
        $riferimento = $dati['erede_di_riferimento'] ?? null;
        if (count($this->eredi) > 1 && $riferimento === null && ! empty($esito['bozze_riassegnate'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['erede_di_riferimento' => sprintf(! empty($dati['legato'])
                // Rilievo R10 della Fase 1-bis della .48: chi riceve l'unità per legato non è un erede.
                ? '%s ha rate in bozza su un piano già emesso: scegli fra chi riceve l\'unità quello di riferimento, a cui passano con lo stesso importo. La parte di ognuno si regola con il conguaglio%s.'
                : '%s ha rate in bozza su un piano già emesso: scegli l\'erede di riferimento, a cui passano con lo stesso importo. La parte di ogni erede si regola con il conguaglio%s.',
                $uscente->anagrafica?->nome ?? 'Il defunto',
                // Rilievo L21 della Fase 1-bis: con l'arretrato agli eredi passano anche le bozze di prima del decesso. Decisione 72
                // (1.11.0-beta.48): con l'arretrato a nome del defunto il conguaglio si sceglie, e può non esserci.
                $this->arretratoAgliEredi($dati) ? ' e con le righe dell\'arretrato; con l\'arretrato agli eredi passano all\'erede di riferimento anche le rate in bozza di prima del decesso, salvo quelle con un pagamento' : ', se lo scrivi')]);
        }
        $riferimentoId = (int) ($esito['anagrafica_entrante_id'] ?? 0);
        $pesi = $this->pesiDegliEredi();
        $nomi = [];
        foreach ($this->eredi as $e) {
            $nomi[(int) $e['anagrafica']->id] = $e['anagrafica']->nome;
        }
        $coppie = [];
        $frasi = [];
        foreach ($esito['per_gestione'] as $g) {
            $lordo = (int) $g['importo_lordo'];
            $passate = (int) $g['bozze_passate_importo'];
            if ($lordo === 0 && $passate === 0) {
                continue;
            }
            $parti = MoneyHelper::ripartisciPerQuote($lordo, $pesi);
            // La parte della coppia che viene da spese di una sola unità, per erede: quella lorda per quota, meno la parte dentro le rate in bozza, che
            // vanno al solo erede di riferimento (come il netto). Il consuntivo per persona la toglie dalla coppia di ognuno.
            $nelleBozze = (int) ($g['personale_nelle_bozze'] ?? 0);
            $lordoPersonale = (int) ($g['personale'] ?? 0) + $nelleBozze;
            $partiPersonali = $lordoPersonale === 0 ? [] : MoneyHelper::ripartisciPerQuote($lordoPersonale, $pesi);
            foreach ($parti as $anagraficaId => $cents) {
                $debito = (int) $cents - ((int) $anagraficaId === $riferimentoId ? $passate : 0);
                $personale = (int) ($partiPersonali[$anagraficaId] ?? 0) - ((int) $anagraficaId === $riferimentoId ? $nelleBozze : 0);
                if ($debito === 0) {
                    continue;
                }
                $coppie[] = [
                    'gestione_id' => $g['gestione_id'], 'gestione' => $g['gestione'], 'immobile_id' => $g['immobile_id'], 'esercizio_id' => $g['esercizio_id'],
                    // P5 della 1.11.0-beta.48: «€ 531,45 a credito», non «€ -531,45» (l'erede di riferimento con le bozze).
                    'importo' => $debito, 'importo_formattato' => $debito < 0 ? MoneyHelper::format(-$debito) . ' a credito' : MoneyHelper::format($debito), 'per_nudo' => null,
                    'anagrafica_entrante_id' => (int) $anagraficaId, 'entrante_nome' => $nomi[(int) $anagraficaId] ?? '?', 'personale' => $personale,
                ];
            }
            if (count($pesi) > 1 && $lordo !== 0) {
                // Ultima revisione (UE6): la straordinaria va per delibera, non «per i giorni».
                $frasi[] = sprintf(! empty($dati['legato']) ? 'Sulla %s la parte di chi riceve l\'unità, %s%s, si divide per quota: %s.%s' : 'Sulla %s la parte degli eredi, %s%s, si divide per quota: %s.%s', FrasiObbligati::gestione($g['gestione'] ?? null), ImportoInParole::cifraInParole($lordo),
                    ($g['natura'] ?? null) === NaturaGestione::Straordinaria->value ? '' : ' per i giorni dal decesso',
                    implode(', ', array_map(fn ($id) => sprintf('%s %s (%s %%)', ImportoInParole::cifraInParole((int) $parti[$id]), $this->frasiObbligati->a($nomi[$id] ?? '?'), $this->numeroQuota((float) $pesi[$id])), array_keys($parti))),
                    $passate !== 0 ? sprintf(' Le rate in bozza (%s) vanno %s, che le paga con quelle: la sua parte nel conguaglio scende di altrettanto.', ImportoInParole::cifraInParole($passate), FrasiObbligati::a($nomi[$riferimentoId] ?? 'l\'erede di riferimento')) : '');
            }
        }
        $esito['coppie'] = $coppie;
        // Rilievo R8 della Fase 1-bis della .48: come le coppie, la riga per gestione dice «€ 4,38 a credito», non «€ -4,38» (le bozze
        // passate all'erede di riferimento coprono più dei giorni degli eredi).
        $esito['per_gestione'] = array_map(fn (array $g) => (int) $g['importo'] < 0 ? ['importo_formattato' => MoneyHelper::format(-(int) $g['importo']) . ' a credito'] + $g : $g, $esito['per_gestione']);
        $totale = (int) array_sum(array_column($coppie, 'importo'));
        $esito['totale_entrante'] = $totale;
        $esito['totale_entrante_formattato'] = MoneyHelper::format($totale);
        $esito['totale_entrante_assoluto_formattato'] = MoneyHelper::format(abs($totale));
        // La frase del calcolo dice delle bozze «che passano a suo nome», con chi entra al singolare: con più eredi le bozze vanno al
        // solo erede di riferimento, e la frase lo nomina.
        if (count($pesi) > 1 && isset($nomi[$riferimentoId])) {
            $esito['frasi'] = array_map(fn (string $f) => str_replace('che passano a suo nome', 'che passano ' . FrasiObbligati::a($nomi[$riferimentoId]), $f), $esito['frasi']);
        }
        // Rilievo AMM-3 del giro sulle correzioni della .48: le frasi del calcolo parlano di eredi; nel legato chi riceve l'unità non lo è.
        if (! empty($dati['legato'])) {
            $esito['frasi'] = array_map(fn (string $f) => strtr($f, [
                'la parte degli eredi' => 'la parte di chi riceve l\'unità',
                'la divisione per erede' => 'la divisione per quota',
                'coprono più dei giorni degli eredi' => 'coprono più dei loro giorni',
                // Verifica della Fase 2: le frasi della nuda proprietà, che `perGliEredi()` volge agli eredi.
                'non passano agli eredi' => 'non passano a chi riceve l\'unità',
                'non passa agli eredi' => 'non passa a chi riceve l\'unità',
            ]), $esito['frasi']);
        }
        array_push($esito['frasi'], ...$frasi);

        return $esito;
    }

    /**
     * Beta.51, §6.3: un conguaglio che si scrive non prende un piano che deve ancora seguire un passaggio annullato su una delle unità del passaggio.
     * Un piano ricalcolato fra la registrazione di un passaggio e il suo annullamento ha le quote con la titolarità di quel passaggio, e se poi
     * si ferma (un incasso, un conguaglio) il ricalcolo non le riporta più indietro: la coppia del passaggio dopo sarebbe divisa su quella base, e
     * la differenza finirebbe a due persone, in silenzio. Il piano che si può ancora ricalcolare non è preso dal conguaglio e non conta; con «Non
     * scriverlo» non nasce nessuna coppia. I passaggi annullati su un'altra unità dello stesso piano non contano: il conguaglio non ne legge le quote.
     *
     * Restituisce la frase che dice quale piano ricalcolare, o null. L'anteprima la porta in `rate.piano_da_ricalcolare` e continua a rispondere,
     * perché la via d'uscita (la casella della rinuncia, o «Non scriverlo») sta nel pannello e deve restare visibile; la registrazione la rifiuta sul
     * campo `passaggio`, prima di ogni scrittura (`RegistraSubentroAction`).
     *
     * @param array<string, mixed> $conguaglio
     * @param list<int> $immobileIds le unità del passaggio
     */
    private function pianoDaRicalcolare(string $tipo, array $dati, array $conguaglio, bool $sceltaDelConguaglio, array $immobileIds): ?string
    {
        if (! self::coppieProposte($conguaglio)) {
            return null;
        }
        // Come `RegistraSubentroAction`: la coppia si scrive se la scelta c'è ed è «Scrivi», o dove la scelta non c'è se la casella della rinuncia è spenta.
        // Finché la scelta non è fatta l'avviso non c'è: il pannello mostra le due voci senza averne una già scelta.
        $scrive = $sceltaDelConguaglio ? ($dati['conguaglio'] ?? null) === Subentro::SCRIVI_IL_CONGUAGLIO : ($tipo === 'successione' || empty($dati['rinuncia_conguaglio']));
        if (! $scrive) {
            return null;
        }
        $pianoIds = collect($conguaglio['quote'] ?? [])->pluck('piano_rate_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        foreach (\App\Models\Gestionale\PianoRate::whereIn('id', \App\Models\Gestionale\PianoRate::immutabiliFra($pianoIds))->orderBy('id')->get() as $piano) {
            $annullati = array_values(array_filter(\App\Models\Gestionale\PianoRate::divisiPerStato($piano->passaggiDaSeguire())[1], function (Subentro $padre) use ($immobileIds) {
                $unita = Subentro::conAnnullati()->where('subentro_padre_id', $padre->id)->pluck('immobile_id')->push($padre->immobile_id)->map(fn ($id) => (int) $id)->all();

                return array_intersect($unita, $immobileIds) !== [];
            }));
            if ($annullati !== []) {
                return $piano->fraseRicalcolaPrimaDelPassaggio($annullati);
            }
        }

        return null;
    }

    /** Il conguaglio calcolato propone almeno una coppia: senza, nella successione non c'è niente da scegliere (decisione 72). */
    private static function coppieProposte(array $conguaglio): bool
    {
        return ($conguaglio['stato'] ?? null) === 'calcolato' && collect($conguaglio['coppie'] ?? [])->contains(fn ($c) => (int) ($c['importo'] ?? 0) !== 0);
    }

    /**
     * Decisione 72, rilievo R1 della Fase 1-bis della .48: la scelta sul conguaglio della successione e del legato si chiede con l'arretrato
     * a nome del defunto e delle coppie proposte (la stessa regola di `RegistraSubentroAction` e del modulo). Decisione 77 (1.11.0-beta.50):
     * anche alla fine di una locazione, con un nuovo inquilino o senza, quando l'anteprima propone coppie.
     */
    private function sceltaDelConguaglio(string $tipo, array $dati, array $conguaglio): bool
    {
        return (($tipo === 'successione' && ! $this->arretratoAgliEredi($dati)) || $tipo === 'fine_locazione') && self::coppieProposte($conguaglio);
    }

    /**
     * Rilievo R1 della Fase 1-bis della .48: la cifra che resta a nome del defunto prima della scelta, con tutte e due le strade — «€ 400,00
     * senza conguaglio, € 394,52 se scrivi il conguaglio». Un credito si chiama credito (rilievo GC2): con le rate emesse pagate senza
     * conguaglio non resta niente, e con il conguaglio resta un credito dell'eredità.
     */
    private function fraseDaScegliere(string $nome, int $senza, int $con, bool $legato): string
    {
        $cifra = fn (int $c) => MoneyHelper::format(abs($c)) . ($c < 0 ? ' a credito' : '');

        return sprintf('A nome di %s («eredi di %s»)%s resta %s senza conguaglio, %s se scrivi il conguaglio: %s', $nome, $nome,
            $legato ? ', perché chi riceve l\'unità per legato non eredita il patrimonio,' : '', $cifra($senza), $cifra($con), match (true) {
                $senza >= 0 && $con >= 0 => 'ne rispondono gli eredi, ogni erede per la sua quota (art. 754 c.c.).',
                $senza <= 0 && $con <= 0 => 'il credito è dell\'eredità, e lo studio lo regola con gli eredi.',
                default => 'del debito rispondono gli eredi, ogni erede per la sua quota (art. 754 c.c.); il credito è dell\'eredità, e lo studio lo regola con gli eredi.',
            });
    }

    /**
     * Decisioni 1143 e 1146: il riquadro delle spese dopo il decesso nella successione tardiva. Il conguaglio della stessa successione al giorno del decesso,
     * con le stesse scelte (l'arretrato, l'erede di riferimento: senza, il primo erede, come la richiesta), e delle sue coppie quelle degli esercizi finiti
     * prima della decorrenza nei conti; quelle dell'in corso le prende il conguaglio vero. Null se non ce ne sono.
     *
     * @param list<int> $immobileIds
     * @return array<string, mixed>|null
     */
    private function speseDopoIlDecesso(Condominio $condominio, Immobile $immobile, array $dati, TitolaritaImmobile $uscente, ?Anagrafica $entrante, ?TitolaritaImmobile $nudo, array $immobileIds, CarbonImmutable $decorrenza): ?array
    {
        $decesso = CarbonImmutable::instance($dati['data_atto'])->startOfDay();
        $riferimento = $dati['erede_di_riferimento'] ?? ($this->eredi[0]['anagrafica'] ?? null);
        $esito = $this->conguaglio('successione', ['decorrenza' => $decesso, 'erede_di_riferimento' => $riferimento] + $dati, $uscente, $entrante ?? $riferimento, $nudo, $immobileIds, $decesso);
        if (($esito['stato'] ?? null) !== 'calcolato' || ($esito['coppie'] ?? []) === []) {
            return null;
        }
        $eredi = [];
        foreach ($this->eredi as $e) {
            $eredi[(int) $e['anagrafica']->id] = (string) $e['anagrafica']->nome;
        }
        $unita = Immobile::whereIn('id', $immobileIds)->get()->sortBy(fn (Immobile $i) => array_search((int) $i->id, $immobileIds, true))
            ->map(fn (Immobile $i) => self::nomeDellUnita($i))->values()->all();

        return SuccessioneTardiva::riquadro((int) $condominio->id, $esito['coppie'], $eredi, (string) ($uscente->anagrafica?->nome ?? 'il defunto'), $unita, $decesso, $decorrenza,
            $dati['spese_dopo_il_decesso'] ?? null);
    }

    /**
     * Coda 1008: il riquadro dei giorni dell'anno chiuso della vendita (`GiorniDellAnnoChiuso`), con le unità del passaggio per nome e la nota facoltativa.
     *
     * @param list<int> $immobileIds
     * @return array<string, mixed>|null
     */
    private function giorniDellAnnoChiuso(Condominio $condominio, array $dati, TitolaritaImmobile $uscente, Anagrafica $entrante, array $immobileIds, CarbonImmutable $decorrenza): ?array
    {
        $unita = Immobile::whereIn('id', $immobileIds)->get()->sortBy(fn (Immobile $i) => array_search((int) $i->id, $immobileIds, true))
            ->map(fn (Immobile $i) => self::nomeDellUnita($i))->values()->all();

        return GiorniDellAnnoChiuso::riquadro((int) $condominio->id, (int) $uscente->anagrafica_id, (string) ($uscente->anagrafica?->nome ?? 'chi vende'), (int) $entrante->id,
            (string) $entrante->nome, $immobileIds, $unita, CarbonImmutable::instance($dati['data_atto'])->startOfDay(), $decorrenza, $dati['giorni_dell_anno_chiuso'] ?? null,
            $dati['giorni_dell_anno_chiuso_nota'] ?? null, array_values(array_map('intval', (array) ($dati['giorni_alla_data'] ?? []))));
    }

    /**
     * Decisione 65 (2): l'arretrato del defunto. È la sua **posizione netta** dopo il conguaglio, per gestione, unità ed esercizio: le
     * sue quote dei piani fermi che non passano (importo meno pagato, pregresso e crediti compresi), il pregresso delle bozze che
     * passano (resta suo in una quota gemella, decisione 25), i suoi saldi non ancora assorbiti da un piano, meno il credito della
     * coppia. Mai «le rate emesse e non pagate» sommate alla coppia: i giorni dopo il decesso dentro le quote non pagate li sposta già
     * il conguaglio, e si conterebbero due volte. Non dipende dal giorno in cui si registra.
     *
     * Con l'arretrato agli eredi, **un solo arrotondamento per erede**: il totale di ciascuno è la sua quota della posizione prima della
     * coppia più le bozze passate, meno le bozze che paga lui (il riferimento); l'arretrato è quel totale meno la sua coppia. Con due
     * arrotondamenti separati il centesimo andrebbe sempre allo stesso erede. Con l'arretrato a nome del defunto, la cifra che resta
     * a lui («eredi di …»), senza righe. I piani che si ricalcolano ancora non ci sono: le loro quote nascono dopo (decisione 66, punto 1).
     */
    private function arretrato(array $conguaglio, TitolaritaImmobile $uscente, array $immobileIds, array $dati, array $tardive = []): array
    {
        $defunto = (int) $uscente->anagrafica_id;
        $gruppi = [];
        $chiave = fn ($gestione, $immobile, $esercizio) => (int) $gestione . '|' . (int) $immobile . '|' . ($esercizio === null ? '' : (int) $esercizio);
        // `addebiti`: la parte della posizione che viene dagli addebiti a una persona sola, che non sono quote; `rate`: le loro rate.
        $aggiungi = function (string $k, array $base, int $posizione, int $bozze, int $addebiti = 0, ?int $rataId = null) use (&$gruppi) {
            $gruppi[$k] ??= $base + ['posizione' => 0, 'bozze' => 0, 'addebiti' => 0, 'rate' => []];
            $gruppi[$k]['posizione'] += $posizione;
            $gruppi[$k]['bozze'] += $bozze;
            $gruppi[$k]['addebiti'] += $addebiti;
            if ($rataId !== null) {
                $gruppi[$k]['rate'][$rataId] = $rataId;
            }
        };
        foreach ($conguaglio['quote'] ?? [] as $q) {
            if ((int) $q['intestatario_id'] !== $defunto) {
                continue;
            }
            $base = ['gestione_id' => (int) $q['gestione_id'], 'gestione' => $q['gestione'], 'immobile_id' => (int) $q['immobile_id'], 'esercizio_id' => $q['esercizio_id']];
            $k = $chiave($q['gestione_id'], $q['immobile_id'], $q['esercizio_id']);
            if ($q['passa']) {
                $aggiungi($k, $base, (int) $q['pregresso'], (int) $q['quota_pura']);
            } else {
                $aggiungi($k, $base, (int) $q['importo'] - (int) $q['importo_pagato'], 0);
            }
        }
        // Gli addebiti a una persona sola del defunto sulle unità del passaggio, ancora da versare: il conguaglio non li legge (non sono del riparto),
        // e con l'arretrato agli eredi sono debiti del defunto come le quote che non passano. La quota resta dov'è, a suo nome; le righe di saldo la
        // portano agli eredi per quota. Con l'arretrato a nome del defunto restano suoi, come dice la frase degli addebiti. Gli interessi e le spese
        // senza fattura no: passano agli eredi come interessi e spese ({@see AccessoriAgliEredi}), sotto. La loro parte si tiene a sé (`addebiti`): le righe
        // che la portano agli eredi sono righe a parte, fuori da B del conguaglio come l'addebito da cui vengono.
        $accessori = $this->arretratoAgliEredi($dati) ? AccessoriAgliEredi::aperti($defunto, $immobileIds) : collect();
        if ($this->arretratoAgliEredi($dati)) {
            foreach (DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
                ->leftJoin('gestioni', 'gestioni.id', '=', 'piani_rate.gestione_id')
                ->where('piani_rate.natura', \App\Models\Gestionale\PianoRate::NATURA_ADDEBITI)
                ->where('rate_quote.anagrafica_id', $defunto)->whereIn('rate_quote.immobile_id', $immobileIds)
                ->whereColumn('rate_quote.importo_pagato', '<', 'rate_quote.importo')
                ->whereNotIn('rate_quote.id', $accessori->pluck('id')->all() ?: [0])
                ->orderBy('rate_quote.id')
                ->get(['piani_rate.gestione_id as gestione_id', 'gestioni.nome as gestione', 'rate_quote.immobile_id as immobile_id', 'piani_rate.esercizio_id as esercizio_id',
                    'rate_quote.rata_id as rata_id', 'rate_quote.importo as importo', 'rate_quote.importo_pagato as importo_pagato']) as $a) {
                $esercizio = $a->esercizio_id === null ? null : (int) $a->esercizio_id;
                $aperto = (int) $a->importo - (int) $a->importo_pagato;
                $aggiungi($chiave($a->gestione_id, $a->immobile_id, $esercizio), ['gestione_id' => (int) $a->gestione_id, 'gestione' => $a->gestione,
                    'immobile_id' => (int) $a->immobile_id, 'esercizio_id' => $esercizio], $aperto, 0, $aperto, (int) $a->rata_id);
            }
        }
        // Anche i saldi presi da un piano che si ricalcola ancora (approvato, senza rate emesse né incassi): le sue quote non sono qui sopra, e il ricalcolo, che il
        // programma chiede prima di emettere, prende il saldo insieme alle righe degli eredi. Senza, il conguaglio di € 112,55 del 2026 restava al defunto, e
        // l'anteprima diceva € 0,00 di arretrato.
        $saldi = \App\Models\Saldo::with('gestione')->where('anagrafica_id', $defunto)->whereIn('immobile_id', $immobileIds)->get();
        $fermi = \App\Models\Gestionale\PianoRate::immutabiliFra($saldi->where('is_applicato', true)->pluck('piano_rate_id')->filter()->unique()->all());
        $saldi = $saldi->reject(fn (\App\Models\Saldo $s) => $s->is_applicato && ($s->piano_rate_id === null || in_array((int) $s->piano_rate_id, $fermi, true)))->values();
        // Le righe che una successione prima ha scritto al defunto per gli addebiti del suo dante causa restano la parte degli addebiti.
        $degliAddebiti = Subentro::righeDegliAddebiti($saldi->pluck('subentro_id')->filter()->all());
        // Decisione 67 (3): i saldi letti, anche le righe di un passaggio precedente, sono le fonti dell'arretrato. Il registro le tiene,
        // e il Wallet e l'annullamento di un conguaglio non le cambiano sotto le righe degli eredi.
        $fonti = [];
        foreach ($saldi as $sa) {
            if ((int) $sa->saldo_iniziale === 0) {
                continue;
            }
            $fonti[] = (int) $sa->id;
            $aggiungi($chiave($sa->gestione_id, $sa->immobile_id, $sa->esercizio_id),
                ['gestione_id' => (int) $sa->gestione_id, 'gestione' => $sa->gestione?->nome, 'immobile_id' => (int) $sa->immobile_id, 'esercizio_id' => $sa->esercizio_id], (int) $sa->saldo_iniziale, 0,
                isset($degliAddebiti[(int) $sa->id]) ? (int) $sa->saldo_iniziale : 0);
        }
        // La coppia di ciascuno per gruppo (gli eredi a debito, il defunto a credito della somma).
        $coppie = [];
        foreach (($conguaglio['coppie'] ?? []) as $c) {
            $k = $chiave($c['gestione_id'], $c['immobile_id'], $c['esercizio_id'] ?? null);
            $coppie[$k][(int) ($c['anagrafica_entrante_id'] ?? 0)] = ($coppie[$k][(int) ($c['anagrafica_entrante_id'] ?? 0)] ?? 0) + (int) $c['importo'];
            // Rilievo X2 della Fase 1-bis: una chiave dove il defunto ha solo la coppia (le quote erano di un predecessore, e il suo acquisto
            // è stato regolato fuori) è un gruppo con posizione zero; senza, il defunto restava a credito della coppia.
            $aggiungi($k, ['gestione_id' => (int) $c['gestione_id'], 'gestione' => $c['gestione'] ?? null, 'immobile_id' => (int) $c['immobile_id'], 'esercizio_id' => $c['esercizio_id'] ?? null], 0, 0);
        }
        // Decisione 1146 (2): le spese dopo il decesso che passano agli eredi nell'in corso (successione tardiva, «Passano agli eredi») sono coppie come quelle
        // del conguaglio, fuori dalla scelta «Scrivi» / «Non scriverlo»: a nome del defunto resta la sua posizione meno quelle, con le due strade.
        $tardivo = 0;
        foreach ($tardive as $c) {
            $k = $chiave($c['gestione_id'], $c['immobile_id'], $c['esercizio_id'] ?? null);
            $coppie[$k][(int) $c['anagrafica_entrante_id']] = ($coppie[$k][(int) $c['anagrafica_entrante_id']] ?? 0) + (int) $c['importo'];
            $aggiungi($k, ['gestione_id' => (int) $c['gestione_id'], 'gestione' => $c['gestione'] ?? null, 'immobile_id' => (int) $c['immobile_id'], 'esercizio_id' => $c['esercizio_id'] ?? null], 0, 0);
            $tardivo += (int) $c['importo'];
        }
        $nome = $uscente->anagrafica?->nome ?? 'questa persona';
        $agliEredi = $this->arretratoAgliEredi($dati);
        $restaAlDefunto = 0;
        $posizione = -$tardivo;
        foreach ($gruppi as $k => $g) {
            $restaAlDefunto += $g['posizione'] - (int) array_sum($coppie[$k] ?? []);
            $posizione += $g['posizione'];
        }
        if (! $agliEredi) {
            // Rilievo GC2 del giro sulle correzioni: un credito non è un debito dell'eredità, e di un credito non si «risponde».
            $frase = fn (int $cifra) => $cifra === 0 ? null : sprintf('%s resta a nome di %s («eredi di %s»)%s: %s',
                MoneyHelper::format(abs($cifra)) . ($cifra < 0 ? ' a credito' : ''), $nome, $nome, empty($dati['legato']) ? '' : ', perché chi riceve l\'unità per legato non eredita il patrimonio',
                $cifra < 0 ? 'è un credito dell\'eredità, che lo studio regola con gli eredi.' : 'ne rispondono gli eredi, ogni erede per la sua quota (art. 754 c.c.).');

            // Rilievo X8 della Fase 1-bis: con la rinuncia la coppia non si scrive, e a nome del defunto resta tutta la sua posizione.
            // L'anteprima non sa della rinuncia (la casella è nel pannello): dà le due cifre, e il pannello mostra quella giusta.
            // Rilievo R1 della Fase 1-bis della .48: finché la scelta manca il pannello non può mostrare la cifra di «Scrivi» come esito:
            // una terza frase con tutte e due, solo quando la scelta c'è.
            return ['scelta' => Subentro::ARRETRATO_AL_DEFUNTO, 'legato' => ! empty($dati['legato']), 'resta' => $restaAlDefunto, 'resta_formattato' => MoneyHelper::format($restaAlDefunto),
                'resta_senza_conguaglio' => $posizione, 'resta_senza_conguaglio_formattato' => MoneyHelper::format($posizione),
                'eredi' => [], 'righe' => [], 'totale' => 0, 'frase' => $frase($restaAlDefunto), 'frase_senza_conguaglio' => $frase($posizione),
                'frase_da_scegliere' => self::coppieProposte($conguaglio) ? $this->fraseDaScegliere($nome, $posizione, $restaAlDefunto, ! empty($dati['legato'])) : null];
        }
        $pesi = $this->pesiDegliEredi();
        $riferimentoId = (int) (($dati['entrante'] ?? null)?->id ?? 0);
        $nomi = [];
        foreach ($this->eredi as $e) {
            $nomi[(int) $e['anagrafica']->id] = $e['anagrafica']->nome;
        }
        $righe = [];
        $perErede = array_fill_keys(array_keys($pesi), 0);
        foreach ($gruppi as $k => $g) {
            $parti = MoneyHelper::ripartisciPerQuote((int) $g['posizione'] + (int) $g['bozze'], $pesi);
            // Di ogni parte, quanto viene dagli addebiti: diviso per quota a sé, dentro il totale di ciascuno (che resta con un solo arrotondamento).
            $partiAddebiti = (int) $g['addebiti'] !== 0 ? MoneyHelper::ripartisciPerQuote((int) $g['addebiti'], $pesi) : [];
            $perRiga = [];
            $diCuiAddebiti = [];
            foreach ($parti as $anagraficaId => $cents) {
                $totale = (int) $cents - ((int) $anagraficaId === $riferimentoId ? (int) $g['bozze'] : 0);
                $importo = $totale - (int) ($coppie[$k][(int) $anagraficaId] ?? 0);
                if ($importo !== 0) {
                    $perRiga[(int) $anagraficaId] = $importo;
                    $perErede[(int) $anagraficaId] += $importo;
                }
                if ((int) ($partiAddebiti[$anagraficaId] ?? 0) !== 0) {
                    $diCuiAddebiti[(int) $anagraficaId] = (int) $partiAddebiti[$anagraficaId];
                }
            }
            if ($perRiga !== [] || $diCuiAddebiti !== []) {
                $righe[] = ['gestione_id' => $g['gestione_id'], 'gestione' => $g['gestione'], 'immobile_id' => $g['immobile_id'], 'esercizio_id' => $g['esercizio_id'], 'per_erede' => $perRiga]
                    + ($diCuiAddebiti !== [] ? ['di_cui_addebiti' => $diCuiAddebiti, 'rate_degli_addebiti' => array_values($g['rate'])] : []);
            }
        }
        $totale = (int) array_sum($perErede);
        $eredi = [];
        foreach ($perErede as $id => $c) {
            // Rilievo L1 della Fase 1-bis: una cifra a credito si dice «a credito», non «€ -483,29».
            $eredi[] = ['anagrafica_id' => (int) $id, 'nome' => $nomi[$id] ?? '?', 'quota' => (float) $pesi[$id], 'importo' => (int) $c,
                'importo_formattato' => MoneyHelper::format(abs((int) $c)) . ((int) $c < 0 ? ' a credito' : '')];
        }
        $aChi = fn (array $e) => $e['importo'] < 0 ? sprintf('%s di %s', $e['importo_formattato'], $e['nome']) : sprintf('%s %s', $e['importo_formattato'], FrasiObbligati::a($e['nome']));
        // Rilievo GC1 del giro sulle correzioni: la prima frase dice il segno dell'arretrato (al netto del conguaglio), la seconda il
        // risultato con il conguaglio, che per ogni erede è la sua quota della posizione del defunto con le bozze passate: i due segni
        // divergono quando il defunto ha lasciato aperto meno dei giorni degli eredi (le rate mensili pagate fino al decesso).
        $lasciato = (int) array_sum(array_map(fn ($g) => (int) $g['posizione'] + (int) $g['bozze'], $gruppi));

        // Decisione 448: un accessorio con un pagamento segnalato dal portale e non verificato resta al defunto, come la bozza segnalata (R17), salvo che
        // l'amministratore lo passi comunque agli eredi; resta fuori anche dalle righe dell'arretrato, sopra, come tutti gli accessori.
        $segnalate = AccessoriAgliEredi::segnalate($accessori, $defunto);
        $scelte = array_map('intval', (array) ($dati['accessori_segnalati_agli_eredi'] ?? []));
        $passano = fn (RataQuote $q) => ! isset($segnalate[(int) $q->id]) || in_array((int) $q->id, $scelte, true);
        // Quelli che restano al defunto: la frase dell'arretrato non dice che la sua posizione si chiude senza nominarli.
        $restano = $accessori->filter(fn (RataQuote $q) => ! $passano($q))->values();
        $salvo = $restano->isEmpty() ? '' : sprintf(', salvo %s, che %s a suo nome finché %s non %s verificat%s',
            $this->elenco($restano->map(fn (RataQuote $q) => sprintf('«%s» (%s)', trim((string) ($q->rata?->descrizione ?? 'Addebito')),
                MoneyHelper::format((int) $q->importo - (int) $q->importo_pagato)))->all()),
            $restano->count() === 1 ? 'resta' : 'restano', $restano->count() === 1 ? 'la segnalazione' : 'le segnalazioni',
            $restano->count() === 1 ? 'è' : 'sono', $restano->count() === 1 ? 'a' : 'e');
        $conIlConguaglio = match (true) {
            // Ultima revisione (UE1): l'art. 754 c.c. sta sul debito dell'eredità (la cifra netta, qui sotto), non su ciò che resta aperto,
            // che comprende i giorni degli eredi.
            $lasciato > 0 => sprintf('Con il conguaglio, ogni erede paga la sua quota di ciò che %s ha lasciato aperto, %s, e la posizione di %s si chiude%s.', $nome, MoneyHelper::format($lasciato), $nome, $salvo),
            $lasciato < 0 => sprintf('Con il conguaglio, ogni erede riceve la sua quota di ciò che %s aveva versato in più, %s, e la posizione di %s si chiude%s.', $nome, MoneyHelper::format(abs($lasciato)), $nome, $salvo),
            // Ultima revisione (UE2): la parte dei giorni dal decesso e la quota del credito si compensano, su tutto il piano.
            default => sprintf('Con il conguaglio la posizione di %s si chiude%s: per ogni erede la parte dei giorni dal decesso e la quota del credito si compensano, e su questi piani nessun erede ha niente da pagare o da ricevere.', $nome, $salvo),
        };
        $divisione = AccessoriAgliEredi::divisione($accessori->filter($passano)->values(), $pesi, $segnalate);
        $segnalati = $accessori->filter(fn (RataQuote $q) => isset($segnalate[(int) $q->id]))->map(fn (RataQuote $q) => [
            'quota_id' => (int) $q->id,
            'causale' => trim((string) ($q->rata?->descrizione ?? 'Addebito')),
            'aperto' => (int) $q->importo - (int) $q->importo_pagato,
            'aperto_formattato' => MoneyHelper::format((int) $q->importo - (int) $q->importo_pagato),
            'passa' => $passano($q),
        ])->values()->all();

        return ['scelta' => Subentro::ARRETRATO_AGLI_EREDI, 'legato' => false, 'resta' => 0, 'resta_formattato' => MoneyHelper::format(0), 'eredi' => $eredi, 'righe' => $righe, 'totale' => $totale, 'fonti' => $fonti,
            'accessori' => $divisione, 'frase_accessori' => AccessoriAgliEredi::frase($divisione, $nome, $nomi),
            'accessori_segnalati' => $segnalati,
            'frasi_segnalati' => array_map(fn (array $a) => AccessoriAgliEredi::fraseSegnalato($a['causale'], $a['aperto'], $nome, $a['passa']), $segnalati),
            'frase' => match (true) {
                $totale === 0 => null,
                // Rilievo L1: un credito del defunto non è un debito dell'eredità (l'art. 754 c.c. parla dei debiti).
                $totale < 0 => sprintf('Il credito di %s al netto del conguaglio, %s, passa agli eredi per quota: %s. %s',
                    $nome, MoneyHelper::format(abs($totale)), implode(', ', array_map($aChi, $eredi)), $conIlConguaglio),
                default => sprintf('L\'arretrato di %s al netto del conguaglio, %s, passa agli eredi per quota (art. 754 c.c.): %s. %s',
                    $nome, MoneyHelper::format($totale), implode(', ', array_map($aChi, $eredi)), $conIlConguaglio),
            }];
    }

    private function ruoliCheRestano(string $tipo, array $dati, TitolaritaImmobile $uscente, array $immobileIds, CarbonImmutable $decorrenza): array
    {
        $giorno = $decorrenza->toDateString();
        $ruoli = [];
        foreach (DB::table('anagrafica_immobile')->whereIn('immobile_id', $immobileIds)->where('anagrafica_id', $uscente->anagrafica_id)
            ->where('id', '!=', $uscente->id)->where('tipologia', '!=', $uscente->tipologia)
            ->where(fn ($q) => $q->whereNull('data_inizio')->orWhereDate('data_inizio', '<', $giorno))
            ->where(fn ($q) => $q->whereNull('data_fine')->orWhereDate('data_fine', '>=', $giorno))
            ->get(['immobile_id', 'tipologia']) as $r) {
            $ruoli[(int) $r->immobile_id][$r->tipologia] = true;
        }
        // U3 (decisione 59, 1.11.0-beta.43): contano anche i passaggi dello stesso giorno già registrati. Lo stesso giorno vale
        // l'ordine di registrazione, e questo passaggio non è ancora registrato: chi vende il 30/9 la nuda proprietà e poi, lo
        // stesso giorno, la metà piena ha già ceduto la nuda (la sua riga è chiusa il 29/9 e non è più fra quelle in vigore).
        // Prima la seconda vendita portava a chi comprava anche la quota già venduta con la prima.
        $precedenti = Subentro::whereIn('immobile_id', $immobileIds)->where('anagrafica_uscente_id', $uscente->anagrafica_id)
            ->whereDate('decorrenza', '<=', $giorno)->get();
        $righeUscenti = DB::table('anagrafica_immobile')->whereIn('id', $precedenti->pluck('riga_uscente_id')->filter())->pluck('tipologia', 'id');
        foreach ($precedenti as $p) {
            // Rilievo S-R3: un passaggio registrato prima della beta.37 non ha il sottotipo nel registro. Seconda revisione (M2-3):
            // l'estinzione salva come chi entra il primo nudo proprietario, quindi si riconosce dalla tipologia, «proprietario»
            // (come `StoricoTitolarita::sottotipo`), non da chi entra.
            $ceduto = $p->riservaUsufrutto() || ($p->tipo_passaggio === 'usufrutto' && ! $p->estinzioneUsufrutto())
                ? $p->tipologia
                : ($righeUscenti[(int) $p->riga_uscente_id] ?? null);
            if ($ceduto !== null && $ceduto !== $uscente->tipologia) {
                $ruoli[(int) $p->immobile_id][$ceduto] = true;
            }
        }

        return array_map('array_keys', $ruoli);
    }

    /** Rilievo D4: il passaggio «come la voce» da cui è nato l'usufrutto che si estingue, se c'è. */
    private function usufruttoNatoComeLaVoce(?TitolaritaImmobile $usufrutto): ?Subentro
    {
        if ($usufrutto === null || $usufrutto->tipologia !== 'usufruttuario') {
            return null;
        }
        $origine = Subentro::origineDellUsufrutto((int) $usufrutto->id, (int) $usufrutto->immobile_id);

        return $origine?->ordinariaComeLaVoce() ? $origine : null;
    }

    /** Decisione 31.5: la scelta sull'ordinaria si fa alla costituzione e alla riserva d'usufrutto, non all'estinzione. */
    private function sceltaSullOrdinaria(string $tipo, array $dati): bool
    {
        return ($tipo === 'usufrutto' && ($dati['sottotipo'] ?? 'costituzione') !== 'estinzione') || $this->riserva($tipo, $dati);
    }

    /**
     * La scelta dal modulo. Alla costituzione e alla riserva la richiesta la vuole (rilievo A3): il ripiego sulla legge
     * (art. 1004 c.c.) vale solo per i passaggi in cui la scelta non si fa.
     */
    private function sceltaOrdinaria(array $dati): string
    {
        return ($dati['ordinaria_dopo_atto'] ?? null) === Subentro::ORDINARIA_COME_LA_VOCE ? Subentro::ORDINARIA_COME_LA_VOCE : Subentro::ORDINARIA_ALL_USUFRUTTUARIO;
    }

    /**
     * Decisioni 31.5 e 31.6 (1.11.0-beta.41): chi paga l'ordinaria dal giorno dell'atto. La legge (art. 1004 c.c.) è già
     * proposta; scegliendola, le voci sul «Proprietario» delle gestioni ordinarie passano all'«Usufruttuario», tutte spuntate
     * salvo quelle che l'amministratore toglie (`voci_da_tenere`), con le altre unità in usufrutto che la voce tocca. Con
     * «come la voce» il conguaglio segue la voce e le voci non si toccano.
     *
     * @param list<int> $immobileIds
     * @return array{applicabile: bool, scelta: ?string, usufruttuario: ?string, nudo: ?string, voci: list<array<string, mixed>>, frasi: list<string>}
     */
    private function bloccoOrdinaria(string $tipo, array $dati, Condominio $condominio, array $immobileIds, ?TitolaritaImmobile $uscente, ?string $nomeUscente, ?string $nomeEntrante, CarbonImmutable $decorrenza): array
    {
        if ($uscente === null || ! $this->sceltaSullOrdinaria($tipo, $dati)) {
            // Rilievo D4: all'estinzione nessuna scelta, ma quella dell'usufrutto che si chiude si eredita e si registra.
            $origine = $tipo === 'usufrutto' ? $this->usufruttoNatoComeLaVoce($uscente) : null;

            return ['applicabile' => false, 'scelta' => null, 'usufruttuario' => null, 'nudo' => null, 'voci' => [], 'frasi' => [], 'frasi_bloccate' => [], 'frasi_altri_usufrutti' => [], 'impronta' => null,
                'ereditata' => $origine === null ? null : ['scelta' => Subentro::ORDINARIA_COME_LA_VOCE, 'subentro_id' => (int) $origine->id, 'decorrenza' => $origine->decorrenza->toDateString()]];
        }
        $scelta = $this->sceltaOrdinaria($dati);
        // Nella costituzione chi esce resta nudo proprietario e chi entra è l'usufruttuario; nella riserva il contrario.
        $usufruttuario = $this->riserva($tipo, $dati) ? $nomeUscente : $nomeEntrante;
        $nudo = $this->riserva($tipo, $dati) ? $nomeEntrante : $nomeUscente;
        $daTenere = array_flip(array_map('intval', $dati['voci_da_tenere'] ?? []));
        // Decisione 31.8: una voce bloccata da un piano approvato non si sposta; si elenca, con la ragione.
        $voci = array_map(fn (array $v) => $v + ['spostata' => $scelta === Subentro::ORDINARIA_ALL_USUFRUTTUARIO && ! $v['bloccata'] && ! isset($daTenere[$v['id']])],
            $this->vociDaSpostare->candidate((int) $condominio->id, $immobileIds, $decorrenza));

        $dal = $this->data($decorrenza);
        $frasi = [];
        $frasiBloccate = [];
        if ($scelta === Subentro::ORDINARIA_ALL_USUFRUTTUARIO) {
            $spostate = array_values(array_filter($voci, fn ($v) => $v['spostata']));
            // Rilievo T-A1 della revisione della Fase 1-ter: senza rate emesse sull'unità non c'è conguaglio, e la frase non lo promette.
            // Con il criterio unico della beta.42 (decisione 34.1): c'è conguaglio se l'unità ha quote in un piano che non si ricalcola più.
            $emesse = \App\Models\Gestionale\PianoRate::immutabiliFra(DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->whereIn('rate_quote.immobile_id', $immobileIds)->distinct()->pluck('rate.piano_rate_id')) !== [];
            // Verifica a video: i piani dopo fanno lo stesso solo per le voci che passano davvero. Rilievo A1 della Fase 1-bis: e
            // solo per le voci di oggi — una voce creata dopo, o di una gestione che si aprirà, parte dal «Proprietario».
            // Rilievo T2-3 della seconda revisione della Fase 1-ter: nella riserva l'ordinaria resta a chi vende e non si conguaglia
            // (il blocco delle rate lo dice): «nel conguaglio» era vero solo per la costituzione.
            $riserva = $this->riserva($tipo, $dati);
            $sulleEmesse = $riserva ? 'restano sue anche sulle rate già emesse, senza conguaglio,' : 'nel conguaglio delle rate già emesse';
            // Se a passare sono solo entrate nessuna spesa passa all'«Usufruttuario»: l'art. 1004 c.c., che riguarda le spese, non si cita.
            $soloEntrate = $spostate !== [] && array_filter($spostate, fn ($v) => ($v['tipo'] ?? 'spesa') !== 'entrata') === [];
            $passano = $soloEntrate ? 'per le entrate che passano all\'«Usufruttuario»' : 'per le voci che passano all\'«Usufruttuario»';
            $chi = $usufruttuario ?? 'chi ha l\'usufrutto';
            $frasi[] = sprintf('Dal %s %s%s Le voci create dopo, e quelle delle gestioni che si apriranno, partono dal «Proprietario»: per darle all\'usufruttuario mettile su «Usufruttuario».', $dal, match (true) {
                $soloEntrate && ! $emesse => sprintf('l\'usufruttuario è %s', $chi),
                $soloEntrate => sprintf('le spese ordinarie sono di %s, usufruttuario', $chi),
                default => sprintf('le spese ordinarie sono di %s, usufruttuario (art. 1004 c.c.)', $chi),
            }, match (true) {
                $soloEntrate && ! $emesse => ': nei piani generati o ricalcolati dopo passano all\'«Usufruttuario» le sole entrate.',
                $emesse && $voci !== [] && count($spostate) === count($voci) => ': ' . $sulleEmesse . ' e, per le voci di oggi, nei piani generati o ricalcolati dopo.',
                $emesse && $spostate !== [] => ': ' . $sulleEmesse . ' e, ' . $passano . ', nei piani generati o ricalcolati dopo.',
                $emesse => ': ' . rtrim($sulleEmesse, ',') . '.',
                $voci !== [] && count($spostate) === count($voci) => ': per le voci di oggi, nei piani generati o ricalcolati dopo.',
                $spostate !== [] => ': ' . $passano . ', nei piani generati o ricalcolati dopo.',
                // Rilievo T2-7: una frase a sé, non un «ma» dopo i due punti.
                default => '. Su questa unità però non ci sono rate emesse da conguagliare e nessuna voce si sposta: in questo passaggio la scelta non cambia niente.',
            });
            if ($spostate !== []) {
                $frasi[] = sprintf('Per i piani che verranno, %s dal «Proprietario» all\'«Usufruttuario»: %s.', count($spostate) === 1 ? 'questa voce passa' : 'queste voci passano', $this->elenco(array_map(fn ($v) => VociDaSpostare::etichetta($v), $spostate)));
                $frasi[] = 'Gli anni già fatti non cambiano: le voci si dividono come prima, e il loro rendiconto resta com\'è.';
                // Una voce di entrata non è sempre un frutto civile (un rimborso, un recupero spese non lo sono): se lo è, come un affitto o un
                // canone, passa per l'art. 984 c.c. e non per l'art. 1004 c.c., che riguarda le spese. Lo dice una frase sua, in forma condizionale.
                $entrate = array_values(array_filter($spostate, fn ($v) => ($v['tipo'] ?? 'spesa') === 'entrata'));
                $spese = array_values(array_filter($spostate, fn ($v) => ($v['tipo'] ?? 'spesa') !== 'entrata'));
                if ($entrate !== []) {
                    $frasi[] = count($entrate) === 1
                        ? sprintf('L\'entrata %s passa all\'«Usufruttuario»: se è un frutto civile, come un affitto o un canone, spetta all\'usufruttuario (art. 984 c.c.; se il titolo dell\'usufrutto dice altro, vale fra le parti); l\'art. 1004 c.c. riguarda le spese.', $this->nomiVoci($entrate))
                        : sprintf('Le entrate %s passano all\'«Usufruttuario»: se sono frutti civili, come un affitto o un canone, spettano all\'usufruttuario (art. 984 c.c.; se il titolo dell\'usufrutto dice altro, vale fra le parti); l\'art. 1004 c.c. riguarda le spese.', $this->nomiVoci($entrate));
                }
                $altre = collect($spese)->flatMap(fn ($v) => $v['altre_unita'])->groupBy('immobile_id');
                if ($altre->isNotEmpty()) {
                    $frasi[] = sprintf('Una voce vale per tutta la tabella: cambia chi paga anche su %s, dal nudo proprietario all\'usufruttuario. Dove non c\'è usufrutto paga il proprietario, come prima.', $this->elenco($altre->map(function (Collection $u) {
                        $importo = $u->sum(fn ($x) => (int) ($x['importo'] ?? 0));

                        return sprintf('%s (%s)%s', $u->first()['immobile'], $u->first()['usufruttuari'], $importo !== 0 ? sprintf(', %s nell\'ultimo piano', MoneyHelper::format($importo)) : '');
                    })->values()->all()));
                }
                // Per un'entrata l'importo dell'ultimo piano non si scrive: è un credito, e il segno meno non dice niente a chi legge.
                $altreEntrate = collect($entrate)->flatMap(fn ($v) => $v['altre_unita'])->groupBy('immobile_id');
                if ($altreEntrate->isNotEmpty()) {
                    $frasi[] = sprintf('Un\'entrata vale per tutta la tabella: cambia chi la riceve anche su %s, dal nudo proprietario all\'usufruttuario. Dove non c\'è usufrutto la riceve il proprietario, come prima.',
                        $this->elenco($altreEntrate->map(fn (Collection $u) => sprintf('%s (%s)', $u->first()['immobile'], $u->first()['usufruttuari']))->values()->all()));
                }
            }
            // Decisioni 31.8 e 31.9, testi della revisione della Fase 1-ter (T-A1, T-B1, T-B2): il rimedio vero dipende dal piano che
            // blocca la voce. Con rate a giornale la scelta passa dal conguaglio (nella riserva l'ordinaria resta a chi vende), e
            // spostare la voce non serve. Senza, non c'è conguaglio e il piano ricalcolato seguirebbe la voce rimasta sul
            // «Proprietario»: la scelta non lo raggiunge, e lo si dice. Un piano straordinario da fatture tiene la voce sul
            // «Proprietario» per i piani ordinari. Seconda revisione (T2-1, T2-2): si classifica per piano, non per voce — una voce
            // bloccata da piani di casi diversi ha una frase sua, che nomina ogni piano con il suo caso e non promette il rimedio.
            $caso = fn (array $p) => $p['da_fatture'] ? 'fatture' : ($p['a_giornale'] ? 'giornale' : 'senza');
            $casi = fn (array $v) => collect($v['piani_bloccanti'] ?? [])->map($caso)->unique()->values()->all();
            $bloccate = collect($voci)->filter(fn ($v) => $v['bloccata']);
            $senzaGiornale = $bloccate->filter(fn ($v) => $casi($v) === ['senza']);
            $conGiornale = $bloccate->filter(fn ($v) => $casi($v) === ['giornale']);
            $daFatture = $bloccate->filter(fn ($v) => $casi($v) === ['fatture']);
            $miste = $bloccate->diffKeys($senzaGiornale)->diffKeys($conGiornale)->diffKeys($daFatture);
            $una = fn (Collection $vv) => $vv->count() === 1;
            $nomiPiani = fn (Collection $vv) => $vv->flatMap(fn ($v) => $v['piani_bloccanti'] ?? [])->pluck('nome')->unique()->values();
            // «nel piano «A»» / «nei piani «A» e «B»», e l'aggettivo che si accorda.
            $nel = function (Collection $vv, string $uno, string $piu) use ($nomiPiani) {
                $nomi = $nomiPiani($vv);

                return $nomi->count() === 1 ? sprintf('nel piano «%s», %s', $nomi[0], $uno) : sprintf('nei piani %s, %s', $this->elenco($nomi->map(fn ($n) => '«' . $n . '»')->all()), $piu);
            };
            // Ciò che il piano a giornale lascia o dà: l'ordinaria per le spese, «l'entrata di quella voce» per un'entrata.
            $conGiornaleVale = function (array $tipi, bool $una) use ($riserva, $usufruttuario, $dal): string {
                $cosa = in_array('entrata', $tipi, true) ? $this->ordinariaOEntrata($tipi, $una) : 'l\'ordinaria';

                return $riserva
                    ? sprintf('%s resta %s, che resta usufruttuario, anche sulle quote ancora in bozza, e non si conguaglia', $cosa, FrasiObbligati::a($usufruttuario ?? 'chi vende'))
                    : sprintf('il conguaglio dà %s %s dal %s, anche sulle quote ancora in bozza', FrasiObbligati::a($usufruttuario ?? 'chi ha l\'usufrutto'), $cosa, $dal);
            };
            if ($senzaGiornale->isNotEmpty()) {
                $unPiano = $nomiPiani($senzaGiornale)->count() === 1;
                $frasiBloccate[] = sprintf('%s %s %s: %s, non c\'è conguaglio, e generato o ricalcolato %s darà dal %s %s %s, nudo proprietario: la scelta non lo raggiunge. Per applicarla, prima di registrare il passaggio %s: con il passaggio %s; poi %s.',
                    $una($senzaGiornale) ? 'La voce' : 'Le voci', $this->nomiVociConTipo($senzaGiornale->values()->all()) . ($una($senzaGiornale) ? ' è' : ' sono'),
                    $nel($senzaGiornale, 'approvato e ancora senza niente a giornale', 'approvati e ancora senza niente a giornale'),
                    $una($senzaGiornale) ? 'non si sposta' : 'non si spostano', $unPiano ? 'il piano' : 'ogni piano', $dal, $this->ordinariaOEntrata($senzaGiornale->pluck('tipo')->all(), $una($senzaGiornale)), FrasiObbligati::a($nudo ?? 'il nudo proprietario'),
                    $unPiano ? 'riporta il piano in bozza dalla sua pagina' : 'riporta in bozza, dalla loro pagina, tutti questi piani',
                    $una($senzaGiornale) ? 'la voce si sposterà' : 'le voci si sposteranno', $unPiano ? 'riapprova il piano e ricalcolalo' : 'riapprovali e ricalcolali');
            }
            if ($conGiornale->isNotEmpty()) {
                $frasiBloccate[] = sprintf('%s %s %s: %s, e per %s non serve: %s. %s sul «Proprietario» per i piani che verranno in questa gestione.',
                    $una($conGiornale) ? 'La voce' : 'Le voci', $this->nomiVociConTipo($conGiornale->values()->all()) . ($una($conGiornale) ? ' è' : ' sono'),
                    $nel($conGiornale, 'che non si ricalcola più', 'che non si ricalcolano più'),
                    $una($conGiornale) ? 'non si sposta' : 'non si spostano', $nomiPiani($conGiornale)->count() === 1 ? 'quel piano' : 'quei piani', $conGiornaleVale($conGiornale->pluck('tipo')->all(), $una($conGiornale)), $una($conGiornale) ? 'Resta' : 'Restano');
            }
            if ($daFatture->isNotEmpty()) {
                $frasiBloccate[] = sprintf('%s %s nelle fatture %s: %s sul «Proprietario», e nei piani ordinari generati o ricalcolati %s %s, nudo proprietario.',
                    $una($daFatture) ? 'La voce' : 'Le voci', $this->nomiVociConTipo($daFatture->values()->all()) . ($una($daFatture) ? ' è' : ' sono'),
                    str_replace(['nel piano', 'nei piani'], ['del piano straordinario', 'dei piani straordinari'], $nel($daFatture, 'approvato', 'approvati')),
                    $una($daFatture) ? 'resta' : 'restano', $una($daFatture) ? 'andrà' : 'andranno', FrasiObbligati::a($nudo ?? 'il nudo proprietario'));
            }
            foreach ($miste as $v) {
                $perCaso = collect($v['piani_bloccanti'] ?? [])->groupBy($caso)->map(fn (Collection $pp) => $this->elenco($pp->pluck('nome')->unique()->map(fn ($n) => '«' . $n . '»')->values()->all()));
                $entrata = ($v['tipo'] ?? 'spesa') === 'entrata';
                $parti = array_values(array_filter([
                    isset($perCaso['giornale']) ? sprintf('%s, che non si ricalcola più: lì %s', $perCaso['giornale'], $conGiornaleVale([$v['tipo'] ?? 'spesa'], true)) : null,
                    isset($perCaso['senza']) ? sprintf('%s, approvato e ancora senza niente a giornale: generato o ricalcolato, darà dal %s %s %s, nudo proprietario', $perCaso['senza'], $dal, $entrata ? 'l\'entrata della voce' : 'l\'ordinaria della voce', FrasiObbligati::a($nudo ?? 'il nudo proprietario')) : null,
                    isset($perCaso['fatture']) ? sprintf('%s, straordinario, nelle sue fatture', $perCaso['fatture']) : null,
                ]));
                // Nessun rimedio: un piano a giornale non torna in bozza, e uno straordinario in bozza sposterebbe anche la sua parte
                // straordinaria (art. 1005).
                $frasiBloccate[] = sprintf('La voce %s è bloccata da più piani — %s. Non si sposta.', $this->nomiVociConTipo([$v]), implode('; ', $parti));
            }
            array_push($frasi, ...$frasiBloccate);
            $tenute = array_values(array_filter($voci, fn ($v) => ! $v['spostata'] && ! $v['bloccata']));
            if ($tenute !== []) {
                $frasi[] = sprintf(count($tenute) === 1 ? 'Resta sul «Proprietario» la voce %s: nei piani che verranno andrà %s, nudo proprietario.' : 'Restano sul «Proprietario» le voci %s: nei piani che verranno andranno %s, nudo proprietario.',
                    $this->nomiVoci($tenute), FrasiObbligati::a($nudo ?? 'il nudo proprietario'));
            }
        } else {
            $frasi[] = sprintf('Dal %s le spese ordinarie seguono la voce: quelle sul «Proprietario» vanno %s, nudo proprietario, le altre %s, usufruttuario. Lo stesso nel conguaglio delle rate già emesse. Le voci non si toccano.', $dal, FrasiObbligati::a($nudo ?? 'il nudo proprietario'), FrasiObbligati::a($usufruttuario ?? 'chi ha l\'usufrutto'));
        }
        // Decisione 33 (1.11.0-beta.42, D-U1): un usufrutto della gestione nato con la scelta opposta, anche finito. In una chiave
        // sua: il modulo mostra delle `frasi` solo la prima, la conclusione, e queste devono vedersi prima della conferma.
        $altriUsufrutti = $this->usufruttiConLaSceltaOpposta($scelta, $voci, $immobileIds, $decorrenza);

        return ['applicabile' => true, 'scelta' => $scelta, 'usufruttuario' => $usufruttuario, 'nudo' => $nudo, 'voci' => $voci, 'frasi' => $frasi,
            // Le frasi delle voci bloccate, che il modulo mostra nel riquadro del lucchetto (rilievo T-B1).
            'frasi_bloccate' => $frasiBloccate,
            'frasi_altri_usufrutti' => $altriUsufrutti,
            // Rilievo S1: il modulo la rimanda con la registrazione, che rifiuta se l'elenco è cambiato nel frattempo.
            'impronta' => VociDaSpostare::impronta($voci), 'ereditata' => null];
    }

    /**
     * Ciò che una voce spostata dà all'usufruttuario: l'ordinaria per una spesa, l'entrata per un'entrata, «l'ordinaria o l'entrata» se
     * le voci sono di tutti e due i tipi.
     *
     * @param list<string> $tipi
     */
    private function ordinariaOEntrata(array $tipi, bool $una): string
    {
        $voce = $una ? 'quella voce' : 'quelle voci';

        $entrate = in_array('entrata', $tipi, true);
        $spese = array_filter($tipi, fn ($t) => $t !== 'entrata') !== [];

        return match (true) {
            $entrate && $spese => 'l\'ordinaria o l\'entrata di ' . $voce,
            $entrate => 'l\'entrata di ' . $voce,
            default => 'l\'ordinaria di ' . $voce,
        };
    }

    /**
     * Decisione 33 (1.11.0-beta.42, domanda D-U1): la scelta sull'ordinaria agisce sulla voce, e la voce vale per tutto l'anno
     * del piano e per tutta la tabella. Un usufrutto della stessa gestione nato con la scelta opposta — anche finito — ne è
     * toccato, e il pannello lo dice prima della conferma (`decide_l_amministratore.md`): il motore non cambia, servirebbero
     * coefficienti datati.
     *
     * - Con la legge: le voci che passano all'«Usufruttuario» vanno all'usufruttuario anche per i giorni di un usufrutto nato
     *   «come dice ogni voce», nei piani generati o ricalcolati dopo (nel rapporto, € 292,60 per 89 giorni che quella scelta
     *   dava al nudo proprietario).
     * - Con «come dice ogni voce»: le voci che un usufrutto nato con la legge ha già spostato sono sull'«Usufruttuario», e la
     *   scelta le dà all'usufruttuario anche qui.
     *
     * Solo gli usufrutti con la scelta registrata (dalla 1.11.0-beta.41): prima la scelta non c'era.
     *
     * @param list<array<string, mixed>> $voci
     * @param list<int> $immobileIds
     * @return list<string>
     */
    private function usufruttiConLaSceltaOpposta(string $scelta, array $voci, array $immobileIds, CarbonImmutable $decorrenza): array
    {
        $frasi = [];
        if ($scelta === Subentro::ORDINARIA_ALL_USUFRUTTUARIO) {
            $spostate = array_values(array_filter($voci, fn ($v) => $v['spostata']));
            if ($spostate === []) {
                return [];
            }
            $associazioni = DB::table('conto_tabella_millesimale as ctm')->join('conti', 'conti.id', '=', 'ctm.conto_id')
                ->join('piani_conti', 'piani_conti.id', '=', 'conti.piano_conto_id')->join('gestioni', 'gestioni.id', '=', 'piani_conti.gestione_id')
                ->whereIn('ctm.id', array_column($spostate, 'id'))->orderBy('conti.nome')
                ->get(['ctm.tabella_id', 'conti.nome as conto', 'conti.tipo as tipo', 'gestioni.id as gestione_id', 'gestioni.nome as gestione', 'gestioni.data_inizio', 'gestioni.data_fine']);
            $perUsufrutto = [];
            foreach ($associazioni as $a) {
                $righe = DB::table('anagrafica_immobile')
                    ->join('anagrafiche', 'anagrafiche.id', '=', 'anagrafica_immobile.anagrafica_id')->join('immobili', 'immobili.id', '=', 'anagrafica_immobile.immobile_id')
                    ->whereIn('anagrafica_immobile.immobile_id', DB::table('quote_tabella')->where('tabella_id', $a->tabella_id)->where('valore', '>', 0)->select('immobile_id'))
                    ->where('anagrafica_immobile.tipologia', 'usufruttuario')
                    ->when($a->data_fine !== null, fn ($q) => $q->where(fn ($q) => $q->whereNull('anagrafica_immobile.data_inizio')->orWhereDate('anagrafica_immobile.data_inizio', '<=', substr((string) $a->data_fine, 0, 10))))
                    ->when($a->data_inizio !== null, fn ($q) => $q->where(fn ($q) => $q->whereNull('anagrafica_immobile.data_fine')->orWhereDate('anagrafica_immobile.data_fine', '>=', substr((string) $a->data_inizio, 0, 10))))
                    ->orderBy('anagrafica_immobile.id')
                    ->get(['anagrafica_immobile.id', 'anagrafica_immobile.immobile_id', 'anagrafica_immobile.data_inizio', 'anagrafica_immobile.data_fine', 'anagrafiche.nome', 'immobili.nome as immobile']);
                foreach ($righe as $r) {
                    if (! (Subentro::origineDellUsufrutto((int) $r->id, (int) $r->immobile_id)?->ordinariaComeLaVoce() ?? false)) {
                        continue;
                    }
                    $perUsufrutto[$r->id . '|' . $a->gestione_id] ??= ['riga' => $r, 'gestione' => $a->gestione, 'voci' => [], 'tipi' => []];
                    $perUsufrutto[$r->id . '|' . $a->gestione_id]['voci'][] = $a->conto;
                    $perUsufrutto[$r->id . '|' . $a->gestione_id]['tipi'][] = $a->tipo;
                }
            }
            foreach ($perUsufrutto as $u) {
                $r = $u['riga'];
                $voci = array_values(array_unique($u['voci']));
                $periodo = $r->data_fine !== null
                    ? sprintf('dal %s al %s', $this->data(CarbonImmutable::parse($r->data_inizio)), $this->data(CarbonImmutable::parse($r->data_fine)))
                    : sprintf('dal %s', $this->data(CarbonImmutable::parse($r->data_inizio)));
                $frasi[] = sprintf('L\'usufrutto di %s su %s, %s, è nato con la scelta «come dice ogni voce»: spostando %s sull\'«Usufruttuario», i piani della gestione «%s» generati o ricalcolati dopo daranno %s %s, usufruttuario, anche per i giorni di quell\'usufrutto, e non più al nudo proprietario. Per lasciarla al nudo proprietario, togli la spunta alla voce qui sopra.',
                    $r->nome, $r->immobile, $periodo, $this->elenco($voci), $u['gestione'], $this->ordinariaOEntrata($u['tipi'], count($voci) === 1), FrasiObbligati::a($r->nome));
            }

            return $frasi;
        }

        // «Come dice ogni voce»: le voci che un usufrutto nato con la legge ha spostato, ancora sull'«Usufruttuario», in una
        // tabella di questa unità e in una gestione aperta il giorno dell'atto.
        $tabelle = DB::table('quote_tabella')->whereIn('immobile_id', $immobileIds)->where('valore', '>', 0)->pluck('tabella_id')->map(fn ($id) => (int) $id)->all();
        $unitaDelleTabelle = DB::table('quote_tabella')->whereIn('tabella_id', $tabelle)->where('valore', '>', 0)->pluck('immobile_id')->unique()->all();
        $origini = Subentro::with('immobile')->whereIn('immobile_id', $unitaDelleTabelle)
            ->whereIn('tipo_passaggio', ['usufrutto', 'vendita'])->orderBy('decorrenza')->orderBy('id')->get()
            ->filter(fn (Subentro $s) => ($s->registro['ordinaria_dopo_atto'] ?? null) === Subentro::ORDINARIA_ALL_USUFRUTTUARIO && ! empty($s->registro['voci_spostate']));
        foreach ($origini as $origine) {
            $ids = array_map(fn ($v) => (int) ($v['id'] ?? 0), $origine->registro['voci_spostate']);
            $voci = DB::table('conto_tabella_millesimale as ctm')->join('conti', 'conti.id', '=', 'ctm.conto_id')
                ->join('piani_conti', 'piani_conti.id', '=', 'conti.piano_conto_id')->join('gestioni', 'gestioni.id', '=', 'piani_conti.gestione_id')
                ->whereIn('ctm.id', $ids)->whereIn('ctm.tabella_id', $tabelle)
                ->where(fn ($q) => $q->whereNull('gestioni.data_fine')->orWhereDate('gestioni.data_fine', '>=', $decorrenza->toDateString()))
                ->whereExists(fn ($q) => $q->from('conto_tabella_ripartizioni')->whereColumn('conto_tabella_ripartizioni.conto_tabella_millesimale_id', 'ctm.id')->where('soggetto', 'usufruttuario'))
                ->orderBy('conti.nome')->get(['conti.nome as nome', 'conti.tipo as tipo']);
            $tipi = $voci->pluck('tipo')->unique()->values()->all();
            $voci = $voci->pluck('nome')->unique()->values()->all();
            if ($voci === []) {
                continue;
            }
            $chi = $origine->riservaUsufrutto() ? ($origine->registro['nomi']['uscente'] ?? null) : ($origine->registro['nomi']['entrante'] ?? null);
            $una = count($voci) === 1;
            $cl = $una ? 'la' : 'le';
            $entrate = in_array('entrata', $tipi, true);
            $spese = array_filter($tipi, fn ($t) => $t !== 'entrata') !== [];
            $verbo = match (true) {
                $entrate && $spese => "$cl paga o $cl riceve",
                $entrate => "$cl riceve",
                default => "$cl paga",
            };
            $frasi[] = sprintf('%s %s %s già sull\'«Usufruttuario» dall\'usufrutto di %s su %s, nato il %s con la legge: con «come dice ogni voce» %s l\'usufruttuario anche qui, perché è il ruolo che la voce dice oggi.',
                $una ? 'La voce' : 'Le voci', $this->elenco($voci), $una ? 'è' : 'sono', $chi ?? 'chi l\'aveva', $origine->immobile?->nome ?? 'un\'unità', $this->data($origine->decorrenza), $verbo);
        }

        return $frasi;
    }

    /**
     * Decisione 28.5 (rilievo B1 della Fase 1-bis): i piani ancora ricalcolabili le cui righe di riparto danno a chi vende
     * voci **ordinarie** chieste al «Proprietario» (lo è anche una voce senza coefficienti), su una competenza che arriva
     * alla decorrenza: ricalcolati dopo la riserva, dal giorno dell'atto le darebbero al nudo proprietario. Un piano senza
     * righe di riparto (anteriore alla beta.29) non dice niente, e l'avviso non si scrive.
     *
     * Le voci bloccate (31.8, 31.9) a parte: `bloccati_qui` se le blocca solo questo piano, `bloccati_altrove` se le blocca
     * anche, o soltanto, un altro (rilievo T-B2).
     *
     * Le voci si nominano per nome; se fra quelle di un elenco c'è un'entrata, tutte con la loro etichetta (`VociDaSpostare::etichetta()`),
     * e `tipi` dice di quali tipi sono, perché il cancello scelga le parole giuste («l'ordinaria» o «l'entrata»).
     *
     * @param list<int> $pianoIds
     * @return list<array{nome: string, conti: list<string>, per_scelta: list<string>, bloccati_qui: list<string>, bloccati_altrove: list<string>, tipi: array{conti: list<string>, per_scelta: list<string>, bloccati_qui: list<string>, bloccati_altrove: list<string>}}>
     */
    private function vociOrdinarieAlNudo(array $pianoIds, int $anagraficaId, array $immobileIds, CarbonImmutable $decorrenza, array $contiSpostati = [], array|bool $perScelta = []): array
    {
        // Rilievo A5 della Fase 1-bis: le voci che vanno al nudo proprietario per la scelta del passaggio — tutte con «come
        // dice ogni voce», quelle a cui si è tolta la spunta con la legge — si dicono a parte, senza il consiglio di spostarle.
        $diScelta = fn ($r) => $perScelta === true || in_array((int) $r->conto_id, is_array($perScelta) ? $perScelta : [], true);

        if ($pianoIds === [] || $immobileIds === []) {
            return [];
        }

        $righe = DB::table('righe_riparto')
            ->join('piani_rate', 'piani_rate.id', '=', 'righe_riparto.piano_rate_id')
            ->join('gestioni', 'gestioni.id', '=', 'piani_rate.gestione_id')
            ->leftJoin('conti', 'conti.id', '=', 'righe_riparto.conto_id')
            ->whereIn('righe_riparto.piano_rate_id', $pianoIds)
            ->where('righe_riparto.anagrafica_id', $anagraficaId)
            ->whereIn('righe_riparto.immobile_id', $immobileIds)
            ->where('righe_riparto.tipo', 'riparto')
            ->where('righe_riparto.ruolo_richiesto', 'proprietario')
            // Decisione 31.5: le voci che questo passaggio sposta all'«Usufruttuario» non vanno più al nudo proprietario.
            ->whereNotIn('righe_riparto.conto_id', $contiSpostati)
            ->where(fn ($q) => $q->whereNull('righe_riparto.competenza_al')->orWhereDate('righe_riparto.competenza_al', '>=', $decorrenza->toDateString()))
            ->orderBy('piani_rate.id')->orderBy('righe_riparto.id')
            ->get(['piani_rate.id', 'piani_rate.nome', 'gestioni.tipo', 'gestioni.nome as gestione_nome', 'conti.tipo as tipo_conto', 'righe_riparto.conto_nome', 'righe_riparto.tabella_nome', 'righe_riparto.conto_id'])
            ->filter(fn ($r) => NaturaGestione::daStringa($r->tipo) === NaturaGestione::Ordinaria);
        // Chi blocca le voci, proposte o no.
        $bloccatiDa = $this->vociDaSpostare->bloccatiDa($righe->pluck('conto_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all());
        $bloccata = fn ($r) => array_key_exists((int) $r->conto_id, $bloccatiDa);
        $entrata = fn ($r) => ($r->tipo_conto ?? 'spesa') === 'entrata';
        $nomi = function (Collection $c) use ($entrata): array {
            $righe = $c->filter(fn ($r) => $r->conto_nome !== null && $r->conto_nome !== '');

            return $righe->map(fn ($r) => $righe->contains($entrata)
                ? VociDaSpostare::etichetta(['conto' => $r->conto_nome, 'tabella' => $r->tabella_nome, 'gestione' => $r->gestione_nome, 'tipo' => $r->tipo_conto])
                : $r->conto_nome)->unique()->values()->all();
        };
        $tipi = fn (Collection $c) => $c->filter(fn ($r) => $r->conto_nome !== null && $r->conto_nome !== '')->map(fn ($r) => $entrata($r) ? 'entrata' : 'spesa')->unique()->values()->all();

        return $righe->groupBy('id')
            ->map(function (Collection $righe) use ($diScelta, $bloccatiDa, $bloccata, $nomi, $tipi) {
                $pianoId = (int) $righe->first()->id;
                $libere = $righe->reject($diScelta);
                $soloQui = fn ($r) => ($bloccatiDa[(int) $r->conto_id] ?? []) === [$pianoId];
                $conti = $libere->reject($bloccata);
                $perScelta = $righe->filter($diScelta);
                $bloccatiQui = $libere->filter(fn ($r) => $bloccata($r) && $soloQui($r));
                $bloccatiAltrove = $libere->filter(fn ($r) => $bloccata($r) && ! $soloQui($r));

                return [
                    'nome' => (string) $righe->first()->nome,
                    'conti' => $nomi($conti),
                    'per_scelta' => $nomi($perScelta),
                    'bloccati_qui' => $nomi($bloccatiQui),
                    'bloccati_altrove' => $nomi($bloccatiAltrove),
                    'tipi' => ['conti' => $tipi($conti), 'per_scelta' => $tipi($perScelta), 'bloccati_qui' => $tipi($bloccatiQui), 'bloccati_altrove' => $tipi($bloccatiAltrove)],
                ];
            })
            ->values()->all();
    }

    // --- Riferimento e blocco 1 ------------------------------------------------------------------

    private function fraseRiferimento(string $tipo, array $dati, ?string $uscente, ?string $entrante, CarbonImmutable $fino, CarbonImmutable $dal, Collection $proprietari, ?TitolaritaImmobile $nudo): string
    {
        $finoAl = DateHelper::giornoDetto($fino, 'al');
        $dalA = DateHelper::giornoDetto($dal, 'dal');
        $dalAMaiuscolo = ucfirst($dalA);

        return match ($tipo) {
            'vendita' => $this->riserva($tipo, $dati)
                ? sprintf('%s risulterà proprietario pieno fino %s compreso; %s usufruttuario. %s nudo proprietario %s.', $uscente, $finoAl, $dalA, $entrante ?? 'Chi entra', $dalA)
                : sprintf('%s risulterà titolare fino %s compreso. %s %s.', $uscente, $finoAl, $entrante ?? 'Chi entra', $dalA),
            'inizio_locazione' => sprintf('%s %s risulterà inquilino %s.', $this->fraseProprietariRestano($proprietari), $entrante ?? 'Chi entra', $dalA),
            'fine_locazione' => match (true) {
                $entrante !== null => sprintf('%s risulterà inquilino fino %s compreso. %s %s.', $uscente, $finoAl, $entrante, $dalA),
                // Punto 5 della lista della .50 (rilievo 4): con un altro inquilino quel giorno l'unità non resta sfitta.
                $this->altriInquilini !== [] => sprintf('%s risulterà inquilino fino %s compreso. %s %s.', $uscente, $finoAl, $dalAMaiuscolo, $this->restanoInquilini(false)),
                default => sprintf('%s risulterà inquilino fino %s compreso. L\'unità resta sfitta %s.', $uscente, $finoAl, $dalA),
            },
            'usufrutto' => ($dati['sottotipo'] ?? 'costituzione') === 'estinzione' && ! empty($dati['accrescimento'])
                ? sprintf('%s risulterà usufruttuario fino %s compreso. %s il suo usufrutto si accresce %s, e la nuda proprietà resta nuda.', $uscente, $finoAl, $dalAMaiuscolo, FrasiObbligati::a($this->elencoUsufruttuari()))
                : (($dati['sottotipo'] ?? 'costituzione') === 'estinzione'
                ? sprintf('%s risulterà usufruttuario fino %s compreso. %s %s %s.', $uscente, $finoAl, $dalAMaiuscolo, $this->elencoNudi($nudo), $this->tornaPieno())
                : sprintf('%s risulterà proprietario pieno fino %s compreso; %s nudo proprietario. %s usufruttuario %s.', $uscente, $finoAl, $dalA, $entrante ?? 'Chi entra', $dalA)),
            // Decisione 65 (1): il defunto fino al giorno prima del decesso, gli eredi dal giorno del decesso. Nella successione tardiva (decisione 1143) gli
            // eredi entrano dal primo giorno del primo esercizio non approvato dopo il decesso (1407), e il giorno prima non è quello del decesso: lo dice la frase dell'atto.
            'successione' => ($dati['data_atto'] ?? null) !== null
                ? sprintf('%s risulterà titolare fino %s compreso. %s %s.', $uscente, $finoAl, $this->elencoEredi(), $dalA)
                : sprintf('%s risulterà titolare fino %s compreso, il giorno prima del decesso. %s %s.', $uscente, $finoAl, $this->elencoEredi(), $dalA),
            default => '',
        };
    }

    /**
     * «su questa unità», o — se fra le quote contate ce n'è una di una pertinenza spuntata — «sull'unità e sulle pertinenze spuntate» (Coda 252,
     * le tre frasi con il box spuntato): «12 quote su questa unità» con sei quote del box diceva una cifra che non era dell'unità.
     *
     * @param Collection<int, array<string, mixed>> $quote le rate emesse contate, con `immobile_id`
     */
    private function sullUnita(Collection $quote): string
    {
        return $quote->every(fn (array $q) => (int) $q['immobile_id'] === $this->unitaPrincipale) ? 'su questa unità' : 'sull\'unità e sulle pertinenze spuntate';
    }

    /**
     * Punto 5 della lista della .50: «resta inquilino Dora», «restano inquilini Dora e Pia», con la quota per il blocco 1. Chi entra il
     * giorno stesso non resta: «è inquilino Luca».
     */
    private function restanoInquilini(bool $conLaQuota): string
    {
        // Rilievo della ripresa (punto 5): chi c'era già il giorno prima «resta» inquilino; chi entra il giorno stesso «è» inquilino.
        $parti = [];
        $soloLui = count($this->altriInquilini) === 1;
        foreach ([false, true] as $entra) {
            $gruppo = array_values(array_filter($this->altriInquilini, fn (array $i) => (bool) ($i['entra'] ?? false) === $entra));
            if ($gruppo === []) {
                continue;
            }
            $uno = count($gruppo) === 1;
            $nomi = array_map(fn (array $i) => $conLaQuota && ! $soloLui ? sprintf('%s (%s %%)', $i['nome'], $this->quota($i['quota'])) : $i['nome'], $gruppo);
            $verbo = $entra ? ($uno ? 'è inquilino' : 'sono inquilini') : ($uno ? 'resta inquilino' : 'restano inquilini');
            $parti[] = sprintf('%s%s %s%s', $entra && $parti !== [] ? 'ed ' : '', $verbo, $this->elenco($nomi),
                $conLaQuota && $soloLui ? sprintf(', al %s %%', $this->quota($gruppo[0]['quota'])) : '');
        }

        return implode(', ', $parti);
    }

    /** Chi resta sull'unità quando comincia una locazione: i proprietari, o, con una nuda proprietà o un usufrutto, ogni titolare con il suo diritto. */
    private function fraseProprietariRestano(Collection $proprietari): string
    {
        $nomi = $proprietari->map(fn ($t) => $t->anagrafica?->nome)->filter()->values();
        // Coda 1248: chi ha la nuda proprietà non è il proprietario, e l'usufruttuario resta anche lui: la frase dice il diritto di ciascuno.
        $diritti = ['proprietario' => 'piena proprietà', 'nuda_proprietario' => 'nuda proprietà', 'usufruttuario' => 'usufrutto'];
        if ($this->titolari->contains(fn ($t) => $t->tipologia !== 'proprietario')) {
            $conIlDiritto = $this->titolari->filter(fn ($t) => $t->anagrafica !== null)
                ->sortBy(fn ($t) => array_search($t->tipologia, array_keys($diritti), true))
                ->map(fn ($t) => sprintf('%s (%s)', $t->anagrafica->nome, $diritti[$t->tipologia]))->values()->all();

            return sprintf(count($conIlDiritto) === 1 ? 'Resta %s.' : 'I titolari restano %s.', $this->elenco($conIlDiritto));
        }

        return match ($nomi->count()) {
            0 => 'Nessun proprietario risulta oggi su questa unità.',
            1 => sprintf('Il proprietario resta %s.', $nomi[0]),
            default => sprintf('I proprietari restano %s.', $this->elenco($nomi->all())),
        };
    }

    private function blocco1(string $tipo, array $dati, Immobile $immobile, ?string $uscente, ?string $entrante, string $ruolo, string $quota, CarbonImmutable $fino, CarbonImmutable $dal, Collection $proprietari, ?TitolaritaImmobile $nudo): array
    {
        // Il giorno con la preposizione («fino all'8 luglio 2026 compreso», «dall'11 agosto 2026»), come nella frase accanto alla data (`fraseRiferimento`).
        $finoAl = DateHelper::giornoDetto($fino, 'al');
        $dalA = DateHelper::giornoDetto($dal, 'dal');
        $dalAMaiuscolo = ucfirst($dalA);
        $frasi = [];

        switch ($tipo) {
            case 'vendita':
                if ($this->riserva($tipo, $dati)) {
                    // Riserva d'usufrutto (decisione 28): lo specchio della costituzione.
                    $frasi[] = sprintf('%s risulterà proprietario pieno fino %s compreso e usufruttuario %s, sulla stessa quota.', $uscente, $finoAl, $dalA);
                    $frasi[] = sprintf('%s risulterà nudo proprietario %s, al %s %%.', $entrante ?? 'Chi entra', $dalA, $quota);
                    break;
                }
                $frasi[] = sprintf('%s risulterà titolare fino %s compreso. %s %s, come %s al %s %%.', $uscente, $finoAl, $entrante ?? 'Chi entra', $dalA, $ruolo, $quota);
                break;
            case 'inizio_locazione':
                $frasi[] = sprintf('%s risulterà inquilino %s, al %s %%.', $entrante ?? 'Chi entra', $dalA, $quota);
                // Giro stretto della .50 (G20): sulle pertinenze spuntate la registrazione scrive chi entra al 100 % (`applicaAllaPertinenza`),
                // qualunque sia la quota sull'unità: il pannello dice la quota di ciascuna unità.
                $sullePertinenze = $immobile->pertinenze()->whereIn('id', array_map('intval', (array) ($dati['pertinenze'] ?? [])))->pluck('nome')
                    ->map(fn ($n) => '«' . $n . '»')->values()->all();
                if ($sullePertinenze !== []) {
                    $frasi[] = sprintf('%s %s %s risulterà inquilino %s, al %s %%.', count($sullePertinenze) === 1 ? 'Sulla pertinenza' : 'Sulle pertinenze',
                        $this->elenco($sullePertinenze), $entrante ?? 'chi entra', $dalA, $this->quota(100));
                }
                $frasi[] = $this->fraseProprietariRestano($proprietari) . ' La locazione si aggiunge, non sostituisce.';
                if (! empty($dati['data_fine_locazione'])) {
                    $frasi[] = sprintf('La data di fine (%s) è una scadenza, non un automatismo: il programma non chiude la locazione da solo.', $this->data($dati['data_fine_locazione']));
                }
                break;
            case 'fine_locazione':
                $frasi[] = sprintf('%s risulterà inquilino fino %s compreso.', $uscente, $finoAl);
                $frasi[] = match (true) {
                    $entrante !== null => sprintf('%s inquilino %s, al %s %%.', $entrante, $dalA, $quota),
                    // Punto 5 della lista della .50 (rilievo 4): chi resta inquilino quel giorno, con la quota.
                    $this->altriInquilini !== [] => sprintf('%s %s.', $dalAMaiuscolo, $this->restanoInquilini(true)),
                    default => sprintf('L\'unità resta sfitta %s: nessun inquilino risulterà registrato.', $dalA),
                };
                break;
            case 'usufrutto':
                if (($dati['sottotipo'] ?? 'costituzione') === 'estinzione' && ! empty($dati['accrescimento'])) {
                    // 1.11.0-beta.44: l'usufrutto di chi muore va agli usufruttuari che restano, in proporzione alla loro quota.
                    $frasi[] = sprintf('%s risulterà usufruttuario fino %s compreso.', $uscente, $finoAl);
                    // Rilievo L12 della Fase 1-bis: le parti come le scrive la registrazione, in centesimi di punto con i resti maggiori.
                    $parti = MoneyHelper::ripartisciPerQuote((int) round((float) $dati['quota'] * 100), $this->usufruttuari->mapWithKeys(fn (TitolaritaImmobile $t) => [(int) $t->id => (float) $t->quota])->all());
                    foreach ($this->usufruttuari as $t) {
                        $frasi[] = sprintf('%s risulterà usufruttuario %s al %s %%, con la sua parte dell\'usufrutto di %s.', $t->anagrafica?->nome ?? '?', $dalA,
                            $this->quota(round((float) $t->quota + ((int) ($parti[(int) $t->id] ?? 0)) / 100, 2)), $uscente);
                    }
                    $frasi[] = 'La nuda proprietà resta nuda: nessun nudo proprietario torna pieno.';
                } elseif (($dati['sottotipo'] ?? 'costituzione') === 'estinzione') {
                    $frasi[] = sprintf('%s risulterà usufruttuario fino %s compreso.', $uscente, $finoAl);
                    $frasi[] = sprintf('%s %s %s.', $this->elencoNudi($nudo, 'Il nudo proprietario'), $this->tornaPieno('risulterà'), $dalA);
                    // Rilievo T12 della Fase 1-bis della .43: con un altro usufrutto in corso è la regola di legge quando l'atto non dice
                    // altro; l'accrescimento all'altro usufruttuario arriva con la successione.
                    if ($this->altroUsufrutto) {
                        // Fase 5 della .44: con la nuda di più nudi proprietari la casella non c'è (decisione 67, punto 2), e la frase non la
                        // può indicare: dice la strada a mano, come la scheda del modulo.
                        $riga = $dati['riga_uscente'] ?? null;
                        $frasi[] = $riga instanceof TitolaritaImmobile && self::nudiDistintiIl($riga, $dal)->count() > 1
                            ? 'È la regola di legge quando l\'atto non dice altro: se l\'atto prevede che l\'usufrutto si accresca all\'altro usufruttuario, o è un legato di usufrutto congiunto, con la nuda di più nudi proprietari non si registra da qui, e le righe si correggono a mano da «Modifica associazione».'
                            : 'È la regola di legge quando l\'atto non dice altro: se l\'atto prevede che l\'usufrutto si accresca all\'altro usufruttuario, o è un legato di usufrutto congiunto, spunta «L\'usufrutto si accresce all\'altro usufruttuario».';
                        // DS1 (Fase 1-bis della .47): il programma non chiede chi torna pieno perché la nuda è una sola, in comune, e lo dice;
                        // la nuda già divisa fra loro da un testamento o da una divisione non sta nei dati, e la strada è a mano.
                        if ($this->nudaEreditata !== null) {
                            $frasi[] = sprintf('La nuda proprietà di %s viene da una nuda sola, passata loro con la successione%s: è in comune, e la parte dell\'usufrutto che finisce torna piena a ciascuno per la sua quota. Se un testamento o una divisione hanno dato a ciascuno la nuda di una parte precisa, registra l\'estinzione a mano da «Modifica associazione».',
                                $this->elenco($this->nudi->map(fn (TitolaritaImmobile $t) => $t->anagrafica?->nome)->filter()->unique()->values()->all()),
                                $this->nudaEreditata === 'successione' ? '' : ' e con le vendite registrate dopo');
                        }
                    }
                } else {
                    $frasi[] = sprintf('%s risulterà proprietario pieno fino %s compreso e nudo proprietario %s.', $uscente, $finoAl, $dalA);
                    $frasi[] = sprintf('%s risulterà usufruttuario %s, al %s %%.', $entrante ?? 'Chi entra', $dalA, $quota);
                }
                break;
            case 'successione':
                // Decisione 65: gli eredi nello stesso ruolo del defunto, ogni erede per la sua quota; chi era già titolare con quel
                // ruolo somma la quota ereditata alla sua (decisione A).
                $frasi[] = sprintf('%s risulterà titolare fino %s compreso, il giorno prima del decesso.', $uscente, $finoAl);
                $frasi[] = count($this->eredi) === 1
                    ? sprintf('%s %s, come %s al %s %%.', $this->elencoEredi(), $dalA, $ruolo, $quota)
                    // Rilievo AMM-3 del giro sulle correzioni: chi riceve l'unità per legato non è un erede.
                    : sprintf(! empty($dati['legato']) ? '%s, come %s, %s: ognuno per la sua quota, in comunione.' : '%s, come %s, %s: ogni erede per la sua quota, in comunione.', $dalAMaiuscolo, $ruolo, $this->elencoEredi());
                foreach ($this->eredi as $e) {
                    if ($immobile->titolarita()->where('anagrafica_id', (int) $e['anagrafica']->id)->where('tipologia', $dati['tipologia'])->get()->contains(fn (TitolaritaImmobile $t) => $t->inCorsoIl($fino) && $t->data_fine === null)) {
                        $frasi[] = sprintf(! empty($dati['legato']) ? '%s è già %s di questa unità: la quota ricevuta si somma alla sua.' : '%s è già %s di questa unità: la quota ereditata si somma alla sua.', $e['anagrafica']->nome, $ruolo);
                    }
                }
                if (! empty($dati['legato'])) {
                    $frasi[] = sprintf('È un legato: chi riceve l\'unità non eredita il patrimonio di %s.', $uscente);
                }
                break;
        }

        // Le pertinenze collegate: quelle spuntate seguono, quelle non spuntate restano dove sono, e
        // si dice (D5 di pertinenze: verso il condominio conta il titolo, non la presunzione).
        $tutte = $immobile->pertinenze()->get();
        if ($tutte->isNotEmpty() && in_array($tipo, ['vendita', 'usufrutto', 'successione'], true)) {
            $scelte = $tutte->whereIn('id', $dati['pertinenze'] ?? []);
            $escluse = $tutte->whereNotIn('id', $dati['pertinenze'] ?? []);
            if ($scelte->isNotEmpty()) {
                $frasi[] = sprintf('Il passaggio si applica anche a: %s.', $this->elenco($scelte->pluck('nome')->all()));
            }
            if ($escluse->isNotEmpty()) {
                // La successione passa tutto il patrimonio: una pertinenza lasciata fuori ha bisogno della sua. Rilievo L7 della Fase 1-bis:
                // «la sua successione» si leggeva come quella che si sta registrando; rilievo GC16 del giro e UE5 dell'ultima revisione: un solo
                // «:», e l'invito solo se la pertinenza è anche del defunto (le pertinenze collegate possono essere di altri).
                $frasi[] = $tipo === 'successione'
                    ? sprintf('%s: il passaggio non %s tocca; %s', $this->elenco($escluse->pluck('nome')->all()), $escluse->count() === 1 ? 'la' : 'le',
                        $escluse->count() === 1 ? sprintf('se è anche di %s, registra la successione anche dalla pertinenza.', $uscente ?? 'chi esce')
                            : sprintf('per quelle che sono anche di %s, registra la successione anche da lì.', $uscente ?? 'chi esce'))
                    : sprintf('%s: il passaggio non %s tocca, %s %s.',
                        $this->elenco($escluse->pluck('nome')->all()),
                        $escluse->count() === 1 ? 'la' : 'le',
                        $escluse->count() === 1 ? 'resta' : 'restano',
                        FrasiObbligati::a($uscente ?? 'chi ne è titolare oggi'));
            }
        }

        return $frasi;
    }

    private function nomiPertinenze(Immobile $immobile, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $immobile->pertinenze()->whereIn('id', $ids)->pluck('nome')->values()->all();
    }

    // --- Blocco 2: le rate già emesse ------------------------------------------------------------

    /**
     * La frase degli addebiti a una persona sola di chi esce sulle unità del passaggio, ancora da versare: «Neri ha addebiti aperti su U1 per
     * € 50,00: restano a suo nome, il passaggio non li sposta.»; nella successione con l'arretrato agli eredi «… passano agli eredi con
     * l'arretrato.», perché l'arretrato li conta ({@see arretrato()}): lì senza gli interessi e le spese senza fattura, che hanno la loro frase
     * ({@see AccessoriAgliEredi::frase()}). Null se non ce ne sono.
     *
     * @param list<int> $immobileIds
     */
    private function addebitiAperti(int $anagraficaId, array $immobileIds, bool $agliEredi = false): ?string
    {
        $perUnita = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
            ->where('piani_rate.natura', \App\Models\Gestionale\PianoRate::NATURA_ADDEBITI)
            ->where('rate_quote.anagrafica_id', $anagraficaId)->whereIn('rate_quote.immobile_id', $immobileIds)
            ->whereColumn('rate_quote.importo_pagato', '<', 'rate_quote.importo')
            ->whereNotIn('rate_quote.id', ($agliEredi ? AccessoriAgliEredi::aperti($anagraficaId, $immobileIds)->pluck('id')->all() : []) ?: [0])
            ->groupBy('rate_quote.immobile_id')
            ->selectRaw('rate_quote.immobile_id as immobile_id, SUM(rate_quote.importo - rate_quote.importo_pagato) as aperto')
            ->get()->mapWithKeys(fn ($r) => [(int) $r->immobile_id => (int) $r->aperto])->filter(fn (int $c) => $c > 0)->all();
        if ($perUnita === []) {
            return null;
        }
        $nomi = Immobile::whereIn('id', array_keys($perUnita))->get()->mapWithKeys(fn (Immobile $i) => [(int) $i->id => trim((string) $i->nome) !== '' ? (string) $i->nome : (string) $i->etichetta])->all();
        ksort($perUnita);
        $dove = $this->elenco(array_map(fn (int $id) => $nomi[$id] ?? 'un\'unità', array_keys($perUnita)));

        return sprintf('%s ha addebiti aperti su %s per %s: %s',
            (string) (Anagrafica::find($anagraficaId)?->nome ?? 'Chi esce'), $dove, MoneyHelper::format((int) array_sum($perUnita)),
            $agliEredi ? 'passano agli eredi con l\'arretrato.' : 'restano a suo nome, il passaggio non li sposta.');
    }

    /**
     * La frase dell'accordo di rientro aperto di chi esce che copre rate delle unità del passaggio: «Neri ha un accordo di rientro aperto su U1, del
     * 15/07/2026: le rate che copre restano a suo nome.» Nella successione con l'arretrato agli eredi l'accordo si chiude per la successione
     * ({@see AccordiDellaSuccessione}), e la frase lo dice. Null se non ce n'è.
     *
     * @param list<int> $immobileIds
     */
    private function accordoAperto(Condominio $condominio, int $anagraficaId, array $immobileIds, bool $agliEredi, \DateTimeInterface $decorrenza): ?string
    {
        $accordi = AccordiDellaSuccessione::daChiudere((int) $condominio->id, $anagraficaId, $immobileIds);
        if ($accordi->isEmpty()) {
            return null;
        }
        $unita = \App\Models\Gestionale\AccordoRientroRata::whereIn('accordo_rientro_id', $accordi->pluck('id'))->whereIn('immobile_id', $immobileIds)->pluck('immobile_id')->unique();
        $nomi = Immobile::whereIn('id', $unita)->orderBy('id')->get()->map(fn (Immobile $i) => trim((string) $i->nome) !== '' ? (string) $i->nome : (string) $i->etichetta)->all();
        $date = $this->elenco($accordi->map(fn ($a) => $a->data_accordo->format('d/m/Y'))->unique()->values()->all());
        $uno = $accordi->count() === 1;

        return sprintf('%s ha %s su %s, del %s: %s',
            (string) (Anagrafica::find($anagraficaId)?->nome ?? 'Chi esce'), $uno ? 'un accordo di rientro aperto' : 'accordi di rientro aperti', $this->elenco($nomi), $date,
            $agliEredi
                ? sprintf('con l\'arretrato agli eredi %s per la successione, dal %s, e il debito che resta passa agli eredi con l\'arretrato, per quota; con ognuno puoi registrare un accordo nuovo.',
                    $uno ? 'l\'accordo si chiude' : 'gli accordi si chiudono', CarbonImmutable::parse($decorrenza)->format('d/m/Y'))
                : 'le rate che copre restano a suo nome.');
    }

    /**
     * Decisione 454: gli accordi di rientro del defunto che la successione con l'arretrato agli eredi chiude, per gli interessi del defunto. Di serie
     * l'accordo che reggeva il giorno prima del decesso resta in regola fino al decesso; l'amministratore può scegliere che valga come una decadenza. La
     * scelta conta solo per un accordo che reggeva: per gli altri la frase dice che i giorni tornano comunque. Senza accordi, niente.
     *
     * @param list<int> $immobileIds
     * @return array{accordi_del_defunto?: list<array{id:int, data_accordo:string, in_regola:bool}>, accordo_del_defunto?: string, frase_accordo_del_defunto?: string}
     */
    private function accordiDelDefunto(Condominio $condominio, int $defuntoId, array $immobileIds, CarbonImmutable $decorrenza, array $dati): array
    {
        $accordi = AccordiDellaSuccessione::perLAnteprima((int) $condominio->id, $defuntoId, $immobileIds, $decorrenza);
        if ($accordi === []) {
            return [];
        }
        $scelta = ($dati['accordo_del_defunto'] ?? null) === \App\Models\Gestionale\AccordoRientro::SUCCESSIONE_DECADENZA
            ? \App\Models\Gestionale\AccordoRientro::SUCCESSIONE_DECADENZA : \App\Models\Gestionale\AccordoRientro::SUCCESSIONE_IN_REGOLA;
        $nome = (string) (Anagrafica::find($defuntoId)?->nome ?? 'il defunto');
        $giorno = fn (array $a) => CarbonImmutable::parse($a['data_accordo'])->format('d/m/Y');
        $inRegola = array_values(array_filter($accordi, fn ($a) => $a['in_regola']));
        $fuori = array_values(array_filter($accordi, fn ($a) => ! $a['in_regola']));
        $frasi = [];
        if ($inRegola !== []) {
            $chi = sprintf('%s di %s del %s', count($inRegola) === 1 ? 'l\'accordo di rientro' : 'gli accordi di rientro', $nome, $this->elenco(array_map($giorno, $inRegola)));
            $uno = count($inRegola) === 1;
            $frasi[] = $scelta === \App\Models\Gestionale\AccordoRientro::SUCCESSIONE_IN_REGOLA
                ? sprintf('Per gli interessi %s %s in regola fino al decesso: nella proposta degli interessi di %s i giorni dell\'accordo restano fuori, e dal %s non ne maturano altri.',
                    $chi, $uno ? 'resta' : 'restano', $nome, $decorrenza->format('d/m/Y'))
                : sprintf('Per gli interessi %s %s come una decadenza dal %s: nella proposta degli interessi di %s tornano anche i giorni dell\'accordo.',
                    $chi, $uno ? 'vale' : 'valgono', $decorrenza->format('d/m/Y'), $nome);
        }
        if ($fuori !== []) {
            $uno = count($fuori) === 1;
            $frasi[] = sprintf('%s di %s del %s non %s in regola al decesso (il calendario è finito con rate non versate): nella proposta degli interessi di %s i giorni '
                . 'dell\'accordo tornano comunque.', $uno ? 'L\'accordo di rientro' : 'Gli accordi di rientro', $nome, $this->elenco(array_map($giorno, $fuori)),
                $uno ? 'era' : 'erano', $nome);
        }

        return ['accordi_del_defunto' => $accordi, 'accordo_del_defunto' => $scelta, 'frase_accordo_del_defunto' => implode(' ', $frasi)];
    }

    /**
     * Decisione 483: gli interessi del defunto dopo il decesso, sulle rate delle unità del passaggio. «Si fermano al decesso»: nella sua proposta degli
     * interessi l'ultimo giorno contato è il giorno prima del decesso, coperte o no da un accordo; «continuano a suo nome»: la proposta continua a contare i
     * giorni. Di serie la prima con l'arretrato agli eredi, la seconda con l'arretrato a nome del defunto, anche con il legato ({@see Subentro::interessiDiSerie()}).
     * La frase dice la scelta con i nomi; le unità solo se il defunto ne ha altre nel condominio, dove la scelta non vale.
     *
     * @param array<string, mixed> $arretrato l'arretrato dell'anteprima, con la sua strada (`scelta`) e il totale
     * @param list<int> $immobileIds
     * @return array{interessi_del_defunto: string, frase_interessi_del_defunto: string}
     */
    private function interessiDelDefunto(Condominio $condominio, int $defuntoId, array $arretrato, array $immobileIds, CarbonImmutable $decorrenza, array $dati): array
    {
        $agliEredi = ($arretrato['scelta'] ?? null) === Subentro::ARRETRATO_AGLI_EREDI;
        $scelta = in_array($dati['interessi_del_defunto'] ?? null, [Subentro::INTERESSI_AL_DECESSO, Subentro::INTERESSI_CONTINUANO], true)
            ? (string) $dati['interessi_del_defunto'] : Subentro::interessiDiSerie($arretrato['scelta'] ?? null);
        $nome = (string) (Anagrafica::find($defuntoId)?->nome ?? 'il defunto');
        $giorno = $decorrenza->format('d/m/Y');
        // Le unità del passaggio, solo se il defunto ha (o ha avuto) altre unità nel condominio: lì la sua proposta non cambia.
        $altre = DB::table('anagrafica_immobile')->join('immobili', 'immobili.id', '=', 'anagrafica_immobile.immobile_id')
            ->where('immobili.condominio_id', $condominio->id)->where('anagrafica_immobile.anagrafica_id', $defuntoId)
            ->whereNotIn('anagrafica_immobile.immobile_id', $immobileIds ?: [0])->exists();
        $unita = $altre ? $this->elenco(Immobile::whereIn('id', $immobileIds ?: [0])->orderBy('id')->get()
            ->map(fn (Immobile $i) => trim((string) $i->nome) !== '' ? (string) $i->nome : (string) $i->etichetta)->all()) : null;
        $eredi = array_values(array_map(fn ($e) => (string) $e['anagrafica']->nome, $this->eredi));
        $aChi = $eredi === [] ? 'agli eredi' : FrasiObbligati::a($this->elenco($eredi));
        $passato = (int) ($arretrato['totale'] ?? 0) > 0 ? 'il debito è passato' : 'l\'arretrato è passato';
        $uno = count($eredi) === 1;

        $frase = match (true) {
            $scelta === Subentro::INTERESSI_AL_DECESSO && $agliEredi => sprintf('Dal %s la proposta degli interessi di %s non conta altri giorni%s: %s %s, e gli interessi li '
                . 'propone la %s posizione, sulle %s rate.', $giorno, $nome, $unita === null ? '' : ' sulle rate di ' . $unita, $passato, $aChi,
                $uno ? 'sua' : 'loro', $uno ? 'sue' : 'loro'),
            $scelta === Subentro::INTERESSI_AL_DECESSO => sprintf('Dal %s la proposta degli interessi di %s non conta altri giorni%s: l\'arretrato resta a suo nome '
                . '(«eredi di %s»), senza interessi dopo il decesso.', $giorno, $nome, $unita === null ? '' : ' sulle rate di ' . $unita, $nome),
            $agliEredi => sprintf('La proposta degli interessi di %s continua a contare i giorni anche dopo il decesso, il %s, sulle sue rate non pagate%s: gli '
                . 'interessi restano a suo nome, anche se %s %s.', $nome, $giorno, $unita === null ? '' : ' di ' . $unita, $passato, $aChi),
            default => sprintf('La proposta degli interessi di %s continua a contare i giorni anche dopo il decesso, il %s, sulle sue rate non pagate%s: l\'arretrato '
                . 'e i suoi interessi restano a suo nome («eredi di %s»).', $nome, $giorno, $unita === null ? '' : ' di ' . $unita, $nome),
        };

        $esito = ['interessi_del_defunto' => $scelta, 'frase_interessi_del_defunto' => $frase];
        // Decisioni 493 e 494 (2): con l'arretrato agli eredi, la card «Gli interessi degli eredi»: le scelte che valgono (quelle cambiate per questa
        // successione, altrimenti le regole del condominio), il riassunto in due righe e le otto voci per «Cambia per questa successione».
        if ($agliEredi && $eredi !== []) {
            $delCondominio = \App\Services\Gestionale\Accessori\RegoleDegliEredi::delCondominio((int) $condominio->id);
            // Seconda prova della beta.12: la successione tiene solo le scelte cambiate; le altre seguono il condominio, anche se cambia dopo.
            $proprie = is_array($dati['interessi_eredi'] ?? null) ? \App\Services\Gestionale\Accessori\RegoleDegliEredi::soloCambiate($dati['interessi_eredi'], $delCondominio) : null;
            $valgono = \App\Services\Gestionale\Accessori\RegoleDegliEredi::unite($proprie ?? [], $delCondominio);
            $esito += [
                'interessi_eredi' => $valgono,
                'interessi_eredi_propri' => $proprie,
                'interessi_eredi_condominio' => $delCondominio,
                'interessi_eredi_voci' => \App\Services\Gestionale\Accessori\RegoleDegliEredi::perLaPagina($valgono),
                'frase_interessi_eredi' => \App\Services\Gestionale\Accessori\RegoleDegliEredi::riassunto($valgono, $nome, $eredi, $decorrenza->format('Y-m-d'), $scelta),
            ];
        }

        return $esito;
    }

    /** @return Collection<int, array{unita: ?string, rata: int, scadenza: string, importo: int, importo_formattato: string, intestatario: string, piano: string}> */
    private function rateEmesse(array $immobileIds): Collection
    {
        return DB::table('rate_quote')
            ->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
            ->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
            ->join('anagrafiche', 'anagrafiche.id', '=', 'rate_quote.anagrafica_id')
            ->leftJoin('immobili', 'immobili.id', '=', 'rate_quote.immobile_id')
            ->whereIn('rate_quote.immobile_id', $immobileIds)
            // Decisione 34 (1.11.0-beta.42): emessa è la rata a giornale, non quella che lo stato dice «emessa».
            ->whereExists(\App\Models\Gestionale\Rata::aGiornale())
            ->where('rate_quote.stato', '!=', 'annullata')
            // Gli addebiti a una persona sola non sono quote che il passaggio riguarda: restano a chi li ha, e una frase loro lo dice.
            ->where(fn ($q) => $q->whereNull('piani_rate.natura')->orWhere('piani_rate.natura', '!=', \App\Models\Gestionale\PianoRate::NATURA_ADDEBITI))
            ->orderBy('rate.data_scadenza')
            ->orderBy('rate.numero_rata')
            ->get([
                'rate.numero_rata', 'rate.data_scadenza', 'rate_quote.importo', 'rate_quote.importo_pagato',
                'rate_quote.anagrafica_id', 'rate_quote.immobile_id', 'anagrafiche.nome as intestatario', 'piani_rate.nome as piano', 'rate_quote.tipo', 'immobili.nome as unita',
            ])
            ->map(fn ($r) => [
                'anagrafica_id' => (int) $r->anagrafica_id,
                'immobile_id' => (int) $r->immobile_id,
                'unita' => $r->unita,
                'rata' => (int) $r->numero_rata,
                'scadenza' => substr((string) $r->data_scadenza, 0, 10),
                'importo' => (int) $r->importo,
                'importo_formattato' => MoneyHelper::format((int) $r->importo),
                'intestatario' => $r->intestatario,
                'piano' => $r->piano,
                'natura' => $r->tipo,
            ]);
    }

    /**
     * Scaduto e non pagato di chi esce, sulle rate emesse di questa unità e delle pertinenze spuntate. Coda 252 (le tre frasi con il box spuntato):
     * prima contava solo la principale; con il box spuntato il passaggio porta con sé anche le sue rate, e la cifra deve contarle e dire la divisione.
     *
     * La cifra è lo scaduto della lettura comune dei debiti (`LetturaDebiti::perPersona`, il giornale), unità per unità: la stessa della
     * situazione debitoria. Fino alla 1.12.0-beta.14 si sommavano le sole quote a debito scadute; dopo una vendita seguita da una ricompra
     * la stessa persona ha sulla stessa rata e unità una quota a debito e la gemella a credito (decisione 25), il giornale le netta, e la
     * somma delle sole quote a debito diceva di più.
     *
     * @param list<int> $immobileIds la principale e le pertinenze spuntate
     */
    private function morosita(Immobile $immobile, int $anagraficaId, array $immobileIds = []): ?array
    {
        $immobileIds = $immobileIds !== [] ? $immobileIds : [(int) $immobile->id];
        $lettura = app(\App\Services\Gestionale\Debiti\LetturaDebiti::class)->perPersona((int) $immobile->condominio_id, $anagraficaId);
        $perUnita = [];
        foreach ($lettura['rate'] as $r) {
            $id = (int) ($r['immobile_id'] ?? 0);
            if ($r['scaduta'] && (int) $r['residuo'] > 0 && in_array($id, array_map('intval', $immobileIds), true)) {
                $perUnita[$id] = ($perUnita[$id] ?? 0) + (int) $r['residuo'];
            }
        }
        $residuo = (int) array_sum($perUnita);

        if ($residuo <= 0) {
            return null;
        }
        // La divisione si dice solo se c'è qualcosa su una pertinenza: «(€ 162,00 sull'unità, € 18,00 su «Box 12»)».
        $divisione = '';
        if (array_diff_key($perUnita, [(int) $immobile->id => true]) !== []) {
            $nomi = Immobile::whereIn('id', array_keys($perUnita))->get()->mapWithKeys(fn (Immobile $i) => [(int) $i->id => trim((string) $i->nome) !== '' ? (string) $i->nome : (string) $i->etichetta])->all();
            ksort($perUnita);
            $pezzi = [];
            foreach ($perUnita as $id => $cent) {
                $pezzi[] = $id === (int) $immobile->id ? sprintf('%s sull\'unità', MoneyHelper::format($cent)) : sprintf('%s su «%s»', MoneyHelper::format($cent), $nomi[$id] ?? 'una pertinenza');
            }
            // La principale per prima, poi le pertinenze nell'ordine dei nomi.
            usort($pezzi, fn (string $x, string $y) => str_contains($x, 'sull\'unità') ? -1 : (str_contains($y, 'sull\'unità') ? 1 : strcmp($x, $y)));
            $divisione = ' (' . implode(', ', $pezzi) . ')';
        }

        return [
            'importo' => $residuo,
            'importo_formattato' => MoneyHelper::format($residuo),
            'intestatario' => Anagrafica::find($anagraficaId)?->nome,
            'divisione' => $divisione,
        ];
    }

    /**
     * Rilievo R2 della Fase 1-bis della .48: le frasi del conguaglio calcolato, divise fra i fatti, che valgono con qualunque scelta (le
     * bozze che passano, quelle che restano a chi esce, i pregressi), e il calcolo, che vale solo se il conguaglio si scrive: ogni frase
     * «Sulla gestione …» e le righe che la continuano. Il calcolo per quota della successione comincia anche lui con «Sulla gestione».
     *
     * @param list<string> $frasi senza la frase d'apertura
     * @return array{0: list<string>, 1: list<string>} i fatti e il calcolo
     */
    private static function dividiLeFrasiDelConguaglio(array $frasi): array
    {
        $fatti = [];
        $calcolo = [];
        $nelCalcolo = false;
        foreach ($frasi as $f) {
            if (str_starts_with($f, 'Sulla gestione')) {
                $nelCalcolo = true;
            } elseif (! preg_match('/^[\s—·]/u', $f)) {
                $nelCalcolo = false;
            }
            if ($nelCalcolo) {
                $calcolo[] = $f;
            } else {
                $fatti[] = $f;
            }
        }

        return [$fatti, $calcolo];
    }

    /**
     * I fatti del conguaglio quando il conguaglio si sceglie (rilievo R2): le bozze che restano a chi esce «si conguagliano qui» solo se
     * il conguaglio si scrive.
     *
     * @param list<string> $frasi
     * @return list<string>
     */
    private static function fattiDelConguaglio(array $frasi): array
    {
        return array_map(fn (string $f) => strtr($f, [
            ' e si conguagliano qui' => ' e, se scrivi il conguaglio, si conguagliano qui',
            ' e si conguaglia qui' => ' e, se scrivi il conguaglio, si conguaglia qui',
        ]), self::dividiLeFrasiDelConguaglio($frasi)[0]);
    }

    /**
     * La frase delle quote emesse su un'unità che il passaggio non riguarda, al singolare o al plurale (Coda 664): una sola quota
     * è «L'altra quota», mai «Le altre 1 quote». Coda 786: le quote di chi esce con lo stesso atto non sono «le altre che restano»,
     * stanno nella parte di chi le ha; se non resta nessun'altra quota, la frase delle altre non compare.
     */
    private function fraseAltreQuote(Collection $altre): string
    {
        [$gemelle, $altre] = $this->quoteDelGruppo($altre);
        $frasi = [];
        if ($altre->isNotEmpty()) {
            $chi = FrasiObbligati::a($this->elenco($altre->pluck('intestatario')->unique()->values()->all()));
            $frasi[] = $altre->count() === 1
                ? sprintf('L\'altra quota emessa su questa unità resta %s: questo passaggio non la riguarda.', $chi)
                : sprintf('Le altre %d quote emesse su questa unità restano %s: questo passaggio non le riguarda.', $altre->count(), $chi);
        }
        if ($gemelle->isNotEmpty()) {
            $frasi[] = $this->fraseQuoteDelGruppo($gemelle);
        }

        return implode(' ', $frasi);
    }

    /** La stessa frase per l'unità senza rate intestate a chi esce: «La quota dell'unità resta a chi l'ha ricevuta (…).» (Coda 664, Coda 786). */
    private function fraseQuoteDellUnita(Collection $altre): string
    {
        [$gemelle, $altre] = $this->quoteDelGruppo($altre);
        $frasi = [];
        if ($altre->isNotEmpty()) {
            $chi = $this->elenco($altre->pluck('intestatario')->unique()->values()->all());
            $frasi[] = $altre->count() === 1
                ? sprintf('La quota dell\'unità resta a chi l\'ha ricevuta (%s).', $chi)
                : sprintf('Le %d quote dell\'unità restano a chi le ha ricevute (%s).', $altre->count(), $chi);
        }
        if ($gemelle->isNotEmpty()) {
            $frasi[] = $this->fraseQuoteDelGruppo($gemelle);
        }

        return implode(' ', $frasi);
    }

    /**
     * Coda 786: le quote emesse intestate a chi esce con lo stesso atto, separate dalle altre.
     *
     * @return array{0: Collection, 1: Collection} le quote delle persone del gruppo, poi le altre
     */
    private function quoteDelGruppo(Collection $altre): array
    {
        if ($this->conChiEsce === []) {
            return [collect(), $altre];
        }
        [$gemelle, $resto] = $altre->partition(fn ($r) => in_array((int) ($r['anagrafica_id'] ?? 0), $this->conChiEsce, true));

        return [$gemelle->values(), $resto->values()];
    }

    /** «Le quote di Marta Acciaioli, che esce con lo stesso atto, sono nella sua parte.» (Coda 786): singolare con una quota di una persona sola. */
    private function fraseQuoteDelGruppo(Collection $gemelle): string
    {
        $nomi = $gemelle->pluck('intestatario')->unique()->values()->all();
        if (count($nomi) === 1) {
            return $gemelle->count() === 1
                ? sprintf('La quota di %s, che esce con lo stesso atto, è nella sua parte.', $nomi[0])
                : sprintf('Le quote di %s, che esce con lo stesso atto, sono nella sua parte.', $nomi[0]);
        }

        return sprintf('Le quote di %s, che escono con lo stesso atto, sono nelle loro parti.', $this->elenco($nomi));
    }

    private function blocco2(string $tipo, array $dati, Collection $tutte, Collection $diChiEsce, Collection $altre, ?array $morosita, ?string $uscente, ?string $entrante, CarbonImmutable $dal, ?TitolaritaImmobile $nudo, array $conguaglio = ['stato' => 'nessuno', 'frasi' => []]): array
    {
        // Le frasi del conguaglio calcolato, senza la sua riga d'apertura (il blocco ne ha già una per tipo).
        $frasiConguaglio = $conguaglio['stato'] === 'calcolato' ? array_slice($conguaglio['frasi'], 1) : [];
        // Rilievo R5 della Fase 1-bis della .42: un piano fermo per un movimento o un conguaglio di prima (decisioni 34.1 e 38) entra
        // nel conguaglio senza nessuna quota a giornale. Lì «nessuna rata emessa, niente da conguagliare» contraddiceva la coppia.
        $nienteAGiornale = $diChiEsce->isEmpty() && $conguaglio['stato'] === 'calcolato';
        if ($tutte->isEmpty() && ! $nienteAGiornale) {
            return ['Nessuna rata emessa su questa unità. Non c\'è niente da conguagliare.'];
        }

        // Nell'usufrutto chi «entra» nel conguaglio non è sempre chi entra nel modulo: nell'estinzione nessuno
        // entra, è il nudo proprietario che torna pieno; nella costituzione chi esce resta come nudo proprietario.
        $estinzione = $tipo === 'usufrutto' && ($dati['sottotipo'] ?? 'costituzione') === 'estinzione';
        // Rilievo T1 della Fase 1-bis della .43: chi esce che torna pieno della sua parte non è la controparte del conguaglio.
        $altriNudi = $this->nudi->reject(fn (TitolaritaImmobile $t) => $this->chiEsce !== null && (int) $t->anagrafica_id === $this->chiEsce)->values();
        $tornaPienoChi = $this->tornaPieno();
        // Rilievo GT1 del giro sulle correzioni: sull'unità il solo nudo è chi esce, ma su una pertinenza c'è un altro nudo e la sua
        // coppia si propone: l'apertura nomina chi riceve le coppie.
        // Rilievo HT3: per persona, non per nome (due omonimi su due pertinenze sono due persone).
        $nomiDelleCoppie = collect($conguaglio['coppie'] ?? [])->unique('anagrafica_entrante_id')->pluck('entrante_nome')->filter()->values()->all();
        if ($estinzione) {
            $entrante = $altriNudi->count() === $this->nudi->count() ? $this->elencoNudi($nudo)
                : $this->elenco($altriNudi->map(fn (TitolaritaImmobile $t) => $t->anagrafica?->nome ?? '?')->all());
            if ($altriNudi->count() !== $this->nudi->count()) {
                $tornaPienoChi = $altriNudi->count() > 1 ? 'tornano proprietari pieni' : 'torna proprietario pieno';
            }
            if ($altriNudi->isEmpty() && $nomiDelleCoppie !== []) {
                $entrante = $this->elenco($nomiDelleCoppie);
                $tornaPienoChi = count($nomiDelleCoppie) > 1 ? 'tornano proprietari pieni' : 'torna proprietario pieno';
            }
        }

        $frasi = [];
        // Un conguaglio calcolato senza nessuna coppia: nella vendita l'apertura non annuncia «due righe di saldo» che non ci
        // sono, e le frasi del conguaglio dicono perché (rilievo F3-3 della revisione della Fase 1-ter). Nell'usufrutto l'apertura
        // spiega anche la regola dell'ordinaria e la scelta, e si toglie solo quando il conguaglio è fermo.
        $senzaCoppie = $conguaglio['stato'] === 'calcolato' && collect($conguaglio['coppie'] ?? [])->every(fn ($c) => (int) ($c['importo'] ?? 0) === 0);
        // Decisione 72: nella successione con l'arretrato a nome del defunto e delle coppie il conguaglio si sceglie (rilievo R2).
        $scelta = $this->sceltaDelConguaglio($tipo, $dati, $conguaglio);
        if ($tipo === 'inizio_locazione') {
            // DL3 (1.11.0-beta.47): su un piano che non si ricalcola più le rate restano a chi le ha, e la parte dell'inquilino dal
            // giorno dell'inizio la regolano il proprietario e l'inquilino con il prospetto degli oneri accessori (decisione 25, D11).
            // Con più piani si dice piano per piano: il nuovo inquilino riceve le voci solo in quelli che si ricalcolano ancora.
            $frase = sprintf('Le %d quote già emesse %s non si toccano: restano intestate %s.', $tutte->count(), $this->sullUnita($tutte), $this->frasiObbligati->a($this->elenco($tutte->pluck('intestatario')->unique()->values()->all())));
            if ($this->pianiRicalcolabiliQui !== [] || $this->pianiFermi === []) {
                $frase .= sprintf(' Dal %s le voci a carico dell\'inquilino verranno intestate %s%s.', $this->data($dal), $this->frasiObbligati->a($entrante ?? 'chi entra'),
                    $this->pianiFermi === [] ? '' : ' nei piani che si ricalcolano ancora (' . $this->nomiDeiPiani($this->pianiRicalcolabiliQui) . ')');
            }
            // Giro sulle correzioni della .47: piano per piano, di chi è la parte dell'inquilino dal giorno dell'inizio — il prospetto solo
            // per le righe di ripiego; l'inquilino di prima (il cambio in due passi, decisione 32), il coinquilino e il rinnovo a parte.
            $frasi[] = trim($frase . ' ' . implode(' ', $this->frasiDeiPianiFermi($dal, $entrante ?? 'chi entra')));
        } elseif ($tipo === 'fine_locazione') {
            if ($diChiEsce->isEmpty() && ! $nienteAGiornale) {
                $frasi[] = sprintf('Nessuna rata emessa è intestata %s: non c\'è niente da conguagliare. Le altre quote dell\'unità restano a chi le ha ricevute.', $this->frasiObbligati->a((string) $uscente));
            } elseif ($conguaglio['stato'] === 'calcolato') {
                $cambioRegolato = $entrante !== null ? $this->cambioRegolatoDiChiEsce($dati) : null;
                $regolati = $cambioRegolato !== null ? self::pianiDopoUnRegolato($conguaglio) : [];
                $soloRegolati = count($regolati) === collect($conguaglio['quote'] ?? [])->filter(fn ($q) => (int) ($q['entrante'] ?? 0) !== 0)->pluck('piano')->unique()->count();
                // Rilievo R4 della Fase 1-bis della .42: con il conguaglio fermo (decisione 40) l'apertura non annuncia due righe che
                // non ci sono. Decisione 77 (1.11.0-beta.50): il conguaglio della locazione si sceglie, come quello della successione
                // (rilievo R2 della .48): l'apertura dice le due strade, e le frasi del calcolo vanno in `frasi_del_conguaglio`.
                // Coda 245 (1.11.0-beta.55): dove la locazione continua con un coinquilino la coppia è della regola del piano, e la sua frase
                // (`RegolaDelPiano::frasePannello`) dice le cifre e le due strade; le coppie dei giorni dopo l'uscita (le unità senza
                // coinquilino) restano con la frase di sempre, sulle loro sole cifre.
                $deiGiorni = array_values(array_filter($conguaglio['coppie'] ?? [], fn ($c) => ($c['regola'] ?? null) !== 'piano'));
                $delPiano = $this->frasiDelPiano === [] ? '' : ' ' . implode(' ', $this->frasiDelPiano);
                $frasi[] = match (true) {
                    $senzaCoppie => 'Le rate già emesse non si toccano.' . $delPiano,
                    $scelta && $entrante === null && $deiGiorni === [] => 'Le rate già emesse non si toccano.' . $delPiano,
                    $scelta && $entrante === null => sprintf('Le rate già emesse non si toccano. Se scrivi il conguaglio, i giorni dopo l\'uscita di %s (%s) passano a chi paga al posto dell\'inquilino, %s: le righe del conguaglio entrano nei saldi e sommano a zero, sulla gestione di ciascun piano, con la quota divisa in proporzione ai giorni. Se non lo scrivi, nei saldi non si scrive niente: i giorni dopo l\'uscita restano nelle rate di %s, e le parti li regolano fra loro con il prospetto degli oneri accessori.',
                        $uscente, MoneyHelper::format(abs((int) array_sum(array_column($deiGiorni, 'importo')))), self::chiRiceveInParole($deiGiorni), $uscente) . $delPiano,
                    // Coda 245: il cambio d'inquilino sull'anello di una fine con la regola del piano dice la regola del piano, non i giorni.
                    $scelta && $entrante !== null && $this->frasiDelCambio !== [] && $deiGiorni === [] => 'Le rate già emesse non si toccano. ' . implode(' ', $this->frasiDelCambio),
                    // Coda 245: il cambio con la regola del piano in alcune unità e i giorni nelle altre (il box spuntato): le prime hanno la loro frase, e la frase dei giorni dice le
                    // sole unità dei giorni, con la loro cifra. Dopo un cambio regolato fra le parti resta la frase di sotto.
                    $scelta && $entrante !== null && $this->frasiDelCambio !== [] && $regolati === []
                        => 'Le rate già emesse non si toccano. ' . implode(' ', $this->frasiDelCambio) . ' ' . $this->fraseDeiGiorniDelCambio($conguaglio, $deiGiorni, (string) $uscente, $entrante),
                    // Coda 252.4 (1.11.0-beta.51): con un'entrata che nei giorni di chi entra supera la spesa la sua parte è un credito (`totale_entrante`
                    // negativo): «un credito di € 209,26 dei giorni dopo l'uscita passa a Marco», non «€ 209,26 passano».
                    $scelta => sprintf('Le rate già emesse non si toccano. Se scrivi il conguaglio, le sue righe fra %s e %s, che entra come inquilino, entrano nei saldi e sommano a zero, sulla gestione di ciascun piano: la quota è divisa in proporzione ai giorni, e %s dei giorni dopo l\'uscita %s %s. Se non lo scrivi, nei saldi non si scrive niente: i giorni dopo l\'uscita restano nelle rate di %s, %s',
                        $uscente, $entrante ?? 'chi entra', (int) ($conguaglio['totale_entrante'] ?? 0) < 0 ? 'un credito di ' . MoneyHelper::format(abs((int) $conguaglio['totale_entrante'])) : MoneyHelper::format(abs((int) ($conguaglio['totale_entrante'] ?? 0))),
                        (int) ($conguaglio['totale_entrante'] ?? 0) < 0 ? 'passa' : 'passano', $this->frasiObbligati->a($entrante ?? 'chi entra'),
                        // G5: dopo un cambio regolato fra le parti le rate sono di chi era uscito con quel cambio, non di chi esce adesso.
                        $regolati !== [] && $soloRegolati ? (string) ($cambioRegolato->registro['nomi']['uscente'] ?? $cambioRegolato->uscente?->nome ?? $uscente) : $uscente,
                        $regolati !== [] ? $this->rimborsoDopoUnRegolato($conguaglio, (string) $uscente, $entrante ?? 'chi entra', $regolati, $cambioRegolato)
                            : $this->rimborsoSenzaScrivere($conguaglio, (string) $uscente, $entrante ?? 'chi entra')),
                    default => sprintf('Le rate già emesse non si toccano. Il conguaglio fra %s e %s, che entra come inquilino, è proposto come due righe di saldo che sommano a zero, sulla gestione di ciascun piano: la quota è divisa in proporzione ai giorni.', $uscente, $entrante ?? 'chi entra'),
                };
                array_push($frasi, ...($scelta ? self::fattiDelConguaglio($frasiConguaglio) : $frasiConguaglio));
            } else {
                // Decisione 79 (2): dove la locazione continua con un coinquilino le voci non «tornano» a chi paga al posto dell'inquilino;
                // la frase della fermata, più sotto, dice la cifra.
                $frasi[] = sprintf('Le rate già emesse non si toccano: le %d quote intestate %s (%s) restano sue.%s', $diChiEsce->count(), $this->frasiObbligati->a((string) $uscente), MoneyHelper::format((int) $diChiEsce->sum('importo')),
                    match (true) {
                        $this->unitaConCoinquilino !== [] => '',
                        // Giro stretto della .50 (il ripiego della .47): senza nessuno al posto dell'inquilino le voci restano scoperte.
                        $this->frasiObbligati->aChi($this->alPosto) === 'al proprietario' => ' Nessuno sta al posto dell\'inquilino dopo l\'uscita: dalla prossima generazione le voci a carico dell\'inquilino restano scoperte.',
                        default => sprintf(' Dalla prossima generazione le voci a carico dell\'inquilino tornano %s.', $this->frasiObbligati->aChi($this->alPosto)),
                    });
            }
        } elseif ($diChiEsce->isEmpty() && ! $nienteAGiornale) {
            $frasi[] = sprintf('Nessuna rata emessa è intestata %s: non c\'è niente da conguagliare fra chi esce e chi entra. %s', $this->frasiObbligati->a((string) $uscente), $this->fraseQuoteDellUnita($altre));
        } elseif ($estinzione && ! empty($dati['accrescimento'])) {
            // 1.11.0-beta.44: l'usufrutto si accresce agli usufruttuari che restano; la nuda resta nuda. Coda 455 (6a): con un netto di entrata anche l'art. 984 c.c.
            $frasi[] = $senzaCoppie
                ? 'Le rate già emesse non si toccano.'
                : sprintf('Le rate già emesse non si toccano. Il conguaglio fra %s e %s, a cui l\'usufrutto si accresce, è proposto come righe di saldo che sommano a zero, sulla gestione di ciascun piano: la quota ordinaria divisa in proporzione ai giorni (%s), la quota straordinaria resta al nudo proprietario (art. 1005 c.c.).', $uscente, $this->elencoUsufruttuari(),
                    self::nettoDiEntrata($conguaglio) ? self::SPESE_E_ENTRATE : 'art. 1004 c.c.');
            array_push($frasi, ...$frasiConguaglio);
            if ($altre->isNotEmpty()) {
                $frasi[] = $this->fraseAltreQuote($altre);
            }
        } elseif ($estinzione && $this->nudi->isNotEmpty() && $altriNudi->isEmpty() && $nomiDelleCoppie === []) {
            // Il solo nudo è chi esce: torna pieno, e non c'è niente da conguagliare.
            $frasi[] = sprintf('Le rate già emesse non si toccano. %s torna proprietario pieno: le quote dal %s restano a suo nome, senza conguaglio.', $uscente, $this->data($dal));
        } elseif ($tipo === 'usufrutto' && $senzaCoppie && ! empty($conguaglio['non_risolte'])) {
            $frasi[] = 'Le rate già emesse non si toccano.';
            array_push($frasi, ...$frasiConguaglio);
        } elseif ($tipo === 'usufrutto') {
            $frasi[] = $estinzione
                ? (! empty($conguaglio['ordinaria_per_voce_dal'])
                    // Rilievo D4: l'usufrutto è nato «come dice ogni voce»; le voci sul «Proprietario» erano già del nudo proprietario.
                    ? sprintf('Le rate già emesse non si toccano. Il conguaglio fra %s e %s, che %s, è proposto come due righe di saldo che sommano a zero, sulla gestione di ciascun piano: l\'ordinaria segue la voce, per la scelta «come dice ogni voce» del passaggio del %s — le voci sul «Proprietario» sono già del nudo proprietario, le altre divise in proporzione ai giorni —, e la quota straordinaria resta al nudo proprietario (art. 63 disp. att. c.c.; art. 1005 c.c.).', $uscente, $entrante, $tornaPienoChi, $this->data(CarbonImmutable::parse($conguaglio['ordinaria_per_voce_dal'])))
                    : sprintf('Le rate già emesse non si toccano. Il conguaglio fra %s e %s, che %s, è proposto come due righe di saldo che sommano a zero, sulla gestione di ciascun piano: la quota ordinaria divisa in proporzione ai giorni, la quota straordinaria resta al nudo proprietario (art. 63 disp. att. c.c.; artt. 1004-1005 c.c.%s).', $uscente, $entrante, $tornaPienoChi,
                        // Coda 455 (6a): con un netto di entrata le entrate dei giorni dell'usufrutto, se sono frutti civili, seguono l'art. 984 c.c.
                        self::nettoDiEntrata($conguaglio) ? '; per le entrate, se sono frutti civili, art. 984 c.c.' : ''))
                : ($this->sceltaOrdinaria($dati) === Subentro::ORDINARIA_COME_LA_VOCE
                    // Decisione 31.5: «come dice ogni voce».
                    ? sprintf('Le rate già emesse non si toccano. Il conguaglio fra %s, che resta come nudo proprietario, e %s è proposto come due righe di saldo che sommano a zero, sulla gestione di ciascun piano: l\'ordinaria segue la voce, come hai scelto — le voci che non sono sul «Proprietario» divise in proporzione ai giorni (dal %s all\'usufruttuario), quelle sul «Proprietario» restano al nudo proprietario —, e la quota straordinaria resta al nudo proprietario (art. 1005 c.c.).', $uscente, $entrante ?? 'chi entra', $this->data($dal))
                    // Coda 455 (6a): l'art. 1004 c.c. riguarda le spese; con un netto di entrata la frase dice anche l'art. 984 c.c. dei frutti civili.
                    : sprintf('Le rate già emesse non si toccano. Il conguaglio fra %s, che resta come nudo proprietario, e %s è proposto come due righe di saldo che sommano a zero, sulla gestione di ciascun piano: la quota ordinaria divisa in proporzione ai giorni (dal %s all\'usufruttuario%s), la quota straordinaria resta al nudo proprietario (art. 1005 c.c.).', $uscente, $entrante ?? 'chi entra', $this->data($dal),
                        self::nettoDiEntrata($conguaglio) ? ': ' . self::SPESE_E_ENTRATE : ', art. 1004 c.c.'));
            array_push($frasi, ...$frasiConguaglio);
            if ($altre->isNotEmpty()) {
                $frasi[] = $this->fraseAltreQuote($altre);
            }
        } elseif ($this->riserva($tipo, $dati)) {
            // Testi T5 della Fase 1-bis: la straordinaria segue la competenza — la delibera, o quella dichiarata sulla fattura
            // (decisione 26) —; l'art. 1005 c.c. dice di chi è dal giorno dell'atto, non quale data conta.
            $frasi[] = sprintf($this->sceltaOrdinaria($dati) === Subentro::ORDINARIA_COME_LA_VOCE
                // Decisione 31.5: «come dice ogni voce».
                ? 'Le rate già emesse non si toccano. %s resta usufruttuario; l\'ordinaria segue la voce, come hai scelto: le voci sul «Proprietario» passano dal giorno dell\'atto a chi compra la nuda proprietà, le altre restano sue. La quota straordinaria va a chi era titolare alla data della delibera o, se la fattura dichiara la competenza, si divide per giorni su quella; dal %s il titolare è %s, nudo proprietario (art. 1005 c.c.). Dove serve, il conguaglio è proposto come due righe di saldo che sommano a zero, sulla gestione di ciascun piano.'
                : 'Le rate già emesse non si toccano. %s resta usufruttuario e continua a dovere la quota ordinaria (art. 1004 c.c.): l\'ordinaria non si conguaglia. La quota straordinaria va a chi era titolare alla data della delibera o, se la fattura dichiara la competenza, si divide per giorni su quella; dal %s il titolare è %s, nudo proprietario (art. 1005 c.c.). Dove serve, il conguaglio è proposto come due righe di saldo che sommano a zero, sulla gestione di ciascun piano.', $uscente, $this->data($dal), $entrante ?? 'chi entra');
            array_push($frasi, ...$frasiConguaglio);
            if ($altre->isNotEmpty()) {
                $frasi[] = $this->fraseAltreQuote($altre);
            }
        } elseif ($tipo === 'successione' && ! $senzaCoppie) {
            // Decisione 65 (4): il conguaglio per giorni della vendita, con il debito di chi entra diviso fra gli eredi per quota.
            // Nessuna sentenza citata: la regola della straordinaria è quella della vendita, letta dalla legge.
            // Rilievo L8 della Fase 1-bis: nella nuda proprietà l'ordinaria resta all'usufruttuario, e il conguaglio è della sola straordinaria.
            // Rilievo R2 della Fase 1-bis della .48: quando il conguaglio si sceglie (decisione 72) l'apertura è al condizionale — «è
            // proposto» è la proposta di partenza che la decisione toglie — e dice anche l'altra strada. Nel legato la quota ordinaria va a
            // chi riceve l'unità, che non è un erede.
            $aChi = ! empty($dati['legato'])
                ? 'a chi riceve l\'unità' . (count($this->eredi) > 1 ? ', divisa per quota' : '')
                : 'agli eredi, divisa per quota';
            $straordinaria = 'la quota straordinaria va a chi era titolare alla data della delibera o, se la fattura dichiara la competenza, si divide per giorni su quella';
            // Decisione di Vincenzo del 10/10/2026 (dubbio della lente testi del giro stretto): nella nuda proprietà l'ordinaria segue la
            // voce (decisione 29.2). Con una voce ordinaria sul «Proprietario» il piano la dava al nudo proprietario, e il conguaglio ha
            // coppie anche sull'ordinaria: «la quota ordinaria resta all'usufruttuario» sarebbe falso. Lo dice il dato, non una scelta nuova.
            $ordinarie = collect($conguaglio['per_gestione'] ?? [])->reject(fn ($g) => ($g['natura'] ?? null) === NaturaGestione::Straordinaria->value)
                ->pluck('gestione_id')->map(fn ($id) => (int) $id)->all();
            $ordinariaDelNudo = ($dati['tipologia'] ?? null) === 'nuda_proprietario'
                && collect($conguaglio['coppie'] ?? [])->contains(fn ($c) => (int) ($c['importo'] ?? 0) !== 0 && in_array((int) ($c['gestione_id'] ?? 0), $ordinarie, true));
            $segueLaVoce = sprintf('l\'ordinaria segue la voce: le voci sul «Proprietario» erano a carico di %s, nudo proprietario, e dal %s vanno %s%s. La legge (art. 1004 c.c.) dà l\'ordinaria all\'usufruttuario: per i piani che verranno la si segue spostando la voce su «Usufruttuario», che vale per tutta la tabella.',
                $uscente, $this->data($dal), ! empty($dati['legato']) ? 'a chi riceve l\'unità' : 'agli eredi', count($this->eredi) > 1 ? ', divise per quota' : '');
            $frasi[] = match (true) {
                $ordinariaDelNudo && $scelta => sprintf('Le rate già emesse non si toccano. Se scrivi il conguaglio, le sue righe fra %s da una parte e %s dall\'altra entrano nei saldi e sommano a zero sulla gestione di ciascun piano: la straordinaria è di chi era titolare alla data della delibera o, se la fattura dichiara la competenza, si divide per giorni su quella; %s Se non lo scrivi, nei saldi non si scrive niente.',
                    $uscente, $this->elencoEredi(), $segueLaVoce),
                $ordinariaDelNudo => sprintf('Le rate già emesse non si toccano. Il conguaglio fra %s e %s è proposto come righe di saldo che sommano a zero sulla gestione di ciascun piano: la straordinaria è di chi era titolare alla data della delibera o, se la fattura dichiara la competenza, si divide per giorni su quella; %s',
                    $uscente, $this->elencoEredi(), $segueLaVoce),
                // Rilievo GC14 del giro sulle correzioni: il soggetto di ogni frase detto per intero.
                // Rilievo AMM-8 del giro sulle correzioni: il soggetto detto («le sue righe»), senza due «e» di fila dopo l'elenco degli
                // eredi; e l'altra strada senza «la posizione resta com'è», che con le bozze passate comunque non è vero.
                ($dati['tipologia'] ?? null) === 'nuda_proprietario' && $scelta => sprintf('Le rate già emesse non si toccano. Se scrivi il conguaglio, le sue righe fra %s da una parte e %s dall\'altra riguardano solo la quota straordinaria, ed entrano nei saldi e sommano a zero sulla gestione di ciascun piano: la straordinaria è di chi era titolare alla data della delibera o, se la fattura dichiara la competenza, si divide per giorni su quella. La quota ordinaria resta all\'usufruttuario (art. 1004 c.c.). Se non lo scrivi, nei saldi non si scrive niente.',
                    $uscente, $this->elencoEredi()),
                ($dati['tipologia'] ?? null) === 'nuda_proprietario' => sprintf('Le rate già emesse non si toccano. Il conguaglio fra %s e %s riguarda solo la quota straordinaria, ed è proposto come righe di saldo che sommano a zero sulla gestione di ciascun piano: la straordinaria è di chi era titolare alla data della delibera o, se la fattura dichiara la competenza, si divide per giorni su quella. La quota ordinaria resta all\'usufruttuario (art. 1004 c.c.).',
                    $uscente, $this->elencoEredi()),
                $scelta => sprintf('Le rate già emesse non si toccano. Se scrivi il conguaglio, le sue righe fra %s da una parte e %s dall\'altra entrano nei saldi e sommano a zero, sulla gestione di ciascun piano: la quota ordinaria dal %s va %s; %s. Se non lo scrivi, nei saldi non si scrive niente.',
                    $uscente, $this->elencoEredi(), $this->data($dal), $aChi, $straordinaria),
                default => sprintf('Le rate già emesse non si toccano. Il conguaglio fra %s e %s è proposto come righe di saldo che sommano a zero, sulla gestione di ciascun piano: la quota ordinaria dal %s va %s; %s.',
                    $uscente, $this->elencoEredi(), $this->data($dal), $aChi, $straordinaria),
            };
            // Rilievo R2: le frasi del calcolo valgono solo se il conguaglio si scrive, e quando si sceglie vanno in una chiave a parte
            // (`frasi_del_conguaglio`, la mette insieme `frasiDelConguaglio()`): qui restano i fatti, che valgono con qualunque scelta.
            array_push($frasi, ...($scelta ? self::fattiDelConguaglio($frasiConguaglio) : $frasiConguaglio));
            if ($altre->isNotEmpty()) {
                $frasi[] = $this->fraseAltreQuote($altre);
            }
        } elseif ($senzaCoppie) {
            $frasi[] = 'Le rate già emesse non si toccano.';
            array_push($frasi, ...$frasiConguaglio);
            if ($altre->isNotEmpty()) {
                $frasi[] = $this->fraseAltreQuote($altre);
            }
        } else {
            // Testi T5 (cantiere C6): come nella riserva, la straordinaria segue la competenza — la delibera, o quella dichiarata
            // sulla fattura, che la divide per giorni (decisione 26) —, non «per intero» alla data della delibera.
            $frasi[] = sprintf('Le rate già emesse non si toccano. Il conguaglio fra %s e %s è proposto come due righe di saldo che sommano a zero, sulla gestione di ciascun piano: la quota ordinaria è divisa in proporzione ai giorni; la quota straordinaria va a chi era titolare alla data della delibera o, se la fattura dichiara la competenza, si divide per giorni su quella (art. 63 disp. att. c.c.).', $uscente, $entrante ?? 'chi entra');
            array_push($frasi, ...$frasiConguaglio);
            if ($altre->isNotEmpty()) {
                $frasi[] = $this->fraseAltreQuote($altre);
            }
        }

        if ($nienteAGiornale && isset($frasi[0])) {
            // Rilievo R5 e punto 8 della ripresa: l'apertura dice il fatto vero al posto di «Le rate già emesse non si toccano», una
            // volta sola per tutti i rami, con la ragione di ogni piano.
            $perche = collect($conguaglio['quote'] ?? [])->pluck('piano_rate_id')->unique()
                ->map(fn ($id) => \App\Models\Gestionale\PianoRate::find((int) $id))->filter()
                ->map(fn ($piano) => ($f = $piano->fraseDelFermo(delGruppo: $this->passaggiGemelli)) !== null ? sprintf('il piano «%s» %s', $piano->nome, $f) : null)->filter()->values()->all();
            // Rilievo T-F del terzo giro: con più piani fermi la frase va al plurale.
            // Rilievo AMM-4 del giro sulle correzioni: quando il conguaglio si sceglie, le quote si conguagliano solo se lo scrivi.
            $qui = $scelta ? ', se scrivi il conguaglio,' : '';
            $frasi[0] = sprintf(count($perche) > 1
                ? 'Nessuna rata di questa unità è ancora a giornale, ma %s: non si ricalcolano più, e%s le loro quote si conguagliano qui.'
                : 'Nessuna rata di questa unità è ancora a giornale, ma %s: non si ricalcola più, e%s le sue quote si conguagliano qui.', $perche !== [] ? implode('; ', $perche) : 'il piano non si riscrive più', $qui)
                . preg_replace('/^Le rate già emesse non si toccano[.:]?/u', '', $frasi[0]);
        }

        if ($morosita !== null) {
            // Nella successione lo scaduto del defunto è dentro l'arretrato (decisione 65, 2): agli eredi, o a suo nome.
            $frasi[] = match (true) {
                $tipo === 'successione' && $this->arretratoAgliEredi($dati) => sprintf('%s ha %s scaduti e non pagati%s: passano agli eredi, con il conguaglio e l\'arretrato.', $morosita['intestatario'], $morosita['importo_formattato'], $morosita['divisione'] ?? ''),
                $tipo === 'successione' => sprintf('%s ha %s scaduti e non pagati%s: restano a suo nome, e ne rispondono gli eredi.', $morosita['intestatario'], $morosita['importo_formattato'], $morosita['divisione'] ?? ''),
                default => sprintf('%s ha %s scaduti e non pagati%s. Restano suoi: il conguaglio si calcola sulla competenza, non sui pagamenti.', $morosita['intestatario'], $morosita['importo_formattato'], $morosita['divisione'] ?? ''),
            };
        }

        return $frasi;
    }

    // --- Blocco 3: chi resta obbligato -----------------------------------------------------------

    /**
     * Le frasi vivono in `FrasiObbligati` (S6): qui la voce dell'anteprima, con i valori proposti; nello
     * storico la voce del vademecum, dai fatti registrati (`FrasiObbligati::daSubentro`).
     */
    private function blocco3(string $tipo, array $dati, Condominio $condominio, Immobile $immobile, ?string $uscente, ?string $entrante, CarbonImmutable $dal, Collection $proprietari, ?TitolaritaImmobile $nudo): array
    {
        // 1.11.0-beta.43: ogni nudo porta la sua quota e, con la nuda che torna piena solo in parte, la sua parte. Le righe in corso il
        // giorno dell'atto, tolte quella di chi esce e quelle di chi torna pieno, dicono se sull'unità restano altri titolari (un altro
        // usufrutto con i suoi nudi, il proprietario pieno dell'altra metà): allora chi torna pieno lo è della parte che finisce.
        $nudi = $this->nudi->map(fn (TitolaritaImmobile $t) => ['nome' => $t->anagrafica?->nome, 'quota' => (float) $t->quota]
            + (isset($this->consolida[(int) $t->id]) ? ['parte' => (float) $this->consolida[(int) $t->id]] : []))->values()->all();
        $restano = $tipo === 'usufrutto' && ($dati['sottotipo'] ?? null) === 'estinzione'
            ? $immobile->titolarita()->whereIn('tipologia', ['proprietario', 'nuda_proprietario', 'usufruttuario'])->get()
                ->filter(fn (TitolaritaImmobile $t) => $t->inCorsoIl($dal) && (int) $t->id !== $this->rigaChiEsce
                    && ! $this->nudi->contains('anagrafica_id', $t->anagrafica_id))
            : collect();

        if ($this->usufruttuari->isNotEmpty()) {
            $dati['usufruttuari'] = $this->usufruttuari->map(fn (TitolaritaImmobile $t) => $t->anagrafica?->nome)->filter()->values()->all();
        }
        if ($tipo === 'fine_locazione') {
            // Punto 4 della lista della .50: le unità dove nessuno sta al posto dell'inquilino, piano per piano, perché la frase non prometta
            // che «Scrivi il conguaglio» porta anche le loro quote a qualcuno.
            $dati['bozze_ferme_di_chi_esce'] = array_map(fn (array $b) => $b + ['senza_nessuno' => collect($this->senzaNessuno)
                ->filter(fn (array $g) => in_array((int) $b['piano_rate_id'], $g['piani_in_bozza'] ?? [], true))->pluck('unita')->unique()->values()->all(),
                // Coda 245 (1.11.0-beta.55): le unità dove la locazione continua con un coinquilino: lì «Scrivi» ridivide la parte
                // dell'inquilino con la regola del piano.
                'con_regola_del_piano' => array_values(array_intersect_key($this->unitaConCoinquilino, $b['per_unita'] ?? [])),
                'tutte_con_regola_del_piano' => ($b['per_unita'] ?? []) !== [] && array_diff_key($b['per_unita'], $this->unitaConCoinquilino) === []], $this->bozzeFermeDiChiEsce);
            // Decisione 77 (1.11.0-beta.50): la scelta sul conguaglio, e chi paga al posto dell'inquilino unità per unità, con la regola della
            // coppia.
            $dati['scelta_del_conguaglio'] = $this->sceltaQui;
            if ($entrante === null) {
                $dati['al_posto_per_unita'] = $this->frasiObbligati->alPostoPerUnita((int) $condominio->id, $dati['immobili'] ?? [(int) $immobile->id], $this->chiEsce, $dal);
            }
        }
        if ($tipo === 'successione') {
            $dati['eredi'] = array_map(fn ($e) => ['nome' => $e['anagrafica']->nome, 'quota' => (float) $e['quota']], $this->eredi);
            $dati['arretrato'] = $this->arretratoAgliEredi($dati) ? Subentro::ARRETRATO_AGLI_EREDI : Subentro::ARRETRATO_AL_DEFUNTO;
        }

        return $this->frasiObbligati->frasi($tipo, $dati, $condominio, $uscente, $entrante, $dal, $proprietari,
            $nudi !== [] ? $nudi : $nudo?->anagrafica?->nome, registrato: false,
            altriTitolari: $restano->isNotEmpty(), usufruttoCheResta: $restano->contains('tipologia', 'usufruttuario'));
    }

    /** I conti del condominio con almeno un coefficiente a carico dell'inquilino (vive in `FrasiObbligati`). */
    private function vociACaricoDellInquilino(Condominio $condominio): Collection
    {
        return $this->frasiObbligati->vociACaricoDellInquilino($condominio);
    }

    // --- Blocco 4: cosa non cambia ---------------------------------------------------------------

    private function blocco4(string $tipo, array $dati, Condominio $condominio, Immobile $immobile, ?TitolaritaImmobile $uscente, ?Anagrafica $entrante): array
    {
        return [
            'Millesimi: invariati.',
            'Tabelle millesimali: invariate.',
            $this->fraseTeste($tipo, $dati, $condominio, $immobile, $uscente, $entrante),
            // Coda 252 (le tre frasi con il box spuntato): le pertinenze spuntate seguono il passaggio con l'unità, e con i loro importi.
            ($pertinenze = $this->nomiPertinenze($immobile, $dati['pertinenze'] ?? [])) === []
                ? 'Pertinenze: il collegamento è descrittivo, non sposta importi.'
                : sprintf('Pertinenze: il collegamento è descrittivo, e le unità che hai spuntato («%s») seguono il passaggio con l\'unità, con i loro importi.', implode('», «', $pertinenze)),
        ];
    }

    /**
     * Coda 758 (1): le teste in assemblea come le conta la sala, con la scelta del condominio («una testa» o «due teste»), non con una regola del pannello.
     * Il conto è quello di {@see TesteDelCondominio::primaEDopo()} (l'unità e le pertinenze che passano con lei), che usa la stessa funzione della sala ({@see TesteDellaSala::teste()}): il pannello
     * dice quanti condòmini avrebbe oggi l'assemblea e quanti dopo il passaggio. Vale per tutti i tipi; le locazioni lasciano le teste invariate.
     */
    private function fraseTeste(string $tipo, array $dati, Condominio $condominio, Immobile $immobile, ?TitolaritaImmobile $uscente, ?Anagrafica $entrante): string
    {
        if (in_array($tipo, ['inizio_locazione', 'fine_locazione'], true)) {
            return 'Teste in assemblea: invariate, l\'inquilino non entra nel conteggio dei condòmini.';
        }

        $teste = app(TesteDelCondominio::class);
        $dopo = $this->titolariDopoIlPassaggio($tipo, $dati, $teste->titolariDiOggi($immobile), $uscente, $entrante);
        if ($dopo === null) {
            return 'Teste in assemblea: le conta la sala con la scelta del condominio; il numero si vede dopo aver scelto chi esce e chi entra.';
        }
        $perUnita = [(int) $immobile->id => $dopo];
        // Le pertinenze che passano con l'unità: per chi esce valgono come l'unità (se è titolare anche lì), altrimenti restano dove sono.
        foreach ($immobile->pertinenze()->whereIn('id', array_map('intval', (array) ($dati['pertinenze'] ?? [])))->get() as $pertinenza) {
            $titolari = $teste->titolariDiOggi($pertinenza);
            if (collect($titolari)->contains(fn (array $t) => $t['anagrafica_id'] === (int) $uscente->anagrafica_id && $t['ruolo'] === (string) $uscente->tipologia)) {
                $perUnita[(int) $pertinenza->id] = $this->titolariDopoIlPassaggio($tipo, $dati, $titolari, $uscente, $entrante) ?? [];
            }
        }
        $conto = $teste->primaEDopo($condominio, $perUnita);
        $this->teste = ['scelta' => (string) $conto['scelta'], 'prima' => (int) $conto['prima'], 'dopo' => (int) $conto['dopo']];

        return sprintf('Teste in assemblea, come le conta la sala con la scelta del condominio («%s»): oggi %d, dopo il passaggio %d.',
            $conto['scelta'] === TesteDellaSala::UNA_TESTA ? 'una testa' : 'due teste', $conto['prima'], $conto['dopo']);
    }

    /**
     * I titolari dell'unità dopo il passaggio, per contare le teste: i titolari di oggi con la riga di chi esce tolta (o ridotta, se cede una parte) e
     * chi entra con il suo ruolo. Nulla se manca chi esce o chi entra.
     *
     * @param list<array{anagrafica_id: int, ruolo: string, quota: float}> $titolari
     * @return list<array{anagrafica_id: int, ruolo: string}>|null
     */
    private function titolariDopoIlPassaggio(string $tipo, array $dati, array $titolari, ?TitolaritaImmobile $uscente, ?Anagrafica $entrante): ?array
    {
        if ($uscente?->anagrafica_id === null) {
            return null;
        }
        $esce = (int) $uscente->anagrafica_id;
        $ruoloDiChiEsce = (string) $uscente->tipologia;
        $cede = (float) ($dati['quota'] ?? 0);
        $restaUnaParte = $cede > 0.0 && $cede < (float) $uscente->quota - 0.001;
        $dopo = [];
        foreach ($titolari as $t) {
            $dopo[] = ['anagrafica_id' => $t['anagrafica_id'], 'ruolo' => $t['ruolo']];
        }
        $senzaChiEsce = fn () => array_values(array_filter($dopo, fn ($t) => ! ($t['anagrafica_id'] === $esce && $t['ruolo'] === $ruoloDiChiEsce)));

        if ($tipo === 'successione') {
            $dopo = $senzaChiEsce();
            foreach ($this->eredi as $erede) {
                $dopo[] = ['anagrafica_id' => (int) $erede['anagrafica']->id, 'ruolo' => $ruoloDiChiEsce];
            }

            return $dopo;
        }

        if ($tipo === 'usufrutto' && ($dati['sottotipo'] ?? 'costituzione') === 'estinzione') {
            $dopo = $senzaChiEsce();
            if (empty($dati['accrescimento'])) {
                foreach ($this->nudi as $nudo) {
                    $dopo = array_map(fn ($t) => $t['anagrafica_id'] === (int) $nudo->anagrafica_id && $t['ruolo'] === 'nuda_proprietario'
                        ? ['anagrafica_id' => $t['anagrafica_id'], 'ruolo' => 'proprietario'] : $t, $dopo);
                }
            }

            return $dopo;
        }

        if ($entrante === null) {
            return null;
        }

        if ($tipo === 'usufrutto') {
            // La costituzione: chi esce resta nudo proprietario, chi entra è l'usufruttuario.
            $dopo = $senzaChiEsce();
            $dopo[] = ['anagrafica_id' => $esce, 'ruolo' => 'nuda_proprietario'];
            $dopo[] = ['anagrafica_id' => (int) $entrante->id, 'ruolo' => 'usufruttuario'];

            return $dopo;
        }

        if ($this->riserva($tipo, $dati)) {
            // La vendita con riserva: chi vende resta usufruttuario, chi compra ha la nuda proprietà.
            $dopo = $senzaChiEsce();
            $dopo[] = ['anagrafica_id' => $esce, 'ruolo' => 'usufruttuario'];
            $dopo[] = ['anagrafica_id' => (int) $entrante->id, 'ruolo' => 'nuda_proprietario'];

            return $dopo;
        }

        $dopo = $restaUnaParte ? $dopo : $senzaChiEsce();
        $dopo[] = ['anagrafica_id' => (int) $entrante->id, 'ruolo' => (string) ($dati['tipologia'] ?? 'proprietario')];

        return $dopo;
    }

    // --- Il cancello (1) -------------------------------------------------------------------------

    /**
     * Decisione 14: spunta e nota se il passaggio tocca rate già emesse **oppure** cambia un
     * destinatario di un piano già generato, anche in bozza. Se non tocca nulla di emesso e non cambia
     * destinatari, il pulsante è attivo subito: un cancello che scatta sempre è un cancello che nessuno
     * legge.
     *
     * «Cambia un destinatario» si legge così: esiste una quota di un piano di questa unità intestata a
     * chi esce (la sua parte passerebbe, in tutto o in parte, a chi entra); per l'inizio di una
     * locazione, esiste un piano sull'unità **e** almeno una voce a carico dell'inquilino.
     *
     * **Le quote che restano per legge a chi le ha non chiedono la spunta** (decisione di Vincenzo del 29/09/2026, beta.38,
     * dal referto C3 sulla rivendita della nuda proprietà dopo la riserva). Sono quelle che il conguaglio esclude — `esclusa`
     * sulle emesse, i motivi `ordinaria_riservata`, `ordinaria_dell_usufruttuario` e `straordinaria_del_nudo` sulle bozze:
     * l'ordinaria dell'usufruttuario (art. 1004 c.c.), la straordinaria del nudo proprietario (art. 1005 c.c.). Il
     * passaggio non le tocca e nessuna cambia persona: vanno in `informazioni`, che il modulo mostra senza spunta. Con loro,
     * dalla decisione 28.8 c, le bozze in cui la parte di chi entra è zero per costruzione: `solo_pregresso`,
     * `straordinaria_di_chi_esce` e `fattura_di_chi_esce`; nella vendita le emesse di chi esce con lo stesso criterio delle
     * ultime due; e le emesse di un predecessore di soli saldi pregressi (le gemelle). Le altre ragioni restano `motivi`,
     * come prima: quote che il conguaglio divide, bozze che passano o si conguagliano, quote di un piano con la competenza da
     * determinare, piani ricalcolabili, voci a carico dell'inquilino.
     *
     * @return array{richiesto: bool, motivi: list<string>, informazioni: list<string>, avvisi: list<string>}
     */
    private function cancello(string $tipo, Condominio $condominio, array $immobileIds, ?TitolaritaImmobile $uscente, Collection $rateEmesse, array $intestatari = [], array $riassegnazione = [], ?string $entrante = null, array $quoteConguaglio = [], ?CarbonImmutable $decorrenzaRiserva = null, array $contiSpostati = [], array|bool $contiPerScelta = [], ?\Closure $conta = null, ?array $arretrato = null, ?CarbonImmutable $decorrenza = null): array
    {
        $motivi = [];
        $informazioni = [];
        $avvisi = [];
        // Decisione 68 (1): all'estinzione di un usufrutto accresciuto vale la scelta sull'ordinaria del suo usufrutto; se la parte arrivata
        // con l'accrescimento era nata con la scelta opposta, lo si dice.
        if ($tipo === 'usufrutto' && $uscente?->tipologia === 'usufruttuario') {
            $propria = Subentro::origineDellUsufrutto((int) $uscente->id, (int) $uscente->immobile_id);
            $arrivata = Subentro::origineDellaParteAccresciuta((int) $uscente->id, (int) $uscente->immobile_id);
            if ($propria !== null && $arrivata !== null && $propria->ordinariaComeLaVoce() !== $arrivata['origine']->ordinariaComeLaVoce()) {
                $avvisi[] = sprintf('per l\'ordinaria vale la scelta dell\'usufrutto di %s, %s, anche per la parte arrivata il %s da %s, che era nata %s',
                    $uscente->anagrafica?->nome ?? 'chi esce', $propria->ordinariaComeLaVoce() ? '«come dice ogni voce»' : 'la regola di legge',
                    $this->data(CarbonImmutable::parse($arrivata['passaggio']->decorrenza)), $arrivata['passaggio']->uscente?->nome ?? 'l\'altro usufruttuario',
                    $arrivata['origine']->ordinariaComeLaVoce() ? '«come dice ogni voce»' : 'con la regola di legge');
            }
        }
        // Decisione 65 (2): con l'arretrato agli eredi niente di ciò che il defunto lascia aperto «resta suo».
        $agliEredi = ($arretrato['scelta'] ?? null) === Subentro::ARRETRATO_AGLI_EREDI;
        // Decisione 69 (2), dopo una risposta al forum: due cose che con l'arretrato agli eredi vanno sapute prima.
        if ($tipo === 'successione' && $agliEredi && $uscente !== null) {
            $defunto = $uscente->anagrafica?->nome ?? 'questa persona';
            // Le rate del defunto che restano a suo nome, emesse o in bozza, sono da pagare, ma il loro importo è già nelle righe degli
            // eredi (la coppia e l'arretrato insieme): chi le paga, anche con «Versato da» (che non scende dal debito di chi versa,
            // decisione 30), lascia il defunto a credito. La cifra viene dallo stesso insieme dell'arretrato (giro sulla 69, S4).
            $aperte = (int) collect($quoteConguaglio)
                ->filter(fn ($q) => (int) $q['intestatario_id'] === (int) $uscente->anagrafica_id && empty($q['passa']))
                ->sum(fn ($q) => max(0, (int) $q['importo'] - (int) $q['importo_pagato']));
            if ($aperte > 0) {
                $avvisi[] = sprintf('le rate di %s non pagate che restano a suo nome (%s) hanno il loro importo già nelle righe di saldo degli eredi, del conguaglio e dell\'arretrato: un pagamento su quelle rate, anche registrato con «Versato da», va a credito di %s e non riduce il debito di chi versa. Gli eredi pagano con le loro righe di saldo, che entrano nel prossimo piano della stessa gestione; le rate di %s restano aperte accanto al suo credito, e si chiudono compensandole a mano',
                    $defunto, MoneyHelper::format($aperte), $defunto, $defunto);
            }
            // Le righe si dividono con le quote sull'unità; l'art. 754 divide i debiti dell'eredità con le quote dell'eredità. Con un
            // erede solo sull'unità le due possono non coincidere (un testamento che gliela assegna, una divisione), e il programma
            // non lo sa: lo dice.
            $eredi = $arretrato['eredi'] ?? [];
            $netto = (int) ($arretrato['totale'] ?? 0);
            if (count($eredi) === 1 && $netto !== 0) {
                $avvisi[] = $netto > 0
                    ? sprintf('l\'arretrato va tutto %s, l\'unico erede registrato su questa unità. Se l\'eredità ha altri eredi (un testamento o una divisione che assegna l\'unità a un erede solo), di quel debito risponde ogni erede per la sua quota ereditaria (art. 754 c.c.): in quel caso lascialo a nome di %s',
                        FrasiObbligati::a($eredi[0]['nome'] ?? 'l\'erede'), $defunto)
                    : sprintf('il credito di %s va tutto %s, l\'unico erede registrato su questa unità. Se l\'eredità ha altri eredi (un testamento o una divisione che assegna l\'unità a un erede solo), il credito è dell\'eredità, e si divide con le quote ereditarie: in quel caso lascialo a nome di %s',
                        $defunto, FrasiObbligati::a($eredi[0]['nome'] ?? 'l\'erede'), $defunto);
            }
        }

        // S8-3: le quote di chi esce e dei suoi predecessori (stesso insieme del conguaglio); la frase
        // distingue le due cose, perché «quota emessa a Rossi» quando esce Bianchi va spiegata.
        $intestatari = $intestatari !== [] ? $intestatari : ($uscente ? [(int) $uscente->anagrafica_id] : []);
        $emesseDiChiEsce = $uscente
            ? $rateEmesse->where('anagrafica_id', (int) $uscente->anagrafica_id)->count()
            : 0;
        // Decisione del 29/09: le emesse di chi esce che il conguaglio esclude per legge (la riserva, R4, l'usufrutto) si
        // dicono senza spunta; le altre il conguaglio le divide, e toccano rate già emesse. Il numero è quello del calcolo.
        // Decisione 28.8 c (28.7, «vale ovunque»; primo dubbio del cantiere C7): nella vendita, anche quelle in cui la parte
        // di chi entra è zero per costruzione — una straordinaria, o una voce con la competenza dichiarata sulla fattura,
        // tutta di chi esce: il criterio di `straordinaria_di_chi_esce` e `fattura_di_chi_esce` sulle bozze
        // (`ConguaglioPassaggio::decidiBozze`), sullo stesso gruppo (piano, unità, intestatario). Non quelle di un piano con la
        // competenza da determinare: il programma non sa se cambino persona, e restano fra le toccate.
        $gruppiConguaglio = collect($quoteConguaglio)->groupBy(fn ($q) => $q['piano_rate_id'] . '|' . $q['immobile_id'] . '|' . $q['intestatario_id']);
        $tuttaDiChiEsce = fn (Collection $g) => ! $g->contains(fn ($x) => $x['non_risolta'])
            && $g->every(fn ($x) => (int) $x['entrante'] === 0)
            && $g->contains(fn ($x) => $x['natura'] === NaturaGestione::Straordinaria->value
                || collect($x['per_capitolo'] ?? [])->contains(fn ($c) => ($c['gradino'] ?? null) === 'dichiarata'));
        // Anche le quote fatte solo di righe di un'altra quota (`tutta_fuori`: l'ordinaria dell'usufruttuario nella vendita della nuda,
        // riga per riga; un ruolo che chi esce tiene): nessuna parte cambia persona.
        $quoteEscluse = $uscente
            ? collect($quoteConguaglio)->where('in_bozza', false)->where('intestatario_id', (int) $uscente->anagrafica_id)
                ->filter(fn ($q) => $q['esclusa'] || ! empty($q['tutta_fuori']) || (($tipo === 'vendita' || ($tipo === 'successione' && ! $agliEredi)) && $tuttaDiChiEsce($gruppiConguaglio[$q['piano_rate_id'] . '|' . $q['immobile_id'] . '|' . $q['intestatario_id']])))
            : collect();
        $escluseDiChiEsce = $uscente ? min($emesseDiChiEsce, $quoteEscluse->count()) : 0;
        // Punto 4 della lista della .50: le emesse di un'unità dove nessuno sta al posto dell'inquilino dopo l'uscita restano a chi esce, e il
        // conguaglio non le tocca.
        $quoteSenzaNessuno = $uscente
            ? collect($quoteConguaglio)->where('in_bozza', false)->where('intestatario_id', (int) $uscente->anagrafica_id)
                ->filter(fn ($q) => ! empty($q['senza_nessuno']) && ! $q['esclusa'] && empty($q['tutta_fuori']))
            : collect();
        $emesseSenzaNessuno = $uscente ? min($emesseDiChiEsce - $escluseDiChiEsce, $quoteSenzaNessuno->count()) : 0;
        $toccate = $emesseDiChiEsce - $escluseDiChiEsce - $emesseSenzaNessuno;
        // Coda 252 (le tre frasi con il box spuntato): «su questa unità» solo se le quote contate sono tutte della principale. Per unità: le emesse di
        // chi esce meno le escluse e quelle senza nessuno, che il conteggio non porta. Se su una pertinenza ne resta una, la frase dice anche le pertinenze.
        $emessePerUnita = $uscente ? $rateEmesse->where('anagrafica_id', (int) $uscente->anagrafica_id)->countBy(fn ($r) => (int) $r['immobile_id']) : collect();
        $toccatePerUnita = $emessePerUnita->map(fn (int $n, int $unita) => $n - $quoteEscluse->where('immobile_id', $unita)->count() - $quoteSenzaNessuno->where('immobile_id', $unita)->count());
        $suChe = $toccatePerUnita->filter(fn (int $n, int $unita) => $unita !== $this->unitaPrincipale && $n > 0)->isEmpty() ? 'su questa unità' : 'sull\'unità e sulle pertinenze spuntate';
        if ($toccate > 0) {
            $motivi[] = sprintf('%d %s %s %s', $toccate, $toccate === 1 ? 'quota di rata già emessa' : 'quote di rate già emesse', $this->frasiObbligati->a((string) $uscente->anagrafica?->nome), $suChe);
        }
        if ($emesseSenzaNessuno > 0) {
            $uno = $emesseSenzaNessuno === 1;
            $informazioni[] = sprintf('%d %s %s%s: %s, e il conguaglio non %s tocca: %s', $emesseSenzaNessuno, $uno ? 'quota di rata già emessa' : 'quote di rate già emesse',
                $this->frasiObbligati->a((string) $uscente->anagrafica?->nome), count($immobileIds) > 1 ? '' : ' su questa unità', $uno ? 'resta sua' : 'restano sue', $uno ? 'la' : 'le',
                $this->nessunoAlPosto(count($immobileIds) > 1));
        }
        if ($escluseDiChiEsce > 0) {
            $uno = $escluseDiChiEsce === 1;
            // Qui si contano le escluse: «su questa unità» solo se sono tutte della principale.
            $esclusePerUnita = $quoteEscluse->countBy(fn ($q) => (int) $q['immobile_id']);
            $informazioni[] = sprintf('%d %s %s %s: %s, questo passaggio non %s tocca', $escluseDiChiEsce, $uno ? 'quota di rata già emessa' : 'quote di rate già emesse', $this->frasiObbligati->a((string) $uscente->anagrafica?->nome),
                $esclusePerUnita->keys()->every(fn ($unita) => (int) $unita === $this->unitaPrincipale) ? 'su questa unità' : 'sull\'unità e sulle pertinenze spuntate', $uno ? 'resta sua' : 'restano sue', $uno ? 'la' : 'le');
        }
        $emesseAiPredecessori = $uscente
            ? $rateEmesse->whereIn('anagrafica_id', $intestatari)->where('anagrafica_id', '!=', (int) $uscente->anagrafica_id)
            : collect();
        if ($emesseAiPredecessori->isNotEmpty()) {
            // Testi T3 (beta.38): quelle che il conguaglio lascia fuori — l'ordinaria che una vendita con riserva d'usufrutto
            // ha lasciato a chi vendeva (rilievo B3), la straordinaria nell'usufrutto — non «passano ancora»: il passaggio
            // non le tocca. Il numero è quello del calcolo, come per le bozze. Decisione 28.8 c: nemmeno le quote
            // emesse di chi vendeva prima fatte di soli saldi pregressi — le gemelle lasciate dal suo passaggio, o la sua rata
            // zero: quota pura zero, niente a chi entra. Stanno fuori dal numero e dalla frase del motivo, fra le informazioni.
            // Decisione 48: una quota mai arrivata a chi esce non è «ferma per legge»: ha il suo motivo, con la spunta.
            $ferma = fn ($q) => empty($q['mai_passata']) && ($q['esclusa'] || ! empty($q['tutta_fuori']) || ((int) $q['quota_pura'] === 0 && (int) $q['entrante'] === 0));
            $emesseDiPredecessori = collect($quoteConguaglio)->where('in_bozza', false)->filter(fn ($q) => ! empty($q['ereditata_da']));
            $escluse = $emesseDiPredecessori->filter($ferma);
            $restanti = $emesseAiPredecessori->count() - $escluse->count();
            if ($restanti > 0) {
                $diChi = $escluse->isEmpty() ? $emesseAiPredecessori->pluck('intestatario') : $emesseDiPredecessori->reject($ferma)->pluck('ereditata_da');
                // L1-7: vale per vendita, locazione e usufrutto, e per catene di qualunque lunghezza — non «ha acquistato».
                // Verifica a video della seconda revisione della Fase 1-ter: dove il conguaglio si ferma, non «passa ancora».
                $ferme = $emesseDiPredecessori->reject($ferma)->filter(fn ($q) => ! empty($q['senza_istantanea']) || ! empty($q['catena_ambigua']))->count();
                // Decisione 35, rilievo R8 della Fase 1-bis della .42: le quote che il passaggio di prima non ha fatto passare non
                // «passano ancora», e la loro competenza non è «passata»: hanno una frase loro.
                $mai = $emesseDiPredecessori->reject($ferma)->filter(fn ($q) => ! empty($q['mai_passata']))->count();
                $motivi[] = $mai > 0 && $mai === $restanti
                    ? sprintf('%d %s %s: %s, senza conguaglio: il passaggio di prima non %s ha %s passare, e il piano non è stato ricalcolato', $restanti, $restanti === 1 ? 'quota di rata già emessa' : 'quote di rate già emesse',
                        $this->frasiObbligati->a($diChi->unique()->implode(', ')), $restanti === 1 ? 'resta sua' : 'restano sue', $restanti === 1 ? 'la' : 'le', $restanti === 1 ? 'fatta' : 'fatte')
                    : sprintf('%d %s %s, la cui competenza è passata %s con un passaggio precedente: %s', $restanti, $restanti === 1 ? 'quota di rata già emessa' : 'quote di rate già emesse', $this->frasiObbligati->a($diChi->unique()->implode(', ')), $this->frasiObbligati->a((string) $uscente->anagrafica?->nome),
                        match (true) {
                            $ferme > 0 && $ferme === $restanti => 'la parte che ne resta non si separa con certezza, senza conguaglio',
                            $ferme + $mai === $restanti => 'senza conguaglio: la parte che passa non si separa con certezza, o il passaggio di prima non le ha fatte passare',
                            default => 'la parte che ne resta passa ancora',
                        });
            }
            if ($escluse->isNotEmpty()) {
                // Decisione del 29/09: restano a chi le ha, per legge o perché sono di soli saldi pregressi, e si dicono senza spunta.
                $uno = $escluse->count() === 1;
                $informazioni[] = sprintf('%d %s %s: %s, questo passaggio non %s tocca', $escluse->count(), $uno ? 'quota di rata già emessa' : 'quote di rate già emesse', $this->frasiObbligati->a($escluse->pluck('ereditata_da')->unique()->implode(', ')), $uno ? 'resta sua' : 'restano sue', $uno ? 'la' : 'le');
            }
        }

        // Le quote in bozza di chi esce, piano per piano: se il piano ha già emesso a giornale non si ricalcola più
        // (decisione 21, S8-1) — le bozze restano sue, e sono comprese nel conguaglio salvo quelle che il calcolo esclude
        // per legge (testi T2) o in cui nessuna parte cambia persona (decisione 28.8 c); altrimenti il cancello (2) del
        // ricalcolo farà passare il destinatario a chi entra.
        // Lo stesso insieme del conguaglio anche per le bozze (L1-9): le bozze di un predecessore in un piano già a
        // giornale sono comprese, salvo quelle escluse per legge — l'ordinaria che una vendita con riserva d'usufrutto ha
        // lasciato a chi vendeva (rilievo B3, referto C3) —, e il cancello le nomina con il suo nome.
        $bozzePerPiano = $uscente
            ? DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')->join('anagrafiche', 'anagrafiche.id', '=', 'rate_quote.anagrafica_id')
                ->whereIn('rate_quote.immobile_id', $immobileIds)
                ->whereIn('rate_quote.anagrafica_id', $intestatari)
                // DV4 (decisione 59): le bozze di un predecessore contano solo sulle unità dove ha ceduto qualcosa a chi esce.
                ->where(function ($q) use ($intestatari, $immobileIds, $conta) {
                    foreach ($intestatari as $a) {
                        foreach ($immobileIds as $u) {
                            if ($conta === null || $conta((int) $a, (int) $u)) {
                                $q->orWhere(fn ($w) => $w->where('rate_quote.anagrafica_id', $a)->where('rate_quote.immobile_id', $u));
                            }
                        }
                    }
                })
                // Decisione 34: in bozza è la rata che non è andata a giornale, anche se una versione prima l'ha segnata «emessa».
                ->whereNotExists(\App\Models\Gestionale\Rata::aGiornale())
                ->groupBy('rate.piano_rate_id', 'piani_rate.nome', 'rate_quote.anagrafica_id', 'anagrafiche.nome')
                ->get(['rate.piano_rate_id', 'piani_rate.nome', 'rate_quote.anagrafica_id', 'anagrafiche.nome as intestatario', DB::raw('COUNT(*) as n')])
            : collect();
        // Decisione 34.1: non si ricalcola più il piano con una quota a giornale o un movimento — lo stesso criterio del ricalcolo
        // e del conguaglio. Prima contava solo la scrittura, e un piano con un incasso su una bozza finiva fra i ricalcolabili.
        $idImmutabili = \App\Models\Gestionale\PianoRate::immutabiliFra($bozzePerPiano->pluck('piano_rate_id')->all());
        [$immutabili, $ricalcolabili] = $bozzePerPiano->partition(fn ($p) => in_array((int) $p->piano_rate_id, $idImmutabili, true));
        // Le bozze di un piano ancora ricalcolabile contano solo se sono di chi esce: quelle di un predecessore non
        // entrano nel conguaglio e quel piano era già da ricalcolare prima di questo passaggio.
        $ricalcolabiliDiChiEsce = $uscente !== null ? $ricalcolabili->where('anagrafica_id', (int) $uscente->anagrafica_id) : collect();
        if ($ricalcolabiliDiChiEsce->isNotEmpty()) {
            // Decisione 28.5 (rilievo B1 della Fase 1-bis): nella riserva un piano ricalcolato dopo l'atto addebita secondo i
            // coefficienti, e le voci ordinarie sul «Proprietario» (anche quelle senza coefficienti) scendono dal giorno
            // dell'atto al nudo proprietario (`catenaRiparto`). Si dice quando le righe di riparto del piano lo mostrano, con la
            // via. Anche sull'unità mista (Coda 170, decisione 31.1): il ricalcolo dà al nudo la parte venduta. La via è
            // solo «Usufruttuario» (decisione 29.3): la catena usufruttuario → proprietario → nudo non arriva mai all'inquilino,
            // mentre con «Inquilino» su un'unità affittata l'inquilino pagherebbe anche le spese del locatore.
            $alNudo = $decorrenzaRiserva !== null
                ? $this->vociOrdinarieAlNudo($ricalcolabiliDiChiEsce->pluck('piano_rate_id')->all(), (int) $uscente->anagrafica_id, $immobileIds, $decorrenzaRiserva, $contiSpostati, $contiPerScelta)
                : [];
            foreach ($alNudo as $piano) {
                if ($piano['per_scelta'] !== []) {
                    // Rilievo A5: con la scelta fatta piano ricalcolato e conguaglio sono già coerenti; si dice il fatto, niente consiglio.
                    $motivi[] = sprintf('il piano «%s», non ancora emesso, intesta quote %s: se lo ricalcoli, dal %s le voci sul «Proprietario» %s vanno %s, nudo proprietario, %s',
                        $piano['nome'], FrasiObbligati::a($uscente->anagrafica?->nome), $this->data($decorrenzaRiserva), $this->vociDelCancello($piano['per_scelta'], $piano['tipi']['per_scelta']), FrasiObbligati::a($entrante ?? 'chi compra'),
                        $contiPerScelta === true ? 'per la scelta «come dice ogni voce»' : 'perché hai tolto loro la spunta');
                }
                // Rilievo T-B2 della revisione della Fase 1-ter: per una voce bloccata (31.8, 31.9) «mettila su Usufruttuario»
                // contraddiceva il riquadro delle voci bloccate — la pagina della voce la vieta, o il passaggio non la sposta.
                // Se la blocca solo questo piano, che non ha niente a giornale, il rimedio è riportarlo in bozza prima di
                // registrare: con il passaggio la voce si sposta. Se la blocca un altro piano, dal passaggio non c'è rimedio.
                if ($piano['bloccati_qui'] !== []) {
                    $motivi[] = sprintf('il piano «%s», non ancora emesso, intesta quote %s: se lo ricalcoli, dal %s le voci sul «Proprietario» %s vanno %s, nudo proprietario, anche se fra le parti %s: il piano le blocca, e il passaggio non le sposta. Se devono restare %s, che resta usufruttuario, riporta il piano in bozza dalla sua pagina prima di registrare il passaggio: con il passaggio si sposteranno su «Usufruttuario»; poi riapprova il piano e ricalcolalo. Dopo la registrazione la strada è annullare il passaggio dallo storico dell\'unità, riportare il piano in bozza e registrarlo di nuovo; il piano va comunque ricalcolato prima di emetterlo',
                        $piano['nome'], FrasiObbligati::a($uscente->anagrafica?->nome), $this->data($decorrenzaRiserva), $this->vociDelCancello($piano['bloccati_qui'], $piano['tipi']['bloccati_qui']), FrasiObbligati::a($entrante ?? 'chi compra'),
                        $this->fraLeParti($piano['tipi']['bloccati_qui'], count($piano['bloccati_qui'])), FrasiObbligati::a($uscente->anagrafica?->nome));
                }
                if ($piano['bloccati_altrove'] !== []) {
                    $motivi[] = sprintf('il piano «%s», non ancora emesso, intesta quote %s: se lo ricalcoli, dal %s le voci sul «Proprietario» %s vanno %s, nudo proprietario, anche se fra le parti %s: un altro piano approvato le blocca, e il passaggio non le sposta — il riquadro «Chi paga l\'ordinaria dal giorno dell\'atto» dice quale; il piano va comunque ricalcolato prima di emetterlo',
                        $piano['nome'], FrasiObbligati::a($uscente->anagrafica?->nome), $this->data($decorrenzaRiserva), $this->vociDelCancello($piano['bloccati_altrove'], $piano['tipi']['bloccati_altrove']), FrasiObbligati::a($entrante ?? 'chi compra'),
                        $this->fraLeParti($piano['tipi']['bloccati_altrove'], count($piano['bloccati_altrove'])));
                }
                if ($piano['conti'] === []) {
                    continue;
                }
                // Dove non c'è un inquilino l'«Inquilino» non riceve niente; su un'unità affittata una spesa gliela fa pagare, un'entrata gliela dà.
                $alInquilino = ! in_array('spesa', $piano['tipi']['conti'], true) ? 'le dà all\'inquilino' : 'le fa pagare all\'inquilino';
                $motivi[] = sprintf('il piano «%s», non ancora emesso, intesta quote %s: se lo ricalcoli, dal %s le voci sul «Proprietario» %s vanno %s, nudo proprietario, perché il programma addebita secondo i coefficienti anche se fra le parti %s; se devono restare %s, che resta usufruttuario, prima di ricalcolare metti quelle voci su «Usufruttuario», che dove non c\'è usufrutto le dà al proprietario e mai all\'inquilino; non su «Inquilino», che su un\'unità affittata %s (guida «Ruoli e usufrutto»)',
                    $piano['nome'], FrasiObbligati::a($uscente->anagrafica?->nome), $this->data($decorrenzaRiserva), $this->vociDelCancello($piano['conti'], $piano['tipi']['conti']), FrasiObbligati::a($entrante ?? 'chi compra'),
                    $this->fraLeParti($piano['tipi']['conti'], count($piano['conti'])), FrasiObbligati::a($uscente->anagrafica?->nome), $alInquilino);
            }
            if ($ricalcolabiliDiChiEsce->pluck('piano_rate_id')->unique()->count() > count($alNudo)) {
                $motivi[] = sprintf('un piano rate già generato intesta quote %s: il destinatario cambierebbe', $this->frasiObbligati->a((string) $uscente->anagrafica?->nome));
            }
            // Decisione 66 (1): il piano che si ricalcola ancora, dopo il ricalcolo, intesta al defunto i giorni prima del decesso. Quelle
            // quote nascono dopo, e l'arretrato di questo passaggio non le comprende: si passano agli eredi a mano; il cancello della generazione lo dice.
            if ($tipo === 'successione' && $agliEredi && $decorrenza !== null) {
                $nomi = $ricalcolabiliDiChiEsce->pluck('nome')->unique()->values()->all();
                $avvisi[] = sprintf('%s si ricalcola ancora: ricalcolato, darà agli eredi i giorni dal %s, divisi per quota, e lascerà %s le quote dei giorni fino al %s, che l\'arretrato di questo passaggio non comprende. Per passarle agli eredi, quando il piano si ricalcola il cancello della generazione ne dice la cifra e la strada: i saldi legati a questa successione, in «Saldi iniziali», sulla stessa gestione (una riga a credito di %s e una a debito di ogni erede, per la sua quota); se il piano applica i saldi, e quelli legati o di prima sono già la parte di ognuno, dice che ci sono già e che non serve registrare altro; se non li applica, lo dice, e la strada passa da un piano creato di nuovo',
                    count($nomi) === 1 ? 'il piano «' . $nomi[0] . '»' : 'i piani ' . $this->elenco(array_map(fn ($n) => '«' . $n . '»', $nomi)),
                    $this->data($decorrenza), FrasiObbligati::a($uscente->anagrafica?->nome), $this->data($decorrenza->subDay()), $uscente->anagrafica?->nome);
                if (count($nomi) > 1) {
                    $avvisi[array_key_last($avvisi)] = str_replace([' si ricalcola ancora: ricalcolato, darà', ', e lascerà a'], [' si ricalcolano ancora: ricalcolati, daranno', ', e lasceranno a'], $avvisi[array_key_last($avvisi)]);
                }
            } elseif ($tipo === 'successione' && ($arretrato['scelta'] ?? null) === Subentro::ARRETRATO_AL_DEFUNTO && $decorrenza !== null) {
                // Decisione 69 (2): con l'arretrato a nome del defunto le quote dei giorni prima del decesso restano sue — è la scelta —,
                // ma nascono dopo, con il ricalcolo, e le rate si emettono a suo nome: lo si dice prima.
                $nomi = $ricalcolabiliDiChiEsce->pluck('nome')->unique()->values()->all();
                $defunto = $uscente->anagrafica?->nome ?? 'questa persona';
                $avvisi[] = sprintf('%s si ricalcola ancora: ricalcolato, darà %s i giorni dal %s, divisi per quota, e lascerà %s le quote dei giorni fino al %s: con l\'arretrato a suo nome restano intestate %s («eredi di %s»), e il ricalcolo ne mette una parte in ogni rata del piano, anche in quelle che scadono dopo il decesso',
                    count($nomi) === 1 ? 'il piano «' . $nomi[0] . '»' : 'i piani ' . $this->elenco(array_map(fn ($n) => '«' . $n . '»', $nomi)),
                    empty($arretrato['legato']) ? 'agli eredi' : 'a chi riceve l\'unità per legato', $this->data($decorrenza), FrasiObbligati::a($defunto), $this->data($decorrenza->subDay()), FrasiObbligati::a($defunto), $defunto);
                if (count($nomi) > 1) {
                    $avvisi[array_key_last($avvisi)] = str_replace([' si ricalcola ancora: ricalcolato, darà', ', e lascerà a', ' in ogni rata del piano,'], [' si ricalcolano ancora: ricalcolati, daranno', ', e lasceranno a', ' in ogni rata dei piani,'], $avvisi[array_key_last($avvisi)]);
                }
            }
            // Decisione 58 (1.11.0-beta.43, Coda 217): l'accordo «le rate di questo piano le paga chi vende» non ha un posto nel
            // passaggio. Il piano si ricalcola comunque per giorni, e verso il condominio la posizione è di chi compra; i pagamenti
            // si registrano con «Versato da» (decisione 30), che resta scritto su entrambi gli estratti conto. Rilievo T4 della Fase
            // 1-bis della .43: è un avviso a sé, non una delle «quote che questo passaggio non tocca».
            if ($tipo === 'vendita' && $decorrenzaRiserva === null) {
                $nomi = $ricalcolabiliDiChiEsce->pluck('nome')->unique()->values()->all();
                $avvisi[] = sprintf('se le parti si sono accordate che %s le paga %s: %s si ricalcola comunque per giorni, e verso il condominio le rate dal giorno dell\'atto sono di %s; i pagamenti di %s si registrano con «Versato da», che resta scritto su entrambi gli estratti conto',
                    count($nomi) === 1 ? 'le rate del piano «' . $nomi[0] . '»' : 'le rate dei piani ' . $this->elenco(array_map(fn ($n) => '«' . $n . '»', $nomi)),
                    $uscente->anagrafica?->nome, count($nomi) === 1 ? 'il piano' : 'ogni piano', $entrante ?? 'chi compra', $uscente->anagrafica?->nome);
            }
        }
        // Decisione 25 (B3a): nella vendita le bozze di chi esce dalla decorrenza in poi passano a chi entra; le altre
        // restano e sono comprese nel conguaglio, salvo quelle escluse per legge o ferme (qui sotto, testi T2 e decisione
        // 28.8 c). Il numero è quello del calcolo, non un secondo conteggio.
        $passanoPerPiano = collect($riassegnazione)->mapWithKeys(fn ($r) => [(int) $r['piano_rate_id'] => (int) $r['quote']])->all();
        // Testi T2 (V2 della verifica a video): le bozze che il calcolo esclude per legge — l'ordinaria che la riserva lascia
        // a chi vende, quella dell'usufruttuario nella vendita della nuda proprietà (R4), la straordinaria nell'usufrutto —
        // restano sue ma il conguaglio non le tocca. Il motivo e il numero sono quelli del calcolo.
        // Decisione 28.8 c (28.7): lo stesso per le bozze che il conguaglio non esclude ma in cui nessuna parte cambia
        // persona, perché la parte di chi entra è zero per costruzione: quelle di soli saldi pregressi (quota pura zero; il
        // pregresso resta a chi lo ha, anche nelle catene e nell'estinzione dell'usufrutto) e le spese tutte di chi esce,
        // straordinarie o con la competenza dichiarata sulla fattura prima del passaggio. Non quelle di un piano con la
        // competenza da determinare: il programma non sa se cambino persona, e restano un motivo, con la loro ragione.
        $fermePerPiano = collect($quoteConguaglio)->where('in_bozza', true)
            ->whereIn('motivo_bozza', ['ordinaria_riservata', 'ordinaria_dell_usufruttuario', 'straordinaria_del_nudo', 'solo_pregresso', 'straordinaria_di_chi_esce', 'fattura_di_chi_esce', 'altra_quota'])
            ->countBy(fn ($q) => $q['piano_rate_id'] . '|' . $q['intestatario_id'])->all();
        $nonRisoltePerPiano = collect($quoteConguaglio)->where('in_bozza', true)->where('motivo_bozza', 'non_risolta')
            ->countBy(fn ($q) => $q['piano_rate_id'] . '|' . $q['intestatario_id'])->all();
        // Le bozze senza composizione con un saldo pregresso assorbito (piani della 1.7.x): restano, senza conguaglio.
        $senzaPerPiano = collect($quoteConguaglio)->where('in_bozza', true)->where('motivo_bozza', 'senza_istantanea')
            ->countBy(fn ($q) => $q['piano_rate_id'] . '|' . $q['intestatario_id'])->all();
        // Le bozze di una catena di passaggi in cui il ruolo della riga non dice di quale quota è: restano, senza conguaglio.
        $ambiguePerPiano = collect($quoteConguaglio)->where('in_bozza', true)->where('motivo_bozza', 'catena_ambigua')
            ->countBy(fn ($q) => $q['piano_rate_id'] . '|' . $q['intestatario_id'])->all();
        // Decisione 35 (beta.42): le bozze di un predecessore che il suo passaggio non ha fatto passare: restano, senza conguaglio.
        $maiPerPiano = collect($quoteConguaglio)->where('in_bozza', true)->where('motivo_bozza', 'mai_passata')
            ->countBy(fn ($q) => $q['piano_rate_id'] . '|' . $q['intestatario_id'])->all();
        // Punto 4 della lista della .50: le bozze di un'unità dove nessuno sta al posto dell'inquilino dopo l'uscita restano sue, senza
        // conguaglio (le altre ragioni, contate sopra, vengono prima).
        $giaContate = ['ordinaria_riservata', 'ordinaria_dell_usufruttuario', 'straordinaria_del_nudo', 'solo_pregresso', 'straordinaria_di_chi_esce', 'fattura_di_chi_esce', 'altra_quota',
            'non_risolta', 'senza_istantanea', 'catena_ambigua', 'mai_passata'];
        $nessunoPerPiano = collect($quoteConguaglio)->where('in_bozza', true)->filter(fn ($q) => ! empty($q['senza_nessuno']) && ! in_array($q['motivo_bozza'] ?? null, $giaContate, true))
            ->countBy(fn ($q) => $q['piano_rate_id'] . '|' . $q['intestatario_id'])->all();
        foreach ($immutabili as $p) {
            $passano = $uscente !== null && (int) $p->anagrafica_id === (int) $uscente->anagrafica_id ? min((int) $p->n, $passanoPerPiano[(int) $p->piano_rate_id] ?? 0) : 0;
            $ferme = min((int) $p->n - $passano, $fermePerPiano[$p->piano_rate_id . '|' . $p->anagrafica_id] ?? 0);
            $nonRisolte = min((int) $p->n - $passano - $ferme, $nonRisoltePerPiano[$p->piano_rate_id . '|' . $p->anagrafica_id] ?? 0);
            $senza = min((int) $p->n - $passano - $ferme - $nonRisolte, $senzaPerPiano[$p->piano_rate_id . '|' . $p->anagrafica_id] ?? 0);
            $ambigue = min((int) $p->n - $passano - $ferme - $nonRisolte - $senza, $ambiguePerPiano[$p->piano_rate_id . '|' . $p->anagrafica_id] ?? 0);
            $mai = min((int) $p->n - $passano - $ferme - $nonRisolte - $senza - $ambigue, $maiPerPiano[$p->piano_rate_id . '|' . $p->anagrafica_id] ?? 0);
            $restano = (int) $p->n - $passano - $ferme - $nonRisolte - $senza - $ambigue - $mai;
            $nessuno = min($restano, $nessunoPerPiano[$p->piano_rate_id . '|' . $p->anagrafica_id] ?? 0);
            $restano -= $nessuno;
            // Il numero davanti a ogni parte solo quando le parti sono più d'una.
            $conNumero = count(array_filter([$passano, $restano, $nonRisolte, $ferme, $senza, $ambigue, $mai, $nessuno])) > 1;
            // D1 (1.11.0-beta.42), decisione 77 (1.11.0-beta.50): alla fine di una locazione senza un nuovo inquilino il conguaglio c'è,
            // con la scelta, e le quote che restano sono comprese nel conguaglio se lo si scrive; chi paga i giorni dopo l'uscita lo dice
            // la scelta.
            $senzaConguaglio = $tipo === 'fine_locazione' && $entrante === null && ! $this->sceltaQui;
            // Rilievo R5 e punto 8 della ripresa: senza nessuna quota a giornale il perché non è ovvio, e si dice la ragione vera.
            $senzaGiornale = ! DB::table('rate')->where('piano_rate_id', $p->piano_rate_id)->whereExists(\App\Models\Gestionale\Rata::aGiornale())->exists();
            $perche = $senzaGiornale ? \App\Models\Gestionale\PianoRate::find($p->piano_rate_id)?->fraseDelFermo(delGruppo: $this->passaggiGemelli) : null;
            $testa = sprintf('il piano «%s» ha %d %s non ancora %s intestat%s %s: non si può più ricalcolare%s', $p->nome, $p->n, $p->n === 1 ? 'quota' : 'quote', $p->n === 1 ? 'emessa' : 'emesse', $p->n === 1 ? 'a' : 'e', $this->frasiObbligati->a((string) $p->intestatario),
                $perche !== null ? ' (' . $perche . ')' : '');
            $parti = array_filter([
                $passano > 0 ? sprintf('%s %s (cambia l\'intestatario, non l\'importo)', $passano === (int) $p->n ? ($passano === 1 ? 'passa' : 'passano') : sprintf('%d %s', $passano, $passano === 1 ? 'passa' : 'passano'), FrasiObbligati::a($entrante ?? 'chi entra')) : null,
                // Rilievo A10: chi decide (decisione 32) e il rimedio, come nelle altre fermate.
                $restano > 0 && $senzaConguaglio ? sprintf('%s%s, senza conguaglio: chi paga i giorni dopo l\'uscita lo decide l\'amministratore', $conNumero ? $restano . ' ' : '', $restano === 1 ? 'resta sua' : 'restano sue') : null,
                $restano > 0 && ! $senzaConguaglio ? ($conNumero
                    ? sprintf('%d %s %s compres%s nel conguaglio', $restano, $restano === 1 ? 'resta sua' : 'restano sue', $restano === 1 ? 'ed è' : 'e sono', $restano === 1 ? 'a' : 'e')
                    : sprintf('%s %s compres%s nel conguaglio', $restano === 1 ? 'resta sua' : 'restano sue', $restano === 1 ? 'ed è' : 'e sono', $restano === 1 ? 'a' : 'e'))
                    // Decisione 77: alla fine senza un nuovo inquilino, chi paga i giorni dopo l'uscita lo dice la scelta. Dove la locazione continua con un coinquilino in tutte le unità
                    // del piano (Coda 245) non sono «i giorni dopo l'uscita» a passare: la scelta ridivide la parte dell'inquilino, come dice «Chi resta obbligato».
                    . ($tipo === 'fine_locazione' && $entrante === null ? sprintf(', se lo scrivi: chi paga %s lo decide l\'amministratore con la scelta sul conguaglio',
                        $this->tuttaConLaRegolaDelPiano((int) $p->piano_rate_id) ? 'la parte dell\'inquilino dopo l\'uscita' : 'i giorni dopo l\'uscita') : '') : null,
                // Decisione 28.8 c: non «comprese nel conguaglio» — il conguaglio non ne propone (è la frase del blocco 2).
                $nonRisolte > 0 ? sprintf('%s%s, senza conguaglio: la competenza del piano non si può determinare', $conNumero ? $nonRisolte . ' ' : '', $nonRisolte === 1 ? 'resta sua' : 'restano sue') : null,
                $senza > 0 ? sprintf('%s%s, senza conguaglio: non %s quanta parte è saldo pregresso', $conNumero ? $senza . ' ' : '', $senza === 1 ? 'resta sua' : 'restano sue', $senza === 1 ? 'dice' : 'dicono') : null,
                $ambigue > 0 ? sprintf('%s%s, senza conguaglio: la parte che passa non si separa con certezza', $conNumero ? $ambigue . ' ' : '', $ambigue === 1 ? 'resta sua' : 'restano sue') : null,
                $mai > 0 ? sprintf('%s%s, senza conguaglio: il passaggio di prima non %s ha %s passare, e il piano non è stato ricalcolato', $conNumero ? $mai . ' ' : '', $mai === 1 ? 'resta sua' : 'restano sue', $mai === 1 ? 'la' : 'le', $mai === 1 ? 'fatta' : 'fatte') : null,
                $nessuno > 0 ? sprintf('%s%s, senza conguaglio: %s', $conNumero ? $nessuno . ' ' : '', $nessuno === 1 ? 'resta sua' : 'restano sue', $this->nessunoAlPosto(count($immobileIds) > 1)) : null,
                $ferme > 0 ? sprintf('%s%s: il conguaglio non %s tocca', $conNumero ? $ferme . ' ' : '', $ferme === 1 ? 'resta sua' : 'restano sue', $ferme === 1 ? 'la' : 'le') : null,
            ]);
            // Decisione del 29/09 (28.7): un piano le cui bozze restano tutte a chi le ha, senza che nessuna parte cambi persona,
            // non chiede la spunta; basta una bozza che passa, che si conguaglia o la cui competenza non si sa, e la frase
            // intera resta fra i motivi.
            if ($passano === 0 && $restano === 0 && $nonRisolte === 0 && $senza === 0 && $ambigue === 0 && $mai === 0) {
                $informazioni[] = $testa . ', ' . implode('; ', $parti);
            } else {
                $motivi[] = $testa . ', ' . implode('; ', $parti);
            }
        }

        // Decisione 65 (2): l'arretrato scritto nei saldi tocca la posizione di persone diverse, e chiede la spunta come le rate
        // che passano; quello che resta a nome del defunto si dice soltanto.
        if ($arretrato !== null && $agliEredi && (int) $arretrato['totale'] !== 0) {
            // Rilievo GC16 del giro sulle correzioni: «il credito … € 5,48», senza un secondo «a credito».
            $motivi[] = sprintf('%s di %s al netto del conguaglio, %s, passa agli eredi con righe di saldo sulla stessa gestione: %s', (int) $arretrato['totale'] < 0 ? 'il credito' : 'l\'arretrato', $uscente?->anagrafica?->nome,
                MoneyHelper::format(abs((int) $arretrato['totale'])),
                implode(', ', array_map(fn ($e) => ((int) $e['importo'] < 0 ? sprintf('%s di %s', $e['importo_formattato'], $e['nome']) : sprintf('%s %s', $e['importo_formattato'], FrasiObbligati::a($e['nome']))), $arretrato['eredi'])));
        } elseif ($arretrato !== null && ((int) ($arretrato['resta'] ?? 0) !== 0 || (int) ($arretrato['resta_senza_conguaglio'] ?? 0) !== 0)) {
            $cifra = fn (int $c) => MoneyHelper::format(abs($c)) . ($c < 0 ? ' a credito' : '');
            $resta = (int) ($arretrato['resta'] ?? 0);
            $senza = (int) ($arretrato['resta_senza_conguaglio'] ?? $resta);
            // Rilievo GC2 del giro sulle correzioni: un credito si chiama credito; con due cifre di segno diverso, «la posizione».
            $informazioni[] = $senza === $resta
                ? sprintf('%s di %s, %s, resta a suo nome («eredi di %s»)', $resta < 0 ? 'il credito' : 'l\'arretrato', $uscente?->anagrafica?->nome, MoneyHelper::format(abs($resta)), $uscente?->anagrafica?->nome)
                // Decisione 72 (1.11.0-beta.48): prima la cifra senza conguaglio, che si sceglie; e «rinunciano» non c'entra con gli eredi.
                // Rilievi R1 e R9 della Fase 1-bis: «senza conguaglio», non «come emesso» — a suo nome possono restare anche delle bozze.
                : sprintf('%s di %s resta a suo nome («eredi di %s»): %s senza conguaglio, %s se scrivi il conguaglio', $resta >= 0 && $senza >= 0 ? 'l\'arretrato' : 'la posizione',
                    $uscente?->anagrafica?->nome, $uscente?->anagrafica?->nome, $cifra($senza), $cifra($resta));
        }

        if ($tipo === 'inizio_locazione') {
            // DL3 (1.11.0-beta.47): il destinatario cambia solo nei piani che si ricalcolano ancora; quelli fermi si dicono a parte, come
            // informazione, piano per piano. Contano solo i piani con una parte dell'inquilino e con giorni dall'inizio in poi
            // (Fase 1-bis: non il piano dei lavori tutto sul proprietario, non il preventivo dell'anno prima).
            // Coda 438, decisione 192.1: sulla gestione usata in più esercizi il piano senza l'esercizio
            // salvato, o con la riga delle voci vuota, non si ricalcola: si elimina e si crea di nuovo. Il motivo dice quella strada, non il ricalcolo.
            $daRifare = $this->pianiRicalcolabiliQui === [] ? [] : \App\Models\Gestionale\PianoRate::whereIn('id', $this->pianiRicalcolabiliQui)->orderBy('id')->get()
                ->filter(fn (\App\Models\Gestionale\PianoRate $p) => $p->fraseDaRifare('') !== null)->map(fn ($p) => (int) $p->id)->values()->all();
            $siRicalcolano = array_values(array_diff($this->pianiRicalcolabiliQui, $daRifare));
            if ($siRicalcolano !== []) {
                $motivi[] = sprintf('un piano rate già generato ha voci a carico dell\'inquilino: il destinatario cambierebbe ricalcolandolo (%s)', $this->nomiDeiPiani($siRicalcolano));
            }
            if ($daRifare !== []) {
                $motivi[] = sprintf('un piano rate già generato ha voci a carico dell\'inquilino: il destinatario cambierebbe rifacendolo, cioè eliminandolo e creandolo di nuovo dalla '
                    . 'pagina dei piani rate del suo esercizio, perché sulla gestione usata in più esercizi non si ricalcola (%s)', $this->nomiDeiPiani($daRifare));
            }
            foreach ($this->gruppiDeiPianiFermi() as ['ids' => $ids, 'parti' => $piano]) {
                $giornoInizio = $decorrenza !== null ? $this->data($decorrenza) : 'giorno dell\'inizio';
                $dalAl = fn (?string $fino, ?string $primo) => $decorrenza !== null ? $this->dalAl($decorrenza, $fino, $primo) : 'dal ' . $giornoInizio;
                $vecchio = $piano['senza_riparto'] ? $this->comeIlPianoSenzaRiparto($piano) : null;
                $fuori = 'dopo il passaggio il prospetto degli oneri accessori lo lascia fuori (è stato generato da una versione precedente, senza riparto registrato)';
                $parti = [];
                if ($vecchio !== null && $vecchio['solo_ripiego']) {
                    $parti[] = $fuori . ': il rimborso della parte a carico dell\'inquilino si regola fra le parti';
                } else {
                    if ($vecchio !== null && ! $vecchio['solo_propri'] && ! $vecchio['del_piano']) {
                        $parti[] = $fuori;
                    }
                    foreach ($this->partiPerUnita($piano['unita']) as ['unita' => $unita, 'parti' => $p]) {
                        $altre = $p['propri'] || $p['usciti'] !== [] || $p['presenti'] !== [];
                        // Coda 245: sull'anello di una fine con la regola del piano, le cifre della regola del piano.
                        $suoi = isset($p['piano_breve']) ? [$p['piano_breve']] : array_values(array_filter([
                            $p['propri'] ? (isset($p['propri_scritto'])
                                ? $this->presaConLaFine($p, $dalAl($p['propri_fino'], $p['propri_dal'] ?? null), $entrante ?? 'chi entra', $vecchio === null || $vecchio['solo_propri'])
                                : sprintf('la parte a carico dell\'inquilino %s è già nelle rate di %s', $dalAl($p['propri_fino'], $p['propri_dal'] ?? null), $entrante ?? 'chi entra')) : null,
                            // Decisione 77 (1.11.0-beta.50): chi paga i giorni dopo l'uscita lo dice la fine dell'inquilino di prima; il Wallet,
                            // con i saldi legati a questo passaggio, resta solo per la riga chiusa a mano.
                            $p['usciti'] !== [] ? sprintf('la parte a carico dell\'inquilino %s resta nelle rate di %s: %s',
                                $dalAl($p['usciti_fino'], $p['usciti_dal'] ?? null), $this->elenco($p['usciti']), $this->dopoLUscitaDiPrima($p, $entrante ?? 'chi entra', $vecchio === null)
                                . (in_array($p['usciti_come'] ?? 'a_mano', ['a_mano', 'non_preso'], true) ? ' — se serve, in «Saldi iniziali» con saldi legati a questo passaggio, sulla stessa gestione' : '')) : null,
                            $p['presenti'] !== [] ? sprintf('la parte a carico dell\'inquilino resta nelle rate di %s, che %s', $this->elenco($p['presenti']), count($p['presenti']) === 1 ? 'resta inquilino' : 'restano inquilini') : null,
                            $p['ripiego'] ? ($vecchio !== null
                                ? ($altre ? 'per gli altri giorni il rimborso si regola fra le parti' : 'il rimborso della parte a carico dell\'inquilino si regola fra le parti')
                                : ($altre ? 'per gli altri giorni si regola con il prospetto degli oneri accessori' : 'la parte a carico dell\'inquilino si regola con il prospetto degli oneri accessori') . ($unita !== null ? ' di quell\'unità' : '')) : null,
                        ]));
                        if ($unita !== null && $suoi !== []) {
                            $suoi[0] = sprintf('nell\'unità «%s» %s', $unita, $suoi[0]);
                        }
                        $parti = [...$parti, ...$suoi];
                    }
                }
                $informazioni[] = sprintf('%s: %s a chi le ha, e %s', lcfirst($this->ilPianoNonSiRicalcola($ids)), count($ids) === 1 ? 'le sue quote restano' : 'le loro quote restano', implode('; ', $parti));
            }
        }

        return ['richiesto' => $motivi !== [], 'motivi' => $motivi, 'informazioni' => $informazioni, 'avvisi' => $avvisi];
    }

    // --- Forma ----------------------------------------------------------------------------------

    private function data(CarbonImmutable|\DateTimeInterface $d): string
    {
        return CarbonImmutable::instance($d)->locale('it')->translatedFormat('j F Y');
    }

    private function ruolo(string $tipologia): string
    {
        return mb_strtolower(RuoloAnagraficaImmobile::tryFrom($tipologia)?->label() ?? $tipologia);
    }

    private function quota(float|int|string $quota): string
    {
        $q = (float) $quota;

        return floor($q) == $q ? (string) (int) $q : rtrim(rtrim(number_format($q, 2, ',', ''), '0'), ',');
    }

    /**
     * I nomi delle voci, una volta sola: più voci con lo stesso nome (gli imprevisti di uno stesso fornitore) si contano,
     * «Imprevisto (3 voci)». Lo stesso fa il modulo (`resources/js/lib/gestionale/passaggi/vociDaSpostare.ts`).
     *
     * @param list<array{conto: string}> $voci
     */
    private function nomiVoci(array $voci): string
    {
        return $this->elenco(collect($voci)->countBy('conto')->map(fn (int $n, string $nome) => $n > 1 ? sprintf('%s (%d voci)', $nome, $n) : $nome)->values()->all());
    }

    /**
     * L'elenco delle voci in una frase del cancello della riserva: fra parentesi, come per le spese; se ha un'entrata fra trattini, perché le
     * etichette portano già le loro parentesi.
     *
     * @param list<string> $nomi
     * @param list<string> $tipi i tipi delle voci dell'elenco, «spesa» o «entrata»
     */
    private function vociDelCancello(array $nomi, array $tipi): string
    {
        return in_array('entrata', $tipi, true) ? '— ' . $this->elenco($nomi) . ' —' : '(' . implode(', ', $nomi) . ')';
    }

    /**
     * Ciò che fra le parti spetta all'usufruttuario, per le voci del cancello: l'ordinaria per le spese (art. 1004 c.c.); un'entrata gli spetta se è
     * un frutto civile, e l'art. 1004 c.c., che riguarda le spese, non la riguarda.
     *
     * @param list<string> $tipi i tipi delle voci dell'elenco, «spesa» o «entrata»
     */
    private function fraLeParti(array $tipi, int $voci): string
    {
        $entrate = in_array('entrata', $tipi, true);
        $spese = array_filter($tipi, fn ($t) => $t !== 'entrata') !== [];

        return match (true) {
            $entrate && $spese => 'l\'ordinaria è dell\'usufruttuario (art. 1004 c.c.), e lo è l\'entrata, se è un frutto civile',
            $entrate => $voci === 1 ? 'l\'entrata di quella voce, se è un frutto civile, è dell\'usufruttuario' : 'l\'entrata di quelle voci, se sono frutti civili, è dell\'usufruttuario',
            default => 'l\'ordinaria è dell\'usufruttuario (art. 1004 c.c.)',
        };
    }

    /**
     * Come `nomiVoci()`, ma se fra le voci c'è un'entrata ogni voce si nomina con la sua etichetta («Affitto antenna (Proprietà,
     * Ordinaria 2026, entrata)»): una voce di entrata non si scambia per una spesa, nemmeno una con lo stesso nome.
     *
     * @param list<array{conto: string, tipo?: string}> $voci
     */
    private function nomiVociConTipo(array $voci): string
    {
        if (! collect($voci)->contains(fn ($v) => ($v['tipo'] ?? 'spesa') === 'entrata')) {
            return $this->nomiVoci($voci);
        }

        return $this->elenco(collect($voci)->map(fn ($v) => VociDaSpostare::etichetta($v))->countBy()->map(fn (int $n, string $nome) => $n > 1 ? sprintf('%s (%d voci)', $nome, $n) : $nome)->values()->all());
    }

    private function elenco(array $voci): string
    {
        $voci = array_values(array_filter($voci));
        if (count($voci) <= 1) {
            return $voci[0] ?? '';
        }
        $ultimo = array_pop($voci);

        return implode(', ', $voci) . ' e ' . $ultimo;
    }

    private function nomiOClausola(Collection $titolari, string $clausola): string
    {
        $nomi = $titolari->map(fn ($t) => $t->anagrafica?->nome)->filter()->values()->all();

        return $nomi === [] ? $clausola : $this->elenco($nomi);
    }

    /**
     * Coda 455 (6a): su una gestione il netto del conguaglio per chi entra è un credito, cioè nei suoi giorni le entrate superano le spese (la coppia di quella
     * gestione ha l'importo negativo, come `totale_entrante` per la frase della fine di una locazione): la frase della quota ordinaria non cita da sola l'art.
     * 1004 c.c. La coppia è per gestione e la frase dice «sulla gestione di ciascun piano»: un'entrata su una gestione non si compensa con le spese di un'altra.
     *
     * @param array<string, mixed> $conguaglio
     */
    private static function nettoDiEntrata(array $conguaglio): bool
    {
        return collect($conguaglio['coppie'] ?? [])->contains(fn ($c) => (int) ($c['importo'] ?? 0) < 0);
    }
}
