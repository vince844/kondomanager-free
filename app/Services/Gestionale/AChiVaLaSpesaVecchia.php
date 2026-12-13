<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\NaturaGestione;
use App\Enums\RuoloAnagraficaImmobile;
use App\Helpers\MoneyHelper;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\SceltaSpesaSenzaPeriodo;
use App\Models\Gestione;
use App\Services\CalcoloQuoteService;
use App\Services\Riparto\CompetenzaDelPiano;
use App\Services\Riparto\EsitoCompetenza;
use App\Services\Riparto\RisolutoreCompetenza;
use App\Support\InsiemePeriodi;
use App\Support\PeriodoCompetenza;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * «A chi va» la spesa di una sola unità senza periodo, con la data fuori dal periodo del piano da fatture: prima del suo inizio (una fattura di
 * prima dell'esercizio) o dopo la sua fine (una fattura arrivata dopo, registrata in questo esercizio). Il programma non indovina chi era titolare
 * quando il costo è maturato: lo sceglie l'amministratore nel carrello, fra tre strade.
 *
 * - **Sui giorni del periodo** (già scelta): la spesa si divide fra chi è stato titolare nei giorni del periodo, come le spese comuni.
 * - **A chi era titolare il giorno della fattura.**
 * - **A chi indica l'amministratore**, fra chi è stato titolare dell'unità dal giorno della fattura al periodo.
 *
 * Il menu c'è solo quando le prime due strade danno cifre diverse (un passaggio di mezzo); su una gestione ordinaria (sulla straordinaria decide la
 * delibera); non sulle fatture con il periodo scritto. Una pregressa non ha righe per unità (la sua spesa sta nelle coperture, sulle tabelle): non ha
 * il menu. Le cifre vengono dal motore del riparto (`CalcoloQuoteService::anteprimaDellaSpesaDiUnUnita`), lo stesso che le chiede.
 */
final class AChiVaLaSpesaVecchia
{
    /** La base del piano che nascerebbe sulla gestione e sull'esercizio: quella di «Ricalcola» (`CompetenzaDelPiano::perPiano`). */
    public function baseDelPiano(Gestione $gestione, Esercizio $esercizio): ?EsitoCompetenza
    {
        $piano = new PianoRate(['gestione_id' => $gestione->id, 'esercizio_id' => $esercizio->id, 'tipo' => 'straordinario']);
        $piano->setRelation('gestione', $gestione);

        return app(CompetenzaDelPiano::class)->perPiano($piano, $esercizio);
    }

    /**
     * Le righe con il menu delle fatture date: `fattura_id => list<riga>`, ognuna con le cifre per persona delle tre strade e la scelta scritta (o
     * quella già proposta).
     *
     * @param  list<int>  $fattureIds
     * @return array<int, list<array<string, mixed>>>
     */
    public function perFatture(array $fattureIds, Gestione $gestione, Esercizio $esercizio): array
    {
        if ($fattureIds === [] || NaturaGestione::daStringa($gestione->tipo) === NaturaGestione::Straordinaria) {
            return [];
        }
        $base = $this->baseDelPiano($gestione, $esercizio);
        if ($base === null || $base->periodi === null) {
            return [];
        }
        $dal = $base->periodi->dal()->toDateString();
        $al = $base->periodi->al()->toDateString();

        $righe = DB::table('righe_fattura as rf')->join('fatture_passive as fp', 'fp.id', '=', 'rf.fattura_passiva_id')
            ->join('immobili as i', 'i.id', '=', 'rf.immobile_id')
            ->whereIn('fp.id', $fattureIds)->whereNotNull('rf.immobile_id')->where('fp.is_pregresso', false)
            ->where(fn ($q) => $q->whereNull('fp.competenza_dal')->orWhereNull('fp.competenza_al'))
            ->orderBy('rf.id')
            ->get(['rf.id', 'rf.fattura_passiva_id', 'rf.immobile_id', 'rf.conto_id', 'rf.conto_addebito_id', 'rf.importo_imponibile', 'rf.importo_iva',
                'fp.data_documento', 'i.nome as immobile_nome', 'i.interno']);
        $scelte = SceltaSpesaSenzaPeriodo::perRighe($righe->pluck('id')->map(fn ($id) => (int) $id)->all());

        $esito = [];
        foreach ($righe as $r) {
            $giorno = substr((string) $r->data_documento, 0, 10);
            if ($giorno >= $dal && $giorno <= $al) {
                continue;
            }
            $importo = (int) $r->importo_imponibile + (int) $r->importo_iva;
            if ($importo === 0) {
                continue;
            }
            $riga = $this->riga($gestione, $base, (int) $r->immobile_id, $importo, $giorno, $r->conto_id ?? $r->conto_addebito_id);
            if ($riga === null) {
                continue;
            }
            $scelta = $scelte[(int) $r->id] ?? null;
            $esito[(int) $r->fattura_passiva_id][] = [
                'riga_fattura_id' => (int) $r->id,
                'immobile_id' => (int) $r->immobile_id,
                'unita' => self::nomeDellUnita($r->immobile_nome, $r->interno),
                'importo' => MoneyHelper::fromCents($importo),
                'giorno' => CarbonImmutable::parse($giorno)->format('d/m/Y'),
                'quando' => $giorno < $dal ? 'prima' : 'dopo',
                'scelta' => $scelta?->scelta ?? SceltaSpesaSenzaPeriodo::GIORNI_DEL_PIANO,
                'anagrafica_id' => $scelta?->anagrafica_id === null ? null : (int) $scelta->anagrafica_id,
            ] + $riga;
        }

        return $esito;
    }

    /**
     * Scrive le scelte del piano: una per ogni riga con il menu delle sue fatture, quella data dall'amministratore o quella già proposta (sui giorni del
     * periodo), così il riparto dice sempre la regola usata. Nel registro delle modifiche il campo «A chi va» della scheda del piano, con com'era e com'è.
     *
     * Una riga di un altro condominio è un 404; una riga senza il menu, una scelta che non c'è o una persona che non è stata titolare dell'unità nel
     * tratto si rifiutano con la frase.
     *
     * @param  list<array{riga_fattura_id?: mixed, scelta?: mixed, anagrafica_id?: mixed}>  $dati
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function salva(PianoRate $piano, Esercizio $esercizio, array $dati, ?int $userId): void
    {
        // Decisione 1117: le scelte cambiano le quote del piano, e il piano di un anno terminato, approvato o bloccato non si cambia.
        if ($dati !== [] && ($rifiuto = $piano->fraseDelleQuoteFerme()) !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['scelte_spese' => $rifiuto]);
        }
        $date = [];
        foreach ($dati as $d) {
            $riga = (int) ($d['riga_fattura_id'] ?? 0);
            $diQuesto = DB::table('righe_fattura')->join('fatture_passive', 'fatture_passive.id', '=', 'righe_fattura.fattura_passiva_id')
                ->where('righe_fattura.id', $riga)->where('fatture_passive.condominio_id', $piano->condominio_id)->exists();
            abort_unless($diQuesto, 404);
            $date[$riga] = $d;
        }
        $gestione = $piano->gestione;
        $menu = [];
        if ($gestione !== null) {
            foreach ($this->perFatture($piano->fattureStraordinarie()->pluck('fatture_passive.id')->map(fn ($id) => (int) $id)->all(), $gestione, $esercizio) as $righe) {
                foreach ($righe as $r) {
                    $menu[$r['riga_fattura_id']] = $r;
                }
            }
        }
        $errori = [];
        foreach ($date as $riga => $d) {
            $voce = $menu[$riga] ?? null;
            $scelta = (string) ($d['scelta'] ?? '');
            if ($voce === null) {
                $errori["scelte_spese.{$riga}"] = 'Questa spesa non ha la scelta «A chi va»: la sua data è dentro il periodo del piano, o ha il periodo scritto sulla fattura.';
            } elseif (! in_array($scelta, SceltaSpesaSenzaPeriodo::SCELTE, true)) {
                $errori["scelte_spese.{$riga}"] = 'Scegli a chi va la spesa dell\'unità ' . $voce['unita'] . '.';
            } elseif ($scelta === SceltaSpesaSenzaPeriodo::PERSONA
                && ! in_array((int) ($d['anagrafica_id'] ?? 0), array_column($voce['persone'], 'id'), true)) {
                $errori["scelte_spese.{$riga}"] = 'Scegli chi paga la spesa dell\'unità ' . $voce['unita'] . ' fra chi ne è stato titolare dal ' . $voce['giorno'] . ' al periodo del piano.';
            }
        }
        if ($errori !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($errori);
        }
        if ($menu === []) {
            return;
        }

        $fotografia = fn (): array => SceltaSpesaSenzaPeriodo::whereIn('riga_fattura_id', array_keys($menu))->orderBy('riga_fattura_id')->get()
            ->mapWithKeys(fn (SceltaSpesaSenzaPeriodo $s) => [(int) $s->riga_fattura_id => self::inParole($s, $menu[(int) $s->riga_fattura_id] ?? null)])->all();
        \App\Services\RegistroModifiche\RegistroModifiche::campoDellaScheda($piano, 'a_chi_va', 'A chi va la spesa', $fotografia, function () use ($menu, $date, $piano, $userId) {
            foreach ($menu as $riga => $voce) {
                $d = $date[$riga] ?? null;
                $esistente = SceltaSpesaSenzaPeriodo::where('riga_fattura_id', $riga)->first();
                if ($d === null && $esistente !== null) {
                    continue;
                }
                $scelta = $d === null ? SceltaSpesaSenzaPeriodo::GIORNI_DEL_PIANO : (string) $d['scelta'];
                $valori = ['condominio_id' => (int) $piano->condominio_id, 'scelta' => $scelta,
                    'anagrafica_id' => $scelta === SceltaSpesaSenzaPeriodo::PERSONA ? (int) $d['anagrafica_id'] : null];
                $s = $esistente ?? new SceltaSpesaSenzaPeriodo(['riga_fattura_id' => $riga]);
                $s->fill($valori);
                if ($s->isDirty()) {
                    $s->fill(['piano_rate_id' => (int) $piano->id, 'user_id' => $userId]);
                    $s->save();
                }
            }
        });
    }

    /**
     * Le scelte delle righe di una fattura, lette prima che la modifica della fattura le riscriva (`FatturaPassivaService::aggiornaFattura` cancella le
     * righe e le crea di nuovo, e la scelta va via con la sua riga): per ognuna la chiave della riga (unità, voce, importo), i campi e le parole.
     *
     * @return list<array{chiave: string, campi: array<string, mixed>, dove: string, parole: string, piano_rate_id: ?int, passaggi: list<array<string, mixed>>}>
     */
    public static function scelteDellaFattura(int $fatturaId): array
    {
        $righe = DB::table('righe_fattura as rf')->join('scelte_spese_senza_periodo as s', 's.riga_fattura_id', '=', 'rf.id')
            ->join('fatture_passive as fp', 'fp.id', '=', 'rf.fattura_passiva_id')->leftJoin('immobili as i', 'i.id', '=', 'rf.immobile_id')
            ->where('rf.fattura_passiva_id', $fatturaId)->orderBy('rf.id')
            ->get(['rf.id as riga_id', 'rf.immobile_id', 'rf.conto_id', 'rf.conto_addebito_id', 'rf.importo_imponibile', 'rf.importo_iva', 'fp.data_documento', 'i.nome as immobile_nome',
                'i.interno', 's.condominio_id', 's.scelta', 's.anagrafica_id', 's.piano_rate_id', 's.user_id', 's.id as scelta_id']);
        $esito = [];
        foreach ($righe as $r) {
            $scelta = SceltaSpesaSenzaPeriodo::find((int) $r->scelta_id);
            $giorno = CarbonImmutable::parse(substr((string) $r->data_documento, 0, 10))->format('d/m/Y');
            $esito[] = [
                'chiave' => self::chiaveDellaRiga($r->immobile_id, $r->conto_id ?? $r->conto_addebito_id, (int) $r->importo_imponibile + (int) $r->importo_iva),
                'campi' => ['condominio_id' => (int) $r->condominio_id, 'scelta' => (string) $r->scelta,
                    'anagrafica_id' => $r->anagrafica_id === null ? null : (int) $r->anagrafica_id,
                    'piano_rate_id' => $r->piano_rate_id === null ? null : (int) $r->piano_rate_id, 'user_id' => $r->user_id === null ? null : (int) $r->user_id],
                'dove' => self::nomeDellUnita($r->immobile_nome, $r->interno) . ', fattura del ' . $giorno,
                'parole' => self::inParole($scelta, ['unita' => self::nomeDellUnita($r->immobile_nome, $r->interno), 'giorno' => $giorno]),
                'piano_rate_id' => $r->piano_rate_id === null ? null : (int) $r->piano_rate_id,
                // Le scelte dei passaggi su questa spesa (`SceltaSpesaNelPassaggio`): tornano con lei sulla riga nuova, e vanno via con lei.
                'passaggi' => \App\Models\Gestionale\SceltaSpesaNelPassaggio::where('riga_fattura_id', (int) $r->riga_id)->orderBy('id')->get()
                    ->map(fn ($p) => \Illuminate\Support\Arr::except($p->getAttributes(), ['id', 'riga_fattura_id', 'created_at', 'updated_at']))->all(),
            ];
        }

        return $esito;
    }

    /**
     * Dopo la modifica della fattura: ogni scelta letta prima (`scelteDellaFattura`) torna sulla riga nuova che combacia, cioè con la stessa unità, la
     * stessa voce e lo stesso importo (una riga nuova per una scelta, nell'ordine delle righe); la descrizione, le date e le altre righe non contano.
     * Quella che non trova la sua riga resta tolta, e la spesa torna sui giorni del piano: nel registro del suo piano il campo «A chi va la spesa» lo
     * dice, con com'era e com'è. Se tutte combaciano, nel registro niente. Se la fattura modificata ha il periodo di competenza, vale quello e la riga
     * non ha più il menu: nessuna scelta torna, e il registro lo dice. Lo stesso se la data della fattura ora cade dentro il periodo del piano della
     * scelta: lì il motore guarda il giorno della fattura (`CalcoloQuoteService::giornoDellaSpesaPersonale`).
     *
     * @param  list<array{chiave: string, campi: array<string, mixed>, dove: string, parole: string, piano_rate_id: ?int}>  $prima
     */
    public static function riportaDopoLaModifica(int $fatturaId, array $prima): void
    {
        if ($prima === []) {
            return;
        }
        $conPeriodo = DB::table('fatture_passive')->where('id', $fatturaId)->whereNotNull('competenza_dal')->whereNotNull('competenza_al')->exists();
        $libere = [];
        $nuove = $conPeriodo ? [] : DB::table('righe_fattura')->where('fattura_passiva_id', $fatturaId)->whereNotNull('immobile_id')->orderBy('id')
            ->get(['id', 'immobile_id', 'conto_id', 'conto_addebito_id', 'importo_imponibile', 'importo_iva']);
        foreach ($nuove as $r) {
            $libere[self::chiaveDellaRiga($r->immobile_id, $r->conto_id ?? $r->conto_addebito_id, (int) $r->importo_imponibile + (int) $r->importo_iva)][] = (int) $r->id;
        }
        $giorno = substr((string) DB::table('fatture_passive')->where('id', $fatturaId)->value('data_documento'), 0, 10);
        $perPiano = [];
        foreach ($prima as $i => $p) {
            $perPiano[$p['piano_rate_id'] ?? 0][$i] = $p;
        }
        foreach ($perPiano as $pianoId => $scelte) {
            $piano = $pianoId === 0 ? null : PianoRate::find($pianoId);
            $dentro = ! $conPeriodo && $piano !== null && self::dentroIlPeriodo($piano, $giorno);
            $tolta = match (true) {
                $conPeriodo => ': tolta con la modifica della fattura (ora ha il periodo di competenza), vale quel periodo',
                $dentro => ': tolta con la modifica della fattura (ora la data è dentro il periodo del piano), vale il giorno della fattura',
                default => ': tolta con la modifica della fattura (la riga è cambiata), di nuovo sui giorni del piano',
            };
            $esiti = [];
            $lavoro = function () use ($scelte, $dentro, &$libere, &$esiti) {
                foreach ($dentro ? [] : $scelte as $i => $p) {
                    $riga = isset($libere[$p['chiave']]) && $libere[$p['chiave']] !== [] ? array_shift($libere[$p['chiave']]) : null;
                    $esiti[$i] = $riga !== null;
                    if ($riga !== null) {
                        (new SceltaSpesaSenzaPeriodo(['riga_fattura_id' => $riga] + $p['campi']))->save();
                        foreach ($p['passaggi'] ?? [] as $passaggio) {
                            \App\Models\Gestionale\SceltaSpesaNelPassaggio::create(['riga_fattura_id' => $riga] + $passaggio);
                        }
                    }
                }
            };
            if ($piano === null) {
                $lavoro();

                continue;
            }
            // Le parole di prima e di dopo, per scelta: uguali se la scelta è tornata sulla sua riga, «tolta» se no.
            $letta = false;
            $fotografia = function () use ($scelte, &$esiti, &$letta, $tolta): array {
                $foto = [];
                foreach ($scelte as $i => $p) {
                    $foto[$i] = ! $letta || ($esiti[$i] ?? false) ? $p['parole'] : $p['dove'] . $tolta;
                }
                $letta = true;

                return $foto;
            };
            \App\Services\RegistroModifiche\RegistroModifiche::campoDellaScheda($piano, 'a_chi_va', 'A chi va la spesa', $fotografia, $lavoro);
        }
    }

    /** Il giorno cade dentro il periodo del piano (la base di «Ricalcola»)? Dentro, il menu «A chi va» non c'è. */
    private static function dentroIlPeriodo(PianoRate $piano, string $giorno): bool
    {
        $base = app(CompetenzaDelPiano::class)->perPiano($piano, Esercizio::find($piano->esercizio_id))?->periodi;

        return $base !== null && $giorno !== '' && $giorno >= $base->dal()->format('Y-m-d') && $giorno <= $base->al()->format('Y-m-d');
    }

    /** La chiave con cui una riga nuova della fattura modificata combacia con quella di prima: unità, voce, importo lordo in centesimi. */
    private static function chiaveDellaRiga(mixed $immobileId, mixed $voce, int $lordo): string
    {
        return (int) $immobileId . '|' . ($voce === null ? '' : (int) $voce) . '|' . $lordo;
    }

    /** «Doc. 12/2025, Interno 5: a chi era titolare il 15/11/2025». */
    private static function inParole(SceltaSpesaSenzaPeriodo $s, ?array $voce): string
    {
        $dove = $voce === null ? 'riga ' . $s->riga_fattura_id : $voce['unita'] . ', fattura del ' . $voce['giorno'];
        $come = match ($s->scelta) {
            SceltaSpesaSenzaPeriodo::GIORNO_DELLA_FATTURA => 'a chi era titolare il giorno della fattura',
            SceltaSpesaSenzaPeriodo::PERSONA => 'a ' . (string) DB::table('anagrafiche')->where('id', $s->anagrafica_id)->value('nome'),
            default => 'sui giorni del piano',
        };

        return $dove . ': ' . $come;
    }

    /**
     * Le tre strade di una riga, o null se le prime due danno le stesse cifre (nessun passaggio di mezzo: il menu non serve).
     *
     * @return array<string, mixed>|null
     */
    private function riga(Gestione $gestione, EsitoCompetenza $base, int $immobileId, int $importo, string $giorno, mixed $voce): ?array
    {
        $voce = $voce === null ? null : (int) $voce;
        $giorniDelPiano = $this->divisione($gestione, $immobileId, $importo, $base, $voce);
        $delGiorno = $this->divisione($gestione, $immobileId, $importo, (new RisolutoreCompetenza())->perFattura($giorno, $giorno, $base), $voce);
        $chi = fn (array $d) => array_column($d, 'importo', 'anagrafica_id');
        if ($chi($giorniDelPiano) == $chi($delGiorno)) {
            return null;
        }
        $titolari = self::titolariNelTratto($immobileId, $giorno, $base->periodi);
        $persone = [];
        foreach ($titolari as $t) {
            $persone[] = ['id' => $t['anagrafica_id'], 'nome' => $t['nome'], 'dal' => $t['dal'], 'al' => $t['al'],
                'importo' => MoneyHelper::fromCents($importo)];
        }

        return [
            'passaggio' => self::frasePassaggio($titolari),
            'divisioni' => [
                SceltaSpesaSenzaPeriodo::GIORNI_DEL_PIANO => array_map(fn ($d) => $d + ['perche' => $this->percheGiorni($d, $base->periodi)], $giorniDelPiano),
                SceltaSpesaSenzaPeriodo::GIORNO_DELLA_FATTURA => array_map(fn ($d) => $d + ['perche' => 'Titolare il ' . CarbonImmutable::parse($giorno)->format('d/m/Y')], $delGiorno),
            ],
            'persone' => $persone,
        ];
    }

    /**
     * Le cifre per persona di una strada, dal motore: `anagrafica_id`, `nome`, `importo` in euro, i giorni e il primo e l'ultimo giorno della persona.
     *
     * @return list<array{anagrafica_id: int, nome: string, importo: float, giorni: ?int, dal: ?string, al: ?string}>
     */
    private function divisione(Gestione $gestione, int $immobileId, int $importo, EsitoCompetenza $competenza, ?int $voce): array
    {
        $anteprima = (new CalcoloQuoteService())->anteprimaDellaSpesaDiUnUnita($gestione, $immobileId, $importo, $competenza, $voce);
        $perPersona = [];
        foreach ($anteprima['righe'] as $r) {
            $aid = (int) $r['anagrafica_id'];
            $p = $perPersona[$aid] ?? ['anagrafica_id' => $aid, 'importo' => 0, 'giorni' => null, 'dal' => null, 'al' => null];
            $p['importo'] += (int) $r['importo'];
            if (($r['giorni_titolarita'] ?? null) !== null) {
                $p['giorni'] = ($p['giorni'] ?? 0) + (int) $r['giorni_titolarita'];
            }
            foreach (['dal' => 'titolarita_dal', 'al' => 'titolarita_al'] as $k => $col) {
                $v = $r[$col] ?? null;
                if ($v !== null && ($p[$k] === null || ($k === 'dal' ? $v < $p[$k] : $v > $p[$k]))) {
                    $p[$k] = $v;
                }
            }
            $perPersona[$aid] = $p;
        }
        $nomi = DB::table('anagrafiche')->whereIn('id', array_keys($perPersona) ?: [0])->pluck('nome', 'id')->all();
        $esito = [];
        foreach ($perPersona as $aid => $p) {
            $esito[] = ['anagrafica_id' => $aid, 'nome' => (string) ($nomi[$aid] ?? ''), 'importo' => MoneyHelper::fromCents($p['importo']), 'cents' => $p['importo'],
                'giorni' => $p['giorni'], 'dal' => $p['dal'], 'al' => $p['al']];
        }
        usort($esito, fn ($a, $b) => [$a['dal'] ?? '', $a['nome']] <=> [$b['dal'] ?? '', $b['nome']]);
        if ($anteprima['scoperto'] > 0) {
            $esito[] = ['anagrafica_id' => 0, 'nome' => 'Nessun titolare', 'importo' => MoneyHelper::fromCents($anteprima['scoperto']), 'cents' => $anteprima['scoperto'],
                'giorni' => null, 'dal' => null, 'al' => null];
        }

        return array_map(fn ($e) => array_diff_key($e, ['cents' => true]), $esito);
    }

    /** «59 giorni su 365, dal 01/01 al 28/02/2026». */
    private function percheGiorni(array $d, InsiemePeriodi $periodo): string
    {
        if ($d['giorni'] === null || $d['dal'] === null || $d['al'] === null) {
            return '';
        }
        $dal = CarbonImmutable::parse(max($d['dal'], $periodo->dal()->toDateString()));
        $al = CarbonImmutable::parse(min($d['al'], $periodo->al()->toDateString()));

        return sprintf('%d giorni su %d, dal %s al %s', $d['giorni'], $periodo->giorni(), $dal->format('d/m'), $al->format('d/m/Y'));
    }

    /**
     * Chi è stato titolare di diritto reale dell'unità fra il giorno della fattura e il periodo del piano, nell'ordine in cui lo è diventato:
     * `anagrafica_id`, `nome`, `dal`, `al` (dentro quel tratto).
     *
     * @return list<array{anagrafica_id: int, nome: string, dal: string, al: string}>
     */
    public static function titolariNelTratto(int $immobileId, string $giorno, InsiemePeriodi $periodo): array
    {
        [$da, $a] = self::tratto($giorno, $periodo);
        $righe = self::righeDiDirittoReale($immobileId, $da, $a)->get(['anagrafica_immobile.anagrafica_id', 'anagrafica_immobile.data_inizio',
            'anagrafica_immobile.data_fine', 'anagrafiche.nome']);
        $persone = [];
        foreach ($righe as $r) {
            $dal = max($da, $r->data_inizio === null ? $da : substr((string) $r->data_inizio, 0, 10));
            $al = min($a, $r->data_fine === null ? $a : substr((string) $r->data_fine, 0, 10));
            $aid = (int) $r->anagrafica_id;
            $p = $persone[$aid] ?? ['anagrafica_id' => $aid, 'nome' => (string) $r->nome, 'dal' => $dal, 'al' => $al];
            $p['dal'] = min($p['dal'], $dal);
            $p['al'] = max($p['al'], $al);
            $persone[$aid] = $p;
        }
        $persone = array_values($persone);
        usort($persone, fn ($x, $y) => [$x['dal'], $x['nome']] <=> [$y['dal'], $y['nome']]);

        return $persone;
    }

    /**
     * Il tratto in cui la persona è stata titolare di diritto reale dell'unità fra il giorno della fattura e il periodo del piano (dal primo all'ultimo
     * giorno), o null se non lo è stata: la spesa che l'amministratore le dà si divide su quei giorni, con lei sola.
     */
    public static function trattoDellaPersona(int $immobileId, int $anagraficaId, string $giorno, InsiemePeriodi $periodo): ?PeriodoCompetenza
    {
        foreach (self::titolariNelTratto($immobileId, $giorno, $periodo) as $t) {
            if ($t['anagrafica_id'] === $anagraficaId) {
                return new PeriodoCompetenza($t['dal'], $t['al']);
            }
        }

        return null;
    }

    /**
     * La frase che ferma «Ricalcola» quando la persona indicata non è più titolare dell'unità nel tratto (un passaggio annullato). La scelta si fa solo
     * nel carrello, alla creazione: sul piano già creato non c'è un menu, e la via è eliminarlo in bozza e ricrearlo.
     */
    public static function fraseNonPiuTitolare(object $fattura, int $immobileId, ?int $anagraficaId): string
    {
        $unita = DB::table('immobili')->where('id', $immobileId)->first(['nome', 'interno']);
        $nome = $anagraficaId === null ? '' : (string) DB::table('anagrafiche')->where('id', $anagraficaId)->value('nome');

        return sprintf('Impossibile calcolare: la spesa dell\'unità %s della fattura n. %s del %s è data a %s, che fra quella data e il periodo del piano non '
            . 'risulta più titolare dell\'unità. Per scegliere di nuovo a chi va, elimina il piano in bozza e ricrealo dal carrello (se ha rate emesse, '
            . 'prima annulla le emissioni).',
            self::nomeDellUnita($unita?->nome, $unita?->interno), $fattura->numero_documento ?? 'S/N',
            CarbonImmutable::parse(substr((string) ($fattura->data_documento instanceof \DateTimeInterface ? $fattura->data_documento->format('Y-m-d') : $fattura->data_documento), 0, 10))->format('d/m/Y'),
            $nome !== '' ? $nome : 'una persona');
    }

    /** «l'unità è passata da Rossi a Bianchi il 01/03/2026», dai titolari del tratto. */
    private static function frasePassaggio(array $titolari): string
    {
        $passi = [];
        for ($i = 1; $i < count($titolari); $i++) {
            $passi[] = sprintf('da %s a %s il %s', $titolari[$i - 1]['nome'], $titolari[$i]['nome'], CarbonImmutable::parse($titolari[$i]['dal'])->format('d/m/Y'));
        }

        return $passi === [] ? '' : 'l\'unità è passata ' . implode(', poi ', $passi);
    }

    /** Il tratto fra il giorno della fattura e il periodo del piano: `[dal, al]`. @return array{0: string, 1: string} */
    private static function tratto(string $giorno, InsiemePeriodi $periodo): array
    {
        return [min($giorno, $periodo->dal()->toDateString()), max($giorno, $periodo->al()->toDateString())];
    }

    private static function righeDiDirittoReale(int $immobileId, string $da, string $a): \Illuminate\Database\Query\Builder
    {
        return DB::table('anagrafica_immobile')->join('anagrafiche', 'anagrafiche.id', '=', 'anagrafica_immobile.anagrafica_id')
            ->where('anagrafica_immobile.immobile_id', $immobileId)->where('anagrafica_immobile.attivo', true)
            ->whereIn('anagrafica_immobile.tipologia', array_map(fn (RuoloAnagraficaImmobile $r) => $r->value, RuoloAnagraficaImmobile::titolariDiDirittoReale()))
            ->where(fn ($q) => $q->whereNull('anagrafica_immobile.data_inizio')->orWhereRaw('DATE(anagrafica_immobile.data_inizio) <= ?', [$a]))
            ->where(fn ($q) => $q->whereNull('anagrafica_immobile.data_fine')->orWhereRaw('DATE(anagrafica_immobile.data_fine) >= ?', [$da]))
            ->orderBy('anagrafica_immobile.data_inizio')->orderBy('anagrafica_immobile.id');
    }

    private static function nomeDellUnita(?string $nome, ?string $interno): string
    {
        $nome = trim((string) $nome);

        return $nome !== '' ? $nome : ('Interno ' . trim((string) $interno));
    }
}
