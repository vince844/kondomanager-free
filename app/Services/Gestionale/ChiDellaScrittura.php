<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\TipoMovimentoContabile;
use App\Models\Anagrafica;
use App\Models\Gestionale\ScritturaContabile;
use Illuminate\Support\Collection;

/**
 * Chi ha pagato, o a chi va il movimento: la riga piccola sotto la causale del libro giornale (Coda 859, decisione 856), solo sui movimenti di
 * una persona. Le emissioni, i pagamenti ai fornitori e i giroconti non ne hanno.
 *
 * - La persona è quella delle righe, nell'ordine in cui sono scritte; con due si leggono tutte e due, con tre o più «Mario Rossi e altri 2».
 * - «Versato da»: il `riferimento` delle righe che chiudono il debito; per una rettifica si legge dalla scrittura annullata, come nel registro di
 *   contabilità. «Anna Rossi per conto di Mario Rossi», con il confronto per **id**: due persone con lo stesso nome restano due.
 * - Il versamento del defunto «per il debito degli eredi» è l'eccezione: lì il `riferimento` dice di chi è il debito coperto, e chi ha pagato lo
 *   dice la riga di cassa ({@see versamentoAgliEredi()}).
 *
 * ⚠️ È una seconda lettura della controparte di {@see RegistroContabilitaService} (lì è SQL su una riga di cassa, qui lavora sulle righe di una
 * scrittura): un test li confronta, per non farle dire due cose diverse.
 */
final class ChiDellaScrittura
{
    /** Le relazioni da caricare prima di chiamare {@see di()}. */
    public const RELAZIONI = ['righe.anagrafica', 'righe.riferimento', 'padre.righe.anagrafica', 'padre.righe.riferimento'];

    /** Il testo che `VersamentoDegliEredi::registraAgliEredi` scrive sulle righe dell'incasso divise fra gli eredi. */
    public const NOTA_AGLI_EREDI = ', per il debito ereditato di ';

    /** I movimenti di una persona. Con questi, i loro storni e la rettifica che ha per padre uno di loro. */
    private const DI_UNA_PERSONA = [
        TipoMovimentoContabile::INCASSO_RATA,
        TipoMovimentoContabile::STORNO_CREDITO,
        TipoMovimentoContabile::RIMBORSO_CONDOMINO,
        TipoMovimentoContabile::STRALCIO_CREDITO,
        TipoMovimentoContabile::INCASSO_DIVERSO,
        TipoMovimentoContabile::STORNO_INCASSO_DIVERSO,
    ];

    /** @return list<string> i valori dei tipi di movimento di una persona (senza la rettifica, che si decide dal padre). */
    public static function tipi(): array
    {
        return array_map(fn (TipoMovimentoContabile $t) => $t->value, self::DI_UNA_PERSONA);
    }

    public static function di(ScritturaContabile $scrittura): ?string
    {
        $rettifica = $scrittura->tipo_movimento === TipoMovimentoContabile::RETTIFICA;

        if ($rettifica) {
            if (! $scrittura->padre || ! in_array($scrittura->padre->tipo_movimento, self::DI_UNA_PERSONA, true)) {
                return null;
            }
        } elseif (! in_array($scrittura->tipo_movimento, self::DI_UNA_PERSONA, true)) {
            return null;
        }

        $righe = $scrittura->righe->sortBy('id');
        // Lo storno non porta le note dell'incasso: per una rettifica si guarda la scrittura annullata.
        if (($agliEredi = self::versamentoAgliEredi($rettifica ? $scrittura->padre->righe->sortBy('id') : $righe)) !== null) {
            return $agliEredi['versato_da'] === null ? $agliEredi['per_conto_di'] : $agliEredi['versato_da'].' per conto di '.$agliEredi['per_conto_di'];
        }

        $versatoDa = self::versatoDa($righe)
            ?? ($rettifica ? self::versatoDa($scrittura->padre->righe->sortBy('id')) : null);

        $persone = $righe->map(fn ($r) => $r->anagrafica)->filter()->unique('id')->values();

        if ($versatoDa === null) {
            return $persone->isEmpty() ? null : self::elenco($persone);
        }

        // La riga intestata a chi ha versato è la sua parte in più: non è una seconda posizione.
        $perContoDi = $persone->reject(fn (Anagrafica $a) => (int) $a->id === (int) $versatoDa->id)->values();

        return $perContoDi->isEmpty() ? $versatoDa->nome : $versatoDa->nome.' per conto di '.self::elenco($perContoDi);
    }

    /**
     * Il versamento del defunto «per il debito degli eredi» (decisione 529), con le righe divise fra loro: il legame sulle righe è l'erede di cui si
     * copre il debito, non chi ha messo il denaro, e il «Versato da» di una persona che non è erede si perde nella divisione. Chi ha pagato è scritto
     * nella riga di cassa («Versamento rate X per conto di Y», o «Versamento rate Y» dal conto del defunto): si legge da lì. `null` per ogni altro
     * movimento, e quando la riga di cassa non lo dice: allora vale la lettura di sempre.
     *
     * @param  Collection<int, \App\Models\Gestionale\RigaScrittura>  $righe  le righe dell'incasso, in ordine di id, con l'anagrafica caricata
     * @return array{versato_da: ?string, versato_da_id: ?int, per_conto_di: string}|null `versato_da` null se ha pagato la posizione; l'id solo se
     *         chi ha versato ha anche la riga della sua parte in più
     */
    public static function versamentoAgliEredi(Collection $righe): ?array
    {
        $divisa = $righe->first(fn ($r) => str_contains((string) $r->note, self::NOTA_AGLI_EREDI));
        $cassa = $righe->first(fn ($r) => $r->cassa_id !== null && str_starts_with((string) $r->note, 'Versamento rate '));
        if ($divisa?->anagrafica === null || $cassa === null) {
            return null;
        }
        $versatoDa = preg_match('/^Versamento rate (.+?) per conto di /u', (string) $cassa->note, $m) === 1 ? $m[1] : null;
        $parteInPiu = $versatoDa === null ? null
            : $righe->first(fn ($r) => str_starts_with((string) $r->note, 'Anticipo / Eccedenza, dal versamento per conto di '));

        return ['versato_da' => $versatoDa, 'versato_da_id' => $parteInPiu?->anagrafica_id === null ? null : (int) $parteInPiu->anagrafica_id,
            'per_conto_di' => $divisa->anagrafica->nome];
    }

    /** Chi ha versato, dal `riferimento` della prima riga che ne ha uno. */
    private static function versatoDa(Collection $righe): ?Anagrafica
    {
        return $righe->first(fn ($r) => $r->riferimento_type === Anagrafica::class && $r->riferimento !== null)?->riferimento;
    }

    /** @param Collection<int, Anagrafica> $persone */
    private static function elenco(Collection $persone): string
    {
        return match (true) {
            $persone->count() === 1 => $persone[0]->nome,
            $persone->count() === 2 => $persone[0]->nome.' e '.$persone[1]->nome,
            default => $persone[0]->nome.' e altri '.($persone->count() - 1),
        };
    }
}
