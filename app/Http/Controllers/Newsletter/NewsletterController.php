<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Newsletter;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class NewsletterController extends Controller
{
    /**
     * L'indirizzo sul sito del programma che iscrive alla newsletter: la chiave del servizio di posta sta lì, mai nelle
     * installazioni. La privacy del sito lo nomina fra le richieste del programma.
     */
    public const INDIRIZZO_ISCRIZIONE = 'https://kondomanager.com/api/newsletter.php';

    public function subscribe(Request $request)
    {
        $email = $request->user()->email;

        try {
            $response = Http::timeout(15)->post(self::INDIRIZZO_ISCRIZIONE, [
                'email' => $email,
            ]);

            if ($response->successful()) {
                return back()->with('success', 'Iscrizione attivata con successo! Riceverai i prossimi aggiornamenti tecnici.');
            }
        } catch (\Exception $e) {
            return back()->withErrors(['newsletter' => 'Errore di comunicazione. Riprova più tardi.']);
        }

        return back()->withErrors(['newsletter' => 'Errore di comunicazione. Riprova più tardi.']);
    }
}
