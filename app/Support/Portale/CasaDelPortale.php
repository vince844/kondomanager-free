<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Http\Resources\Portale\PalazziDelCondomino;
use App\Models\Comunicazione;
use App\Models\ComunicazioneLettura;
use App\Models\Segnalazione;
use App\Models\User;
use App\Support\Comunicazioni\ContatoriElenco;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * La Casa del portale nella tappa 12 (1.13.0-beta.5; decisioni 1490, 1493, 1495, scelta B13): «Da fare per te» con le rate (tappa 13) e le conferme di lettura, e i riquadri
 * della bacheca e delle segnalazioni, letti dalle stesse domande delle loro pagine ({@see BachecaDelPortale}, {@see SegnalazioniDelPortale}): la Casa non
 * mostra mai una riga che la pagina nasconde. L'agenda e i documenti sono in {@see AgendaDelPortale::perLaCasa()} e {@see DocumentiDelPortale::perLaCasa()}.
 *
 * Un riquadro arriva `null` solo se la persona non ha il permesso di quella parte (1493): la pagina non lo mostra. Altrimenti è l'elenco, anche vuoto.
 *
 * Dalla tappa 14 (decisione 1521, Casa G) i quattro riquadri sono le linguette di una scheda sola, ognuna con il suo numero ({@see linguette()}). Le righe
 * arrivano troncate (cinque, quattro), quindi i numeri li conta il server sulle stesse domande delle righe.
 */
final class CasaDelPortale
{
    /** Le righe della bacheca e delle segnalazioni nella Casa: la pagina ne mostra cinque. */
    private const RIGHE = 5;

    /** Il testo della conferma in «Da fare per te», come nei casi di F. */
    public const TESTO_DELLA_CONFERMA = 'Lo studio chiede di confermare che l\'hai letta.';

    /** Le parole dell'ultima tappa di una segnalazione nel dettaglio della riga. */
    private const TAPPE = [
        'segnalata' => 'inviata allo studio',
        'presa_in_carico' => 'presa in carico dallo studio',
        'portata_in_assemblea' => 'portata in assemblea',
        'deliberata' => 'deliberata in assemblea',
        'lavori_ordinati' => 'lavori ordinati',
    ];

    /** Le parole delle rate in «Da fare per te» (tappa 13). */
    public const TESTO_DELLA_RATA = 'Paghi con un bonifico, poi lo segnali qui.';

    public const TESTO_DELLA_RIFIUTATA = 'Lo studio non ha trovato il bonifico che hai segnalato: controlla e segnalalo di nuovo.';

    /** La cifra unica (Coda 1054): più rate del palazzo in una voce sola, «Rate 1 e R3, in un bonifico solo.». */
    public const TESTO_UN_BONIFICO_SOLO = 'in un bonifico solo.';

    /** Una gestione che si paga a parte (decisione 1611 (3)): «Lavori facciata 2026, rata F2: si paga a parte, con un bonifico suo.». */
    public const TESTO_A_PARTE = 'si paga a parte, con un bonifico suo.';

    /**
     * Il credito paga tutte le rate della cifra (decisione 1614): «Non devi versare niente: il tuo credito paga la rata 1.», e la voce porta alla finestra
     * dove si chiede allo studio di usarlo. `:rate` è «la rata 1» o «le rate 1 e R3».
     */
    public const TESTO_PAGA_IL_CREDITO = 'Non devi versare niente: il tuo credito paga :rate.';

    /** Il titolo della voce quando il credito paga tutto. */
    public const TITOLO_PAGA_IL_CREDITO = 'Niente da versare';

    /** Lo stesso con le segnalazioni spente (decisione 1615, scelta delegata): niente da chiedere, la rata la chiude lo studio. */
    public const TESTO_PAGA_IL_CREDITO_SENZA_RICHIESTA = 'Il tuo credito paga :rate: non devi versare niente adesso.';

    /**
     * Una rata che dal portale non si segnala, perché non ha il suo promemoria (Coda 1211): è da pagare, e la voce lo dice. Da sola, «Rata 2 · Ordinaria
     * 2027: per pagarla chiedi allo studio.», con la sua cifra; insieme ad altre, «Rata 2 · Ordinaria 2027, € 50,00, non è nella cifra: per pagarla
     * chiedi allo studio.».
     */
    public const TESTO_FUORI = 'per pagarla chiedi allo studio.';

    /** La stessa, per più rate. */
    public const TESTO_FUORI_PIU = 'per pagarle chiedi allo studio.';

    /**
     * Quanto è già tolto dalla cifra (Coda 1232, T2): «Dalla cifra sono già tolti € 150,00 del tuo credito.». Il caso: Verdi ha due rate scadute da
     * € 230,00 e € 150,00 di credito; la Casa dice «€ 310,00 già scaduti» e i punti rossi della linea fanno € 460,00.
     */
    public const TESTO_GIA_TOLTI = 'Dalla cifra sono già tolti :parti.';

    public const TESTO_DEL_TUO_CREDITO = ':importo del tuo credito';

    /** La parte di una rata coperta da un bonifico ancora in verifica (Coda 1219). */
    public const TESTO_CHE_HAI_SEGNALATO = ':importo che hai già segnalato';

    /** Il titolo della voce quando il credito paga le rate che si segnalano, e ne resta una che si paga chiedendo allo studio. */
    public const TITOLO_NIENTE_BONIFICO = 'Niente bonifico';

    /** Il testo di quella voce, prima della rata che resta. */
    public const TESTO_IL_CREDITO_PAGA = 'Il tuo credito paga :rate.';

    /**
     * La richiesta «Usa il credito» che lo studio ha rifiutato con «Non serve» (rilievo V1 della tappa 5): non è un bonifico che lo studio non ha trovato.
     * «Lo studio non ha usato il tuo credito per la rata 1: «Il credito lo usiamo per il conguaglio».» La richiesta si può rifare.
     */
    public const TESTO_DEL_CREDITO_RIFIUTATO = 'Lo studio non ha usato il tuo credito per :rate: «:motivo».';

    /** La stessa, senza il motivo dello studio. */
    public const TESTO_DEL_CREDITO_RIFIUTATO_SENZA_MOTIVO = 'Lo studio non ha usato il tuo credito per :rate.';

    /**
     * «Da fare per te»: prima le rate (tappa 13), poi le deleghe non accettate da cambiare (tappa 15, {@see AssembleeDelPortale::daFare()}), poi le
     * comunicazioni da confermare (decisione 1495). L'ordine lo decide il server (decisione 724).
     *
     * @return list<array<string, mixed>>
     */
    public static function daFare(Request $request): array
    {
        return [...self::rate($request), ...AssembleeDelPortale::daFare($request), ...self::conferme($request)];
    }

    /**
     * Le cifre da versare di tutti i palazzi della persona (1.13.0-beta.6, cifra unica, Coda 1054): una voce per palazzo con la cifra di serie del suo
     * bonifico ({@see PosizioneDelPortale::bonifici()}: le scadute e tutte le rate del prossimo giorno di scadenza, delle gestioni che non si pagano a
     * parte), e una voce per ogni gestione che si paga a parte, con la sua. Prima c'era una voce per rata, ognuna con «Ho fatto il bonifico»: Mario
     * Rossi vedeva la rata 1 (€ 120,00) e la R3 (€ 80,00) del 31/01 e segnalava due volte lo stesso bonifico. Ora vede «Da versare entro il 31/01»,
     * «Rate 1 e R3, in un bonifico solo», € 200,00.
     *
     * «Come pagare» porta a «La mia posizione»; «Ho fatto il bonifico» porta a «La mia posizione» con la finestra del bonifico aperta (`?bonifico=`,
     * {@see PosizioneDelPortale::apriBonifico()}). Una segnalazione rifiutata resta, «Da rivedere», finché la rata è da versare. Un bonifico già
     * segnalato e in verifica, o una cifra coperta tutta dal credito, non è una cosa da fare. Un palazzo con l'interruttore spento non ha nessuna voce
     * (decisione 1510): la scadenza resta solo nell'agenda, senza importo, e le cifre non partono.
     *
     * @return list<array<string, mixed>>
     */
    public static function rate(Request $request): array
    {
        $anagrafica = $request->user()?->anagrafica;
        $palazzi = TelaioDelPortale::palazzi($request);
        if ($anagrafica === null || $palazzi === []) {
            return [];
        }
        $voci = [];
        foreach ($palazzi as $palazzo) {
            $id = (int) $palazzo['id'];
            $lettura = PosizioneDelPortale::accesa($id) ? PosizioneDelPortale::lettura($request, $id) : null;
            if ($lettura === null) {
                continue;
            }
            foreach (PosizioneDelPortale::bonifici($lettura) as $b) {
                $voce = self::voceDelBonifico($b, $id, count($palazzi) > 1 ? (string) $palazzo['nome'] : null);
                if ($voce !== null) {
                    $voci[] = $voce;
                }
            }
        }
        // Nello stesso giorno la voce del palazzo viene prima di quella di una gestione che si paga a parte (cifra unica, Coda 1054): è la cifra di tutti, e
        // la gestione a parte è l'eccezione; con lo stesso palazzo e lo stesso giorno, poi, per id.
        usort($voci, fn (array $a, array $b) => [$a['giorno'] ?? '9999', ($a['bonifico'] ?? 'palazzo') === 'palazzo' ? 0 : 1, $a['id']]
            <=> [$b['giorno'] ?? '9999', ($b['bonifico'] ?? 'palazzo') === 'palazzo' ? 0 : 1, $b['id']]);

        return $voci;
    }

    /**
     * La voce di «Da fare per te» di un bonifico, o `null` se non c'è niente da fare: né una cifra di serie da versare, né una segnalazione rifiutata da
     * rivedere, né una rata che si paga chiedendo allo studio.
     *
     * @param  array<string, mixed>  $b  un bonifico di {@see PosizioneDelPortale::bonifici()}
     * @return array<string, mixed>|null
     */
    private static function voceDelBonifico(array $b, int $condominioId, ?string $nomeDelPalazzo): ?array
    {
        $diSerie = array_values(array_filter($b['rate'], fn (array $r) => $r['di_serie']));
        $rifiutate = array_values(array_filter($b['rate'], fn (array $r) => $r['segnalazione'] === 'rifiutata' && $r['segnalabile']));
        $rifiutata = $rifiutate !== [];
        // Le rifiutate sono tutte richieste «Usa il credito» (rilievo V1): la voce dice che lo studio non ha usato il credito, con il suo motivo.
        $creditoRifiutato = $rifiutata && ! collect($rifiutate)->contains(fn (array $r) => ! ($r['richiesta_del_credito'] ?? false));
        // La cifra a zero con rate di serie: il credito le paga tutte (decisione 1614, rilievo U1 della tappa 5). La voce lo dice, e non chiede un bonifico.
        $pagaIlCredito = ($b['paga_il_credito'] ?? []) !== [];
        // «Niente da versare»: il credito paga tutto, e non c'è un bonifico rifiutato da rivedere (la richiesta del credito rifiutata sì: si rifà).
        $nienteDaVersare = $pagaIlCredito && (! $rifiutata || $creditoRifiutato);
        // Le rate di adesso che dal portale non si segnalano: fuori dalla cifra, ma da pagare (la stessa regola di «Da pagare adesso», `rateFuoriDallaCifra`).
        $fuori = array_values(array_filter($b['rate'], fn (array $r) => $r['nella_finestra'] && ! $r['di_serie'] && ! $r['coperta']
            && $r['segnalazione'] !== 'in_verifica' && (int) $r['da_versare'] > 0));
        if ((int) $b['cifra'] <= 0 && ! $rifiutata && ! $pagaIlCredito) {
            return $fuori === [] ? null : self::voceDelleRateFuori($b, $fuori, $condominioId, $nomeDelPalazzo);
        }
        // «I condòmini possono segnalare i bonifici» spento (decisione 1615): la voce resta, con la cifra e «Come pagare», senza la richiesta.
        $segnalazioni = PosizioneDelPortale::segnalazioniAccese($condominioId);
        $posizione = Route::has('user.posizione');
        $comePagare = ['etichetta' => 'portale.casa.azioni.come_pagare', 'principale' => false,
            'href' => $posizione ? route('user.posizione', ['condominio' => $condominioId]) : null, 'promemoria' => null];
        $puo = $segnalazioni && collect($b['rate'])->contains(fn (array $r) => $r['segnalabile']);
        $segnala = $puo && $posizione
            ? ['etichetta' => $pagaIlCredito ? 'portale.bonifico.chiedi_il_credito' : ($rifiutata && ! $creditoRifiutato ? 'portale.rate.segnala_di_nuovo' : 'portale.rate.segnala'), 'principale' => true,
                'href' => route('user.posizione', ['condominio' => $condominioId, 'bonifico' => $b['chiave']]), 'promemoria' => null]
            : null;
        $entro = $b['entro'];
        // Il giorno del badge: con una rata scaduta che chiede un versamento, la scadenza più vecchia («Scaduta il 05/12»), anche se il titolo dice
        // «Da versare entro il 05/01»; altrimenti il prossimo giorno. Una scaduta che il credito paga tutta non fa «scaduta» (1525 (2)): Cecilia ha
        // € 1,09 scaduti il 05/12, € 359,28 di credito e la rata 2 entro il 05/01; il credito paga gli € 1,09, e la voce è «da pagare» entro il 05/01.
        // Conta anche la scaduta che dal portale non si segnala: è da pagare lo stesso.
        $scadute = collect([...$diSerie, ...$fuori])->filter(fn (array $r) => $r['scaduta'] && (int) $r['da_versare'] > 0)->pluck('scadenza')->filter();
        $giorno = $scadute->isNotEmpty() ? $scadute->min()
            : ($entro ?? (collect($diSerie)->pluck('scadenza')->filter()->min() ?? collect($b['rate'])->pluck('scadenza')->filter()->min()));
        // Quanto della cifra è già scaduto e quanto scade il prossimo giorno (decisione 1672): «€ 240,00 già scaduti, € 60,00 entro il 05/01». Il caso:
        // Cecilia deve € 300,00, le rate 1 e 2 scadute (€ 120,00 l'una) e la P2 da € 60,00 del 05/01; «Da versare entro il 05/01» sembrava di tutti e
        // € 300,00. Solo quando ci sono tutte e due le parti.
        $spaccato = self::spaccato($diSerie, $entro);
        // «Entro il 15/12» solo se della cifra scade qualcosa quel giorno (Coda 1232, T1), come nel bollettino. Il caso: Verdi deve € 230,00, tutti scaduti
        // il 15/11, perché la rata del 15/12 l'ha già segnalata o la paga il credito: «Da versare», con il badge «Scaduta · 15/11».
        $tuttaScaduta = $spaccato === null && collect($diSerie)->contains(fn (array $r) => $r['scaduta'] && (int) $r['da_versare'] > 0);
        $sigle = array_column($diSerie, 'sigla');
        $elenco = count($diSerie) === 1 ? $diSerie[0]['titolo'] : (count($sigle) > 1 ? 'Rate ' . TelaioDelPortale::unisci($sigle) : null);
        $rateDelCredito = count($sigle) === 1 ? 'la rata ' . $sigle[0] : 'le rate ' . TelaioDelPortale::unisci($sigle);
        $testo = match (true) {
            $creditoRifiutato => self::testoDelCreditoRifiutato($rifiutate),
            $pagaIlCredito && ! $rifiutata => str_replace(':rate', $rateDelCredito, match (true) {
                $fuori !== [] => self::TESTO_IL_CREDITO_PAGA,
                $segnalazioni => self::TESTO_PAGA_IL_CREDITO,
                default => self::TESTO_PAGA_IL_CREDITO_SENZA_RICHIESTA,
            }),
            $rifiutata => self::TESTO_DELLA_RIFIUTATA,
            $b['a_parte'] => $b['gestione'] . ($sigle !== [] ? (count($sigle) === 1 ? ', rata ' : ', rate ') . TelaioDelPortale::unisci($sigle) : '')
                . ': ' . self::TESTO_A_PARTE,
            $elenco === null => self::TESTO_DELLA_RATA,
            count($diSerie) === 1 => $elenco . '.',
            default => $elenco . ', ' . self::TESTO_UN_BONIFICO_SOLO,
        };
        if (! $nienteDaVersare) {
            $testo .= self::giaTolti($diSerie, credito: ! $creditoRifiutato);
        }
        if ($fuori !== []) {
            $testo .= ' ' . self::nomiDelleRate($fuori) . ', ' . self::euroUnito((int) array_sum(array_column($fuori, 'da_versare')))
                . (count($fuori) === 1 ? ', non è nella cifra: ' . self::TESTO_FUORI : ', non sono nella cifra: ' . self::TESTO_FUORI_PIU);
        }

        return [
            'id' => 'bonifico-' . $condominioId . '-' . $b['chiave'],
            'tipo' => 'rata',
            'palazzo' => $nomeDelPalazzo,
            'titolo' => $nienteDaVersare ? ($fuori !== [] ? self::TITOLO_NIENTE_BONIFICO : self::TITOLO_PAGA_IL_CREDITO)
                : self::titolo($tuttaScaduta ? null : $entro),
            'testo' => $testo,
            // «Niente da versare» senza «, € 0,00» accanto.
            'importo' => $nienteDaVersare ? null : (int) $b['cifra'],
            'spaccato' => $spaccato,
            // Il credito che paga tutto non è scaduto né da pagare: niente badge.
            'stato' => $rifiutata ? 'da_rivedere' : ($pagaIlCredito ? null : ($scadute->isNotEmpty() ? 'scaduta' : 'da_pagare')),
            'giorno' => $giorno,
            // Con il credito che paga tutto non c'è niente da versare: niente «Come pagare», solo la richiesta (se le segnalazioni sono accese).
            'azioni' => array_values(array_filter($nienteDaVersare ? [$segnala] : ($rifiutata ? [$segnala, $comePagare] : [$comePagare, $segnala]))),
            // Il bonifico della voce (`palazzo` o `gestione-<id>`): la stessa chiave di `?bonifico=` e di `bonifici` di «La mia posizione».
            'bonifico' => (string) $b['chiave'],
        ];
    }

    /**
     * La voce di un bonifico in cui restano solo rate che dal portale non si segnalano (Coda 1211): la loro cifra, la stessa di «La mia posizione», e
     * «per pagarla chiedi allo studio», con il solo «Come pagare». Il caso: rata 1 da € 100,00 e rata 2 da € 50,00, scadute e senza promemoria. Prima la
     * Casa scriveva «Niente da fare adesso» a chi doveva € 150,00.
     *
     * @param  array<string, mixed>  $b
     * @param  non-empty-list<array<string, mixed>>  $fuori
     * @return array<string, mixed>
     */
    private static function voceDelleRateFuori(array $b, array $fuori, int $condominioId, ?string $nomeDelPalazzo): array
    {
        $scadute = array_filter(array_map(fn (array $r) => $r['scaduta'] ? $r['scadenza'] : null, $fuori));
        $entro = in_array($b['entro'], array_column($fuori, 'scadenza'), true) ? $b['entro'] : null;

        return [
            'id' => 'bonifico-' . $condominioId . '-' . $b['chiave'],
            'tipo' => 'rata',
            'palazzo' => $nomeDelPalazzo,
            'titolo' => self::titolo($entro),
            'testo' => self::nomiDelleRate($fuori) . ': ' . (count($fuori) === 1 ? self::TESTO_FUORI : self::TESTO_FUORI_PIU) . self::giaTolti($fuori),
            'importo' => (int) array_sum(array_column($fuori, 'da_versare')),
            'spaccato' => self::spaccato($fuori, $entro),
            'stato' => $scadute !== [] ? 'scaduta' : 'da_pagare',
            'giorno' => $scadute !== [] ? min($scadute) : $entro,
            'azioni' => [['etichetta' => 'portale.casa.azioni.come_pagare', 'principale' => false,
                'href' => Route::has('user.posizione') ? route('user.posizione', ['condominio' => $condominioId]) : null, 'promemoria' => null]],
            'bonifico' => (string) $b['chiave'],
        ];
    }

    /** «Da versare entro il 15/12», o «Da versare» senza un giorno. */
    private static function titolo(?string $entro): string
    {
        return $entro !== null ? 'Da versare entro il ' . substr($entro, 8, 2) . '/' . substr($entro, 5, 2) : 'Da versare';
    }

    /**
     * Quanto di queste rate è già scaduto e quanto scade il prossimo giorno (decisione 1672), o `null` se manca una delle due parti: «€ 230,00 già scaduti,
     * € 390,00 entro il 15/12». Le due parti fanno la cifra della voce.
     *
     * @param  list<array<string, mixed>>  $rate
     * @return array{scaduto: int, resto: int, entro: string}|null
     */
    private static function spaccato(array $rate, ?string $entro): ?array
    {
        [$scadute, $daScadere] = collect($rate)->partition(fn (array $r) => $r['scaduta']);
        $scaduto = (int) $scadute->sum('da_versare');
        $resto = (int) $daScadere->sum('da_versare');

        return $entro !== null && $scaduto > 0 && $resto > 0 ? ['scaduto' => $scaduto, 'resto' => $resto, 'entro' => $entro] : null;
    }

    /**
     * La frase che lega la cifra ai punti della linea quando una parte delle rate è già coperta (Coda 1232, T2): « Dalla cifra sono già tolti € 150,00 del
     * tuo credito.», con lo spazio davanti, o niente. Con un credito che lo studio non ha usato la voce ne parla già: resta fuori.
     *
     * @param  list<array<string, mixed>>  $rate
     */
    private static function giaTolti(array $rate, bool $credito = true): string
    {
        $parti = array_filter([
            self::TESTO_DEL_TUO_CREDITO => $credito ? (int) array_sum(array_column($rate, 'dal_credito_ora')) : 0,
            self::TESTO_CHE_HAI_SEGNALATO => (int) array_sum(array_column($rate, 'gia_segnalato')),
        ]);

        return $parti === [] ? '' : ' ' . str_replace(':parti', TelaioDelPortale::unisci(array_map(
            fn (string $testo, int $cents) => str_replace(':importo', self::euroUnito($cents), $testo), array_keys($parti), $parti)), self::TESTO_GIA_TOLTI);
    }

    /** «€» e la cifra restano sulla stessa riga anche nella scheda stretta. */
    private static function euroUnito(int $cents): string
    {
        return str_replace(' ', "\u{00A0}", MoneyHelper::format($cents));
    }

    /** «Rata 2 · Ordinaria 2027», o «Rate 1 e R3» per più rate. @param  list<array<string, mixed>>  $rate */
    private static function nomiDelleRate(array $rate): string
    {
        return count($rate) === 1 ? (string) $rate[0]['titolo'] : 'Rate ' . TelaioDelPortale::unisci(array_column($rate, 'sigla'));
    }

    /**
     * «Lo studio non ha usato il tuo credito per la rata 1: «Il credito lo usiamo per il conguaglio».»: le sigle delle rate rifiutate e il motivo dello
     * studio (lo stesso per tutta la richiesta: il primo che c'è).
     *
     * @param  list<array<string, mixed>>  $rifiutate
     */
    private static function testoDelCreditoRifiutato(array $rifiutate): string
    {
        $sigle = array_values(array_unique(array_column($rifiutate, 'sigla')));
        $rate = count($sigle) === 1 ? 'la rata ' . $sigle[0] : 'le rate ' . TelaioDelPortale::unisci($sigle);
        // Il motivo intero è nella finestra della rata; qui, al più 200 caratteri.
        $motivo = collect($rifiutate)->pluck('motivo')->map(fn ($m) => trim((string) $m))->first(fn (string $m) => $m !== '');
        $motivo = $motivo === null ? null : \Illuminate\Support\Str::limit($motivo, 200, '…');

        return $motivo === null
            ? str_replace(':rate', $rate, self::TESTO_DEL_CREDITO_RIFIUTATO_SENZA_MOTIVO)
            : str_replace([':rate', ':motivo'], [$rate, $motivo], self::TESTO_DEL_CREDITO_RIFIUTATO);
    }

    /**
     * Le comunicazioni che la persona deve confermare (decisione 1495), di tutti i suoi palazzi, dalla più vecchia; ognuna resta finché non conferma o
     * lo studio non toglie la richiesta. Le deleghe sono in {@see AssembleeDelPortale::daFare()}; i verbali nuovi non sono ancora fra le cose da fare.
     *
     * @return list<array<string, mixed>>
     */
    public static function conferme(Request $request): array
    {
        $user = $request->user();
        if (! Gate::forUser($user)->allows('elencoNelPortale', Comunicazione::class)) {
            return [];
        }
        $palazzi = TelaioDelPortale::palazzi($request);
        $scelto = TelaioDelPortale::scelto($request);

        return BachecaDelPortale::daConfermare(Comunicazione::query()->visibiliNelPortale($user), $user)
            ->with('condomini:id,nome')
            ->orderByRaw('COALESCE(pubblicata_il, created_at) ASC')->orderBy('id')
            ->get()
            ->map(function (Comunicazione $c) use ($request, $palazzi, $scelto) {
                $suoi = PalazziDelCondomino::fra($request, $c->condomini);
                $palazzo = $suoi->firstWhere('id', $scelto) ?? $suoi->first();

                return [
                    'id' => 'conferma-' . $c->id,
                    'tipo' => 'conferma',
                    'palazzo' => count($palazzi) > 1 && $palazzo !== null ? (string) $palazzo->nome : null,
                    'titolo' => (string) $c->subject,
                    'testo' => self::TESTO_DELLA_CONFERMA,
                    'importo' => null,
                    'stato' => 'da_confermare',
                    'giorno' => null,
                    'azioni' => [[
                        'etichetta' => 'portale.casa.azioni.leggi_e_conferma',
                        'principale' => true,
                        'href' => route('user.comunicazioni.show', $c->id),
                        'promemoria' => null,
                    ]],
                ];
            })->values()->all();
    }

    /**
     * La bacheca nella Casa (`ComunicazioneNellaCasa`): le prime cinque del palazzo scelto, nell'ordine della bacheca; `null` senza il permesso di
     * vedere le comunicazioni. «Letta» dopo la conferma, o dopo l'apertura se lo studio registra le aperture (scelta B10); il resto «da leggere».
     *
     * @return list<array<string, mixed>>|null
     */
    public static function bacheca(Request $request): ?array
    {
        $user = $request->user();
        if (! Gate::forUser($user)->allows('elencoNelPortale', Comunicazione::class)) {
            return null;
        }
        $comunicazioni = BachecaDelPortale::inOrdine(BachecaDelPortale::visibili($user, TelaioDelPortale::scelto($request)))
            ->with(['condomini', 'anagrafiche', 'createdBy.anagrafica'])->limit(self::RIGHE)->get();
        if ($comunicazioni->isEmpty()) {
            return [];
        }
        $contatori = ContatoriElenco::per($user, $comunicazioni, 'user');
        $letture = ComunicazioneLettura::query()->where('user_id', $user->id)->whereIn('comunicazione_id', $comunicazioni->pluck('id'))->get()
            ->keyBy('comunicazione_id');
        $registra = BachecaDelPortale::registraAperture();

        return $comunicazioni->map(function (Comunicazione $c) use ($user, $contatori, $letture, $registra) {
            $lettura = $letture->get($c->id);
            $diAltri = $c->created_by === null || (int) $c->created_by !== (int) $user->id;
            $pubblicata = (bool) $c->is_published && (bool) $c->is_approved;
            $giorno = TestoDelPortale::giorno($c->pubblicata_il ?? $c->created_at);
            $data = $giorno !== null ? substr($giorno, 8, 2) . '/' . substr($giorno, 5, 2) : null;
            $allegati = (int) ($contatori[$c->id]['allegati'] ?? 0);
            $stato = match (true) {
                (bool) $c->chiedi_presa_visione && $pubblicata && $diAltri && $lettura?->presa_visione_il === null => 'da_confermare',
                ! $diAltri || $lettura?->presa_visione_il !== null || ($registra && $lettura?->aperta_il !== null) => 'letta',
                default => 'da_leggere',
            };

            return [
                'id' => (int) $c->id,
                'titolo' => (string) $c->subject,
                'incipit' => TestoDelPortale::incipit($c->description),
                'mittente' => BachecaDelPortale::mittente($c),
                'giorno' => $giorno,
                'data' => $data,
                'allegati' => $allegati,
                'dettaglio' => implode(' · ', array_filter([$data, $allegati > 0 ? ($allegati === 1 ? '1 allegato' : $allegati . ' allegati') : null])),
                'stato' => $stato,
                'non_uscita' => NonAncoraUscito::stato($c),
                'href' => route('user.comunicazioni.show', $c->id),
            ];
        })->values()->all();
    }

    /**
     * Le segnalazioni nella Casa (`SegnalazioneNellaCasa`): «Le tue» del palazzo scelto ancora aperte o in lavorazione, nell'ordine del loro elenco
     * (scelta B13), le prime cinque; `null` senza il permesso di vedere le segnalazioni. Le risolte restano in «Vedi tutte» (tappa 14, scelta D3: la
     * linguetta conta le aperte e il suo vuoto dice «Nessuna segnalazione aperta»). Il dettaglio dice da quando e a che punto è: «Dal 10/11 · presa in
     * carico dallo studio».
     *
     * @return list<array<string, mixed>>|null
     */
    public static function segnalazioni(Request $request): ?array
    {
        $user = $request->user();
        if (! Gate::forUser($user)->allows('elencoNelPortale', Segnalazione::class)) {
            return null;
        }
        $segnalazioni = self::segnalazioniAperte($user, TelaioDelPortale::scelto($request))
            ->with(['createdBy.anagrafica'])->get();
        $righe = array_slice(SegnalazioniDelPortale::righe($user, $segnalazioni), 0, self::RIGHE);

        return array_map(fn (array $r) => [
            'id' => $r['id'],
            'titolo' => $r['titolo'],
            'incipit' => $r['incipit'],
            'mittente' => $r['mittente'],
            'giorno' => $r['giorno'],
            'dettaglio' => self::dettaglioDellaSegnalazione($r),
            'stato' => $r['stato'],
            'non_uscita' => $r['non_uscita'],
            'href' => $r['href'],
        ], $righe);
    }

    /**
     * I numeri delle linguette della Casa (`NumeriDelleLinguette`, tappa 14, decisione 1521): contati sul palazzo scelto con le stesse domande delle righe,
     * senza il loro tetto. Una linguetta è `null` quando il suo riquadro è `null` (manca il permesso, 1493): la pagina non la mostra.
     *
     * - **Bacheca**: le comunicazioni da leggere e quelle da confermare, ognuna una volta sola (lo stato della riga di {@see bacheca()}).
     * - **Segnalazioni**: «Le tue» aperte o in lavorazione (D3).
     * - **Agenda**: tutte le date da oggi che la Casa considera, non solo le quattro che mostra (D5).
     * - **Documenti**: i documenti nuovi, lo stesso numero del menu ({@see TelaioDelPortale::conteggi()}).
     *
     * @param  list<array<string, mixed>>|null  $bacheca  i riquadri già letti per la stessa pagina: dicono quali linguette ci sono
     * @param  list<array<string, mixed>>|null  $segnalazioni
     * @param  list<array<string, mixed>>|null  $agenda
     * @param  list<array<string, mixed>>|null  $documenti
     * @return array{bacheca: int|null, segnalazioni: int|null, agenda: int|null, documenti: int|null}
     */
    public static function linguette(Request $request, ?array $bacheca, ?array $segnalazioni, ?array $agenda, ?array $documenti): array
    {
        $user = $request->user();
        $scelto = TelaioDelPortale::scelto($request);

        return [
            'bacheca' => $bacheca === null ? null : self::quanteDaLeggere($user, $scelto),
            'segnalazioni' => $segnalazioni === null ? null : self::segnalazioniAperte($user, $scelto)->count(),
            'agenda' => $agenda === null ? null : self::quanteDateInArrivo($request, $scelto),
            'documenti' => $documenti === null ? null : (int) (TelaioDelPortale::conteggi($request)['documenti'] ?? 0),
        ];
    }

    /**
     * Le comunicazioni del palazzo che la riga della bacheca chiama «Da leggere» o «Da confermare»: di altri (quindi pubblicate e approvate, la sola
     * regola con cui il portale mostra quelle degli altri), senza la presa visione della persona; se lo studio registra le aperture, quelle che chiedono la
     * conferma o che la persona non ha ancora aperto. Con le aperture spente ogni comunicazione di altri non confermata è «da leggere».
     */
    private static function quanteDaLeggere(User $user, ?int $palazzo): int
    {
        $query = BachecaDelPortale::visibili($user, $palazzo)
            ->where('is_published', true)->where('is_approved', true)
            ->where(fn (Builder $q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $user->id))
            ->whereDoesntHave('letture', fn (Builder $l) => $l->where('user_id', $user->id)->whereNotNull('presa_visione_il'));
        if (BachecaDelPortale::registraAperture()) {
            $query->where(fn (Builder $q) => $q->where('chiedi_presa_visione', true)
                ->orWhereDoesntHave('letture', fn (Builder $l) => $l->where('user_id', $user->id)->whereNotNull('aperta_il')));
        }

        return $query->count();
    }

    /** «Le tue» segnalazioni del palazzo, aperte o in lavorazione: le righe della Casa e il numero della linguetta. @return Builder<Segnalazione> */
    private static function segnalazioniAperte(User $user, ?int $palazzo): Builder
    {
        return SegnalazioniDelPortale::conLoStato(SegnalazioniDelPortale::tue(SegnalazioniDelPortale::visibili($user, $palazzo), $user), 'aperte');
    }

    /** Le date da oggi che {@see AgendaDelPortale::perLaCasa()} considera prima di tenerne quattro: stessa domanda, stesso filtro. */
    private static function quanteDateInArrivo(Request $request, ?int $palazzo): int
    {
        $oggi = DateHelper::oggiUtente();
        $voci = AgendaDelPortale::voci($request, AgendaDelPortale::eventi($request->user(), $palazzo), false);

        return count(array_filter($voci, fn (array $v) => $v['giorno'] >= $oggi));
    }

    /** @param array<string, mixed> $riga una riga di {@see SegnalazioniDelPortale::righe()} */
    private static function dettaglioDellaSegnalazione(array $riga): string
    {
        $tappa = (array) $riga['ultima_tappa'];
        $commenti = (int) $riga['commenti'];
        $quantiCommenti = $commenti > 0 ? ($commenti === 1 ? '1 commento' : $commenti . ' commenti') : null;
        if ($riga['stato'] === 'chiusa') {
            $giorno = ($tappa['tipo'] ?? null) === 'chiusa' ? (string) $tappa['giorno'] : null;

            return implode(' · ', array_filter([$giorno !== null ? 'Chiusa il ' . self::giornoCorto($giorno) : 'Chiusa', $quantiCommenti]));
        }
        $aChePunto = self::TAPPE[$tappa['tipo'] ?? 'segnalata'] ?? self::TAPPE['segnalata'];
        if (in_array($tappa['tipo'] ?? null, ['portata_in_assemblea', 'deliberata'], true) && ($tappa['punto'] ?? null) !== null) {
            $aChePunto .= ', punto ' . $tappa['punto'];
        }

        return 'Dal ' . self::giornoCorto((string) $riga['giorno']) . ' · ' . $aChePunto;
    }

    /** «10/11» da `AAAA-MM-GG`. */
    private static function giornoCorto(string $giorno): string
    {
        return substr($giorno, 8, 2) . '/' . substr($giorno, 5, 2);
    }
}
