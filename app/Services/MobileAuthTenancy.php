<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CentralAuthCompany;
use App\Models\Tenant;
use RuntimeException;

class MobileAuthTenancy
{
    public function company(string $code): ?Company
    {
        return CentralAuthCompany::query()
            ->where('code', $code)->first();
    }

    public function tenant(Company $company): ?Tenant
    {
        return Tenant::on(config('tenancy.database.central_connection', 'mysql'))
            ->find($company->tenant_id);
    }

    public function initialize(Tenant $tenant): void
    {
        if (! $tenant->tenancy_db_name) {
            throw new RuntimeException('Tenant database name is missing.');
        }

        // Stancl reads tenancy_db_name and manages connection creation/reset itself.
        tenancy()->initialize($tenant);
    }
}
