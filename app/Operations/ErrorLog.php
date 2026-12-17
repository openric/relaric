<?php

// OpenRiC Workspace - the error log (openric/workspace#21): every reported fault kept for the operators, a recurring one
// counted on its open row, as Heratio's ahg_error_log. The log file keeps everything as before.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Operations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ErrorLog
{
    public static function record(Throwable $e): void
    {
        // Mistakes typed into tinker are no fault of the Workspace (Heratio's rule).
        if (str_starts_with($e::class, 'Psy\\')) {
            return;
        }
        try {
            $request = app()->runningInConsole() ? null : request();
            $message = mb_substr($e->getMessage() ?: $e::class, 0, 4000);
            $fingerprint = sha1($e::class.'|'.$message.'|'.$e->getFile().'|'.$e->getLine());
            $now = now();
            $bumped = DB::table('error_log')->where('fingerprint', $fingerprint)->whereNull('resolved_at')
                ->update(['occurrences' => DB::raw('occurrences + 1'), 'last_seen_at' => $now, 'is_read' => false]);
            if ($bumped === 0) {
                DB::table('error_log')->insert([
                    'id' => (string) Str::uuid7(), 'fingerprint' => $fingerprint,
                    'status_code' => $e instanceof HttpExceptionInterface ? $e->getStatusCode() : null,
                    'exception_class' => $e::class, 'message' => $message, 'file' => $e->getFile(), 'line' => $e->getLine(),
                    'origin' => $request ? $request->method().' '.($request->route()?->uri() ?? $request->path()) : 'console '.($_SERVER['argv'][1] ?? ''),
                    'user_id' => $request?->user()?->getKey(), 'trace' => mb_substr($e->getTraceAsString(), 0, 20000),
                    'first_seen_at' => $now, 'last_seen_at' => $now,
                ]);
            }
        } catch (Throwable) {
            // The database may itself be the fault, or away during a restore: the log file still has it.
        }
    }

    /** Remove the errors last seen more than the retention period ago. */
    public static function prune(int $days): int
    {
        return DB::table('error_log')->where('last_seen_at', '<', now()->subDays($days))->delete();
    }
}
