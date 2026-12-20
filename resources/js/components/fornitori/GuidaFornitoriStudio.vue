<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida a cassetto delle pagine dei fornitori (decisione 925): elenco, nuovo fornitore e modifica.
 *
 * Testi a schema, una riga per voce: «Che cosa: come». Le regole delle card e dei filtri sono quelle di
 * `App\Services\Fornitori\CardElencoFornitori`; se una cambia lì, va cambiata anche qui.
 */
import { computed } from 'vue';
import { BookOpen, CheckCheck, ChevronRight, Info, LayoutGrid, ListFilter, Receipt, Search, Truck } from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';

const props = defineProps<{
    open: boolean;
    variante: 'elenco' | 'nuovo' | 'modifica';
}>();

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

const titolo = computed(() => {
    if (props.variante === 'nuovo') return 'Guida: nuovo fornitore';
    if (props.variante === 'modifica') return 'Guida: modifica fornitore';
    return 'Guida: i fornitori';
});

const descrizione = computed(() =>
    props.variante === 'elenco'
        ? 'Cercare un fornitore, vedere a chi si deve pagare, tenere in ordine categorie e contatti.'
        : 'Che cosa serve davvero, e che cosa cambia nelle fatture.',
);

const blocchi = computed<Blocco[]>(() => {
    if (props.variante === 'elenco') {
        return [
            {
                chiave: 'ricerca',
                icona: Search,
                titolo: 'Ricerca, filtri e ordinamento',
                voci: [
                    { titolo: 'Cerca:', testo: 'per ragione sociale, mentre scrivi.' },
                    { titolo: 'Categorie:', testo: 'dal menu «Tutte le categorie» ne scegli una o più; si tolgono dalle etichette sotto la barra.' },
                    { titolo: 'Condomini:', testo: 'dal menu «Tutti i condomini», i fornitori con fatture in quel condominio.' },
                    { titolo: 'Ordina:', testo: 'per ragione sociale, categoria o indirizzo, nei due versi.' },
                ],
            },
            {
                chiave: 'filtri',
                icona: ListFilter,
                titolo: 'Il menu «Filtri»',
                voci: [
                    { titolo: 'Più voci:', testo: 'nello stesso gruppo si sommano, fra gruppi valgono tutte insieme.' },
                    { titolo: 'Da sistemare:', testo: '«Senza categoria», «Senza contatti», «Senza P.IVA né codice fiscale».' },
                    { titolo: 'Fatture:', testo: '«Con fatture scadute», «Nessuna fattura».' },
                    { titolo: 'Fisco:', testo: '«Regime forfetario», «Non residenti in Italia».' },
                    { titolo: 'Stato:', testo: '«Attivi», «Sospesi», «Cessati».' },
                ],
            },
            {
                chiave: 'card',
                icona: LayoutGrid,
                titolo: 'Le card dei numeri',
                voci: [
                    { titolo: 'Un clic:', testo: 'filtra l’elenco; un secondo clic torna a «Tutti».' },
                    { titolo: 'Da pagare:', testo: 'almeno una fattura aperta o pagata in parte, in qualunque condominio. Le note di credito non contano.' },
                    { titolo: 'Senza IBAN:', testo: 'né l’IBAN principale né un conto corrente con l’IBAN: nei bonifici va scritto a mano.' },
                    { titolo: 'Con ritenuta:', testo: 'le loro fatture passano dallo scadenzario delle ritenute e dall’F24.' },
                ],
            },
            {
                chiave: 'scheda',
                icona: Truck,
                titolo: 'Scheda, referenti e azioni',
                voci: [
                    { titolo: 'Nome:', testo: 'apre la scheda del fornitore, con rappresentanti, situazione debitoria e documenti.' },
                    { titolo: 'Referenti in fondo alla card:', testo: 'il nome apre la persona nella rubrica; «N referenti» apre il cassetto.' },
                    { titolo: 'Menu «…»:', testo: 'modifica o eliminazione. Con fatture registrate non si elimina: si mette «Cessato».' },
                ],
            },
            // Le azioni in blocco (decisione 946): il blocco nuovo, in fondo.
            {
                chiave: 'insieme',
                icona: CheckCheck,
                titolo: 'Più fornitori insieme',
                voci: [
                    { titolo: 'Seleziona:', testo: 'dalla casella di ogni card, o tutti quelli della pagina con la casella accanto alla ricerca. Al posto dei filtri compaiono le azioni.' },
                    { titolo: 'Categoria:', testo: 'una per fornitore: la scelta prende il posto di quella di prima; «Nessuna» la toglie.' },
                    { titolo: 'Excel, CSV e Stampa:', testo: 'ragione sociale, partita IVA, categoria, indirizzo e contatti dei fornitori scelti; nella stampa scegli le colonne e il foglio. Per tutto l’elenco, con i filtri di ora, c’è «Esporta» in alto.' },
                    { titolo: 'Elimina:', testo: 'non c’è per più fornitori insieme: uno alla volta, dal menu «…».' },
                ],
            },
        ];
    }

    const principali: Voce[] = [
        ...(props.variante === 'modifica'
            ? [{ titolo: 'Stato:', testo: '«Cessato» per chi non lavora più con lo studio ma ha fatture.' }]
            : []),
        { titolo: 'Obbligatoria:', testo: 'solo la ragione sociale.' },
        { titolo: 'Partita IVA e codice fiscale:', testo: 'servono per leggere le fatture elettroniche e per l’F24.' },
        { titolo: 'Categoria:', testo: 'la scegli o la crei al volo con «Nuova».' },
    ];

    // «Nuovo fornitore» nella forma A (decisione 1461): i dati di tutti i giorni in vista, il resto in «Altri dati», chiuso.
    if (props.variante === 'nuovo') {
        return [
            { chiave: 'principali', icona: Truck, titolo: 'Dati principali e recapiti', voci: [...principali, { titolo: 'Recapiti:', testo: 'il telefono e l’email; cellulare, PEC, fax e sito sono in «Altri dati».' }] },
            {
                chiave: 'pagamenti',
                icona: Receipt,
                titolo: 'Pagamenti',
                voci: [
                    { titolo: 'IBAN:', testo: 'si propone da solo nei bonifici.' },
                    { titolo: 'Come si paga:', testo: 'la frase dice la modalità e i giorni; «Cambia» li apre. Di solito bonifico bancario a 30 giorni dalla fattura.' },
                    { titolo: 'Scadenza:', testo: 'giorni dalla data della fattura, con «−» e «+» o scritti a mano; con 0 si paga alla data della fattura.' },
                ],
            },
            {
                chiave: 'fisco',
                icona: Info,
                titolo: 'Ritenuta',
                voci: [
                    { titolo: 'Ritenuta:', testo: 'l’interruttore apre il regime: aliquota e codice tributo si calcolano da soli.' },
                    { titolo: 'Valori a mano:', testo: 'solo per un caso che il regime non copre.' },
                ],
            },
            {
                chiave: 'altri',
                icona: LayoutGrid,
                titolo: 'Altri dati',
                voci: [
                    { titolo: 'Che cosa c’è:', testo: 'sede, altri recapiti, rappresentante, dati societari, residenza fiscale e regime forfetario, note.' },
                    { titolo: 'Rappresentante:', testo: 'il primo, dalla rubrica; gli altri dalla scheda.' },
                    { titolo: 'Forfetario:', testo: 'niente ritenuta d’acconto, per legge, anche con la ritenuta accesa.' },
                    { titolo: 'Un errore:', testo: 'se è in un campo chiuso, al salvataggio «Altri dati» si apre da solo e la pagina scende al campo.' },
                ],
            },
        ];
    }

    return [
        { chiave: 'principali', icona: Truck, titolo: 'Dati principali', voci: principali },
        {
            chiave: 'pagamenti',
            icona: Receipt,
            titolo: 'Pagamenti',
            voci: [
                { titolo: 'IBAN:', testo: 'si propone da solo nei bonifici.' },
                { titolo: 'Scadenza:', testo: 'giorni dalla data della fattura; la scadenza si calcola da sola.' },
            ],
        },
        {
            chiave: 'fisco',
            icona: Info,
            titolo: 'Fisco e ritenuta',
            voci: [
                { titolo: 'Forfetario:', testo: 'niente ritenuta d’acconto, per legge.' },
                { titolo: 'Ritenuta:', testo: 'scegli il regime: aliquota e codice tributo si calcolano da soli.' },
                { titolo: 'Valori a mano:', testo: 'solo per un caso che il regime non copre.' },
            ],
        },
    ];
});
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" :data-guida="`${variante}-fornitori-studio`">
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
