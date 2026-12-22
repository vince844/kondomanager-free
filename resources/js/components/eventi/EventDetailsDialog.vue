<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Dialog, DialogContent } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { useEventStyling } from '@/composables/useEventStyling';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter'; 
import { format, differenceInDays } from 'date-fns';
import { it } from 'date-fns/locale';
import { Building2, Wallet, Banknote, CalendarDays, AlertCircle, ArrowRight, CheckCircle, AlertTriangle, Clock, Repeat, TrendingDown, Info } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { Link, router } from '@inertiajs/vue3';
import { comeSiRipete } from '@/lib/eventi/agenda';
import { quandoDellEvento } from '@/lib/eventi/calendario';
import { coloreDellaCategoria } from '@/lib/eventi/coloriCategorie';
import { compensazioneDopoLEmissione, inAttesaDellaCompensazione } from '@/lib/eventi/compensazione';
// Il collegamento del compito senza l'indirizzo del sito con cui è stato scritto.
import { percorsoDelCompito } from '@/lib/inbox/indirizzoDelCompito';
import { PULSANTE_ROSSO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';

// `portale`: la finestra aperta dal portale dei condòmini, senza indigo né viola (decisione 1515).
const props = defineProps<{ isOpen: boolean; evento: any; portale?: boolean }>();
const emit = defineEmits(['close']);
const { getEventStyle } = useEventStyling({ portale: props.portale });

// Il pallino della categoria: lo studio può dare a una categoria «Viola»; nel portale diventa grigio (decisione 1515).
function puntoDellaCategoria(categoria: { colore?: string | null } | null | undefined): string {
    const punto = coloreDellaCategoria(categoria).punto;

    return props.portale && /\b(?:dark:)?bg-(?:violet|purple|fuchsia|indigo)-/.test(punto) ? 'bg-slate-400' : punto;
}
const { euro } = useCurrencyFormatter(); 
const isProcessing = ref(false); 
// Il rifiuto del server alla segnalazione (errore sul campo `evento`): si legge sopra i pulsanti, che restano spenti. La via
// d'uscita è chiudere la finestra: il rifiuto non passa a un altro promemoria né resta alla riapertura.
const rifiuto = ref<string | null>(null);
const inviaBloccato = computed(() => isProcessing.value || rifiuto.value !== null);

watch(
    () => [props.isOpen, props.evento?.id, props.evento?.meta?.status, props.evento?.meta?.importo_restante],
    () => { rifiuto.value = null; }
);

const isAdmin = computed(() => props.evento?.meta?.type === 'emissione_rata');
const isCondomino = computed(() => props.evento?.meta?.type === 'scadenza_rata_condomino');

const hasFinancialDetails = computed(() => {
    if (isAdmin.value || isCondomino.value) return true;
    const meta = props.evento?.meta;
    return !!(meta?.numero_rata !== undefined || meta?.totale_rata || meta?.importo_originale || meta?.gestione);
});

// --- LOGICA V1.9: SPECCHIO FEDELE DEL DATABASE ---
// Prendiamo l'importo originale salvato nel meta dell'evento (es. 11248)
const importoOriginale = computed<number>(() => Number(props.evento?.meta?.importo_originale || props.evento?.meta?.totale_rata || 0));

// L'importo restante è quello che manca al saldo di QUESTA specifica rata
const importoRestante = computed<number>(() => props.evento?.meta?.importo_restante !== undefined ? Number(props.evento?.meta?.importo_restante) : importoOriginale.value);

const importoPagato = computed<number>(() => Number(props.evento?.meta?.importo_pagato || 0));

// Quanto la chiusura dell'esercizio ha portato nel nuovo (1.13.0-beta.3): sta in `importo_pagato`, ma non è un versamento. Assente se la rata non è riportata.
const riportatoDallaChiusura = computed<number>(() => Number(props.evento?.meta?.importo_riportato || 0));
// «Già versato» è il contante che la persona ha dato (`importo_versato`); `importo_pagato` è il pagato netto, che un credito usato su un'altra
// rata o restituito riduce, e un credito di un'altra rata usato qui aumenta. Un promemoria salvato prima non ha `importo_versato`: allora il
// pagato era l'unico numero e vale lui.
const importoVersato = computed<number>(() => Number(props.evento?.meta?.importo_versato ?? props.evento?.meta?.importo_pagato ?? 0));
// Ciò che separa il versato dal pagato, perché la colonna torni: positivo se un credito è uscito dalla rata (usato altrove o restituito),
// negativo se un credito è entrato in questa (di un'altra rata o di un'altra quota della stessa rata). Ciò che la chiusura dell'esercizio ha portato
// nel nuovo non è un credito: ha la sua riga.
const creditoFuoriDallaRata = computed<number>(() => importoVersato.value + riportatoDallaChiusura.value - importoPagato.value);
// Il credito che resta a favore della persona quando non resta niente da versare: il pagato supera il netto (un credito di un'altra quota non è
// stato usato, o c'è uno strapagamento) e il restante si ferma a zero. La colonna torna solo con una riga che dica quanto resta. Un promemoria
// salvato prima non ha `importo_versato`, e il suo pagato conta le sole quote positive: un credito già usato lo fa sembrare più alto del netto, e
// la riga direbbe un credito che non c'è. Lì la riga non si mostra.
const creditoRimasto = computed<number>(() => {
    if (!isCondomino.value || importoOriginale.value <= 0.01 || Math.abs(importoRestante.value) > 0.01) return 0;
    if (props.evento?.meta?.importo_versato === undefined || props.evento?.meta?.importo_versato === null) return 0;
    return Math.max(0, importoPagato.value - importoOriginale.value);
});

// Stati di pagamento
const isPaid = computed(() => props.evento?.meta?.status === 'paid'); 
const doveRiportata = computed<string>(() => (props.evento?.meta?.riportata_nel ? `nel ${props.evento.meta.riportata_nel}` : 'nel nuovo esercizio'));
const isReported = computed(() => props.evento?.meta?.status === 'reported');
const isRejected = computed(() => props.evento?.meta?.status === 'rejected');
// Nel portale, la segnalazione in verifica o rifiutata è la richiesta «Usa il credito» (rilievo V1 della tappa 5; il segno lo legge il server): la finestra
// non dice «Pagamento in verifica» né «Se hai già fatto il bonifico».
const richiestaDelCredito = computed(() => props.portale === true && props.evento?.richiesta_del_credito === true);
// Il credito della sua gestione paga tutta la rata adesso (rilievo V3; lo dice il server): il collegamento chiede allo studio di usarlo.
const pagaIlCredito = computed(() => props.portale === true && props.evento?.paga_il_credito === true);
// Dopo la chiusura della segnalazione, se il versamento è andato su altre rate: dove, con le cifre (la frase la scrive il server).
const esitoSegnalazione = computed<string | null>(() => (!isPaid.value && !isReported.value && typeof props.evento?.meta?.esito_segnalazione === 'string'
    ? props.evento.meta.esito_segnalazione : null));

// In attesa della compensazione: la persona non ha altro da versare e una sua quota aspetta il credito di un'altra sulla stessa
// rata, che l'amministratore deve ancora compensare. Su una rata non ancora emessa non c'è niente da aspettare.
const daCompensare = computed<number>(() => Number(props.evento?.meta?.da_compensare || 0));
const isInAttesaDellaCompensazione = computed(() => isCondomino.value && !isReported.value && !isRejected.value && inAttesaDellaCompensazione(props.evento?.meta));
// Netto zero su una rata non ancora emessa: niente da versare, e la compensazione la registra l'amministratore dopo l'emissione.
const isCompensazioneDopoLEmissione = computed(() => isCondomino.value && compensazioneDopoLEmissione(props.evento?.meta));

// Gestione visiva: Un evento è "Credito" solo se il suo importo totale nel DB è negativo (es. Rata Zero con credito)
const isGeneratingCredit = computed(() => isCondomino.value && importoOriginale.value < -0.01);
// Il credito c'è ancora (restante negativo), oppure è stato usato o restituito per intero (restante zero): nel secondo caso non c'è più un
// credito a favore da mostrare, e non c'è niente da versare. Con un restante positivo il netto è a credito ma una quota resta da pagare (il credito è
// stato rimborsato o usato altrove): non è né l'uno né l'altro, e la rata si paga come ogni altra.
const creditoAncoraAFavore = computed(() => isGeneratingCredit.value && importoRestante.value < -0.01);
const creditoUsatoORestituito = computed(() => isGeneratingCredit.value && Math.abs(importoRestante.value) <= 0.01);

// Nessun pagamento richiesto: importo restante è zero o meno (es. Saldo Iniziale con credito che azzera la rata). Se una quota aspetta ancora la
// compensazione il credito non è stato applicato, e la frase «completamente compensato» direbbe il falso.
const isNothingToPay = computed(() => isCondomino.value && !isGeneratingCredit.value && importoRestante.value <= 0.01 && !isPaid.value && daCompensare.value <= 0);

const isRataZero = computed(() => props.evento?.meta?.numero_rata === 0);

// Restante zero su un netto positivo senza «paid»: di solito una quota aspetta la compensazione con un credito («In attesa della compensazione»); colora solo la cifra
const isFullyCoveredByCredit = computed(() => importoRestante.value === 0 && importoOriginale.value > 0 && !isPaid.value && isCondomino.value);

// --- CALCOLO SCADENZA ---
const daysDiff = computed(() => { 
    if (!props.evento?.start_time) return 0; 
    return differenceInDays(new Date(props.evento.start_time), new Date()); 
});

// Mostriamo l'allarme rosso solo se c'è effettivamente un debito residuo sulla rata: il restante positivo, anche con il netto a credito.
// Mai per una rata non ancora emessa: è in attesa di emissione, non scaduta (un promemoria di prima, senza il campo, resta com'era).
const nonEmessa = computed(() => {
    // Solo il promemoria del condòmino: quello dell'amministratore («Emettere rata N») ha `is_emitted` falso finché non emette, e a data
    // passata deve restare rosso, con «Emetti subito».
    if (!isCondomino.value) return false;
    const val = props.evento?.meta?.is_emitted;
    return val === false || val === 0 || val === '0' || val === 'false';
});
const isExpired = computed(() => 
    daysDiff.value < 0 && 
    !isPaid.value && 
    !isReported.value && 
    !nonEmessa.value &&
    importoRestante.value > 0.01
);

const isEmitted = computed(() => {
    // NESSUN BYPASS: Leggiamo esattamente cosa dice il Database (il JSON meta)
    const val = props.evento?.meta?.is_emitted;
    
    // Accettiamo il "true" in tutti i formati che MySQL/Laravel potrebbero sputare fuori
    return val === true || val === 1 || val === '1' || val === 'true';
});

const formatDate = (dateStr: string) => { if(!dateStr) return ''; return format(new Date(dateStr), "d MMMM yyyy", { locale: it }); };

// --- UN EVENTO SENZA CIFRE (un'assemblea, la pulizia delle scale) ---
// Non ha la colonna degli importi: la finestra è stretta, alta quanto serve, e dice ciò che dice la riga da cui si apre.
const quando = computed<string>(() => {
    // «14/12/2026 alle 09:00»: il giorno e l'ora come li legge lo studio, l'unica forma che il server manda anche nel portale.
    const [, g, m, a, ora] = /^(\d{2})\/(\d{2})\/(\d{4}) alle (\d{2}:\d{2})/.exec(props.evento?.occurs_at ?? '') ?? [];
    if (!ora) return formatDate(props.evento?.start_time);
    return quandoDellEvento({ giorno: `${a}-${m}-${g}`, ora, start_time: props.evento.start_time, end_time: props.evento.end_time }, format(new Date(), 'yyyy-MM-dd'));
});
const serie = computed<string | null>(() => (props.evento?.recurrence_id ? comeSiRipete(props.evento?.ricorrenza) : null));
const condomini = computed<string>(() => {
    const nomi: string[] = props.evento?.meta?.condominio_nome
        ? [props.evento.meta.condominio_nome]
        : (props.evento?.condomini ?? []).map((c: { nome?: string }) => c.nome ?? '').filter(Boolean);
    if (nomi.length <= 3) return nomi.join(', ');
    return `${nomi.slice(0, 2).join(', ')} e altri ${nomi.length - 2}`;
});

/** Senza cifre non c'è un pulsante da proporre: il fuoco va sul riquadro, o la «×» si accenderebbe da sola. */
function fuocoAllApertura(evento: Event): void {
    if (hasFinancialDetails.value) return;
    evento.preventDefault();
    (evento.target as HTMLElement | null)?.focus();
}

const reportPayment = () => {
    isProcessing.value = true;
    router.post(route('user.eventi.report_payment', props.evento.id), {}, {
        preserveScroll: true,
        onSuccess: () => { isProcessing.value = false; emit('close'); },
        onError: (errori: Record<string, string>) => { isProcessing.value = false; rifiuto.value = Object.values(errori)[0] ?? null; }
    });
};

interface ScontrinoItem {
    descrizione: string;
    quota_pura: number;
    saldo_applicato_diretto: number; 
    costo_netto: number;             
}

// --- SCONTRINO V1.9 (Nessuna cascata, solo lista voci) ---
const scontrinoData = computed<ScontrinoItem[]>(() => {
    const quote = props.evento.meta?.dettaglio_quote || [];

    return quote.map((q: any) => {
        const quotaSpesa = Number(q.componente_spesa ?? q.audit?.quota_pura ?? q.importo);
        const saldoDiretto = Number(q.componente_saldo ?? q.audit?.saldo_usato ?? 0);
        
        return {
            descrizione: q.descrizione || 'Quota ordinaria',
            quota_pura: quotaSpesa,
            saldo_applicato_diretto: saldoDiretto,
            costo_netto: quotaSpesa + saldoDiretto,
        };
    });
});

// LOGICA WALLET: Rileva se c'è un credito di Rata Zero (salvato nel meta come credito_rata_zero)
const creditoDisponibile = computed<number>(() => {
    // `credito_rata_zero` è il credito della rata 0 ancora DISPONIBILE, cioè al netto di
    // quanto ne è già stato speso, chiesto su un'altra rata o preso dalle rate che scadono prima (Coda 1051). La cifra la dà il server.
    return Number(props.evento?.meta?.credito_rata_zero || 0);
});

// La rata che il credito della sua gestione copre per intero (decisioni 1536 e 1554 (4)): lo dice il server nel promemoria del portale (`coperta`, con il
// credito della gestione e il suo nome quando la persona ne ha più d'una), dalla stessa regola di «Da pagare adesso», della Casa e dell'agenda. La
// finestra non lo calcola. Niente pulsanti del bonifico né del credito: il server rifiuterebbe la segnalazione, e lo studio la compensa da sé. Solo nel
// portale: lo studio apre la stessa finestra dalla sua agenda, e lì non cambia niente.
type CoperturaDelCredito = { credito: number; gestione: string | null };
const coperta = computed<CoperturaDelCredito | null>(() => {
    const c = props.evento?.coperta;
    return props.portale && isCondomino.value && c && typeof c === 'object' ? (c as CoperturaDelCredito) : null;
});
const fraseDellaCopertura = computed<string>(() => {
    if (!coperta.value) return '';
    const importo = euro(Number(coperta.value.credito || 0));
    return coperta.value.gestione
        ? trans('portale.rate.coperta_testo_gestione', { importo, gestione: coperta.value.gestione })
        : trans('portale.rate.coperta_testo', { importo });
});

// Il credito della scheda «Hai un credito disponibile», nel portale (decisione 1614): acceso, è già tolto dalla cifra da versare di «La mia posizione», dove
// si segnala il bonifico; spento, lo usa lo studio. Il portale non offre più il credito sulla rata (`credito_rata_zero`, Coda 1054). Lo studio ha le
// frasi di prima.
const fraseDelCreditoDisponibile = computed<string>(() => {
    if (props.portale) {
        return trans(props.evento?.scelte_del_portale?.usa_credito === false ? 'portale.rate.credito_lo_usa_lo_studio' : 'portale.rate.credito_gia_tolto');
    }

    return creditoDisponibile.value > 0 ? 'Puoi usarlo per compensare questa rata.' : 'L\'amministratore può usarlo per compensare una tua rata da pagare.';
});

// Calcoliamo se il credito copre tutto o solo una parte
const creditoCapiente = computed(() => creditoDisponibile.value >= importoRestante.value);
const differenzaDaPagare = computed(() => Math.max(0, importoRestante.value - creditoDisponibile.value));

// Nuovo metodo per segnalare il pagamento CON intenzione di usare il credito
const reportPaymentWithCredit = () => {
    isProcessing.value = true;
    // Inviando intent_usa_credito = true, il backend saprà che deve avvisare l'admin
    router.post(route('user.eventi.report_payment', props.evento.id), {
        intent_usa_credito: true,
        credito_richiesto: Math.min(creditoDisponibile.value, importoRestante.value)
    }, {
        preserveScroll: true,
        onSuccess: () => { isProcessing.value = false; emit('close'); },
        onError: (errori: Record<string, string>) => { isProcessing.value = false; rifiuto.value = Object.values(errori)[0] ?? null; }
    });
};


// Nel portale (cifra unica, 1.13.0-beta.6, Coda 1054) il bonifico non si segnala più da qui: «Ho fatto il bonifico» porta a «La mia posizione» del palazzo con
// la finestra del bonifico aperta su questa rata (`?bonifico=<id del promemoria>`), dove si possono scegliere anche le altre rate dello stesso bonifico. Il
// credito si toglie da solo dalle rate della sua gestione, non si sceglie più. Lo studio apre la stessa finestra dalla sua agenda: lì i pulsanti sono quelli
// di prima, e la rotta di prima.
// «I condòmini possono segnalare i bonifici» spento (decisione 1615): niente «Ho fatto il bonifico» nemmeno qui.
const bonificoHref = computed<string | null>(() => {
    if (!props.portale || !isCondomino.value || props.evento?.id === undefined) return null;
    if (props.evento?.scelte_del_portale?.segnalazioni === false) return null;
    const condominio = props.evento?.condomini?.[0]?.id ?? props.evento?.condominio_id ?? null;

    return route('user.posizione', condominio === null ? { bonifico: props.evento.id } : { condominio, bonifico: props.evento.id });
});

</script>

<template>
    <Dialog :open="isOpen" @update:open="emit('close')">
        <DialogContent
            class="p-0 overflow-hidden rounded-xl shadow-2xl block gap-0 outline-none"
            :class="hasFinancialDetails ? 'sm:max-w-5xl border-none bg-white dark:bg-slate-950' : 'sm:max-w-md border-border bg-card'"
            @open-auto-focus="fuocoAllApertura"
        >
            <div v-if="!hasFinancialDetails" data-finestra-evento class="max-h-[80vh] overflow-y-auto p-5">
                <Badge variant="outline" :class="[getEventStyle(evento).color, 'border-current px-2 py-0.5 whitespace-nowrap']">
                    <component :is="getEventStyle(evento).icon" class="w-3.5 h-3.5 mr-1.5" /> {{ getEventStyle(evento).label }}
                </Badge>

                <h2 class="mt-3 pr-6 text-lg leading-snug font-semibold break-words text-foreground">{{ evento.title }}</h2>

                <ul class="mt-3 space-y-2 text-sm text-foreground">
                    <li v-if="quando" data-quando class="flex items-start gap-2.5">
                        <CalendarDays class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span>{{ quando }}</span>
                    </li>
                    <li v-if="serie" data-serie class="flex items-start gap-2.5">
                        <Repeat class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span>{{ serie }}</span>
                    </li>
                    <li v-if="condomini" data-condomini class="flex items-start gap-2.5">
                        <Building2 class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span class="min-w-0 break-words">{{ condomini }}</span>
                    </li>
                    <li v-if="evento.categoria?.name" data-categoria class="flex items-start gap-2.5">
                        <span class="flex size-4 shrink-0 translate-y-0.5 items-center justify-center" aria-hidden="true">
                            <span class="size-2.5 rounded-full" :class="puntoDellaCategoria(evento.categoria)" />
                        </span>
                        <span>{{ evento.categoria.name }}</span>
                    </li>
                </ul>

                <p v-if="evento.description" data-descrizione class="mt-4 border-t border-border/70 pt-4 text-sm leading-relaxed break-words whitespace-pre-line text-muted-foreground">{{ evento.description }}</p>
            </div>

            <!-- Al telefono le colonne stanno una sopra l'altra e scorre il contenuto intero, alto al massimo lo schermo: la crocetta, che è della finestra,
                 resta in vista (decisione 1443 (3)). Da md in su ogni colonna scorre per sé, come prima. -->
            <div v-else class="flex flex-col md:flex-row h-full min-h-[450px] max-md:max-h-[calc(100dvh-2rem)] max-md:overflow-y-auto">
                
                <div class="md:w-[45%] bg-slate-50 dark:bg-slate-900/50 p-8 flex flex-col gap-6 border-r border-slate-100 dark:border-slate-800 md:overflow-y-auto md:max-h-[80vh]">
                    
                    <div>
                        <div class="flex flex-row flex-wrap items-center gap-2 mb-6">
                            <Badge variant="outline" :class="[getEventStyle(evento).color, 'border-current bg-white dark:bg-slate-900 shadow-sm px-2 py-0.5 whitespace-nowrap']">
                                <component :is="getEventStyle(evento).icon" class="w-3.5 h-3.5 mr-1.5" /> {{ getEventStyle(evento).label }}
                            </Badge>
                        </div>
                        
                        <div class="mb-0">
                            <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 block mb-1">Data scadenza</span>
                            <div class="flex items-center gap-2" :class="isExpired ? 'text-red-600 dark:text-red-400' : 'text-slate-700 dark:text-slate-200'">
                                <CalendarDays class="w-5 h-5" :class="isExpired ? 'text-red-400' : 'text-slate-400'" />
                                <span class="inline-block text-lg font-medium first-letter:uppercase">{{ formatDate(evento.start_time) }}</span>
                            </div>
                        </div>
                    </div>

                    <div>
                         <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 block mb-1"> 
                             {{ isAdmin ? 'Totale emissione rata' : (creditoAncoraAFavore ? 'Credito di questa rata' : 'Totale da versare') }} 
                         </span>
                        
                        <span class="text-4xl font-bold tracking-tight block tabular-nums" 
                              :class="creditoAncoraAFavore ? 'text-blue-600 dark:text-blue-400' : (isFullyCoveredByCredit ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-900 dark:text-white')"> 
                            {{ euro(importoRestante, { forcePlus: false }) }} 
                        </span>

                        <div v-if="scontrinoData.length > 0" class="mt-6 pt-6 border-t border-slate-200 dark:border-slate-800 space-y-6">
                            <div class="flex flex-col gap-2 mb-2">
                                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">Dettaglio della rata</p>
                            </div>

                            <div v-for="(item, idx) in scontrinoData" :key="idx" class="relative group">
                                <div v-if="idx < scontrinoData.length - 1" class="absolute left-[11px] top-6 bottom-[-24px] w-px bg-slate-200 dark:bg-slate-700 z-0"></div>

                                <div class="flex items-start gap-3 relative z-10">
                                    <div class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full border bg-white dark:bg-slate-800 shadow-sm border-slate-200 text-slate-500">
                                        <Building2 class="h-3 w-3" />
                                    </div>
                                    
                                    <div class="flex-1">
                                        <div class="font-bold text-xs text-slate-700 dark:text-slate-200 mb-2">{{ item.descrizione }}</div>
                                        
                                        <div class="bg-white dark:bg-slate-900 border border-slate-100 dark:border-slate-700 rounded-lg p-2.5 space-y-1.5 text-xs shadow-sm">
                                            
                                            <div v-if="item.quota_pura !== 0 || item.saldo_applicato_diretto === 0" class="flex justify-between items-center text-slate-500 dark:text-slate-400">
                                                <span class="pl-3">Quota ordinaria:</span>
                                                <span class="tabular-nums">{{ euro(item.quota_pura) }}</span>
                                            </div>

                                            <div v-if="item.saldo_applicato_diretto !== 0" class="flex justify-between items-center" :class="item.saldo_applicato_diretto > 0 ? 'text-red-500 dark:text-red-400' : 'text-emerald-500 dark:text-emerald-400'">
                                                <span class="flex items-center gap-1.5">
                                                    <div class="w-1.5 h-1.5 rounded-full" :class="item.saldo_applicato_diretto > 0 ? 'bg-red-500' : 'bg-emerald-500'"></div>
                                                    {{ item.saldo_applicato_diretto > 0 ? 'Debito pregresso integrato:' : 'Credito pregresso applicato:' }}
                                                </span>
                                                <span class="tabular-nums font-medium">{{ item.saldo_applicato_diretto > 0 ? euro(item.saldo_applicato_diretto) : `− ${euro(Math.abs(item.saldo_applicato_diretto))}` }}</span>
                                            </div>

                                            <div v-if="item.quota_pura !== 0 && item.saldo_applicato_diretto !== 0" class="border-t border-slate-100 dark:border-slate-700 pt-1.5 mt-1 flex justify-between items-center">
                                                <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Totale unità:</span>
                                                <span class="tabular-nums font-bold" :class="item.costo_netto < -0.01 ? 'text-emerald-600 dark:text-emerald-400' : (item.costo_netto > 0.01 ? 'text-red-600 dark:text-red-400' : 'text-slate-900 dark:text-white')">
                                                    {{ euro(item.costo_netto) }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div v-if="importoVersato > 0.01 || importoPagato > 0.01 || riportatoDallaChiusura || Math.abs(creditoFuoriDallaRata) > 0.01" class="mt-4 bg-slate-50/50 dark:bg-slate-900/50 border-t border-slate-200 dark:border-slate-800 -mx-2 px-3 py-3 rounded">
                                <div class="flex justify-between text-slate-500 dark:text-slate-400 mb-1 text-xs">
                                    <span>Totale rata calcolato</span>
                                    <span>{{ euro(importoOriginale) }}</span>
                                </div>
                                <div class="pb-2 border-b border-slate-200 dark:border-slate-700 text-xs space-y-1">
                                    <div v-if="importoVersato > 0.01" class="flex justify-between text-emerald-600 dark:text-emerald-500 font-medium">
                                        <span class="flex items-center gap-1"><CheckCircle class="w-3 h-3" /> Già versato</span>
                                        <span>- {{ euro(importoVersato) }}</span>
                                    </div>
                                    <div v-if="riportatoDallaChiusura" data-testid="riga-riportato" class="flex justify-between text-sky-700 dark:text-sky-400 font-medium">
                                        <span>Riportato {{ doveRiportata }}</span>
                                        <span>{{ riportatoDallaChiusura > 0 ? '-' : '+' }} {{ euro(Math.abs(riportatoDallaChiusura)) }}</span>
                                    </div>
                                    <div v-if="creditoFuoriDallaRata > 0.01" class="flex justify-between text-slate-500 dark:text-slate-400">
                                        <span>Credito usato altrove o restituito</span>
                                        <span>+ {{ euro(creditoFuoriDallaRata) }}</span>
                                    </div>
                                    <div v-else-if="creditoFuoriDallaRata < -0.01" class="flex justify-between text-emerald-600 dark:text-emerald-500 font-medium">
                                        <span>Credito applicato da un'altra quota</span>
                                        <span>- {{ euro(-creditoFuoriDallaRata) }}</span>
                                    </div>
                                    <div v-if="creditoRimasto > 0.01" class="flex justify-between text-slate-500 dark:text-slate-400">
                                        <span>Credito ancora a tuo favore</span>
                                        <span>+ {{ euro(creditoRimasto) }}</span>
                                    </div>
                                </div>
                                <div class="flex justify-between items-center mt-2">
                                    <span class="font-bold text-sm text-slate-900 dark:text-white">Residuo da pagare</span>
                                    <span class="text-xl font-bold tabular-nums tracking-tight text-slate-900 dark:text-white"> 
                                        {{ euro(importoRestante, { forcePlus: false }) }} 
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="md:w-[55%] p-6 flex flex-col relative md:overflow-y-auto md:max-h-[80vh]">
                    
                    <h2 class="mb-6 text-xl font-bold pr-10 leading-tight flex items-start gap-2" :class="isExpired ? 'text-red-600 dark:text-red-500' : 'text-slate-900 dark:text-white'"> <AlertTriangle v-if="isExpired" class="w-6 h-6 shrink-0" /> {{ evento.title }} </h2>
                    
                    <div v-if="esitoSegnalazione" class="mb-3 p-4 rounded-lg bg-sky-50 border border-sky-100 dark:bg-sky-900/20 dark:border-sky-800" data-testid="esito-segnalazione"><div class="flex items-start gap-3"><Info class="w-5 h-5 text-sky-600 shrink-0 mt-0.5 dark:text-sky-400" /><div><h4 class="font-bold text-sky-800 text-sm dark:text-sky-300">Il tuo versamento</h4><p class="text-xs text-sky-700 mt-1 leading-relaxed dark:text-sky-200">{{ esitoSegnalazione }}</p></div></div></div>

                    <div v-if="isRejected" class="mb-3 rounded-lg border border-amber-200 bg-amber-50 p-4 dark:border-amber-900 dark:bg-amber-950/40">
                        <div class="flex items-start gap-3">
                            <AlertCircle aria-hidden="true" class="mt-0.5 size-5 shrink-0 text-amber-700 dark:text-amber-400" />
                            <div class="min-w-0">
                                <h4 class="text-sm font-semibold text-amber-900 dark:text-amber-200">
                                    {{ trans(richiestaDelCredito ? 'portale.rate.credito_non_usato' : 'portale.rate.segnalazione_da_rivedere') }}
                                </h4>
                                <p class="mt-1 whitespace-pre-wrap wrap-anywhere text-sm text-amber-950 dark:text-amber-100">
                                    {{ evento.meta?.rejection_reason || trans('portale.rate.non_accolta_senza_motivo') }}
                                </p>
                                <p class="mt-2 text-xs text-amber-900 dark:text-amber-200">
                                    {{ trans(richiestaDelCredito ? 'portale.rate.istruzioni_credito' : 'portale.rate.istruzioni_reinvio') }}
                                </p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-6">
                        <div v-if="evento.meta?.condominio_nome" class="bg-slate-50 dark:bg-slate-900/50 border border-slate-100 dark:border-slate-800 p-3 rounded-lg min-w-0">
                            <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1 flex items-center gap-1.5">
                                <Building2 class="w-3.5 h-3.5" /> Condominio
                            </span>
                            <p class="font-medium text-sm text-slate-900 dark:text-white truncate" :title="evento.meta.condominio_nome">
                                {{ evento.meta.condominio_nome }}
                            </p>
                        </div>
                        <div v-if="evento.meta?.gestione" class="bg-slate-50 dark:bg-slate-900/50 border border-slate-100 dark:border-slate-800 p-3 rounded-lg min-w-0">
                            <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1 flex items-center gap-1.5">
                                <Wallet class="w-3.5 h-3.5" /> Gestione
                            </span>
                            <p class="font-medium text-sm text-slate-900 dark:text-white truncate" :title="evento.meta.gestione">
                                {{ evento.meta.gestione }}
                            </p>
                        </div>
                        <div v-if="evento.meta?.numero_rata !== undefined" class="bg-slate-50 dark:bg-slate-900/50 border border-slate-100 dark:border-slate-800 p-3 rounded-lg min-w-0">
                            <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1 flex items-center gap-1.5">
                                <Banknote class="w-3.5 h-3.5" /> Rata
                            </span>
                            <p class="font-medium text-sm text-slate-900 dark:text-white truncate">
                                {{ evento.meta.numero_rata === 0 ? 'Saldo iniziale' : 'Numero ' + evento.meta.numero_rata }}
                            </p>
                        </div>
                    </div>

                    <div v-if="isCondomino">

                        <div v-if="isPaid && !isGeneratingCredit" class="mb-6 p-6 rounded-xl bg-emerald-50 border border-emerald-200 flex flex-col items-center justify-center text-center gap-3">
                            <div class="p-3 bg-emerald-100 rounded-full text-emerald-600 shadow-sm">
                                <CheckCircle class="w-8 h-8" />
                            </div>
                            <div>
                                <!-- 1.13.0-beta.3: la parte che la chiusura dell'esercizio ha portato nel nuovo non è un pagamento: «riportata nel 2027». -->
                                <template v-if="riportatoDallaChiusura">
                                    <h4 data-testid="rata-riportata" class="text-lg font-bold text-emerald-800 mb-1">Rata riportata {{ doveRiportata }}</h4>
                                    <p class="text-sm text-emerald-700 leading-relaxed">
                                        {{ importoVersato > 0 ? `Hai versato ${euro(importoVersato)}, e ${euro(Math.abs(riportatoDallaChiusura))} sono stati riportati ${doveRiportata} con la chiusura dell'esercizio.` : `L'importo è stato riportato ${doveRiportata} con la chiusura dell'esercizio.` }}
                                        Non è richiesta alcuna azione.
                                    </p>
                                </template>
                                <template v-else>
                                    <h4 class="text-lg font-bold text-emerald-800 mb-1">Rata Saldata</h4>
                                    <p class="text-sm text-emerald-700 leading-relaxed">
                                        Il pagamento per questo documento è stato registrato e validato dall'amministratore. Non è richiesta alcuna azione.
                                    </p>
                                </template>
                            </div>
                        </div>

                        <div v-else class="mb-6 space-y-4">
                            
                            <div v-if="evento.meta?.storico_crediti > 0.01 && !isRataZero && !coperta" class="mb-3 p-4 rounded-lg bg-blue-50 border border-blue-200 flex items-start gap-3">
                                <div class="p-1.5 bg-blue-100 rounded-full text-blue-600 shrink-0 mt-0.5">
                                    <TrendingDown class="w-4 h-4" />
                                </div>
                                <div>
                                    <h4 class="text-sm font-bold text-blue-800 mb-1">Hai un credito disponibile</h4>
                                    <p class="text-xs text-blue-700 leading-relaxed">
                                        Dalle rate precedenti risulta un credito non utilizzato di <span class="font-bold">{{ euro(evento.meta.storico_crediti) }}</span>. 
                                        <span data-campo="credito-disponibile">{{ fraseDelCreditoDisponibile }}</span>
                                    </p>
                                </div>
                            </div>

                            <div v-if="evento.meta?.storico_arretrati > 0.01 && !isGeneratingCredit && !isRataZero" class="mb-3 p-4 rounded-lg bg-orange-50 border border-orange-200 flex items-start gap-3">
                                <div class="p-1.5 rounded-full text-orange-600 shrink-0 mt-0.5">
                                    <AlertTriangle class="w-4 h-4" />
                                </div>
                                <div>
                                    <h4 class="text-sm font-bold text-orange-800 mb-1">Attenzione: rate precedenti insolute</h4>
                                    <p class="text-xs text-orange-700 leading-relaxed mb-2">
                                        Oltre a questa rata, risultano arretrati non saldati per un totale di <span class="font-bold">{{ euro(evento.meta.storico_arretrati) }}</span><template v-if="evento.meta?.storico_credito_tolto > 0.01">, già al netto del tuo credito di <span class="font-bold">{{ euro(evento.meta.storico_credito_tolto) }}</span>, che qui non si usa una seconda volta</template>.
                                    </p>
                                </div>
                            </div>

                            <div v-if="isInAttesaDellaCompensazione" class="mb-3 p-4 rounded-lg bg-blue-50 border border-blue-200 flex items-start gap-3">
                                <div class="p-1.5 bg-blue-100 rounded-full text-blue-600 shrink-0 mt-0.5">
                                    <Clock class="w-4 h-4" />
                                </div>
                                <div>
                                    <h4 class="text-sm font-bold text-blue-800 mb-1">In attesa della compensazione</h4>
                                    <p class="text-xs text-blue-700 leading-relaxed">
                                        Non devi versare altro. L'amministratore deve ancora registrare la compensazione di <span class="font-bold">{{ euro(daCompensare) }}</span> fra una tua quota da pagare e un tuo credito.
                                    </p>
                                </div>
                            </div>

                            <div v-else-if="creditoUsatoORestituito" class="mb-3 p-4 rounded-lg bg-emerald-50 border border-emerald-200 flex items-start gap-3">
                                <div class="p-1.5 bg-emerald-100 rounded-full text-emerald-600 shrink-0 mt-0.5">
                                    <CheckCircle class="w-4 h-4" />
                                </div>
                                <div>
                                    <h4 class="text-sm font-bold text-emerald-800 mb-1">Nessun pagamento richiesto</h4>
                                    <p class="text-xs text-emerald-700 leading-relaxed">
                                        <template v-if="riportatoDallaChiusura">Il credito di questa rata è stato riportato {{ doveRiportata }} con la chiusura dell'esercizio: qui non resta niente da versare né da ricevere.</template>
                                        <template v-else>Il credito di questa rata è stato usato o restituito: non resta niente da versare né da ricevere.</template>
                                    </p>
                                </div>
                            </div>

                            <div v-else-if="creditoAncoraAFavore" class="mb-3 p-4 rounded-lg bg-blue-50 border border-blue-200 flex items-start gap-3">
                                <div class="p-1.5 bg-blue-100 rounded-full text-blue-600 shrink-0 mt-0.5">
                                    <TrendingDown class="w-4 h-4" />
                                </div>
                                <div>
                                    <h4 class="text-sm font-bold text-blue-800 mb-1">Credito a tuo favore</h4>
                                    <p class="text-xs text-blue-700 leading-relaxed mb-2">
                                        Questo documento certifica un credito a tuo favore di <span class="font-bold">{{ euro(Math.abs(importoRestante)) }}</span>. Non è richiesto alcun pagamento.
                                    </p>
                                </div>
                            </div>

                            <div v-else-if="isCompensazioneDopoLEmissione" class="mb-3 p-4 rounded-lg bg-blue-50 border border-blue-200 flex items-start gap-3">
                                <div class="p-1.5 bg-blue-100 rounded-full text-blue-600 shrink-0 mt-0.5">
                                    <Clock class="w-4 h-4" />
                                </div>
                                <div>
                                    <h4 class="text-sm font-bold text-blue-800 mb-1">Da compensare</h4>
                                    <p class="text-xs text-blue-700 leading-relaxed">
                                        Non devi versare altro. Dopo l'emissione della rata, la compensazione di <span class="font-bold">{{ euro(daCompensare) }}</span> fra una tua quota da pagare e un tuo credito la registra l'amministratore.
                                    </p>
                                </div>
                            </div>

                            <div v-else-if="isNothingToPay" class="mb-3 p-4 rounded-lg bg-emerald-50 border border-emerald-200 flex items-start gap-3">
                                <div class="p-1.5 bg-emerald-100 rounded-full text-emerald-600 shrink-0 mt-0.5">
                                    <CheckCircle class="w-4 h-4" />
                                </div>
                                <div>
                                    <h4 class="text-sm font-bold text-emerald-800 mb-1">Nessun pagamento richiesto</h4>
                                    <p class="text-xs text-emerald-700 leading-relaxed">
                                        Questa voce non richiede alcun versamento. L'importo è stato completamente compensato dal credito applicato.
                                    </p>
                                </div>
                            </div>

                            <div v-else-if="isReported" class="mb-6">
                                <div class="p-4 rounded-lg bg-amber-50 border border-amber-200 mb-4 flex gap-3 items-start">
                                    <div class="p-1.5 bg-amber-100 rounded-full text-amber-600 shrink-0 mt-0.5">
                                    <Clock class="w-4 h-4" />
                                    </div>
                                    <div v-if="richiestaDelCredito" data-richiesta-del-credito>
                                        <h4 class="text-sm font-bold text-amber-800 mb-1">{{ trans('portale.rate.credito_in_verifica') }}</h4>
                                        <p class="text-xs text-amber-700 leading-relaxed">{{ trans('portale.rate.credito_in_verifica_testo') }}</p>
                                    </div>
                                    <div v-else>
                                        <h4 class="text-sm font-bold text-amber-800 mb-1">Pagamento in verifica</h4>
                                        <p class="text-xs text-amber-700 leading-relaxed">
                                            Hai segnalato di aver effettuato il pagamento. L'amministratore sta verificando l'incasso: l'esito lo vedi qui, aprendo di nuovo questa scadenza.
                                        </p>
                                    </div>
                                </div>
                                <Button class="w-full h-12 bg-amber-100 text-amber-700 border border-amber-200 cursor-not-allowed rounded-lg font-medium shadow-none text-xs" disabled>
                                    In attesa di conferma...
                                </Button>
                            </div>

                            <!-- Coperta dal credito della sua gestione (1536, 1554 (4)): le parole della Casa e dell'agenda, senza pulsanti. -->
                            <div v-else-if="coperta" data-coperta class="mb-3 p-4 rounded-lg bg-emerald-50 border border-emerald-200 flex items-start gap-3">
                                <div class="p-1.5 bg-emerald-100 rounded-full text-emerald-600 shrink-0 mt-0.5">
                                    <CheckCircle class="w-4 h-4" />
                                </div>
                                <div>
                                    <h4 class="text-sm font-bold text-emerald-800 mb-1">{{ trans('portale.rate.coperta') }}</h4>
                                    <p class="text-xs text-emerald-700 leading-relaxed">{{ fraseDellaCopertura }}</p>
                                </div>
                            </div>

                            <div v-else>
                                <div class="p-4 rounded-lg bg-amber-50 border border-amber-200 mb-4">
                                    <div class="flex items-center justify-between">
                                        <span class="text-amber-800 flex items-center gap-2 font-semibold text-sm">
                                            <AlertCircle class="w-4 h-4" /> Totale rata corrente
                                        </span>
                                        <span class="font-bold text-xl text-amber-700">{{ euro(importoRestante) }}</span>
                                    </div>
                                </div>

                                <p v-if="rifiuto" role="alert" class="mb-3 text-xs text-red-700 dark:text-red-400">{{ rifiuto }}</p>
                                
                                <div v-if="!isEmitted && !isRejected">
                                    <div class="p-3 rounded-lg bg-slate-100 border border-slate-200 mb-3 flex gap-3 items-start">
                                        <Clock class="w-4 h-4 mt-0.5 text-slate-500" />
                                        <div>
                                            <h4 class="font-bold text-slate-700 text-xs mb-0.5">Rata in attesa di emissione</h4>
                                            <p class="text-xs text-slate-500 leading-snug">
                                                L'amministratore non ha ancora abilitato i versamenti per questa scadenza. 
                                            </p>
                                        </div>
                                    </div>
                                    <Button class="w-full h-10 bg-slate-100 text-slate-400 border border-slate-200 cursor-not-allowed rounded-lg font-medium shadow-none text-xs" disabled>
                                        Pagamento non ancora attivo
                                    </Button>
                                </div>
                                <div v-else>
                                    
                                    <div v-if="!portale && creditoDisponibile > 0.01" class="mb-5">
                                        <div class="bg-blue-50/80 border border-blue-200 rounded-xl p-5 shadow-sm relative overflow-hidden">
                                            
                                            <div class="absolute right-0 bottom-0 opacity-[0.03] translate-x-1/4 translate-y-1/4 pointer-events-none">
                                                <Wallet class="w-32 h-32 text-blue-900" />
                                            </div>
                                            
                                            <div class="relative z-10">
                                                <div class="flex items-center gap-2 mb-2">
                                                    <div class="p-1.5 bg-blue-100 text-blue-600 rounded-md">
                                                        <Wallet class="w-4 h-4" />
                                                    </div>
                                                    <h4 class="font-bold text-blue-900 text-sm">Il tuo Salvadanaio</h4>
                                                </div>
                                                
                                                <p class="text-blue-800 text-xs mb-4 leading-relaxed pr-6">
                                                    Hai un credito disponibile di <strong class="text-blue-900 tabular-nums text-sm">{{ euro(creditoDisponibile) }}</strong>. <br>
                                                    Vuoi usarlo per compensare questa rata?
                                                </p>

                                                <div v-if="!creditoCapiente" class="bg-white rounded-lg p-3 mb-4 border border-blue-100/50 shadow-sm text-xs">
                                                    <div class="flex justify-between text-slate-500 mb-1.5">
                                                        <span>Costo rata:</span>
                                                        <span class="tabular-nums">{{ euro(importoRestante) }}</span>
                                                    </div>
                                                    <div class="flex justify-between text-emerald-600 font-medium mb-2.5">
                                                        <span>Credito applicato:</span>
                                                        <span class="tabular-nums">− {{ euro(creditoDisponibile) }}</span>
                                                    </div>
                                                    <div class="flex justify-between text-blue-900 font-bold pt-2 border-t border-slate-100 items-center">
                                                        <span class="text-[10px] uppercase tracking-wider text-blue-500">Nuovo totale:</span>
                                                        <span class="text-sm tabular-nums tracking-tight">{{ euro(differenzaDaPagare) }}</span>
                                                    </div>
                                                </div>

                                                <div v-if="creditoCapiente">
                                                    <Button @click="reportPaymentWithCredit" :disabled="inviaBloccato" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium h-10 shadow-sm transition-all rounded-lg text-xs">
                                                        {{ isProcessing ? 'Elaborazione in corso...' : 'Sì, salda la rata con il credito' }}
                                                    </Button>
                                                </div>
                                                <div v-else>
                                                    <Button @click="reportPaymentWithCredit" :disabled="inviaBloccato" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium h-10 shadow-sm transition-all rounded-lg text-xs">
                                                        {{ isProcessing ? 'Elaborazione in corso...' : 'Ho pagato la differenza (' + euro(differenzaDaPagare) + ')' }}
                                                    </Button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                        
                                    <div v-if="portale && bonificoHref" data-bonifico-nel-portale>
                                        <Link
                                            :href="bonificoHref"
                                            :data-azione="pagaIlCredito ? 'chiedi-il-credito' : 'ho-fatto-il-bonifico'"
                                            class="inline-flex h-12 w-full items-center justify-center rounded-lg text-sm font-semibold text-white shadow-sm transition-colors"
                                            :class="isRejected && !pagaIlCredito ? 'bg-slate-900 hover:bg-slate-800' : 'bg-emerald-600 hover:bg-emerald-700'"
                                        >
                                            {{
                                                pagaIlCredito
                                                    ? trans('portale.bonifico.chiedi_il_credito')
                                                    : isRejected
                                                      ? trans('portale.rate.invia_di_nuovo')
                                                      : trans('portale.rate.segnala')
                                            }}
                                        </Link>
                                        <p class="mt-2 text-xs leading-relaxed text-slate-500 dark:text-slate-400">{{ trans('portale.bonifico.spiegazione_del_link') }}</p>
                                    </div>

                                    <div v-if="!portale && !(creditoDisponibile > 0.01 && creditoCapiente)">
                                        <div v-if="creditoDisponibile > 0.01" class="flex items-center justify-center my-3">
                                            <span class="text-[10px] uppercase font-bold text-slate-400 tracking-widest bg-slate-50 px-2 relative z-10">OPPURE</span>
                                            <div class="h-px bg-slate-200 absolute w-full left-0"></div>
                                        </div>

                                        <Button class="w-full h-12 text-white shadow-sm font-semibold rounded-lg" 
                                                :class="isRejected ? 'bg-slate-900 hover:bg-slate-800' : 'bg-emerald-600 hover:bg-emerald-700'"
                                                :disabled="inviaBloccato" 
                                                @click="reportPayment">
                                            {{ isProcessing ? 'Invio in corso...' : (isRejected ? trans('portale.rate.invia_di_nuovo') : 'Ho pagato l\'intera rata tramite bonifico') }}
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        </div> 
                    </div>

                    <div v-if="isAdmin && evento.meta?.action_url" class="mb-6">
                        <a :href="percorsoDelCompito(evento.meta.action_url) ?? undefined" :class="isExpired ? PULSANTE_ROSSO : PULSANTE_SCURO">{{ isExpired ? 'Emetti subito' : "Vai all'emissione" }}<ArrowRight class="size-3.5 shrink-0" aria-hidden="true" /></a>
                    </div>

                    <div v-if="evento.description && !(isCondomino && isPaid && !isGeneratingCredit)" class="mt-3 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <p class="text-sm text-slate-600 dark:text-slate-400 leading-relaxed whitespace-pre-line">{{ evento.description }}</p>
                    </div>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>