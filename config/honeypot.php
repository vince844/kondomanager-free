<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/*
 * Il campo trappola (Coda 944): solo le chiavi che cambiano rispetto al pacchetto, il resto viene dalla sua configurazione.
 * - I due campi sono obbligatori: senza, un programma che li toglie dal modulo passerebbe. Vale solo sulle rotte con il controllo (`routes/auth.php`).
 * - Un invio fermato torna al modulo con una frase ({@see \App\Support\Accesso\RispostaAlloSpam}), non con una pagina bianca.
 */
return [
    'honeypot_fields_required_for_all_forms' => true,
    'respond_to_spam_with' => \App\Support\Accesso\RispostaAlloSpam::class,
];
