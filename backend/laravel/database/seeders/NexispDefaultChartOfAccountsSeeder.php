<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Services\Nexisp\NexispChartOfAccountsService;
use Illuminate\Database\Seeder;

class NexispDefaultChartOfAccountsSeeder extends Seeder
{
    public function run(NexispChartOfAccountsService $service): void
    {
        Organization::query()->select('id')->chunkById(100, function ($organizations) use ($service): void {
            foreach ($organizations as $organization) {
                $service->ensureDefaults((int) $organization->id);
            }
        });
    }
}
