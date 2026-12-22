<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, type Component } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { AlertCircle, ArrowRight, CalendarClock, Folders, Inbox, Megaphone, Tags } from 'lucide-vue-next';
import EventDetailsDialog from '@/components/eventi/EventDetailsDialog.vue';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import { BARRA_SCHEDE, classiNumeroScheda, classiScheda } from '@/lib/dashboard/barraSchede';
import { statoNonUscita } from '@/lib/pubblicazione';
import type { Comunicazione } from '@/types/comunicazioni';
import type { Documento } from '@/types/documenti';
import type { Evento } from '@/types/eventi';
import type { Segnalazione } from '@/types/segnalazioni';
import { vSfumaAiBordi } from '@/lib/sfumaAiBordi';

type TabAttivita = 'tutte' | 'segnalazioni' | 'comunicazioni' | 'documenti' | 'agenda';
type TipoAttivita = Exclude<TabAttivita, 'tutte'>;

interface VoceAttivita {
    chiave: string;
    tipo: TipoAttivita;
    tipoLabel: string;
    stato: string;
    titolo: string;
    condominio: string;
    dettaglio: string;
    icona: Component;
    href?: string;
    download?: boolean;
    evento?: Evento;
}

const props = defineProps<{
    segnalazioni?: Segnalazione[];
    comunicazioni?: Comunicazione[];
    documenti?: Documento[];
    eventi?: {
        total: number;
        data: Evento[];
    };
}>();

const { generateRoute, hasPermission } = usePermission();

const attivitaTab = ref<TabAttivita>('tutte');
const eventoAperto = ref<Evento | null>(null);
const dialogEventoAperto = ref(false);

function maiuscolaIniziale(testo: string): string {
    if (!testo) {
        return '';
    }

    return testo.charAt(0).toUpperCase() + testo.slice(1);
}

function formatDimensione(bytes?: number): string {
    if (!bytes || bytes <= 0) {
        return '';
    }
    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toFixed(1).replace('.', ',')} MB`;
    }

    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

function nomeCondomini(lista?: Array<{ nome?: string }>): string {
    if (!lista || lista.length === 0) {
        return '';
    }
    const primo = lista[0]?.nome ?? '';
    if (!primo) {
        return '';
    }

    return lista.length > 1 ? `${primo} +${lista.length - 1}` : primo;
}

const puoSegnalazioni = computed(() => hasPermission([Permission.VIEW_SEGNALAZIONI]) && props.segnalazioni !== undefined);
const puoComunicazioni = computed(() => hasPermission([Permission.VIEW_COMUNICAZIONI]) && props.comunicazioni !== undefined);
const puoDocumenti = computed(() => hasPermission([Permission.VIEW_ARCHIVE_DOCUMENTS]) && props.documenti !== undefined);
const puoAgenda = computed(() => hasPermission([Permission.VIEW_EVENTS]) && props.eventi !== undefined);

const vociSegnalazioni = computed<VoceAttivita[]>(() => {
    if (!puoSegnalazioni.value || !props.segnalazioni) {
        return [];
    }

    return props.segnalazioni.map((s) => {
        const autore = s.created_by?.user?.name;
        const parti = [autore ? `Inviata da ${autore}` : 'Segnalazione', s.created_at].filter(Boolean);

        return {
            chiave: `seg-${s.id}`,
            tipo: 'segnalazioni',
            tipoLabel: 'Segnalazione',
            stato: maiuscolaIniziale(s.stato || 'aperta'),
            titolo: s.subject,
            condominio: s.condominio?.full?.nome || s.condominio?.option?.label || '',
            dettaglio: parti.join(' · '),
            icona: Tags,
            href: route(generateRoute('segnalazioni.show'), { id: s.id }),
        };
    });
});

const vociComunicazioni = computed<VoceAttivita[]>(() => {
    if (!puoComunicazioni.value || !props.comunicazioni) {
        return [];
    }

    return props.comunicazioni.map((c) => {
        const autore = c.created_by?.user?.name;
        // Lo stato come lo dice l'elenco della bacheca (`statoNonUscita`): «Bozza» se non è pubblicata, «Da approvare» se aspetta
        // l'approvazione. Prima guardava solo `is_published` e diceva «Pubblicata in bacheca da …» anche per una da approvare (Coda 1156).
        const nonUscita = statoNonUscita('comunicazioni', c.is_published, c.is_approved);
        const daApprovare = nonUscita?.chiave === 'comunicazioni.publication.pending';
        const stato = c.data_programmata ? 'Programmata' : nonUscita === null ? 'Pubblicata' : daApprovare ? 'Da approvare' : 'Bozza';
        const azione = c.data_programmata
            ? 'In pubblicazione'
            : nonUscita === null
              ? autore ? `Pubblicata in bacheca da ${autore}` : 'Pubblicata in bacheca'
              : daApprovare
                ? autore ? `Scritta da ${autore}, da approvare` : 'Da approvare'
                : autore ? `Bozza di ${autore}` : 'Bozza';
        const tempo = c.pubblicata_il || c.created_at;

        return {
            chiave: `com-${c.id}`,
            tipo: 'comunicazioni',
            tipoLabel: 'Comunicazione',
            stato,
            titolo: c.subject,
            condominio: nomeCondomini(c.condomini?.full),
            dettaglio: [azione, tempo].filter(Boolean).join(' · '),
            icona: Megaphone,
            href: route(generateRoute('comunicazioni.show'), { id: c.id }),
        };
    });
});

const vociDocumenti = computed<VoceAttivita[]>(() => {
    if (!puoDocumenti.value || !props.documenti) {
        return [];
    }

    return props.documenti.map((d) => {
        const tipoFile = d.mime_type || 'File';
        const dim = formatDimensione(d.file_size);
        const stato = dim ? `${tipoFile} · ${dim}` : tipoFile;

        return {
            chiave: `doc-${d.id}`,
            tipo: 'documenti',
            tipoLabel: 'Documento',
            stato,
            titolo: d.name,
            condominio: nomeCondomini(d.condomini?.full),
            dettaglio: ['Caricato in archivio', d.created_at].filter(Boolean).join(' · '),
            icona: Folders,
            href: route(generateRoute('documenti.download'), { id: d.id }),
            download: true,
        };
    });
});

const vociAgenda = computed<VoceAttivita[]>(() => {
    if (!puoAgenda.value || !props.eventi) {
        return [];
    }

    return props.eventi.data.map((e) => {
        const dataBadge = e.occurs_at ? e.occurs_at.split(' ')[0] : 'Agenda';
        const condominio = (e.meta?.condominio_nome as string | undefined) || nomeCondomini(e.condomini);
        const categoria = e.categoria?.name;
        const dettaglio = [categoria ? `${categoria} in agenda` : 'Appuntamento in agenda', e.occurs_at]
            .filter(Boolean)
            .join(' · ');

        return {
            chiave: `ev-${e.id}-${e.occurrence_index ?? 0}`,
            tipo: 'agenda',
            tipoLabel: 'Agenda',
            stato: dataBadge,
            titolo: e.title,
            condominio,
            dettaglio,
            icona: CalendarClock,
            evento: e,
        };
    });
});

const poolUnificato = computed<VoceAttivita[]>(() => {
    const gruppi = [vociSegnalazioni.value, vociComunicazioni.value, vociDocumenti.value, vociAgenda.value];
    const maxLen = Math.max(...gruppi.map((g) => g.length), 0);
    const ordinate: VoceAttivita[] = [];

    for (let i = 0; i < maxLen; i += 1) {
        for (const gruppo of gruppi) {
            if (gruppo[i]) {
                ordinate.push(gruppo[i]);
            }
        }
    }

    return ordinate;
});

const vociVisibili = computed<VoceAttivita[]>(() => {
    if (attivitaTab.value === 'segnalazioni') {
        return vociSegnalazioni.value;
    }
    if (attivitaTab.value === 'comunicazioni') {
        return vociComunicazioni.value;
    }
    if (attivitaTab.value === 'documenti') {
        return vociDocumenti.value;
    }
    if (attivitaTab.value === 'agenda') {
        return vociAgenda.value;
    }

    return poolUnificato.value.slice(0, 5);
});

const messaggioPermessoMancante = computed<string | null>(() => {
    if (attivitaTab.value === 'segnalazioni' && !puoSegnalazioni.value) {
        return trans('segnalazioni.dialogs.no_view_permission');
    }
    if (attivitaTab.value === 'comunicazioni' && !puoComunicazioni.value) {
        return trans('comunicazioni.dialogs.no_view_permission');
    }
    if (attivitaTab.value === 'documenti' && !puoDocumenti.value) {
        return 'Non hai permessi sufficienti per visualizzare documenti in archivio!';
    }
    if (attivitaTab.value === 'agenda' && !puoAgenda.value) {
        return 'Non hai permessi sufficienti per visualizzare le scadenze in agenda!';
    }

    return null;
});

const tabElenco = computed<Array<{ chiave: TabAttivita; etichetta: string; conteggio: number }>>(() => [
    { chiave: 'tutte', etichetta: 'Tutte', conteggio: poolUnificato.value.length },
    { chiave: 'segnalazioni', etichetta: 'Segnalazioni', conteggio: vociSegnalazioni.value.length },
    { chiave: 'comunicazioni', etichetta: 'Comunicazioni', conteggio: vociComunicazioni.value.length },
    { chiave: 'documenti', etichetta: 'Documenti', conteggio: vociDocumenti.value.length },
    { chiave: 'agenda', etichetta: 'Agenda', conteggio: vociAgenda.value.length },
]);

const ctaCorrente = computed<{ etichetta: string; href: string } | null>(() => {
    if (attivitaTab.value === 'segnalazioni') {
        return hasPermission([Permission.VIEW_SEGNALAZIONI])
            ? { etichetta: 'Tutte le segnalazioni', href: route(generateRoute('segnalazioni.index')) }
            : null;
    }
    if (attivitaTab.value === 'comunicazioni') {
        return hasPermission([Permission.VIEW_COMUNICAZIONI])
            ? { etichetta: 'Apri bacheca', href: route(generateRoute('comunicazioni.index')) }
            : null;
    }
    if (attivitaTab.value === 'documenti') {
        return hasPermission([Permission.VIEW_ARCHIVE_DOCUMENTS])
            ? { etichetta: 'Apri archivio', href: route(generateRoute('documenti.index')) }
            : null;
    }
    if (attivitaTab.value === 'agenda') {
        return hasPermission([Permission.VIEW_EVENTS])
            ? { etichetta: 'Apri Da fare', href: route('admin.inbox') }
            : null;
    }

    return hasPermission([Permission.VIEW_EVENTS])
        ? { etichetta: 'Apri Da fare', href: route('admin.inbox') }
        : null;
});

const statoVuoto = computed<{ icona: Component; titolo: string; descrizione: string }>(() => {
    if (attivitaTab.value === 'agenda') {
        return {
            icona: CalendarClock,
            titolo: 'Nessun appuntamento in agenda',
            descrizione: 'Non ci sono eventi o scadenze in programma nei prossimi 90 giorni.',
        };
    }
    if (attivitaTab.value === 'segnalazioni') {
        return {
            icona: Tags,
            titolo: 'Nessuna segnalazione recente',
            descrizione: 'Le segnalazioni aperte dai condòmini o dallo studio appariranno qui.',
        };
    }
    if (attivitaTab.value === 'comunicazioni') {
        return {
            icona: Megaphone,
            titolo: 'Nessuna comunicazione recente',
            descrizione: 'Gli avvisi pubblicati in bacheca per i condomini appariranno qui.',
        };
    }
    if (attivitaTab.value === 'documenti') {
        return {
            icona: Folders,
            titolo: 'Nessun documento in archivio',
            descrizione: 'I file caricati nell’archivio dei condomini appariranno qui.',
        };
    }

    return {
        icona: Inbox,
        titolo: 'Nessuna attività recente',
        descrizione: 'Segnalazioni, avvisi, documenti ed eventi dello studio appariranno qui.',
    };
});

function apriVoce(voce: VoceAttivita): void {
    if (voce.evento) {
        eventoAperto.value = voce.evento;
        dialogEventoAperto.value = true;

        return;
    }
    if (voce.href) {
        router.visit(voce.href);
    }
}
</script>

<template>
    <div
        data-blocco-attivita-recenti
        class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xs"
    >
        <div class="space-y-3 border-b border-border/60 px-5 pt-4 pb-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="min-w-0">
                    <h2 class="text-[15px] font-semibold text-foreground">Attività recenti</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        Filtra per area oppure guarda la cronologia completa dello studio
                    </p>
                </div>
                <Link
                    v-if="ctaCorrente"
                    :href="ctaCorrente.href"
                    data-cta-attivita
                    class="inline-flex h-7 shrink-0 items-center gap-1 rounded-md border border-border bg-card px-2.5 text-[11.5px] font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60"
                >
                    <span>{{ ctaCorrente.etichetta }}</span>
                    <ArrowRight class="size-3" />
                </Link>
            </div>

            <!-- Come il menu in alto: la barra è bianca e la scheda in cui si è ha il fondo grigio. -->
            <div class="flex gap-1" v-sfuma-ai-bordi :class="BARRA_SCHEDE">
                <button
                    v-for="voce in tabElenco"
                    :key="voce.chiave"
                    type="button"
                    :data-tab-attivita="voce.chiave"
                    class="inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-md px-2.5 font-medium transition-colors"
                    :aria-pressed="attivitaTab === voce.chiave ? 'true' : 'false'"
                    :class="classiScheda(attivitaTab === voce.chiave)"
                    @click="attivitaTab = voce.chiave"
                >
                    <span>{{ voce.etichetta }}</span>
                    <span
                        class="inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-md px-1 text-[11px] leading-none font-semibold tabular-nums"
                        :class="classiNumeroScheda(attivitaTab === voce.chiave)"
                    >
                        {{ voce.conteggio }}
                    </span>
                </button>
            </div>
        </div>

        <div
            class="flex flex-1 flex-col"
            :class="vociVisibili.length > 0 && !messaggioPermessoMancante ? 'divide-y divide-border/60' : ''"
        >
            <div
                v-if="messaggioPermessoMancante"
                class="flex flex-1 p-5"
            >
                <div class="flex flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-border bg-muted/20 px-6 py-10 text-center">
                    <div class="flex size-11 items-center justify-center rounded-xl border border-border/80 bg-card text-muted-foreground shadow-2xs">
                        <AlertCircle class="size-5" />
                    </div>
                    <p class="mt-3 text-xs leading-relaxed text-muted-foreground">
                        {{ messaggioPermessoMancante }}
                    </p>
                </div>
            </div>

            <div
                v-else-if="vociVisibili.length === 0"
                data-stato-vuoto-attivita
                class="flex flex-1 p-5"
            >
                <div class="flex flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-border bg-muted/20 px-6 py-10 text-center">
                    <div class="flex size-11 items-center justify-center rounded-xl border border-border/80 bg-card text-muted-foreground shadow-2xs">
                        <component :is="statoVuoto.icona" class="size-5" />
                    </div>
                    <p class="mt-3.5 text-sm font-semibold text-foreground">
                        {{ statoVuoto.titolo }}
                    </p>
                    <p class="mt-1 text-xs leading-relaxed text-muted-foreground">
                        {{ statoVuoto.descrizione }}
                    </p>
                </div>
            </div>

            <template v-else>
                <component
                    :is="voce.download ? 'a' : 'button'"
                    v-for="voce in vociVisibili"
                    :key="voce.chiave"
                    :type="voce.download ? undefined : 'button'"
                    :href="voce.download ? voce.href : undefined"
                    :data-riga-attivita="voce.chiave"
                    class="flex w-full cursor-pointer items-start justify-between gap-3 px-5 py-3 text-left transition-colors hover:bg-muted/40"
                    @click="!voce.download && apriVoce(voce)"
                >
                    <div class="flex min-w-0 items-start gap-3">
                        <div class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg border border-border/80 bg-muted/50 text-muted-foreground">
                            <component :is="voce.icona" class="size-4 shrink-0" />
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="truncate text-[13px] font-semibold text-foreground max-md:whitespace-normal">
                                    {{ voce.titolo }}
                                </span>
                                <span class="rounded-md border border-border bg-muted/60 px-1.5 py-0.5 text-xs font-medium text-foreground/80">
                                    {{ attivitaTab === 'tutte' ? voce.tipoLabel : voce.stato }}
                                </span>
                            </div>
                            <div class="mt-0.5 truncate text-xs text-muted-foreground max-md:whitespace-normal">
                                <template v-if="voce.condominio">{{ voce.condominio }} · </template>{{ voce.dettaglio }}
                            </div>
                        </div>
                    </div>
                    <ArrowRight class="mt-1 size-3.5 shrink-0 text-muted-foreground" />
                </component>
            </template>
        </div>

        <EventDetailsDialog
            v-if="eventoAperto"
            :is-open="dialogEventoAperto"
            :evento="eventoAperto"
            @close="dialogEventoAperto = false"
        />
    </div>
</template>
