<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Traits;

use Illuminate\Http\RedirectResponse;

/**
 * Il messaggio dopo un'azione in blocco (decisioni 941 e 946), come quello delle segnalazioni: verde se tutto è fatto (o lo
 * era già), giallo se qualcosa resta, rosso se niente. Le frasi le dà chi chiama, con le chiavi del suo elenco.
 *
 * Richiede `HandleFlashMessages`.
 */
trait RispondeInBlocco
{
    /**
     * @param  array{fatti: int, gia: int, esclusi: int, rifiutati: int}  $esito
     * @param  list<string>  $frasi  ciò che si è fatto, detto quando qualcosa si è fatto
     * @param  string  $chiavi  il gruppo delle chiavi dell'elenco, per esempio `comunicazioni.in_blocco`: servono `nessuna` e
     *                          `rifiutate`, e `escluse` se l'azione ne ha
     * @param  list<string>  $altre  ciò che resta non fatto per una ragione che dice la sua frase, contato a parte da chi chiama (nell'agenda, il compito
     *                               il cui rinvio è già stato tolto da un'altra pagina): detto anche quando niente si è fatto, e il messaggio non è verde
     */
    protected function rispostaInBlocco(array $esito, array $frasi, string $chiavi, array $altre = []): RedirectResponse
    {
        $fatti = $esito['fatti'] + $esito['gia'];
        $restano = $esito['esclusi'] + $esito['rifiutati'] + count($altre);

        if ($fatti === 0) {
            $frasi = [__("{$chiavi}.nessuna")];
        }
        $frasi = [...$frasi, ...$altre];
        if ($esito['esclusi'] > 0) {
            $frasi[] = trans_choice("{$chiavi}.escluse", $esito['esclusi'], ['count' => $esito['esclusi']]);
        }
        if ($esito['rifiutati'] > 0) {
            $frasi[] = trans_choice("{$chiavi}.rifiutate", $esito['rifiutati'], ['count' => $esito['rifiutati']]);
        }
        $testo = implode(' ', array_values(array_filter($frasi, fn ($f) => $f !== '')));

        return back()->with(match (true) {
            $fatti === 0 => $this->flashError($testo),
            $restano > 0 => $this->flashWarning($testo),
            default => $this->flashSuccess($testo),
        });
    }
}
