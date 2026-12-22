<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida a cassetto delle pagine «Allegati» e «Commenti» dello studio (decisione 940).
 *
 * Testi a schema, una riga per voce: «Che cosa: come». Le regole delle card e dei filtri sono quelle di
 * `App\Services\Allegati\CardElencoAllegati` e `App\Services\Commenti\CardElencoCommenti`; se una cambia lì, va cambiata
 * anche qui. «Nascosti» c'è solo per chi modera, come la sua linguetta (decisione 971).
 */
import { computed } from 'vue';
import { BookOpen, CheckCheck, ChevronRight, LayoutGrid, MessageSquare, Paperclip, Search } from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';

const props = withDefaults(
    defineProps<{
        open: boolean;
        variante: 'allegati' | 'commenti';
        modera?: boolean;
    }>(),
    { modera: true },
);

defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

interface Voce {
    titolo: string;
    testo: string;
}

interface Blocco {
    chiave: string;
    icona: typeof Search;
    titolo: string;
    voci: Voce[];
}

const allegati = computed(() => props.variante === 'allegati');

const titolo = computed(() => (allegati.value ? 'Guida: gli allegati' : 'Guida: i commenti'));
const descrizione = computed(() =>
    allegati.value
        ? 'I file di segnalazioni e comunicazioni di tutti i condomini, in un posto solo.'
        : 'I commenti di segnalazioni e comunicazioni di tutti i condomini, in un posto solo.',
);

const blocchi = computed<Blocco[]>(() => {
    if (allegati.value) {
        return [
            {
                chiave: 'card',
                icona: LayoutGrid,
                titolo: 'Linguette e card',
                voci: [
                    { titolo: 'Linguette:', testo: 'Tutti, Pubblicati, Da approvare; una alla volta.' },
                    { titolo: 'Da approvare:', testo: 'caricati da chi non pubblica da solo: nel portale non si vedono finché lo studio non li approva.' },
                    { titolo: 'Card:', testo: 'nelle segnalazioni, nelle comunicazioni, questo mese; un secondo clic le spegne.' },
                    { titolo: 'Insieme:', testo: 'la linguetta, la card e i filtri valgono tutti insieme.' },
                    { titolo: 'Sotto l’elenco:', testo: 'lo spazio che occupano gli allegati e la dimensione media.' },
                ],
            },
            {
                chiave: 'ricerca',
                icona: Search,
                titolo: 'Ricerca e filtri',
                voci: [
                    { titolo: 'Cerca:', testo: 'nel nome del file, nell’elemento e in chi l’ha caricato.' },
                    { titolo: 'Condominio:', testo: 'dal menu, con quanti allegati ha ognuno.' },
                    { titolo: 'Filtri:', testo: 'dove è stato caricato, il tipo di file, chi l’ha caricato, i file di più di 5 MB, le date.' },
                    { titolo: 'Da «Modera»:', testo: '«Da fare» apre la pagina sui file di un elemento; l’etichetta sotto la barra lo toglie.' },
                ],
            },
            {
                chiave: 'allegato',
                icona: Paperclip,
                titolo: 'La card dell’allegato',
                voci: [
                    { titolo: 'Nome:', testo: 'apre il file in una scheda nuova.' },
                    { titolo: '«In …»:', testo: 'apre la segnalazione o la comunicazione.' },
                    { titolo: 'Approva:', testo: 'lo pubblica e avvisa chi l’ha caricato, se ha acceso l’avviso.' },
                    { titolo: 'In fondo:', testo: 'quando e da chi è stato caricato, quanto pesa, per quali condomini.' },
                ],
            },
            {
                chiave: 'insieme',
                icona: CheckCheck,
                titolo: 'Più allegati insieme',
                voci: [
                    { titolo: 'Seleziona:', testo: 'dalla casella di ogni card, o tutti quelli della pagina con la casella accanto alla ricerca. Al posto dei filtri compaiono le azioni.' },
                    { titolo: 'Approva o elimina:', testo: 'compaiono se valgono per tutti quelli scelti.' },
                    { titolo: 'Scarica in ZIP:', testo: 'quelli scelti, o in alto tutti quelli della ricerca: cartelle per condominio, tipo ed elemento, con il riepilogo elenco.csv.' },
                ],
            },
        ];
    }

    return [
        {
            chiave: 'card',
            icona: LayoutGrid,
            titolo: 'Linguette e card',
            voci: [
                { titolo: 'Linguette:', testo: props.modera ? 'Tutti, Pubblicati, In attesa, Nascosti; una alla volta.' : 'Tutti, Pubblicati, In attesa; una alla volta.' },
                { titolo: 'In attesa:', testo: 'scritti da chi non pubblica da solo: aspettano che lo studio li approvi.' },
                ...(props.modera ? [{ titolo: 'Nascosti:', testo: 'tolti dalla vista dallo studio: nel portale non li vede più nessuno.' }] : []),
                { titolo: 'Card:', testo: 'nelle segnalazioni, nelle comunicazioni, questo mese; un secondo clic le spegne.' },
                { titolo: 'Insieme:', testo: 'la linguetta, la card e i filtri valgono tutti insieme.' },
            ],
        },
        {
            chiave: 'ricerca',
            icona: Search,
            titolo: 'Ricerca e filtri',
            voci: [
                { titolo: 'Cerca:', testo: 'nel testo, nell’elemento e in chi l’ha scritto.' },
                { titolo: 'Condominio:', testo: 'dal menu, con quanti commenti ha ognuno.' },
                { titolo: 'Filtri:', testo: 'dove è stato scritto, le discussioni con una persona, chi l’ha scritto, i modificati, le date.' },
                { titolo: 'Da «Modera»:', testo: '«Da fare» apre la pagina sui commenti di un elemento; l’etichetta sotto la barra lo toglie.' },
            ],
        },
        {
            chiave: 'commento',
            icona: MessageSquare,
            titolo: 'La card del commento',
            voci: [
                { titolo: 'Chi e dove:', testo: 'chi l’ha scritto e sotto quale elemento; il nome dell’elemento apre la scheda.' },
                { titolo: 'Approva:', testo: 'un commento in attesa diventa visibile.' },
                { titolo: 'Rispondi:', testo: 'scrivi sotto il commento, nella stessa discussione: in una discussione con una persona la leggono solo quella persona e lo studio.' },
                { titolo: 'Nascondi:', testo: 'lo toglie dalla vista e avvisa chi l’ha scritto, se ha acceso l’avviso; «Mostra di nuovo» lo rimette.' },
            ],
        },
        {
            chiave: 'insieme',
            icona: CheckCheck,
            titolo: 'Più commenti insieme',
            voci: [
                { titolo: 'Seleziona:', testo: 'dalla casella di ogni card, o tutti quelli della pagina con la casella accanto alla ricerca. Al posto dei filtri compaiono le azioni.' },
                { titolo: 'Le azioni:', testo: 'valgono per quelli che la scheda ti consente; il messaggio dice quanti sono stati fatti.' },
            ],
        },
    ];
});
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" :data-guida="`${variante}-studio`">
            <div class="px-6 py-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
                            <BookOpen class="size-5" aria-hidden="true" />
                        </div>
                        <SheetTitle class="text-xl font-bold tracking-tight">{{ titolo }}</SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">{{ descrizione }}</SheetDescription>
                </SheetHeader>

                <div class="space-y-6 text-sm text-foreground/85">
                    <section v-for="blocco in blocchi" :key="blocco.chiave" :data-sezione-guida="blocco.chiave">
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <component :is="blocco.icona" class="size-4" aria-hidden="true" />
                            {{ blocco.titolo }}
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li v-for="voce in blocco.voci" :key="voce.titolo" class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>{{ voce.titolo }}</strong> {{ voce.testo }}</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
