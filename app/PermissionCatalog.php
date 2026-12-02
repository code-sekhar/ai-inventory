<?php

namespace App;

use App\Models\Company;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionCatalog
{
    public const GROUPS = [
        'Dashboard' => ['dashboard.view'],
        'Company and branches' => ['company.manage', 'branches.manage', 'locations.manage'],
        'People and access' => ['members.manage', 'invitations.manage', 'roles.manage'],
        'Catalog setup' => ['catalog.categories.manage', 'catalog.brands.manage', 'catalog.units.manage'],
        'Products' => ['products.view', 'products.manage', 'purchase-cost.view', 'products.create', 'products.update', 'products.view_cost'],
        'Purchasing' => ['suppliers.manage', 'purchases.manage', 'receiving.manage'],
        'Inventory' => ['inventory.view', 'adjustments.manage', 'transfers.manage', 'inventory.view_valuation', 'inventory.opening.create', 'inventory.adjust', 'inventory.reverse', 'inventory.ledger.view'],
        'Sales' => ['sales.manage', 'discounts.apply', 'returns.manage', 'refunds.approve'],
        'Customers' => ['customers.manage', 'collections.manage'],
        'Service' => ['service.manage', 'service.assign', 'assigned-jobs.update'],
        'Finance' => ['expenses.manage', 'financial-reports.view', 'profit-reports.view'],
        'Suppliers' => ['suppliers.view', 'suppliers.manage'],
        'Purchase orders' => ['purchases.view', 'purchases.create', 'purchases.update', 'purchases.confirm', 'purchases.close'],
        'Goods receipts' => ['receipts.create', 'receipts.post', 'receipts.reverse'],
        'Supplier bills' => ['supplier-bills.view', 'supplier-bills.create', 'supplier-bills.post', 'supplier-bills.void'],
        'Supplier payments' => ['supplier-payments.view', 'supplier-payments.create', 'supplier-payments.post', 'supplier-payments.void', 'supplier-allocations.create', 'supplier-allocations.reverse', 'payables.view'],
        'POS customers' => ['customers.view', 'customers.create'],
        'POS and invoices' => ['pos.use', 'pos.carts.manage', 'sales.view', 'sales.post', 'sales.price_override', 'sales.discounts', 'sales.credit', 'sales.print'],
        'Customer collections' => ['collections.view', 'collections.create', 'collections.allocate', 'collections.allocation.reverse', 'collections.reverse', 'receivables.view', 'sales.reports'],
        'Customer returns' => ['returns.view', 'returns.post', 'refunds.view', 'refunds.post'],
        'Cash registers' => ['registers.view', 'registers.use', 'registers.open', 'registers.close', 'registers.manage', 'registers.cash', 'registers.reports'],
        'Service jobs' => ['service.jobs.view', 'service.jobs.view_all', 'service.intake', 'service.assign', 'service.transition', 'service.diagnose', 'service.notes', 'service.estimates', 'service.approval', 'service.parts.reserve', 'service.parts.release', 'service.parts.consume', 'service.parts.return', 'service.parts.install', 'service.finance.view', 'service.deposits', 'service.invoice', 'service.qc', 'service.deliver', 'service.deliver_credit', 'service.cancel', 'service.rework', 'service.reports', 'service.photos', 'service.print'],
        'Audit' => ['audit.view'],
    ];

    public const ROLES = ['Owner', 'Manager', 'Cashier', 'Inventory Staff', 'Service Manager', 'Technician', 'Accountant'];

    public function seedPermissions(): void
    {
        foreach (self::GROUPS as $permissions) {
            foreach ($permissions as $permission) {
                Permission::findOrCreate($permission, 'web');
            }
        }
    }

    public function seedCompany(Company $company): void
    {
        $this->seedPermissions();
        $all = array_merge(...array_values(self::GROUPS));
        $defaults = [
            'Owner' => $all,
            'Manager' => array_values(array_diff($all, ['company.manage', 'roles.manage', 'profit-reports.view', ...self::GROUPS['Supplier bills'], ...self::GROUPS['Supplier payments']])),
            'Cashier' => ['service.jobs.view', 'service.jobs.view_all', 'service.finance.view', 'service.deposits', 'service.print', 'customers.view', 'customers.create', 'pos.use', 'sales.view', 'sales.post', 'sales.print', 'collections.view', 'collections.create', 'collections.allocate', 'registers.view', 'registers.use', 'registers.open', 'registers.close', 'dashboard.view', 'products.view', 'sales.manage', 'customers.manage', 'collections.manage'],
            'Inventory Staff' => ['suppliers.view', 'purchases.view', 'receipts.create', 'receipts.post', 'dashboard.view', 'catalog.categories.manage', 'catalog.brands.manage', 'catalog.units.manage', 'products.view', 'products.create', 'products.update', 'products.view_cost', 'products.manage', 'inventory.view', 'inventory.view_valuation', 'inventory.opening.create', 'inventory.adjust', 'inventory.ledger.view', 'receiving.manage', 'adjustments.manage', 'transfers.manage'],
            'Service Manager' => [...array_values(array_diff(self::GROUPS['Service jobs'], ['service.deliver_credit'])), 'customers.view', 'sales.view', 'sales.print', 'collections.view', 'collections.create', 'collections.allocate', 'dashboard.view', 'customers.manage', 'service.manage', 'service.assign', 'assigned-jobs.update', 'products.view'],
            'Technician' => ['service.jobs.view', 'service.transition', 'service.diagnose', 'service.notes', 'service.parts.consume', 'service.parts.install', 'service.qc', 'service.photos', 'dashboard.view', 'assigned-jobs.update'],
            'Accountant' => ['service.reports', 'service.jobs.view', 'service.jobs.view_all', 'service.finance.view', 'service.deposits', 'service.invoice', 'service.print', 'customers.view', 'sales.view', 'sales.print', 'collections.view', 'collections.create', 'collections.allocate', 'collections.allocation.reverse', 'collections.reverse', 'receivables.view', 'sales.reports', 'returns.view', 'refunds.view', 'registers.view', 'registers.reports', ...self::GROUPS['Supplier bills'], ...self::GROUPS['Supplier payments'], 'suppliers.view', 'purchases.view', 'products.view', 'products.view_cost', 'inventory.view', 'inventory.view_valuation', 'inventory.ledger.view', 'dashboard.view', 'purchase-cost.view', 'collections.manage', 'expenses.manage', 'financial-reports.view', 'profit-reports.view'],
        ];
        foreach ($defaults as $name => $permissions) {
            $role = Role::firstOrCreate(['company_id' => $company->id, 'name' => $name, 'guard_name' => 'web']);
            $role->syncPermissions($permissions);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
