<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RendicontoVersione;
use App\Services\Riparto\CompetenzaDelPiano;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * In quale rendiconto conta ogni piano di un'opera (1.13.0-beta.3, Coda 1038, decisione 1299): **uno solo**. L'opera si conguaglia nell'esercizio in cui
 * finisce, con le quote di tutti i suoi piani, anche di quelli dell'anno dopo: il piano a saldo raccoglie proprio quel conguaglio. Ma quando «Approva» ha
 * portato il conguaglio nel nuovo esercizio le sue cifre sono già nei saldi, e un piano nato dopo non può più entrarci: conta nel suo esercizio, accanto
 * alle spese arrivate dopo la fine.
 *
 * Il caso: facciata finita il 30/11/2026, 2026 approvato e € 10.000,00 a credito a testa portati nel 2027; poi un secondo piano da € 5.000,00 e fatture per
 * € 25.000,00. Il conguaglio del 2027 è € 12.500,00 − € 2.500,00 a testa. Prima il piano del 2027 non lo contava nessuno, e ognuno versava € 2.500,00 di troppo.
 *
 * **Il taglio è il riporto scritto**, non lo stato dell'esercizio né la versione approvata dall'assemblea. Fra l'assemblea e «Approva» un piano a saldo
 * chiede proprio quel conguaglio, e il riporto lo toglie dalla cifra che porta («chiesto dopo»): se contasse nel suo anno si chiederebbe due volte. E un
 * anno approvato o bloccato senza un riporto di questo programma (chi aggiorna, chi ha portato le cifre a mano) resta com'è: nessuna sua cifra cambia.
 *
 * Vale un anno dopo l'altro: le spese arrivate nel 2027 si conguagliano nel 2027, e un piano del 2028 fatto fra l'assemblea e «Approva il 2027» chiede quelle.
 *
 * I piani che il riporto ha contato li conserva la chiusura (`righe.piani`, solo quelli con delle rate; niente per un'opera che non ha potuto conguagliare,
 * perché le manca la delibera): da lì non escono più, e non si eliminano né si
 * ricalcolano ({@see chiLoHaPortato()}). «Annulla l'approvazione» li libera tutti.
 */
final class PianiDellOpera
{
    /** @var array<int, ?list<int>> esercizio => i piani che il riporto della sua chiusura ha contato per questa gestione; null, non l'ha portata */
    private array $portati = [];

    /** @var array<int, string> esercizio => da quando un suo rendiconto approvato ha delle spese dell'opera da conguagliare; vuota, mai */
    private array $daConguagliare = [];

    /** @var Collection<int, Esercizio>|null gli esercizi della gestione, in ordine di data */
    private ?Collection $esercizi = null;

    public function __construct(private readonly CompetenzaDelPiano $competenza, private readonly int $gestioneId) {}

    /**
     * I piani che il rendiconto di `$esercizio` conta per l'opera.
     *
     * @param  Collection<int, PianoRate>  $piani  tutti i piani del riparto della gestione
     * @param  Esercizio|null  $dellaFine  l'esercizio in cui l'opera finisce, se la gestione gli è legata; null, lì non la conta nessuno
     * @return Collection<int, PianoRate>
     */
    public function delRendiconto(Collection $piani, ?Esercizio $dellaFine, Esercizio $esercizio): Collection
    {
        return $piani->filter(fn (PianoRate $p) => $this->esercizioDelConto($p, $dellaFine) === (int) $esercizio->id)->values();
    }

    /**
     * L'esercizio nel cui rendiconto conta il piano. Si parte da quello della fine e si va verso il suo: il piano si ferma in quello della fine se non è
     * ancora stato portato, o dove «Approva» lo ha contato. In mezzo si ferma anche dove è la rata a saldo: il rendiconto
     * approvato dall'assemblea aveva delle spese arrivate dopo la fine, e il piano è nato dopo, prima di «Approva». Un piano nato prima, o per altro, conta nel
     * suo esercizio.
     */
    private function esercizioDelConto(PianoRate $piano, ?Esercizio $fine): int
    {
        $suo = $this->competenza->esercizioDelPiano($piano);
        if ($fine === null) {
            return (int) ($suo?->id ?? 0);
        }
        $giorno = fn (Esercizio $e) => substr((string) $e->data_inizio, 0, 10);
        if ($suo === null || $giorno($suo) <= $giorno($fine)) {
            return (int) $fine->id;
        }
        foreach ($this->esercizi() as $e) {
            if ($giorno($e) < $giorno($fine) || $giorno($e) >= $giorno($suo)) {
                continue;
            }
            $portati = $this->portati($e);
            if ($portati === null ? (int) $e->id === (int) $fine->id || $this->eASaldo($piano, $e) : in_array((int) $piano->id, $portati, true)) {
                return (int) $e->id;
            }
        }

        return (int) $suo->id;
    }

    /** @return Collection<int, Esercizio> */
    private function esercizi(): Collection
    {
        return $this->esercizi ??= Esercizio::query()->join('esercizio_gestione as eg', 'eg.esercizio_id', '=', 'esercizi.id')->where('eg.gestione_id', $this->gestioneId)
            ->orderBy('esercizi.data_inizio')->orderBy('esercizi.id')->get(['esercizi.*'])->unique('id')->values();
    }

    /**
     * Il piano è nato quando un rendiconto approvato di quell'esercizio aveva già delle spese dell'opera da conguagliare. Vale anche se poi è stato sostituito o
     * annullato: una versione nuova non sposta una rata a saldo già chiesta.
     */
    private function eASaldo(PianoRate $piano, Esercizio $esercizio): bool
    {
        $dal = $this->daConguagliare[(int) $esercizio->id] ??= $this->daQuandoEDaConguagliare($esercizio);

        return $dal !== '' && $piano->created_at !== null && $piano->created_at->format('Y-m-d H:i:s') >= $dal;
    }

    /** Quando è stata approvata la prima versione di quell'esercizio con delle spese dell'opera; vuota, nessuna. */
    private function daQuandoEDaConguagliare(Esercizio $esercizio): string
    {
        foreach (RendicontoVersione::query()->where('esercizio_id', $esercizio->id)->whereNotNull('approvata_il')->orderBy('approvata_il')->orderBy('id')->cursor() as $v) {
            $c = $v->cifre['conguaglio'] ?? [];
            $sua = fn (array $r) => (int) ($r['gestione_id'] ?? 0) === $this->gestioneId;
            if (array_filter($c['righe'] ?? [], fn (array $r) => $sua($r) && ((int) ($r['a'] ?? 0) !== 0 || (int) ($r['conguaglio'] ?? 0) !== 0)) !== []
                || array_filter($c['gestioni'] ?? [], fn (array $g) => $sua($g) && ($g['non_calcolabile'] ?? null) !== null) !== []) {
                return $v->approvata_il->format('Y-m-d H:i:s');
            }
        }

        return '';
    }

    /** @return ?list<int> */
    private function portati(Esercizio $fine): ?array
    {
        $id = (int) $fine->id;
        if (! array_key_exists($id, $this->portati)) {
            $piani = ChiusuraEsercizio::dellEsercizio($id)?->righe['piani'][$this->gestioneId] ?? null;
            $this->portati[$id] = $piani === null ? null : array_map('intval', (array) $piani);
        }

        return $this->portati[$id];
    }

    /**
     * L'approvazione che ha già portato il conguaglio contando questo piano, se c'è: eliminarlo o ricalcolarlo cambierebbe ciò che ha chiesto, e la differenza
     * non la chiederebbe più nessuno. Il piano è di un esercizio dopo quello approvato, quindi il suo anno è in corso e da solo non lo ferma.
     */
    public static function chiLoHaPortato(PianoRate $piano): ?ChiusuraEsercizio
    {
        if ($piano->condominio_id === null || $piano->gestione_id === null) {
            return null;
        }

        return ChiusuraEsercizio::query()->valide()->where('condominio_id', $piano->condominio_id)->whereNotNull('righe')->orderBy('id')->get()
            ->first(fn (ChiusuraEsercizio $c) => in_array((int) $piano->id, array_map('intval', (array) ($c->righe['piani'][(int) $piano->gestione_id] ?? [])), true));
    }

    /**
     * I piani conservati nelle cifre di una versione, per gestione; null per una versione fermata prima che li conservasse.
     *
     * @param  list<array{gestione_id: int, piani: list<int>}>|null  $piani
     * @return array<int, list<int>>|null
     */
    public static function perGestione(?array $piani): ?array
    {
        return $piani === null ? null : array_map(fn (array $p) => array_map('intval', $p), array_column($piani, 'piani', 'gestione_id'));
    }
}
