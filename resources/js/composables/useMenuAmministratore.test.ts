// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { beforeEach, describe, expect, test } from 'vitest';
import { useMenuAmministratore } from './useMenuAmministratore';

beforeEach(() => {
    window.localStorage.clear();
});

describe('useMenuAmministratore', () => {
    test('salva e aggiorna posizione del menu, stato compatto della sidebar e vista predefinita dashboard', () => {
        const {
            menu,
            ridotta,
            vistaDashboard,
            impostaMenu,
            impostaRidotta,
            alternaRidotta,
            impostaVistaDashboard,
        } = useMenuAmministratore();

        impostaMenu('lato');
        expect(menu.value).toBe('lato');
        expect(window.localStorage.getItem('km_admin_menu')).toBe('lato');

        impostaRidotta(true);
        expect(ridotta.value).toBe(true);
        expect(window.localStorage.getItem('km_admin_sidebar_ridotta')).toBe('1');

        alternaRidotta();
        expect(ridotta.value).toBe(false);
        expect(window.localStorage.getItem('km_admin_sidebar_ridotta')).toBe('0');

        impostaVistaDashboard('finanze');
        expect(vistaDashboard.value).toBe('finanze');
        expect(window.localStorage.getItem('km_admin_dashboard_vista')).toBe('finanze');

        impostaVistaDashboard('scadenze');
        expect(vistaDashboard.value).toBe('scadenze');
        expect(window.localStorage.getItem('km_admin_dashboard_vista')).toBe('scadenze');

        impostaVistaDashboard('monitoraggio');
        expect(vistaDashboard.value).toBe('monitoraggio');
        expect(window.localStorage.getItem('km_admin_dashboard_vista')).toBe('monitoraggio');

        impostaVistaDashboard('panoramica');
        expect(vistaDashboard.value).toBe('panoramica');
        expect(window.localStorage.getItem('km_admin_dashboard_vista')).toBe('panoramica');

        impostaMenu('alto');
        expect(menu.value).toBe('alto');
    });
});
