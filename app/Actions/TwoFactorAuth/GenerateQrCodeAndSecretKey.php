<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\TwoFactorAuth;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

class GenerateQrCodeAndSecretKey
{
    public string $companyName;

    /**
     * Generate a QR code image and secret key for the user.
     *
     * Il terzo valore è il collegamento `otpauth://` del codice QR: il profilo del portale lo dà come «Aggiungi all'app dei codici» (1.13.0-beta.5, tappa 11).
     *
     * @return array{string, string, string}
     */
    public function __invoke($user): array
    {
        // Create a new Google2FA instance with explicit configuration
        $google2fa = new Google2FA();
        $google2fa->setOneTimePasswordLength(6);
        
        // Generate a standard 32-character secret key
        $secret_key = $google2fa->generateSecretKey();
        
        // Set company name from config
        $this->companyName = config('app.name', 'KondoManager');
        
        // Generate the QR code URL
        $g2faUrl = $google2fa->getQRCodeUrl(
            $this->companyName,
            $user->email,
            $secret_key
        );
        
        // Create the QR code image
        $writer = new Writer(
            new ImageRenderer(
                new RendererStyle(400),
                new SvgImageBackEnd()
            )
        );
        
        // Generate the QR code as a base64 encoded SVG
        $qrcode_image = base64_encode($writer->writeString($g2faUrl));
        
        return [$qrcode_image, $secret_key, $g2faUrl];

    }
}