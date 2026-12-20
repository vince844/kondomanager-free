<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Incassi;

use App\Actions\Gestionale\Movimenti\StoreIncassoRateAction;
use App\Actions\Gestionale\Movimenti\StornoIncassoRateAction;
use App\Enums\NaturaStorno;
use App\Enums\TipoMovimentoContabile;
use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Evento;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\ScritturaContabile;
use App\Services\Gestionale\Accessori\VersamentoDegliEredi;
use App\Services\Gestionale\Debiti\Scadenza;
use App\Services\Gestionale\EventiRataCondomino;
use App\Services\Gestionale\Esercizi\EsercizioDellaData;
use App\Services\Gestionale\Esercizi\EsitoDellaData;
use App\Services\Gestionale\Esercizi\GuardiaDegliEsercizi;
use App\Services\Gestionale\Ricevute\PersoneDegliIncassi;
use App\Services\Gestionale\ScaloDegliAcconti;
use App\Services\Gestionale\InboxService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * I versamenti di una persona nell'ordine delle loro date (Coda 1092, decisioni 1377, 1380, 1381 e 1382; progetto in `docs/riferimenti/beta4_1_13_lavori/
 * progetto_1092.md`, sezione 7).
 *
 * **Il caso.** Rossi ha la rata 10 (scadenza 30/11/2026, € 300,00) e la rata 11 (31/01/2027, € 300,00). Il suo versamento del 25/01/2027 è registrato sulla
 * rata 10. Si registra poi il suo versamento del 20/12/2026: fino alla 1.13.0-beta.3 andava sulla rata 11, perché l'ordine guardava le rate aperte oggi. Nell'ordine
 * delle date (art. 1193 c.c.) il 20/12 paga la rata 10 e il 25/01 la 11; gli interessi di mora, che leggono la rata di ogni versamento, contavano la rata 10 pagata il
 * 25/01: 56 giorni di ritardo invece di 20.
 *
 * **La regola.** Per un versamento del giorno D le rate aperte sono quelle di oggi più ciò che hanno pagato i versamenti della stessa persona con una data dopo D che
 * si possono rimettere in ordine ({@see pagatoDopo()}); gli accessori in testa e gli accordi di rientro si prendono al giorno D. A pari data vale l'ordine di
 * registrazione. La data è quella del versamento (`quota_scrittura.data_pagamento`), non la competenza della scrittura.
 *
 * **Che cosa si sposta.** Un incasso rate della persona con denaro sulle rate e l'imputazione «secondo l'ordine delle scadenze», «fuori ordine, non dichiarata» o
 * senza imputazione (registrato prima che il programma la chiedesse). **Resta dove è**, ed è un punto fermo intorno a cui gli altri si mettono in ordine con le rate che
 * lui ha pagato già pagate: «Indicata da chi ha versato» (1377), «Scelta da te» e «Versamento dell'accordo» (1380 (1)), un versamento in un esercizio approvato o
 * bloccato (1380 (2)), uno che usa anche un credito (la compensazione non è un versamento: 1382 (1)), uno sulle rate di una successione, uno su una rata portata nel
 * nuovo da una chiusura, uno su un piano che deve seguire un passaggio, uno che paga rate di più persone, uno «Versato da» con una parte in più (è un credito di chi
 * ha versato), uno con la parte in più già scalata da una rata (decisione 1311). La ragione si dice ({@see perche()}).
 *
 * **Il calcolo** ({@see proposta()}): si tolgono dalle quote i versamenti che possono spostarsi dopo il punto da cui si rimette in ordine, poi si rifanno nell'ordine
 * delle date. Un versamento che alla sua data, nelle quote così rifatte, segue ancora l'ordine resta com'è; uno che non lo segue, o che non ci sta più (la rata che pagava
 * l'ha pagata uno di prima), si distribuisce di nuovo alla sua data come la distribuzione automatica del modulo: le rate dalla più vecchia, le rate alla pari divise in
 * proporzione quando il denaro finisce dentro di loro, il resto come parte in più. Per dire se un versamento seguiva l'ordine si guardano solo le rate che esistevano
 * quando è stato registrato (o che lui ha pagato): una rata creata dopo con una scadenza di prima non lo sposta da sola.
 *
 * **Che cosa scrive** ({@see esegui()}, tutto in una transazione, sotto il blocco della persona, rileggendo le quote): lo storno dei versamenti che cambiano rata, dal
 * più recente al più vecchio, con la natura «registrazione sbagliata» (vale dalla data dell'incasso); il versamento nuovo, se c'è; poi ognuno di nuovo, dal più vecchio
 * al più recente: stessa persona, stesso «Versato da», stessa cassa, stessa data, stessa cifra, stessa descrizione, con il legame all'incasso che sostituisce
 * (`sostituisce_id`): la ricevuta nuova lo dice, e la vecchia non va fra le annullate da comunicare (1380 (3)). Gli interessi di mora già addebitati non si toccano
 * (1380 (4)): la finestra dice la cifra registrata e quella con l'ordine giusto ({@see anteprima()}).
 */
final class OrdineDelleDate
{
    /** Le imputazioni di un versamento che si può rimettere in ordine; `null` è un incasso registrato prima che il programma la chiedesse. */
    private const SPOSTABILI = [OrdineImputazione::ORDINE_SCADENZE, OrdineImputazione::FUORI_ORDINE, null];

    /** @var array<string, Collection> per condominio e persona, i versamenti letti in questa richiesta (svuotata da chi scrive) */
    private array $letti = [];

    public function __construct(private readonly OrdineImputazione $ordine) {}

    /**
     * Ciò che i versamenti della persona con una data dopo il giorno, che si possono rimettere in ordine, hanno pagato su ogni sua quota: le rate di quel giorno
     * sono quelle di oggi più questo ({@see OrdineImputazione::rateAperte()}).
     *
     * @return array<int, int> centesimi per id della quota
     */
    public function pagatoDopo(int $condominioId, int $personaId, string $giorno): array
    {
        $esito = [];
        if ($this->nienteDopo($condominioId, $personaId, $giorno)) {
            return $esito;
        }
        // Con la parte in più nata sulla quota: quel giorno la quota non l'aveva ancora (come nella proposta).
        foreach ($this->versamenti($condominioId, $personaId) as $v) {
            if ($v['fermo'] !== null || $v['data'] <= $giorno) {
                continue;
            }
            foreach ($this->sulleQuoteDellaPersona($v, conLaParteInPiu: true) as $quota => $centesimi) {
                $esito[$quota] = ($esito[$quota] ?? 0) + $centesimi;
            }
        }

        return $esito;
    }

    /**
     * Per la situazione debitoria alla data: per ogni quota della persona, i versamenti dopo il giorno che l'hanno pagata, con la data, il protocollo e la cifra.
     * La riga del modulo dice «oggi pagata dal versamento del 25/01/2027».
     *
     * @return array<int, list<array{scrittura_id:int, protocollo:string, data:string, importo:int}>> per id della quota
     */
    public function versamentiDopo(int $condominioId, int $personaId, string $giorno): array
    {
        $esito = [];
        if ($this->nienteDopo($condominioId, $personaId, $giorno)) {
            return $esito;
        }
        foreach ($this->versamenti($condominioId, $personaId) as $v) {
            if ($v['fermo'] !== null || $v['data'] <= $giorno) {
                continue;
            }
            foreach ($this->sulleQuoteDellaPersona($v, conLaParteInPiu: true) as $quota => $centesimi) {
                $esito[$quota][] = ['scrittura_id' => $v['id'], 'protocollo' => $v['protocollo'], 'data' => $v['data'], 'importo' => $centesimi];
            }
        }

        return $esito;
    }

    /**
     * La proposta: rifà nell'ordine delle date i versamenti della persona che si possono spostare, intorno ai punti fermi, e dice per ognuno che cambia la rata di prima
     * e quella di dopo. Vuota (`spostati` senza voci) se niente cambia.
     *
     * - con `$nuovo` (il modulo dell'incasso, «Sposta l'acconto»): il versamento che si sta registrando, con la sua data e la sua distribuzione (per rata, in
     *   centesimi); si rimettono in ordine i versamenti con una data dopo la sua (a pari data viene dopo, perché si registra adesso);
     * - con `$senza` (lo storno di un versamento): come se quel versamento non ci fosse; si rimettono in ordine quelli dopo di lui;
     * - senza tutti e due (il controllo in «Incassi rate»): dal primo versamento registrato dopo un altro con una data più tarda.
     *
     * @param  array{data:string, rate:array<int, int>, totale:int, eccedenza?:int, etichetta?:string}|null  $nuovo
     * @return array<string, mixed>
     */
    public function proposta(int $condominioId, int $personaId, ?array $nuovo = null, ?int $senza = null): array
    {
        $persona = (string) (Anagrafica::whereKey($personaId)->value('nome') ?? '');
        $vuota = ['persona' => ['id' => $personaId, 'nome' => $persona], 'nuovo' => null, 'spostati' => [], 'restano' => [], 'rate' => [], 'gestioni' => [], 'impronta' => null];
        // Il versamento nuovo con una data da cui non viene dopo nessun versamento della persona: niente da rimettere in ordine, senza leggere i versamenti.
        if ($nuovo !== null && ! isset($this->letti[$condominioId . '|' . $personaId]) && $this->nienteDopo($condominioId, $personaId, Scadenza::giorno($nuovo['data']))) {
            return $vuota;
        }

        $versamenti = $this->versamenti($condominioId, $personaId);
        $tolto = $senza === null ? null : $versamenti->firstWhere('id', $senza);
        // Lo storno di un incasso che non è fra i versamenti della persona (un acconto, quello di un erede, uno senza denaro sulle sue rate): non sposta niente.
        if ($senza !== null && $tolto === null) {
            return $vuota;
        }
        $versamenti = $versamenti->reject(fn (array $v) => $v['id'] === $senza)->values();

        // Il punto da cui si rimette in ordine: (data, id) dopo cui i versamenti si possono spostare.
        $dal = match (true) {
            $nuovo !== null => [Scadenza::giorno($nuovo['data']), PHP_INT_MAX],
            $tolto !== null => [$tolto['data'], $tolto['id']],
            default => self::primaInversione($versamenti),
        };
        if ($dal === null) {
            return $vuota;
        }
        $dopo = fn (array $v) => [$v['data'], $v['id']] > $dal;
        $candidati = $versamenti->filter(fn (array $v) => $v['fermo'] === null && $dopo($v))->values();

        $quote = $this->quoteDellaPersona($condominioId, $personaId);
        // Le quote come sarebbero senza i versamenti che si rifanno (e senza quello stornato).
        $meno = [];
        foreach ([...$candidati->all(), ...($tolto === null ? [] : [$tolto])] as $v) {
            foreach ($this->sulleQuoteDellaPersona($v, conLaParteInPiu: true) as $q => $c) {
                $meno[$q] = ($meno[$q] ?? 0) + $c;
            }
        }

        $eventi = $candidati->map(fn (array $v) => ['tipo' => 'versamento', 'v' => $v, 'chiave' => [$v['data'], $v['id']]])->all();
        if ($nuovo !== null) {
            $eventi[] = ['tipo' => 'nuovo', 'v' => null, 'chiave' => [Scadenza::giorno($nuovo['data']), PHP_INT_MAX]];
        }
        usort($eventi, fn ($a, $b) => $a['chiave'] <=> $b['chiave']);

        $accordi = [];
        $inAccordo = function (string $giorno) use (&$accordi, $condominioId, $personaId) {
            return $accordi[$giorno] ??= $this->ordine->inAccordo($condominioId, $personaId, $giorno);
        };
        // Per riferimento: le rate di un giorno si leggono dalle quote come sono a quel punto del giro.
        $rateDi = function (string $giorno) use ($quote, &$meno, $inAccordo) {
            return OrdineImputazione::rateDalleQuote($quote, $meno, $inAccordo($giorno), $giorno);
        };

        $spostati = [];
        $pagateIl = [];
        foreach ($eventi as $e) {
            if ($e['tipo'] === 'nuovo') {
                $giorno = Scadenza::giorno($nuovo['data']);
                $this->metti($quote, $meno, $nuovo['rate'], $giorno, $pagateIl);
                continue;
            }
            $v = $e['v'];
            $aperte = $rateDi($v['data']);
            $perRata = $this->perRata($quote, $v);
            if ($this->segueLOrdine($aperte, $perRata, $v, $quote)) {
                foreach ($this->sulleQuoteDellaPersona($v, conLaParteInPiu: true) as $q => $c) {
                    $meno[$q] = ($meno[$q] ?? 0) - $c;
                }
                foreach (array_keys($perRata) as $r) {
                    $pagateIl[$r][] = $v['data'];
                }
                continue;
            }
            [$nuova, $parteInPiu] = self::distribuisci($aperte, $v['totale'], $v['data']);
            $this->metti($quote, $meno, $nuova, $v['data'], $pagateIl);
            if ($nuova === $perRata && $parteInPiu === $v['eccedenza']) {
                continue;
            }
            $spostati[] = ['v' => $v, 'prima' => $perRata, 'dopo' => $nuova, 'parte_in_piu' => $parteInPiu];
        }

        if ($spostati === []) {
            return $vuota;
        }

        $rate = Rata::with('pianoRate.gestione:id,nome')->whereIn('id', collect($spostati)->flatMap(fn ($s) => [...array_keys($s['prima']), ...array_keys($s['dopo'])])
            ->merge(array_keys($nuovo['rate'] ?? []))->unique()->all())->get()->keyBy('id');
        $nomeRata = fn (int $id) => ['rata_id' => $id, 'numero' => (int) ($rate[$id]->numero_rata ?? 0), 'descrizione' => (string) ($rate[$id]->descrizione ?: 'Rata n.' . ($rate[$id]->numero_rata ?? '')),
            'scadenza' => Scadenza::giorno($rate[$id]->data_scadenza), 'gestione_id' => (int) ($rate[$id]->pianoRate?->gestione_id ?? 0), 'gestione' => (string) ($rate[$id]->pianoRate?->gestione?->nome ?? '')];
        $lista = fn (array $perRata) => array_values(array_map(fn ($id, $c) => $nomeRata((int) $id) + ['importo' => $c], array_keys($perRata), $perRata));

        $primo = min(array_map(fn ($s) => $s['v']['data'], $spostati));
        $dalGiorno = $nuovo !== null ? min($primo, Scadenza::giorno($nuovo['data'])) : ($tolto['data'] ?? $primo);
        $restano = $versamenti->filter(fn (array $v) => $v['fermo'] !== null && $v['data'] >= $dalGiorno && $v['totale'] > 0)
            ->map(function (array $v) use ($quote) {
                $perRata = $this->perRata($quote, $v);

                return ['scrittura_id' => $v['id'], 'protocollo' => $v['protocollo'], 'data' => $v['data'], 'importo' => $v['totale'], 'perche' => $v['fermo'],
                    'rate' => array_values(array_map(fn ($id, $c) => ['rata_id' => (int) $id, 'numero' => (int) ($quote->firstWhere('rata_id', (int) $id)?->rata?->numero_rata ?? 0),
                        'importo' => $c], array_keys($perRata), $perRata))];
            })->values()->all();

        $voci = array_map(function (array $s) use ($lista) {
            $prima = $lista($s['prima']);
            $dopo = $lista($s['dopo']);
            $gPrima = array_values(array_unique(array_column($prima, 'gestione')));
            $gDopo = array_values(array_unique(array_column($dopo, 'gestione')));

            return ['scrittura_id' => $s['v']['id'], 'protocollo' => $s['v']['protocollo'], 'data' => $s['v']['data'], 'importo' => $s['v']['totale'],
                'prima' => $prima, 'dopo' => $dopo, 'parte_in_piu_prima' => $s['v']['eccedenza'], 'parte_in_piu_dopo' => $s['parte_in_piu'],
                'gestioni_prima' => $gPrima, 'gestioni_dopo' => $gDopo, 'cambia_gestione' => $gPrima !== $gDopo];
        }, $spostati);

        // Le rate che cambiano giorno di pagamento: quello di oggi e quello nell'ordine delle date, con i giorni di ritardo (gli interessi li contano così).
        $toccate = collect($spostati)->flatMap(fn ($s) => [...array_keys($s['prima']), ...array_keys($s['dopo'])])->unique()->values();
        $oggiPagata = $this->pagateOggi($condominioId, $personaId, $toccate->all());
        $giorniRate = [];
        foreach ($toccate as $r) {
            $residuo = (int) collect($quote)->where('rata_id', $r)->filter(fn ($q) => (int) $q->importo > 0)
                ->sum(fn ($q) => max(0, (int) $q->importo - ((int) $q->importo_pagato - (int) ($meno[(int) $q->id] ?? 0))));
            $dopoIl = $residuo === 0 && isset($pagateIl[$r]) ? max($pagateIl[$r]) : null;
            $primaIl = $oggiPagata[$r] ?? null;
            if ($primaIl === $dopoIl) {
                continue;
            }
            $scadenza = $nomeRata((int) $r)['scadenza'];
            $giorni = fn (?string $d) => $d === null ? null : max(0, (int) CarbonImmutable::parse($scadenza)->diffInDays(CarbonImmutable::parse($d), false));
            $giorniRate[] = $nomeRata((int) $r) + ['pagata_prima' => $primaIl, 'pagata_dopo' => $dopoIl, 'ritardo_prima' => $giorni($primaIl), 'ritardo_dopo' => $giorni($dopoIl)];
        }
        usort($giorniRate, fn ($a, $b) => [$a['scadenza'], $a['rata_id']] <=> [$b['scadenza'], $b['rata_id']]);

        $impronta = hash('sha256', json_encode(array_map(fn ($s) => [$s['v']['id'], $s['prima'], $s['dopo'], $s['parte_in_piu']], $spostati), JSON_THROW_ON_ERROR));

        return [
            'persona' => ['id' => $personaId, 'nome' => $persona],
            'nuovo' => $nuovo === null ? null : ['data' => Scadenza::giorno($nuovo['data']), 'importo' => (int) $nuovo['totale'], 'rate' => $lista($nuovo['rate'])],
            'spostati' => $voci,
            'restano' => $restano,
            'rate' => $giorniRate,
            'gestioni' => collect($voci)->filter(fn ($v) => $v['cambia_gestione'])->flatMap(fn ($v) => [...$v['gestioni_prima'], ...$v['gestioni_dopo']])->unique()->values()->all(),
            'impronta' => $impronta,
        ];
    }

    /**
     * «Rimetti in ordine»: scrive la proposta (progetto, sezione 4). Tutto in una transazione, sotto il blocco della persona, con la proposta riletta: se non è più
     * quella che la finestra ha mostrato (l'impronta), non scrive niente e lo dice.
     *
     * - `$nuovo`: la richiesta validata del versamento che si registra dal modulo (con la sua distribuzione alla data): si registra dopo gli storni e prima dei
     *   versamenti registrati di nuovo;
     * - `$dopoLoStorno`: l'incasso appena stornato nella stessa transazione; si rimettono in ordine quelli dopo di lui;
     * - `$allinea`: lo scadenziario, i compiti e la posta dopo (la prova a vuoto della finestra non li tocca).
     *
     * @param  array<string, mixed>|null  $nuovo
     * @return array{incasso: ?ScritturaContabile, spostati: list<array{prima: ScritturaContabile, dopo: ScritturaContabile, data: string}>, persona: string}
     *
     * @throws \DomainException se la proposta è cambiata
     */
    public function esegui(Condominio $condominio, int $personaId, ?array $nuovo = null, ?ScritturaContabile $dopoLoStorno = null, ?string $impronta = null,
        bool $allinea = true): array
    {
        $c = (int) $condominio->id;
        $frase = $nuovo !== null
            ? 'Rimesso in ordine con il versamento del ' . self::gg(Scadenza::giorno((string) $nuovo['data_pagamento']))
            : ($dopoLoStorno !== null ? 'Rimesso in ordine dopo lo storno di ' . $dopoLoStorno->numero_protocollo : 'Rimesso in ordine dal controllo dei versamenti');

        return $this->riscrivi($condominio, $personaId, $impronta, $allinea, $frase,
            fn () => $nuovo !== null ? $this->proposta($c, $personaId, $this->nuovoDallaRichiesta($nuovo)) : $this->propostaDopo($c, $personaId, $dopoLoStorno),
            $nuovo === null ? null : fn () => app(StoreIncassoRateAction::class)->execute($nuovo, $condominio));
    }

    /**
     * «Sposta l'acconto» con «Rimetti in ordine» (decisione 1381): lo spostamento alla sua data paga le rate di quel giorno, e i versamenti dopo che cambiano
     * rata si annullano e si registrano di nuovo. `$scrivi` registra lo spostamento (l'azione, con le rate alla data) dopo gli storni.
     *
     * @param  array{data:string, rate:array<int, int>, totale:int}  $nuovo  lo spostamento come versamento nuovo della proposta
     * @param  \Closure(): ScritturaContabile  $scrivi
     * @return array{incasso: ?ScritturaContabile, spostati: list<array{prima: ScritturaContabile, dopo: ScritturaContabile, data: string}>, persona: string}
     */
    public function eseguiConLoSpostamento(Condominio $condominio, int $personaId, array $nuovo, \Closure $scrivi, ?string $impronta = null, bool $allinea = true): array
    {
        return $this->riscrivi($condominio, $personaId, $impronta, $allinea, 'Rimesso in ordine con lo spostamento dell\'acconto del ' . self::gg(Scadenza::giorno($nuovo['data'])),
            fn () => $this->proposta((int) $condominio->id, $personaId, $nuovo), $scrivi);
    }

    /**
     * Il cuore di «Rimetti in ordine»: sotto il blocco della persona rilegge la proposta, la confronta con l'impronta, storna i versamenti da spostare dal più
     * recente, registra il nuovo (se c'è) e li registra di nuovo dal più vecchio.
     *
     * @param  \Closure(): array<string, mixed>  $leggi  la proposta
     * @param  (\Closure(): ScritturaContabile)|null  $registraIlNuovo
     * @return array{incasso: ?ScritturaContabile, spostati: list<array{prima: ScritturaContabile, dopo: ScritturaContabile, data: string}>, persona: string}
     */
    private function riscrivi(Condominio $condominio, int $personaId, ?string $impronta, bool $allinea, string $frase, \Closure $leggi, ?\Closure $registraIlNuovo): array
    {
        return DB::transaction(function () use ($condominio, $personaId, $impronta, $allinea, $frase, $leggi, $registraIlNuovo) {
            Anagrafica::whereKey($personaId)->lockForUpdate()->first();
            RataQuote::where('anagrafica_id', $personaId)->orderBy('id')->lockForUpdate()->pluck('id');
            $this->dimentica();

            $proposta = $leggi();
            if ($impronta !== null && $proposta['impronta'] !== $impronta) {
                throw new \DomainException('Nel frattempo i versamenti di ' . $proposta['persona']['nome'] . ' sono cambiati: rileggi che cosa si rimette in ordine e riprova.');
            }

            $coppie = collect();
            $eventi = app(EventiRataCondomino::class);
            $daStornare = collect($proposta['spostati'])->sortByDesc(fn ($s) => [$s['data'], $s['scrittura_id']])->values();
            $vecchi = [];
            foreach ($daStornare as $s) {
                $vecchio = ScritturaContabile::with(['righe', 'quotePagate', 'figlie.righe', 'figlie.quotePagate'])->findOrFail($s['scrittura_id']);
                $coppie = $coppie->merge($eventi->coppieToccate($vecchio));
                app(StornoIncassoRateAction::class)->execute($vecchio, $condominio, NaturaStorno::ERRORE_REGISTRAZIONE);
                $rettifica = ScritturaContabile::where('scrittura_padre_id', $vecchio->id)->where('tipo_movimento', TipoMovimentoContabile::RETTIFICA->value)
                    ->where('causale', 'like', StornoIncassoRateAction::CAUSALE . '%')->orderByDesc('id')->value('id');
                // La nota si scrive sul modello, non in blocco: il registro delle modifiche la vede (GuardiaDelRegistroTest).
                if ($rettifica !== null) {
                    ScritturaContabile::find($rettifica)?->update(['note' => 'Annullamento prot. ' . $vecchio->numero_protocollo . ' — ' . $frase]);
                }
                $vecchi[$s['scrittura_id']] = $vecchio;
            }

            $incasso = null;
            if ($registraIlNuovo !== null) {
                $this->dimentica();
                $incasso = $registraIlNuovo();
                $coppie = $coppie->merge($eventi->coppieToccate($incasso));
            }

            $spostati = [];
            foreach (collect($proposta['spostati'])->sortBy(fn ($s) => [$s['data'], $s['scrittura_id']])->values() as $s) {
                $vecchio = $vecchi[$s['scrittura_id']];
                $di = app(StoreIncassoRateAction::class)->execute($this->richiestaDiNuovo($vecchio, $personaId, $s), $condominio);
                $coppie = $coppie->merge($eventi->coppieToccate($di));
                $spostati[] = ['prima' => $vecchio, 'dopo' => $di, 'data' => $s['data']];
            }
            $this->dimentica();

            if ($allinea && $coppie->isNotEmpty()) {
                $this->allinea($coppie);
            }

            return ['incasso' => $incasso, 'spostati' => $spostati, 'persona' => $proposta['persona']['nome']];
        });
    }

    /**
     * La frase della pagina dopo «Rimetti in ordine»: quali versamenti si sono annullati e registrati di nuovo. Null se nessuno.
     *
     * @param  array{spostati: list<array{prima: ScritturaContabile, dopo: ScritturaContabile, data: string}>}  $esito  il ritorno di {@see esegui()}
     */
    public static function fraseDelRimesso(array $esito): ?string
    {
        $spostati = $esito['spostati'] ?? [];
        if ($spostati === []) {
            return null;
        }
        if (count($spostati) === 1) {
            $s = $spostati[0];

            return 'Il versamento del ' . self::gg($s['data']) . ' è stato annullato e registrato di nuovo nell\'ordine delle date: ' . $s['prima']->numero_protocollo
                . ' diventa ' . $s['dopo']->numero_protocollo . '.';
        }
        $date = array_map(fn ($s) => 'del ' . self::gg($s['data']), $spostati);

        return 'I versamenti ' . implode(', ', array_slice($date, 0, -1)) . ' e ' . end($date) . ' sono stati annullati e registrati di nuovo nell\'ordine delle date.';
    }

    /**
     * Il rifiuto del salvataggio quando il versamento che si registra cambia la rata di versamenti già registrati e nessuna scelta è fatta: senza «Rimetti in
     * ordine» quella distribuzione pagherebbe una rata che oggi risulta già pagata.
     *
     * @param  array<string, mixed>  $proposta  il ritorno di {@see proposta()} con il versamento nuovo
     */
    public static function fraseDellaScelta(array $proposta): string
    {
        $n = count($proposta['spostati']);
        $giorno = self::gg((string) ($proposta['nuovo']['data'] ?? ''));

        return $proposta['persona']['nome'] . ($n === 1 ? ' ha un versamento registrato' : " ha {$n} versamenti registrati") . ' con una data dopo il ' . $giorno
            . ': con questa distribuzione ' . ($n === 1 ? 'cambia' : 'cambiano') . ' rata. Scegli «Rimetti in ordine», oppure «Indicata da chi ha versato» o «Scelta da te» sulle rate di oggi.';
    }

    /**
     * La frase del rifiuto di «Sposta l'acconto» senza una scelta, quando lo spostamento con la sua data farebbe cambiare rata a versamenti dopo: le due
     * scelte sono quelle della finestra (lente «decide l'amministratore» della chiusura della 1.13.0-beta.4, R1).
     *
     * @param  array<string, mixed>  $proposta
     */
    public static function fraseDellaSceltaDelloSpostamento(array $proposta): string
    {
        $n = count($proposta['spostati']);
        $giorno = self::gg((string) ($proposta['nuovo']['data'] ?? ''));

        return $proposta['persona']['nome'] . ($n === 1 ? ' ha un versamento registrato' : " ha {$n} versamenti registrati") . ' con una data dopo il ' . $giorno
            . ': con lo spostamento a quel giorno ' . ($n === 1 ? 'cambia' : 'cambiano') . ' rata. Scegli «Rimetti in ordine» oppure «Sulle rate di oggi».';
    }

    /**
     * Che cosa scrive «Rimetti in ordine», per la finestra, con la cifra degli interessi: la proposta, e gli interessi di mora già addebitati alla persona con la
     * cifra che darebbero con l'ordine giusto (1380 (4)). La cifra si calcola provando a scrivere in una transazione che si annulla: niente resta.
     *
     * @param  array<string, mixed>|null  $nuovo  la richiesta validata del modulo
     * @return array<string, mixed>
     */
    public function anteprima(Condominio $condominio, int $personaId, ?array $nuovo = null, ?ScritturaContabile $stornata = null, ?NaturaStorno $natura = null): array
    {
        $c = (int) $condominio->id;
        $proposta = $nuovo !== null
            ? $this->proposta($c, $personaId, $this->nuovoDallaRichiesta($nuovo))
            : $this->proposta($c, $personaId, null, $stornata?->id);

        return $this->conGliInteressi($condominio, $personaId, $proposta, function () use ($condominio, $personaId, $nuovo, $stornata, $natura) {
            if ($stornata !== null) {
                app(StornoIncassoRateAction::class)->execute($stornata, $condominio, $natura ?? NaturaStorno::ERRORE_REGISTRAZIONE);
            }
            $this->esegui($condominio, $personaId, $nuovo, $stornata, null, allinea: false);
        });
    }

    /**
     * La finestra di «Sposta l'acconto» con «Rimetti in ordine» (decisione 1381): la proposta con lo spostamento come versamento nuovo, e gli interessi.
     *
     * @param  array{data:string, rate:array<int, int>, totale:int}  $nuovo
     * @param  \Closure(): ScritturaContabile  $scrivi
     * @return array<string, mixed>
     */
    public function anteprimaDelloSpostamento(Condominio $condominio, int $personaId, array $nuovo, \Closure $scrivi): array
    {
        return $this->conGliInteressi($condominio, $personaId, $this->proposta((int) $condominio->id, $personaId, $nuovo),
            fn () => $this->eseguiConLoSpostamento($condominio, $personaId, $nuovo, $scrivi, null, allinea: false));
    }

    /**
     * La proposta con `interessi`: null, o gli interessi registrati e la cifra che darebbero dopo la prova, solo se cambia. La prova scrive in una transazione
     * che si annulla.
     *
     * @param  array<string, mixed>  $proposta
     * @return array<string, mixed>
     */
    private function conGliInteressi(Condominio $condominio, int $personaId, array $proposta, \Closure $prova): array
    {
        $proposta['interessi'] = null;
        if ($proposta['spostati'] === []) {
            return $proposta;
        }
        $prima = $this->interessiRegistrati($condominio, $personaId);
        if ($prima === null) {
            return $proposta;
        }
        DB::beginTransaction();
        try {
            $prova();
            $dopo = $this->interessiRegistrati($condominio, $personaId);
        } catch (\Throwable) {
            $dopo = null;
        } finally {
            DB::rollBack();
            $this->dimentica();
        }
        // Solo se l'ordine cambia la cifra: gli interessi registrati, e quanto darebbero rimessi in ordine.
        if ($dopo !== null && $dopo['darebbero'] !== $prima['darebbero']) {
            $proposta['interessi'] = ['al' => $prima['al'], 'registrati' => $prima['registrati'], 'con_l_ordine' => $dopo['darebbero']];
        }

        return $proposta;
    }

    /**
     * Le persone del condominio con versamenti fuori dall'ordine delle date: quelle con almeno un versamento registrato dopo un altro con una data più tarda, e
     * per ognuna la proposta, se c'è qualcosa da spostare. Legge senza scrivere (il riquadro di «Incassi rate», decisione 1377 (2)).
     *
     * @return list<array<string, mixed>>
     */
    public function daControllare(int $condominioId): array
    {
        $righe = DB::table('quota_scrittura as qs')
            ->join('rate_quote as q', 'q.id', '=', 'qs.rate_quota_id')
            ->join('scritture_contabili as s', 's.id', '=', 'qs.scrittura_contabile_id')
            ->where('s.condominio_id', $condominioId)
            ->where('s.tipo_movimento', TipoMovimentoContabile::INCASSO_RATA->value)
            ->whereNull('s.deleted_at')
            ->whereRaw('NOT ' . StornoIncassoRateAction::stornataSql('s.id', 's.stato'))
            ->where('qs.importo_pagato', '>', 0)
            ->where('q.importo', '>', 0)
            ->whereNotNull('q.anagrafica_id')
            ->distinct()
            ->get(['q.anagrafica_id as persona', 's.id as id', 'qs.data_pagamento as data']);
        $persone = [];
        foreach ($righe->groupBy('persona') as $persona => $suoi) {
            $piuTarda = null;
            foreach ($suoi->map(fn ($r) => ['id' => (int) $r->id, 'data' => substr((string) $r->data, 0, 10)])->unique('id')->sortBy('id') as $v) {
                if ($piuTarda !== null && $v['data'] < $piuTarda) {
                    $persone[] = (int) $persona;
                    break;
                }
                $piuTarda = max((string) $piuTarda, $v['data']);
            }
        }
        $esito = [];
        foreach ($persone as $persona) {
            $p = $this->proposta($condominioId, $persona);
            if ($p['spostati'] !== []) {
                $esito[] = $p;
            }
        }
        usort($esito, fn ($a, $b) => [$a['persona']['nome'], $a['persona']['id']] <=> [$b['persona']['nome'], $b['persona']['id']]);

        return $esito;
    }

    /** La proposta dopo lo storno di un incasso nella stessa transazione: i versamenti dopo di lui. */
    private function propostaDopo(int $condominioId, int $personaId, ?ScritturaContabile $stornata): array
    {
        if ($stornata === null) {
            return $this->proposta($condominioId, $personaId);
        }
        // Lo stornato non è più fra i versamenti: si rimette in ordine da dopo di lui come se ci fosse ancora, ma con le sue quote già tolte (lo storno le ha rovesciate).
        $data = (string) (DB::table('quota_scrittura')->where('scrittura_contabile_id', $stornata->id)->where('importo_pagato', '>', 0)->value('data_pagamento')
            ?? $stornata->data_competenza?->format('Y-m-d'));
        $finto = ['id' => (int) $stornata->id, 'data' => substr($data, 0, 10)];
        $this->letti[$condominioId . '|' . $personaId] = $this->versamenti($condominioId, $personaId)
            ->push(['id' => $finto['id'], 'data' => $finto['data'], 'fermo' => 'stornato', 'quote' => [], 'eccedenza' => 0, 'eccedenza_quota_id' => null, 'totale' => 0,
                'protocollo' => (string) $stornata->numero_protocollo, 'creato' => null, 'imputazione' => null, 'versato_da' => null, 'cassa_id' => null, 'causale' => ''])
            ->sortBy(fn ($v) => [$v['data'], $v['id']])->values();
        try {
            return $this->proposta($condominioId, $personaId, null, $finto['id']);
        } finally {
            $this->dimentica();
        }
    }

    /**
     * I versamenti della persona nel condominio (incassi rate non stornati con denaro sulle sue quote), dal più vecchio per data e a pari data per registrazione,
     * ognuno con le quote che ha pagato, la parte in più, la cassa e la ragione per cui resta dove è (null se si può spostare).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function versamenti(int $condominioId, int $personaId): Collection
    {
        $chiave = $condominioId . '|' . $personaId;
        if (isset($this->letti[$chiave])) {
            return $this->letti[$chiave];
        }

        $ids = DB::table('quota_scrittura as qs')
            ->join('rate_quote as q', 'q.id', '=', 'qs.rate_quota_id')
            ->join('scritture_contabili as s', 's.id', '=', 'qs.scrittura_contabile_id')
            ->where('q.anagrafica_id', $personaId)
            ->where('s.condominio_id', $condominioId)
            ->where('s.tipo_movimento', TipoMovimentoContabile::INCASSO_RATA->value)
            ->whereNull('s.deleted_at')
            ->where('qs.importo_pagato', '>', 0)
            ->distinct()->pluck('s.id')->map(fn ($id) => (int) $id)->all();
        $stornate = StornoIncassoRateAction::stornateFra($ids);
        $ids = array_values(array_filter($ids, fn ($id) => ! isset($stornate[$id])));
        if ($ids === []) {
            return $this->letti[$chiave] = collect();
        }

        $persone = app(PersoneDegliIncassi::class)->di($ids);
        $ids = array_values(array_filter($ids, fn ($id) => ($persone[$id]['posizione'] ?? null) === $personaId || in_array($personaId, $persone[$id]['piu_persone'] ?? [], true)));
        $scritture = ScritturaContabile::with(['righe', 'quotePagate.rata.pianoRate', 'figlie'])->whereIn('id', $ids)->get()->keyBy('id');
        $esercizi = Esercizio::where('condominio_id', $condominioId)->get()->keyBy('id');
        $eredi = app(VersamentoDegliEredi::class);

        $esito = collect();
        foreach ($scritture as $s) {
            $quote = [];
            $data = null;
            foreach ($s->quotePagate as $q) {
                $data ??= substr((string) $q->pivot->data_pagamento, 0, 10);
                if ((int) $q->anagrafica_id === $personaId && (int) $q->importo > 0) {
                    $quote[(int) $q->id] = ($quote[(int) $q->id] ?? 0) + (int) $q->pivot->importo_pagato;
                }
            }
            $data ??= $s->data_competenza?->format('Y-m-d');
            // La parte in più: le righe «Anticipo / Eccedenza» (su una quota, o sugli anticipi senza rata). Quella su una quota della persona si toglie dal suo debito.
            $eccedenza = 0;
            $quotaEccedenza = null;
            foreach ($s->righe->filter(fn ($r) => $r->tipo_riga === 'avere' && str_starts_with((string) $r->note, 'Anticipo / Eccedenza')) as $r) {
                $eccedenza += (int) $r->importo;
                $q = $s->quotePagate->first(fn ($q) => (int) $q->rata_id === (int) $r->rata_id && (int) $q->immobile_id === (int) $r->immobile_id
                    && (int) $q->anagrafica_id === (int) $r->anagrafica_id);
                if ($q !== null) {
                    $quotaEccedenza = (int) $q->id;
                    if (isset($quote[(int) $q->id])) {
                        $quote[(int) $q->id] -= (int) $r->importo;
                    }
                }
            }
            $quote = array_filter($quote, fn ($c) => $c > 0);
            $cassa = $s->righe->first(fn ($r) => $r->tipo_riga === 'dare' && $r->cassa_id !== null);
            $v = [
                'id' => (int) $s->id,
                'protocollo' => (string) $s->numero_protocollo,
                'data' => (string) $data,
                'creato' => $s->created_at?->toDateTimeString(),
                'imputazione' => $s->imputazione,
                'causale' => (string) $s->causale,
                'cassa_id' => $cassa?->cassa_id !== null ? (int) $cassa->cassa_id : null,
                'totale' => (int) ($cassa?->importo ?? 0),
                'versato_da' => $persone[(int) $s->id]['versato_da'] ?? null,
                'quote' => $quote,
                'eccedenza' => $eccedenza,
                'eccedenza_quota_id' => $quotaEccedenza,
                'fermo' => null,
            ];
            $v['fermo'] = $this->perche($s, $v, $persone[(int) $s->id] ?? [], $esercizi, $eredi, $condominioId, $personaId);
            $esito->push($v);
        }

        return $this->letti[$chiave] = $esito->sortBy(fn ($v) => [$v['data'], $v['id']])->values();
    }

    /**
     * Perché un versamento resta dove è, o null se si può rimettere in ordine. Le parole sono quelle della finestra e del controllo (progetto, sezione 3).
     *
     * @param  array<string, mixed>  $v
     * @param  array<string, mixed>  $persone  la lettura di {@see PersoneDegliIncassi}
     * @param  Collection<int, Esercizio>  $esercizi
     */
    private function perche(ScritturaContabile $s, array $v, array $persone, Collection $esercizi, VersamentoDegliEredi $eredi, int $condominioId, int $personaId): ?string
    {
        if (! in_array($s->imputazione, self::SPOSTABILI, true)) {
            return match ($s->imputazione) {
                OrdineImputazione::INDICATA_DAL_VERSANTE => '«Indicata da chi ha versato»',
                OrdineImputazione::SCELTA_AMMINISTRATORE => '«Scelta da te»',
                OrdineImputazione::ACCORDO_RIENTRO => '«Versamento dell\'accordo di rientro»',
                OrdineImputazione::DEBITO_EREDITATO => 'è sul debito ereditato',
                default => 'è una compensazione con il credito',
            };
        }
        if ($v['totale'] <= 0 || $v['quote'] === []) {
            return 'non porta denaro sulle rate';
        }
        // Un esercizio approvato o bloccato non cambia (1380 (2)): né quello della registrazione né quello che contiene la data del versamento.
        [$fermo, $chiuso] = $this->nellAnnoChiuso($s, $v['data'], $esercizi, $condominioId);
        if ($fermo) {
            $nome = $chiuso?->nome ?? 'del versamento';
            $stato = $chiuso !== null && $chiuso->stato === 'bloccato' ? 'bloccato' : 'approvato';

            return $chiuso === null ? 'l\'esercizio della sua data non riceve registrazioni' : "l'esercizio {$nome} è {$stato}";
        }
        if ($s->figlie->contains(fn (ScritturaContabile $f) => ($f->tipo_movimento instanceof \BackedEnum ? $f->tipo_movimento->value : $f->tipo_movimento) === TipoMovimentoContabile::STORNO_CREDITO->value)) {
            return 'usa anche un credito';
        }
        if (($persone['piu_persone'] ?? []) !== []) {
            return 'paga le rate di più persone';
        }
        // La parte in più di un versamento «Versato da» è un credito di chi ha versato, non di questa persona: rifatto, diventerebbe denaro sulle sue rate.
        if ($v['versato_da'] !== null && $v['eccedenza'] > 0) {
            return 'la sua parte in più è un credito di chi ha versato';
        }
        // La parte in più già scalata da una rata (decisione 1311): lo storno toglierebbe lo scalo e quella rata tornerebbe da pagare.
        if ($v['eccedenza'] > 0) {
            $scalo = app(ScaloDegliAcconti::class)->cheCosaTogliereLoStorno($s);
            if ($scalo['rifiuto'] !== null || $scalo['tolti'] !== []) {
                return 'la sua parte in più è già scalata da una rata';
            }
        }
        if (($persone['eredita'] ?? null) !== null) {
            return 'è il versamento di un erede';
        }
        $quote = $s->quotePagate->filter(fn ($q) => (int) $q->anagrafica_id === $personaId);
        if ($quote->contains(fn ($q) => $q->chiusura_id !== null)) {
            return 'la chiusura dell\'esercizio ha portato la sua rata nel nuovo';
        }
        foreach ($quote->map(fn ($q) => $q->rata?->pianoRate)->filter()->unique('id') as $piano) {
            if ($piano->fraseRicalcolaPrima(['un incasso', 'l\'incasso']) !== null) {
                return 'il suo piano rate deve ancora seguire un passaggio';
            }
        }
        if ($eredi->delDefunto($condominioId, $personaId, $quote->pluck('rata_id')->map(fn ($id) => (int) $id)->unique()->values()->all()) !== []) {
            return 'è sulle rate di una successione';
        }

        return null;
    }

    /**
     * Se il versamento sta in un esercizio che non cambia più (1380 (2)): l'approvato o il bloccato che contiene la sua data, o quello della sua registrazione,
     * se lì non si scrive più. `[true, null]` se la sua data non sta in un esercizio che riceve registrazioni; `[false, null]` se niente lo tiene.
     *
     * @param  Collection<int, Esercizio>  $esercizi
     * @return array{0: bool, 1: ?Esercizio}
     */
    private function nellAnnoChiuso(ScritturaContabile $s, string $data, Collection $esercizi, int $condominioId): array
    {
        try {
            $dove = EsercizioDellaData::per($condominioId, $data);
            $chiuso = $dove->regola === EsitoDellaData::RETTIFICA ? $dove->esercizioDellaData : null;
        } catch (\Throwable) {
            $chiuso = null;
            $dove = null;
        }
        if ($chiuso === null && ! GuardiaDegliEsercizi::siCambia($s)) {
            $chiuso = $esercizi->get((int) $s->esercizio_id);
        }

        return [$chiuso !== null || $dove === null, $chiuso];
    }

    /**
     * I versamenti della persona con una data dopo il giorno che hanno pagato queste quote e stanno in un esercizio approvato o bloccato (Coda 1120), con quanto
     * hanno messo su quelle quote, in centesimi. Restano dove sono (1380 (2)), anche con «Rimetti in ordine»: il rifiuto dell'incasso lo dice
     * ({@see \App\Exceptions\Gestionale\IncassoOltreLaQuotaException}). Dal più vecchio per data.
     *
     * @param  list<int>  $quote
     * @return list<array{data:string, importo:int, esercizio:Esercizio}>
     */
    public function inUnAnnoChiusoDopo(int $condominioId, int $personaId, string $giorno, array $quote): array
    {
        if ($quote === [] || $this->nienteDopo($condominioId, $personaId, $giorno)) {
            return [];
        }
        $sulle = array_flip(array_map('intval', $quote));
        $dopo = $this->versamenti($condominioId, $personaId)->filter(fn (array $v) => $v['data'] > $giorno && array_intersect_key($v['quote'], $sulle) !== [])->values();
        if ($dopo->isEmpty()) {
            return [];
        }
        $esercizi = Esercizio::where('condominio_id', $condominioId)->get()->keyBy('id');
        $scritture = ScritturaContabile::whereIn('id', $dopo->pluck('id')->all())->get()->keyBy('id');
        $esito = [];
        foreach ($dopo as $v) {
            [, $chiuso] = $this->nellAnnoChiuso($scritture[$v['id']], $v['data'], $esercizi, $condominioId);
            if ($chiuso !== null && Esercizio::statoChiusoAllaScrittura($chiuso->stato)) {
                $esito[] = ['data' => $v['data'], 'importo' => (int) array_sum(array_intersect_key($v['quote'], $sulle)), 'esercizio' => $chiuso];
            }
        }

        return $esito;
    }

    /** Vero se la persona non ha nessun incasso con una data dopo il giorno: allora non c'è niente da leggere né da rimettere in ordine. */
    private function nienteDopo(int $condominioId, int $personaId, string $giorno): bool
    {
        return ! DB::table('quota_scrittura as qs')
            ->join('rate_quote as q', 'q.id', '=', 'qs.rate_quota_id')
            ->join('scritture_contabili as s', 's.id', '=', 'qs.scrittura_contabile_id')
            ->where('q.anagrafica_id', $personaId)
            ->where('s.condominio_id', $condominioId)
            ->where('s.tipo_movimento', TipoMovimentoContabile::INCASSO_RATA->value)
            ->whereNull('s.deleted_at')
            ->where('qs.importo_pagato', '>', 0)
            ->whereDate('qs.data_pagamento', '>', $giorno)
            ->exists();
    }

    /**
     * Le quote della persona su cui il versamento ha messo denaro, per id della quota; con la parte in più anche la quota su cui è nata (se è della persona).
     *
     * @param  array<string, mixed>  $v
     * @return array<int, int>
     */
    private function sulleQuoteDellaPersona(array $v, bool $conLaParteInPiu = false): array
    {
        $quote = $v['quote'];
        if ($conLaParteInPiu && $v['eccedenza'] > 0 && $v['eccedenza_quota_id'] !== null && $v['versato_da'] === null) {
            $quote[$v['eccedenza_quota_id']] = ($quote[$v['eccedenza_quota_id']] ?? 0) + $v['eccedenza'];
        }

        return $quote;
    }

    /**
     * Le quote della persona nel condominio, con la rata, il piano e la gestione.
     *
     * @return Collection<int, RataQuote>
     */
    private function quoteDellaPersona(int $condominioId, int $personaId): Collection
    {
        return RataQuote::query()
            ->where('anagrafica_id', $personaId)
            ->whereHas('rata.pianoRate', fn ($p) => $p->where('condominio_id', $condominioId))
            ->with(['rata.pianoRate.gestione:id,nome', 'immobile'])
            ->get()->keyBy('id');
    }

    /**
     * Quanto il versamento ha messo su ogni rata, in centesimi (la parte in più esclusa).
     *
     * @param  Collection<int, RataQuote>  $quote
     * @param  array<string, mixed>  $v
     * @return array<int, int>
     */
    private function perRata(Collection $quote, array $v): array
    {
        $esito = [];
        foreach ($v['quote'] as $q => $c) {
            $rata = (int) ($quote[$q]->rata_id ?? 0);
            if ($rata > 0) {
                $esito[$rata] = ($esito[$rata] ?? 0) + $c;
            }
        }
        ksort($esito);

        return $esito;
    }

    /**
     * Se il versamento, alla sua data e nelle quote rifatte, ci sta ancora e segue l'ordine. Per l'ordine contano le rate che esistevano quando è stato registrato e
     * quelle che lui ha pagato: una rata creata dopo, con una scadenza di prima, non lo sposta da sola.
     *
     * @param  list<array<string, mixed>>  $aperte
     * @param  array<int, int>  $perRata
     * @param  array<string, mixed>  $v
     * @param  Collection<int, RataQuote>  $quote
     */
    private function segueLOrdine(array $aperte, array $perRata, array $v, Collection $quote): bool
    {
        $perId = collect($aperte)->keyBy('rata_id');
        foreach ($perRata as $rata => $c) {
            if (! isset($perId[$rata]) || $c > (int) $perId[$rata]['residuo']) {
                return false;
            }
        }
        $esistevano = $v['creato'] === null ? null : $quote->filter(fn (RataQuote $q) => $q->created_at === null || $q->created_at->toDateTimeString() <= $v['creato'])
            ->pluck('rata_id')->map(fn ($id) => (int) $id)->unique()->flip()->all();
        $daGuardare = array_values(array_filter($aperte, fn ($r) => $esistevano === null || isset($esistevano[$r['rata_id']]) || isset($perRata[$r['rata_id']])));
        $esito = OrdineImputazione::esitoSu($daGuardare, $perRata, $perRata, $v['totale'], false, 0, $v['data']);

        return $esito['esito'] === OrdineImputazione::ORDINE_SCADENZE;
    }

    /**
     * La distribuzione automatica di un versamento sulle rate aperte, come il modulo: la parte di ogni rata fuori da un accordo di rientro, dalla prima nell'ordine;
     * un gruppo di rate alla pari (la stessa scadenza e lo stesso posto) si divide in proporzione se il denaro finisce dentro di lui (art. 1193, secondo comma, c.c.);
     * ciò che avanza è la parte in più.
     *
     * @param  list<array<string, mixed>>  $aperte
     * @return array{0: array<int, int>, 1: int} per rata, e la parte in più
     */
    public static function distribuisci(array $aperte, int $denaro, string $giorno): array
    {
        $gruppi = [];
        foreach ($aperte as $r) {
            $parte = (int) $r['aperto'] - (int) $r['in_accordo'];
            if ($parte <= 0) {
                continue;
            }
            $g = (OrdineImputazione::inTesta($r['accessorio'], $r['scadenza'], $giorno) ? 'testa' : 'rate') . '|' . $r['scadenza'] . '|'
                . ($r['numero_rata'] === 0 ? 0 : ($r['emessa'] ? 1 : 2));
            $gruppi[$g][] = ['rata_id' => (int) $r['rata_id'], 'parte' => $parte];
        }
        $esito = [];
        $resta = $denaro;
        foreach ($gruppi as $righe) {
            if ($resta <= 0) {
                break;
            }
            $totale = (int) array_sum(array_column($righe, 'parte'));
            $parti = $resta >= $totale ? array_column($righe, 'parte') : OrdineImputazione::ripartisciInProporzione($resta, array_column($righe, 'parte'));
            foreach ($righe as $i => $riga) {
                if ($parti[$i] > 0) {
                    $esito[$riga['rata_id']] = ($esito[$riga['rata_id']] ?? 0) + $parti[$i];
                }
            }
            $resta -= (int) array_sum($parti);
        }
        ksort($esito);

        return [$esito, max(0, $resta)];
    }

    /**
     * Mette una distribuzione per rata sulle quote della persona, come il motore: la quota più grande della rata per prima. Tiene il giorno in cui ogni rata riceve.
     *
     * @param  Collection<int, RataQuote>  $quote
     * @param  array<int, int>  $meno
     * @param  array<int, int>  $perRata
     * @param  array<int, list<string>>  $pagateIl
     */
    private function metti(Collection $quote, array &$meno, array $perRata, string $giorno, array &$pagateIl): void
    {
        foreach ($perRata as $rata => $c) {
            $pagateIl[$rata][] = $giorno;
            foreach ($quote->filter(fn (RataQuote $q) => (int) $q->rata_id === (int) $rata && (int) $q->importo > 0)->sortBy(fn (RataQuote $q) => [-(int) $q->importo, (int) $q->id]) as $q) {
                if ($c <= 0) {
                    break;
                }
                $residuo = (int) $q->importo - ((int) $q->importo_pagato - (int) ($meno[(int) $q->id] ?? 0));
                $x = min($c, max(0, $residuo));
                if ($x > 0) {
                    $meno[(int) $q->id] = ($meno[(int) $q->id] ?? 0) - $x;
                    $c -= $x;
                }
            }
        }
    }

    /**
     * Il primo punto da cui i versamenti non sono nell'ordine delle date: il più vecchio, per data, fra quelli registrati dopo un altro con una data più tarda. Null
     * se sono tutti in ordine.
     *
     * @param  Collection<int, array<string, mixed>>  $versamenti
     * @return array{0: string, 1: int}|null
     */
    private static function primaInversione(Collection $versamenti): ?array
    {
        $piuTarda = null;
        $primo = null;
        foreach ($versamenti->sortBy('id') as $v) {
            if ($piuTarda !== null && $v['data'] < $piuTarda) {
                $primo = $primo === null ? $v['data'] : min($primo, $v['data']);
            }
            $piuTarda = max((string) $piuTarda, $v['data']);
        }

        // Si rimettono in ordine i versamenti da quel giorno compreso: il punto è il giorno prima.
        return $primo === null ? null : [CarbonImmutable::parse($primo)->subDay()->toDateString(), PHP_INT_MAX];
    }

    /**
     * Per le rate date, il giorno in cui oggi risultano pagate (l'ultimo versamento sulle quote della persona, se la rata è saldata).
     *
     * @param  list<int>  $rate
     * @return array<int, string>
     */
    private function pagateOggi(int $condominioId, int $personaId, array $rate): array
    {
        $esito = [];
        $quote = RataQuote::where('anagrafica_id', $personaId)->whereIn('rata_id', $rate)->where('importo', '>', 0)->get()->groupBy('rata_id');
        foreach ($quote as $rata => $suoi) {
            if ($suoi->contains(fn (RataQuote $q) => (int) $q->importo_pagato < (int) $q->importo)) {
                continue;
            }
            $righe = DB::table('quota_scrittura')->whereIn('rate_quota_id', $suoi->pluck('id'))->where('importo_pagato', '>', 0)
                ->get(['scrittura_contabile_id', 'data_pagamento']);
            $stornate = StornoIncassoRateAction::stornateFra($righe->pluck('scrittura_contabile_id'));
            $ultimo = $righe->reject(fn ($r) => isset($stornate[(int) $r->scrittura_contabile_id]))->max('data_pagamento');
            if ($ultimo !== null) {
                $esito[(int) $rata] = substr((string) $ultimo, 0, 10);
            }
        }

        return $esito;
    }

    /**
     * Il versamento che il modulo sta registrando, dalla richiesta validata: la data, quanto va su ogni rata (le righe a importo positivo, per la rata della quota
     * faro), il totale e la parte in più.
     *
     * @param  array<string, mixed>  $validated
     * @return array{data:string, rate:array<int, int>, totale:int, eccedenza:int}
     */
    public function nuovoDallaRichiesta(array $validated): array
    {
        $righe = collect($validated['dettaglio_pagamenti'] ?? [])->filter(fn ($p) => MoneyHelper::toCents($p['importo']) > 0);
        $faro = RataQuote::whereIn('id', $righe->pluck('rata_id')->map(fn ($id) => (int) $id)->all())->pluck('rata_id', 'id');
        $rate = [];
        foreach ($righe as $p) {
            $rata = (int) ($faro[(int) $p['rata_id']] ?? 0);
            if ($rata > 0) {
                $rate[$rata] = ($rate[$rata] ?? 0) + MoneyHelper::toCents($p['importo']);
            }
        }
        ksort($rate);

        return ['data' => (string) $validated['data_pagamento'], 'rate' => $rate, 'totale' => MoneyHelper::toCents($validated['importo_totale'] ?? 0),
            'eccedenza' => MoneyHelper::toCents($validated['eccedenza'] ?? 0)];
    }

    /**
     * La regola con cui il modulo dell'incasso, senza «Rimetti in ordine» scelto, propone «Rimetti in ordine»: una data prima di oggi, una riga oltre ciò che
     * oggi resta sulla quota ({@see oltreIlResiduoDiOggi()}) e una proposta che sposta qualcuno. Dà la proposta da mostrare, o null se il modulo registra senza
     * chiedere. Una regola sola: la usano il controller del modulo e, per dire se «Rimetti in ordine» qui c'è, la frase del rifiuto (Coda 1120).
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>|null
     */
    public function propostaDelModulo(int $condominioId, array $validated): ?array
    {
        if (Scadenza::giorno((string) $validated['data_pagamento']) >= \App\Helpers\DateHelper::oggiUtente() || ! $this->oltreIlResiduoDiOggi($validated)) {
            return null;
        }
        $proposta = $this->proposta($condominioId, (int) $validated['pagante_id'], $this->nuovoDallaRichiesta($validated));

        return $proposta['spostati'] !== [] ? $proposta : null;
    }

    /**
     * Vero se la distribuzione della richiesta mette su una quota più di quanto oggi resta da pagare: con una data di prima, paga ciò che oggi risulta pagato
     * da un versamento dopo. Solo allora il modulo senza «Rimetti in ordine» chiede la scelta; sulle rate di oggi («Indicata da chi ha versato», «Scelta da te»,
     * o una distribuzione che ci sta) si registra come sempre, anche se la persona ha altri versamenti fuori dall'ordine delle date.
     *
     * @param  array<string, mixed>  $validated
     */
    public function oltreIlResiduoDiOggi(array $validated): bool
    {
        $righe = collect($validated['dettaglio_pagamenti'] ?? [])->map(fn ($p) => ['quota' => (int) $p['rata_id'], 'centesimi' => MoneyHelper::toCents($p['importo'])])
            ->filter(fn ($p) => $p['centesimi'] > 0)->groupBy('quota')->map(fn ($r) => $r->sum('centesimi'));
        if ($righe->isEmpty()) {
            return false;
        }
        $resta = RataQuote::whereIn('id', $righe->keys()->all())->get(['id', 'importo', 'importo_pagato'])
            ->mapWithKeys(fn ($q) => [(int) $q->id => max(0, (int) $q->importo - (int) $q->importo_pagato)]);

        return $righe->contains(fn ($c, $quota) => $c > (int) ($resta[(int) $quota] ?? 0));
    }

    /**
     * La richiesta con cui un versamento spostato si registra di nuovo: stessa persona, stesso «Versato da», stessa cassa, stessa data, stessa cifra, stessa
     * descrizione; la distribuzione alla sua data, e il legame all'incasso che sostituisce.
     *
     * @param  array<string, mixed>  $s  la voce della proposta
     * @return array<string, mixed>
     */
    private function richiestaDiNuovo(ScritturaContabile $vecchio, int $personaId, array $s): array
    {
        $euro = fn (int $c) => number_format($c / 100, 2, '.', '');
        $righe = [];
        foreach ($s['dopo'] as $r) {
            $faro = RataQuote::where('rata_id', $r['rata_id'])->where('anagrafica_id', $personaId)->where('importo', '>', 0)->orderByDesc('importo')->orderBy('id')->value('id');
            $righe[] = ['rata_id' => (int) $faro, 'importo' => $euro((int) $r['importo'])];
        }
        $persone = app(PersoneDegliIncassi::class)->di([(int) $vecchio->id])[(int) $vecchio->id] ?? [];
        $cassa = $vecchio->righe->first(fn ($r) => $r->tipo_riga === 'dare' && $r->cassa_id !== null);
        $parteInPiu = (int) $s['parte_in_piu_dopo'];
        $versatoDa = $persone['versato_da'] ?? null;
        $quotaParteInPiu = null;
        $gestioneParteInPiu = null;
        if ($parteInPiu > 0) {
            $eccedenza = $vecchio->righe->first(fn ($r) => $r->tipo_riga === 'avere' && str_starts_with((string) $r->note, 'Anticipo / Eccedenza') && $r->rata_id !== null);
            $quota = $eccedenza === null ? null : RataQuote::where('rata_id', $eccedenza->rata_id)->where('anagrafica_id', $eccedenza->anagrafica_id)
                ->where('immobile_id', $eccedenza->immobile_id)->value('id');
            if ($versatoDa !== null) {
                $quotaParteInPiu = $quota;
            } else {
                $gestioni = collect($s['dopo'])->pluck('gestione_id')->unique()->values();
                if ($gestioni->count() > 1) {
                    $diPrima = $eccedenza === null ? null : (int) Rata::with('pianoRate')->find($eccedenza->rata_id)?->pianoRate?->gestione_id;
                    $gestioneParteInPiu = $gestioni->contains($diPrima) ? $diPrima : (int) collect($s['dopo'])->last()['gestione_id'];
                }
            }
        }

        return [
            'pagante_id' => $personaId,
            'versato_da_id' => $versatoDa,
            'cassa_id' => $cassa?->cassa_id,
            'data_pagamento' => $s['data'],
            'importo_totale' => $euro((int) ($cassa?->importo ?? $s['importo'])),
            'descrizione' => (string) $vecchio->causale,
            'eccedenza' => $euro($parteInPiu),
            'dettaglio_pagamenti' => $righe,
            'quota_parte_in_piu_id' => $quotaParteInPiu,
            'gestione_parte_in_piu_id' => $gestioneParteInPiu,
            'gestione_id' => null,
            'imputazione_scelta' => null,
            'imputazione_nota' => null,
            'versamento_accordo' => false,
            'sostituisce_id' => (int) $vecchio->id,
        ];
    }

    /**
     * Lo scadenziario dei condòmini e i compiti «verifica incassi» dopo che le rate hanno cambiato pagamento, come dopo un incasso e uno storno dal modulo: il
     * promemoria si riallinea, la verifica di una rata saldata si chiude, quella di una rata che torna da pagare si riapre.
     *
     * @param  Collection<int, array{0:int, 1:int, 2:bool}>  $coppie
     */
    private function allinea(Collection $coppie): void
    {
        $eventi = app(EventiRataCondomino::class);
        $coppie = $coppie->unique(fn ($c) => $c[0] . '-' . $c[1])->values();
        $eventi->allineaPagato($coppie);
        foreach (Rata::whereIn('id', $coppie->pluck(0)->unique()->all())->get() as $rata) {
            $compiti = Evento::where('meta->type', 'controllo_incassi')
                ->where(fn ($q) => $q->where('meta->context->rata_id', (int) $rata->id)->orWhere('meta->context->rata_id', (string) $rata->id));
            // Un compito per volta, sul modello, come il ramo qui sotto: la guardia del registro rifiuta una scrittura in blocco, perché non sa dire su quale
            // tabella scrive (GuardiaDelRegistroTest), anche se `Evento` non sta nel registro.
            if ($eventi->rataSaldata($rata)) {
                $compiti->where('is_completed', false)->get()->each(fn (Evento $e) => $e->update(['is_completed' => true, 'completed_at' => now()]));
            } else {
                $compiti->where('is_completed', true)->get()->each(fn (Evento $e) => $e->update(['is_completed' => false, 'completed_at' => null]));
            }
        }
        InboxService::clearAdminCache();
    }

    /**
     * Gli interessi di mora già addebitati alla persona e quanto darebbero con il giornale di oggi: la somma delle righe registrate e la cifra del riallineo
     * ({@see \App\Services\Gestionale\Accessori\PropostaInteressi::cifreRegistrate()}). Null se non ne ha.
     *
     * @return array{al: string, registrati: int, darebbero: int}|null
     */
    private function interessiRegistrati(Condominio $condominio, int $personaId): ?array
    {
        return app(\App\Services\Gestionale\Accessori\PropostaInteressi::class)->cifreRegistrate($condominio, $personaId);
    }

    /** Dimentica i versamenti letti: dopo una scrittura si rileggono. */
    private function dimentica(): void
    {
        $this->letti = [];
    }

    private static function gg(string $giorno): string
    {
        return CarbonImmutable::parse($giorno)->format('d/m/Y');
    }
}
