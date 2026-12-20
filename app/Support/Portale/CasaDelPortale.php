<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Helpers\DateHelper;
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

    public const TESTO_DEL_PREGRESSO = 'È il debito della gestione di prima.';

    public const TESTO_DELLA_PARZIALE = 'Ne resta una parte da pagare.';

    public const TESTO_DELLA_RIFIUTATA = 'Lo studio non ha trovato il bonifico che hai segnalato: controlla e segnalalo di nuovo.';

    private const MESI = [1 => 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];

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
     * Le rate da pagare di tutti i palazzi della persona, dalla scadenza più vecchia: le scadute non pagate e, per palazzo, la prossima non ancora
     * scaduta ({@see PosizioneDelPortale::rateDaFare()}). Con «Ho fatto il bonifico» quando il server lo accetta e «Come pagare» verso «La mia
     * posizione». Un palazzo con l'interruttore spento non ha nessuna rata qui (decisione 1510): la scadenza resta solo nell'agenda, senza importo, e
     * le cifre non partono.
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
            foreach (PosizioneDelPortale::rateDaFare($lettura) as $r) {
                $principale = $lettura['info_piani'][$r['piano_id']]['principale'] ?? false;
                $titolo = $r['numero'] === 0 ? PosizioneDelPortale::TITOLO_INIZIO
                    : 'Rata ' . ($principale ? $r['numero'] : $r['sigla']) . ($r['scadenza'] !== null ? ' di ' . self::MESI[(int) substr($r['scadenza'], 5, 2)] : '');
                $rifiutata = $r['segnalazione'] === 'rifiutata';
                $promemoria = $r['promemoria'];
                $comePagare = ['etichetta' => 'portale.casa.azioni.come_pagare', 'principale' => false,
                    'href' => Route::has('user.posizione') ? route('user.posizione', ['condominio' => $id]) : null, 'promemoria' => null];
                $segnala = $r['segnalabile'] && $promemoria !== null
                    ? ['etichetta' => $rifiutata ? 'portale.rate.segnala_di_nuovo' : 'portale.rate.segnala', 'principale' => true, 'href' => null, 'promemoria' => $promemoria]
                    : null;
                $voci[] = [
                    'id' => 'rata-' . ($promemoria['id'] ?? ('r' . $r['rata_id'])),
                    'tipo' => 'rata',
                    'palazzo' => count($palazzi) > 1 ? (string) $palazzo['nome'] : null,
                    'titolo' => $titolo,
                    'testo' => match (true) {
                        $rifiutata => self::TESTO_DELLA_RIFIUTATA,
                        $r['numero'] === 0 => self::TESTO_DEL_PREGRESSO,
                        $r['versato'] > 0 => self::TESTO_DELLA_PARZIALE,
                        default => self::TESTO_DELLA_RATA,
                    },
                    'importo' => $r['residuo'],
                    'stato' => $rifiutata ? 'da_rivedere' : ($r['_scaduta'] ? 'scaduta' : 'da_pagare'),
                    'giorno' => $r['scadenza'],
                    'azioni' => array_values(array_filter($rifiutata ? [$segnala, $comePagare] : [$comePagare, $segnala])),
                ];
            }
        }
        usort($voci, fn (array $a, array $b) => [$a['giorno'] ?? '9999', $a['id']] <=> [$b['giorno'] ?? '9999', $b['id']]);

        return $voci;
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
