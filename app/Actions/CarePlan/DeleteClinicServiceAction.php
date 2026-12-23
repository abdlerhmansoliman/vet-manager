<?php

declare(strict_types=1);

namespace App\Actions\CarePlan;

use App\Models\ClinicService;

class DeleteClinicServiceAction
{
    public function execute(ClinicService $service): void
    {
        $service->update(['is_active' => false]);
        $service->delete();
    }
}
