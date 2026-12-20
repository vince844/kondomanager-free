<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida a cassetto della scheda del fornitore e delle categorie (decisione 947): una variante per linguetta, una per
 * il modulo di un documento e una per le categorie. Prende il posto dei tre riquadri colorati in testa alle pagine di
 * prima, con gli stessi contenuti a schema, una riga per voce: «Che cosa: come».
 */
import { computed } from 'vue';
import {
    Archive,
    BookOpen,
    Building2,
    ChevronRight,
    Contact,
    FileText,
    History,
    Landmark,
    Percent,
    ReceiptText,
    Scale,
    Tag,
    UploadCloud,
    UsersRound,
    Wallet,
} from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';

export type VarianteGuidaFornitore = 'dettagli' | 'referenti' | 'debiti' | 'documenti' | 'documento' | 'categorie';

const props = defineProps<{
    open: boolean;
    variante: VarianteGuidaFornitore;
    /** Il limite dei file del server, per le varianti dei documenti. */
    limiteFile?: string;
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
    icona: typeof Tag;
    titolo: string;
    voci: Voce[];
}

const TITOLI: Record<VarianteGuidaFornitore, [string, string]> = {
    dettagli: ['Guida: la scheda del fornitore', 'I dati del fornitore in sola lettura: si cambiano da «Modifica dati».'],
    referenti: ['Guida: i referenti', 'Le persone che lavorano per il fornitore, con il loro ruolo.'],
    debiti: ['Guida: la situazione debitoria', 'I debiti verso il fornitore di prima dell’esercizio aperto.'],
    documenti: ['Guida: i documenti del fornitore', 'Contratti, DURC, visure: quello che riguarda il fornitore.'],
    documento: ['Guida: carica documento', 'Il file, il nome e una descrizione per ritrovarlo.'],
    categorie: ['Guida: le categorie dei fornitori', 'Il mestiere di ogni fornitore, per cercarlo e filtrarlo.'],
};

const titolo = computed(() => TITOLI[props.variante][0]);
const descrizione = computed(() => TITOLI[props.variante][1]);
const limite = computed(() => props.limiteFile ?? 'il limite del server');

const blocchi = computed<Blocco[]>(() => {
    switch (props.variante) {
        case 'dettagli':
            return [
                {
                    chiave: 'recapiti',
                    icona: Contact,
                    titolo: 'Recapiti e contatti',
                    voci: [
                        { titolo: 'Indirizzo e telefoni:', testo: 'come sono scritti nella scheda.' },
                        { titolo: 'Email e sito web:', testo: 'un clic apre la posta o il sito.' },
                        { titolo: 'Da cambiare:', testo: '«Modifica dati», in alto; sul telefono è la matita.' },
                    ],
                },
                {
                    chiave: 'pagamenti',
                    icona: Landmark,
                    titolo: 'Pagamenti',
                    voci: [
                        { titolo: 'IBAN:', testo: 'si propone da solo nei bonifici.' },
                        { titolo: 'Modalità e scadenza:', testo: 'le fatture nuove le prendono da qui; la scadenza è in giorni dalla data della fattura.' },
                        { titolo: 'Prima di una fattura:', testo: 'controlla IBAN, modalità e ritenuta.' },
                    ],
                },
                {
                    chiave: 'ritenuta',
                    icona: Percent,
                    titolo: 'Ritenuta d’acconto',
                    voci: [
                        { titolo: 'Soggetto:', testo: 'le sue fatture passano dallo scadenzario delle ritenute e dall’F24.' },
                        { titolo: 'Regime:', testo: 'dà aliquota, base e codice tributo.' },
                        { titolo: 'Forfetario:', testo: 'niente ritenuta, per legge.' },
                    ],
                },
                {
                    chiave: 'societari',
                    icona: Building2,
                    titolo: 'Dati societari',
                    voci: [
                        { titolo: 'Iscrizioni:', testo: 'codice ATECO, camera di commercio, albo o ordine.' },
                        { titolo: 'Certificazione ISO:', testo: 'per i lavori che la chiedono.' },
                    ],
                },
                {
                    chiave: 'stato',
                    icona: History,
                    titolo: 'Stato e storia',
                    voci: [
                        { titolo: 'Stato:', testo: '«Attivo», «Sospeso» o «Cessato»; si cambia da «Modifica dati».' },
                        { titolo: 'Cessato:', testo: 'per chi non lavora più con lo studio ma ha fatture registrate.' },
                        { titolo: 'Storia:', testo: 'chi ha cambiato che cosa, e quando.' },
                    ],
                },
            ];
        case 'referenti':
            return [
                {
                    chiave: 'chi',
                    icona: UsersRound,
                    titolo: 'Chi sono',
                    voci: [
                        { titolo: 'Persone della rubrica:', testo: 'quelle di «Anagrafiche», legate al fornitore.' },
                        { titolo: 'Ruolo:', testo: 'titolare, amministrativo, commerciale, tecnico, referente o altro.' },
                        { titolo: 'Accesso:', testo: '«Ha un accesso» se la persona entra nell’area riservata con un suo utente.' },
                    ],
                },
                {
                    chiave: 'aggiungere',
                    icona: Contact,
                    titolo: 'Aggiungere e togliere',
                    voci: [
                        { titolo: 'Aggiungi referente:', testo: 'scegli la persona e il ruolo.' },
                        { titolo: 'Se non c’è:', testo: 'creala prima in «Anagrafiche». Chi è già referente non compare.' },
                        { titolo: 'Togli dai referenti:', testo: 'dal menu «…». La persona resta in rubrica: si toglie solo il legame.' },
                    ],
                },
                {
                    chiave: 'dove',
                    icona: Tag,
                    titolo: 'Dove si vedono',
                    voci: [
                        { titolo: 'Elenco dei fornitori:', testo: 'in fondo alla card del fornitore.' },
                        { titolo: 'Nome:', testo: 'apre la scheda della persona.' },
                    ],
                },
            ];
        case 'debiti':
            return [
                {
                    chiave: 'che-cosa',
                    icona: Wallet,
                    titolo: 'Che cosa sono',
                    voci: [
                        { titolo: 'Debito pregresso:', testo: 'un debito verso il fornitore di prima dell’esercizio aperto.' },
                        { titolo: 'Stato patrimoniale:', testo: 'entra in quello di apertura del condominio, come debito verso il fornitore.' },
                        { titolo: 'Solo debiti veri:', testo: 'approvati da una delibera o scritti nel verbale di consegna.' },
                    ],
                },
                {
                    chiave: 'fatture',
                    icona: ReceiptText,
                    titolo: 'Le fatture degli anni passati',
                    voci: [
                        { titolo: 'Si pagano:', testo: 'solo se il loro debito è scritto qui.' },
                        { titolo: 'Fattura pregressa:', testo: 'estingue il debito; finché la fattura c’è, il debito non si toglie.' },
                    ],
                },
                {
                    chiave: 'aggiungere',
                    icona: Scale,
                    titolo: 'Aggiungere e togliere',
                    voci: [
                        { titolo: 'Aggiungi debito:', testo: 'condominio, che cosa, importo IVA compresa.' },
                        { titolo: 'Dove va:', testo: 'nell’esercizio aperto del condominio, gestione ordinaria. Senza esercizio aperto non si salva.' },
                        { titolo: 'Togli:', testo: 'dal menu «…», dopo la conferma.' },
                    ],
                },
                {
                    chiave: 'condomini',
                    icona: Building2,
                    titolo: 'I condòmini che devono',
                    voci: [
                        {
                            titolo: 'Non qui:',
                            testo: 'questa pagina riguarda solo il debito verso il fornitore, non guarda i condòmini. Chi deve ancora pagare le rate è nell\'elenco «Rate scadute» del condominio.',
                        },
                    ],
                },
            ];
        case 'documenti':
            return [
                {
                    chiave: 'quali',
                    icona: FileText,
                    titolo: 'Documenti del fornitore',
                    voci: [
                        { titolo: 'Quali:', testo: 'contratti, DURC, visure, certificati: quello che riguarda il fornitore e non un condominio.' },
                        { titolo: 'Dove si vedono:', testo: 'solo qui. Il fornitore non ha un’area riservata: i documenti restano allo studio.' },
                        { titolo: 'Archivio:', testo: 'non compaiono nell’archivio dei documenti né nel portale dei condòmini.' },
                    ],
                },
                {
                    chiave: 'azioni',
                    icona: Archive,
                    titolo: 'Cercare e sistemare',
                    voci: [
                        { titolo: 'Cerca:', testo: 'per nome, mentre scrivi.' },
                        { titolo: 'Nome:', testo: 'scarica il file.' },
                        { titolo: 'Menu «…»:', testo: 'modifica o eliminazione, con il permesso di modificare le anagrafiche.' },
                    ],
                },
                {
                    chiave: 'file',
                    icona: UploadCloud,
                    titolo: 'Il file',
                    voci: [{ titolo: 'Solo PDF:', testo: `fino a ${limite.value}: è il limite del server.` }],
                },
            ];
        case 'documento':
            return [
                {
                    chiave: 'campi',
                    icona: FileText,
                    titolo: 'Che cosa scrivere',
                    voci: [
                        { titolo: 'Nome:', testo: 'come lo cercherai, per esempio «Contratto di manutenzione 2026».' },
                        { titolo: 'Descrizione:', testo: 'che cosa contiene e per quando vale.' },
                    ],
                },
                {
                    chiave: 'file',
                    icona: UploadCloud,
                    titolo: 'Il file',
                    voci: [
                        { titolo: 'Solo PDF:', testo: `fino a ${limite.value}: è il limite del server.` },
                        { titolo: 'In modifica:', testo: 'lascia l’area vuota per tenere il file di adesso; un file nuovo prende il suo posto, e quello di prima resta in «Versioni di prima».' },
                        { titolo: 'Dove si vede:', testo: 'solo nella scheda del fornitore. Il fornitore non ha un’area riservata.' },
                    ],
                },
            ];
        case 'categorie':
            return [
                {
                    chiave: 'cosa',
                    icona: Tag,
                    titolo: 'A che cosa servono',
                    voci: [
                        { titolo: 'Categoria:', testo: 'il mestiere del fornitore: idraulico, elettricista, pulizie.' },
                        { titolo: 'Una per fornitore:', testo: 'si sceglie nella sua scheda, o per più fornitori insieme dall’elenco.' },
                        { titolo: 'Filtro:', testo: 'nell’elenco dei fornitori, dal menu «Tutte le categorie».' },
                    ],
                },
                {
                    chiave: 'azioni',
                    icona: Archive,
                    titolo: 'Creare e sistemare',
                    voci: [
                        { titolo: 'Nuova categoria:', testo: 'il nome e, se serve, una descrizione.' },
                        { titolo: 'N fornitori:', testo: 'un clic mostra quali sono, e il nome apre la scheda.' },
                        { titolo: 'Menu «…»:', testo: 'modifica o eliminazione. Una categoria con fornitori non si elimina: prima si cambia la categoria ai suoi fornitori.' },
                    ],
                },
            ];
    }
    return [];
});
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" :data-guida="`${variante}-scheda-fornitore`">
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
