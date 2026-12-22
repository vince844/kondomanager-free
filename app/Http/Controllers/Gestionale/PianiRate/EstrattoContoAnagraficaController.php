<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\PianiRate;

use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Anagrafica;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RataQuote;
use App\Models\Saldo;
use App\Helpers\MoneyHelper;
use App\Models\Gestionale\Cassa;
use App\Services\Gestionale\CreditoService;
use App\Services\Gestionale\EstrattoContoDellaPersona;
use App\Services\Gestionale\Esercizi\DaDoveVieneIlRiporto;
use App\Services\Gestionale\SaldoCassaService;
use App\Traits\HasEsercizio;
use App\Services\PDF\PdfService;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Illuminate\Http\Request;

class EstrattoContoAnagraficaController extends Controller
{
    use HasEsercizio;

    /**
     * Genera l'Estratto Conto finanziario di una singola Anagrafica (vista Inertia).
     * Costruisce un "Ledger" (Libro Mastro) cronologico in Dare/Avere con saldo progressivo
     * "Waterfall" al centesimo, basato sul pattern Double-Entry.
     */
    public function show(Request $request, Condominio $condominio, Anagrafica $anagrafica)
    {
        $this->personaDelCondominio($condominio, $anagrafica);
        [$scelti, $diOggi, $aperto] = $this->eserciziDellaPagina($request, $condominio);
        // L'esercizio in testa: il più recente fra quelli scelti.
        $letto = $diOggi !== null ? app(EstrattoContoDellaPersona::class)->perEsercizi($condominio, $scelti, $diOggi, $anagrafica) : null;
        $esercizio = $letto !== null ? $scelti->firstWhere('id', $letto['esercizi_scelti'][0]) : null;
        // Coda 1115: le righe «Rata N, riportata nel …» portano al conguaglio dell'anno approvato, sulla persona. Gli indirizzi si aggiungono qui, nella
        // pagina dello studio: il servizio non li scrive, e il portale e le stampe lo leggono senza.
        $riportiNelSaldoIniziale = [];
        if ($letto !== null) {
            $letto['blocchi'] = array_map(function (array $b) use ($condominio, $anagrafica) {
                $b['righe'] = DaDoveVieneIlRiporto::nelleRighe($b['righe'], (int) $condominio->id, (int) $anagrafica->id);

                return $b;
            }, $letto['blocchi']);
            $letto['timeline'] = DaDoveVieneIlRiporto::nelleRighe($letto['timeline'], (int) $condominio->id, (int) $anagrafica->id);
            // Il «Saldo iniziale» è l'apertura dell'esercizio più vecchio fra quelli mostrati: sotto la cifra, la scritta di ogni saldo riportato che ci sta.
            $riportiNelSaldoIniziale = DaDoveVieneIlRiporto::nelSaldoIniziale((int) $condominio->id, (int) $letto['blocchi'][count($letto['blocchi']) - 1]['esercizio']['id'], (int) $anagrafica->id);
        }

        $anagrafica->load(['immobili' => function($q) use ($condominio) {
            $q->where('condominio_id', $condominio->id);
        }]);

        [$timeline, $stats] = $letto !== null ? [$letto['timeline'], $letto['stats']] : [[], $this->statsSenzaEsercizio($condominio, $anagrafica)];
        // Il rimborso si registra nell'esercizio aperto (`RimborsoCreditoController`): quando in testa c'è un altro esercizio il modulo non c'è, e la pagina lo dice.
        $altroEsercizio = $aperto === null || $esercizio === null || (int) $esercizio->id !== (int) $aperto->id;

        // Gli addebiti a questa persona sola: di un esercizio chiuso in testa solo quelli fino a lui, come il suo libro.
        $addebiti = app(\App\Services\Gestionale\Addebiti\AddebitiIndividuali::class)->dellaPersona((int) $condominio->id, (int) $anagrafica->id);
        if (($letto['fascia_chiuso'] ?? null) !== null) {
            $addebiti = app(EstrattoContoDellaPersona::class)->addebitiFinoA($condominio, $anagrafica, $esercizio, $addebiti);
        }

        return Inertia::render('gestionale/pianiRate/EstrattoContoAnagrafica', [
            'condominio' => $condominio,
            'esercizio'  => $esercizio,
            // Il menu degli esercizi nell'intestazione: tutti gli esercizi del condominio, dal più recente, con l'anno e lo stato.
            'esercizi'   => Esercizio::where('condominio_id', $condominio->id)->orderByDesc('data_inizio')->orderByDesc('id')
                ->get(['id', 'nome', 'stato', 'data_inizio', 'data_fine'])
                ->map(fn (Esercizio $e) => ['id' => (int) $e->id, 'nome' => $e->nome, 'stato' => $e->stato, 'anno' => EstrattoContoDellaPersona::anno($e)])->values()->all(),
            'esercizio_aperto_id' => $aperto?->id === null ? null : (int) $aperto->id,
            // Gli esercizi scelti nel menu, dal più recente, e quello che la pagina legge di serie.
            'esercizi_scelti' => $letto['esercizi_scelti'] ?? [],
            'esercizio_di_oggi_id' => $diOggi?->id === null ? null : (int) $diOggi->id,
            // Un blocco per esercizio scelto, con la sua apertura e la sua chiusura (`EstrattoContoDellaPersona::perEsercizi`).
            'blocchi' => $letto['blocchi'] ?? [],
            // L'esercizio chiuso in testa: si legge com'era alla sua fine, e la fascia dice la cifra di oggi.
            'fascia_chiuso' => $letto['fascia_chiuso'] ?? null,
            // Movimenti in un esercizio dopo quello di oggi non scelto nel menu: la riga sotto il menu.
            'avviso_dopo' => $letto['avviso_dopo'] ?? null,
            // La riga rapida: le rate degli anni prima non pagate e i saldi riportati, solo con l'esercizio in corso in testa.
            'riga_rapida' => fn () => app(\App\Services\Gestionale\RigaRapidaDellEstrattoConto::class)->per($esercizio, $aperto, $anagrafica),
            // Decisione 1222 (1) e Coda 903: i saldi non ancora in un piano rate rimasti in un altro esercizio (il conguaglio di un passaggio, un saldo scritto a
            // mano): la scheda del credito li conta, il saldo di questo no.
            'conguaglio_fuori_dal_saldo' => fn () => $esercizio === null ? 0
                : app(CreditoService::class)->saldiFuoriDallEsercizio((int) $condominio->id, (int) $anagrafica->id, (int) $esercizio->id),
            // La finestra di stampa: le chiusure degli esercizi che la pagina non mostra, calcolate solo quando la finestra le chiede.
            'saldi_per_stampa' => Inertia::optional(fn () => $this->saldiPerLaStampa($condominio, $anagrafica, $scelti, $diOggi)),
            'avviso_esercizio' => match (true) {
                $esercizio === null => 'Il condominio non ha ancora un esercizio: l\'estratto conto si legge dentro un esercizio.',
                $aperto === null    => sprintf('Il condominio non ha un esercizio aperto: stai leggendo «%s», chiuso.', $diOggi->nome),
                default             => null,
            },
            'anagrafica' => $anagrafica,
            'timeline'   => $timeline,
            'stats'      => $stats,
            // Coda 1115: le scritte dei saldi riportati che stanno nel «Saldo iniziale», ognuna con l'indirizzo del conguaglio dell'anno prima.
            'saldo_iniziale_riporti' => $riportiNelSaldoIniziale,
            'rimborso'   => $altroEsercizio
                ? ['quote' => [], 'casse' => [], 'credito_in_saldi' => 0, 'rate_da_pagare' => 0, 'in_attesa_cents' => 0, 'frase_coperto' => null, 'altro_esercizio' => true]
                : $this->datiRimborso($condominio, $anagrafica) + ['altro_esercizio' => false],
            // B2, S7: la solidarietà dell'art. 63 co. 4 verso chi è entrato — una nota, non una quota.
            'solidarieta' => app(\App\Services\Subentro\NotaSolidarieta::class)->per($condominio, $anagrafica),
            // Decisione 1311: gli acconti ancora da scalare, nella scheda del credito.
            'acconti' => app(\App\Services\Gestionale\AccontiDellePersone::class)->dellaPersona((int) $condominio->id, (int) $anagrafica->id),
            // Coda 167, beta.40: i versamenti fatti per il debito di un altro — un riquadro, non righe del libro.
            'versamenti_per_altri' => app(\App\Services\Gestionale\VersamentiPerContoDiAltri::class)->per($condominio, $anagrafica),
            // 1.12.0-beta.4: le lettere e le comunicazioni a questa persona in questo condominio, con il residuo di oggi delle stesse rate.
            'lettere' => app(\App\Services\Gestionale\Lettere\RegistroLettere::class)->perPersona($condominio, $anagrafica),
            // Coda 533: nella scheda «Corrispondenza», con le lettere, le ricevute, gli avvisi di compensazione e «non serve comunicarla»; e in testa
            // l'ultima lettera, letta come la colonna di «Rate scadute».
            'documenti' => app(\App\Services\Gestionale\Lettere\CorrispondenzaDellaPersona::class)->documenti($condominio, $anagrafica),
            'ultima_lettera' => app(\App\Services\Gestionale\Lettere\CorrispondenzaDellaPersona::class)->ultimaLettera($condominio, $anagrafica),
            // Il giorno dell'amministratore, per le date della spedizione (non dopo oggi).
            'oggi' => \App\Helpers\DateHelper::oggiUtente(),
            // Gli accordi di rientro della persona in questo condominio, anche chiusi o riusciti, con il segno e i versati oltre il capitale.
            'accordi_rientro' => $this->accordiRientro($condominio, $anagrafica),
            // Gli addebiti a questa persona sola in questo condominio, con quello che si può ancora annullare; «Nuovo addebito» parte da qui.
            'addebiti' => $addebiti,
            // I fascicoli per il legale preparati per questa persona, con l'indice e il prospetto di quel giorno.
            'fascicoli' => \App\Services\Gestionale\Debiti\FascicoloLegale::preparati($condominio, $anagrafica),
        ]);
    }

    /**
     * Gli esercizi che la pagina legge, quello di oggi e quello aperto. Con `?esercizi=12,11` gli esercizi scelti nel menu, tutti di questo condominio
     * (uno di un altro, o un valore che non è un elenco di numeri, risponde 404: la persona è già legata al condominio da `personaDelCondominio`, gli
     * esercizi li si lega qui); senza, il solo esercizio di oggi. L'esercizio di oggi è quello aperto più recente; senza un esercizio aperto, l'ultimo
     * del condominio. Nessun esercizio: un elenco vuoto e null, e la pagina lo dice.
     *
     * @return array{0: \Illuminate\Support\Collection<int, Esercizio>, 1: ?Esercizio, 2: ?Esercizio}
     */
    private function eserciziDellaPagina(Request $request, Condominio $condominio): array
    {
        $aperto = $this->getEsercizioCorrente($condominio);
        $diOggi = $aperto ?? Esercizio::where('condominio_id', $condominio->id)->orderByDesc('data_inizio')->orderByDesc('id')->first();

        // `has` e non il valore: `?esercizi=` vuoto arriva come null, ed è un valore che non vale.
        if ($request->query->has('esercizi')) {
            $valore = $request->query('esercizi');
            abort_unless(is_string($valore) && preg_match('/^\d+(,\d+)*$/', $valore) === 1, 404);
            $ids = array_values(array_unique(array_map('intval', explode(',', $valore))));
            $scelti = Esercizio::where('condominio_id', $condominio->id)->whereKey($ids)->get();
            abort_unless($scelti->count() === count($ids), 404);

            return [$scelti, $diOggi, $aperto];
        }

        return [$diOggi === null ? collect() : collect([$diOggi]), $diOggi, $aperto];
    }

    /**
     * Le chiusure degli esercizi del condominio che la pagina non mostra, dal più recente, per la finestra di stampa: ognuna è quella del blocco di
     * quell'esercizio ({@see EstrattoContoDellaPersona::perEsercizi()}), cioè l'esercizio letto da solo. Senza le frasi delle differenze: qui non si mostrano.
     *
     * @param \Illuminate\Support\Collection<int, Esercizio> $aVideo
     * @return list<array{id: int, di_oggi: bool, fine: ?string, chiusura_raw: int, chiusura: string}>
     */
    private function saldiPerLaStampa(Condominio $condominio, Anagrafica $anagrafica, \Illuminate\Support\Collection $aVideo, ?Esercizio $diOggi): array
    {
        $altri = Esercizio::where('condominio_id', $condominio->id)->whereNotIn('id', $aVideo->pluck('id')->all())->get();
        if ($diOggi === null || $altri->isEmpty()) {
            return [];
        }

        return array_map(fn (array $b) => ['id' => $b['esercizio']['id'], 'di_oggi' => $b['di_oggi'], 'fine' => $b['esercizio']['fine'],
            'chiusura_raw' => $b['chiusura_raw'], 'chiusura' => $b['chiusura']], app(EstrattoContoDellaPersona::class)->perEsercizi($condominio, $altri, $diOggi, $anagrafica, conLeFrasi: false)['blocchi']);
    }

    /**
     * Le cifre delle schede quando il condominio non ha nessun esercizio: niente righe, saldo zero; il credito della persona, che non è per
     * esercizio, com'è oggi.
     *
     * @return array<string, mixed>
     */
    private function statsSenzaEsercizio(Condominio $condominio, Anagrafica $anagrafica): array
    {
        $credito = app(CreditoService::class)->nettoDellaPersona((int) $condominio->id, (int) $anagrafica->id);
        $zero = MoneyHelper::format(0);

        return [
            'totale_addebiti' => $zero, 'totale_versamenti' => $zero, 'saldo_finale' => $zero, 'saldo_raw' => 0, 'saldo_iniziale' => $zero, 'saldo_iniziale_raw' => 0,
            'credito_disponibile' => MoneyHelper::format($credito['netto_cents']), 'credito_disponibile_raw' => $credito['netto_cents'],
            'credito_da_versare' => MoneyHelper::format($credito['da_versare_cents']), 'credito_da_versare_raw' => $credito['da_versare_cents'],
            'credito_lordo' => MoneyHelper::format($credito['lordo_cents']), 'credito_lordo_raw' => $credito['lordo_cents'],
            'credito_scontato' => MoneyHelper::format($credito['scontato_cents']), 'credito_scontato_raw' => $credito['scontato_cents'],
            'credito_per_gestione' => $credito['netto_per_gestione'],
            'compensabile' => $credito['compensabile']['importo_formatted'], 'compensabile_raw' => $credito['compensabile']['importo_cents'],
            'compensabile_frase' => $credito['compensabile']['frase'], 'compensabile_rata_id' => $credito['compensabile']['rate_coperte'][0]['rata_id'] ?? null,
            'compensabile_rate' => count($credito['compensabile']['rate_coperte']),
            'credito_conguaglio_raw' => (int) $credito['conguaglio_cents'], 'credito_conguaglio' => null, 'credito_conguaglio_dei_passaggi' => true,
            'versato_su_bozze_raw' => 0, 'versato_su_bozze_frase' => null,
            'compensazioni_cents' => 0, 'compensazioni_addebiti_cents' => 0, 'rimborsi_cents' => 0, 'addebiti_frase' => 'Rate emesse e addebiti', 'versato_frase' => 'Incassi registrati',
        ];
    }

    /**
     * Gli accordi di rientro della persona, dal più recente, con le cifre di oggi: il segno, «fino al» passato, la parte versata oltre il
     * capitale riconosciuto (che è un credito della persona). Ci sono anche quando la persona non ha più rate scadute e non è nell'elenco.
     *
     * @return list<array<string, mixed>>
     */
    /**
     * La persona è di questo condominio con la regola del pagante (`Anagrafica::delCondominio`): associata, titolare di un'unità, o con quote nelle rate
     * di un suo piano. Le rotte non legano la persona al condominio (lo farebbe solo il pivot, e chi è stato tolto con un debito rimasto avrebbe un 404):
     * la guardia è questa, e la persona di un altro condominio risponde 404 come prima.
     */
    private function personaDelCondominio(Condominio $condominio, Anagrafica $anagrafica): void
    {
        abort_unless(Anagrafica::delCondominio((int) $condominio->id)->whereKey($anagrafica->id)->exists(), 404);
    }

    private function accordiRientro(Condominio $condominio, Anagrafica $anagrafica): array
    {
        $accordi = \App\Models\Gestionale\AccordoRientro::with(['rate', 'scadenze'])->where('condominio_id', $condominio->id)->where('anagrafica_id', $anagrafica->id)
            ->orderByDesc('data_accordo')->orderByDesc('id')->get();
        if ($accordi->isEmpty()) {
            return [];
        }
        $oggi = \App\Helpers\DateHelper::oggiUtente();
        $lettura = app(\App\Services\Gestionale\Debiti\LetturaDebiti::class)->perPersona((int) $condominio->id, (int) $anagrafica->id)['rate'];
        $inCorso = $accordi->keyBy('id');

        return array_map(fn (array $a) => $a + ['in_corso' => $inCorso[$a['id']]->inCorsoIl($oggi)],
            app(\App\Services\Gestionale\Debiti\AccordiRientro::class)->segni($accordi, $lettura, $oggi)['accordi']);
    }

    /**
     * Ciò che il modulo «Rimborsa il credito» deve sapere (B2, S6): le quote a credito della persona in
     * questo condominio, ognuna con la sua origine (da saldi o da eccedenza: la contropartita cambia), e le
     * casse da cui il denaro può uscire, col saldo. Finché nessun piano ha assorbito la coppia del
     * passaggio, il credito di chi esce vive in `saldi` e qui non c'è una quota: il box lo dice.
     *
     * @return array{quote: list<array<string,mixed>>, casse: list<array<string,mixed>>, credito_in_saldi: int, rate_da_pagare: int, in_attesa_cents: int, frase_coperto: ?string}
     */
    private function datiRimborso(Condominio $condominio, Anagrafica $anagrafica): array
    {
        $contoPassate = \App\Models\Gestionale\ContoContabile::where('condominio_id', $condominio->id)->where('ruolo', 'passate_gestioni')->whereNull('deleted_at')->value('id');
        $contoPassate = $contoPassate === null ? null : (int) $contoPassate;
        $aCredito = RataQuote::whereHas('rata.pianoRate', fn ($p) => $p->where('condominio_id', $condominio->id))
            ->where('anagrafica_id', $anagrafica->id)
            ->where(fn ($q) => $q->whereRaw('importo_pagato > importo')->orWhere('importo', '<', 0))
            ->with(['rata.pianoRate.gestione:id,nome', 'immobile:id,nome,interno'])
            ->get()
            ->filter(fn (RataQuote $q) => $q->credito_disponibile > 0);
        // Si rimborsa ciò che è già nei conti (`RataQuote::creditoRimborsabile`): le entrate dell'anno di una quota non ancora a giornale
        // aspettano l'emissione della rata. Una quota che oggi non rimborsa niente non si offre; quanto aspetta si somma e il riquadro lo dice.
        $inAttesa = (int) $aCredito->sum(fn (RataQuote $q) => (int) $q->credito_disponibile - $q->creditoRimborsabile($contoPassate));
        // E mai oltre il credito netto della persona nella gestione (decisione 880 (2)), la stessa lettura della card «Credito disponibile»: quel netto si
        // distribuisce fra le quote della gestione, dalla rata che scade prima, così la somma di quello che si offre non lo supera. Ogni quota riceve il
        // minore fra il suo rimborsabile e quello che del netto resta; quanto il debito copre si somma e il riquadro lo dice.
        $crediti = app(CreditoService::class);
        $tetto = $crediti->tettoDelRimborso((int) $condominio->id, (int) $anagrafica->id);
        $gestioneDi = fn (RataQuote $q) => (int) ($q->rata?->pianoRate?->gestione_id ?? 0);
        $resta = $tetto;
        $offerti = $coperti = [];
        foreach ($aCredito->sortBy(fn (RataQuote $q) => [$q->rata?->data_scadenza?->format('Y-m-d'), (int) $q->rata?->numero_rata, (int) $q->id]) as $q) {
            $g = $gestioneDi($q);
            $rimborsabile = $q->creditoRimborsabile($contoPassate);
            $offerti[$q->id] = min($rimborsabile, $resta[$g] ?? 0);
            $resta[$g] = ($resta[$g] ?? 0) - $offerti[$q->id];
            $coperti[$g] = ($coperti[$g] ?? 0) + $rimborsabile - $offerti[$q->id];
        }
        $coperto = (int) array_sum($coperti);
        $offerto = fn (RataQuote $q) => $offerti[$q->id] ?? 0;
        $quote = $aCredito
            ->filter(fn (RataQuote $q) => $offerto($q) > 0)
            ->map(fn (RataQuote $q) => [
                'id'                   => $q->id,
                'rata'                 => $q->rata?->numero_rata,
                'piano'                => $q->rata?->pianoRate?->nome,
                'gestione'             => $q->rata?->pianoRate?->gestione?->nome,
                'immobile'             => $q->immobile ? $q->immobile->nome . ($q->immobile->interno ? " (Int. {$q->immobile->interno})" : '') : null,
                // Da dove viene il credito, letto dalle componenti e non dal segno (rilievo K2 della Fase 1-bis): un riporto da un
                // esercizio precedente («saldi»), la spesa negativa delle entrate dell'anno («entrate», una voce di tipo «entrata»),
                // tutte e due («misto»), o un versamento in eccesso («eccedenza»).
                'origine'              => self::origineDelCredito($q),
                // Da dove esce in contabilità (decisione 71): un credito riportato con la quota non ancora a giornale (la rata in
                // bozza, o una quota rimasta fuori dall'emissione) sta fra le «Passate gestioni»; quello già a giornale con la sua
                // quota, quello delle entrate e l'eccedenza fra i crediti verso condomini (`RataQuote::creditoSuPassate`). Con una
                // quota mista, «passate_gestioni» finché ne resta una parte lì.
                'conto'                => $q->creditoSuPassate($contoPassate) > 0 ? 'passate_gestioni' : 'crediti_condomini',
                'a_giornale'           => $q->scrittura_contabile_id !== null,
                'credito_cents'        => $offerto($q),
                'credito_formattato'   => MoneyHelper::format($offerto($q)),
                // Come stringa italiana: è il valore che il campo importo propone, e la conversione in
                // centesimi avviene una volta sola, nella Request.
                'credito_euro'         => number_format($offerto($q) / 100, 2, ',', '.'),
                // La parte della quota che aspetta l'emissione della rata (le entrate dell'anno), con la riga che il modulo mostra.
                'in_attesa_cents'      => $attesa = (int) $q->credito_disponibile - $q->creditoRimborsabile($contoPassate),
                'frase_in_attesa'      => $attesa > 0 ? sprintf('%s delle entrate dell\'anno sulla rata %d: dopo l\'emissione si rimborsano per la parte che supera quello che resta da pagare nella gestione.', MoneyHelper::format($attesa), (int) $q->rata?->numero_rata) : null,
                // La parte che il debito della stessa gestione copre (decisione 880 (2)). Quando il netto è diviso fra più quote, la frase dice che il
                // massimo è della gestione: su questa quota da sola se ne potrebbe leggere uno più basso del vero.
                'frase_limite'         => match (true) {
                    $offerto($q) >= $q->creditoRimborsabile($contoPassate) => null,
                    $offerto($q) < ($tetto[$gestioneDi($q)] ?? 0) => sprintf('Di questo credito di %s qui si offrono %s: fra tutte le sue quote in questa gestione si rimborsano al massimo %s, perché il resto del credito copre quello che %s ha ancora da versare lì.',
                        MoneyHelper::format($q->creditoRimborsabile($contoPassate)), MoneyHelper::format($offerto($q)), MoneyHelper::format($tetto[$gestioneDi($q)]), $anagrafica->nome),
                    default => sprintf('Di questo credito di %s si rimborsano %s: il resto copre quello che %s ha ancora da versare nella stessa gestione.',
                        MoneyHelper::format($q->creditoRimborsabile($contoPassate)), MoneyHelper::format($offerto($q)), $anagrafica->nome),
                },
            ])->values()->all();

        $saldoCassa = app(SaldoCassaService::class);
        $casse = Cassa::where('condominio_id', $condominio->id)
            ->whereIn('tipo', ['banca', 'contanti'])
            ->where('attiva', true)
            ->orderBy('nome')
            ->get()
            ->map(fn (Cassa $c) => [
                'id'               => $c->id,
                'nome'             => $c->nome,
                'tipo'             => $c->tipo,
                'saldo_cents'      => $saldoCassa->saldoDisponibile($c),
                'saldo_formattato' => MoneyHelper::format($saldoCassa->saldoDisponibile($c)),
            ])->values()->all();

        // La coppia del passaggio non ancora assorbita: credito vero, ma ancora in `saldi`. Dalla 1.11.0-beta.44 al netto per gestione e
        // unità, come la assorbirà il piano: con più coppie sulla stessa unità (gli eredi, i nudi) una persona può averne una a credito e
        // una a debito, e contare solo la prima gonfiava il credito. E senza le righe del defunto nelle successioni con l'arretrato agli
        // eredi (rilievo X10 della Fase 1-bis), né le righe dei passaggi precedenti che quell'arretrato ha letto (le sue fonti, G4 del giro
        // sulle correzioni): lì la posizione del defunto si chiude a zero per costruzione, e quel «credito» è già passato agli eredi. Con
        // l'arretrato a suo nome la coppia resta un credito vero; una successione annullata torna a contare tutto.
        $successioniDelDefunto = \App\Models\Gestionale\Subentro::where('condominio_id', $condominio->id)->where('tipo_passaggio', 'successione')
            ->where('anagrafica_uscente_id', $anagrafica->id)->get();
        $successioniChiuse = $successioniDelDefunto->filter(fn ($s) => $s->arretratoAgliEredi());
        // 1.11.0-beta.53 (Coda 244): anche i saldi del Wallet legati a un passaggio, lo stesso credito della coppia. Non quelli del defunto
        // legati alla sua successione con l'arretrato agli eredi (la scelta, anche quando l'arretrato non ha scritto righe): pareggiano la
        // quota che il piano calcola ancora per lui, e non diventano una quota da rimborsare.
        $legateAlDefunto = $successioniDelDefunto->filter(fn ($s) => ($s->capo()->registro['arretrato']['scelta'] ?? null) === \App\Models\Gestionale\Subentro::ARRETRATO_AGLI_EREDI)
            ->map(fn ($s) => (int) $s->capo()->id)->unique()->values()->all();
        $creditoInSaldi = (int) $anagrafica->saldi()
            ->where('condominio_id', $condominio->id)
            ->where('is_applicato', false)
            ->where(fn ($q) => $q->where(fn ($c) => $c->whereNotNull('subentro_id')->whereNotIn('subentro_id', $successioniChiuse->pluck('id')->all()))
                ->orWhere(fn ($l) => $l->whereNotNull('passaggio_id')->whereNotIn('passaggio_id', $legateAlDefunto)))
            ->whereNotIn('id', $successioniChiuse->flatMap(fn ($s) => $s->fontiDellArretrato())->all())
            ->get(['gestione_id', 'immobile_id', 'saldo_iniziale'])
            ->groupBy(fn ($r) => $r->gestione_id . '|' . $r->immobile_id)
            ->map(fn ($g) => (int) $g->sum('saldo_iniziale'))
            ->filter(fn (int $netto) => $netto < 0)
            ->sum();

        // Coda 227: le rate che la persona ha ancora da pagare in questo condominio (i residui aperti, la lettura che usa anche l'annullamento di un
        // passaggio): il credito nei saldi può andare prima su quelle, con «Compensa», e la frase del riquadro lo dice (lo decide l'amministratore: ci sono
        // anche le rate emesse non ancora scadute).
        $rateDaPagare = (int) collect(app(\App\Services\Gestionale\Debiti\LetturaDebiti::class)->perPersona((int) $condominio->id, (int) $anagrafica->id)['rate'])
            ->sum(fn ($r) => max(0, (int) $r['residuo']));

        // Il conguaglio di un passaggio e i saldi non ancora in un piano si citano solo se in una di quelle gestioni ce n'è uno da versare.
        $fraseCoperto = $coperto > 0
            ? sprintf('%s di credito sulle quote non si rimborsano: coprono quello che %s ha ancora da versare nella stessa gestione (%s).', MoneyHelper::format($coperto), $anagrafica->nome,
                implode(' o ', ['rate non pagate', ...$crediti->dovutoOltreLeRate((int) $condominio->id, (int) $anagrafica->id, array_keys(array_filter($coperti)))]))
            : null;

        return ['quote' => $quote, 'casse' => $casse, 'credito_in_saldi' => abs($creditoInSaldi), 'rate_da_pagare' => $rateDaPagare, 'in_attesa_cents' => $inAttesa,
            'frase_coperto' => $fraseCoperto];
    }

    /** @return 'saldi'|'entrate'|'misto'|'eccedenza' */
    private static function origineDelCredito(RataQuote $q): string
    {
        if ((int) $q->importo >= 0) {
            return 'eccedenza';
        }
        ['spesa' => $spesa, 'riporto' => $riporto] = $q->componenti();

        return match (true) {
            $riporto < 0 && $spesa < 0 => 'misto',
            $riporto < 0               => 'saldi',
            default                    => 'entrate',
        };
    }

    /**
     * Genera il PDF dell'Estratto Conto di una singola Anagrafica, per gli esercizi della pagina: la stampa del servizio ({@see EstrattoContoDellaPersona::pdfPerEsercizi()}),
     * con i blocchi della pagina. Il fascicolo per il legale stampa invece il libro di un esercizio ({@see EstrattoContoDellaPersona::pdf()}), com'era.
     * Aperto in una nuova scheda dal frontend tramite window.open().
     */
    public function print(Request $request, Condominio $condominio, Anagrafica $anagrafica, EstrattoContoDellaPersona $estratto)
    {
        $this->personaDelCondominio($condominio, $anagrafica);
        // Gli stessi esercizi della pagina (`?esercizi=12,11`, o il solo esercizio di oggi); senza nessun esercizio non c'è niente da stampare.
        [$scelti, $diOggi] = $this->eserciziDellaPagina($request, $condominio);
        abort_if($diOggi === null, 404);

        // ⚠️ `Output(..., 'I')` scrive il PDF sull'output buffer e torna vuota: mPDF mandava da sé,
        // con `header()` ed `echo`, intestazioni e corpo, e nella risposta Laravel non passava nulla —
        // nessun test la guardava (beta.28, Coda 151; stessa cura del Libro Giornale e delle stampe
        // del piano rate): il servizio rende il contenuto. Il nome ha la forma della casa: libro, condominio, gli anni dal più recente, e l'anagrafica in coda.
        $anni = $scelti->sortByDesc(fn (Esercizio $e) => [$e->data_inizio?->format('Y-m-d'), (int) $e->id])->map(fn (Esercizio $e) => $e->data_inizio?->format('Y'))->unique()->implode('-');
        $nomeFile = PdfService::nomeFile('estratto-conto', $condominio->nome, $anni, Str::slug($anagrafica->nome));

        return response($estratto->pdfPerEsercizi($condominio, $scelti, $diOggi, $anagrafica))
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="'.$nomeFile.'"');
    }

    /**
     * Il calcolo dell'estratto conto per la pagina, dal servizio ({@see EstrattoContoDellaPersona::ledger()}): resta qui con il suo nome perché `show()`
     * lo chiama così e alcune prove lo leggono così.
     */
    private function buildLedger(Condominio $condominio, Esercizio $esercizio, Anagrafica $anagrafica): array
    {
        return app(EstrattoContoDellaPersona::class)->ledger($condominio, $esercizio, $anagrafica);
    }
}
