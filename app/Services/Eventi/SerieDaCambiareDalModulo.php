<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Eventi;

use DomainException;

/** La serie, spostata così, non si ripeterebbe più allo stesso modo: si cambia dal modulo «Modifica evento». */
class SerieDaCambiareDalModulo extends DomainException {}
