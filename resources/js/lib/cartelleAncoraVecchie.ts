// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le cartelle e i file ancora nella grafica di prima, mentre la 1.13.0-beta.5 porta la grafica nuova un'area per tappa.
 *
 * Le prove-guardia della grafica nuova (`CrocettaDeiCassetti`, `FinestreDelloStudio`, `FinestreConLaI`, `PulsantiChiariECampi`, `BadgeUguali`,
 * `SuggerimentiUguali`, `AppLayoutSfondo`, `NotaDiLicenza`, `PulsantiVisibiliSenzaMouse`, `novita`) dicono «tutta la cartella è nella grafica nuova»: è
 * vero solo per ciò che è già portato. Ogni guardia salta ciò che sta qui, e basta: le regole restano quelle della grafica nuova.
 *
 * - **Si accorcia a ogni tappa della beta.5:** la tappa che porta un'area toglie le sue righe, e da lì le guardie guardano anche quell'area.
 * - **Alla fine della beta è vuoto e si toglie**, con le righe delle guardie che lo leggono.
 * - Una riga che finisce con «/» è una cartella, con tutto quello che contiene; le altre sono un file. I percorsi partono da `resources/js/`.
 * - Una cartella che contiene un file già preso identico dalla grafica nuova non sta qui intera: ci sono i suoi file ancora vecchi, uno per uno, e
 *   le sottocartelle tutte vecchie. Così le guardie guardano già quel file (per esempio `pages/anagrafiche/` e
 *   `pages/documenti/` più sotto).
 * - Le soglie delle guardie («almeno 35 finestre da controllare») valgono quando l'elenco è vuoto (`elencoVuoto`): prima le pagine da contare sono
 *   ancora quasi tutte qui.
 * - Il portale dei condòmini delle tappe 11 e 12 (la cornice, la Casa, «Benvenuto», il profilo, la bacheca, le segnalazioni, l'agenda e i
 *   documenti) non sta qui: è preso identico dalla grafica nuova. Dal 19/12/2026 (decisione 1547, i punti 25–34 del giro del portale) lo guardano
 *   tutte le guardie, anche `FinestreDelloStudio` e `PulsantiChiariECampi`, che prima lo escludevano da sole.
 * - Dalla tappa 12 l'elenco è vuoto. Gli elenchi e le schede di prima del condòmino sono tolti; i moduli che restano nelle cartelle `user/`
 *   («Nuova comunicazione», «Nuova data» e gli altri «Nuovo» e «Modifica», decisione 700) passano già tutte le guardie. Dalla 12c sono quelli
 *   della grafica nuova, presi identici, nel telaio del portale; «Nuova segnalazione» è la finestra dell'elenco delle segnalazioni.
 */
export const ANCORA_VECCHIE: readonly string[] = [];

/** Vero quando l'elenco è vuoto: da lì le guardie valgono su tutto, con le loro soglie. */
export const elencoVuoto = ANCORA_VECCHIE.length === 0;

/**
 * Vero se il file (percorso da `resources/js/`, anche con `\` o con `resources/js/` davanti) è ancora nella grafica di prima. `elenco` serve alla prova
 * della regola: le guardie leggono sempre `ANCORA_VECCHIE`.
 */
export function ancoraVecchio(percorso: string, elenco: readonly string[] = ANCORA_VECCHIE): boolean {
    const p = percorso.replace(/\\/g, '/').replace(/^(?:.*\/)?resources\/js\//, '').replace(/^\.\//, '');

    return elenco.some((voce) => (voce.endsWith('/') ? p.startsWith(voce) : p === voce));
}
