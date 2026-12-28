<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContributoVersato;
use App\Models\Gestionale\PianoRate;
use App\Services\CalcoloQuoteService;
use App\Services\Gestionale\Esercizi\CoperturaPerEsercizio;
use App\Services\Riparto\CompetenzaDelPiano;
use Illuminate\Support\Facades\DB;

/**
 * Il tetto sulle voci: la somma che i piani attivi di un esercizio chiedono su una voce di spesa non supera il maggiore fra il suo preventivo e il suo
 * speso. Vale dopo ogni scrittura che cambia che cosa chiede un piano o di quale esercizio è: la creazione (`PianoRateController::store`), «Ricalcola»
 * con le voci da aggiungere (`SyncOrphanChaptersAction`) e «Esercizio · Cambia» (`PianoRateController::updateEsercizio`). Si legge dopo la scrittura,
 * nella sua transazione: chi chiama rifiuta, e la transazione toglie quello che ha scritto.
 *
 * Per un'ordinaria a cavallo di due esercizi e per una straordinaria che continua i piani e lo speso sono quelli di tutti i loro esercizi, perché il preventivo
 * è uno solo (`CoperturaPerEsercizio`, Coda 1366): il riscaldamento già a rate nel 2026 non si chiede di nuovo nel 2027.
 *
 * Fuori dal conto, come il motore li tiene fuori: i piani straordinari, quello degli addebiti e quelli di soli saldi; le voci con un già versato, che hanno
 * la loro guardia (`CalcoloQuoteService::rifiutoDelGiaVersato`), e le spese scritte con il meno, che hanno il loro fermo. Quello che un piano ha ricevuto su una voce con «Sposta spesa» non conta né per lui né per
 * gli altri: lo spostamento è un gesto dell'amministratore che cambia quanto il piano finanzia, e non ferma le altre strade. Il ricevuto da un capitolo
 * senza tabelle sta sulle sue sottovoci, divise come le divide il motore.
 *
 * **Il capitolo intero.** Un capitolo vale la sua parte più le sue sottovoci (un capitolo con € 300,00 suoi, l'Ascensore € 600,00 e la Caldaia € 400,00
 * vale € 1.300,00). Chiesto con una cifra sua, il motore la divide sulle sue tabelle e non scende nelle sottovoci: la cifra non ha una voce sola con cui
 * confrontarsi, e il tetto è il capitolo intero, meno quello che gli altri piani chiedono sul capitolo e sulle sue sottovoci (`capitoliInteri`). Come per
 * le voci, il tetto ferma la stessa spesa chiesta da più piani; in più ferma anche un piano solo che chiede il capitolo con una cifra più alta di quanto
 * vale (decisione 798 (3): € 5.000,00 su un capitolo da € 1.300,00, salvo uno speso più alto). Un piano solo che chiede le sottovoci una per una resta
 * come le voci: non si ferma. Lo stesso vale per una sottovoce chiesta dopo un capitolo chiesto con la cifra: il suo residuo è il minore fra il suo e
 * quello del capitolo intero. Un piano di prima che da solo chiede già il capitolo oltre il suo valore non comincia a fermarsi: «Ricalcola» guarda solo
 * i capitoli delle righe che aggiunge, e il cambio di esercizio lo ferma solo se nel suo esercizio non era già oltre (`$prima`).
 */
class TettoSulleVoci
{
    /** Le note delle righe che il piano prende da sé (la selezione rapida e l'inclusione automatica): non sono cifre scritte a mano. */
    public const NOTE_DEL_PROGRAMMA = ['Selezione rapida (Smart Budget)', 'Inclusione automatica orfani'];

    public function __construct(private CalcoloQuoteService $motore) {}

    /**
     * Quanto chiedono già le voci della gestione gli altri piani attivi che si contano con questo (`CalcoloQuoteService::chiestoSulleVociDagliAltriPiani`),
     * senza quello che ognuno ha ricevuto con «Sposta spesa»: `conto_id => ['chiesto' => centesimi, 'piani' => [nome => centesimi]]`.
     *
     * @return array<int, array{chiesto: int, piani: array<string, int>}>
     */
    public function chiestoDagliAltri(PianoRate $piano): array
    {
        $gestione = $piano->gestione;
        if ($gestione === null) {
            return [];
        }
        $altri = $this->motore->chiestoSulleVociDagliAltriPiani($piano, $gestione);
        if ($altri === []) {
            return [];
        }
        $mio = app(CompetenzaDelPiano::class)->esercizioDelPiano($piano);
        $esercizi = $mio === null ? [0] : CoperturaPerEsercizio::eserciziDeiPiani($gestione, $mio);
        $conSpostamenti = PianoRate::query()->where('gestione_id', $gestione->id)->where('attivo', true)->where('id', '!=', $piano->id)
            ->whereIn('id', DB::table('budget_movements')->select('piano_rate_id'))->get()
            ->filter(fn (PianoRate $p) => CoperturaPerEsercizio::conta($p, $esercizi));
        foreach ($conSpostamenti as $altro) {
            foreach ($this->ricevutoConSpostaSpesa($altro) as $contoId => $ricevuto) {
                $nome = (string) $altro->nome;
                if (! isset($altri[$contoId]['piani'][$nome])) {
                    continue;
                }
                $via = min($ricevuto, $altri[$contoId]['piani'][$nome]);
                $altri[$contoId]['piani'][$nome] -= $via;
                $altri[$contoId]['chiesto'] -= $via;
                if ($altri[$contoId]['piani'][$nome] === 0) {
                    unset($altri[$contoId]['piani'][$nome]);
                }
            }
        }

        return $altri;
    }

    /**
     * La prima voce che il piano chiede oltre il tetto, o null. Per ogni voce di spesa che il piano chiede come lo chiederà il motore
     * (`CalcoloQuoteService::chiestoDaQuestoPiano`, con la discesa nelle sottovoci di un capitolo), quanto chiede contro il residuo: il maggiore fra il
     * preventivo e lo speso dell'esercizio, meno quello che ne chiedono gli altri piani (`chiestoDagliAltri`). Un capitolo con un importo suo e delle
     * sottovoci ha il tetto sulla sua parte, quando il piano lo chiede senza una cifra; con una cifra sua il capitolo la divide sulle sue tabelle, e la
     * cifra non ha un preventivo con cui confrontarla. `$soloRighe`: guarda solo le voci a cui il piano arriva da queste righe (le voci appena aggiunte).
     *
     * `$prima`: l'esercizio da cui il piano viene (il cambio di esercizio): il capitolo che il piano chiede da solo oltre il suo valore non lo ferma se lì
     * era già oltre, perché lo spostamento non cambia niente.
     *
     * @param  list<int>|null  $soloRighe
     * `altrove` dice, dei piani nominati, quelli di un altro esercizio con il suo nome: nell'elenco dei piani dell'esercizio aperto non ci sono.
     *
     * @return array{voce: string, tetto: int, residuo: int, chiede: int, piani: array<string, int>, capitolo: ?string, aMano: bool, intero: bool, altrove: array<string, string>}|null
     */
    public function primoSforo(PianoRate $piano, Esercizio $esercizio, ?array $soloRighe = null, ?Esercizio $prima = null): ?array
    {
        $gestione = $piano->gestione;
        if ($gestione === null || $piano->tipo === 'straordinario' || $piano->eDegliAddebiti() || $piano->eDiSoliSaldi()) {
            return null;
        }
        $mie = $this->motore->chiestoDaQuestoPiano($piano, $gestione);
        $tuttoIlPiano = $mie;
        if ($soloRighe !== null) {
            $mie = array_filter($mie, fn (array $c) => in_array((int) $c[1], $soloRighe, true));
        }
        if ($mie === []) {
            return null;
        }
        $altri = $this->chiestoDagliAltri($piano);
        $tutte = $mie;
        $mie = array_filter($mie, fn (array $c, int $id) => ($altri[$id]['chiesto'] ?? 0) > 0, ARRAY_FILTER_USE_BOTH);
        $sforo = $mie === [] ? null : $this->primoSforoSulleVoci($piano, $esercizio, $mie, $altri);

        $sforo ??= $this->primoSforoSulCapitolo($piano, $esercizio, $tuttoIlPiano, $altri, $tutte, $prima);

        return $sforo === null ? null : $sforo + ['altrove' => $this->diAltriEsercizi($piano, $esercizio, array_map('strval', array_keys($sforo['piani'])))];
    }

    /**
     * I piani con questi nomi (nella gestione il nome è di un piano solo) che sono di un altro esercizio: `nome del piano => nome dell'esercizio`.
     *
     * @param  list<string>  $nomi
     * @return array<string, string>
     */
    private function diAltriEsercizi(PianoRate $piano, Esercizio $esercizio, array $nomi): array
    {
        $competenza = app(CompetenzaDelPiano::class);
        $altrove = [];
        foreach ($nomi === [] ? [] : PianoRate::query()->where('gestione_id', $piano->gestione_id)->whereIn('nome', $nomi)->get() as $altro) {
            $suo = $competenza->esercizioDelPiano($altro);
            if ($suo !== null && (int) $suo->id !== (int) $esercizio->id) {
                $altrove[(string) $altro->nome] = (string) $suo->nome;
            }
        }

        return $altrove;
    }

    /**
     * La prima voce, fra quelle che anche gli altri piani chiedono, oltre il suo residuo (`primoSforo`).
     *
     * @param  array<int, array{0: int, 1: int}>  $mie
     * @param  array<int, array{chiesto: int, piani: array<string, int>}>  $altri
     */
    private function primoSforoSulleVoci(PianoRate $piano, Esercizio $esercizio, array $mie, array $altri): ?array
    {
        $conti = Conto::query()->whereIn('id', array_values(array_unique([...array_keys($mie), ...array_column($mie, 1)])))->withCount('sottoconti')->get()->keyBy('id');
        // Il tetto legge l'importo della voce nell'esercizio del piano (decisione 1122).
        ImportoDellaVoce::sovrapponi($conti, $esercizio);
        $conGiaVersato = ContributoVersato::query()->where('target_type', Conto::class)->whereIn('target_id', array_keys($mie))
            ->distinct()->pluck('target_id')->map(fn ($id) => (int) $id)->all();
        $righe = DB::table('piano_rate_capitoli')->where('piano_rate_id', $piano->id)->get(['conto_id', 'importo', 'note'])->keyBy('conto_id');
        $ricevuto = $this->ricevutoConSpostaSpesa($piano);
        $speso = CoperturaPerEsercizio::spesoDelTetto($piano->gestione, $esercizio, array_keys($mie));
        foreach ($mie as $id => [$chiede, $riga]) {
            $voce = $conti[$id] ?? null;
            if ($voce === null || ! in_array($voce->tipo, Conto::TIPI_DI_SPESA, true) || in_array((int) $id, $conGiaVersato, true)) {
                continue;
            }
            $sua = $righe[$id] ?? null;
            if ($riga === (int) $id && $voce->sottoconti_count > 0 && $sua !== null && $sua->importo !== null) {
                continue;
            }
            // Una spesa scritta con il meno (nella voce o nella riga) ha il suo fermo, che dice quale voce correggere (`SpeseNegativeNelPiano`).
            if ((int) $voce->importo < 0 || ($sua !== null && $sua->importo !== null && (int) $sua->importo < 0)) {
                continue;
            }
            $chiede = max(0, (int) $chiede - ($ricevuto[(int) $id] ?? 0));
            $tetto = max(abs((int) $voce->importo), (int) ($speso[(int) $id] ?? 0));
            $residuo = max(0, $tetto - (int) $altri[$id]['chiesto']);
            if ($chiede <= $residuo) {
                continue;
            }

            return [
                'voce' => (string) $voce->nome, 'tetto' => $tetto, 'residuo' => $residuo, 'chiede' => $chiede, 'piani' => $altri[$id]['piani'],
                'capitolo' => $riga !== (int) $id ? (string) ($conti[$riga]->nome ?? '') : null,
                'aMano' => $sua !== null && $sua->importo !== null && ! in_array($sua->note, self::NOTE_DEL_PROGRAMMA, true),
                'intero' => false,
            ];
        }

        return null;
    }

    /**
     * Il primo capitolo che il piano chiede, con la sua cifra o con le sue sottovoci, oltre quello che resta del capitolo intero (`capitoloIntero`).
     *
     * @param  array<int, array{0: int, 1: int}>  $mie  tutto quello che il piano chiede
     * @param  array<int, array{chiesto: int, piani: array<string, int>}>  $altri
     * @param  array<int, array{0: int, 1: int}>  $daGuardare  le voci da cui si cercano i capitoli (le sole righe appena aggiunte, se è il caso)
     */
    private function primoSforoSulCapitolo(PianoRate $piano, Esercizio $esercizio, array $mie, array $altri, array $daGuardare, ?Esercizio $prima = null): ?array
    {
        $diPrima = null;
        foreach ($this->capitoliInteri($piano, $esercizio, $mie, $altri, $daGuardare) as $id => $capitolo) {
            if ($capitolo['chiede'] <= $capitolo['residuo']) {
                continue;
            }
            // Da solo, il piano si ferma sul capitolo chiesto con una cifra (decisione 798 (3)); le sottovoci chieste una per una restano come le voci.
            if ($capitolo['piani'] === []) {
                if (! $capitolo['conCifra']) {
                    continue;
                }
                $diPrima ??= $prima === null ? [] : $this->capitoliInteri($piano, $prima, $mie, [], $daGuardare);
                if (isset($diPrima[$id]) && $diPrima[$id]['chiede'] > $diPrima[$id]['tetto']) {
                    continue;
                }
            }
            $righe = DB::table('piano_rate_capitoli')->where('piano_rate_id', $piano->id)->whereIn('conto_id', $capitolo['voci'])->get(['importo', 'note']);

            return [
                'voce' => $capitolo['nome'], 'tetto' => $capitolo['tetto'], 'residuo' => $capitolo['residuo'], 'chiede' => $capitolo['chiede'],
                'piani' => $capitolo['piani'], 'capitolo' => null,
                'aMano' => $righe->contains(fn ($r) => $r->importo !== null && ! in_array($r->note, self::NOTE_DEL_PROGRAMMA, true)),
                'intero' => true,
            ];
        }

        return null;
    }

    /**
     * I capitoli che i piani attivi dell'esercizio, questo compreso, chiedono più di quanto valgono (il capitolo intero, `capitoliInteri`): per il riquadro
     * della pagina del piano, in sola lettura. Per ognuno quanto vale, quanto chiedono i piani insieme, e ogni piano con il suo stato e quanto ne chiede.
     *
     * @return list<array{capitolo: string, vale: int, chiesto: int, piani: list<array{nome: string, stato: string, chiede: int, questo: bool}>}>
     */
    public function capitoliOltreIlValore(PianoRate $piano, Esercizio $esercizio): array
    {
        $gestione = $piano->gestione;
        if ($gestione === null || $piano->tipo === 'straordinario' || $piano->eDegliAddebiti() || $piano->eDiSoliSaldi()) {
            return [];
        }
        $mie = $this->motore->chiestoDaQuestoPiano($piano, $gestione);
        if ($mie === []) {
            return [];
        }
        $esito = [];
        foreach ($this->capitoliInteri($piano, $esercizio, $mie, $this->chiestoDagliAltri($piano)) as $capitolo) {
            $chiesto = $capitolo['chiede'] + array_sum($capitolo['piani']);
            if ($chiesto <= $capitolo['tetto'] || ($capitolo['piani'] === [] && ! $capitolo['conCifra'])) {
                continue;
            }
            $stati = PianoRate::query()->where('gestione_id', $gestione->id)->whereIn('nome', array_keys($capitolo['piani']))->pluck('stato', 'nome');
            $parola = fn ($stato) => ($stato instanceof \BackedEnum ? $stato->value : (string) $stato) === 'approvato' ? 'Approvato' : 'Bozza';
            $piani = [['nome' => (string) $piano->nome, 'stato' => $parola($piano->stato), 'chiede' => $capitolo['chiede'], 'questo' => true]];
            foreach ($capitolo['piani'] as $nome => $importo) {
                $piani[] = ['nome' => (string) $nome, 'stato' => $parola($stati[$nome] ?? null), 'chiede' => (int) $importo, 'questo' => false];
            }
            $esito[] = ['capitolo' => $capitolo['nome'], 'vale' => $capitolo['tetto'], 'chiesto' => $chiesto, 'piani' => $piani];
        }

        return $esito;
    }

    /**
     * Il capitolo intero (`capitoliInteri`) per il modulo di un piano nuovo, prima che il piano esista: quanto vale (`tetto`, il maggiore fra preventivo e
     * speso, voce per voce), il suo preventivo (`preventivo`) e quanto ne resta dopo quello che chiedono gli altri piani attivi dell'esercizio (`residuo`).
     * `$piano` è il piano in memoria con la gestione e l'esercizio (e l'id del piano da lasciare fuori, se c'è). Null se il capitolo resta fuori dal tetto
     * (una voce con un già versato o scritta con il meno).
     *
     * @return array{tetto: int, preventivo: int, residuo: int}|null
     */
    public function capitoloIntero(PianoRate $piano, Esercizio $esercizio, int $capitoloId): ?array
    {
        $capitolo = $this->capitoliInteri($piano, $esercizio, [], $this->chiestoDagliAltri($piano), [$capitoloId => [0, $capitoloId]])[$capitoloId] ?? null;

        return $capitolo === null ? null : ['tetto' => $capitolo['tetto'], 'preventivo' => $capitolo['preventivo'], 'residuo' => $capitolo['residuo']];
    }

    /**
     * I capitoli sopra le voci che il piano chiede (o il capitolo della sua riga), ognuno con il suo valore intero e quanto ne chiedono questo piano e gli
     * altri: `tetto` è la somma, sul capitolo e su ogni sua sottovoce a ogni livello, del maggiore fra il preventivo e lo speso dell'esercizio; `chiede` e
     * `piani` quello che questo piano e gli altri chiedono su tutte quelle voci, senza quello ricevuto con «Sposta spesa»; `conCifra` se il piano chiede il
     * capitolo, o un capitolo sotto di lui, con una cifra sua. Fuori, come per le voci, il capitolo con una voce che ha un già versato (ha la sua guardia)
     * o una spesa scritta con il meno (ha il suo fermo).
     *
     * @param  array<int, array{0: int, 1: int}>  $mie
     * @param  array<int, array{chiesto: int, piani: array<string, int>}>  $altri
     * @return array<int, array{nome: string, voci: list<int>, tetto: int, preventivo: int, residuo: int, chiede: int, piani: array<string, int>, conCifra: bool}>
     */
    private function capitoliInteri(PianoRate $piano, Esercizio $esercizio, array $mie, array $altri, ?array $daGuardare = null): array
    {
        $daGuardare ??= $mie;
        $pianoConto = $piano->gestione?->pianoConto;
        if ($pianoConto === null) {
            return [];
        }
        $voci = Conto::query()->where('piano_conto_id', $pianoConto->id)->get(['id', 'parent_id', 'nome', 'tipo', 'importo'])->keyBy('id');
        ImportoDellaVoce::sovrapponi($voci, $esercizio);
        $figli = $voci->groupBy(fn (Conto $c) => (int) $c->parent_id);
        $capitoli = [];
        foreach ([...array_keys($daGuardare), ...array_column($daGuardare, 1)] as $id) {
            for ($voce = $voci[(int) $id] ?? null, $giri = 0; $voce !== null && $giri < 20; $voce = $voci[(int) $voce->parent_id] ?? null, $giri++) {
                if (isset($figli[(int) $voce->id]) && in_array($voce->tipo, Conto::TIPI_DI_SPESA, true)) {
                    $capitoli[(int) $voce->id] = true;
                }
            }
        }
        if ($capitoli === []) {
            return [];
        }
        $ricevuto = $this->ricevutoConSpostaSpesa($piano);
        $conCifra = DB::table('piano_rate_capitoli')->where('piano_rate_id', (int) $piano->id)->whereNotNull('importo')->pluck('conto_id')
            ->map(fn ($id) => (int) $id)->filter(fn (int $id) => isset($figli[$id]))->all();
        $esito = [];
        foreach (array_keys($capitoli) as $capitoloId) {
            $sotto = [$capitoloId];
            for ($i = 0; $i < count($sotto); $i++) {
                foreach ($figli[$sotto[$i]] ?? [] as $figlio) {
                    $sotto[] = (int) $figlio->id;
                }
            }
            $sotto = array_values(array_filter($sotto, fn (int $id) => in_array($voci[$id]->tipo, Conto::TIPI_DI_SPESA, true)));
            if (collect($sotto)->contains(fn (int $id) => (int) $voci[$id]->importo < 0)
                || ContributoVersato::query()->where('target_type', Conto::class)->whereIn('target_id', $sotto)->exists()) {
                continue;
            }
            $speso = CoperturaPerEsercizio::spesoDelTetto($piano->gestione, $esercizio, $sotto);
            $tetto = 0;
            $preventivo = 0;
            $chiede = 0;
            $piani = [];
            foreach ($sotto as $id) {
                $tetto += max(abs((int) $voci[$id]->importo), (int) ($speso[$id] ?? 0));
                $preventivo += abs((int) $voci[$id]->importo);
                $chiede += max(0, (int) ($mie[$id][0] ?? 0) - ($ricevuto[$id] ?? 0));
                foreach ($altri[$id]['piani'] ?? [] as $nome => $importo) {
                    $piani[$nome] = ($piani[$nome] ?? 0) + (int) $importo;
                }
            }
            $piani = array_filter($piani, fn (int $c) => $c > 0);
            $esito[$capitoloId] = ['nome' => (string) $voci[$capitoloId]->nome, 'voci' => $sotto, 'tetto' => $tetto, 'preventivo' => $preventivo,
                'residuo' => max(0, $tetto - (int) array_sum($piani)), 'chiede' => $chiede, 'piani' => $piani,
                'conCifra' => array_intersect($conCifra, $sotto) !== []];
        }

        return $esito;
    }

    /**
     * L'inizio comune delle frasi: «La voce «Pulizie» vale € 1.230,00 ed è già chiesta dal piano «Acconto» (€ 1.230,00)».
     *
     * Del piano di un altro esercizio dice anche quale: «dal piano «Riscaldamento» dell'esercizio «Esercizio 2026» (€ 6.000,00)».
     *
     * @param  array{voce: string, tetto: int, piani: array<string, int>, altrove?: array<string, string>}  $sforo
     */
    public static function giaChiesta(array $sforo, bool $maiuscola = true): string
    {
        $piani = collect($sforo['piani'])->map(fn (int $c, string $nome) => '«' . $nome . '»' . (isset($sforo['altrove'][$nome]) ? ' dell\'esercizio «' . $sforo['altrove'][$nome] . '»' : '') . ' (' . self::euro($c) . ')')->values()->all();
        $elenco = count($piani) > 1 ? implode(', ', array_slice($piani, 0, -1)) . ' e ' . $piani[count($piani) - 1] : ($piani[0] ?? '');
        // Il capitolo intero (`capitoliInteri`): «Il capitolo «Manutenzione» vale € 1.300,00 ed è già chiesto dal piano …», o senza altri piani solo il valore.
        if ($sforo['intero'] ?? false) {
            return ($maiuscola ? 'Il' : 'il') . ' capitolo «' . $sforo['voce'] . '» vale ' . self::euro($sforo['tetto'])
                . ($piani === [] ? '' : (count($piani) > 1 ? ' ed è già chiesto dai piani ' : ' ed è già chiesto dal piano ') . $elenco);
        }

        return ($maiuscola ? 'La' : 'la') . ' voce «' . $sforo['voce'] . '» vale ' . self::euro($sforo['tetto'])
            . (count($piani) > 1 ? ' ed è già chiesta dai piani ' : ' ed è già chiesta dal piano ') . $elenco;
    }

    public static function euro(int $centesimi): string
    {
        return '€ ' . number_format($centesimi / 100, 2, ',', '.');
    }

    /**
     * Quanto il piano ha ricevuto su ogni voce con «Sposta spesa», al netto di quello che ne ha ceduto e degli annullamenti: `conto_id => centesimi`, solo
     * le voci che ne hanno ricevuto più di quanto ne abbiano dato. Su un capitolo senza tabelle il motore porta la cifra alle sottovoci
     * (`CalcoloQuoteService::comeLaDivideIlMotore`), e lì sta anche il ricevuto: è lì che il tetto lo cerca.
     *
     * @return array<int, int>
     */
    private function ricevutoConSpostaSpesa(PianoRate $piano): array
    {
        $netto = [];
        foreach (DB::table('budget_movements')->where('piano_rate_id', $piano->id)->get(['source_conto_id', 'destination_conto_id', 'amount']) as $m) {
            foreach ([[(int) $m->destination_conto_id, 1], [(int) $m->source_conto_id, -1]] as [$contoId, $segno]) {
                foreach ($this->motore->comeLaDivideIlMotore($piano, $contoId, (int) $m->amount) as $voce => $cifra) {
                    $netto[$voce] = ($netto[$voce] ?? 0) + $segno * $cifra;
                }
            }
        }

        return array_filter($netto, fn (int $c) => $c > 0);
    }
}
