<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Pagina di esito del ripristino. Volutamente autonoma (niente layout autenticato): dopo il ripristino le sessioni sono azzerate e tutti devono
 * rifare l'accesso. Legge lo stato su file passato dal controller. Senza `dettaglio` (chi non ha l'accesso, o non gestisce i backup) il server manda
 * solo la fase e che cosa riconfigurare: niente dettagli tecnici, e la pagina dice che si vedono qui dopo l'accesso (Coda 343).
 *
 * Nella grafica nuova (decisione 1050), nella veste delle pagine d'errore e d'accesso: il fondo grigio, il quadrato «Km» sopra, una card con l'icona
 * dell'esito nel suo colore (verde completato, rosso non riuscito, ambra annullato, grigio nessun ripristino) con il titolo accanto, e la frase sotto; sotto, i riquadri di
 * ciò che va fatto, il registro delle modifiche e i dettagli tecnici in una tabellina, senza il carattere a spaziatura fissa. In fondo «Vai all'accesso»,
 * piccolo come gli altri pulsanti, e la riga della licenza.
 */
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { CircleCheck, CircleX, ClipboardCheck, Copy, History, Info, LockOpen, LogIn, ShieldAlert, TriangleAlert } from 'lucide-vue-next';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import NotaDiLicenza from '@/components/NotaDiLicenza.vue';
import { PULSANTE_CHIARO, PULSANTE_NERO } from '@/components/impostazioni/caselle/classi';

const props = defineProps<{
    restore: {
        phase: string | null;
        outcome: Record<string, any>;
        aborted?: boolean;
        database_toccato?: boolean;
        con_backup_di_sicurezza?: boolean;
        uuid?: string | null;
        manifest?: Record<string, any> | null;
        error?: string | null;
        failed_phase?: string | null;
        failed_at?: number | null;
        app_version?: string | null;
    } | null;
    dettaglio?: boolean;
}>();

type Esito = 'completato' | 'non-riuscito' | 'annullato' | 'nessuno';
const esito = computed<Esito>(() => {
    if (props.restore?.phase === 'completed') return 'completato';
    if (props.restore?.phase === 'failed') return props.restore.aborted ? 'annullato' : 'non-riuscito';
    return 'nessuno';
});

/** L'icona dell'esito e il suo colore, come le pagine d'errore: verde, rosso, ambra, grigio. */
const ICONE = { completato: CircleCheck, 'non-riuscito': CircleX, annullato: LockOpen, nessuno: History } as const;
const TONI: Record<Esito, string> = {
    completato: 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300',
    'non-riuscito': 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300',
    annullato: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300',
    nessuno: 'border-border bg-muted/50 text-muted-foreground',
};

const titolo = computed(() => trans({
    completato: 'impostazioni.restore_result.title_completed',
    'non-riuscito': 'impostazioni.restore_result.title_failed',
    annullato: 'impostazioni.restore_result.title_aborted',
    nessuno: 'impostazioni.restore_result.title_none',
}[esito.value]));

// Dopo «Sblocca»: il database intatto, a metà con la copia fatta prima, o a metà senza copia.
const fraseDopoSblocca = computed(() => {
    if (!props.restore?.database_toccato) return 'impostazioni.restore_result.aborted_guidance_untouched';
    return props.restore.con_backup_di_sicurezza
        ? 'impostazioni.restore_result.aborted_guidance'
        : 'impostazioni.restore_result.aborted_guidance_no_copy';
});

const sourceVersion = computed(() => props.restore?.manifest?.app?.version ?? null);

const frase = computed(() => {
    switch (esito.value) {
        case 'completato':
            return sourceVersion.value
                ? trans('impostazioni.restore_result.subtitle_completed_versioned', { version: sourceVersion.value })
                : trans('impostazioni.restore_result.subtitle_completed');
        case 'non-riuscito':
            return trans('impostazioni.restore_recovery.failed_body');
        case 'annullato':
            return trans(fraseDopoSblocca.value);
        default:
            return trans('impostazioni.restore_result.subtitle_none');
    }
});

// Voci "cosa verificare/riconfigurare" derivate dall'esito della finalizzazione
const reconfigure = computed(() => {
    const o = props.restore?.outcome ?? {};
    const items: string[] = [];
    const cleanup = o.cleanup ?? {};
    if (cleanup.two_factor_reset_users) {
        items.push(trans('impostazioni.restore_result.reconfigure_2fa', { count: cleanup.two_factor_reset_users }));
    }
    if (cleanup.smtp_password_cleared) {
        items.push(trans('impostazioni.restore_result.reconfigure_smtp'));
    }
    if (o.app_key_adopted) {
        items.push(trans('impostazioni.restore_result.reconfigure_backup_password'));
    }
    return items;
});

// I passi che la finalizzazione ha saltato (ruoli e permessi, comuni, ATECO): il server li manda con il nome e la conseguenza fissi, anche
// a chi non ha ancora rifatto l'accesso.
const passiSaltati = computed(() => {
    const p = props.restore?.outcome?.passi_saltati;
    return Array.isArray(p) ? (p as { chiave: string; nome: string; conseguenza: string }[]) : [];
});

// 1.12.0-beta.13 (decisione 546): che cosa è successo alle righe del registro delle modifiche. Le manda il server solo con il dettaglio
// (`outcome.registro_modifiche`): righe rimesse e annullate, la copia senza registro, il PDF con il suo nome, o l'errore.
const cifra = (n: number) => String(Math.trunc(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
const righeRegistro = computed(() => {
    const r = props.restore?.outcome?.registro_modifiche;
    if (!r || typeof r !== 'object') return [] as string[];
    const righe: string[] = [];
    if (r.errore) {
        righe.push(trans('impostazioni.restore_result.registry_error', { errore: String(r.errore) }));
        if (r.nome_pdf) righe.push(trans('impostazioni.restore_result.registry_error_pdf', { nome: String(r.nome_pdf) }));
        else if (r.file_rimasto) righe.push(trans('impostazioni.restore_result.registry_error_file', { file: String(r.file_rimasto) }));
        return righe;
    }
    if (r.nome_pdf) {
        righe.push(trans('impostazioni.restore_result.registry_pdf', { righe: cifra(Number(r.righe_nel_pdf ?? 0)), nome: String(r.nome_pdf) }));
        return righe;
    }
    const rimesse = Number(r.righe_rimesse ?? 0);
    if (r.tutte) righe.push(transChoice('impostazioni.restore_result.registry_all_back', rimesse, { righe: cifra(rimesse) }));
    else if (rimesse > 0) righe.push(transChoice('impostazioni.restore_result.registry_kept', rimesse, { righe: cifra(rimesse) }));
    else if (r.righe_rimesse !== undefined) righe.push(trans('impostazioni.restore_result.registry_none_after'));
    const oscuramenti = Number(r.oscuramenti_riapplicati ?? 0);
    if (oscuramenti > 0) righe.push(transChoice('impostazioni.restore_result.registry_obscured', oscuramenti, { righe: cifra(oscuramenti) }));
    return righe;
});

/** Il momento dell'interruzione all'italiana, nel fuso di Roma: «05/12/2026 alle 20:46». */
const quando = computed(() => {
    const t = props.restore?.failed_at;
    if (!t) return null;
    const parti = Object.fromEntries(new Intl.DateTimeFormat('it-IT', {
        timeZone: 'Europe/Rome', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false,
    }).formatToParts(new Date(t * 1000)).map((p) => [p.type, p.value]));
    return `${parti.day}/${parti.month}/${parti.year} alle ${parti.hour}:${parti.minute}`;
});

/** La fase con il suo nome, quello della barra del ripristino nelle impostazioni dei backup («Ripristino del database»); il nome tecnico resta nel log. */
function nomeDellaFase(fase: string | null | undefined): string | null {
    if (!fase) return null;
    const chiave = `impostazioni.restore_phase.${fase}`;
    const nome = trans(chiave);
    return nome === chiave ? fase : nome.replace(/…$/, '');
}

/** I dettagli tecnici, una riga per dato: solo quelli che il server ha mandato. */
const datiTecnici = computed(() => {
    const r = props.restore;
    return [
        { nome: 'Identificativo', valore: r?.uuid ?? null },
        { nome: 'Versione', valore: r?.app_version ?? null },
        { nome: 'Fermo nella fase', valore: nomeDellaFase(r?.failed_phase ?? r?.phase) },
        { nome: 'Quando', valore: quando.value },
        { nome: 'Errore', valore: r?.error ?? null },
    ].filter((d) => d.valore !== null && d.valore !== '');
});

// Log tecnico compatto da copiare e inviare all'assistenza
const copied = ref(false);
const supportLog = computed(() => {
    const r = props.restore;
    const at = r?.failed_at ? new Date(r.failed_at * 1000).toISOString().replace('T', ' ').slice(0, 19) : '—';
    return [
        'KondoManager restore log',
        `uuid: ${r?.uuid ?? '—'}`,
        `version: ${r?.app_version ?? '—'}`,
        `failed_phase: ${r?.failed_phase ?? r?.phase ?? '—'}`,
        `failed_at: ${at}`,
        `error: ${r?.error ?? '—'}`,
    ].join('\n');
});
function copyLog() {
    navigator.clipboard?.writeText(supportLog.value).then(() => {
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    }).catch(() => {});
}

/** I riquadri dentro la card: ambra per ciò che va fatto, grigio per ciò che si legge. */
const RIQUADRO_DA_FARE = 'rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-3 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200';
const RIQUADRO_DA_LEGGERE = 'rounded-lg border border-border bg-muted/40 px-3.5 py-3 text-foreground';
const TITOLO_RIQUADRO = 'flex items-center gap-2 text-sm font-semibold';
</script>

<template>
    <Head :title="trans('impostazioni.restore_result.page_title')" />

    <div data-pagina-esito class="flex min-h-svh flex-col items-center justify-center bg-slate-50 px-4 py-10 dark:bg-zinc-950">
        <div class="flex w-full max-w-lg flex-col gap-5">
            <a href="/login" aria-label="KondoManager" class="self-center">
                <span class="flex size-9 items-center justify-center rounded-lg bg-neutral-950 text-white dark:bg-white dark:text-neutral-950">
                    <AppLogoIcon class="size-5 fill-current" />
                </span>
            </a>

            <div data-card-esito class="rounded-xl border border-border bg-card px-5 py-6 shadow-2xs sm:px-7">
                <!-- L'icona e il titolo sulla stessa riga, come nella testa delle guide; la frase sotto, larga quanto la card. -->
                <div class="flex items-center gap-3" data-testa-esito>
                    <span :class="['flex size-11 shrink-0 items-center justify-center rounded-xl border', TONI[esito]]" :data-esito="esito" data-icona-esito aria-hidden="true">
                        <component :is="ICONE[esito]" class="size-[22px]" />
                    </span>
                    <h1 class="min-w-0 text-xl font-semibold tracking-tight text-foreground">{{ titolo }}</h1>
                </div>
                <p class="mt-3 text-sm leading-relaxed text-muted-foreground" data-testid="frase-esito">{{ frase }}</p>

                <div class="mt-5 space-y-3 empty:hidden">
                    <!-- Cosa verificare -->
                    <div v-if="esito === 'completato' && reconfigure.length" :class="RIQUADRO_DA_FARE" data-testid="da-verificare">
                        <h2 :class="TITOLO_RIQUADRO"><TriangleAlert class="size-4 shrink-0" aria-hidden="true" />{{ trans('impostazioni.restore_result.reconfigure_heading') }}</h2>
                        <ul class="mt-1.5 list-disc space-y-1 pl-5 text-[13px] leading-snug">
                            <li v-for="(item, i) in reconfigure" :key="i">{{ item }}</li>
                        </ul>
                    </div>

                    <!-- I passi saltati: il programma funziona, ma qualcosa manca finché non riescono -->
                    <div v-if="esito === 'completato' && passiSaltati.length" :class="RIQUADRO_DA_FARE" data-testid="passi-saltati">
                        <h2 :class="TITOLO_RIQUADRO"><TriangleAlert class="size-4 shrink-0" aria-hidden="true" />{{ trans('impostazioni.restore_result_saltati.heading') }}</h2>
                        <ul class="mt-1.5 list-disc space-y-1 pl-5 text-[13px] leading-snug">
                            <li v-for="p in passiSaltati" :key="p.chiave">{{ trans('impostazioni.restore_result_saltati.item', { nome: p.nome, conseguenza: p.conseguenza }) }}</li>
                        </ul>
                        <p class="mt-2 text-xs leading-snug">{{ trans('impostazioni.restore_result_saltati.hint') }}</p>
                    </div>

                    <!-- Il registro delle modifiche: le righe venute dopo la copia, o il PDF (decisione 546) -->
                    <div v-if="esito === 'completato' && righeRegistro.length" :class="RIQUADRO_DA_LEGGERE" data-testid="registro-modifiche">
                        <h2 :class="TITOLO_RIQUADRO"><History class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />{{ trans('impostazioni.restore_result.registry_heading') }}</h2>
                        <ul class="mt-1.5 space-y-1 text-[13px] leading-snug text-muted-foreground">
                            <li v-for="(riga, i) in righeRegistro" :key="i">{{ riga }}</li>
                        </ul>
                    </div>

                    <!-- Non riuscito: i dettagli tecnici in una tabellina, con «Copia il log»; solo a chi vede il dettaglio -->
                    <div v-if="(esito === 'non-riuscito' || esito === 'annullato') && dettaglio" :class="RIQUADRO_DA_LEGGERE" data-testid="dettagli-tecnici">
                        <h2 :class="TITOLO_RIQUADRO">{{ trans('impostazioni.restore_recovery.details') }}</h2>
                        <dl class="mt-2 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1 text-[13px] leading-snug">
                            <template v-for="d in datiTecnici" :key="d.nome">
                                <dt class="text-muted-foreground">{{ d.nome }}</dt>
                                <dd class="break-words text-foreground [overflow-wrap:anywhere]" :data-dato="d.nome">{{ d.valore }}</dd>
                            </template>
                        </dl>
                        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                            <button type="button" :class="PULSANTE_CHIARO" data-testid="copia-il-log" @click="copyLog">
                                <component :is="copied ? ClipboardCheck : Copy" class="size-3.5 shrink-0" aria-hidden="true" />
                                {{ copied ? 'Copiato' : 'Copia il log' }}
                            </button>
                            <span class="text-xs text-muted-foreground">{{ trans('impostazioni.restore_recovery.log_intro') }}</span>
                        </div>
                    </div>

                    <!-- Fermo e non annullato: dove si riprende. Annullato, l'applicazione è già sbloccata e la frase non vale -->
                    <div v-if="esito === 'non-riuscito'" :class="[RIQUADRO_DA_LEGGERE, 'flex gap-2.5']" data-testid="dove-si-riprende">
                        <ShieldAlert class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <p class="text-[13px] leading-snug text-muted-foreground">{{ trans('impostazioni.restore_result.failed_guidance') }}</p>
                    </div>

                    <p v-if="esito !== 'nessuno' && !dettaglio" class="flex gap-2 text-[13px] leading-snug text-muted-foreground" data-testid="dettagli-dopo-accesso">
                        <Info class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('impostazioni.restore_result.details_after_login') }}</span>
                    </p>
                </div>

                <div class="mt-6 flex justify-end border-t border-border pt-4">
                    <a href="/login" :class="PULSANTE_NERO" data-testid="vai-all-accesso">
                        <LogIn class="size-3.5 shrink-0" aria-hidden="true" />
                        Vai all'accesso
                    </a>
                </div>
            </div>

            <NotaDiLicenza />
        </div>
    </div>
</template>
