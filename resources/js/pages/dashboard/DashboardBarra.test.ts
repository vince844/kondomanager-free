// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La barra delle schede nella dashboard dello studio (Coda 834): una card con le voci sottolineate al posto della
 * fascia nera. Il pallino della vista predefinita resta nero e grigio (nel tema scuro il nero diventa bianco), il
 * pulsante che toglie il filtro del condominio resta a destra, le card di newsletter e Patreon restano e si chiudono.
 * Il caricamento delle schede e la vista salvata: `DashboardPreferenze.test.ts`.
 *
 * La quinta voce, «Pianificatore» (decisione 1053): il badge «Fermo» (o «In attesa») sulla voce al posto dell'avviso in cima alla pagina, la scheda
 * caricata a richiesta, nessun pallino (non è una vista predefinita). La scheda: `SchedaPianificatoreStudio.test.ts`.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { shallowMount, type DOMWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';
import type { StatisticheStudio } from '@/lib/dashboard/statisticheStudio';
import { useMenuAmministratore } from '@/composables/useMenuAmministratore';
import { cronologia } from '@/test/cronologiaFinta';
import BarraSchedeInBasso, { type VoceBarraInBasso } from '@/components/BarraSchedeInBasso.vue';

const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));
const routerMock = vi.hoisted(() => ({ reload: vi.fn(), get: vi.fn(), visit: vi.fn(), post: vi.fn() }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { template: '<a><slot /></a>' },
    InfiniteScroll: { template: '<div><slot /></div>' },
    usePage: () => pagina,
    useRemember: (await import('@/test/cronologiaFinta')).useRememberFinto,
    router: routerMock,
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (p: string) => `/admin/${p}`,
        generateRoute: (n: string) => `admin.${n}`,
        hasRole: () => true,
        hasPermission: () => true,
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const Dashboard = (await import('./Dashboard.vue')).default;

const VOCI = ['panoramica', 'finanze', 'scadenze', 'monitoraggio'] as const;

const statistiche: StatisticheStudio = {
    riepilogo: {
        emesso_cents: 100000,
        incassato_cents: 80000,
        tasso_riscossione: 80,
        insoluto_cents: 20000,
        posizioni_scadute: 1,
        scadute_oltre_6_mesi: 0,
        liquidita_cents: 150000,
        uscite_periodo_cents: 50000,
    },
    serie_mensile: [],
    condomini_salute: [],
    operativita: {
        f24_aperti_cents: 0,
        f24_aperti_count: 0,
        fatture_scadenza_30gg_cents: 0,
        fatture_scadenza_30gg_count: 0,
        segnalazioni_chiuse_30gg: 0,
        segnalazioni_totali_30gg: 0,
        assemblee_anno_tenute: 0,
        assemblee_anno_totali: 0,
        prossime_f24: [],
    },
};

interface Opzioni {
    condominioScelto?: number | null;
    senzaStatistiche?: boolean;
    conLeCard?: boolean;
    pianificatore?: Record<string, unknown> | null;
}

function monta({ condominioScelto = null, senzaStatistiche = false, conLeCard = false, pianificatore = null }: Opzioni = {}) {
    pagina.props = {
        auth: { user: { id: 1, email: 'studio@example.com', roles: ['amministratore'], permissions: [] } },
        inbox_count: 0,
        is_demo: !conLeCard,
        flash: {},
    };

    return shallowMount(Dashboard, {
        props: {
            stats: {
                total_condomini: 2,
                segnalazioni_aperte: 0,
                scadenze_imminenti: 0,
                storage: { used_bytes: 0, used_formatted: '0 B', total_files: 0 },
            },
            condomini: [{ id: 46, nome: 'Condominio Collaudo 46' }],
            condominio_scelto: condominioScelto,
            statistiche: senzaStatistiche ? undefined : statistiche,
            segnalazioni: [],
            comunicazioni: [],
            documenti: [],
            eventi: { total: 0, data: [] },
            pianificatore,
        },
        global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
    });
}

const avvisoDelPianificatore = (tipo: 'fermo' | 'arretrato') => ({
    tipo,
    dal: '2026-12-05T17:20:00Z',
    lavori_in_attesa: 12,
    rimedio: 'accendi_interno',
    puo_cambiare: true,
    link: '/impostazioni/generali#pianificatore-interno',
    comando: null,
});

const classi = (elemento: Pick<DOMWrapper<Element>, 'classes'>) => elemento.classes();

beforeEach(() => {
    window.localStorage.clear();
    cronologia.clear();
    routerMock.get.mockClear();
    routerMock.reload.mockClear();
    useMenuAmministratore().impostaVistaDashboard('panoramica');
});

describe('La barra delle schede — una card al posto della fascia nera', () => {
    test('è una card del tema, con il bordo e l\'ombra, senza fondo nero', () => {
        const barra = monta().get('[data-nav-dashboard]');

        expect(classi(barra)).toEqual(expect.arrayContaining(['rounded-xl', 'border', 'border-border', 'bg-card', 'shadow-sm']));
        expect(classi(barra)).not.toContain('bg-neutral-950');
        expect(classi(barra)).not.toContain('border-neutral-900');
        expect(classi(barra).some((c) => c.startsWith('dark:bg-neutral'))).toBe(false);
        // Dentro non resta niente della fascia nera: né la linguetta bianca né le scritte chiare.
        expect(barra.html()).not.toContain('text-neutral-300');
        expect(barra.html()).not.toContain('bg-white/10');
        expect(barra.findAll('.bg-white')).toHaveLength(0);
    });

    // Coda 1070: sul telefono cinque voci a capo prendevano tre righe. Dal tablet in su va a capo, com'era. Dalla tappa 9 della beta.5 sotto `md` le schede
    // stanno nella barra in basso (decisione 1464): la riga si vede da `md` in su, e resta una riga sola che, se serve, si scorre.
    test('la riga delle schede si vede da md in su; una riga sola che si scorre, e dal tablet in su va a capo', () => {
        const voci = monta().get('[data-nav-dashboard] [role="tablist"]');

        expect(classi(voci)).toEqual(expect.arrayContaining(['hidden', 'md:flex']));
        expect(classi(voci)).toEqual(expect.arrayContaining(['overflow-x-auto', 'sm:flex-wrap', 'sm:overflow-visible']));
        expect(classi(voci)).not.toContain('flex-wrap');
        for (const voce of voci.findAll('[data-voce-dashboard]')) expect(classi(voce)).toContain('shrink-0');
    });

    test('ha le cinque voci, nell\'ordine, ognuna con l\'icona: le quattro di prima e «Pianificatore» (decisione 1053)', () => {
        const voci = monta().findAll('[data-nav-dashboard] [role="tab"]');

        expect(voci.map((v) => v.text())).toEqual(['Panoramica', 'Finanze', 'Scadenze', 'Monitoraggio', 'Pianificatore']);
        for (const voce of voci) {
            expect(voce.element.children).toHaveLength(2);
            expect(classi(voce)).toContain('h-12');
        }
    });
});

describe('La barra delle schede — le voci sottolineate', () => {
    test('la voce aperta ha la linea sotto e il testo pieno, le altre il testo grigio', async () => {
        const w = monta();

        for (const aperta of VOCI) {
            await w.get(`[data-tab-dashboard="${aperta}"]`).trigger('click');
            for (const chiave of VOCI) {
                const voce = w.get(`[data-voce-dashboard="${chiave}"]`);
                expect(classi(voce)).toContain('border-b-2');
                expect(voce.find(`[data-tab-dashboard="${chiave}"]`).exists()).toBe(true);
                expect(classi(voce).some((c) => c.startsWith('rounded') || c.startsWith('bg-'))).toBe(false);
                if (chiave === aperta) {
                    expect(classi(voce)).toEqual(expect.arrayContaining(['border-foreground', 'text-foreground', 'font-semibold']));
                    expect(classi(voce)).not.toContain('border-transparent');
                } else {
                    expect(classi(voce)).toEqual(expect.arrayContaining(['border-transparent', 'text-muted-foreground', 'font-medium', 'hover:text-foreground']));
                    expect(classi(voce)).not.toContain('border-foreground');
                }
            }
        }
    });
});

describe('La barra delle schede — il pallino della vista predefinita, nero e grigio', () => {
    test('sulla voce aperta, dentro la sua sottolineatura, e sempre sulla vista predefinita (decisione 1054)', async () => {
        const w = monta();
        await w.get('[data-tab-dashboard="finanze"]').trigger('click');

        expect(w.findAll('[data-azione="imposta-vista-predefinita"]')).toHaveLength(2);
        expect(w.get('[data-voce-dashboard="finanze"] [data-azione="imposta-vista-predefinita"]').attributes('data-predefinita')).toBe('no');
        // La predefinita, chiusa, tiene il suo pallino nero.
        const predefinita = w.get('[data-voce-dashboard="panoramica"] [data-azione="imposta-vista-predefinita"]');
        expect(predefinita.attributes('data-predefinita')).toBe('si');
        expect(classi(predefinita.get('[data-pallino-predefinita]'))).toEqual(expect.arrayContaining(['bg-neutral-950', 'dark:bg-white']));
        expect(w.get('[data-voce-dashboard="panoramica"]').find('[data-posto-pallino]').exists()).toBe(false);
    });

    test('scelta un\'altra predefinita, il pallino nero passa a lei e la vecchia torna al posto vuoto', async () => {
        const w = monta();
        await w.get('[data-tab-dashboard="scadenze"]').trigger('click');
        await w.get('[data-voce-dashboard="scadenze"] [data-azione="imposta-vista-predefinita"]').trigger('click');
        await w.get('[data-tab-dashboard="finanze"]').trigger('click');

        expect(w.get('[data-voce-dashboard="scadenze"] [data-azione="imposta-vista-predefinita"]').attributes('data-predefinita')).toBe('si');
        expect(w.get('[data-voce-dashboard="panoramica"]').find('[data-azione="imposta-vista-predefinita"]').exists()).toBe(false);
        expect(w.get('[data-voce-dashboard="panoramica"]').find('[data-posto-pallino]').exists()).toBe(true);
    });

    test('pieno e nero sulla vista predefinita (bianco nel tema scuro)', () => {
        const pallino = monta().get('[data-pallino-predefinita]');

        expect(classi(pallino)).toEqual(expect.arrayContaining(['bg-neutral-950', 'dark:bg-white']));
        expect(classi(pallino)).not.toContain('border-neutral-400');
    });

    test('cerchietto grigio sulle altre, che si scurisce al passaggio del mouse', async () => {
        const w = monta();
        await w.get('[data-tab-dashboard="finanze"]').trigger('click');
        const pallino = w.get('[data-voce-dashboard="finanze"] [data-pallino-predefinita]');

        expect(classi(pallino)).toEqual(
            expect.arrayContaining(['border-[1.5px]', 'border-neutral-400', 'hover:border-neutral-950', 'dark:hover:border-white']),
        );
        expect(classi(pallino)).not.toContain('bg-neutral-950');
        expect(classi(pallino)).not.toContain('dark:bg-white');
    });

    test('il suo pulsante non manda moduli e si vede quando lo si raggiunge da tastiera', () => {
        const pulsante = monta().get('[data-azione="imposta-vista-predefinita"]');

        expect(pulsante.attributes('type')).toBe('button');
        expect(classi(pulsante)).toContain('focus-visible:ring-2');
    });
});

describe('La barra delle schede — aprendo una voce le altre non si spostano', () => {
    test('la scritta di ogni voce è larga come in grassetto, aperta o chiusa; la copia in grassetto non si legge', async () => {
        const w = monta();
        const etichette = { panoramica: 'Panoramica', finanze: 'Finanze', scadenze: 'Scadenze', monitoraggio: 'Monitoraggio', pianificatore: 'Pianificatore' };

        for (const aperta of [...VOCI, 'pianificatore'] as const) {
            await w.get(`[data-tab-dashboard="${aperta}"]`).trigger('click');
            for (const [chiave, etichetta] of Object.entries(etichette)) {
                const scritta = w.get(`[data-tab-dashboard="${chiave}"] [data-testo]`);
                expect(scritta.attributes('data-testo')).toBe(etichetta);
                expect(scritta.text()).toBe(etichetta);
                expect(classi(scritta)).toEqual(
                    expect.arrayContaining(['inline-flex', 'flex-col', 'after:invisible', 'after:h-0', 'after:font-semibold', 'after:content-[attr(data-testo)]']),
                );
            }
        }
    });

    test('il posto del pallino resta sulle voci chiuse, grande come il pallino; «Pianificatore» non ne ha mai', async () => {
        const w = monta();

        for (const aperta of [...VOCI, 'pianificatore'] as const) {
            await w.get(`[data-tab-dashboard="${aperta}"]`).trigger('click');
            for (const chiave of VOCI) {
                const voce = w.get(`[data-voce-dashboard="${chiave}"]`);
                const pallino = voce.find('[data-azione="imposta-vista-predefinita"]');
                const posto = voce.find('[data-posto-pallino]');
                // La predefinita qui è la Panoramica: il suo pallino resta anche da chiusa.
                const conPallino = chiave === aperta || chiave === 'panoramica';
                expect(pallino.exists()).toBe(conPallino);
                expect(posto.exists()).toBe(!conPallino);
                if (conPallino) expect(classi(pallino)).toContain('size-4');
                else {
                    expect(classi(posto)).toEqual(expect.arrayContaining(['size-4', 'shrink-0']));
                    expect(posto.attributes('aria-hidden')).toBe('true');
                }
            }
            const pianificatore = w.get('[data-voce-dashboard="pianificatore"]');
            expect(pianificatore.find('[data-posto-pallino]').exists()).toBe(false);
            expect(pianificatore.find('[data-azione="imposta-vista-predefinita"]').exists()).toBe(false);
        }
    });
});

describe('La dashboard senza il titolo a video (decisione 924)', () => {
    test('il titolo resta solo per chi legge con lo schermo; «Pannello di controllo» non c\'è più', () => {
        const w = monta();

        expect(w.get('h1').text()).toBe('Dashboard dello studio');
        expect(classi(w.get('h1'))).toContain('sr-only');
        expect(w.text()).not.toContain('Pannello di controllo');
    });

    test('con un condominio scelto il titolo nascosto ha il suo nome', () => {
        expect(classi(monta({ condominioScelto: 46 }).get('h1'))).toContain('sr-only');
    });
});

describe('La barra delle schede — tornando indietro si ritrova la scheda lasciata (useRemember di Inertia)', () => {
    const aperta = (w: ReturnType<typeof monta>) => w.findAll('[role="tab"]').find((t) => t.attributes('aria-selected') === 'true')?.attributes('data-tab-dashboard');

    test('aperte le scadenze, la pagina montata di nuovo riapre le scadenze, non la vista predefinita', async () => {
        const prima = monta();
        expect(aperta(prima)).toBe('panoramica');
        await prima.get('[data-tab-dashboard="scadenze"]').trigger('click');
        prima.unmount();

        expect(aperta(monta())).toBe('scadenze');
    });

    test('senza le statistiche si apre la Panoramica anche con una scheda da ritrovare', () => {
        cronologia.set('dashboard:scheda', { scheda: 'scadenze' });

        expect(monta({ senzaStatistiche: true }).find('[data-tab-dashboard="scadenze"]').exists()).toBe(false);
        expect(cronologia.get('dashboard:scheda')).toEqual({ scheda: 'panoramica' });
    });
});

describe('La barra delle schede — il filtro del condominio', () => {
    test('«Filtro attivo → Mostra tutti» resta a destra nella barra, chiaro con il bordo, e toglie il filtro', async () => {
        const barra = monta({ condominioScelto: 46 }).get('[data-nav-dashboard]');
        const pulsante = barra.get('[data-azione="rimuovi-filtro-condominio"]');

        expect(pulsante.text()).toContain('Filtro attivo → Mostra tutti');
        expect(pulsante.attributes('type')).toBe('button');
        // Il bordo che si vede nel tema chiaro; nello scuro il fondo grigio, che lo distingue dal testo (decisione 962 (2), `PulsantiChiariECampi.test.ts`).
        expect(classi(pulsante)).toEqual(
            expect.arrayContaining(['h-[30px]', 'border', 'border-neutral-300', 'dark:border-neutral-700', 'dark:bg-neutral-800', 'bg-card', 'text-foreground', 'hover:bg-muted']),
        );
        expect(classi(pulsante)).not.toContain('border-border');
        expect(classi(pulsante)).not.toContain('text-white');
        expect(pulsante.element.parentElement?.classList.contains('ml-auto')).toBe(true);

        await pulsante.trigger('click');
        expect(routerMock.get).toHaveBeenCalledWith('/admin.dashboard', {}, expect.anything());
    });

    test('«Action inbox» in alto a destra è alto 30 pixel, come gli altri pulsanti (decisione 1056)', () => {
        const inbox = monta().get('[data-azione="apri-action-inbox"]');

        expect(classi(inbox)).toContain('h-[30px]');
        expect(classi(inbox)).not.toContain('h-9');
    });

    test('senza le statistiche la barra tiene solo il pulsante del filtro, e senza filtro non c\'è', () => {
        const soloFiltro = monta({ senzaStatistiche: true, condominioScelto: 46 });

        expect(soloFiltro.find('[data-nav-dashboard] [role="tablist"]').exists()).toBe(false);
        expect(soloFiltro.find('[data-nav-dashboard] [data-azione="rimuovi-filtro-condominio"]').exists()).toBe(true);
        expect(monta({ senzaStatistiche: true }).find('[data-nav-dashboard]').exists()).toBe(false);
    });
});

describe('La barra delle schede — le card di newsletter e Patreon restano', () => {
    const NEWSLETTER = '[aria-label="Chiudi avviso newsletter"]';
    const PATREON = '[aria-label="Chiudi avviso Patreon"]';

    test('sul telefono i due riquadri promozionali vanno in fondo, dal tablet in su restano sopra la barra', async () => {
        const pagina = monta({ conLeCard: true });
        await nextTick();
        const riquadri = pagina.find('[data-riquadri-promozionali]');

        expect(riquadri.exists()).toBe(true);
        expect(classi(riquadri)).toEqual(expect.arrayContaining(['order-last', 'sm:order-none']));
        expect((riquadri.element.parentElement as HTMLElement).classList.contains('flex-col')).toBe(true);
    });

    test('stanno sopra la barra e si chiudono con la ×; la barra resta', async () => {
        const w = monta({ conLeCard: true });
        await nextTick();

        const barra = w.get('[data-nav-dashboard]').element;
        for (const chiudi of [NEWSLETTER, PATREON]) {
            const posizione = w.get(chiudi).element.compareDocumentPosition(barra);
            expect(posizione & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
        }

        await w.get(NEWSLETTER).trigger('click');
        await w.get(PATREON).trigger('click');

        expect(w.find(NEWSLETTER).exists()).toBe(false);
        expect(w.find(PATREON).exists()).toBe(false);
        expect(w.find('[data-nav-dashboard]').exists()).toBe(true);
        expect(window.localStorage.getItem('hide_kondomanager_newsletter_until')).not.toBeNull();
        expect(window.localStorage.getItem('hide_kondomanager_patreon_until')).not.toBeNull();
    });
});

describe('La barra delle schede — la voce «Pianificatore» (decisione 1053)', () => {
    test('quando gira la voce non ha pallino; quando è fermo un pallino rosso sull\'angolo dell\'orologio, come la campanella (decisione 1455)', async () => {
        expect(monta().find('[data-badge-pianificatore]').exists()).toBe(false);

        const w = monta({ pianificatore: avvisoDelPianificatore('fermo') });
        const voce = w.get('[data-tab-dashboard="pianificatore"]');
        const pallino = voce.get('[data-badge-pianificatore]');

        // Nessuna parola e nessun riquadro: il pallino, con la frase per il mouse e per chi usa un lettore di schermo.
        expect(pallino.text()).toBe('');
        expect(voce.text()).not.toContain('Fermo');
        expect(classi(pallino)).toEqual(expect.arrayContaining(['absolute', '-top-0.5', '-right-0.5', 'size-1.5', 'rounded-full', 'bg-rose-500']));
        expect(classi(pallino).some((c) => c.startsWith('border'))).toBe(false);
        expect(pallino.attributes('title')).toBe('Il pianificatore è fermo');
        expect(pallino.attributes('aria-label')).toBe('Il pianificatore è fermo');
        expect(pallino.attributes('role')).toBe('img');
        // Sull'icona: il genitore del pallino tiene l'orologio, non il nome della voce.
        expect(pallino.element.parentElement!.querySelector('svg, timer-stub, [class*="size-4"]')).not.toBeNull();
        expect(pallino.element.parentElement!.textContent?.trim()).toBe('');

        await pallino.trigger('click');
        expect(voce.attributes('aria-selected')).toBe('true');
    });

    test('con i lavori in attesa che non partono il pallino è giallo, «Il pianificatore è in attesa»', () => {
        const pallino = monta({ pianificatore: avvisoDelPianificatore('arretrato') }).get('[data-badge-pianificatore]');

        expect(pallino.text()).toBe('');
        expect(classi(pallino)).toContain('bg-amber-500');
        expect(pallino.attributes('aria-label')).toBe('Il pianificatore è in attesa');
        expect(pallino.attributes('title')).toBe('Il pianificatore è in attesa');
    });

    test('con la barra l\'avviso in cima alla pagina non c\'è più: lo dicono il badge e la scheda', async () => {
        const { default: AvvisoPianificatore } = await import('@/components/dashboard/AvvisoPianificatore.vue');
        const w = monta({ pianificatore: avvisoDelPianificatore('fermo') });

        expect(w.findComponent(AvvisoPianificatore).exists()).toBe(false);
    });

    test('aperta, chiede al server solo la sua prop differita e passa alla scheda l\'avviso; non ha il pallino della vista predefinita', async () => {
        const { default: SchedaPianificatoreStudio } = await import('@/components/dashboard/SchedaPianificatoreStudio.vue');
        const avviso = avvisoDelPianificatore('fermo');
        const w = monta({ pianificatore: avviso });

        await w.get('[data-tab-dashboard="pianificatore"]').trigger('click');

        expect(routerMock.reload).toHaveBeenCalledWith(expect.objectContaining({ only: ['pianificatore_scheda'] }));
        const scheda = w.findComponent(SchedaPianificatoreStudio);
        expect(scheda.exists()).toBe(true);
        expect(scheda.props('avviso')).toEqual(avviso);
        expect(w.get('[data-voce-dashboard="pianificatore"]').find('[data-azione="imposta-vista-predefinita"]').exists()).toBe(false);
        // Resta solo il pallino nero della predefinita, sulla sua voce (decisione 1054).
        expect(w.findAll('[data-azione="imposta-vista-predefinita"]').map((p) => p.attributes('data-predefinita'))).toEqual(['si']);
        expect(useMenuAmministratore().vistaDashboard.value).toBe('panoramica');
    });
});

describe('Sul telefono le schede nella barra fissa in basso (decisione 1464)', () => {
    test('sotto md la riga delle schede non c\'è e le cinque voci stanno nella barra in basso; un tocco cambia scheda e porta la pagina in cima', async () => {
        const scorri = vi.spyOn(window, 'scrollTo').mockImplementation(() => undefined);
        const w = monta();
        // La card della riga si vede solo da md in su: senza il filtro del condominio, sul telefono non resta una card vuota.
        expect(classi(w.get('[data-nav-dashboard]'))).toEqual(expect.arrayContaining(['hidden', 'md:flex']));

        const barra = w.findComponent(BarraSchedeInBasso);
        expect(barra.exists()).toBe(true);
        expect(barra.props('schede')).toBe(true);
        const voci = () => barra.props('voci') as VoceBarraInBasso[];
        expect(voci().map((v) => v.titolo)).toEqual(['Panoramica', 'Finanze', 'Scadenze', 'Monitoraggio', 'Pianificatore']);
        expect(voci().every((v) => v.icona !== undefined)).toBe(true);
        expect(voci().filter((v) => v.attiva).map((v) => v.chiave)).toEqual(['panoramica']);

        barra.vm.$emit('scegli', 'scadenze');
        await nextTick();
        expect(w.get('[data-tab-dashboard="scadenze"]').attributes('aria-selected')).toBe('true');
        expect(voci().filter((v) => v.attiva).map((v) => v.chiave)).toEqual(['scadenze']);
        expect(scorri).toHaveBeenCalledWith({ top: 0, behavior: 'smooth' });

        // Un clic sulla riga di md in su cambia scheda e non sposta la pagina, com'era.
        scorri.mockClear();
        await w.get('[data-tab-dashboard="finanze"]').trigger('click');
        expect(scorri).not.toHaveBeenCalled();
        scorri.mockRestore();
    });

    test('con il filtro del condominio la card resta anche sul telefono, con il pulsante del filtro; senza le schede la barra in basso non c\'è', () => {
        expect(classi(monta({ condominioScelto: 46 }).get('[data-nav-dashboard]'))).toContain('flex');
        expect(classi(monta({ condominioScelto: 46 }).get('[data-nav-dashboard]'))).not.toContain('hidden');
        expect(monta({ senzaStatistiche: true }).findComponent(BarraSchedeInBasso).exists()).toBe(false);
    });
});
