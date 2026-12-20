<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'elenco degli inviti a card (decisioni 949 e 950), sul modello dell'elenco dei fornitori.
 *
 * - La cornice è quella comune della sezione (`layouts/utenti/Layout.vue`): «‹ Impostazioni», «Nuovo invito», «Guida», le
 *   schede con i numeri e il messaggio dell'ultima azione.
 * - Le 4 card: «Tutti», «Non accettati», «Scaduti», «Accettati» (una alla volta; il secondo clic torna a «Tutti»).
 * - La barra: ricerca per email, «Tutti i condomini» (quelli nominati dagli inviti), il conto e l'ordine.
 * - Ogni invito è una `CardInvito`; il menu «…» ha «Rinnova» per uno scaduto ed «Elimina», con la conferma.
 * - La selezione (decisione 994): la casella davanti alla ricerca sceglie gli inviti della pagina; con qualcosa di scelto la
 *   barra delle azioni prende il posto dei filtri, con «Rinnova» (solo se c'è uno scaduto) ed «Elimina», tutte e due con la
 *   conferma.
 * - Col portale dei condòmini spento (`portale`, da `PortaleCondomini::perLaPagina()`) «Nuovo invito» non c'è e sopra i
 *   numeri c'è la riga che dice perché (`RigaDelPortaleSpento`): il server non manda gli inviti (`InvitoController::store`).
 *   «Rinnova» in blocco resta, ma la sua finestra non lo promette: dice che gli scaduti restano come sono, con la stessa
 *   riga del server, e la conferma è spenta (`InvitiInBloccoController::rinnova` non ne rinnova nessuno; D4 della tappa 16
 *   della 1.13.0-beta.5).
 *
 * Il server manda tutti gli inviti in una volta (`InvitoController::index`): filtri, ordine e pagine si fanno qui
 * (`lib/inviti/elencoInviti.ts`), e la barra delle pagine compare solo quando gli inviti non stanno in una.
 *
 * «Nuovo invito», «Rinnova», «Elimina» e la selezione chiedono «Crea utenti», come il server (`InvitoController`,
 * `RinnovoInvitoController`, `InvitiInBloccoController`): chi ha solo «Visualizza utenti» legge l'elenco e basta.
 */
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Mail, Search, Send, X } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import BarraPaginazioneElenco, { type MetaPaginazioneElenco } from '@/components/BarraPaginazioneElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import AzioniInBloccoInviti from '@/components/inviti/AzioniInBloccoInviti.vue';
import CardInvito from '@/components/inviti/CardInvito.vue';
import CassettoEsitoInvio from '@/components/inviti/CassettoEsitoInvio.vue';
import RigaEsitoInvio from '@/components/inviti/RigaEsitoInvio.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import BarraSceltaElenco from '@/components/moderazione/BarraSceltaElenco.vue';
import CasellaTuttiElenco from '@/components/moderazione/CasellaTuttiElenco.vue';
import RigaDelPortaleSpento, { type StatoDelPortale } from '@/components/portale/RigaDelPortaleSpento.vue';
import { usePermission } from '@/composables/permissions';
import { useConfermaEliminazione } from '@/composables/useConfermaEliminazione';
import { useSceltaElenco } from '@/composables/useSceltaElenco';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import UtentiLayout from '@/layouts/utenti/Layout.vue';
import {
    condominiDegliInviti,
    contaPerStato,
    filtraInviti,
    ordinaInviti,
    type FiltroStatoInvito,
    type InvitoDellElenco,
    type OrdineInviti,
} from '@/lib/inviti/elencoInviti';
import type { EsitoInvio as DatiEsitoInvio } from '@/lib/inviti/esitoInvio';
import { invitiDaRinnovare } from '@/lib/inviti/invitiInBlocco';
import { statoInvito } from '@/lib/inviti/statoInvito';
import type { Flash } from '@/types/flash';

// Col portale dei condòmini spento, al posto di «Nuovo invito» la riga che dice perché, con il collegamento all'interruttore.
const props = defineProps<{
    inviti: InvitoDellElenco[] | { data?: InvitoDellElenco[] };
    portale?: StatoDelPortale | null;
}>();

const page = usePage<{ flash?: { message?: Flash; inviti_esito?: DatiEsitoInvio | null } }>();

// L'esito dell'ultimo invio, indirizzo per indirizzo (Coda 945, decisioni 991, 992 e 994), al posto del riquadro del messaggio:
// una riga sopra l'elenco, sotto i filtri come il messaggio (decisione 1349), che si chiude con la × e, se qualcuno è rimasto
// fuori, un cassetto che si apre da solo; chiuso il cassetto, «Vedi com'è andata» nella riga lo riapre.
const esito = computed(() => page.props.flash?.inviti_esito ?? null);
// Il messaggio dell'ultima azione, quando non c'è l'esito di un invio: lo mostra la pagina, non il layout delle schede.
const flashMessage = computed(() => page.props.flash?.message);
const conFuori = computed(() => (esito.value?.fuori.length ?? 0) > 0);
const cassettoAperto = ref(false);
const rigaChiusa = ref(false);
watch(
    esito,
    (nuovo) => {
        rigaChiusa.value = false;
        cassettoAperto.value = (nuovo?.fuori.length ?? 0) > 0;
    },
    { immediate: true },
);
const { hasPermission } = usePermission();
const puoInvitare = computed(() => hasPermission([Permission.CREATE_USERS]));
const portaleSpento = computed(() => props.portale?.acceso === false);

/** Gli inviti arrivano come elenco; per sicurezza anche dentro `data`. */
const tutti = computed<InvitoDellElenco[]>(() => (Array.isArray(props.inviti) ? props.inviti : (props.inviti?.data ?? [])));

// Lo stato si decide una volta per visita: un invito che scade mentre la pagina è aperta cambia card al prossimo caricamento.
const adesso = new Date();

// ── Le 4 card dei numeri ─────────────────────────────────────────────────────────────────────────────────────────
const cardAttiva = ref<FiltroStatoInvito>('tutti');
const conteggi = computed(() => contaPerStato(tutti.value, adesso));

const cardRiepilogo = computed(() => [
    { chiave: 'tutti' as const, etichetta: 'Tutti', pallino: 'bg-foreground', numero: conteggi.value.tutti, predefinita: true },
    { chiave: 'in_attesa' as const, etichetta: 'Non accettati', pallino: 'bg-amber-500', numero: conteggi.value.in_attesa, predefinita: false },
    { chiave: 'scaduto' as const, etichetta: 'Scaduti', pallino: 'bg-red-500', numero: conteggi.value.scaduto, predefinita: false },
    { chiave: 'accettato' as const, etichetta: 'Accettati', pallino: 'bg-emerald-500', numero: conteggi.value.accettato, predefinita: false },
]);

function scegliCard(chiave: FiltroStatoInvito): void {
    cardAttiva.value = chiave === 'tutti' || cardAttiva.value === chiave ? 'tutti' : chiave;
}

// ── Ricerca, condominio, ordine ──────────────────────────────────────────────────────────────────────────────────
const ricerca = ref('');
const condominioScelto = ref<string | null>(null);
const ordine = ref<OrdineInviti>('recenti');

const opzioniCondomini = computed<OpzioneFiltroSelect[]>(() =>
    condominiDegliInviti(tutti.value).map((c) => ({ value: c.chiave, label: c.nome, nota: String(c.inviti) })),
);

const opzioniOrdine: OpzioneFiltroSelect[] = [
    { value: 'recenti', label: 'Più recenti' },
    { value: 'meno_recenti', label: 'Meno recenti' },
    { value: 'email', label: 'Email (A–Z)' },
];

function cambiaOrdine(valore: string | null): void {
    ordine.value = valore === 'meno_recenti' || valore === 'email' ? valore : 'recenti';
}

const haFiltriAttivi = computed(() => ricerca.value.trim() !== '' || condominioScelto.value !== null || cardAttiva.value !== 'tutti');

const filtrati = computed(() =>
    ordinaInviti(
        filtraInviti(tutti.value, { stato: cardAttiva.value, ricerca: ricerca.value, condominio: condominioScelto.value }, adesso),
        ordine.value,
    ),
);

const etichettaConteggio = computed(() => (filtrati.value.length === 1 ? '1 invito' : `${filtrati.value.length} inviti`));

// ── Le pagine, solo quando servono ───────────────────────────────────────────────────────────────────────────────
const righePerPagina = ref(15);
const paginaCorrente = ref(1);

watch([cardAttiva, ricerca, condominioScelto, ordine], () => {
    paginaCorrente.value = 1;
});

const ultimaPagina = computed(() => Math.max(1, Math.ceil(filtrati.value.length / righePerPagina.value)));
const paginaMostrata = computed(() => Math.min(paginaCorrente.value, ultimaPagina.value));

const meta = computed<MetaPaginazioneElenco>(() => ({
    current_page: paginaMostrata.value,
    per_page: righePerPagina.value,
    last_page: ultimaPagina.value,
    total: filtrati.value.length,
}));

const mostraPaginazione = computed(() => filtrati.value.length > righePerPagina.value);

const visibili = computed(() => {
    const inizio = (paginaMostrata.value - 1) * righePerPagina.value;

    return filtrati.value.slice(inizio, inizio + righePerPagina.value);
});

function cambiaRighe(righe: number): void {
    righePerPagina.value = righe;
    paginaCorrente.value = 1;
}

// ── La selezione e le azioni in blocco (decisione 994) ───────────────────────────────────────────────────────────
// Si scelgono gli inviti della pagina: cambiare pagina o filtro svuota la selezione (`useSceltaElenco`).
const PROPS_DOPO_AZIONE = ['inviti', 'schede', 'flash'];
const { scelti, scelte, inCorso: azioneInCorso, scelto, alterna, tutti: scegliTutti, nessuno, invia } = useSceltaElenco(() => visibili.value);

// L'azione scelta e la finestra aperta sono due cose: il pulsante della conferma (`AlertDialogAction`) chiude la finestra
// **prima** di confermare, e se chiuderla cancellasse l'azione la richiesta partirebbe per quella sbagliata.
const azioneInBlocco = ref<'elimina' | 'rinnova'>('elimina');
const confermaInBloccoAperta = ref(false);

function chiediInBlocco(azione: 'elimina' | 'rinnova'): void {
    azioneInBlocco.value = azione;
    confermaInBloccoAperta.value = true;
}

const quantiDaRinnovare = computed(() => invitiDaRinnovare(scelte.value, adesso).length);

const testoConferma = computed(() => {
    const quanti = scelti.value.length;

    if (azioneInBlocco.value === 'rinnova' && portaleSpento.value) {
        // Col portale spento il server non ne rinnova nessuno: la finestra lo dice prima, con la sua riga, e non lo chiede.
        const daRinnovare = quantiDaRinnovare.value;

        return {
            titolo: daRinnovare === 1 ? 'L’invito scaduto resta com’è' : `I ${daRinnovare} inviti scaduti restano come sono`,
            descrizione: props.portale?.riga ?? '',
            pulsante: 'Rinnova',
            nessuno: true,
        };
    }

    if (azioneInBlocco.value === 'rinnova') {
        const daRinnovare = quantiDaRinnovare.value;
        const restano = quanti - daRinnovare;
        const dove = daRinnovare === 1 ? "All'indirizzo" : 'A ogni indirizzo';
        const altri =
            restano === 0 ? '' : restano === 1 ? ' Uno dei selezionati resta com’è: non è scaduto.' : ` ${restano} dei selezionati restano come sono: non sono scaduti.`;

        return {
            titolo: daRinnovare === 1 ? "Rinnovare l'invito scaduto?" : `Rinnovare ${daRinnovare} inviti scaduti?`,
            descrizione: `${dove} parte un invito nuovo, che vale tre giorni; il link della mail di prima non varrà più.${altri}`,
            pulsante: 'Rinnova',
            nessuno: false,
        };
    }

    return {
        titolo: quanti === 1 ? "Eliminare l'invito selezionato?" : `Eliminare ${quanti} inviti?`,
        descrizione:
            quanti === 1
                ? 'Il link nella mail non varrà più. Se la persona si è già registrata, il suo accesso resta.'
                : 'I link nelle loro mail non varranno più. Chi si è già registrato tiene il suo accesso.',
        pulsante: 'Elimina',
        nessuno: false,
    };
});

function confermaAzioneInBlocco(): void {
    const rotta = azioneInBlocco.value === 'rinnova' ? 'inviti.rinnova-in-blocco' : 'inviti.elimina-in-blocco';
    const allaFine = () => {
        confermaInBloccoAperta.value = false;
    };
    invia(route(rotta), {}, { only: PROPS_DOPO_AZIONE, tag: 'inviti-elenco', svuota: true, allaFine });
}

// ── Rinnovare dalla card (decisione 994) ─────────────────────────────────────────────────────────────────────────
function rinnova(invito: InvitoDellElenco): void {
    router.post(route('inviti.rinnova', { inviti: invito.id }), {}, { preserveScroll: true });
}

// ── Eliminare ────────────────────────────────────────────────────────────────────────────────────────────────────
const eliminazione = useConfermaEliminazione<InvitoDellElenco>();

const titoloEliminazione = computed(() =>
    eliminazione.daEliminare.value ? `Eliminare l'invito a ${eliminazione.daEliminare.value.email}?` : "Eliminare l'invito?",
);

// Un invito accettato ha già fatto il suo lavoro: dirlo, invece di annunciare un link che non serve più.
const testoEliminazione = computed(() => {
    const invito = eliminazione.daEliminare.value;
    if (invito && statoInvito(invito.accepted_at, invito.expires_at, adesso) === 'accettato') {
        return 'La persona si è già registrata e il suo accesso resta. Se non ha ancora completato i suoi dati, non riceverà più i condomini dell\'invito.';
    }

    return 'Il link nella mail non varrà più: per far registrare questa persona servirà un nuovo invito.';
});

function confermaEliminazione(): void {
    eliminazione.conferma((invito) => {
        router.delete(route('inviti.destroy', { inviti: invito.id }), {
            preserveScroll: true,
            onFinish: () => eliminazione.conclusa(),
        });
    });
}

// Il messaggio dell'ultima azione sta sopra l'elenco: dopo un'eliminazione in fondo all'elenco si torna su a leggerlo.
watch(
    () => page.props.flash?.message,
    (nuovo) => {
        if (nuovo) window.scrollTo({ top: 0, behavior: 'smooth' });
    },
);
</script>

<template>
    <Head title="Inviti" />

    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <UtentiLayout titolo="Inviti">
            <template #azioni>
                <Link
                    v-if="puoInvitare && !portaleSpento"
                    :href="route('inviti.create')"
                    data-azione="nuovo-invito"
                    class="inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                >
                    <Send class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Nuovo invito</span>
                </Link>
            </template>

            <RigaDelPortaleSpento v-if="portaleSpento && props.portale" :portale="props.portale" />

            <!-- Le 4 card dei numeri -->
            <div
                v-if="conteggi.tutti > 0"
                data-card-riepilogo="inviti"
                role="group"
                aria-label="Filtri rapidi degli inviti"
                class="grid grid-cols-2 gap-2.5 sm:grid-cols-4 sm:gap-3"
            >
                <button
                    v-for="card in cardRiepilogo"
                    :key="card.chiave"
                    type="button"
                    :data-card-filtro="card.chiave"
                    :aria-pressed="cardAttiva === card.chiave ? 'true' : 'false'"
                    class="flex cursor-pointer items-start justify-between gap-2 rounded-xl border bg-card px-3.5 py-2.5 text-left shadow-2xs transition-all hover:bg-muted/35 sm:px-4 sm:py-3"
                    :class="cardAttiva === card.chiave ? 'border-foreground ring-1 ring-foreground' : 'border-border'"
                    @click="scegliCard(card.chiave)"
                >
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 text-xs leading-snug font-medium text-muted-foreground">
                            <span class="size-2 shrink-0 rounded-full" :class="card.pallino" aria-hidden="true" />
                            <span>{{ card.etichetta }}</span>
                        </div>
                        <div
                            class="mt-1 text-xl font-bold tracking-tight tabular-nums sm:text-2xl"
                            :class="card.numero === 0 && !card.predefinita ? 'text-muted-foreground' : 'text-foreground'"
                        >
                            {{ card.numero }}
                        </div>
                    </div>
                    <span
                        v-if="cardAttiva === card.chiave && !card.predefinita"
                        class="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-md bg-neutral-950 text-white dark:bg-white dark:text-neutral-950"
                        aria-hidden="true"
                    >
                        <X class="size-3" />
                    </span>
                </button>
            </div>

            <!-- La barra: ricerca, condominio, conto e ordine -->
            <div data-card-ricerca class="rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
                <!-- La selezione (decisione 994): con qualcosa di scelto le azioni prendono il posto dei filtri -->
                <BarraSceltaElenco v-if="scelti.length > 0" :scelti="scelti.length" :righe="visibili.length" @tutti="scegliTutti" @nessuno="nessuno">
                    <AzioniInBloccoInviti
                        :scelte="scelte"
                        :in-corso="azioneInCorso"
                        :adesso="adesso"
                        @rinnova="chiediInBlocco('rinnova')"
                        @elimina="chiediInBlocco('elimina')"
                    />
                </BarraSceltaElenco>
                <div v-else class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                        <div class="flex w-full items-center gap-2 sm:max-w-[290px] sm:flex-1">
                            <CasellaTuttiElenco v-if="puoInvitare" :scelti="scelti.length" :righe="visibili.length" @tutti="scegliTutti" @nessuno="nessuno" />
                            <div class="relative min-w-0 flex-1">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <input
                                    v-model="ricerca"
                                    type="text"
                                    autocomplete="off"
                                    data-campo="cerca-inviti"
                                    placeholder="Cerca per email…"
                                    aria-label="Cerca gli inviti per email"
                                    class="h-8 w-full rounded-md border border-border bg-card pr-8 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                />
                                <button
                                    v-if="ricerca"
                                    type="button"
                                    data-azione="azzera-ricerca"
                                    title="Azzera ricerca"
                                    aria-label="Azzera ricerca"
                                    class="absolute top-1/2 right-1.5 inline-flex size-5 -translate-y-1/2 cursor-pointer items-center justify-center rounded text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                    @click="ricerca = ''"
                                >
                                    <X class="size-3.5" aria-hidden="true" />
                                </button>
                            </div>
                        </div>

                        <div data-filtro-condomini class="w-full sm:w-[190px]">
                            <MenuFiltroSelect
                                :model-value="condominioScelto"
                                :options="opzioniCondomini"
                                placeholder="Tutti i condomini"
                                placeholder-ricerca="Cerca condominio…"
                                testo-vuoto="Nessun condominio negli inviti"
                                aria-label="Filtra gli inviti per condominio"
                                @update:model-value="condominioScelto = $event"
                            />
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2.5 sm:flex-nowrap sm:justify-end sm:gap-3">
                        <span data-conteggio-inviti class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">
                            {{ etichettaConteggio }}
                        </span>
                        <div data-ordine-inviti class="w-[195px] max-w-full shrink-0">
                            <MenuFiltroSelect
                                :model-value="ordine"
                                :options="opzioniOrdine"
                                placeholder="Ordina elenco"
                                aria-label="Ordina gli inviti"
                                :searchable="false"
                                :clearable="false"
                                compatto
                                @update:model-value="cambiaOrdine"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Il messaggio dell'ultima azione: sotto i filtri, subito sopra l'elenco; dopo un invio, al suo posto la riga dell'esito -->
            <RigaEsitoInvio v-if="esito && !rigaChiusa" :esito="esito" @chiudi="rigaChiusa = true" @apri="cassettoAperto = true" />
            <div v-else-if="!esito && flashMessage">
                <Alert :message="flashMessage.message" :type="flashMessage.type" />
            </div>

            <!-- Le card degli inviti, oppure lo stato vuoto -->
            <div v-if="visibili.length > 0" class="space-y-3">
                <CardInvito
                    v-for="invito in visibili"
                    :key="invito.id"
                    :invito="invito"
                    :adesso="adesso"
                    :puo-eliminare="puoInvitare"
                    :scelto="scelto(invito)"
                    @elimina="eliminazione.chiedi"
                    @rinnova="rinnova"
                    @scegli="alterna"
                />
            </div>

            <div v-else data-stato-vuoto class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs">
                <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                    <Search v-if="haFiltriAttivi" class="size-5" aria-hidden="true" />
                    <Mail v-else class="size-5" aria-hidden="true" />
                </div>
                <h2 class="text-sm font-semibold text-foreground">
                    {{ haFiltriAttivi ? 'Nessun invito trovato con questa ricerca' : 'Nessun invito mandato' }}
                </h2>
                <p v-if="haFiltriAttivi" class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
                    Prova a cambiare l'indirizzo cercato oppure togli il condominio e la card scelti.
                </p>
                <p v-else-if="puoInvitare && !portaleSpento" class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
                    Usa il pulsante «Nuovo invito» in alto per invitare qualcuno a registrarsi.
                </p>
            </div>

            <BarraPaginazioneElenco
                v-if="mostraPaginazione"
                :meta="meta"
                aria-label="Paginazione inviti"
                @cambia-pagina="paginaCorrente = $event"
                @cambia-righe="cambiaRighe"
            />
        </UtentiLayout>

        <CassettoEsitoInvio v-if="esito && conFuori" v-model:open="cassettoAperto" :esito="esito" />

        <ConfirmDialog
            :model-value="eliminazione.confermaAperta.value"
            :title="titoloEliminazione"
            :description="testoEliminazione"
            confirm-text="Elimina"
            cancel-text="Annulla"
            variant="destructive"
            :loading="eliminazione.inCorso.value"
            @update:model-value="eliminazione.suCambioApertura"
            @confirm="confermaEliminazione"
        />

        <ConfirmDialog
            v-model="confermaInBloccoAperta"
            :title="testoConferma.titolo"
            :description="testoConferma.descrizione"
            :confirm-text="testoConferma.pulsante"
            :cancel-text="testoConferma.nessuno ? 'Chiudi' : 'Annulla'"
            :variant="azioneInBlocco === 'elimina' ? 'destructive' : 'default'"
            :loading="azioneInCorso"
            :disabled="testoConferma.nessuno"
            @confirm="confermaAzioneInBlocco"
        />
    </AppLayout>
</template>
