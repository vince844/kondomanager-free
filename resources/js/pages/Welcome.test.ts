// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina iniziale (decisioni 963 e 964, forma 7 di `docs/design/pagina_iniziale_bozza_3.html`), nei tre casi della bozza e per chi è
 * già entrato:
 *
 * - registrazioni chiuse: «È il primo accesso?», i passi dell'invito, e se l'invito non arriva l'email dello studio;
 * - registrazioni aperte: «Registrati» in alto e nella testa, i passi della registrazione, e che con un invito non serve registrarsi;
 * - studio senza dati: il nome dell'installazione e «Km», niente card dello studio, l'accesso su tutta la riga, niente riga nel piè di pagina;
 * - chi è entrato: «Vai al gestionale» o «Vai al portale», e niente card dell'accesso;
 * - i ritocchi della decisione 968 (pulsanti più piccoli e con l'icona, la card dei passi per prima), la striscia delle assemblee (967) e lo
 *   studio accanto ai passi (970).
 * - la dashboard di chi è entrato (dal core, 1.12.0): l'amministratore, il collaboratore e un ruolo su misura con «Accesso pannello amministratore»
 *   vanno al gestionale, gli altri al portale. La regola la applica il server (`area`, da `RedirectHelper::userHomeRoute()`, la stessa di dopo
 *   l'accesso); la pagina porta dove dice il server. Prima la pagina guardava solo il ruolo «amministratore», e un collaboratore finiva sul portale.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { emailInChiaro, iniziali, indirizzoCompleto, sottotitolo } from '@/lib/paginaIniziale/studio';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
}));

const route = (nome: string) => `/${nome}`;
(globalThis as Record<string, unknown>).route = route;

const Welcome = (await import('./Welcome.vue')).default;

const STUDIO = {
    nome: 'Studio Rossi Amministrazioni',
    comune: 'Milano',
    indirizzo: 'Via Moscova 12',
    telefono: '02 1234 5678',
    // «info@studiorossi.it» come la manda il server (`WelcomeController::emailNascosta()`): rovesciata e in base64.
    email_nascosta: 'dGkuaXNzb3JvaWR1dHNAb2ZuaQ==',
    partita_iva: '01234567890',
    logo_url: null,
};

const VUOTO = { nome: null, comune: null, indirizzo: null, telefono: null, email_nascosta: null, partita_iva: null, logo_url: null };

function monta(extra: Record<string, unknown> = {}) {
    return mount(Welcome, {
        props: { can_register: false, nome_installazione: 'KondoManager', studio: STUDIO, area: null, avviso_studio: false, ...extra } as never,
        global: {
            mocks: { route },
            stubs: { NotaDiLicenza: { template: '<div data-nota-di-licenza />' } },
        },
    });
}

const testi = (pagina: ReturnType<typeof monta>, selettore: string) => pagina.findAll(selettore).map((e) => e.text().replace(/\s+/g, ' ').trim());

describe('La pagina iniziale — lo studio', () => {
    test('il nome, le iniziali, il mestiere con il comune; la card con l’indirizzo, il telefono e l’email; il piè di pagina con la partita IVA', () => {
        const pagina = monta();
        expect(pagina.get('[data-nome-studio]').text()).toBe('Studio Rossi Amministrazioni');
        expect(pagina.get('[data-iniziali-studio]').text()).toBe('SR');
        expect(pagina.text()).toContain('Amministrazione di condomìni · Milano');
        expect(pagina.get('[data-card-studio]').text()).toContain('Via Moscova 12, Milano');
        expect(pagina.get('[data-card-studio] a[href^="tel:"]').attributes('href')).toBe('tel:0212345678');
        expect(pagina.get('[data-card-studio] a[href^="mailto:"]').text()).toBe('info@studiorossi.it');
        expect(pagina.get('[data-piede-studio]').text()).toBe('Studio Rossi Amministrazioni · P. IVA 01234567890');
        expect(pagina.find('[data-azione="contatti"]').exists(), '«Contatti» in alto è tolto (decisione 970): la card dello studio è già in vista').toBe(false);
    });

    test('senza dati: il nome dell’installazione e «Km», niente card dello studio, l’accesso su tutta la riga, niente riga dello studio in fondo', () => {
        const pagina = monta({ studio: VUOTO, nome_installazione: 'Condomini Rossi' });
        expect(pagina.get('[data-nome-studio]').text()).toBe('Condomini Rossi');
        expect(pagina.get('[data-iniziali-studio]').text()).toBe('Km');
        expect(pagina.find('[data-card-studio]').exists()).toBe(false);
        expect(pagina.get('[data-card-accesso]').classes()).toContain('lg:col-span-4');
        expect(pagina.find('[data-piede-studio]').exists()).toBe(false);
        expect(pagina.get('[data-dopo-i-passi]').text()).toBe('L’invito non è arrivato? Chiedilo allo studio che amministra il tuo condominio.');
    });

    test('la striscia per chi può scrivere i dati dello studio porta a Impostazioni › Stampe; senza il permesso non c’è', () => {
        expect(monta({ studio: VUOTO }).find('[data-avviso-studio]').exists()).toBe(false);
        const avviso = monta({ studio: VUOTO, avviso_studio: true }).get('[data-avviso-studio]');
        expect(avviso.get('a').attributes('href')).toBe('/impostazioni.stampe');
    });

    test('il logo dello studio al posto delle iniziali; se non si carica, tornano le iniziali', async () => {
        const pagina = monta({ studio: { ...STUDIO, logo_url: '/storage/settings/logo.png' } });
        expect(pagina.get('[data-logo-studio]').attributes('src')).toBe('/storage/settings/logo.png');
        expect(pagina.find('[data-iniziali-studio]').exists()).toBe(false);
        await pagina.get('[data-logo-studio]').trigger('error');
        expect(pagina.find('[data-iniziali-studio]').exists()).toBe(true);
    });
});

describe('La pagina iniziale — l’accesso', () => {
    test('registrazioni chiuse: un «Accedi» solo, in alto sul computer e sotto il testo sul telefono (decisioni 1339 e 1340); i passi dell’invito e l’email dello studio', () => {
        const pagina = monta();
        expect(pagina.get('[data-azione="accedi-in-alto"]').text()).toBe('Accedi');
        expect(pagina.get('nav[aria-label="Accesso"]').classes()).toEqual(expect.arrayContaining(['hidden', 'sm:flex']));
        expect(pagina.findAll('[data-pulsanti-testa] [data-azione]').map((a) => a.attributes('data-azione'))).toEqual(['accedi']);
        expect(pagina.get('[data-azione="accedi"]').text()).toBe('Accedi');
        expect(pagina.get('[data-azione="accedi"]').attributes('href')).toBe('/login');
        expect(pagina.get('[data-azione="accedi"]').classes()).toContain('flex-1');
        expect(pagina.get('[data-pulsanti-testa]').classes()).toContain('sm:hidden');
        expect(pagina.find('[data-azione="primo-accesso"]').exists()).toBe(false);
        expect(pagina.find('[data-azione="registrati"]').exists()).toBe(false);
        expect(testi(pagina, '[data-passo] b')).toEqual(['L’invito', 'La password', 'Dentro']);
        expect(pagina.get('[data-dopo-i-passi]').text()).toBe('L’invito non è arrivato? Scrivi allo studio: info@studiorossi.it');
        expect(pagina.get('[data-testo-testa]').text()).toContain('la password che hai scelto al primo accesso');
    });

    test('registrazioni aperte: «Registrati» accanto ad «Accedi», in alto sul computer e sotto il testo sul telefono (decisione 1355); i passi della registrazione, e con un invito non serve registrarsi', () => {
        const pagina = monta({ can_register: true });
        expect(pagina.findAll('nav[aria-label="Accesso"] [data-azione]').map((a) => a.attributes('data-azione'))).toEqual(['registrati-in-alto', 'accedi-in-alto']);
        expect(pagina.get('[data-azione="registrati-in-alto"]').attributes('href')).toBe('/register');
        expect(pagina.get('[data-azione="registrati-in-alto"]').text()).toBe('Registrati');
        expect(pagina.get('[data-azione="accedi-in-alto"]').text()).toBe('Accedi');
        expect(pagina.get('[data-azione="registrati"]').attributes('href')).toBe('/register');
        expect(pagina.findAll('[data-pulsanti-testa] [data-azione]').map((a) => a.attributes('data-azione'))).toEqual(['accedi', 'registrati']);
        expect(pagina.get('[data-pulsanti-testa]').classes()).toContain('sm:hidden');
        expect(pagina.get('[data-azione="registrati"]').classes()).toContain('flex-1');
        expect(testi(pagina, '[data-passo] b')).toEqual(['Ti registri', 'Confermi l’email', 'Scrivi i tuoi dati']);
        expect(pagina.get('[data-dopo-i-passi]').text()).toBe('Hai ricevuto un invito? Apri il suo link: non serve registrarsi.');
        expect(pagina.get('[data-testo-testa]').text()).toContain('ti registri da qui');
    });

    test('la card dell’accesso non ha titolo: solo i tre passi e la riga sotto (decisione 963)', () => {
        const card = monta().get('[data-card-accesso]');
        expect(card.find('h2, h3, h4').exists()).toBe(false);
        expect(card.text()).not.toContain('Il primo accesso');
    });

    test('chi è entrato: «Vai al gestionale» o «Vai al portale» dove porta il server, niente card dell’accesso né «Registrati»', () => {
        const gestionale = monta({ can_register: true, area: { url: '/admin/dashboard', gestionale: true } });
        expect(gestionale.get('[data-azione="accedi-in-alto"]').text()).toBe('Vai al gestionale');
        expect(gestionale.get('[data-azione="accedi-in-alto"]').attributes('href')).toBe('/admin/dashboard');
        expect(gestionale.findAll('[data-pulsanti-testa] [data-azione]').map((a) => a.attributes('data-azione'))).toEqual(['accedi']);
        expect(gestionale.get('[data-azione="accedi"]').text()).toBe('Vai al gestionale');
        expect(gestionale.get('[data-azione="accedi"]').attributes('href')).toBe('/admin/dashboard');
        expect(gestionale.find('[data-card-accesso]').exists()).toBe(false);
        expect(gestionale.find('[data-azione="registrati"]').exists()).toBe(false);
        expect(gestionale.get('[data-card-studio]').classes()).toContain('lg:col-span-1');

        expect(monta({ area: { url: '/user/dashboard', gestionale: false } }).get('[data-azione="accedi-in-alto"]').text()).toBe('Vai al portale');
    });

    test('il palazzo: venti finestre, sette accese', () => {
        const pagina = monta();
        expect(pagina.findAll('[data-finestra]')).toHaveLength(20);
        expect(pagina.findAll('[data-finestra="accesa"]')).toHaveLength(7);
    });
});

describe('La pagina iniziale — i pulsanti, l’ordine dei riquadri e le assemblee (decisioni 967 e 968)', () => {
    test('i pulsanti sotto il titolo sono alti 36 px e quelli in alto 32 px, ognuno con la sua icona', () => {
        for (const pagina of [monta(), monta({ can_register: true })]) {
            for (const pulsante of pagina.findAll('[data-azione="accedi"], [data-azione="registrati"]')) {
                expect(pulsante.classes()).toContain('h-9');
                expect(pulsante.classes()).not.toContain('h-10');
                expect(pulsante.find('svg').exists()).toBe(true);
            }
            for (const pulsante of pagina.findAll('[data-azione="accedi-in-alto"], [data-azione="registrati-in-alto"]')) {
                expect(pulsante.classes()).toContain('h-8');
                expect(pulsante.find('svg').exists()).toBe(true);
            }
        }
        expect(monta({ can_register: true }).findAll('[data-azione="registrati"] svg')).toHaveLength(1);
        expect(monta({ can_register: true }).findAll('[data-azione="registrati-in-alto"] svg')).toHaveLength(1);
        expect(monta({ area: { url: '/user/dashboard', gestionale: false } }).findAll('[data-azione="accedi-in-alto"] svg')).toHaveLength(1);
    });

    test('la card dei passi viene per prima, con lo studio accanto (decisione 970); poi i riquadri e la striscia delle assemblee', () => {
        const ordine = (pagina: ReturnType<typeof monta>) => Array.from(pagina.get('[data-riquadri]').element.children).map((e) => e.getAttribute('data-riquadro') ?? e.id);
        const pagina = monta();
        expect(ordine(pagina)).toEqual(['accesso', 'studio', 'rate', 'bacheca', 'documenti', 'segnalazioni', 'assemblee']);
        expect(pagina.get('[data-card-accesso]').classes()).toContain('lg:col-span-3');
        expect(pagina.get('[data-card-studio]').classes()).toContain('lg:col-span-1');
        expect(pagina.get('[data-riquadro="assemblee"]').classes()).toContain('lg:col-span-4');
    });

    test('senza recapiti i passi prendono tutta la riga; chi è entrato, senza passi, ha lo studio accanto alle assemblee (decisione 970, bozza A)', () => {
        const ordine = (pagina: ReturnType<typeof monta>) => Array.from(pagina.get('[data-riquadri]').element.children).map((e) => e.getAttribute('data-riquadro') ?? e.id);
        const senzaRecapiti = monta({ studio: { ...STUDIO, indirizzo: null, telefono: null, email_nascosta: null } });
        expect(ordine(senzaRecapiti)).toEqual(['accesso', 'rate', 'bacheca', 'documenti', 'segnalazioni', 'assemblee']);
        expect(senzaRecapiti.get('[data-card-accesso]').classes()).toContain('lg:col-span-4');

        const entrato = monta({ area: { url: '/admin/dashboard', gestionale: true } });
        expect(ordine(entrato)).toEqual(['rate', 'bacheca', 'documenti', 'segnalazioni', 'assemblee', 'studio']);
        expect(entrato.get('[data-riquadro="assemblee"]').classes()).toContain('lg:col-span-3');
        expect(entrato.get('[data-card-studio]').classes()).toContain('lg:col-span-1');

        const entratoSenzaRecapiti = monta({ area: { url: '/admin/dashboard', gestionale: true }, studio: { ...STUDIO, indirizzo: null, telefono: null, email_nascosta: null } });
        expect(entratoSenzaRecapiti.get('[data-riquadro="assemblee"]').classes()).toContain('lg:col-span-4');
    });

    test('la striscia delle assemblee: la prossima riunione e «Dai la delega», senza la riga del verbale (decisione 973); la testa le nomina', () => {
        const pagina = monta();
        const striscia = pagina.get('[data-riquadro="assemblee"]').text().replace(/\s+/g, ' ');
        expect(striscia).toContain('Assemblea ordinaria');
        expect(striscia).not.toContain('verbale');
        expect(pagina.get('[data-dai-la-delega]').text()).toBe('Dai la delega');
        expect(pagina.get('[data-riquadro="bacheca"]').text()).toContain('Convocazione dell’assemblea ordinaria');
        expect(pagina.get('[data-testo-testa]').text()).toContain('Le comunicazioni dello studio, le assemblee, i documenti');
        expect(monta({ can_register: true }).get('[data-testo-testa]').text()).toContain('le assemblee');
    });
});

describe('La pagina iniziale — il calcolo', () => {
    test('le iniziali delle prime due parole; senza nome, «Km»', () => {
        expect(iniziali('Studio Rossi Amministrazioni')).toBe('SR');
        expect(iniziali('  àbaco  ')).toBe('À');
        expect(iniziali('— Studio')).toBe('S');
        expect(iniziali(null)).toBe('Km');
    });

    test('l’email nascosta del server torna in chiaro, anche con le lettere accentate; ciò che non è un’email dà null', () => {
        // Gli stessi valori di `PaginaInizialeTest.php`, calcolati con `WelcomeController::emailNascosta()`.
        expect(emailInChiaro('dGkuaXNzb3JvaWR1dHNAb2ZuaQ==')).toBe('info@studiorossi.it');
        expect(emailInChiaro('dGkuw7JpZHV0c0DDsmxvY2Npbg==')).toBe('niccolò@studiò.it');
        expect(emailInChiaro(null)).toBeNull();
        expect(emailInChiaro('non è base64')).toBeNull();
        expect(emailInChiaro(btoa('senza chiocciola'))).toBeNull();
    });

    test('senza recapiti accesi (il server non li manda) niente card dello studio, e la riga dell’invito non ha l’email', () => {
        const pagina = monta({ studio: { ...STUDIO, indirizzo: null, telefono: null, email_nascosta: null } });
        expect(pagina.find('[data-card-studio]').exists()).toBe(false);
        expect(pagina.get('[data-dopo-i-passi]').text()).toBe('L’invito non è arrivato? Chiedilo allo studio che amministra il tuo condominio.');
        expect(pagina.get('[data-piede-studio]').text()).toBe('Studio Rossi Amministrazioni · P. IVA 01234567890');
    });

    test('il sottotitolo solo con il nome dello studio; l’indirizzo con il comune, se non c’è già', () => {
        expect(sottotitolo({ ...VUOTO, comune: 'Milano' })).toBeNull();
        expect(sottotitolo({ ...VUOTO, nome: 'Studio' })).toBe('Amministrazione di condomìni');
        expect(indirizzoCompleto({ ...VUOTO, indirizzo: 'Via Roma 1, Milano', comune: 'Milano' })).toBe('Via Roma 1, Milano');
        expect(indirizzoCompleto({ ...VUOTO, indirizzo: 'Via Roma 1', comune: 'Milano' })).toBe('Via Roma 1, Milano');
        expect(indirizzoCompleto({ ...VUOTO, comune: 'Milano' })).toBeNull();
    });
});

describe('Welcome — la dashboard di chi è entrato (la regola del pannello, dal core)', () => {
    // Il server manda `area` con la regola dei menu: qui i casi del core, con l'indirizzo che il server darebbe a ognuno.
    test.each([
        ['l\'amministratore'],
        ['il collaboratore'],
        ['un ruolo su misura con il pannello'],
    ])('%s va al pannello', () => {
        const pagina = monta({ area: { url: '/admin.dashboard', gestionale: true } });
        expect(pagina.get('[data-azione="accedi-in-alto"]').attributes('href')).toBe('/admin.dashboard');
        expect(pagina.get('[data-azione="accedi-in-alto"]').text()).toBe('Vai al gestionale');
    });

    test.each([
        ['il condòmino'],
        ['il fornitore'],
    ])('%s va al portale', () => {
        const pagina = monta({ area: { url: '/user.dashboard', gestionale: false } });
        expect(pagina.get('[data-azione="accedi-in-alto"]').attributes('href')).toBe('/user.dashboard');
        expect(pagina.get('[data-azione="accedi-in-alto"]').text()).toBe('Vai al portale');
    });
});
