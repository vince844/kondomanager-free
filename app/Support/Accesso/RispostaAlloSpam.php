<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Accesso;

use Closure;
use Illuminate\Http\Request;
use Spatie\Honeypot\SpamResponder\SpamResponder;

/**
 * La risposta a un invio fermato dal campo trappola (Coda 944): si torna al modulo con una frase, non con la pagina bianca del pacchetto, che con Inertia
 * diventa una finestra vuota. Il pacchetto ferma per tre cause (il campo nascosto pieno, i due campi assenti, il momento dell'apertura meno di un secondo
 * fa) e la frase non ne nomina una: dice che cosa fare in tutti i casi. Ricaricare rimette i due campi con un momento nuovo, e un secondo dopo si passa (Fase
 * 1-bis, RB-2). Nessun utente nasce e nessuna posta parte: il controller non è chiamato.
 */
final class RispostaAlloSpam implements SpamResponder
{
    public const FRASE = 'Il modulo non è partito: ricarica la pagina e riprova.';

    public function respond(Request $request, Closure $next)
    {
        return back()->withErrors(['modulo' => self::FRASE]);
    }
}
