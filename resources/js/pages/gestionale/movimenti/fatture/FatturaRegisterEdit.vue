<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { ref, computed, watch, nextTick } from 'vue';
import { useForm, Head, router, Link } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import PulsanteGuida from '@/components/PulsanteGuida.vue';
import FatturaRegistrazioneGuide from '@/components/guides/FatturaRegistrazioneGuide.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { FileText, Plus, Trash2, AlertTriangle, User, ShieldAlert, Save, AlertOctagon, TriangleAlert, TrendingDown, Zap, ArrowRightLeft, Briefcase, History, ChevronDown, CheckCircle, Lock, Info, CalendarRange } from 'lucide-vue-next';
import { descriviTratti } from '@/lib/gestionale/pianiRate/competenzaCapitolo';
import { fraseCausaleTroppoLunga } from '@/lib/causaleRiga';
import FormErrorSummary from '@/components/FormErrorSummary.vue';
import RifiutoEsercizioDaAprire from '@/components/gestionale/esercizi/RifiutoEsercizioDaAprire.vue';
import { fraseDaAprire } from '@/lib/gestionale/esercizi/esercizioDaAprire';
import { usePuliziaErrori } from '@/composables/usePuliziaErrori';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { useFattureSimili } from '@/composables/useFattureSimili';
import { watchDebounced } from '@vueuse/core';
import MoneyInput from '@/components/MoneyInput.vue';
import { centsToEuro } from '@/lib/gestionale/money';
import CompetenzaFattura from '@/components/gestionale/movimenti/fatture/CompetenzaFattura.vue';
import EsercizioDellaFattura from '@/components/gestionale/movimenti/fatture/EsercizioDellaFattura.vue';
import { descriviMargine, lordoRigaCents, residuoNellEsercizio, sforaBudget } from '@/lib/gestionale/fatture/budget';
import { euroToCents } from '@/lib/gestionale/fatture/money';
import { aliquotaScritta } from '@/lib/gestionale/fatture/aliquotaIva';
import { ibanDopoIlCambio } from '@/lib/gestionale/fatture/ibanDelFornitore';
import { gestioneProposta } from '@/lib/gestionale/fatture/gestioneProposta';
import { dataCheDecide, esercizioDellaData } from '@/lib/gestionale/fatture/esercizioDellaFattura';
import { calcolaTotali, risolviRegimeRitenuta, REGIMI_RITENUTA_PREVIEW } from '@/lib/gestionale/fatture/totali';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import type { Breadcrumb } from '@/components/PageHeaderGuide.vue';
import type { DeliberaDelMenu } from '@/types/assemblee';
import { piuGiorni } from '@/lib/giorno';
import { lavoriUrgentiDelleVoci } from '@/lib/gestionale/pianiRate/urgenza';

// ---------------------------------------------------------------------------
// Interfaces & Props
// ---------------------------------------------------------------------------
const { euro } = useCurrencyFormatter();
const { generateRoute, hasPermission } = usePermission();

// La scheda di modifica del fornitore chiede «Modifica anagrafiche» (`FornitorePolicy::update`, Coda 402): senza, il
// modulo non offre il collegamento che risponderebbe 403.
const puoModificareFornitori = computed(() => hasPermission([Permission.EDIT_ANAGRAFICHE]));

const moneyOptions = ref({
    prefix: '€ ',
    suffix: '',
    thousands: '.',
    decimal: ',',
    precision: 2,
    allowBlank: false,
    masked: false
});

interface Fornitore {
    id: number;
    ragione_sociale: string;
    // ⚠️ Vedi FatturaRegisterNew: la colonna è `partita_iva`, non `piva`.
    partita_iva?: string;
    codice_fiscale?: string;
    soggetto_ritenuta: boolean;
    perc_ritenuta?: number;
    perc_imponibile_ritenuta?: number;
    giorni_scadenza?: number;
    iban_principale?: string;
    modalita_pagamento_default?: string;
    codice_tributo?: string;
    regime_forfetario?: boolean;
    ultima_aliquota_iva?: number | null;
    tipo_ritenuta?: string | null;
    natura_percipiente?: string | null;
}

const MOTIVI_ESCLUSIONE_RITENUTA = [
    { value: 'bonifico_parlante', label: "Bonifico parlante (ritenuta 11% già operata dalla banca)" },
    { value: 'forfetario', label: 'Fornitore in regime forfetario' },
    { value: 'fuori_campo', label: 'Fuori dal campo di applicazione della ritenuta' },
    { value: 'posa_accessoria', label: 'Posa in opera accessoria alla fornitura' },
    { value: 'override_manuale', label: 'Altro motivo (specificare)' },
];

interface Condominio {
    id: number;
    nome: string;
}

interface Esercizio {
    id: number;
    nome: string;
    stato: string;
    data_inizio?: string;
    data_fine?: string;
}

interface Gestione {
    id: number;
    nome: string;
    tipo: string;
    esercizio_ids?: number[];
    data_inizio?: string | null;
    data_fine?: string | null;
}

interface Conto {
    id: number
    nome: string
    /** Una voce senza `tipo` vale «spesa»: il capitolo di una fattura è sempre una voce di spesa. */
    tipo?: 'spesa' | 'entrata'
    parent_nome?: string | null
    residuo_budget?: number
    /** Decisione 1122: il residuo nell'in corso e nel terminato, per esercizio. */
    residuo_per_esercizio?: Record<string, number>
    is_capiente?: boolean
    ultimi_movimenti?: {
        data: string
        fornitore: string
        documento: string
        importo: number
        is_pregresso?: boolean
    }[]
    /** La competenza già dichiarata sulla voce in un piano rate della gestione (decisione 20), se c'è. */
    competenza_piano?: { piano_rate_id: number; piano: string; tratti: { dal: string; al: string }[]; urgenza?: boolean } | null
    /** Coda 687: la gestione del piano dei conti della voce; il menu delle righe offre quelle della gestione scelta. */
    gestione_id?: number | null
    /** La voce divide fra «Proprietario» e «Usufruttuario», o chiede l'«Inquilino» (`RuoloDellaVoce::divise`). */
    divisa_fra_ruoli?: boolean;
}

interface Banca {
    id: number;
    nome: string;
    saldo_attuale?: number;
}

interface Immobile {
    id: number;
    label: string;
}

const props = defineProps<{
    condominio: Condominio;
    condomini: Condominio[];
    esercizio: Esercizio;
    esercizi: Esercizio[];
    gestioni: Gestione[];
    fornitori: Fornitore[];
    conti: Conto[];
    banche: Banca[];
    immobili: Immobile[];
    debiti_patrimoniali: any[];
    fatture_pregresse_registrate: any[];
    fondi_riserva: any[];
    capienza_rata_zero: number;
    incassato_rata_zero: number;
    fattura: any; // La fattura da modificare
    // ⚠️ Coda 123, 05/09/2026: la fattura ORIGINALE da cui questa NC nasce, quando è nata
    // da uno storno — null se non è una NC da storno, o se l'originale non è raggiungibile
    // (nota nata prima che lo storno scrivesse `stornata_da_id`). È la fonte del
    // congelamento, non `fattura` stessa: la NC è mutabile, l'originale no. Vedi il
    // commento gemello in FatturaPassivaController::edit().
    nota_storno_originale: { importo_imponibile: number; importo_ritenuta: number; ritenuta_details: Record<string, unknown> | null } | null;
    /** 1.12.0-beta.13 (§1.4): la delibera della competenza, se la fattura ne ha una, nella forma di «Scegli la delibera». */
    delibera_competenza?: DeliberaDelMenu | null;
    /** Decisione 1097: se la modifica può cambiare l'esercizio della fattura e, se no, perché (pagamenti o un piano rate). */
    spostamento?: { possibile: boolean; motivo: string | null };
}>();
// La competenza che la voce ha già in un piano rate (decisione 20): sull'ordinario il riparto segue quella, non la
// competenza dichiarata su questa fattura (decisione 19). Si dice sotto la voce, dove si sceglie.
const competenzaPianoDi = (contoId: number | null | undefined) => {
    if (!contoId) return null;
    const c = props.conti.find((x) => x.id === contoId);
    return c?.competenza_piano ?? null;
};


// ---------------------------------------------------------------------------
// Form
// ---------------------------------------------------------------------------
const showSuccessModal = ref(false);
const showModificaVietataModal = ref(false);
const showPresaAttoSforoModal = ref(false);
// Coda 165 (1.11.0-beta.36): la nota collegata a una fattura in un piano. Il rifiuto della scala si legge e si corregge
// senza lasciare la pagina (la finestra della modifica vietata porta al dettaglio e faceva perdere le modifiche); l'avviso
// di un piano che ha incassato si conferma con un secondo invio — il server lo calcola a righe scritte (R5 della Fase 1-bis).
const rifiutoNotaCollegata = ref<string | null>(null);
const avvisoNotaDaConfermare = ref<string | null>(null);
const confermaAvvisoNota = ref(false);
const modificaVietataMsg = ref('');

// 1.12.0-beta.13 (§1.4): la delibera della competenza, scelta nel pannello; nel modulo ne va l'id.
const deliberaCompetenza = ref<DeliberaDelMenu | null>(props.delibera_competenza ?? null);

const form = useForm({
    _method: 'PUT',
    fornitore_id:       props.fattura.fornitore_id,
    esercizio_id:       props.fattura.esercizio_id,
    gestione_id:        props.fattura.gestione_id,
    tipo_documento:     props.fattura.tipo_documento,
    is_pregresso:       Boolean(props.fattura.is_pregresso),
    saldo_patrimoniale_id: null as number | null,
    imponibile_pregresso:       0,
    aliquota_iva_pregressa:     22,
    numero_documento:   props.fattura.numero_documento || '',
    data_documento:     props.fattura.data_documento ? props.fattura.data_documento.substring(0, 10) : '',
    data_scadenza:      props.fattura.data_scadenza ? props.fattura.data_scadenza.substring(0, 10) : '',
    conto_corrente_id:  props.fattura.conto_corrente_id,
    modalita_pagamento: props.fattura.modalita_pagamento,
    iban_fornitore:     props.fattura.iban_fornitore || '',
    // La competenza (B2, S6) arriva dalle colonne, come 'Y-m-d' (cast del Model), non più da `dati_extra`.
    competenza_dal:     props.fattura.competenza_dal || '',
    competenza_al:      props.fattura.competenza_al || '',
    // 1.12.0-beta.13 (§1.4): la delibera di «Spesa deliberata il …»; vuota, il server toglie il collegamento di prima.
    delibera_competenza_id: (props.delibera_competenza?.id ?? null) as number | null,
    // FIX (revisione avversariale): un booleano esplicito qui, sempre, faceva
    // scattare required_if:applica_ritenuta,false in UpdateFatturaRequest per
    // OGNI fattura di un fornitore non soggetto a ritenuta (il caso comune) —
    // il salvataggio veniva rifiutato con un errore che non aveva nulla a che
    // fare con la ritenuta. Il booleano esplicito ha senso solo quando la
    // ritenuta è davvero rilevante per questo fornitore (riflette lo stato
    // reale della fattura); altrimenti null, come in creazione — stesso
    // percorso null → stringa vuota → null già validato lì.
    applica_ritenuta: (props.fattura.fornitore?.soggetto_ritenuta && !props.fattura.fornitore?.regime_forfetario)
        ? (Number(props.fattura.importo_ritenuta) || 0) !== 0
        : null,
    dati_extra: {
        fiscal: {
            cig: '', cup: '',
            ...(props.fattura.dati_extra?.fiscal || {}),
            motivo_esclusione_ritenuta: props.fattura.dati_extra?.fiscal?.motivo_esclusione_ritenuta || '',
            motivo_esclusione_ritenuta_note: props.fattura.dati_extra?.fiscal?.motivo_esclusione_ritenuta_note || '',
            conferma_codice_tributo_mancante: props.fattura.dati_extra?.fiscal?.conferma_codice_tributo_mancante || false,
        },
        override_budget: null as any,
        log_legale_sopravvenienza: null as any
    },
    stato_approvazione: props.fattura.stato_approvazione,
    righe: props.fattura.righe ? props.fattura.righe.map((r: any) => ({
        descrizione: r.descrizione || '',
        // La riga di un'unità ha la voce comune vuota e la voce scelta in `conto_addebito_id`: il modulo la mostra dove l'amministratore l'ha scelta.
        conto_id: r.conto_id ?? (r.immobile_id ? (r.conto_addebito_id ?? null) : null),
        immobile_id: r.immobile_id,
        // Valore assoluto **solo sulla nota di credito**, e la distinzione è la
        // correzione della beta.18 (Fase 1-bis, rilievo 2). Su una NC il database tiene
        // le righe già negative (`FatturaPassivaService:696`) mentre `aggiornaFattura()`
        // vuole in ingresso la cifra digitata e il segno lo mette lui: rimandandogli il
        // negativo che ha scritto, `-1000 × 100 × (-1)` torna positivo e la nota di
        // credito diventa un costo.
        //
        // ⚠️ Su una fattura **ordinaria** la premessa che stava scritta qui — «il segno
        // appartiene al tipo di documento» — non è più vera: dalla beta.18 una riga può
        // essere legittimamente negativa (lo storno «Oneri di sistema» di una bolletta) e
        // lì il segno appartiene alla RIGA. Con l'`abs()` incondizionato, riaprire quella
        // bolletta per correggere una data e risalvarla la gonfiava **in silenzio** da
        // € 109,80 a € 134,20, caricando il capitolo di € 24,40 che nessuno ha speso:
        // la casella mostrava € 10,00 prima e dopo, e la scrittura ricostruita quadrava.
        //
        // Stessa forma già scelta lato server in `ImportaFatturaXmlController:164`.
        // ⚠️ **Si moltiplica per il segno del documento, non si prende il valore assoluto.**
        // La correzione precedente aveva reso l'`abs()` condizionale al tipo documento, e
        // bastava finché tutte le righe di una nota di credito erano negative. Non lo sono:
        // la nota che storna una fattura con una riga NEGATIVA porta quella riga POSITIVA
        // (−1 × −1,80 = +1,80). L'`abs()` la lasciava positiva, il server rimoltiplicava per
        // −1, e riaprire la nota per cambiare una data la gonfiava da −€ 100,15 a −€ 104,54:
        // € 4,39 di credito verso il fornitore che nessuno ha chiesto e che nessuno chiude.
        // Moltiplicare per il segno è l'inverso esatto di ciò che fa il servizio, sempre.
        // Trovato dalla Fase 1-bis della beta.19 (lenti «segno» e «persistenza»).
        importo_imponibile: centsToEuro(r.importo_imponibile) * (props.fattura.tipo_documento === 'nota_credito' ? -1 : 1),
        aliquota_iva: r.aliquota_iva,
        // Coda 687 (decisione 507): il segno «Fuori preventivo» come è salvato. Fino alla 1.12.0-beta.11 si ricaricava spento, e il salvataggio lo
        // toglieva: la fattura non si metteva più a rate da nessuna delle due schede (prova B1). La riga resta sulla sua voce tecnica, che non si cambia.
        is_sopravvenienza: Boolean(r.is_sopravvenienza),
        concorre_base_ritenuta: r.concorre_base_ritenuta ?? true,
        // La natura della riga per la ritenuta (cassa professionale, rimborso, …): il servizio ricrea le righe con quella che riceve, e senza questa
        // chiave ogni salvataggio la azzerava.
        natura_riga_ritenuta: r.natura_riga_ritenuta ?? null,
    })) : [{
        descrizione: '',
        conto_id: null as number | null,
        immobile_id: null as number | null,
        importo_imponibile: 0,
        aliquota_iva: 22,
        is_sopravvenienza: false,
        concorre_base_ritenuta: true,
        natura_riga_ritenuta: null as string | null,
    }],
    coperture: [] as any[],
    // ⚠️ Niente più 'file' qui (Coda 102, 1.11.0-beta.12): l'allegato si carica dal
    // Dettaglio, che non passa dalla riscrittura delle scritture contabili.
});
watch(deliberaCompetenza, (d) => { form.delibera_competenza_id = d?.id ?? null; });
// Coda 688: riaperta, la fattura sulla voce di un piano d'urgenza mostra il giorno come «Lavori ordinati il …», con le parole del piano. Qui non si propone:
// la competenza è quella che la fattura ha.
const urgenzaDelleVoci = computed(() => lavoriUrgentiDelleVoci((form.righe as { conto_id?: number | null }[]).map((r) => competenzaPianoDi(r.conto_id ?? null))));

// Since fornitore is read-only and not passed in props.fornitori
const selectedFornitore = computed(() => props.fattura.fornitore);

/** Il forfetario esclude la ritenuta per legge, a prescindere da soggetto_ritenuta. */
const fornitoreRitenutaAttiva = computed(() =>
    !!selectedFornitore.value?.soggetto_ritenuta && !selectedFornitore.value?.regime_forfetario
);

/**
 * L'aliquota da MOSTRARE (badge fornitore, checkbox "Applica ritenuta d'acconto") — non
 * quella da usare nel calcolo, che resta `risolviRegimeRitenuta`. Stesso gemello della
 * versione in FatturaRegisterNew.vue, aggiunto il 05/09/2026 su segnalazione diretta di
 * Vincenzo: il badge «Ritenuta» diceva che il fornitore ne era soggetto, ma non A QUALE
 * percentuale. Qui il fornitore è già un valore fisso (`selectedFornitore`, sola lettura in
 * modifica), quindi la funzione lo prende direttamente senza bisogno di destrutturare uno
 * slot del v-select.
 */
const aliquotaRitenutaVisualizzata = (f: { tipo_ritenuta?: string | null; perc_ritenuta?: number } | null | undefined): number => {
    if (!f) return 0;
    if (f.tipo_ritenuta && REGIMI_RITENUTA_PREVIEW[f.tipo_ritenuta]) {
        return REGIMI_RITENUTA_PREVIEW[f.tipo_ritenuta].aliquota;
    }
    const legacy = Number(f.perc_ritenuta);
    return Number.isFinite(legacy) ? legacy : 0;
};

const applicaRitenutaEffective = computed<boolean>({
    get: () => form.applica_ritenuta ?? (form.tipo_documento !== 'nota_credito'),
    set: (val: boolean) => { form.applica_ritenuta = val; },
});

/**
 * Design §2.4 M2: senza natura del percipiente (né un codice tributo legacy
 * come override) il codice tributo 1019/1020 è indeterminabile. v1.10: warning
 * bloccante con conferma esplicita — v1.11: blocco duro (design doc).
 */
const codiceTributoIndeterminabile = computed(() =>
    fornitoreRitenutaAttiva.value
    && applicaRitenutaEffective.value
    // Solo l'appalto ha il codice che dipende dalla natura (1019 o 1020): per il lavoro autonomo è 1040 comunque, come dice il server.
    && selectedFornitore.value?.tipo_ritenuta === 'appalto_4'
    && !selectedFornitore.value?.natura_percipiente
    && !selectedFornitore.value?.codice_tributo
);

/** ultima_aliquota_iva vive solo nella collection props.fornitori, non su fattura.fornitore. */
const fornitoreConStorico = computed(() => props.fornitori.find(f => f.id === form.fornitore_id));

// ---------------------------------------------------------------------------
// Computed
// ---------------------------------------------------------------------------

/**
 * Anteprima dei totali, in centesimi interi. Stesso modulo condiviso della pagina di
 * registrazione: qui il rischio è anche più concreto, perché la fattura mostrata è già a
 * database e l'amministratore confronta a occhio il netto del form con quello dell'elenco.
 */
/**
 * ⚠️ **Coda 122, 04/09/2026.** Stessa correzione di `FatturaRegisterNew.vue`: le due pagine
 * duplicano questo calcolo (non un componente condiviso), e il difetto segnalato dal forum
 * vale in modifica esattamente come in registrazione — è lo stesso pannello di simulazione.
 */
const isNotaCredito = computed(() => form.tipo_documento === 'nota_credito');
/** La riga di una sola unità su una voce divisa fra più ruoli. */
const voceDivisaSullUnita = (riga: { conto_id: number | null; immobile_id: number | null }): boolean =>
    riga.immobile_id !== null && !!props.conti.find((c) => c.id === riga.conto_id)?.divisa_fra_ruoli;

/** Coda 123, 04/09/2026: una NC nata da uno storno porta una ritenuta CONGELATA sull'importo
 *  reale dell'originale — vedi il commento gemello in FatturaPassivaService::aggiornaFattura(). */
const eNotaDaStorno = computed(() => !!props.fattura?.dati_extra?.nota_storno);

/** La fonte del congelamento: l'originale immutabile quando è raggiungibile, altrimenti la
 *  NC stessa (ripiego — peggiore, ma meglio del ricalcolo dal vivo). **Non `props.fattura`
 *  direttamente**: trovato il 05/09/2026 verificando a video la correzione stessa. La NC è
 *  mutabile — un salvataggio con l'imponibile sbagliato (il "caso anomalo" che il
 *  congelamento non copre) le scrive sopra un imponibile e una ritenuta diversi da quelli
 *  congelati. Se il termine di paragone del frontend restasse `props.fattura`, si
 *  guasterebbe insieme alla NC: rimesso l'imponibile giusto, l'anteprima continuerebbe a
 *  confrontarsi con la versione corrotta e mostrerebbe zero, mentre il backend — che legge
 *  l'originale — salverebbe già il valore congelato corretto. Stesso identico pattern di
 *  `FatturaPassivaService::aggiornaFattura()`. */
const fonteCongelamento = computed(() => props.nota_storno_originale ?? props.fattura);

/** Il totale imponibile delle righe salvate, l'unico termine di paragone che decide se il
 *  congelamento si applica — sia qui che lato server (stesso confronto in
 *  FatturaPassivaService::aggiornaFattura(), sulla fattura originale dal 05/09/2026). */
const imponibileOriginaleCongelamento = computed(() => Math.abs(fonteCongelamento.value?.importo_imponibile ?? 0));

/** Vero quando questa modifica salverà la ritenuta CONGELATA, non un ricalcolo dal vivo.
 *  Esposto (non solo interno a `totali`) perché il template lo usa per disabilitare i due
 *  controlli che altrimenti sembrerebbero funzionanti senza esserlo — vedi Coda 123,
 *  revisione avversariale del 05/09/2026: il toggle "applica ritenuta" e la casella "concorre
 *  alla base" restavano cliccabili su una NC congelata, ignorati in silenzio dal salvataggio. */
const congelamentoRitenutaAttivo = computed(() =>
    eNotaDaStorno.value && calcolaTotali({
        is_pregresso:           form.is_pregresso,
        imponibile_pregresso:   form.imponibile_pregresso,
        aliquota_iva_pregressa: form.aliquota_iva_pregressa,
        righe:                  form.righe,
        ritenuta:               null,
    }).imponibile_cents === imponibileOriginaleCongelamento.value
);

/**
 * L'imposta che il documento ha dichiarato di sé quando è stato importato.
 *
 * ⚠️ **La modifica non riceve il file, ma il server la ricorda lo stesso — e l'anteprima deve
 * ricordarla con lui.** Alla registrazione i `DatiRiepilogo` finiscono in
 * `dati_extra.fiscal.riepiloghi_dichiarati`, e `FatturaPassivaService::aggiornaFattura()` li
 * rilegge da lì per distribuire di nuovo l'imposta. Senza questi due campi `calcolaTotali()`
 * qui ricadeva sul calcolo per riga: la pagina di modifica di una fattura importata mostrava
 * € 100,14 mentre la fattura salvata, l'elenco e il dettaglio dicevano € 100,15 — e il
 * salvataggio riscriveva 100,15, dando ragione a tutti tranne che alla schermata da cui si
 * era salvato.
 *
 * È lo stesso principio già enunciato per la Coda 123 poco più sotto: **l'anteprima risponde
 * «quanto verrà salvato», non «quanto direbbe la formula».**
 *
 * Le righe salvate non portano la natura IVA (non esiste una colonna che la conservi: il
 * servizio la legge dal payload), quindi qui un gruppo distinto solo dalla natura non si
 * riaggancia e ricade sul calcolo per riga — esattamente come fa il server sullo stesso
 * salvataggio. È una degradazione simmetrica, non uno scostamento fra le due anteprime.
 */
const riepiloghiDichiarati = computed(
    () => (props.fattura.dati_extra as any)?.fiscal?.riepiloghi_dichiarati ?? undefined,
);
const impostaPregressaDichiarata = computed(
    () => (props.fattura.dati_extra as any)?.fiscal?.imposta_pregressa_dichiarata ?? undefined,
);

/**
 * Il totale che il DOCUMENTO dichiara di sé. `null` per una fattura senza origine XML: non c'è
 * niente con cui contraddirsi.
 */
const totaleDichiaratoDalDocumentoCents = computed<number | null>(() => {
    const gruppi = riepiloghiDichiarati.value;
    if (!Array.isArray(gruppi) || gruppi.length === 0) return null;

    return Math.abs(Math.round(gruppi.reduce(
        (s: number, g: any) => s + Number(g.imponibile ?? 0) + Number(g.imposta ?? 0), 0,
    ) * 100));
});

/** La magnitudine di ciò che si sta per salvare. */
const totaleRegistratoCents = computed<number>(() => Math.abs(totali.value.totale_documento_cents));

/**
 * ⚠️ **Su una fattura ricevuta il totale non è nostro**, e la modifica è il posto dove se ne
 * perde di più il controllo: si riapre per una data e si finisce per toccare una riga. Il debito
 * verso il fornitore è quello che il documento chiede, tutto intero. Si segnala e non si blocca —
 * l'amministratore è l'autorità sul proprio documento — ma deve vedere tutti e due i numeri.
 */
const scartoDalDocumentoCents = computed<number>(() => {
    const dichiarato = totaleDichiaratoDalDocumentoCents.value;
    if (dichiarato === null) return 0;

    return totaleRegistratoCents.value - dichiarato;
});

const scartoAssolutoCents = computed<number>(() => Math.abs(scartoDalDocumentoCents.value));

const totali = computed(() => {
    const base = calcolaTotali({
        is_pregresso:           form.is_pregresso,
        imponibile_pregresso:   form.imponibile_pregresso,
        aliquota_iva_pregressa: form.aliquota_iva_pregressa,
        imposta_pregressa:      impostaPregressaDichiarata.value,
        riepiloghi:             riepiloghiDichiarati.value,
        righe:                  form.righe,
        ritenuta:               risolviRegimeRitenuta(selectedFornitore.value, applicaRitenutaEffective.value),
    });

    // ⚠️ **Coda 123, 04/09/2026.** Ricalcolare la ritenuta qui sulle percentuali
    // dell'anagrafica ATTUALE del fornitore mostrerebbe un'anteprima diversa da quella che
    // il salvataggio produce davvero (il backend congela l'importo, non ricalcola) — stesso
    // difetto già chiuso per la posizione ritenuta (Coda 116): l'anteprima deve rispondere
    // «quanto verrà salvato», non «quanto direbbe la regola di oggi». Vale solo se
    // l'imponibile non è cambiato: se le righe sono state alterate, il congelamento non si
    // applica nemmeno lato server, e la preview torna al ricalcolo dal vivo per coerenza.
    if (congelamentoRitenutaAttivo.value) {
        const ritenutaCongelata = Math.abs(fonteCongelamento.value?.importo_ritenuta ?? 0);
        return {
            ...base,
            ritenuta_cents: ritenutaCongelata,
            netto_cents: base.totale_documento_cents - ritenutaCongelata,
        };
    }

    return base;
});

// Storico capitoli espanso
const expandedHistory = ref<Record<number, boolean>>({});
const toggleHistory = (contoId: number) => {
    expandedHistory.value[contoId] = !expandedHistory.value[contoId];
};

// Calcoli Budget in centesimi
const budgetImpacts = computed(() => {
    // Le fatture pregresse non impattano il budget corrente
    if (form.is_pregresso) return [];

    const grouped = new Map<number, {
        id: number; nome: string;
        speso_cents: number; residuo_cents: number;
        ultimi_movimenti: any[]
    }>();

    form.righe.forEach((r: any, idx: number) => {
        // Coda 687: una riga «Fuori preventivo» non consuma il budget di una voce: sta sulla sua voce tecnica, che vale € 0,00 per costruzione.
        if (!r.conto_id || r.is_sopravvenienza) return;
        // La riga di un'unità non sta sul capitolo che porta (il servizio la registra sull'unità): non consuma il suo budget, come nel modulo nuovo.
        if (r.immobile_id) return;
        const c = props.conti.find(c => c.id === r.conto_id);
        if (!c) return;

        const residuoCents = residuoNellEsercizio(c, form.esercizio_id);
        const spesaCents   = lordoRigaRegistratoCents(idx, r);
        const cur = grouped.get(r.conto_id) || {
            id:               c.id,
            nome:             c.nome,
            speso_cents:      0,
            residuo_cents:    residuoCents,
            ultimi_movimenti: c.ultimi_movimenti || []
        };
        // ⚠️ Coda 122: una nota di credito libera budget, non lo consuma.
        cur.speso_cents += isNotaCredito.value ? -spesaCents : spesaCents;
        grouped.set(r.conto_id, cur);
    });

    return Array.from(grouped.values()).map(i => ({
        ...i,
        // ⚠️ Coda 122, seconda metà (05/09/2026): una nota di credito non può sforare un
        // capitolo che sta liberando, nemmeno se il capitolo era già in rosso di suo. La
        // guardia serve QUI e non solo sul badge di riga, perché è `isOk` ad alimentare
        // `transactionStatus` e la modale di presa d'atto. Spiegazione estesa nel gemello
        // di `FatturaRegisterNew.vue`.
        // La regola è una sola, in `sforaBudget` (nota di credito mai; a zero mai; poi lordo contro residuo).
        isOk:        !sforaBudget(i.speso_cents, i.residuo_cents, isNotaCredito.value),
        delta_cents: i.residuo_cents - i.speso_cents
    }));
});

/**
 * Sforo della SINGOLA riga, per il badge sotto il campo importo.
 *
 * Attenzione: `budgetImpacts` aggrega invece per capitolo, quindi due righe sullo stesso
 * conto possono sforare insieme senza che nessuna delle due sfori da sola. Il badge di riga
 * e il pannello laterale rispondono deliberatamente a domande diverse.
 */
/**
 * Il lordo di una riga: il suo imponibile più **la sua** IVA, presa dai totali.
 *
 * ⚠️ **Non si ricalcola da imponibile e aliquota, e dalla beta.19 non si può.** Quando il
 * documento dichiara la propria imposta nei `DatiRiepilogo`, l'imposta del gruppo si
 * distribuisce fra le righe e un centesimo di compensazione finisce sulla riga col resto
 * maggiore: `round(imponibile x aliquota / 100)` non lo vede. Misurato a schermo sul file 06
 * dei collaudi — la riga «materia gas naturale» mostrava un totale di EUR 8,45 mentre la
 * fattura registrata la porta a EUR 8,46.
 *
 * Serve a tre cose che devono dire lo stesso numero: il totale mostrato sulla riga, la spesa
 * addebitata al capitolo nel pannello budget, e la soglia di sforo. Il ripiego su
 * `lordoRigaCents` copre la riga appena aggiunta, prima che i totali si siano ricalcolati.
 */
const lordoRigaRegistratoCents = (idx: number, riga: { importo_imponibile: unknown; aliquota_iva: unknown }): number => {
    const iva = totali.value.iva_righe_cents[idx];

    return iva === undefined
        ? lordoRigaCents(riga.importo_imponibile, riga.aliquota_iva)
        : euroToCents(riga.importo_imponibile) + iva;
};

const rigaInSforo = (idx: number, riga: { conto_id: number | null; immobile_id?: number | null; importo_imponibile: unknown; aliquota_iva: unknown; is_sopravvenienza?: boolean }): boolean => {
    // ⚠️ Coda 122: una nota di credito non può mai sforare un budget che sta liberando.
    if (isNotaCredito.value) return false;
    // Coda 687: la riga «Fuori preventivo» è fuori dal budget per definizione.
    if (riga.is_sopravvenienza) return false;

    if (!riga.conto_id) return false;
    // La riga di un'unità non va sul capitolo (vedi `budgetImpacts`), quindi non lo sfora.
    if (riga.immobile_id) return false;
    const c = props.conti.find(c => c.id === riga.conto_id);
    if (!c || c.residuo_budget === undefined) return false;

    return sforaBudget(lordoRigaRegistratoCents(idx, riga), residuoNellEsercizio(c, form.esercizio_id), isNotaCredito.value);
};

const bancheNormalizzate = computed(() =>
    props.banche.map(b => ({ ...b, saldo_attuale_cents: b.saldo_attuale || 0 }))
);

const bankForecast = computed(() => {
    if (!form.conto_corrente_id) return null;
    const b = bancheNormalizzate.value.find(b => b.id === form.conto_corrente_id);
    if (!b) return null;

    const attualeCents = b.saldo_attuale_cents;
    // ⚠️ Coda 122: una nota di credito si compensa, non si incassa — nessuna uscita propria
    // da prevedere. Il saldo giusto è quello invariato.
    const spesaCents = isNotaCredito.value ? 0 : totali.value.netto_cents;
    const postCents  = attualeCents - spesaCents;

    return { attuale_cents: attualeCents, uscita_cents: spesaCents, post_cents: postCents, isRed: postCents < 0 };
});

const transactionStatus = computed(() => {
    if (!form.is_pregresso && budgetImpacts.value.some(i => !i.isOk)) return 'CRITICAL_BUDGET';
    if (!form.is_pregresso && bankForecast.value?.isRed) return 'WARNING_CASH';
    return 'SAFE';
});

// L'avviso dei trenta giorni (art. 1130 n. 7 c.c.) non sta sulla fattura: il termine conta dal movimento di denaro, e resta sui pagamenti.

// ── Duplicati (decisione D4, 1.11.0-beta.13) ────────────────────────────────
// ⚠️ Fornitore e numero documento sono READ-ONLY in Modifica (vedi il blocco «Fornitore»
// più sotto e il template di FatturaShow.vue): il livello FORTE, ancorato proprio a quei
// due campi, non può mai trovare qui niente di diverso dalla fattura stessa — che
// `escludiFatturaId` esclude comunque. Il livello che conta in questa schermata è lo
// STANDARD: data e importi restano modificabili, ed è raggiungibile davvero — misurato in
// Fase 0.2, `aggiornaFattura()` riscrive `data_documento` e le righe senza controllo.
const { simili: fattureSimili, cercaSimili: cercaFattureSimili, reset: resetFattureSimili } = useFattureSimili();

const formatDataBreve = (iso: string) => iso ? new Date(iso).toLocaleDateString('it-IT') : '';

watchDebounced(
    [
        () => form.data_documento,
        () => totali.value.totale_documento_cents,
        // ⚠️ **Da qui non scatta più — lasciata per onestà storica, non per necessità.**
        // Aggiunta nella beta.13 perché il toggle Fattura <-> Nota di Credito era vivo e un
        // click non riesaminava il banner. Il 05/09/2026 (revisione avversariale della
        // beta.17) quel toggle è stato reso non interattivo, perché pilotava tutta la
        // simulazione di budget/cassa (Coda 122) su un `tipo_documento` che il server ignora
        // comunque in modifica: `form.tipo_documento` non cambia più durante una sessione di
        // modifica, quindi questa fonte non si attiva mai. Non è codice morto pericoloso — il
        // debounce continua a rispondere alle altre due fonti — ma se un giorno
        // `tipo_documento` tornasse modificabile qui, questa riga è la ragione per cui il
        // banner duplicati lo saprebbe già.
        () => form.tipo_documento,
    ],
    () => {
        if (!form.fornitore_id) {
            resetFattureSimili();
            return;
        }

        cercaFattureSimili({
            condominioId: props.condominio.id,
            esercizioId: form.esercizio_id,
            fornitoreId: form.fornitore_id,
            numeroDocumento: form.numero_documento,
            totaleDocumentoCents: totali.value.totale_documento_cents,
            dataDocumento: form.data_documento,
            tipoDocumento: form.tipo_documento,
            escludiFatturaId: props.fattura.id,
        });
    },
    { debounce: 400, immediate: true }
);

const sforoBudgetTotaleCents = computed(() =>
    budgetImpacts.value.filter(i => !i.isOk).reduce((acc, i) => acc + (i.speso_cents - i.residuo_cents), 0)
);

/** La gestione scelta è straordinaria: il pannello della competenza lo dice, senza promettere che decida. */
const gestioneSceltaStraordinaria = computed(() => props.gestioni.find(g => g.id === form.gestione_id)?.tipo === 'straordinaria');

const gestioniFiltrate = computed(() => {
    if (!form.esercizio_id) return [];
    return props.gestioni.filter(g => {
        if (g.esercizio_ids && g.esercizio_ids.length > 0) {
            return g.esercizio_ids.includes(form.esercizio_id as number);
        }
        return true;
    });
});

// ---------------------------------------------------------------------------
// Watchers
// ---------------------------------------------------------------------------

/**
 * L'IBAN dell'anagrafica del fornitore di adesso: cambiandolo con uno che non ne ha, il campo si svuota solo se conteneva quello (Coda 1308). L'IBAN
 * salvato sulla fattura può venire dal file XML o da chi l'ha scritto: se non è quello dell'anagrafica resta.
 */
let ibanDallAnagrafica = props.fornitori.find(f => f.id === form.fornitore_id)?.iban_principale ?? '';

/**
 * Watch unificato su [fornitore_id, data_documento].
 *
 * NB: in modifica `is_pregresso` NON si ricalcola mai — viene dalla fattura ed
 * è immutabile (le pregresse non sono modificabili, e UpdateFatturaRequest
 * ignora comunque il campo). Il vecchio ricalcolo dalla data poteva accenderlo
 * a runtime retrodatando il documento: la vista passava al pregresso con i
 * totali a zero mentre le righe mostravano gli importi veri.
 */
watch(
    [() => form.fornitore_id, () => form.data_documento],
    ([newFornitoreId, newDataDoc], [oldFornitoreId, oldDataDoc]) => {

        // Aggiorna campi derivati dal fornitore
        if (!newFornitoreId || !newDataDoc) return;
        const f = props.fornitori.find(x => x.id === newFornitoreId);
        if (!f) return;

        // Coda 281: la prima chiamata (`immediate`, alla apertura della pagina) non ha un valore di prima: scadenza, IBAN e modalità sono quelli
        // salvati sulla fattura e restano com'erano. Si ricalcola solo quando fornitore o data cambiano davvero.
        if (oldFornitoreId === undefined && oldDataDoc === undefined) return;

        if (newFornitoreId !== oldFornitoreId || newDataDoc !== oldDataDoc) {
            // La data del documento più i giorni del fornitore, sui numeri della data (1.12.0-beta.3): passando da un istante, a marzo
            // l'ora legale la faceva uscire un giorno prima.
            form.data_scadenza = piuGiorni(newDataDoc, f.giorni_scadenza || 30);
        }

        if (newFornitoreId !== oldFornitoreId) {
            form.iban_fornitore     = ibanDopoIlCambio(form.iban_fornitore, f.iban_principale, ibanDallAnagrafica);
            ibanDallAnagrafica      = f.iban_principale ?? '';
            form.modalita_pagamento = f.modalita_pagamento_default || form.modalita_pagamento;
        }
    },
    { immediate: true }
);

// Coda 687 (decisione 507): la pagina parte dalla gestione della fattura (la colonna `gestione_id`, che il server legge dalla scrittura se è vuota). Fino
// alla 1.12.0-beta.11 questo controllo, all'apertura, metteva l'ordinaria: una fattura della straordinaria modificata anche solo nella scadenza finiva
// sull'ordinaria (prova B4). Quando l'esercizio cambia e la gestione di prima non vale per quello nuovo, la proposta è quella della registrazione
// (`gestioneProposta`): l'ordinaria dell'esercizio nuovo che contiene la data del documento, o l'unica; altrimenti nessuna, e si sceglie.
const gestioneValePerEsercizio = (gestioneId: number | null, esercizioId: number | null) => {
    const g = props.gestioni.find(x => x.id === gestioneId);
    if (!g || !esercizioId) return false;
    return !g.esercizio_ids || g.esercizio_ids.length === 0 || g.esercizio_ids.includes(esercizioId);
};
watch(() => form.esercizio_id, (v) => {
    if (gestioneValePerEsercizio(form.gestione_id, v)) return;
    form.gestione_id = gestioneProposta(props.gestioni, v, form.data_documento).id;
}, { immediate: true });

/**
 * L'esercizio dalla data anche nella modifica (decisione 1097), come nella registrazione (`FatturaRegisterNew.vue`): cambiata la data di
 * competenza (la data del documento, o la fine del «Costo maturato»), il modulo propone l'esercizio fra l'in corso e il terminato che la contiene, finché
 * l'amministratore non sceglie lui con la riga vicino alla data. All'apertura la pagina non sposta niente: la fattura del 20/10/2026 messa nel 2026/2027
 * resta lì finché non si tocca «Mettila nell'«Esercizio 2025/2026»», e il server la sposta solo al salvataggio. Una fattura con pagamenti o in un piano
 * rate non si sposta (`spostamento.possibile` falso): la riga dice perché, e il modulo resta nel suo esercizio.
 */
const spostabile = computed(() => props.spostamento?.possibile ?? false);
const esercizioSceltoAMano = ref(false);
const scegliEsercizio = (id: number) => {
    if (!spostabile.value) return;
    esercizioSceltoAMano.value = true;
    form.esercizio_id = id;
};
watch(() => dataCheDecide(form.data_documento, form.competenza_dal, form.competenza_al)?.data ?? null, (data) => {
    if (!spostabile.value || esercizioSceltoAMano.value) return;
    const proposto = esercizioDellaData(props.esercizi, data);
    if (proposto && proposto.id !== form.esercizio_id) form.esercizio_id = proposto.id;
}, { flush: 'sync' });

/**
 * Coda 687 (decisione 507): le voci offerte nelle righe sono della gestione scelta (prima erano quelle di tutto il condominio). Restano nel menu le voci
 * che le righe hanno già, anche di un'altra gestione: la riga si vede com'è, e il server dice di sceglierne una della gestione.
 */
const contiDellaGestione = computed(() => {
    const giaNelleRighe = new Set(form.righe.map((r: any) => r.conto_id).filter((id: unknown) => id !== null && id !== undefined));
    return props.conti.filter(c => c.gestione_id === undefined || c.gestione_id === null || c.gestione_id === form.gestione_id || giaNelleRighe.has(c.id));
});

// ---------------------------------------------------------------------------
// Actions
// ---------------------------------------------------------------------------
const addRiga = () => form.righe.push({
    descrizione:        '',
    conto_id:           null,
    immobile_id:        null,
    importo_imponibile: 0,
    aliquota_iva:       fornitoreConStorico.value?.ultima_aliquota_iva ?? 22,
    is_sopravvenienza:  false,
    concorre_base_ritenuta: true,
    natura_riga_ritenuta: null,
});

const removeRiga = (idx: number) => {
    if (form.righe.length > 1) form.righe.splice(idx, 1);
};

/**
 * In modifica lo sforo non può essere motivato (UpdateFatturaRequest scarta
 * qualunque override), ma non deve nemmeno passare con un click distratto:
 * sopra budget il salvataggio richiede una presa d'atto esplicita. Nessun
 * flag persistente: il dialogo si ripresenta a ogni submit oltre budget,
 * così una modifica ulteriore delle righe non eredita una conferma vecchia.
 */
const handleSubmit = () => {
    if (!form.is_pregresso && transactionStatus.value === 'CRITICAL_BUDGET') {
        showPresaAttoSforoModal.value = true;
        return;
    }
    doSubmit();
};

const confermaPresaAttoSforo = () => {
    showPresaAttoSforoModal.value = false;
    doSubmit();
};

const confermaAvvisoESalva = () => {
    avvisoNotaDaConfermare.value = null;
    confermaAvvisoNota.value = true;
    doSubmit();
};

/**
 * Il riepilogo dei rifiuti (`FormErrorSummary`, lo stesso della registrazione): il conto di addebito sta nel pannello laterale, e la chiave
 * `error` del server (una scrittura che non si compone) non ha nessun campo; senza il riepilogo il salvataggio rifiutato non mostra niente.
 * Le chiavi che hanno già la loro finestra non si ripetono.
 */
const etichetteErrori = computed<Record<string, string>>(() => {
    const etichette: Record<string, string> = {
        numero_documento: 'Numero documento',
        data_documento: 'Data documento',
        data_scadenza: 'Scadenza',
        competenza_dal: 'Competenza (dal)',
        competenza_al: 'Competenza (al)',
        esercizio_id: 'Esercizio',
        gestione_id: 'Gestione',
        conto_corrente_id: 'Conto addebito',
        modalita_pagamento: 'Modalità di pagamento',
        iban_fornitore: 'IBAN fornitore',
    };

    Object.keys(form.errors).forEach((chiave) => {
        const riga = chiave.match(/^righe\.(\d+)\./);
        if (riga) etichette[chiave] = `Riga ${Number(riga[1]) + 1}`;
    });

    return etichette;
});

const CHIAVI_CON_FINESTRA_PROPRIA = ['modifica_vietata', 'avviso_nota', 'fattura_rettificata_id'];
const erroriDelRiepilogo = computed<Record<string, string>>(() => Object.fromEntries(
    Object.entries(form.errors as Record<string, string>).filter(([chiave]) => !CHIAVI_CON_FINESTRA_PROPRIA.includes(chiave)),
));

// Il riquadro va portato sotto gli occhi: il pulsante di salvataggio sta in fondo alla pagina e il riepilogo in testa.
const riepilogoErrori = ref<HTMLElement | null>(null);
const portaInVistaIlRiepilogo = () => nextTick(() => {
    if (Object.keys(erroriDelRiepilogo.value).length === 0) return;
    riepilogoErrori.value?.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
    riepilogoErrori.value?.focus?.();
});

// L'errore di un campo sparisce appena il campo cambia valore: corretta la riga, il rifiuto non resta a dire che ha sbagliato.
usePuliziaErrori(form as any);

const doSubmit = () => {
    form.transform((data) => {
        const payload = {
            ...data,
            // Coda 165: vale solo per il secondo invio, dopo la conferma dell'avviso; il primo lo manda falso.
            conferma_avviso_nota: confermaAvvisoNota.value,
            dati_extra: JSON.parse(JSON.stringify(data.dati_extra)),
            coperture: data.coperture ? JSON.parse(JSON.stringify(data.coperture)) : []
        }; 
        
        payload.righe = payload.righe.map((r: any) => ({
            ...r,
            conto_id: r.conto_id ? Number(r.conto_id) : null,
            immobile_id: r.immobile_id ? Number(r.immobile_id) : null,
            importo_imponibile: Number(r.importo_imponibile) || 0,
            // NB: `|| 22` trattava lo ZERO come valore assente e lo sostituiva con
            // l'aliquota ordinaria. Le spese senza IVA sono normalissime in condominio
            // — commissioni bancarie, professionisti in regime forfetario — e venivano
            // salvate con il 22% pur essendo state digitate a 0: l'anteprima mostrava
            // l'importo giusto (usa `|| 0`), il documento salvato no.
            // Coda 1307: «10,5» è 10,5, e ciò che non è un numero parte com'è scritto, così il server lo rifiuta. Prima diventava 22 in silenzio.
            aliquota_iva: aliquotaScritta(r.aliquota_iva) ?? r.aliquota_iva,
            is_sopravvenienza: Boolean(r.is_sopravvenienza),
            concorre_base_ritenuta: r.concorre_base_ritenuta !== false,
        }));

        // Il motivo di esclusione va inviato solo quando la ritenuta è
        // effettivamente esclusa: una stringa vuota fallirebbe Rule::in lato
        // backend, quindi normalizziamo a null quando non applicabile.
        if (payload.dati_extra?.fiscal) {
            const fiscal = payload.dati_extra.fiscal;
            if (applicaRitenutaEffective.value) {
                fiscal.motivo_esclusione_ritenuta = null;
                fiscal.motivo_esclusione_ritenuta_note = null;
            } else {
                fiscal.motivo_esclusione_ritenuta = fiscal.motivo_esclusione_ritenuta || null;
                fiscal.motivo_esclusione_ritenuta_note = fiscal.motivo_esclusione_ritenuta_note || null;
            }
        }

        // --- INIZIO FIX PREGRESSO ---
        if (payload.is_pregresso) {
            // Puliamo eventuali "sopravvenienze" aggiunte per errore dall'utente nel Widget
            payload.coperture = payload.coperture.filter((c: any) => c.tipo_copertura !== 'sopravvenienza');
            
            // AUTO-INIEZIONE: Diciamo al backend che stiamo usando il Saldo Patrimoniale di base
            if (payload.saldo_patrimoniale_id) {
                const debito = props.debiti_patrimoniali.find(d => d.id === payload.saldo_patrimoniale_id);
                if (debito) {
                    const fatturaLordo = payload.imponibile_pregresso * (1 + payload.aliquota_iva_pregressa / 100);
                    const copertureExtra = payload.coperture.reduce((a:any, c:any) => a + Number(c.importo), 0);
                    
                    // Calcoliamo quanta parte del debito base stiamo effettivamente usando
                    const importoBase = Math.min(debito.importo_disponibile / 100, fatturaLordo - copertureExtra);
                    
                    if (importoBase > 0) {
                        payload.coperture.unshift({
                            tipo_copertura: 'rata_0',
                            importo: importoBase,
                            fonte_id: debito.id
                        });
                    }
                }
            }
        }
        // --- FINE FIX ---

        return payload;
    }).post(route(generateRoute('gestionale.fatture.update'), { condominio: props.condominio.id, fattura: props.fattura.id }), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            showSuccessModal.value = true;
        },
        onError: (errors) => {
            if (errors.modifica_vietata) {
                modificaVietataMsg.value = errors.modifica_vietata;
                showModificaVietataModal.value = true;
            } else if (errors.avviso_nota) {
                avvisoNotaDaConfermare.value = errors.avviso_nota;
            } else if (errors.fattura_rettificata_id) {
                // Coda 165: il motivo ha la via dentro; la finestra si chiude e la modifica resta da correggere.
                rifiutoNotaCollegata.value = errors.fattura_rettificata_id;
            }
            confermaAvvisoNota.value = false;
            portaInVistaIlRiepilogo();
        },
    });
};

// ---------------------------------------------------------------------------
// UI
// ---------------------------------------------------------------------------
const breadcrumbs = computed<Breadcrumb[]>(() => [
    { title: 'Dashboard', href: route(generateRoute('gestionale.index'),         { condominio: props.condominio.id }) },
    { title: 'Fatture',   href: route(generateRoute('gestionale.fatture.index'), { condominio: props.condominio.id }) },
    { title: 'Modifica' },
]);

const showGuideCompleta = ref(false);
const pageGuides = [
    { title: 'Panel + Ledger',   description: 'I dati principali a sinistra, le voci a destra come un registro contabile. Tutto visibile in un\'unica schermata.', icon: ArrowRightLeft, colorVariant: 'blue' as const },
    { title: 'Controllo Budget', description: 'Il sistema verifica il residuo per ogni capitolo di spesa in tempo reale, riga per riga.',                          icon: Zap,            colorVariant: 'amber' as const },
    { title: 'Audit Trail',      description: 'In modifica lo sforo non può essere motivato: per registrare una motivazione occorre stornare e ri-registrare.',      icon: ShieldAlert,    colorVariant: 'emerald' as const },
];
</script>

<template>
    <Head title="Modifica fattura" />
    <GestionaleLayout>
        <div class="px-6 py-8 space-y-6">

            <PageHeaderGuide
                :storia="{ tipo: 'fattura_passiva', id: props.fattura.id }"
                page-title="Modifica fattura passiva"
                page-subtitle="Aggiorna i dati nel pannello di sinistra e le voci di dettaglio nel registro a destra."
                :guides="pageGuides"
                :breadcrumbs="(breadcrumbs as any)"
                :video-url="null"
                :back-url="route(generateRoute('gestionale.fatture.index'), { condominio: props.condominio.id })"
                back-text="Indietro"
            >
                <!-- La guida della registrazione vale anche qui: dice anche l'esercizio della fattura e lo spostamento nella modifica. -->
                <template #actions>
                    <PulsanteGuida testo="Guida completa" @click="showGuideCompleta = true" />
                </template>
            </PageHeaderGuide>

            <div ref="riepilogoErrori" tabindex="-1" class="outline-none">
                <!-- Il rifiuto «apri il 2027» (decisione 1125): il riquadro comune con il pulsante; il riepilogo non lo ripete. -->
                <RifiutoEsercizioDaAprire class="mb-3" :errore="fraseDaAprire(form.errors)" :condominio-id="props.condominio.id" />
                <FormErrorSummary :errors="erroriDelRiepilogo" :labels="etichetteErrori" />
            </div>

            <!-- Banner warning -->
            <Transition enter-active-class="transition duration-300 ease-out" enter-from-class="-translate-y-2 opacity-0" enter-to-class="translate-y-0 opacity-100">
                <div v-if="!form.is_pregresso && transactionStatus !== 'SAFE'"
                    class="rounded-xl p-4 flex items-center gap-4 border"
                    :class="transactionStatus === 'CRITICAL_BUDGET' ? 'bg-rose-50 border-rose-200 text-rose-900' : 'bg-amber-50 border-amber-200 text-amber-900'">
                    <AlertOctagon v-if="transactionStatus === 'CRITICAL_BUDGET'" class="w-5 h-5 shrink-0" />
                    <TriangleAlert v-else class="w-5 h-5 shrink-0" />
                    <p v-if="transactionStatus === 'CRITICAL_BUDGET'" class="text-sm font-medium">
                        Questa modifica porta il capitolo oltre il budget di {{ euro(sforoBudgetTotaleCents) }}.
                        In modifica lo sforo <strong>non può essere motivato</strong>: per registrare una motivazione
                        e la relativa copertura occorre stornare la fattura e registrarla di nuovo.
                    </p>
                    <p v-else-if="isNotaCredito" class="text-sm font-medium">
                        Il conto selezionato ha già un saldo negativo — indipendente da questo documento, che non genera nessuna uscita.
                    </p>
                    <p v-else class="text-sm font-medium">
                        Liquidità insufficiente sul conto selezionato.
                    </p>
                </div>
            </Transition>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start relative z-10">

                <!-- ── Pannello sinistro ── -->
                <div class="lg:col-span-4 h-full flex flex-col bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/40 shrink-0">
                        <div class="space-y-3 mb-4">
                            <!-- Tipo documento — SOLO VISUALIZZAZIONE in modifica.
                                 ⚠️ **05/09/2026, revisione avversariale, poi ridisegnata su segnalazione
                                 diretta di Vincenzo.** `UpdateFatturaRequest` non accetta `tipo_documento`
                                 e `aggiornaFattura()` lo rilegge sempre dal database: il tipo non cambia
                                 MAI qui, era già così prima di Coda 122/123. La prima correzione aveva
                                 tenuto la forma a due caselle affiancate del vecchio toggle, solo con
                                 `cursor-not-allowed` — ma due caselle, una spenta e una colorata, dicono
                                 ancora «puoi scegliere», anche disabilitate: è la stessa forma di un
                                 controllo, non di uno stato. Sostituita con un'unica etichetta di sola
                                 lettura, con il lucchetto a dirlo, sullo stesso pattern del campo
                                 "Fornitore" qui sotto — un campo bloccato in questa pagina ha già un
                                 aspetto, ed è quello. -->
                            <div class="space-y-1.5">
                                <Label class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Tipo documento</Label>
                                <div class="flex items-center gap-2 py-2 px-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-md"
                                    title="Il tipo di documento non è modificabile: storna e registra di nuovo per cambiarlo.">
                                    <FileText v-if="form.tipo_documento === 'fattura'" class="w-4 h-4 text-blue-500 shrink-0" />
                                    <AlertTriangle v-else class="w-4 h-4 text-rose-500 shrink-0" />
                                    <span class="font-bold text-sm"
                                        :class="form.tipo_documento === 'fattura' ? 'text-blue-700 dark:text-blue-400' : 'text-rose-700 dark:text-rose-400'">
                                        {{ form.tipo_documento === 'fattura' ? 'Fattura' : 'Nota di credito' }}
                                    </span>
                                    <Lock class="w-3.5 h-3.5 text-slate-300 dark:text-slate-600 ml-auto shrink-0" />
                                </div>
                            </div>
                            <Transition mode="out-in">
                                <div v-if="form.tipo_documento === 'fattura'" key="ft" class="flex items-start gap-2 px-2.5 py-2 bg-blue-50 dark:bg-blue-950/30 rounded-lg border border-blue-100 dark:border-blue-900/30">
                                    <FileText class="w-3.5 h-3.5 text-blue-500 shrink-0 mt-0.5" />
                                    <p class="text-[10px] text-blue-700 dark:text-blue-400 leading-relaxed">
                                        <strong>Fattura passiva</strong> — documento ricevuto dal fornitore per beni o servizi acquistati.
                                    </p>
                                </div>
                                <div v-else key="nc" class="flex items-start gap-2 px-2.5 py-2 bg-rose-50 dark:bg-rose-950/30 rounded-lg border border-rose-100 dark:border-rose-900/30">
                                    <AlertTriangle class="w-3.5 h-3.5 text-rose-500 shrink-0 mt-0.5" />
                                    <p class="text-[10px] text-rose-700 dark:text-rose-400 leading-relaxed">
                                        <strong>Nota di credito</strong> — documento emesso dal fornitore per rettificare una fattura.
                                        <!-- Coda 165: il collegamento non si cambia da qui — «Scollega» e «Collega» stanno nell'elenco. -->
                                        <template v-if="(props.fattura as any).fattura_rettificata && props.fattura.stato_approvazione === 'contestata'">
                                            Rettifica la fattura <strong>n. {{ (props.fattura as any).fattura_rettificata.numero_documento }}</strong>,
                                            ma è contestata: finché resta tale la fattura non ne tiene conto, e la modifica controlla solo che le
                                            note non superino il suo totale.
                                        </template>
                                        <template v-else-if="(props.fattura as any).fattura_rettificata">
                                            Rettifica la fattura <strong>n. {{ (props.fattura as any).fattura_rettificata.numero_documento }}</strong>,
                                            che nel carrello dei piani rate vale al netto di questa nota. Se la fattura sta in un piano che non ha
                                            ancora incassato, una modifica che la riduce di più si rifiuta.
                                        </template>
                                    </p>
                                </div>
                            </Transition>
                        </div>
                        <h3 class="text-[10px] font-black uppercase tracking-widest text-slate-400">Dati Principali</h3>
                    </div>

                    <div class="p-5 flex-1 overflow-y-auto space-y-5">

                        <!-- Fornitore (Read-Only in Edit) -->
                        <div class="space-y-1.5">
                            <Label class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Fornitore</Label>
                            <div class="flex items-center gap-3 py-2 px-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-md">
                                <div class="w-8 h-8 rounded-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 flex items-center justify-center shrink-0">
                                    <Briefcase class="w-4 h-4 text-slate-400" />
                                </div>
                                <div class="flex flex-col overflow-hidden">
                                    <span class="font-bold text-sm text-slate-800 dark:text-slate-200 truncate">{{ selectedFornitore?.ragione_sociale }}</span>
                                    <div class="flex items-center gap-2 mt-0.5">
                                        <span v-if="selectedFornitore?.partita_iva" class="text-[10px] text-slate-500 font-medium">P.IVA: {{ selectedFornitore.partita_iva }}</span>
                                        <span v-else-if="selectedFornitore?.codice_fiscale" class="text-[10px] text-slate-500 font-medium">C.F.: {{ selectedFornitore.codice_fiscale }}</span>
                                        <span v-else class="text-[10px] text-slate-400 italic">Nessuna P.IVA / C.F.</span>
                                        <span v-if="selectedFornitore?.soggetto_ritenuta" class="text-[8px] font-black uppercase tracking-wider text-amber-600 border border-amber-200 bg-amber-50 dark:bg-amber-950/30 dark:border-amber-900/50 dark:text-amber-500 rounded px-1.5 py-0.5 leading-none">
                                            Ritenuta {{ aliquotaRitenutaVisualizzata(selectedFornitore) }}%
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Ritenuta d'acconto: toggle per documento.
                             ⚠️ **05/09/2026, revisione avversariale.** Su una NC congelata (Coda
                             123) il salvataggio ignora `applica_ritenuta` — legge il valore fissato
                             sull'originale — ma il toggle restava attivo e, tolta la spunta,
                             `UpdateFatturaRequest` rendeva obbligatorio un motivo di esclusione che
                             il backend poi scartava: un controllo che chiede una giustificazione e
                             non la usa per niente. Disabilitato quando il congelamento è attivo,
                             con la spiegazione al posto della domanda. -->
                        <Transition enter-active-class="transition duration-200 ease-out" enter-from-class="-translate-y-1 opacity-0" enter-to-class="translate-y-0 opacity-100">
                            <!-- ⚠️ **05/09/2026, verificato a video registrando lo scenario reale della
                                 Coda 123.** `|| congelamentoRitenutaAttivo`: senza questa clausola, un
                                 fornitore diventato forfetario dopo lo storno fa sparire l'INTERO
                                 riquadro — checkbox, messaggio «la ritenuta resta quella
                                 dell'originale», tutto — proprio nello scenario che questa coda
                                 esiste per coprire. Il riepilogo dei totali mostra comunque il numero
                                 giusto (non dipende da `fornitoreRitenutaAttiva`), ma senza questo
                                 riquadro l'amministratore lo vede senza alcuna spiegazione del perché
                                 una ritenuta compare su un fornitore che sembra non soggetto. -->
                            <div v-if="fornitoreRitenutaAttiva || congelamentoRitenutaAttivo" class="p-3 bg-amber-50/50 dark:bg-amber-900/10 rounded-lg border border-amber-100 dark:border-amber-900/30 space-y-2.5">
                                <label class="flex items-center gap-2 select-none" :class="congelamentoRitenutaAttivo ? 'cursor-not-allowed opacity-60' : 'cursor-pointer'">
                                    <input type="checkbox"
                                        :checked="congelamentoRitenutaAttivo || applicaRitenutaEffective"
                                        :disabled="congelamentoRitenutaAttivo"
                                        @change="applicaRitenutaEffective = ($event.target as HTMLInputElement).checked"
                                        class="w-4 h-4 accent-slate-900 dark:accent-slate-300 rounded border-slate-300 focus:ring-amber-500 shrink-0"
                                        :class="congelamentoRitenutaAttivo ? 'cursor-not-allowed' : 'cursor-pointer'" />
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-amber-800 dark:text-amber-400 whitespace-nowrap">
                                        Applica ritenuta d'acconto {{ aliquotaRitenutaVisualizzata(selectedFornitore) }}%
                                    </span>
                                    <TooltipProvider :delay-duration="200">
                                        <Tooltip>
                                            <TooltipTrigger as-child>
                                                <Info class="h-3.5 w-3.5 cursor-help text-muted-foreground transition-colors hover:text-foreground" data-testid="i-applica-ritenuta" @click.prevent />
                                            </TooltipTrigger>
                                            <TooltipContent><p>Trattiene la ritenuta d'acconto sul totale del documento e la accantona per il versamento all'Erario. Va tolta solo per i casi previsti dalla legge — ad esempio un compenso occasionale sotto i € 25,82 annui, o un fornitore che dichiara un motivo di esclusione.</p></TooltipContent>
                                        </Tooltip>
                                    </TooltipProvider>
                                </label>
                                <p v-if="congelamentoRitenutaAttivo" class="text-[11px] text-amber-700/80 dark:text-amber-500/80 leading-relaxed">
                                    Nota di credito nata da uno storno: la ritenuta resta quella dell'originale, {{ euro(totali.ritenuta_cents) }}, e non si può escludere qui.
                                </p>

                                <div v-if="!applicaRitenutaEffective && !congelamentoRitenutaAttivo" class="space-y-2 pt-1">
                                    <v-select
                                        v-model="form.dati_extra.fiscal.motivo_esclusione_ritenuta"
                                        :options="MOTIVI_ESCLUSIONE_RITENUTA"
                                        :reduce="(o: any) => o.value"
                                        label="label"
                                        placeholder="Motivo dell'esclusione..."
                                        class="text-xs"
                                    />
                                    <p v-if="(form.errors as any)['dati_extra.fiscal.motivo_esclusione_ritenuta']" class="text-[11px] text-red-600 font-medium">
                                        {{ (form.errors as any)['dati_extra.fiscal.motivo_esclusione_ritenuta'] }}
                                    </p>
                                    <Input
                                        v-if="form.dati_extra.fiscal.motivo_esclusione_ritenuta === 'override_manuale'"
                                        v-model="form.dati_extra.fiscal.motivo_esclusione_ritenuta_note"
                                        placeholder="Specifica il motivo..."
                                        class="h-9 text-xs bg-white" />
                                </div>
                            </div>
                        </Transition>

                        <!-- Codice tributo indeterminabile: warning bloccante con override (design §2.4 M2) -->
                        <Transition enter-active-class="transition duration-200 ease-out" enter-from-class="-translate-y-1 opacity-0" enter-to-class="translate-y-0 opacity-100">
                            <div v-if="codiceTributoIndeterminabile" class="p-3 bg-rose-50 dark:bg-rose-900/10 rounded-lg border border-rose-200 dark:border-rose-900/30 space-y-2">
                                <p class="text-[11px] text-rose-700 dark:text-rose-400 leading-relaxed">
                                    <strong>Codice tributo indeterminabile.</strong> Manca la natura del percipiente sull'anagrafica di {{ selectedFornitore?.ragione_sociale }}: il sistema non può decidere se il codice è 1019 o 1020.
                                    <template v-if="puoModificareFornitori">
                                        <Link :href="route(generateRoute('fornitori.edit'), { fornitore: form.fornitore_id })" target="_blank" class="underline font-semibold">Completa l'anagrafica</Link>
                                        oppure conferma per procedere comunque.
                                    </template>
                                    <template v-else>Conferma per procedere comunque.</template>
                                </p>
                                <label class="flex items-center gap-2 cursor-pointer select-none">
                                    <input type="checkbox" v-model="form.dati_extra.fiscal.conferma_codice_tributo_mancante"
                                        class="w-4 h-4 text-rose-600 rounded border-slate-300 focus:ring-rose-500 cursor-pointer" />
                                    <span class="text-[11px] font-semibold text-rose-800 dark:text-rose-300">
                                        Confermo di voler procedere: correggerò il codice tributo manualmente prima dell'F24
                                    </span>
                                </label>
                            </div>
                        </Transition>

                        <hr class="border-slate-100 dark:border-slate-800">

                        <!-- Gestione -->
                        <div class="space-y-1.5">
                            <Label class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Gestione</Label>
                            <v-select
                                v-model="form.gestione_id"
                                :options="gestioniFiltrate"
                                :reduce="(g: Gestione) => g.id"
                                label="nome"
                                placeholder="Seleziona..."
                            />
                        </div>

                        <!-- N. Documento (Read-Only in Edit) -->
                        <div class="space-y-1.5">
                            <Label class="text-[11px] font-bold uppercase tracking-wider text-slate-500">N. Documento</Label>
                            <!-- ⚠️ **Prima era `:class="{ 'border-red-500': ... }"` accanto alle classi base,
                                 ed era codice morto**: `border-slate-200`/`dark:border-slate-700` restavano
                                 sempre nell'elenco delle classi, e in Tailwind v4 il CSS compilato ordina
                                 le palette alfabeticamente (`red` prima di `slate`) — in chiaro `slate`
                                 vinceva sempre l'ultima dichiarazione; in scuro `dark:border-slate-700`
                                 ha specificità maggiore e vince comunque. Il bordo non cambiava mai colore.
                                 Trovato dalla revisione avversariale della beta.13, misurato sul CSS
                                 servito. Ora è un ternario che SOSTITUISCE le classi invece di affiancarle. -->
                            <div class="h-9 px-3 flex items-center bg-slate-50 dark:bg-slate-800 border rounded-md"
                                :class="form.errors.numero_documento ? 'border-red-500' : 'border-slate-200 dark:border-slate-700'">
                                <span class="uppercase text-base tracking-widest text-slate-700 dark:text-slate-300">{{ form.numero_documento }}</span>
                            </div>
                            <!-- ⚠️ Il campo è read-only qui, ma la guardia server-side
                                 (`UpdateFatturaRequest::guardiaNumeroDocumentoCollidente()`) può
                                 comunque respingere il salvataggio — l'errore arriva sotto questa
                                 stessa chiave. Senza questo paragrafo l'utente non vedeva niente:
                                 nessuna riga del form era legata a `numero_documento`, quindi il
                                 rifiuto del server passava in sessione e restava invisibile.
                                 ⚠️ `dark:text-red-400`, non `text-red-600` da solo: su sfondo scuro
                                 `text-red-600` misura 3,70:1 contro slate-900, sotto la soglia AA
                                 (4,5:1) per testo piccolo — verificato calcolando il contrasto reale,
                                 non a occhio. `red-400` sale a 6,45:1. -->
                            <p v-if="form.errors.numero_documento" class="text-[11px] text-red-600 dark:text-red-400 font-medium">
                                {{ form.errors.numero_documento }}
                            </p>
                        </div>

                        <!-- Date -->
                        <div class="grid grid-cols-2 gap-3">
                            <div class="space-y-1.5 col-span-2 md:col-span-1">
                                <Label class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Data *</Label>
                                <Input type="date" v-model="form.data_documento" class="h-9 text-sm" />
                            </div>
                            <div class="space-y-1.5 col-span-2 md:col-span-1">
                                <Label class="text-[11px] font-bold uppercase tracking-wider text-primary">Scadenza *</Label>
                                <Input
                                    type="date"
                                    v-model="form.data_scadenza"
                                    class="h-9 text-sm border-primary/40 bg-primary/5 text-primary font-bold" />
                            </div>
                        </div>

                        <!-- Decisione 1097: in quale esercizio va la fattura e il modo di cambiarlo; con pagamenti o in un piano rate la riga dice
                             perché resta nel suo. -->
                        <EsercizioDellaFattura
                            :esercizi="props.esercizi"
                            :esercizio-id="form.esercizio_id"
                            :data-documento="form.data_documento"
                            :competenza-dal="form.competenza_dal"
                            :competenza-al="form.competenza_al"
                            :nota-di-credito="isNotaCredito"
                            :spostabile="spostabile"
                            :motivo="props.spostamento?.motivo ?? null"
                            @sposta="scegliEsercizio" />
                        <p v-if="form.errors.esercizio_id" class="text-xs text-red-600 dark:text-red-400" data-testid="errore-esercizio">{{ form.errors.esercizio_id }}</p>

                        <!-- Competenza (B2, S6): due estremi sulla testata, letti dal riparto straordinario -->
                        <CompetenzaFattura
                            v-model:dal="form.competenza_dal"
                            v-model:al="form.competenza_al"
                            v-model:delibera="deliberaCompetenza"
                            :condominio-id="props.condominio.id"
                            :condominio-nome="props.condominio.nome"
                            :fattura-id="props.fattura.id"
                            :gestione-straordinaria="gestioneSceltaStraordinaria"
                            :pregressa="form.is_pregresso"
                            :lavori-urgenti="urgenzaDelleVoci"
                            :errori="{ dal: form.errors.competenza_dal, al: form.errors.competenza_al }" />

                        <!-- Duplicati (decisione D4) — qui sotto emerge solo il livello STANDARD,
                             perché fornitore e numero sono fissi in questa schermata. -->
                        <div v-if="fattureSimili.length > 0" class="flex items-start gap-2 text-[10.5px] font-medium text-amber-700 bg-amber-50 p-2 rounded-md border border-amber-200">
                            <AlertTriangle class="w-3.5 h-3.5 shrink-0 mt-0.5 text-amber-500" />
                            <div class="flex flex-col gap-1">
                                <div v-for="f in fattureSimili" :key="f.id">
                                    <strong>{{ f.motivo === 'forte' ? 'Possibile duplicato:' : 'Fattura simile già registrata:' }}</strong>
                                    n. {{ f.numero_documento }} del {{ formatDataBreve(f.data_documento) }}, {{ euro(f.totale_documento) }}<span v-if="f.is_pregresso"> (pregressa)</span>.
                                    <Link
                                        :href="route(generateRoute('gestionale.fatture.show'), { condominio: props.condominio.id, fattura: f.id })"
                                        target="_blank"
                                        class="underline font-semibold"
                                    >Vedi la fattura</Link>
                                </div>
                            </div>
                        </div>

                        <hr class="border-slate-100 dark:border-slate-800">

                        <!-- Conto addebito -->
                        <div class="space-y-1.5">
                            <Label class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Conto Addebito</Label>
                            <v-select v-model="form.conto_corrente_id" :options="bancheNormalizzate" label="nome" :reduce="(c: any) => c.id" placeholder="Seleziona banca...">
                                <template #option="{ nome, saldo_attuale_cents }">
                                    <div class="flex justify-between items-center py-0.5">
                                        <span class="font-bold text-sm">{{ nome }}</span>
                                        <span class="text-[10px]" :class="saldo_attuale_cents >= 0 ? 'text-emerald-600' : 'text-rose-500'">{{ euro(saldo_attuale_cents) }}</span>
                                    </div>
                                </template>
                                <template #selected-option="{ nome, saldo_attuale_cents }">
                                    <div class="flex items-center gap-2">
                                        <span class="font-bold text-sm">{{ nome }}</span>
                                        <span class="text-[10px] text-slate-400">{{ euro(saldo_attuale_cents) }}</span>
                                    </div>
                                </template>
                            </v-select>
                        </div>

                        <!-- IBAN -->
                        <div class="space-y-1.5">
                            <Label class="text-[11px] font-bold uppercase tracking-wider text-slate-500">IBAN Fornitore</Label>
                            <Input v-model="form.iban_fornitore" class="h-9 text-sm" placeholder="IT00 0000..." />
                        </div>

                        <!-- ⚠️ L'allegato non si carica più da qui (Coda 102, 1.11.0-beta.12):
                             questo modulo torna a occuparsi solo di importo, fornitore,
                             competenza — i fatti che la guardia contabile protegge davvero.
                             Per allegare un documento vai al Dettaglio della fattura, anche
                             a esercizio chiuso. -->
                    </div>

                    <!-- Footer con totali e pulsante -->
                    <div class="p-5 bg-slate-900 dark:bg-slate-950 text-white border-t border-slate-700 shrink-0 space-y-4">
                        <div class="space-y-2">
                            <div class="flex justify-between text-xs">
                                <span class="text-slate-400">Imponibile</span>
                                <span>{{ euro(totali.imponibile_cents) }}</span>
                            </div>

                            <Transition enter-active-class="transition-all duration-300" enter-from-class="opacity-0 -translate-y-2" enter-to-class="opacity-100 translate-y-0">
                                <div v-if="totali.ha_sopravvenienze" class="flex justify-between text-[10px] pl-2 border-l-2 border-amber-500/50 ml-1 mt-1 mb-1">
                                    <span class="text-amber-400/80">Di cui imprevisto</span>
                                    <span class="text-amber-400/80">{{ euro(totali.imponibile_sopravvenienza_cents) }}</span>
                                </div>
                            </Transition>

                            <div class="flex justify-between text-xs">
                                <span class="text-slate-400">IVA</span>
                                <span>{{ euro(totali.iva_cents) }}</span>
                            </div>

                            <div v-if="totali.ritenuta_cents > 0" class="flex justify-between text-xs pt-1 border-t border-slate-800">
                                <span class="text-amber-400">Ritenuta d'Acconto</span>
                                <span class="text-amber-400">- {{ euro(totali.ritenuta_cents) }}</span>
                            </div>
                            <div v-else class="flex justify-between text-xs pt-1 border-t border-slate-800">
                                <span class="text-slate-500 italic">Nessuna Ritenuta</span>
                                <span class="text-slate-500">€ 0,00</span>
                            </div>

                            <div class="flex justify-between items-baseline pt-3 border-t border-slate-700">
                                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">
                                    {{ isNotaCredito ? 'Importo a credito' : 'Netto da pagare' }}
                                </span>
                                <span class="font-black text-2xl" :class="totali.netto_cents > 0 ? 'text-emerald-400' : 'text-white'">
                                    {{ euro(totali.netto_cents) }}
                                </span>
                            </div>
                        </div>

                        <Button type="button" :disabled="form.processing" @click="handleSubmit"
                            class="w-full h-12 font-black text-sm uppercase tracking-wider rounded-xl gap-2"
                            :class="transactionStatus === 'CRITICAL_BUDGET' ? 'bg-rose-600 hover:bg-rose-700' : 'bg-emerald-600 hover:bg-emerald-700'">
                            <AlertOctagon v-if="transactionStatus === 'CRITICAL_BUDGET'" class="w-5 h-5" />
                            <Save v-else class="w-5 h-5" />
                            Salva Modifiche
                        </Button>
                    </div>
                </div>

                <!-- ── Pannello destro ── -->
                <div class="lg:col-span-8 flex flex-col gap-5 relative z-0">

                    <!-- Vista corrente -->
                    <div class="flex flex-col gap-5">

                        <!-- Registro voci -->
                        <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-800 shadow-sm">
                            <div class="px-6 py-5 border-b border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 flex items-center justify-between rounded-t-xl">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">Registro voci di spesa</h3>
                                    </div>
                                    <p class="text-[11px] text-slate-500 mt-1">Aggiungi una o più righe per ripartire il documento sui capitoli corretti.</p>
                                </div>
                                <div class="flex items-center gap-4">
                                    <Badge variant="secondary" class="bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border-transparent">
                                        {{ form.righe.length }} {{ form.righe.length === 1 ? 'Voce' : 'Voci' }}
                                    </Badge>
                                    <Button variant="outline" size="sm" type="button" @click="addRiga"
                                        class="h-9 text-[11px] font-bold uppercase border-primary/20 text-primary hover:bg-primary/5 hover:text-primary transition-colors gap-1.5 shadow-sm">
                                        <Plus class="w-3.5 h-3.5" /> Aggiungi riga
                                    </Button>
                                </div>
                            </div>

                            <div class="divide-y divide-slate-100 dark:divide-slate-800/80">
                                <div v-for="(riga, idx) in form.righe" :key="idx" class="p-6 hover:bg-slate-50/30 group transition-colors flex flex-col gap-4">
                                    <div class="grid grid-cols-12 gap-4">

                                        <!-- Capitolo di spesa -->
                                        <div class="col-span-12 md:col-span-8 relative">
                                            <!-- Nessun toggle «Fuori preventivo» qui: una riga nuova non lo diventa in modifica (UpdateFatturaRequest lo
                                                 rifiuta; il flusso è storno + nuova registrazione). Una riga che lo è già lo resta (Coda 687): si vede con
                                                 il suo segno, e la voce tecnica non si cambia. -->
                                            <div class="flex items-center justify-between mb-1.5 min-h-[28px]">
                                                <Label class="text-[10px] font-bold uppercase text-slate-400">Capitolo di spesa</Label>
                                                <span v-if="riga.is_sopravvenienza" data-segno="fuori-preventivo"
                                                    class="text-[11px] font-semibold rounded-md px-1.5 py-0.5 bg-amber-100 text-amber-800 border border-amber-200 dark:bg-amber-900/40 dark:text-amber-200 dark:border-amber-800">
                                                    Fuori preventivo
                                                </span>
                                            </div>

                                            <v-select
                                                v-model="riga.conto_id"
                                                :options="contiDellaGestione"
                                                :disabled="riga.is_sopravvenienza"
                                                label="nome"
                                                :reduce="(c: Conto) => c.id"
                                                :selectable="(c: Conto) => c.tipo !== 'entrata'"
                                                placeholder="Cerca capitolo..."
                                                class="style-chooser w-full"
                                                append-to-body>
                                                <template #option="{ nome, parent_nome, residuo_budget, residuo_per_esercizio, tipo }">
                                                    <div class="flex items-center justify-between py-1.5 border-b border-transparent hover:border-slate-100 dark:hover:border-slate-800">
                                                        <div class="flex flex-col">
                                                            <span v-if="parent_nome" class="text-[10px] text-slate-400 dark:text-slate-500 uppercase tracking-wider font-semibold mb-0.5">
                                                                {{ parent_nome }}
                                                            </span>
                                                            <span class="font-medium text-sm text-slate-800 dark:text-slate-200" :class="{ 'text-rose-600 dark:text-rose-400': !(residuoNellEsercizio({ residuo_budget, residuo_per_esercizio }, form.esercizio_id) >= 0) }">
                                                                {{ nome }}
                                                                <em v-if="tipo === 'entrata'" class="ml-1 text-[10px] font-semibold not-italic uppercase tracking-wider text-slate-400 dark:text-slate-500" title="Una voce di entrata non è il capitolo di una fattura">Entrata</em>
                                                            </span>
                                                        </div>
                                                        <span class="text-[10px] px-2 py-1 rounded-md font-semibold whitespace-nowrap ml-4 border"
                                                            :class="(residuoNellEsercizio({ residuo_budget, residuo_per_esercizio }, form.esercizio_id) >= 0) ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/30 dark:border-emerald-900/50' : 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/30 dark:border-rose-900/50'">
                                                            {{ euro(residuoNellEsercizio({ residuo_budget, residuo_per_esercizio }, form.esercizio_id)) }}
                                                        </span>
                                                    </div>
                                                </template>
                                                <template #selected-option="{ nome, parent_nome, is_capiente }">
                                                    <div class="flex items-center gap-2 text-sm w-full overflow-hidden">
                                                        <span class="font-medium truncate" :class="{ 'text-rose-600 dark:text-rose-400': !is_capiente }">{{ nome }}</span>
                                                        <span class="text-xs text-slate-400 truncate" v-if="parent_nome">– {{ parent_nome }}</span>
                                                    </div>
                                                </template>
                                            </v-select>
                                            <p v-if="(form.errors as any)[`righe.${idx}.conto_id`]" class="text-[11px] text-red-600 font-medium mt-1">
                                                {{ (form.errors as any)[`righe.${idx}.conto_id`] }}
                                            </p>
                                            <!-- Solo sulla riga comune: la riga di un'unità segue la competenza della fattura, non i giorni del piano. -->
                                            <p v-if="!riga.immobile_id && competenzaPianoDi(riga.conto_id)" class="text-[11px] text-slate-500 dark:text-slate-400 mt-1 flex items-start gap-1">
                                                <CalendarRange class="w-3 h-3 mt-0.5 shrink-0" />
                                                <span>Nel piano «{{ competenzaPianoDi(riga.conto_id)!.piano }}» questa voce matura su {{ descriviTratti(competenzaPianoDi(riga.conto_id)!.tratti) }}: il riparto ordinario segue quei giorni, non la competenza dichiarata sulla fattura.</span>
                                            </p>
                                        </div>

                                        <!-- Unità -->
                                        <div class="col-span-12 md:col-span-4 relative">
                                            <div class="flex items-center mb-1.5 min-h-[28px]">
                                                <Label class="text-[10px] font-bold uppercase text-slate-400">Unità (Opzionale)</Label>
                                            </div>
                                            <v-select
                                                v-model="riga.immobile_id"
                                                :options="immobili"
                                                :disabled="riga.is_sopravvenienza"
                                                label="label"
                                                :reduce="(i: Immobile) => i.id"
                                                placeholder="Tutti (Spesa Comune)"
                                                class="style-chooser text-xs"
                                                append-to-body>
                                                <template #option="{ label }">
                                                    <div class="flex items-center gap-1.5 py-0.5">
                                                        <User class="w-3 h-3 text-blue-400 shrink-0" />
                                                        <span class="text-xs">{{ label }}</span>
                                                    </div>
                                                </template>
                                            </v-select>
                                            <p v-if="(form.errors as any)[`righe.${idx}.immobile_id`]" class="text-[11px] text-red-600 font-medium mt-1">
                                                {{ (form.errors as any)[`righe.${idx}.immobile_id`] }}
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Voce divisa fra più ruoli e addebito a una sola unità: dopo un passaggio chi paga lo decide il passaggio (nessun menu). -->
                                    <p v-if="!isNotaCredito && voceDivisaSullUnita(riga)" data-testid="voce-divisa" class="text-xs text-slate-600 dark:text-slate-400 leading-snug">Voce divisa: dopo un passaggio, chi paga lo decide il passaggio.</p>

                                    <div class="grid grid-cols-12 gap-4 items-start">
                                        <!-- Causale -->
                                        <div class="col-span-12 md:col-span-4 lg:col-span-4">
                                            <Input v-model="riga.descrizione"
                                                placeholder="Causale riga..."
                                                class="h-10 text-sm"
                                                :class="{ 'border-red-500 focus-visible:ring-red-500': (form.errors as any)[`righe.${idx}.descrizione`] }"
                                                @input="form.clearErrors(`righe.${idx}.descrizione` as any)" />
                                            <p v-if="(form.errors as any)[`righe.${idx}.descrizione`]" class="text-[11px] text-red-600 font-medium mt-1">
                                                {{ (form.errors as any)[`righe.${idx}.descrizione`] }}
                                            </p>
                                            <p v-else-if="fraseCausaleTroppoLunga(riga.descrizione)" data-testid="causale-troppo-lunga" class="text-[11px] text-red-600 font-medium mt-1">
                                                {{ fraseCausaleTroppoLunga(riga.descrizione) }}
                                            </p>
                                        </div>

                                        <!-- Importo -->
                                        <div class="col-span-4 md:col-span-3 relative">
                                            <MoneyInput
                                                :id="'importo_' + idx"
                                                v-model="riga.importo_imponibile"
                                                :money-options="moneyOptions"
                                                :lazy="false"
                                                placeholder="0,00" />
                                            <div v-if="rigaInSforo(idx, riga)" class="flex items-center gap-1 mt-1 text-rose-500 absolute -bottom-5 right-0">
                                                <TrendingDown class="w-3 h-3" />
                                                <span class="text-[9px] font-black uppercase">Sforo budget</span>
                                            </div>
                                            <!-- ⚠️ Senza questa riga il divieto sull'importo negativo di una nota di
                                                 credito (beta.18) rifiutava il salvataggio **in silenzio**: il server
                                                 rispondeva con l'errore, ma la pagina mostrava soltanto quello sul
                                                 numero documento e sulla causale. Si premeva «Salva» e non succedeva
                                                 niente — la stessa forma di guasto già pagata con la Coda 102. -->
                                            <p v-if="(form.errors as any)[`righe.${idx}.importo_imponibile`]"
                                                class="text-[11px] text-red-600 dark:text-red-400 font-medium mt-1">
                                                {{ (form.errors as any)[`righe.${idx}.importo_imponibile`] }}
                                            </p>
                                        </div>

                                        <!-- Aliquota IVA -->
                                        <div class="col-span-3 md:col-span-2 lg:col-span-2 relative">
                                            <div class="relative">
                                                <Input min="0" max="100" v-model="riga.aliquota_iva"
                                                    class="h-10 text-center pr-5 pl-1" />
                                                <span class="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none font-bold">%</span>
                                            </div>
                                        </div>

                                        <!-- Totale riga + elimina -->
                                        <div class="col-span-5 md:col-span-3 lg:col-span-3 flex items-center justify-end gap-2 h-10">
                                            <div class="text-right min-w-0 flex-1">
                                                <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider block leading-none mb-1 whitespace-nowrap">Totale Riga</span>
                                                <span class="font-black text-base text-slate-800 dark:text-slate-200 block leading-none whitespace-nowrap tabular-nums">
                                                    {{ euro(lordoRigaRegistratoCents(idx, riga)) }}
                                                </span>
                                            </div>
                                            <Button variant="ghost" size="icon" type="button" @click="removeRiga(Number(idx))"
                                                class="h-10 w-10 shrink-0 text-slate-300 hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/30 opacity-0 group-hover:opacity-100 focus-visible:opacity-100 pointer-coarse:opacity-100 transition-all rounded-lg border border-transparent hover:border-rose-100 ml-1">
                                                <Trash2 class="w-4 h-4" />
                                            </Button>
                                        </div>
                                    </div>

                                    <!-- ⚠️ **05/09/2026, revisione avversariale (Coda 123).** Su una NC
                                         congelata questo flag viene salvato sulla riga ma la base della
                                         ritenuta non si ricalcola più: il congelamento fissa l'importo
                                         dell'originale a prescindere da come sono spuntate le righe qui.
                                         Il documento finiva internamente in disaccordo — la base scritta
                                         in `dati_extra.fiscal.ritenuta_details.imponibile_calcolo` diversa
                                         da quella che le righe appena salvate dichiarano. Disabilitato
                                         quando il congelamento è attivo, non nascosto: la spunta che lo
                                         storno ha propagato riga per riga resta visibile. -->
                                    <label v-if="(fornitoreRitenutaAttiva && applicaRitenutaEffective) || congelamentoRitenutaAttivo" class="flex items-center gap-1.5 select-none w-fit"
                                        :class="congelamentoRitenutaAttivo ? 'cursor-not-allowed opacity-60' : 'cursor-pointer'"
                                        :title="congelamentoRitenutaAttivo ? 'Nota di credito da storno: la base della ritenuta è quella congelata sull\'originale.' : ''">
                                        <input type="checkbox" v-model="riga.concorre_base_ritenuta"
                                            :disabled="congelamentoRitenutaAttivo"
                                            class="w-3.5 h-3.5 accent-slate-900 dark:accent-slate-300 rounded border-slate-300 focus:ring-amber-500"
                                            :class="congelamentoRitenutaAttivo ? 'cursor-not-allowed' : 'cursor-pointer'" />
                                        <span class="text-[10px] font-semibold text-slate-500 dark:text-slate-400">
                                            Concorre alla base ritenuta
                                        </span>
                                        <TooltipProvider :delay-duration="200">
                                            <Tooltip>
                                                <TooltipTrigger as-child>
                                                    <Info class="h-3.5 w-3.5 cursor-help text-muted-foreground transition-colors hover:text-foreground" data-testid="i-concorre-base-ritenuta" @click.prevent />
                                                </TooltipTrigger>
                                                <TooltipContent><p>Include o esclude questa riga dalla base su cui si calcola la ritenuta d'acconto. Un compenso professionale di solito concorre; un contributo di cassa previdenziale (INPS, ENPAM…) o un rimborso spese documentato di solito no — lo decide il contenuto della riga, non una regola fissa.</p></TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    </label>
                                </div>
                            </div>

                            <!-- Footer registro -->
                            <div class="py-5 border-t border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/50 rounded-b-xl flex flex-col sm:flex-row items-end sm:items-center justify-between px-6">
                                <div>
                                    <Transition enter-active-class="transition-all duration-300" enter-from-class="opacity-0 -translate-x-4" enter-to-class="opacity-100 translate-x-0">
                                        <div v-if="totali.ha_sopravvenienze" class="flex items-center gap-2.5 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800/50 px-3 py-2 rounded-lg shadow-sm">
                                            <div class="bg-amber-100 dark:bg-amber-800/50 p-1 rounded-md">
                                                <Zap class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400" />
                                            </div>
                                            <div class="text-[11px] text-amber-800 dark:text-amber-300 leading-tight">
                                                Di cui <strong class="font-black text-amber-900 dark:text-amber-100">{{ euro(totali.imponibile_sopravvenienza_cents + totali.iva_sopravvenienza_cents) }}</strong><span class="opacity-80"> fuori preventivo</span>
                                            </div>
                                        </div>
                                    </Transition>
                                </div>

                                <div class="flex items-center gap-8 pr-2 mt-4 sm:mt-0">
                                    <div class="text-right">
                                        <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest block mb-0.5">Imponibile</span>
                                        <span class="font-black text-slate-700 dark:text-slate-300 text-lg">{{ euro(totali.imponibile_cents) }}</span>
                                    </div>
                                    <div class="w-px h-8 bg-slate-200 dark:bg-slate-700"></div>
                                    <div class="text-right">
                                        <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest block mb-0.5">IVA</span>
                                        <span class="font-black text-slate-700 dark:text-slate-300 text-lg">{{ euro(totali.iva_cents) }}</span>
                                    </div>
                                    <div class="w-px h-8 bg-slate-200 dark:bg-slate-700"></div>
                                    <div class="text-right">
                                        <span class="text-[10px] text-primary font-bold uppercase tracking-widest block mb-0.5">Totale Doc.</span>
                                        <span class="font-black text-primary text-xl">{{ euro(totali.totale_documento_cents) }}</span>
                                    </div>
                                </div>
                            </div>
                            <div v-if="scartoDalDocumentoCents !== 0" class="flex items-start gap-2 px-2.5 py-2 mt-3 bg-amber-50 dark:bg-amber-950/20 rounded-lg border border-amber-200 dark:border-amber-900/40">
                                <TriangleAlert class="w-3.5 h-3.5 text-amber-600 shrink-0 mt-0.5" />
                                <span class="text-[11px] text-amber-800 dark:text-amber-400">
                                    Il documento chiede <strong>{{ euro(totaleDichiaratoDalDocumentoCents ?? 0) }}</strong>,
                                    questa registrazione vale <strong>{{ euro(totaleRegistratoCents) }}</strong>
                                    — {{ scartoDalDocumentoCents > 0 ? 'in più' : 'in meno' }} di {{ euro(scartoAssolutoCents) }}.
                                    Salvandola così, il debito verso il fornitore non sarà quello che la fattura chiede.
                                </span>
                            </div>
                        </div>

                        <!-- Simulazione impatto finanziario -->
                        <div class="bg-slate-900 dark:bg-slate-950 text-white rounded-xl border shadow-lg overflow-hidden transition-all duration-300"
                            :class="transactionStatus === 'CRITICAL_BUDGET' ? 'border-rose-500 shadow-rose-500/10' : transactionStatus === 'WARNING_CASH' ? 'border-amber-500/30' : 'border-slate-700'">

                            <div class="px-6 py-4 border-b border-slate-700/50 flex items-center justify-between bg-slate-800/40">
                                <div class="flex items-center gap-2">
                                    <Zap class="w-4 h-4 text-blue-400" :class="transactionStatus === 'CRITICAL_BUDGET' ? 'text-rose-400 animate-pulse' : ''" />
                                    <span class="text-[10px] font-black uppercase tracking-widest text-slate-400">Simulazione Impatto Finanziario</span>
                                </div>
                                <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[9px] font-black uppercase"
                                    :class="{
                                        'bg-rose-500/20 text-rose-400':      transactionStatus === 'CRITICAL_BUDGET',
                                        'bg-amber-500/20 text-amber-400':    transactionStatus === 'WARNING_CASH',
                                        'bg-emerald-500/20 text-emerald-400': transactionStatus === 'SAFE',
                                    }">
                                    <span class="w-1.5 h-1.5 rounded-full mr-1"
                                        :class="{
                                            'bg-rose-500 animate-pulse':  transactionStatus === 'CRITICAL_BUDGET',
                                            'bg-amber-500 animate-pulse': transactionStatus === 'WARNING_CASH',
                                            'bg-emerald-500':             transactionStatus === 'SAFE',
                                        }"></span>
                                    {{ transactionStatus === 'CRITICAL_BUDGET' ? 'Sforo Budget' : transactionStatus === 'WARNING_CASH' ? (isNotaCredito ? 'Conto già negativo' : 'Attenzione Cassa') : 'Tutto OK' }}
                                </div>
                            </div>

                            <div class="grid grid-cols-2 divide-x divide-slate-700/50">
                                <!-- Analisi budget -->
                                <div class="p-5">
                                    <p class="text-[9px] font-black uppercase tracking-widest text-slate-500 mb-4">Analisi Budget — Capitoli</p>
                                    <div v-if="budgetImpacts.length === 0" class="py-6 text-center text-slate-600 text-xs">Nessuna voce ancora</div>
                                    <div v-else class="space-y-3">
                                        <div v-for="impact in budgetImpacts" :key="impact.id" class="space-y-1.5 bg-slate-800/20 rounded-lg p-2.5 border border-slate-700/50">
                                            <div class="flex justify-between items-start">
                                                <span class="text-xs font-bold truncate max-w-[60%]">{{ impact.nome }}</span>
                                                <!-- Coda 157: segno e tono seguono il margine, non il giudizio sul documento (che resta al semaforo). -->
                                                <span class="text-xs font-black shrink-0" :class="{ positivo: 'text-emerald-400', negativo: 'text-rose-400', neutro: 'text-slate-400' }[descriviMargine(impact.delta_cents).tono]">
                                                    {{ euro(impact.delta_cents, descriviMargine(impact.delta_cents).opzioni) }}
                                                </span>
                                            </div>

                                            <div class="h-1.5 bg-white/10 rounded-full overflow-hidden">
                                                <div class="h-full rounded-full transition-all duration-500"
                                                    :class="impact.isOk ? 'bg-emerald-500' : 'bg-rose-500'"
                                                    :style="{ width: Math.min(Math.max((impact.speso_cents / Math.max(impact.residuo_cents, 1)) * 100, 0), 100) + '%' }">
                                                </div>
                                            </div>

                                            <div class="flex justify-between text-[9px] text-slate-500 font-medium">
                                                <span>Usato: {{ euro(impact.speso_cents) }}</span>
                                                <span>Residuo: {{ euro(impact.residuo_cents) }}</span>
                                            </div>

                                            <div v-if="impact.ultimi_movimenti && impact.ultimi_movimenti.length > 0" class="mt-2 pt-2 border-t border-slate-700/50">
                                                <button type="button" @click="toggleHistory(impact.id)" class="flex items-center gap-1.5 text-[9px] font-bold uppercase tracking-wider text-slate-400 hover:text-blue-400 transition-colors w-full">
                                                    <History class="w-3 h-3" />
                                                    <span>{{ impact.ultimi_movimenti.length }} Moviment{{ impact.ultimi_movimenti.length > 1 ? 'i' : 'o' }} recent{{ impact.ultimi_movimenti.length > 1 ? 'i' : 'e' }}</span>
                                                    <ChevronDown class="w-3 h-3 ml-auto transition-transform" :class="expandedHistory[impact.id] ? 'rotate-180' : ''" />
                                                </button>

                                                <div v-if="expandedHistory[impact.id]" class="mt-2 space-y-1.5">
                                                    <div v-for="(storico, sIdx) in impact.ultimi_movimenti" :key="sIdx"
                                                        class="flex items-center justify-between bg-slate-900/50 p-1.5 rounded text-[10px] border border-slate-800">
                                                        <div class="flex flex-col truncate pr-2">
                                                            <span class="text-slate-300 font-semibold truncate">{{ storico.fornitore }}</span>
                                                            <div class="flex items-center gap-1.5">
                                                                <span class="text-slate-500">{{ storico.data }} · {{ storico.documento }}</span>
                                                                <span v-if="storico.is_pregresso" class="text-[8px] font-black uppercase tracking-wider bg-amber-500/20 text-amber-400 px-1.5 py-0.5 rounded">Pregresso</span>
                                                            </div>
                                                        </div>
                                                        <span class="font-bold text-slate-400 shrink-0">{{ euro(storico.importo) }}</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Previsione cassa -->
                                <div class="p-5">
                                    <p class="text-[9px] font-black uppercase tracking-widest text-slate-500 mb-4">Previsione cassa</p>
                                    <div v-if="bankForecast" class="space-y-3">
                                        <div class="space-y-2">
                                            <div class="flex justify-between text-xs">
                                                <span class="text-slate-400">Saldo attuale</span>
                                                <span class="text-white">{{ euro(bankForecast.attuale_cents) }}</span>
                                            </div>
                                            <div v-if="!isNotaCredito" class="flex justify-between text-xs">
                                                <span class="text-slate-400">Uscita prevista</span>
                                                <span class="text-rose-400">- {{ euro(bankForecast.uscita_cents) }}</span>
                                            </div>
                                            <div v-else class="flex justify-between text-xs">
                                                <span class="text-slate-400">Uscita prevista</span>
                                                <span class="text-slate-500 italic">nessuna: si compensa, non si incassa</span>
                                            </div>
                                        </div>
                                        <div class="pt-3 border-t border-slate-700 space-y-1">
                                            <p class="text-[9px] text-slate-500 uppercase font-bold">Saldo post-pagamento</p>
                                            <p class="font-black text-2xl" :class="bankForecast.isRed ? 'text-rose-500' : 'text-emerald-400'">
                                                {{ euro(bankForecast.post_cents) }}
                                            </p>
                                            <div class="h-1.5 bg-white/10 rounded-full overflow-hidden mt-2">
                                                <div class="h-full rounded-full transition-all"
                                                    :class="bankForecast.isRed ? 'bg-rose-500' : 'bg-emerald-500'"
                                                    :style="{ width: Math.min(Math.max((bankForecast.post_cents / Math.max(bankForecast.attuale_cents, 1)) * 100, 0), 100) + '%' }">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div v-else class="py-6 text-center text-slate-600 text-xs">
                                        Seleziona un conto nel pannello sinistro
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <!-- Modale di modifica non consentita (stornata, esercizio chiuso, pregressa, ecc.) — non bypassabile -->
        <Teleport to="body">
            <Transition enter-active-class="transition-all duration-300 ease-out" enter-from-class="opacity-0 scale-95" enter-to-class="opacity-100 scale-100">
                <div v-if="showModificaVietataModal" class="fixed inset-0 bg-slate-900/70 backdrop-blur-sm z-50 flex items-center justify-center p-4">
                    <div class="bg-white dark:bg-slate-900 rounded-3xl shadow-2xl w-full max-w-xl overflow-hidden border border-slate-200 dark:border-slate-800">
                        <div class="bg-gradient-to-br from-slate-50 to-slate-100/50 dark:from-slate-800 dark:to-slate-700/30 px-8 pt-8 pb-6 text-center border-b border-slate-200 dark:border-slate-700">
                            <div class="w-16 h-16 bg-white dark:bg-slate-700 rounded-2xl flex items-center justify-center mx-auto mb-4 shadow-lg border border-slate-200 dark:border-slate-600">
                                <Lock class="w-8 h-8 text-slate-500" />
                            </div>
                            <h3 class="font-black text-slate-800 dark:text-slate-100 text-xl mb-1">Modifica non consentita</h3>
                        </div>

                        <div class="p-8 space-y-5">
                            <div class="flex items-start gap-3 bg-blue-50 dark:bg-blue-950/20 border border-blue-200 dark:border-blue-800/50 rounded-xl p-4">
                                <Info class="w-4 h-4 text-blue-600 dark:text-blue-400 shrink-0 mt-0.5" />
                                <p class="text-[11px] text-blue-700 dark:text-blue-400 leading-relaxed">{{ modificaVietataMsg }}</p>
                            </div>

                            <Button @click="() => { showModificaVietataModal = false; router.visit(route(generateRoute('gestionale.fatture.show'), { condominio: props.condominio.id, fattura: props.fattura.id })); }"
                                class="w-full h-12 rounded-xl bg-slate-700 hover:bg-slate-800 dark:bg-slate-600 dark:hover:bg-slate-500 text-white font-black uppercase tracking-widest text-[11px]">
                                Ho capito — Torna al dettaglio
                            </Button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <!-- Coda 165: il rifiuto della scala sulla nota collegata (o sulla fattura con note collegate), e l'avviso di un
             piano che ha già incassato da confermare. Tutte e due tornano al modulo, senza perdere le modifiche. -->
        <Teleport to="body">
            <div v-if="rifiutoNotaCollegata || avvisoNotaDaConfermare" class="fixed inset-0 bg-slate-900/70 backdrop-blur-sm z-50 flex items-center justify-center p-4">
                <div class="bg-white dark:bg-slate-900 rounded-3xl shadow-2xl w-full max-w-xl overflow-hidden border border-slate-200 dark:border-slate-800">
                    <div class="px-8 pt-8 pb-4 border-b border-slate-200 dark:border-slate-700">
                        <h3 class="font-black text-slate-800 dark:text-slate-100 text-xl">
                            {{ rifiutoNotaCollegata ? 'La modifica non si può salvare' : 'Il piano rate resta com\'è' }}
                        </h3>
                    </div>
                    <div class="p-8 space-y-5">
                        <p class="text-sm leading-relaxed" :class="rifiutoNotaCollegata ? 'text-rose-700 dark:text-rose-400' : 'text-red-800 dark:text-red-300'">
                            {{ rifiutoNotaCollegata ?? avvisoNotaDaConfermare }}
                        </p>
                        <div class="flex flex-col gap-3">
                            <Button v-if="avvisoNotaDaConfermare && !rifiutoNotaCollegata" @click="confermaAvvisoESalva" :disabled="form.processing"
                                class="w-full h-12 rounded-xl bg-red-600 hover:bg-red-700 text-white font-black uppercase tracking-widest text-[11px]">
                                Ho letto: salvo la nota
                            </Button>
                            <Button variant="ghost" @click="() => { rifiutoNotaCollegata = null; avvisoNotaDaConfermare = null; }"
                                class="w-full h-12 rounded-xl font-bold text-slate-500 hover:text-slate-800 dark:hover:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800">
                                Torno al modulo
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modale di presa d'atto sforo — non chiede una motivazione (che non verrebbe
             registrata): dichiara cosa NON accadrà e chiede una conferma consapevole -->
        <Teleport to="body">
            <Transition enter-active-class="transition-all duration-300 ease-out" enter-from-class="opacity-0 scale-95" enter-to-class="opacity-100 scale-100">
                <div v-if="showPresaAttoSforoModal" class="fixed inset-0 bg-slate-900/70 backdrop-blur-sm z-50 flex items-center justify-center p-4">
                    <div class="bg-white dark:bg-slate-900 rounded-3xl shadow-2xl w-full max-w-xl overflow-hidden border border-slate-200 dark:border-slate-800">
                        <div class="bg-gradient-to-br from-rose-50 to-rose-100/50 dark:from-rose-950/40 dark:to-rose-900/20 px-8 pt-8 pb-6 text-center border-b border-rose-200 dark:border-rose-900/50">
                            <div class="w-16 h-16 bg-white dark:bg-slate-800 rounded-2xl flex items-center justify-center mx-auto mb-4 shadow-lg border border-rose-200 dark:border-rose-900/50">
                                <AlertOctagon class="w-8 h-8 text-rose-500" />
                            </div>
                            <h3 class="font-black text-slate-800 dark:text-slate-100 text-xl mb-1">Salvataggio oltre budget</h3>
                            <p class="text-sm text-slate-500 dark:text-slate-400">
                                Questa modifica porta il capitolo di spesa oltre il budget di
                                <span class="font-black text-rose-600 dark:text-rose-400">{{ euro(sforoBudgetTotaleCents) }}</span>.
                            </p>
                        </div>

                        <div class="p-8 space-y-5">
                            <div class="flex items-start gap-3 bg-rose-50 dark:bg-rose-950/20 border border-rose-200 dark:border-rose-800/50 rounded-xl p-4">
                                <TriangleAlert class="w-4 h-4 text-rose-600 dark:text-rose-400 shrink-0 mt-0.5" />
                                <p class="text-[11px] text-rose-700 dark:text-rose-400 leading-relaxed">
                                    In modifica lo sforo <strong>non può essere motivato</strong>: salvando non verrà
                                    registrata alcuna motivazione né copertura, la fattura resterà "approvata" e
                                    <strong>non comparirà nel cruscotto sforamenti</strong>. Per motivare lo sforo e
                                    pianificare una copertura occorre stornare la fattura e registrarla di nuovo.
                                </p>
                            </div>

                            <div class="flex flex-col gap-3">
                                <Button @click="confermaPresaAttoSforo" :disabled="form.processing"
                                    class="w-full h-12 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-black uppercase tracking-widest text-[11px] shadow-lg shadow-rose-600/20">
                                    Prendo atto e salvo comunque
                                </Button>
                                <Button variant="ghost" @click="showPresaAttoSforoModal = false"
                                    class="w-full h-12 rounded-xl font-bold text-slate-500 hover:text-slate-800 dark:hover:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800">
                                    Annulla — torno a correggere
                                </Button>
                            </div>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <!-- Modale di successo -->
        <Teleport to="body">
            <div v-if="showSuccessModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4 transition-all">
                <div class="bg-white dark:bg-slate-900 rounded-3xl shadow-2xl w-full max-w-sm overflow-hidden text-center p-8 border border-slate-200 dark:border-slate-800 transform scale-100">

                    <div class="w-20 h-20 bg-emerald-50 dark:bg-emerald-900/30 rounded-full flex items-center justify-center mx-auto mb-5 border-4 border-emerald-100 dark:border-emerald-900/50">
                        <CheckCircle class="w-10 h-10 text-emerald-500" />
                    </div>

                    <h3 class="font-black text-slate-800 dark:text-slate-100 text-xl mb-2">Operazione completata</h3>
                    <p class="text-sm text-slate-500 dark:text-slate-400 mb-8 leading-relaxed">
                        Il documento e le coperture contabili sono stati registrati e bilanciati correttamente.
                    </p>

                    <div class="flex flex-col gap-3">
                        <!--
                            Il reset avviene qui, al click esplicito dell'utente,
                            non in onSuccess: il comportamento è più leggibile e prevedibile.
                        -->
                        <Button
                            @click="() => { form.reset(); showSuccessModal = false; }"
                            class="w-full h-12 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black uppercase tracking-widest text-[11px] shadow-lg shadow-emerald-600/20 transition-all">
                            Registra un'altra fattura
                        </Button>

                        <Button
                            variant="ghost"
                            @click="router.visit(route(generateRoute('gestionale.fatture.index'), { condominio: props.condominio.id }))"
                            class="w-full h-12 rounded-xl font-bold text-slate-500 hover:text-slate-800 dark:hover:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-all">
                            Torna all'elenco fatture
                        </Button>
                    </div>
                </div>
            </div>
        </Teleport>

        <FatturaRegistrazioneGuide v-model:open="showGuideCompleta" />
    </GestionaleLayout>
</template>

<style src="vue-select/dist/vue-select.css"></style>

<style>
.vs__dropdown-menu {
    z-index: 9999 !important;
    position: absolute !important;
    background: white !important;
    box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.1) !important;
}

.dark .vs__dropdown-menu {
    background: #1e293b !important;
    border: 1px solid #334155;
}

.lg\:col-span-8 {
    position: relative;
    z-index: 1;
}
</style>

<!-- `scoped` e' deliberato: `.style-chooser` e' usata anche da altre pagine, e un
     blocco non incapsulato verrebbe iniettato globalmente non appena questo
     componente viene importato, andando a toccarle. -->
<style scoped>
/* Le etichette dei capitoli qui sono lunghe (fornitore + descrizione dell'intervento)
   e sfondavano il bordo del campo, finendo sotto le icone di cancellazione e apertura.
   `min-width: 0` e' la chiave: senza, un figlio flex non puo' rimpicciolirsi sotto la
   propria larghezza naturale e `text-overflow: ellipsis` non ha alcun effetto.
   Nessuna metrica viene toccata: altezza, raggio e spaziature restano quelle di
   vue-select, identiche ai menu della colonna di sinistra. */
:deep(.style-chooser .vs__selected-options) {
    min-width: 0;
    overflow: hidden;
    flex-wrap: nowrap;
}

:deep(.style-chooser .vs__selected) {
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* Le icone non devono mai finire coperte dall'etichetta. */
:deep(.style-chooser .vs__actions) {
    flex: 0 0 auto;
}
</style>