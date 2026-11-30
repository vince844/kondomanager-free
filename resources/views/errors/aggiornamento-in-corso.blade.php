{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
{{--
  La pagina di attesa mentre un aggiornamento non è finito (`SitoFermoDuranteLAggiornamento`, Coda 760 (2)): nella forma delle altre pagine d'errore, corta,
  senza versioni né percorsi e senza numero dell'errore (non è un guasto). Si ricarica da sola ogni :secondi secondi.
--}}
@extends('errors.minimal')

@php($paginaIniziale = url('/'))

@push('testa')
    <meta http-equiv="refresh" content="{{ $secondi }}">
@endpush

@section('title', __('errors.aggiornamento_titolo'))
@section('tono', 'am')
@section('message', __('errors.aggiornamento_titolo'))
@section('icona')
    <svg class="i l" viewBox="0 0 24 24"><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/></svg>
@endsection
@section('corpo')
    <p class="lead">{{ __('errors.aggiornamento_messaggio') }}</p>
@endsection
@section('azioni')
    <a class="eb pri" href="{{ $paginaIniziale }}" data-ricarica>{{ __('errors.riprova_adesso') }}</a>
@endsection
