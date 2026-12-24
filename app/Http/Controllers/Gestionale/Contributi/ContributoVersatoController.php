<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Contributi;

use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Helpers\DateHelper;
use App\Actions\Cassa\RegistraContributoInCassaAction;
use App\Enums\EventoTipo;
use App\Helpers\MoneyHelper;
use App\Http\Controllers\Assemblee\DeliberaNelleSchede;
use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContributoVersato;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RigaRiparto;
use App\Models\Immobile;
use App\Models\TitolaritaImmobile;
use App\Services\Assemblee\CollegamentiDelleDelibere;
use App\Services\Assemblee\DeliberaInParole;
use App\Services\Gestionale\DeliberaDellOpera;
use App\Services\Gestionale\InboxService;
use App\Services\Gestionale\MillesimiDellEsercizio;
use App\Services\Gestionale\GiaVersatoInCassa;
use App\Services\Gestionale\SaldoCassaService;
use App\Traits\HasEsercizio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use App\Services\Riparto\RisolutoreTitolari;

/**
 * Registrazione di quanto ciascuna unità ha GIÀ VERSATO verso una voce di spesa.
 *
 * Serve quando un condominio arriva da un altro gestionale portandosi dietro un
 * accantonamento già raccolto: senza questo dato il motore di riparto richiede
 * l'intera spesa una seconda volta (docs/fondo_accantonato_e_quadratura_sp.md §4).
 */
class ContributoVersatoController extends Controller
{
    /** La fine della frase di una cassa che la correzione porta, o lascia, sotto zero. */
    private const CASSA_SOTTO_ZERO = '. Controlla le uscite già registrate.';

    use HasEsercizio;

    /** Elenco delle voci di spesa con lo stato della copertura già versata. */
    public function index(Condominio $condominio): Response
    {
        $voci = Conto::query()
            ->whereHas('pianoConto', fn ($q) => $q->where('condominio_id', $condominio->id))
            ->where('tipo', 'spesa')
            ->where('attivo', true)
            // I capitoli sono contenitori, non spese: non si versa nulla "verso" un
            // capitolo, si versa verso i sottoconti che lo compongono (beta.22).
            ->where('is_capitolo', false)
            // Solo le voci marcate esplicitamente "da esercizio precedente" in
            // creazione (beta.27): senza questo filtro comparivano TUTTE le voci
            // di spesa del piano dei conti, confuso su decine di voci quando solo
            // una richiede il già versato. Una voce con coperture GIÀ registrate
            // resta comunque visibile anche se non spuntata (o spuntata dopo):
            // i dati reali non scompaiono mai per un flag mancante.
            ->where(function ($q) {
                $q->where('richiede_gia_versato', true)
                    ->orWhereHas('contributiVersati');
            })
            ->with('pianoConto.gestione')
            ->get();

        $coperture = ContributoVersato::query()
            ->where('condominio_id', $condominio->id)
            ->where('target_type', Conto::class)
            ->selectRaw('target_id, SUM(importo_cents) as totale, COUNT(DISTINCT immobile_id) as unita')
            ->groupBy('target_id')
            ->get()
            ->keyBy('target_id');

        // Coda 438: per quale esercizio vale il già versato di ogni voce (decisione 183.1), a parole.
        $eserciziDelVersato = ContributoVersato::query()
            ->where('condominio_id', $condominio->id)
            ->where('target_type', Conto::class)
            ->select('target_id', 'esercizio_id')
            ->distinct()
            ->get()
            ->groupBy('target_id');
        $nomiEsercizi = \App\Models\Esercizio::where('condominio_id', $condominio->id)->pluck('nome', 'id');
        $inCassa = GiaVersatoInCassa::delCondominio((int) $condominio->id);

        return Inertia::render('gestionale/contributi/ContributiList', [
            'condominio' => $condominio,
            // GestionaleHeader legge page.props.esercizio?.id per costruire i link
            // Gestioni/Piani Conti/Piano Rate: senza questo prop, generatePath()
            // produce un letterale "undefined" nell'URL — 404 al click, bug
            // pre-esistente (non di questa sessione) rilevato dall'utente proprio
            // su questa pagina. Stesso pattern (HasEsercizio) già usato altrove
            // nel gestionale (es. FatturaPassivaController).
            'esercizio' => $this->getEsercizioCorrente($condominio),
            'voci' => $voci->map(function (Conto $c) use ($coperture, $eserciziDelVersato, $nomiEsercizi, $inCassa) {
                $cop = $coperture->get($c->id);
                $esercizi = collect($eserciziDelVersato->get($c->id, []))->pluck('esercizio_id')->unique()->values();

                return [
                    'id'              => $c->id,
                    'nome'            => $c->nome,
                    'gestione'        => $c->pianoConto?->gestione?->nome,
                    'gestione_tipo'   => $c->pianoConto?->gestione?->tipo,
                    'importo_cents'   => (int) $c->importo,
                    'coperto_cents'   => (int) ($cop->totale ?? 0),
                    'unita_coperte'   => (int) ($cop->unita ?? 0),
                    'vale_per'        => match (true) {
                        $esercizi->isEmpty() => null,
                        $esercizi->count() > 1 => 'Più esercizi',
                        $esercizi->first() === null => self::TUTTI_GLI_ESERCIZI,
                        default => (string) ($nomiEsercizi[$esercizi->first()] ?? ''),
                    },
                    // Coda 1234: una cassa con più o con meno del già versato della voce; la pagina della voce dice quale e di quanto.
                    'cassa_diversa'   => collect($inCassa[$c->id] ?? [])->contains(fn (array $x) => $x['accreditato'] !== $x['dichiarato']),
                ];
            })->values(),
        ]);
    }

    /** Form di inserimento: unità, millesimi, quota lorda e contributo già versato. */
    public function edit(Condominio $condominio, Conto $conto): Response
    {
        abort_unless($conto->pianoConto?->condominio_id === $condominio->id, 404);
        abort_if((bool) $conto->is_capitolo, 404);


        $importo = (int) $conto->importo;

        // Peso di ciascuna unità sulla spesa, mediando le tabelle collegate secondo
        // il loro coefficiente: è la stessa base che usa il motore di riparto.
        //
        // ATTENZIONE — questa è una STIMA, non l'algoritmo del motore reale
        // (CalcoloQuoteService::distribuisciSuTabelle): non conosce le
        // ripartizioni per soggetto (proprietario/inquilino) né la cascata di
        // risoluzione su anagrafiche non attive. Su una voce con tabelle
        // "semplici" (100% proprietario, tutti attivi — il caso comune per un
        // accantonamento migrato) il risultato coincide; altrimenti no. Per
        // questo sotto si rileva quando siamo in un caso "semplice" o no, e la
        // UI lo segnala esplicitamente invece di mostrare un numero come se
        // fosse definitivo.
        $pesi = [];
        $immobili = [];
        $ripartizioneNonStandard = false;

        // Un'opera si divide tutta con i millesimi della sua delibera (Coda 1039): la quota è quella, anche se oggi la tabella è un'altra. Le altre gestioni
        // con i millesimi di oggi.
        $gestione = $conto->pianoConto->gestione;
        $ultimo = $gestione !== null && DeliberaDellOpera::esercizioDeiMillesimi((int) $gestione->id) !== null
            ? $gestione->esercizi()->orderByDesc('esercizi.data_inizio')->orderByDesc('esercizi.id')->first() : null;
        $lettore = MillesimiDellEsercizio::per($ultimo, (int) ($gestione?->id ?? 0));
        $legami = $lettore->legami([(int) $conto->id])[(int) $conto->id] ?? [];
        $valori = $lettore->valori(array_map(fn (object $l) => (int) $l->tabella_id, $legami));
        $unita = Immobile::query()->whereIn('id', array_unique(array_merge(...array_map('array_keys', array_values($valori) ?: [[]]))))->get(['id', 'nome', 'interno'])->keyBy('id');

        foreach ($legami as $legame) {
            $quote = $valori[(int) $legame->tabella_id] ?? [];
            $coeff = (float) $legame->coefficiente;

            if ($coeff <= 0) {
                continue;
            }

            // Una sola riga proprietario=100% è la ripartizione di default,
            // implicita anche quando non c'è alcuna riga configurata. Qualunque
            // altra cosa (più soggetti, percentuali diverse, o soggetto diverso
            // da proprietario) non è rappresentata da questa stima.
            $rip = collect($legame->ripartizioni);
            if ($rip->isNotEmpty()
                && !($rip->count() === 1
                    && $rip->first()->soggetto === 'proprietario'
                    && (float) $rip->first()->percentuale === 100.0)) {
                $ripartizioneNonStandard = true;
            }

            $somma = array_sum(array_map(fn (array $q) => (float) $q['valore'], $quote));
            if ($somma <= 0) {
                continue;
            }

            foreach ($quote as $id => $q) {
                $immobile = $unita->get($id);
                if ($immobile === null || (float) $q['valore'] <= 0) {
                    continue;
                }

                $immobili[$id] ??= [
                    'id'        => $id,
                    'nome'      => $immobile->nome,
                    'interno'   => $immobile->interno,
                    'millesimi' => 0.0,
                ];
                $immobili[$id]['millesimi'] += (float) $q['valore'];

                $pesi[$id] = ($pesi[$id] ?? 0) + ((float) $q['valore'] / $somma) * ($coeff / 100);
            }
        }

        $pesoTotale = array_sum($pesi) ?: 1.0;

        // Con ripartizione di default (proprietario 100%), il motore NON applica
        // alcuna cascata di fallback se manca un proprietario attivo — l'unità va
        // dritta nel bucket "scoperto" (CalcoloQuoteService::distribuisciSuTabelle).
        // Qui basta verificare se ogni immobile coinvolto ha almeno un
        // proprietario attivo per sapere se rischia di finire scoperta.
        $immobiliSenzaProprietarioAttivo = DB::table('immobili as i')
            ->whereIn('i.id', array_keys($immobili))
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('anagrafica_immobile as ai')
                    ->whereColumn('ai.immobile_id', 'i.id')
                    ->where('ai.tipologia', 'proprietario');
                app(RisolutoreTitolari::class)->vincolaQuery($q, null, 'ai');
            })
            ->pluck('i.id')
            ->all();

        $stimaSemplificata = $ripartizioneNonStandard || !empty($immobiliSenzaProprietarioAttivo);

        // D8 (docs/fondo_accantonato_e_quadratura_sp.md) e decisione 17 (B2): la copertura senza persona
        // è dell'IMMOBILE — su una ripartizione mista (proprietario/inquilino) il netting la sottrae dal
        // lordo dell'unità prima di spaccarlo fra i soggetti, e un versamento «dell'unità» sconta anche
        // l'inquilino. Dalla beta.31 la riga può portare la PERSONA («versato da»): allora sconta solo il
        // lordo di quella persona, e l'avanzo resta a suo nome (eccedenza). L'avviso resta per le righe
        // senza persona.
        $ripartizioneMista = $ripartizioneNonStandard;

        $giaVersato = ContributoVersato::query()
            ->where('target_type', Conto::class)
            ->where('target_id', $conto->id)
            ->get()
            ->groupBy('immobile_id');

        // Chi può aver versato, unità per unità: i titolari di diritto reale di oggi e, dopo di loro, chi lo è stato (ha venduto), con i suoi
        // periodi. La pagina non ha una data del versamento: a chi va lo decide l'amministratore.
        $oggi = DateHelper::oggiUtenteImmutable();
        // La parte di ciascuno si conta per giorni nell'esercizio, come nel piano: gli esercizi della voce, e quello su cui la pagina calcola.
        $esercizi = $this->eserciziDellaVoce($conto, $condominio);

        // V01 (1.13.0-beta.2, decisione 1115): la pagina mostra le righe di un esercizio solo, quello di «Vale per», perché il salvataggio sostituisce solo
        // quelle. Quale: quello chiesto (`?vale_per=`), altrimenti quello delle righe se è uno, altrimenti il più recente fra quelli che cambiano ancora.
        $valoriDiTutte = $giaVersato->flatten()->map(fn (ContributoVersato $cv) => $cv->esercizio_id === null ? null : (int) $cv->esercizio_id)->unique()->values();
        $chiesto = request()->query('vale_per');
        $mostrato = match (true) {
            $chiesto === 'tutti' => 'tutti',
            is_numeric($chiesto) && $esercizi->contains(fn ($e) => (int) $e->id === (int) $chiesto) => (int) $chiesto,
            $valoriDiTutte->count() === 1 => $valoriDiTutte->first() ?? 'tutti',
            $valoriDiTutte->count() > 1 => $this->esercizioDaMostrare($esercizi, $valoriDiTutte),
            default => null,
        };
        $altriEsercizi = [];
        if ($mostrato !== null && $valoriDiTutte->isNotEmpty()) {
            $chiave = $mostrato === 'tutti' ? null : $mostrato;
            $altriEsercizi = $valoriDiTutte->reject(fn ($v) => $v === $chiave)
                ->map(fn ($v) => $v === null ? self::TUTTI_GLI_ESERCIZI : (string) ($esercizi->first(fn ($e) => (int) $e->id === $v)?->nome ?? \App\Models\Esercizio::find($v)?->nome))
                ->filter()->values()->all();
            $giaVersato = $giaVersato->map(fn ($righe) => $righe->filter(fn (ContributoVersato $cv) => ($cv->esercizio_id === null ? null : (int) $cv->esercizio_id) === $chiave)->values())
                ->filter(fn ($righe) => $righe->isNotEmpty());
        }
        $senzaTitolare = [];
        $titolariPerImmobile = $this->titolariDiOggiEDiPrima(array_keys($immobili), $oggi, $esercizi, $senzaTitolare);

        // Chi ha già una riga di versato su questa voce e non ha più nessuna riga di titolarità sull'unità (per esempio dissociato): resta
        // nell'elenco, così la sua riga si legge e si conserva (verifica S6, R15).
        foreach ($giaVersato as $immobileId => $righeVersato) {
            $presenti = collect($titolariPerImmobile->get($immobileId, []))->pluck('id')->all();
            foreach ($righeVersato as $cv) {
                if ($cv->anagrafica_id === null || in_array((int) $cv->anagrafica_id, $presenti, true)) {
                    continue;
                }
                $storica = \App\Models\TitolaritaImmobile::with('anagrafica:id,nome')
                    ->where('immobile_id', $immobileId)->where('anagrafica_id', $cv->anagrafica_id)
                    ->whereIn('tipologia', ['proprietario', 'nuda_proprietario', 'usufruttuario'])
                    ->orderByDesc('data_fine')->first();
                $elenco = $titolariPerImmobile->get($immobileId, []);
                $elenco[] = [
                    'id' => (int) $cv->anagrafica_id,
                    'nome' => $storica?->anagrafica?->nome ?? \App\Models\Anagrafica::whereKey($cv->anagrafica_id)->value('nome'),
                    'tipologia' => $storica?->tipologia ?? 'proprietario',
                    'quota' => (float) ($storica?->quota ?? 100),
                    'chiusa_il' => $storica?->data_fine?->toDateString(),
                    'periodi' => [],
                    'in_corso' => false,
                    // Senza righe di titolarità sull'unità non paga niente della voce: tutto il suo versato resta suo.
                    'parti' => $esercizi->mapWithKeys(fn ($e) => [(int) $e->id => 0.0])->all(),
                ];
                $titolariPerImmobile->put($immobileId, $elenco);
                $presenti[] = (int) $cv->anagrafica_id;
            }
        }

        // Quote lorde penny-perfect: floor() per ciascun immobile, poi il resto
        // (mai negativo: la somma dei floor è sempre ≤ importo) va — un centesimo
        // alla volta — a chi ha il resto frazionario più alto. Stesso principio
        // "largest remainder" già usato dal motore in distribuisciImporto(): senza
        // questo, la somma delle "Quote dovute" mostrate in pagina può non
        // coincidere nemmeno con l'importo della voce (round() indipendente per
        // riga può sballare la somma di ±1 centesimo per ogni immobile coinvolto).
        $lordi = [];
        $assegnato = 0;
        foreach ($immobili as $id => $im) {
            $peso = ($pesi[$id] ?? 0) / $pesoTotale;
            $lordi[$id] = (int) floor($importo * $peso);
            $assegnato += $lordi[$id];
        }
        $resto = $importo - $assegnato;
        if ($resto > 0) {
            $idOrdinati = array_keys($immobili);
            usort($idOrdinati, function ($a, $b) use ($pesi, $pesoTotale, $importo) {
                $fracA = fmod($importo * (($pesi[$a] ?? 0) / $pesoTotale), 1);
                $fracB = fmod($importo * (($pesi[$b] ?? 0) / $pesoTotale), 1);
                return $fracB <=> $fracA;
            });
            foreach ($idOrdinati as $id) {
                if ($resto <= 0) break;
                $lordi[$id]++;
                $resto--;
            }
        }

        // L'esercizio su cui la pagina conta i giorni: quello scelto in «Vale per»; con «Tutti gli esercizi» o senza scelta, l'esercizio di oggi se è della
        // voce, altrimenti l'ultimo della voce.
        $valoriDelleRighe = $giaVersato->flatten()->map(fn (ContributoVersato $cv) => $cv->esercizio_id)->unique()->values();
        $esercizioDiCalcolo = $this->esercizioDiCalcolo($esercizi, $condominio, $valoriDelleRighe->count() === 1 ? $valoriDelleRighe->first() : null);

        // Una riga per (unità, persona): le righe registrate come stanno; un'unità senza righe ne ha una,
        // con la persona già scelta se il proprietario in corso è uno solo e nessun altro è stato titolare nell'esercizio (fatto, non deduzione),
        // altrimenti «l'unità» finché l'amministratore non sceglie: dopo una vendita il piano divide «l'unità» per giorni, e chi ha comprato
        // proposto da solo prenderebbe anche i giorni di chi ha venduto. La quota lorda della persona è quella dell'unità per la sua parte
        // nell'esercizio (la quota per i giorni in cui è stata titolare): è il tetto che il motore applica al suo versato.
        $righe = collect($immobili)->flatMap(function ($im) use ($lordi, $giaVersato, $titolariPerImmobile, $esercizioDiCalcolo) {
            $lordoUnita = $lordi[$im['id']] ?? 0;
            $titolari = collect($titolariPerImmobile->get($im['id'], []));
            $parteDi = fn (array $t): float => $esercizioDiCalcolo !== null && isset($t['parti'][$esercizioDiCalcolo])
                ? (float) $t['parti'][$esercizioDiCalcolo] : (float) $t['quota'] / 100;
            $rigaPer = function (?int $anagraficaId, ?ContributoVersato $cv) use ($im, $lordoUnita, $titolari, $parteDi) {
                $t = $anagraficaId ? $titolari->firstWhere('id', $anagraficaId) : null;
                $quotaPersona = $t ? $parteDi($t) * 100 : null;

                return [
                    'chiave'         => $im['id'] . ':' . ($anagraficaId ?? 0),
                    'immobile_id'    => $im['id'],
                    'anagrafica_id'  => $anagraficaId,
                    'nome'           => $im['nome'],
                    'interno'        => $im['interno'],
                    'millesimi'      => round($im['millesimi'], 2),
                    'quota_lorda'    => $quotaPersona !== null ? (int) round($lordoUnita * $quotaPersona / 100) : $lordoUnita,
                    'quota_lorda_unita' => $lordoUnita,
                    'gia_versato'    => (int) ($cv->importo_cents ?? 0),
                    'data_versamento' => $cv?->data_versamento?->toDateString(),
                    'a_chi'          => $cv?->a_chi,
                    'nota'           => $cv?->nota,
                    'contributo_id'  => $cv?->id,
                ];
            };
            $esistenti = collect($giaVersato->get($im['id'], []));
            if ($esistenti->isNotEmpty()) {
                return $esistenti->map(fn ($cv) => $rigaPer($cv->anagrafica_id ? (int) $cv->anagrafica_id : null, $cv));
            }
            $proprietari = $titolari->where('in_corso', true)->where('tipologia', 'proprietario');
            $altriNellEsercizio = $titolari->where('in_corso', false)->contains(fn (array $t) => $parteDi($t) > 0);

            return [$rigaPer($proprietari->count() === 1 && ! $altriNellEsercizio ? (int) $proprietari->first()['id'] : null, null)];
        })->sortBy([['interno', 'asc'], ['anagrafica_id', 'asc']])->values();

        // Coda 438 (decisione 183.1): per quale esercizio vale il già versato della voce, una scelta per voce come la natura, dell'amministratore. Gli
        // esercizi sono quelli a cui la gestione della voce è agganciata; «tutti» vuol dire tutti i piani della voce (il fondo lavori su più anni). Senza
        // righe non si propone niente: se il versamento è per la spesa di un anno o di più lo sa solo l'amministratore, anche su una gestione di un
        // esercizio solo (un fondo lavori continua nell'anno dopo). Righe con esercizi diversi (scritte fuori da questa pagina): niente, e la pagina
        // dice quali sono.
        // V01 (decisione 1115): le righe mostrate sono di un esercizio solo; gli altri esercizi con righe della voce si nominano, e il salvataggio non li tocca.
        $valePer = $chiesto !== null || $valoriDiTutte->isNotEmpty() ? $mostrato : null;
        $valePerDiversi = $altriEsercizi;

        // La natura e la nota sono per-VOCE, non per-riga: tutte le righe di uno
        // stesso salvataggio le condividono (vedi update()). Una qualunque basta.
        $primaRiga           = $giaVersato->flatten()->first();
        $naturaCorrente      = $primaRiga?->natura ?? ContributoVersato::NATURA_FONDO_VINCOLATO;
        $descrizioneCorrente = $primaRiga?->descrizione;
        $liquiditaStato      = $primaRiga?->liquidita_stato;
        $cassaIdCorrente     = $primaRiga?->cassa_id;

        // Elenco casse/fondi per il selettore dello Scenario A. Include anche i
        // fondi (a differenza del selettore di PagamentoFornitoreController, che
        // li esclude apposta): i soldi già versati possono benissimo essere fermi
        // in un fondo, non solo in banca — è anzi il caso più comune per un
        // accantonamento deliberato ex art. 1135 c.c.
        //
        // is_utilizzabile_per_imprevisti viaggia col dato: un fondo vincolato
        // (natura=fondo_vincolato) non va MAI registrato su una cassa liberamente
        // prelevabile per imprevisti (sottotipo_fondo=generico) — altrimenti
        // quei soldi diventerebbero formalmente disponibili per QUALUNQUE sforo
        // futuro su un'altra voce, aggirando il vincolo di destinazione che la
        // qualificazione "fondo deliberato" esiste per proteggere. Il filtro vero
        // e proprio è lato frontend (ModalLiquiditaGiaVersato.vue) e lato server
        // in update(); qui si espone solo il dato necessario a farlo.
        $casse = app(SaldoCassaService::class)->saldiPerCondominio($condominio)
            ->map(fn ($c) => [
                'id'                             => $c['id'],
                'nome'                           => $c['nome'],
                'tipo'                           => $c['tipo'],
                'saldo_cents'                    => $c['saldo_cents'],
                'is_utilizzabile_per_imprevisti' => $c['is_utilizzabile_per_imprevisti'],
            ])->values();

        // Coda 1234: quanto della voce è entrato in ogni cassa, e quanto ne dichiarano le righe che un salvataggio di questa pagina non tocca (`altri`). La
        // pagina dice prima di che cosa si muove la cassa, e avvisa di una cassa già sbagliata. Dove il programma non lo sa di sicuro la differenza è zero.
        $dellePagina = $giaVersato->flatten()->where('liquidita_stato', ContributoVersato::LIQUIDITA_REGISTRATA_IN_CASSA)->groupBy('cassa_id')
            ->map(fn ($r) => (int) $r->sum('importo_cents'));
        $inCassa = [];
        foreach (GiaVersatoInCassa::dellaVoce($conto) as $cassaId => $c) {
            $cassa = $casse->firstWhere('id', $cassaId);
            if ($cassa !== null) {
                $inCassa[] = ['cassa_id' => $cassaId, 'nome' => $cassa['nome'], 'saldo_cents' => $cassa['saldo_cents'], 'accreditato' => $c['accreditato'],
                    'dichiarato' => $c['dichiarato'], 'altri' => $c['dichiarato'] - (int) ($dellePagina[$cassaId] ?? 0)];
            }
        }

        return Inertia::render('gestionale/contributi/ContributiEdit', [
            'condominio' => $condominio,
            // Vedi commento identico in index(): senza questo, i link Gestioni/
            // Piani Conti/Piano Rate nel menu producono un "undefined" nell'URL.
            'esercizio' => $this->getEsercizioCorrente($condominio),
            'voce' => [
                'id'            => $conto->id,
                'nome'          => $conto->nome,
                'importo_cents' => $importo,
                'gestione'      => $conto->pianoConto?->gestione?->nome,
                // La «Storia» della pagina (1.12.0-beta.13): il «già versato» di una voce è nella storia della sua gestione (P4, P22).
                'gestione_id'   => $conto->pianoConto?->gestione_id,
            ],
            'righe'              => $righe,
            'titolari'           => $titolariPerImmobile,
            // Chi era titolare di diritto reale, tratto per tratto, dal primo giorno degli esercizi della voce a oggi: la frase sotto la riga senza
            // persona con il giorno dice a chi va il versamento.
            'titolari_nel_tempo' => (object) $this->titolariNelTempo(array_keys($immobili), $esercizi, $oggi, (int) $conto->id),
            // Per unità e per esercizio, la parte della spesa dei giorni in cui il motore non trova nessun titolare: non si chiede a nessuno.
            'senza_titolare'     => (object) $senzaTitolare,
            'natura'             => $naturaCorrente,
            'descrizione'        => $descrizioneCorrente,
            // La delibera del già versato, se è collegata (ruolo «nota», facoltativa): la stessa per tutte le righe della voce.
            'delibera'           => DeliberaNelleSchede::perLaPagina($primaRiga, 'nota'),
            'stima_semplificata' => $stimaSemplificata,
            'ripartizione_mista' => $ripartizioneMista,
            'liquidita_stato'    => $liquiditaStato,
            'cassa_id'           => $cassaIdCorrente,
            'casse'              => $casse,
            'in_cassa'           => $inCassa,
            'esercizi'           => $esercizi->map(fn ($e) => ['id' => (int) $e->id, 'nome' => $e->nome, 'stato' => $e->stato])->values(),
            'vale_per'           => $valePer,
            'vale_per_diversi'   => $valePerDiversi,
            // L'esercizio su cui si contano i giorni quando «Vale per» non ne sceglie uno.
            'esercizio_di_calcolo' => $esercizioDiCalcolo,
        ]);
    }

    /**
     * Per unità, i tratti in cui i titolari di diritto reale restano gli stessi, `{dal, al, persone: [{id, nome, quota}]}` (`al` nullo: fino a oggi),
     * letti con la stessa regola del motore (`ContributoVersato::chiNelGiorno`) in ogni giorno in cui una riga dell'unità comincia o finisce.
     *
     * @return array<int, list<array{dal: string, al: ?string, persone: list<array{id: int, nome: ?string, quota: float, ruolo: string}>}>>
     */
    private function titolariNelTempo(array $immobiliIds, \Illuminate\Support\Collection $esercizi, \Carbon\CarbonImmutable $oggi, int $voceId): array
    {
        $inizio = $esercizi->min(fn ($e) => $e->data_inizio ? \Carbon\CarbonImmutable::parse($e->data_inizio)->toDateString() : null) ?? $oggi->startOfYear()->toDateString();
        $fine = $oggi->toDateString();
        $righe = TitolaritaImmobile::whereIn('immobile_id', $immobiliIds)->whereIn('tipologia', self::RUOLI_DEL_VERSATO)->get(['immobile_id', 'data_inizio', 'data_fine'])->groupBy('immobile_id');
        // Dal primo titolare: ogni giorno che il server accetta ha la sua frase, anche prima del primo esercizio della voce.
        $primo = $righe->flatten(1)->min(fn ($r) => $r->data_inizio?->toDateString());
        if ($primo !== null && $primo < $inizio) {
            $inizio = $primo;
        }
        if ($inizio > $fine) {
            return [];
        }
        $nomi = \App\Models\Anagrafica::whereIn('id', TitolaritaImmobile::whereIn('immobile_id', $immobiliIds)->pluck('anagrafica_id'))->pluck('nome', 'id');
        $out = [];
        foreach ($immobiliIds as $immobileId) {
            $giorni = [$inizio];
            foreach ($righe->get($immobileId, []) as $r) {
                foreach ([$r->data_inizio?->toDateString(), $r->data_fine?->addDay()->toDateString()] as $g) {
                    if ($g !== null && $g > $inizio && $g <= $fine) {
                        $giorni[] = $g;
                    }
                }
            }
            $giorni = array_values(array_unique($giorni));
            sort($giorni);
            $tratti = [];
            foreach ($giorni as $j => $dal) {
                $persone = [];
                $delGiorno = ContributoVersato::titolariNelGiorno((int) $immobileId, $dal);
                foreach ($delGiorno as $r) {
                    $persone[] = ['id' => $r->anagrafica_id, 'nome' => $nomi[$r->anagrafica_id] ?? null, 'quota' => $r->quota, 'ruolo' => $r->tipologia];
                }
                // Con ruoli diversi, chi paga la voce quel giorno: la pagina lo dice accanto alla scelta.
                $pagaLaVoce = ContributoVersato::ruoliDiversi($delGiorno)
                    ? array_values(array_map(fn ($id) => $nomi[$id] ?? '', array_keys(ContributoVersato::aChiVa(10000, null, $dal, (int) $immobileId, $voceId))))
                    : null;
                $al = isset($giorni[$j + 1]) ? \Carbon\CarbonImmutable::parse($giorni[$j + 1])->subDay()->toDateString() : null;
                $ultimo = array_key_last($tratti);
                if ($ultimo !== null && $tratti[$ultimo]['persone'] == $persone && $tratti[$ultimo]['paga_la_voce'] == $pagaLaVoce) {
                    $tratti[$ultimo]['al'] = $al;
                } else {
                    $tratti[] = ['dal' => $dal, 'al' => $al, 'persone' => $persone, 'paga_la_voce' => $pagaLaVoce];
                }
            }
            $out[(int) $immobileId] = $tratti;
        }

        return $out;
    }

    /** I ruoli di diritto reale: chi può essere indicato in «Versato da». L'inquilino no. */
    private const RUOLI_DEL_VERSATO = ContributoVersato::RUOLI_DI_CHI_VERSA;

    /**
     * Le scelte di «Versato da», unità per unità: prima chi è titolare di diritto reale oggi, poi chi lo è stato e oggi non lo è più, dal più
     * recente, con i periodi in cui lo è stato (`periodi`, quelli attaccati uniti) e con il ruolo e la quota della sua ultima riga. Chi lo diventa
     * dopo oggi non c'è: titolare non è ancora stato. Le unità sono quelle delle tabelle della voce, e solo le loro righe si leggono.
     *
     * `parti`, per ogni esercizio della voce: la parte della spesa dell'unità che tocca a quella persona, con i giorni del motore
     * ({@see partiDelMotore()}). `$senzaTitolare[unità][esercizio]`: la parte dei giorni in cui il motore non trova nessun titolare.
     *
     * @param  list<int>  $immobiliIds
     * @param  \Illuminate\Support\Collection<int, \App\Models\Esercizio>  $esercizi
     * @param  array<int, array<int, float>>  $senzaTitolare
     * @return \Illuminate\Support\Collection<int, list<array<string,mixed>>>
     */
    private function titolariDiOggiEDiPrima(array $immobiliIds, \Carbon\CarbonImmutable $oggi, ?\Illuminate\Support\Collection $esercizi = null, array &$senzaTitolare = []): \Illuminate\Support\Collection
    {
        $esercizi ??= collect();
        $tutte = TitolaritaImmobile::with('anagrafica:id,nome')
            ->whereIn('immobile_id', $immobiliIds)
            ->whereIn('tipologia', self::RUOLI_DEL_VERSATO)
            ->orderBy('data_inizio')->orderBy('id')
            ->get()
            ->groupBy('immobile_id');
        // Le parti del motore, unità per unità: esercizio → [anagrafica → [tipologia → parte]], e i giorni senza titolare.
        $delMotore = $tutte->map(function ($righe, $immobileId) use ($esercizi, &$senzaTitolare) {
            $perEsercizio = [];
            foreach ($esercizi as $e) {
                [$perEsercizio[(int) $e->id], $senza] = $this->partiDelMotore($righe, $e);
                if ($senza > 0) {
                    $senzaTitolare[(int) $immobileId][(int) $e->id] = $senza;
                }
            }

            return $perEsercizio;
        });
        // La parte di una persona: i suoi ruoli dati; con `$ancheGliAltri`, anche quelli che oggi non ha più (era proprietario, oggi è nudo
        // proprietario), così la sua parte di prima non resta fuori.
        $parti = function (int $immobileId, int $anagraficaId, ?array $ruoli) use ($delMotore, $esercizi) {
            $out = [];
            foreach ($esercizi as $e) {
                $dellUnita = $delMotore[$immobileId][(int) $e->id] ?? [];
                // Nessuno con giorni nell'esercizio: niente parte, e la pagina usa la quota di possesso.
                if ($dellUnita === []) {
                    continue;
                }
                $sue = $dellUnita[$anagraficaId] ?? [];
                $out[(int) $e->id] = round(array_sum($ruoli === null ? $sue : array_intersect_key($sue, array_flip($ruoli))), 6);
            }

            return $out;
        };
        $voce = fn (TitolaritaImmobile $t, bool $inCorso, ?string $chiusaIl, array $periodi, array $partiSue) => [
            'id' => (int) $t->anagrafica_id, 'nome' => $t->anagrafica?->nome, 'tipologia' => $t->tipologia, 'quota' => (float) $t->quota,
            'chiusa_il' => $chiusaIl, 'periodi' => $periodi, 'in_corso' => $inCorso, 'parti' => $partiSue,
        ];

        return $tutte
            ->map(fn ($righe) => $righe->filter(fn (TitolaritaImmobile $t) => $this->cominciata($t, $oggi))->values())
            ->filter(fn ($righe) => $righe->isNotEmpty())
            ->map(function ($righe, $immobileId) use ($oggi, $voce, $parti) {
                $immobileId = (int) $immobileId;
                $diOggi = $righe->filter(fn (TitolaritaImmobile $t) => $t->inCorsoIl($oggi))->values();
                $diPrima = $righe->whereNotIn('anagrafica_id', $diOggi->pluck('anagrafica_id')->all())
                    ->groupBy('anagrafica_id')
                    ->map(function ($sue) use ($voce, $parti, $immobileId) {
                        $ultima = $sue->sortByDesc(fn (TitolaritaImmobile $t) => $t->data_fine?->toDateString() ?? '')->first();

                        return $voce($ultima, false, $ultima->data_fine?->toDateString(), $this->periodiUniti($sue), $parti($immobileId, (int) $ultima->anagrafica_id, null));
                    })
                    ->sortByDesc('chiusa_il');

                $giaContati = [];
                $elenco = $diOggi->map(function (TitolaritaImmobile $t) use ($voce, $parti, $immobileId, $diOggi, &$giaContati) {
                    $aid = (int) $t->anagrafica_id;
                    $ruoli = [$t->tipologia];
                    // Alla prima riga di oggi della persona anche i ruoli che oggi non ha più.
                    if (! isset($giaContati[$aid])) {
                        $giaContati[$aid] = true;
                        $diOggiSue = $diOggi->where('anagrafica_id', $aid)->pluck('tipologia')->all();
                        $ruoli = array_values(array_diff(self::RUOLI_DEL_VERSATO, array_diff($diOggiSue, [$t->tipologia])));
                    }

                    return $voce($t, true, null, [], $parti($immobileId, $aid, $ruoli));
                })->values()->concat($diPrima->values())->all();

                return $elenco;
            });
    }

    /**
     * Le parti di un'unità in un esercizio con la regola dei giorni del motore (`RisolutoreTitolari::giorniDiTitolarita` e `giorniScoperti` sulle
     * righe attive dell'unità): per ogni persona e ruolo la quota per i giorni del suo tratto effettivo, divisa come il motore divide fra chi c'è
     * (quota × giorni sulla somma), sulla parte dell'esercizio che qualcuno copre. I giorni senza nessun titolare non si danno a chi c'è: sono la
     * seconda cifra, la parte che il piano mette fra le quote non assegnate. Senza nessuno con giorni nell'esercizio, niente parti: la pagina usa la
     * quota di possesso.
     *
     * @param  \Illuminate\Support\Collection<int, TitolaritaImmobile>  $righe  tutte le righe dei ruoli di diritto reale dell'unità
     * @return array{0: array<int, array<string, float>>, 1: float}
     */
    private function partiDelMotore(\Illuminate\Support\Collection $righe, \App\Models\Esercizio $esercizio): array
    {
        $periodo = new \App\Support\PeriodoCompetenza(
            \Carbon\CarbonImmutable::parse($esercizio->data_inizio)->toDateString(),
            \Carbon\CarbonImmutable::parse($esercizio->data_fine)->toDateString(),
        );
        $giorniEsercizio = $periodo->giorni();
        $attive = $righe->filter(fn (TitolaritaImmobile $t) => (bool) $t->attivo)->values();
        if ($giorniEsercizio <= 0 || $attive->isEmpty()) {
            return [[], 0.0];
        }
        $risolutore = app(RisolutoreTitolari::class);
        $pesi = [];
        foreach ($attive as $t) {
            $g = $risolutore->giorniDiTitolarita($t, $periodo, $attive);
            if ($g <= 0 || (float) $t->quota <= 0) {
                continue;
            }
            $pesi[(int) $t->anagrafica_id][$t->tipologia] = ($pesi[(int) $t->anagrafica_id][$t->tipologia] ?? 0.0) + (float) $t->quota * $g;
        }
        $somma = array_sum(array_map('array_sum', $pesi));
        if ($somma <= 0) {
            return [[], 0.0];
        }
        $scoperti = $risolutore->giorniScoperti($attive, $periodo)?->giorni() ?? 0;
        $coperta = ($giorniEsercizio - $scoperti) / $giorniEsercizio;
        $parti = array_map(fn (array $perRuolo) => array_map(fn (float $p) => round($p / $somma * $coperta, 6), $perRuolo), $pesi);

        return [$parti, round($scoperti / $giorniEsercizio, 6)];
    }

    /**
     * L'esercizio su cui la pagina conta i giorni: quello delle righe, se ne indicano uno; altrimenti quello di oggi, se è della voce; altrimenti
     * l'ultimo della voce. Null se la gestione della voce non ha esercizi.
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\Esercizio>  $esercizi
     */
    private function esercizioDiCalcolo(\Illuminate\Support\Collection $esercizi, Condominio $condominio, mixed $delleRighe): ?int
    {
        if ($esercizi->isEmpty()) {
            return null;
        }
        $ids = $esercizi->pluck('id')->map(fn ($id) => (int) $id);
        if ($delleRighe !== null && $ids->contains((int) $delleRighe)) {
            return (int) $delleRighe;
        }
        $corrente = $this->getEsercizioCorrente($condominio);
        if ($corrente !== null && $ids->contains((int) $corrente->id)) {
            return (int) $corrente->id;
        }

        return (int) $ids->last();
    }

    /**
     * V01 (decisione 1115): con righe in più esercizi la pagina apre quelle del più recente che cambia ancora; se nessuno cambia più, del più recente.
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\Esercizio>  $esercizi
     * @param  \Illuminate\Support\Collection<int, int|null>  $valori
     */
    private function esercizioDaMostrare(\Illuminate\Support\Collection $esercizi, \Illuminate\Support\Collection $valori): int|string
    {
        $conRighe = $esercizi->filter(fn ($e) => $valori->containsStrict((int) $e->id))->sortBy(fn ($e) => $e->data_inizio->toDateString())->values();
        $scelto = $conRighe->filter(fn ($e) => \App\Models\Esercizio::statoScrivibile($e->stato))->last() ?? $conRighe->last();

        return $scelto !== null ? (int) $scelto->id : 'tutti';
    }

    /** La riga è cominciata: la persona è, o è stata, titolare con lei. */
    private function cominciata(TitolaritaImmobile $t, \Carbon\CarbonImmutable $oggi): bool
    {
        return $t->data_inizio === null || $t->data_inizio->toDateString() <= $oggi->toDateString();
    }

    /**
     * I periodi delle righe, in ordine di inizio: due righe attaccate o sovrapposte (la quota o il ruolo cambiati senza uscire) sono un
     * periodo solo. `dal` nullo = da sempre; `al` nullo = una riga spenta senza data di fine.
     *
     * @param  \Illuminate\Support\Collection<int, TitolaritaImmobile>  $righe  già in ordine di `data_inizio`
     * @return list<array{dal: ?string, al: ?string}>
     */
    private function periodiUniti(\Illuminate\Support\Collection $righe): array
    {
        $periodi = [];
        foreach ($righe as $t) {
            $dal = $t->data_inizio?->toDateString();
            $al = $t->data_fine?->toDateString();
            $i = count($periodi) - 1;
            if ($i >= 0 && $periodi[$i]['al'] !== null
                && ($dal === null || $dal <= \Carbon\CarbonImmutable::parse($periodi[$i]['al'])->addDay()->toDateString())) {
                $periodi[$i]['al'] = $al === null ? null : max($al, $periodi[$i]['al']);

                continue;
            }
            $periodi[] = ['dal' => $dal, 'al' => $al];
        }

        return $periodi;
    }

    /** Come la pagina chiama «tutti i piani della voce, di ogni esercizio». */
    private const TUTTI_GLI_ESERCIZI = 'Tutti gli esercizi';

    /**
     * Gli esercizi del condominio a cui la gestione della voce è agganciata, in ordine di data: le scelte di «Vale per» (Coda 438).
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Esercizio>
     */
    private function eserciziDellaVoce(Conto $conto, Condominio $condominio): \Illuminate\Support\Collection
    {
        $gestione = $conto->pianoConto?->gestione;
        if ($gestione === null) {
            return collect();
        }

        return $gestione->esercizi()->where('esercizi.condominio_id', $condominio->id)
            ->orderBy('esercizi.data_inizio')->orderBy('esercizi.id')->get(['esercizi.id', 'esercizi.nome', 'esercizi.stato', 'esercizi.data_inizio', 'esercizi.data_fine']);
    }

    /** Salva i contributi: una riga per unità, sostituendo quanto già presente. */
    public function update(Request $request, Condominio $condominio, Conto $conto)
    {
        abort_unless($conto->pianoConto?->condominio_id === $condominio->id, 404);
        abort_if((bool) $conto->is_capitolo, 404);

        $eserciziDellaVoce = $this->eserciziDellaVoce($conto, $condominio)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $dati = $request->validate([
            'natura'                 => ['required', 'in:fondo_vincolato,avanzo'],
            // Coda 438: per quale esercizio vale («tutti», o un esercizio della gestione della voce). La pagina lo manda sempre, e vuoto si rifiuta;
            // chi non lo manda lascia l'esercizio che le righe hanno (vedi sotto).
            'vale_per'               => ['sometimes', 'required', function (string $attribute, mixed $valore, \Closure $fail) use ($eserciziDellaVoce) {
                if ($valore !== 'tutti' && ! (is_numeric($valore) && in_array((int) $valore, $eserciziDellaVoce, true))) {
                    $fail('La gestione di questa voce non è nell\'esercizio scelto: scegli uno degli esercizi della gestione, oppure «Tutti gli esercizi».');
                }
            }],
            'righe'                  => ['required', 'array'],
            // Scopato al condominio della rotta: senza questo vincolo un
            // amministratore multi-condominio potrebbe (per errore o payload
            // manomesso) registrare una copertura sull'immobile di UN ALTRO
            // condominio — il netting non la applicherebbe mai a nulla, ma la
            // riga resterebbe orfana nel ledger, invisibile e cross-tenant.
            'righe.*.immobile_id'    => [
                'required', 'integer',
                Rule::exists('immobili', 'id')->where('condominio_id', $condominio->id),
            ],
            'righe.*.gia_versato'    => ['required', 'integer', 'min:0'],
            // B2, decisione 17: chi ha versato. Nullo = «l'unità» (la riga storica, D8); con la persona il motore
            // sconta solo il suo lordo. La persona deve essere, o essere stata, titolare di diritto reale dell'unità.
            'righe.*.anagrafica_id'  => ['nullable', 'integer', Rule::exists('anagrafiche', 'id')],
            // Il giorno del versamento, facoltativo: senza persona il versamento va a chi era titolare quel giorno. Mai dopo oggi.
            'righe.*.data_versamento' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:' . DateHelper::oggiUtenteImmutable()->toDateString()],
            // Senza persona, con il giorno e titolari di ruoli diversi quel giorno: nullo a chi paga la voce, «quote» metà per uno. Con il perché.
            'righe.*.a_chi'          => ['nullable', Rule::in([ContributoVersato::A_CHI_QUOTE])],
            'righe.*.nota'           => ['nullable', 'string', 'max:255'],
            'descrizione'            => ['nullable', 'string', 'max:255'],
            // "Dove sono questi soldi?" (beta.27, D8-bis). Nessun required_if
            // qui apposta: alla prima dichiarazione di queste righe servono la
            // cassa o la nota (vedi il blocco più sotto, $liquiditaGiaDichiarata);
            // dopo, chi non le rimanda tiene quelle che le righe hanno già.
            'liquidita_stato'        => ['nullable', Rule::in([
                ContributoVersato::LIQUIDITA_REGISTRATA_IN_CASSA,
                ContributoVersato::LIQUIDITA_GIA_SPESO_ACCONTO,
                ContributoVersato::LIQUIDITA_GIA_IN_APERTURA,
            ])],
            'cassa_id'               => [
                'nullable',
                Rule::exists('casse', 'id')->where('condominio_id', $condominio->id),
            ],
            'nota_acconto'           => ['nullable', 'string', 'max:1000'],
        ], [
            'vale_per.required' => 'Scegli per quale esercizio vale il già versato.',
            'righe.*.data_versamento.before_or_equal' => 'Il giorno del versamento non può essere dopo oggi.',
            'righe.*.data_versamento.date_format' => 'Il giorno del versamento non è una data.',
        ]);

        // L'esercizio delle righe che si scrivono. Senza la scelta nella richiesta (una chiamata che non viene dalla pagina) non cambia niente: quello che
        // le righe hanno già; senza righe nessuno, cioè tutti i piani della voce, com'era prima della scelta; con righe di esercizi diversi non si indovina.
        if (array_key_exists('vale_per', $dati)) {
            $esercizioId = $dati['vale_per'] === 'tutti' ? null : (int) $dati['vale_per'];
        } else {
            $esistenti = ContributoVersato::where('target_type', Conto::class)->where('target_id', $conto->id)->pluck('esercizio_id')->unique()->values();
            if ($esistenti->count() > 1) {
                throw \Illuminate\Validation\ValidationException::withMessages(['vale_per' => 'Le righe di questa voce valgono per esercizi diversi: scegli per quale esercizio vale il già versato.']);
            }
            $esercizioId = $esistenti->first() === null ? null : (int) $esistenti->first();
        }

        // V01 (1.13.0-beta.2, decisione 1115): il salvataggio tocca solo le righe dell'esercizio scelto, che deve cambiare ancora; «Tutti gli esercizi»
        // comprende ogni esercizio della voce, e se uno non cambia più si rifiuta dicendo quale.
        // Una voce con le righe tutte per «Tutti gli esercizi», salvata per un esercizio solo, le restringe a quello (Coda 438: la pagina mostrava quelle):
        // si sostituiscono anche loro, e come per «Tutti gli esercizi» ogni esercizio della voce deve cambiare ancora.
        $valoriDellaVoce = ContributoVersato::where('target_type', Conto::class)->where('target_id', $conto->id)->pluck('esercizio_id')
            ->map(fn ($v) => $v === null ? null : (int) $v)->unique()->values();
        $restringe = $esercizioId !== null && $valoriDellaVoce->count() === 1 && $valoriDellaVoce->first() === null;
        // Le righe che questo salvataggio sostituisce: quelle dell'esercizio scelto; con «Tutti gli esercizi» tutte quelle della voce, come prima.
        $righeDaSostituire = fn () => ContributoVersato::where('target_type', Conto::class)->where('target_id', $conto->id)
            ->when($esercizioId !== null && ! $restringe, fn ($q) => $q->where('esercizio_id', $esercizioId));
        // «Dove sono questi soldi?» ha già una risposta per queste righe? La domanda è per esercizio, come le righe (Coda 1234): guardare tutta la voce
        // lasciava fuori dalla cassa i € 500,00 del 2027, perché il 2026 aveva già risposto. Chi non rimanda la risposta tiene quella che le righe hanno.
        // Una risposta diversa da quella di prima è una risposta nuova, e vuole la sua cassa o la sua nota.
        $diPrima = $righeDaSostituire()->whereNotNull('liquidita_stato')->orderBy('id')->first(['liquidita_stato', 'cassa_id']);
        $liquiditaGiaDichiarata = $diPrima !== null && ($dati['liquidita_stato'] ?? $diPrima->liquidita_stato) === $diPrima->liquidita_stato;
        if ($liquiditaGiaDichiarata) {
            $dati['liquidita_stato'] = $diPrima->liquidita_stato;
            $dati['cassa_id'] = ($dati['cassa_id'] ?? null) ?: $diPrima->cassa_id;
        }
        if ($esercizioId !== null) {
            $scelto = \App\Models\Esercizio::find($esercizioId);
            if ($scelto !== null && ! $scelto->scrivibile()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['vale_per' => 'L\'esercizio ' . $scelto->nomeEStato() . ', non cambia più: il suo già versato resta com\'è. Scegli l\'esercizio in corso.']);
            }
        }
        if (($esercizioId === null || $restringe) && ($chiuso = $this->eserciziDellaVoce($conto, $condominio)->first(fn ($e) => ! \App\Models\Esercizio::statoScrivibile($e->stato))) !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['vale_per' => $restringe
                ? 'Il già versato della voce vale per «Tutti gli esercizi», che comprende l\'esercizio «' . $chiuso->nome . '», '
                    . \App\Models\Esercizio::statoInParole($chiuso->stato) . ', che non cambia più: resta per tutti gli esercizi.'
                : '«Tutti gli esercizi» comprende l\'esercizio «' . $chiuso->nome . '», '
                    . \App\Models\Esercizio::statoInParole($chiuso->stato) . ', che non cambia più: scegli l\'esercizio per cui vale il già versato.']);
        }

        // Decisioni 1144, 1139 e 1115: il già versato è per esercizio. Bianchi ha € 2.000,00 per il 2026 e € 500,00 per il 2027 sulla voce
        // «Lavori tetto», Interno 4: due righe, una per esercizio (l'indice unico è voce, unità, persona ed esercizio). Una riga di un esercizio non sta
        // accanto a una per «Tutti gli esercizi» della stessa voce, unità e persona (o della sola unità, senza persona), che vale anche lì: il piano la
        // toglierebbe due volte. Si rifiuta con la strada, prima di scrivere.
        // Con «Tutti gli esercizi» si sostituiscono tutte le righe della voce, e qui non c'è niente da guardare.
        if ($esercizioId !== null && ! $restringe && $valoriDellaVoce->containsStrict(null)) {
            foreach ($dati['righe'] as $i => $riga) {
                if ((int) $riga['gia_versato'] <= 0) {
                    continue;
                }
                $tutti = ContributoVersato::where('target_type', Conto::class)->where('target_id', $conto->id)->where('immobile_id', $riga['immobile_id'])
                    ->when(empty($riga['anagrafica_id']), fn ($q) => $q->whereNull('anagrafica_id'), fn ($q) => $q->where('anagrafica_id', $riga['anagrafica_id']))
                    ->whereNull('esercizio_id')->exists();
                if (! $tutti) {
                    continue;
                }
                throw \Illuminate\Validation\ValidationException::withMessages(empty($riga['anagrafica_id'])
                    ? ["righe.{$i}.gia_versato" => 'Questa unità ha già un versato su questa voce per «' . self::TUTTI_GLI_ESERCIZI . '», che vale anche qui: correggi quello, o toglilo prima.']
                    : ["righe.{$i}.anagrafica_id" => 'Questa persona ha già un versato su questa voce e su questa unità per «' . self::TUTTI_GLI_ESERCIZI
                        . '», che vale anche qui: correggi quello, o toglilo prima.']);
            }
        }

        // La persona di ogni riga è, o è stata, titolare di diritto reale dell'unità, e la coppia (unità, persona) è una sola. L'unità è del
        // condominio della rotta (la regola qui sopra): le righe di titolarità di un'altra unità o di un altro condominio non contano.
        $oggi = DateHelper::oggiUtenteImmutable();
        $viste = [];
        foreach ($dati['righe'] as $i => $riga) {
            $chiave = $riga['immobile_id'] . ':' . ($riga['anagrafica_id'] ?? 0);
            if (isset($viste[$chiave])) {
                throw \Illuminate\Validation\ValidationException::withMessages(["righe.{$i}.anagrafica_id" => 'La stessa persona compare due volte sulla stessa unità.']);
            }
            $viste[$chiave] = true;
            // Il giorno non prima del primo titolare dell'unità: prima l'unità non era di nessuno.
            if (! empty($riga['data_versamento'])) {
                $righeTitolari = TitolaritaImmobile::where('immobile_id', $riga['immobile_id'])->whereIn('tipologia', self::RUOLI_DEL_VERSATO)->get(['data_inizio']);
                $primo = $righeTitolari->contains(fn ($t) => $t->data_inizio === null) ? null : $righeTitolari->min(fn ($t) => $t->data_inizio?->toDateString());
                if ($primo !== null && $riga['data_versamento'] < $primo) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["righe.{$i}.data_versamento" => 'Il giorno del versamento è prima del primo titolare dell\'unità ('
                        . \Carbon\CarbonImmutable::parse($primo)->format('d/m/Y') . ').']);
                }
            }
            // Una riga a zero non si scrive: non c'è niente da controllare (verifica S6, R15).
            if (! empty($riga['anagrafica_id']) && (int) $riga['gia_versato'] > 0) {
                // Anche chi ha venduto: un versamento senza data l'amministratore lo può dare a lui. Il motore lo legge a suo nome
                // (nettingGiaVersato: «il resto è suo, non di chi gli è subentrato»).
                $titolare = TitolaritaImmobile::where('immobile_id', $riga['immobile_id'])->where('anagrafica_id', $riga['anagrafica_id'])
                    ->whereIn('tipologia', self::RUOLI_DEL_VERSATO)->get()
                    ->contains(fn (TitolaritaImmobile $t) => $this->cominciata($t, $oggi));
                // Una riga già registrata su questa voce si conserva anche se la persona non ha più righe sull'unità (verifica S6, R15).
                $storica = ! $titolare && ContributoVersato::where('target_type', Conto::class)->where('target_id', $conto->id)
                    ->where('immobile_id', $riga['immobile_id'])->where('anagrafica_id', $riga['anagrafica_id'])->exists();
                if (! $titolare && ! $storica) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["righe.{$i}.anagrafica_id" => 'Questa persona non è e non è stata titolare di diritto reale di questa unità, e non ha un versato già registrato su questa voce.']);
                }
            }
        }

        // Un fondo vincolato (delibera ex art. 1135 c.c.) non può finire su una
        // cassa liberamente prelevabile per imprevisti: altrimenti quei soldi
        // diventerebbero formalmente disponibili per QUALUNQUE sforo futuro su
        // un'altra voce, aggirando il vincolo di destinazione che
        // "natura=fondo_vincolato" esiste per proteggere. Nessuna deroga qui
        // (a differenza del fondo di riserva sullo sforo): non c'è urgenza
        // operativa che la giustifichi — l'admin sceglie un'altra cassa o, se
        // serve davvero un override, lo fa dove il vincolo vive per davvero
        // (gestione fondi), non da questa modale.
        //
        // REVISIONE AVVERSARIALE: questo controllo va rifatto ad OGNI
        // salvataggio, non solo alla prima dichiarazione — a differenza dei
        // controlli di "campo obbligatorio" qui sotto (che hanno senso solo la
        // prima volta, quando il dato non esiste ancora), il vincolo può essere
        // violato anche su un resave: un admin potrebbe dichiarare "avanzo" +
        // fondo generico (legittimo, nessun vincolo), poi cambiare "natura" in
        // "fondo_vincolato" mantenendo la stessa cassa — senza questo controllo
        // fuori dal blocco $liquiditaGiaDichiarata, quel secondo salvataggio
        // passava senza errori. Il frontend rimanda comunque cassa_id/natura ad
        // ogni resave (vedi ContributiEdit.vue), quindi il dato è sempre presente.
        if (($dati['liquidita_stato'] ?? null) === ContributoVersato::LIQUIDITA_REGISTRATA_IN_CASSA
            && $dati['natura'] === 'fondo_vincolato'
            && ! empty($dati['cassa_id'])) {
            $cassaScelta = Cassa::find($dati['cassa_id']);
            if ($cassaScelta && $cassaScelta->is_utilizzabile_per_imprevisti) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'cassa_id' => 'Questo è un fondo deliberato (vincolo di destinazione): non può essere '
                        .'registrato su una cassa liberamente utilizzabile per altri imprevisti. Scegli un '
                        .'fondo dedicato a quest\'opera, oppure la banca.',
                ]);
            }
        }

        // Sulla PRIMA dichiarazione, la risposta deve essere completa: una
        // cassa scelta per lo Scenario A, una nota per lo Scenario B. Controllo
        // manuale (non una regola di validazione) perché si applica solo
        // quando conta davvero — vedi commento sopra.
        if (! $liquiditaGiaDichiarata) {
            if (($dati['liquidita_stato'] ?? null) === ContributoVersato::LIQUIDITA_REGISTRATA_IN_CASSA
                && empty($dati['cassa_id'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'cassa_id' => 'Seleziona la cassa o il fondo dove si trovano questi soldi.',
                ]);
            }

            if (($dati['liquidita_stato'] ?? null) === ContributoVersato::LIQUIDITA_GIA_SPESO_ACCONTO
                && empty(trim($dati['nota_acconto'] ?? ''))) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'nota_acconto' => 'Descrivi brevemente quando e a chi è stato versato questo acconto.',
                ]);
            }
        }

        // La delibera, facoltativa (§1.4 del progetto della tappa 2, ruolo «nota»): la sua frase va nella nota, e ogni riga del già versato si lega a lei.
        // Le righe si riscrivono per intero a ogni salvataggio: i legami delle righe di prima se ne vanno con loro, dentro lo stesso gesto (una riga sola).
        $delibera = DeliberaNelleSchede::dallaRichiesta($request, $condominio);
        if ($delibera !== null) {
            $frase = DeliberaInParole::frase($delibera, scritta: true);
            $nota = trim((string) ($dati['descrizione'] ?? ''));
            $nota = str_starts_with($nota, $frase) ? (string) preg_replace('/^[\s—-]+/u', '', mb_substr($nota, mb_strlen($frase))) : $nota;
            $dati['descrizione'] = mb_substr($nota === '' ? $frase : $frase . ' — ' . $nota, 0, 255);
        }
        $utente = $request->user();

        // P4 del registro delle modifiche: il «già versato» della voce si salva tutto insieme; la riga dice, unità per unità, com'era e com'è.
        $giaVersatoPrima = GestiDelRegistro::giaVersato($conto);
        $perUnitaPrima = $this->versatoPerUnita($conto, $esercizioId);
        $gesto = Gesto::sulModello($conto)->soloSeCambia()->allaFine(fn (Gesto $g) => $g
            ->campi(GestiDelRegistro::campiDelGiaVersato($giaVersatoPrima, $dopo = GestiDelRegistro::giaVersato($conto)))
            ->perche(GestiDelRegistro::percheDelGiaVersato($giaVersatoPrima, $dopo))
            ->riepilogo('Già versato della voce «' . $conto->nome . '» salvato'));
        $movimenti = RegistroModifiche::durante($gesto, function () use ($dati, $condominio, $conto, $liquiditaGiaDichiarata, $esercizioId, $righeDaSostituire, $delibera, $utente): array {
            // La voce bloccata finché le righe e la cassa non sono scritte: due salvataggi insieme (un doppio clic) non accreditano due volte.
            Conto::query()->whereKey($conto->id)->lockForUpdate()->first(['id']);
            $inCassa = GiaVersatoInCassa::dellaVoce($conto);
            // I legami delle righe di prima con la delibera: si tolgono con le righe (dentro il gesto, nessuna riga in più).
            if ($utente !== null) {
                foreach ($righeDaSostituire()->get() as $vecchia) {
                    CollegamentiDelleDelibere::scollega($vecchia, 'nota', $utente);
                }
            }
            // Sostituzione: l'insieme inviato è la nuova verità per questa voce in quell'esercizio.
            $righeDaSostituire()->delete();

            $liquiditaStato = $dati['liquidita_stato'] ?? null;
            $cassaId = $liquiditaStato === ContributoVersato::LIQUIDITA_REGISTRATA_IN_CASSA
                ? ($dati['cassa_id'] ?? null) : null;

            $totaleGiaVersato = 0;

            foreach ($dati['righe'] as $riga) {
                if ((int) $riga['gia_versato'] <= 0) {
                    continue;
                }

                $totaleGiaVersato += (int) $riga['gia_versato'];

                $versato = ContributoVersato::create([
                    'condominio_id'   => $condominio->id,
                    'target_type'     => Conto::class,
                    'target_id'       => $conto->id,
                    'immobile_id'     => $riga['immobile_id'],
                    'anagrafica_id'   => $riga['anagrafica_id'] ?? null,
                    'esercizio_id'    => $esercizioId,
                    'importo_cents'   => (int) $riga['gia_versato'],
                    'data_versamento' => $riga['data_versamento'] ?? null,
                    // La scelta conta solo senza persona e con il giorno; il perché resta comunque sulla riga.
                    'a_chi'           => empty($riga['anagrafica_id']) && ! empty($riga['data_versamento']) ? ($riga['a_chi'] ?? null) : null,
                    'nota'            => filled($riga['nota'] ?? null) ? trim((string) $riga['nota']) : null,
                    'natura'          => $dati['natura'],
                    'origine'         => 'migrazione',
                    'descrizione'     => $dati['descrizione'] ?? null,
                    'liquidita_stato' => $liquiditaStato,
                    'cassa_id'        => $cassaId,
                ]);
                DeliberaNelleSchede::collega($versato, 'nota', $delibera, $utente);
            }

            $movimenti = $this->portaInCassa($conto, $inCassa);

            if (! $liquiditaGiaDichiarata && $totaleGiaVersato > 0 && $liquiditaStato === ContributoVersato::LIQUIDITA_GIA_SPESO_ACCONTO) {
                try {
                    // Coda 754 (9): un'istruzione sola, la stessa della finestra «Dove sono questi soldi?» e della guida del già versato. Non più
                    // «registra come fattura pregressa»: una pregressa è un debito da pagare, e per un acconto già uscito ne creerebbe uno che non
                    // c'è. Il già versato (lato condòmini) e la fattura dell'opera (lato fornitore) restano due registri distinti: quando la fattura
                    // arriva, l'amministratore guarda se il fornitore ha già scontato l'acconto. Il link porta alla registrazione della fattura.
                    InboxService::createTask(
                        tipo: EventoTipo::GIA_VERSATO_ACCONTO_DICHIARATO,
                        title: 'Già versato dichiarato come acconto già speso — '.$conto->nome,
                        description: 'L\'acconto di '.\App\Helpers\MoneyHelper::format($totaleGiaVersato).' è già uscito verso il fornitore prima di '
                            .'KondoManager. Quando registri la fattura dell\'opera, controlla se il fornitore lo ha già scontato; se la fattura è per '
                            .'l\'intero costo, il programma vedrà da pagare anche l\'acconto: annotalo e paga solo il resto. Voce: «'.$conto->nome.'». '
                            .'La tua nota: '.($dati['nota_acconto'] ?? '—'),
                        scadenza: \App\Helpers\DateHelper::adessoComeSiLegge(),
                        createdByUserId: auth()->id(), // senza una persona, il programma (§7): mai l'utente 1
                        condominioId: $condominio->id,
                        context: [
                            'conto_id'      => $conto->id,
                            'conto_nome'    => $conto->nome,
                            'importo_cents' => $totaleGiaVersato,
                        ],
                        actionUrl: route('admin.gestionale.fatture.create', ['condominio' => $condominio->id]),
                        priorita: 'alta'
                    );
                } catch (\Throwable $e) {
                    // Non blocca il salvataggio se il task inbox fallisce — stesso
                    // principio di GeneratePianoRateAction per SCOPERTO_DOCUMENTATO.
                    report($e);
                }
            }

            return $movimenti;
        });

        // Una cassa scesa sotto zero non ferma il salvataggio (decisione 1752): è un avviso, giallo, con che cosa guardare.
        return back()->with('message', [
            'type' => array_filter($movimenti, fn (string $f) => str_ends_with($f, self::CASSA_SOTTO_ZERO)) === [] ? 'success' : 'warning',
            'text' => implode(' ', ['Contributi già versati aggiornati: il riparto chiederà solo il residuo.', ...$movimenti, ...$this->giaToltoDaiPiani($conto, $perUnitaPrima, $esercizioId, $restringe)]),
        ]);
    }

    /** @return array<int, int>  unità => centesimi registrati sulla voce che valgono per l'esercizio (`null`: per tutti) */
    private function versatoPerUnita(Conto $conto, ?int $esercizioId): array
    {
        return ContributoVersato::where('target_type', Conto::class)->where('target_id', $conto->id)
            ->when($esercizioId !== null, fn ($q) => $q->where(fn ($r) => $r->where('esercizio_id', $esercizioId)->orWhereNull('esercizio_id')))->groupBy('immobile_id')->selectRaw('immobile_id, sum(importo_cents) as t')
            ->pluck('t', 'immobile_id')->map(fn ($t) => (int) $t)->all();
    }

    /**
     * Il già versato sceso sotto la cifra che un piano rate ha già tolto dalle rate (Coda 1258): con le rate emesse la differenza la chiede il conguaglio
     * (`ConsuntivoPerPersona`), con il piano ancora da emettere basta ricalcolarlo. Il messaggio del salvataggio lo dice, solo per le unità scese adesso, e
     * guarda i piani dell'esercizio salvato: corretto il 2027, il piano del 2026 non c'entra.
     *
     * Un salvataggio che restringe a un esercizio il già versato di «Tutti gli esercizi» (`$ristretto`) lo toglie agli altri: si guardano i piani di ognuno, con
     * ciò che adesso vale lì. I € 200,00 di Sarti ristretti al 2027 non valgono più per il 2026, il cui piano li aveva già tolti, e il messaggio lo dice.
     *
     * @param  array<int, int>  $prima  {@see versatoPerUnita()} letto prima di scrivere
     * @param  int|null  $esercizioId  l'esercizio salvato, `null` per «Tutti gli esercizi»
     * @return list<string>
     */
    private function giaToltoDaiPiani(Conto $conto, array $prima, ?int $esercizioId, bool $ristretto = false): array
    {
        $righe = RigaRiparto::where('conto_id', $conto->id)->where('tipo', RigaRiparto::TIPO_NETTING)->whereIn('immobile_id', array_keys($prima))->whereNotNull('piano_rate_id')
            ->groupBy('immobile_id', 'piano_rate_id')->selectRaw('immobile_id, piano_rate_id, -sum(importo) as t')->get();
        // Con «Tutti gli esercizi» il già versato si divide fra i piani di ogni esercizio, e si guardano insieme; se no ognuno con ciò che vale nel suo (0: un
        // piano senza esercizio, dove valgono le sole righe per tutti).
        $competenza = app(\App\Services\Riparto\CompetenzaDelPiano::class);
        $esercizi = $esercizioId === null ? collect() : PianoRate::whereIn('id', $righe->pluck('piano_rate_id')->unique())->get()
            ->mapWithKeys(fn (PianoRate $p) => [(int) $p->id => (int) ($competenza->esercizioDelPiano($p)?->id ?? 0)])->filter(fn (int $e) => $ristretto || $e === $esercizioId);
        $gruppi = $esercizioId === null ? [[null, $righe]]
            : $esercizi->unique()->map(fn (int $e) => [$e, $righe->whereIn('piano_rate_id', $esercizi->filter(fn (int $suo) => $suo === $e)->keys())])->values()->all();
        $tolto = [];
        $differenza = 0;
        $piani = [];
        $altrove = false;
        foreach ($gruppi as [$esercizio, $delGruppo]) {
            $adesso = $this->versatoPerUnita($conto, $esercizio);
            foreach ($delGruppo->groupBy('immobile_id') as $iid => $sue) {
                $cents = (int) $sue->sum(fn ($r) => (int) $r->t);
                if ($cents <= ($adesso[$iid] ?? 0) || ($prima[$iid] ?? 0) <= ($adesso[$iid] ?? 0)) {
                    continue;
                }
                $tolto[(int) $iid] = ($tolto[(int) $iid] ?? 0) + $cents;
                $differenza += $cents - ($adesso[$iid] ?? 0);
                $piani = [...$piani, ...$sue->pluck('piano_rate_id')->all()];
                $altrove = $altrove || $esercizio !== $esercizioId;
            }
        }
        if ($tolto === []) {
            return [];
        }
        $deiPiani = PianoRate::whereIn('id', array_unique($piani))->orderBy('id')->get();
        [$emessi, $daEmettere] = $deiPiani->partition(fn (PianoRate $p) => $p->haRateEmesse());
        $daRicalcolare = $emessi->isEmpty();
        $unita = Immobile::whereIn('id', array_keys($tolto))->orderBy('interno')->orderBy('id')->get();
        $elenco = $unita->take(3)->map(fn (Immobile $u) => $u->etichetta . ' (' . MoneyHelper::format($tolto[(int) $u->id]) . ')')->implode(', ')
            . ($unita->count() > 3 ? ' e altre ' . ($unita->count() - 3) . ' unità' : '');
        $soloPer = $altrove ? 'Il già versato prima valeva per tutti gli esercizi, adesso solo per «' . \App\Models\Esercizio::whereKey($esercizioId)->value('nome') . '». ' : '';

        return [$soloPer . ($deiPiani->count() === 1 ? 'Il piano rate «' . $deiPiani->first()->nome . '» aveva' : 'I piani rate avevano') . ' già tolto dalle rate la cifra di prima: ' . $elenco . '. '
            . ($daRicalcolare ? 'Le rate non sono ancora emesse: ricalcola il piano, e chiederà ' . MoneyHelper::format($differenza) . ' in più.'
                : 'Le rate emesse restano come sono, e la differenza, ' . MoneyHelper::format($differenza) . ', la chiede il conguaglio.'
                    . ($daEmettere->isEmpty() ? '' : ' Senza rate emesse c\'è ' . $daEmettere->map(fn (PianoRate $p) => '«' . $p->nome . '»')->implode(' e ') . ': ricalcolalo.'))];
    }

    /**
     * La cassa segue il già versato (Coda 1234, decisione 1696): per ogni cassa della voce si scrive la differenza fra ciò che le righe dichiarano adesso e
     * ciò che è già entrato, in più o in meno. Una cassa già sbagliata prima della beta.6 si rimette a posto qui, dopo l'avviso della pagina (1700).
     *
     * Se una scrittura non si può fare non si salva niente, e l'errore lo dice (Coda 754 (9)): il conto «Fondo Passate Gestioni» non si ricrea da qui
     * (regola 76.3); con oggi oltre la fine dell'esercizio in corso il rifiuto «apri il 2027» torna con il suo codice e i dati del pulsante.
     *
     * @param  array<int, array{accreditato: int, dichiarato: int, certo: bool}>  $prima  per cassa, prima di toccare le righe
     * @return list<string> una frase per cassa mossa
     */
    private function portaInCassa(Conto $conto, array $prima): array
    {
        $adesso = GiaVersatoInCassa::dichiarato($conto);
        $frasi = [];
        foreach (array_keys($adesso + $prima) as $cassaId) {
            $entrato = $prima[$cassaId]['accreditato'] ?? 0;
            $movimento = ($adesso[$cassaId] ?? 0) - $entrato;
            $cassa = $movimento === 0 ? null : Cassa::find($cassaId);
            if ($cassa === null) {
                continue;
            }
            try {
                $causale = ($entrato === 0 ? GiaVersatoInCassa::PRIMA_VOLTA : GiaVersatoInCassa::CORREZIONE) . $conto->nome;
                $scritta = app(RegistraContributoInCassaAction::class)->execute($cassa, $movimento, mb_substr($causale, 0, 255), $conto);
            } catch (\App\Exceptions\Gestionale\EsercizioDaAprireException $e) {
                throw $e->perLaPagina();
            }
            if (! $scritta) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'cassa_id' => RegistraContributoInCassaAction::motivoDelRifiuto($cassa) ?? RegistraContributoInCassaAction::SENZA_PASSATE_GESTIONI,
                ]);
            }
            $saldo = app(SaldoCassaService::class)->saldoDisponibile($cassa);
            $detto = ($saldo < 0 ? '− ' : '') . MoneyHelper::format(abs($saldo));
            $frasi[] = 'La cassa «' . $cassa->nome . '» ' . ($movimento > 0 ? 'sale' : 'scende') . ' di ' . MoneyHelper::format(abs($movimento))
                . ($movimento < 0 && $saldo < 0 ? ' e ' . ($saldo - $movimento < 0 ? 'resta' : 'va') . ' sotto zero: ' . $detto . self::CASSA_SOTTO_ZERO : ', a ' . $detto . '.');
        }

        return $frasi;
    }
}
