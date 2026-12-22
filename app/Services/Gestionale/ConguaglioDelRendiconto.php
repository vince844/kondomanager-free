<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\NaturaGestione;
use App\Helpers\DateHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Services\Gestionale\Esercizi\StatoDelConguaglio;
use App\Helpers\MoneyHelper;
use App\Models\Gestionale\SceltaInquilinoSenzaRate;
use App\Models\Immobile;
use App\Services\Riparto\RisolutoreTitolari;
use App\Support\PeriodoCompetenza;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * La proposta di conguaglio dell'esercizio come la leggono la scheda «Conguaglio», il riquadro della Sintesi, le due stampe del fascicolo e il
 * foglio della persona: le righe per persona e unità di ogni gestione, con i giorni, i subtotali di chi ha più unità, la riga del condominio, le
 * uscite che nessuno paga con il motivo e la riga «da altre gestioni e da esercizi prima». Le cifre sono quelle di {@see ConsuntivoPerPersona}:
 * qui si danno i nomi, si ordinano le righe e si sommano i totali da mostrare, e nient'altro.
 *
 * UNA LETTURA PER RICHIESTA. La lettura costa (il motore del riparto su ogni voce, le quote, le posizioni): chi la fa la passa a chi la usa nella
 * stessa richiesta, mai rifatta. Il riquadro della Sintesi la fa solo sotto una soglia ({@see SOGLIA_RIQUADRO}): sopra dice di aprire la scheda,
 * che la fa sempre e dice quanto ci ha messo.
 *
 * LE PAROLE. È una proposta da approvare dall'assemblea: mai «dovuto», «esigibile», «pronto». Positivo vuol dire da versare, negativo a credito.
 */
final class ConguaglioDelRendiconto
{
    /**
     * Il peso sopra il quale il riquadro della Sintesi non fa la lettura e rimanda alla scheda. Il peso è unità × gruppi di pesi (una tabella di
     * un'ordinaria, o una tabella per ogni competenza diversa di una straordinaria): è il lavoro del motore del riparto, che costruisce i pesi di
     * ogni unità una volta per gruppo. Misurato il 13/11/2026 su un Apple M1 Pro, 3.000 unità e 30 voci: con un peso di 3.000 la Sintesi con la lettura
     * chiede 1,6 s e 51 MB in più; con 90.000 (una tabella per voce) la lettura sola chiede 14–15 s. Il tempo cresce di circa 0,17 ms per unità di peso:
     * a 15.000, circa 2,5 s in più sulla Sintesi. Il peso conta ogni competenza diversa di una straordinaria anche quando il motore riusa i pesi fra i
     * giorni senza un passaggio in mezzo: per la Sintesi è prudente (100 fatture su 3.000 unità: la scheda le legge in 4,2 s). Le misure sono nei test.
     */
    public const SOGLIA_RIQUADRO = 15000;

    /** Le righe di una pagina della scheda: anche le persone di un archivio dei fogli, al massimo {@see FOGLI_PER_RICHIESTA}. */
    public const RIGHE_PER_PAGINA = 200;

    /** I fogli della persona in un archivio, per richiesta: come le ricevute. */
    public const FOGLI_PER_RICHIESTA = 200;

    /** La frase di una proposta; con un rendiconto approvato dall'assemblea le parole le dà {@see StatoDelConguaglio} (Coda 1050). */
    public const FRASE_PROPOSTA = StatoDelConguaglio::FRASE_PROPOSTA;

    /** Accanto al saldo finale, quando un piano ha rate non ancora emesse: il saldo non le comprende ancora. */
    public const FRASE_NON_EMESSE = 'Quando un piano dell\'esercizio ha rate non ancora emesse, il saldo finale non le comprende: accanto c\'è quanto si aggiunge quando il piano le emette.';

    public const FRASE_SEGNO = 'Il segno più vuol dire da versare, il segno meno vuol dire a credito.';

    /**
     * La scelta per l'inquilino senza rate in un esercizio approvato o bloccato (decisione 1139, come le altre frasi dell'anno chiuso): «L'esercizio
     * «Esercizio 2026», bloccato, non cambia più: la scelta per l'inquilino senza rate si legge e non si cambia.» La dicono il rifiuto e la finestra della riga.
     */
    public static function sceltaNellEsercizioChiuso(Esercizio $esercizio): string
    {
        return 'L\'esercizio ' . $esercizio->nomeEStato() . ', non cambia più: la scelta per l\'inquilino senza rate si legge e non si cambia.';
    }

    public const FRASE_COMPETENZA = 'Per competenza: ogni spesa dell\'esercizio è divisa fra chi era titolare nei giorni a cui si riferisce, con le tabelle e i millesimi della voce.';

    public const FRASE_GIORNI = 'Accanto a chi ha avuto l\'unità per una parte dell\'anno ci sono i suoi giorni: la sua parte è per quei giorni.';

    /** Una frase sola per la scheda, le stampe del conguaglio e la nota sintetica: «il resto» un condòmino lo legge come il resto della spesa. */
    public const FRASE_CENTESIMI = 'Ogni voce è divisa fino al centesimo. I pochi centesimi che la divisione lascia vanno, uno per uno, a chi nel calcolo ne aveva la frazione '
        .'più grande: per questo non c\'è una riga di arrotondamenti.';

    public const FRASE_COLONNE = 'Conguaglio = spese dell\'esercizio + spese personali non ancora chieste − quote dei piani. Saldo finale = posizione sulle rate + saldi fuori dalle rate + conguaglio.';

    public const FRASE_RIMANDA = 'Si calcola nella scheda Conguaglio: con questo condominio la lettura chiede troppo tempo per la Sintesi.';

    public const NOME_DA_ALTRE = 'Da altre gestioni e da esercizi prima';

    /**
     * I motivi delle uscite che nessuno paga, a parole, con che cosa fare: ogni codice dello scoperto del motore del riparto ha la sua frase (un test
     * lo controlla sul codice del motore), e un codice nuovo ha la frase di ripiego, mai il codice.
     */
    public const MOTIVI = [
        'conto_senza_tabella' => 'La voce non ha una tabella millesimale. Collega una tabella con i millesimi alla voce.',
        'tabella_senza_millesimi' => 'La tabella della voce non ha i millesimi delle unità. Scrivi i millesimi nella tabella, o collega alla voce una tabella con i millesimi.',
        'coefficienti_sotto_il_cento' => 'I coefficienti delle tabelle della voce non arrivano al cento. Correggili nella voce.',
        'ripartizioni_sotto_il_cento' => 'Le parti di proprietario, inquilino e usufruttuario della voce non arrivano al cento. Correggile nella voce.',
        'giorni_senza_titolare' => 'In alcuni giorni l\'unità non aveva un titolare. Controlla le date dei titolari dell\'unità.',
        'titolari_fuori_competenza' => 'Nei giorni della spesa l\'unità non aveva un titolare. Controlla le date dei titolari dell\'unità.',
        'senza_titolare' => 'Un\'unità della tabella non ha un titolare. Aggiungi il titolare all\'unità.',
        'ad_personam_senza_titolare' => 'La spesa di una sola unità non ha un titolare quel giorno. Aggiungi il titolare all\'unità.',
        'pregressa_senza_periodo' => 'La spesa pregressa non ha un periodo. Scrivi la competenza sulla fattura.',
        'voce_non_trovata' => 'La voce non c\'è più nel piano dei conti. Ripristinala, o sposta la spesa su un\'altra voce.',
        'periodi_diversi' => 'I piani dell\'esercizio dividono la voce con periodi diversi, e un\'unità della voce ha cambiato titolare: il programma non sceglie quale vale. '
            .'Scrivi la competenza sulle fatture, o correggi i periodi del piano.',
    ];

    /**
     * Che cosa è cambiato nell'unità, a parole: per il già versato dell'unità non usato da decidere e per la voce ferma per i periodi diversi
     * ({@see ConsuntivoPerPersona}, `gia_versato_da_decidere_perche` e `periodi_diversi_perche`, con le stesse chiavi).
     */
    public const CAMBIO_DELL_UNITA = ['titolare' => 'titolare', 'inquilino' => 'inquilino', 'titolare_e_inquilino' => 'titolare e inquilino'];

    /** Il motivo di ripiego, per un codice che non ha la sua frase. */
    public const MOTIVO_DI_RIPIEGO = 'Il programma non ha potuto dividerla fra le persone. Guarda la voce nel piano dei conti.';

    /** Le uscite fuori dai capitoli: il nome e il perché, una frase sola per pezzo. */
    public const FUORI_DAI_CAPITOLI = [
        'commissioni_senza_voce' => ['Commissioni bancarie senza voce', 'Non stanno in nessun capitolo. Assegna la voce nell\'elenco delle commissioni.'],
        'contestate' => ['Fatture contestate', 'Stanno fuori dai capitoli finché sono contestate.'],
        'non_classificati' => ['Costi non classificati', 'Sono righe di costo senza voce. Apri le scritture nel Libro Giornale: la voce si dà stornando la registrazione e rifacendola con la voce.'],
    ];

    /** La soglia che vale; nulla, quella scritta. Una prova la fissa. */
    private static ?int $soglia = null;

    public function __construct(private readonly ConsuntivoPerPersona $consuntivo) {}

    public static function soglia(): int
    {
        return self::$soglia ?? self::SOGLIA_RIQUADRO;
    }

    /**
     * Il peso della lettura dell'esercizio, prima di farla: per ogni gestione, le unità delle tabelle delle sue voci per i gruppi di pesi (le
     * tabelle; in una straordinaria, ogni tabella per ogni competenza diversa delle sue spese).
     */
    public function peso(Esercizio $esercizio): int
    {
        $peso = 0;
        $spese = new SpesaPerVoceService();
        foreach (DB::table('gestioni')->join('esercizio_gestione as eg', 'eg.gestione_id', '=', 'gestioni.id')->where('eg.esercizio_id', $esercizio->id)
            ->get(['gestioni.id', 'gestioni.tipo']) as $g) {
            $voci = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')->where('pc.gestione_id', $g->id)->pluck('conti.id')->all();
            if ($voci === []) {
                continue;
            }
            $tabelle = DB::table('conto_tabella_millesimale')->whereIn('conto_id', $voci)->distinct()->pluck('tabella_id')->all();
            if ($tabelle === []) {
                continue;
            }
            $unita = (int) DB::table('quote_tabella')->whereIn('tabella_id', $tabelle)->distinct()->count('immobile_id');
            $competenze = 1;
            if (NaturaGestione::daStringa($g->tipo) === NaturaGestione::Straordinaria) {
                $competenze = max(1, count(array_unique(array_map(fn ($r) => ($r['competenza_dal'] ?? '') . '|' . ($r['competenza_al'] ?? ''),
                    $spese->perEsercizioEFattura($esercizio, $voci)))));
            } else {
                // Nell'ordinaria ogni competenza scritta su una fattura ha i suoi pesi, oltre a quelli del capitolo.
                $competenze = 1 + count(array_unique(array_map(fn ($r) => $r['competenza_dal'] . '|' . $r['competenza_al'],
                    array_filter($spese->perEsercizioEFattura($esercizio, $voci), fn ($r) => $r['competenza_dal'] !== null && $r['competenza_al'] !== null))));
            }
            $peso += $unita * count($tabelle) * $competenze;
        }

        return $peso;
    }

    /**
     * La lettura, con il giorno e l'ora del calcolo e i secondi che ha chiesto.
     *
     * @param  list<int>  $righePer  le persone di cui tenere le righe di spiegazione (il foglio)
     */
    public function leggi(Esercizio $esercizio, array $righePer = [], bool $perTabella = false): array
    {
        $inizio = hrtime(true);
        $letto = $this->consuntivo->perEsercizio($esercizio, $righePer, null, $perTabella);
        $letto['secondi'] = round((hrtime(true) - $inizio) / 1e9, 1);
        $letto['calcolato_il'] = CarbonImmutable::now()->setTimezone(config('app.user_timezone', 'Europe/Rome'))->format('d/m/Y \a\l\l\e H:i');
        $letto['esercizio_id'] = (int) $esercizio->id;

        return $letto;
    }

    /** La data della lettura a parole: alla fine dell'esercizio, o a oggi finché è aperto. */
    public static function data(Esercizio $esercizio, array $letto): array
    {
        $fine = substr((string) $esercizio->data_fine, 0, 10);
        $finito = $fine !== '' && $fine < DateHelper::oggiUtente();
        $giorno = CarbonImmutable::parse($letto['alla'])->format('d/m/Y');

        return ['alla' => $letto['alla'], 'finito' => $finito, 'calcolato_il' => $letto['calcolato_il'] ?? null,
            'frase' => $finito ? 'Alla fine dell\'esercizio, il '.$giorno.'; calcolato il '.($letto['calcolato_il'] ?? $giorno).'.'
                : 'Esercizio aperto: a oggi, '.$giorno.', e cambia a ogni registrazione; calcolato il '.($letto['calcolato_il'] ?? $giorno).'.'];
    }

    /** Il riquadro della Sintesi: le cifre del condominio dalla lettura, o il rimando alla scheda sopra la soglia. */
    public function riquadro(Esercizio $esercizio, ?array $letto, ?int $peso = null): array
    {
        if ($letto === null) {
            return ['cifre' => null, 'frase' => self::FRASE_RIMANDA, 'peso' => $peso];
        }
        $t = self::totaliDelCondominio($letto);

        // Le uscite che nessuno paga si dicono anche qui: costi = spese divise fra le persone + non attribuite + fuori dai capitoli.
        return ['cifre' => $t, 'peso' => $peso, 'data' => self::data($esercizio, $letto), 'frase' => StatoDelConguaglio::per($esercizio)['frase'],
            'in_corso' => self::fraseInCorso($letto), 'anni_prima' => self::fraseAnniPrima($letto),
            'non_attribuite' => self::fraseNonAttribuite((int) $t['non_attribuite']),
            'non_disponibili' => self::fraseNonDisponibili($t, self::nonSiCalcolano($letto))];
    }

    /**
     * Le gestioni in corso, che il totale del conguaglio non conta: nella Sintesi le sue spese sono meno dei costi dell'esercizio, e la frase dice di quanto
     * e di chi. Null se non ce ne sono.
     */
    public static function fraseInCorso(array $letto): ?string
    {
        [$nomi, $quante] = self::nomiConLaSpesa($letto, fn (array $g) => ($g['in_corso'] ?? null) === null ? null : (int) ($g['in_corso']['speso_esercizio'] ?? 0));

        return $quante === 0 ? null : 'Senza '.$nomi.': il conguaglio si propone quando '.($quante === 1 ? 'finisce' : 'finiscono').'.';
    }

    /** Le gestioni finite in questo esercizio con le spese degli anni prima: il loro conguaglio è sull'intera gestione, e le conta. Null se non ce ne sono. */
    public static function fraseAnniPrima(array $letto): ?string
    {
        [$nomi, $quante] = self::nomiConLaSpesa($letto, fn (array $g) => (int) ($g['opera_finita']['spese_esercizi_prima'] ?? 0) === 0 ? null : (int) $g['opera_finita']['spese_esercizi_prima']);

        return $quante === 0 ? null : 'Con le spese degli anni prima di '.$nomi.': il conguaglio è sull\'intera gestione.';
    }

    /**
     * «Riscaldamento» (€ 4.270,00) e «Facciata» (€ 16.500,00): le gestioni scelte con la loro spesa, che non si scrive quando è zero.
     *
     * @param  callable(array<string,mixed>): ?int  $spesa  null per una gestione che non c'entra
     * @return array{0:string, 1:int}  i nomi, e quante sono
     */
    private static function nomiConLaSpesa(array $letto, callable $spesa): array
    {
        $nomi = [];
        foreach ($letto['gestioni'] ?? [] as $g) {
            $c = $spesa($g);
            if ($c !== null) {
                $nomi[] = '«'.$g['nome'].'»'.($c === 0 ? '' : ' (€ '.number_format($c / 100, 2, ',', '.').')');
            }
        }
        $quante = count($nomi);
        $ultimo = (string) array_pop($nomi);

        return [$nomi === [] ? $ultimo : implode(', ', $nomi).' e '.$ultimo, $quante];
    }

    /**
     * La frase delle uscite che nessuno paga, o null se non ce ne sono. Sotto zero sono entrate (gli interessi versati su una voce senza tabella):
     * la frase lo dice, con la cifra senza il meno.
     */
    public static function fraseNonAttribuite(int $centesimi): ?string
    {
        if ($centesimi === 0) {
            return null;
        }

        return '€ '.number_format(abs($centesimi) / 100, 2, ',', '.').' di '.($centesimi < 0 ? 'entrate' : 'spese')
            .' non attribuite a nessuno: le dice la scheda Conguaglio, con il perché.';
    }

    /** La somma delle gestioni e della riga da altre gestioni: la riga del condominio. */
    public static function totaliDelCondominio(array $letto): array
    {
        $t = ['a' => 0, 'personali' => 0, 'b' => 0, 'conguaglio' => 0, 'posizione' => 0, 'fuori_dalle_rate' => 0, 'saldo' => 0, 'non_disponibili' => 0, 'a_non_disponibili' => 0,
            'non_attribuite' => 0];
        foreach ($letto['gestioni'] as $g) {
            foreach (array_keys($t) as $k) {
                if ($k !== 'non_attribuite') {
                    $t[$k] += (int) ($g['totali'][$k] ?? 0);
                }
            }
            $t['non_attribuite'] += (int) array_sum($g['non_attribuite'] ?? []);
        }
        $altre = $letto['da_altre_gestioni']['totali'] ?? ['posizione' => 0, 'personali' => 0, 'conguaglio' => 0, 'saldo' => 0];
        $t['personali'] += $altre['personali'];
        $t['conguaglio'] += $altre['conguaglio'];
        $t['posizione'] += $altre['posizione'];
        $t['saldo'] += $altre['saldo'];

        return $t;
    }

    /**
     * Le righe non disponibili con la loro spesa dell'esercizio, che i totali non contano: la frase, o null se non ce ne sono. Le righe di una gestione
     * che non si calcola non hanno una spesa divisa: la frase dice la gestione e le sue spese dell'esercizio, non divise (`$nonSiCalcolano`).
     *
     * @param  array{non_disponibili?:int, a_non_disponibili?:int}  $totali
     * @param  list<array{nome:string, speso:int}>  $nonSiCalcolano
     */
    public static function fraseNonDisponibili(array $totali, array $nonSiCalcolano = []): ?string
    {
        $n = (int) ($totali['non_disponibili'] ?? 0);
        if ($n === 0) {
            return null;
        }
        $euro = fn (int $c) => '€ '.number_format($c / 100, 2, ',', '.');
        if ($nonSiCalcolano === []) {
            return 'Le righe non disponibili ('.$n.', spese dell\'esercizio '.$euro((int) ($totali['a_non_disponibili'] ?? 0)).') non sono nei totali.';
        }
        $a = (int) ($totali['a_non_disponibili'] ?? 0);

        return 'Le righe non disponibili ('.$n.($a === 0 ? '' : ', spese dell\'esercizio divise '.$euro($a)).') non sono nei totali. '
            .implode(' ', array_map(fn (array $g) => '«'.$g['nome'].'» non si calcola: le sue spese dell\'esercizio, '.$euro($g['speso']).', non sono divise.', $nonSiCalcolano));
    }

    /**
     * Le gestioni che non si calcolano, con le loro spese dell'esercizio: le loro righe sono non disponibili, e la frase lo dice.
     *
     * @return list<array{nome:string, speso:int}>
     */
    public static function nonSiCalcolano(array $letto): array
    {
        $elenco = [];
        foreach ($letto['gestioni'] ?? [] as $g) {
            if (($g['non_calcolabile'] ?? null) !== null && (int) ($g['totali']['non_disponibili'] ?? 0) !== 0) {
                $elenco[] = ['nome' => (string) $g['nome'], 'speso' => (int) ($g['speso'] ?? 0)];
            }
        }

        return $elenco;
    }

    /**
     * Le righe da mostrare o stampare: per gestione, una per persona e unità (anche chi è uscito, l'inquilino con la sua parte), in ordine di nome
     * e di unità, con il subtotale di chi ha più unità (le righe restano: mai un netto fra unità); poi la riga da altre gestioni; in fondo le uscite
     * che nessuno paga e la riga del condominio. Per la stampa (`$perStampa`) niente note dei passaggi né avvisi: quelli sono per l'amministratore;
     * resta la riga «Comprende…» della parte dell'inquilino senza rate, quella del foglio.
     *
     * @param  array<string,mixed>|null  $fuori  i costi fuori dai capitoli del riepilogo (`fuori_capitoli`), se chi chiama li ha letti
     */
    public function righe(Condominio $condominio, Esercizio $esercizio, array $letto, ?array $fuori = null, bool $perStampa = false): array
    {
        $aids = [];
        $iids = [];
        foreach ($letto['persone'] as $perPersona) {
            foreach ($perPersona as $aid => $perUnita) {
                $aids[$aid] = true;
                foreach ($perUnita as $iid => $_) {
                    $iids[$iid] = true;
                }
            }
        }
        foreach ($letto['da_altre_gestioni']['persone'] ?? [] as $aid => $perUnita) {
            $aids[$aid] = true;
            foreach ($perUnita as $iid => $_) {
                $iids[$iid] = true;
            }
        }
        // Le unità del già versato non usato senza un titolare alla data: il loro nome, nella riga della gestione.
        foreach ($letto['gestioni'] as $g) {
            foreach (array_keys($g['gia_versato_non_usato_senza_titolare'] ?? []) as $iid) {
                $iids[$iid] = true;
            }
        }
        $nomi = [];
        foreach (array_chunk(array_keys($aids), 1000) as $ids) {
            $nomi += Anagrafica::whereIn('id', $ids)->pluck('nome', 'id')->all();
        }
        $unita = [];
        foreach (array_chunk(array_keys($iids), 1000) as $ids) {
            foreach (Immobile::whereIn('id', $ids)->get() as $i) {
                $unita[(int) $i->id] = (string) $i->etichetta;
            }
        }
        $giorni = $this->giorniDelleRighe($esercizio, array_keys($iids));
        $conti = [];
        foreach ($letto['gestioni'] as $g) {
            foreach (array_keys($g['non_attribuite'] ?? []) as $cid) {
                $conti[$cid] = true;
            }
        }
        $nomiConti = $conti === [] ? [] : DB::table('conti')->whereIn('id', array_keys($conti))->get(['id', 'nome', 'piano_conto_id'])->keyBy('id')->all();
        // I nomi delle voci delle spese con la competenza scritta sulla fattura, per le note della scheda.
        $scritte = [];
        if (! $perStampa) {
            foreach ($letto['persone'] as $perPersona) {
                foreach ($perPersona as $perUnita) {
                    foreach ($perUnita as $r) {
                        foreach ($r['competenze_scritte'] ?? [] as $c) {
                            $scritte[(int) $c['conto_id']] = true;
                        }
                    }
                }
            }
        }
        $nomiScritte = $scritte === [] ? [] : DB::table('conti')->whereIn('id', array_keys($scritte))->pluck('nome', 'id')->all();
        // Le righe dell'inquilino senza rate non ancora salvate: salvarne una cambia la proposta delle altre, e la finestra lo dice prima.
        $nonSalvate = [];
        foreach ($perStampa ? [] : $letto['gestioni'] as $gid => $g) {
            foreach ($g['conduttori_senza_rate'] ?? [] as $iid => $perInquilino) {
                foreach ($perInquilino as $inq => $x) {
                    if (! $x['salvata']) {
                        $nonSalvate[$gid.'|'.$iid.'|'.$inq] = ['inquilino_id' => (int) $inq, 'scelta' => (string) $x['scelta']];
                    }
                }
            }
        }
        // Chi passa i costi fuori dai capitoli vuole la scheda o la stampa intera: le coperture degli sfori e il secondo momento.
        $coperture = $fuori !== null && ! $perStampa ? $this->copertureDaiFondi($esercizio) : [];

        $gestioni = [];
        foreach ($letto['gestioni'] as $gid => $g) {
            $come = [];
            foreach ($g['passaggi'] ?? [] as $p) {
                $come[$p['come']] = true;
            }
            $righe = [];
            // Una stagione conta i giorni sul suo periodo intero, non sull'esercizio (Coda 984): chi ha venduto il 01/01/2027 ha i giorni di una parte della stagione.
            $giorniDellaGestione = $giorni;
            if (($g['stagione'] ?? null) !== null) {
                $giorniDellaGestione = $this->giorniDelleRighe(self::finestraDellaStagione($esercizio, $g['stagione']), array_keys($iids));
            }
            // Le rate non ancora emesse delle righe che hanno il saldo: accanto al saldo dei totali, come accanto a quello di ogni riga.
            $nonEmesse = 0;
            foreach ($letto['persone'][$gid] ?? [] as $aid => $perUnita) {
                foreach ($perUnita as $iid => $r) {
                    $riga = $this->riga($aid, $iid, $r, $nomi, $unita, $giorniDellaGestione, $perStampa, $nomiScritte);
                    // La stagione finita: quanto di ogni cifra viene da quale anno, «2026 € 900,00 · 2027 € 2.520,00».
                    $riga['anni'] = self::anniDellaRiga($g, (int) $aid, (int) $iid, $riga['a']);
                    $nonEmesse += $riga['saldo'] === null ? 0 : (int) $riga['non_emesse'];
                    $righe[] = $riga;
                }
            }
            $righe = $perStampa ? $this->conLaParteCompresa($righe, $g['conduttori_senza_rate'] ?? [])
                : $this->conISenzaRate($righe, $g['conduttori_senza_rate'] ?? [], (int) $gid, $esercizio, $nonSalvate);
            // Gli addebiti a singole persone che coprono le spese non attribuite di questa gestione nell'esercizio: per la scheda, non per le stampe.
            $coperti = $perStampa ? [] : app(Addebiti\AddebitiIndividuali::class)->copertiNellEsercizio((int) $condominio->id, (int) $gid, (int) $esercizio->id);
            $copertiPerVoce = [];
            foreach ($coperti as $c) {
                $copertiPerVoce[(int) ($c['conto_id'] ?? 0)] = ($copertiPerVoce[(int) ($c['conto_id'] ?? 0)] ?? 0) + $c['importo'];
            }
            $gestioni[] = [
                'id' => (int) $gid, 'nome' => $g['nome'], 'tipo' => $g['tipo'], 'non_calcolabile' => $g['non_calcolabile'],
                // Coda 688: il giorno dei lavori urgenti che divide le spese senza periodo, detto.
                'giorno_dell_urgenza' => $g['giorno_dell_urgenza'] ?? null,
                'righe' => self::conSubtotali($righe), 'totali' => $g['totali'] + ['non_emesse' => $nonEmesse],
                'non_attribuite' => array_map(fn ($cid, $importo) => ['conto_id' => (int) $cid, 'voce' => (string) ($nomiConti[$cid]->nome ?? ''),
                    'piano_conto_id' => isset($nomiConti[$cid]) ? (int) $nomiConti[$cid]->piano_conto_id : null, 'importo' => (int) $importo,
                    'motivo' => isset($g['periodi_diversi'][$cid]) ? self::frasePeriodiDiversi($g['periodi_diversi'][$cid], $g['periodi_diversi_perche'][$cid] ?? 'titolare')
                        : self::motivo($g['motivi'][$cid] ?? [])]
                    // La parte coperta da addebiti a singole persone, solo quando c'è.
                    + (($copertiPerVoce[(int) $cid] ?? 0) !== 0 ? ['coperti' => $copertiPerVoce[(int) $cid]] : []),
                    array_keys($g['non_attribuite'] ?? []), array_values($g['non_attribuite'] ?? [])),
                'addebiti' => $perStampa ? null : self::addebitiDellaGestione($g, $coperti),
                'in_corso' => $this->conIMillesimiDellaDelibera(self::operaInCorso($g, (int) $gid, $perStampa, fermo: $esercizio->chiusoAllaScrittura()), $g, (int) $gid, $esercizio),
                'opera_finita' => self::operaFinita($g, $this->millesimiDiversi($g, (int) $gid, $esercizio)),
                // La stagione (Coda 984): il titolo accanto al nome; la cifra «a oggi» non c'è qui, la aggiunge la scheda ({@see conLaCifraAOggi()}).
                'stagione' => ($g['stagione'] ?? null) === null ? null : ['stato' => $g['stagione']['stato'], 'titolo' => self::titoloDellaStagione($g['stagione']),
                    'dal' => $g['stagione']['dal'], 'al' => $g['stagione']['al'], 'esercizio_della_fine' => $g['stagione']['esercizio_della_fine'] ?? null, 'a_oggi' => null],
                'coperture' => $coperture[(int) $gid] ?? [],
                'gia_versato_senza_titolare' => self::fraseSenzaTitolare($g['gia_versato_non_usato_senza_titolare'] ?? [], $unita),
                // Gli avvisi per l'amministratore sotto il nome della gestione: le spese personali di giorni senza titolare, i piani con l'esercizio dedotto.
                'avvisi' => $perStampa ? [] : self::avvisi($g, $unita),
            ];
        }

        $altre = [];
        foreach ($letto['da_altre_gestioni']['persone'] ?? [] as $aid => $perUnita) {
            foreach ($perUnita as $iid => $r) {
                $altre[] = ['anagrafica_id' => (int) $aid, 'nome' => (string) ($nomi[$aid] ?? ''), 'immobile_id' => (int) $iid, 'unita' => $unita[$iid] ?? null,
                    'giorni' => null, 'giorni_per_ruolo' => [], 'a' => 0, 'personali' => $r['personali']['non_chieste'], 'b' => 0, 'b_non_emesse' => 0, 'non_emesse' => 0, 'conguaglio' => $r['conguaglio'],
                    'posizione' => $r['posizione'], 'fuori' => 0, 'saldo' => $r['saldo'], 'non_disponibile' => null, 'note' => [], 'subtotale' => false];
            }
        }
        usort($altre, fn ($a, $b) => [mb_strtolower($a['nome']), (string) $a['unita']] <=> [mb_strtolower($b['nome']), (string) $b['unita']]);

        $usciteSenza = [];
        if ($fuori !== null) {
            foreach (self::FUORI_DAI_CAPITOLI as $chiave => [$nome, $motivo]) {
                if ((int) ($fuori[$chiave]['consuntivo'] ?? 0) !== 0) {
                    $usciteSenza[] = ['nome' => $nome, 'importo' => (int) $fuori[$chiave]['consuntivo'], 'motivo' => $motivo];
                }
            }
        }

        return [
            'gestioni' => $gestioni,
            'da_altre_gestioni' => ['nome' => self::NOME_DA_ALTRE, 'righe' => self::conSubtotali($altre), 'totali' => $letto['da_altre_gestioni']['totali'] ?? null],
            'fuori_dai_capitoli' => $usciteSenza,
            'condominio' => $totali = self::totaliDelCondominio($letto) + ['non_emesse' => (int) array_sum(array_map(fn ($g) => $g['totali']['non_emesse'], $gestioni))],
            'non_disponibili' => self::fraseNonDisponibili($totali, self::nonSiCalcolano($letto)),
            'data' => self::data($esercizio, $letto),
            'secondi' => $letto['secondi'] ?? null,
            'secondo_momento' => $fuori === null ? null : $this->secondoMomento($condominio, $letto, $gestioni, $altre),
        ];
    }

    /**
     * Il secondo momento, come righe e non come una situazione patrimoniale: se l'assemblea approva e il conguaglio si registra (lo fa «Approva»,
     * {@see \App\Services\Gestionale\Esercizi\ScrittureDiChiusura}), i crediti verso i condòmini sono quelli di oggi (letti da dove li legge la situazione
     * patrimoniale), meno le spese personali comprese nel conguaglio (oggi sono già fra i crediti, come spese anticipate per singole unità), più i conguagli a
     * debito; i debiti verso i condòmini per il conguaglio sono i conguagli a credito. Nessun netto fra persone né fra unità; le righe non disponibili non contano. Si legge senza la chiusura di questo esercizio, come tutto il rendiconto.
     *
     * @param  list<array<string,mixed>>  $gestioni  le gestioni di {@see righe()}, con le loro righe
     * @param  list<array<string,mixed>>  $altre  le righe da altre gestioni e da esercizi prima
     */
    public function secondoMomento(Condominio $condominio, array $letto, array $gestioni, array $altre): array
    {
        $aDebito = 0;
        $aCredito = 0;
        $personali = 0;
        $fuori = 0;
        $nonDisponibili = 0;
        $righe = $altre;
        foreach ($gestioni as $g) {
            array_push($righe, ...$g['righe']);
        }
        foreach ($righe as $r) {
            if ($r['subtotale'] || $r['conguaglio'] === null) {
                $nonDisponibili += ! $r['subtotale'] ? 1 : 0;

                continue;
            }
            $aDebito += max(0, (int) $r['conguaglio']);
            $aCredito += max(0, -(int) $r['conguaglio']);
            $personali += (int) $r['personali'];
            $fuori += (int) ($r['fuori'] ?? 0);
        }
        $oggi = app(StatoPatrimonialePaginaService::class)->creditiVersoICondomini($condominio, (string) $letto['alla'], (int) $letto['esercizio_id']);
        // I saldi non ancora a giornale (un saldo scritto a mano non in un piano, la rata 0 o il riporto non emessi) sono nel saldo della persona e non nei
        // crediti di oggi: con loro crediti dopo − debiti = la somma dei saldi.
        // Ciò che la chiusura di un altro esercizio ha già portato nel saldo del nuovo (1.13.0-beta.3): il conguaglio di € 100,00 e la rata 2026 non pagata di
        // € 200,00 stanno fra i crediti di oggi, e sono anche nel saldo libero scritto dalla chiusura, che qui sotto si somma fra i «saldi non ancora a giornale».
        // Si tolgono una volta sola: senza, gli stessi soldi sarebbero contati due volte. Per una data prima del riporto (l'esercizio letto alla sua fine) è zero.
        $riportato = -array_sum(app(\App\Services\Gestionale\Debiti\LetturaDebiti::class)->conguagliSenzaRata((int) $condominio->id, (string) $letto['alla'], (int) $letto['esercizio_id']));
        $dopo = $oggi + $riportato - $personali + $aDebito + $fuori;
        $euro = fn (int $c) => '€ '.number_format($c / 100, 2, ',', '.');
        $esercizio = Esercizio::find((int) $letto['esercizio_id']);
        $stato = $esercizio === null ? null : StatoDelConguaglio::per($esercizio);
        // Le parole seguono lo stato (Coda 1050): una proposta o un conguaglio votato che si registra con «Approva», o già nei saldi del nuovo esercizio.
        $inizio = match ($stato['caso'] ?? StatoDelConguaglio::PROPOSTA) {
            StatoDelConguaglio::VOTATO => 'Approvato dall\'assemblea, il conguaglio si registra con «Approva il '.StatoDelConguaglio::annoDi($esercizio).'»',
            StatoDelConguaglio::PORTATO => 'Il conguaglio è nei saldi del '.$stato['anno_nuovo'],
            default => 'Se l\'assemblea approva, il conguaglio si registra',
        };
        // La frase ha il netto: di un conguaglio che è in tutti e due i posti non resta niente da spiegare.
        $fuoriDalGiornale = $fuori + $riportato;

        return ['crediti_oggi' => $oggi, 'riportato' => $riportato, 'personali' => $personali, 'a_debito' => $aDebito, 'fuori' => $fuori, 'crediti_dopo' => $dopo, 'a_credito' => $aCredito,
            'frase' => $inizio.': crediti verso i condòmini '.$euro($dopo)
                .' (oggi '.$euro($oggi).', meno le spese personali comprese nel conguaglio '.$euro($personali).', più i conguagli a debito '.$euro($aDebito)
                .($fuoriDalGiornale === 0 ? '' : ', più i saldi non ancora a giornale '.$euro($fuoriDalGiornale)).'); debiti verso i condòmini per i conguagli a credito '
                .$euro($aCredito).'.'.($nonDisponibili === 0 ? '' : ' Le righe non disponibili ('.$nonDisponibili.') non sono contate.')];
    }

    /**
     * Il già versato non usato di unità che alla data non hanno un titolare di diritto reale: non va a nessuna persona, resta della gestione. Nella
     * riga della gestione, con le unità e la cifra; null se non ce n'è.
     *
     * @param  array<int,int>  $perUnita
     * @param  array<int,string>  $nomiUnita
     */
    public static function fraseSenzaTitolare(array $perUnita, array $nomiUnita): ?string
    {
        $perUnita = array_filter($perUnita, fn ($c) => (int) $c !== 0);
        if ($perUnita === []) {
            return null;
        }
        $nomi = implode(', ', array_map(fn ($iid) => $nomiUnita[$iid] ?? '—', array_keys($perUnita)));

        return 'Già versato registrato e non usato di unità senza un titolare di diritto reale alla data ('.$nomi.'): € '
            .number_format(array_sum($perUnita) / 100, 2, ',', '.').'. Resta della gestione: non è nel conguaglio di nessuno.';
    }

    /**
     * Gli avvisi della gestione per l'amministratore, con la strada: le spese per singole unità di giorni in cui l'unità non aveva un titolare (non sono nel
     * conguaglio di nessuno), i piani dell'esercizio senza l'esercizio scritto (il programma lo deduce).
     *
     * @param  array<int,string>  $nomiUnita
     * @return list<string>
     */
    public static function avvisi(array $g, array $nomiUnita): array
    {
        $avvisi = [];
        $senza = array_filter($g['personali_senza_titolare'] ?? [], fn ($c) => (int) $c !== 0);
        if ($senza !== []) {
            $avvisi[] = 'Spese per singole unità di giorni in cui l\'unità non aveva un titolare ('.implode(', ', array_map(fn ($iid) => $nomiUnita[$iid] ?? '—', array_keys($senza)))
                .'): € '.number_format(array_sum($senza) / 100, 2, ',', '.').'. Non sono nel conguaglio di nessuno: controlla le date dei titolari, o scrivi la competenza sulla fattura.';
        }
        foreach ($g['piani_dedotti'] ?? [] as $d) {
            $avvisi[] = 'Il piano «'.$d['piano'].'» non ha l\'esercizio scritto: il programma lo legge come piano di «'.$d['esercizio'].'» dalla sua data. '
                .'Se non è il suo, scrivi l\'esercizio nel piano.';
        }

        return $avvisi;
    }

    /** La voce ferma per i periodi diversi di due piani: quali piani, che cosa è cambiato nell'unità (`titolare`, `inquilino`, `titolare_e_inquilino`), e che cosa fare. */
    public static function frasePeriodiDiversi(array $piani, string $perche = 'titolare'): string
    {
        $nomi = array_map(fn (string $n) => '«'.$n.'»', $piani);
        $elenco = count($nomi) === 1 ? $nomi[0] : implode(', ', array_slice($nomi, 0, -1)).' e '.end($nomi);

        return self::conIlCambio('I piani '.$elenco.mb_substr(self::MOTIVI['periodi_diversi'], mb_strlen('I piani dell\'esercizio')), $perche);
    }

    /**
     * Una frase che dice «ha cambiato titolare», con quello che è cambiato davvero: «ha cambiato inquilino», «ha cambiato titolare e inquilino». Con il
     * solo inquilino «titolare» manderebbe a cercare un passaggio di proprietà che non c'è.
     */
    public static function conIlCambio(string $frase, string $perche): string
    {
        return str_replace('ha cambiato titolare:', 'ha cambiato '.(self::CAMBIO_DELL_UNITA[$perche] ?? self::CAMBIO_DELL_UNITA['titolare']).':', $frase);
    }

    /** Le spese personali di un'unità che non tornano con le sue anticipazioni aperte: le cifre, e dove guardare. */
    public static function frasePersonaliNonTornano(array $u): string
    {
        $euro = fn (int $c) => '€ '.number_format($c / 100, 2, ',', '.');
        $dette = (int) $u['non_chieste'] + (int) $u['senza_titolare'] + (int) $u['non_emesse'] + (int) ($u['portate'] ?? 0);

        return 'Le spese per questa unità ancora da chiedere o chieste con rate non emesse ('.$euro($dette).') non sono le anticipazioni aperte dell\'unità ('
            .$euro((int) $u['aperte']).'): '.($dette < (int) $u['aperte'] ? 'mancano ' : 'in più ').$euro(abs((int) $u['aperte'] - $dette))
            .'. Guarda le fatture dell\'unità e i piani che le chiedono.';
    }

    /**
     * L'opera straordinaria in corso, a parole: lo speso e il chiesto, senza proporre; alla scheda anche che cosa fare quando la data di fine manca. L'opera
     * finita in un esercizio prima: dove è il suo conguaglio, e le spese scritte qui dopo la fine, con l'avviso alla scheda. Una stagione (Coda 984) ha le
     * sue frasi ({@see stagioneInCorso()}): in una stampa o in una versione solo cifre ferme, che non cambiano con il giorno in cui si guarda. `$senzaCifre`: la
     * stessa frase senza gli importi, che sono di tutto il condominio ({@see noteSenzaCifre()}). `$fermo`: dalla pagina di un esercizio approvato o bloccato
     * le gestioni non si modificano, e la frase non ci manda.
     */
    public static function operaInCorso(array $g, int $gestioneId, bool $perStampa, bool $senzaCifre = false, bool $fermo = false): ?array
    {
        $f = $g['finita_prima'] ?? null;
        if ($f !== null) {
            // L'opera finita in un esercizio prima: qui non si propone di nuovo. Le spese scritte qui, dopo la fine (la fattura finale che arriva l'anno dopo), si
            // conguagliano qui, e la frase le dice; alla scheda anche l'avviso: se l'opera non era finita, la data di fine va spostata (lo decide l'amministratore).
            $cosa = ($g['stagione'] ?? null) !== null ? 'Stagione' : 'Opera';
            $quando = $cosa.' finita il '.CarbonImmutable::parse($f['data_fine'])->format('d/m/Y');
            $dove = $f['esercizio'] === null ? 'quell\'esercizio' : '«'.$f['esercizio'].'»';
            $dopo = (int) ($f['speso_esercizio'] ?? 0);
            $diChe = $cosa === 'Stagione' ? 'della stagione' : 'dell\'opera';
            // Coda 1038: con il rendiconto della fine approvato la data non si sposta più (decisione 1299), e le rate dei piani nati dopo si conguagliano qui.
            // Una gestione che l'esercizio della fine non ha non è nel suo rendiconto: la frase non ci manda.
            $approvato = (bool) ($f['approvato'] ?? false);
            $rate = (int) ($f['chiesti'] ?? 0);
            $cifra = fn (int $c) => $senzaCifre ? '' : ', € '.number_format($c / 100, 2, ',', '.');
            $qui = implode(', e ', array_filter([$dopo === 0 ? null : 'le spese scritte dopo la fine'.$cifra($dopo), $rate === 0 ? null : 'le rate chieste dopo'.$cifra($rate)]));
            $nelRendiconto = ($f['legata'] ?? true) ? ' è nel rendiconto di '.$dove.($approvato && ! $perStampa ? ', che è approvato' : '') : null;
            $siSposta = $qui !== '' && ! $perStampa && ! $approvato && ! $fermo;
            $frase = match (true) {
                $nelRendiconto === null => $quando.($qui === '' ? '.' : ': qui '.($senzaCifre ? 'ci sono ' : '').$qui.'.'),
                $qui === '' => $quando.': il conguaglio'.$nelRendiconto.'.',
                default => $quando.': il conguaglio '.$diChe.$nelRendiconto.'; qui '.($senzaCifre ? 'ci sono ' : '').$qui.'.',
            }.(! $siSposta ? '' : ($cosa === 'Stagione' ? ' Se la stagione non era finita, allunga la data di fine della gestione.' : ' Se l\'opera non era finita, sposta la data di fine della gestione.'));

            return ['frase' => $frase, 'gestione_id' => $gestioneId, 'senza_data_fine' => false, 'sposta_data_fine' => $siSposta, 'spesi' => null, 'chiesti' => null];
        }
        $i = $g['in_corso'] ?? null;
        if ($i === null) {
            return null;
        }
        if (($g['stagione'] ?? null) !== null) {
            return self::stagioneInCorso($g, $gestioneId, $perStampa, $senzaCifre);
        }
        $euro = fn (int $c) => '€ '.number_format($c / 100, 2, ',', '.');
        $cifre = ($senzaCifre ? '. ' : ': spesi '.$euro((int) $i['spesi']).', chiesti '.$euro((int) $i['chiesti']).'. ').'Il conguaglio si propone quando l\'opera è finita';
        // Coda 1037: i lavori senza la fine sono in corso finché non si chiudono. Nella scheda il titolo «Lavori in corso» sta accanto al nome, e la frase
        // dice le cifre e il gesto; la stampa resta com'era.
        $frase = $i['data_fine'] === null
            ? ($perStampa ? 'Opera in corso'.$cifre.'.'
                : ($senzaCifre ? '' : 'Spesi '.$euro((int) $i['spesi']).', chiesti '.$euro((int) $i['chiesti']).'. ').'Il conguaglio si propone quando '
                    .($fermo ? 'i lavori sono chiusi.' : 'chiudi i lavori.'))
            : 'Opera in corso fino al '.CarbonImmutable::parse($i['data_fine'])->format('d/m/Y').$cifre.'.'
                // Una gestione non legata all'esercizio in cui finisce lì non c'è: il conguaglio non si proporrebbe mai.
                .($perStampa || ($i['da_agganciare'] ?? null) === null ? ''
                    : ' La gestione non è in «'.$i['da_agganciare']['nome'].'», dove i lavori finiscono: '.($i['da_agganciare']['in_corso']
                        ? 'portala lì con «Aggancia al '.$i['da_agganciare']['anni'].'», nell\'elenco delle gestioni, e il conguaglio si propone nel suo rendiconto.'
                        : 'lì il conguaglio non si propone.'));

        // `senza_data_fine`: la scheda offre «Chiudi i lavori»; `lavori_in_corso`: il titolo accanto al nome, anche nella pagina di un anno fermo.
        return ['frase' => $frase, 'gestione_id' => $gestioneId, 'senza_data_fine' => $i['data_fine'] === null && ! $fermo, 'lavori_in_corso' => $i['data_fine'] === null,
            'sposta_data_fine' => false, 'spesi' => (int) $i['spesi'], 'chiesti' => (int) $i['chiesti']];
    }

    /** Il nome di un esercizio come lo dicono le frasi della stagione: «Esercizio 2026» è «2026», «Esercizio 2026/27» è «2026/27». */
    public static function annoBreve(string $nome): string
    {
        $breve = trim((string) preg_replace('/^esercizio\s+/iu', '', $nome));

        return $breve === '' ? $nome : $breve;
    }

    /**
     * La stagione in corso (Coda 984, decisioni 1191, 1269, 1282): a un'ordinaria a cavallo di due esercizi non si propone niente finché non è finita. La
     * frase **ferma** (per le stampe e per le versioni, `$perStampa`) ha solo cifre che non cambiano con il giorno: «Stagione in corso fino al 15/04/2027: nel
     * 2026 spesi € 1.800,00, chiesti € 6.000,00. Il conguaglio è nel rendiconto 2027.» Quella della scheda non ripete il titolo (la pagina lo mette accanto al
     * nome) e dice che cosa fare se il conguaglio non ha un rendiconto in cui proporsi. La cifra «a oggi» non c'è: la aggiunge {@see conLaCifraAOggi()}.
     *
     * @return array<string,mixed>
     */
    private static function stagioneInCorso(array $g, int $gestioneId, bool $perStampa, bool $senzaCifre = false): array
    {
        $i = $g['in_corso'];
        $s = $g['stagione'];
        $euro = fn (int $c) => '€ '.number_format($c / 100, 2, ',', '.');
        $nomi = array_map(fn (string $n) => self::annoBreve($n), (array) ($s['esercizi'] ?? []));
        $quando = $nomi === [] ? '' : (count($nomi) === 1 ? 'nel '.$nomi[0] : 'fino al '.end($nomi));
        $dove = ($s['esercizio_della_fine'] ?? null) === null ? 'nel rendiconto in cui la stagione finisce' : 'nel rendiconto '.self::annoBreve((string) $s['esercizio_della_fine']);
        $cifre = ($quando === '' ? '' : $quando.' ').'spesi '.$euro((int) $i['spesi']).', chiesti '.$euro((int) $i['chiesti']).'. Il conguaglio è '.$dove.'.';
        $frase = $perStampa ? self::titoloDellaStagione($s).($senzaCifre ? '. Il conguaglio è '.$dove.'.' : ': '.$cifre) : ucfirst($cifre);
        if (! $perStampa) {
            if (($s['esercizio_della_fine'] ?? null) === null) {
                $frase .= ' Nessun esercizio contiene il giorno di fine della stagione: correggi la data di fine della gestione, o quella dell\'esercizio.';
            } elseif (($i['legata_alla_fine'] ?? true) === false) {
                // Una gestione non legata all'esercizio in cui finisce lì non c'è: il conguaglio non si proporrebbe mai (scettico M8).
                $frase .= ' La gestione non è legata a «'.$s['esercizio_della_fine'].'», dove la stagione finisce: agganciala a quell\'esercizio dall\'elenco delle gestioni, e il conguaglio si propone nel suo rendiconto.';
            }
        }

        return ['frase' => $frase, 'gestione_id' => $gestioneId, 'senza_data_fine' => false, 'sposta_data_fine' => false, 'spesi' => (int) $i['spesi'], 'chiesti' => (int) $i['chiesti']];
    }

    /** «Stagione in corso fino al 15/04/2027», «Stagione finita il 15/04/2027»: il titolo accanto al nome della gestione. */
    public static function titoloDellaStagione(array $s): string
    {
        $fine = CarbonImmutable::parse($s['al'])->format('d/m/Y');

        return ($s['stato'] ?? '') === 'in_corso' ? 'Stagione in corso fino al '.$fine : 'Stagione finita il '.$fine;
    }

    /**
     * La frase della stagione in corso sul foglio della persona (decisione 1283): solo la frase, senza la cifra «a oggi», che cambia ogni giorno e su un
     * foglio sembra un conguaglio. Lo stesso l'opera straordinaria in corso: senza la frase il foglio direbbe «nessuna spesa» di un'opera che ne ha.
     * Null se la gestione non è in corso.
     */
    public static function fraseDelFoglio(array $g): ?string
    {
        if (($g['in_corso'] ?? null) === null) {
            return null;
        }
        $niente = ': adesso non c\'è niente da versare né da ricevere, oltre alle rate.';
        if (($g['stagione'] ?? null) === null) {
            $fine = $g['in_corso']['data_fine'] ?? null;

            return 'Opera in corso'.($fine === null ? '' : ' fino al '.CarbonImmutable::parse($fine)->format('d/m/Y')).'. Il conguaglio si propone quando l\'opera è finita'.$niente;
        }
        $s = $g['stagione'];
        $dove = ($s['esercizio_della_fine'] ?? null) === null ? 'nel rendiconto in cui la stagione finisce' : 'nel rendiconto '.self::annoBreve((string) $s['esercizio_della_fine']);

        return self::titoloDellaStagione($s).'. Il conguaglio sarà '.$dove.$niente;
    }

    /**
     * L'opera finita in questo esercizio su più esercizi: il conguaglio è sull'intera gestione, e la frase dice con quali esercizi. Una stagione finita
     * (Coda 984): «Stagione finita il 15/04/2027. Il conguaglio è sull'intera stagione: le spese e le rate di «2026» e «2027» (nel 2026 € 1.800,00).»; con i
     * millesimi cambiati fra un anno e l'altro (`$millesimiCambiati`) anche che ogni anno è diviso con i suoi.
     */
    public static function operaFinita(array $g, ?string $millesimiCambiati = null, bool $senzaCifre = false): ?string
    {
        $f = $g['opera_finita'] ?? null;
        if ($f === null) {
            return null;
        }
        $euro = fn (int $c) => '€ '.number_format($c / 100, 2, ',', '.');
        if (($g['stagione'] ?? null) !== null) {
            $prima = array_map(fn (string $n) => self::annoBreve($n), $f['esercizi_prima']);
            $ultimo = self::annoBreve((string) (end($g['stagione']['esercizi']) ?: ''));
            $tutti = [...array_map(fn (string $n) => '«'.$n.'»', $prima), '«'.$ultimo.'»'];
            $dettaglio = $senzaCifre ? '' : (count($prima) === 1 ? ' (nel '.$prima[0].' '.$euro((int) $f['spese_esercizi_prima']).')' : ' (negli esercizi prima '.$euro((int) $f['spese_esercizi_prima']).')');

            return 'Stagione finita il '.CarbonImmutable::parse($f['data_fine'])->format('d/m/Y').'. Il conguaglio è sull\'intera stagione: le spese e le rate di '
                .implode(' e ', [implode(', ', array_slice($tutti, 0, -1)), end($tutti)]).$dettaglio.'.'.($millesimiCambiati === null ? '' : ' '.$millesimiCambiati);
        }
        $nomi = array_map(fn (string $n) => '«'.$n.'»', $f['esercizi_prima']);

        return 'Opera finita il '.CarbonImmutable::parse($f['data_fine'])->format('d/m/Y').': il conguaglio è sull\'intera gestione, con le spese e le quote di '
            .implode(', ', $nomi).' e di questo esercizio'.($senzaCifre ? '' : ' (le spese degli esercizi prima: € '.number_format(((int) $f['spese_esercizi_prima']) / 100, 2, ',', '.').')').'.'
            .($millesimiCambiati === null ? '' : ' '.$millesimiCambiati);
    }

    /**
     * La nota di ogni gestione per la stampa delle sole persone scelte: la stessa della stampa intera, senza lo speso e il chiesto, che sono di tutto il
     * condominio e accanto al nome di una persona si leggerebbero come suoi.
     *
     * @return array<int,?string>  id della gestione → la nota
     */
    public function noteSenzaCifre(array $letto): array
    {
        $note = [];
        $esercizio = Esercizio::find((int) ($letto['esercizio_id'] ?? 0));
        foreach ($letto['gestioni'] as $gid => $g) {
            $cambiati = $esercizio === null ? null : $this->millesimiDiversi($g, (int) $gid, $esercizio);
            $inCorso = self::operaInCorso($g, (int) $gid, true, true);
            $note[(int) $gid] = ($esercizio === null ? $inCorso : $this->conIMillesimiDellaDelibera($inCorso, $g, (int) $gid, $esercizio))['frase'] ?? self::operaFinita($g, $cambiati, true);
        }

        return $note;
    }

    /**
     * Gli sfori coperti da un fondo, per gestione: la copertura indicata sulla fattura dell'esercizio (`fattura_coperture`, il fondo di riserva) e, se è
     * già eseguita con un giroconto dal fondo, che il fondo ha già pagato e che i condòmini li rimettono con il conguaglio lordo (al fondo tornano con un
     * giroconto, che il programma non fa da solo); e la cifra al netto della copertura. Il conguaglio resta lordo: se usare il fondo lo decide l'assemblea.
     *
     * @return array<int, list<string>>
     */
    public function copertureDaiFondi(Esercizio $esercizio): array
    {
        // La nota dello storno (che ricopia la copertura col segno meno) non è una spesa: fuori, come fanno la tesoreria e i giroconti. Le note dello
        // storno con i due segni che le riconoscono, anche le più vecchie senza la loro chiave. La fattura stornata è fuori solo quando lo storno è
        // in questo esercizio (con la nota, le due scritture si annullano): stornata in un esercizio dopo, la sua spesa resta nel suo conguaglio, e la
        // frase sulla copertura resta con lei.
        $noteDelloStorno = PagamentoFornitoreService::idNoteNateDaStorno((int) $esercizio->condominio_id);
        $stornateQui = $this->stornateInQuestoEsercizio($esercizio);
        $righe = DB::table('fattura_coperture as fc')->join('fatture_passive as fp', 'fp.id', '=', 'fc.fattura_passiva_id')
            ->leftJoin('conti_contabili as cc', 'cc.id', '=', 'fc.fondo_id')
            ->where('fp.condominio_id', $esercizio->condominio_id)->where('fc.tipo_copertura', 'fondo_riserva')
            ->when($stornateQui !== [], fn ($q) => $q->whereNotIn('fp.id', $stornateQui))
            ->when($noteDelloStorno !== [], fn ($q) => $q->whereNotIn('fp.id', $noteDelloStorno))
            ->groupBy('fp.id', 'fp.numero_documento', 'cc.nome')
            ->orderBy('fp.id')
            ->get(['fp.id', 'fp.numero_documento', 'cc.nome as fondo', DB::raw('SUM(fc.importo) as importo'),
                DB::raw("SUM(CASE WHEN fc.stato = 'confermata' AND fc.scrittura_giroconto_id IS NOT NULL THEN fc.importo ELSE 0 END) as pagato")]);
        if ($righe->isEmpty()) {
            return [];
        }
        // La voce e la gestione dalle scritture di competenza della fattura in questo esercizio.
        $dove = DB::table('fattura_scrittura as fs')->join('scritture_contabili as sc', 'sc.id', '=', 'fs.scrittura_contabile_id')
            ->join('righe_scritture as rs', 'rs.scrittura_id', '=', 'sc.id')->join('conti as v', 'v.id', '=', 'rs.voce_spesa_id')
            ->whereIn('fs.fattura_passiva_id', $righe->pluck('id')->all())->where('fs.tipo', 'competenza')->whereNull('sc.deleted_at')->where('sc.esercizio_id', $esercizio->id)
            ->distinct()->get(['fs.fattura_passiva_id', 'sc.gestione_id', 'v.nome'])->groupBy('fattura_passiva_id');
        $euro = fn (int $c) => '€ '.number_format($c / 100, 2, ',', '.');
        $esito = [];
        foreach ($righe as $r) {
            if ((int) $r->importo === 0 || ! isset($dove[$r->id])) {
                continue;
            }
            $fondo = '«'.((string) ($r->fondo ?? 'fondo')).'»';
            $voci = $dove[$r->id]->pluck('nome')->unique()->implode(', ');
            $frase = $voci.': la fattura n. '.$r->numero_documento.' indica la copertura dello sforo con il fondo '.$fondo.', '.$euro((int) $r->importo).'. '
                .((int) $r->pagato !== 0
                    ? 'Il fondo ha già pagato '.$euro((int) $r->pagato).'. Se l\'assemblea approva il conguaglio lordo, i condòmini li rimettono e tornano al fondo con un '
                        .'giroconto dalla banca; se lo approva al netto, il fondo resta com\'è.'
                    : 'Il conguaglio è lordo: se usare il fondo lo decide l\'assemblea quando approva.')
                // L'altra cifra, per l'assemblea che sceglie: il conguaglio del condominio al netto della copertura.
                .' Al netto della copertura il conguaglio del condominio sarebbe '.$euro((int) $r->importo).' più basso.';
            $esito[(int) $dove[$r->id]->first()->gestione_id][] = $frase;
        }

        return $esito;
    }

    /**
     * Le fatture stornate del condominio il cui storno è in questo esercizio: la scrittura della nota dello storno (`dati_extra.stornata_da_id`)
     * dell'esercizio, oppure nessuna nota da leggere (i dati più vecchi: fuori come prima). Le note si leggono in PHP, non con un confronto JSON in SQL.
     *
     * @return list<int>
     */
    private function stornateInQuestoEsercizio(Esercizio $esercizio): array
    {
        $notaDi = [];
        $senzaNota = [];
        foreach (DB::table('fatture_passive')->where('condominio_id', $esercizio->condominio_id)->where('stato_pagamento', 'stornata')->get(['id', 'dati_extra']) as $f) {
            $extra = is_string($f->dati_extra) ? json_decode($f->dati_extra, true) : (array) ($f->dati_extra ?? []);
            if (is_array($extra) && ! empty($extra['stornata_da_id'])) {
                $notaDi[(int) $f->id] = (int) $extra['stornata_da_id'];
            } else {
                $senzaNota[] = (int) $f->id;
            }
        }
        $esercizioDellaNota = $notaDi === [] ? [] : DB::table('fattura_scrittura as fs')->join('scritture_contabili as sc', 'sc.id', '=', 'fs.scrittura_contabile_id')
            ->whereIn('fs.fattura_passiva_id', array_values($notaDi))->where('fs.tipo', 'competenza')->whereNull('sc.deleted_at')
            ->pluck('sc.esercizio_id', 'fs.fattura_passiva_id')->all();

        $esito = $senzaNota;
        foreach ($notaDi as $id => $nota) {
            if (! isset($esercizioDellaNota[$nota]) || (int) $esercizioDellaNota[$nota] === (int) $esercizio->id) {
                $esito[] = $id;
            }
        }

        return $esito;
    }

    /** Una riga per persona e unità di una gestione, con le note per l'amministratore (non in stampa). */
    /**
     * L'esercizio con le date della stagione: per contare i giorni delle persone sul periodo intero. Una copia, mai salvata.
     *
     * @param  array{dal:string, al:string}  $stagione
     */
    private static function finestraDellaStagione(Esercizio $esercizio, array $stagione): Esercizio
    {
        $finestra = $esercizio->replicate();
        $finestra->id = $esercizio->id;
        $finestra->exists = true;
        $finestra->data_inizio = $stagione['dal'];
        $finestra->data_fine = $stagione['al'];

        return $finestra;
    }

    /**
     * Quanto di una riga della stagione finita viene da ogni anno: il nome breve dell'esercizio e la sua parte delle voci. Vuoto se la gestione non è una
     * stagione finita su più anni, o se le parti non fanno la cifra della riga (il già versato dell'unità è tolto dalla riga e non dall'anno: dirle
     * affiancate direbbe una somma che non torna).
     *
     * @return list<array{nome:string, importo:int}>
     */
    public static function anniDellaRiga(array $g, int $aid, int $iid, ?int $totale): array
    {
        $anni = $g['anni'] ?? [];
        if (count($anni) < 2 || $totale === null) {
            return [];
        }
        $elenco = [];
        foreach ($anni as $anno) {
            $elenco[] = ['nome' => self::annoBreve((string) $anno['nome']), 'importo' => (int) array_sum($anno['persone'][$aid][$iid] ?? [])];
        }

        return array_sum(array_column($elenco, 'importo')) === $totale ? $elenco : [];
    }

    /**
     * Una cella del consuntivo per tabella di una stagione finita: una riga per anno, con i millesimi di quell'anno e la sua parte. Vuoto se la gestione non
     * è una stagione su più anni, se la lettura di un anno non ha la spesa per tabella, o se le parti non fanno la cifra della cella.
     *
     * @return list<array{nome:string, quota:mixed, importo:int}>
     */
    public static function anniDellaCella(array $g, int $aid, int $iid, int $tid, int $totale): array
    {
        $anni = $g['anni'] ?? [];
        if (count($anni) < 2) {
            return [];
        }
        $elenco = [];
        foreach ($anni as $anno) {
            $pt = $anno['per_tabella'] ?? null;
            if ($pt === null) {
                return [];
            }
            $elenco[] = ['nome' => self::annoBreve((string) $anno['nome']), 'quota' => $pt['millesimi'][$tid][$iid] ?? null, 'importo' => (int) ($pt['righe'][$aid][$iid][$tid] ?? 0)];
        }

        return array_sum(array_column($elenco, 'importo')) === $totale ? $elenco : [];
    }

    /** Alla frase dell'opera finita prima, con delle spese scritte qui, quella sui millesimi con cui si dividono se non sono quelli di questo esercizio. */
    private function conIMillesimiDellaDelibera(?array $inCorso, array $g, int $gestioneId, Esercizio $esercizio): ?array
    {
        if ($inCorso === null || ($g['stagione'] ?? null) !== null || (int) ($g['finita_prima']['speso_esercizio'] ?? 0) === 0) {
            return $inCorso;
        }
        $diversi = $this->millesimiDellaDelibera($gestioneId, $esercizio);

        return $diversi === null ? $inCorso : ['frase' => $inCorso['frase'].' '.$diversi] + $inCorso;
    }

    /** Per una stagione o un'opera finita, la frase sui millesimi che non sono gli stessi in tutti i suoi anni; null altrimenti. */
    private function millesimiDiversi(array $g, int $gestioneId, Esercizio $esercizio): ?string
    {
        if (($g['opera_finita'] ?? null) === null) {
            return null;
        }

        return ($g['stagione'] ?? null) !== null ? $this->millesimiCambiati($g, $gestioneId) : $this->millesimiDellaDelibera($gestioneId, $esercizio);
    }

    /**
     * Un'opera si divide tutta con i millesimi dell'anno della sua delibera (Coda 1039): se quelli di questo esercizio sono diversi, la scheda e la stampa lo
     * dicono, perché chi guarda la tabella di oggi non trova la sua quota. «I millesimi del 2027 sono diversi: l'opera è divisa con quelli del 2026, l'anno
     * della delibera.»
     */
    private function millesimiDellaDelibera(int $gestioneId, Esercizio $esercizio): ?string
    {
        $anno = DeliberaDellOpera::annoDeiMillesimi($gestioneId);
        if ($anno === null || $anno['id'] === (int) $esercizio->id) {
            return null;
        }
        $voci = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')->where('pc.gestione_id', $gestioneId)->pluck('conti.id')->map(fn ($id) => (int) $id)->all();
        $lettore = MillesimiDellEsercizio::per($esercizio, $gestioneId);
        $suoi = self::millesimiDelleVoci($lettore, $voci);
        if ($suoi == self::millesimiDelleVoci(MillesimiDellEsercizio::propri($esercizio, $gestioneId), $voci)) {
            return null;
        }
        // Una tabella ancora vuota nell'anno della delibera si legge dal primo anno in cui è compilata: la frase dice quello.
        $letti = array_unique(array_map(fn (int $t) => $lettore->esercizioDellaTabella($t), array_keys($suoi)));
        $altro = array_values(array_filter($letti, fn (?int $e) => $e !== null && $e !== $anno['id']))[0] ?? null;

        return 'I millesimi del '.self::annoBreve((string) $esercizio->nome).' sono diversi: l\'opera è divisa con quelli del '
            .self::annoBreve((string) Esercizio::whereKey($altro ?? $anno['id'])->value('nome')).', '
            .($altro !== null ? 'il primo anno in cui la tabella era compilata' : ($anno['perche'] === 'fine' ? 'l\'anno in cui è finita' : 'l\'anno della delibera')).'.';
    }

    /**
     * I valori delle tabelle delle voci date, come li dà un lettore.
     *
     * @param  list<int>  $voci
     * @return array<int, array<int, ?float>> tabella => immobile => millesimi, null se escluso
     */
    private static function millesimiDelleVoci(MillesimiDellEsercizio $lettore, array $voci): array
    {
        $tabelle = [];
        foreach ($lettore->legami($voci) as $legami) {
            foreach ($legami as $l) {
                $tabelle[(int) $l->tabella_id] = true;
            }
        }
        $esito = [];
        foreach ($lettore->valori(array_keys($tabelle)) as $tid => $righe) {
            foreach ($righe as $iid => $q) {
                $esito[$tid][$iid] = $q['escluso'] ? null : (float) $q['valore'];
            }
        }

        return $esito;
    }

    /**
     * Se i millesimi della stagione sono cambiati da un anno all'altro, la frase («I millesimi sono cambiati dal 2027: il 2026 è diviso con i suoi.»); null
     * se sono gli stessi. Si leggono le tabelle delle voci della gestione com'erano in ogni esercizio della stagione.
     */
    private function millesimiCambiati(array $g, int $gestioneId): ?string
    {
        $ids = array_keys($g['anni'] ?? []);
        if (count($ids) < 2) {
            return null;
        }
        $voci = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')->where('pc.gestione_id', $gestioneId)->pluck('conti.id')->map(fn ($id) => (int) $id)->all();
        $esercizi = Esercizio::whereIn('id', $ids)->orderBy('data_inizio')->get();
        $prima = null;
        foreach ($esercizi as $e) {
            $adesso = self::millesimiDelleVoci(MillesimiDellEsercizio::per($e, $gestioneId), $voci);
            if ($prima !== null && $prima[1] != $adesso) {
                return 'I millesimi sono cambiati dal '.self::annoBreve((string) $e->nome).': il '.self::annoBreve((string) $prima[0]->nome).' è diviso con i suoi.';
            }
            $prima = [$e, $adesso];
        }

        return null;
    }

    /**
     * La cifra «a oggi» delle stagioni in corso, per la scheda (decisione 1269): quanto toccherebbe a ognuno con le spese scritte fino a oggi, contro le rate
     * emesse. Solo qui: non entra nelle stampe, nei fogli né nelle versioni del rendiconto, perché cambia ogni giorno (1283). Per un'unità con un passaggio
     * nella stagione c'è il perché al posto della cifra. Con le cifre la frase della scheda dice lo speso finora e le rate emesse.
     *
     * @param  array<string,mixed>  $scheda  il risultato di {@see righe()}
     * @return array<string,mixed>
     */
    public function conLaCifraAOggi(array $scheda, Esercizio $esercizio, ?string $oggi = null): array
    {
        $oggi ??= DateHelper::oggiUtente();
        $euro = fn (int $c) => '€ '.number_format($c / 100, 2, ',', '.');
        foreach ($scheda['gestioni'] as $i => $g) {
            if (($g['stagione']['stato'] ?? null) !== 'in_corso' || ($g['in_corso'] ?? null) === null) {
                continue;
            }
            $gestione = \App\Models\Gestione::find($g['id']);
            $cifra = $gestione === null ? null : app(StagioneAOggi::class)->per($gestione, $esercizio, $oggi);
            if ($cifra === null) {
                continue;
            }
            $iids = [];
            foreach ($cifra['persone'] as $perUnita) {
                foreach (array_keys($perUnita) as $iid) {
                    $iids[(int) $iid] = true;
                }
            }
            $nomi = $cifra['persone'] === [] ? [] : Anagrafica::whereIn('id', array_keys($cifra['persone']))->pluck('nome', 'id')->all();
            $nomiUnita = $iids === [] ? [] : Immobile::whereIn('id', array_keys($iids))->get()->mapWithKeys(fn (Immobile $u) => [(int) $u->id => (string) $u->etichetta])->all();
            $righe = [];
            $emesse = 0;
            foreach ($cifra['persone'] as $aid => $perUnita) {
                foreach ($perUnita as $iid => $x) {
                    $emesse += (int) $x['emesse'];
                    $d = $x['differenza'];
                    $righe[] = ['anagrafica_id' => (int) $aid, 'nome' => (string) ($nomi[$aid] ?? ''), 'immobile_id' => (int) $iid, 'unita' => $nomiUnita[$iid] ?? null,
                        'spese' => (int) $x['spese'], 'emesse' => (int) $x['emesse'], 'differenza' => $d,
                        'frase' => $d === null ? 'Non c\'è la cifra: l\'unità ha cambiato titolare.'
                            : ($d < 0 ? $euro(-$d).' di credito' : ($d > 0 ? $euro($d).' da versare' : $euro(0)))];
                }
            }
            usort($righe, fn ($a, $b) => [mb_strtolower($a['nome']), (string) $a['unita']] <=> [mb_strtolower($b['nome']), (string) $b['unita']]);
            $scheda['gestioni'][$i]['stagione']['a_oggi'] = ['al' => $cifra['al'], 'giorno' => CarbonImmutable::parse($cifra['al'])->format('d/m/Y'), 'speso' => (int) $cifra['speso'],
                'emesse' => $emesse, 'righe' => $righe, 'nota' => 'Solo per sapere: non si riporta e non si paga.'];
            // La cifra sta nella riga della persona, accanto alla sua posizione: ogni persona si legge una volta sola.
            $scheda['gestioni'][$i]['righe'] = self::conLaCifraNelleRighe($g['righe'] ?? [], $righe);
            // La frase della scheda guarda a oggi: lo speso finora e le rate emesse sul totale delle rate (decisione 1269). Gli avvisi della gestione (data da
            // correggere, gestione non legata) restano dopo la frase.
            $s = $g['stagione'];
            $dove = ($s['esercizio_della_fine'] ?? null) === null ? 'nel rendiconto in cui la stagione finisce' : 'nel rendiconto '.self::annoBreve((string) $s['esercizio_della_fine']);
            $avvisi = preg_match('/(Nessun esercizio contiene.*|La gestione non è legata.*)$/u', (string) $g['in_corso']['frase'], $m) ? ' '.$m[1] : '';
            $scheda['gestioni'][$i]['stagione']['a_oggi']['dove'] = 'Il conguaglio della stagione è '.$dove.'.'.$avvisi;
            $scheda['gestioni'][$i]['in_corso']['frase'] = 'Spesi finora '.$euro((int) $cifra['speso']).'. Rate emesse '.$euro($emesse).' su '.$euro((int) $g['in_corso']['chiesti'])
                .'. Il conguaglio della stagione è '.$dove.'.'.$avvisi;
        }

        return $scheda;
    }

    /**
     * Le righe della gestione con `a_oggi` (spese, rate emesse, differenza): quella della persona sull'unità. Chi ha una parte della spesa e nessuna riga (nessuna
     * rata né saldo) ha la sua, a zero; il subtotale di chi ha più unità ha la somma, senza la differenza se manca a una.
     *
     * @param  list<array<string,mixed>>  $righe  con i subtotali
     * @param  list<array<string,mixed>>  $aOggi  le righe della cifra a oggi
     * @return list<array<string,mixed>>
     */
    private static function conLaCifraNelleRighe(array $righe, array $aOggi): array
    {
        $perChiave = [];
        foreach ($aOggi as $x) {
            $perChiave[$x['anagrafica_id'].'|'.$x['immobile_id']] = $x;
        }
        $fuori = [];
        foreach ($righe as $r) {
            if ($r['subtotale']) {
                continue;
            }
            $chiave = $r['anagrafica_id'].'|'.$r['immobile_id'];
            $x = $perChiave[$chiave] ?? null;
            unset($perChiave[$chiave]);
            $fuori[] = $r + ['a_oggi' => $x === null ? null : ['spese' => $x['spese'], 'emesse' => $x['emesse'], 'differenza' => $x['differenza']]];
        }
        foreach ($perChiave as $x) {
            $fuori[] = ['anagrafica_id' => $x['anagrafica_id'], 'nome' => $x['nome'], 'immobile_id' => $x['immobile_id'], 'unita' => $x['unita'], 'giorni' => null, 'giorni_per_ruolo' => [],
                'a' => 0, 'personali' => 0, 'b' => 0, 'b_non_emesse' => 0, 'non_emesse' => 0, 'conguaglio' => 0, 'posizione' => 0, 'fuori' => 0, 'saldo' => 0, 'non_disponibile' => null,
                'note' => [], 'subtotale' => false, 'in_corso' => true, 'anni' => [], 'a_oggi' => ['spese' => $x['spese'], 'emesse' => $x['emesse'], 'differenza' => $x['differenza']]];
        }
        $fuori = self::conSubtotali($fuori);
        foreach ($fuori as $i => $r) {
            if (! $r['subtotale']) {
                continue;
            }
            $sue = array_column(array_filter($fuori, fn ($y) => ! $y['subtotale'] && $y['anagrafica_id'] === $r['anagrafica_id'] && $y['a_oggi'] !== null), 'a_oggi');
            $differenze = array_column($sue, 'differenza');
            $fuori[$i]['a_oggi'] = $sue === [] ? null : ['spese' => (int) array_sum(array_column($sue, 'spese')), 'emesse' => (int) array_sum(array_column($sue, 'emesse')),
                'differenza' => in_array(null, $differenze, true) ? null : (int) array_sum($differenze)];
        }

        return $fuori;
    }

    private function riga(int $aid, int $iid, array $r, array $nomi, array $unita, array $giorni, bool $perStampa, array $nomiScritte = []): array
    {
        $euro = fn (int $c) => '€ '.number_format($c / 100, 2, ',', '.');
        $note = [];
        if (! $perStampa) {
            if (($r['b']['regolato'] ?? 0) !== 0) {
                $note[] = ($r['passaggio'] ?? null) === 'non_scritto'
                    ? 'Nelle quote '.$euro($r['b']['regolato']).' per il passaggio non scritto: la sua parte per giorni, letta dal registro; la posizione resta com\'è.'
                    : 'Nelle quote '.$euro($r['b']['regolato']).' della cifra del passaggio regolata fra le parti, letta dal registro del passaggio.';
            }
            if (($r['b']['coppie'] ?? 0) !== 0) {
                $note[] = 'Nelle quote '.$euro($r['b']['coppie']).' della coppia del passaggio.';
            }
            array_push($note, ...self::frasiDellEredita($r, $nomi));
            if (($r['avviso_anno_prima'] ?? null) !== null) {
                $note[] = $r['avviso_anno_prima']['frase'];
            }
            if ((int) ($r['gia_versato_non_usato']['questo_esercizio'] ?? 0) !== 0) {
                $note[] = 'Già versato registrato per questo esercizio e non usato dai suoi piani: '.$euro((int) $r['gia_versato_non_usato']['questo_esercizio'])
                    .'. Non entra nel conguaglio, e il programma non lo sposta da solo: che cosa farne lo decidi tu (per esempio con un piano che lo usa).';
            }
            if ((int) ($r['gia_versato_non_usato']['tutti_gli_esercizi'] ?? 0) !== 0) {
                $note[] = 'Già versato registrato per tutti gli esercizi e non usato dai piani di questo: '.$euro((int) $r['gia_versato_non_usato']['tutti_gli_esercizi'])
                    .'. Un piano di un altro esercizio può ancora usarlo; non entra nel conguaglio.';
            }
            if (($r['personali']['chieste_non_emesse'] ?? 0) !== 0) {
                $note[] = 'Spese personali chieste con rate non ancora emesse: '.$euro($r['personali']['chieste_non_emesse']).'.';
            }
            if ((int) ($r['gia_versato_da_decidere'] ?? 0) !== 0) {
                // Che cosa è cambiato, detto com'è: con il solo inquilino «titolare» manderebbe a cercare un passaggio di proprietà che non c'è.
                $note[] = self::conIlCambio('Già versato registrato per questa unità e non usato dai piani: '.$euro((int) $r['gia_versato_da_decidere']).'. L\'unità ha cambiato titolare: '
                    .'non è sul foglio di nessuno, a chi va lo decidi tu.', (string) ($r['gia_versato_da_decidere_perche'] ?? 'titolare'));
            }
            foreach ($r['passaggio_non_registrato'] ?? [] as $frase) {
                $note[] = $frase.' Se chi è entrato lo è dalla vendita, correggi la sua data di inizio dalla pagina dei titolari dell\'unità.';
            }
            if (($r['personali_non_tornano'] ?? null) !== null) {
                $note[] = self::frasePersonaliNonTornano($r['personali_non_tornano']);
            }
            foreach ($r['competenze_scritte'] ?? [] as $c) {
                $note[] = ($nomiScritte[$c['conto_id']] ?? 'Una voce').': '.self::giorni($c['dal'], $c['al'], (int) ($c['spese'] ?? 1)).', '.$euro((int) $c['unita']).' su questa unità, '
                    .$euro((int) $c['importo']).' a questa persona: '.self::comeScritto($c).'.';
            }
        }

        return [
            'anagrafica_id' => $aid, 'nome' => (string) ($nomi[$aid] ?? ''), 'immobile_id' => $iid, 'unita' => $unita[$iid] ?? null,
            // I giorni di chi ha avuto l'unità per una parte dell'anno; con più ruoli sull'unità, quelli di ogni ruolo ({@see giorniDellaRiga()}).
            'giorni' => $giorni[$aid][$iid]['giorni'] ?? null, 'giorni_per_ruolo' => $giorni[$aid][$iid]['giorni_per_ruolo'] ?? [],
            'a' => (int) $r['a'], 'personali' => (int) $r['personali']['non_chieste'], 'b' => $r['b']['totale'], 'b_non_emesse' => (int) $r['b']['di_cui_non_emesse'],
            // Le rate non ancora emesse dei piani dell'esercizio (la spesa delle quote, anche personale): il saldo non le comprende ancora.
            'non_emesse' => (int) $r['b']['di_cui_non_emesse'] + (int) ($r['personali']['chieste_non_emesse'] ?? 0),
            'conguaglio' => $r['conguaglio'], 'posizione' => (int) $r['posizione'], 'fuori' => (int) $r['fuori_dalle_rate'], 'saldo' => $r['saldo'],
            'non_disponibile' => $r['non_disponibile'], 'note' => $note, 'subtotale' => false, 'in_corso' => (bool) ($r['in_corso'] ?? false),
        ] + ($perStampa && ($r['agli_eredi'] ?? []) !== [] ? ['comprende' => self::frasiDellEredita($r, $nomi)] : []);
    }

    /**
     * Il conguaglio del defunto passato agli eredi con «Arretrato agli eredi» (decisione 1664), detto sulla riga del defunto e su quella di ogni erede.
     *
     * @param  array<string,mixed>  $r  la riga del consuntivo per persona
     * @param  array<int,string>  $nomi  persona => nome; chi manca si legge dall'anagrafica
     * @return list<string>
     */
    public static function frasiDellEredita(array $r, array $nomi = []): array
    {
        $cifra = fn (int $c) => $c < 0 ? 'un credito di '.MoneyHelper::format(-$c) : MoneyHelper::format($c);
        $frasi = [];
        foreach ($r['agli_eredi']['riceve'] ?? [] as $defunto => $importo) {
            $frasi[] = $importo === 0 ? null : 'Comprende '.$cifra((int) $importo).' del conguaglio di '.($nomi[$defunto] ?? (string) Anagrafica::whereKey((int) $defunto)->value('nome')).', passato agli eredi con l\'arretrato.';
        }
        if (($r['agli_eredi']['passa'] ?? 0) !== 0) {
            $frasi[] = 'Il conguaglio di questa unità, '.$cifra((int) $r['agli_eredi']['passa']).', passa agli eredi con l\'arretrato: la posizione si chiude.';
        }

        return array_values(array_filter($frasi));
    }

    /**
     * Per chi ha le rate, la parte dell'inquilino senza rate che il suo conguaglio comprende, per il foglio della persona e per la stampa per persona:
     * «Comprende € 190,55 di Nora: li rimborsa con il prospetto.», con «Non rimborsa» «…, regolati fra voi.»; con «Al condominio» niente. La nota
     * dell'amministratore non si stampa.
     *
     * @param  array<int, array<string,mixed>>  $senza  `conduttori_senza_rate` dell'unità: [inquilino => …]
     * @return list<string>
     */
    public static function frasiComprese(array $senza, int $aid): array
    {
        $frasi = [];
        foreach ($senza as $inquilinoId => $s) {
            $importo = (int) ($s['a_chi'][$aid] ?? 0);
            if ($importo === 0 || ($s['scelta'] ?? null) === SceltaInquilinoSenzaRate::AL_CONDOMINIO) {
                continue;
            }
            $nome = (string) (Anagrafica::query()->whereKey((int) $inquilinoId)->value('nome') ?? '');
            $fraVoi = ($s['scelta'] ?? null) === SceltaInquilinoSenzaRate::FRA_LORO;
            // Con la parte a credito non c'è niente da rimborsare: il credito è dell'inquilino.
            $frasi[] = $importo < 0
                ? sprintf($fraVoi ? 'Comprende un credito di %s di %s, regolato fra voi.' : 'Comprende un credito di %s che spetta a %s.', MoneyHelper::format(-$importo), $nome)
                : sprintf($fraVoi ? 'Comprende %s di %s, regolati fra voi.' : 'Comprende %s di %s: li rimborsa con il prospetto.', MoneyHelper::format($importo), $nome);
        }

        return $frasi;
    }

    /**
     * Sulla stampa per persona, la frase di {@see frasiComprese()} sotto la riga di chi ha le rate (`comprende`).
     *
     * @param  list<array<string,mixed>>  $righe
     * @param  array<int, array<int, array<string,mixed>>>  $senza  `conduttori_senza_rate` della gestione: [immobile][inquilino]
     * @return list<array<string,mixed>>
     */
    private function conLaParteCompresa(array $righe, array $senza): array
    {
        foreach ($righe as $i => $r) {
            $frasi = isset($senza[$r['immobile_id']]) ? self::frasiComprese($senza[$r['immobile_id']], (int) $r['anagrafica_id']) : [];
            if ($frasi !== []) {
                $righe[$i]['comprende'] = [...$frasi, ...($r['comprende'] ?? [])];
            }
        }

        return $righe;
    }

    /**
     * La riga dell'inquilino senza rate sotto la riga di chi ha la cifra: di chi ha le rate, o dell'inquilino con «Al condominio» (`senza_rate`, una per
     * inquilino), con la frase e i dati della finestra «Inquilino senza rate».
     *
     * @param  list<array<string,mixed>>  $righe
     * @param  array<int, array<int, array<string,mixed>>>  $senza  `conduttori_senza_rate` della gestione: [immobile][inquilino]
     * @param  array<string, array{inquilino_id:int, scelta:string}>  $nonSalvate  tutte quelle dell'esercizio, per «gestione|immobile|inquilino»
     * @return list<array<string,mixed>>
     */
    private function conISenzaRate(array $righe, array $senza, int $gestioneId, Esercizio $esercizio, array $nonSalvate): array
    {
        if ($senza === []) {
            return $righe;
        }
        $ids = array_fill_keys(array_column($nonSalvate, 'inquilino_id'), true);
        foreach ($senza as $perInquilino) {
            foreach ($perInquilino as $inq => $x) {
                $ids[$inq] = true;
                foreach ($x['chi_ha_le_rate'] as $chi) {
                    $ids[$chi] = true;
                }
            }
        }
        $nomi = Anagrafica::whereIn('id', array_keys($ids))->pluck('nome', 'id')->all();
        $chiuso = $esercizio->chiusoAllaScrittura();
        $fraseChiusa = $chiuso ? self::sceltaNellEsercizioChiuso($esercizio) : null;
        // La proposta degli anni dopo segue le scelte salvate qui: la finestra lo dice prima di salvare.
        $anniDopo = Esercizio::query()->where('condominio_id', $esercizio->condominio_id)->where('stato', 'aperto')
            ->whereDate('data_inizio', '>', $esercizio->data_inizio)->exists();
        $dove = [];
        foreach ($righe as $i => $r) {
            $dove[(int) $r['anagrafica_id'] . '|' . (int) $r['immobile_id']] = $i;
        }
        foreach ($senza as $iid => $perInquilino) {
            foreach ($perInquilino as $inq => $x) {
                $nome = (string) ($nomi[$inq] ?? '');
                $aChi = implode(', ', array_map(fn ($chi) => (string) ($nomi[$chi] ?? ''), $x['chi_ha_le_rate']));
                $dati = ['gestione_id' => $gestioneId, 'immobile_id' => (int) $iid, 'inquilino_id' => (int) $inq, 'inquilino' => $nome, 'a_chi' => $aChi,
                    'parte' => (int) $x['parte'], 'giorni' => (int) $x['giorni'], 'scelta' => $x['scelta'], 'salvata' => (bool) $x['salvata'],
                    'importo_inquilino' => (int) $x['importo_inquilino'], 'importo_salvato' => $x['importo_salvato'], 'nota' => $x['nota'], 'chiuso' => $chiuso, 'frase_chiusa' => $fraseChiusa, 'anni_dopo' => $anniDopo,
                    'altre_non_salvate' => array_values(array_map(fn (array $a) => ['nome' => (string) ($nomi[$a['inquilino_id']] ?? ''), 'scelta' => $a['scelta']],
                        array_diff_key($nonSalvate, [$gestioneId.'|'.$iid.'|'.$inq => true])))];
                // Per il piede della finestra: il conguaglio di chi ha le rate senza la parte che gli arriva dall'inquilino.
                $base = 0;
                foreach ($x['chi_ha_le_rate'] as $chi) {
                    $c = $righe[$dove[(int) $chi . '|' . (int) $iid] ?? -1]['conguaglio'] ?? null;
                    $base = $c === null || $base === null ? null : $base + (int) $c - (int) ($x['a_chi'][$chi] ?? 0);
                }
                $dati['base_a_chi'] = $base;
                $proposta = $x['salvata'] ? '' : ' (proposta)';
                // Chi ha la cifra: con «Al condominio» (o «Due importi» tutto all'inquilino) l'inquilino; altrimenti ognuno di chi ha le rate, con la sua parte.
                $destinatari = $x['a_chi'] === [] ? [(int) $inq => (int) $x['parte']] : $x['a_chi'];
                foreach ($destinatari as $chi => $cifra) {
                    $i = $dove[(int) $chi . '|' . (int) $iid] ?? null;
                    if ($i === null) {
                        continue;
                    }
                    $frase = 'Di cui '.((int) $cifra < 0 ? 'un credito di '.MoneyHelper::format(-(int) $cifra) : MoneyHelper::format((int) $cifra)).' di '.$nome.' (senza rate): '.match ((int) $cifra < 0 && $x['scelta'] !== SceltaInquilinoSenzaRate::AL_CONDOMINIO ? 'credito' : $x['scelta']) {
                        'credito' => 'spetta a '.$nome,
                        SceltaInquilinoSenzaRate::AL_CONDOMINIO => 'al condominio',
                        SceltaInquilinoSenzaRate::FRA_LORO => 'non li rimborsa, fra loro',
                        SceltaInquilinoSenzaRate::DUE_IMPORTI => (int) $x['importo_inquilino'] === (int) $x['parte'] ? 'al condominio'
                            : 'li rimborsa a '.$aChi.'; '.MoneyHelper::format((int) $x['importo_inquilino']).' al condominio',
                        default => 'li rimborsa a '.$aChi,
                    }.$proposta.'.';
                    $righe[$i]['senza_rate'][] = $dati + ['frase' => $frase];
                }
            }
        }

        return $righe;
    }

    /** «spesa del 15/03/2026», «spesa dal 01/03/2026 al 31/03/2026», o con più spese «2 spese dal 15/03/2026 al 10/09/2026». */
    public static function giorni(string $dal, string $al, int $spese = 1): string
    {
        $f = fn (string $d) => CarbonImmutable::parse($d)->format('d/m/Y');

        return $spese > 1 ? $spese.' spese dal '.$f($dal).' al '.$f($al) : ($dal === $al ? 'spesa del '.$f($dal) : 'spesa dal '.$f($dal).' al '.$f($al));
    }

    /** «a chi era titolare quel giorno, come scritto sulla fattura», o con più giorni e più fatture il plurale. */
    public static function comeScritto(array $c): string
    {
        return 'a chi era titolare '.($c['dal'] === $c['al'] ? 'quel giorno' : 'in quei giorni').', come scritto '.((int) ($c['spese'] ?? 1) > 1 ? 'sulle fatture' : 'sulla fattura');
    }

    /**
     * Le righe in ordine di nome e di unità, con il subtotale dopo le righe di chi ne ha più d'una: la somma delle sue righe, che restano. Una
     * riga non disponibile fa il subtotale non disponibile nelle colonne che non ha.
     */
    public static function conSubtotali(array $righe): array
    {
        usort($righe, fn ($a, $b) => [mb_strtolower($a['nome']), $a['anagrafica_id'], (string) $a['unita']] <=> [mb_strtolower($b['nome']), $b['anagrafica_id'], (string) $b['unita']]);
        $fuori = [];
        $perPersona = [];
        foreach ($righe as $r) {
            $perPersona[$r['anagrafica_id']][] = $r;
        }
        foreach ($perPersona as $aid => $sue) {
            array_push($fuori, ...$sue);
            if (count($sue) < 2) {
                continue;
            }
            $s = ['anagrafica_id' => $aid, 'nome' => 'Totale di '.$sue[0]['nome'], 'immobile_id' => null, 'unita' => count($sue).' unità', 'giorni' => null, 'giorni_per_ruolo' => [], 'non_disponibile' => null,
                'note' => [], 'subtotale' => true];
            foreach (['a', 'personali', 'b', 'b_non_emesse', 'non_emesse', 'conguaglio', 'posizione', 'fuori', 'saldo'] as $k) {
                $valori = array_column($sue, $k);
                $s[$k] = in_array(null, $valori, true) ? null : (int) array_sum($valori);
            }
            $fuori[] = $s;
        }

        return $fuori;
    }

    /**
     * I giorni di titolarità nell'esercizio di ogni persona su ogni unità, ruolo per ruolo (`RisolutoreTitolari::giorniDiTitolarita`, la regola del
     * motore): i giorni di più righe dello stesso ruolo si sommano, fino ai giorni dell'esercizio; quelli di ruoli diversi no, perché il motore divide
     * ogni voce ruolo per ruolo. L'inquilina tutto l'anno che compra l'unità dal 01/03 ha 365 giorni da inquilina e 306 da proprietaria, non 365.
     * Ogni ruolo con almeno un giorno, anche tutto l'anno (così chi legge sa se la persona ha più ruoli sull'unità), in ordine del primo giorno
     * delle sue righe.
     *
     * @param  list<int>  $iids
     * @return array<int, array<int, array<string,int>>> persona => unità => ruolo => giorni
     */
    public function giorniDiTitolarita(Esercizio $esercizio, array $iids): array
    {
        $periodo = PeriodoCompetenza::daEsercizio($esercizio);
        $tutti = $periodo->giorni();
        $risolutore = app(RisolutoreTitolari::class);
        $giorni = [];
        $primo = [];
        foreach (array_chunk($iids, 1000) as $ids) {
            // Le sole righe attive, come il motore (una riga spenta non partecipa).
            $righe = DB::table('anagrafica_immobile')->whereIn('immobile_id', $ids)->where('attivo', true)
                ->get(['id', 'anagrafica_id', 'immobile_id', 'tipologia', 'quota', 'attivo', 'data_inizio', 'data_fine']);
            foreach ($righe->groupBy(fn ($r) => $r->immobile_id.'|'.$r->tipologia) as $coppia) {
                foreach ($coppia as $r) {
                    $n = $risolutore->giorniDiTitolarita($r, $periodo, $coppia);
                    if ($n <= 0) {
                        continue;
                    }
                    [$aid, $iid, $ruolo] = [(int) $r->anagrafica_id, (int) $r->immobile_id, (string) $r->tipologia];
                    $giorni[$aid][$iid][$ruolo] = min($tutti, ($giorni[$aid][$iid][$ruolo] ?? 0) + $n);
                    $dal = substr((string) ($r->data_inizio ?? ''), 0, 10);
                    $primo[$aid][$iid][$ruolo] = min($primo[$aid][$iid][$ruolo] ?? $dal, $dal);
                }
            }
        }
        foreach ($giorni as $aid => $perUnita) {
            foreach ($perUnita as $iid => $perRuolo) {
                if (count($perRuolo) > 1) {
                    uksort($giorni[$aid][$iid], fn ($a, $b) => [$primo[$aid][$iid][$a], $a] <=> [$primo[$aid][$iid][$b], $b]);
                }
            }
        }

        return $giorni;
    }

    /**
     * I giorni che dice la riga di ogni persona su ogni unità ({@see giorniDellaRiga()}), solo per le righe che ne hanno da dire.
     *
     * @param  list<int>  $iids
     * @param  array<int, array<int, array<string,int>>>|null  $perRuolo  i giorni per ruolo già letti ({@see giorniDiTitolarita()}), se chi chiama li ha
     * @return array<int, array<int, array{giorni: ?int, giorni_per_ruolo: list<array{ruolo:string, giorni:int}>}>>
     */
    public function giorniDelleRighe(Esercizio $esercizio, array $iids, ?array $perRuolo = null): array
    {
        $tutti = PeriodoCompetenza::daEsercizio($esercizio)->giorni();
        $esito = [];
        foreach ($perRuolo ?? $this->giorniDiTitolarita($esercizio, $iids) as $aid => $perUnita) {
            foreach ($perUnita as $iid => $perRuolo) {
                $riga = self::giorniDellaRiga($perRuolo, $tutti);
                if ($riga['giorni'] !== null || $riga['giorni_per_ruolo'] !== []) {
                    $esito[$aid][$iid] = $riga;
                }
            }
        }

        return $esito;
    }

    /**
     * I giorni che dice la riga di una persona su un'unità, dai giorni dei suoi ruoli. Con un ruolo solo, `giorni`: i suoi giorni se non ha avuto
     * l'unità tutto l'anno, altrimenti null. Con più ruoli sulla stessa unità e almeno uno per una parte dell'anno, `giorni_per_ruolo`: i giorni di
     * ogni ruolo, con il ruolo, anche di quello tenuto tutto l'anno, perché la spesa della riga comprende la parte di ognuno; e `giorni` è null,
     * perché un numero solo direbbe che la sua parte è per quei giorni, e non lo è. Con più ruoli tutti per l'anno intero, niente.
     *
     * @param  array<string,int>  $perRuolo  ruolo => giorni nell'esercizio ({@see giorniDiTitolarita()})
     * @return array{giorni: ?int, giorni_per_ruolo: list<array{ruolo:string, giorni:int}>}
     */
    public static function giorniDellaRiga(array $perRuolo, int $tutti): array
    {
        if (count($perRuolo) <= 1) {
            $n = (int) (array_values($perRuolo)[0] ?? 0);

            return ['giorni' => $n > 0 && $n < $tutti ? $n : null, 'giorni_per_ruolo' => []];
        }
        if (array_filter($perRuolo, fn ($n) => $n > 0 && $n < $tutti) === []) {
            return ['giorni' => null, 'giorni_per_ruolo' => []];
        }
        $tuttiIRuoli = [];
        foreach ($perRuolo as $ruolo => $n) {
            if ($n > 0) {
                $tuttiIRuoli[] = ['ruolo' => (string) $ruolo, 'giorni' => (int) $n];
            }
        }

        return ['giorni' => null, 'giorni_per_ruolo' => $tuttiIRuoli];
    }

    /**
     * Il consuntivo per tabella, dalla lettura con `per_tabella`: per gestione, le tabelle con i loro millesimi, e una riga per unità e persona con la
     * spesa su ogni tabella, il già versato dell'unità tolto (una colonna sua, come nel preventivo) e il totale, che è A. In ordine di unità; i
     * totali per tabella e il totale della gestione.
     */
    public function perTabella(Condominio $condominio, Esercizio $esercizio, array $letto): array
    {
        $aids = [];
        $iids = [];
        foreach ($letto['persone'] as $perPersona) {
            foreach ($perPersona as $aid => $perUnita) {
                $aids[(int) $aid] = true;
                foreach (array_keys($perUnita) as $iid) {
                    $iids[(int) $iid] = true;
                }
            }
        }
        // Le unità del già versato non usato senza un titolare alla data: il loro nome, nella riga della gestione.
        foreach ($letto['gestioni'] as $g) {
            foreach (array_keys($g['gia_versato_non_usato_senza_titolare'] ?? []) as $iid) {
                $iids[$iid] = true;
            }
        }
        $nomi = [];
        foreach (array_chunk(array_keys($aids), 1000) as $ids) {
            $nomi += Anagrafica::whereIn('id', $ids)->pluck('nome', 'id')->all();
        }
        $unita = [];
        foreach (array_chunk(array_keys($iids), 1000) as $ids) {
            foreach (Immobile::whereIn('id', $ids)->get() as $i) {
                $unita[(int) $i->id] = ['etichetta' => (string) $i->etichetta, 'interno' => (string) ($i->interno ?? ''), 'nome' => (string) ($i->nome ?? '')];
            }
        }
        $perRuolo = $this->giorniDiTitolarita($esercizio, array_keys($iids));
        $giorni = $this->giorniDelleRighe($esercizio, array_keys($iids), $perRuolo);
        $sigle = ['proprietario' => 'P', 'nuda_proprietario' => 'NP', 'usufruttuario' => 'U', 'inquilino' => 'I'];
        $sigla = fn (string $ruolo) => $sigle[$ruolo] ?? strtoupper(substr($ruolo, 0, 1));

        $gestioni = [];
        foreach ($letto['gestioni'] as $gid => $g) {
            $pt = $letto['per_tabella'][$gid] ?? ['righe' => [], 'tabelle' => [], 'millesimi' => [], 'ruoli' => []];
            $tabelle = $pt['tabelle'];
            uasort($tabelle, fn ($a, $b) => strnatcasecmp($a['nome'], $b['nome']));
            $righe = [];
            $totali = array_fill_keys(array_keys($tabelle), 0);
            $totaleVersato = 0;
            $gran = 0;
            // Una stagione conta i giorni sul suo periodo intero (Coda 984), e ogni tabella ha una riga per anno con i millesimi di quell'anno.
            $giorniDellaGestione = ($g['stagione'] ?? null) === null ? $giorni
                : $this->giorniDelleRighe(self::finestraDellaStagione($esercizio, $g['stagione']), array_keys($iids));
            foreach ($letto['persone'][$gid] ?? [] as $aid => $perUnita) {
                foreach ($perUnita as $iid => $r) {
                    $celle = [];
                    foreach (array_keys($tabelle) as $tid) {
                        $importo = (int) ($pt['righe'][$aid][$iid][$tid] ?? 0);
                        $celle[$tid] = ['quota' => $pt['millesimi'][$tid][$iid] ?? null, 'importo' => $importo];
                        $perAnno = self::anniDellaCella($g, (int) $aid, (int) $iid, (int) $tid, $importo);
                        if ($perAnno !== []) {
                            $celle[$tid]['anni'] = $perAnno;
                        }
                        $totali[$tid] += $importo;
                    }
                    if ((int) $r['a'] === 0 && array_sum(array_column($celle, 'importo')) === 0) {
                        continue;
                    }
                    $ruolo = (string) ($pt['ruoli'][$aid][$iid] ?? 'proprietario');
                    // La colonna dice tutti i ruoli della persona sull'unità nell'esercizio, nell'ordine dei giorni; senza giorni, quello del motore.
                    $ruoli = array_keys($perRuolo[$aid][$iid] ?? []) ?: [$ruolo];
                    $righe[] = ['immobile_id' => (int) $iid, 'unita' => $unita[$iid]['etichetta'] ?? '', 'anagrafica_id' => (int) $aid, 'nome' => (string) ($nomi[$aid] ?? ''),
                        'ruolo' => implode(', ', array_map($sigla, $ruoli)), 'giorni' => $giorniDellaGestione[$aid][$iid]['giorni'] ?? null,
                        'giorni_per_ruolo' => $giorniDellaGestione[$aid][$iid]['giorni_per_ruolo'] ?? [], 'tabelle' => $celle,
                        'gia_versato' => -(int) $r['gia_versato_unita'], 'totale' => (int) $r['a'], '_ordine' => [$unita[$iid]['interno'] ?? '', $unita[$iid]['nome'] ?? '', $ruolo]];
                    $totaleVersato -= (int) $r['gia_versato_unita'];
                    $gran += (int) $r['a'];
                }
            }
            $ordineRuoli = ['proprietario' => 0, 'nuda_proprietario' => 1, 'usufruttuario' => 2, 'inquilino' => 3];
            usort($righe, fn ($a, $b) => ((($a['_ordine'][0] === '') <=> ($b['_ordine'][0] === '')) ?: strnatcasecmp($a['_ordine'][0], $b['_ordine'][0]))
                ?: strnatcasecmp($a['_ordine'][1], $b['_ordine'][1]) ?: (($ordineRuoli[$a['_ordine'][2]] ?? 9) <=> ($ordineRuoli[$b['_ordine'][2]] ?? 9)) ?: strcmp($a['nome'], $b['nome']));
            foreach ($righe as $i => $r) {
                unset($righe[$i]['_ordine']);
            }
            $gestioni[] = [
                'id' => (int) $gid, 'nome' => (string) $g['nome'], 'tipo' => (string) $g['tipo'], 'non_calcolabile' => $g['non_calcolabile'],
                'tabelle' => array_map(fn ($t) => ['nome' => $t['nome'], 'quota' => $t['quota'], 'somma_valori' => $t['somma_valori']], $tabelle),
                'righe' => $righe, 'totali' => $totali, 'gia_versato' => $totaleVersato, 'totale' => $gran,
                'non_attribuite' => (int) array_sum($g['non_attribuite'] ?? []),
                // Le spese delle righe che il conguaglio per persona non conta (non disponibili): qui ci sono, e la stampa lo dice.
                'a_non_disponibili' => (int) ($g['totali']['a_non_disponibili'] ?? 0),
            ];
        }

        return ['gestioni' => $gestioni, 'data' => self::data($esercizio, $letto)];
    }

    /** Il motivo di una cifra non attribuita, a parole: il più grande, se sono più d'uno; mai un codice. */
    public static function motivo(array $motivi): string
    {
        if ($motivi === []) {
            return self::MOTIVO_DI_RIPIEGO;
        }
        arsort($motivi);

        return self::MOTIVI[(string) array_key_first($motivi)] ?? self::MOTIVO_DI_RIPIEGO;
    }

    /** Le spese non attribuite che hanno un'unità: i giorni senza un titolare, la tabella senza titolare, i titolari fuori dai giorni della voce. */
    private const NON_ATTRIBUITE_CON_UNITA = ['senza_titolare', 'giorni_senza_titolare', 'titolari_fuori_competenza'];

    /**
     * Gli addebiti a singole persone accanto alle spese non attribuite di una gestione: quanto coprono, a chi, e quanto resta delle spese non
     * attribuite che hanno un'unità (le altre, una voce senza tabella, sono di nessuna unità e non si addebitano). Il preventivo e il consuntivo
     * dicono cifre diverse per gli stessi giorni: l'addebito viene dalla quota non assegnata del piano, le non attribuite dalla spesa dell'anno;
     * quello che resta si può addebitare dalla stessa scheda. Null se la gestione non ha né l'una né l'altra cosa.
     *
     * @param  array<string,mixed>  $g  la gestione della lettura
     * @param  list<array{anagrafica_id: int, immobile_id: ?int, conto_id: ?int, importo: int}>  $coperti
     * @return array{coperti: int, non_attribuite: int, restano: int, per_persona: list<array{anagrafica_id: int, nome: string, unita: ?string, importo: int}>, frase: string}|null
     */
    private static function addebitiDellaGestione(array $g, array $coperti): ?array
    {
        $conUnita = 0;
        foreach ($g['non_attribuite'] ?? [] as $cid => $importo) {
            $perMotivo = array_intersect_key($g['motivi'][$cid] ?? [], array_flip(self::NON_ATTRIBUITE_CON_UNITA));
            $conUnita += min(max(0, (int) $importo), (int) array_sum($perMotivo));
        }
        $totale = (int) array_sum(array_column($coperti, 'importo'));
        if ($totale === 0 && $conUnita === 0) {
            return null;
        }
        $perPersona = [];
        foreach ($coperti as $c) {
            $k = $c['anagrafica_id'] . '|' . ($c['immobile_id'] ?? '');
            $perPersona[$k] ??= ['anagrafica_id' => $c['anagrafica_id'], 'immobile_id' => $c['immobile_id'], 'importo' => 0];
            $perPersona[$k]['importo'] += $c['importo'];
        }
        $nomi = Anagrafica::whereIn('id', array_column($perPersona, 'anagrafica_id') ?: [0])->pluck('nome', 'id');
        $unita = Immobile::whereIn('id', array_filter(array_column($perPersona, 'immobile_id')) ?: [0])->get()->mapWithKeys(fn (Immobile $i) => [(int) $i->id => (string) $i->etichetta]);
        $righe = array_values(array_map(fn ($p) => ['anagrafica_id' => (int) $p['anagrafica_id'], 'nome' => (string) ($nomi[$p['anagrafica_id']] ?? ''),
            'unita' => $p['immobile_id'] === null ? null : ($unita[$p['immobile_id']] ?? null), 'importo' => (int) $p['importo']], $perPersona));
        $restano = max(0, $conUnita - $totale);
        $euro = fn (int $c) => '€ '.number_format($c / 100, 2, ',', '.');
        $frase = $totale > 0
            ? 'Addebitati per queste spese: ' . implode(', ', array_map(fn ($r) => $euro($r['importo']) . ' a ' . $r['nome'] . ($r['unita'] !== null ? ' (' . $r['unita'] . ')' : ''), $righe)) . '.'
                . ($restano > 0 ? ' Restano ' . $euro($restano) . ' delle spese non attribuite di giorni senza titolare.' : '')
            : 'Spese non attribuite di giorni senza titolare: ' . $euro($conUnita) . '. Si possono addebitare a una persona.';

        return ['coperti' => $totale, 'non_attribuite' => $conUnita, 'restano' => $restano, 'per_persona' => $righe, 'frase' => $frase];
    }
}
