// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { CircleCheck, CircleX, History, CircleArrowUp, CircleArrowRight, CircleArrowDown, CircleAlert, Clock, FileText, Lock } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import type { PriorityType, StatoType, PublishedType } from '@/types/segnalazioni';
  
  // Le etichette delle tendine (priorità, stato, pubblicazione) sono lette (getter): la tendina cerca nella parola che si legge, non nella chiave di
  // traduzione, e si rileggono quando arrivano le traduzioni.
  export const priorityConstants: PriorityType[] = [
    { 
      value: 'bassa', 
      get label() { return trans('segnalazioni.priority.low') }, 
      icon: CircleArrowDown,
      colorClass: 'text-green-500 bg-transparent'
    },
    { 
      value: 'media', 
      get label() { return trans('segnalazioni.priority.medium') }, 
      icon: CircleArrowRight,
      colorClass: 'text-blue-500 bg-transparent'
    },
    { 
      value: 'alta', 
      get label() { return trans('segnalazioni.priority.high') }, 
      icon: CircleArrowUp,
      colorClass: 'text-orange-500 bg-transparent'
    },
    { 
      value: 'urgente', 
      get label() { return trans('segnalazioni.priority.urgent') }, 
      icon: CircleAlert, 
      colorClass: 'text-red-500 bg-transparent'
    }
  ];
  
  export const statoConstants: StatoType[] = [
    { 
      value: 'aperta', 
      get label() { return trans('segnalazioni.status.open') },
      icon: CircleCheck,
      colorClass: 'text-green-500 bg-transparent'
    },
    { 
      value: 'in lavorazione', 
      get label() { return trans('segnalazioni.status.in_progress') },
      icon: History,
      colorClass: 'text-yellow-500 bg-transparent'
    },
    { 
      value: 'chiusa', 
      get label() { return trans('segnalazioni.status.closed') },
      icon: CircleX,
      colorClass: 'text-gray-500 bg-transparent'
    },
  ];

  // Coda 306: la tendina e il filtro di `is_published` dicono la pubblicazione («Bozza» o
  // la pubblicazione), non la privacy, che è un'indicazione a parte (`is_private`).
  export const publishedConstants: PublishedType[] = [
    { 
      value: false, 
      get label() { return trans('segnalazioni.publication.draft') },
      icon: CircleX, 
      colorClass: 'text-red-500 bg-transparent'
    },
    { 
      value: true, 
      get label() { return trans('segnalazioni.publication.published') },
      icon: CircleCheck, 
      colorClass: 'text-green-500 bg-transparent'
    }
  ];

  export const visibilityConstants = [
    { 
      value: 'published', 
      label: 'segnalazioni.publication.published',
      icon: CircleCheck, 
      colorClass: 'text-emerald-500 bg-transparent'
    },
    { 
      value: 'draft', 
      label: 'segnalazioni.publication.draft',
      icon: FileText, 
      colorClass: 'text-amber-500 bg-transparent'
    },
    { 
      value: 'pending', 
      label: 'segnalazioni.publication.pending',
      icon: Clock, 
      colorClass: 'text-slate-400 bg-transparent'
    },
    { 
      value: 'private', 
      label: 'segnalazioni.privacy.private',
      icon: Lock, 
      colorClass: 'text-slate-500 bg-transparent'
    }
  ];
  