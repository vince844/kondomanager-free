<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Actions\Gestionale\Movimenti\StornoIncassoRateAction;
use App\Enums\StatoPianoRate;
use App\Helpers\MoneyHelper;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\ScritturaContabile;
use App\Services\Gestionale\Esercizi\EsercizioDellaData;
use App\Services\Subentro\FrasiObbligati;
use Illuminate\Support\Facades\DB;

/**
 * L'acconto di una persona (decisione 1311, Coda 1042): il versamento di chi non ha ancora una rata nella gestione. Sul giornale sta su «Anticipi da
 * condomini» (2101, ruolo `anticipi_condomini`) con la persona e la gestione della scrittura: AVERE quando entra, DARE quando lo scalo lo porta su una rata
 * o quando lo storno lo toglie. Nessuna colonna in più: l'acconto si riconosce da quel conto con la persona.
 *
 * Il saldo è sempre AVERE meno DARE su quel conto, per persona e per gestione, in centesimi: positivo vuol dire che il condominio deve alla persona quel
 * denaro, da scalare dalle sue rate. Lo storno di un incasso scrive la rettifica con i versi invertiti, quindi toglie anche l'acconto senza altro lavoro.
 *
 * È la lettura che usano tutti i punti che mostrano un acconto: l'elenco degli incassi, l'estratto conto, la dashboard, i saldi iniziali, la ricevuta, i
 * solleciti e la finestra dell'emissione.
 */
final class AccontiDellePersone
{
    public const RUOLO = 'anticipi_condomini';

    /**
     * Le frasi del conto di sistema che manca (Coda 1088), nella forma del «Fondo Passate Gestioni» (`ContoPassateGestioniMancanteException::MESSAGGIO`): il
     * conto, il codice, che cosa non si può fare senza e chi lo ripristina. `CondominioService::ensureDefaultConti` esce se trova già «Crediti verso
     * Condomini», quindi un «Anticipi» che manca non si ricrea da solo; il «Crediti» invece lo ricrea all'apertura di ogni pagina del gestionale
     * (`EnsureCondominioHasPianoConti`), e se l'azione non lo trova lo stesso la ricreazione non è riuscita.
     */
    public const FRASE_SENZA_ANTICIPI = 'Manca il conto di sistema «Anticipi da Condomini» (2101): senza, l\'acconto non ha il conto da cui uscire. Dalle pagine del '
        . 'programma non si ricrea: va ripristinato da chi gestisce l\'installazione.';

    public const FRASE_SENZA_CREDITI = 'Manca il conto di sistema «Crediti verso Condomini» (1101): senza, la rata non ha il conto da cui prendere il credito. Il '
        . 'programma lo ricrea quando si apre una pagina del gestionale, e qui non c\'è riuscito: va ripristinato da chi gestisce l\'installazione.';

    /** @var array<string, true> le letture di {@see gestioniConQuote()} tenute nel contenitore, per {@see dimentica()} */
    private static array $chiaviLette = [];

    /** La registrazione è un acconto per l'esercizio dopo, o la rettifica di uno (tappa 7, decisione 1352 (2)). */
    private const PER_L_ESERCIZIO_DOPO = '(sc.acconto_anno_dopo = 1 OR pad.acconto_anno_dopo = 1)';

    /**
     * Gli acconti che lo scalo può proporre alle rate di un piano dell'esercizio dato: quelli di sempre per intero, e quelli «per l'esercizio dopo» solo se
     * l'esercizio del piano viene dopo quello in cui sono stati registrati (decisione 1352 (2)): l'emissione di una rata del 2026 non vede l'acconto che
     * Rossi ha versato nel 2026 per il 2027, la prima rata del 2027 sì. Stessa forma di {@see saldi()}.
     *
     * Il segno sta sulla registrazione e gli scali no: se un acconto per l'esercizio dopo è già stato scalato e si emette una rata di un esercizio
     * precedente, la parte «non ancora utile» si toglie per intero dal saldo e quel che resta degli acconti di sempre può non comparire (caso limite).
     *
     * @return array<int, array<int, array{saldo:int, data:?string, quanti:int, immobile_id:?int}>>
     */
    public function saldiPerLEmissione(int $condominioId, int $esercizioId, ?int $gestioneId = null): array
    {
        $saldi = $this->saldi($condominioId, null, $gestioneId);
        if ($saldi === []) {
            return [];
        }
        $inizio = $esercizioId > 0 ? DB::table('esercizi')->where('id', $esercizioId)->value('data_inizio') : null;
        // Senza l'esercizio del piano (un piano senza `esercizio_id`) non si sa se viene dopo: gli acconti per l'esercizio dopo restano fuori, tutti.
        $nonUtili = $this->righeDelConto($condominioId, array_keys($saldi), $gestioneId)
            ->whereRaw(self::PER_L_ESERCIZIO_DOPO)
            ->join('esercizi as ex', 'ex.id', '=', DB::raw('COALESCE(pad.esercizio_id, sc.esercizio_id)'))
            ->when($inizio !== null, fn ($q) => $q->where('ex.data_fine', '>=', $inizio))
            ->groupBy('rs.anagrafica_id', 'sc.gestione_id')
            ->select('rs.anagrafica_id', 'sc.gestione_id')
            ->selectRaw("SUM(CASE WHEN rs.tipo_riga = 'avere' THEN rs.importo ELSE -rs.importo END) as netto")
            ->get();
        foreach ($nonUtili as $r) {
            $x = (int) $r->anagrafica_id;
            $g = (int) $r->gestione_id;
            if (! isset($saldi[$x][$g]) || (int) $r->netto <= 0) {
                continue;
            }
            $saldi[$x][$g]['saldo'] -= (int) $r->netto;
            if ($saldi[$x][$g]['saldo'] <= 0) {
                unset($saldi[$x][$g]);
                if ($saldi[$x] === []) {
                    unset($saldi[$x]);
                }
            }
        }

        return $saldi;
    }

    /** Il saldo che lo scalo può usare per le rate di un piano dell'esercizio dato ({@see saldiPerLEmissione()}), in centesimi. */
    public function saldoUtilePerLEmissione(int $condominioId, int $anagraficaId, int $gestioneId, int $esercizioId): int
    {
        return (int) ($this->saldiPerLEmissione($condominioId, $esercizioId, $gestioneId)[$anagraficaId][$gestioneId]['saldo'] ?? 0);
    }

    /**
     * La parte «per l'esercizio dopo» di ciò che ogni persona ha ancora in acconto, per gestione: il netto delle registrazioni col segno (versamenti meno
     * storni), tenuto al saldo in piedi dell'acconto. Per la stampa del riporto e per dire «Acconto per il 2027». `esercizio_id` è quello in cui è stato
     * registrato l'ultimo versamento col segno.
     *
     * @param  list<int>|null  $anagrafiche
     * @return array<int, array<int, array{saldo:int, esercizio_id:int}>>  persona => gestione => lettura
     */
    public function perLEsercizioDopo(int $condominioId, ?array $anagrafiche = null, ?int $gestioneId = null, ?int $registrataNellEsercizio = null): array
    {
        $saldi = $this->saldi($condominioId, $anagrafiche, $gestioneId);
        if ($saldi === []) {
            return [];
        }
        $righe = $this->righeDelConto($condominioId, array_keys($saldi), $gestioneId)
            ->whereRaw(self::PER_L_ESERCIZIO_DOPO)
            // Per la stampa del riporto di un esercizio contano solo i versamenti registrati in quell'esercizio: un acconto di un anno prima, mai scalato, è
            // credito normale e non «per l'esercizio dopo» di questo (scettico della tappa 7).
            ->when($registrataNellEsercizio !== null, fn ($q) => $q->whereRaw('COALESCE(pad.esercizio_id, sc.esercizio_id) = ?', [$registrataNellEsercizio]))
            ->groupBy('rs.anagrafica_id', 'sc.gestione_id')
            ->select('rs.anagrafica_id', 'sc.gestione_id')
            ->selectRaw("SUM(CASE WHEN rs.tipo_riga = 'avere' THEN rs.importo ELSE -rs.importo END) as netto")
            ->selectRaw("MAX(CASE WHEN rs.tipo_riga = 'avere' THEN COALESCE(pad.esercizio_id, sc.esercizio_id) END) as esercizio_id")
            ->get();

        $esito = [];
        foreach ($righe as $r) {
            $tenuto = min((int) $r->netto, (int) ($saldi[(int) $r->anagrafica_id][(int) $r->gestione_id]['saldo'] ?? 0));
            if ($tenuto > 0) {
                $esito[(int) $r->anagrafica_id][(int) $r->gestione_id] = ['saldo' => $tenuto, 'esercizio_id' => (int) $r->esercizio_id];
            }
        }

        return $esito;
    }

    /**
     * Le rate dell'esercizio che la persona ha ancora da pagare nelle gestioni date, per la pagina dell'acconto per l'esercizio dopo: «Mario Rossi ha ancora 9
     * rate del 2026 da pagare, € 1.238,99». Una rata conta una volta anche con più unità; la cifra è quanto resta delle quote (`importo − importo_pagato`),
     * in centesimi. Solo i piani approvati di quell'esercizio, le quote non portate nel nuovo da una chiusura.
     *
     * @param  list<int>  $gestioni
     * @return array<int, array<int, array{rate:int, centesimi:int}>>  persona => gestione => lettura
     */
    public function rateDaPagareDellEsercizio(int $condominioId, int $esercizioId, array $gestioni): array
    {
        if ($gestioni === []) {
            return [];
        }
        $righe = DB::table('rate_quote as q')
            ->join('rate', 'rate.id', '=', 'q.rata_id')
            ->join('piani_rate as p', 'p.id', '=', 'rate.piano_rate_id')
            ->where('p.condominio_id', $condominioId)->where('p.stato', StatoPianoRate::APPROVATO->value)
            ->where('p.esercizio_id', $esercizioId)->whereIn('p.gestione_id', $gestioni)
            ->whereNotNull('q.anagrafica_id')->whereNull('q.chiusura_id')
            ->whereRaw('q.importo - q.importo_pagato > 0')
            ->groupBy('q.anagrafica_id', 'p.gestione_id')
            ->select('q.anagrafica_id', 'p.gestione_id')
            ->selectRaw('COUNT(DISTINCT q.rata_id) as rate, SUM(q.importo - q.importo_pagato) as centesimi')
            ->get();

        $esito = [];
        foreach ($righe as $r) {
            $esito[(int) $r->anagrafica_id][(int) $r->gestione_id] = ['rate' => (int) $r->rate, 'centesimi' => (int) $r->centesimi];
        }

        return $esito;
    }

    /**
     * Il saldo dell'acconto di ogni persona, per gestione: solo quelli ancora da scalare (saldo positivo).
     *
     * `data` è il giorno del versamento più vecchio ancora in piedi (non stornato) e `quanti` quanti sono: con più versamenti la frase dice «dal …».
     * Con la Coda 1078 un versamento è anche l'acconto arrivato da uno spostamento o dalla chiusura dell'esercizio: `origine` dice quale
     * (`versamento`, `spostamento`, `chiusura`), `da` la gestione da cui è stato spostato, `anno_chiusura` l'anno della chiusura. `utile` è la parte che si può spostare
     * (`saldo − anno_dopo`), `senza_quote` se la persona non ha quote nella gestione ({@see gestioniConQuote()}).
     *
     * @param  list<int>|null  $anagrafiche
     * @return array<int, array<int, array{saldo:int, data:?string, quanti:int, immobile_id:?int, anno_dopo:int, utile:int, origine:string, da:?string, anno_chiusura:?string, senza_quote:bool}>>  persona => gestione => lettura
     */
    public function saldi(int $condominioId, ?array $anagrafiche = null, ?int $gestioneId = null): array
    {
        $righe = $this->righeDelConto($condominioId, $anagrafiche, $gestioneId)
            ->groupBy('rs.anagrafica_id', 'sc.gestione_id')
            ->select('rs.anagrafica_id', 'sc.gestione_id')
            ->selectRaw("SUM(CASE WHEN rs.tipo_riga = 'avere' THEN rs.importo ELSE -rs.importo END) as saldo")
            ->selectRaw("MAX(CASE WHEN rs.tipo_riga = 'avere' THEN rs.immobile_id END) as immobile_id")
            // La parte versata «per l'esercizio dopo» (decisione 1352 (2)), per dirlo dove si legge l'acconto.
            ->selectRaw("SUM(CASE WHEN " . self::PER_L_ESERCIZIO_DOPO . " THEN (CASE WHEN rs.tipo_riga = 'avere' THEN rs.importo ELSE -rs.importo END) ELSE 0 END) as anno_dopo")
            ->get();

        $esito = [];
        foreach ($righe as $r) {
            if ((int) $r->saldo <= 0) {
                continue;
            }
            $annoDopo = max(0, min((int) $r->anno_dopo, (int) $r->saldo));
            $esito[(int) $r->anagrafica_id][(int) $r->gestione_id] = ['saldo' => (int) $r->saldo, 'data' => null, 'quanti' => 0, 'immobile_id' => $r->immobile_id === null ? null : (int) $r->immobile_id,
                'anno_dopo' => $annoDopo, 'utile' => (int) $r->saldo - $annoDopo, 'origine' => 'versamento', 'da' => null, 'anno_chiusura' => null, 'senza_quote' => false];
        }
        if ($esito === []) {
            return [];
        }

        // I versamenti ancora in piedi, senza il loro storno: le scritture di incasso con una riga AVERE sul conto, e (Coda 1078) l'acconto che arriva da
        // uno spostamento (la scrittura S_in, figlia di S_out) o dalla chiusura dell'esercizio («Resta un acconto», la scrittura S2).
        $versamenti = $this->righeDelConto($condominioId, array_keys($esito), $gestioneId)
            ->where('rs.tipo_riga', 'avere')->whereIn('sc.tipo_movimento', ['incasso_rata', 'spostamento_acconto', 'chiusura'])
            ->select('rs.anagrafica_id', 'sc.gestione_id', 'sc.id', 'sc.data_competenza', 'sc.tipo_movimento', 'sc.scrittura_padre_id', 'sc.chiusura_id')
            ->orderBy('sc.data_competenza')->orderBy('sc.id')->get();
        $stornati = StornoIncassoRateAction::stornateFra($versamenti->pluck('id'));
        $primi = [];
        foreach ($versamenti as $v) {
            if (isset($stornati[(int) $v->id]) || ! isset($esito[(int) $v->anagrafica_id][(int) $v->gestione_id])) {
                continue;
            }
            $x = &$esito[(int) $v->anagrafica_id][(int) $v->gestione_id];
            if ($x['data'] === null) {
                // Il versamento più vecchio ancora in piedi dice da dove viene l'acconto: la frase lo racconta.
                $x['origine'] = match ($v->tipo_movimento) {
                    'spostamento_acconto' => 'spostamento',
                    'chiusura' => 'chiusura',
                    default => 'versamento',
                };
                $primi[(int) $v->anagrafica_id . '|' . (int) $v->gestione_id] = $v;
            }
            $x['data'] ??= substr((string) $v->data_competenza, 0, 10);
            $x['quanti']++;
            unset($x);
        }

        // Da dove viene l'acconto spostato (la gestione di S_out) e di quale anno è la chiusura che l'ha portato: il nome e l'anno per la frase.
        $padri = collect($primi)->filter(fn ($v) => $v->tipo_movimento === 'spostamento_acconto' && $v->scrittura_padre_id !== null)->pluck('scrittura_padre_id')->unique()->values()->all();
        $dove = $padri === [] ? collect() : DB::table('scritture_contabili as p')->join('gestioni as g', 'g.id', '=', 'p.gestione_id')->whereIn('p.id', $padri)->pluck('g.nome', 'p.id');
        $chiusure = collect($primi)->filter(fn ($v) => $v->tipo_movimento === 'chiusura' && $v->chiusura_id !== null)->pluck('chiusura_id')->unique()->values()->all();
        $anni = $chiusure === [] ? collect() : DB::table('chiusure_degli_esercizi as ch')->join('esercizi as e', 'e.id', '=', 'ch.esercizio_id')->whereIn('ch.id', $chiusure)
            ->get(['ch.id', 'e.data_inizio', 'e.data_fine'])->mapWithKeys(fn ($r) => [(int) $r->id => $this->annoDi($r->data_inizio, $r->data_fine)]);
        foreach ($primi as $chiave => $v) {
            [$persona, $gestione] = array_map('intval', explode('|', $chiave));
            $esito[$persona][$gestione]['da'] = $v->scrittura_padre_id === null ? null : ($dove[(int) $v->scrittura_padre_id] ?? null);
            $esito[$persona][$gestione]['anno_chiusura'] = $v->chiusura_id === null ? null : ($anni[(int) $v->chiusura_id] ?? null);
        }

        // «Senza quote» (Coda 1078): la persona non ha quote né millesimi nella gestione dell'acconto, quindi nessuna rata lo scalerà mai.
        $conQuote = $this->gestioniConQuote($condominioId, array_keys($esito));
        foreach ($esito as $persona => &$perGestione) {
            foreach ($perGestione as $gestione => &$l) {
                $l['senza_quote'] = ! in_array((int) $gestione, $conQuote[(int) $persona] ?? [], true);
            }
            unset($l);
        }
        unset($perGestione);

        return $esito;
    }

    /**
     * Gli acconti ancora da scalare di una persona, uno per gestione, con le parole per la pagina: la scheda del credito dell'estratto conto, la
     * dashboard, i saldi iniziali. Dal più vecchio.
     *
     * @return list<array{gestione_id:int, gestione:string, saldo:int, saldo_formattato:string, data:?string, data_formattata:?string, quanti:int, anno_dopo:int, utile:int, origine:string, senza_quote:bool, frase:string}>
     */
    public function dellaPersona(int $condominioId, int $anagraficaId): array
    {
        return $this->conLeParole($condominioId, $this->saldi($condominioId, [$anagraficaId])[$anagraficaId] ?? []);
    }

    /**
     * Le righe con le parole, a partire da `gestione => lettura`.
     *
     * @param  array<int, array{saldo:int, data:?string, quanti:int}>  $perGestione
     * @return list<array{gestione_id:int, gestione:string, saldo:int, saldo_formattato:string, data:?string, data_formattata:?string, quanti:int, anno_dopo:int, utile:int, origine:string, senza_quote:bool, frase:string}>
     */
    public function conLeParole(int $condominioId, array $perGestione): array
    {
        if ($perGestione === []) {
            return [];
        }
        $nomi = DB::table('gestioni')->where('condominio_id', $condominioId)->whereIn('id', array_keys($perGestione))->pluck('nome', 'id');
        $righe = [];
        foreach ($perGestione as $gestioneId => $l) {
            $nome = (string) ($nomi[$gestioneId] ?? '');
            $data = $l['data'] === null ? null : \Carbon\CarbonImmutable::parse($l['data'])->format('d/m/Y');
            $annoDopo = (int) ($l['anno_dopo'] ?? 0);
            $righe[] = ['gestione_id' => (int) $gestioneId, 'gestione' => $nome, 'saldo' => $l['saldo'], 'saldo_formattato' => MoneyHelper::format($l['saldo']),
                'data' => $l['data'], 'data_formattata' => $data, 'quanti' => $l['quanti'], 'anno_dopo' => $annoDopo,
                'utile' => (int) ($l['utile'] ?? $l['saldo'] - $annoDopo), 'origine' => (string) ($l['origine'] ?? 'versamento'), 'senza_quote' => (bool) ($l['senza_quote'] ?? false),
                'frase' => self::frase($l['saldo'], $data, $l['quanti'], $nome, $annoDopo, (string) ($l['origine'] ?? 'versamento'), $l['da'] ?? null, $l['anno_chiusura'] ?? null,
                    (bool) ($l['senza_quote'] ?? false))];
        }
        usort($righe, fn ($a, $b) => [$a['data'] ?? '9999', $a['gestione_id']] <=> [$b['data'] ?? '9999', $b['gestione_id']]);

        return $righe;
    }

    /**
     * La frase dell'acconto, la stessa dove si legge: «Acconto € 200,00, versato il 20/04/2027: da scalare dalla prima rata della Gestione ordinaria 2027».
     * Con più versamenti ancora in piedi, «versato dal» il più vecchio. Un acconto spostato da un'altra gestione dice da dove («Acconto € 150,00, spostato
     * dalla Facciata 2025 il 12/12/2026»), uno portato dalla chiusura dell'esercizio ne dice l'anno («Acconto € 150,00, portato con la chiusura del 2025»).
     * Dove la persona non ha quote (Coda 1078) nessuna rata lo scala: la frase si ferma alla data («Acconto € 150,00, versato il 10/06/2025»), e il
     * «Senza quote …: spostalo o rimborsalo» sopra dice che cosa farne.
     */
    public static function frase(int $saldo, ?string $dataFormattata, int $quanti, string $gestione, int $annoDopo = 0, string $origine = 'versamento', ?string $da = null, ?string $annoChiusura = null, bool $senzaQuote = false): string
    {
        if ($origine === 'spostamento' && $annoDopo < $saldo) {
            $da = trim((string) $da);
            $quando = $dataFormattata === null ? '' : ($quanti > 1 ? ' dal ' : ' il ') . $dataFormattata;

            return 'Acconto ' . MoneyHelper::format($saldo) . ', spostato ' . ($da === '' ? 'da un\'altra gestione' : 'dalla ' . \App\Services\Subentro\FrasiObbligati::gestione($da)) . $quando;
        }
        if ($origine === 'chiusura' && $annoDopo < $saldo) {
            return 'Acconto ' . MoneyHelper::format($saldo) . ', portato con la chiusura' . ($annoChiusura === null ? '' : ' del ' . $annoChiusura);
        }
        $versato = $dataFormattata === null ? '' : ($quanti > 1 ? ", versato dal {$dataFormattata}" : ", versato il {$dataFormattata}");
        if ($senzaQuote && $annoDopo === 0) {
            return 'Acconto ' . MoneyHelper::format($saldo) . $versato;
        }
        // Versato per le rate dell'esercizio dopo (1352 (2)): non si scala dalle rate dell'esercizio in cui è stato versato.
        if ($annoDopo > 0 && $annoDopo >= $saldo) {
            return 'Acconto ' . MoneyHelper::format($saldo) . $versato . ', per le rate dell\'esercizio dopo: da scalare dalla prima rata di quell\'esercizio della ' . FrasiObbligati::gestione($gestione);
        }

        return 'Acconto ' . MoneyHelper::format($saldo) . $versato . ': da scalare dalla prima rata della ' . FrasiObbligati::gestione($gestione);
    }

    /** Il saldo dell'acconto di una persona in una gestione (o in tutte, senza la gestione), in centesimi: zero se non ne ha. */
    public function saldoDi(int $condominioId, int $anagraficaId, ?int $gestioneId = null): int
    {
        return (int) collect($this->saldi($condominioId, [$anagraficaId], $gestioneId)[$anagraficaId] ?? [])->sum('saldo');
    }

    /** Il netto del conto degli anticipi di una persona in una gestione, con il segno: AVERE meno DARE. Negativo vuol dire che sono stati scalati più dei versati. */
    public function nettoDi(int $condominioId, int $anagraficaId, int $gestioneId): int
    {
        return (int) $this->righeDelConto($condominioId, [$anagraficaId], $gestioneId)
            ->selectRaw("COALESCE(SUM(CASE WHEN rs.tipo_riga = 'avere' THEN rs.importo ELSE -rs.importo END), 0) as netto")->value('netto');
    }

    /**
     * Se la persona ha una rata che il versamento può ancora pagare nella gestione: l'acconto nasce solo se non ne ha nessuna (decisione 1311). Con un
     * piano approvato anche le rate non ancora emesse contano, perché il versamento va su quelle come sempre; un piano ancora in bozza non ha rate da
     * pagare. `alla` è il giorno del versamento (vedi {@see gestioniConRate()}).
     */
    public function haRate(int $condominioId, int $anagraficaId, int $gestioneId, ?string $alla = null): bool
    {
        return in_array($gestioneId, $this->gestioniConRate($condominioId, [$anagraficaId], $alla)[$anagraficaId], true);
    }

    /**
     * Per ogni persona, le gestioni in cui ha almeno una quota che il versamento può ancora pagare.
     *
     * Contano le quote di un piano approvato che sono (a) del piano dell'esercizio in corso alla data del versamento, pagate o no, oppure (b) non portate
     * nel nuovo da una chiusura (`chiusura_id` nullo) e con qualcosa ancora da chiedere: non ancora emesse, o con `importo − importo_pagato` maggiore di
     * zero. Le quote del 2026 già pagate o riportate nei saldi del 2027 non contano: sull'ordinaria che continua il versamento del 2027 non ha una rata dove
     * andare, e nasce l'acconto (decisione 1311). Senza `alla` vale l'esercizio in corso di oggi.
     *
     * @param  list<int>|null  $anagrafiche
     * @return array<int, list<int>>
     */
    public function gestioniConRate(int $condominioId, ?array $anagrafiche = null, ?string $alla = null): array
    {
        $esercizioId = null;
        try {
            $esercizioId = (int) EsercizioDellaData::per($condominioId, $alla ?? \App\Helpers\DateHelper::oggiUtente())->esercizio->id;
        } catch (\Throwable $e) {
            // Nessun esercizio che riceve la data: restano le quote ancora da chiedere, che non dipendono dall'esercizio.
        }

        $righe = DB::table('rate_quote as q')
            ->join('rate', 'rate.id', '=', 'q.rata_id')
            ->join('piani_rate as p', 'p.id', '=', 'rate.piano_rate_id')
            ->where('p.condominio_id', $condominioId)
            ->where('p.stato', StatoPianoRate::APPROVATO->value)
            ->whereNotNull('q.anagrafica_id')
            ->where('q.importo', '<>', 0)
            ->where(function ($dove) use ($esercizioId) {
                if ($esercizioId !== null) {
                    $dove->where('p.esercizio_id', $esercizioId);
                }
                $dove->orWhere(fn ($ancora) => $ancora->whereNull('q.chiusura_id')
                    ->where(fn ($chiede) => $chiede->whereNull('q.scrittura_contabile_id')->orWhereRaw('q.importo - q.importo_pagato > 0')));
            })
            ->when($anagrafiche !== null, fn ($q) => $q->whereIn('q.anagrafica_id', $anagrafiche))
            ->distinct()->get(['q.anagrafica_id', 'p.gestione_id']);

        $esito = $anagrafiche === null ? [] : array_fill_keys($anagrafiche, []);
        foreach ($righe as $r) {
            $esito[(int) $r->anagrafica_id][] = (int) $r->gestione_id;
        }

        return $esito;
    }

    /**
     * Per ogni persona, le gestioni in cui ha delle quote (Coda 1078, decisione 1358): chi non ne ha non avrà mai una rata che scali il suo acconto lì, e
     * l'acconto si sposta o si rimborsa. «Ha quote» se (a) ha una quota non nulla in un piano rate della gestione, di qualunque stato e di qualunque
     * esercizio, oppure (b) è titolare, anche cessato, di un'unità con un valore maggiore di zero e non escluso in una tabella attiva legata a una voce di
     * un piano dei conti della gestione. La (a) da sola direbbe «senza quote» a tutti prima del primo piano; la (b) copre chi non ha ancora la rata.
     * Una lettura per richiesta e per elenco di persone ({@see dimentica()} la azzera).
     *
     * @param  list<int>|null  $anagrafiche
     * @return array<int, list<int>>  persona => gestioni
     */
    public function gestioniConQuote(int $condominioId, ?array $anagrafiche = null): array
    {
        $persone = $anagrafiche === null ? null : array_values(array_unique(array_map('intval', $anagrafiche)));
        if ($persone !== null) {
            sort($persone);
        }
        $chiave = 'gestioni-con-quote.' . $condominioId . '.' . ($persone === null ? 'tutte' : md5(implode(',', $persone)));
        if (app()->bound($chiave)) {
            return app($chiave);
        }
        $esito = [];
        if ($persone === null || $persone !== []) {
            $nelPiano = DB::table('rate_quote as q')
                ->join('rate', 'rate.id', '=', 'q.rata_id')
                ->join('piani_rate as p', 'p.id', '=', 'rate.piano_rate_id')
                ->where('p.condominio_id', $condominioId)->whereNotNull('p.gestione_id')
                ->whereNotNull('q.anagrafica_id')->where('q.importo', '<>', 0)
                ->when($persone !== null, fn ($q) => $q->whereIn('q.anagrafica_id', $persone))
                ->distinct()->get(['q.anagrafica_id', 'p.gestione_id']);
            $nelleTabelle = DB::table('anagrafica_immobile as ai')
                ->join('quote_tabella as qt', 'qt.immobile_id', '=', 'ai.immobile_id')
                ->join('tabelle as t', 't.id', '=', 'qt.tabella_id')
                ->join('conto_tabella_millesimale as ctm', 'ctm.tabella_id', '=', 't.id')
                ->join('conti as cn', 'cn.id', '=', 'ctm.conto_id')
                ->join('piani_conti as pc', 'pc.id', '=', 'cn.piano_conto_id')
                ->where('t.condominio_id', $condominioId)->where('t.attiva', true)
                ->where('qt.escluso', false)->where('qt.valore', '>', 0)
                ->whereNotNull('pc.gestione_id')
                ->when($persone !== null, fn ($q) => $q->whereIn('ai.anagrafica_id', $persone))
                ->distinct()->get(['ai.anagrafica_id', 'pc.gestione_id']);
            foreach ($nelPiano->concat($nelleTabelle) as $r) {
                $esito[(int) $r->anagrafica_id][(int) $r->gestione_id] = (int) $r->gestione_id;
            }
            $esito = array_map(fn (array $g) => array_values($g), $esito);
        }
        app()->instance($chiave, $esito);
        self::$chiaviLette[$chiave] = true;

        return $esito;
    }

    /** Se la persona non ha quote nella gestione ({@see gestioniConQuote()}): l'acconto che ha lì non sarà scalato da nessuna rata. */
    public function senzaQuote(int $condominioId, int $anagraficaId, int $gestioneId): bool
    {
        return ! in_array($gestioneId, $this->gestioniConQuote($condominioId, [$anagraficaId])[$anagraficaId] ?? [], true);
    }

    /** L'unità della persona, se in questo condominio ne ha una sola (titolarità in corso); altrimenti nessuna: la porta la riga dell'acconto sul 2101. */
    public function unicaUnita(int $condominioId, int $personaId): ?int
    {
        $unita = DB::table('anagrafica_immobile as ai')->join('immobili as i', 'i.id', '=', 'ai.immobile_id')
            ->where('i.condominio_id', $condominioId)->where('ai.anagrafica_id', $personaId)->where('ai.attivo', true)
            ->distinct()->pluck('i.id');

        return $unita->count() === 1 ? (int) $unita->first() : null;
    }

    /** Azzera la lettura delle gestioni con quote: per chi la chiede dopo aver cambiato i piani o le tabelle nella stessa richiesta (e per le prove). */
    public static function dimentica(): void
    {
        foreach (array_keys(self::$chiaviLette) as $chiave) {
            app()->forgetInstance($chiave);
        }
        self::$chiaviLette = [];
    }

    /** L'anno di un esercizio per le parole: «2025», o «2025/2026» se è a cavallo di due anni. */
    private function annoDi(mixed $inizio, mixed $fine): string
    {
        $da = substr((string) $inizio, 0, 4);
        $a = substr((string) $fine, 0, 4);

        return $a === '' || $a === $da ? $da : "{$da}/{$a}";
    }

    /**
     * Il debito dei saldi che nessun piano chiede ancora, per persona e gestione (il caso dell'acconto: Bianchi deve € 200,00 del 2026, passati nei saldi del
     * 2027): i saldi non applicati a un piano, sommati, solo se il netto è un debito. `esercizio` è quello che li ha ricevuti, `da` quello da cui vengono.
     *
     * @param  list<int>|null  $anagrafiche
     * @return array<int, array<int, array{importo:int, esercizio:?string, da:?string}>>  persona => gestione => debito
     */
    public function debitiNeiSaldi(int $condominioId, ?array $anagrafiche = null): array
    {
        $righe = DB::table('saldi as s')
            ->leftJoin('esercizi as e', 'e.id', '=', 's.esercizio_id')
            ->leftJoin('esercizi as o', 'o.id', '=', 's.esercizio_origine_id')
            ->where('s.condominio_id', $condominioId)->whereNull('s.fornitore_id')->whereNotNull('s.anagrafica_id')->whereNotNull('s.gestione_id')
            ->where('s.is_applicato', false)->whereNull('s.piano_rate_id')
            ->when($anagrafiche !== null, fn ($q) => $q->whereIn('s.anagrafica_id', $anagrafiche))
            ->groupBy('s.anagrafica_id', 's.gestione_id')
            ->select('s.anagrafica_id', 's.gestione_id')
            ->selectRaw('SUM(s.saldo_iniziale) as netto, MAX(e.nome) as esercizio, MAX(o.nome) as da')
            ->get();

        $esito = [];
        foreach ($righe as $r) {
            if ((int) $r->netto > 0) {
                $esito[(int) $r->anagrafica_id][(int) $r->gestione_id] = ['importo' => (int) $r->netto, 'esercizio' => $r->esercizio, 'da' => $r->da];
            }
        }

        return $esito;
    }

    /** Se la scrittura è l'incasso di un acconto: una riga AVERE sul conto degli anticipi con una persona, e nessuna quota pagata. */
    public static function eUnAcconto(ScritturaContabile $s): bool
    {
        $tipo = $s->tipo_movimento instanceof \BackedEnum ? $s->tipo_movimento->value : $s->tipo_movimento;
        if ($tipo !== 'incasso_rata') {
            return false;
        }
        $conti = self::contiDegliAnticipi((int) $s->condominio_id);

        return $s->righe->contains(fn ($r) => $r->tipo_riga === 'avere' && $r->anagrafica_id !== null && in_array((int) $r->conto_contabile_id, $conti, true));
    }

    /**
     * I conti «Anticipi da condomini» del condominio, una lettura per condominio e per richiesta.
     *
     * @return list<int>
     */
    public static function contiDegliAnticipi(int $condominioId): array
    {
        // La lettura sta nel contenitore dell'applicazione e non in una variabile statica: ogni richiesta (e ogni prova) ne ha uno suo, e due prove nello stesso
        // processo non si passano i conti di un database che non c'è più.
        $chiave = 'conti-degli-anticipi.' . $condominioId;
        if (! app()->bound($chiave)) {
            app()->instance($chiave, ContoContabile::where('condominio_id', $condominioId)->where('ruolo', self::RUOLO)->pluck('id')->map(fn ($id) => (int) $id)->all());
        }

        return app($chiave);
    }

    /**
     * Le righe del conto degli anticipi con una persona, di scritture non cancellate. Le scritture di chiusura dell'esercizio sul conto degli anticipi si
     * leggono (Coda 1078): «Nel conguaglio» toglie l'acconto dalla gestione che finisce, «Resta un acconto» lo scrive nell'ordinaria nuova, e senza di loro
     * l'acconto portato non si vedrebbe. Le altre letture per persona escludono la chiusura, ma qui la query è già del solo conto degli anticipi.
     */
    private function righeDelConto(int $condominioId, ?array $anagrafiche, ?int $gestioneId): \Illuminate\Database\Query\Builder
    {
        return DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')
            ->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
            // La registrazione che questa stornano (la rettifica di un incasso): il segno «per l'esercizio dopo» sta su quella.
            ->leftJoin('scritture_contabili as pad', 'pad.id', '=', 'sc.scrittura_padre_id')
            ->whereNull('sc.deleted_at')
            ->where('sc.condominio_id', $condominioId)
            ->where('cc.ruolo', self::RUOLO)
            ->whereNotNull('rs.anagrafica_id')
            ->when($anagrafiche !== null, fn ($q) => $q->whereIn('rs.anagrafica_id', $anagrafiche))
            ->when($gestioneId !== null, fn ($q) => $q->where('sc.gestione_id', $gestioneId));
    }
}
