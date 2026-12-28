<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support;

use App\Settings\GeneralSettings;

/**
 * «Portale dei condòmini», acceso o spento (`GeneralSettings::$portale_condomini`), e le frasi che lo dicono.
 *
 * Spento vuol dire che l'installazione lavora senza accessi da fuori: le comunicazioni restano bozze, i documenti non si pubblicano e non parte
 * nessun avviso; gli inviti, il reinvito dei condòmini e la registrazione non partono. Accenderlo non pubblica e non manda
 * niente: cambia che cosa parte da lì in avanti, non i dati già scritti.
 *
 * Le frasi sono le stesse nella risposta del server e nella pagina (`perLaPagina()`): mai un rifiuto in silenzio.
 */
final class PortaleCondomini
{
    public const COMUNICAZIONE_IN_BOZZA = 'Il portale dei condòmini è spento: la comunicazione resta nell\'archivio come bozza, nessun condòmino la vede e non parte nessuna email.';

    public const COMUNICAZIONE_APPROVATA_IN_BOZZA = 'Comunicazione approvata. Il portale dei condòmini è spento: resta nell\'archivio come bozza, nessun condòmino la vede e non parte nessuna email.';

    /**
     * Un documento caricato o modificato «pubblicato» a portale spento (decisione 1439): resta non pubblicato, come la comunicazione resta
     * bozza. Non dice «nessun condòmino lo vede», per la ragione della frase sotto.
     */
    public const DOCUMENTO_NON_PUBBLICATO = 'Il portale dei condòmini è spento: il documento resta nell\'archivio non pubblicato e non parte nessuna email.';

    /**
     * «Approva» di un documento a portale spento (decisione 1438), dalla card e in blocco: come `COMUNICAZIONE_APPROVATA_IN_BOZZA`. Non dice
     * «nessun condòmino lo vede»: chi l'ha caricato dal portale il suo documento lo vede sempre (`DocumentoPolicy::view`).
     */
    public const DOCUMENTO_APPROVATO_NON_PUBBLICATO = 'Documento approvato. Il portale dei condòmini è spento: non è pubblicato e non parte nessuna email.';

    /** La modifica di un documento già pubblicato a portale spento, con un avviso che sarebbe partito (decisione 1439): l'avviso non parte. */
    public const DOCUMENTO_MODIFICATO_SENZA_EMAIL = 'Documento modificato. Il portale dei condòmini è spento: non parte nessuna email.';

    /**
     * «Approva» di una segnalazione a portale spento (decisione 1555 (1)), dalla card e in blocco, come le comunicazioni e i documenti:
     * approvata, non pubblicata, senza l'email a chi l'ha scritta. Dice chi la vede, perché qualcuno c'è: chi l'ha scritta la sua
     * segnalazione la vede sempre nel portale (`Segnalazione::scopeVisibiliNelPortale`), gli altri condòmini no. La prima è la riga della
     * finestra prima di approvare, la seconda il messaggio dopo.
     */
    public const SEGNALAZIONE_NON_PUBBLICATA = 'Il portale dei condòmini è spento: la segnalazione resta non pubblicata, nel portale la vede solo chi l\'ha scritta e non parte nessuna email.';

    public const SEGNALAZIONE_APPROVATA_NON_PUBBLICATA = 'Segnalazione approvata. Il portale dei condòmini è spento: non è pubblicata, nel portale la vede solo chi l\'ha scritta e non parte nessuna email.';

    public const INVITI_SPENTI = 'Il portale dei condòmini è spento: gli inviti non partono. Per invitare i condòmini accendi il portale in Impostazioni generali.';

    public const REINVITO_SPENTO = 'Il portale dei condòmini è spento: l\'invito al condòmino non parte. Per mandarlo accendi il portale in Impostazioni generali.';

    public const UTENTE_CREATO_SENZA_EMAIL = 'Utente creato. Il portale dei condòmini è spento: l\'email per il primo accesso non parte. Quando accendi il portale in Impostazioni generali, mandala con «Invia di nuovo l\'accesso».';

    /** L'avviso in bacheca di un gesto (la sospensione in sala), a portale spento: resta in bozza. */
    public const AVVISO_IN_BOZZA = 'Il portale dei condòmini è spento: l\'avviso in bacheca resta nell\'archivio come bozza e nessun condòmino lo vede.';

    /** La riga di un avviso del portale fermo, a portale spento: non ha la casella, e «Manda» la rifiuta. */
    public const AVVISO_FERMO_SPENTO = 'Il portale dei condòmini è spento: non parte.';

    public const REGISTRAZIONE_CHIUSA = 'La registrazione non è disponibile: il portale dei condòmini è spento. Chiedi l\'accesso all\'amministratore del condominio.';

    public static function acceso(): bool
    {
        return (bool) app(GeneralSettings::class)->portale_condomini;
    }

    public static function spento(): bool
    {
        return ! self::acceso();
    }

    /**
     * Lo stato per le pagine che ne dipendono: `acceso`, la riga da mostrare al posto di ciò che non parte (null da acceso)
     * e il collegamento all'interruttore.
     *
     * @return array{acceso: bool, riga: ?string, url_interruttore: string}
     */
    public static function perLaPagina(string $riga): array
    {
        $acceso = self::acceso();

        return [
            'acceso' => $acceso,
            'riga' => $acceso ? null : $riga,
            'url_interruttore' => route('impostazioni.generali'),
        ];
    }
}
