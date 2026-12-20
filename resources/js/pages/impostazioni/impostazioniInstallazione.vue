<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Questa installazione» (1.11.0-beta.33): i fatti dell'installazione, in numeri. I numeri arrivano dal server già decisi: lo spazio solo se c'è un
 * tetto, «Gestisci il tuo piano» solo se chi ospita ha dato un indirizzo, l'ultimo avvio solo nel contenitore.
 *
 * Nella grafica nuova, come le altre impostazioni: in alto «‹ Impostazioni» e «Guida» nera, per ultima; le card con i fatti (i condomini, lo spazio
 * quando c'è un tetto, dove stanno i documenti, la versione, l'ultimo avvio nel contenitore); sotto, il riquadro delle funzioni, una per riga, con lo
 * stato scritto in un badge. La pagina non cambia niente: niente «Salva», niente «Storia». Le traduzioni si leggono nel template, mai in una costante
 * al livello del modulo (TraduzioniNonSiCongelano); le parole nuove della pagina sono in italiano, come il gestionale.
 */
import { computed, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, Building2, ChevronLeft, ExternalLink, FolderOpen, HardDrive, Power, Tag } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import InstallazioneGuide from '@/components/guides/InstallazioneGuide.vue';
import { PULSANTE_CHIARO, PULSANTE_NERO, RIGA, RIQUADRO, SPIEGAZIONE_RIGA, TESTA_RIQUADRO, TITOLO_RIGA } from '@/components/impostazioni/caselle/classi';

interface Props {
    versione: string;
    condomini: number;
    condomini_dimostrativi: number;
    limite_condomini: number;
    spazio_usato_byte: number | null;
    limite_spazio_byte: number | null;
    funzioni: Record<string, boolean>;
    documenti_stato: 'esterni' | 'su_volume' | 'effimeri';
    gestione_piano_url: string | null;
    // L'ultimo avvio del contenitore; fuori dal contenitore, o senza diario, non arriva.
    ultimo_avvio?: { esito: 'riuscito' | 'fallito' | 'interrotto'; passo: string | null; data: string; ora: string; secondi: number | null } | null;
}

const props = defineProps<Props>();
const page = usePage();
const locale = computed(() => (page.props.locale as string) || 'it');

const mostraGuida = ref(false);

const formattaByte = (byte: number): string => {
    const gb = byte / (1024 * 1024 * 1024);
    if (gb >= 1) return new Intl.NumberFormat(locale.value, { maximumFractionDigits: 2 }).format(gb) + ' GB';
    const mb = byte / (1024 * 1024);

    return new Intl.NumberFormat(locale.value, { maximumFractionDigits: 1 }).format(mb) + ' MB';
};

const percentuale = (usato: number, limite: number): number => Math.min(100, Math.round((usato / limite) * 100));

const VERDE = 'text-emerald-700 dark:text-emerald-400';
/** Le card: il riquadro, l'etichetta piccola con l'icona, il dato accanto al valore in grigio («+ 3 dimostrativi», «di 5 GB»). */
const CARD = [RIQUADRO, 'min-w-0 px-4 py-3.5'];
const ETICHETTA_CARD = 'flex items-center gap-1.5 text-xs font-medium text-muted-foreground';
const ACCANTO = 'text-sm font-medium text-muted-foreground';
const BADGE_ACCESA = 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300';
const BADGE_SPENTA = 'border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300';

/** La card dei condomini: i veri, sul tetto quando c'è; accanto i dimostrativi, che contano nel tetto (lo dice la guida). */
const cardDeiCondomini = computed(() => {
    const demo = props.condomini_dimostrativi;

    return {
        valore: props.limite_condomini > 0 ? `${props.condomini} di ${props.limite_condomini}` : String(props.condomini),
        accanto: demo > 0 ? (demo === 1 ? '+ 1 dimostrativo' : `+ ${demo} dimostrativi`) : '',
    };
});

/** Lo spazio si mostra solo con un tetto: senza, il server non lo misura (roadmap, Coda 55). */
const spazio = computed(() => (props.limite_spazio_byte !== null && props.spazio_usato_byte !== null
    ? { usato: props.spazio_usato_byte, limite: props.limite_spazio_byte }
    : null));

const DOVE_STANNO_I_DOCUMENTI: Record<Props['documenti_stato'], string> = {
    esterni: 'Su un disco esterno (S3)',
    su_volume: 'Su un volume separato',
    effimeri: 'Sul disco locale',
};

/** L'ultimo avvio del contenitore: com'è andato in una parola, e accanto quando; se non è riuscito, anche il passo. */
const cardDellAvvio = computed(() => {
    const avvio = props.ultimo_avvio;
    if (!avvio) return null;
    const quando = `${avvio.data}, ${avvio.ora}`;
    if (avvio.esito === 'riuscito') return { valore: 'Riuscito', colore: VERDE, accanto: `${quando}, in ${avvio.secondi ?? 0} secondi` };
    const alPasso = `${quando}, al passo «${avvio.passo ?? ''}»`;
    if (avvio.esito === 'fallito') return { valore: 'Non riuscito', colore: 'text-rose-700 dark:text-rose-400', accanto: alPasso };

    return { valore: 'Non concluso', colore: 'text-amber-700 dark:text-amber-400', accanto: alPasso };
});

/** Quante card ci sono: tre sempre, lo spazio con un tetto, l'ultimo avvio nel contenitore. La griglia si allarga con loro. */
const GRIGLIE: Record<number, string> = { 3: 'md:grid-cols-3', 4: 'sm:grid-cols-2 lg:grid-cols-4', 5: 'sm:grid-cols-2 lg:grid-cols-5' };
const griglia = computed(() => GRIGLIE[3 + (spazio.value ? 1 : 0) + (cardDellAvvio.value ? 1 : 0)]);

/** Le funzioni, nell'ordine di sempre: il nome e che cosa vuol dire quando è accesa. Dove si accendono lo dice la guida. */
const FUNZIONI = [
    { chiave: 'aggiornamenti_in_app', nome: 'Aggiornamenti dal pannello', spiegazione: 'Il programma controlla se è uscita una versione nuova e si aggiorna da «Aggiornamenti sistema».' },
    { chiave: 'controllo_versione_nuova', nome: 'Avviso della versione nuova', spiegazione: 'Dove il programma non si aggiorna dal pannello: dice solo che è uscita una versione nuova.' },
    { chiave: 'pianificatore_esterno', nome: 'Lavori da cron-job.org', spiegazione: 'I lavori automatici li fa partire cron-job.org. Si cambia in «Automazione cloud».' },
    { chiave: 'pianificatore_dell_installazione', nome: 'Pianificatore di chi gestisce l\'installazione', spiegazione: 'I lavori automatici partono da soli: lo studio non ha niente da impostare.' },
    { chiave: 'backup', nome: 'Backup interni', spiegazione: 'Il programma crea i suoi backup, in «Backup e ripristino».' },
    { chiave: 'archiviazione_esterna', nome: 'Archiviazione esterna', spiegazione: 'I documenti caricati stanno su un disco S3, fuori dal server.' },
    { chiave: 'posta_dell_installazione', nome: 'Posta di chi gestisce l\'installazione', spiegazione: 'Le email partono da un servizio preparato da chi gestisce l\'installazione. La PEC la imposta sempre lo studio.' },
];

const funzioni = computed(() => FUNZIONI.map((f) => ({ ...f, accesa: props.funzioni[f.chiave] === true })));
</script>

<template>
    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <Head :title="trans('impostazioni.header.installazione_title')" />

        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-8 sm:px-6 md:pt-6">
            <h1 class="sr-only">{{ trans('impostazioni.header.installazione_title') }}</h1>

            <!-- In alto: «‹ Impostazioni» a sinistra; a destra «Gestisci il tuo piano», quando chi ospita ha dato un indirizzo, e «Guida» nera, per ultima. -->
            <div class="sm:min-h-[38px] flex flex-wrap items-center justify-between gap-2">
                <Link href="/impostazioni" data-azione="impostazioni" :class="PULSANTE_CHIARO">
                    <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ trans('impostazioni.label.settings') }}</span>
                </Link>
                <div class="flex flex-wrap items-center gap-2">
                    <a v-if="gestione_piano_url" :href="gestione_piano_url" target="_blank" rel="noopener" data-azione="gestione-piano" :class="PULSANTE_CHIARO">
                        <span>{{ trans('impostazioni.installazione.gestione_piano') }}</span>
                        <ExternalLink class="size-3.5 shrink-0" aria-hidden="true" />
                    </a>
                    <button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="mostraGuida = true">
                        <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Guida</span>
                    </button>
                </div>
            </div>

            <!-- Le card: i fatti dell'installazione, solo il dato; che cosa vuol dire lo dice la guida. -->
            <div class="grid grid-cols-1 gap-3" :class="griglia" data-testid="card-dell-installazione">
                <div :class="CARD" data-card="condomini">
                    <p :class="ETICHETTA_CARD"><Building2 class="size-3.5 shrink-0" aria-hidden="true" /> Condomini</p>
                    <p class="mt-1 text-lg font-semibold tabular-nums" :class="condomini === 0 ? 'text-muted-foreground' : 'text-foreground'" data-valore>
                        {{ cardDeiCondomini.valore }} <span v-if="cardDeiCondomini.accanto" :class="ACCANTO" data-accanto>{{ cardDeiCondomini.accanto }}</span>
                    </p>
                </div>

                <div v-if="spazio" :class="CARD" data-card="spazio">
                    <p :class="ETICHETTA_CARD"><HardDrive class="size-3.5 shrink-0" aria-hidden="true" /> Spazio dei documenti</p>
                    <p class="mt-1 text-lg font-semibold tabular-nums" :class="spazio.usato === 0 ? 'text-muted-foreground' : 'text-foreground'" data-valore>
                        {{ formattaByte(spazio.usato) }} <span :class="ACCANTO" data-accanto>di {{ formattaByte(spazio.limite) }}</span>
                    </p>
                    <div class="mt-2 h-1.5 w-full overflow-hidden rounded-sm bg-muted" role="presentation">
                        <div class="h-1.5 rounded-sm bg-neutral-900 dark:bg-neutral-100" data-barra :style="{ width: percentuale(spazio.usato, spazio.limite) + '%' }" />
                    </div>
                </div>

                <div :class="CARD" data-card="documenti">
                    <p :class="ETICHETTA_CARD"><FolderOpen class="size-3.5 shrink-0" aria-hidden="true" /> Dove stanno i documenti</p>
                    <p class="mt-1 text-lg font-semibold text-foreground" data-valore>{{ DOVE_STANNO_I_DOCUMENTI[documenti_stato] }}</p>
                </div>

                <div :class="CARD" data-card="versione">
                    <p :class="ETICHETTA_CARD"><Tag class="size-3.5 shrink-0" aria-hidden="true" /> Versione</p>
                    <p class="mt-1 text-lg font-semibold tabular-nums text-foreground" data-valore>{{ versione }}</p>
                </div>

                <div v-if="cardDellAvvio" :class="CARD" data-card="ultimo-avvio" data-testid="ultimo-avvio">
                    <p :class="ETICHETTA_CARD"><Power class="size-3.5 shrink-0" aria-hidden="true" /> L'ultimo avvio</p>
                    <p class="mt-1 text-lg font-semibold break-words" :class="cardDellAvvio.colore" data-valore>
                        {{ cardDellAvvio.valore }} <span :class="ACCANTO" data-accanto>{{ cardDellAvvio.accanto }}</span>
                    </p>
                </div>
            </div>

            <!-- Le funzioni: una per riga, con lo stato scritto in un badge. Si decidono da fuori; dove, lo dice la guida. -->
            <section :class="RIQUADRO" data-testid="riquadro-funzioni">
                <div :class="TESTA_RIQUADRO">
                    <h2 class="text-sm font-semibold text-foreground">Funzioni</h2>
                    <p class="text-xs text-muted-foreground">Che cosa è acceso in questa installazione. Si cambia da fuori, non da qui: la guida dice dove.</p>
                </div>
                <ul class="divide-y divide-border border-t border-border">
                    <li v-for="f in funzioni" :key="f.chiave" :class="[RIGA, 'flex items-start justify-between gap-4']" :data-funzione="f.chiave">
                        <div class="min-w-0 flex-1">
                            <p :class="TITOLO_RIGA">{{ f.nome }}</p>
                            <p :class="SPIEGAZIONE_RIGA">{{ f.spiegazione }}</p>
                            <!-- Il controllo della versione nuova esce dall'installazione: si dichiara che cosa manda e come si spegne. -->
                            <p v-if="f.chiave === 'controllo_versione_nuova' && f.accesa" class="mt-1 text-xs leading-snug text-foreground" data-testid="nota-controllo-versione">
                                {{ trans('impostazioni.installazione.controllo_versione_nuova_nota') }}
                            </p>
                        </div>
                        <span class="mt-0.5 inline-flex shrink-0 items-center rounded-md border px-1.5 py-px text-xs font-medium whitespace-nowrap"
                            :class="f.accesa ? BADGE_ACCESA : BADGE_SPENTA" data-stato :data-accesa="f.accesa ? '' : undefined">
                            {{ f.accesa ? 'Accesa' : 'Spenta' }}
                        </span>
                    </li>
                </ul>
            </section>
        </div>

        <InstallazioneGuide v-model:open="mostraGuida" />
    </AppLayout>
</template>
