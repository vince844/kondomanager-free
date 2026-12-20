// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { CalendarDays, List } from 'lucide-vue-next';
import type { VoceSegmentata } from '@/components/SceltaSegmentata.vue';

/** Le due viste dell'agenda dello studio (Coda 1055), uguali nelle due pagine. */
export const VISTE_AGENDA: VoceSegmentata[] = [
    { chiave: 'elenco', etichetta: 'Elenco', icona: List },
    { chiave: 'calendario', etichetta: 'Calendario', icona: CalendarDays },
];
