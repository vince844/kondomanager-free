<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Impostazioni;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AggiornaLogoOnlineRequest;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\PDF\ImmagineDiStampa;
use App\Settings\GeneralSettings;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Il logo online (decisione 1341, Coda 1072), nella card «Il logo online» di Impostazioni › Generali: si salva da solo, appena si sceglie il file o si
 * tocca «Togli», senza il «Salva» del resto della pagina.
 *
 * - Il «Logo», di qualsiasi forma, va sopra le pagine di accesso; l'«Icona», quadrata, nel menu e nella testa della pagina iniziale. Sono separati dal
 *   logo delle stampe: cambiarne uno non tocca gli altri.
 * - L'immagine si riscrive in PNG, con il lato lungo al massimo 800 pixel il logo e 256 l'icona: bastano anche sugli schermi più fitti, e l'icona, che
 *   sta in ogni pagina, pesa poco.
 * - Il file nuovo si salva prima di cancellare il vecchio, e il vecchio si cancella solo dopo che l'impostazione è salvata, come nelle stampe.
 * - «Togli» svuota l'impostazione e cancella il file: torna il «Km» di KondoManager.
 * - Il nome del file lo decide il programma (40 lettere e cifre a caso, `.png`) nella cartella della sua immagine: un percorso scritto in altro modo
 *   nelle impostazioni non si mostra e non si cancella ({@see self::percorsoNellaCartella()}).
 */
class ImpostazioniLogoOnlineController extends Controller
{
    use HandleFlashMessages;

    /** Campo del caricamento => [proprietà delle impostazioni, cartella sul disco dei file pubblici, lato lungo massimo in pixel]. */
    public const IMMAGINI = [
        'logo_online' => ['logo_online_path', 'settings/logo-online', 800],
        'icona_online' => ['icona_online_path', 'settings/icona-online', 256],
    ];

    public function store(AggiornaLogoOnlineRequest $request, GeneralSettings $settings): RedirectResponse
    {
        Gate::authorize('manage', $settings);

        // Le immagini si riscrivono prima di toccare niente: una che non si apre è un errore del suo campo, e le impostazioni restano com'erano.
        $riscritte = [];
        foreach (self::IMMAGINI as $campo => [, , $lato]) {
            if ($request->hasFile($campo)) {
                try {
                    $riscritte[$campo] = ImmagineDiStampa::riscritta((string) $request->file($campo)->getRealPath(), $lato);
                } catch (\RuntimeException) {
                    throw ValidationException::withMessages([$campo => 'L\'immagine non si apre: caricala di nuovo come PNG o JPG.']);
                }
            }
        }

        $togli = $request->validated('togli');
        if ($riscritte === [] && $togli === null) {
            return back();
        }

        $archivio = app(ArchivioDocumenti::class);
        $salvati = [];
        $daCancellare = [];

        try {
            foreach (self::IMMAGINI as $campo => [$proprieta, $cartella]) {
                if (isset($riscritte[$campo])) {
                    $salvati[] = $nuovo = $archivio->salvaPubblicoContenuto($riscritte[$campo], $cartella, 'png');
                    $daCancellare[] = self::percorsoNellaCartella($settings->{$proprieta}, $cartella);
                    $settings->{$proprieta} = $nuovo;
                } elseif ($togli === $campo && $settings->{$proprieta}) {
                    $daCancellare[] = self::percorsoNellaCartella($settings->{$proprieta}, $cartella);
                    $settings->{$proprieta} = null;
                }
            }

            $settings->save();
        } catch (\Exception $e) {
            // Il file nuovo già scritto non serve più: le impostazioni puntano ancora a quello di prima.
            foreach ($salvati as $percorso) {
                try {
                    $archivio->eliminaPubblico($percorso);
                } catch (\Throwable) {
                }
            }
            Log::error('Logo online non salvato: '.$e->getMessage());

            return back()->with($this->flashError(__('impostazioni.error_save_general_settings')));
        }

        foreach (array_filter($daCancellare) as $percorso) {
            try {
                $archivio->eliminaPubblico($percorso);
            } catch (\Throwable $e) {
                // Un file vecchio che non si cancella resta sul disco: l'impostazione è già salvata e punta al nuovo.
                Log::warning('Logo online di prima non cancellato.', ['percorso' => $percorso, 'errore' => $e->getMessage()]);
            }
        }

        return back()->with($this->flashSuccess($togli !== null && $riscritte === []
            ? (($togli === 'logo_online' ? 'Logo tolto' : 'Icona tolta').': torna quello di KondoManager.')
            : (isset($riscritte['icona_online']) ? 'Icona salvata.' : 'Logo salvato.')));
    }

    /**
     * Il logo e l'icona online per le pagine: l'indirizzo di ciascuno, o null. Durante l'aggiornamento le impostazioni possono non esserci ancora, e il
     * disco può non rispondere: allora null, e le pagine mostrano il «Km».
     *
     * @return array{logo: ?string, icona: ?string}
     */
    public static function perLePagine(): array
    {
        try {
            $settings = app(GeneralSettings::class);
            $archivio = app(ArchivioDocumenti::class);
            $url = static function (?string $percorso, string $campo) use ($archivio): ?string {
                $percorso = self::percorsoNellaCartella($percorso, self::IMMAGINI[$campo][1]);
                if ($percorso === null) {
                    return null;
                }
                try {
                    return $archivio->urlPubblico($percorso);
                } catch (\Throwable) {
                    return null;
                }
            };

            return ['logo' => $url($settings->logo_online_path, 'logo_online'), 'icona' => $url($settings->icona_online_path, 'icona_online')];
        } catch (\Throwable) {
            return ['logo' => null, 'icona' => null];
        }
    }

    /**
     * Il percorso, se è uno di quelli che scrive questo controller: la cartella della sua immagine, 40 lettere e cifre, `.png`. Altrimenti null, e il
     * file non si mostra né si cancella: un percorso che esce dalla cartella (`..`, un'altra cartella, un nome scelto da fuori) non passa mai di qui.
     */
    public static function percorsoNellaCartella(?string $percorso, string $cartella): ?string
    {
        $percorso = trim((string) $percorso);

        return preg_match('#^'.preg_quote(trim($cartella, '/'), '#').'/[A-Za-z0-9]{40}\.png\z#', $percorso) === 1 ? $percorso : null;
    }
}
