<?php

namespace App\Http\Controllers;

use App\Models\LoginAuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = LoginAuditLog::query()
            ->with('user:id,name,email,role')
            ->latest('id');

        $status = trim((string) $request->query('status', ''));
        if (in_array($status, ['success', 'failed', 'logout', 'locked'], true)) {
            $query->where('status', $status);
        }

        $logs = $query->limit(80)->get()->map(fn (LoginAuditLog $log): array => [
            'id' => $log->id,
            'user_name' => $log->user?->name ?? '-',
            'identifier' => $log->identifier ?? '-',
            'role' => $log->role ?? $log->user?->role ?? '-',
            'status' => $log->status,
            'ip_address' => $log->ip_address ?? '-',
            'user_agent' => $log->user_agent ?? '-',
            'created_at' => $log->created_at?->toIso8601String(),
        ])->values();

        return response()->json(['data' => $logs]);
    }

    public function export(): StreamedResponse
    {
        $filename = 'audit-login-monitorbos-'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Waktu (WIB)', 'Status', 'Nama User', 'Identifier', 'Role', 'IP Address', 'Perangkat / Browser']);

            $sanitize = static function (?string $val): string {
                $str = (string) ($val ?? '');
                if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
                    return "'".$str;
                }

                return $str;
            };

            LoginAuditLog::query()
                ->with('user:id,name,role')
                ->latest('id')
                ->chunk(200, function ($rows) use ($out, $sanitize): void {
                    foreach ($rows as $row) {
                        fputcsv($out, [
                            $row->id,
                            $row->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? '-',
                            strtoupper((string) $row->status),
                            $sanitize($row->user?->name ?? '-'),
                            $sanitize($row->identifier ?? '-'),
                            $sanitize($row->role ?? $row->user?->role ?? '-'),
                            $sanitize($row->ip_address ?? '-'),
                            $sanitize($row->user_agent ?? '-'),
                        ]);
                    }
                });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
