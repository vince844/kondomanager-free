// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'elenco delle cartelle e dei file ancora nella grafica di prima (`cartelleAncoraVecchie.ts`), che le guardie della grafica nuova saltano durante
 * la 1.13.0-beta.5. Si toglie con l'elenco, alla fine della beta.
 */

import { existsSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, test } from 'vitest';
import { ANCORA_VECCHIE, ancoraVecchio, elencoVuoto } from './cartelleAncoraVecchie';

const RADICE = join(__dirname, '..');

// Dalla tappa 12 l'elenco è vuoto: la regola si prova su un elenco di prova, con le quattro cartelle del condòmino che c'erano fino alla tappa 11.
const DI_PROVA = ['pages/comunicazioni/user/', 'pages/segnalazioni/user/', 'pages/documenti/user/', 'pages/eventi/user/'];

describe('le cartelle ancora vecchie', () => {
    test('una riga con «/» in fondo è una cartella e prende tutto quello che contiene; le altre sono un file solo', () => {
        expect(ancoraVecchio('pages/eventi/user/EventiList.vue', DI_PROVA)).toBe(true);
        expect(ancoraVecchio('pages/eventi/EventiList.vue', DI_PROVA)).toBe(false);
        expect(ancoraVecchio('pages/comunicazioni/user/ComunicazioniList.vue', DI_PROVA)).toBe(true);
        expect(ancoraVecchio('pages/comunicazioni/ComunicazioniList.vue', DI_PROVA)).toBe(false);
        expect(ancoraVecchio('pages/dashboard/Dashboard.vue', DI_PROVA)).toBe(false);
        expect(ancoraVecchio('pages/eventi/userSenzaBarra.vue', DI_PROVA)).toBe(false);
        expect(ancoraVecchio('pages/segnalazioni/user/SegnalazioniView.vue', DI_PROVA)).toBe(true);
        expect(ancoraVecchio('pages/segnalazioni/SegnalazioniView.vue', DI_PROVA)).toBe(false);
        expect(ancoraVecchio('pages/documenti/user/DocumentiList.vue', DI_PROVA)).toBe(true);
        expect(ancoraVecchio('pages/documenti/DocumentiList.vue', DI_PROVA)).toBe(false);
        expect(ancoraVecchio('pages/anagrafiche/AnagraficheList.vue', DI_PROVA)).toBe(false);
        // Dalla tappa 11 l'elenco ha solo cartelle: la regola del file solo si prova su un elenco di prova.
        const conUnFile = ['layouts/UnLayout.vue', 'pages/eventi/user/'];
        expect(ancoraVecchio('layouts/UnLayout.vue', conUnFile)).toBe(true);
        expect(ancoraVecchio('resources/js/layouts/UnLayout.vue', conUnFile)).toBe(true);
        expect(ancoraVecchio('layouts/UnLayoutAltro.vue', conUnFile)).toBe(false);
        expect(ancoraVecchio('layouts/UnLayout.vue/Dentro.vue', conUnFile)).toBe(false);
        expect(ancoraVecchio('pages/eventi/user/EventiList.vue', conUnFile)).toBe(true);
    });

    test('la cornice della tappa 2 e i file già presi identici dalla grafica nuova non ci sono: le guardie li guardano già', () => {
        for (const file of [
            'components/impostazioni/caselle/classi.ts', 'components/assemblee/convocazione/SuggerimentoDellaI.vue',
            'components/assemblee/verbale/finestra.ts',
            // La tappa 2b: il gestionale e le assemblee, salvo i file che aspettano la pagina della loro tappa.
            'components/assemblee/CassettoDelDiario.vue', 'components/gestionale/saldi/SaldiDaIncassareCassetto.vue',
            'components/gestionale/movimenti/incassi/columns.ts', 'pages/gestionale/pianiRate/PianiRateShow.vue', 'lib/gestionale/esercizi/graficaNuova.ts',
            'pages/gestionale/controlli/ControlliPostImportList.vue', 'pages/gestionale/assemblee/Verbale.vue',
            'components/AppSidebar.vue', 'components/AppHeader.vue', 'components/GestionaleSidebar.vue', 'components/UserMenuContent.vue', 'components/NotaDiLicenza.vue',
            'layouts/AppLayout.vue', 'layouts/app/AppSidebarLayout.vue', 'layouts/auth/AuthCardLayout.vue', 'layouts/gestionale/GestionaleSidebarLayout.vue',
            'components/ConfirmDialog.vue', 'components/MenuFiltroSelect.vue', 'components/CampoGiorno.vue', 'lib/suggerimento.ts',
            // La tappa 3: impostazioni, aggiornamenti, backup, registro delle modifiche, pagine d'ingresso, pagina iniziale, condomini e profilo.
            'pages/Welcome.vue', 'pages/impostazioni/impostazioniGenerali.vue', 'components/impostazioni/RigaImmagineOnline.vue', 'pages/system/upgrade/Index.vue',
            'pages/auth/Login.vue', 'pages/buildings/BuildingsList.vue', 'components/buildings/CardCondominioStudio.vue', 'pages/settings/Profile.vue',
            'components/registroModifiche/StoriaCassetto.vue', 'components/stampe/CarteDelloStudio.vue', 'components/DeleteUser.vue', 'lib/novita.ts',
            'components/assemblee/verbale/ModelliDelVerbale.vue', 'lib/gestionale/lettere/modelli.ts', 'layouts/TelaioSecondoIlRuolo.vue',
            // La tappa 4: comunicazioni, segnalazioni, allegati e commenti dello studio; le pagine del condòmino restano alla tappa 12.
            'pages/comunicazioni/ComunicazioniList.vue', 'pages/comunicazioni/ComunicazioniView.vue', 'pages/segnalazioni/SegnalazioniList.vue',
            'pages/segnalazioni/SegnalazioniView.vue', 'pages/allegati/AllegatiList.vue', 'pages/commenti/CommentiList.vue',
            'components/comunicazioni/CardComunicazioneStudio.vue', 'components/segnalazioni/AzioniInBloccoSegnalazioni.vue',
            'components/allegati/AllegatiRiquadro.vue', 'components/commenti/ListaCommenti.vue', 'components/moderazione/BarraFiltriModerazione.vue',
            'composables/useElencoModerazione.ts',
            // La tappa 5: documenti e categorie, anagrafiche, fornitori, utenti, ruoli, permessi e inviti dello studio; le pagine del condòmino restano
            // alle tappe 11 e 12.
            'pages/documenti/DocumentiList.vue', 'pages/documenti/categories/CategorieList.vue', 'components/documenti/VersioniDiPrima.vue',
            'components/documenti/CardDocumentoStudio.vue', 'components/documenti/DocumentiListCards.vue', 'pages/anagrafiche/AnagraficheList.vue',
            'pages/anagrafiche/documenti/DocumentiList.vue', 'components/anagrafiche/CardAnagraficaStudio.vue', 'pages/fornitori/FornitoriView.vue',
            'components/fornitori/CardFornitoreStudio.vue', 'components/ateco/CercaAteco.vue', 'pages/utenti/ElencoUtenti.vue', 'components/utenti/CardUtente.vue',
            'pages/ruoli/ElencoRuoli.vue', 'components/ruoli/PermessiScelti.vue', 'pages/permessi/ElencoPermessi.vue', 'pages/inviti/ElencoInviti.vue',
            'components/inviti/CardInvito.vue', 'layouts/utenti/Layout.vue', 'lib/inizialiPersona.ts',
            'components/assemblee/ElencoAssembleeDellaPersona.vue', 'components/assemblee/convocazione/ComeSiConvoca.vue',
            // La tappa 6: l'agenda dello studio (elenco, calendario, categorie); le pagine del condòmino restano alla tappa 12.
            'pages/eventi/EventiList.vue', 'pages/eventi/EventiCalendario.vue', 'pages/eventi/CategorieEventi.vue', 'pages/eventi/EventiNew.vue',
            'pages/eventi/EventiEdit.vue', 'components/eventi/CardEventoStudio.vue', 'components/eventi/ModuloEventoStudio.vue',
            'components/eventi/EventDetailsDialog.vue', 'components/eventi/GuidaAgendaStudio.vue', 'components/SceltaSegmentata.vue',
            'composables/useAzioniEvento.ts', 'lib/eventi/calendario.ts',
            // La tappa 8: la dashboard dello studio e l'Action inbox, con la colonna dei sei mesi; la dashboard del condòmino resta alla tappa 11.
            'pages/dashboard/Dashboard.vue', 'pages/dashboard/ActionInbox.vue', 'components/dashboard/SchedaStatisticheStudio.vue',
            'components/inbox/RigaDelCompito.vue', 'components/gestionale/seiMesi/SeiMesiCassetto.vue', 'lib/gestionale/debiti/seiMesiDelloStudio.ts',
            'components/BuildingsDropdown.vue',
            // La tappa 11: le due pagine vecchie del condòmino sono tolte; il portale nuovo non è nell'elenco, e dal 19/12/2026 (decisione 1547) lo
            // guardano tutte le guardie.
            'pages/dashboard/UserDashboard.vue', 'pages/anagrafiche/UserAnagraficaNew.vue', 'components/portale/RigaDelPortaleSpento.vue',
            'pages/portale/Casa.vue', 'pages/portale/profilo/Profilo.vue', 'layouts/PortaleLayout.vue', 'components/portale/telaio/FoglioAltro.vue',
            'components/portale/casa/CardDaFare.vue', 'components/portale/ImportoEuro.vue',
            // La tappa 12: le pagine nuove della bacheca, delle segnalazioni, dell'agenda e dei documenti, e i moduli del condòmino che restano.
            'pages/portale/bacheca/Bacheca.vue', 'pages/portale/segnalazioni/Segnalazione.vue', 'pages/portale/agenda/Agenda.vue',
            'pages/portale/documenti/Cartella.vue', 'components/portale/agenda/CardProssimaRata.vue', 'pages/comunicazioni/user/ComunicazioniNew.vue',
            'pages/segnalazioni/user/SegnalazioniEdit.vue', 'pages/documenti/user/DocumentiNew.vue', 'pages/eventi/user/EventiNew.vue',
        ]) {
            expect(ancoraVecchio(file), file).toBe(false);
        }
    });

    test('il percorso si legge anche con `resources/js/` davanti, da una cartella qualunque, e con le barre di Windows', () => {
        expect(ancoraVecchio('resources/js/pages/eventi/user/EventiList.vue', DI_PROVA)).toBe(true);
        expect(ancoraVecchio('/Users/x/progetto/resources/js/pages/eventi/user/EventiList.vue', DI_PROVA)).toBe(true);
        expect(ancoraVecchio('pages\\eventi\\user\\EventiList.vue', DI_PROVA)).toBe(true);
        expect(ancoraVecchio('./pages/eventi/user/EventiList.vue', DI_PROVA)).toBe(true);
    });

    test('nessuna riga ripetuta, nessuna che comincia con «/», solo cartelle e file `.vue` o `.ts`', () => {
        expect(new Set(ANCORA_VECCHIE).size).toBe(ANCORA_VECCHIE.length);
        expect(ANCORA_VECCHIE.filter((v) => v.startsWith('/') || v.startsWith('resources/'))).toEqual([]);
        expect(ANCORA_VECCHIE.filter((v) => !v.endsWith('/') && !/\.(vue|ts)$/.test(v))).toEqual([]);
    });

    test('le cartelle dell\'elenco ci sono', () => {
        expect(ANCORA_VECCHIE.filter((v) => v.endsWith('/') && !(existsSync(join(RADICE, v)) && statSync(join(RADICE, v)).isDirectory()))).toEqual([]);
    });

    test('i file dell\'elenco ci sono', () => {
        expect(ANCORA_VECCHIE.filter((v) => !v.endsWith('/') && !(existsSync(join(RADICE, v)) && statSync(join(RADICE, v)).isFile()))).toEqual([]);
    });

    test('`elencoVuoto` dice se l\'elenco è vuoto', () => {
        expect(elencoVuoto).toBe(ANCORA_VECCHIE.length === 0);
    });
});
