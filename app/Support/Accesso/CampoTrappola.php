<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Accesso;

use Spatie\Honeypot\Honeypot;

/**
 * Il campo trappola dei moduli che mandano posta a un indirizzo scritto da chiunque (1.13.0-beta.1, Coda 944, issue 31): la registrazione, «Password
 * dimenticata» e «Rimanda l'email». Un campo che una persona non vede e un programma riempie, e il momento dell'apertura del modulo, cifrato: un invio con
 * il campo pieno, senza i due campi o prima di un secondo si ferma ({@see \Spatie\Honeypot\ProtectAgainstSpam}, sulle rotte di `routes/auth.php`).
 *
 * Con Inertia la pagina non la scrive il server: le passa i nomi dei campi e il momento cifrato, e la pagina li mette nel modulo
 * (`resources/js/lib/accesso/campoTrappola.ts`). L'invito (`invito.register.store`) non ce l'ha: è firmato.
 */
final class CampoTrappola
{
    /** @return array{nome: string, nomeDelMomento: string, momento: string}|null null se il controllo è spento (`HONEYPOT_ENABLED`). */
    public static function perLaPagina(): ?array
    {
        $trappola = app(Honeypot::class);
        if (! $trappola->enabled()) {
            return null;
        }

        return ['nome' => $trappola->nameFieldName(), 'nomeDelMomento' => $trappola->validFromFieldName(), 'momento' => $trappola->encryptedValidFrom()];
    }
}
