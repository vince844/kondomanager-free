<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La testa della pagina iniziale (forma 7, decisione 964): scura anche nel tema chiaro. In alto lo studio e «Accedi»; sotto il titolo,
 * i pulsanti e il palazzo con le finestre che ogni tanto si spengono e si riaccendono, da cui escono le cose del portale (esempi uguali
 * per tutti: la pagina è pubblica e non sa chi guarda). Le animazioni si fermano per chi ha chiesto al sistema meno movimento.
 *
 * - Chi è già entrato vede «Vai al gestionale» o «Vai al portale» al posto di «Accedi».
 * - Un «Accedi» solo (decisioni 1339 e 1340): sul computer in alto a destra, sul telefono sotto il testo, largo e vicino al pollice,
 *   e la barra in alto resta allo studio. «È il primo accesso?» non c'è più: la card dei passi si vede già nella prima schermata.
 * - Con le registrazioni aperte, «Registrati» sta accanto ad «Accedi» (decisione 1355): sul computer in alto, sul telefono sotto il testo.
 *   Sotto il testo, sul computer, non c'è nessun pulsante.
 * - I pulsanti (decisione 968): 36 px sotto il titolo e 32 px in alto, ognuno con la sua icona a sinistra.
 */
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Banknote, House, LayoutDashboard, Lock, LogIn, Megaphone, UserPlus, Wrench } from 'lucide-vue-next';

const props = defineProps<{
    nome: string;
    sottotitolo: string | null;
    iniziali: string;
    logoUrl: string | null;
    registrazioniAperte: boolean;
    area: { url: string; gestionale: boolean } | null;
}>();

const logoRotto = ref(false);

const etichettaArea = computed(() => (props.area?.gestionale ? 'Vai al gestionale' : 'Vai al portale'));

/** L'icona di «Accedi», o di «Vai al gestionale» (i riquadri) e «Vai al portale» (la casa) per chi è già entrato. */
const iconaAccedi = computed(() => (!props.area ? LogIn : props.area.gestionale ? LayoutDashboard : House));

const testo = computed(() =>
    props.registrazioniAperte && !props.area
        ? 'Le comunicazioni dello studio, le assemblee, i documenti, le rate e le segnalazioni dei guasti. Entri con la tua email, anche dal telefono; se non hai ancora un accesso, ti registri da qui.'
        : 'Le comunicazioni dello studio, le assemblee, i documenti, le rate e le segnalazioni dei guasti. Entri con l’email e la password che hai scelto al primo accesso, anche dal telefono.',
);

/** Le venti finestre del palazzo, cinque piani di quattro; sette accese, scelte a caso a ogni apertura della pagina. */
const COLONNE = [94, 144, 202, 252];
const PIANI = [64, 124, 184, 244, 304];
const RITMI = ['', 'ritmo-b', 'ritmo-c', 'ritmo-d'];
const accese = new Set(
    Array.from({ length: COLONNE.length * PIANI.length }, (_, i) => i)
        .sort(() => Math.random() - 0.5)
        .slice(0, 7),
);
const finestre = PIANI.flatMap((y, piano) =>
    COLONNE.map((x, colonna) => {
        const indice = piano * COLONNE.length + colonna;
        return { x, y, accesa: accese.has(indice), ritmo: RITMI[indice % RITMI.length] };
    }),
);
</script>

<template>
    <section data-testa-palazzo class="relative overflow-hidden bg-[#09090b] text-zinc-50">
        <div class="puntini pointer-events-none absolute inset-0" aria-hidden="true" />
        <div class="pointer-events-none absolute -top-64 -right-40 size-[720px] rounded-full bg-[radial-gradient(circle,#ffffff12,transparent_62%)]" aria-hidden="true" />

        <div class="relative z-10 mx-auto flex w-full max-w-6xl items-center justify-between gap-3 px-4 py-4 sm:px-8">
            <div data-studio-testa class="flex min-w-0 items-center gap-2.5">
                <img
                    v-if="logoUrl && !logoRotto"
                    :src="logoUrl"
                    alt=""
                    data-logo-studio
                    class="size-[34px] shrink-0 rounded-[9px] bg-white object-contain p-0.5"
                    @error="logoRotto = true"
                />
                <span
                    v-else
                    data-iniziali-studio
                    class="flex size-[34px] shrink-0 items-center justify-center rounded-[9px] bg-zinc-50 text-[13px] font-bold text-neutral-950"
                    aria-hidden="true"
                    >{{ iniziali }}</span
                >
                <div class="min-w-0">
                    <p data-nome-studio class="truncate text-sm leading-tight font-semibold">{{ nome }}</p>
                    <p v-if="sottotitolo" class="truncate text-xs text-zinc-400">{{ sottotitolo }}</p>
                </div>
            </div>
            <nav class="hidden shrink-0 items-center gap-1.5 sm:flex" aria-label="Accesso">
                <Link
                    v-if="!area && registrazioniAperte"
                    :href="route('register')"
                    data-azione="registrati-in-alto"
                    class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-white/15 bg-white/[0.07] px-3 text-[13px] font-semibold text-zinc-50 transition-colors hover:bg-white/[0.12]"
                >
                    <UserPlus class="size-3.5 shrink-0" aria-hidden="true" />
                    Registrati
                </Link>
                <Link
                    :href="area ? area.url : route('login')"
                    data-azione="accedi-in-alto"
                    class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-zinc-50 px-3 text-[13px] font-semibold text-neutral-950 transition-colors hover:bg-white"
                >
                    <component :is="iconaAccedi" class="size-3.5 shrink-0" aria-hidden="true" />
                    {{ area ? etichettaArea : 'Accedi' }}
                </Link>
            </nav>
        </div>

        <div class="relative z-10 mx-auto grid w-full max-w-6xl items-end gap-2 px-4 pt-3 sm:px-8 lg:grid-cols-[minmax(0,1fr)_470px] lg:items-center lg:gap-6 lg:pt-8">
            <div class="pb-4 lg:pb-0">
                <span class="inline-flex items-center gap-1.5 rounded-md border border-white/15 bg-white/[0.06] px-2 py-0.5 text-[11px] font-semibold text-zinc-200">
                    <Lock class="size-3.5" aria-hidden="true" />
                    Area riservata dei condòmini
                </span>
                <h1 class="mt-4 mb-4 text-[34px] leading-[1.04] font-semibold tracking-[-0.035em] sm:text-[44px] lg:text-[50px] lg:leading-[1.02]">
                    Il tuo condominio,<br />
                    <span class="text-zinc-400">in un posto solo.</span>
                </h1>
                <p data-testo-testa class="mb-6 max-w-[470px] text-sm text-zinc-400 sm:text-base">{{ testo }}</p>
                <div data-pulsanti-testa class="flex flex-wrap gap-2 sm:hidden">
                    <Link
                        :href="area ? area.url : route('login')"
                        data-azione="accedi"
                        class="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg bg-zinc-50 px-3.5 text-[13px] font-semibold whitespace-nowrap text-neutral-950 transition-colors hover:bg-white"
                    >
                        <component :is="iconaAccedi" class="size-3.5 shrink-0" aria-hidden="true" />
                        {{ area ? etichettaArea : 'Accedi' }}
                    </Link>
                    <Link
                        v-if="!area && registrazioniAperte"
                        :href="route('register')"
                        data-azione="registrati"
                        class="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg border border-white/15 bg-white/[0.07] px-3.5 text-[13px] font-semibold whitespace-nowrap text-zinc-50 transition-colors hover:bg-white/[0.12]"
                    >
                        <UserPlus class="size-3.5 shrink-0" aria-hidden="true" />
                        Registrati
                    </Link>
                </div>
            </div>

            <div class="relative h-[280px] sm:h-[360px] lg:h-[440px]" aria-hidden="true">
                <svg viewBox="0 0 380 420" class="absolute bottom-0 left-1/2 h-auto w-[240px] -translate-x-1/2 sm:w-[310px] lg:w-[380px]">
                    <rect x="0" y="182" width="78" height="238" fill="#141416" />
                    <rect x="302" y="132" width="78" height="288" fill="#141416" />
                    <g fill="#1f1f23">
                        <rect x="14" y="204" width="18" height="22" /><rect x="46" y="204" width="18" height="22" /><rect x="14" y="246" width="18" height="22" />
                        <rect x="46" y="286" width="18" height="22" /><rect x="316" y="156" width="18" height="22" /><rect x="348" y="196" width="18" height="22" />
                        <rect x="316" y="236" width="18" height="22" /><rect x="348" y="276" width="18" height="22" />
                    </g>
                    <rect x="70" y="40" width="240" height="380" fill="#18181b" stroke="#2e2e33" />
                    <rect x="62" y="30" width="256" height="12" rx="2" fill="#232327" />
                    <rect x="150" y="12" width="40" height="20" fill="#1f1f23" />
                    <rect
                        v-for="(f, i) in finestre"
                        :key="i"
                        :x="f.x"
                        :y="f.y"
                        width="34"
                        height="40"
                        :class="f.accesa ? ['finestra-accesa', f.ritmo] : 'finestra'"
                        :data-finestra="f.accesa ? 'accesa' : 'spenta'"
                    />
                    <g fill="#2a2a2f"><rect x="88" y="104" width="46" height="4" /><rect x="246" y="164" width="46" height="4" /><rect x="88" y="224" width="46" height="4" /><rect x="196" y="284" width="46" height="4" /></g>
                    <rect x="166" y="362" width="48" height="58" rx="3" fill="#232327" />
                    <rect x="172" y="368" width="36" height="52" fill="#fbbf24" opacity=".55" />
                    <rect x="0" y="418" width="380" height="2" fill="#2e2e33" />
                </svg>

                <div class="vetrino top-[30px] left-0 lg:top-[70px] lg:-left-1.5">
                    <span class="vetrino-icona"><Banknote class="size-3.5" /></span>
                    <span><b>Rata di marzo · € 120,00</b><small>Scade il 31/03</small></span>
                    <i class="vetrino-luce -right-[22px] hidden lg:block" />
                </div>
                <div class="vetrino ritmo-b top-[120px] right-0 lg:top-[170px] lg:-right-3.5">
                    <i class="vetrino-luce -left-[22px] hidden lg:block" />
                    <span class="vetrino-icona"><Megaphone class="size-3.5" /></span>
                    <span><b>Lavori al tetto dal 14 aprile</b><small>Bacheca · ieri</small></span>
                </div>
                <div class="vetrino vetrino-terzo ritmo-c bottom-[72px] left-1.5">
                    <span class="vetrino-icona"><Wrench class="size-3.5" /></span>
                    <span><b>Perdita in cantina</b><small>In lavorazione</small></span>
                    <i class="vetrino-luce -right-[22px]" />
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.puntini {
    background-image: radial-gradient(#ffffff14 1px, transparent 1px);
    background-size: 22px 22px;
    mask-image: linear-gradient(to bottom, #000 30%, transparent 95%);
}

.finestra {
    fill: #27272a;
}

.finestra-accesa {
    fill: #fbbf24;
    animation: luce 7s ease-in-out infinite;
}

.finestra-accesa.ritmo-b {
    animation-delay: -2s;
}

.finestra-accesa.ritmo-c {
    animation-delay: -4.5s;
}

.finestra-accesa.ritmo-d {
    animation-delay: -1s;
    animation-duration: 9s;
}

@keyframes luce {
    0%,
    45%,
    100% {
        opacity: 0.95;
    }
    55% {
        opacity: 0.25;
    }
    70% {
        opacity: 0.9;
    }
}

.vetrino {
    position: absolute;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 10px;
    border-radius: 12px;
    background: #18181bcc;
    border: 1px solid #ffffff1f;
    backdrop-filter: blur(10px);
    box-shadow: 0 12px 30px #0006;
    color: #fafafa;
    animation: galleggia 6s ease-in-out infinite;
}

.vetrino.ritmo-b {
    animation-delay: -2s;
}

.vetrino.ritmo-c {
    animation-delay: -4s;
}

.vetrino b {
    display: block;
    font-size: 12px;
    line-height: 1.25;
    font-weight: 600;
}

.vetrino small {
    display: block;
    font-size: 11px;
    color: #a1a1aa;
}

.vetrino-icona {
    display: flex;
    width: 30px;
    height: 30px;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    background: #ffffff14;
}

.vetrino-luce {
    position: absolute;
    top: 50%;
    width: 8px;
    height: 8px;
    border-radius: 9999px;
    background: #fbbf24;
    box-shadow: 0 0 0 4px #fbbf2433;
}

/* Il terzo esce solo sullo schermo largo: al telefono non ci sta accanto al palazzo. */
.vetrino-terzo {
    display: none;
}

@media (min-width: 1024px) {
    .vetrino {
        min-width: 210px;
        padding: 10px 12px;
    }

    .vetrino-terzo {
        display: flex;
    }

    .vetrino b {
        font-size: 13px;
    }
}

@keyframes galleggia {
    0%,
    100% {
        transform: translateY(0);
    }
    50% {
        transform: translateY(-7px);
    }
}

@media (prefers-reduced-motion: reduce) {
    .finestra-accesa,
    .vetrino {
        animation: none;
    }
}
</style>
