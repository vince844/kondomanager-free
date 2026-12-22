<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Settings;

use App\Actions\TwoFactorAuth\DisableTwoFactorAuthentication;
use App\Actions\TwoFactorAuth\GenerateNewRecoveryCodes;
use App\Actions\TwoFactorAuth\GenerateQrCodeAndSecretKey;
use App\Actions\TwoFactorAuth\VerifyTwoFactorCode;
use App\Http\Controllers\Controller;
use App\Http\Middleware\DueFattoriPerIlPannello;
use App\Models\User;
use App\Services\Notifiche\AvvisiDiSicurezza;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class TwoFactorAuthController extends Controller
{
    /**
     * Show the two factor auth settings page
     * route[GET] => 'settings/two-factor'
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Inertia\Response
     */
    public function show(Request $request)
    {
        $user = $request->user();
        $confirmed = !is_null($user->two_factor_confirmed_at);

        // If 2fa is not confirmed, we want to clear out secret and recovery codes
        // This happens when a user enables 2fa and does not finish confirmation
        if (!$confirmed) {
            app(DisableTwoFactorAuthentication::class)($user);
        }

        // Con la verifica obbligatoria per il pannello la pagina lo dice, e non offre di toglierla.
        $bloccata = DueFattoriPerIlPannello::disattivazioneBloccata($user);

        // La pagina sa solo quanti codici di recupero restano, mai quali. Chi trova il computer acceso con la pagina aperta non li legge,
        // nemmeno nel sorgente, a meno che non siano appena stati fatti in quella pagina: i codici si vedono nella risposta di `confirm`
        // e di `regenerateRecoveryCodes`, come nel portale, finché si lascia la pagina.
        // `no-store`: chi torna indietro con il browser non deve ritrovare la pagina com'era, con i codici a video.
        $risposta = Inertia::render('settings/TwoFactor', [
            'confirmed' => $confirmed,
            'codiciRimasti' => $this->codiciRimasti($user),
            'obbligatoria' => $bloccata,
        ])->toResponse($request);
        $risposta->headers->set('Cache-Control', 'no-store, private');

        return $risposta;
    }

    /** Quanti codici di recupero restano: 0 senza verifica o se non si leggono più (la chiave dell'applicazione è cambiata, Coda 760). */
    private function codiciRimasti(User $user): int
    {
        if (is_null($user->two_factor_secret) || is_null($user->two_factor_recovery_codes)) {
            return 0;
        }

        try {
            $codici = json_decode(decrypt($user->two_factor_recovery_codes), true);
        } catch (DecryptException) {
            return 0;
        }

        return is_array($codici) ? count($codici) : 0;
    }

    /**
     * Enable two factor authentication
     * route[POST] => 'settings/two-factor'
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function enable(Request $request)
    {
        // Una 2FA già confermata non si sostituisce con un segreto nuovo: prima si disattiva, e la
        // disattivazione avvisa il titolare (Code 261 e 267). La pagina non chiama mai questa rotta con
        // la 2FA attiva.
        if (! is_null($request->user()->two_factor_confirmed_at)) {
            return response()->json([
                'message' => __('settings.two_factor.already_enabled'),
            ], 409);
        }

        [$qrCode, $secret, $collegamento] = app(GenerateQrCodeAndSecretKey::class)($request->user());
        
        $request->user()->forceFill([
            'two_factor_secret' => encrypt($secret)
        ])->save();
        
        // `qrCode` e `secret` li legge la pagina dello studio; `qr_immagine`, `chiave` e `collegamento` la finestra dei due passaggi del portale
        // (1.13.0-beta.5, tappa 11): l'immagine già pronta per un `<img>`, la chiave da scrivere a mano, il collegamento che apre l'app dei codici.
        return response()->json([
            'qrCode' => $qrCode,
            'secret' => $secret,
            'qr_immagine' => 'data:image/svg+xml;base64,' . $qrCode,
            'chiave' => $secret,
            'collegamento' => $collegamento,
        ]);
    }

    /**
     * Verify and confirm the user's two-factor authentication.
     * route[POST] => 'settings/two-factor/confirm'
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function confirm(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
        ]);

        // Verify the code: la stessa finestra di ±30 secondi della sfida, e un codice usato qui non
        // vale una seconda volta al login (Coda 259).
        try {
            $valid = app(VerifyTwoFactorCode::class)($request->user(), $request->code);
        } catch (DecryptException) {
            return response()->json(['status' => 'error', 'message' => __('auth.two_factor_key_changed')], 422);
        }

        if ($valid) {
            // Generate recovery codes when confirming 2FA
            $recoveryCodes = app(GenerateNewRecoveryCodes::class)($request->user());
            
            // Update user with recovery codes and confirm 2FA
            $request->user()->forceFill([
                'two_factor_recovery_codes' => encrypt(json_encode($recoveryCodes)),
                'two_factor_confirmed_at' => now()
            ])->save();

            // Coda 267: la 2FA si dice attivata qui, alla conferma, non quando nasce il segreto.
            app(AvvisiDiSicurezza::class)->avvisa($request->user(), AvvisiDiSicurezza::DUE_FATTORI_ATTIVATA);
            
            return response()->json([
                'status' => 'two-factor-authentication-confirmed',
                'recovery_codes' => $recoveryCodes
            ]);
        }

        // In italiano e sotto il campo del codice (1.13.0-beta.5, tappa 11): la finestra del portale legge `errors.code`, la pagina dello studio `message`.
        return response()->json([
            'status' => 'error',
            'message' => __('auth.two_factor_code_wrong'),
            'errors' => ['code' => [__('auth.two_factor_code_wrong')]],
        ], 422);
    }

    /**
     * Generate new recovery codes for the user.
     * route[POST] => 'settings/two-factor/recovery-codes'
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function regenerateRecoveryCodes(Request $request)
    {
        $codes = app(GenerateNewRecoveryCodes::class)($request->user());
        
        $request->user()->forceFill([
            'two_factor_recovery_codes' => encrypt(json_encode($codes))
        ])->save();

        // Coda 267: i codici di prima non valgono più, e il titolare deve saperlo.
        app(AvvisiDiSicurezza::class)->avvisa($request->user(), AvvisiDiSicurezza::CODICI_RIGENERATI);
        
        return response()->json([
            'recovery_codes' => $codes
        ]);
    }

    /**
     * Disable two factor authentication for the user.
     * route[DELETE] => 'settings/two-factor'
     *
     * @param  \Illuminate\Http\Request  $request
     * @return void
     */
    public function disable(Request $request)
    {
        $eraAttiva = ! is_null($request->user()->two_factor_confirmed_at);

        // Chi entra nel pannello non si toglie una verifica che lo studio rende obbligatoria. Una
        // configurazione mai confermata invece si annulla: non toglie niente.
        if ($eraAttiva && DueFattoriPerIlPannello::disattivazioneBloccata($request->user())) {
            return response()->json([
                'message' => __('settings.two_factor.disattivazione_bloccata'),
            ], 403);
        }

        $disableTwoFactorAuthentication = app(DisableTwoFactorAuthentication::class);
        $disableTwoFactorAuthentication($request->user());

        // Coda 267: si avvisa solo se c'era qualcosa da togliere. Annullare una configurazione mai
        // confermata non cambia la sicurezza dell'account.
        if ($eraAttiva) {
            app(AvvisiDiSicurezza::class)->avvisa($request->user(), AvvisiDiSicurezza::DUE_FATTORI_DISATTIVATA);
        }
    }
}