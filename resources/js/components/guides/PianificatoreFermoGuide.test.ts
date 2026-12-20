// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida del pianificatore a schede (decisione 1207): «Il tuo caso» secondo il rimedio dell'avviso, «Dove gira» con il caso segnato quando il
 * programma lo sa, «Che cosa si ferma». Il cassetto e le schede si montano come contenitori semplici, così si leggono tutte le schede insieme:
 * qui conta che cosa dice la guida, non il disegno del cassetto.
 */
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';
import PianificatoreFermoGuide from './PianificatoreFermoGuide.vue';
import type { Rimedio } from '@/lib/pianificatore/avvisoDelPianificatore';

const contenitore = { template: '<div><slot /></div>' };
const stubs = Object.fromEntries(
    ['Sheet', 'SheetContent', 'SheetHeader', 'SheetTitle', 'SheetDescription', 'Tabs', 'TabsList', 'TabsTrigger', 'TabsContent'].map((n) => [n, contenitore]),
);

const COMANDO = '* * * * * php /srv/km/artisan queue:work --stop-when-empty --max-time=55 --tries=3 >> /dev/null 2>&1';

function monta(rimedio: Rimedio | null, comando: string | null = null) {
    return mount(PianificatoreFermoGuide, { props: { open: true, rimedio, comando }, global: { stubs } });
}

describe('la guida del pianificatore', () => {
    test('con il cron del server e una riga sola: le due righe, i tre passi, la riga da copiare e «il tuo caso» sul server', () => {
        const w = monta('seconda_riga', COMANDO);
        const caso = w.get('[data-testid="seconda-riga"]');

        expect(w.findAll('[data-scheda]').map((s) => s.text())).toEqual(['Il tuo caso', 'Dove gira', 'Che cosa si ferma']);
        expect(caso.text()).toContain("Qui il pianificatore gira con il cron del server, ma sul server c'è una riga sola. Manca quella della coda.");
        expect(w.get('[data-riga="prima"]').text()).toContain("c'è");
        expect(w.get('[data-riga="prima"]').text()).toContain('«schedule:run»');
        expect(w.get('[data-riga="seconda"]').text()).toContain('manca');
        expect(w.get('[data-riga="seconda"]').text()).toContain('Fa partire la coda: le email, le ricevute, gli aggiornamenti dello scadenziario.');
        expect(caso.findAll('ol li')).toHaveLength(3);
        expect(w.get('[data-testid="comando"]').text()).toBe(COMANDO);
        expect(w.get('[data-azione="copia-la-riga"]').classes()).toContain('h-[30px]');
        expect(caso.text()).toContain('Il programma non può aggiungerla da solo: la scrive chi gestisce il server.');

        expect(w.findAll('[data-il-tuo-caso]')).toHaveLength(1);
        expect(w.get('[data-dove="server"]').find('[data-il-tuo-caso]').exists()).toBe(true);
    });

    test('con il pianificatore interno: «Non devi fare niente» e «il tuo caso» sul computer', () => {
        const w = monta('alle_richieste');

        expect(w.find('[data-testid="seconda-riga"]').exists()).toBe(false);
        expect(w.get('[data-testid="il-tuo-caso"]').text()).toContain('Non devi fare niente');
        expect(w.get('[data-testid="il-tuo-caso"]').text()).toContain('I lavori in coda partono alla prossima pagina che apri.');
        expect(w.get('[data-dove="computer"]').find('[data-il-tuo-caso]').exists()).toBe(true);
    });

    test('con il pianificatore spento: sul computer basta accenderlo, su un server le due righe; nessun caso segnato, perché il programma non lo sa', () => {
        const w = monta('accendi_interno');
        const caso = w.get('[data-testid="il-tuo-caso"]').text();

        expect(caso).toContain('Sul tuo computer: accendi il pianificatore interno in Impostazioni generali. Non serve nessun cron.');
        expect(caso).toContain('Su un server: servono le due righe del cron');
        expect(w.find('[data-il-tuo-caso]').exists()).toBe(false);
    });

    test('«Dove gira» ha i cinque modi, «Che cosa si ferma» separa il pianificatore dalla coda', () => {
        const w = monta('contenitore');

        expect(w.findAll('[data-dove]').map((d) => d.attributes('data-dove'))).toEqual(['computer', 'server', 'cronjob', 'docker', 'altri']);
        expect(w.get('[data-dove="docker"]').find('[data-il-tuo-caso]').exists()).toBe(true);
        expect(w.get('[data-dove="computer"]').text()).toContain("Il pianificatore interno, acceso dall'installazione. Nessun cron");
        expect(w.text()).toContain('Quando il pianificatore è fermo');
        expect(w.text()).toContain('Quando la coda è ferma');
        expect(w.text()).toContain("Quando compare l'avviso");
    });

    test('senza rimedio: niente «Il tuo caso», si apre su «Dove gira»; i badge sono rounded-md, mai pillole', () => {
        const w = monta(null);

        expect(w.findAll('[data-scheda]').map((s) => s.text())).toEqual(['Dove gira', 'Che cosa si ferma']);
        expect(w.find('[data-testid="il-tuo-caso"]').exists()).toBe(false);

        const conBadge = monta('seconda_riga', COMANDO);
        for (const badge of [...conBadge.findAll('[data-riga] span.inline-flex'), conBadge.get('[data-il-tuo-caso]')]) {
            expect(badge.classes()).toContain('rounded-md');
            expect(badge.classes()).not.toContain('rounded-full');
        }
    });
});
