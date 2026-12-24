// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Automazione cloud» nella grafica nuova, come le impostazioni generali e la posta. Le risposte di Vincenzo:
 *
 * - le parole nuove: «Fai partire i lavori da cron-job.org» con la «i» e la riga «Adesso: …», «L'indirizzo da dare a cron-job.org», la nota grigia
 *   sugli indirizzi accettati al posto del riquadro azzurro «Sicurezza IP attiva»;
 * - «Nuova chiave», un pulsante chiaro con la scritta, con la conferma in una finestra;
 * - niente «Storia»: in alto solo «‹ Impostazioni» e «Guida» nera;
 * - sotto cron-job.org, il pianificatore interno: com'è, con «Cambialo nelle impostazioni generali» (l'interruttore verrà qui con una rotta sua del
 *   server, nel core).
 *
 * Il server è quello di prima: l'interruttore manda `enabled` a `impostazioni.cron.update`, «Nuova chiave» manda a `impostazioni.cron.regenerate`.
 * Che cosa non copre: le card dello stato (`impostazioniCronStato.test.ts`); l'aspetto a video, guardato nel Chrome in chiaro, in scuro e a 390 pixel.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { reactive } from 'vue';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const mandate: { url: string; dati: Record<string, unknown> }[] = [];
const pagina = reactive({ props: { flash: {} as { message?: { type: string; message: string } } } });

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    useForm: (dati: Record<string, unknown>) => {
        // I dati che partono sono quelli del modulo al momento dell'invio.
        const modulo: Record<string, unknown> = reactive({ ...dati, processing: false,
            post: (url: string) => { mandate.push({ url, dati: Object.fromEntries(Object.keys(dati).map((k) => [k, modulo[k]])) }); } });

        return modulo;
    },
    router: { reload: vi.fn() },
    usePage: () => pagina,
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => ({ 'impostazioni.header.cron_settings_title': 'Automazione cloud (Cron esterno)', 'impostazioni.label.settings': 'Impostazioni',
        'impostazioni.dialogs.enable_external_scheduler_title': 'Fai partire i lavori da cron-job.org' } as Record<string, string>)[chiave] ?? chiave,
}));
vi.mock('@/components/ui/dialog', () => {
    const passa = (nome: string) => ({ name: nome, template: '<div><slot /></div>' });

    return {
        Dialog: { name: 'Dialog', props: ['open'], emits: ['update:open'], template: '<div v-if="open" class="finestra-finta"><slot /></div>' },
        DialogContent: passa('DialogContent'),
        DialogDescription: passa('DialogDescription'),
        DialogFooter: passa('DialogFooter'),
        DialogHeader: passa('DialogHeader'),
        DialogTitle: passa('DialogTitle'),
    };
});
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Pagina = (await import('./impostazioniCron.vue')).default;
const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');
const sorgente = leggi('resources/js/pages/impostazioni/impostazioniCron.vue');

const INDIRIZZO = 'https://condominio.studiocosta.it/system/run-scheduler?token=d1a85905-5774-4383-a707-cbb45b627eda';

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; mandate.length = 0; pagina.props.flash = {}; vi.useRealTimers(); });

function monta(acceso = true, interno = false) {
    w = mount(Pagina, {
        attachTo: document.body,
        props: { enabled: acceso, webhookUrl: acceso ? INDIRIZZO : null, allowedIps: [], lastHeartbeat: null, lastHeartbeatSource: null,
            stato: { vivo: false, lavori_in_attesa: 0, email_ferme: 0, pianificatore_interno: interno } } as never,
        global: {
            stubs: {
                AppLayout: { template: '<div><slot /></div>' },
                CronSetupGuide: { props: ['open'], template: '<div data-testid="guida" :data-open="String(open)" />' },
                Switch: { name: 'Switch', props: ['modelValue', 'size', 'disabled'], emits: ['update:modelValue'],
                    template: '<button type="button" role="switch" :data-size="size" :aria-checked="String(modelValue)" @click="$emit(\'update:modelValue\', !modelValue)" />' },
            },
        },
    });

    return w;
}

const testo = (el: { text: () => string }) => el.text().replace(/\s+/g, ' ').trim();

describe('in alto', () => {
    test('«‹ Impostazioni» a sinistra, «Guida» nera per ultima, niente «Storia»; il titolo solo per chi legge lo schermo', async () => {
        const p = monta();
        const azioni = p.findAll('[data-azione]').map((a) => a.attributes('data-azione'));
        expect(azioni[0]).toBe('impostazioni');
        expect(p.find('[data-azione="impostazioni"]').attributes('href')).toBe('/impostazioni');
        const guida = p.find('[data-azione="guida"]');
        expect(guida.text()).toBe('Guida');
        expect(guida.classes()).toContain('bg-neutral-950');
        expect(p.find('[data-testid="pulsante-storia"]').exists()).toBe(false);
        expect(sorgente).not.toContain('StoriaDellaScheda');
        expect(p.find('h1').classes()).toContain('sr-only');
        expect(p.find('[data-testid="guida"]').attributes('data-open')).toBe('false');
        await guida.trigger('click');
        expect(p.find('[data-testid="guida"]').attributes('data-open')).toBe('true');
    });

    test('le tre card nel riquadro bianco; «Fermo» in ambra, lo zero in grigio', () => {
        const p = monta();
        const card = p.findAll('[data-testid="stato-del-pianificatore"] [data-card]');
        expect(card.length).toBe(3);
        for (const c of card) expect(c.classes()).toEqual(expect.arrayContaining(['rounded-xl', 'border-border', 'bg-card']));
        expect(p.find('[data-card="pianificatore"] [data-valore]').text()).toBe('Fermo');
        expect(p.find('[data-card="pianificatore"] [data-valore]').classes()).toContain('text-amber-700');
        expect(p.find('[data-card="lavori"] [data-valore]').classes()).toContain('text-muted-foreground');
    });
});

describe('la riga di cron-job.org', () => {
    test('il titolo con la «i», l\'interruttore piccolo in alto a destra, e «Adesso: …» sotto, a tutta larghezza', () => {
        const p = monta();
        const riga = p.find('[data-riga="cron-esterno"]');
        expect(testo(riga.find('label'))).toBe('Fai partire i lavori da cron-job.org');
        expect(riga.find('[data-testid="info-cron-esterno"]').exists()).toBe(true);
        expect(riga.find('[role="switch"]').attributes('data-size')).toBe('sm');
        // «Adesso» è figlia della riga, non della colonna del titolo: va sotto anche l'interruttore.
        const adesso = riga.find('[data-testid="adesso-cron-esterno"]');
        expect(adesso.element.parentElement).toBe(riga.element);
        expect(testo(adesso)).toBe('Adesso: acceso. Il programma risponde all\'indirizzo segreto qui sotto, se a chiamarlo è cron-job.org.');
    });

    test('al clic l\'interruttore manda `enabled` alla rotta di sempre, e «Adesso» cambia subito', async () => {
        const p = monta();
        await p.find('[data-riga="cron-esterno"] [role="switch"]').trigger('click');
        expect(mandate).toEqual([{ url: '/impostazioni.cron.update', dati: { enabled: false } }]);
        expect(testo(p.find('[data-testid="adesso-cron-esterno"]'))).toBe('Adesso: spento. L\'indirizzo segreto non risponde.');
    });

    test('spento: niente indirizzo segreto; la nota sugli indirizzi accettati resta', () => {
        const p = monta(false);
        expect(p.find('[data-riga="indirizzo-segreto"]').exists()).toBe(false);
        expect(testo(p.find('[data-testid="adesso-cron-esterno"]'))).toBe('Adesso: spento. L\'indirizzo segreto non risponde.');
        expect(p.find('[data-testid="nota-indirizzi"]').exists()).toBe(true);
    });
});

describe('l\'indirizzo segreto', () => {
    test('il titolo con il badge «Segreto», il campo da leggere, «Copia» e «Nuova chiave» chiari, alti 30 px', () => {
        const p = monta();
        const riga = p.find('[data-riga="indirizzo-segreto"]');
        expect(testo(riga.find('label'))).toBe('L\'indirizzo da dare a cron-job.org');
        const badge = riga.find('[data-testid="badge-segreto"]');
        expect(badge.text()).toBe('Segreto');
        expect(badge.classes()).toContain('rounded-md');
        const campo = riga.find('input');
        expect((campo.element as HTMLInputElement).value).toBe(INDIRIZZO);
        expect(campo.attributes('readonly')).toBeDefined();
        for (const azione of ['copia-indirizzo', 'nuova-chiave']) {
            const pulsante = riga.find(`[data-azione="${azione}"]`);
            expect(pulsante.classes(), azione).toEqual(expect.arrayContaining(['h-[30px]', 'bg-card']));
            expect(pulsante.classes(), azione).not.toContain('bg-red-600');
        }
        expect(testo(riga.find('[data-azione="nuova-chiave"]'))).toBe('Nuova chiave');
    });

    test('«Copia» copia l\'indirizzo e per due secondi dice «Copiato»', async () => {
        vi.useFakeTimers();
        const scrivi = vi.fn();
        Object.defineProperty(navigator, 'clipboard', { value: { writeText: scrivi }, configurable: true });
        const p = monta();
        const copia = p.find('[data-azione="copia-indirizzo"]');
        expect(testo(copia)).toBe('Copia');
        await copia.trigger('click');
        expect(scrivi).toHaveBeenCalledWith(INDIRIZZO);
        expect(testo(copia)).toBe('Copiato');
        vi.advanceTimersByTime(2000);
        await flushPromises();
        expect(testo(copia)).toBe('Copia');
    });

    test('«Nuova chiave» chiede conferma: «Annulla» non manda niente, «Crea la chiave nuova» manda alla rotta di sempre', async () => {
        const p = monta();
        expect(p.find('[data-testid="finestra-nuova-chiave"]').exists()).toBe(false);
        await p.find('[data-azione="nuova-chiave"]').trigger('click');
        const finestra = p.find('[data-testid="finestra-nuova-chiave"]');
        expect(testo(finestra)).toContain('L\'indirizzo segreto di adesso smette di funzionare.');
        await finestra.findAll('button').find((b) => b.text() === 'Annulla')!.trigger('click');
        expect(p.find('[data-testid="finestra-nuova-chiave"]').exists()).toBe(false);
        expect(mandate).toEqual([]);

        await p.find('[data-azione="nuova-chiave"]').trigger('click');
        const conferma = p.find('[data-testid="conferma-nuova-chiave"]');
        expect(conferma.classes()).toContain('bg-neutral-950');
        expect(testo(conferma)).toBe('Crea la chiave nuova');
        await conferma.trigger('click');
        expect(mandate.map((m) => m.url)).toEqual(['/impostazioni.cron.regenerate']);
        expect(p.find('[data-testid="finestra-nuova-chiave"]').exists()).toBe(false);
    });
});

describe('il pianificatore interno', () => {
    test('sotto cron-job.org, com\'è e il collegamento alla sua riga delle generali; nessun interruttore', () => {
        const p = monta();
        const riquadri = p.findAll('section').map((s) => s.attributes('data-testid'));
        expect(riquadri).toEqual(['riquadro-cron-job', 'riquadro-pianificatore-interno']);
        const riquadro = p.find('[data-testid="riquadro-pianificatore-interno"]');
        expect(testo(riquadro.find('h2'))).toBe('Pianificatore interno');
        expect(riquadro.find('[role="switch"]').exists()).toBe(false);
        expect(testo(riquadro.find('[data-testid="adesso-pianificatore-interno"]'))).toBe('Adesso: spento. I lavori li fa partire il cron del server o cron-job.org.');
        const cambia = riquadro.find('[data-azione="cambia-pianificatore-interno"]');
        expect(cambia.attributes('href')).toBe('/impostazioni/generali#pianificatore-interno');
        expect(testo(cambia)).toBe('Cambialo nelle impostazioni generali');
        expect(cambia.classes()).toContain('h-[30px]');
    });

    test('acceso: «Adesso» lo dice', () => {
        const p = monta(false, true);
        expect(testo(p.find('[data-testid="adesso-pianificatore-interno"]'))).toBe('Adesso: acceso. I lavori partono mentre usi il programma, senza un cron.');
    });

    test('l\'ancora c\'è nelle impostazioni generali', () => {
        expect(leggi('resources/js/pages/impostazioni/impostazioniGenerali.vue')).toContain('id="pianificatore-interno"');
    });
});

describe('la nota e le regole della pagina', () => {
    test('la nota sugli indirizzi accettati è grigia, non azzurra', () => {
        const p = monta();
        const nota = p.find('[data-testid="nota-indirizzi"]');
        expect(testo(nota)).toBe('Il programma risponde solo agli indirizzi di cron-job.org: un altro sito che chiama l\'indirizzo segreto viene rifiutato.');
        expect(nota.classes()).toContain('bg-muted/50');
        expect(sorgente).not.toMatch(/\b(?:bg|text|border)-blue-/);
    });

    test('le parole di prima non ci sono più; niente spaziatura fissa, pillole, testo sotto i 12 px, «Salva»', () => {
        const p = monta();
        const tutto = testo(p);
        for (const vecchia of ['Abilita scheduler esterno', 'Webhook URL', 'Sicurezza IP attiva', 'Rigenera token']) expect(tutto).not.toContain(vecchia);
        // Dal file di lingua solo il nome dell'interruttore, che il passo dell'installazione cita uguale.
        expect(sorgente).not.toMatch(/enable_external_scheduler_description|webhook_url_|security_warning_|regenerate_token|copy_url/);
        expect(leggi('lang/it/impostazioni.php')).toContain('\'enable_external_scheduler_title\' => \'Fai partire i lavori da cron-job.org\',');
        expect(sorgente).not.toMatch(/font-mono|rounded-full|text-\[(?:[0-9]|1[01])px\]/);
        expect(p.findAll('button').map((b) => b.text())).not.toContain('Salva');
    });
});

describe('la risposta del salvataggio', () => {
    test('dopo l\'interruttore o «Nuova chiave» la pagina dice che è salvato; senza messaggio non c\'è niente', async () => {
        const p = monta();
        expect(p.find('[role="alert"]').exists()).toBe(false);

        pagina.props.flash = { message: { type: 'success', message: 'Impostazioni di automazione aggiornate.' } };
        await flushPromises();
        expect(testo(p.find('[role="alert"]'))).toContain('Impostazioni di automazione aggiornate.');
    });
});
