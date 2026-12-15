<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Subentro;

use App\Helpers\MoneyHelper;
use App\Models\Esercizio;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use Carbon\CarbonImmutable;

/**
 * La successione registrata dopo l'approvazione dell'anno della morte (1.13.0-beta.2; decisioni 1143 e 1146).
 *
 * Il caso: Rossi muore il 10/09/2026, il 2026 è approvato, la successione si registra il 15/03/2027. Si registra con le scelte di sempre; gli eredi entrano
 * nei conti dal primo giorno del primo esercizio non approvato dopo il decesso, in corso o terminato (`TitolaritaNellAnnoChiuso::decorrenzaNeiConti`,
 * decisione 1407: con il 2027 terminato in mezzo entrano dal 01/01/2027, e il riquadro prende solo il 2026), e il giorno del decesso resta in
 * `subentri.data_atto`, dove lo leggono gli interessi del defunto, il debito ereditato e il piano del defunto. L'anno chiuso non cambia.
 *
 * Le spese di quell'anno dopo il decesso sono la cifra che il conguaglio della stessa successione registrata in tempo darebbe agli eredi, per gli esercizi
 * che finiscono prima dell'in corso: il riquadro «Le spese del 2026 dopo il decesso» la dice, con due scelte. «Restano a Rossi» (la proposta) non scrive
 * niente: nel rendiconto approvato sono sue, e se non le ha pagate vanno agli eredi con l'arretrato. «Passano agli eredi nel 2027» scrive un conguaglio
 * nei saldi dell'in corso, con l'esercizio chiuso come origine: − € 412,50 a Rossi, + € 206,25 ad Anna e a Marco. Con l'arretrato agli eredi le due
 * strade danno a ciascuno la stessa cifra: l'arretrato conta anche queste coppie (`AnteprimaPassaggio::arretrato`).
 */
final class SuccessioneTardiva
{
    /** Le spese dopo il decesso restano al defunto: non si scrive niente (la proposta). */
    public const RESTANO = 'restano';

    /** Le spese dopo il decesso passano agli eredi con un conguaglio nei saldi dell'esercizio in corso. */
    public const AGLI_EREDI = 'agli_eredi';

    public const SCELTE = [self::RESTANO, self::AGLI_EREDI];

    /**
     * Il riquadro, con le coppie del conguaglio al giorno del decesso che stanno negli esercizi finiti prima della decorrenza nei conti; null se non ce ne sono
     * o se sommano zero.
     *
     * @param list<array<string, mixed>> $coppie le coppie del conguaglio calcolato al giorno del decesso, per erede (`anagrafica_entrante_id`, `entrante_nome`)
     * @param array<int, string> $eredi id dell'erede => nome, nell'ordine del modulo
     * @param list<string> $unita i nomi delle unità del passaggio
     * @return array<string, mixed>|null
     */
    public static function riquadro(int $condominioId, array $coppie, array $eredi, string $defunto, array $unita, CarbonImmutable $decesso, CarbonImmutable $decorrenza, ?string $scelta): ?array
    {
        $esercizi = Esercizio::query()->whereIn('id', array_values(array_unique(array_filter(array_map(fn (array $c) => $c['esercizio_id'] ?? null, $coppie)))) ?: [0])->get()->keyBy('id');
        $prima = $decorrenza->toDateString();
        $coppie = array_values(array_filter($coppie, function (array $c) use ($esercizi, $prima): bool {
            $e = $esercizi->get((int) ($c['esercizio_id'] ?? 0));

            return $e !== null && $e->data_fine->toDateString() < $prima && (int) $c['importo'] !== 0;
        }));
        $perErede = array_fill_keys(array_keys($eredi), 0);
        foreach ($coppie as $c) {
            $perErede[(int) $c['anagrafica_entrante_id']] = ($perErede[(int) $c['anagrafica_entrante_id']] ?? 0) + (int) $c['importo'];
        }
        $totale = (int) array_sum($perErede);
        if ($coppie === [] || $totale === 0) {
            return null;
        }
        $chiusi = $esercizi->only(array_values(array_unique(array_map(fn (array $c) => (int) $c['esercizio_id'], $coppie))))->sortBy(fn (Esercizio $e) => $e->data_inizio->toDateString())->values();
        $inCorso = Esercizio::apertoPiuRecente($condominioId);
        $scelta = in_array($scelta, self::SCELTE, true) ? $scelta : self::RESTANO;
        $al = $decorrenza->subDay();
        $uno = $chiusi->count() === 1 ? $chiusi->first() : null;
        $delChiuso = $uno !== null ? self::detto($uno, 'del') : 'degli esercizi chiusi';
        $ilChiuso = $uno !== null ? self::detto($uno, 'il') : 'gli esercizi chiusi';
        $nelInCorso = $inCorso !== null ? self::detto($inCorso, 'nel') : 'nell\'esercizio in corso';
        $deiSaldi = $inCorso !== null ? 'nei saldi ' . self::detto($inCorso, 'del') : 'nei saldi dell\'esercizio in corso';
        $cifra = fn (int $c): string => MoneyHelper::format(abs($c));
        $segno = fn (int $c): string => $c < 0 ? '−' : '+';
        $diEredi = collect($perErede)->filter(fn (int $c) => $c !== 0);
        $agliEredi = $diEredi->unique()->count() === 1
            ? sprintf('%s %s %s', $segno($diEredi->first()), $cifra($diEredi->first()), self::elenco($diEredi->keys()->map(fn (int $id) => FrasiObbligati::a($eredi[$id] ?? '?'))->all()))
            : self::elenco($diEredi->map(fn (int $c, int $id) => sprintf('%s %s %s', $segno($c), $cifra($c), FrasiObbligati::a($eredi[$id] ?? '?')))->values()->all());
        $conguaglio = sprintf('%s %s %s, %s', $segno(-$totale), $cifra($totale), FrasiObbligati::a($defunto), $agliEredi);
        $diChi = $uno !== null && $uno->stato === Esercizio::APPROVATO
            ? sprintf('Nel rendiconto approvato sono di %s.', $defunto)
            : sprintf('%s sono di %s.', ucfirst($uno !== null ? self::detto($uno, 'nel') . ', ' . Esercizio::statoInParole($uno->stato) . ',' : 'Negli esercizi chiusi'), $defunto);
        $titolo = 'Le spese ' . $delChiuso . ' dopo il decesso';

        return [
            'scelta' => $scelta,
            'titolo' => $titolo,
            'importo' => $totale,
            'importo_formattato' => MoneyHelper::format($totale),
            'dal' => $decesso->toDateString(),
            'al' => $al->toDateString(),
            'esercizi' => $chiusi->map(fn (Esercizio $e) => ['id' => (int) $e->id, 'nome' => (string) $e->nome, 'stato' => (string) $e->stato])->all(),
            'esercizio_in_corso' => $inCorso?->nome,
            'per_erede' => $diEredi->map(fn (int $c, int $id) => ['anagrafica_id' => $id, 'nome' => $eredi[$id] ?? '?', 'importo' => $c, 'importo_formattato' => MoneyHelper::format($c)])->values()->all(),
            'frase' => sprintf('%s %s, dal %s al %s. %s', MoneyHelper::format($totale), self::delleUnita($unita), $decesso->format('d/m/Y'), $al->format('d/m/Y'), $diChi),
            'etichetta_restano' => 'Restano ' . FrasiObbligati::a($defunto),
            'frase_restano' => sprintf('%s non cambia. Se non le ha pagate, vanno agli eredi con l\'arretrato, come scegli sotto.', ucfirst($ilChiuso)),
            'etichetta_agli_eredi' => 'Passano agli eredi ' . $nelInCorso,
            // Senza in corso (un terminato dopo il decesso e nessun esercizio aperto, decisione 1407) il conguaglio non ha dove andare: la scelta è spenta,
            // e la frase dice che cosa fare (scettico della Coda 1098; la registrazione la rifiuterebbe).
            'agli_eredi_possibile' => $inCorso !== null,
            'frase_agli_eredi' => $inCorso !== null
                ? sprintf('Un conguaglio %s: %s.', $deiSaldi, $conguaglio)
                : 'Si scrive nei saldi dell\'esercizio in corso, che non c\'è: prima apri il nuovo esercizio.',
            'frase_cosa_cambia' => $scelta === self::RESTANO
                ? sprintf('%s, %s, restano %s: %s non cambia.', $titolo, MoneyHelper::format($totale), FrasiObbligati::a($defunto), $ilChiuso)
                : sprintf('%s, %s, passano agli eredi con un conguaglio %s: %s.', $titolo, MoneyHelper::format($totale), $deiSaldi, $conguaglio),
            'coppie' => array_map(fn (array $c) => ['gestione_id' => (int) $c['gestione_id'], 'gestione' => $c['gestione'] ?? null, 'immobile_id' => (int) $c['immobile_id'],
                'esercizio_id' => (int) $c['esercizio_id'], 'anagrafica_entrante_id' => (int) $c['anagrafica_entrante_id'], 'importo' => (int) $c['importo']], $coppie),
        ];
    }

    /**
     * La frase dell'anteprima e dello storico per la successione con il decesso in un esercizio che non cambia più, dalla bozza approvata: «Il decesso del
     * 10/09/2026 è nel 2026, già approvato: nei conti Anna e Marco entrano dal 01/01/2027. Il giorno del decesso resta scritto e lo leggono interessi, debito
     * ereditato e piano del defunto.»
     */
    public static function fraseDelDecesso(?Esercizio $chiuso, \DateTimeInterface $decesso, \DateTimeInterface $decorrenza, ?string $eredi): string
    {
        return sprintf('Il decesso del %s è %s: nei conti %s dal %s. Il giorno del decesso resta scritto e lo leggono interessi, debito ereditato e piano del defunto.',
            $decesso->format('d/m/Y'), $chiuso !== null ? self::detto($chiuso, 'nel') . ', già ' . Esercizio::statoInParole($chiuso->stato) : 'in un esercizio che non cambia più',
            $eredi !== null && $eredi !== '' ? $eredi . ' ' . (str_contains($eredi, ' e ') || str_contains($eredi, ', ') ? 'entrano' : 'entra') : 'gli eredi entrano',
            $decorrenza->format('d/m/Y'));
    }

    /** L'esercizio nelle frasi: «del 2026», «nel 2026» per un periodo dentro un anno; per gli altri il nome con l'articolo («dell'«Esercizio 2025/2026»»). */
    public static function detto(Esercizio $e, string $come): string
    {
        return $e->data_inizio->format('Y') === $e->data_fine->format('Y') ? $come . ' ' . $e->data_inizio->format('Y') : AperturaDellEsercizio::nominato((string) $e->nome, $come);
    }

    /** «dell'unità «Interno 4»», «delle unità «Interno 4» e «Box 12»»: la bozza dice «dell'Interno 4», e l'articolo davanti a un nome qualsiasi non si indovina. */
    private static function delleUnita(array $unita): string
    {
        $nomi = array_map(fn (string $n) => '«' . $n . '»', array_values(array_filter($unita)));

        return count($nomi) > 1 ? 'delle unità ' . self::elenco($nomi) : 'dell\'unità ' . ($nomi[0] ?? '');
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
