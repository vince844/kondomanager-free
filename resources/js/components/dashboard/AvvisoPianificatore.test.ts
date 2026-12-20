// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'avviso del pianificatore in cima alla dashboard: il pulsante del rimedio porta dove si cambia, «Mostra la riga da aggiungere» apre la guida
 * con la riga da copiare, e chi non gestisce le impostazioni non ha pulsanti. Che la dashboard lo mostri solo con il dato: `Dashboard.test.ts`.
 * Le frasi: `resources/js/lib/pianificatore/avvisoDelPianificatore.test.ts`; il server: `tests/Feature/Dashboard/AvvisoDelPianificatoreTest.php`.
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import type { AvvisoPianificatore as Dati } from '@/lib/pianificatore/avvisoDelPianificatore';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));

const AvvisoPianificatore = (await import('./AvvisoPianificatore.vue')).default;

const dati = (d: Partial<Dati>): Dati => ({
    tipo: 'fermo', dal: null, lavori_in_attesa: 0, rimedio: 'accendi_interno', puo_cambiare: true,
    link: '/impostazioni/generali#pianificatore-interno', comando: null, ...d,
});

function monta(d: Partial<Dati>) {
    return mount(AvvisoPianificatore, {
        props: { avviso: dati(d) },
        global: { stubs: { PianificatoreFermoGuide: { props: ['open', 'comando', 'rimedio'], template: '<div data-testid="guida" :data-open="open" :data-comando="comando" :data-rimedio="rimedio" />' } } },
    });
}

describe('il rimedio', () => {
    test('sul proprio computer il pulsante porta alle impostazioni generali, con l\'interruttore da evidenziare', () => {
        const w = monta({});
        const rimedio = w.find('[data-testid="avviso-pianificatore-rimedio"]');
        expect(rimedio.text()).toBe('Accendi il pianificatore interno');
        // Il pulsante è il collegamento stesso (`as-child`).
        expect(rimedio.element.tagName).toBe('A');
        expect(rimedio.attributes('href')).toBe('/impostazioni/generali#pianificatore-interno');
        expect(w.find('[data-testid="avviso-pianificatore-guida"]').exists()).toBe(true);
    });

    test('con la riga sola il pulsante apre la guida con la riga da copiare', async () => {
        const w = monta({ tipo: 'arretrato', lavori_in_attesa: 3, rimedio: 'seconda_riga', link: null, comando: '* * * * * php /srv/km/artisan queue:work' });
        expect(w.find('[data-testid="guida"]').attributes('data-open')).toBe('false');
        expect(w.find('[data-testid="avviso-pianificatore-rimedio"]').text()).toBe('Mostra la riga da aggiungere');
        expect(w.find('[data-testid="avviso-pianificatore"]').attributes('data-tono')).toBe('ambra');
        await w.find('[data-testid="avviso-pianificatore-rimedio"]').trigger('click');
        expect(w.find('[data-testid="guida"]').attributes('data-open')).toBe('true');
        expect(w.find('[data-testid="guida"]').attributes('data-comando')).toContain('queue:work');
        expect(w.find('[data-testid="guida"]').attributes('data-rimedio')).toBe('seconda_riga');
    });

    test('con il pianificatore interno: grigio, «Non devi fare niente», nessun rimedio con il pulsante (decisione 1207)', () => {
        const w = monta({ tipo: 'arretrato', lavori_in_attesa: 1, rimedio: 'alle_richieste', link: null });
        expect(w.find('[data-testid="avviso-pianificatore"]').attributes('data-tono')).toBe('neutro');
        expect(w.text()).toContain('Non devi fare niente');
        expect(w.find('[data-testid="avviso-pianificatore-rimedio"]').exists()).toBe(false);
    });

    test('dove lo gestisce chi ospita c\'è la frase e la guida, nessun rimedio con il pulsante', () => {
        const w = monta({ rimedio: 'chi_gestisce', link: null });
        expect(w.text()).toContain("Avvisa chi gestisce l'installazione.");
        expect(w.find('[data-testid="avviso-pianificatore-rimedio"]').exists()).toBe(false);
    });
});

test("chi non gestisce le impostazioni legge «Avvisa l'amministratore dello studio», senza pulsanti", () => {
    const w = monta({ puo_cambiare: false, link: null });
    expect(w.text()).toContain("Avvisa l'amministratore dello studio.");
    expect(w.findAll('button')).toHaveLength(0);
    expect(w.find('a').exists()).toBe(false);
});
