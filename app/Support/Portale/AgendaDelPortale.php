<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Enums\EventoTipo;
use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Http\Resources\Portale\EventoPortaleResource;
use App\Models\Esercizio;
use App\Models\Evento;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RataQuote;
use App\Models\Segnalazione;
use App\Models\User;
use App\Services\Gestionale\EventiRataCondomino;
use App\Services\RecurrenceService;
use App\Traits\CalculatesFinancialWaterfall;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * L'agenda del portale (1.13.0-beta.5, tappa 12; decisioni 700, 1486, 1491, 1492, 1493): le prop di `portale/agenda/Agenda` nella forma del contratto
 * di F (`PaginaAgenda` di `types/portale.ts`), il file `.ics` di «Nel mio calendario» e il riquadro della Casa.
 *
 * **Chi vede che cosa** lo dice solo `RecurrenceService::perIlPortale()`, la regola del condòmino di sempre, per chiunque guardi, anche chi ha il
 * pannello: le rate e le date a lui (anche private), le date pubbliche dei suoi palazzi senza destinatari; mai una data privata di un altro, né una
 * non approvata, né un compito dello studio. Le righe sono del palazzo scelto della tappa 11, più le «orfane»: le date che la persona vede senza
 * nessuno dei suoi palazzi (la rata di un palazzo lasciato, decisione 988), che stanno nell'agenda di ogni palazzo. Il `.ics` ha le stesse righe.
 *
 * - **La finestra**: da adesso, con l'ora di Roma (decisione 1443 (1)), a un anno; le rate non pagate restano anche se scadute. Si vedono subito questo mese e il prossimo,
 *   il resto dietro «Mostra anche i mesi dopo» (1492).
 * - **La rata pagata** resta fino alla sua scadenza, poi sparisce (scelta P1); la **prossima rata** è la più vecchia ancora da pagare, anche se
 *   scaduta, con i giorni mancanti negativi (scelta P2). Una rata non ancora richiesta non è la prossima.
 * - **Il dettaglio di una data**: l'orario e l'inizio della descrizione, al massimo circa 60 caratteri con i puntini (1491); di una rata le unità.
 * - **Niente voci delle segnalazioni** (1486): un evento legato a una segnalazione non entra.
 * - **Il `.ics`** è a giornata intera, con l'orario nella descrizione (scelta P6), solo con la sessione.
 * - **Le cifre** (tappa 13, decisione 1505): con «I condòmini vedono la loro posizione» spento nel palazzo della rata, la rata resta una data senza
 *   importo, senza promemoria e senza «Ho fatto il bonifico», nell'agenda, nel `.ics` e nella Casa, e non è la prossima. Con l'interruttore acceso la
 *   prossima porta a «La mia posizione» del suo palazzo; `segnalabile` è {@see BonificoSegnalabile}.
 * - **Le caselle** (tappa 14): «Questo mese», «Prossimi» (da oggi, senza le rate scadute, che restano in «Le mie rate»), «Le mie rate» e «Del
 *   palazzo», contate qui con la ricerca. Ogni voce porta l'orario, la descrizione, le unità della rata, «Come pagare» e il suo `.ics`
 *   (`?voce=` sulla stessa rotta di «Nel mio calendario»).
 * - **«Modifica»** (tappa 16): nel piede della voce, solo per chi il controller apre il modulo e solo per una data scritta da una persona
 *   ({@see CollegamentiDelPortale::modificaEvento()}).
 */
final class AgendaDelPortale
{
    public const FILTRI = ['mese', 'prossimi', 'rate', 'palazzo'];

    public const ORDINI = ['vicina', 'lontana'];

    /** Quanto avanti legge l'agenda, in giorni (il massimo di `RecurrenceService`). */
    private const GIORNI = 365;

    /** La descrizione nel dettaglio di una data (1491): al massimo circa tanti caratteri. */
    private const DESCRIZIONE_MASSIMA = 60;

    /** Le date nella Casa: la pagina ne mostra quattro. */
    private const NELLA_CASA = 4;

    /** Le parole brevi che non chiudono un dettaglio tagliato: «…dopo i lavori di…» diventa «…dopo i lavori…». */
    private const PAROLE_BREVI = ['a', 'ad', 'al', 'alla', 'alle', 'agli', 'ai', 'col', 'con', 'da', 'dal', 'dalla', 'dalle', 'dai', 'degli', 'dei', 'del',
        'della', 'delle', 'di', 'e', 'ed', 'gli', 'i', 'il', 'in', 'la', 'le', 'lo', 'nel', 'nella', 'nelle', 'nei', 'o', 'per', 'su', 'sul', 'sulla',
        'tra', 'fra', 'un', 'una', 'uno', 'che'];

    private const MESI = [1 => 'GEN', 'FEB', 'MAR', 'APR', 'MAG', 'GIU', 'LUG', 'AGO', 'SET', 'OTT', 'NOV', 'DIC'];

    private const SETTIMANA = [1 => 'lun', 'mar', 'mer', 'gio', 'ven', 'sab', 'dom'];

    public const NON_EMESSA = 'Lo studio la chiederà più avanti';

    public const SALDO_INIZIALE = 'Saldo iniziale';

    /** Sotto il titolo di una rata che il credito della sua gestione copre per intero (decisioni 1538 e 1554 (4)); nella Casa dopo l'importo. */
    public const COPERTA = 'Coperta dal tuo credito';

    /** Dopo la parte di una rata che il credito degli anni prima ha già pagato (decisione 1537 (2)): «€ 17,00 già scalati dal tuo credito». */
    public const DAL_CREDITO = 'già scalati dal tuo credito';

    /** Lo stato della rata nella Casa, dopo l'importo: «€ 300,00 · da pagare». */
    private const STATO_NELLA_CASA = [
        'da_pagare' => 'da pagare', 'scaduta' => 'scaduta', 'parziale' => 'pagata in parte', 'in_verifica' => 'bonifico in verifica',
        'rifiutata' => 'bonifico da rivedere', 'non_emessa' => 'non ancora richiesta',
        // La richiesta «Usa il credito» in verifica o rifiutata (rilievo V1): non è un bonifico.
        'credito_in_verifica' => 'richiesta del credito in verifica', 'credito_rifiutato' => 'richiesta del credito da rivedere',
    ];

    /** Gli stati di una rata ancora da pagare, per la prossima rata (P2). */
    private const DA_PAGARE = ['da_pagare', 'scaduta', 'parziale', 'in_verifica', 'rifiutata'];

    /**
     * Le prop di `PaginaAgenda`, senza `palazzi` e `scelto`, che dà il telaio.
     *
     * @return array<string, mixed>
     */
    public static function pagina(Request $request): array
    {
        $user = $request->user();
        $scelto = TelaioDelPortale::scelto($request);
        $palazzo = TelaioDelPortale::palazzoScelto($request);
        $oggi = DateHelper::oggiUtente();

        // I propri eventi che aspettano lo studio stanno solo qui, con il loro segno: non nella Casa né nel calendario, che portano le date confermate.
        $eventi = self::senzaLeSegnalazioniEsaurite($request, self::eventi($user, $scelto), $scelto)->concat(self::propriNonUsciti($user, $scelto));
        $righe = self::conLaPosizione($request, self::righe($request, $eventi), $scelto);
        $tutte = self::conIDatiDellaScheda($righe, $scelto, self::modifiche($user, $eventi));
        $cerca = self::cerca($request);
        $cercate = $cerca === '' ? $tutte : array_values(array_filter($tutte, fn (array $v) => self::contiene($v, $cerca)));
        $filtro = in_array($request->query('filtro'), self::FILTRI, true) ? (string) $request->query('filtro') : 'prossimi';
        $ordine = in_array($request->query('ordine'), self::ORDINI, true) ? (string) $request->query('ordine') : 'vicina';
        $questoMese = substr($oggi, 0, 7);
        // «Prossimi» da oggi: le rate scadute non ci sono, restano in «Le mie rate» con il loro badge (scelta 8 della tappa 14).
        $nellaCasella = fn (string $casella) => fn (array $v) => match ($casella) {
            'mese' => $v['mese'] === $questoMese,
            'prossimi' => $v['giorno'] >= $oggi,
            'rate' => $v['tipo'] === 'rata',
            default => $v['tipo'] !== 'rata',
        };
        $filtrate = array_values(array_filter($cercate, $nellaCasella($filtro)));

        // Il mese di oggi e il prossimo (1492); le rate scadute non pagate stanno in testa, prima di questo mese.
        $soglia = Carbon::parse($oggi)->startOfMonth()->addMonth()->format('Y-m');
        $iniziali = array_values(array_filter($filtrate, fn (array $v) => $v['mese'] <= $soglia));
        $esistonoMesiDopo = $iniziali !== [] && count($iniziali) < count($filtrate);
        $mostraTutti = $request->query('mesi') === 'tutti' && $esistonoMesiDopo;
        $voci = ($mostraTutti || $iniziali === []) ? $filtrate : $iniziali;

        return [
            'palazzo' => $palazzo !== null ? (string) $palazzo['nome'] : null,
            'oggi' => $oggi,
            'filtro' => $filtro,
            'cerca' => $cerca,
            'ordine' => $ordine,
            'conteggi' => [
                'mese' => count(array_filter($cercate, $nellaCasella('mese'))),
                'prossimi' => count(array_filter($cercate, $nellaCasella('prossimi'))),
                'rate' => count(array_filter($cercate, $nellaCasella('rate'))),
                'palazzo' => count(array_filter($cercate, $nellaCasella('palazzo'))),
            ],
            'voci' => $ordine === 'lontana' ? array_reverse($voci) : $voci,
            'giorni_calendario' => self::giorniDelCalendario($filtrate),
            'ha_mesi_dopo' => $esistonoMesiDopo && ! $mostraTutti,
            // Quante voci aspettano dietro «Mostra anche i mesi dopo» (scelta 9 della tappa 14).
            'mesi_dopo' => $esistonoMesiDopo && ! $mostraTutti ? count($filtrate) - count($iniziali) : 0,
            'mostra_tutti_mesi' => $mostraTutti,
            'prossima_rata' => self::prossimaRata($righe, $oggi),
            'calendario_url' => $scelto !== null && in_array(null, array_column($tutte, 'non_uscita'), true) ? route('user.eventi.calendario', ['condominio' => $scelto]) : null,
            'nuova_href' => CollegamentiDelPortale::nuovoEvento($user),
            'conteggi_menu' => TelaioDelPortale::conteggi($request),
        ];
    }

    /**
     * Il file `.ics` del palazzo scelto: le stesse righe dell'agenda, a giornata intera, con l'orario nella descrizione (P6). Con `?voce=` solo
     * quella voce («Aggiungi al calendario» della scheda, tappa 14); `null` se la voce non c'è fra quelle che la persona vede.
     */
    public static function ics(Request $request): ?string
    {
        $scelto = TelaioDelPortale::scelto($request);
        $palazzo = TelaioDelPortale::palazzoScelto($request);
        $voci = self::voci($request, self::senzaLeSegnalazioniEsaurite($request, self::eventi($request->user(), $scelto), $scelto), false);
        $una = $request->query('voce');
        if ($una !== null) {
            $voci = array_values(array_filter($voci, fn (array $v) => is_string($una) && $v['id'] === $una));
            if ($voci === []) {
                return null;
            }
        }
        $dominio = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';
        $adesso = now()->utc()->format('Ymd\THis\Z');

        $righe = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//KondoManager//Agenda del portale//IT', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::testoIcs($palazzo !== null ? (string) $palazzo['nome'] : 'Agenda')];
        foreach ($voci as $voce) {
            $giorno = Carbon::parse($voce['giorno']);
            $descrizione = $voce['tipo'] === 'rata' && $voce['importo'] !== null
                ? implode(' · ', array_filter([MoneyHelper::format((int) $voce['importo']), $voce['dettaglio']]))
                : $voce['dettaglio'];
            array_push($righe, 'BEGIN:VEVENT', 'UID:' . $voce['id'] . '@' . $dominio, 'DTSTAMP:' . $adesso,
                'DTSTART;VALUE=DATE:' . $giorno->format('Ymd'), 'DTEND;VALUE=DATE:' . $giorno->copy()->addDay()->format('Ymd'),
                'SUMMARY:' . self::testoIcs($voce['titolo']));
            if ($descrizione !== '') {
                $righe[] = 'DESCRIPTION:' . self::testoIcs($descrizione);
            }
            $righe[] = 'END:VEVENT';
        }
        $righe[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(fn (string $riga) => self::piegaIcs($riga), $righe)) . "\r\n";
    }

    /**
     * Le prossime date della persona nel palazzo scelto per la Casa (`DataNellaCasa`), da oggi, le prime quattro; `null` senza «Vede gli eventi»
     * (1493). Il dettaglio è più corto di quello dell'agenda: di una rata l'importo e lo stato, di una data l'orario. Nessun collegamento (P7).
     * Una rata che il credito della sua gestione copre dice «€ 600,00 · coperta dal tuo credito», come l'agenda dice «Coperta dal tuo credito» (lente
     * denaro, catena 6; decisione 1554 (5)): prima diceva «€ 600,00 · da pagare».
     *
     * @return list<array<string, mixed>>|null
     */
    public static function perLaCasa(Request $request): ?array
    {
        $user = $request->user();
        if (! Gate::forUser($user)->allows('viewAny', Evento::class)) {
            return null;
        }
        $oggi = DateHelper::oggiUtente();
        $scelto = TelaioDelPortale::scelto($request);
        $voci = array_filter(self::righe($request, self::senzaLeSegnalazioniEsaurite($request, self::eventi($user, $scelto), $scelto), false), fn (array $v) => $v['giorno'] >= $oggi);
        $lettura = $scelto !== null ? PosizioneDelPortale::lettura($request, $scelto) : null;
        ['nomi' => $nomi, 'coperte' => $coperte, 'di_prima' => $diPrima, 'in_viaggio' => $inViaggio, 'gia_segnalate' => $giaSegnalate] = $lettura === null
            ? ['nomi' => [], 'coperte' => [], 'di_prima' => [], 'in_viaggio' => [], 'gia_segnalate' => []] : PosizioneDelPortale::perLAgenda($lettura);
        $voci = array_map(fn (array $v) => self::menoIlGiaSegnalato(self::conIlBonificoInViaggio($v, $inViaggio, $scelto), $giaSegnalate, $scelto), $voci);
        $coperte = array_fill_keys($coperte, true);

        return array_values(array_map(fn (array $v) => [
            'id' => $v['id'],
            // `AAAA-MM-GG`: la data intera nel badge della riga, come nelle «Attività recenti» dello studio (decisione 1528).
            'data' => $v['giorno'],
            'tipo' => $v['tipo'],
            'giorno' => $v['giorno_numero'],
            'mese' => $v['mese_corto'],
            'settimana' => $v['settimana'],
            // Il nome della rata dell'agenda e di «La mia posizione» («Rata L2 · lavori facciata»), non quello del promemoria («Rata 2 · lavori facciata»):
            // il condòmino lo ritrova nella causale (decisione 1538; lente denaro, R2).
            'titolo' => self::titoloComeLaPosizione($v, $nomi, $scelto),
            'dettaglio' => $v['tipo'] === 'rata'
                ? self::dettaglioDellaRataNellaCasa($v, self::coperta($v, $coperte, $scelto), self::diPrima($v, $diPrima, $scelto)) : $v['_orario'],
            'href' => null,
        ], array_slice($voci, 0, self::NELLA_CASA)));
    }

    /**
     * Le date che la persona vede nel palazzo dato, più le orfane: da adesso a un anno, con le rate non pagate anche se scadute, senza le voci delle
     * segnalazioni (1486) e senza le rate pagate già scadute (P1). Alle rate il calcolo degli arretrati e dei crediti di prima, come l'agenda di prima.
     *
     * @return Collection<int, Evento>
     */
    public static function eventi(User $user, ?int $palazzo): Collection
    {
        $anagrafica = $user->anagrafica;
        if ($anagrafica === null) {
            return collect();
        }
        $suoi = SegnalazioniDelPortale::palazziDellaPersona($user);
        $oggi = DateHelper::oggiUtente();
        // Da adesso, come l'agenda scrive le ore (decisione 1443 (1)): la riunione già passata stamattina non c'è più.
        $adesso = DateHelper::adessoComeSiLegge();
        $segnalazione = (new Segnalazione())->getMorphClass();

        $eventi = app(RecurrenceService::class)->perIlPortale($adesso, $adesso->copy()->addDays(self::GIORNI), $anagrafica, collect($suoi))
            ->reject(fn (Evento $e) => $e->eventable_type === $segnalazione || $e->tipo === EventoTipo::SEGNALAZIONE_GUASTO)
            ->filter(function (Evento $e) use ($palazzo, $suoi) {
                $dei = $e->condomini->pluck('id')->map(fn ($id) => (int) $id);

                return ($palazzo !== null && $dei->contains($palazzo)) || $dei->intersect($suoi)->isEmpty();
            })
            ->reject(fn (Evento $e) => self::eRata($e) && (self::meta($e)['status'] ?? null) === 'paid' && self::giorno($e) < $oggi)
            ->values();

        return self::conLoStorico($eventi, (int) $anagrafica->id, $suoi);
    }

    /** @return Collection<int, Evento>  {@see RecurrenceService::propriNonUsciti()} nel palazzo dato, da adesso a un anno */
    private static function propriNonUsciti(User $user, ?int $palazzo): Collection
    {
        $adesso = DateHelper::adessoComeSiLegge();

        return $palazzo === null ? collect() : app(RecurrenceService::class)->propriNonUsciti($adesso, $adesso->copy()->addDays(self::GIORNI), $user)
            ->filter(fn (Evento $e) => $e->condomini->contains('id', $palazzo))
            ->each(fn (Evento $e) => $e->non_uscita = $e->is_approved ? 'bozza' : 'da_approvare')
            ->values();
    }

    /**
     * Le rate segnalate che il loro bonifico non paga più (1.13.0-beta.6, Coda 1244, {@see BonificiInViaggio::liberate()}) si leggono come senza la segnalazione:
     * «scaduta», non «bonifico in verifica», e con «Ho fatto il bonifico». Solo nel palazzo scelto, dove c'è la posizione; il promemoria salvato non cambia.
     *
     * @param  Collection<int, Evento>  $eventi
     * @return Collection<int, Evento>
     */
    private static function senzaLeSegnalazioniEsaurite(Request $request, Collection $eventi, ?int $scelto): Collection
    {
        $lettura = $scelto !== null ? PosizioneDelPortale::lettura($request, $scelto) : null;
        $liberate = $lettura === null ? [] : PosizioneDelPortale::perLAgenda($lettura)['liberate'];
        if ($liberate === []) {
            return $eventi;
        }

        return $eventi->map(function (Evento $e) use ($liberate, $scelto) {
            $rata = self::eRata($e) && (int) ($e->condomini->first()?->id ?? 0) === $scelto ? (int) (self::meta($e)['context']['rata_id'] ?? 0) : 0;

            return array_key_exists($rata, $liberate) ? self::senzaLaSegnalazione($e, $liberate[$rata]) : $e;
        });
    }

    /** Una copia da leggere, mai da salvare. */
    private static function senzaLaSegnalazione(Evento $e, ?string $frase = null): Evento
    {
        $copia = clone $e;
        $copia->meta = BonificiInViaggio::metaLiberata(self::meta($e), $frase);

        return $copia;
    }

    /**
     * Le righe dell'agenda (`VoceDellAgenda`), dalla più vecchia. Il promemoria della rata è l'evento come lo riceve la finestra della rata
     * (`EventoPortaleResource`, con il credito ricalcolato), solo dove serve.
     *
     * @param  Collection<int, Evento>  $eventi
     * @return list<array<string, mixed>>
     */
    public static function voci(Request $request, Collection $eventi, bool $conIlPromemoria = true): array
    {
        return self::senzaIDatiInterni(self::righe($request, $eventi, $conIlPromemoria));
    }

    /**
     * Le righe di {@see voci()} con i dati che servono qui e non alla pagina (`_ora`, `_orario`, `_titolo`, `_descrizione`).
     *
     * @param  Collection<int, Evento>  $eventi
     * @return list<array<string, mixed>>
     */
    private static function righe(Request $request, Collection $eventi, bool $conIlPromemoria = true): array
    {
        $user = $request->user();
        $anagrafica = (int) ($user->anagrafica?->id ?? 0);
        $oggi = DateHelper::oggiUtente();
        $unita = self::unitaDelleRate($eventi->filter(fn (Evento $e) => self::eRata($e)), $anagrafica);

        $voci = $eventi->map(function (Evento $e) use ($request, $anagrafica, $oggi, $unita, $conIlPromemoria) {
            $giorno = self::giorno($e);
            $rata = self::eRata($e);
            $meta = self::meta($e);
            // Con «I condòmini vedono la loro posizione» spento (1505) la rata resta come data, senza cifre: niente importo, niente promemoria (porta gli
            // importi), niente segnalazione del bonifico e niente stato, perché anche «scaduta» e «pagata» vengono da quei conti (1510).
            $conCifre = $rata && $e->condomini->contains(fn ($c) => PosizioneDelPortale::accesa((int) $c->id));
            $stato = $conCifre ? self::statoDellaRata($meta, $giorno, $oggi) : null;
            $data = Carbon::parse($giorno);

            return [
                'id' => self::idDellaVoce($e),
                'tipo' => $rata ? 'rata' : 'condominio',
                'giorno' => $giorno,
                'mese' => substr($giorno, 0, 7),
                'giorno_numero' => $data->format('d'),
                'mese_corto' => self::MESI[(int) $data->format('n')],
                'settimana' => self::SETTIMANA[(int) $data->format('N')],
                'titolo' => $rata ? self::titoloDellaRata($e, $meta) : (string) $e->title,
                'non_uscita' => $e->non_uscita,
                'dettaglio' => $rata ? self::dettaglioDellaRata($conCifre ? $meta : [], $stato, $unita[(int) ($meta['context']['rata_id'] ?? 0)] ?? '') : self::dettaglio($e),
                'importo' => $conCifre ? self::importoDellaRata($meta) : null,
                'stato_rata' => $stato,
                // In verifica o rifiutata, la richiesta «Usa il credito» (rilievo V1): il badge non dice «Bonifico in verifica».
                'richiesta_del_credito' => $conCifre && in_array($stato, ['in_verifica', 'rifiutata'], true) && BonificoSegnalabile::richiestaDelCredito($meta),
                'href' => null,
                'azione' => null,
                'promemoria' => $conCifre && $conIlPromemoria ? EventoPortaleResource::make($e)->resolve($request) : null,
                // «I condòmini possono segnalare i bonifici» spento (decisione 1615): la voce non chiede il bonifico, e porta a «Come pagare».
                'segnalabile' => $conCifre && BonificoSegnalabile::per($request->user(), $e)
                    && ($rata ? PosizioneDelPortale::segnalazioniAccese((int) ($e->condomini->first()?->id ?? 0)) : true),
                '_ora' => $e->start_time?->format('H:i') ?? '00:00',
                '_orario' => $rata ? '' : self::orario($e),
                '_titolo' => $rata ? self::partiDelTitolo($meta) : [null, ''],
                '_palazzo' => $rata ? $e->condomini->first()?->id : null,
                '_descrizione' => $rata ? '' : (string) (TestoDelPortale::incipit($e->description, 300) ?? ''),
                '_unita' => $rata ? (string) ($unita[(int) ($meta['context']['rata_id'] ?? 0)] ?? '') : '',
                '_con_cifre' => $conCifre,
                '_rata_id' => $rata ? (int) ($meta['context']['rata_id'] ?? 0) : null,
            ];
        })->all();

        usort($voci, fn (array $a, array $b) => [$a['giorno'], $a['_ora'], $a['id']] <=> [$b['giorno'], $b['_ora'], $b['id']]);

        return $voci;
    }

    /**
     * Le voci della pagina (tappa 14): quelle di {@see voci()} con l'orario, la descrizione intera (la scheda la taglia a una riga), le unità della
     * rata, «Come pagare» (`null` con le cifre spente), il `.ics` della sola voce e «Modifica» (tappa 16, `null` per chi non la può cambiare).
     *
     * @param  list<array<string, mixed>>  $righe  le righe con i dati interni
     * @param  array<string, array{data: string|null, serie: string|null}>  $modifiche  «Modifica» di ogni voce, per id della voce ({@see modifiche()})
     * @return list<array<string, mixed>>
     */
    private static function conIDatiDellaScheda(array $righe, ?int $scelto, array $modifiche = []): array
    {
        return self::senzaIDatiInterni(array_map(fn (array $v) => $v + [
            'orario' => (string) $v['_orario'],
            'descrizione' => (string) $v['_descrizione'],
            'unita' => (string) $v['_unita'],
            'posizione_href' => $v['_con_cifre'] && Route::has('user.posizione') && ($v['_palazzo'] ?? null) !== null
                ? route('user.posizione', ['condominio' => $v['_palazzo']]) : null,
            'calendario_url' => $scelto !== null && $v['non_uscita'] === null ? route('user.eventi.calendario', ['condominio' => $scelto, 'voce' => $v['id']]) : null,
            'modifica_href' => $modifiche[$v['id']]['data'] ?? null,
            'modifica_serie_href' => $modifiche[$v['id']]['serie'] ?? null,
        ], $righe));
    }

    /**
     * «Modifica» di ogni voce della pagina (tappa 16), per id della voce: solo per chi il controller apre il modulo e solo per una data scritta da una
     * persona, mai per una rata ({@see CollegamentiDelPortale::puoModificareEvento()}). Si chiede qui e non in {@see righe()}, che serve anche alla Casa e
     * al `.ics`, dove il pulsante non c'è. Le date di una serie sono copie dello stesso evento: la policy si chiede una volta per evento; gli
     * indirizzi no, perché «Solo quella di …» porta la data della ripetizione. `serie` c'è solo per una data che si ripete: la scheda chiede allora
     * «Solo quella di … / Tutta la serie» prima di aprire il modulo (scelta di Vincenzo del 19/12/2026).
     *
     * @param  Collection<int, Evento>  $eventi
     * @return array<string, array{data: string|null, serie: string|null}>
     */
    private static function modifiche(User $user, Collection $eventi): array
    {
        $perEvento = [];
        $modifiche = [];
        foreach ($eventi as $e) {
            if (self::eRata($e)) {
                continue;
            }
            if (! array_key_exists($e->id, $perEvento)) {
                $perEvento[$e->id] = CollegamentiDelPortale::puoModificareEvento($user, $e);
            }
            $modifiche[self::idDellaVoce($e)] = $perEvento[$e->id]
                ? ['data' => CollegamentiDelPortale::indirizzoDellaData($e), 'serie' => CollegamentiDelPortale::indirizzoDellaSerie($e)]
                : ['data' => null, 'serie' => null];
        }

        return $modifiche;
    }

    /**
     * Il titolo di una voce: per una rata del palazzo scelto, con le cifre, il nome di «La mia posizione» ({@see PosizioneDelPortale::perLAgenda()}); per
     * le altre voci il titolo dell'evento. L'agenda e la Casa lo leggono da qui.
     *
     * @param  array<string, mixed>  $voce  una riga con i dati interni
     * @param  array<int, string>  $nomi
     */
    private static function titoloComeLaPosizione(array $voce, array $nomi, ?int $scelto): string
    {
        $suaRata = $voce['tipo'] === 'rata' && $voce['_con_cifre'] && ($voce['_palazzo'] ?? null) === $scelto;

        return $suaRata && isset($nomi[$voce['_rata_id']]) ? $nomi[$voce['_rata_id']] : (string) $voce['titolo'];
    }

    /**
     * Le rate della pagina come in «La mia posizione» (decisione 1538): lo stesso nome della rata e del piano ({@see PosizioneDelPortale::perLAgenda()}),
     * e le rate che il credito della loro gestione copre per intero non chiedono «Ho fatto il bonifico» (1536, per gestione dalla 1554 (4)): `coperta`
     * vero, si aprono con «Dettaglio» e lo dicono sotto il titolo. Senza la lettura (l'interruttore del palazzo spento, nessun palazzo) le rate restano
     * come sono, `coperta` falso.
     *
     * @param  list<array<string, mixed>>  $righe  le righe con i dati interni
     * @return list<array<string, mixed>>
     */
    private static function conLaPosizione(Request $request, array $righe, ?int $scelto): array
    {
        $lettura = $scelto !== null ? PosizioneDelPortale::lettura($request, $scelto) : null;
        if ($lettura === null) {
            return array_map(fn (array $v) => $v + ['coperta' => false, 'paga_il_credito' => false], $righe);
        }
        ['nomi' => $nomi, 'coperte' => $coperte, 'di_prima' => $diPrima, 'paga_il_credito' => $pagaIlCredito, 'in_viaggio' => $inViaggio, 'gia_segnalate' => $giaSegnalate] = PosizioneDelPortale::perLAgenda($lettura);
        $coperte = array_fill_keys($coperte, true);
        $pagaIlCredito = array_fill_keys($pagaIlCredito, true);
        $copertura = $lettura['copertura'] ?? [];

        return array_map(function (array $v) use ($nomi, $coperte, $scelto, $copertura, $diPrima, $pagaIlCredito, $inViaggio, $giaSegnalate) {
            $v = self::conIlBonificoInViaggio($v, $inViaggio, $scelto);
            $v = self::menoIlGiaSegnalato($v, $giaSegnalate, $scelto);
            $coperta = self::coperta($v, $coperte, $scelto);
            // Il credito paga tutta la rata adesso (rilievo V3): la voce e la finestra della rata chiedono allo studio di usarlo, non il bonifico.
            $paga = ! $coperta && $v['tipo'] === 'rata' && $v['_con_cifre'] && ($v['_palazzo'] ?? null) === $scelto && isset($pagaIlCredito[(int) $v['_rata_id']]);
            if ($paga && is_array($v['promemoria'] ?? null)) {
                $v['promemoria']['paga_il_credito'] = true;
            }
            $v['titolo'] = self::titoloComeLaPosizione($v, $nomi, $scelto);
            $parte = self::diPrima($v, $diPrima, $scelto);
            if ($coperta || ($parte !== null && $parte['dovuto'] === 0)) {
                // La rata coperta dal credito della gestione (1554 (4)) o, tutta, da quello degli anni prima (1537 (2)): le stesse parole.
                $v['dettaglio'] = $v['_unita'] === '' ? self::COPERTA : $v['_unita'] . ' · ' . mb_strtolower(mb_substr(self::COPERTA, 0, 1)) . mb_substr(self::COPERTA, 1);
            }
            if ($coperta) {
                $v['segnalabile'] = false;
                // La finestra della rata lo dice al posto dei pulsanti (decisione 1554 (4)), con il credito della gestione.
                if (is_array($v['promemoria'] ?? null) && isset($copertura[(int) $v['_rata_id']])) {
                    $v['promemoria']['coperta'] = $copertura[(int) $v['_rata_id']];
                }
            }
            if ($parte !== null && $parte['dovuto'] > 0) {
                // Una parte già pagata dal credito di prima: «Interno 1 · € 17,00 già scalati dal tuo credito», accanto all'importo di € 66,00.
                $v['dettaglio'] = implode(' · ', array_filter([(string) $v['dettaglio'], self::fraseDalCredito($parte['dal_credito'])], fn (string $p) => $p !== ''));
            }

            return $v + ['coperta' => $coperta, 'paga_il_credito' => $paga];
        }, $righe);
    }

    /**
     * La rata che un bonifico già segnalato e non ancora registrato copre (1.13.0-beta.6, Coda 1219): «Bonifico in verifica» anche se il suo promemoria non lo
     * dice, e niente «Ho fatto il bonifico». Il caso: la rata 4 di Sala dopo «Rimetti in ordine» ({@see BonificiInViaggio}).
     *
     * @param  array<string, mixed>  $voce  una riga con i dati interni
     * @param  array<int, string>  $inViaggio  il giorno della segnalazione, per rata
     * @return array<string, mixed>
     */
    private static function conIlBonificoInViaggio(array $voce, array $inViaggio, ?int $scelto): array
    {
        if ($voce['tipo'] !== 'rata' || ! $voce['_con_cifre'] || ($voce['_palazzo'] ?? null) !== $scelto || ! isset($inViaggio[(int) $voce['_rata_id']])) {
            return $voce;
        }

        return ['stato_rata' => 'in_verifica', 'segnalabile' => false, 'richiesta_del_credito' => false,
            'promemoria' => BonificiInViaggio::promemoriaInVerifica($voce['promemoria'] ?? null, $inViaggio[(int) $voce['_rata_id']])] + $voce;
    }

    /**
     * La rata che un bonifico in viaggio copre in parte: la voce dice il resto, come «La mia posizione» e la Casa. Sala deve € 427,25 della rata 2, e € 300,20
     * sono in un bonifico già segnalato: € 127,05, e accanto «€ 300,20 già segnalati».
     *
     * @param  array<string, mixed>  $voce  una riga con i dati interni
     * @param  array<int, int>  $giaSegnalate  la parte già segnalata, per rata
     * @return array<string, mixed>
     */
    private static function menoIlGiaSegnalato(array $voce, array $giaSegnalate, ?int $scelto): array
    {
        $parte = $voce['tipo'] === 'rata' && $voce['_con_cifre'] && ($voce['_palazzo'] ?? null) === $scelto ? ($giaSegnalate[(int) $voce['_rata_id']] ?? 0) : 0;
        if ($parte <= 0) {
            return $voce;
        }

        return ['importo' => max(0, (int) $voce['importo'] - $parte),
            '_gia_segnalato' => MoneyHelper::format($parte) . ' già segnalati',
            'dettaglio' => implode(' · ', array_filter([(string) $voce['dettaglio'], MoneyHelper::format($parte) . ' già segnalati'], fn (string $p) => $p !== ''))] + $voce;
    }

    /**
     * La voce è una rata del palazzo scelto, con le cifre, che il credito della sua gestione copre per intero.
     *
     * @param  array<string, mixed>  $voce  una riga con i dati interni
     * @param  array<int, true>  $coperte
     */
    private static function coperta(array $voce, array $coperte, ?int $scelto): bool
    {
        return $voce['tipo'] === 'rata' && $voce['_con_cifre'] && ($voce['_palazzo'] ?? null) === $scelto && isset($coperte[(int) $voce['_rata_id']]);
    }

    /**
     * La parte della rata della voce che il credito degli anni prima ha già pagato, e il dovuto che resta ({@see PosizioneDelPortale::perLAgenda()},
     * decisione 1537 (2)); `null` se non c'è, o se la voce non è una rata con le cifre del palazzo scelto.
     *
     * @param  array<string, mixed>  $voce  una riga con i dati interni
     * @param  array<int, array{dal_credito: int, dovuto: int}>  $diPrima
     * @return array{dal_credito: int, dovuto: int}|null
     */
    private static function diPrima(array $voce, array $diPrima, ?int $scelto): ?array
    {
        $suaRata = $voce['tipo'] === 'rata' && $voce['_con_cifre'] && ($voce['_palazzo'] ?? null) === $scelto;

        return $suaRata ? ($diPrima[(int) $voce['_rata_id']] ?? null) : null;
    }

    /** «€ 17,00 già scalati dal tuo credito» (decisione 1537 (2)). */
    private static function fraseDalCredito(int $centesimi): string
    {
        return MoneyHelper::format($centesimi) . ' ' . self::DAL_CREDITO;
    }

    /** La ricerca dell'agenda: nel titolo, nel dettaglio e nella descrizione, senza badare alle maiuscole. @param array<string, mixed> $voce */
    private static function contiene(array $voce, string $cerca): bool
    {
        foreach (['titolo', 'dettaglio', 'descrizione', 'unita'] as $campo) {
            if (mb_stripos((string) ($voce[$campo] ?? ''), $cerca) !== false) {
                return true;
            }
        }

        return false;
    }

    private static function cerca(Request $request): string
    {
        $cerca = $request->query('cerca');

        return is_string($cerca) ? trim(mb_substr($cerca, 0, 100)) : '';
    }

    /** @param list<array<string, mixed>> $righe @return list<array<string, mixed>> */
    private static function senzaIDatiInterni(array $righe): array
    {
        return array_map(fn (array $v) => array_filter($v, fn (string $chiave) => ! str_starts_with($chiave, '_'), ARRAY_FILTER_USE_KEY), $righe);
    }

    /** L'orario di una data: «dalle 8 alle 12», «alle 9», «dalle 8:30»; «in giornata» senza un'ora. */
    public static function orario(?Evento $e): string
    {
        $inizio = $e?->start_time;
        if ($inizio === null) {
            return '';
        }
        $fine = $e->end_time;
        $senzaOra = $inizio->format('H:i') === '00:00'
            && ($fine === null || ($fine->isSameDay($inizio) && in_array($fine->format('H:i'), ['00:00', '23:59'], true))
                || ($fine->format('H:i') === '00:00' && $fine->copy()->subDay()->isSameDay($inizio)));
        if ($senzaOra) {
            return 'in giornata';
        }
        if ($fine === null || $fine->lessThanOrEqualTo($inizio)) {
            return 'alle ' . self::ora($inizio);
        }
        if (! $fine->isSameDay($inizio)) {
            return 'dalle ' . self::ora($inizio);
        }

        return 'dalle ' . self::ora($inizio) . ' alle ' . self::ora($fine);
    }

    /** Il dettaglio di una data (1491): l'orario e l'inizio della descrizione, al massimo circa 60 caratteri, con i puntini se c'è di più. */
    public static function dettaglio(Evento $e): string
    {
        $descrizione = (string) (TestoDelPortale::incipit($e->description, 1000) ?? '');
        if (mb_strlen($descrizione) > self::DESCRIZIONE_MASSIMA) {
            $parole = preg_split('/\s+/u', mb_substr($descrizione, 0, self::DESCRIZIONE_MASSIMA + 1)) ?: [];
            array_pop($parole);
            while ($parole !== [] && in_array(mb_strtolower(trim((string) end($parole), ',;:.')), self::PAROLE_BREVI, true)) {
                array_pop($parole);
            }
            $descrizione = $parole === [] ? mb_substr($descrizione, 0, self::DESCRIZIONE_MASSIMA) : implode(' ', $parole);
            $descrizione = rtrim($descrizione, " ,;:.-–") . '…';
        } else {
            $descrizione = rtrim($descrizione, " .");
        }

        return implode(' · ', array_filter([self::orario($e), $descrizione], fn (string $parte) => $parte !== ''));
    }

    /** È il promemoria di una rata della persona. */
    public static function eRata(Evento $e): bool
    {
        return $e->tipo === EventoTipo::SCADENZA_RATA_CONDOMINO || (self::meta($e)['type'] ?? null) === EventoTipo::SCADENZA_RATA_CONDOMINO->value;
    }

    /**
     * Lo stato della rata nell'agenda: segnalata e in verifica, rifiutata, non ancora richiesta, scaduta, pagata in parte, da pagare; pagata `null`
     * (il contratto non ha lo stato «pagata»).
     *
     * @param  array<string, mixed>  $meta
     */
    public static function statoDellaRata(array $meta, string $giorno, string $oggi): ?string
    {
        $status = $meta['status'] ?? 'pending';

        return match (true) {
            $status === 'paid', self::versataTutta($meta) => null,
            $status === 'reported' => 'in_verifica',
            $status === 'rejected' => 'rifiutata',
            array_key_exists('is_emitted', $meta) && in_array($meta['is_emitted'], [false, 0, '0', 'false'], true) => 'non_emessa',
            $giorno < $oggi => 'scaduta',
            $status === 'partial' => 'parziale',
            default => 'da_pagare',
        };
    }

    /**
     * La prossima rata (P2): la più vecchia ancora da pagare, anche se scaduta; una rata non ancora richiesta no.
     *
     * @param  list<array<string, mixed>>  $voci  le righe con i dati interni
     * @return array<string, mixed>|null
     */
    private static function prossimaRata(array $voci, string $oggi): ?array
    {
        foreach ($voci as $v) {
            // Una rata senza cifre (l'interruttore del palazzo spento) non è la prossima: la prossima ha sempre un importo.
            if ($v['tipo'] !== 'rata' || $v['importo'] === null || ! in_array($v['stato_rata'], self::DA_PAGARE, true)) {
                continue;
            }
            [$titolo, $descrizione] = $v['_titolo'];

            return [
                'titolo' => $titolo ?? $v['titolo'],
                'descrizione' => $descrizione,
                'importo' => (int) $v['importo'],
                'scadenza' => $v['giorno'],
                'giorni_mancanti' => (int) Carbon::parse($oggi)->diffInDays(Carbon::parse($v['giorno']), false),
                'stato' => $v['stato_rata'],
                // «La mia posizione» del palazzo della rata (tappa 13); senza la rotta, nessun collegamento.
                'posizione_href' => Route::has('user.posizione') && ($v['_palazzo'] ?? null) !== null ? route('user.posizione', ['condominio' => $v['_palazzo']]) : null,
                'promemoria' => $v['promemoria'],
                'segnalabile' => $v['segnalabile'],
            ];
        }

        return null;
    }

    /** I giorni con qualcosa, con i tipi nell'ordine della legenda, per il mini calendario. @param list<array<string, mixed>> $voci @return list<array{giorno: string, tipi: list<string>}> */
    private static function giorniDelCalendario(array $voci): array
    {
        $ordine = ['rata' => 0, 'assemblea' => 1, 'condominio' => 2];
        $giorni = [];
        foreach ($voci as $v) {
            $giorni[$v['giorno']][$v['tipo']] = true;
        }
        $risposta = [];
        foreach ($giorni as $giorno => $tipi) {
            $tipi = array_keys($tipi);
            usort($tipi, fn (string $a, string $b) => $ordine[$a] <=> $ordine[$b]);
            $risposta[] = ['giorno' => (string) $giorno, 'tipi' => $tipi];
        }

        return $risposta;
    }

    /**
     * I promemoria delle rate date per la persona collegata, come li riceve la finestra della rata (`EventoPortaleResource`, con gli arretrati e i
     * crediti di prima come nell'agenda), con `segnalabile` ({@see BonificoSegnalabile}) e la segnalazione in corso: per «La mia posizione». Senza
     * cifre nel palazzo, nessuno.
     *
     * @param  list<int>  $rateIds
     * @return array<int, array{promemoria: array<string, mixed>, segnalabile: bool, segnalazione: string|null}> per rata
     */
    public static function promemoriaDelleRate(Request $request, array $rateIds, int $condominioId): array
    {
        $user = $request->user();
        $anagrafica = (int) ($user?->anagrafica?->id ?? 0);
        if ($anagrafica === 0 || $rateIds === [] || ! PosizioneDelPortale::accesa($condominioId)) {
            return [];
        }
        $eventi = EventiRataCondomino::delleRate($rateIds)
            ->whereHas('anagrafiche', fn ($q) => $q->where('anagrafiche.id', $anagrafica))
            ->with('categoria', 'condomini', 'anagrafiche')->orderBy('id')->get();
        $esito = [];
        foreach (self::conLoStorico($eventi, $anagrafica, SegnalazioniDelPortale::palazziDellaPersona($user)) as $e) {
            $meta = self::meta($e);
            // Come sarebbe senza la segnalazione, se il suo bonifico non la paga più (Coda 1244): solo per una rata in verifica.
            $libera = ($meta['status'] ?? null) === 'reported' ? self::senzaLaSegnalazione($e) : null;
            $esito[(int) ($meta['context']['rata_id'] ?? 0)] ??= [
                'liberata' => $libera === null ? null : ['promemoria' => EventoPortaleResource::make($libera)->resolve($request), 'segnalabile' => BonificoSegnalabile::per($user, $libera)],
                'promemoria' => EventoPortaleResource::make($e)->resolve($request),
                'segnalabile' => BonificoSegnalabile::per($user, $e),
                'segnalazione' => match ($meta['status'] ?? null) { 'reported' => 'in_verifica', 'rejected' => 'rifiutata', default => null },
                // La cifra unica (1.13.0-beta.6, Coda 1054): la chiave della rata nella finestra «Ho fatto il bonifico» è l'id del promemoria; il motivo del
                // rifiuto e il giorno e la cifra della segnalazione in verifica li dice la pagina («Il bonifico di € 200,00 del 20/01 è in verifica»).
                'evento_id' => (int) $e->id,
                'motivo' => ($meta['status'] ?? null) === 'rejected' && filled($meta['rejection_reason'] ?? null) ? (string) $meta['rejection_reason'] : null,
                'segnalata_il' => ($meta['status'] ?? null) === 'reported' ? ($meta['reported_at'] ?? null) : null,
                'segnalazione_id' => ($meta['status'] ?? null) === 'reported' ? ($meta['segnalazione_id'] ?? null) : null,
                'importo_segnalato' => ($meta['status'] ?? null) === 'reported' && isset($meta['importo_segnalato']) ? (int) $meta['importo_segnalato'] : null,
                // Solo se questa segnalazione lo chiede: la cifra di una segnalazione di prima resta scritta (come in `CreditoService`).
                'credito_richiesto' => ($meta['status'] ?? null) === 'reported' && ! empty($meta['intent_usa_credito']) ? (int) ($meta['credito_richiesto'] ?? 0) : 0,
                // La segnalazione in verifica o rifiutata era la richiesta «Usa il credito» (rilievo V1): la pagina non la chiama bonifico.
                'richiesta_del_credito' => BonificoSegnalabile::richiestaDelCreditoAperta($meta),
            ];
        }

        return $esito;
    }

    /**
     * Gli arretrati e i crediti delle rate di prima nel promemoria di ogni rata, come li calcolava l'agenda di prima: per i palazzi della persona e i
     * piani dell'esercizio in corso. Le rate emesse e non ancora pubblicate non contano e non si nominano (Coda 1218).
     *
     * @param  Collection<int, Evento>  $eventi
     * @param  list<int>  $suoi
     * @return Collection<int, Evento>
     */
    private static function conLoStorico(Collection $eventi, int $anagrafica, array $suoi): Collection
    {
        if (! $eventi->contains(fn (Evento $e) => self::eRata($e))) {
            return $eventi;
        }
        $inCorso = Esercizio::query()->whereIn('condominio_id', $suoi)->where('stato', Esercizio::IN_CORSO)->pluck('id');
        $piani = PianoRate::query()->whereIn('condominio_id', $suoi)
            ->whereHas('gestione.esercizi', fn ($q) => $q->whereIn('esercizi.id', $inCorso))->pluck('id')->all();
        $nascoste = array_merge(...array_map(fn (int $c) => array_keys(EventiRataCondomino::nascosteA($anagrafica, $c)), $suoi));
        $calcolo = new class {
            use CalculatesFinancialWaterfall;
        };

        return $calcolo->applyFinancialWaterfall($eventi, $anagrafica, $suoi, $piani, $nascoste);
    }

    /**
     * Le unità della persona su ogni rata, con il nome del portale (1474): «Scala B, interno 3 e Box 2».
     *
     * @param  Collection<int, Evento>  $rate
     * @return array<int, string>
     */
    private static function unitaDelleRate(Collection $rate, int $anagrafica): array
    {
        $ids = $rate->map(fn (Evento $e) => (int) (self::meta($e)['context']['rata_id'] ?? 0))->filter()->unique()->values()->all();
        if ($ids === [] || $anagrafica === 0) {
            return [];
        }

        return RataQuote::query()->whereIn('rata_id', $ids)->where('anagrafica_id', $anagrafica)->whereNotNull('immobile_id')
            ->with(['immobile.scala:id,name', 'immobile.tipologiaImmobile:id,nome'])->orderBy('immobile_id')->get()
            ->groupBy('rata_id')
            ->map(fn (Collection $quote) => TelaioDelPortale::unisci($quote->pluck('immobile')->filter()
                ->map(fn ($i) => TelaioDelPortale::nomeUnita($i))->unique()->values()->all()))
            ->all();
    }

    /** «Rata 4 · gestione ordinaria 2026/2027»; la rata 0 è il saldo iniziale. @param array<string, mixed> $meta */
    private static function titoloDellaRata(Evento $e, array $meta): string
    {
        [$titolo, $descrizione] = self::partiDelTitolo($meta);
        if ($titolo === null) {
            return (string) $e->title;
        }

        return $descrizione === '' ? $titolo : $titolo . ' · ' . mb_strtolower(mb_substr($descrizione, 0, 1)) . mb_substr($descrizione, 1);
    }

    /** «Rata 4» e «Gestione ordinaria 2026/2027»; il titolo `null` se il promemoria non ha il numero. @param array<string, mixed> $meta @return array{0: string|null, 1: string} */
    private static function partiDelTitolo(array $meta): array
    {
        $numero = $meta['numero_rata'] ?? null;
        $descrizione = trim((string) (($meta['gestione'] ?? '') !== '' ? $meta['gestione'] : ($meta['piano_nome'] ?? '')));
        if (! is_numeric($numero)) {
            return [null, $descrizione];
        }

        return [(int) $numero === 0 ? self::SALDO_INIZIALE : 'Rata ' . (int) $numero, $descrizione];
    }

    /** Le unità; per una rata non ancora richiesta «lo studio la chiederà più avanti»; per una pagata «pagata». @param array<string, mixed> $meta */
    private static function dettaglioDellaRata(array $meta, ?string $stato, string $unita): string
    {
        $coda = match (true) {
            $stato === 'non_emessa' => self::NON_EMESSA,
            ($meta['status'] ?? null) === 'paid', self::versataTutta($meta) => 'Pagata',
            default => '',
        };
        if ($unita === '') {
            return $coda;
        }

        return $coda === '' ? $unita : $unita . ' · ' . mb_strtolower(mb_substr($coda, 0, 1)) . mb_substr($coda, 1);
    }

    /**
     * Nella Casa: «€ 300,00 · da pagare»; una rata non ancora richiesta «non ancora richiesta», una pagata «€ 300,00 · pagata», una che il credito della
     * sua gestione copre «€ 300,00 · coperta dal tuo credito», con le parole dell'agenda ({@see self::COPERTA}); senza cifre (palazzo spento) solo
     * l'unità. Il credito degli anni prima già messo nella rata (decisione 1537 (2)): la rata che copre tutta dice «coperta dal tuo credito», senza
     * l'importo di € 0,00 e senza «pagata»; quella che copre in parte «€ 66,00 · da pagare · € 17,00 già scalati dal tuo credito».
     *
     * @param  array<string, mixed>  $voce
     * @param  array{dal_credito: int, dovuto: int}|null  $diPrima
     */
    private static function dettaglioDellaRataNellaCasa(array $voce, bool $coperta = false, ?array $diPrima = null): string
    {
        if ($voce['stato_rata'] === 'non_emessa') {
            return self::STATO_NELLA_CASA['non_emessa'];
        }
        if ($voce['importo'] === null) {
            // Senza cifre (l'interruttore del palazzo spento): né importo né stato, solo l'unità.
            return (string) $voce['dettaglio'];
        }
        $copertaDalCredito = mb_strtolower(mb_substr(self::COPERTA, 0, 1)) . mb_substr(self::COPERTA, 1);
        if ($diPrima !== null && $diPrima['dovuto'] === 0) {
            return $copertaDalCredito;
        }
        $chiave = ($voce['richiesta_del_credito'] ?? false) ? (['in_verifica' => 'credito_in_verifica', 'rifiutata' => 'credito_rifiutato'][$voce['stato_rata']] ?? $voce['stato_rata'])
            : $voce['stato_rata'];
        $stato = $coperta ? $copertaDalCredito : (self::STATO_NELLA_CASA[$chiave] ?? 'pagata');
        $dettaglio = MoneyHelper::format((int) $voce['importo']) . ' · ' . $stato . (isset($voce['_gia_segnalato']) ? ' · ' . $voce['_gia_segnalato'] : '');

        return $diPrima !== null ? $dettaglio . ' · ' . self::fraseDalCredito($diPrima['dal_credito']) : $dettaglio;
    }

    /**
     * La rata versata tutta anche se il promemoria non dice «paid» (decisione 1538): non resta niente su un importo da pagare. Il caso: il saldo
     * iniziale di Cecilia, € 100,00 versati, aveva ancora lo stato di una segnalazione rifiutata, e l'agenda lo mostrava da € 0,00 con «Bonifico da
     * rivedere» e «Come pagare». Una rata a credito (importo sotto zero) non è «versata»: resta come prima.
     *
     * @param  array<string, mixed>  $meta
     */
    private static function versataTutta(array $meta): bool
    {
        return array_key_exists('importo_restante', $meta) && (int) $meta['importo_restante'] === 0 && (int) ($meta['importo_originale'] ?? 0) > 0;
    }

    /** Quanto resta da versare, in centesimi; per una rata pagata quanto era. @param array<string, mixed> $meta */
    private static function importoDellaRata(array $meta): int
    {
        if (($meta['status'] ?? null) === 'paid' || self::versataTutta($meta) || ! array_key_exists('importo_restante', $meta)) {
            return (int) ($meta['importo_originale'] ?? 0);
        }

        return (int) $meta['importo_restante'];
    }

    /** L'id stabile della voce: la rata per il suo promemoria, la data di una serie con il suo giorno. */
    private static function idDellaVoce(Evento $e): string
    {
        if (self::eRata($e)) {
            return 'rata-' . $e->id;
        }

        return $e->recurrence_id !== null ? 'ev-' . $e->id . '-' . str_replace('-', '', self::giorno($e)) : 'ev-' . $e->id;
    }

    /** Il giorno della data, come si legge (le ore dell'agenda sono scritte come si leggono a Roma). */
    private static function giorno(Evento $e): string
    {
        return ($e->occurs_at ?? $e->start_time)?->format('Y-m-d') ?? DateHelper::oggiUtente();
    }

    /** «8», «8:30». */
    private static function ora(\DateTimeInterface $istante): string
    {
        $minuti = $istante->format('i');

        return (int) $istante->format('G') . ($minuti === '00' ? '' : ':' . $minuti);
    }

    /** @return array<string, mixed> */
    private static function meta(Evento $e): array
    {
        $meta = $e->meta;
        if (is_string($meta)) {
            $meta = json_decode($meta, true);
        }

        return is_array($meta) ? $meta : [];
    }

    /** Un testo per il `.ics` (RFC 5545): le barre, i punti e virgola, le virgole e gli a capo protetti. */
    private static function testoIcs(string $testo): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], $testo);
    }

    /** Una riga del `.ics` piegata a 75 byte, come vuole la norma: la continuazione comincia con uno spazio. */
    private static function piegaIcs(string $riga): string
    {
        $pezzi = [];
        $limite = 75;
        while (strlen($riga) > $limite) {
            $pezzo = mb_strcut($riga, 0, $limite, 'UTF-8');
            $pezzi[] = $pezzo;
            $riga = substr($riga, strlen($pezzo));
            $limite = 74;
        }
        $pezzi[] = $riga;

        return implode("\r\n ", $pezzi);
    }
}
