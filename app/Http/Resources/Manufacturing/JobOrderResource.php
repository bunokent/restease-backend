<?php

declare(strict_types=1);

namespace App\Http\Resources\Manufacturing;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Helper to safely get employee full name
        $getEmployeeName = function ($employee) {
            return $employee ? $employee->f_name . ' ' . $employee->l_name : null;
        };

        return [
            'id' => $this->id,

            // Nested Casket details (uses CasketResource)
            'casket' => new CasketResource($this->whenLoaded('casket')),

            // Job details
            'deadline'       => $this->deadline?->format('Y-m-d') ?? $this->deadline,
            'custom_size'    => $this->custom_size,
            'custom_color'   => $this->custom_color,
            'custom_price'   => $this->custom_price ? number_format((float) $this->custom_price, 2) : null,

            // Manufactured Casket details (the physical product)
            'manufactured_casket' => $this->whenLoaded('manufacturedCasket', function () use ($getEmployeeName) {
                $mc = $this->manufacturedCasket;
                return [
                    'id'          => $mc->id,
                    'serial_num'  => $mc->serial_num,
                    'status'      => $mc->status,

                    // Assigned Employees (Full Names)
                    'carpenter'   => $getEmployeeName($mc->carpenter),
                    'painter'     => $getEmployeeName($mc->painter),
                    'designer'    => $getEmployeeName($mc->designer),

                    // Stage Timestamps (null‑safe)
                    'carpented_at' => $mc->carpented?->format('Y-m-d H:i:s'),
                    'painted_at'   => $mc->painted?->format('Y-m-d H:i:s'),
                    'designed_at'  => $mc->designed?->format('Y-m-d H:i:s'),
                ];
            }),

            // Timestamps (null‑safe fallback)
            'created_at' => $this->created_at?->format('Y-m-d H:i:s') ?? $this->created_at,
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s') ?? $this->updated_at,
        ];
    }
}