// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import '../css/app.css';
import '../css/custom.css';

import { createInertiaApp, http, usePage } from '@inertiajs/vue3';
import { getInitialPageFromDOM } from '@inertiajs/core';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { DefineComponent } from 'vue';
import { createApp, h, watch } from 'vue'; 
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { initializeTheme } from './composables/useAppearance';
import { registraTracciamentoNavigazione } from './composables/useUrlPrecedente';
import money from 'v-money3';
import { i18nVue, loadLanguageAsync } from 'laravel-vue-i18n';
import FinestraConfermaPassword from './components/FinestraConfermaPassword.vue';
import { conConferma } from './lib/clientHttpConConferma';
import { buttaLaVoceDiUnAltro, chiHaApertoLaPagina, sorvegliaLaCronologia } from './lib/cronologiaDopoLUscita';
import { montaDopoLaLingua } from './lib/montaDopoLaLingua';
// Beta.12: i menu `v-select` si chiudono dopo la scelta, anche dentro una finestra (prima di ogni pagina).
import './lib/vSelectChiusoDopoLaScelta';
// Con un menu aperto Esc chiude il menu e non la finestra; una ricerca senza risultati lo dice nella lingua della pagina.
import './lib/vSelectDelProgramma';

// Prima di Inertia, che ascolta la stessa cronologia: dopo «Esci», «indietro» non ridisegna la pagina di chi è uscito (Coda 1206).
buttaLaVoceDiUnAltro(() => chiHaApertoLaPagina(getInitialPageFromDOM('app')));
sorvegliaLaCronologia(() => chiHaApertoLaPagina(usePage()));

createInertiaApp({
    // Una richiesta che riceve 423 «serve la password» apre la finestra della conferma e si rifà da sola, con gli stessi
    // dati, dentro la stessa visita (Coda 404).
    http: conConferma(http.getClient()),
    title: (title) => {
        const appName = usePage().props.name as string || 'KondoManager';
        return title ? `${title} - ${appName}` : appName;
    },
    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.vue`,
            import.meta.glob<DefineComponent>('./pages/**/*.vue'),
        ),
        setup({ el, App, props, plugin }) {
            // Prima del mount: l'evento `before` deve essere in ascolto già alla
            // primissima navigazione, altrimenti la provenienza iniziale si perde.
            registraTracciamentoNavigazione();

            // La finestra della conferma della password sta accanto alla pagina, una sola per l'applicazione: la apre
            // il 423 di un'azione sensibile, su qualunque pagina e con qualunque layout (Coda 404).
            const app = createApp({ render: () => [h(App, props), h(FinestraConfermaPassword)] })
                .use(plugin)
                .use(ZiggyVue)
                .use(money);

            // La pagina si monta quando il file della lingua è arrivato: prima si leggevano le chiavi al posto del testo (Code 188 e 885). Se non arriva,
            // dopo tre secondi si monta lo stesso.
            const quandoArrivaLaLingua = montaDopoLaLingua(() => {
                app.mount(el);

                // Usiamo un watcher dopo il mount per intercettare i cambiamenti di Inertia
                watch(
                    () => usePage().props.locale,
                    (newLocale) => {
                        if (newLocale) {
                            loadLanguageAsync(newLocale as string);
                        }
                    }
                );
            });

            app.use(i18nVue, {
                lang: props.initialPage.props.locale as string,
                resolve: async (lang: string) => {
                    const langs = import.meta.glob('../../lang/*.json');
                    return await langs[`../../lang/${lang}.json`]();
                },
                onLoad: quandoArrivaLaLingua,
            });
        },
    progress: {
        color: '#4B5563',
    },
});

// Imposta il tema al caricamento
initializeTheme();