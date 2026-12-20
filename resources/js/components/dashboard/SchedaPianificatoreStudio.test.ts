// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La scheda «Pianificatore» della dashboard (decisione 1053, bozza `docs/design/dashboard_pianificatore_*.jpg`): il riquadro del rimedio al posto
 * dell'avviso in cima, le quattro cifre, la mappa dei giri, l'anello degli esiti, i lavori uno per uno. I pulsanti piccoli (30 px, decisione 1050 (6)),
 * i badge con gli angoli `rounded-md`, i collegamenti solo a chi gestisce le impostazioni. Le frasi: `schedaDelPianificatore.test.ts`; la voce nella
 * barra: `DashboardBarra.test.ts`.
 */
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import type { AvvisoPianificatore } from '@/lib/pianificatore/avvisoDelPianificatore';
import type { DatiSchedaPianificatore } from '@/lib/pianificatore/schedaDelPianificatore';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));

const SchedaPianificatoreStudio = (await import('./SchedaPianificatoreStudio.vue')).default;

const ADESSO = new Date(2026, 11, 6, 0, 41);
const iso = (d: Date) => d.toISOString();

beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(ADESSO);
});
afterEach(() => vi.useRealTimers());

const avviso = (a: Partial<AvvisoPianificatore> = {}): AvvisoPianificatore => ({
    tipo: 'fermo',
    dal: iso(new Date(2026, 11, 5, 18, 20)),
    lavori_in_attesa: 12,
    rimedio: 'accendi_interno',
    puo_cambiare: true,
    link: '/impostazioni/generali#pianificatore-interno',
    comando: null,
    ...a,
});

function scheda(d: Partial<DatiSchedaPianificatore> = {}, stato: Partial<DatiSchedaPianificatore['stato']> = {}): DatiSchedaPianificatore {
    const ore: DatiSchedaPianificatore['ore'] = [];
    for (let t = new Date(2026, 10, 30).getTime(); t <= ADESSO.getTime(); t += 3_600_000) ore.push({ ora: iso(new Date(t)), giri: 60 });

    return {
        stato: {
            vivo: true,
            fermo: false,
            sorgente: 'system',
            ultimo_battito: iso(new Date(2026, 11, 6, 0, 40, 20)),
            ultima_sorgente: 'system',
            pianificatore_interno: false,
            arretrato: false,
            lavori_in_attesa: 0,
            lavoro_piu_vecchio: null,
            email_ferme: 2,
            email_ferme_dal: iso(new Date(2026, 11, 3, 10)),
            ...stato,
        },
        adesso: iso(ADESSO),
        registro_dal: iso(new Date(2026, 10, 30)),
        esiti_dal: iso(new Date(2026, 10, 30)),
        ore,
        esiti: { fatti: 176, recuperati: 4, saltati: 0, non_riusciti: 1 },
        ultimo_non_riuscito: { nome: 'check-updates', dovuto_il: iso(new Date(2026, 10, 28, 5)), messaggio: 'il server degli aggiornamenti non risponde' },
        recuperi: [],
        lavori: [
            { nome: 'pubblica-comunicazioni-programmate', frequenza: 'minuti', ogni_minuti: 1, ultima: iso(new Date(2026, 11, 6, 0, 41)), prossima: iso(new Date(2026, 11, 6, 0, 42)), esito: 'fatto' },
            { nome: 'check-updates', frequenza: 'giorno', ogni_minuti: null, ultima: iso(new Date(2026, 11, 5, 5, 40)), prossima: iso(new Date(2026, 11, 6, 5)), esito: 'recuperato' },
        ],
        puo_cambiare: true,
        link_automazione: '/impostazioni/cron',
        link_registri: '/impostazioni/logs',
        ...d,
    };
}

function monta(props: { scheda?: DatiSchedaPianificatore; avviso?: AvvisoPianificatore | null }) {
    return mount(SchedaPianificatoreStudio, {
        props,
        global: { stubs: { PianificatoreFermoGuide: { props: ['open', 'comando', 'rimedio'], template: '<div data-guida :data-open="open" :data-rimedio="rimedio" />' } } },
    });
}

describe('il riquadro del rimedio', () => {
    test('fermo: rosso, «Il pianificatore è fermo da ieri alle 18:20», la frase dell\'avviso, i due pulsanti da 30 px', async () => {
        const w = monta({ avviso: avviso() });
        const riquadro = w.get('[data-rimedio-pianificatore]');

        expect(riquadro.classes()).toEqual(expect.arrayContaining(['border-rose-200', 'bg-rose-50']));
        expect(w.get('[data-rimedio-titolo]').text()).toBe('Il pianificatore è fermo da ieri alle 18:20');
        expect(riquadro.text()).toContain("Le scadenze e i promemoria F24 non arrivano in «Da fare» e le email restano in coda.");
        expect(riquadro.text()).toContain('basta accendere il pianificatore interno: non serve nessun cron');

        const rimedio = w.get('[data-azione="rimedio-pianificatore"]');
        expect(rimedio.text()).toBe('Accendi il pianificatore interno');
        expect(rimedio.attributes('href')).toBe('/impostazioni/generali#pianificatore-interno');
        expect(rimedio.classes()).toEqual(expect.arrayContaining(['h-[30px]', 'bg-neutral-950', 'text-white']));

        const guida = w.get('[data-azione="che-cosa-vuol-dire"]');
        expect(guida.classes()).toContain('h-[30px]');
        await guida.trigger('click');
        expect(w.get('[data-guida]').attributes('data-open')).toBe('true');
    });

    test('lavori in attesa: in ambra, con il titolo dell\'avviso; «Mostra la riga da aggiungere» apre la guida con il rimedio', async () => {
        const w = monta({ avviso: avviso({ tipo: 'arretrato', rimedio: 'seconda_riga', link: null, comando: '* * * * * php artisan queue:work' }) });

        expect(w.get('[data-rimedio-pianificatore]').classes()).toEqual(expect.arrayContaining(['border-amber-200', 'bg-amber-50']));
        expect(w.get('[data-rimedio-titolo]').text()).toBe('12 lavori in attesa da ieri, 18:20');
        const rimedio = w.get('[data-azione="rimedio-pianificatore"]');
        expect(rimedio.text()).toBe('Mostra la riga da aggiungere');
        await rimedio.trigger('click');
        expect(w.get('[data-guida]').attributes('data-open')).toBe('true');
        expect(w.get('[data-guida]').attributes('data-rimedio')).toBe('seconda_riga');
        // Il testo si allarga e lascia i pulsanti a destra.
        expect(w.get('[data-rimedio-testo]').classes()).toEqual(expect.arrayContaining(['flex-1', 'basis-80']));
    });

    test('con il pianificatore interno: grigio, «Non devi fare niente», solo «Che cosa vuol dire» (decisione 1207)', () => {
        const w = monta({ avviso: avviso({ tipo: 'arretrato', rimedio: 'alle_richieste', link: null }) });
        const riquadro = w.get('[data-rimedio-pianificatore]');

        expect(riquadro.attributes('data-tono')).toBe('neutro');
        expect(riquadro.classes()).toEqual(expect.arrayContaining(['border-border', 'bg-muted/40']));
        expect(riquadro.classes()).not.toContain('bg-amber-50');
        expect(riquadro.text()).toContain('Non devi fare niente');
        expect(w.find('[data-azione="rimedio-pianificatore"]').exists()).toBe(false);
        expect(w.find('[data-azione="che-cosa-vuol-dire"]').exists()).toBe(true);
    });

    test('chi non gestisce le impostazioni legge «Avvisa l\'amministratore dello studio», senza pulsanti; quando tutto gira il riquadro non c\'è', () => {
        const w = monta({ avviso: avviso({ puo_cambiare: false, link: null }) });

        expect(w.get('[data-rimedio-pianificatore]').text()).toContain("Avvisa l'amministratore dello studio");
        expect(w.findAll('button, a')).toHaveLength(0);
        expect(monta({ avviso: null, scheda: scheda() }).find('[data-rimedio-pianificatore]').exists()).toBe(false);
    });
});

describe('le cifre, la mappa, l\'anello, i lavori', () => {
    test('mentre la prop differita arriva: l\'icona degli elenchi, senza riquadri grigi (decisione 1446), e il rimedio è già lì', () => {
        const w = monta({ avviso: avviso() });

        expect(w.find('[data-caricamento-pianificatore]').exists()).toBe(true);
        expect(w.find('.animate-pulse').exists()).toBe(false);
        expect(w.findComponent({ name: 'AttesaDellaScheda' }).props('frase')).toBe('Carico il registro dei giri…');
        expect(w.find('[data-rimedio-pianificatore]').exists()).toBe(true);
        expect(w.find('[data-cifra]').exists()).toBe(false);
    });

    test('le quattro cifre quando gira: il pallino verde, il piede «Automazione cloud» e «Registri» per le email ferme', () => {
        const w = monta({ scheda: scheda() });

        expect(w.findAll('[data-cifra]').map((c) => c.attributes('data-cifra'))).toEqual(['stato', 'ultimoGiro', 'lavori', 'email']);
        expect(w.get('[data-cifra="stato"] [data-valore]').text()).toBe('Gira');
        expect(w.get('[data-pallino-stato]').classes()).toContain('bg-emerald-500');
        expect(w.get('[data-cifra="stato"] [data-sotto]').text()).toBe('lo fa girare il cron del server');
        expect(w.get('[data-piede="stato"]').text()).toBe('Automazione cloud');
        expect(w.get('[data-piede="stato"]').attributes('href')).toBe('/impostazioni/cron');
        expect(w.get('[data-cifra="lavori"] [data-valore]').classes()).toContain('text-muted-foreground');
        expect(w.get('[data-piede="email"]').attributes('href')).toBe('/impostazioni/logs');
    });

    test('fermo: «Fermo» in rosso e il piede con il rimedio; chi non gestisce le impostazioni non ha i piedi', () => {
        const fermo = scheda({}, { fermo: true, vivo: false, sorgente: null, ultimo_battito: iso(new Date(2026, 11, 5, 18, 20)) });
        const w = monta({ scheda: fermo, avviso: avviso() });

        expect(w.get('[data-cifra="stato"] [data-valore]').text()).toBe('Fermo');
        expect(w.get('[data-cifra="stato"] [data-valore]').classes()).toContain('text-rose-600');
        expect(w.get('[data-pallino-stato]').classes()).toContain('bg-rose-500');
        expect(w.get('[data-piede="stato"]').text()).toBe('Accendi il pianificatore interno');

        const altro = monta({ scheda: { ...fermo, puo_cambiare: false, link_automazione: null, link_registri: null }, avviso: avviso({ puo_cambiare: false, link: null }) });
        expect(altro.find('[data-piede]').exists()).toBe(false);
    });

    test('nessun piede senza il permesso, anche se arrivasse un collegamento; «Registri» solo con email ferme', () => {
        expect(monta({ scheda: scheda({ puo_cambiare: false }) }).find('[data-piede="stato"]').exists()).toBe(false);
        expect(monta({ scheda: scheda({}, { email_ferme: 0, email_ferme_dal: null }) }).find('[data-piede="email"]').exists()).toBe(false);
    });

    test('la mappa: 7 giorni da 24 quadretti, «145 ore su 145», la frase sotto', () => {
        const w = monta({ scheda: scheda() });

        expect(w.findAll('[data-giorno]')).toHaveLength(7);
        expect(w.findAll('[data-ora]')).toHaveLength(7 * 24);
        expect(w.get('[data-ore-con-giri]').text()).toBe('145 ore su 145');
        expect(w.get('[data-frase-mappa]').text()).toBe('Negli ultimi 7 giorni non si è mai fermato.');
    });

    test('con il pianificatore interno (decisione 1208): le ore senza giri in grigio, «ore con il programma aperto», la legenda «Programma aperto» e «Programma chiuso»', () => {
        const base = scheda({}, { pianificatore_interno: true, sorgente: 'richiesta', ultima_sorgente: 'richiesta' });
        // Aperto solo dalle 9 alle 12 di ogni giorno: le altre ore senza giri.
        const ore = base.ore.filter((r) => [9, 10, 11, 12].includes(new Date(r.ora).getHours())).map((r) => ({ ...r, giri: 3 }));
        const w = monta({ scheda: { ...base, ore } });

        expect(w.get('[data-sottotitolo-mappa]').text()).toBe('Un quadretto per ora: verde quando il programma era aperto');
        expect(w.get('[data-ore-con-giri]').text()).toBe('24 ore con il programma aperto');
        expect(w.find('[data-ora="fermo"]').exists()).toBe(false);
        expect(w.find('[data-ora="parte"]').exists()).toBe(false);
        expect(w.findAll('[data-ora="pieno"]')).toHaveLength(24);
        expect(w.get('[data-ora="chiuso"]').attributes('style')).toContain('rgb(226, 232, 240)');
        expect(w.get('[data-legenda-mappa="alle-richieste"]').text()).toBe('Programma apertoProgramma chiuso');
        expect(w.find('[data-legenda-mappa="cron"]').exists()).toBe(false);
        expect(w.get('[data-frase-mappa]').text()).toContain('Con il pianificatore interno gira solo a programma aperto, ed è normale.');

        // Con il cron la mappa resta com'è.
        const conIlCron = monta({ scheda: scheda() });
        expect(conIlCron.get('[data-sottotitolo-mappa]').text()).toBe('Un quadretto per ora: verde se il pianificatore ha girato');
        expect(conIlCron.find('[data-legenda-mappa="cron"]').exists()).toBe(true);
    });

    test('l\'anello: un arco per voce, il 99% al centro, la frase con l\'ultimo non riuscito', () => {
        const w = monta({ scheda: scheda() });

        expect(w.findAll('[data-arco]').map((a) => a.attributes('data-arco'))).toEqual(['fatti', 'recuperati', 'non_riusciti']);
        expect(w.get('[data-riusciti]').text()).toBe('99%');
        expect(w.findAll('[data-voce-esito]')).toHaveLength(3);
        expect(w.get('[data-frase-anello]').text()).toContain('il controllo degli aggiornamenti del 28/11 alle 05:00');
    });

    test('i lavori: una riga per lavoro, i badge con gli angoli piccoli, la nota su «Recuperato»', () => {
        const w = monta({ scheda: scheda() });
        const righe = w.findAll('[data-lavoro]');

        expect(righe.map((r) => r.attributes('data-lavoro'))).toEqual(['pubblica-comunicazioni-programmate', 'check-updates']);
        expect(righe[1].text()).toContain('Controllo degli aggiornamenti');
        expect(righe[1].text()).toContain('ogni giorno alle 05:00');
        const badge = righe[1].get('[data-esito]');
        expect(badge.text()).toBe('Recuperato');
        expect(badge.classes()).toContain('rounded-md');
        expect(w.findAll('[data-esito]').every((b) => !b.classes().includes('rounded-full'))).toBe(true);
        expect(w.get('[data-nota-lavori]').text()).toContain('«Recuperato»');
    });

    test('niente carattere a spaziatura fissa, niente maiuscolo, niente testo sotto i 12 px', () => {
        const html = monta({ scheda: scheda(), avviso: avviso() }).html();

        expect(html).not.toContain('font-mono');
        expect(html).not.toContain('uppercase');
        expect(html).not.toMatch(/text-\[(\d|1[01])(\.\d+)?px\]/);
        expect(html).not.toContain('text-[10');
    });
});
