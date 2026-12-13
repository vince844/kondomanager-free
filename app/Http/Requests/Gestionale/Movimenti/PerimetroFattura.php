<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Movimenti;

use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Saldo;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Ogni id che una fattura riceve dal browser sta nel condominio dell'indirizzo, e il capitolo di una riga è una voce di spesa.
 *
 * Registrazione e modifica condividono le regole degli id (la voce, l'unità, il conto di addebito, il fondo di riserva, il debito, la tabella
 * millesimale dell'imprevisto) e il controllo sul tipo della voce. Un id di un altro condominio cambierebbe il libro di quel condominio: la
 * scrittura della fattura porta il mastro, la voce e l'unità che la riga indica. Un elenco al posto di un id è un errore sul campo, non il
 * testo della query. I messaggi sono propri perché «non è valido» non dice dove sta l'errore.
 */
final class PerimetroFattura
{
    /** I messaggi delle regole di id, per chiave di regola: si uniscono a quelli della Request. */
    public static function messaggi(): array
    {
        return [
            'righe.*.conto_id.integer' => 'La voce scelta non è valida.',
            'righe.*.conto_id.exists' => 'La voce scelta non appartiene a questo condominio.',
            'righe.*.immobile_id.integer' => 'L\'unità scelta non è valida.',
            'righe.*.immobile_id.exists' => 'L\'unità scelta non appartiene a questo condominio.',
            'conto_corrente_id.integer' => 'Il conto di addebito scelto non è valido.',
            'conto_corrente_id.exists' => 'Il conto di addebito scelto non appartiene a questo condominio.',
            'dati_extra.override_budget.fondo_patrimoniale_id.integer' => 'Il fondo di riserva scelto non è valido.',
            'dati_extra.override_budget.fondo_patrimoniale_id.exists' => 'Il fondo di riserva scelto non appartiene a questo condominio.',
            'saldo_patrimoniale_id.integer' => 'Il debito scelto non è valido.',
            'saldo_patrimoniale_id.exists' => 'Il debito scelto non appartiene a questo condominio.',
            'coperture.*.fonte_id.integer' => 'La fonte scelta per la copertura non è valida.',
            'dati_extra.log_legale_sopravvenienza.tabella_millesimale_id.integer' => 'La tabella millesimale scelta non è valida.',
            'dati_extra.log_legale_sopravvenienza.tabella_millesimale_id.exists' => 'La tabella millesimale scelta non appartiene a questo condominio.',
        ];
    }

    /** @return list<mixed> */
    public static function regolaVoce(int $condominioId): array
    {
        return ['bail', 'nullable', 'integer', Rule::exists('conti', 'id')->whereIn('piano_conto_id', self::pianiDeiConti($condominioId))];
    }

    /** @return list<mixed> */
    public static function regolaUnita(int $condominioId): array
    {
        return ['bail', 'nullable', 'integer', Rule::exists('immobili', 'id')->where('condominio_id', $condominioId)];
    }

    /** Il conto di addebito è un mastro del condominio. @return list<mixed> */
    public static function regolaContoDiAddebito(int $condominioId): array
    {
        return ['bail', 'nullable', 'integer', Rule::exists('conti_contabili', 'id')->where('condominio_id', $condominioId)];
    }

    /**
     * Il fondo di riserva è il mastro di una cassa di tipo fondo del condominio, e un fondo che si può usare: la stessa selezione che il modulo offre
     * (`fondiUtilizzabili`). Coda 693, il rilievo basso della quarta prova della 1.12.0-beta.12: il server accettava ogni fondo del condominio, anche uno
     * vincolato o senza tipo che la finestra non offre; la fattura si registrava con la copertura pianificata, e il giroconto che la conferma poi la rifiutava.
     * La regola è {@see \App\Services\Gestionale\TipoDelFondo::siPuoUsare()}: un fondo generico, o sbloccato dall'assemblea.
     *
     * @return list<mixed>
     */
    public static function regolaFondo(int $condominioId): array
    {
        return ['bail', 'nullable', 'integer', Rule::exists('casse', 'conto_contabile_id')->where('condominio_id', $condominioId)->where('tipo', 'fondo'),
            function (string $campo, mixed $valore, \Closure $rifiuta) use ($condominioId): void {
                $id = self::comeUnId($valore);
                $motivo = $id === null ? null : self::fondoCheNonSiUsa($condominioId, $id);
                if ($motivo !== null) {
                    $rifiuta($motivo);
                }
            }];
    }

    /** La frase del rifiuto se il fondo (il mastro di una cassa di tipo fondo del condominio) non si può usare; null se si può, o se non è un fondo. */
    private static function fondoCheNonSiUsa(int $condominioId, int $contoContabileId): ?string
    {
        $fondo = Cassa::query()->where('condominio_id', $condominioId)->where('tipo', 'fondo')->where('conto_contabile_id', $contoContabileId)->first();
        if ($fondo === null || $fondo->is_utilizzabile_per_imprevisti) {
            return null;
        }

        return sprintf('Il fondo «%s» non si può usare per questa spesa: %s. Scegli un fondo generico, o sbloccalo con la deroga assembleare '
            . 'dalla scheda della cassa, con la motivazione.', $fondo->nome, self::perCheNonSiUsa($fondo->sottotipo_fondo, $fondo->vincolo_descrizione));
    }

    /** Perché un fondo non si può usare, in parole: «è vincolato ai lavori («Tetto»)», «non ha un tipo, e un fondo senza tipo conta come vincolato». */
    public static function perCheNonSiUsa(?string $sottotipo, ?string $vincolo): string
    {
        return match ($sottotipo) {
            'vincolato_lavori' => 'è vincolato ai lavori' . (trim((string) $vincolo) !== '' ? ' («' . trim((string) $vincolo) . '»)' : ''),
            'tfr' => 'è il fondo del TFR',
            'morosita' => 'è il fondo per la morosità',
            default => 'non ha un tipo, e un fondo senza tipo conta come vincolato',
        };
    }

    /** @return list<mixed> */
    public static function regolaDebito(int $condominioId): array
    {
        return ['bail', 'nullable', 'integer', Rule::exists('saldi', 'id')->where('condominio_id', $condominioId),
            // 1.13.0-beta.3: la riga scritta dalla chiusura non è un debito da coprire con una fattura: si toglie annullando l'approvazione.
            function (string $attributo, mixed $valore, \Closure $fallisci): void {
                $frase = Saldo::query()->whereKey($valore)->first()?->fraseDelRiporto();
                if ($frase !== null) {
                    $fallisci($frase);
                }
            }];
    }

    /** @return list<mixed> */
    public static function regolaTabella(int $condominioId, string $obbligataSe): array
    {
        return ['bail', 'nullable', 'integer', $obbligataSe, Rule::exists('tabelle', 'id')->where('condominio_id', $condominioId)];
    }

    /**
     * L'id come lo legge la regola `integer`: «+5» e 5.0 valgono 5 come 5, e il perimetro li controlla come l'id intero. Un valore che la regola rifiuta (una
     * lista, un testo, un decimale scritto 5.5) non è un id: ha già il suo errore sul campo e qui non si legge.
     */
    private static function comeUnId(mixed $valore): ?int
    {
        $id = filter_var($valore, FILTER_VALIDATE_INT);

        return $id === false ? null : $id;
    }

    /** @return \Closure(\Illuminate\Database\Query\Builder): \Illuminate\Database\Query\Builder */
    private static function pianiDeiConti(int $condominioId): \Closure
    {
        return fn ($q) => $q->select('id')->from('piani_conti')->where('condominio_id', $condominioId);
    }

    /**
     * Le righe con un capitolo e un importo non possono stare su una voce di entrata: sull'entrata la fattura crea uno sforo e il piano che lo
     * recupera accredita ai condòmini invece di chiedere. Vale anche per la riga di un'unità: lì la voce è la voce dell'addebito e decide chi paga, e
     * il servizio la terrebbe solo se è di spesa (`FatturaPassivaService::voceDellAddebito`), buttandola in silenzio. Restano fuori le righe a € 0,00
     * (testo del documento) e quelle di sopravvenienza (il capitolo lo scarta il servizio). Una riga negativa conta come una positiva.
     *
     * Il tipo si legge solo per gli id interi (anche scritti «+5», come li accetta la regola), non già in errore e dentro il condominio: una voce di un
     * altro condominio prende il rifiuto del perimetro e non si nomina.
     *
     * @param  mixed  $righe  le righe della richiesta
     * @param  list<int>  $vociGiaNelleRighe  le voci che la fattura in modifica ha già: la frase dice che la riga è già lì
     */
    public static function rifiutaLeEntrate(Validator $validator, mixed $righe, int $condominioId, array $vociGiaNelleRighe = []): void
    {
        if (! is_array($righe)) {
            return;
        }

        $candidate = [];
        foreach ($righe as $idx => $riga) {
            if (! is_array($riga) || (float) ($riga['importo_imponibile'] ?? 0) === 0.0
                || filter_var($riga['is_sopravvenienza'] ?? false, FILTER_VALIDATE_BOOLEAN) || $validator->errors()->has("righe.{$idx}.conto_id")) {
                continue;
            }
            $id = self::comeUnId($riga['conto_id'] ?? null);
            if ($id !== null) {
                $candidate[$idx] = $id;
            }
        }
        if ($candidate === []) {
            return;
        }

        $entrate = Conto::query()
            ->whereIn('id', array_unique($candidate))
            ->whereIn('piano_conto_id', PianoConto::query()->where('condominio_id', $condominioId)->select('id'))
            ->whereNotIn('tipo', Conto::TIPI_DI_SPESA)
            ->pluck('nome', 'id');

        foreach ($candidate as $idx => $contoId) {
            if (! $entrate->has($contoId)) {
                continue;
            }
            $nome = $entrate->get($contoId);
            $validator->errors()->add("righe.{$idx}.conto_id", in_array($contoId, $vociGiaNelleRighe, true)
                ? "Questa riga è sulla voce di entrata «{$nome}»: il capitolo di una fattura è una voce di spesa. Scegli una voce di spesa per salvare la modifica."
                : "«{$nome}» è una voce di entrata: il capitolo di una fattura è una voce di spesa. Scegli un'altra voce.");
        }
    }

    /**
     * Coda 687 (decisione 507): le voci delle righe sono della gestione scelta. La scrittura della fattura va sulla gestione del modulo e la riga sulla voce:
     * con una voce di un'altra gestione la spesa stava a giornale su una gestione e a preventivo su un'altra (la prova B4: la modifica la portava
     * sull'ordinaria e la voce restava della straordinaria). Vale anche per la riga di un'unità: la voce dell'addebito di un'altra gestione il servizio la
     * butterebbe in silenzio, e il passaggio deciderebbe al suo posto chi paga. La voce di un piano dei conti senza gestione è ammessa, come nel servizio.
     * Restano fuori le righe a € 0,00, quelle già in errore e le voci di un altro condominio, che prendono il rifiuto del perimetro.
     *
     * @param  mixed  $righe  le righe della richiesta
     * @param  bool  $saltaFuoriPreventivo  alla registrazione la riga «Fuori preventivo» non ha ancora la sua voce (la crea il servizio, nella gestione scelta)
     */
    public static function rifiutaVociDiUnAltraGestione(Validator $validator, mixed $righe, mixed $gestioneId, int $condominioId, bool $saltaFuoriPreventivo = false): void
    {
        $gestione = self::comeUnId($gestioneId);
        if (! is_array($righe) || $gestione === null || $validator->errors()->has('gestione_id')) {
            return;
        }

        $candidate = [];
        foreach ($righe as $idx => $riga) {
            if (! is_array($riga) || (float) ($riga['importo_imponibile'] ?? 0) === 0.0 || $validator->errors()->has("righe.{$idx}.conto_id")
                || ($saltaFuoriPreventivo && filter_var($riga['is_sopravvenienza'] ?? false, FILTER_VALIDATE_BOOLEAN))) {
                continue;
            }
            $id = self::comeUnId($riga['conto_id'] ?? null);
            if ($id !== null) {
                $candidate[$idx] = $id;
            }
        }
        if ($candidate === []) {
            return;
        }

        $voci = \Illuminate\Support\Facades\DB::table('conti as c')->join('piani_conti as pc', 'pc.id', '=', 'c.piano_conto_id')->leftJoin('gestioni as g', 'g.id', '=', 'pc.gestione_id')
            ->whereIn('c.id', array_unique($candidate))->where('pc.condominio_id', $condominioId)
            ->get(['c.id', 'c.nome', 'pc.gestione_id', 'g.nome as gestione'])->keyBy('id');
        $nomeScelta = \App\Models\Gestione::whereKey($gestione)->value('nome');

        foreach ($candidate as $idx => $contoId) {
            $voce = $voci->get($contoId);
            if ($voce === null || $voce->gestione_id === null || (int) $voce->gestione_id === $gestione) {
                continue;
            }
            $validator->errors()->add("righe.{$idx}.conto_id", "La voce «{$voce->nome}» è della gestione «{$voce->gestione}», e la fattura è su «{$nomeScelta}»: "
                . "scegli una voce di «{$nomeScelta}», oppure la gestione «{$voce->gestione}».");
        }
    }

    /**
     * La gestione della fattura è legata al suo esercizio. La regola `exists` guarda solo il condominio: una gestione del 2026 su una fattura
     * dell'esercizio 2027 passava, e la spesa finiva nei conti di un altro anno. Una gestione senza esercizi (dati vecchi) resta ammessa, come nel
     * menu della pagina, che la mostra per ogni esercizio. La regola e la frase stanno in `VoceDellaGestione::rifiutoPerLaFattura`, la stessa che
     * guarda il servizio (Coda 981); la frase dice «Aggancia al …» quando la strada c'è (Coda 982).
     */
    public static function rifiutaGestioneDiUnAltroEsercizio(Validator $validator, mixed $gestioneId, mixed $esercizioId): void
    {
        $gestione = self::comeUnId($gestioneId);
        $esercizio = self::comeUnId($esercizioId);
        if ($gestione === null || $esercizio === null || $validator->errors()->has('gestione_id') || $validator->errors()->has('esercizio_id')) {
            return;
        }

        if (($rifiuto = \App\Services\Gestionale\VoceDellaGestione::rifiutoPerLaFattura($gestione, $esercizio)) !== null) {
            $validator->errors()->add('gestione_id', $rifiuto);
        }
    }

    /**
     * Il perimetro della fonte di una copertura, che dipende dal tipo della sua riga: un debito del condominio per `rata_0` e `saldo_patrimoniale`,
     * un fondo per `fondo_riserva`, una voce di spesa del condominio per `sopravvenienza` (lo storno scrive costo e voce sul mastro che la fonte
     * indica, e su un'entrata li scriverebbe come un costo).
     *
     * @param  mixed  $coperture  le coperture della richiesta
     */
    public static function controllaLeFonti(Validator $validator, mixed $coperture, int $condominioId): void
    {
        if (! is_array($coperture)) {
            return;
        }

        foreach ($coperture as $i => $copertura) {
            $campo = "coperture.{$i}.fonte_id";
            $fonte = is_array($copertura) ? self::comeUnId($copertura['fonte_id'] ?? null) : null;
            // La copertura «sopravvenienza» la chiede il piano straordinario sulle tabelle della sua voce: senza voce non sa a chi chiederla.
            if ($fonte === null && is_array($copertura) && ($copertura['tipo_copertura'] ?? null) === 'sopravvenienza' && ! $validator->errors()->has($campo)) {
                $validator->errors()->add($campo, 'Scegli la voce di spesa di questa copertura: il piano rate la chiede ai condòmini sulle tabelle della voce, e senza '
                    . 'voce non saprebbe a chi chiederla.');
                continue;
            }
            if ($fonte === null || $validator->errors()->has($campo)) {
                continue;
            }

            switch ($copertura['tipo_copertura'] ?? null) {
                case 'rata_0':
                case 'saldo_patrimoniale':
                    $debito = Saldo::query()->where('condominio_id', $condominioId)->whereKey($fonte)->first();
                    if ($debito === null) {
                        $validator->errors()->add($campo, 'Il debito scelto non appartiene a questo condominio.');
                    } elseif (($frase = $debito->fraseDelRiporto()) !== null) {
                        // 1.13.0-beta.3: la riga del riporto la toglie l'annullo della chiusura, e una fattura che la nomina la lascerebbe orfana.
                        $validator->errors()->add($campo, $frase);
                    }
                    break;
                case 'fondo_riserva':
                    // Il fondo che copre una pregressa è un fondo che si può usare, come nello sforo e nella finestra «Fuori preventivo» (`regolaFondo`).
                    if (! Cassa::query()->where('condominio_id', $condominioId)->where('tipo', 'fondo')->where('conto_contabile_id', $fonte)->exists()) {
                        $validator->errors()->add($campo, 'Il fondo di riserva scelto non appartiene a questo condominio.');
                    } elseif (($motivo = self::fondoCheNonSiUsa($condominioId, $fonte)) !== null) {
                        $validator->errors()->add($campo, $motivo);
                    }
                    break;
                case 'sopravvenienza':
                    $voce = Conto::query()->whereKey($fonte)
                        ->whereIn('piano_conto_id', PianoConto::query()->where('condominio_id', $condominioId)->select('id'))
                        ->first(['id', 'nome', 'tipo']);
                    if ($voce === null) {
                        $validator->errors()->add($campo, 'La voce scelta non appartiene a questo condominio.');
                    } elseif (Conto::segnoDelTipo((string) $voce->tipo) !== 1) {
                        $validator->errors()->add($campo, "«{$voce->nome}» è una voce di entrata: una copertura per sopravvenienza si appoggia a una voce di spesa.");
                    }
                    break;
            }
        }
    }
}
