<?php

// RelaRiC - a statement from a source kept read-only here was about to be changed outside an import (openric/relaric#83).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Exchange\Sources;

use RuntimeException;

class SourceReadOnly extends RuntimeException {}
