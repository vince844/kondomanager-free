<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Settings;

use App\Services\PDF\ImmagineDiStampa;
use App\Settings\GeneralSettings;
use App\Support\LimiteCaricamento;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Il logo online di Impostazioni › Generali (decisione 1341): un'immagine per volta, il «Logo» o l'«Icona», oppure «Togli» su una delle due.
 *
 * - PNG o JPG, come il logo delle stampe. Niente SVG: può contenere codice che il browser esegue, e queste immagini stanno su pagine pubbliche.
 *   L'immagine comunque si riscrive in PNG al caricamento ({@see ImmagineDiStampa::riscritta()}): ciò che arriva al disco l'ha scritto il programma.
 * - Un'immagine di più di 4 milioni di pixel si rifiuta prima di aprirla, con la frase delle stampe.
 */
class AggiornaLogoOnlineRequest extends FormRequest
{
    /** I due campi del caricamento. */
    public const CAMPI = ['logo_online', 'icona_online'];

    /** Il permesso prima dei dati: chi non gestisce le impostazioni ha il 403, e l'immagine non si apre. */
    public function authorize(): Response
    {
        return Gate::inspect('manage', app(GeneralSettings::class));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $regola = 'nullable|bail|image|mimes:jpeg,png,jpg|max:'.LimiteCaricamento::regolaMax(2.0);

        return [
            'logo_online' => $regola,
            'icona_online' => $regola,
            'togli' => 'nullable|in:logo_online,icona_online',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $limite = LimiteCaricamento::etichetta(2.0);

        // Un GIF, un WEBP, un SVG, un file che non è un'immagine: per tutti la stessa frase, che dice che cosa caricare.
        return [
            'logo_online.image' => 'Il logo va caricato come PNG o JPG.',
            'logo_online.mimes' => 'Il logo va caricato come PNG o JPG.',
            'logo_online.max' => "Il logo può essere grande al massimo {$limite}.",
            'logo_online.uploaded' => "Il logo può essere grande al massimo {$limite}.",
            'icona_online.image' => 'L\'icona va caricata come PNG o JPG.',
            'icona_online.mimes' => 'L\'icona va caricata come PNG o JPG.',
            'icona_online.max' => "L'icona può essere grande al massimo {$limite}.",
            'icona_online.uploaded' => "L'icona può essere grande al massimo {$limite}.",
        ];
    }

    /**
     * Le immagini, prima di aprirle: la misura dall'intestazione del file, contro il tetto di 4 milioni di pixel ({@see ImmagineDiStampa}).
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (self::CAMPI as $campo) {
                $file = $this->file($campo);
                if ($file instanceof UploadedFile && $file->isValid() && ! $validator->errors()->has($campo)
                    && ($rifiuto = ImmagineDiStampa::rifiuto((string) $file->getRealPath())) !== null) {
                    $validator->errors()->add($campo, $rifiuto);
                }
            }
        }];
    }
}
