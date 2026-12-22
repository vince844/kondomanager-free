<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida a cassetto delle pagine dei documenti dello studio (decisioni 927 e 933): elenco, categorie, carica e modifica.
 *
 * Testi a schema, una riga per voce: «Che cosa: come». Le regole delle linguette, delle card e dei filtri sono quelle di
 * `App\Services\Documenti\CardElencoDocumenti`; se una cambia lì, va cambiata anche qui.
 */
import { computed } from 'vue';
import { BookOpen, CheckCheck, ChevronRight, Eye, FileText, History, LayoutGrid, Search, Tags, Users } from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';

const props = withDefaults(
    defineProps<{
        open: boolean;
        variante: 'elenco' | 'categorie' | 'nuovo' | 'modifica';
        /** Il limite del file deciso dal server («20 MB»), per la voce del file. */
        limiteFile?: string | null;
    }>(),
    { limiteFile: null },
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

const titolo = computed(() => {
    if (props.variante === 'categorie') return 'Guida: le categorie dei documenti';
    if (props.variante === 'nuovo') return 'Guida: carica documento';
    if (props.variante === 'modifica') return 'Guida: modifica documento';
    return 'Guida: i documenti';
});

const descrizione = computed(() => {
    if (props.variante === 'elenco') return 'Trovare un documento, vedere che cosa aspetta lo studio, tenere in ordine le cartelle.';
    if (props.variante === 'categorie') return 'Le cartelle dell’archivio, uguali nel portale.';
    return 'Che cosa serve, e chi lo vedrà.';
});

const blocchi = computed<Blocco[]>(() => {
    if (props.variante === 'elenco') {
        return [
            {
                chiave: 'ricerca',
                icona: Search,
                titolo: 'Ricerca, filtri e ordine',
                voci: [
                    { titolo: 'Cerca:', testo: 'per nome, mentre scrivi.' },
                    { titolo: 'Categorie e condomini:', testo: 'dai due menu ne scegli uno o più; si tolgono dalle etichette sotto la barra.' },
                    { titolo: 'Filtri:', testo: '«Per persone scelte»: i documenti indirizzati solo ad alcune persone, non a tutto il condominio.' },
                    { titolo: 'Ordine:', testo: 'dai più recenti, di partenza, dai meno recenti o per nome.' },
                ],
            },
            {
                chiave: 'card',
                icona: LayoutGrid,
                titolo: 'Le linguette e le card',
                voci: [
                    { titolo: 'Le linguette:', testo: '«Tutti», «Pubblicati», «Non pubblicati»; un clic filtra l’elenco.' },
                    { titolo: 'Non pubblicati:', testo: 'in «Bozza», restano allo studio.' },
                    { titolo: 'Da approvare:', testo: 'caricati da chi non ha il permesso «Pubblica documenti archivio»: nel portale non si vedono finché lo studio non li approva. Sta dopo la riga perché può essere anche pubblicato.' },
                    { titolo: 'Le card:', testo: 'le tre categorie con più documenti e «Questo mese», caricati dal primo del mese; un clic filtra, un secondo clic toglie il filtro.' },
                    { titolo: 'Insieme:', testo: 'la linguetta e la card valgono insieme, per esempio i documenti da approvare caricati questo mese.' },
                    { titolo: 'Sotto l’elenco:', testo: 'lo spazio che occupa l’archivio e la dimensione media.' },
                ],
            },
            {
                chiave: 'documento',
                icona: FileText,
                titolo: 'La card del documento',
                voci: [
                    { titolo: 'Nome:', testo: 'apre «Modifica»; senza quel permesso scarica il PDF.' },
                    { titolo: 'Categorie:', testo: 'una si legge per nome; con due o più c’è il loro numero, che apre l’elenco.' },
                    { titolo: 'Menu «…»:', testo: 'scarica, modifica, sposta in, approva o togli l’approvazione, elimina.' },
                    { titolo: 'Sposta in:', testo: 'la spunta è dove sta ora; un clic e resta solo nella categoria scelta.' },
                    { titolo: 'Approva:', testo: 'lo pubblica e avvisa chi l’ha caricato, se ha acceso l’avviso. Con il portale dei condòmini spento resta approvato ma non pubblicato, e non parte nessuna email.' },
                    { titolo: 'In fondo:', testo: 'quando e da chi è stato caricato, quanto pesa, per quali condomini e persone.' },
                ],
            },
            // Le azioni in blocco (decisione 946): il blocco nuovo, in fondo.
            {
                chiave: 'insieme',
                icona: CheckCheck,
                titolo: 'Più documenti insieme',
                voci: [
                    { titolo: 'Seleziona:', testo: 'dalla casella di ogni card, o tutti quelli della pagina con la casella accanto alla ricerca. Al posto dei filtri compaiono le azioni.' },
                    { titolo: 'Approva:', testo: 'c’è se almeno uno è da approvare; li pubblica e avvisa chi li ha caricati, se ha acceso l’avviso, come dalla card. Con il portale dei condòmini spento restano approvati ma non pubblicati, e non parte nessuna email.' },
                    { titolo: 'Aggiungi una categoria:', testo: 'si aggiunge a quelle che hanno già; nessuna si toglie.' },
                    { titolo: 'Sposta in:', testo: 'restano solo nella categoria scelta; le altre si tolgono.' },
                    { titolo: 'Scarica ZIP:', testo: 'un file solo con i documenti scelti.' },
                    { titolo: 'Elimina:', testo: 'con la conferma; si eliminano anche le versioni di prima.' },
                    { titolo: 'Dopo un’azione:', testo: 'la selezione resta, per farne un’altra sugli stessi documenti.' },
                ],
            },
        ];
    }

    if (props.variante === 'categorie') {
        return [
            {
                chiave: 'categorie',
                icona: Tags,
                titolo: 'Le categorie',
                voci: [
                    { titolo: 'Nuova categoria:', testo: 'nome e descrizione, tutti e due obbligatori.' },
                    { titolo: 'Nome e «N documenti»:', testo: 'aprono l’archivio filtrato su quella categoria.' },
                    { titolo: 'Elimina:', testo: 'solo una categoria che nessun documento usa; altrimenti la finestra dice quali la usano.' },
                    { titolo: 'Sposta in:', testo: 'dalla stessa finestra: tutti insieme con le caselle, o ognuno dal menu della sua riga. Spostato tutto, chiede se eliminarla.' },
                    { titolo: 'Fatture:', testo: 'la usa il programma per gli allegati delle fatture: si rinomina, non si elimina.' },
                    { titolo: 'Storia:', testo: 'chi ha creato, cambiato o eliminato una categoria, e quando.' },
                ],
            },
        ];
    }

    const file = props.limiteFile ? `PDF, fino a ${props.limiteFile}.` : 'PDF.';
    const moduli: Blocco[] = [
        {
            chiave: 'contenuto',
            icona: FileText,
            titolo: 'Contenuto',
            voci: [
                { titolo: 'Obbligatori:', testo: 'nome, descrizione, file, almeno un condominio e una categoria.' },
                { titolo: 'File:', testo: file },
                { titolo: 'Nome:', testo: 'si propone dal nome del file, finché non lo scrivi tu.' },
            ],
        },
        {
            chiave: 'destinatari',
            icona: Users,
            titolo: 'Destinatari',
            voci: [
                { titolo: 'Condomini:', testo: 'lo vedono nel portale i loro condòmini.' },
                { titolo: 'Persone:', testo: 'solo se è per qualcuno in particolare.' },
            ],
        },
        {
            chiave: 'impostazioni',
            icona: Eye,
            titolo: 'Impostazioni',
            voci: [
                { titolo: 'Visibilità:', testo: '«Bozza» lo tiene allo studio. Con il portale dei condòmini spento un documento in «Bozza» resta in «Bozza» anche se scegli «Pubblicato», e non parte nessuna email.' },
                { titolo: 'Approvazione:', testo: 'senza il permesso «Pubblica documenti archivio» aspetta che lo studio lo approvi.' },
                { titolo: 'Categorie:', testo: 'le cartelle; «Nuova» ne crea una senza perdere il modulo.' },
            ],
        },
    ];

    if (props.variante === 'modifica') {
        moduli.push({
            chiave: 'versioni',
            icona: History,
            titolo: 'File, avvisi e versioni',
            voci: [
                { titolo: 'Sostituisci il file:', testo: 'quello di prima resta fra le «Versioni di prima».' },
                { titolo: 'Versioni di prima:', testo: 'si scaricano; l’amministratore le elimina una per una o tutte insieme, e non si torna indietro.' },
                { titolo: 'Avvisa via mail:', testo: 'manda una mail a chi era già destinatario e ha acceso l’avviso. Finché è una bozza, aspetta l’approvazione o il portale dei condòmini è spento, non parte niente.' },
                { titolo: 'Storia:', testo: 'chi ha cambiato che cosa, e quando.' },
            ],
        });
    }

    return moduli;
});
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" :data-guida="`${variante}-documenti-studio`">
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
