// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La scheda «Aggiornamenti» delle Impostazioni nel contenitore: con `avviso_versione` dice «È uscita la X: aggiorna l'immagine» e il pulsante
 * è «Come aggiornare», non «Aggiorna ora» (lì l'aggiornamento dal pannello non c'è). Il server: `AvvisoDellaVersioneNuovaTest.php`.
 */
import { expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => pagina,
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string, v?: Record<string, string>) => (v ? `${chiave} ${JSON.stringify(v)}` : chiave) }));

const Impostazioni = (await import('./impostazioni.vue')).default;

function scheda(props: Record<string, unknown>) {
    pagina.props = { schede: ['aggiornamento'], ...props };
    const w = mount(Impostazioni, { global: { stubs: { AppLayout: { template: '<div><slot /></div>' }, Heading: true } } });
    return w.findAll('a').find((a) => a.attributes('href') === '/system/upgrade')!;
}

test('con la versione nuova nel contenitore: la frase dell\'immagine e «Come aggiornare»', () => {
    pagina.props = { schede: ['aggiornamento'], avviso_versione: { versione: '1.12.1' }, system_update: { available: true, new_version: '1.12.1' } };
    const m = mount(Impostazioni, { global: { stubs: { AppLayout: { template: '<div><slot /></div>' }, Heading: true } } });
    expect(m.text()).toContain("È uscita la 1.12.1: aggiorna l'immagine");
    expect(m.text()).toContain('impostazioni.aggiornamenti.come_aggiornare');
    expect(m.text()).not.toContain('impostazioni.label.update_now');
});

test('con l\'aggiornamento dal pannello resta «Aggiorna ora»', () => {
    const link = scheda({ avviso_versione: null, system_update: { available: true, new_version: '1.12.1' } });
    expect(link.text()).toBe('impostazioni.label.update_now');
});
