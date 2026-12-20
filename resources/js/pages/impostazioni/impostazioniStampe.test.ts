// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le impostazioni delle stampe: lo studio in testa alle stampe, con la partita IVA, il codice fiscale, il sito e il logo accanto ai dati di prima.
 *
 * Aperta e mandata senza toccare niente, la pagina rimanda i dati come li ha ricevuti, anche con i caratteri scomodi (le virgolette, la «e»
 * commerciale, il minore, gli spazi doppi della nota legale): nessun file, nessuna richiesta di togliere la firma o il logo. «Togli» del logo
 * chiede di toglierlo.
 *
 * La grafica nuova (decisione 1037): la cornice delle impostazioni, le tre card con lo stato salvato, i riquadri dello studio e del piede, la barra
 * di «Salva impostazioni» dentro il modulo (si ferma prima delle carte), l'esito del salvataggio nella barra.
 *
 * Il logo e la firma in due caselle (decisione 1038): vuote, caricate, da salvare, tolte, e l'anteprima che non si apre.
 * «Disegna la firma» (decisione 1039): il pulsante sotto la casella della firma, e la firma disegnata che entra come un file scelto.
 *
 * Le traduzioni non sono caricate: `trans()` restituisce la chiave.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import { nextTick, reactive } from 'vue';
import { router } from '@inertiajs/core';

// La pagina di Inertia: un oggetto reattivo, le cui props dopo una richiesta sono un oggetto nuovo (la pagina resta montata).
const pagina = vi.hoisted(() => ({ value: { props: {} as Record<string, unknown> } }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { template: '<a><slot /></a>' },
    usePage: () => pagina.value,
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const ImpostazioniStampe = (await import('./impostazioniStampe.vue')).default;
import { Switch } from '@/components/ui/switch';

const studio = {
    nome: 'Studio «Bianchi» & Figli <s.r.l.>',
    indirizzo: "Via dell'Ateneo 1/A, 20121 Milano",
    email: 'studio@bianchi.it',
    pec: 'studio@pec.bianchi.it',
    telefono: '02  1234567',
    comune: '',
    partita_iva: '01234567890',
    codice_fiscale: 'BNCLRA80A01F205X',
    sito: 'www.studiobianchi.it',
};

/** Le props della pagina come le manda il server. */
function props(altro: Record<string, unknown> = {}): Record<string, unknown> {
    return {
        flash: {},
        nota_legale_stampe: 'Riga uno\nRiga  due, con due spazi',
        firma_stampe_url: '/storage/settings/signatures/firma.png',
        logo_stampe_url: '/storage/settings/logo/logo.png',
        limiteFirma: '2 MB',
        studio: { ...studio },
        firma_da_ricaricare: null,
        ...altro,
    };
}

/** Dopo una richiesta, come fa Inertia: le props nuove al posto delle vecchie, la pagina resta montata. */
async function arrivano(altro: Record<string, unknown>) {
    pagina.value.props = props(altro);
    await nextTick();
}

function monta(altro: Record<string, unknown> = {}) {
    pagina.value = reactive({ props: props(altro) });

    return shallowMount(ImpostazioniStampe, {
        global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
    });
}

function invia(wrapper: ReturnType<typeof monta>) {
    (wrapper.vm as unknown as { $: { setupState: { submit: () => void } } }).$.setupState.submit();

    return vi.mocked(router.post).mock.calls.at(-1)!;
}

beforeEach(() => {
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.mocked(router.post).mockClear();
});

describe('impostazioniStampe — lo studio in testa alle stampe', () => {
    test('la sezione dello studio ha la partita IVA, il codice fiscale, il sito e il logo, e dice dove va lo studio', () => {
        const wrapper = monta();
        const sezione = wrapper.find('[data-testid="studio-delle-stampe"]');

        expect(sezione.text()).toContain('In testa a tutte le stampe, tranne il modello F24, con una carta a campi');
        expect(sezione.text()).toContain('con la carta intestata, lo studio è quello stampato sulla carta');
        expect(sezione.text()).toContain('Senza il nome dello studio la testata delle stampe a campi è quella del solo condominio.');
        expect(sezione.text()).not.toContain('restano come sono');
        expect(sezione.text()).toContain('Comune (accanto all\'indirizzo e nel luogo delle lettere; se è vuoto, vale quello del condominio)');
        for (const campo of ['studio_partita_iva', 'studio_codice_fiscale', 'studio_sito']) {
            expect(sezione.find(`[data-testid="${campo}"]`).exists()).toBe(true);
        }
        expect(wrapper.find('input#logo-stampe-upload').attributes('accept')).toBe('image/jpeg,image/png');
        expect(wrapper.find('[data-testid="anteprima-logo"]').attributes('src')).toBe('/storage/settings/logo/logo.png');
        expect(wrapper.text()).toContain('uno sfondo trasparente resta trasparente');
        expect(wrapper.text()).not.toContain('diventa bianco');
    });

    test('sotto l\'email dello studio sta scritto di quali email arrivano lì le risposte, non solo delle lettere (Coda 900)', () => {
        const wrapper = monta();

        expect(wrapper.find('[data-testid="nota-studio_email"]').text())
            .toBe('Qui arrivano le risposte a lettere, ricevute, avvisi di compensazione, conguagli e promemoria delle assemblee.');
        expect(wrapper.find('[data-testid="studio-delle-stampe"]').text()).not.toContain('le risposte alle lettere arrivano qui');
        // La nota sta solo sotto l'email.
        expect(wrapper.findAll('[data-testid^="nota-studio_"]')).toHaveLength(1);
    });

    test('aperta e mandata senza toccare niente, rimanda i dati come li ha ricevuti', () => {
        const [indirizzo, corpo] = invia(monta());

        expect(indirizzo).toBe('/impostazioni.stampe.store');
        expect(corpo).toEqual({
            nota_legale_stampe: 'Riga uno\nRiga  due, con due spazi',
            firma_stampe: null,
            delete_firma_stampe: false,
            logo_stampe: null,
            delete_logo_stampe: false,
            studio_nome: studio.nome,
            studio_indirizzo: studio.indirizzo,
            studio_email: studio.email,
            studio_pec: studio.pec,
            studio_telefono: studio.telefono,
            studio_comune: '',
            studio_partita_iva: studio.partita_iva,
            studio_codice_fiscale: studio.codice_fiscale,
            studio_sito: studio.sito,
            studio_recapiti_pubblici: false,
        });
    });

    test('«Mostra i recapiti nella pagina iniziale» sta con lo studio, legge il server e si manda con il modulo (decisione 966)', async () => {
        const spento = monta();
        expect(spento.find('[data-testid="studio-delle-stampe"] [data-testid="recapiti-pubblici"]').text()).toContain('Mostra i recapiti nella pagina iniziale');
        expect(spento.findComponent(Switch).props('modelValue')).toBe(false);

        const acceso = monta({ studio_recapiti_pubblici: true });
        expect(acceso.findComponent(Switch).props('modelValue')).toBe(true);
        expect(invia(acceso)[1]).toMatchObject({ studio_recapiti_pubblici: true });
    });

    test('«Togli» del logo chiede di toglierlo, e l\'anteprima sparisce; la firma resta', async () => {
        const wrapper = monta();
        await wrapper.find('[data-testid="rimuovi-logo"]').trigger('click');

        expect(wrapper.find('[data-testid="anteprima-logo"]').exists()).toBe(false);
        const [, corpo] = invia(wrapper);
        expect(corpo).toMatchObject({ delete_logo_stampe: true, logo_stampe: null, delete_firma_stampe: false });
    });
});

describe('impostazioniStampe — la firma caricata prima', () => {
    const riga = 'La firma ha lo sfondo trasparente: a ogni stampa il programma la legge tutta in memoria. Caricala di nuovo.';

    test('quando il server dice che la firma va caricata di nuovo, la pagina lo dice accanto alla firma, con il perché', () => {
        const wrapper = monta({ firma_da_ricaricare: riga });
        expect(wrapper.find('[data-testid="firma-da-ricaricare"]').text()).toBe(riga);
    });

    test('senza la richiesta del server, la riga non c\'è', () => {
        expect(monta().find('[data-testid="firma-da-ricaricare"]').exists()).toBe(false);
    });

    test('scelta una firma nuova, la riga sparisce', async () => {
        (URL as unknown as { createObjectURL: () => string }).createObjectURL = () => 'blob:firma';
        const wrapper = monta({ firma_da_ricaricare: riga });
        const input = wrapper.find('input#firma-stampe-upload');
        Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'firma.png', { type: 'image/png' })] });
        await input.trigger('change');

        expect(wrapper.find('[data-testid="firma-da-ricaricare"]').exists()).toBe(false);
    });
});

describe('impostazioniStampe — le carte dello studio', () => {
    test('la pagina passa le carte, la scelta per gruppo e i gruppi alla sezione delle carte, fuori dal modulo delle impostazioni', () => {
        const carte = [{ id: 1, nome: 'Carta dello studio', aspetto: 'campi', mostra_logo: true, colore: null, predefinita: true, usata_da: [] }];
        const scelta = { lettere: null, ricevute_e_avvisi: null, rendiconto_e_assemblea: null, per_la_persona: null, registri_e_elenchi: null };
        const gruppi = [{ valore: 'lettere', nome: 'Lettere ai condòmini', esempi: 'promemoria, sollecito, diffida, messa in mora' }];
        const wrapper = monta({ carte, carta_per_gruppo: scelta, gruppi_carta: gruppi, limiteCarta: '8 MB' });
        const sezione = wrapper.findComponent({ name: 'CarteDelloStudio' });

        expect(sezione.exists()).toBe(true);
        expect(sezione.props()).toEqual({ carte, cartaPerGruppo: scelta, gruppi, limiteCarta: '8 MB' });
        expect(sezione.element.closest('form')).toBeNull();
    });
});

describe('impostazioniStampe — dopo un salvataggio, la pagina legge le props nuove', () => {
    const carta = (id: number, nome: string, predefinita = false) => ({ id, nome, aspetto: 'campi', mostra_logo: true, colore: null, predefinita, usata_da: [] as string[] });
    const scelta = { lettere: null, ricevute_e_avvisi: null, rendiconto_e_assemblea: null, per_la_persona: null, registri_e_elenchi: null };
    const gruppi = [{ valore: 'lettere', nome: 'Lettere ai condòmini', esempi: '' }];

    test('le carte: la carta salvata c\'è, quella eliminata no, «Predefinita» si sposta; la scelta per gruppo nuova arriva alla sezione', async () => {
        const wrapper = monta({ carte: [carta(1, 'Carta dello studio', true), carta(2, 'Carta vecchia')], carta_per_gruppo: scelta, gruppi_carta: gruppi });
        await arrivano({ carte: [carta(1, 'Carta dello studio'), carta(3, 'Carta blu', true)], carta_per_gruppo: { ...scelta, lettere: 3 }, gruppi_carta: gruppi });
        const sezione = wrapper.findComponent({ name: 'CarteDelloStudio' });

        expect((sezione.props('carte') as { id: number; predefinita: boolean }[]).map((c) => [c.id, c.predefinita])).toEqual([[1, false], [3, true]]);
        expect(sezione.props('cartaPerGruppo')).toEqual({ ...scelta, lettere: 3 });
    });

    test('il logo: salvato, l\'anteprima è quella del server e il file non si rimanda; tolto, l\'anteprima sparisce', async () => {
        (URL as unknown as { createObjectURL: () => string }).createObjectURL = () => 'blob:logo';
        const wrapper = monta();
        const input = wrapper.find('input#logo-stampe-upload');
        Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'logo.png', { type: 'image/png' })] });
        await input.trigger('change');
        await arrivano({ logo_stampe_url: '/storage/settings/logo/nuovo.png' });

        expect(wrapper.find('[data-testid="anteprima-logo"]').attributes('src')).toBe('/storage/settings/logo/nuovo.png');
        expect(invia(wrapper)[1]).toMatchObject({ logo_stampe: null, delete_logo_stampe: false });

        await arrivano({ logo_stampe_url: null });
        expect(wrapper.find('[data-testid="anteprima-logo"]').exists()).toBe(false);
    });

    test('la firma: salvata, l\'anteprima è quella del server e il file non si rimanda; la riga della firma da ricaricare segue il server', async () => {
        (URL as unknown as { createObjectURL: () => string }).createObjectURL = () => 'blob:firma';
        const riga = 'La firma ha lo sfondo trasparente: a ogni stampa il programma la legge tutta in memoria. Caricala di nuovo.';
        const wrapper = monta();
        const input = wrapper.find('input#firma-stampe-upload');
        Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'firma.png', { type: 'image/png' })] });
        await input.trigger('change');
        await arrivano({ firma_stampe_url: '/storage/settings/signatures/nuova.png' });

        expect(wrapper.find('img[src="/storage/settings/signatures/nuova.png"]').exists()).toBe(true);
        expect(invia(wrapper)[1]).toMatchObject({ firma_stampe: null, delete_firma_stampe: false });

        await arrivano({ firma_stampe_url: '/storage/settings/signatures/nuova.png', firma_da_ricaricare: riga });
        expect(wrapper.find('[data-testid="firma-da-ricaricare"]').text()).toBe(riga);
    });

    test('un rifiuto del server non cambia quello che si è scelto: il logo scelto resta da mandare', async () => {
        (URL as unknown as { createObjectURL: () => string }).createObjectURL = () => 'blob:logo';
        const wrapper = monta();
        const input = wrapper.find('input#logo-stampe-upload');
        const file = new File(['x'], 'logo.png', { type: 'image/png' });
        Object.defineProperty(input.element, 'files', { value: [file] });
        await input.trigger('change');
        await arrivano({ errors: { studio_partita_iva: 'La partita IVA ha 11 cifre.' } });

        expect(wrapper.find('[data-testid="anteprima-logo"]').attributes('src')).toBe('blob:logo');
        expect(invia(wrapper)[1]).toMatchObject({ logo_stampe: file });
    });

    test('il messaggio di una richiesta delle carte non esce in cima alla pagina; quello delle impostazioni sì', async () => {
        const wrapper = monta({ carte: [carta(1, 'Carta dello studio', true)], carta_per_gruppo: scelta, gruppi_carta: gruppi });
        wrapper.findComponent({ name: 'CarteDelloStudio' }).vm.$emit('richiesta');
        await arrivano({ carte: [carta(1, 'Carta dello studio', true)], carta_per_gruppo: scelta, gruppi_carta: gruppi, flash: { message: { type: 'success', message: 'Carta «Carta blu» salvata.' } } });
        expect(wrapper.findComponent({ name: 'Alert' }).exists()).toBe(false);

        invia(wrapper);
        await arrivano({ carte: [carta(1, 'Carta dello studio', true)], carta_per_gruppo: scelta, gruppi_carta: gruppi, flash: { message: { type: 'success', message: 'Impostazioni salvate.' } } });
        expect(wrapper.findComponent({ name: 'Alert' }).props('message')).toBe('Impostazioni salvate.');
    });
});

describe('impostazioniStampe — i campi dello studio dopo «Salva le impostazioni»', () => {
    type Opzioni = { onSuccess: (p: unknown) => unknown; onError: (e: unknown) => unknown };
    const scrivi = (wrapper: ReturnType<typeof monta>, campo: string, valore: string) =>
        wrapper.findAllComponents({ name: 'Input' }).find((c) => c.attributes('data-testid') === campo)!.vm.$emit('update:modelValue', valore);

    test('salvati, i campi dicono quello che il server ha salvato (il codice fiscale senza spazi e in maiuscolo); un rifiuto lascia quello che si è scritto', async () => {
        const wrapper = monta({ studio: { ...studio, codice_fiscale: '' } });
        scrivi(wrapper, 'studio_codice_fiscale', 'bnclra80a01f205x ');
        await nextTick();

        // Un rifiuto: le props di prima, con l'errore; il campo resta com'è scritto.
        const [, , rifiuto] = invia(wrapper) as unknown as [string, unknown, Opzioni];
        await arrivano({ studio: { ...studio, codice_fiscale: '' }, errors: { studio_partita_iva: 'La partita IVA ha 11 cifre.' } });
        await rifiuto.onError({ studio_partita_iva: 'La partita IVA ha 11 cifre.' });
        expect(invia(wrapper)[1]).toMatchObject({ studio_codice_fiscale: 'bnclra80a01f205x ' });

        // Salvato: le props nuove portano lo studio salvato, e la pagina lo rilegge.
        const [, , salvato] = invia(wrapper) as unknown as [string, unknown, Opzioni];
        await arrivano({ studio: { ...studio, codice_fiscale: 'BNCLRA80A01F205X', telefono: '02 1234567' } });
        await salvato.onSuccess(pagina.value);
        expect(invia(wrapper)[1]).toMatchObject({ studio_codice_fiscale: 'BNCLRA80A01F205X', studio_telefono: '02 1234567', studio_nome: studio.nome });
    });
});

describe('impostazioniStampe — la grafica nuova (decisione 1037)', () => {
    type Opzioni = { onSuccess: (p: unknown) => unknown };
    const carta = (id: number, nome: string, predefinita = false, aspetto = 'campi', mostra_logo = true) => ({ id, nome, aspetto, mostra_logo, colore: null, predefinita, usata_da: [] as string[] });
    const card = (w: ReturnType<typeof monta>, nome: string) => w.get(`[data-card="${nome}"]`).text();
    /** Il modulo della pagina: i campi sono finti (`shallowMount`), si scrive nel modulo come farebbe il campo. */
    const modulo = (w: ReturnType<typeof monta>) => (w.vm as unknown as { $: { setupState: { form: Record<string, unknown> } } }).$.setupState.form;

    test('sfondo grigio, il titolo solo per chi legge con la voce, in alto «‹ Impostazioni», «Storia» e «Guida» per ultima', async () => {
        const w = monta();

        expect(w.findComponent({ name: 'AppLayout' }).props('sfondo')).toBe('grigio');
        expect(w.get('h1').classes()).toContain('sr-only');
        expect(w.get('[data-azione="impostazioni"]').classes()).toContain('h-[30px]');
        expect(w.findComponent({ name: 'StoriaDellaScheda' }).props('tipo')).toBe('impostazioni_stampe');
        const guida = w.get('[data-azione="guida"]');
        expect(guida.element.parentElement!.lastElementChild).toBe(guida.element);
        expect(guida.text()).toBe('Guida');
        expect(guida.classes()).toContain('bg-neutral-950');
        expect(w.findComponent({ name: 'PageHeaderGuide' }).exists()).toBe(false);

        await guida.trigger('click');
        expect(w.findComponent({ name: 'PrintSetupGuide' }).props('open')).toBe(true);
    });

    test('le tre card dicono lo stato salvato: lo studio, la carta predefinita, la firma', () => {
        const w = monta({ carte: [carta(1, 'Carta dello studio', true), carta(2, 'Carta blu')] });

        expect(card(w, 'studio')).toContain('Studio «Bianchi» & Figli <s.r.l.>');
        expect(card(w, 'carta')).toContain('Carta dello studio');
        expect(card(w, 'carta')).toContain('A campi, con il logo; 2 carte in tutto');
        expect(card(w, 'firma')).toContain('Caricata');
    });

    test('senza il nome dello studio, senza la firma, o con la firma da caricare di nuovo, le card lo dicono', () => {
        const w = monta({ studio: { ...studio, nome: '  ' }, firma_stampe_url: null, carte: [carta(1, 'Carta della tipografia', true, 'carta')] });

        expect(card(w, 'studio')).toContain('Senza nome');
        expect(card(w, 'studio')).toContain('Senza il nome, la testata è quella del solo condominio');
        expect(card(w, 'carta')).toContain('Carta intestata; una carta in tutto');
        expect(card(w, 'firma')).toContain('Nessuna firma');

        const daRicaricare = monta({ firma_da_ricaricare: 'La firma ha lo sfondo trasparente: caricala di nuovo.' });
        expect(card(daRicaricare, 'firma')).toContain('Da caricare di nuovo');
    });

    test('le card leggono lo studio salvato, non quello che si sta scrivendo', async () => {
        const w = monta();
        modulo(w).studio_nome = 'Studio Rossi';
        await nextTick();

        expect(card(w, 'studio')).toContain('Studio «Bianchi» & Figli <s.r.l.>');
    });

    test('due riquadri nel modulo, lo studio e il piede con la firma; poi la barra; le carte e i modelli delle lettere dopo, fuori dal modulo', () => {
        const w = monta({ carte: [carta(1, 'Carta dello studio', true)], carta_per_gruppo: {}, gruppi_carta: [] });
        const modulo = w.get('form');

        // Il primo testo del titolo: accanto al titolo dello studio c'è la «i», con il suo suggerimento.
        expect(modulo.findAll('section h2').map((h) => h.element.firstChild!.textContent!.trim())).toEqual(['Lo studio, in testa alle stampe', 'Il piede e la firma']);
        for (const r of modulo.findAll('section')) expect(r.classes()).toEqual(expect.arrayContaining(['rounded-xl', 'border', 'bg-card']));
        const barra = modulo.get('[data-testid="barra-salva"]');
        expect(modulo.element.lastElementChild).toBe(barra.element);
        expect(barra.classes()).toEqual(expect.arrayContaining(['sticky', 'bottom-0']));
        expect(barra.get('[data-azione="salva-basso"]').attributes('type')).toBe('submit');
        expect(barra.get('[data-azione="annulla-basso"]').text()).toBe('Annulla');
        expect(w.findComponent({ name: 'CarteDelloStudio' }).element.closest('form')).toBeNull();
        expect(w.get('[data-testid="riquadro-modelli-lettere"]').element.closest('form')).toBeNull();
        // La barra sta prima delle carte nella pagina.
        const posizione = barra.element.compareDocumentPosition(w.findComponent({ name: 'CarteDelloStudio' }).element);
        expect(posizione & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    });

    test('l\'interruttore dei recapiti è quello piccolo', () => {
        expect(monta().findComponent(Switch).props('size')).toBe('sm');
    });

    test('dopo il salvataggio l\'esito si legge nella barra, non in cima; cambiato un campo, l\'esito se ne va', async () => {
        const w = monta();
        invia(w);
        const opzioni = vi.mocked(router.post).mock.calls.at(-1)![2] as unknown as Opzioni;
        await opzioni.onSuccess({ props: { flash: { message: { type: 'success', message: 'Impostazioni salvate.' } } } });
        await arrivano({ flash: { message: { type: 'success', message: 'Impostazioni salvate.' } } });

        expect(w.get('[data-testid="barra-salva"] [data-esito-salvataggio]').text()).toMatch(/^Impostazioni salvate alle \d{2}:\d{2}$/);
        expect(w.findComponent({ name: 'Alert' }).exists()).toBe(false);

        modulo(w).studio_telefono = '02 7654321';
        await nextTick();
        expect(w.find('[data-esito-salvataggio]').exists()).toBe(false);
    });
});

describe('impostazioniStampe — il logo e la firma in due caselle (decisione 1038)', () => {
    const casella = (w: ReturnType<typeof monta>, nome: 'logo' | 'firma') => w.get(`[data-testid="casella-${nome}"]`);
    async function scegli(w: ReturnType<typeof monta>, nome: 'logo' | 'firma', file: string) {
        const input = w.find(`input#${nome}-stampe-upload`);
        Object.defineProperty(input.element, 'files', { value: [new File(['x'], file, { type: 'image/png' })], configurable: true });
        await input.trigger('change');
    }

    beforeEach(() => {
        (URL as unknown as { createObjectURL: (f: File) => string }).createObjectURL = (f: File) => `blob:${f.name}`;
    });

    test('salvati, il logo e la firma sono sul foglio bianco, con «Salvato» o «Salvata», «Cambia» che apre il file e «Togli»', () => {
        const w = monta();

        for (const [nome, salvato, indirizzo] of [['logo', 'Salvato', '/storage/settings/logo/logo.png'], ['firma', 'Salvata', '/storage/settings/signatures/firma.png']] as const) {
            const c = casella(w, nome);
            expect(c.get(`[data-testid="anteprima-${nome}"]`).attributes('src')).toBe(indirizzo);
            expect(c.get(`[data-testid="anteprima-${nome}"]`).element.parentElement!.classList).toContain('bg-white');
            expect(c.text()).toContain(salvato);
            expect(c.get('label').attributes('for')).toBe(`${nome}-stampe-upload`);
            expect(c.get('label').text()).toBe('Cambia');
            expect(c.get(`[data-testid="rimuovi-${nome}"]`).text()).toBe('Togli');
            expect(c.find('.border-dashed').exists()).toBe(false);
        }
    });

    test('senza logo né firma, la casella tratteggiata dice che cosa caricare, il tipo di file e il limite', () => {
        const w = monta({ logo_stampe_url: null, firma_stampe_url: null });

        for (const [nome, testo] of [['logo', 'Carica il logo'], ['firma', 'Carica la firma']] as const) {
            const c = casella(w, nome);
            const vuota = c.get('label');
            expect(vuota.attributes('for')).toBe(`${nome}-stampe-upload`);
            expect(vuota.classes()).toContain('border-dashed');
            expect(vuota.text()).toContain(testo);
            expect(vuota.text()).toContain('PNG o JPG, fino a 2 MB');
            expect(vuota.text()).not.toContain('Si toglie');
            expect(c.find(`[data-testid="anteprima-${nome}"]`).exists()).toBe(false);
        }
        expect(w.text()).not.toContain('impostazioni.label.print_upload_image');
    });

    test('scelto un file, sotto l\'anteprima «Da salvare» in grassetto, con il nome del file al passaggio del mouse', async () => {
        const w = monta();
        await scegli(w, 'logo', 'logo-nuovo.png');
        await scegli(w, 'firma', 'firma-nuova.png');

        for (const [nome, file] of [['logo', 'logo-nuovo.png'], ['firma', 'firma-nuova.png']] as const) {
            const c = casella(w, nome);
            expect(c.get(`[data-testid="anteprima-${nome}"]`).attributes('src')).toBe(`blob:${file}`);
            const stato = c.findAll('span').find((s) => s.text() === 'Da salvare')!;
            expect(stato.classes()).toContain('font-semibold');
            expect(stato.attributes('title')).toBe(file);
        }
    });

    test('«Togli» di un file salvato: la casella vuota dice che si toglie con «Salva impostazioni»; di un file appena scelto, no', async () => {
        const w = monta();
        await w.get('[data-testid="rimuovi-logo"]').trigger('click');
        await w.get('[data-testid="rimuovi-firma"]').trigger('click');
        expect(casella(w, 'logo').get('label').text()).toContain('Si toglie con «Salva impostazioni»');
        expect(casella(w, 'firma').get('label').text()).toContain('Si toglie con «Salva impostazioni»');

        const senza = monta({ logo_stampe_url: null, firma_stampe_url: null });
        await scegli(senza, 'logo', 'logo-nuovo.png');
        await senza.get('[data-testid="rimuovi-logo"]').trigger('click');
        expect(casella(senza, 'logo').get('label').text()).toContain('PNG o JPG, fino a 2 MB');
        expect(casella(senza, 'logo').text()).not.toContain('Si toglie');
    });

    test('un\'anteprima che il browser non apre lascia il posto a una frase; un file nuovo rimette l\'anteprima', async () => {
        const w = monta();
        await w.get('[data-testid="anteprima-firma"]').trigger('error');

        const firma = casella(w, 'firma');
        expect(firma.find('[data-testid="anteprima-firma"]').exists()).toBe(false);
        expect(firma.text()).toContain('L\'anteprima non si apre');
        expect(firma.text()).toContain('Carica di nuovo il file');
        expect(firma.text()).toContain('Salvata');
        // Il logo non ne risente.
        expect(casella(w, 'logo').find('[data-testid="anteprima-logo"]').exists()).toBe(true);

        await scegli(w, 'firma', 'firma-nuova.png');
        expect(casella(w, 'firma').get('[data-testid="anteprima-firma"]').attributes('src')).toBe('blob:firma-nuova.png');
        expect(casella(w, 'firma').text()).not.toContain('non si apre');
    });
});

describe('impostazioniStampe — la firma disegnata (decisione 1039)', () => {
    beforeEach(() => {
        (URL as unknown as { createObjectURL: (f: File) => string }).createObjectURL = (f: File) => `blob:${f.name}`;
    });

    test('«Disegna la firma» sta sotto la casella della firma, con la firma e senza, e apre la finestra', async () => {
        for (const w of [monta(), monta({ firma_stampe_url: null })]) {
            const pulsante = w.get('[data-testid="casella-firma"] [data-testid="disegna-firma"]');
            expect(pulsante.text()).toBe('Disegna la firma');
            expect(pulsante.element.parentElement!.lastElementChild).toBe(pulsante.element);
            expect(w.findComponent({ name: 'FirmaDaDisegnare' }).props('open')).toBe(false);

            await pulsante.trigger('click');
            expect(w.findComponent({ name: 'FirmaDaDisegnare' }).props('open')).toBe(true);
        }
        // Il logo non si disegna.
        expect(monta().find('[data-testid="casella-logo"] [data-testid="disegna-firma"]').exists()).toBe(false);
    });

    test('la firma disegnata entra nella casella come un file scelto, «Da salvare», e parte con «Salva impostazioni»', async () => {
        const w = monta({ firma_da_ricaricare: 'La firma ha lo sfondo trasparente: caricala di nuovo.' });
        const disegnata = new File(['png'], 'firma-disegnata.png', { type: 'image/png' });
        w.findComponent({ name: 'FirmaDaDisegnare' }).vm.$emit('firma', disegnata);
        await nextTick();

        const casella = w.get('[data-testid="casella-firma"]');
        expect(casella.get('[data-testid="anteprima-firma"]').attributes('src')).toBe('blob:firma-disegnata.png');
        expect(casella.findAll('span').find((s) => s.text() === 'Da salvare')!.attributes('title')).toBe('firma-disegnata.png');
        expect(w.find('[data-testid="firma-da-ricaricare"]').exists()).toBe(false);

        const [, corpo] = invia(w);
        expect(corpo).toMatchObject({ firma_stampe: disegnata, delete_firma_stampe: false, logo_stampe: null, delete_logo_stampe: false });
    });

    test('dopo «Togli», una firma disegnata prende il suo posto: si manda quella, non la richiesta di toglierla', async () => {
        const w = monta();
        await w.get('[data-testid="rimuovi-firma"]').trigger('click');
        const disegnata = new File(['png'], 'firma-disegnata.png', { type: 'image/png' });
        w.findComponent({ name: 'FirmaDaDisegnare' }).vm.$emit('firma', disegnata);
        await nextTick();

        expect(invia(w)[1]).toMatchObject({ firma_stampe: disegnata, delete_firma_stampe: false });
    });
});
