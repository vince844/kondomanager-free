<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { usePermission } from "@/composables/permissions";
import { useConfermaEliminazione } from '@/composables/useConfermaEliminazione';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import Alert from '@/components/Alert.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import type { BreadcrumbItem } from '@/types';
import type { Flash } from '@/types/flash';
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import BadgeOltreIlPreventivo from '@/components/gestionale/movimenti/fatture/BadgeOltreIlPreventivo.vue';
import { ShieldCheck, FileText, Download, Building2, Calendar, FileSignature, Landmark, Banknote, Stamp, Tags, Paperclip, Repeat2, CircleCheckBig, Trash2, Upload, Lock, Zap, AlertTriangle, CalendarPlus, ChevronDown } from "lucide-vue-next";
import PagaPerLUrgenza from '@/components/assemblee/PagaPerLUrgenza.vue';
import RatificaDellaSpesa from '@/components/assemblee/RatificaDellaSpesa.vue';
import PulsanteDaPortareInAssemblea from '@/components/assemblee/PulsanteDaPortareInAssemblea.vue';
import FinestraDelMemo from '@/components/assemblee/FinestraDelMemo.vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useToast } from '@/components/ui/toast';
import EsitiDellaScheda from '@/components/assemblee/seguito/EsitiDellaScheda.vue';
import FattureGuide from '@/components/guides/FattureGuide.vue';
import { Permission } from '@/enums/Permission';
import { BADGE, CLASSI_DEL_BADGE, euro as euroDaiCentesimi } from '@/lib/assemblee/assemblee';
import { datiDellaRatifica, fatturaDellaRatifica, type RatificaDellaPagina } from '@/lib/assemblee/ratifica';
import LeRateDellaFattura from '@/components/gestionale/movimenti/fatture/LeRateDellaFattura.vue';
import type { SpesaDaMettereARate } from '@/lib/gestionale/fatture/mettiARate';

const props = defineProps<{
    condominio: any;
    condomini: any;
    esercizio: any;
    fattura: any;
    utenteRatifica: string | null;
    motivoBloccoModifica: string | null;
    /** 1.12.0-beta.13 (R12, decisione 561): la ratifica dell'assemblea come la legge la pagina; `null` se non è mai servita. */
    ratifica?: RatificaDellaPagina | null;
    /** Il rendiconto dell'esercizio della fattura è approvato (dopo «Approva il …»): il giorno della delibera, o `il: null`; `null` se no. */
    approvazione_del_rendiconto?: { il: string | null } | null;
    /** Coda 689: «Le rate», con «Metti a rate questa spesa» solo se resta qualcosa da mettere a rate; `null` per una nota, una stornata, senza gestione. */
    mettere_a_rate?: SpesaDaMettereARate | null;
    /** Le righe sui dati già scritti che le regole di oggi non lascerebbero scrivere, ognuna con la via d'uscita (`FatturaPassivaController::avvisiSulDato`). */
    avvisiSulDato?: string[];
}>();

/**
 * La voce da mostrare sotto la descrizione della riga, preceduta dall'unità sulla riga addebitata a una sola unità («Int. 3 · Manutenzione › Serrature»): la voce comune, o sulla riga di un'unità la voce dell'addebito (la voce comune lì è vuota, e la
 * voce scelta decide chi paga). `null` sulla riga comune senza voce, dove non c'è niente da dire; sulla riga dell'unità senza voce si dice chi paga: il
 * titolare di diritto reale alla data della spesa (proprietario, o usufruttuario nei casi previsti), mai l'inquilino.
 */
const voceDellaRiga = (riga: any): { testo: string; senzaVoce: boolean } | null => {
    const voce = riga.conto ?? (riga.immobile_id ? riga.conto_addebito : null);
    if (voce) {
        return { testo: voce.parent?.nome ? `${voce.parent.nome} › ${voce.nome}` : voce.nome, senzaVoce: false };
    }

    return riga.immobile_id ? { testo: 'Senza voce: la paga il proprietario alla data della spesa', senzaVoce: true } : null;
};

const { euro } = useCurrencyFormatter();
const { generateRoute, generatePath, hasPermission } = usePermission();

// ── La ratifica dell'assemblea (1.12.0-beta.13, R12, decisione 561; scene 1b e 1d della bozza delle scene della tappa 2) ──────────────────────────
// La spesa urgente oltre il preventivo si paga subito e si riferisce alla prima assemblea; la ratifica arriva con la sua delibera, con il giorno della
// riunione. Il riquadro dice in che punto è: da ratificare (ferma in sforo, o pagata per l'urgenza con il motivo), o ratificata con la delibera.
const gestisceLeAssemblee = computed(() => hasPermission([Permission.MANAGE_ASSEMBLEE]));
// Decisione 1335 (2): «Da portare in assemblea» sta nel menu «Azioni» dell'intestazione, come nella dashboard del condominio (decisione 574), così la fila
// dei pulsanti resta su una riga. La finestra del memo sta fuori dal menu e si apre quando il menu si chiude.
const { toast } = useToast();
const memoAperto = ref(false);
const classeAzioni = 'inline-flex h-8 items-center justify-center gap-2 whitespace-nowrap rounded-lg border border-slate-200 bg-white px-3 text-xs font-medium text-slate-700 shadow-sm transition-colors hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800';
const perLeFinestre = computed(() => fatturaDellaRatifica(props.fattura));
const finestraUrgenza = ref(false);
const finestraRatifica = ref(false);
const mostraGuida = ref(false);
const sforo = computed(() => props.ratifica?.sforo ?? { oltre: null, voce: null });
const parolaDelPagamento = computed(() => ({ pagata: 'Pagata', parziale: 'Pagata in parte', aperta: 'Da pagare', stornata: 'Stornata' } as Record<string, string>)[props.fattura.stato_pagamento] ?? props.fattura.stato_pagamento);
/** «Sbloccata», «Pagata in parte» fino al saldo, «Pagata»: la parola del server davanti a «per l'urgenza». */
const parolaDellSblocco = computed(() => props.ratifica?.sbloccata?.parola ?? (props.ratifica?.sbloccata?.pagata ? 'Pagata' : 'Sbloccata'));
const datiMostrati = computed(() => (props.ratifica ? datiDellaRatifica(props.ratifica) : []));
const sottoIlPagamento = computed(() => {
    const s = props.ratifica?.sbloccata;
    return s ? `${s.pagata ? 'per l\'urgenza' : 'sbloccata per l\'urgenza'}${s.il ? ` il ${s.il}` : ''}` : null;
});
const indirizzoDellAssemblea = (assemblea: number, punto?: number | null) => route(generateRoute('gestionale.assemblee.show'), {
    condominio: props.condominio.id, assemblea, punto: punto ?? undefined,
});

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    // Corto come nelle altre pagine: il condominio è nel pulsante accanto, e con il suo nome qui la fila dei pulsanti andava a capo.
    { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
    { title: 'Fatture e uscite', href: route(generateRoute('gestionale.fatture.index'), { condominio: props.condominio.id }) },
    { title: `Fattura ${props.fattura.numero_documento}` },
]);

// Stato Approvazione
// Coda 1014: lo sforo di una spesa ordinaria resta «Approvata» e si approva con il rendiconto: nessuna ratifica.
// Una fattura stornata non ha più niente da approvare: la pagina non lo dice, come l'elenco.
const eStornata = computed(() => props.fattura.stato_pagamento === 'stornata' || !!props.fattura.dati_extra?.is_stornata);
const isOltreIlPreventivo = computed(() => !eStornata.value && props.fattura.dati_extra?.override_budget?.strada === 'rendiconto');
// Decisione 1274 (1): la fattura mista ha la spesa urgente da ratificare e una parte oltre il preventivo che si approva con il rendiconto. La pagina dice
// tutte e due le cose: lo stato resta «Da ratificare» (la spesa urgente), e un secondo badge dice la parte con il rendiconto.
const parteConIlRendiconto = computed(() => (eStornata.value ? null : props.fattura.dati_extra?.override_budget?.parte_con_il_rendiconto ?? null));
// La nota facoltativa scritta nella finestra dello sforo, per la parte che si approva con il rendiconto.
const notaConIlRendiconto = computed(() => {
    const nota = isOltreIlPreventivo.value ? props.fattura.dati_extra?.override_budget?.motivazione : parteConIlRendiconto.value?.nota;

    return (nota ?? '').trim();
});
// La cifra della spesa ordinaria oltre il preventivo (tutta la fattura, o la parte della fattura mista) e come si approva.
const fraseOltreIlPreventivo = computed(() => {
    const importo = Number(parteConIlRendiconto.value?.importo ?? (isOltreIlPreventivo.value ? props.fattura.dati_extra?.override_budget?.importo_sforo : 0) ?? 0);

    if (importo <= 0) {
        return null;
    }
    // Dopo «Approva il …» la frase non è più al futuro: lo dice lo stato dell'esercizio, e «Annulla l'approvazione» la rimette com'era.
    if (props.approvazione_del_rendiconto) {
        const il = props.approvazione_del_rendiconto.il;
        const nota = notaConIlRendiconto.value;

        return `${euroDaiCentesimi(importo)} oltre il preventivo, approvati con il rendiconto${il ? ` il ${il}` : ''}.${nota ? ` Nota: «${nota}».` : ''}`;
    }

    return `${euroDaiCentesimi(importo)} oltre il preventivo: si approvano con il rendiconto`;
});
const isSforoRatificato = computed(() => props.fattura.stato_approvazione === 'approvata' && props.fattura.dati_extra?.ratifica_assembleare);
// Tutta la fattura è spesa ordinaria oltre il preventivo: al posto di «Approvata» c'è il badge con la cifra, e il suggerimento dice come si approva.
const soloOltreIlPreventivo = computed(() => isOltreIlPreventivo.value && props.fattura.stato_approvazione === 'approvata');
const statoApprovazioneVariant = computed(() => {
    switch (props.fattura.stato_approvazione) {
        case 'approvata': return 'bg-emerald-100 text-emerald-800 border-emerald-300';
        case 'sforo_motivato': return 'bg-orange-100 text-orange-800 border-orange-300';
        case 'da_approvare': return 'bg-slate-200 text-slate-800 border-slate-300';
        default: return 'bg-slate-100 text-slate-600 border-slate-200';
    }
});

const getStatoApprovazioneLabel = () => {
    if (props.ratifica?.stato === 'ratificata') return 'Approvata (Ratificata)';
    if (props.ratifica?.stato === 'da_ratificare' && props.fattura.stato_approvazione === 'approvata') return 'Approvata, da ratificare';
    if (isSforoRatificato.value) return 'Approvata (Ratificata)';
    switch (props.fattura.stato_approvazione) {
        case 'approvata': return 'Approvata';
        case 'sforo_motivato': return 'Sforo Motivato (Da Ratificare)';
        case 'da_approvare': return 'Da Approvare';
        default: return props.fattura.stato_approvazione;
    }
};

// Stato Pagamento
const statoPagamentoVariant = computed(() => {
    switch (props.fattura.stato_pagamento) {
        case 'pagata': return 'bg-emerald-100 text-emerald-800 border-emerald-300';
        case 'parziale': return 'bg-amber-100 text-amber-800 border-amber-300';
        case 'aperta': return 'bg-blue-100 text-blue-800 border-blue-300';
        case 'stornata': return 'bg-slate-100 text-slate-500 border-slate-300 line-through';
        default: return 'bg-slate-100 text-slate-600 border-slate-200';
    }
});

const page = usePage<{ flash: { message?: Flash }; errors: Record<string, string> }>();
const flashMessage = computed(() => page.props.flash.message);

// ⚠️ Prima di questa correzione (revisione avversariale, beta.12) un upload
// respinto da StoreFatturaDocumentoRequest — file troppo grande, formato non
// ammesso — tornava con `errors.file` valorizzato e `flash.message` a null:
// la pagina non mostrava letteralmente niente, e l'amministratore non poteva
// sapere se il pulsante fosse rotto o l'allegato fosse davvero salito.
const erroreAllegato = computed(() => page.props.errors?.file);

// ── Coperture da fondo (beta.19) ─────────────────────────────────────────────
// Una copertura 'pianificata' aspetta il giroconto di conferma: finché non
// arriva, il fondo non è stato toccato. Una 'confermata' porta con sé il
// protocollo GIR della scrittura che l'ha resa reale.
const copertureFondo = computed(() => {
    // Fattura stornata: il debito non esiste più, nessuna copertura da mostrare.
    if (props.fattura.stato_pagamento === 'stornata' || props.fattura.dati_extra?.is_stornata) return [];

    return ((props.fattura.coperture ?? []) as any[]).filter(
        c => c.tipo_copertura === 'fondo_riserva' && Number(c.importo) > 0
    );
});
const coperturePianificate = computed(() => copertureFondo.value.filter(c => c.stato === 'pianificata'));
const copertureConfermate  = computed(() => copertureFondo.value.filter(c => c.stato === 'confermata'));

// La stessa verità del server, non più una sua approssimazione: la prop arriva da
// `FatturaPassivaService::motivoBloccoModifica()`, che è **anche** ciò che
// `destroyDocumento()` interroga prima di cancellare un allegato.
//
// ⚠️ **Prima di questa correzione (03/09/2026) il perimetro qui era più stretto di
// quello vero, e la differenza era visibile all'utente.** La copia locale elencava
// quattro condizioni (pagata/parziale, stornata, pregressa, sforo da ratificare); il
// server ne ha dieci — mancavano esercizio chiuso, coperture di sopravvenienza,
// copertura dal fondo, sforo già ratificato in assemblea, piano rate emesso o
// approvato. In quei sei casi il cestino appariva **attivo**: si cliccava, si
// confermava un'eliminazione «definitiva», e il server la rifiutava con un flash. Ora
// il pulsante è spento esattamente quando l'operazione è vietata, e il motivo mostrato
// è quello che il server userebbe.
const fatturaCongelata = computed(() => !!props.motivoBloccoModifica);

const executeDownload = (documentoId: number) => {
    window.location.href = route(generateRoute('gestionale.fatture.download'), {
        condominio: props.condominio.id,
        fattura: props.fattura.id,
        documento: documentoId
    });
};

// ── Allegati (Coda 102, 1.11.0-beta.12) ──────────────────────────────────────
// Non passa più dal modulo di Modifica: qui non c'è nessuna guardia contabile,
// perché un allegato non è un fatto contabile — consentito anche a esercizio
// chiuso o su una fattura stornata.
const documentoInput = ref<HTMLInputElement | null>(null);
const uploadingDocumento = ref(false);

const apriSelezioneFile = () => documentoInput.value?.click();

const caricaDocumento = (e: Event) => {
    const file = (e.target as HTMLInputElement).files?.[0];
    if (!file) return;

    const formData = new FormData();
    formData.append('file', file);

    uploadingDocumento.value = true;
    router.post(
        route(generateRoute('gestionale.fatture.documenti.store'), {
            condominio: props.condominio.id,
            fattura: props.fattura.id,
        }),
        formData,
        {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => {
                uploadingDocumento.value = false;
                if (documentoInput.value) documentoInput.value.value = '';
            },
        }
    );
};

// ⚠️ Non un `confirm()` nativo + router.delete diretto: vedi
// useConfermaEliminazione.ts per il difetto che il pattern con un ref singolo
// (dato + interruttore insieme) introduce in modo silenzioso.
const eliminazioneDocumento = useConfermaEliminazione<{ id: number }>();

const eliminaDocumento = () => {
    eliminazioneDocumento.conferma((documento) => {
        router.delete(
            route(generateRoute('gestionale.fatture.documenti.destroy'), {
                condominio: props.condominio.id,
                fattura: props.fattura.id,
                documento: documento.id,
            }),
            {
                // ⚠️ Niente `preserveScroll` qui, ed è una scelta contro un difetto misurato.
                // `fatturaCongelata` lato client è un'approssimazione di
                // `motivoBloccoModifica()` lato server, che blocca in più casi — per esempio una
                // fattura aperta e approvata ma già dentro un piano rate emesso. In quei casi il
                // cestino è attivo, la finestra di conferma si apre, e il server risponde con un
                // `back()` e un messaggio d'errore che l'`<Alert>` disegna **in cima alla
                // pagina**: restando ancorati alla card degli allegati, in fondo, il rifiuto non
                // si vedeva e sembrava che il clic non avesse fatto niente. Tornando in cima il
                // messaggio si legge. La cura vera è far viaggiare il motivo col dato, come fa
                // già `motivoBloccoEliminazione` sulle fatture: è una voce di roadmap, non una
                // riga da improvvisare qui.
                onFinish: () => eliminazioneDocumento.conclusa(),
            }
        );
    });
};
</script>

<template>
    <Head :title="`Dettaglio fattura ${props.fattura.numero_documento}`" />

    <GestionaleLayout>
        
        <div class="px-6 py-8 space-y-6">
            <PageHeaderGuide
                :storia="{ tipo: 'fattura_passiva', id: props.fattura.id }"
                pageTitle="Dettaglio fattura" 
                :pageSubtitle="`Fattura n. ${props.fattura.numero_documento} del Fornitore ${props.fattura.fornitore?.ragione_sociale || 'Sconosciuto'}`"
                icon="FileText"
                :guides="[]"
                :breadcrumbs="(breadcrumbs as any)"
                :condominio="(props.condominio as any)"
                :condomini="(props.condomini as any)"
                :back-url="route(generateRoute('gestionale.fatture.index'), { condominio: condominio.id })"
                back-text="Torna all'elenco"
                has-text-guide
                text-guide-title="Guida"
                una-fila
                una-fila-sempre
                una-fila-col-percorso
                @open-text-guide="mostraGuida = true"
            >
            <!-- «Guida» con il suo cassetto e una fila sola di pulsanti alti uguali: prima «Torna all'elenco» era un pulsante più alto dentro la fila, e la fila
                 andava a capo. Con «Azioni» (decisione 1335 (2)) la fila comprende anche il percorso, come nella pagina del piano rate: «Torna all'elenco»
                 resta una freccia se il testo non ci sta, e il nome del condominio si accorcia. -->
            <template #actions>
                <template v-if="gestisceLeAssemblee && !ratifica && fattura.tipo_documento !== 'nota_credito'">
                    <DropdownMenu :modal="false">
                        <DropdownMenuTrigger as-child>
                            <button type="button" :class="classeAzioni" data-testid="menu-azioni">
                                <Zap class="h-3.5 w-3.5 text-slate-500" /> Azioni <ChevronDown class="h-3.5 w-3.5 text-slate-400" />
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-60">
                            <DropdownMenuItem class="text-xs" data-testid="azione-da-portare" @select="memoAperto = true">
                                <CalendarPlus class="h-3.5 w-3.5" /> Da portare in assemblea
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <FinestraDelMemo v-model:open="memoAperto" :condominio-id="condominio.id" origine-tipo="fattura_passiva" :origine-id="fattura.id"
                        @salvato="(frase: string) => toast({ title: 'Da portare in assemblea', description: frase })" />
                </template>
            </template>
            </PageHeaderGuide>
            <FattureGuide v-model:open="mostraGuida" />

            <div v-if="flashMessage">
                <Alert :message="flashMessage.message" :type="flashMessage.type" />
            </div>

            <div class="w-full">
                <section class="w-full space-y-6">

            <!-- I dati già scritti che le regole di oggi non lascerebbero scrivere: una riga ciascuno, con che cosa fare. -->
            <div v-if="props.avvisiSulDato?.length" data-testid="avvisi-sul-dato" class="space-y-2">
                <p v-for="(avviso, i) in props.avvisiSulDato" :key="'avviso-dato-' + i"
                    class="flex items-start gap-2 text-sm text-amber-800 dark:text-amber-300 bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900 rounded-lg px-3 py-2">
                    <AlertTriangle class="w-4 h-4 shrink-0 mt-0.5" />
                    <span>{{ avviso }}</span>
                </p>
            </div>

            <!-- COPERTURE DA FONDO IN ATTESA DI CONFERMA (beta.19) -->
            <div v-for="cop in coperturePianificate" :key="'cop-p-' + cop.id"
                class="bg-gradient-to-r from-violet-50 to-indigo-50 dark:from-violet-950/30 dark:to-indigo-950/20 border border-violet-200 dark:border-violet-800/50 rounded-2xl p-6 shadow-sm flex flex-col md:flex-row items-start md:items-center gap-5">
                <div class="w-14 h-14 shrink-0 bg-violet-100 dark:bg-violet-900/50 rounded-full flex items-center justify-center border-4 border-violet-50/50 dark:border-violet-900/30">
                    <Repeat2 class="w-7 h-7 text-violet-600 dark:text-violet-400" />
                </div>
                <div class="flex-1 space-y-1">
                    <h3 class="font-black text-violet-900 dark:text-violet-200 text-lg">
                        Copertura dal fondo in attesa di conferma — {{ euro(cop.importo) }}
                    </h3>
                    <p class="text-sm text-violet-800/80 dark:text-violet-300/80 leading-relaxed max-w-3xl">
                        Lo sforamento di questa fattura è coperto dal fondo di riserva, ma il fondo
                        <strong>non è ancora stato toccato</strong>: si decurta solo alla registrazione
                        del giroconto di conferma, che comparirà nel libro giornale.
                    </p>
                </div>
                <Button
                    class="shrink-0 h-10 gap-2 bg-violet-600 hover:bg-violet-700 text-white font-bold shadow-sm"
                    @click="router.visit(route(generateRoute('gestionale.giroconti.create'), { condominio: condominio.id, copertura_id: cop.id }))"
                >
                    <Repeat2 class="w-4 h-4" /> Conferma con giroconto
                </Button>
            </div>

            <!-- COPERTURE DA FONDO CONFERMATE (beta.19) -->
            <div v-for="cop in copertureConfermate" :key="'cop-c-' + cop.id"
                class="bg-gradient-to-r from-emerald-50 to-teal-50 dark:from-emerald-950/30 dark:to-teal-950/20 border border-emerald-200 dark:border-emerald-800/50 rounded-2xl p-6 shadow-sm flex flex-col md:flex-row items-start md:items-center gap-5">
                <div class="w-14 h-14 shrink-0 bg-emerald-100 dark:bg-emerald-900/50 rounded-full flex items-center justify-center border-4 border-emerald-50/50 dark:border-emerald-900/30">
                    <CircleCheckBig class="w-7 h-7 text-emerald-600 dark:text-emerald-400" />
                </div>
                <div class="flex-1 space-y-1">
                    <h3 class="font-black text-emerald-900 dark:text-emerald-200 text-lg">
                        Coperta dal fondo — {{ euro(cop.importo) }}
                        <Badge v-if="cop.scrittura_giroconto" class="ml-1 bg-emerald-200 text-emerald-800 hover:bg-emerald-200 border-none px-2 py-0.5 text-[10px] uppercase tracking-wider font-bold">
                            {{ cop.scrittura_giroconto.numero_protocollo }}
                        </Badge>
                    </h3>
                    <p class="text-sm text-emerald-800/80 dark:text-emerald-300/80 leading-relaxed max-w-3xl">
                        Il giroconto di conferma è registrato: il fondo è stato decurtato e la liquidità
                        è tornata sul conto corrente. Puoi procedere al pagamento con il flusso ordinario.
                    </p>
                </div>
                <div class="shrink-0 flex flex-col sm:flex-row gap-2">
                    <Button
                        v-if="cop.scrittura_giroconto"
                        variant="outline"
                        class="h-10 gap-2 font-bold shadow-sm"
                        @click="router.visit(route(generateRoute('gestionale.scritture.show'), { condominio: condominio.id, scrittura: cop.scrittura_giroconto.id }))"
                    >
                        <FileText class="w-4 h-4" /> Vedi scrittura
                    </Button>
                    <Button
                        class="h-10 gap-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-sm"
                        @click="router.visit(route(generateRoute('gestionale.pagamenti-fornitori.create'), { condominio: condominio.id }))"
                    >
                        <Banknote class="w-4 h-4" /> Procedi al pagamento
                    </Button>
                </div>
            </div>

            <!-- Coda 689: «Le rate» della fattura, con «Metti a rate questa spesa» (la scheda giusta del nuovo piano) o «Apri il piano». -->
            <LeRateDellaFattura v-if="props.mettere_a_rate" :spesa="props.mettere_a_rate" />

            <!-- LA RATIFICA DELL'ASSEMBLEA (1.12.0-beta.13, R12, decisione 561): da ratificare o ratificata con la delibera -->
            <section v-if="ratifica" class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-950" data-testid="ratifica-dell-assemblea">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="rounded-lg border border-slate-200 px-3 py-2.5 dark:border-slate-700">
                        <span class="block text-xs font-semibold text-slate-500 dark:text-slate-400">Importo</span>
                        <span class="block text-lg font-bold tabular-nums text-slate-900 dark:text-white">{{ euroDaiCentesimi(fattura.totale_documento) }}</span>
                        <!-- Rilievo B3 dello scettico delle correzioni: nella fattura mista la cifra da ratificare è la spesa urgente fuori preventivo, non una voce oltre il preventivo. -->
                        <span v-if="sforo.oltre" class="block text-xs text-slate-500 dark:text-slate-400">{{ euroDaiCentesimi(sforo.oltre) }} {{ parteConIlRendiconto ? 'di spesa urgente fuori preventivo' : 'oltre il preventivo della voce' }}</span>
                    </div>
                    <div class="rounded-lg border border-slate-200 px-3 py-2.5 dark:border-slate-700">
                        <span class="block text-xs font-semibold text-slate-500 dark:text-slate-400">Pagamento</span>
                        <span class="block text-lg font-bold text-slate-900 dark:text-white">{{ parolaDelPagamento }}</span>
                        <span v-if="sottoIlPagamento" class="block text-xs text-slate-500 dark:text-slate-400">{{ sottoIlPagamento }}</span>
                    </div>
                    <div class="rounded-lg border border-slate-200 px-3 py-2.5 dark:border-slate-700" data-testid="card-ratifica">
                        <span class="block text-xs font-semibold text-slate-500 dark:text-slate-400">Ratifica</span>
                        <span class="block text-lg font-bold" :class="ratifica.stato === 'ratificata' ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-400'">
                            {{ ratifica.stato === 'ratificata' ? 'Ratificata' : 'Da ratificare' }}
                        </span>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">
                            {{ ratifica.delibera ? ratifica.delibera.frase.replace('Ratificata ', '') : ratifica.di_prima ? `il ${ratifica.di_prima.il} (registrata)` : `alla prossima assemblea di ${condominio.nome}` }}
                        </span>
                    </div>
                </div>

                <div>
                    <h3 class="flex flex-wrap items-center gap-2 text-sm font-semibold text-slate-900 dark:text-white">
                        <ShieldCheck class="h-4 w-4 text-slate-500" /> Ratifica dell'assemblea
                        <span :class="[BADGE, CLASSI_DEL_BADGE[ratifica.stato === 'ratificata' ? 'verde' : 'ambra']]">{{ ratifica.stato === 'ratificata' ? 'Ratificata' : 'Da ratificare' }}</span>
                        <span v-if="ratifica.stato !== 'ratificata' && ratifica.sbloccata" :class="[BADGE, CLASSI_DEL_BADGE.ambra]" data-testid="badge-sbloccata">{{ parolaDellSblocco }} per l'urgenza</span>
                    </h3>

                    <!-- Gli esiti delle delibere sulla fattura: «Ratifica respinta …», «Rinviata …», i segni; con «Apri l'assemblea». -->
                    <EsitiDellaScheda :condominio-id="condominio.id" tipo="fattura_passiva" :id="fattura.id" class="mt-2" />
                    <!-- Ratificata con la delibera (scena 1d) -->
                    <div v-if="ratifica.delibera" class="mt-2 space-y-1.5 text-sm" data-testid="ratificata-con-la-delibera">
                        <p class="font-medium text-slate-900 dark:text-slate-100">{{ ratifica.delibera.frase }}</p>
                        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-600 dark:text-slate-300">
                            <span>{{ [ratifica.delibera.assemblea, ratifica.delibera.numero_verbale ? `verbale n. ${ratifica.delibera.numero_verbale}` : null,
                                ratifica.delibera.registrata_il ? `registrata il ${ratifica.delibera.registrata_il}${ratifica.delibera.registrata_da ? ` da ${ratifica.delibera.registrata_da}` : ''}` : null].filter(Boolean).join(' · ') }}</span>
                            <a :href="indirizzoDellAssemblea(ratifica.delibera.assemblea_id, ratifica.delibera.punto_id)" class="font-medium underline" data-testid="apri-l-assemblea">Apri l'assemblea</a>
                        </p>
                        <p v-if="ratifica.delibera.nota" class="text-xs text-slate-600 dark:text-slate-300">La nota: «{{ ratifica.delibera.nota }}»</p>
                        <p v-if="ratifica.sbloccata" class="text-xs text-slate-600 dark:text-slate-300">
                            {{ parolaDellSblocco }} prima{{ ratifica.sbloccata.il ? ` il ${ratifica.sbloccata.il}` : '' }}, per l'urgenza{{ ratifica.sbloccata.da ? `, da ${ratifica.sbloccata.da}` : '' }}.
                            <template v-if="ratifica.sbloccata.motivo">Perché era urgente «{{ ratifica.sbloccata.motivo }}».</template>
                        </p>
                        <p v-if="ratifica.di_prima" class="text-xs text-slate-600 dark:text-slate-300" data-testid="ratificata-prima">
                            Registrata prima come ratificata il {{ ratifica.di_prima.il }}<template v-if="ratifica.di_prima.nota">, con la nota «{{ ratifica.di_prima.nota }}»</template>.
                        </p>
                    </div>

                    <!-- Ratificata prima delle assemblee nel programma, con la nota: resta ratificata, e si può legare alla riunione -->
                    <div v-else-if="ratifica.di_prima" class="mt-2 space-y-1.5 text-sm" data-testid="ratificata-di-prima">
                        <p class="font-medium text-slate-900 dark:text-slate-100">Ratificata il {{ ratifica.di_prima.il }} (registrata)</p>
                        <p class="text-xs text-slate-600 dark:text-slate-300">
                            È il giorno in cui la ratifica è stata registrata, non quello della riunione. Se vuoi, collega la delibera: la ratifica prende il giorno della riunione.
                        </p>
                        <p v-if="ratifica.di_prima.nota" class="text-xs text-slate-600 dark:text-slate-300">La nota: «{{ ratifica.di_prima.nota }}»</p>
                        <div v-if="gestisceLeAssemblee" class="pt-1">
                            <Button variant="outline" class="h-8 gap-1.5 px-2.5 text-xs" data-testid="collega-la-delibera" @click="finestraRatifica = true">
                                <ShieldCheck class="h-3.5 w-3.5" /> Collega la delibera
                            </Button>
                        </div>
                    </div>

                    <!-- Da ratificare (scena 1b, scena 1 della bozza del memo) -->
                    <div v-else class="mt-2 space-y-1.5 text-sm" data-testid="da-ratificare">
                        <!-- La frase dello stato, poi i dati uno per riga con l'etichetta sopra (decisione 642) -->
                        <p class="text-slate-800 dark:text-slate-200" data-testid="stato-della-ratifica">
                            <template v-if="ratifica.sbloccata">La paghi adesso; la riferisci alla prima assemblea e la ratifica arriva con la sua delibera.</template>
                            <template v-else>
                                <template v-if="parteConIlRendiconto && sforo.oltre">Serve una decisione dell'assemblea: {{ euroDaiCentesimi(sforo.oltre) }} di spesa urgente fuori preventivo.</template>
                                <template v-else>Serve una decisione dell'assemblea: la spesa supera il preventivo{{ sforo.voce ? ` della voce «${sforo.voce}»` : '' }}{{ sforo.oltre ? ` di ${euroDaiCentesimi(sforo.oltre)}` : '' }}.</template>
                            </template>
                        </p>
                        <dl v-if="datiMostrati.length" class="space-y-2 pt-1" data-testid="dati-della-ratifica">
                            <div v-for="d in datiMostrati" :key="d.id" :data-testid="`dato-${d.id}`">
                                <dt class="text-xs text-slate-500 dark:text-slate-400">{{ d.etichetta }}</dt>
                                <dd class="text-sm text-slate-800 dark:text-slate-200">
                                    {{ d.valore }}
                                    <a v-if="d.assemblea_id" :href="indirizzoDellAssemblea(d.assemblea_id)" class="ml-1 font-medium underline" data-testid="in-assemblea">Apri l'assemblea</a>
                                </dd>
                            </div>
                        </dl>
                        <div class="flex flex-col gap-2 pt-1 sm:flex-row sm:flex-wrap">
                            <Button v-if="ratifica.in_sforo" variant="outline" class="h-8 gap-1.5 px-2.5 text-xs" data-testid="paga-per-urgenza" @click="finestraUrgenza = true">
                                <Zap class="h-3.5 w-3.5" /> Paga per l'urgenza
                            </Button>
                            <PulsanteDaPortareInAssemblea :condominio-id="condominio.id" origine-tipo="fattura_passiva" :origine-id="fattura.id" forma="riga" />
                            <Button v-if="gestisceLeAssemblee" variant="outline" class="h-8 gap-1.5 px-2.5 text-xs" data-testid="ratifica" @click="finestraRatifica = true">
                                <ShieldCheck class="h-3.5 w-3.5" /> Ratifica
                            </Button>
                        </div>
                    </div>
                </div>
            </section>
            <PagaPerLUrgenza v-if="ratifica?.in_sforo" v-model:open="finestraUrgenza" :condominio-id="condominio.id" :condominio-nome="condominio.nome" :fattura="perLeFinestre" />
            <RatificaDellaSpesa v-if="ratifica && gestisceLeAssemblee && finestraRatifica" v-model:open="finestraRatifica" :condominio-id="condominio.id"
                :condominio-nome="condominio.nome" :fattura="perLeFinestre" :di-prima="!!ratifica.di_prima && !ratifica.delibera" />

            <!-- HEADER FATTURA E IMPORTI -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                
                <!-- Anagrafica e Documento -->
                <Card class="md:col-span-2 shadow-sm border-slate-200 dark:border-slate-800">
                    <CardHeader class="pb-4">
                        <CardTitle class="flex items-center gap-2 text-lg text-slate-800 dark:text-slate-100">
                            <Building2 class="w-5 h-5 text-slate-400" />
                            Dati Documento
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-6">
                            <div class="space-y-1">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Fornitore</p>
                                <p class="text-sm font-bold text-slate-800 dark:text-slate-200 line-clamp-2">
                                    {{ props.fattura.fornitore?.ragione_sociale || 'N/D' }}
                                </p>
                            </div>
                            <div class="space-y-1">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Numero Doc.</p>
                                <p class="text-sm font-bold text-slate-800 dark:text-slate-200">{{ props.fattura.numero_documento }}</p>
                            </div>
                            <div class="space-y-1">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Data Doc.</p>
                                <p class="text-sm font-bold text-slate-800 dark:text-slate-200 flex items-center gap-1.5">
                                    <Calendar class="w-3.5 h-3.5 text-slate-400" />
                                    {{ props.fattura.data_documento ? new Date(props.fattura.data_documento).toLocaleDateString('it-IT') : 'N/D' }}
                                </p>
                            </div>
                            <div class="space-y-1">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Scadenza</p>
                                <p class="text-sm font-bold flex items-center gap-1.5" :class="new Date(props.fattura.data_scadenza) < new Date() && props.fattura.stato_pagamento !== 'pagata' ? 'text-rose-600' : 'text-slate-800 dark:text-slate-200'">
                                    <Calendar class="w-3.5 h-3.5" :class="new Date(props.fattura.data_scadenza) < new Date() && props.fattura.stato_pagamento !== 'pagata' ? 'text-rose-500' : 'text-slate-400'" />
                                    {{ props.fattura.data_scadenza ? new Date(props.fattura.data_scadenza).toLocaleDateString('it-IT') : 'N/D' }}
                                </p>
                            </div>
                            <!-- Coda 165 (1.11.0-beta.36): il collegamento fra la nota del fornitore e la fattura che rettifica,
                                 nei due versi. Si cambia dall'elenco («Collega», «Scollega»), qui si legge. -->
                            <div v-if="props.fattura.fattura_rettificata" class="space-y-1 sm:col-span-4 mt-2 pt-4 border-t border-slate-100 dark:border-slate-800/50">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Fattura che la nota rettifica</p>
                                <p class="text-sm text-slate-800 dark:text-slate-200">
                                    <button type="button" class="font-bold underline underline-offset-2"
                                        @click="router.visit(route(generateRoute('gestionale.fatture.show'), { condominio: props.condominio.id, fattura: props.fattura.fattura_rettificata.id }))">
                                        n. {{ props.fattura.fattura_rettificata.numero_documento }}
                                    </button>
                                    <span v-if="props.fattura.fattura_rettificata.data_documento" class="text-slate-500"> del {{ new Date(props.fattura.fattura_rettificata.data_documento).toLocaleDateString('it-IT') }}</span>
                                    <!-- Una nota contestata non conta nel netto (NettoNoteCollegate): lo si dice (testuale della Fase 1-bis). -->
                                    <span v-if="props.fattura.stato_approvazione === 'contestata'" class="block text-xs text-slate-500 mt-1">La nota è contestata: finché resta tale, nel carrello dei piani rate e nel cruscotto la fattura non ne tiene conto.</span>
                                    <span v-else class="block text-xs text-slate-500 mt-1">Nel carrello dei piani rate e nel cruscotto la fattura vale al netto di questa nota.</span>
                                </p>
                            </div>
                            <div v-if="props.fattura.note_collegate?.length" class="space-y-1 sm:col-span-4 mt-2 pt-4 border-t border-slate-100 dark:border-slate-800/50">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ props.fattura.note_collegate.length === 1 ? 'Nota di credito del fornitore collegata' : 'Note di credito del fornitore collegate' }}</p>
                                <p class="text-sm text-slate-800 dark:text-slate-200 flex flex-wrap gap-x-3 gap-y-1">
                                    <button v-for="n in props.fattura.note_collegate" :key="n.id" type="button" class="font-bold underline underline-offset-2"
                                        @click="router.visit(route(generateRoute('gestionale.fatture.show'), { condominio: props.condominio.id, fattura: n.id }))">
                                        n. {{ n.numero_documento }} ({{ euro(n.totale_documento) }}<template v-if="n.stato_approvazione === 'contestata'">, contestata: non conta</template>)
                                    </button>
                                </p>
                                <p v-if="props.fattura.note_collegate.some((n: any) => n.stato_approvazione !== 'contestata')" class="text-xs text-slate-500">Nel carrello dei piani rate e nel cruscotto la fattura vale al netto delle note collegate che non sono contestate.</p>
                            </div>
                            <div v-if="props.fattura.dati_extra?.fiscal?.ritenuta_details" class="space-y-1 sm:col-span-4 mt-2 pt-4 border-t border-slate-100 dark:border-slate-800/50">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Ritenuta d'Acconto</p>
                                <p class="text-sm font-bold text-slate-800 dark:text-slate-200">
                                    Soggetto a ritenuta del {{ props.fattura.dati_extra.fiscal.ritenuta_details.aliquota }}% 
                                    <span class="text-slate-500 font-normal ml-1">(Tributo alla registrazione: {{ props.fattura.dati_extra.fiscal.ritenuta_details.codice_tributo }})</span>
                                </p>
                                <!-- Coda 316: il codice è congelato alla registrazione; quello dell'F24 lo decide il regime della ritenuta (`TipoRitenuta::codiceTributo`) e, solo negli appalti, la natura del percipiente: per un ente non commerciale dalla 1.11.0-beta.59 è 1020 anche sulle fatture registrate con 1019. -->
                                <p class="text-xs text-slate-500">Nell'F24 il codice lo decide il regime della ritenuta e, negli appalti, la natura del percipiente: non questo valore.</p>
                            </div>
                        </div>
                        
                        <div class="mt-6 flex flex-wrap gap-2">
                            <BadgeOltreIlPreventivo v-if="soloOltreIlPreventivo" :importo="Number(props.fattura.dati_extra?.override_budget?.importo_sforo ?? 0)" :approvata="!!props.approvazione_del_rendiconto" :approvata-il="props.approvazione_del_rendiconto?.il" data-testid="stato-approvazione" />
                            <span v-else class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-bold uppercase tracking-wider border shadow-sm" :class="statoApprovazioneVariant" data-testid="stato-approvazione">
                                <Stamp class="w-3.5 h-3.5" />
                                {{ getStatoApprovazioneLabel() }}
                            </span>
                            <BadgeOltreIlPreventivo v-if="parteConIlRendiconto" :importo="Number(parteConIlRendiconto.importo ?? 0)" con-spesa-urgente :approvata="!!props.approvazione_del_rendiconto" :approvata-il="props.approvazione_del_rendiconto?.il" data-testid="parte-con-il-rendiconto" />
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-bold uppercase tracking-wider border shadow-sm" :class="statoPagamentoVariant">
                                <Landmark class="w-3.5 h-3.5" />
                                {{ props.fattura.stato_pagamento === 'pagata' ? 'Saldato (Pagata)' : (props.fattura.stato_pagamento === 'aperta' ? 'Da Pagare (Aperta)' : 'Pagamento: ' + props.fattura.stato_pagamento) }}
                            </span>
                            <Button
                                v-if="props.fattura.stato_pagamento !== 'pagata' && props.fattura.stato_approvazione === 'approvata' && !props.fattura.e_nata_da_storno"
                                @click="router.visit(route(generateRoute('gestionale.pagamenti-fornitori.create'), { condominio: props.condominio.id, fornitore_id: props.fattura.fornitore_id, fattura_id: props.fattura.id }))"
                                class="h-7 px-3 text-[11px] gap-1.5 shadow-sm font-bold uppercase tracking-wider bg-emerald-600 hover:bg-emerald-700 text-white border-none rounded-md"
                            >
                                <!-- ⚠️ `Banknote` e non `Landmark`: nel prodotto `Landmark` è la banca
                                     come istituzione, mentre l'azione di pagare ha già la sua icona in
                                     F24Show.vue:520 («Registra versamento»). Allineata anche
                                     «Procedi al pagamento» più in alto: è la stessa azione, e due
                                     icone diverse per la stessa cosa nella stessa pagina si notano.
                                     Resta `Landmark` sul badge dello stato di pagamento, che non è
                                     un'azione ma un fatto. -->
                                <Banknote class="w-3 h-3" /> Paga fattura
                            </Button>
                        </div>
                        <!-- Decisione 1335 (1): il badge è corto come nell'elenco; la cifra e la nota stanno sotto, in minuscolo. -->
                        <p v-if="fraseOltreIlPreventivo" class="mt-2 text-xs text-slate-500 dark:text-slate-400" data-testid="frase-oltre-il-preventivo">{{ fraseOltreIlPreventivo }}</p>
                        <p v-if="notaConIlRendiconto && !props.approvazione_del_rendiconto" class="mt-1 text-xs text-slate-500 dark:text-slate-400" data-testid="nota-con-il-rendiconto">Nota per il rendiconto: «{{ notaConIlRendiconto }}»</p>
                    </CardContent>
                </Card>

                <!-- Totali -->
                <Card class="bg-slate-50 dark:bg-slate-900/50 border-slate-200 dark:border-slate-800 shadow-sm">
                    <CardHeader class="pb-2">
                        <CardTitle class="text-sm font-black uppercase tracking-wider text-slate-500">Riepilogo Importi</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div class="flex justify-between items-center text-sm">
                            <span class="text-slate-500 font-medium">Imponibile</span>
                            <span class="font-bold text-slate-800 dark:text-slate-200">{{ euro(props.fattura.importo_imponibile) }}</span>
                        </div>
                        <div class="flex justify-between items-center text-sm">
                            <span class="text-slate-500 font-medium">Imposta (IVA)</span>
                            <span class="font-bold text-slate-800 dark:text-slate-200">{{ euro(props.fattura.importo_iva) }}</span>
                        </div>
                        <div class="h-px bg-slate-200 dark:bg-slate-800 w-full my-2"></div>
                        <div class="flex justify-between items-end">
                            <span class="text-xs font-black uppercase tracking-wider text-slate-500">Totale Documento</span>
                            <span class="text-2xl font-black text-slate-900 dark:text-white leading-none tracking-tight">{{ euro(props.fattura.totale_documento) }}</span>
                        </div>
                    </CardContent>
                </Card>

            </div>

            <!-- RIGHE FATTURA E DOCUMENTI -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                
                <Card class="lg:col-span-2 shadow-sm border-slate-200 dark:border-slate-800 overflow-hidden">
                    <CardHeader class="bg-slate-50/50 dark:bg-slate-900/20 border-b border-slate-100 dark:border-slate-800">
                        <CardTitle class="flex items-center gap-2 text-base text-slate-800 dark:text-slate-100">
                            <Tags class="w-4 h-4 text-slate-400" /> Dettaglio Righe
                        </CardTitle>
                    </CardHeader>
                    <div class="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow class="hover:bg-transparent">
                                    <TableHead class="w-1/2">Descrizione</TableHead>
                                    <TableHead class="text-right">Imponibile</TableHead>
                                    <TableHead class="text-right">IVA</TableHead>
                                    <TableHead class="text-right font-bold text-slate-800 dark:text-slate-200">Totale</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-for="riga in props.fattura.righe" :key="riga.id">
                                    <TableCell>
                                        <div class="font-medium text-sm text-slate-800 dark:text-slate-200 mb-1">{{ riga.descrizione }}</div>
                                        <div v-if="voceDellaRiga(riga)" class="text-xs text-slate-500 flex items-center gap-1.5">
                                            <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="voceDellaRiga(riga)!.senzaVoce ? 'bg-amber-300' : 'bg-slate-300'"></span>
                                            <template v-if="riga.immobile?.etichetta">
                                                <span :data-testid="'unita-della-riga-' + riga.id" class="shrink-0 whitespace-nowrap font-medium text-slate-600 dark:text-slate-300">{{ riga.immobile.etichetta }}</span>
                                                <span aria-hidden="true"> · </span>
                                            </template>
                                            <span :data-testid="'voce-della-riga-' + riga.id">{{ voceDellaRiga(riga)!.testo }}</span>
                                        </div>
                                    </TableCell>
                                    <TableCell class="text-right text-slate-600">{{ euro(riga.importo_imponibile) }}</TableCell>
                                    <TableCell class="text-right text-slate-600">{{ euro(riga.importo_iva) }}</TableCell>
                                    <TableCell class="text-right font-bold text-slate-800 dark:text-slate-200">{{ euro(riga.importo_imponibile + riga.importo_iva) }}</TableCell>
                                </TableRow>
                                <TableRow v-if="!props.fattura.righe?.length">
                                    <TableCell colspan="4" class="text-center text-slate-500 py-8">Nessuna riga di dettaglio presente.</TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>
                </Card>

                <Card class="shadow-sm border-slate-200 dark:border-slate-800">
                    <CardHeader class="pb-4 flex flex-row items-center justify-between">
                        <CardTitle class="flex items-center gap-2 text-base text-slate-800 dark:text-slate-100">
                            <Paperclip class="w-4 h-4 text-slate-400" /> Allegati
                        </CardTitle>
                        <Button size="sm" variant="outline" class="h-8 text-xs gap-1.5" :disabled="uploadingDocumento" @click="apriSelezioneFile">
                            <Upload class="w-3.5 h-3.5" /> {{ uploadingDocumento ? 'Caricamento...' : 'Allega' }}
                        </Button>
                        <input ref="documentoInput" type="file" class="hidden" accept=".pdf,.xml,.p7m,.jpg,.jpeg,.png" @change="caricaDocumento" />
                    </CardHeader>
                    <CardContent>
                        <p v-if="erroreAllegato" class="text-xs text-rose-600 bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-900 rounded-lg px-3 py-2 mb-3">
                            {{ erroreAllegato }}
                        </p>
                        <!-- ⚠️ Il motivo è della FATTURA, non del singolo allegato: una nota
                             sola sopra l'elenco, sempre visibile — non un tooltip che si vede
                             solo passandoci sopra col mouse (e mai su un touch screen), e non
                             ripetuta per ogni riga se i documenti sono più d'uno. Stessa
                             filosofia del menu di riga dell'elenco fatture, che scrive
                             «Elimina — non consentito» come testo, non lo affida a un title. -->
                        <p v-if="fatturaCongelata && props.fattura.documenti?.length" class="flex items-start gap-2 text-xs text-amber-700 dark:text-amber-400 bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900 rounded-lg px-3 py-2 mb-3">
                            <Lock class="w-3.5 h-3.5 shrink-0 mt-0.5" />
                            <!-- Il motivo esatto, non un «non modificabile» generico che valeva
                                 identico per una fattura già pagata e per una con lo sforo ancora
                                 da ratificare — segnalato da Vincenzo il 03/09/2026. -->
                            <span>{{ props.motivoBloccoModifica }} Gli allegati restano scaricabili ma non si possono eliminare.</span>
                        </p>
                        <!-- 213px = 3 righe da 63px + 2 spazi da 12px (space-y-3): esattamente 3
                             allegati visibili, dal 4° in poi si scorre. -->
                        <div v-if="props.fattura.documenti?.length" class="space-y-3 max-h-[213px] overflow-y-auto custom-scrollbar pr-1">
                            <div v-for="doc in props.fattura.documenti" :key="doc.id" class="flex items-center justify-between p-3 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/50 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors group">
                                <div class="flex items-center gap-3 overflow-hidden">
                                    <div class="w-8 h-8 rounded bg-red-100 dark:bg-red-900/30 flex items-center justify-center shrink-0">
                                        <FileSignature class="w-4 h-4 text-red-600 dark:text-red-400" />
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate">{{ doc.name }}</p>
                                        <!-- ⚠️ La data per esteso, non «tre giorni fa»: su un allegato
                                             contabile serve sapere QUANDO è entrato, e una data relativa
                                             non si confronta con quelle della fattura qui accanto. Stesso
                                             formato del resto della pagina (`toLocaleDateString('it-IT')`). -->
                                        <p class="text-[10px] text-slate-500 uppercase tracking-wider mt-0.5">
                                            {{ doc.file_size ? (doc.file_size / 1024).toFixed(1) + ' KB' : 'PDF' }}
                                            <span v-if="doc.created_at" class="text-slate-400">
                                                &middot; {{ new Date(doc.created_at).toLocaleDateString('it-IT') }}
                                            </span>
                                        </p>
                                    </div>
                                </div>
                                <div class="flex items-center shrink-0">
                                    <!-- ⚠️ Stesso fumetto dell'applicazione del pulsante accanto, non il
                                         `title` nativo: due icone affiancate che si comportano in due modi
                                         diversi (grafica e ritardo del sistema operativo contro quelli
                                         dell'app) si notano. E «Scarica documento» in forma di frase: la
                                         maiuscola a metà era Title Case all'inglese. -->
                                    <TooltipProvider>
                                        <Tooltip>
                                            <TooltipTrigger as-child>
                                                <Button size="icon" variant="ghost" class="h-8 w-8 text-slate-400 group-hover:text-primary" @click="executeDownload(doc.id)" aria-label="Scarica documento">
                                                    <Download class="w-4 h-4" />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent class="text-xs">Scarica documento</TooltipContent>
                                        </Tooltip>
                                    </TooltipProvider>
                                    <TooltipProvider>
                                        <Tooltip>
                                            <TooltipTrigger as-child>
                                                <!-- ⚠️ Il trigger dell'hover è lo span, non il Button: un pulsante
                                                     con l'attributo `disabled` non riceve gli eventi del mouse in
                                                     nessun browser, quindi un tooltip agganciato lì non si aprirebbe
                                                     mai proprio nel caso — congelata — in cui serve di più.
                                                     ⚠️ Ma `tabindex` solo quando serve: a cestino attivo lo span
                                                     sarebbe una fermata di TAB in più per ogni allegato, che non
                                                     fa niente — il pulsante dentro è già raggiungibile da solo. -->
                                                <span class="inline-block" :tabindex="fatturaCongelata ? 0 : -1">
                                                    <Button size="icon" variant="ghost" class="h-8 w-8 text-slate-400 hover:text-rose-600 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:text-slate-400" :disabled="fatturaCongelata" @click="eliminazioneDocumento.chiedi(doc)" :aria-label="fatturaCongelata ? 'Elimina documento — non consentito su una fattura non più modificabile' : 'Elimina documento'">
                                                        <Lock v-if="fatturaCongelata" class="w-4 h-4" />
                                                        <Trash2 v-else class="w-4 h-4" />
                                                    </Button>
                                                </span>
                                            </TooltipTrigger>
                                            <!-- Il motivo esatto arriva da motivoBloccoModifica() — sono
                                                 quattro condizioni diverse (pagata o parziale, stornata,
                                                 pregressa, sforo da ratificare) e «un fatto contabile
                                                 ormai chiuso» ne descriveva solo una, dicendo il falso
                                                 sulle altre tre. Segnalato da Vincenzo il 03/09/2026. -->
                                            <TooltipContent v-if="fatturaCongelata" class="text-xs max-w-72">
                                                {{ props.motivoBloccoModifica }} Per correggere un allegato sbagliato puoi caricarne uno nuovo accanto a questo.
                                            </TooltipContent>
                                            <TooltipContent v-else class="text-xs">
                                                Elimina documento
                                            </TooltipContent>
                                        </Tooltip>
                                    </TooltipProvider>
                                </div>
                            </div>
                        </div>
                        <div v-else class="text-center py-8">
                            <FileText class="w-8 h-8 text-slate-200 mx-auto mb-2" />
                            <p class="text-sm text-slate-500">Nessun documento allegato.</p>
                        </div>
                    </CardContent>
                </Card>

            </div>
                </section>
            </div>
        </div>

        <ConfirmDialog
            :model-value="eliminazioneDocumento.confermaAperta.value"
            title="Eliminare questo documento?"
            description="Il file viene rimosso dal disco e la riga sparisce dagli allegati: l'operazione non è reversibile."
            variant="destructive"
            :loading="eliminazioneDocumento.inCorso.value"
            @update:model-value="eliminazioneDocumento.suCambioApertura"
            @confirm="eliminaDocumento"
        />
    </GestionaleLayout>
</template>

<style scoped>
.custom-scrollbar::-webkit-scrollbar { width: 4px; }
.custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
.custom-scrollbar::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
/* ⚠️ La quarta regola: senza questa la barra resta chiara su fondo scuro. Il blocco era stato
   copiato da Dashboard.vue e ActionInbox.vue prendendone tre su quattro. */
.dark .custom-scrollbar::-webkit-scrollbar-thumb { background: #334155; }
</style>
