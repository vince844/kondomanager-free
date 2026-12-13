<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\NaturaGestione;
use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Models\Tabella;
use App\Services\Riparto\StagioneDelPiano;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * «Da quando valgono?» (1.13.0-beta.3, Coda 956, decisioni 1281, 1287 e 1288; prima, nella 1.13.0-beta.2, la conferma della 1116). Cambiare i millesimi
 * di una tabella, o le tabelle e le percentuali di una voce, con un esercizio non in corso chiede da quando valgono: «Dal 2027», o «Anche per il 2026».
 * La scelta è `dal` nella richiesta: `prossimo` o `anche_terminato`. Una strada sola per tutti i punti che scrivono (i millesimi, Associa, Aggiorna e
 * Dissocia, la scheda della voce): chi scrive chiama, nell'ordine, `apri` (prima della transazione), `primaDelCambio` (nella transazione, prima di
 * scrivere) e `dopoIlCambio` (dopo aver scritto; se risponde con la finestra, chi chiama annulla la transazione e la mostra con `finestraPerLaPagina`).
 *
 * **Che cosa scrive.** Prima di ogni cambio, per ciò che nella fotografia dei millesimi manca (`MillesimiDellEsercizio::scattaCioCheManca`), la
 * fotografia dei dati di prima: così «Dal 2027» lascia gli anni com'erano, anche quelli senza spese oggi (scettico A3). Con «Anche per il 2026» la
 * fotografia degli esercizi terminati e non approvati si riscrive con i dati nuovi (e quella della singola stagione, per un anno approvato, 1288).
 *
 * **Quando si legge il conguaglio** (scettico A9): mai se le voci toccate non hanno spese negli esercizi non in corso (con una tabella di consumi, mai se
 * nessuna voce di quegli anni la usa), mai se la scelta è già nella richiesta. Altrimenti si legge il conguaglio prima, quello di «Dal 2027» e quello di
 * «Anche per il 2026»: l'ultimo **in memoria** (`MillesimiDellEsercizio::comeSe`), senza scrivere. La finestra compare se le due scelte danno cifre
 * diverse; con una tabella di consumi compare anche se nessuna cifra cambia (1287). Se nessuna cifra cambia il cambio si salva come «Dal 2027».
 *
 * **Approvato** vuol dire chiuso alla scrittura o con una versione del rendiconto approvata (`MillesimiDellEsercizio::approvato`): un anno così non
 * cambia mai, e la finestra compare solo per la stagione ancora aperta che lo tocca (1288): le sue cifre sono il conguaglio che la stagione avrà
 * nell'esercizio in cui finisce.
 *
 * **L'opera** (Coda 1039, decisione 1300) si divide tutta con i millesimi dell'anno della sua delibera, anche le spese dell'anno in corso: «Dal 2027» non la
 * tocca, «Anche per il 2026» sì. Finché non è conguagliata in un rendiconto approvato conta come una stagione aperta, con l'anno della delibera al posto
 * dell'anno in cui comincia: senza la domanda, una correzione fatta nel 2027 non avrebbe effetto sull'opera e nessuno lo direbbe. Se non ha ancora spese la
 * domanda compare lo stesso, senza cifre.
 *
 * Il confronto è per persona e per unità (decisione 1141 (c)): Rossi con l'Interno 4 e l'Interno 5, e 20 millesimi dal 4 al 5, ha lo stesso totale, ma il
 * rendiconto per unità cambia.
 */
final class MillesimiConIlTerminato
{
    /** Il campo della richiesta con la scelta. */
    public const CAMPO = 'dal';

    public const PROSSIMO = 'prossimo';

    public const ANCHE = 'anche_terminato';

    /** La chiave del flash con la finestra, che `HandleInertiaRequests` passa in `flash.da_quando`. */
    public const FLASH = 'da_quando';

    /** Le tabelle in cui si scrivono i consumi: per loro la finestra ha già segnata «Anche per il 2026» (decisione 1287). */
    public const CONSUMI = ['mtcubi', 'kwatt', 'persone'];

    /** @var Collection<int, Esercizio> gli esercizi che non sono in corso, dal più vecchio */
    private Collection $nonInCorso;

    /** @var array<int, array<int, true>> esercizio => voce => ha spese in quell'esercizio */
    private array $spese = [];

    /** @var list<Esercizio> gli esercizi terminati, non approvati, a cui «Anche per…» si applica */
    private array $terminati = [];

    /** @var list<array{gestione: Gestione, esercizio: Esercizio, fine: ?Esercizio, fine_data: ?string, finita: bool, voci: list<int>, approvato: bool, opera?: bool}> le stagioni ancora aperte che le voci toccano, e le opere non ancora conguagliate */
    private array $stagioni = [];

    /** @var array<int, bool> gestione => le voci toccate di quell'opera hanno già delle spese */
    private array $opere = [];

    /** @var array<int, list<int>> esercizio => le opere e le stagioni che ne leggono i millesimi e sono già conguagliate in un esercizio approvato: la loro riga non si riscrive */
    private array $ferme = [];

    /** @var array<int, list<array{gestione: Gestione, esercizio: Esercizio}>> le stesse, se il loro anno si chiede ancora: la finestra dice che restano com'erano */
    private array $fermeDaDire = [];

    /** Una di quelle opere ha già delle rate */
    private bool $conRate = false;

    /** @var array<string, array>|null le cifre di prima: `anni`, `parte`, `stagione` (vedi `cifre()`) */
    private ?array $prima = null;

    private ?string $divisionePrima = null;

    /** La misura della tabella (`quota`): «mtcubi», «kwatt», «persone» per i consumi. */
    private ?string $misura = null;

    /**
     * @param list<int> $tabelle le tabelle toccate (i valori cambiano)
     * @param list<int> $voci le voci toccate (la divisione cambia, o usano la tabella che cambia)
     */
    private function __construct(
        private readonly int $condominioId,
        private readonly ?string $dal,
        private readonly array $tabelle,
        private readonly array $voci,
        private readonly string $genere,
        private readonly ?string $nome,
        private readonly bool $perVoce,
    ) {}

    /**
     * Si apre prima della transazione che scrive. Con la scelta già nella richiesta, o senza spese sulle voci toccate, non legge il conguaglio.
     * `$tabella` per i millesimi (i valori), `$voce` per le tabelle e le percentuali di una voce.
     */
    public static function apri(int $condominioId, ?string $dal, ?Tabella $tabella = null, ?Conto $voce = null): self
    {
        $dal = in_array($dal, [self::PROSSIMO, self::ANCHE], true) ? $dal : null;
        // «Anche per il 2026» cambia il conguaglio di un anno fatto: ci vuole il permesso di chi modifica il condominio, da ogni strada (come «Usa questi anche per…»).
        if ($dal === self::ANCHE) {
            Gate::authorize('update', Condominio::findOrFail($condominioId));
        }
        $tabelle = $tabella === null ? [] : [(int) $tabella->id];
        $nonInCorso = Esercizio::query()->where('condominio_id', $condominioId)->where('stato', '!=', Esercizio::IN_CORSO)->orderBy('data_inizio')->orderBy('id')->get();
        // Le voci che usano la tabella oggi, e quelle che la usavano in un anno già fatto: una voce passata a un'altra tabella si divide ancora con questa lì.
        $voci = $voce !== null ? [(int) $voce->id]
            : ($tabelle === [] ? [] : DB::table('conto_tabella_millesimale')->whereIn('tabella_id', $tabelle)->pluck('conto_id')
                ->merge(MillesimiDellEsercizio::vociDelleTabelle($tabelle, $nonInCorso->pluck('id')->all()))->map(fn ($id) => (int) $id)->unique()->values()->all());
        $genere = $voce !== null ? 'voce' : ($tabella !== null && in_array((string) $tabella->quota, self::CONSUMI, true) ? 'consumi' : 'millesimi');
        $questa = new self($condominioId, $dal, $tabelle, $voci, $genere, $voce?->nome ?? $tabella?->nome, $voce !== null);
        $questa->misura = $tabella?->quota === null ? null : (string) $tabella->quota;
        $questa->nonInCorso = $nonInCorso;
        if ($questa->nonInCorso->isNotEmpty() && $voci !== []) {
            $questa->analizza();
        }
        if ($voce !== null && $dal === null && $questa->serve()) {
            $questa->divisionePrima = self::parole(MillesimiDellEsercizio::legamiDiOggi([(int) $voce->id])[(int) $voce->id] ?? []);
        }
        // Il conguaglio di prima si legge una volta, solo per chi deve decidere e solo se le voci toccate hanno spese.
        if ($dal === null && $questa->serve() && $questa->haSpese()) {
            $questa->prima = $questa->cifre();
        }

        return $questa;
    }

    /** Nella transazione, prima di scrivere: la fotografia di ciò che manca, con i dati di prima, per ogni esercizio che non è in corso. */
    public function primaDelCambio(): void
    {
        foreach ($this->nonInCorso as $e) {
            MillesimiDellEsercizio::scattaCioCheManca($e, MillesimiDellEsercizio::CAMBIO, $this->tabelle, $this->perVoce ? $this->voci : []);
        }
    }

    /**
     * Dopo aver scritto, nella stessa transazione. Con «Anche per…» riscrive la fotografia degli anni scelti e non chiede niente. Senza scelta, se le
     * due scelte danno cifre diverse (o è una tabella di consumi con una voce che la usa) risponde con la finestra, e chi chiama annulla la transazione;
     * se no il cambio si salva come «Dal 2027» e risponde null.
     *
     * @return array<string, mixed>|null
     */
    public function dopoIlCambio(): ?array
    {
        if ($this->dal === self::ANCHE) {
            $this->riscrivi();

            return null;
        }
        if ($this->dal !== null || ! $this->serve()) {
            return null;
        }
        // Chi non può modificare il condominio non cambia un anno fatto: non c'è una scelta da fare, e il cambio vale «Dal 2027».
        if (! Gate::allows('update', Condominio::findOrFail($this->condominioId))) {
            return null;
        }
        $consumi = $this->genere === 'consumi';
        if (! $this->haSpese()) {
            return $consumi || $this->opere !== [] ? $this->finestra(null, null, null) : null;
        }
        $prossimo = $this->cifre();
        $anche = $this->provaAnche(fn () => $this->cifre());
        // Un'opera senza spese, o senza la delibera, non ha ancora cifre da confrontare, ma la scelta vale per quelle che arriveranno.
        if (! $consumi && $anche == $prossimo && ! in_array(false, $this->opere, true) && ! $this->senzaDelibera()) {
            return null;
        }

        return $this->finestra($this->prima, $prossimo, $anche);
    }

    // ─── «Il 2026 ha i suoi millesimi» (la riga delle pagine) ─────────────────────────────────────────────────────────────────

    /** Per le pagine della tabella e della voce: gli anni già fatti con i loro millesimi, e il gesto «Usa questi anche per il 2026». Nessuna lettura del conguaglio. */
    public static function perLaRiga(int $condominioId, ?Tabella $tabella = null, ?Conto $voce = null): self
    {
        return self::apri($condominioId, self::PROSSIMO, $tabella, $voce);
    }

    /**
     * La riga: per ogni esercizio non in corso la cui fotografia di questo oggetto è diversa dai dati di oggi, le differenze (le unità per una tabella, la
     * divisione per una voce). Con il 2026 approvato la riga si legge e basta, e il gesto c'è solo se una stagione ancora aperta lo tocca (1288).
     *
     * @return array<string, mixed>|null
     */
    public function riga(): ?array
    {
        $oggetto = $this->perVoce ? ($this->voci[0] ?? null) : ($this->tabelle[0] ?? null);
        if ($oggetto === null || $this->nonInCorso->isEmpty()) {
            return null;
        }
        $righe = [];
        foreach ($this->nonInCorso as $e) {
            $differenze = $this->perVoce ? $this->divisioneDiversa($e, (int) $oggetto) : $this->unitaDiverse($e, (int) $oggetto);
            if ($differenze !== null) {
                $righe[] = ['id' => (int) $e->id, 'nome' => self::etichetta($e), 'approvato' => MillesimiDellEsercizio::approvato($e)] + $differenze;
            }
        }
        if ($righe === []) {
            return null;
        }
        $daUsare = $this->esercizioDaRiscrivere();
        $anni = array_values(array_unique(array_merge(
            array_map(fn (array $r) => $r['nome'], array_filter($righe, fn (array $r) => ! $r['approvato'])),
            array_map(fn (array $s) => self::etichetta($s['esercizio']), array_filter($this->stagioni, fn (array $s) => $s['approvato'])),
        )));

        return ['genere' => $this->genere, 'nome' => $this->nome, 'righe' => $righe, 'prossimo' => $this->prossimoNome(),
            'puo_usarli' => $daUsare !== [] || $this->stagioniApprovate(), 'anni' => $anni];
    }

    /** Gli esercizi non approvati che hanno la fotografia diversa da oggi: quelli che «Usa questi anche per…» riscrive. @return list<Esercizio> */
    private function esercizioDaRiscrivere(): array
    {
        $oggetto = $this->perVoce ? ($this->voci[0] ?? null) : ($this->tabelle[0] ?? null);
        $dagli = [];
        foreach ($this->nonInCorso as $e) {
            // La voce di un'opera o di una stagione già conguagliata tiene la sua divisione: non c'è niente da riscrivere.
            if ($oggetto === null || MillesimiDellEsercizio::approvato($e) || ($this->perVoce && isset($this->ferme[(int) $e->id]))) {
                continue;
            }
            // L'anno, o la riga di un'opera o di una stagione ancora aperta che era rimasta ferma mentre l'anno cambiava.
            $gestioni = [0, ...array_map(fn (array $s) => (int) $s['gestione']->id, array_filter($this->stagioni, fn (array $s) => (int) $s['esercizio']->id === (int) $e->id))];
            foreach ($gestioni as $g) {
                if (($this->perVoce ? $this->divisioneDiversa($e, (int) $oggetto, $g) : $this->unitaDiverse($e, (int) $oggetto, $g)) !== null) {
                    $dagli[] = $e;

                    break;
                }
            }
        }

        return $dagli;
    }

    /**
     * I valori di ogni unità nella fotografia (la colonna «2026» della griglia, in sola lettura, come la griglia: decimali della tabella e il punto) e quali
     * unità sono diverse da oggi. Null se non c'è differenza.
     *
     * @return array<string, mixed>|null
     */
    private function unitaDiverse(Esercizio $e, int $tabella, int $gestioneId = 0): ?array
    {
        if (! MillesimiDellEsercizio::esiste($e, MillesimiDellEsercizio::TABELLA, $tabella)) {
            return null;
        }
        $allora = MillesimiDellEsercizio::propri($e, $gestioneId)->valori([$tabella])[$tabella] ?? [];
        $oggi = MillesimiDellEsercizio::valoriDiOggi([$tabella])[$tabella] ?? [];
        $uguale = fn (?array $a, ?array $b) => (float) ($a['valore'] ?? 0) === (float) ($b['valore'] ?? 0) && (bool) ($a['escluso'] ?? false) === (bool) ($b['escluso'] ?? false);
        $diversi = [];
        foreach (array_unique([...array_keys($allora), ...array_keys($oggi)]) as $uid) {
            if (! $uguale($allora[$uid] ?? null, $oggi[$uid] ?? null)) {
                $diversi[] = (int) $uid;
            }
        }
        if ($diversi === []) {
            return null;
        }
        $decimali = (int) (Tabella::query()->whereKey($tabella)->value('numero_decimali') ?? 2);
        $valori = [];
        foreach ($allora as $uid => $v) {
            $valori[(int) $uid] = $v['valore'] === null ? null : number_format((float) $v['valore'], $decimali, '.', '');
        }

        return ['unita_diverse' => count($diversi), 'diversi' => $diversi, 'valori' => $valori];
    }

    /** La divisione della voce, fotografata e di oggi, se è diversa. @return array<string, mixed>|null */
    private function divisioneDiversa(Esercizio $e, int $voce, int $gestioneId = 0): ?array
    {
        if (! MillesimiDellEsercizio::esiste($e, MillesimiDellEsercizio::VOCE, $voce)) {
            return null;
        }
        $allora = array_map(fn ($l) => ['tabella_id' => (int) $l->tabella_id, 'coefficiente' => $l->coefficiente,
            'ripartizioni' => array_map(fn ($r) => (array) $r, (array) ($l->ripartizioni ?? []))], MillesimiDellEsercizio::propri($e, $gestioneId)->legami([$voce])[$voce] ?? []);
        $oggi = MillesimiDellEsercizio::legamiDiOggi([$voce])[$voce] ?? [];
        $parole = fn (array $l) => self::parole($l);
        if ($parole($allora) === $parole($oggi)) {
            return null;
        }

        return ['unita_diverse' => 0, 'diversi' => [], 'valori' => [], 'prima' => $parole($allora), 'adesso' => $parole($oggi)];
    }

    /** Il cambio è già fatto e la fotografia dice altro: anteprima di «Usa questi anche per il 2026», con le cifre al centesimo (si calcolano al clic). @return array<string, mixed>|null */
    public function anteprimaDelloUsaAnche(): ?array
    {
        $daRiscrivere = $this->esercizioDaRiscrivere();
        $this->terminati = $daRiscrivere;
        if (! $this->serve() && $daRiscrivere === []) {
            return null;
        }
        if (! $this->haSpese()) {
            return $this->finestra(null, null, null);
        }
        $adesso = $this->cifre();
        $anche = $this->provaAnche(fn () => $this->cifre());

        return $this->finestra($adesso, $adesso, $anche);
    }

    /**
     * Riscrive la fotografia degli anni non approvati, e quella delle stagioni aperte per l'anno approvato. Si chiama nella transazione di chi scrive. Falso se
     * non c'era niente da riscrivere: il doppio clic, o l'anno approvato intanto da un altro amministratore.
     */
    public function usaAnche(): bool
    {
        $this->terminati = $this->esercizioDaRiscrivere();

        return $this->riscrivi();
    }

    /** La risposta della pagina: la finestra nel flash, che la pagina legge in `flash.da_quando`. */
    public static function finestraPerLaPagina(array $finestra): RedirectResponse
    {
        return redirect()->back()->with(self::FLASH, $finestra);
    }

    /** Per il registro delle modifiche: «dal 2027» o «anche per il 2026»; null se la scelta non c'è stata (nessuna domanda, o nessun esercizio). */
    public function perIlRegistro(): ?string
    {
        if ($this->nonInCorso->isEmpty()) {
            return null;
        }
        if ($this->dal === self::ANCHE) {
            $anni = $this->anniDellaRiga();

            return $anni === '' ? null : 'anche per ' . $anni;
        }

        return $this->serve() || $this->dal === self::PROSSIMO ? 'dal ' . $this->prossimoNome() : null;
    }

    /** «il 2026», «il 2025 e il 2026», «il riscaldamento 2026/27»: gli anni e le stagioni che «Anche per…» riscrive. */
    public function anniDellaRiga(): string
    {
        $anni = array_map(fn (Esercizio $e) => 'il ' . self::etichetta($e), $this->terminati);
        foreach ($this->stagioni as $s) {
            if ($s['approvato']) {
                $anni[] = self::stagione($s['gestione'])['il'];
            }
        }

        return self::elenco(array_values(array_unique($anni)));
    }

    // ─── Chi è interessato ────────────────────────────────────────────────────────────────────────────────────────────────

    /** Gli esercizi non in corso e le stagioni aperte che il cambio tocca, con le sole query (nessuna lettura del conguaglio). */
    private function analizza(): void
    {
        $ids = $this->nonInCorso->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach (DB::table('righe_scritture')->join('scritture_contabili', 'scritture_contabili.id', '=', 'righe_scritture.scrittura_id')
            ->whereIn('righe_scritture.voce_spesa_id', $this->voci)->whereIn('scritture_contabili.esercizio_id', $ids)
            ->distinct()->get(['scritture_contabili.esercizio_id as e', 'righe_scritture.voce_spesa_id as v']) as $r) {
            $this->spese[(int) $r->e][(int) $r->v] = true;
        }
        // Le voci di una tabella di consumi che un esercizio usa: la finestra compare anche se nessuna cifra cambia (1287).
        $usate = [];
        if ($this->genere === 'consumi') {
            foreach (DB::table('conti')->join('piani_conti', 'piani_conti.id', '=', 'conti.piano_conto_id')
                ->join('esercizio_gestione', 'esercizio_gestione.gestione_id', '=', 'piani_conti.gestione_id')
                ->whereIn('conti.id', $this->voci)->whereIn('esercizio_gestione.esercizio_id', $ids)->distinct()->get(['esercizio_gestione.esercizio_id as e']) as $r) {
                $usate[(int) $r->e] = true;
            }
        }
        $gestioniDelleVoci = DB::table('conti')->join('piani_conti', 'piani_conti.id', '=', 'conti.piano_conto_id')->whereIn('conti.id', $this->voci)
            ->pluck('piani_conti.gestione_id', 'conti.id')->map(fn ($id) => (int) $id)->all();
        foreach ($this->nonInCorso as $e) {
            $approvato = MillesimiDellEsercizio::approvato($e);
            $conSpese = isset($this->spese[(int) $e->id]);
            if (! $approvato && ($conSpese || isset($usate[(int) $e->id]))) {
                $this->terminati[] = $e;
            }
            if (! $conSpese) {
                continue;
            }
            // Le stagioni che continuano oltre l'esercizio, per le voci che hanno spese qui (1288): la parte di questo anno si divide con i millesimi
            // di questo anno, e il suo conguaglio sta nell'esercizio in cui la stagione finisce, finché quello non è approvato.
            $perGestione = [];
            foreach (array_keys($this->spese[(int) $e->id]) as $voce) {
                $perGestione[$gestioniDelleVoci[$voce] ?? 0][] = (int) $voce;
            }
            foreach ($perGestione as $gestioneId => $vociDellaGestione) {
                $gestione = $gestioneId === 0 ? null : Gestione::find($gestioneId);
                $stagione = $gestione === null ? null : StagioneDelPiano::stato($gestione, $e);
                $fine = $stagione['esercizio_della_fine'] ?? null;
                // Se l'esercizio della fine non c'è ancora la stagione è comunque aperta: la fine si legge dalla data della gestione.
                if ($stagione === null || $stagione['stato'] !== 'in_corso') {
                    continue;
                }
                // Già conguagliata nell'esercizio approvato in cui finisce: non si chiede, e «Anche per…», scelto per un'altra spesa, le lascia i millesimi
                // che quel rendiconto ha letto, come per le opere.
                if ($fine !== null && ($fine->chiusoAllaScrittura() || MillesimiDellEsercizio::approvato($fine))) {
                    $this->ferme[(int) $e->id][] = (int) $gestioneId;
                    $this->fermeDaDire[(int) $e->id][] = ['gestione' => $gestione, 'esercizio' => $fine];

                    continue;
                }
                $this->stagioni[] = ['gestione' => $gestione, 'esercizio' => $e, 'fine' => $fine, 'fine_data' => (string) $stagione['data_fine'],
                    'finita' => $fine !== null && (string) $stagione['data_fine'] <= now()->toDateString(), 'voci' => $vociDellaGestione, 'approvato' => $approvato];
            }
        }
        $this->leOpere($gestioniDelleVoci);
    }

    /**
     * Le opere delle voci toccate, non ancora conguagliate in un rendiconto approvato, che leggono i millesimi di un anno che non è in corso. Se leggono
     * quelli di oggi non c'è niente da chiedere. Un'opera finita e senza spese non divide più niente.
     *
     * Un'opera **senza ancora una delibera** può averla nell'ultimo anno chiuso: la tabella corretta a febbraio e il piano scritto dopo, con la delibera di
     * dicembre, prenderebbe i millesimi di prima della correzione senza che nessuno l'abbia chiesto.
     *
     * @param  array<int, int>  $gestioneDi  voce => gestione
     */
    private function leOpere(array $gestioneDi): void
    {
        foreach (Gestione::query()->whereIn('id', array_unique(array_values($gestioneDi)))->where('tipo', NaturaGestione::Straordinaria->value)->orderBy('id')->get() as $gestione) {
            $g = (int) $gestione->id;
            $anno = DeliberaDellOpera::annoDeiMillesimi($g);
            $fineData = $gestione->data_fine === null ? null : substr((string) $gestione->data_fine, 0, 10);
            $fine = $fineData === null ? null : $gestione->esercizi()->whereDate('esercizi.data_inizio', '<=', $fineData)->whereDate('esercizi.data_fine', '>=', $fineData)->first();
            [$esercizio, $perche] = $anno === null ? $this->senzaLaDelibera($gestione, $fine) : $this->cheLegge($anno, $g);
            if ($esercizio === null) {
                continue;
            }
            $voci = $this->vociDellOpera($gestione, $esercizio, array_keys(array_filter($gestioneDi, fn (int $x) => $x === $g)), $anno === null);
            if ($voci === []) {
                continue;
            }
            // Conguagliata in un anno approvato: non si chiede, e «Anche per…», scelto per un'altra spesa, le lascia i millesimi che ha letto.
            if (($dove = $this->giaConguagliata($gestione, $fine, $voci, $anno === null)) !== null) {
                $this->ferme[(int) $esercizio->id][] = $g;
                if ((int) $dove->id !== (int) $fine->id) {
                    $this->fermeDaDire[(int) $esercizio->id][] = ['gestione' => $gestione, 'esercizio' => $dove];
                }

                continue;
            }
            $conSpese = DB::table('righe_scritture')->join('scritture_contabili', 'scritture_contabili.id', '=', 'righe_scritture.scrittura_id')->whereNull('scritture_contabili.deleted_at')
                ->whereIn('righe_scritture.voce_spesa_id', $voci)->exists();
            $finita = $fineData !== null && $fineData <= now()->toDateString();
            if ($finita && ! $conSpese) {
                continue;
            }
            $approvato = MillesimiDellEsercizio::approvato($esercizio);
            if (! $approvato && ! in_array((int) $esercizio->id, array_map(fn (Esercizio $e) => (int) $e->id, $this->terminati), true)) {
                $this->terminati[] = $esercizio;
                usort($this->terminati, fn (Esercizio $a, Esercizio $b) => [(string) $a->data_inizio, $a->id] <=> [(string) $b->data_inizio, $b->id]);
            }
            $this->opere[$g] = $conSpese;
            $this->conRate = $this->conRate || DB::table('rate')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')->where('piani_rate.gestione_id', $g)->exists();
            // Senza la delibera il suo conguaglio non si calcola ancora: le cifre sono le spese fino a oggi, e nessun anno approvato le ha divise.
            $this->stagioni[] = ['gestione' => $gestione, 'esercizio' => $esercizio, 'fine' => $anno === null ? null : $fine, 'fine_data' => $fineData,
                'finita' => $anno !== null && $finita && $fine !== null, 'voci' => $voci, 'approvato' => $approvato, 'opera' => true, 'perche' => $perche];
        }
    }

    /**
     * L'esercizio da cui l'opera legge ciò che cambia, e perché: quello della delibera (o della fine), o il primo dopo in cui era compilato. Null se legge i
     * dati di oggi: allora segue il cambio qualunque sia la risposta.
     *
     * @param  array{id: int, perche: string}  $anno
     * @return array{0: ?Esercizio, 1: string}
     */
    private function cheLegge(array $anno, int $gestioneId): array
    {
        foreach ([$anno['id'], ...MillesimiDellEsercizio::dopoDi($anno['id'], $gestioneId)] as $i => $id) {
            $e = $this->nonInCorso->first(fn (Esercizio $e) => (int) $e->id === $id);
            if ($e !== null && ! $this->eraVuoto($e, $gestioneId)) {
                return [$e, $i === 0 ? $anno['perche'] : 'compilata'];
            }
        }

        return [null, $anno['perche']];
    }

    /**
     * Per un'opera senza delibera: l'ultimo anno chiuso, se è uno dei suoi (quello della fine, per un'opera finita) e la tabella era già compilata. Solo
     * quello: la delibera può essere ancora di dicembre, non di tre anni fa, e una straordinaria mai usata non si chiede a ogni cambio.
     *
     * @return array{0: ?Esercizio, 1: string}
     */
    private function senzaLaDelibera(Gestione $gestione, ?Esercizio $fine): array
    {
        $e = $this->nonInCorso->last();
        $finita = $fine !== null && $fine->stato !== Esercizio::IN_CORSO;
        $sua = $e !== null && ($finita ? (int) $e->id === (int) $fine->id : $gestione->esercizi()->where('esercizi.id', $e->id)->exists());

        return [$sua && ! $this->eraVuoto($e, (int) $gestione->id) ? $e : null, $finita ? 'manca_finita' : 'manca'];
    }

    /**
     * Le voci dell'opera che leggono davvero ciò che cambia: una voce passata a un'altra tabella con «Dal 2027» legge ancora quella della delibera, e non
     * quella di oggi.
     *
     * @param  list<int>  $voci
     * @return list<int>
     */
    private function vociDellOpera(Gestione $gestione, Esercizio $esercizio, array $voci, bool $senzaDelibera): array
    {
        if ($this->perVoce) {
            return $voci;
        }
        $ultimo = $gestione->esercizi()->orderByDesc('esercizi.data_inizio')->orderByDesc('esercizi.id')->first();
        $lettore = $senzaDelibera ? MillesimiDellEsercizio::propri($esercizio, (int) $gestione->id) : MillesimiDellEsercizio::per($ultimo, (int) $gestione->id);
        $legami = $lettore->legami($voci);

        return array_values(array_filter($voci, fn (int $v) => array_filter($legami[$v] ?? [], fn (object $l) => in_array((int) $l->tabella_id, $this->tabelle, true)) !== []));
    }

    /**
     * L'esercizio approvato che ha già conguagliato l'opera: quello in cui finisce, o uno dopo che ne ha diviso le spese arrivate dopo la fine. Senza la
     * delibera solo se quel conguaglio si è potuto calcolare (la competenza scritta sulle fatture): se no nessun anno l'ha ancora divisa.
     *
     * @param  list<int>  $voci
     */
    private function giaConguagliata(Gestione $gestione, ?Esercizio $fine, array $voci, bool $senzaDelibera): ?Esercizio
    {
        if ($fine === null) {
            return null;
        }
        $suoi = $gestione->esercizi()->pluck('esercizi.id')->map(fn ($id) => (int) $id)->all();
        foreach ($this->nonInCorso as $e) {
            $dellaFine = (int) $e->id === (int) $fine->id;
            if (! in_array((int) $e->id, $suoi, true) || (string) $e->data_inizio < (string) $fine->data_inizio || ! MillesimiDellEsercizio::approvato($e)
                || (! $dellaFine && array_intersect_key($this->spese[(int) $e->id] ?? [], array_flip($voci)) === [])) {
                continue;
            }
            if ($senzaDelibera && (app(ConsuntivoPerPersona::class)->perEsercizio($e)['gestioni'][(int) $gestione->id]['non_calcolabile'] ?? null) !== null) {
                continue;
            }

            return $e;
        }

        return null;
    }

    /** Fra le opere da chiedere ce n'è una che non ha ancora la delibera. */
    private function senzaDelibera(): bool
    {
        return array_filter($this->stagioni, fn (array $s) => in_array($s['perche'] ?? null, ['manca', 'manca_finita'], true)) !== [];
    }

    /** Com'era nell'anno dato, ciò che cambia non divideva niente: tutti i millesimi a zero, o nessuna tabella sulle voci di quella gestione. */
    private function eraVuoto(Esercizio $esercizio, int $gestioneId): bool
    {
        $lettore = MillesimiDellEsercizio::propri($esercizio, $gestioneId);
        if ($this->perVoce) {
            return array_filter($lettore->legami($this->voci)) === [];
        }
        foreach ($lettore->valori($this->tabelle) as $righe) {
            foreach ($righe as $q) {
                if ((float) ($q['valore'] ?? 0) !== 0.0) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Il cambio riguarda solo delle opere che non hanno ancora diviso niente, né spese né rate: chi scrive sta quasi sempre finendo o correggendo la tabella
     * con cui l'opera si dividerà, e la scelta già segnata è quella che le dà i valori nuovi. La decide comunque l'amministratore.
     */
    private function nienteAncoraDiviso(): bool
    {
        return $this->opere !== [] && ! $this->haSpese() && ! $this->conRate;
    }

    /** Qualcosa da chiedere: un anno terminato non approvato che il cambio tocca, o una stagione ancora aperta. */
    private function serve(): bool
    {
        return $this->terminati !== [] || $this->stagioni !== [];
    }

    private function haSpese(): bool
    {
        return $this->spese !== [] || in_array(true, $this->opere, true);
    }

    // ─── I conguagli ──────────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Le cifre che la finestra confronta, in tre parti che non si mescolano: `anni` è il conguaglio degli esercizi terminati non approvati; `parte` è, per
     * ogni stagione non ancora finita (la fine è dopo oggi, o l'esercizio della fine non c'è ancora), la parte della spesa già fatta; `stagione` è, per ogni
     * stagione già finita, il conguaglio che avrà nell'esercizio in cui finisce. Ogni parte: persona => unità => centesimi (per le altre due, dentro la gestione).
     *
     * @return array{anni: array<int, array<int, int>>, parte: array<int, array<int, array<int, int>>>, stagione: array<int, array<int, array<int, int>>>}
     */
    private function cifre(): array
    {
        $anni = [];
        foreach ($this->terminati as $e) {
            foreach (self::perUnita($e) as $aid => $perUnita) {
                foreach ($perUnita as $uid => $c) {
                    $anni[$aid][$uid] = ($anni[$aid][$uid] ?? 0) + $c;
                }
            }
        }
        $parte = [];
        $stagione = [];
        $speseLette = [];
        $conguagliLetti = [];
        foreach ($this->stagioni as $s) {
            $g = (int) $s['gestione']->id;
            if ($s['finita']) {
                if (isset($stagione[$g])) {
                    continue;
                }
                $conguagliLetti[(int) $s['fine']->id] ??= app(ConsuntivoPerPersona::class)->perEsercizio($s['fine']);
                foreach ($conguagliLetti[(int) $s['fine']->id]['persone'][$g] ?? [] as $aid => $perUnita) {
                    foreach ($perUnita as $uid => $riga) {
                        $stagione[$g][(int) $aid][(int) $uid] = (int) ($riga['conguaglio'] ?? 0);
                    }
                }
                $stagione[$g] ??= [];
            } elseif ($s['opera'] ?? false) {
                $parte[$g] = app(ConsuntivoPerPersona::class)->speseDellOperaFinora($s['gestione']);
            } else {
                $speseLette[(int) $s['esercizio']->id] ??= app(ConsuntivoPerPersona::class)->speseNelleStagioniCheContinuano($s['esercizio']);
                foreach ($speseLette[(int) $s['esercizio']->id][$g] ?? [] as $aid => $perUnita) {
                    foreach ($perUnita as $uid => $c) {
                        $parte[$g][(int) $aid][(int) $uid] = ($parte[$g][(int) $aid][(int) $uid] ?? 0) + $c;
                    }
                }
                $parte[$g] ??= [];
            }
        }

        return ['anni' => self::pulita($anni), 'parte' => array_map(fn (array $p) => self::pulita($p), $parte), 'stagione' => array_map(fn (array $p) => self::pulita($p), $stagione)];
    }

    /** Senza gli zeri e senza le persone vuote. @param array<int, array<int, int>> $per @return array<int, array<int, int>> */
    private static function pulita(array $per): array
    {
        $per = array_map(fn (array $u) => array_filter($u, fn (int $c) => $c !== 0), $per);

        return array_filter($per, fn (array $u) => $u !== []);
    }

    /** Il calcolo con la fotografia degli anni scelti riscritta **in memoria**: niente si scrive, e alla fine la memoria torna com'era. */
    private function provaAnche(callable $calcolo): mixed
    {
        $passi = [];
        foreach ($this->terminati as $e) {
            $passi[] = [$e, $this->tabelle, $this->perVoce ? $this->voci : [], null, $this->ferme[(int) $e->id] ?? []];
        }
        foreach ($this->stagioni as $s) {
            if ($s['approvato']) {
                $passi[] = [$s['esercizio'], $this->tabelle, $this->perVoce ? $s['voci'] : [], (int) $s['gestione']->id, []];
            }
        }
        $dentro = function (int $i) use (&$dentro, $passi, $calcolo) {
            if ($i === count($passi)) {
                return $calcolo();
            }
            [$e, $tabelle, $voci, $g, $ferme] = $passi[$i];

            return MillesimiDellEsercizio::comeSe($e, $tabelle, $voci, $g, fn () => $dentro($i + 1), $ferme);
        };

        return $dentro(0);
    }

    /** «Anche per…»: la fotografia degli esercizi terminati si riscrive con i dati nuovi, e quella della stagione per l'anno approvato (1288). */
    private function riscrivi(): bool
    {
        $scritto = false;
        // Lo stato si ricontrolla qui, dentro la transazione: fra la finestra e il «Salva» un altro amministratore può aver approvato l'anno, e la
        // fotografia di un anno approvato non si riscrive mai.
        foreach ($this->terminati as $e) {
            if (MillesimiDellEsercizio::approvato($e->fresh())) {
                continue;
            }
            MillesimiDellEsercizio::riscrivi($e, MillesimiDellEsercizio::ANCHE_PER, $this->tabelle, $this->perVoce ? $this->voci : [], null, $this->ferme[(int) $e->id] ?? []);
            $scritto = true;
        }
        foreach ($this->stagioni as $s) {
            if ($s['approvato'] && ! ($s['fine'] !== null && MillesimiDellEsercizio::approvato($s['fine']->fresh()))) {
                MillesimiDellEsercizio::riscrivi($s['esercizio'], MillesimiDellEsercizio::ANCHE_PER, $this->tabelle, $this->perVoce ? $s['voci'] : [], (int) $s['gestione']->id);
                $scritto = true;
            }
        }

        return $scritto;
    }

    /**
     * Il conguaglio per persona e per unità dell'esercizio, in centesimi: le righe delle gestioni e quelle da altre gestioni.
     *
     * @return array<int, array<int, int>>
     */
    private static function perUnita(Esercizio $esercizio): array
    {
        $letto = app(ConsuntivoPerPersona::class)->perEsercizio($esercizio);
        $per = [];
        foreach ($letto['persone'] ?? [] as $perPersona) {
            foreach ($perPersona as $aid => $perUnita) {
                foreach ($perUnita as $uid => $riga) {
                    $per[(int) $aid][(int) $uid] = ($per[(int) $aid][(int) $uid] ?? 0) + (int) ($riga['conguaglio'] ?? 0);
                }
            }
        }
        foreach ($letto['da_altre_gestioni']['persone'] ?? [] as $aid => $perUnita) {
            foreach ($perUnita as $uid => $riga) {
                $per[(int) $aid][(int) $uid] = ($per[(int) $aid][(int) $uid] ?? 0) + (int) ($riga['conguaglio'] ?? 0);
            }
        }

        return $per;
    }

    /** Il conguaglio per persona dell'esercizio, in centesimi (positivo = debito): le righe delle gestioni e quelle da altre gestioni. @return array<int, int> */
    public static function conguagli(Esercizio $esercizio): array
    {
        return array_map('array_sum', self::perUnita($esercizio));
    }

    // ─── La finestra ──────────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * I dati della finestra, per la pagina: il titolo, le due scelte con i loro testi e le cifre per persona (le prime due, e quante altre cambiano), la
     * scelta già segnata e la nota. I testi sono quelli della bozza approvata (decisioni 1284 e 1290).
     *
     * @param array<int, array<int, int>>|null $prima
     * @param array<int, array<int, int>>|null $prossimo
     * @param array<int, array<int, int>>|null $anche
     * @return array<string, mixed>
     */
    private function finestra(?array $prima, ?array $prossimo, ?array $anche): array
    {
        $vuote = ['anni' => [], 'parte' => [], 'stagione' => []];
        $prima ??= $vuote;
        $prossimo ??= $vuote;
        $anche ??= $vuote;
        $anni = array_map(fn (Esercizio $e) => self::etichetta($e), $this->terminati);
        $soloApprovate = $this->terminati === [];
        $consumi = $this->genere === 'consumi';
        $voce = $this->genere === 'voce';
        $prossimoNome = $this->prossimoNome();
        $il = fn (array $nomi) => self::elenco(array_map(fn (string $a) => 'il ' . $a, $nomi));
        $stagioni = array_values(array_unique(array_map(fn (array $s) => self::stagione($s['gestione'])['il'], $this->stagioni)));
        $diStagione = array_values(array_filter($this->stagioni, fn (array $s) => ! ($s['opera'] ?? false)));
        $opere = array_values(array_filter($this->stagioni, fn (array $s) => $s['opera'] ?? false));
        $nomiDelleOpere = self::nomi($opere);
        $anniDelleStagioni = array_values(array_unique(array_map(fn (array $s) => self::etichetta($s['esercizio']), $diStagione)));
        $fineDelleStagioni = array_values(array_unique(array_map(fn (array $s) => (string) CarbonImmutable::parse($s['fine_data'])->year, $diStagione)));
        $approvati = array_values(array_unique(array_map(fn (array $s) => self::etichetta($s['esercizio']), $this->stagioni)));

        // Il titolo di «Anche per…»: «Anche per il 2025 e il 2026», «Per tutto il riscaldamento 2026/27», «Per tutta la gestione «X»».
        $titoloAnche = $soloApprovate
            ? (count($this->stagioni) === 1 ? self::stagione($this->stagioni[0]['gestione'])['per_tutto'] : 'Anche per ' . self::elenco($stagioni))
            : 'Anche per ' . $il($anni) . ($this->stagioniApprovate() ? ' e per ' . self::elenco($stagioni) : '');
        $titoloProssimo = ($soloApprovate ? 'Solo dal ' : 'Dal ') . $prossimoNome;

        // «Dal 2027»: il passato resta com'era.
        $comePrima = $voce ? ($this->comePrima() ?? 'come prima') : 'con ' . ($consumi ? 'i consumi' : 'i millesimi') . ' di prima';
        $laParte = $diStagione === [] ? null : 'La parte del ' . self::elenco($anniDelleStagioni) . ' si divide ancora ' . $comePrima . '.';
        // Un'opera si divide tutta con i millesimi della delibera: anche le spese dell'anno in corso (1300).
        $lOpera = $this->fraseDelleOpere($opere, fn (string $nomi, bool $una) => $nomi . ($una ? ' resta divisa tutta ' : ' restano divise tutte ') . $comePrima . ', anche le spese del ' . $prossimoNome . '.', $comePrima);
        $testoProssimo = implode(' ', array_filter([$soloApprovate ? $laParte : self::siDivide($anni) . ' ancora ' . $comePrima . '.', $lOpera]));
        $parteAnche = $this->primaPersonaDellaParte($prima, $anche);
        if (! $soloApprovate && ! $voce && $this->persone($prima['anni'], $anche['anni'])['righe'] !== [] && $this->persone($prima['anni'], $prossimo['anni'])['righe'] === []) {
            $primo = $this->persone($prima['anni'], $anche['anni'])['righe'][0];
            $testoProssimo .= ' Il conguaglio ' . (count($anni) === 1 ? $anni[0] . ' ' : '') . 'di ' . $primo['nome'] . ' resta ' . self::cifra($primo['prima']) . '.';
        } elseif ($parteAnche !== null && ! $voce && $this->persone($prima['parte'][$parteAnche['g']] ?? [], $prossimo['parte'][$parteAnche['g']] ?? [])['righe'] === []) {
            $testoProssimo .= ' La parte di ' . $parteAnche['nome'] . ' nelle spese ' . $parteAnche['dove'] . ' resta ' . self::cifra($parteAnche['prima']) . '.';
        }

        // «Anche per…»: la correzione.
        $aNuovo = $voce ? 'così' : 'con i ' . ($consumi ? 'consumi' : 'millesimi') . ' nuovi';
        $cambiaLOpera = $this->fraseDelleOpere($opere, fn (string $nomi, bool $una) => $nomi . ($una ? ' si divide tutta ' : ' si dividono tutte ') . $aNuovo . '.', $aNuovo);
        $testoAnche = match (true) {
            $soloApprovate => implode(' ', array_filter([$diStagione === [] ? null : 'Anche per la parte spesa nel ' . self::elenco($anniDelleStagioni) . '.', $cambiaLOpera])),
            $voce => 'La nuova divisione vale anche per ' . $il($anni) . '.',
            $consumi => 'Sono i consumi ' . self::elenco(array_map(fn (string $a) => 'del ' . $a, $anni)) . '.',
            default => 'È la correzione di un errore.',
        } . ($soloApprovate || $cambiaLOpera === null ? '' : ' ' . $cambiaLOpera) . $this->restanoFerme();

        $nienteDiviso = $this->nienteAncoraDiviso();
        // Un'opera senza delibera, e nessuna cifra che cambia: nessuno ha ancora diviso quelle spese, e chi scrive sta correggendo la tabella.
        $segnata = $consumi || $nienteDiviso || ($this->senzaDelibera() && $prossimo == $anche) ? self::ANCHE : self::PROSSIMO;
        $scelta = fn (string $valore, string $titolo, string $testo, array $cifre) => ['valore' => $valore, 'titolo' => $titolo, 'testo' => trim($testo),
            'cifre' => $cifre, 'consigliata' => $segnata === $valore];
        $due = [
            self::PROSSIMO => $scelta(self::PROSSIMO, $titoloProssimo, $testoProssimo, $this->gruppiDelleCifre($prima, $prossimo, $anni)),
            self::ANCHE => $scelta(self::ANCHE, $titoloAnche, $testoAnche, $this->gruppiDelleCifre($prima, $anche, $anni)),
        ];

        $delleOpere = $opere === [] ? null : $this->percheLeOpere($opere);
        $quando = match (true) {
            $soloApprovate && $diStagione === [] => ucfirst($il($approvati)) . (count($approvati) === 1 ? ' è approvato.' : ' sono approvati.') . ' ' . $delleOpere,
            $soloApprovate => ucfirst($il($anniDelleStagioni)) . ' è approvato, ma ' . self::elenco(array_values(array_unique(array_map(fn (array $s) => self::stagione($s['gestione'])['il'], $diStagione))))
                . ' si conguaglia nel ' . self::elenco($fineDelleStagioni) . ', e una parte della spesa è del ' . self::elenco($anniDelleStagioni) . '.' . ($delleOpere === null ? '' : ' ' . $delleOpere),
            count($anni) === 1 => 'Il ' . $anni[0] . ' è terminato e non è ancora approvato.',
            default => ucfirst($il($anni)) . ' sono terminati e non sono ancora approvati.',
        } . ($nienteDiviso ? ' ' . $nomiDelleOpere . (count($opere) === 1 ? ' non ha' : ' non hanno') . ' ancora spese né rate.' : '');
        $misura = ['mtcubi' => 'in metri cubi', 'kwatt' => 'in kilowatt', 'persone' => 'in persone'][$this->misura] ?? null;

        return [
            'genere' => $this->genere,
            'titolo' => match ($this->genere) {
                'voce' => 'Da quando vale la nuova divisione di «' . $this->nome . '»?',
                'consumi' => 'Da quando valgono i nuovi consumi?',
                default => 'Da quando valgono i nuovi millesimi?',
            },
            'sottotitolo' => $voce
                ? ($this->divisionePrima === null ? '' : 'Prima: ' . $this->divisionePrima . '. Adesso: ' . self::parole(MillesimiDellEsercizio::legamiDiOggi($this->voci)[$this->voci[0]] ?? []) . '. ') . $quando
                : 'Tabella «' . $this->nome . '»' . ($consumi && $misura !== null ? ', ' . $misura : '') . '. ' . $quando,
            'scelte' => [$due[$segnata], $due[$segnata === self::PROSSIMO ? self::ANCHE : self::PROSSIMO]],
            'predefinita' => $segnata,
            'nota' => $soloApprovate ? 'Il rendiconto ' . self::elenco($approvati) . ' approvato non cambia: non aveva ancora diviso quella spesa.' . ($opere === [] ? '' : ' Le rate già chieste non cambiano.')
                : 'Le rate già chieste non cambiano. Un anno approvato non cambia mai.',
            'esercizi' => array_map(fn (Esercizio $e) => ['id' => (int) $e->id, 'nome' => self::etichetta($e)], $this->terminati),
        ];
    }

    /**
     * Che cosa succede alle opere con una scelta: quelle con la delibera con la frase data, quelle che ancora non ce l'hanno con «Con la delibera nel 2026, …».
     *
     * @param  list<array<string, mixed>>  $opere
     * @param  callable(string, bool): string  $frase
     */
    private function fraseDelleOpere(array $opere, callable $frase, string $come): ?string
    {
        $frasi = [];
        $con = array_values(array_filter($opere, fn (array $s) => ! in_array($s['perche'], ['manca', 'manca_finita'], true)));
        if ($con !== []) {
            $frasi[] = $frase(self::nomi($con), count($con) === 1);
        }
        foreach (self::perAnno(array_filter($opere, fn (array $s) => $s['perche'] === 'manca')) as $anno => $sue) {
            $frasi[] = 'Con la delibera nel ' . $anno . ', ' . self::nomi($sue) . (count($sue) === 1 ? ' si dividerà ' : ' si divideranno ') . $come . '.';
        }
        foreach (self::perAnno(array_filter($opere, fn (array $s) => $s['perche'] === 'manca_finita')) as $anno => $sue) {
            $frasi[] = self::nomi($sue) . (count($sue) === 1 ? ', finita nel ' . $anno . ', si dividerà ' : ', finite nel ' . $anno . ', si divideranno ') . $come . ' quando ci sarà la delibera.';
        }

        return $frasi === [] ? null : implode(' ', $frasi);
    }

    /** « «Facciata» resta con i millesimi di prima: è già conguagliata nel 2027, approvato.»: un'opera o una stagione dell'anno che si riscrive, che un anno dopo ha già diviso. */
    private function restanoFerme(): string
    {
        $frasi = [];
        foreach ($this->terminati as $e) {
            foreach ($this->fermeDaDire[(int) $e->id] ?? [] as $f) {
                $frasi[$f['gestione']->id] = ' «' . trim((string) $f['gestione']->nome) . '» resta ' . ($this->perVoce ? 'divisa come prima' : 'con i millesimi di prima') . ': è già conguagliata nel '
                    . self::etichetta($f['esercizio']) . ', che è approvato.';
            }
        }

        return implode('', $frasi);
    }

    /** Perché un anno approvato si chiede ancora: i millesimi delle opere sono i suoi, e nessun rendiconto le ha conguagliate. @param list<array<string, mixed>> $opere */
    private function percheLeOpere(array $opere): string
    {
        $frasi = [];
        foreach (['delibera', 'fine', 'compilata', 'manca', 'manca_finita'] as $perche) {
            foreach (self::perAnno(array_filter($opere, fn (array $s) => $s['perche'] === $perche)) as $anno => $sue) {
                $una = count($sue) === 1;
                $frasi[] = self::nomi($sue) . (in_array($perche, ['manca', 'manca_finita'], true)
                    ? ($una ? ' non ha' : ' non hanno') . ' ancora la data della delibera: ' . ($perche === 'manca' ? 'se è del ' . $anno : ($una ? 'finita' : 'finite') . ' nel ' . $anno) . ', si '
                        . ($una ? 'dividerà' : 'divideranno') . ' con i millesimi del ' . $anno . '.'
                    : ($una ? ' si divide' : ' si dividono') . ' con i millesimi ' . match ($perche) {
                        'delibera' => 'dell\'anno della delibera, il ' . $anno . ',',
                        'fine' => 'dell\'anno in cui ' . ($una ? 'è finita' : 'sono finite') . ', il ' . $anno . ',',
                        default => 'del ' . $anno . ', il primo anno in cui ' . ($this->perVoce ? 'la voce aveva una tabella' : 'la tabella era compilata') . ',',
                    } . ' e non ' . ($una ? 'è ancora conguagliata.' : 'sono ancora conguagliate.'));
            }
        }

        return implode(' ', $frasi);
    }

    /** @param array<array-key, array<string, mixed>> $opere @return array<string, list<array<string, mixed>>> */
    private static function perAnno(array $opere): array
    {
        $per = [];
        foreach ($opere as $s) {
            $per[self::etichetta($s['esercizio'])][] = $s;
        }

        return $per;
    }

    /** @param list<array<string, mixed>> $opere */
    private static function nomi(array $opere): string
    {
        return self::elenco(array_map(fn (array $s) => '«' . trim((string) $s['gestione']->nome) . '»', $opere));
    }

    /** La prima persona che cambia nella parte di una stagione non finita, o di un'opera: gestione, nome, di quali spese e la cifra di prima. @return array{g: int, nome: string, dove: string, prima: int}|null */
    private function primaPersonaDellaParte(array $da, array $a): ?array
    {
        foreach (array_unique([...array_keys($da['parte']), ...array_keys($a['parte'])]) as $g) {
            $righe = $this->persone($da['parte'][$g] ?? [], $a['parte'][$g] ?? [])['righe'];
            if ($righe !== []) {
                $s = $this->dellaGestione((int) $g);

                return ['g' => (int) $g, 'nome' => $righe[0]['nome'], 'dove' => ($s['opera'] ?? false) ? self::stagione($s['gestione'])['del'] : 'del ' . $this->anniDellaStagione((int) $g), 'prima' => $righe[0]['prima']];
            }
        }

        return null;
    }

    /** Gli anni in cui la stagione ha la sua parte di spesa: «2026». */
    private function anniDellaStagione(int $gestioneId): string
    {
        $anni = [];
        foreach ($this->stagioni as $s) {
            if ((int) $s['gestione']->id === $gestioneId) {
                $anni[] = self::etichetta($s['esercizio']);
            }
        }

        return self::elenco(array_values(array_unique($anni)));
    }

    /** La prima voce della stagione di quella gestione. @return array<string, mixed> */
    private function dellaGestione(int $gestioneId): array
    {
        foreach ($this->stagioni as $s) {
            if ((int) $s['gestione']->id === $gestioneId) {
                return $s;
            }
        }

        return [];
    }

    /**
     * Le cifre che cambiano fra due stati, in gruppi e nell'ordine: prima l'anno, poi la parte delle stagioni non finite, poi il conguaglio di quelle già
     * finite. Il titolo di un gruppo dice di che cifra parla, e ogni persona ha la sua riga.
     *
     * @param list<string> $anni
     * @return list<array{titolo: string, righe: list<array{nome: string, prima: string, dopo: string}>, altre: ?string}>
     */
    private function gruppiDelleCifre(array $da, array $a, array $anni): array
    {
        $gruppi = [$this->gruppo('Conguaglio ' . self::elenco($anni), $this->persone($da['anni'], $a['anni']))];
        foreach (array_unique([...array_keys($da['parte']), ...array_keys($a['parte'])]) as $g) {
            $s = $this->dellaGestione((int) $g);
            $gruppi[] = $this->gruppo(($s['opera'] ?? false) ? 'Spese ' . self::stagione($s['gestione'])['del'] . ' fino a oggi'
                : 'Spese ' . $this->anniDellaStagione((int) $g) . ' ' . self::stagione($s['gestione'])['del'] . ', che si conguaglia nel ' . CarbonImmutable::parse($s['fine_data'])->year,
                $this->persone($da['parte'][$g] ?? [], $a['parte'][$g] ?? []), false);
        }
        foreach (array_unique([...array_keys($da['stagione']), ...array_keys($a['stagione'])]) as $g) {
            $s = $this->dellaGestione((int) $g);
            $gruppi[] = $this->gruppo('Conguaglio ' . self::stagione($s['gestione'])['del'] . ', nel rendiconto ' . CarbonImmutable::parse($s['fine_data'])->year,
                $this->persone($da['stagione'][$g] ?? [], $a['stagione'][$g] ?? []));
        }

        return array_values(array_filter($gruppi));
    }

    private function stagioniApprovate(): bool
    {
        foreach ($this->stagioni as $s) {
            if ($s['approvato']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Chi cambia fra due stati, per persona (e per unità se il totale della persona non cambia): le righe in ordine di cifra, con il nome.
     *
     * @param array<int, array<int, int>> $da
     * @param array<int, array<int, int>> $a
     * @return array{righe: list<array{nome: string, unita: ?string, prima: int, dopo: int}>, altre: int}
     */
    private function persone(array $da, array $a): array
    {
        $prima = array_map('array_sum', $da);
        $dopo = array_map('array_sum', $a);
        $differenze = [];
        foreach (array_unique([...array_keys($prima), ...array_keys($dopo)]) as $aid) {
            $d = ($dopo[$aid] ?? 0) - ($prima[$aid] ?? 0);
            if ($d !== 0) {
                $differenze[(int) $aid] = $d;
            }
        }
        $righe = [];
        if ($differenze !== []) {
            uksort($differenze, fn ($x, $y) => abs($differenze[$y]) <=> abs($differenze[$x]) ?: $x <=> $y);
            foreach ($differenze as $aid => $d) {
                $righe[] = ['nome' => (string) (Anagrafica::whereKey($aid)->value('nome') ?? 'una persona'), 'unita' => null, 'prima' => (int) ($prima[$aid] ?? 0), 'dopo' => (int) ($dopo[$aid] ?? 0)];
            }

            return ['righe' => $righe, 'altre' => 0];
        }
        $unita = [];
        foreach (array_unique([...array_keys($da), ...array_keys($a)]) as $aid) {
            foreach (array_unique([...array_keys($da[$aid] ?? []), ...array_keys($a[$aid] ?? [])]) as $uid) {
                $d = ($a[$aid][$uid] ?? 0) - ($da[$aid][$uid] ?? 0);
                if ($d !== 0) {
                    $unita[] = ['persona' => (int) $aid, 'unita' => (int) $uid, 'd' => $d];
                }
            }
        }
        usort($unita, fn ($x, $y) => abs($y['d']) <=> abs($x['d']) ?: [$x['persona'], $x['unita']] <=> [$y['persona'], $y['unita']]);
        foreach ($unita as $u) {
            $righe[] = ['nome' => (string) (Anagrafica::whereKey($u['persona'])->value('nome') ?? 'una persona'),
                'unita' => (string) (Immobile::whereKey($u['unita'])->value('nome') ?? 'un\'unità'),
                'prima' => (int) ($da[$u['persona']][$u['unita']] ?? 0), 'dopo' => (int) ($a[$u['persona']][$u['unita']] ?? 0)];
        }

        return ['righe' => $righe, 'altre' => 0];
    }

    /**
     * Un gruppo della finestra: le prime due persone, «Anna Bianchi», «€ 2.046,20», «€ 2.133,24», e le altre in una parola. Di un conguaglio (`$conIlVerso`) si
     * dice sempre da che parte va: nel titolo quando le cifre mostrate vanno tutte dalla stessa parte, accanto a ognuna quando non è così. Null se niente cambia.
     *
     * @param array{righe: list<array{nome: string, unita: ?string, prima: int, dopo: int}>, altre: int} $cifre
     * @return array{titolo: string, righe: list<array{nome: string, prima: string, dopo: string}>, altre: ?string}|null
     */
    private function gruppo(string $titolo, array $cifre, bool $conIlVerso = true): ?array
    {
        $righe = array_slice($cifre['righe'], 0, 2);
        if ($righe === []) {
            return null;
        }
        $versi = array_values(array_unique(array_filter(array_map(ParoleDelConguaglio::verso(...), [...array_column($righe, 'prima'), ...array_column($righe, 'dopo')]))));
        $nelTitolo = ! $conIlVerso || count($versi) < 2;
        $cifra = fn (int $c) => ($nelTitolo || $c === 0 ? '' : ParoleDelConguaglio::verso($c) . ' ') . MoneyHelper::format(abs($c));
        $altre = count($cifre['righe']) - count($righe);

        return [
            'titolo' => $titolo . ($conIlVerso && count($versi) === 1 ? ', ' . $versi[0] : ''),
            'righe' => array_map(fn (array $r) => ['nome' => $r['nome'] . ($r['unita'] === null ? '' : ', «' . $r['unita'] . '»'), 'prima' => $cifra($r['prima']), 'dopo' => $cifra($r['dopo'])], $righe),
            'altre' => $altre === 0 ? null : 'Cambia anche per ' . ($altre === 1 ? 'un\'altra persona' : 'altre ' . $altre . ' persone') . '.',
        ];
    }

    /** «€ 250,00», o «un credito di € 100,00» per una cifra sotto lo zero. */
    private static function cifra(int $centesimi): string
    {
        return $centesimi < 0 ? 'un credito di ' . MoneyHelper::format(abs($centesimi)) : MoneyHelper::format($centesimi);
    }

    /** Il nome dell'esercizio dopo l'ultimo non in corso: «2027», o «2027/28» se ne tocca due. */
    private function prossimoNome(): string
    {
        $inCorso = Esercizio::apertoPiuRecente($this->condominioId);
        if ($inCorso !== null) {
            return self::etichetta($inCorso);
        }
        $ultimo = $this->nonInCorso->last();
        $dal = CarbonImmutable::parse((string) $ultimo->data_fine)->addDay();
        $al = $dal->addYear()->subDay();

        return $dal->year === $al->year ? (string) $dal->year : $dal->year . '/' . substr((string) $al->year, 2);
    }

    /** «2026», o «2026/27» per un esercizio a cavallo. */
    public static function etichetta(Esercizio $e): string
    {
        $dal = CarbonImmutable::parse((string) $e->data_inizio);
        $al = CarbonImmutable::parse((string) $e->data_fine);

        return $dal->year === $al->year ? (string) $dal->year : $dal->year . '/' . substr((string) $al->year, 2);
    }

    /**
     * Il nome di una stagione, in una funzione sola (la finestra, il registro, la riga): «il riscaldamento 2026/27» se il nome comincia con «Riscaldamento»,
     * «la gestione «Ordinaria scala B»» negli altri casi. Per il riscaldamento gli anni si aggiungono solo se il nome non ne ha già, e si leggono dalle date della gestione.
     *
     * @return array{il: string, del: string, per_tutto: string}
     */
    private static function stagione(Gestione $gestione): array
    {
        $periodo = \App\Support\PeriodoCompetenza::daGestione($gestione);
        $anni = '';
        if ($periodo !== null) {
            $dal = (int) $periodo->dal->year;
            $al = (int) $periodo->al->year;
            $anni = $dal === $al ? (string) $dal : $dal . '/' . substr((string) $al, 2);
        }
        $nome = trim((string) $gestione->nome);
        $pieno = preg_match('/\b(19|20)\d{2}\b/', $nome) === 1 || $anni === '' ? $nome : $nome . ' ' . $anni;
        if (mb_stripos($nome, 'riscaldamento') === 0) {
            $minuscolo = mb_strtolower(mb_substr($pieno, 0, 1)) . mb_substr($pieno, 1);

            return ['il' => 'il ' . $minuscolo, 'del' => 'del ' . $minuscolo, 'per_tutto' => 'Per tutto il ' . $minuscolo];
        }

        return ['il' => 'la gestione «' . $nome . '»', 'del' => 'della gestione «' . $nome . '»', 'per_tutto' => 'Per tutta la gestione «' . $nome . '»'];
    }

    /** «il 2025 e il 2026»: gli elementi uniti con virgola e «e». @param list<string> $voci */
    private static function elenco(array $voci): string
    {
        $voci = array_values($voci);
        if (count($voci) <= 1) {
            return $voci[0] ?? '';
        }

        return implode(', ', array_slice($voci, 0, -1)) . ' e ' . $voci[count($voci) - 1];
    }

    /** «Il 2026 si divide» / «Il 2025 e il 2026 si dividono». @param list<string> $anni */
    private static function siDivide(array $anni): string
    {
        return count($anni) === 1 ? 'Il ' . $anni[0] . ' si divide' : 'Il ' . implode(', il ', array_slice($anni, 0, -1)) . ' e il ' . $anni[count($anni) - 1] . ' si dividono';
    }

    /** «60 e 40» per una voce su più tabelle; null per una tabella sola. */
    private function comePrima(): ?string
    {
        if ($this->divisionePrima === null || ! str_contains($this->divisionePrima, ', ')) {
            return null;
        }
        preg_match_all('/([0-9]+(?:,[0-9]+)?) %/', $this->divisionePrima, $m);

        return count($m[1]) >= 2 ? self::elenco(array_values($m[1])) : null;
    }

    /**
     * ««Proprietà» 60 %, «Scale» 40 %»: le tabelle di una voce con i coefficienti, e le percentuali fra i soggetti quando non sono tutte al proprietario.
     *
     * @param list<array<string, mixed>> $legami come li dà `MillesimiDellEsercizio::legamiDiOggi`
     */
    private static function parole(array $legami): string
    {
        if ($legami === []) {
            return 'nessuna tabella';
        }
        $nomi = DB::table('tabelle')->whereIn('id', array_map(fn (array $l) => (int) $l['tabella_id'], $legami))->pluck('nome', 'id');
        $numero = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', ''), '0'), ',');

        return implode(', ', array_map(function (array $l) use ($nomi, $numero) {
            $r = collect($l['ripartizioni'] ?? []);
            $soggetti = $r->isEmpty() || ($r->count() === 1 && $r[0]['soggetto'] === 'proprietario' && (float) $r[0]['percentuale'] === 100.0) ? ''
                : ' (' . $r->map(fn (array $x) => $x['soggetto'] . ' ' . $numero($x['percentuale']) . ' %')->implode(', ') . ')';

            return '«' . ($nomi[(int) $l['tabella_id']] ?? 'tabella') . '» ' . $numero($l['coefficiente']) . ' %' . $soggetti;
        }, $legami));
    }
}
