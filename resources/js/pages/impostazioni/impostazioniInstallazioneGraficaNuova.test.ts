// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Questa installazione» nella grafica nuova (decisione 1048), con le props come le manda `InstallazioneController`:
 * - in alto «‹ Impostazioni» e «Guida» nera, per ultima; «Gestisci il tuo piano» prima di «Guida», solo con l'indirizzo; il titolo solo per chi legge
 *   con lo schermo; niente «Storia» né «Salva», perché la pagina non cambia niente;
 * - una card per fatto, solo il dato: i condomini (sul tetto quando c'è, i dimostrativi accanto), lo spazio solo con un tetto, dove stanno i documenti,
 *   la versione, l'ultimo avvio solo nel contenitore; nessuna frase sotto i numeri;
 * - le funzioni una per riga, con i nomi nuovi, una riga che dice che cosa vuol dire e lo stato in un badge: «Accesa» in verde, «Spenta» in grigio;
 *   le variabili non sono sulla pagina (sono nella guida), tranne la dichiarazione del controllo della versione nuova, che resta.
 */
import { readFileSync } from 'node:fs';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { locale: 'it' } }),
}));
(globalThis as Record<string, unknown>).route = (n: string) => `/${n}`;

const Pagina = (await import('./impostazioniInstallazione.vue')).default;
const SORGENTE = readFileSync('resources/js/pages/impostazioni/impostazioniInstallazione.vue', 'utf8');

const GB = 1024 ** 3;
const TUTTE_SPENTE = {
    aggiornamenti_in_app: false, controllo_versione_nuova: false, pianificatore_esterno: false, pianificatore_dell_installazione: false,
    backup: true, archiviazione_esterna: false, posta_dell_installazione: false,
};

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; });

/** Come in F: 26 condomini e 3 dimostrativi, nessun tetto, i backup accesi, fuori dal contenitore. */
function apri(altro: Record<string, unknown> = {}) {
    w = mount(Pagina, {
        props: {
            versione: '1.12.0', condomini: 26, condomini_dimostrativi: 3, limite_condomini: 0, spazio_usato_byte: null, limite_spazio_byte: null,
            funzioni: TUTTE_SPENTE, documenti_stato: 'effimeri', gestione_piano_url: null, ultimo_avvio: null,
            ...altro,
        } as never,
        global: {
            stubs: {
                AppLayout: { props: ['sfondo'], template: '<div :data-sfondo="sfondo"><slot /></div>' },
                InstallazioneGuide: { props: ['open'], template: '<div data-testid="guida" :data-open="String(open)" />' },
            },
        },
    });

    return w;
}

const testo = (el: { text: () => string }) => el.text().replace(/\s+/g, ' ').trim();
const card = (quale: string) => w!.find(`[data-card="${quale}"]`);
/** Il testo di una card come si legge: l'etichetta, poi il valore. */
const cardTesto = (quale: string) => card(quale).findAll('p').map((p) => testo(p)).join(' ');

describe('in alto', () => {
    test('«‹ Impostazioni» e «Guida» nera, per ultima; il titolo solo per chi legge con lo schermo, lo sfondo grigio', async () => {
        apri();
        const pulsanti = w!.findAll('[data-azione]').map((p) => p.attributes('data-azione'));
        expect(pulsanti).toEqual(['impostazioni', 'guida']);
        expect(w!.find('[data-azione="impostazioni"]').attributes('href')).toBe('/impostazioni');
        expect(w!.find('[data-azione="guida"]').classes()).toContain('bg-neutral-950');
        expect(w!.find('h1').classes()).toContain('sr-only');
        expect(w!.find('h1').text()).toBe('impostazioni.header.installazione_title');
        expect(w!.find('[data-sfondo]').attributes('data-sfondo')).toBe('grigio');
        await w!.find('[data-azione="guida"]').trigger('click');
        expect(w!.find('[data-testid="guida"]').attributes('data-open')).toBe('true');
    });

    test('«Gestisci il tuo piano» solo con l\'indirizzo, in una scheda nuova, prima di «Guida»', () => {
        apri({ gestione_piano_url: 'https://area-clienti.example/piano' });
        const pulsanti = w!.findAll('[data-azione]').map((p) => p.attributes('data-azione'));
        expect(pulsanti).toEqual(['impostazioni', 'gestione-piano', 'guida']);
        const piano = w!.find('[data-azione="gestione-piano"]');
        expect(piano.attributes()).toMatchObject({ href: 'https://area-clienti.example/piano', target: '_blank', rel: 'noopener' });
        expect(testo(piano)).toBe('impostazioni.installazione.gestione_piano');
    });

    test('niente «Storia», niente «Salva», niente intestazione di prima', () => {
        apri();
        expect(w!.text()).not.toContain('Storia');
        expect(w!.text()).not.toContain('Salva');
        expect(SORGENTE).not.toContain('PageHeaderGuide');
        expect(SORGENTE).not.toContain('installazione_description');
    });
});

describe('le card: una per fatto, solo il dato', () => {
    test('senza tetto e fuori dal contenitore: tre card, condomini con i dimostrativi accanto, documenti, versione', () => {
        apri();
        expect(w!.findAll('[data-card]').map((c) => c.attributes('data-card'))).toEqual(['condomini', 'documenti', 'versione']);
        expect(cardTesto('condomini')).toBe('Condomini 26 + 3 dimostrativi');
        expect(cardTesto('documenti')).toBe('Dove stanno i documenti Sul disco locale');
        expect(cardTesto('versione')).toBe('Versione 1.12.0');
        expect(w!.find('[data-testid="card-dell-installazione"]').classes()).toContain('md:grid-cols-3');
    });

    test('nessuna frase sotto i numeri: le card hanno l\'etichetta e il valore, e basta', () => {
        apri({ limite_condomini: 30, limite_spazio_byte: 5 * GB, spazio_usato_byte: 1.37 * GB, ultimo_avvio: { esito: 'riuscito', passo: null, data: '05/12', ora: '03:12', secondi: 48 } });
        for (const c of w!.findAll('[data-card]')) {
            expect(c.findAll('p').length).toBe(2);
        }
        expect(w!.text()).not.toContain('Nessun tetto');
        expect(w!.text()).not.toContain('che contano nel tetto');
        expect(w!.text()).not.toContain('sommati');
    });

    test('con un tetto: «26 di 30», e lo spazio «1,37 GB di 5 GB» con la barra; quattro card', () => {
        apri({ limite_condomini: 30, limite_spazio_byte: 5 * GB, spazio_usato_byte: 1.37 * GB });
        expect(cardTesto('condomini')).toBe('Condomini 26 di 30 + 3 dimostrativi');
        expect(cardTesto('spazio')).toBe('Spazio dei documenti 1,37 GB di 5 GB');
        expect(card('spazio').find('[data-barra]').attributes('style')).toContain('width: 27%');
        expect(w!.findAll('[data-card]').map((c) => c.attributes('data-card'))).toEqual(['condomini', 'spazio', 'documenti', 'versione']);
        expect(w!.find('[data-testid="card-dell-installazione"]').classes()).toEqual(expect.arrayContaining(['sm:grid-cols-2', 'lg:grid-cols-4']));
    });

    test('nel contenitore con un tetto: cinque card, l\'ultimo avvio per ultimo', () => {
        apri({ limite_spazio_byte: 5 * GB, spazio_usato_byte: 200 * 1024 ** 2, ultimo_avvio: { esito: 'riuscito', passo: null, data: '05/12', ora: '03:12', secondi: 48 } });
        expect(w!.findAll('[data-card]').map((c) => c.attributes('data-card'))).toEqual(['condomini', 'spazio', 'documenti', 'versione', 'ultimo-avvio']);
        expect(cardTesto('spazio')).toBe('Spazio dei documenti 200 MB di 5 GB');
        expect(w!.find('[data-testid="card-dell-installazione"]').classes()).toContain('lg:grid-cols-5');
    });

    test('un dimostrativo solo si dice al singolare; senza dimostrativi non c\'è niente accanto', () => {
        apri({ condomini_dimostrativi: 1 });
        expect(cardTesto('condomini')).toBe('Condomini 26 + 1 dimostrativo');
        w!.unmount();
        apri({ condomini_dimostrativi: 0 });
        expect(cardTesto('condomini')).toBe('Condomini 26');
        expect(card('condomini').find('[data-accanto]').exists()).toBe(false);
    });

    test('zero condomini e zero spazio in grigio', () => {
        apri({ condomini: 0, condomini_dimostrativi: 0, limite_spazio_byte: 5 * GB, spazio_usato_byte: 0 });
        expect(card('condomini').find('[data-valore]').classes()).toContain('text-muted-foreground');
        expect(card('spazio').find('[data-valore]').classes()).toContain('text-muted-foreground');
        w!.unmount();
        apri({ limite_spazio_byte: 5 * GB, spazio_usato_byte: GB });
        expect(card('condomini').find('[data-valore]').classes()).toContain('text-foreground');
        expect(card('spazio').find('[data-valore]').classes()).toContain('text-foreground');
    });

    test.each([
        ['esterni', 'Su un disco esterno (S3)'],
        ['su_volume', 'Su un volume separato'],
        ['effimeri', 'Sul disco locale'],
    ])('dove stanno i documenti, «%s»: «%s»', (stato, parole) => {
        apri({ documenti_stato: stato });
        expect(testo(card('documenti').find('[data-valore]'))).toBe(parole);
    });
});

describe('le funzioni', () => {
    test('una per riga, nell\'ordine di sempre, con i nomi nuovi e che cosa vogliono dire', () => {
        apri();
        const righe = w!.findAll('[data-funzione]');
        expect(righe.map((r) => r.attributes('data-funzione'))).toEqual(Object.keys(TUTTE_SPENTE));
        expect(righe.map((r) => testo(r.find('p')))).toEqual([
            'Aggiornamenti dal pannello',
            'Avviso della versione nuova',
            'Lavori da cron-job.org',
            'Pianificatore di chi gestisce l\'installazione',
            'Backup interni',
            'Archiviazione esterna',
            'Posta di chi gestisce l\'installazione',
        ]);
        expect(testo(righe[2])).toContain('Si cambia in «Automazione cloud».');
        expect(testo(righe[4])).toContain('Il programma crea i suoi backup, in «Backup e ripristino».');
        expect(testo(righe[6])).toContain('La PEC la imposta sempre lo studio.');
        expect(testo(w!.find('[data-testid="riquadro-funzioni"]'))).toContain('Si cambia da fuori, non da qui: la guida dice dove.');
    });

    test('lo stato in un badge squadrato: «Accesa» in verde, «Spenta» in grigio', () => {
        apri();
        const badge = (chiave: string) => w!.find(`[data-funzione="${chiave}"] [data-stato]`);
        expect(testo(badge('backup'))).toBe('Accesa');
        expect(badge('backup').classes()).toEqual(expect.arrayContaining(['rounded-md', 'text-emerald-700']));
        expect(badge('backup').attributes('data-accesa')).toBe('');
        expect(testo(badge('posta_dell_installazione'))).toBe('Spenta');
        expect(badge('posta_dell_installazione').classes()).toEqual(expect.arrayContaining(['rounded-md', 'text-slate-600']));
        expect(badge('posta_dell_installazione').attributes('data-accesa')).toBeUndefined();
    });

    test('una chiave che non arriva vale spenta', () => {
        apri({ funzioni: {} });
        expect(w!.findAll('[data-stato]').map((b) => testo(b))).toEqual(Array(7).fill('Spenta'));
    });

    test('le variabili non sono sulla pagina; la dichiarazione del controllo della versione nuova sì, solo quando è acceso', () => {
        apri();
        expect(w!.find('[data-testid="nota-controllo-versione"]').exists()).toBe(false);
        expect(w!.text()).not.toMatch(/[A-Z]{3,}_[A-Z_]+/);
        w!.unmount();
        apri({ funzioni: { ...TUTTE_SPENTE, controllo_versione_nuova: true } });
        const nota = w!.find('[data-funzione="controllo_versione_nuova"] [data-testid="nota-controllo-versione"]');
        expect(testo(nota)).toBe('impostazioni.installazione.controllo_versione_nuova_nota');
    });
});

describe('il sorgente segue lo standard delle pagine', () => {
    const template = SORGENTE.slice(SORGENTE.indexOf('<template>'));

    test('niente spaziatura fissa, maiuscole, pillole, testo sotto i 12 px', () => {
        expect(template).not.toMatch(/font-mono|<code\b/);
        expect(template).not.toMatch(/\buppercase\b/);
        expect(SORGENTE).not.toMatch(/rounded-full/);
        expect(SORGENTE).not.toMatch(/text-\[(?:[0-9]|1[01])px\]/);
    });

    test('i pulsanti sono quelli di 30 px delle altre impostazioni', () => {
        expect(SORGENTE).toContain('from \'@/components/impostazioni/caselle/classi\'');
        expect(template).toMatch(/data-azione="impostazioni" :class="PULSANTE_CHIARO"/);
        expect(template).toMatch(/data-azione="gestione-piano" :class="PULSANTE_CHIARO"/);
        expect(template).toMatch(/data-azione="guida" :class="PULSANTE_NERO"/);
    });
});
