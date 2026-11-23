<?php

declare(strict_types=1);

namespace App\Http\Resources\Manufacturing;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardCasketRequest extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'casket' => new CasketResource($this->whenLoaded('casket')),
            'deadline' => $this->deadline?->format('Y-m-d'),
            'custom_size' => $this->custom_size,
            'custom_color' => $this->custom_color,
            'custom_price' => $this->custom_price ? number_format((float) $this->custom_price, 2) : null,
            'is_urgent' => (bool) $this->is_urgent,
            'manufactured_casket' => $this->whenLoaded('manufacturedCasket', function () {
                $mc = $this->manufacturedCasket;

                $formatEmployee = function ($employee) {
                    return $employee ? [
                        'id' => $employee->id,
                        'f_name' => $employee->f_name,
                        'l_name' => $employee->l_name,
                        'm_name' => $employee->m_name,
                    ] : null;
                };

                return [
                    'id' => $mc->id,
                    'serial_num' => $mc->serial_num,
                    'status' => $mc->status,

                    'carpenter' => $formatEmployee($mc->carpenter),
                    'painter' => $formatEmployee($mc->painter),
                    'designer' => $formatEmployee($mc->designer),

                    // 👇 Aliases WITHOUT "_at"
                    'carpented' => $mc->carpented?->format('Y-m-d H:i:s'),
                    'painted' => $mc->painted?->format('Y-m-d H:i:s'),
                    'designed' => $mc->designed?->format('Y-m-d H:i:s'),

                    // 👇 Keep the "_at" versions for backward compatibility
                    'carpented_at' => $mc->carpented?->format('Y-m-d H:i:s'),
                    'painted_at' => $mc->painted?->format('Y-m-d H:i:s'),
                    'designed_at' => $mc->designed?->format('Y-m-d H:i:s'),

                    'carpenter_accepted_at' => $mc->carpenter_accepted_at?->format('Y-m-d H:i:s'),
                    'painter_accepted_at' => $mc->painter_accepted_at?->format('Y-m-d H:i:s'),
                    'designer_accepted_at' => $mc->designer_accepted_at?->format('Y-m-d H:i:s'),

                    // ✅ ADDED: Image paths so the History page can display them
                    'carpenter_image_path' => $mc->carpenter_image_path,
                    'painter_image_path' => $mc->painter_image_path,
                    'designer_image_path' => $mc->designer_image_path,
                ];
            }),
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
        ];
    }
}
