<?php

namespace Database\Seeders;

use App\Models\Company;
use App\PermissionCatalog;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(PermissionCatalog $catalog): void
    {
        $catalog->seedPermissions();
        Company::each(fn (Company $company) => $catalog->seedCompany($company));
    }
}
