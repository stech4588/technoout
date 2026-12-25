<?php

namespace App\Services;

use App\Models\AccessRole;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AccessMatrix
{
    public const PRESETS = ['Sales', 'Accounts', 'Catalog Manager', 'Content Editor', 'Support', 'Super Admin'];

    private const MODULES = [
        'inquiries' => ['Sales inquiries', 'inquiries.manage', 'view create edit delete export print'],
        'customers' => ['Customers', 'customers.manage', 'view create edit delete export print'],
        'quotations' => ['Quotations', 'quotations.manage', 'view create edit approve export print send'],
        'invoices' => ['Invoices', 'invoices.manage', 'view create edit approve issue void export print send'],
        'payments' => ['Customer payments', 'payments.manage', 'view create reverse export print'],
        'ledger' => ['General ledger', 'ledger.view', 'view'],
        'vendors' => ['Suppliers', 'vendors.manage', 'view create edit export print'],
        'procurement' => ['Procurement', 'purchase.manage', 'view create approve receive match pay'],
        'products' => ['Products', 'products.manage', 'view create edit delete export print'],
        'categories' => ['Categories', 'products.manage', 'view create edit delete export print'],
        'business' => ['Business profile', 'business.manage', 'view edit'],
        'pages' => ['Content pages', 'content.manage', 'view create edit delete'],
        'locations' => ['Locations', 'business.manage', 'view create edit delete'],
        'contacts' => ['Contact channels', 'business.manage', 'view create edit delete'],
        'social-links' => ['Social links', 'business.manage', 'view create edit delete'],
        'bank-accounts' => ['Bank accounts', 'business.manage', 'view create edit delete'],
    ];

    public static function modules(User $actor): array
    {
        $modules = [];
        foreach (self::MODULES as $key => [$label,$permission,$verbs]) {
            if (! $actor->company->isPrimary() && in_array($key, ['ledger', 'pages', 'locations', 'contacts', 'social-links', 'bank-accounts'])) {
                continue;
            }
            if ($key === 'customers' && $actor->company->isPrimary()) {
                $permission = 'inquiries.manage';
            }
            if (! $actor->can($permission)) {
                continue;
            }
            $modules[$key] = ['label' => $label, 'actions' => explode(' ', $verbs)];
        }

        return $modules;
    }

    public static function validateGrants(User $actor, array $grants): array
    {
        $modules = self::modules($actor);
        $permissions = $actor->company->isPrimary() ? ['dashboard.view'] : [];
        foreach ($grants as $grant) {
            [$module,$verb] = array_pad(explode('.', $grant, 2), 2, '');
            if (! in_array($verb, $modules[$module]['actions'] ?? [], true) || ! in_array("$module.view", $grants, true)) {
                throw ValidationException::withMessages(['grants' => 'Select View for each module and use only available actions.']);
            }
            $permissions[] = $module === 'customers' && $actor->company->isPrimary() ? 'inquiries.manage' : self::MODULES[$module][1];
            if ($verb === 'approve') {
                $permissions[] = ($module === 'procurement' ? 'purchase' : $module).'.approve';
            }
            if ($verb === 'send') {
                $permissions[] = 'emails.manage';
            }
            if ($verb === 'pay') {
                $permissions[] = 'payments.manage';
            }
        }
        foreach (['quotations.create' => 'inquiries.view', 'payments.create' => 'invoices.view'] as $grant => $needed) {
            if (in_array($grant, $grants) && ! in_array($needed, $grants)) {
                throw ValidationException::withMessages(['grants' => "$grant requires $needed."]);
            }
        }
        foreach (array_unique($permissions) as $permission) {
            abort_unless($actor->can($permission), 403);
        }

        return array_values(array_unique($permissions));
    }

    public static function assign(User $actor, User $target, int $id): void
    {
        $role = AccessRole::whereCompanyId($actor->company_id)->lockForUpdate()->findOrFail($id);
        abort_unless($actor->company_id === $target->company_id && ! $target->is($actor), 403);
        $target->syncRoles(['Company Staff']);
        $target->syncPermissions(self::validateGrants($actor, $role->grants));
        $target->forceFill(['access_role_id' => $role->id])->save();
    }

    // Existing route groups still require their Spatie permissions. Custom users
    // additionally need the exact action here, including on direct requests.
    public static function check(Request $request, User $user): void
    {
        $role = $user->accessRole;
        abort_unless($role && $role->company_id === $user->company_id && $user->hasRole('Company Staff'), 403);
        if ($request->routeIs('admin.dashboard')) {
            return;
        }
        $resource = $request->route('resource');
        $type = match ($request->route('type')) {
            'quotation' => 'quotations','invoice' => 'invoices',default => ''
        };
        $required = match ($request->route()->getName()) {
            'admin.resources.index','admin.resources.edit' => "$resource.view",
            'admin.resources.create','admin.resources.store' => $resource === 'business' ? 'business.edit' : "$resource.create",
            'admin.resources.update' => "$resource.edit",
            'admin.resources.destroy' => "$resource.delete",
            'admin.resources.export' => "$resource.export",
            'admin.resources.print' => "$resource.print",
            'admin.inquiries.attachments' => 'inquiries.view',
            'admin.inquiries.quote' => 'quotations.create',
            'admin.quotations.details','admin.quotations.reopen' => 'quotations.edit',
            'admin.quotations.approve' => 'quotations.approve',
            'admin.quotations.billing.index','admin.quotations.billing','admin.quotations.fulfil','admin.quotations.invoice' => 'invoices.create',
            'admin.invoices.approve' => 'invoices.approve',
            'admin.invoices.issue' => 'invoices.issue',
            'admin.invoices.void' => 'invoices.void',
            'admin.invoices.payment' => 'payments.create',
            'admin.payments.reverse' => 'payments.reverse',
            'admin.documents.pdf' => "$type.print",
            'admin.documents.send' => "$type.send",
            'admin.ledger' => 'ledger.view',
            'admin.procurement.index','admin.procurement.show','admin.procurement.requests.index','admin.procurement.requests.show' => 'procurement.view',
            'admin.procurement.orders.store','admin.procurement.warehouses.store','admin.procurement.requests.store','admin.procurement.requests.bid' => 'procurement.create',
            'admin.procurement.requests.approve','admin.procurement.requests.award','admin.procurement.approve' => 'procurement.approve',
            'admin.procurement.receive' => 'procurement.receive',
            'admin.procurement.bill' => 'procurement.match',
            'admin.procurement.pay' => 'procurement.pay',
            default => null,
        };
        abort_unless($required && in_array($required,$role->grants,true), 403);
    }
}
