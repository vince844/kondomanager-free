<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Frontend;

use App\Enums\Permission;
use App\Enums\Role;
use App\Helpers\RedirectHelper;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Impostazioni\ImpostazioniLogoOnlineController;
use App\Settings\GeneralSettings;
use App\Settings\PrintSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use App\Support\PortaleCondomini;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La pagina iniziale (decisioni 963 e 964, forma 7 di `docs/design/pagina_iniziale_bozza_3.html`): la testa del palazzo, i riquadri del portale,
 * la card dell'accesso e quella dello studio.
 *
 * - `can_register`: «Abilita registrazione utenti» di Impostazioni › Generali; cambia i passi della card dell'accesso e i pulsanti.
 * - `studio`: il nome e i recapiti di Impostazioni › Stampe, gli stessi delle stampe; ogni dato vuoto è `null`, e la pagina mostra solo quelli scritti.
 *   Indirizzo, telefono ed email solo con «Mostra i recapiti nella pagina iniziale» acceso (decisione 966, spento di serie); nome, comune, icona e
 *   partita IVA sempre. L'email non viaggia in chiaro: vedi `emailNascosta()`.
 * - `nome_installazione`: il nome di Impostazioni › Generali («KondoManager» di serie), al posto del nome dello studio quando manca.
 * - `area`: per chi è già entrato, dove va (la stessa strada di dopo l'accesso) e se è il gestionale o il portale.
 * - `avviso_studio`: la striscia per chi può scrivere i dati dello studio, quando il nome manca. Chi non è entrato non la vede mai.
 */
class WelcomeController extends Controller
{
    public function __invoke(Request $request, GeneralSettings $settings): Response
    {
        $utente = $request->user();
        $studio = self::studio();

        $registrazione = (bool) $settings->user_frontend_registration;
        $nome = trim((string) $settings->app_name);

        return Inertia::render('Welcome', [
            // Portale spento: niente «Registrati», la registrazione è chiusa.
            'can_register' => $registrazione && PortaleCondomini::acceso(),
            'nome_installazione' => $nome !== '' ? $nome : 'KondoManager',
            'studio' => $studio,
            'area' => $utente ? [
                'url' => RedirectHelper::userHomeRoute(),
                'gestionale' => $utente->hasRole([Role::AMMINISTRATORE->value, Role::COLLABORATORE->value])
                    || $utente->checkPermissionTo(Permission::ACCESS_ADMIN_PANEL->value),
            ] : null,
            'avviso_studio' => $utente !== null && $studio['nome'] === null && self::puoScrivereLoStudio($utente),
        ]);
    }

    /**
     * Lo studio di Impostazioni › Stampe. Durante l'aggiornamento le impostazioni possono non esserci ancora: allora lo studio è vuoto, e la
     * pagina mostra il nome dell'installazione.
     *
     * @return array{nome: ?string, comune: ?string, indirizzo: ?string, telefono: ?string, email_nascosta: ?string, partita_iva: ?string, logo_url: ?string}
     */
    private static function studio(): array
    {
        $vuoto = ['nome' => null, 'comune' => null, 'indirizzo' => null, 'telefono' => null, 'email_nascosta' => null, 'partita_iva' => null, 'logo_url' => null];

        // Le impostazioni si leggono alla prima proprietà (e lì una che manca solleva `MissingSettings`): la lettura sta tutta dentro il `try`.
        try {
            $stampe = app(PrintSettings::class);
            $recapiti = (bool) ($stampe->studio_recapiti_pubblici ?? false);
        } catch (\Throwable) {
            return $vuoto;
        }

        $testo = static fn (?string $valore): ?string => trim((string) $valore) !== '' ? trim((string) $valore) : null;

        // L'icona online (decisione 1341), non il logo delle stampe: quello è fatto per la carta, e in un quadrato da 34 pixel un logo largo diventa
        // minuscolo. Senza l'icona, le iniziali dello studio.
        $logo = ImpostazioniLogoOnlineController::perLePagine()['icona'];

        return [
            'nome' => $testo($stampe->studio_nome),
            'comune' => $testo($stampe->studio_comune),
            'indirizzo' => $recapiti ? $testo($stampe->studio_indirizzo) : null,
            'telefono' => $recapiti ? $testo($stampe->studio_telefono) : null,
            'email_nascosta' => $recapiti ? self::emailNascosta($testo($stampe->studio_email)) : null,
            'partita_iva' => $testo($stampe->studio_partita_iva),
            'logo_url' => $logo,
        ];
    }

    /**
     * L'email dello studio fuori dal sorgente della pagina (decisione 966): Inertia scrive i dati della pagina nell'HTML, e i programmi che raccolgono
     * indirizzi cercano lì le forme `nome@dominio`. Si manda rovesciata e in base64, senza la chiocciola; la pagina la ricompone mentre si disegna
     * (`emailInChiaro()` di `resources/js/lib/paginaIniziale/studio.ts`). Ferma chi legge l'HTML, non chi esegue la pagina come un browser.
     */
    public static function emailNascosta(?string $email): ?string
    {
        if ($email === null || $email === '') {
            return null;
        }

        return base64_encode(implode('', array_reverse(mb_str_split($email))));
    }

    /** Chi può aprire Impostazioni › Stampe, dove i dati dello studio si scrivono. */
    private static function puoScrivereLoStudio(\App\Models\User $utente): bool
    {
        try {
            return Gate::forUser($utente)->allows('manage', app(PrintSettings::class));
        } catch (\Throwable) {
            return false;
        }
    }
}
