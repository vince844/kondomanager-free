// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Forma nuova e ritocchi al telefono (390 px) del cassetto di `ElencoAssembleeDellaPersona.vue`, lasciando invariate tutte le attese
 * testuali di `ElencoAssembleeDellaPersona.test.ts`.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import type { PersonaInAssemblea } from '@/lib/assemblee/persona';
import ElencoAssembleeDellaPersona from './ElencoAssembleeDellaPersona.vue';

vi.mock('@inertiajs/vue3', () => ({ Link: { props: ['href'], template: '<a :href="href"><slot /></a>' } }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (n: string) => n }) }));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const assembleaCompleta: PersonaInAssemblea = {
    id: 7,
    condominio_id: 3,
    condominio: 'Via Roma 12',
    data: '15/12/2026',
    anno: 2026,
    per_lei: { parola: 'Può impugnare', tono: 'ambra' },
    nome: 'Ordinaria del 15/12/2026',
    verbale: '41',
    convocazione: 'Per PEC · Consegnata il 05/12/2026',
    in_sala: 'Per delega a Bianchi Giorgio',
    per_delega_da: 'Bianchi Giorgio',
    favorevole_ai_punti: [2, 3, 5],
    favorevole_alle_parti: [{ punto: 1, oggetto: 'riparto' }],
    altri_voti: [
        {
            punto: 1,
            oggetto: 'rendiconto',
            voto: 'Contrario',
            testo: 'Rendiconto 2025 e stato di riparto',
            dichiarazioni: ['Chiedo di verificare le spese.'],
        },
        { punto: 4, oggetto: null, voto: 'Astenuto', testo: 'Portone', dichiarazioni: [] },
        { punto: 6, oggetto: null, voto: 'Assente', testo: 'Facciata', dichiarazioni: [] },
    ],
    puo_impugnare_fino_al: '14/01/2027',
    impugnare_dopo_la_consegna: false,
    sulle_sue_cose: [],
};

let w: VueWrapper | null = null;
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('ElencoAssembleeDellaPersona — cassetto ordinato e ritocchi mobile 390 px', () => {
    test('verbale usa spazio non separabile, voti con badge tinti, «·» prima dell’oggetto nascosto al telefono e Favorevole allineato con gap', async () => {
        w = mount(ElencoAssembleeDellaPersona, {
            attachTo: document.body,
            props: { assemblee: [assembleaCompleta] },
        });
        await flushPromises();

        // 3. Spazio non separabile fra «n.» e il numero del verbale
        expect(w.get('[data-testid="riga-assemblea"]').text()).toContain('verbale n.\u00A041');

        // Etichette stessa larghezza allineate alla prima riga
        const dl = w.get('[data-testid="assemblea-aperta"]');
        expect(dl.classes()).toContain('items-start');

        // 2. Favorevole con badge verde rounded-md + gap nel flex-wrap (niente margine sinistro o rientro) + delega su riga propria grigia
        const fav = w.get('[data-testid="favorevoli"]');
        expect(fav.classes()).toContain('flex-wrap');
        expect(fav.classes()).toContain('gap-x-1.5');
        const badgeFav = fav.get('[data-badge-voto="Favorevole"]');
        expect(badgeFav.classes()).toContain('rounded-md');
        expect(badgeFav.attributes('class')).toContain('emerald');
        expect(fav.text().replace(/\s+/g, ' ').trim()).toBe('Favorevole ai punti 2, 3 e 5 e al riparto del punto 1');

        const delega = w.get('[data-voti-delega]');
        expect(delega.text()).toBe('Espressi da Bianchi Giorgio per delega');
        expect(delega.classes()).toContain('text-muted-foreground');

        // 1. Altri voti: badge Contrario rosso, Astenuto e Assente grigi, separatore «·» prima dell'oggetto hidden sm:inline
        const voti = w.findAll('[data-testid="voto-della-persona"]');
        expect(voti[0].get('[data-badge-voto="Contrario"]').attributes('class')).toContain('red');
        expect(voti[1].get('[data-badge-voto="Astenuto"]').attributes('class')).toContain('muted');
        expect(voti[2].get('[data-badge-voto="Assente"]').attributes('class')).toContain('muted');

        const sepOggetto = voti[0].get('[data-sep-oggetto]');
        expect(sepOggetto.classes()).toContain('hidden');
        expect(sepOggetto.classes()).toContain('sm:inline');
        expect(voti[0].get('[data-oggetto-voto]').classes()).toContain('basis-full');
        expect(voti[0].get('[data-oggetto-voto]').classes()).toContain('sm:basis-auto');

        // Dichiarazione a verbale su riga propria fra «» senza bordo colorato a sinistra
        const dich = voti[0].get('[data-dichiarazione-voto]');
        expect(dich.text()).toBe('Dichiarazione a verbale: «Chiedo di verificare le spese.»');
        expect(dich.attributes('class')).not.toContain('border-l');

        // Può impugnare: data in grassetto e spiegazione in grigio
        const impugnare = w.get('[data-puo-impugnare]');
        expect(impugnare.get('strong').text()).toContain('14/01/2027');
        expect(impugnare.get('[data-spiegazione-impugnare]').classes()).toContain('text-muted-foreground');

        // Sulle sue cose e Apri l'assemblea presenti
        expect(dl.text()).toContain('Sulle sue cose');
        expect(dl.text()).toContain('Nessuna delibera in questa assemblea.');
        expect(dl.get('a').text()).toBe("Apri l'assemblea");
    });
});
