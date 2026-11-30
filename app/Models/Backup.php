<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models;

use App\Enums\BackupStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Backup extends Model
{
    public const TYPE_FULL = 'full';

    public const TYPE_DB_ONLY = 'db_only';

    protected $fillable = [
        'uuid',
        'filename',
        'disk',
        'status',
        'type',
        'encrypted',
        'description',
        'progress',
        'checkpoint',
        'manifest',
        'size',
        'checksum',
        'error',
        'created_by',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'status' => BackupStatus::class,
        'encrypted' => 'boolean',
        'progress' => 'array',
        'checkpoint' => 'array',
        'manifest' => 'array',
        'size' => 'integer',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Backup $backup) {
            $backup->uuid = $backup->uuid ?: (string) Str::uuid();
        });
    }

    /**
     * Le rotte usano lo uuid (non enumerabile) al posto dell'id incrementale:
     * l'archivio contiene database completo e .env.
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(
            fn (BackupStatus $status) => $status->value,
            BackupStatus::runningStates()
        ));
    }

    public function isRunning(): bool
    {
        return $this->status->isRunning();
    }
}
