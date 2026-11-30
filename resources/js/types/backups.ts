// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

export interface BackupProgress {
  percent: number;
  phase: string;
  detail: string | null;
}

export interface BackupItem {
  uuid: string;
  filename: string | null;
  status: 'pending' | 'dumping_database' | 'archiving_files' | 'finalizing' | 'completed' | 'failed';
  type: 'full' | 'db_only';
  encrypted: boolean;
  description: string | null;
  progress: BackupProgress | null;
  size: number | null;
  checksum: string | null;
  error: string | null;
  created_at: string | null;
  completed_at: string | null;
  created_by: string | null;
  database_rows: number | null;
  files_count: number | null;
}

export interface PreflightCheck {
  key: 'zip_extension' | 'db_driver' | 'dir_writable' | 'disk_space';
  ok: boolean;
  detail: {
    driver?: string;
    estimated_bytes?: number;
    required_bytes?: number;
    free_bytes?: number | null;
  };
}

export interface BackupPreflight {
  ok: boolean;
  ok_db_only: boolean;
  checks: PreflightCheck[];
  estimated_bytes: number;
  estimated_db_bytes: number;
  free_bytes: number | null;
  encryption_supported: boolean;
}
