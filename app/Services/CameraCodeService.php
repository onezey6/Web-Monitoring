<?php

namespace App\Services;

use App\Models\Camera;
use Illuminate\Support\Facades\DB;

class CameraCodeService
{
    /**
     * Generate sequential unique camera code (CAM-YYYYMM-XXX) using MAX + 1 inside a locked transaction.
     */
    public function generateNextCode(): string
    {
        return DB::transaction(function (): string {
            $prefix = 'CAM-' . now()->format('Ym') . '-';

            $latestCode = Camera::query()
                ->where('camera_code', 'like', $prefix . '%')
                ->lockForUpdate()
                ->orderByRaw('LENGTH(camera_code) DESC, camera_code DESC')
                ->value('camera_code');

            $nextNumber = 1;
            if ($latestCode !== null) {
                $suffix = substr($latestCode, strlen($prefix));
                if (is_numeric($suffix)) {
                    $nextNumber = ((int) $suffix) + 1;
                }
            }

            return $prefix . str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
        });
    }

    /**
     * Preview next code without locking (for UI form placeholder).
     */
    public function previewNextCode(): string
    {
        $prefix = 'CAM-' . now()->format('Ym') . '-';

        $latestCode = Camera::query()
            ->where('camera_code', 'like', $prefix . '%')
            ->orderByRaw('LENGTH(camera_code) DESC, camera_code DESC')
            ->value('camera_code');

        $nextNumber = 1;
        if ($latestCode !== null) {
            $suffix = substr($latestCode, strlen($prefix));
            if (is_numeric($suffix)) {
                $nextNumber = ((int) $suffix) + 1;
            }
        }

        return $prefix . str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
    }
}
