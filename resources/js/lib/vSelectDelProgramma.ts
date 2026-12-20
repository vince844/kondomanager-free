// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Tre correzioni dei menu `v-select` che valgono per tutto il programma, in un posto solo, come `vSelectChiusoDopoLaScelta`. Il file si carica da `app.ts`,
 * prima di ogni pagina.
 *
 * - Coda 862: con un menu aperto, Esc si ferma al menu e lo chiude. `vue-select` non fermava il tasto, che arrivava fino alla finestra (reka-ui lo ascolta
 *   su `window`) e la chiudeva, con ciò che vi si era scritto. Con il menu chiuso il tasto sale come prima: il secondo Esc chiude la finestra. Se nella
 *   ricerca c'è del testo, il primo Esc lo toglie, come fa `vue-select`.
 * - Coda 842: la frase di una ricerca che non trova niente, per i menu che non ne hanno una loro (lo slot `no-options`). `vue-select` la scrive fissa in
 *   inglese. Il gestionale è solo in italiano; le pagine del portale, tradotte, la mostrano nella loro lingua.
 * - Coda 1070: le parole che `vue-select` scrive fisse in inglese per chi usa un lettore di schermo («Search for option», «Clear Selected», «Deselect …»).
 */
import vSelect from 'vue-select';
import { createTextVNode } from 'vue';
import { getActiveLanguage } from 'laravel-vue-i18n';

const NESSUN_RISULTATO: Record<string, string> = {
    it: 'Nessun risultato.',
    en: 'No results.',
    es: 'Sin resultados.',
    pt: 'Nenhum resultado.',
};

/** Le parole dei pulsanti del menu, per il lettore di schermo e nel suggerimento: cerca, togli la scelta, togli una voce. */
const PAROLE: Record<string, { cerca: string; togli: string; togliUna: (voce: string) => string }> = {
    it: { cerca: 'Scegli o cerca una voce', togli: 'Togli la scelta', togliUna: (voce) => `Togli ${voce}` },
    en: { cerca: 'Choose or search an option', togli: 'Clear the selection', togliUna: (voce) => `Remove ${voce}` },
    es: { cerca: 'Elige o busca una opción', togli: 'Quitar la selección', togliUna: (voce) => `Quitar ${voce}` },
    pt: { cerca: 'Escolha ou procure uma opção', togli: 'Remover a escolha', togliUna: (voce) => `Remover ${voce}` },
};

interface Menu {
    $el: HTMLElement;
    dropdownOpen: boolean;
    $: { slots: Record<string, unknown> };
}

type Tasto = ((this: Menu, evento: KeyboardEvent) => unknown) & { escSiFermaAlMenu?: true };

interface Componente {
    methods?: Record<string, Tasto>;
    mixins?: unknown[];
    conLaFraseDelProgramma?: true;
}

const lingua = (): string => (getActiveLanguage() ?? 'it').slice(0, 2);

function frase(): string {
    return NESSUN_RISULTATO[lingua()] ?? NESSUN_RISULTATO.it;
}

function chiama(elemento: Element, nome: string): void {
    elemento.setAttribute('aria-label', nome);
    if (elemento.hasAttribute('title')) elemento.setAttribute('title', nome);
}

/** Le parole inglesi del menu, riscritte dopo ogni disegno. Solo quelle di `vue-select`: un nome dato dalla pagina resta. */
function traduciIPulsanti(radice: unknown): void {
    if (!(radice instanceof Element)) return;
    const parole = PAROLE[lingua()] ?? PAROLE.it;
    radice.querySelectorAll('[aria-label="Search for option"]').forEach((e) => chiama(e, parole.cerca));
    radice.querySelectorAll('[aria-label="Clear Selected"]').forEach((e) => chiama(e, parole.togli));
    radice.querySelectorAll('[aria-label^="Deselect "]').forEach((e) => chiama(e, parole.togliUna(e.getAttribute('aria-label')!.slice('Deselect '.length))));
}

/** Scrive la frase al posto di quella inglese, solo se la pagina non ne ha data una. */
function daiLaFrase(menu: Menu): void {
    if (!menu.$.slots['no-options']) {
        menu.$.slots['no-options'] = () => [createTextVNode(frase())];
    }
}

/** La frase si rimette a ogni ridisegno: la pagina che si aggiorna riscrive gli slot del menu. */
const laFrase = {
    created(this: Menu) {
        daiLaFrase(this);
    },
    beforeUpdate(this: Menu) {
        daiLaFrase(this);
    },
    mounted(this: Menu) {
        traduciIPulsanti(this.$el);
    },
    updated(this: Menu) {
        traduciIPulsanti(this.$el);
    },
};

/** Mette le tre correzioni nel componente dato (di serie quello di `vue-select`). Una volta sola. */
export function mettiNeiMenuDelProgramma(componente: unknown = vSelect): void {
    const c = componente as Componente;

    const originale = c.methods?.onSearchKeyDown;
    if (c.methods && originale && !originale.escSiFermaAlMenu) {
        const conEsc: Tasto = function (this: Menu, evento: KeyboardEvent) {
            if ((evento.key === 'Escape' || evento.keyCode === 27) && this.dropdownOpen) {
                evento.stopPropagation();
            }

            return originale.call(this, evento);
        };
        conEsc.escSiFermaAlMenu = true;
        c.methods.onSearchKeyDown = conEsc;
    }

    if (!c.conLaFraseDelProgramma) {
        c.mixins = [...(c.mixins ?? []), laFrase];
        c.conLaFraseDelProgramma = true;
    }
}

mettiNeiMenuDelProgramma();
