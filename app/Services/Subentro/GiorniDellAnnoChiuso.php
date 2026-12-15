<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Subentro;

use App\Enums\NaturaGestione;
use App\Helpers\MoneyHelper;
use App\Models\Esercizio;
use App\Services\Gestionale\VersioniDelRendiconto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Services\Gestionale\ConsuntivoPerPersona;
use App\Services\Gestionale\SpesaPerVoceService;

/**
 * Pareggiare i giorni di una vendita con l'atto in un anno già approvato (Coda 1008; decisioni 1231 (1) e 1352 (3), 1.13.0-beta.3).
 *
 * Il caso: Paola Galli vende l'Interno 3 a Luca Neri con l'atto del 15/06/2025, il 2025 è approvato e il passaggio vale nei conti dal 01/01/2026
 * (`TitolaritaNellAnnoChiuso`, decisioni 1113 e 1130): il 2025 resta tutto a Galli, come vuole l'art. 63, co. 5, disp. att. c.c. (chi vende resta obbligato
 * verso il condominio fino alla copia del titolo) e come il rendiconto che i condòmini hanno già ricevuto. Se il rogito divide l'anno fra venditore e
 * acquirente, l'amministratore può scegliere «Pareggia i giorni del 2025 nel 2026»: nei saldi dell'esercizio in corso una coppia (Galli a credito, Neri a
 * debito) per la parte dei giorni dal 15/06 al 31/12; il 2025 non cambia.
 *
 * **La base** sono le spese approvate dell'unità nel rendiconto di quell'anno (la riga `a` del conguaglio della versione approvata, per la persona che
 * esce, l'unità e le gestioni ordinarie), conguaglio compreso: € 1.374,00, non le rate (€ 1.339,00). 200 giorni su 365 fanno € 752,88 (137400 × 200 / 365 =
 * 75287,67, 75288). Le straordinarie seguono la delibera e non entrano. Il passaggio porta tutta la quota di chi esce (decisione 37): ogni persona che esce ha
 * la sua riga e la sua base, e chi entra riceve la sua parte per intero, quindi più venditori o compratori si dividono da sé in proporzione alle quote.
 *
 * Con più anni chiusi fra l'atto e la decorrenza nei conti, una coppia per anno: l'anno dell'atto dai suoi giorni, gli anni dopo interi (scelta delegata:
 * chi ha comprato prima del 2026 lo era per tutto il 2026). Lo scrive `RegistraSubentroAction::scriviGiorniDellAnnoChiuso`, nella transazione del passaggio.
 */
final class GiorniDellAnnoChiuso
{
    /** I giorni dell'anno chiuso restano a chi vende: non si scrive niente (la proposta). */
    public const RESTANO = 'restano';

    /** I giorni dopo l'atto passano a chi compra con una coppia nei saldi dell'esercizio in corso. */
    public const PAREGGIA = 'pareggia';

    public const SCELTE = [self::RESTANO, self::PAREGGIA];

    /**
     * Il riquadro, o null se l'atto non è in un esercizio chiuso, se non c'è l'esercizio in corso, o se le spese approvate dell'unità non ci sono (nessuna
     * versione approvata, la persona non ha spese ordinarie su quell'unità, somma zero).
     *
     * @param list<int> $immobileIds le unità del passaggio
     * @param list<string> $unita i nomi delle unità
     * @return array<string, mixed>|null
     */
    public static function riquadro(int $condominioId, int $uscenteId, string $nomeUscente, int $entranteId, string $nomeEntrante, array $immobileIds, array $unita,
        CarbonImmutable $atto, CarbonImmutable $decorrenza, ?string $scelta, ?string $nota = null, array $allaData = []): ?array
    {
        $inCorso = Esercizio::apertoPiuRecente($condominioId);
        if ($inCorso === null || $atto->toDateString() >= $decorrenza->toDateString()) {
            return null;
        }
        $chiusi = Esercizio::query()->where('condominio_id', $condominioId)->whereNotIn('stato', Esercizio::SCRIVIBILI)->get()
            ->filter(fn (Esercizio $e) => $e->data_fine->toDateString() >= $atto->toDateString() && $e->data_fine->toDateString() < $decorrenza->toDateString())
            ->sortBy(fn (Esercizio $e) => $e->data_inizio->toDateString())->values();

        $coppie = [];
        $anni = [];
        $righeSpese = [];
        $allaDataValide = [];
        $ripiego = null;
        foreach ($chiusi as $e) {
            $versione = VersioniDelRendiconto::perLaChiusura($e);
            if ($versione === null) {
                continue;
            }
            $ordinarie = collect($versione['conguaglio']['gestioni'])->filter(fn (array $g) => NaturaGestione::daStringa($g['tipo'] ?? null) === NaturaGestione::Ordinaria)
                ->mapWithKeys(fn (array $g) => [(int) $g['gestione_id'] => (string) ($g['nome'] ?? '')]);
            $righe = collect($versione['conguaglio']['righe'])->filter(fn (array $r) => (int) $r['anagrafica_id'] === $uscenteId && in_array((int) $r['immobile_id'], $immobileIds, true)
                && $ordinarie->has((int) $r['gestione_id']) && empty($r['non_disponibile']) && (int) ($r['a'] ?? 0) > 0);
            if ($righe->isEmpty()) {
                continue;
            }
            $inizio = $e->data_inizio->toDateString();
            $fine = $e->data_fine->toDateString();
            $totaleGiorni = (int) CarbonImmutable::parse($inizio)->diffInDays(CarbonImmutable::parse($fine)->addDay());
            $dal = $atto->toDateString() > $inizio ? $atto->toDateString() : $inizio;
            $giorni = (int) CarbonImmutable::parse($dal)->diffInDays(CarbonImmutable::parse($fine)->addDay());
            // Coda 1100: la riga approvata di chi vende dice i giorni che la sua spesa copre (`ConguaglioDelRendiconto::giorniDellaRiga`, contati dal
            // consuntivo): null è l'anno intero. Chi è entrato dopo l'inizio dell'anno ha nella riga solo i suoi giorni, e la frazione sta su quelli.
            // Con più ruoli sull'unità, o con una versione che non li porta, resta l'anno intero, come prima.
            // I giorni stanno nelle cifre della versione: il contratto della chiusura (`VersioniDelRendiconto::conguaglioPerLaChiusura`) non li porta.
            $giorniDellaVersione = collect((array) (\App\Models\Gestionale\RendicontoVersione::find($versione['versione_id'])?->cifre['conguaglio']['righe'] ?? []))
                ->filter(fn ($r) => (int) ($r['anagrafica_id'] ?? 0) === $uscenteId)
                ->mapWithKeys(fn ($r) => [(int) ($r['gestione_id'] ?? 0) . ':' . (int) ($r['immobile_id'] ?? 0) => $r['giorni'] ?? null]);
            $suoiGiorni = [];
            foreach ($righe as $r) {
                $n = $giorniDellaVersione[(int) $r['gestione_id'] . ':' . (int) $r['immobile_id']] ?? null;
                $n = is_numeric($n) ? (int) $n : null;
                $suoiGiorni[(int) $r['immobile_id']] = $n !== null && $n >= $giorni && $n < $totaleGiorni ? $n : $totaleGiorni;
            }
            $giorniDi = fn (int $immobileId): int => $suoiGiorni[$immobileId] ?? $totaleGiorni;
            // I giorni di chi vende arrivano alla fine dell'anno (l'atto non era registrato): il primo è questo.
            $chiVendeDal = fn (int $immobileId): string => CarbonImmutable::parse($fine)->subDays($giorniDi($immobileId) - 1)->toDateString();
            $giorniDiChiVende = count(array_unique($suoiGiorni)) === 1 ? (int) reset($suoiGiorni) : null;
            $spese = (int) $righe->sum(fn (array $r) => (int) $r['a']);
            $dellAnnoDellAtto = $atto->toDateString() >= $inizio;

            // La parte di chi compra, per gestione e unità, come frazione esatta (bcmath): si arrotonda una volta sola, alla fine, sulla somma.
            $parti = [];
            $motivo = null;
            $dettaglio = $dellAnnoDellAtto ? self::spesePerSpesa($e, $ordinarie->keys()->all(), $uscenteId, $immobileIds, $righe->sum(fn (array $r) => (int) $r['a']), $motivo) : null;
            if ($dettaglio !== null) {
                $valide = array_column($dettaglio, 'id');
                $sbagliate = array_values(array_diff($allaData, $valide));
                if ($sbagliate !== []) {
                    throw ValidationException::withMessages(['giorni_alla_data' => 'Una delle spese messe «alla data» non è fra le spese ordinarie di quell\'anno dell\'unità: ricarica il passaggio.']);
                }
                $allaDataValide = [...$allaDataValide, ...array_values(array_intersect($allaData, $valide))];
                foreach ($dettaglio as &$x) {
                    $alla = in_array($x['id'], $allaData, true);
                    $frazione = $alla ? ($x['data'] >= $atto->toDateString() ? '1' : '0') : self::frazioneAGiorni($x, $atto, $inizio, $fine, $chiVendeDal((int) $x['immobile_id']));
                    $x['modo'] = $alla ? 'alla_data' : 'giorni';
                    $x['parte'] = bcmul($x['quota_esatta'], $frazione, 8);
                    $x['di_chi_compra'] = self::arrotonda($x['parte']);
                    $x['quota'] = self::arrotonda($x['quota_esatta']);
                    $chiave = $x['gestione_id'] . ':' . $x['immobile_id'];
                    $parti[$chiave] = ['gestione_id' => $x['gestione_id'], 'immobile_id' => $x['immobile_id'], 'somma' => bcadd($parti[$chiave]['somma'] ?? '0', $x['parte'], 8)];
                }
                unset($x);
                // Le cifre delle righe sommano il totale arrotondato una volta sola: la parte intera di ognuna, e i centesimi che mancano alle righe con i resti più grandi.
                foreach ($parti as $chiave => $parte) {
                    $indici = array_keys(array_filter($dettaglio, fn (array $x) => $x['gestione_id'] . ':' . $x['immobile_id'] === $chiave));
                    $manca = self::arrotonda($parte['somma']);
                    foreach ($indici as $k) {
                        $dettaglio[$k]['di_chi_compra'] = (int) bcadd($dettaglio[$k]['parte'], '0', 0);
                        $manca -= $dettaglio[$k]['di_chi_compra'];
                    }
                    usort($indici, fn (int $a, int $b) => bccomp(bcsub($dettaglio[$b]['parte'], (string) $dettaglio[$b]['di_chi_compra'], 8), bcsub($dettaglio[$a]['parte'], (string) $dettaglio[$a]['di_chi_compra'], 8), 8) ?: $a <=> $b);
                    foreach ($indici as $k) {
                        if ($manca <= 0) {
                            break;
                        }
                        $dettaglio[$k]['di_chi_compra']++;
                        $manca--;
                    }
                }
                // Con le pertinenze la stessa spesa compare una volta per unità: per chi compra conta la spesa, quindi una riga sola con le quote delle unità sommate.
                $perSpesa = [];
                foreach ($dettaglio as $x) {
                    $x = array_diff_key($x, ['quota_esatta' => 1, 'parte' => 1]);
                    if (isset($perSpesa[$x['id']])) {
                        $perSpesa[$x['id']]['quota'] += $x['quota'];
                        $perSpesa[$x['id']]['di_chi_compra'] += $x['di_chi_compra'];
                    } else {
                        $perSpesa[$x['id']] = $x;
                    }
                }
                $righeSpese = [...$righeSpese, ...array_values($perSpesa)];
                $spese = (int) array_sum(array_column($dettaglio, 'quota'));
            } else {
                if ($dellAnnoDellAtto && $motivo !== null && $ripiego === null) {
                    $ripiego = match ($motivo) {
                        'note_di_credito' => sprintf('Le spese una per una non si possono mostrare: una voce %s ha più note di credito che spese. La cifra è divisa a giorni sul totale.', SuccessioneTardiva::detto($e, 'del')),
                        'registrazioni' => sprintf('Le spese una per una non si possono mostrare: mancano le registrazioni delle spese %s. La cifra è divisa a giorni sul totale.', SuccessioneTardiva::detto($e, 'del')),
                        default => sprintf('Le spese una per una non si possono mostrare: non tornano con il rendiconto approvato %s. La cifra è divisa a giorni sul totale.', SuccessioneTardiva::detto($e, 'del')),
                    };
                }
                foreach ($righe as $r) {
                    $parti[$r['gestione_id'] . ':' . $r['immobile_id']] = ['gestione_id' => (int) $r['gestione_id'], 'immobile_id' => (int) $r['immobile_id'],
                        'somma' => bcdiv(bcmul((string) (int) $r['a'], (string) $giorni, 8), (string) $giorniDi((int) $r['immobile_id']), 8)];
                }
            }
            $importo = 0;
            foreach ($parti as $parte) {
                $riga = self::arrotonda($parte['somma']);
                $importo += $riga;
                if ($riga !== 0) {
                    $coppie[] = ['gestione_id' => $parte['gestione_id'], 'gestione' => $ordinarie[$parte['gestione_id']], 'immobile_id' => $parte['immobile_id'],
                        'esercizio_id' => (int) $e->id, 'anagrafica_entrante_id' => $entranteId, 'importo' => $riga];
                }
            }
            // `totale_giorni` è il divisore, i giorni di chi vende in quell'anno (l'anno intero se era titolare da prima); `giorni_dell_anno` quelli dell'anno.
            // Con più unità e giorni diversi per unità il divisore è di ogni unità, e `totale_giorni` è null (Coda 1100).
            $anni[] = ['esercizio' => $e, 'dal' => $dal, 'giorni' => $giorni, 'totale_giorni' => $giorniDiChiVende, 'giorni_dell_anno' => $totaleGiorni, 'spese' => $spese, 'importo' => $importo];
        }
        $totale = (int) array_sum(array_column($anni, 'importo'));
        if ($anni === [] || $totale === 0) {
            return null;
        }

        $scelta = in_array($scelta, self::SCELTE, true) ? $scelta : self::RESTANO;
        $nomeEsercizi = array_map(fn (array $a) => $a['esercizio'], $anni);
        $dei = self::elenco(array_map(fn (Esercizio $e) => SuccessioneTardiva::detto($e, 'del'), $nomeEsercizi));
        $deiUno = count($anni) === 1;
        $a = fn (string $nome) => FrasiObbligati::a($nome);
        $cifra = fn (int $c): string => MoneyHelper::format(abs($c));
        $nelInCorso = SuccessioneTardiva::detto($inCorso, 'nel');
        $deiSaldi = 'nei saldi ' . SuccessioneTardiva::detto($inCorso, 'del');
        $origine = 'vendita del ' . $atto->format('d/m/Y');
        $speseTotali = (int) array_sum(array_column($anni, 'spese'));
        $dellUnita = self::delleUnita($unita);
        $anniNomi = array_map(fn (Esercizio $e) => self::nome($e), $nomeEsercizi);
        $titolo = $deiUno
            ? sprintf('Il %s dell\'ordinaria resta %s', $anniNomi[0], $a($nomeUscente))
            : sprintf('%s dell\'ordinaria restano %s', ucfirst(self::elenco(array_map(fn (string $n) => 'il ' . $n, $anniNomi))), $a($nomeUscente));
        $ilRendiconto = $deiUno ? 'Il rendiconto ' . $anniNomi[0] : 'I rendiconti ' . self::elenco($anniNomi);
        $ilAnno = $deiUno ? 'il ' . $anniNomi[0] : self::elenco(array_map(fn (string $n) => 'il ' . $n, $anniNomi));

        $conIlGiorno = fn (array $x): string => $x['dal'] === $x['esercizio']->data_inizio->toDateString()
            ? 'l\'anno intero'
            : sprintf('dal %s al %s', CarbonImmutable::parse($x['dal'])->format('d/m'), $x['esercizio']->data_fine->format('d/m'));
        // «200 giorni su 365»; con chi vende entrato in quell'anno «92 dei 275 giorni di Galli», i giorni della sua riga; con giorni diversi per unità
        // «92 giorni, sui giorni di Galli in ogni unità» (Coda 1100).
        $quantiGiorni = fn (array $x): string => match (true) {
            $x['totale_giorni'] === null => sprintf('%d giorni, sui giorni di %s in ogni unità', $x['giorni'], $nomeUscente),
            $x['totale_giorni'] < $x['giorni_dell_anno'] => sprintf('%d dei %d giorni di %s', $x['giorni'], $x['totale_giorni'], $nomeUscente),
            default => sprintf('%d giorni su %d', $x['giorni'], $x['totale_giorni']),
        };
        $sulleSue = fn (array $x): bool => $x['totale_giorni'] !== $x['giorni_dell_anno'];
        if ($deiUno) {
            $x = $anni[0];
            $frasePareggia = sprintf('%s sono %s: %s di %s.', ucfirst($conIlGiorno($x)), $quantiGiorni($x), MoneyHelper::format($totale), $nomeEntrante);
        } else {
            $frasePareggia = sprintf('%s: in tutto %s di %s.', ucfirst(self::elenco(array_map(fn (array $x) => sprintf('%s, %s, %s (%s)', SuccessioneTardiva::detto($x['esercizio'], 'nel'),
                $conIlGiorno($x), $quantiGiorni($x), MoneyHelper::format($x['importo'])), $anni))), MoneyHelper::format($totale), $nomeEntrante);
        }
        $nAllaData = count($allaDataValide);
        if ($nAllaData > 0) {
            $frasePareggia = sprintf('%s di %s: a giorni, e %d %s alla loro data.', MoneyHelper::format($totale), $nomeEntrante, $nAllaData, $nAllaData === 1 ? 'spesa' : 'spese');
        }
        $righeSaldi = [
            ['anagrafica_id' => $uscenteId, 'nome' => $nomeUscente, 'importo' => -$totale, 'importo_formattato' => MoneyHelper::format($totale), 'segno' => 'credito'],
            ['anagrafica_id' => $entranteId, 'nome' => $nomeEntrante, 'importo' => $totale, 'importo_formattato' => MoneyHelper::format($totale), 'segno' => 'debito'],
        ];
        $giorniDelCosaCambia = $nAllaData > 0
            ? sprintf('Le spese approvate %s %s (%s) sono divise a giorni, tranne %d %s alla loro data.', $dei, $dellUnita, MoneyHelper::format($speseTotali), $nAllaData, $nAllaData === 1 ? 'spesa' : 'spese')
            : ($deiUno
            ? ($sulleSue($anni[0])
                ? sprintf('Sono %s, sulle sue spese approvate %s %s (%s).', $quantiGiorni($anni[0]), $dei, $dellUnita, MoneyHelper::format($speseTotali))
                : sprintf('Sono %s delle spese approvate %s %s (%s).', $quantiGiorni($anni[0]), $dei, $dellUnita, MoneyHelper::format($speseTotali)))
            : sprintf('Sono i giorni dopo l\'atto delle spese approvate %s %s (%s).', $dei, $dellUnita, MoneyHelper::format($speseTotali)));

        return [
            'scelta' => $scelta,
            'titolo' => $titolo,
            'titolo_pannello' => 'I giorni ' . $dei,
            'importo' => $totale,
            'importo_formattato' => MoneyHelper::format($totale),
            'spese' => $speseTotali,
            'spese_formattate' => MoneyHelper::format($speseTotali),
            'atto' => $atto->toDateString(),
            'esercizi' => array_map(fn (array $x) => ['id' => (int) $x['esercizio']->id, 'nome' => (string) $x['esercizio']->nome, 'stato' => (string) $x['esercizio']->stato,
                'giorni' => $x['giorni'], 'totale_giorni' => $x['totale_giorni'], 'spese' => $x['spese'], 'importo' => $x['importo']], $anni),
            'esercizio_in_corso' => $inCorso->nome,
            'frase' => sprintf('Le spese approvate %s %s sono %s, tutte di %s. %s non cambia; se il rogito dice che %s paga i suoi giorni, il conto si pareggia %s.',
                $dei, $dellUnita, MoneyHelper::format($speseTotali), $nomeUscente, $ilRendiconto, $nomeEntrante, $nelInCorso),
            'etichetta_restano' => 'Restano ' . $a($nomeUscente),
            'frase_restano' => 'Chi vende resta obbligato fino alla copia dell\'atto (art. 63 disp. att. c.c.).',
            'etichetta_pareggia' => sprintf('Pareggia i giorni %s %s', $dei, $nelInCorso),
            'frase_pareggia' => $frasePareggia,
            'titolo_saldi' => sprintf('%s, con l\'origine «%s»', ucfirst($deiSaldi), $origine),
            'origine' => $origine,
            'righe' => $righeSaldi,
            'frase_solo_ordinaria' => sprintf('Solo l\'ordinaria: le straordinarie seguono la delibera. Si chiedono con la prossima rata o si vedono nel conguaglio %s.', SuccessioneTardiva::detto($inCorso, 'del')),
            'frase_cosa_cambia' => $scelta === self::RESTANO
                ? sprintf('%s resta %s: le spese approvate %s %s sono %s, e il rendiconto non cambia.', ucfirst($ilAnno . ' dell\'ordinaria'),
                    $a($nomeUscente), $dei, $dellUnita, MoneyHelper::format($speseTotali))
                : sprintf('%s dell\'ordinaria: credito %s %s, debito %s %s, con l\'origine «%s». %s %s non cambia.', ucfirst($deiSaldi), MoneyHelper::format($totale), $a($nomeUscente),
                    MoneyHelper::format($totale), $a($nomeEntrante), $origine, $giorniDelCosaCambia, $ilRendiconto),
            'nota' => $nota,
            'spese_ripiego' => $ripiego,
            'spese_titolo' => $righeSpese === [] ? null : sprintf('Le spese %s %s (%d)', $dei, $dellUnita, count($righeSpese)),
            'spese_frase' => 'Di partenza ogni spesa si divide a giorni' . ($deiUno && $righeSpese !== [] ? sprintf(': dal %s al %s sono %s', CarbonImmutable::parse($anni[0]['dal'])->format('d/m'),
                $anni[0]['esercizio']->data_fine->format('d/m'), $quantiGiorni($anni[0])) : '') . '. Una spesa fatta in un giorno solo, come una riparazione, mettila «alla data»: va tutta a chi era proprietario quel giorno.',
            'spese_totale' => (int) array_sum(array_column($righeSpese, 'quota')),
            'spese_totale_formattato' => MoneyHelper::format((int) array_sum(array_column($righeSpese, 'quota'))),
            'righe_spese' => array_map(fn (array $x) => $x + ['quota_formattata' => MoneyHelper::format($x['quota']), 'di_chi_compra_formattato' => MoneyHelper::format($x['di_chi_compra']),
                'dove' => $x['modo'] === 'alla_data' ? ($x['data'] < $atto->toDateString() ? 'prima dell\'atto: di ' . $nomeUscente : 'dopo l\'atto: di ' . $nomeEntrante) : null], $righeSpese),
            'alla_data' => $allaDataValide,
            'coppie' => $coppie,
        ];
    }


    /**
     * Le spese ordinarie dell'anno chiuso, una per una, con la quota dell'unità (Coda 1008, estensione del 12/12/2026): per ogni voce la quota che il consuntivo
     * dà alla persona per l'unità, divisa fra le righe della voce in proporzione agli importi, così la somma torna con il rendiconto approvato. Le spese
     * personali non entrano (stanno fuori da `voci`). La data di una spesa è quella di competenza della scrittura; se la fattura ha il periodo di
     * competenza, «a giorni» divide sui giorni di quel periodo. Null se non ci sono le scritture o se la somma non torna con la riga `a` della versione approvata
     * (allora la base resta quella di prima, tutta a giorni).
     *
     * @param list<int> $gestioniIds
     * @param list<int> $immobileIds
     * @return list<array<string, mixed>>|null
     */
    private static function spesePerSpesa(Esercizio $e, array $gestioniIds, int $uscenteId, array $immobileIds, int $aDellaVersione, ?string &$motivo = null): ?array
    {
        $consuntivo = app(ConsuntivoPerPersona::class)->perEsercizio($e)['persone'] ?? [];
        $servizio = app(SpesaPerVoceService::class);
        $nomiVoci = [];
        $righe = [];
        $sommaQuote = 0;
        $conNoteDiCredito = false;
        foreach ($gestioniIds as $g) {
            foreach ($immobileIds as $i) {
                $voci = (array) ($consuntivo[$g][$uscenteId][$i]['voci'] ?? []);
                foreach ($voci as $conto => $quota) {
                    $quota = (int) $quota;
                    if ($quota <= 0) {
                        $conNoteDiCredito = $conNoteDiCredito || $quota < 0;

                        continue;
                    }
                    $sommaQuote += $quota;
                    $movimenti = array_values(array_filter($servizio->movimentiPerVoce($e, (int) $conto, 100000), fn (array $m) => (int) $m['importo'] !== 0));
                    $uscite = (int) array_sum(array_column($movimenti, 'importo'));
                    if ($uscite <= 0) {
                        $motivo = 'note_di_credito';

                        return null;
                    }
                    if (! isset($nomiVoci[(int) $conto])) {
                        $c = DB::table('conti as c')->leftJoin('conti as p', 'p.id', '=', 'c.parent_id')->where('c.id', $conto)->first(['c.nome', 'p.nome as padre']);
                        $nomiVoci[(int) $conto] = [(string) ($c->nome ?? ''), (string) ($c->padre ?? $c->nome ?? '')];
                    }
                    foreach ($movimenti as $m) {
                        $righe[] = ['id' => (int) $m['id'], 'scrittura_id' => (int) $m['scrittura_id'], 'gestione_id' => (int) $g, 'immobile_id' => (int) $i, 'conto_id' => (int) $conto,
                            'voce' => $nomiVoci[(int) $conto][0], 'gruppo' => $nomiVoci[(int) $conto][1], 'data' => substr((string) $m['data'], 0, 10), 'descrizione' => (string) ($m['causale'] ?? $m['descrizione'] ?? ''),
                            'importo' => (int) $m['importo'], 'quota_esatta' => bcdiv(bcmul((string) $quota, (string) (int) $m['importo'], 8), (string) $uscite, 8),
                            'periodo_dal' => null, 'periodo_al' => null];
                    }
                }
            }
        }
        if ($righe === [] || $sommaQuote !== $aDellaVersione) {
            $motivo = $conNoteDiCredito ? 'note_di_credito' : ($righe === [] ? 'registrazioni' : 'somma');

            return null;
        }
        // La descrizione della riga di fattura sulla voce e il fornitore, dove la spesa ha una fattura; altrimenti resta la causale della scrittura.
        $fatture = DB::table('fattura_scrittura as fs')->join('fatture_passive as f', 'f.id', '=', 'fs.fattura_passiva_id')->leftJoin('fornitori as fo', 'fo.id', '=', 'f.fornitore_id')
            ->whereIn('fs.scrittura_contabile_id', array_values(array_unique(array_column($righe, 'scrittura_id'))))->where('fs.tipo', 'competenza')
            ->get(['fs.scrittura_contabile_id', 'fs.fattura_passiva_id', 'fo.ragione_sociale'])->keyBy('scrittura_contabile_id');
        $descrizioni = DB::table('righe_fattura')->whereIn('fattura_passiva_id', $fatture->pluck('fattura_passiva_id')->unique()->all() ?: [0])->get(['fattura_passiva_id', 'conto_id', 'descrizione'])
            ->groupBy(fn ($r) => $r->fattura_passiva_id . ':' . $r->conto_id);
        $periodi = DB::table('fattura_scrittura as fs')->join('fatture_passive as f', 'f.id', '=', 'fs.fattura_passiva_id')->where('fs.tipo', 'competenza')
            ->whereIn('fs.scrittura_contabile_id', array_values(array_unique(array_column($righe, 'scrittura_id'))))->whereNotNull('f.competenza_dal')->whereNotNull('f.competenza_al')
            ->get(['fs.scrittura_contabile_id', 'f.competenza_dal', 'f.competenza_al'])->keyBy('scrittura_contabile_id');
        foreach ($righe as &$r) {
            if ($fatture->has($r['scrittura_id'])) {
                $f = $fatture[$r['scrittura_id']];
                $d = $descrizioni->get($f->fattura_passiva_id . ':' . $r['conto_id'])?->first()?->descrizione;
                if ($d !== null && trim((string) $d) !== '') {
                    $r['descrizione'] = trim((string) $d) . ($f->ragione_sociale ? ' · ' . $f->ragione_sociale : '');
                }
            }
            if ($periodi->has($r['scrittura_id'])) {
                $r['periodo_dal'] = substr((string) $periodi[$r['scrittura_id']]->competenza_dal, 0, 10);
                $r['periodo_al'] = substr((string) $periodi[$r['scrittura_id']]->competenza_al, 0, 10);
            }
            unset($r['scrittura_id']);
        }
        unset($r);
        usort($righe, fn (array $a, array $b) => [$a['conto_id'], $a['data'], $a['id']] <=> [$b['conto_id'], $b['data'], $b['id']]);

        return $righe;
    }

    /** La parte di una spesa «a giorni» che spetta a chi compra, come frazione: dal giorno dell'atto al 31/12 sull'anno, o sui giorni del periodo di competenza. */
    private static function frazioneAGiorni(array $x, CarbonImmutable $atto, string $inizio, string $fine, string $chiVendeDal): string
    {
        if ($x['periodo_dal'] !== null && $x['periodo_al'] !== null && $x['periodo_dal'] <= $x['periodo_al']) {
            $dal = CarbonImmutable::parse($x['periodo_dal']);
            $al = CarbonImmutable::parse($x['periodo_al'])->addDay();
            // Coda 1100: chi vende entrato dopo l'inizio dell'anno ha nella spesa solo i giorni del periodo da quando è titolare. Con chi vende
            // titolare tutto l'anno il conto è quello di prima.
            $suo = $chiVendeDal > $inizio && $chiVendeDal > $x['periodo_dal'] ? CarbonImmutable::parse($chiVendeDal) : $dal;
            $totale = $suo->lt($al) ? (int) $suo->diffInDays($al) : 0;
            if ($totale === 0) {
                return '0';
            }
            $da = $atto->toDateString() > $x['periodo_dal'] ? $atto : $dal;
            $dopo = $da->lt($al) ? (int) $da->diffInDays($al) : 0;

            return bcdiv((string) $dopo, (string) $totale, 12);
        }
        $da = $atto->toDateString() > $inizio ? $atto->toDateString() : $inizio;
        $suoi = (int) CarbonImmutable::parse($chiVendeDal)->diffInDays(CarbonImmutable::parse($fine)->addDay());

        return bcdiv((string) (int) CarbonImmutable::parse($da)->diffInDays(CarbonImmutable::parse($fine)->addDay()), (string) $suoi, 12);
    }

    /** Un solo arrotondamento, al centesimo (mezzo in su), da una frazione esatta in centesimi. */
    private static function arrotonda(string $centesimi): int
    {
        return (int) bcadd($centesimi, '0.5', 0);
    }

    /** L'esercizio nelle frasi: «2025» per un periodo dentro un anno, altrimenti il nome fra virgolette. */
    private static function nome(Esercizio $e): string
    {
        return $e->data_inizio->format('Y') === $e->data_fine->format('Y') ? $e->data_inizio->format('Y') : '«' . $e->nome . '»';
    }

    /** «dell'Interno 3», «delle unità «Interno 3» e «Box 1»»: il nome dell'unità com'è, senza indovinare l'articolo. */
    private static function delleUnita(array $unita): string
    {
        $nomi = array_values(array_filter($unita));
        if (count($nomi) > 1) {
            return 'delle unità ' . self::elenco(array_map(fn (string $n) => '«' . $n . '»', $nomi));
        }

        return 'dell\'' . ($nomi[0] ?? 'unità');
    }

    private static function elenco(array $voci): string
    {
        $voci = array_values(array_filter($voci));
        if (count($voci) <= 1) {
            return $voci[0] ?? '';
        }
        $ultimo = array_pop($voci);

        return implode(', ', $voci) . ' e ' . $ultimo;
    }
}
