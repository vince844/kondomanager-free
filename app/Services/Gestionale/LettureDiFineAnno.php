<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\LetturaConsuntivo;
use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\RegistroModifiche;
use Illuminate\Support\Facades\DB;

/**
 * Le letture di fine anno dei sottocontatori di una voce (tabella `letture_consuntivo`).
 *
 * Una voce con più tabelle (l'energia elettrica divisa fra ascensore, impianto termico e luci delle scale) si chiede nel preventivo con i coefficienti
 * della voce; a fine anno i sottocontatori dicono quanto ha consumato ognuna. Per ogni tabella si scrivono la **lettura iniziale** e quella
 * **finale** (kWh o m³), oppure la **percentuale**, oppure si sceglie «**per differenza**» (al più una tabella): il contatore generale meno le altre.
 * Il contatore generale è la riga senza tabella, con le sue due letture. Il **consumo** è finale meno iniziale; dai consumi le percentuali: consumo /
 * consumo del generale, a due decimali, con il resto del centesimo di punto sull'ultima tabella (o su quella per differenza); una percentuale scritta
 * vale com'è.
 *
 * Nel database `lettura` è la finale e `lettura_iniziale` l'iniziale. Le letture salvate prima che l'iniziale si scrivesse non ce l'hanno: la loro
 * `lettura` è il consumo, e si calcolano come prima.
 *
 * Il consuntivo (`CalcoloQuoteService::consuntivoPerGestione`) divide la spesa della voce con queste percentuali al posto dei coefficienti; il
 * preventivo e le rate non cambiano: la differenza va nel conguaglio. Chi legge lo stesso numero passa da lì (il consuntivo per persona, il
 * conguaglio del rendiconto, la stampa del riparto per tabella) o lo chiede qui ({@see ControlliDelConguaglio::pesiDelleUnita()}).
 *
 * Le letture si scrivono per esercizio, mai in un esercizio chiuso.
 */
final class LettureDiFineAnno
{
    public const TABELLA = 'letture_consuntivo';

    public const UNITA = ['kWh', 'm³'];

    public const MODI = ['lettura', 'percentuale', 'differenza'];

    /** Due salvataggi della stessa voce nello stesso momento: il secondo trova le righe del primo sull'indice unico (voce, tabella, esercizio). */
    public const SALVATE_INSIEME = 'Le letture di questa voce sono state salvate anche da un\'altra finestra nello stesso momento: '
        . 'riapri la voce, controlla quelle che vedi e salvale di nuovo se servono.';

    /**
     * L'esercizio approvato o bloccato (decisione 1139, come le altre frasi dell'anno chiuso): «L'esercizio «Esercizio 2026», bloccato, non cambia più:
     * le letture di fine anno si leggono, e non si scrivono né si tolgono.» La dicono il rifiuto e la pagina della voce.
     */
    public static function esercizioChiuso(Esercizio $esercizio): string
    {
        return 'L\'esercizio ' . $esercizio->nomeEStato() . ', non cambia più: le letture di fine anno si leggono, e non si scrivono né si tolgono.';
    }

    /**
     * Le percentuali del consuntivo dalle righe date, o gli errori. Le letture si dividono sul **consumo**: finale (`lettura`) meno iniziale
     * (`lettura_iniziale`). Con `$inizialeRichiesta` (un salvataggio nuovo) la finale vuole la sua iniziale; senza (le righe salvate prima che
     * l'iniziale si scrivesse) la finale senza iniziale è già il consumo.
     *
     * La stessa regola, con le stesse frasi, sta nella pagina (`calcolaLetture`): i casi comuni sono in `tests/Fixtures/letture_di_fine_anno.json`.
     *
     * @param  float|null  $generale  la lettura finale del contatore generale
     * @param  list<array{tabella_id:int, nome?:string, modo:string, lettura_iniziale?:mixed, lettura?:mixed, percentuale?:mixed}>  $righe  una per tabella della voce, nell'ordine della voce
     * @param  float|null  $generaleIniziale  la lettura iniziale del contatore generale
     * @return array{percentuali: array<int,float>, errori: list<string>, differenza_lettura: ?float, consumi: array<int,float>, consumo_generale: ?float}
     *                `consumi` ha le tabelle in modo «lettura» il cui consumo si può dire; `differenza_lettura` è il consumo di quella per differenza
     */
    public static function calcola(?float $generale, array $righe, string $unita = 'kWh', ?float $generaleIniziale = null, bool $inizialeRichiesta = true): array
    {
        $errori = [];
        $consumi = [];
        $nome = fn (array $r) => '«' . ($r['nome'] ?? ('tabella ' . $r['tabella_id'])) . '»';
        $perDifferenza = array_values(array_filter($righe, fn (array $r) => $r['modo'] === 'differenza'));
        if (count($perDifferenza) > 1) {
            $errori[] = 'Al più una tabella si calcola «per differenza»: ' . implode(' e ', array_map($nome, $perDifferenza)) . ' lo sono tutte e due.';
        }
        $conLettura = array_values(array_filter($righe, fn (array $r) => $r['modo'] === 'lettura'));
        foreach ($righe as $r) {
            if ($r['modo'] === 'percentuale' && self::vuoto($r['percentuale'] ?? null)) {
                $errori[] = 'Manca la percentuale di ' . $nome($r) . ': scrivila, o scegli «per differenza».';
            }
            if ($r['modo'] !== 'lettura') {
                continue;
            }
            $iniziale = $r['lettura_iniziale'] ?? null;
            $finale = $r['lettura'] ?? null;
            if ($inizialeRichiesta && self::vuoto($iniziale)) {
                $errori[] = 'Manca la lettura iniziale di ' . $nome($r) . ': scrivila, 0 se hai già il consumo.';
            }
            if (self::vuoto($finale)) {
                $errori[] = 'Manca la lettura finale di ' . $nome($r) . ': scrivila, o scegli «per differenza».';
            } elseif (! self::vuoto($iniziale) && (float) $finale < (float) $iniziale) {
                $errori[] = 'La lettura finale di ' . $nome($r) . ', ' . self::quantita((float) $finale, $unita) . ', è minore di quella iniziale, '
                    . self::quantita((float) $iniziale, $unita) . ': controlla le due letture.';
            } elseif (! $inizialeRichiesta || ! self::vuoto($iniziale)) {
                $consumi[(int) $r['tabella_id']] = self::consumo($iniziale, $finale);
            }
        }

        $consumoGenerale = null;
        if ($generale !== null && (! $inizialeRichiesta || $generaleIniziale !== null) && ($generaleIniziale === null || $generale >= $generaleIniziale)) {
            $consumoGenerale = self::consumo($generaleIniziale, $generale);
        }
        if ($conLettura !== []) {
            if ($inizialeRichiesta && $generaleIniziale === null) {
                $errori[] = 'Manca la lettura iniziale del contatore generale: scrivila, 0 se hai già il consumo.';
            }
            if ($generale === null || ($generale <= 0 && ! ($generaleIniziale > 0))) {
                $errori[] = 'Manca la lettura finale del contatore generale: senza, le letture delle tabelle non diventano percentuali.';
            } elseif ($generaleIniziale !== null && $generale < $generaleIniziale) {
                $errori[] = 'La lettura finale del contatore generale, ' . self::quantita($generale, $unita) . ', è minore di quella iniziale, '
                    . self::quantita($generaleIniziale, $unita) . ': controlla le due letture.';
            } elseif ($consumoGenerale !== null && $consumoGenerale <= 0) {
                $errori[] = 'Il contatore generale non ha consumo: la lettura finale è uguale a quella iniziale, e le letture delle tabelle non diventano percentuali.';
            }
        }

        $esito = fn (array $percentuali, array $errori, ?float $differenza = null) => ['percentuali' => $percentuali, 'errori' => $errori,
            'differenza_lettura' => $differenza, 'consumi' => $consumi, 'consumo_generale' => $consumoGenerale];
        if ($errori !== []) {
            return $esito([], $errori);
        }

        $sommaConsumi = round(array_sum($consumi), 3);
        if ($conLettura !== [] && $sommaConsumi > $consumoGenerale + 0.0005) {
            return $esito([], ['I consumi delle tabelle fanno ' . self::quantita($sommaConsumi, $unita) . ' e superano quello del contatore generale, '
                . self::quantita($consumoGenerale, $unita) . ': controlla le letture.']);
        }

        $grezze = [];
        foreach ($righe as $r) {
            if ($r['modo'] === 'lettura') {
                $grezze[(int) $r['tabella_id']] = 100.0 * $consumi[(int) $r['tabella_id']] / $consumoGenerale;
            } elseif ($r['modo'] === 'percentuale') {
                $grezze[(int) $r['tabella_id']] = (float) $r['percentuale'];
            }
        }
        $altre = array_sum($grezze);
        $differenzaLettura = null;
        if ($perDifferenza !== []) {
            $tid = (int) $perDifferenza[0]['tabella_id'];
            if (round($altre, 2) > 100.0) {
                return $esito([], [$nome($perDifferenza[0]) . ' per differenza resterebbe sotto zero: le altre tabelle fanno già ' . self::percento($altre) . '.']);
            }
            $grezze[$tid] = 100.0 - $altre;
            if (count($conLettura) === count($righe) - 1) {
                $differenzaLettura = round($consumoGenerale - $sommaConsumi, 3);
            }
        } elseif (abs(round($altre, 2) - 100.0) > 0.0001) {
            $errore = $conLettura !== [] && count($conLettura) === count($righe) && $sommaConsumi < $consumoGenerale
                ? 'I consumi delle tabelle fanno ' . self::quantita($sommaConsumi, $unita) . ', quello del contatore generale ' . self::quantita($consumoGenerale, $unita) . ': '
                    . self::quantita($consumoGenerale - $sommaConsumi, $unita) . ' non sono di nessuna tabella. Scegli una tabella «per differenza», o controlla le letture.'
                : 'Le percentuali fanno ' . self::percento($altre) . ', non 100 %: correggi una tabella, o scegline una «per differenza».';

            return $esito([], [$errore]);
        }

        // A due decimali, come i coefficienti della voce; il resto del centesimo di punto sulla tabella per differenza, se c'è, se no sull'ultima.
        $percentuali = array_map(fn (float $p) => round($p, 2), $grezze);
        $suDiLei = $perDifferenza !== [] ? (int) $perDifferenza[0]['tabella_id'] : (int) end($righe)['tabella_id'];
        $percentuali[$suDiLei] = round($percentuali[$suDiLei] + 100.0 - array_sum($percentuali), 2);
        if ($percentuali[$suDiLei] < 0) {
            $percentuali[$suDiLei] = 0.0;
        }
        // Nell'ordine delle righe, come la voce.
        $ordinate = [];
        foreach ($righe as $r) {
            $ordinate[(int) $r['tabella_id']] = $percentuali[(int) $r['tabella_id']];
        }

        return $esito($ordinate, [], $differenzaLettura);
    }

    /** Un campo non scritto. */
    private static function vuoto(mixed $valore): bool
    {
        return $valore === null || $valore === '';
    }

    /** Finale meno iniziale, ai tre decimali delle letture; senza iniziale (le letture salvate prima) la finale è il consumo. */
    private static function consumo(mixed $iniziale, mixed $finale): float
    {
        return round((float) $finale - (self::vuoto($iniziale) ? 0.0 : (float) $iniziale), 3);
    }

    /**
     * Le percentuali del consuntivo delle voci che ne hanno per l'esercizio: `conto => tabella => percentuale`. Una voce le cui letture non tornano più (una
     * tabella aggiunta o tolta dopo) non c'è: si divide con i coefficienti della voce, e la pagina della voce lo dice.
     *
     * @param  list<int>  $contoIds
     * @return array<int, array<int, float>>
     */
    public static function coefficienti(array $contoIds, int $esercizioId, ?MillesimiDellEsercizio $millesimi = null): array
    {
        static $tabellaCe = null;
        $tabellaCe ??= \Illuminate\Support\Facades\Schema::hasTable(self::TABELLA);
        if ($contoIds === [] || ! $tabellaCe) {
            return [];
        }
        $righe = DB::table('letture_consuntivo')->where('esercizio_id', $esercizioId)->whereIn('conto_id', $contoIds)->get()->groupBy('conto_id');
        if ($righe->isEmpty()) {
            return [];
        }
        // Le tabelle della voce in quell'anno (Coda 956): la fotografia se c'è, altrimenti quelle di oggi. Senza il lettore di chi calcola, se ne fa uno.
        $millesimi ??= MillesimiDellEsercizio::per($esercizioId);
        $legami = $millesimi->legami($righe->keys()->map(fn ($id) => (int) $id)->all());
        $esito = [];
        foreach ($righe as $contoId => $sue) {
            $calcolo = self::calcolaDalleRighe($sue->all(), array_map(fn (object $l) => (int) $l->tabella_id, $legami[(int) $contoId] ?? []));
            if ($calcolo !== null && $calcolo['errori'] === []) {
                $esito[(int) $contoId] = $calcolo['percentuali'];
            }
        }

        return $esito;
    }

    /**
     * Il calcolo dalle righe salvate, con le tabelle della voce oggi: `null` se le righe non sono più quelle delle tabelle della voce.
     *
     * @param  list<object>  $salvate
     * @param  list<int>  $tabelleDellaVoce
     */
    private static function calcolaDalleRighe(array $salvate, array $tabelleDellaVoce, array $nomi = []): ?array
    {
        $generale = null;
        $generaleIniziale = null;
        $perTabella = [];
        $unita = 'kWh';
        foreach ($salvate as $r) {
            $unita = (string) ($r->unita ?? $unita);
            if ($r->tabella_id === null) {
                $generale = $r->lettura === null ? null : (float) $r->lettura;
                $generaleIniziale = self::inizialeDi($r);
            } else {
                $perTabella[(int) $r->tabella_id] = $r;
            }
        }
        $chiavi = array_keys($perTabella);
        sort($chiavi);
        $attese = $tabelleDellaVoce;
        sort($attese);
        if ($chiavi !== $attese || $attese === []) {
            return null;
        }
        $righe = [];
        foreach ($tabelleDellaVoce as $tid) {
            $r = $perTabella[$tid];
            $righe[] = ['tabella_id' => $tid, 'nome' => $nomi[$tid] ?? null, 'modo' => self::modoDi($r), 'lettura_iniziale' => self::inizialeDi($r),
                'lettura' => $r->lettura === null ? null : (float) $r->lettura, 'percentuale' => $r->percentuale === null ? null : (float) $r->percentuale];
        }

        // Le righe salvate si calcolano come sono: dove l'iniziale non c'è, la finale è il consumo.
        return self::calcola($generale, $righe, $unita, $generaleIniziale, inizialeRichiesta: false);
    }

    /** La lettura iniziale di una riga salvata, o `null` se non è stata scritta. */
    private static function inizialeDi(?object $r): ?float
    {
        return ($r->lettura_iniziale ?? null) === null ? null : (float) $r->lettura_iniziale;
    }

    private static function modoDi(object $r): string
    {
        return (bool) $r->per_differenza ? 'differenza' : ($r->lettura !== null ? 'lettura' : 'percentuale');
    }

    /**
     * Le tabelle della voce nell'esercizio, nell'ordine dei legami, con il nome e il coefficiente del preventivo (Coda 956): la fotografia di quell'anno
     * se c'è (la gestione della voce decide fra la sua riga e quella di tutte), altrimenti le tabelle di oggi. La usano la pagina della voce e la
     * convalida del salvataggio.
     *
     * @return \Illuminate\Support\Collection<int, object{tabella_id: int, nome: string, coefficiente: mixed}>
     */
    public static function tabelleDellaVoce(Conto $conto, Esercizio $esercizio): \Illuminate\Support\Collection
    {
        $gestione = $conto->piano_conto_id === null ? null : DB::table('piani_conti')->where('id', $conto->piano_conto_id)->value('gestione_id');
        $legami = MillesimiDellEsercizio::per($esercizio, $gestione === null ? null : (int) $gestione)->legami([(int) $conto->id])[(int) $conto->id] ?? [];
        $nomi = DB::table('tabelle')->whereIn('id', array_map(fn (object $l) => (int) $l->tabella_id, $legami) ?: [0])->pluck('nome', 'id');

        return collect($legami)->map(fn (object $l) => (object) ['tabella_id' => (int) $l->tabella_id, 'nome' => (string) ($nomi[(int) $l->tabella_id] ?? ''), 'coefficiente' => $l->coefficiente]);
    }

    /**
     * Quello che la pagina della voce mostra: le tabelle con il coefficiente del preventivo, le letture salvate e le percentuali del consuntivo; senza
     * letture salvate, in un esercizio non chiuso, le iniziali da proporre ({@see inizialiProposte()}).
     *
     * @return array<string,mixed>
     */
    public static function perLaVoce(Conto $conto, Esercizio $esercizio): array
    {
        $tabelle = self::tabelleDellaVoce($conto, $esercizio);
        $salvate = DB::table('letture_consuntivo')->where('conto_id', $conto->id)->where('esercizio_id', $esercizio->id)->get();
        $nomi = $tabelle->mapWithKeys(fn ($t) => [(int) $t->tabella_id => (string) $t->nome])->all();
        $calcolo = $salvate->isEmpty() ? null : self::calcolaDalleRighe($salvate->all(), array_keys($nomi), $nomi);
        $generale = $salvate->firstWhere('tabella_id', null);
        $perTabella = $salvate->whereNotNull('tabella_id')->keyBy('tabella_id');
        $chiuso = $esercizio->chiusoAllaScrittura();
        $proposta = $salvate->isEmpty() && ! $chiuso ? self::inizialiProposte($conto, $esercizio, array_keys($nomi)) : null;

        return [
            'esercizio_chiuso' => $chiuso,
            'frase_chiusa' => $chiuso ? self::esercizioChiuso($esercizio) : null,
            'data_fine' => $esercizio->data_fine === null ? null : substr((string) $esercizio->data_fine, 0, 10),
            'salvate' => $salvate->isNotEmpty(),
            // Salvate per tabelle che la voce non ha più (o senza una che ha adesso): il consuntivo usa i coefficienti della voce finché non si riscrivono.
            'da_riscrivere' => $salvate->isNotEmpty() && $calcolo === null,
            // Salvate quando l'iniziale non si scriveva: il numero scritto vale come consumo, e la pagina lo dice.
            'senza_lettura_iniziale' => $salvate->contains(fn ($r) => $r->lettura !== null && self::inizialeDi($r) === null),
            'unita' => (string) ($generale->unita ?? $salvate->first()->unita ?? $proposta['unita'] ?? 'kWh'),
            'generale_iniziale' => self::inizialeDi($generale),
            'generale' => $generale?->lettura === null ? null : (float) $generale->lettura,
            'differenza_lettura' => $calcolo['differenza_lettura'] ?? null,
            'proposta' => $proposta,
            'tabelle' => $tabelle->map(function ($t) use ($perTabella, $calcolo) {
                $r = $perTabella[(int) $t->tabella_id] ?? null;

                return [
                    'tabella_id' => (int) $t->tabella_id,
                    'nome' => (string) $t->nome,
                    'preventivo' => (float) $t->coefficiente,
                    'modo' => $r === null ? 'lettura' : self::modoDi($r),
                    'lettura_iniziale' => self::inizialeDi($r),
                    'lettura' => $r?->lettura === null ? null : (float) $r->lettura,
                    'percentuale' => $r?->percentuale === null ? null : (float) $r->percentuale,
                    'consuntivo' => $calcolo['percentuali'][(int) $t->tabella_id] ?? null,
                ];
            })->values()->all(),
        ];
    }

    /**
     * Le letture iniziali da proporre per un esercizio: le finali salvate per la stessa voce e le stesse tabelle nell'esercizio di prima, cioè quello
     * che comincia per ultimo prima di questo e finisce prima del suo inizio (un anno più indietro non si guarda). La voce è la stessa quando la
     * gestione passa da un esercizio all'altro. Solo dalle righe con l'iniziale maggiore di zero: senza iniziale, o con lo 0 di chi aveva già il
     * consumo, il numero salvato può essere un consumo e non una lettura del contatore, e non si propone.
     *
     * @param  list<int>  $tabelleDellaVoce
     * @return array{esercizio: string, unita: string, generale: ?float, tabelle: array<int,float>}|null
     */
    private static function inizialiProposte(Conto $conto, Esercizio $esercizio, array $tabelleDellaVoce): ?array
    {
        $inizio = $esercizio->data_inizio;
        if ($inizio === null) {
            return null;
        }
        // Una stagione a cavallo di due esercizi si legge una volta sola, dall'inizio alla fine (Coda 984, scettico M1): la lettura iniziale è quella
        // di prima dell'inizio della stagione, non quella con cui si è chiuso l'esercizio di mezzo, che è una lettura a metà stagione.
        $gestioneId = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')->where('conti.id', $conto->id)->value('pc.gestione_id');
        $gestione = $gestioneId === null ? null : \App\Models\Gestione::find($gestioneId);
        $stagione = $gestione === null ? null : \App\Services\Riparto\StagioneDelPiano::stato($gestione, $esercizio);
        $daEscludere = [(int) $esercizio->id];
        if ($stagione !== null) {
            $inizio = $stagione['periodo']->dal;
            $daEscludere = array_map(fn (Esercizio $e) => (int) $e->id, $stagione['tutti']);
        }
        $prima = Esercizio::query()->where('condominio_id', $esercizio->condominio_id)->whereNotIn('id', $daEscludere)
            ->whereDate('data_inizio', '<', $inizio->toDateString())->orderByDesc('data_inizio')->orderByDesc('id')->first();
        if ($prima?->data_fine === null || ! $prima->data_fine->lt($inizio)) {
            return null;
        }
        $righe = DB::table(self::TABELLA)->where('conto_id', $conto->id)->where('esercizio_id', $prima->id)
            ->whereNotNull('lettura')->where('lettura_iniziale', '>', 0)->get()
            ->filter(fn ($r) => $r->tabella_id === null || in_array((int) $r->tabella_id, $tabelleDellaVoce, true));
        if ($righe->isEmpty()) {
            return null;
        }
        $generale = $righe->firstWhere('tabella_id', null);

        return [
            'esercizio' => (string) $prima->nome,
            'unita' => (string) $righe->first()->unita,
            'generale' => $generale === null ? null : (float) $generale->lettura,
            'tabelle' => $righe->whereNotNull('tabella_id')->mapWithKeys(fn ($r) => [(int) $r->tabella_id => (float) $r->lettura])->all(),
        ];
    }

    /**
     * Scrive le letture della voce per l'esercizio, al posto di quelle che c'erano. `$dati` è già validato dalla richiesta.
     *
     * @param  array{unita:string, generale_iniziale?:mixed, generale?:mixed, tabelle: list<array{tabella_id:int, modo:string, lettura_iniziale?:mixed, lettura?:mixed, percentuale?:mixed}>}  $dati
     */
    public static function salva(Conto $conto, Esercizio $esercizio, array $dati): void
    {
        RegistroModifiche::durante(self::gesto($conto, $esercizio, 'salvate'), function () use ($conto, $esercizio, $dati) {
            self::cancella($conto, $esercizio);
            $base = ['conto_id' => $conto->id, 'esercizio_id' => $esercizio->id, 'unita' => $dati['unita']];
            $usaIlGenerale = collect($dati['tabelle'])->contains(fn ($t) => $t['modo'] === 'lettura');
            if ($usaIlGenerale) {
                LetturaConsuntivo::create($base + ['tabella_id' => null, 'lettura_iniziale' => $dati['generale_iniziale'] ?? null, 'lettura' => $dati['generale'] ?? null,
                    'percentuale' => null, 'per_differenza' => false]);
            }
            foreach ($dati['tabelle'] as $t) {
                LetturaConsuntivo::create($base + [
                    'tabella_id' => (int) $t['tabella_id'],
                    'lettura_iniziale' => $t['modo'] === 'lettura' ? ($t['lettura_iniziale'] ?? null) : null,
                    'lettura' => $t['modo'] === 'lettura' ? $t['lettura'] : null,
                    'percentuale' => $t['modo'] === 'percentuale' ? $t['percentuale'] : null,
                    'per_differenza' => $t['modo'] === 'differenza',
                ]);
            }
        });
    }

    /** Toglie le letture della voce per l'esercizio: il consuntivo torna ai coefficienti della voce. */
    public static function togli(Conto $conto, Esercizio $esercizio): void
    {
        RegistroModifiche::durante(self::gesto($conto, $esercizio, 'tolte'), fn () => self::cancella($conto, $esercizio));
    }

    /** Il gesto del registro delle modifiche: una riga sola sulla voce, con l'esercizio; le righe delle letture si contano nel lotto. */
    private static function gesto(Conto $conto, Esercizio $esercizio, string $fatto): Gesto
    {
        return Gesto::sulModello($conto)->riepilogo('Letture di fine anno della voce «' . $conto->nome . '» ' . $fatto . ', esercizio «' . $esercizio->nome . '»');
    }

    /**
     * Le letture della voce per l'esercizio, tolte una per una (ognuna si conta nel gesto). Prima si blocca la riga della voce: due salvataggi della
     * stessa voce si mettono in fila, e il secondo legge (con il blocco) e toglie le righe che il primo ha scritto, invece di scontrarsi con loro
     * sull'indice unico.
     */
    private static function cancella(Conto $conto, Esercizio $esercizio): void
    {
        Conto::query()->whereKey($conto->id)->lockForUpdate()->first(['id']);
        LetturaConsuntivo::query()->where('conto_id', $conto->id)->where('esercizio_id', $esercizio->id)->lockForUpdate()->get()->each->delete();
    }

    /** «10.000 kWh», all'italiana, senza decimali inutili. */
    public static function quantita(float $v, string $unita = 'kWh'): string
    {
        return rtrim(rtrim(number_format($v, 3, ',', '.'), '0'), ',') . ' ' . $unita;
    }

    /** «99,99 %». */
    public static function percento(float $v): string
    {
        return rtrim(rtrim(number_format(round($v, 2), 2, ',', '.'), '0'), ',') . ' %';
    }
}
